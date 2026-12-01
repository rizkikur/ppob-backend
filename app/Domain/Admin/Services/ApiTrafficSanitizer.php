<?php

namespace App\Domain\Admin\Services;

class ApiTrafficSanitizer
{
    /**
     * Max payload byte size before truncation (64KB).
     */
    public const MAX_PAYLOAD_BYTES = 65536;

    /**
     * Keys to sanitize across arrays, case-insensitively.
     *
     * @var array<string>
     */
    protected static array $sensitiveKeys = [
        'password',
        'password_confirmation',
        'current_password',
        'pin',
        'current_pin',
        'new_pin',
        'confirm_pin',
        'otp',
        'otp_code',
        'code',
        'token',
        'access_token',
        'refresh_token',
        'remember_token',
        'secret',
        'api_secret',
        'secret_key',
        'api_key',
        'private_key',
        'authorization',
        'x-pin-token',
        'signature',
        'x-signature',
        'x-partner-secret',
        'x-api-key',
        'cvv',
        'card_number',
    ];

    /**
     * Sensitive headers to redact.
     *
     * @var array<string>
     */
    protected static array $sensitiveHeaders = [
        'authorization',
        'x-pin-token',
        'x-signature',
        'x-partner-secret',
        'x-api-key',
        'cookie',
        'set-cookie',
    ];

    /**
     * Sanitize an associative array or array structure recursively.
     */
    public static function sanitizeArray(mixed $data): mixed
    {
        if ($data instanceof \stdClass) {
            $data = (array) $data;
        }

        if (! is_array($data)) {
            return $data;
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (self::isSensitiveKey($lowerKey)) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value) || $value instanceof \stdClass) {
                $sanitized[$key] = self::sanitizeArray($value);
            } elseif (is_string($value) && strlen($value) > self::MAX_PAYLOAD_BYTES) {
                $sanitized[$key] = substr($value, 0, self::MAX_PAYLOAD_BYTES).'... [TRUNCATED >64KB]';
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize HTTP headers array.
     *
     * @param  array<string, array<string>|string>  $headers
     * @return array<string, mixed>
     */
    public static function sanitizeHeaders(array $headers): array
    {
        $sanitized = [];

        foreach ($headers as $name => $values) {
            $lowerName = strtolower((string) $name);
            $flatValue = is_array($values) ? implode(', ', $values) : (string) $values;

            if (in_array($lowerName, self::$sensitiveHeaders, true)) {
                // If it's Bearer token in Authorization, mask the token part
                if ($lowerName === 'authorization' && str_starts_with(strtolower($flatValue), 'bearer ')) {
                    $sanitized[$name] = 'Bearer [REDACTED]';
                } else {
                    $sanitized[$name] = '[REDACTED]';
                }
            } else {
                $sanitized[$name] = $flatValue;
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize raw string or JSON body.
     */
    public static function sanitizePayload(mixed $body): mixed
    {
        if (empty($body)) {
            return null;
        }

        if (is_array($body)) {
            return self::sanitizeArray($body);
        }

        if (is_string($body)) {
            // Check if string is valid JSON
            $trimmed = trim($body);
            if ((str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}')) ||
                (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']'))) {
                $decoded = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return self::sanitizeArray($decoded);
                }
            }

            // Non-JSON string: check max size
            if (strlen($body) > self::MAX_PAYLOAD_BYTES) {
                return substr($body, 0, self::MAX_PAYLOAD_BYTES)."\n... [TRUNCATED >64KB]";
            }

            return $body;
        }

        return $body;
    }

    /**
     * Determine if a given key is considered sensitive.
     */
    protected static function isSensitiveKey(string $key): bool
    {
        foreach (self::$sensitiveKeys as $pattern) {
            if ($key === $pattern || ($pattern !== 'code' && str_contains($key, $pattern))) {
                return true;
            }
        }

        return false;
    }
}
