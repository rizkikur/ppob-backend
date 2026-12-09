<?php

namespace App\Domain\Auth\Services;

use App\Domain\Auth\Contracts\OtpDriverInterface;
use App\Domain\Auth\Exceptions\OtpDeliveryException;
use App\Domain\Auth\Exceptions\OtpExhaustedException;
use App\Domain\Auth\Exceptions\OtpExpiredException;
use App\Domain\Auth\Exceptions\OtpInvalidException;
use App\Domain\Auth\Exceptions\OtpRateLimitException;
use App\Domain\Auth\Models\OtpCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\RotatingFileHandler;
use Throwable;

/**
 * Service untuk manajemen OTP.
 *
 * Tanggung jawab:
 * - Generate kode OTP
 * - Enforce rate limit via Redis/Cache (maks 3 request per 10 menit per phone+purpose)
 * - Kirim OTP via driver yang dikonfigurasi
 * - Verifikasi kode OTP dengan row-lock
 *
 * Field mapping (spec → DB):
 *   purpose    → type
 *   attempt_count → attempts
 *   used_at    → verified_at
 */
class OtpService
{
    private const OTP_EXPIRE_MIN = 5;

    private const RATE_LIMIT_MAX = 3;

    private const RATE_LIMIT_TTL_MIN = 10;

    public function __construct(
        private readonly OtpDriverInterface $driver
    ) {}

    /**
     * Kirim OTP ke nomor telepon.
     *
     * @param  string  $phone  Nomor telepon tujuan
     * @param  string  $purpose  Purpose: register|login|reset_pin
     *
     * @throws OtpRateLimitException jika sudah 3 request dalam 10 menit
     * @throws OtpDeliveryException jika driver gagal mengirim
     */
    public function send(string $phone, string $purpose, ?string $clientName = null): void
    {
        $context = [];
        if ($clientName !== null && $this->logsLocalDetails($purpose)) {
            $context['client_name'] = $clientName;
        }

        // 1. Cek rate limit di Redis
        $rateLimitKey = "otp:rl:{$phone}:{$purpose}";
        $count = (int) Cache::get($rateLimitKey, 0);

        if ($count >= self::RATE_LIMIT_MAX) {
            $this->logOtp('otp.rate_limited', $phone, $purpose, $context);

            throw new OtpRateLimitException;
        }

        // 2. Generate 6-digit code
        $code = app()->environment('local', 'testing') && config('ppob.sandbox.enabled')
            ? '123456'
            : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // 3. Insert ke otp_codes dalam DB transaction
        $otp = DB::transaction(fn (): OtpCode => OtpCode::create([
            'phone' => $phone,
            'code' => $code,
            'type' => $purpose,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::OTP_EXPIRE_MIN),
        ]));

        // 4. Increment Redis counter, set TTL jika baru
        if ($count === 0) {
            Cache::put($rateLimitKey, 1, now()->addMinutes(self::RATE_LIMIT_TTL_MIN));
        } else {
            Cache::increment($rateLimitKey);
        }

        $context['otp_id'] = $otp->id;
        $this->logOtp('otp.issued', $phone, $purpose, $context + [
            'expires_at' => $otp->expires_at->toIso8601String(),
        ], $code);

        // 5. Panggil driver (throw OtpDeliveryException jika gagal pada production)
        $started = hrtime(true);
        try {
            $this->driver->send($phone, $code);
        } catch (Throwable $e) {
            $localFallback = app()->environment('local', 'testing');
            $this->logOtp('otp.delivery_failed', $phone, $purpose, $context + [
                'driver' => class_basename($this->driver),
                'reason' => $e instanceof OtpDeliveryException ? $e->reason : 'driver_error',
                'provider_http_status' => $e instanceof OtpDeliveryException ? $e->providerStatus : null,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'local_fallback' => $localFallback,
            ]);
            if ($localFallback) {
                return;
            }

            throw $e;
        }

        $this->logOtp('otp.delivery_accepted', $phone, $purpose, $context + [
            'driver' => class_basename($this->driver),
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);
    }

    /**
     * Verifikasi kode OTP.
     *
     * @param  string  $phone  Nomor telepon
     * @param  string  $code  Kode OTP yang dimasukkan user
     * @param  string  $purpose  Purpose: register|login|reset_pin
     * @return OtpCode OtpCode yang terverifikasi
     *
     * @throws OtpExpiredException jika OTP kadaluarsa
     * @throws OtpExhaustedException jika melebihi maks percobaan
     * @throws OtpInvalidException jika kode salah
     */
    public function verify(string $phone, string $code, string $purpose): OtpCode
    {
        // 1. Ambil OTP terbaru yang belum verified, sesuai purpose
        $otpCode = OtpCode::where('phone', $phone)
            ->where('type', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otpCode) {
            $this->logOtp('otp.verify_rejected', $phone, $purpose, ['reason' => 'not_found']);

            throw new OtpInvalidException('Kode OTP tidak ditemukan.');
        }

        $verification = ['otp_id' => $otpCode->id];

        // 2. Cek expired
        if ($otpCode->isExpired()) {
            $this->logOtp('otp.verify_rejected', $phone, $purpose, $verification + ['reason' => 'expired']);

            throw new OtpExpiredException;
        }

        // 3. Cek exhausted (max attempts)
        if ($otpCode->isExhausted()) {
            $this->logOtp('otp.verify_rejected', $phone, $purpose, $verification + ['reason' => 'attempts_exhausted']);

            throw new OtpExhaustedException;
        }

        // 4. Increment attempts (harus tersimpan di DB meskipun kode salah)
        $otpCode->increment('attempts');

        if ($otpCode->code !== $code) {
            $this->logOtp('otp.verify_rejected', $phone, $purpose, $verification + [
                'reason' => 'invalid_code',
                'attempts' => $otpCode->attempts,
            ]);

            throw new OtpInvalidException;
        }

        // Kode benar — tandai sebagai digunakan
        $otpCode->update(['verified_at' => now()]);
        $this->logOtp('otp.verified', $phone, $purpose, $verification);

        return $otpCode->fresh();
    }

    /** @param array<string, mixed> $context */
    private function logOtp(string $event, string $phone, string $purpose, array $context = [], ?string $code = null): void
    {
        $context += ['purpose' => $purpose, 'phone_last4' => substr($phone, -4)];

        try {
            $logger = Log::channel('otp');

            // Laravel can return its emergency logger if channel initialization fails.
            $handler = $logger->getLogger()->getHandlers()[0] ?? null;
            if (! $handler instanceof RotatingFileHandler) {
                return;
            }

            if ($code !== null && $this->logsLocalDetails($purpose)) {
                $context['local_code'] = $code;
            }

            $logger->info($event, $context);
        } catch (Throwable) {
            error_log('FillBill OTP log is unavailable.');
        }
    }

    private function logsLocalDetails(string $purpose): bool
    {
        return app()->environment('local')
            && config('ppob.otp.log_local_codes')
            && in_array($purpose, ['login', 'register'], true);
    }
}
