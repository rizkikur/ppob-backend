<?php

namespace App\Domain\Admin\Http\Controllers\Security;

use App\Domain\Admin\Http\Requests\ConfirmAdminPasswordRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ConfirmPasswordController extends Controller
{
    private function isV2Context(): bool
    {
        foreach ([(string) session('url.intended', ''), (string) url()->previous()] as $url) {
            $path = (string) parse_url($url, PHP_URL_PATH);
            if ($path !== '' && (str_contains($path, '/v2/') || str_ends_with($path, '/v2'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Show password confirmation prompt.
     */
    public function showConfirmForm(): View
    {
        if ($this->isV2Context() && view()->exists('admin.v2.auth.confirm-password')) {
            return view('admin.v2.auth.confirm-password');
        }

        return view('admin.auth.confirm-password');
    }

    /**
     * Confirm password and set session timestamp.
     */
    public function confirm(ConfirmAdminPasswordRequest $request): RedirectResponse
    {
        $isV2 = $this->isV2Context();
        $request->session()->put('auth.password_confirmed_at', time());

        $fallback = $isV2
            ? route('admin.v2.dashboard')
            : route('admin.dashboard');

        return redirect()->intended($fallback);
    }
}
