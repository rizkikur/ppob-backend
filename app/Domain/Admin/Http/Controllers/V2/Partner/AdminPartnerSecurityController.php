<?php

namespace App\Domain\Admin\Http\Controllers\V2\Partner;

use App\Domain\Admin\Http\Requests\AddIpWhitelistRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminPartnerManagementService;
use App\Domain\Partner\Models\Partner;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminPartnerSecurityController extends Controller
{
    public function __construct(
        protected AdminPartnerManagementService $partnerService
    ) {}

    /**
     * Rotate public API key for the partner.
     */
    public function rotateApiKey(Partner $partner, Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $newKey = $this->partnerService->rotateApiKey(
            partner: $partner,
            admin: $admin,
            reason: $request->input('reason')
        );

        return redirect()
            ->back()
            ->with('success', "API Key publik berhasil di-regenerasi: {$newKey}");
    }

    /**
     * Rotate API Secret (Stripe style One-Time Flash).
     */
    public function rotateApiSecret(Partner $partner, Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $plainSecret = $this->partnerService->rotateApiSecret(
            partner: $partner,
            admin: $admin,
            reason: $request->input('reason')
        );

        session()->flash('newly_generated_secret', $plainSecret);
        session()->flash('newly_generated_key', $partner->api_key);
        session()->flash('newly_generated_name', $partner->name);

        return redirect()
            ->back()
            ->with('success', 'API Secret berhasil di-rotate! Salin kunci rahasia baru ini sekarang.');
    }

    /** Rotate both API credentials and expose the secret once in the session. */
    public function rotateKeys(Partner $partner, Request $request): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $key = $this->partnerService->rotateApiKey($partner, $admin, $validated['reason'] ?? null);
        $secret = $this->partnerService->rotateApiSecret($partner, $admin, $validated['reason'] ?? null);
        session()->flash('newly_generated_secret', $secret);
        session()->flash('newly_generated_key', $key);
        session()->flash('newly_generated_name', $partner->name);

        return back()->with('success', 'API Key dan Secret berhasil dirotasi. Secret hanya ditampilkan pada halaman ini sekali.');
    }

    /** Replace a complete IP whitelist submitted by the V2 partner form. */
    public function updateIpWhitelist(Partner $partner, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'allowed_ips' => ['nullable', 'string', 'max:2000'],
        ]);
        $ips = array_values(array_unique(preg_split('/[\s,]+/', trim($validated['allowed_ips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));

        foreach ($ips as $ip) {
            if ($ip === '*') {
                continue;
            }
            if (str_contains($ip, '/')) {
                [$address, $bits] = explode('/', $ip, 2);
                $maxBits = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32 : 128;
                if (! filter_var($address, FILTER_VALIDATE_IP) || ! ctype_digit($bits) || (int) $bits > $maxBits) {
                    throw ValidationException::withMessages(['allowed_ips' => 'Isi alamat IP atau CIDR yang valid.']);
                }
            } elseif (! filter_var($ip, FILTER_VALIDATE_IP)) {
                throw ValidationException::withMessages(['allowed_ips' => 'Isi alamat IP atau CIDR yang valid.']);
            }
        }

        /** @var Admin $admin */
        $admin = auth('admin')->user();
        $this->partnerService->updateIpWhitelist($partner, $ips, $admin);

        return back()->with('success', 'IP whitelist mitra berhasil diperbarui.');
    }

    /**
     * Add IP or CIDR to partner whitelist.
     */
    public function addIp(Partner $partner, AddIpWhitelistRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $this->partnerService->addIpWhitelist(
            partner: $partner,
            ip: $request->validated('ip'),
            admin: $admin
        );

        return redirect()
            ->back()
            ->with('success', "Alamat IP {$request->validated('ip')} berhasil ditambahkan ke whitelist.");
    }

    /**
     * Remove IP from partner whitelist.
     */
    public function removeIp(Partner $partner, string $ip): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $this->partnerService->removeIpWhitelist(
            partner: $partner,
            ip: urldecode($ip),
            admin: $admin
        );

        return redirect()
            ->back()
            ->with('success', "Alamat IP {$ip} berhasil dihapus dari whitelist.");
    }
}
