<?php

namespace App\Domain\Shared\Services;

class ReferenceGenerator
{
    /**
     * Batas panjang maksimal ID referensi ke gateway supplier dan perbankan.
     */
    public const MAX_LENGTH = 20;

    public static int $sequence = 0;

    /**
     * Generate 16-digit fintech numeric reference number.
     * Format: YYMMDD (6 digits) + 10 digits cryptographically secure random number.
     * Example: '261110' + '8492019482' = '2611108492019482'
     */
    public static function generateTransactionReference(?\DateTimeInterface $date = null): string
    {
        $prefix = ($date ?? now())->format('ymd');
        $random = (string) random_int(1000000000, 9999999999);

        return $prefix.$random;
    }

    /**
     * Generate ID referensi transaksi yang unik dengan panjang maksimal 20 karakter.
     *
     * @param  string  $prefix  Prefix alfanumerik (misal: 'TRX', 'PLN', 'TS', 'ML')
     * @param  bool  $numericOnly  Jika true, menghasilkan 20 digit angka murni (misal untuk SNAP BI / perbankan)
     * @return string ID transaksi dengan panjang maksimal 20 karakter
     */
    public static function generate(string $prefix = 'TRX', bool $numericOnly = false): string
    {
        // Monotonic sequence counter (0000 s/d 9999)
        self::$sequence = (self::$sequence + 1) % 10000;
        $seq = sprintf('%04d', self::$sequence);

        if ($numericOnly) {
            // 20 digit angka: 16-digit mikrodetik + 4-digit sequence counter
            $microDigits = sprintf('%016d', (int) (microtime(true) * 1000000));
            $microDigits = substr($microDigits, -16);

            return $microDigits.$seq;
        }

        $cleanPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix));
        $prefixLen = min(strlen($cleanPrefix), 3);
        $cleanPrefix = substr($cleanPrefix, 0, $prefixLen);

        // Alokasikan sisa slot untuk timestamp mikrodetik
        $timeDigitsNeeded = self::MAX_LENGTH - strlen($cleanPrefix) - strlen($seq);
        $microInt = (string) (int) (microtime(true) * 1000000);
        $timeStr = substr($microInt, -$timeDigitsNeeded);
        $timeStr = str_pad($timeStr, $timeDigitsNeeded, '0', STR_PAD_LEFT);

        return $cleanPrefix.$timeStr.$seq;
    }

    /**
     * Pastikan sembarang string ref_id aman (<= 20 karakter) dan unik.
     * - Jika input sudah <= 20 karakter, kembalikan apa adanya.
     * - Jika melebihi 20 karakter (misal UUID 36 char atau idempotency key panjang),
     *   normalisasi otomatis menjadi <= 20 karakter unik.
     */
    public static function ensureValid(?string $rawRef = null, string $fallbackPrefix = 'TRX'): string
    {
        if ($rawRef !== null && $rawRef !== '') {
            $trimmed = trim($rawRef);
            if (strlen($trimmed) <= self::MAX_LENGTH) {
                return $trimmed;
            }

            // Jika > 20 karakter (misal UUID 36 char), gunakan 3 karakter pertama sebagai prefix
            $prefix = substr(preg_replace('/[^A-Za-z0-9]/', '', $trimmed), 0, 3);

            return self::generate($prefix !== '' ? $prefix : $fallbackPrefix);
        }

        return self::generate($fallbackPrefix);
    }
}
