<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Notification\Services\NotificationService;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Contracts\PaymentGatewayInterface;
use App\Domain\Wallet\Drivers\FakeGatewayDriver;
use App\Domain\Wallet\Drivers\MidtransGatewayDriver;
use App\Domain\Wallet\Exceptions\InvalidPaymentGatewayException;
use App\Domain\Wallet\Exceptions\InvalidWebhookSignatureException;
use App\Domain\Wallet\Exceptions\TopupNotFoundException;
use App\Domain\Wallet\Models\ManualTopupDestination;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\WalletMutation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * TopupService — mengelola alur permintaan top-up dompet digital.
 */
class TopupService
{
    /** @var array<string, PaymentGatewayInterface> */
    private array $customDrivers = [];

    public function __construct(
        private readonly WalletService $walletService
    ) {}

    public function registerDriver(string $gateway, PaymentGatewayInterface $driver): void
    {
        $this->customDrivers[strtolower($gateway)] = $driver;
    }

    public function getDriver(string $gateway): PaymentGatewayInterface
    {
        $key = strtolower($gateway);

        if (isset($this->customDrivers[$key])) {
            return $this->customDrivers[$key];
        }

        return match ($key) {
            'midtrans' => app(MidtransGatewayDriver::class),
            'fake' => app(FakeGatewayDriver::class),
            default => throw new InvalidPaymentGatewayException("Payment gateway '{$gateway}' tidak didukung"),
        };
    }

    /**
     * Buat permintaan top-up baru.
     */
    public function createTopup(
        User $user,
        Money $amount,
        string $method,
        ?string $gateway = null,
        ?string $idempotencyKey = null
    ): TopupRequest {
        if ($method === 'payment_gateway' && empty($gateway)) {
            throw new InvalidPaymentGatewayException('Payment gateway wajib dipilih untuk metode ini');
        }

        if ($method === 'manual_transfer') {
            return $this->createManualTopup($user, $amount, $gateway, $idempotencyKey);
        }

        return DB::transaction(function () use ($user, $amount, $method, $gateway, $idempotencyKey) {
            // Pastikan wallet user sudah ada
            $this->walletService->getOrCreateWallet($user);

            /** @var TopupRequest $topup */
            $topup = TopupRequest::create([
                'user_id' => $user->id,
                'amount_cents' => $amount->toCents(),
                'method' => $method,
                'payment_gateway' => $gateway,
                'status' => TopupRequest::STATUS_PENDING,
                'idempotency_key' => $idempotencyKey,
            ]);

            if ($method === 'payment_gateway' && $gateway) {
                $driver = $this->getDriver($gateway);
                $paymentInfo = $driver->createPayment($topup, $amount);

                $topup->update([
                    'gateway_ref' => $paymentInfo['gateway_ref'] ?? null,
                    'gateway_payload' => $paymentInfo['payload'] ?? null,
                ]);
            }

            return $topup->fresh();
        });
    }

    /**
     * Buat permintaan top-up transfer manual dengan kode unik Rp 1–99 (001–099),
     * masa berlaku 24 jam, dan batas maksimal 3 tiket pending aktif per user.
     */
    private function createManualTopup(
        User $user,
        Money $amount,
        ?string $gateway = null,
        ?string $idempotencyKey = null
    ): TopupRequest {
        // Kedaluwarsakan tiket pending yang sudah melewati expires_at sebelum cek kuota & kode unik
        TopupRequest::query()
            ->where('method', 'manual_transfer')
            ->where('status', TopupRequest::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => TopupRequest::STATUS_EXPIRED]);

        $activePendingCount = TopupRequest::query()
            ->where('user_id', $user->id)
            ->where('method', 'manual_transfer')
            ->where('status', TopupRequest::STATUS_PENDING)
            ->count();

        if ($activePendingCount >= 3) {
            throw new BusinessException(
                'TOPUP_PENDING_LIMIT',
                'Maksimal 3 tiket deposit manual pending aktif. Selesaikan atau tunggu kedaluwarsa sebelum membuat baru.'
            );
        }

        $baseCents = $amount->toCents();
        $destination = ManualTopupDestination::current();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return DB::transaction(function () use ($user, $baseCents, $gateway, $idempotencyKey, $destination) {
                    $this->walletService->getOrCreateWallet($user);

                    $usedTotals = TopupRequest::query()
                        ->where('method', 'manual_transfer')
                        ->where('status', TopupRequest::STATUS_PENDING)
                        ->whereBetween('total_transfer_cents', [$baseCents + 100, $baseCents + 9900])
                        ->pluck('total_transfer_cents')
                        ->map(fn ($v) => $v instanceof Money ? $v->toCents() : (int) $v)
                        ->all();

                    $availableCodes = [];
                    for ($code = 1; $code <= 99; $code++) {
                        if (! in_array($baseCents + ($code * 100), $usedTotals, true)) {
                            $availableCodes[] = $code;
                        }
                    }

                    if ($availableCodes === []) {
                        throw new BusinessException(
                            'TOPUP_UNIQUE_CODE_EXHAUSTED',
                            'Slot kode unik untuk nominal ini sedang penuh. Silakan ubah sedikit nominal atau coba beberapa saat lagi.'
                        );
                    }

                    $chosenCode = $availableCodes[random_int(0, count($availableCodes) - 1)];
                    $totalTransferCents = $baseCents + ($chosenCode * 100);
                    $createdAt = now();

                    /** @var TopupRequest $topup */
                    $topup = new TopupRequest([
                        'user_id' => $user->id,
                        'amount_cents' => $baseCents,
                        'unique_code' => $chosenCode,
                        'total_transfer_cents' => $totalTransferCents,
                        'method' => 'manual_transfer',
                        'payment_gateway' => $gateway ?? 'bank_transfer_manual',
                        'gateway_payload' => $destination !== null ? [
                            'transfer_destination' => $destination,
                        ] : null,
                        'status' => TopupRequest::STATUS_PENDING,
                        'idempotency_key' => $idempotencyKey,
                        'expires_at' => $createdAt->copy()->utc()->addHours(24)->setTimezone($createdAt->timezone),
                    ]);

                    $topup->setCreatedAt($createdAt);
                    $topup->save();

                    return $topup->fresh();
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 4) {
                    throw $exception;
                }
            }
        }

        throw new BusinessException('TOPUP_CREATE_FAILED', 'Gagal membuat tiket top-up manual. Silakan coba lagi.');
    }

    /**
     * Unggah bukti transfer untuk top-up manual (disimpan di private storage).
     */
    public function uploadProof(TopupRequest $topup, UploadedFile $file): TopupRequest
    {
        if (! $topup->isManualTransfer()) {
            throw new BusinessException('TOPUP_NOT_MANUAL', 'Upload bukti transfer hanya berlaku untuk top-up manual.');
        }

        if (! $topup->canUploadProof(now())) {
            throw new BusinessException('TOPUP_PROOF_CLOSED', 'Bukti transfer sudah tercatat atau tiket sudah diputuskan.');
        }

        $disk = Storage::disk('local');
        $path = $disk->putFile("topup-proofs/{$topup->user_id}", $file);
        if ($path === false) {
            throw new BusinessException('TOPUP_PROOF_STORE_FAILED', 'Bukti transfer gagal disimpan. Silakan coba lagi.');
        }

        try {
            [$updated, $oldPath] = DB::transaction(function () use ($topup, $path) {
                $locked = TopupRequest::query()->lockForUpdate()->findOrFail($topup->id);
                $now = now();
                if (! $locked->canUploadProof($now)) {
                    throw new BusinessException('TOPUP_PROOF_CLOSED', 'Bukti transfer sudah tercatat atau tiket sudah diputuskan.');
                }

                $oldPath = $locked->proof_path;
                $locked->update(['proof_path' => $path, 'proof_uploaded_at' => $now]);

                return [$locked, $oldPath];
            });
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $path) {
            $disk->delete($oldPath);
        }

        return $updated;
    }

    /**
     * Tandai top-up sebagai dibayar dan kreditkan saldo ke wallet.
     * Operasi ini idempoten dan mengamankan row lock via database transaction.
     */
    public function markAsPaid(TopupRequest $topup, ?string $note = null): TopupRequest
    {
        return DB::transaction(function () use ($topup, $note) {
            /** @var TopupRequest $lockedTopup */
            $lockedTopup = TopupRequest::where('id', $topup->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Jika sudah berstatus paid, jangan kreditkan ulang (idempotent)
            if ($lockedTopup->isPaid()) {
                return $lockedTopup;
            }

            // Guard: top-up yang sudah failed/expired tidak boleh dikreditkan otomatis
            if (! $lockedTopup->isPending()) {
                return $lockedTopup;
            }

            // Tambah saldo ke wallet user via WalletService
            $this->walletService->credit(
                $lockedTopup->user,
                $lockedTopup->amount_cents,
                WalletMutation::REF_TOPUP,
                $lockedTopup->id,
                $note ?? 'Top-up saldo dompet'
            );

            $lockedTopup->update([
                'status' => TopupRequest::STATUS_PAID,
                'paid_at' => now(),
            ]);

            app(NotificationService::class)->notifyTopupPaid($lockedTopup);

            return $lockedTopup->fresh();
        });
    }

    /**
     * Konfirmasi transfer manual oleh admin.
     */
    public function confirmManual(TopupRequest $topup, User $admin): TopupRequest
    {
        return DB::transaction(function () use ($topup, $admin) {
            /** @var TopupRequest $lockedTopup */
            $lockedTopup = TopupRequest::where('id', $topup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTopup->isPaid()) {
                return $lockedTopup;
            }

            if (! $lockedTopup->isManualTransfer() || ! $lockedTopup->isPending()) {
                return $lockedTopup;
            }

            if ($lockedTopup->expires_at !== null) {
                throw new BusinessException('TOPUP_BANK_VERIFICATION_REQUIRED', 'Verifikasi mutasi bank melalui Finance.');
            }

            $this->walletService->credit(
                $lockedTopup->user,
                $lockedTopup->amount_cents,
                WalletMutation::REF_TOPUP,
                $lockedTopup->id,
                'Top-up saldo transfer manual dikonfirmasi oleh admin #'.$admin->id
            );

            $lockedTopup->update([
                'status' => TopupRequest::STATUS_PAID,
                'paid_at' => now(),
                'confirmed_by' => $admin->id,
                'confirmed_at' => now(),
            ]);

            app(NotificationService::class)->notifyTopupPaid($lockedTopup);

            return $lockedTopup->fresh();
        });
    }

    /**
     * Tangani notifikasi webhook callback dari payment gateway.
     */
    public function handleWebhook(string $gateway, array $payload, string $signature): TopupRequest
    {
        $driver = $this->getDriver($gateway);

        if (! $driver->verifyWebhook($payload, $signature)) {
            throw new InvalidWebhookSignatureException;
        }

        $gatewayRef = $driver->parseWebhookRef($payload);

        /** @var TopupRequest|null $topup */
        $topup = TopupRequest::where('gateway_ref', $gatewayRef)->first();

        if (! $topup) {
            throw new TopupNotFoundException("Permintaan top-up dengan referensi {$gatewayRef} tidak ditemukan");
        }

        $status = $driver->parseWebhookStatus($payload);

        if ($status === 'paid') {
            return $this->markAsPaid($topup, 'Top-up saldo via '.ucfirst($gateway));
        }

        if (in_array($status, ['failed', 'expired']) && $topup->isPending()) {
            $topup->update([
                'status' => $status,
                'gateway_payload' => array_merge($topup->gateway_payload ?? [], $payload),
            ]);
        }

        return $topup->fresh();
    }
}
