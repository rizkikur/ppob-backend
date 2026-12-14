<?php

namespace App\Domain\Auth\Services;

use App\Domain\Auth\Exceptions\OtpExpiredException;
use App\Domain\Auth\Exceptions\OtpInvalidException;
use App\Domain\Auth\Exceptions\OtpRateLimitException;
use App\Domain\Auth\Mail\EmailVerificationOtpMail;
use App\Domain\Auth\Models\User;
use App\Domain\Shared\Exceptions\BusinessException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailVerificationService
{
    private const EXPIRES_MINUTES = 10;

    private const COOLDOWN_SECONDS = 60;

    private const MAX_ATTEMPTS = 5;

    public function sendCode(User $user): void
    {
        $email = trim((string) $user->email);
        if ($email === '') {
            throw new BusinessException('EMAIL_EMPTY', 'Alamat email belum diisi.');
        }

        if ($user->email_verified_at !== null) {
            throw new BusinessException('EMAIL_ALREADY_VERIFIED', 'Email Anda sudah terverifikasi.');
        }

        $cooldownKey = $this->cooldownKey($user->id);
        if (Cache::has($cooldownKey)) {
            throw new OtpRateLimitException('Tunggu 60 detik sebelum mengirim ulang kode verifikasi email.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::EXPIRES_MINUTES);

        Cache::put($this->otpKey($user->id), [
            'email' => mb_strtolower($email),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
        ], $expiresAt);

        Cache::put($cooldownKey, true, now()->addSeconds(self::COOLDOWN_SECONDS));

        Log::channel('otp')->info('Email Verification OTP', [
            'user_id' => $user->id,
            'email' => $email,
            'code' => $code,
        ]);

        Mail::to($email)->send(new EmailVerificationOtpMail(
            userName: $user->name ?: 'Pengguna FillBill',
            code: $code,
            expiresMinutes: self::EXPIRES_MINUTES,
        ));
    }

    public function verifyCode(User $user, string $code): User
    {
        $email = trim((string) $user->email);
        if ($email === '') {
            throw new BusinessException('EMAIL_EMPTY', 'Alamat email belum diisi.');
        }

        $key = $this->otpKey($user->id);
        $payload = Cache::get($key);
        if (! is_array($payload)) {
            throw new OtpExpiredException('Kode verifikasi email sudah kedaluwarsa atau belum dikirim.');
        }

        if (($payload['email'] ?? '') !== mb_strtolower($email)) {
            Cache::forget($key);
            throw new OtpExpiredException('Email telah berubah. Silakan kirim ulang kode verifikasi.');
        }

        $attempts = (int) ($payload['attempts'] ?? 0);
        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::forget($key);
            throw new OtpRateLimitException('Terlalu banyak percobaan salah. Silakan kirim ulang kode verifikasi.');
        }

        if (! Hash::check($code, (string) ($payload['code_hash'] ?? ''))) {
            $payload['attempts'] = $attempts + 1;
            Cache::put($key, $payload, now()->addMinutes(self::EXPIRES_MINUTES));
            throw new OtpInvalidException('Kode verifikasi email tidak sesuai.');
        }

        Cache::forget($key);
        Cache::forget($this->cooldownKey($user->id));

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh(['tier']);
    }

    private function otpKey(int $userId): string
    {
        return "email_verify_otp:{$userId}";
    }

    private function cooldownKey(int $userId): string
    {
        return "email_verify_cooldown:{$userId}";
    }
}
