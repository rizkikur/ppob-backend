<?php

namespace App\Domain\Auth\Drivers;

use App\Domain\Auth\Contracts\OtpDriverInterface;
use App\Domain\Auth\Exceptions\OtpDeliveryException;
use Illuminate\Support\Facades\Http;

/**
 * Driver OTP via Fonnte WhatsApp API.
 *
 * Dokumentasi Fonnte: https://fonnte.com/api
 * Konfigurasi di config/ppob.php → otp.fonnte_token
 *
 * HTTP POST ke https://api.fonnte.com/send
 * Header: Authorization: {token}
 * Body: target, message
 */
class FonnteOtpDriver implements OtpDriverInterface
{
    private string $token;

    private string $apiUrl;

    public function __construct()
    {
        $this->token = (string) (config('ppob.otp.fonnte_token') ?? config('ppob.otp.fonnte.token') ?? '');
        $this->apiUrl = (string) (config('ppob.otp.fonnte.api_url') ?? 'https://api.fonnte.com/send');
    }

    /**
     * {@inheritDoc}
     *
     * @throws OtpDeliveryException jika HTTP gagal atau response tidak sukses
     */
    public function send(string $phone, string $code): void
    {
        $message = "Kode OTP Anda: {$code}. Berlaku 5 menit.";

        try {
            $response = Http::timeout(10)->withHeaders([
                'Authorization' => $this->token,
            ])->post($this->apiUrl, [
                'target' => $phone,
                'message' => $message,
            ]);

            if (! $response->successful()) {
                throw new OtpDeliveryException(reason: 'http_error', providerStatus: $response->status());
            }

            $data = $response->json();

            // Fonnte mengembalikan status=true jika berhasil
            if (! isset($data['status']) || $data['status'] !== true) {
                throw new OtpDeliveryException(reason: 'provider_rejected', providerStatus: $response->status());
            }
        } catch (OtpDeliveryException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new OtpDeliveryException(
                'Gagal terhubung ke layanan pengiriman OTP.',
                reason: 'transport_error',
            );
        }
    }
}
