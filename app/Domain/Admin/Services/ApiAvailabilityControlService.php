<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\ApiAvailabilityControl;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApiAvailabilityControlService
{
    private const CACHE_PREFIX = 'api-availability-control:';

    /** @return array<string, array{label: string, description: string, group: string, is_enabled: bool}> */
    public function controls(): array
    {
        $registry = config('api_controls.controls', []);
        $stored = ApiAvailabilityControl::query()->pluck('is_enabled', 'key');

        foreach ($registry as $key => $control) {
            $registry[$key]['is_enabled'] = (bool) ($stored[$key] ?? true);
        }

        return $registry;
    }

    public function isEnabled(string $key): bool
    {
        if (! array_key_exists($key, config('api_controls.controls', []))) {
            return true;
        }

        return Cache::rememberForever(self::CACHE_PREFIX.$key, function () use ($key): bool {
            return (bool) (ApiAvailabilityControl::query()->where('key', $key)->value('is_enabled') ?? true);
        });
    }

    public function update(string $key, bool $isEnabled, Admin $admin, AdminAuditLogService $auditLog): void
    {
        $registry = config('api_controls.controls', []);
        if (! isset($registry[$key])) {
            throw new InvalidArgumentException('Unknown API availability control key.');
        }

        $control = DB::transaction(function () use ($key, $isEnabled, $admin, $auditLog): ApiAvailabilityControl {
            $control = ApiAvailabilityControl::query()->firstOrNew(['key' => $key]);
            $wasEnabled = $control->exists ? $control->is_enabled : true;
            $control->fill([
                'is_enabled' => $isEnabled,
                'changed_by_admin_id' => $admin->id,
            ]);
            $control->save();

            $auditLog->log(
                admin: $admin,
                action: 'system.api_availability_updated',
                target: $control,
                changes: ['key' => $key, 'from' => $wasEnabled, 'to' => $isEnabled],
            );

            return $control;
        });

        Cache::forever(self::CACHE_PREFIX.$key, $control->is_enabled);
    }

    /** @return list<string> */
    public function applicableControls(string $path): array
    {
        $normalizedPath = preg_replace('#^api/v1/#', '', trim($path, '/')) ?? trim($path, '/');
        $normalizedPath = preg_replace('#^api/#', '', $normalizedPath) ?? $normalizedPath;

        if ($this->isWebhookPath($normalizedPath)) {
            return ['webhooks'];
        }

        if (str_starts_with($normalizedPath, 'partner/')) {
            $endpointControl = match (true) {
                str_starts_with($normalizedPath, 'partner/balance') => 'partner.balance',
                str_starts_with($normalizedPath, 'partner/products') => 'partner.catalog',
                str_starts_with($normalizedPath, 'partner/transactions') => 'partner.transactions',
                default => null,
            };

            return array_values(array_filter(['partner', $endpointControl]));
        }

        $endpointControl = match (true) {
            str_starts_with($normalizedPath, 'auth/'), str_starts_with($normalizedPath, 'security/') => 'app.auth',
            str_starts_with($normalizedPath, 'wallet/') || $normalizedPath === 'wallet' => 'app.wallet',
            str_starts_with($normalizedPath, 'products/'), $normalizedPath === 'products', $normalizedPath === 'inquiry' => 'app.catalog',
            str_starts_with($normalizedPath, 'transactions/') || $normalizedPath === 'transactions' => 'app.transactions',
            default => 'app.account',
        };

        return ['app', $endpointControl];
    }

    private function isWebhookPath(string $path): bool
    {
        return in_array($path, ['ppob/callback', 'wallet/callback'], true)
            || str_starts_with($path, 'callback/')
            || str_starts_with($path, 'api/callback/');
    }
}
