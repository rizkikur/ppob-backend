<?php

namespace App\Domain\Auth\Http\Controllers;

use App\Domain\Auth\Exceptions\UserAlreadyExistsException;
use App\Domain\Auth\Http\Requests\LogoutRequest;
use App\Domain\Auth\Http\Requests\OtpVerifyRequest;
use App\Domain\Auth\Http\Requests\RegisterRequest;
use App\Domain\Auth\Http\Requests\SendOtpRequest;
use App\Domain\Auth\Http\Requests\UpdateProfileRequest;
use App\Domain\Auth\Http\Requests\VerifyOtpRequest;
use App\Domain\Auth\Http\Resources\TokenResource;
use App\Domain\Auth\Http\Resources\UserResource;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\AuthService;
use App\Domain\Auth\Services\EmailVerificationService;
use App\Domain\Shared\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Controller autentikasi — OTP, register, verify, login, logout, me.
 *
 * Routes (sesuai spec Phase 1):
 *   POST /auth/otp            → sendOtp       (register atau login)
 *   POST /auth/register       → register      (daftar user baru)
 *   POST /auth/verify-register→ verifyRegister (verifikasi OTP registrasi → token)
 *   POST /auth/login          → login         (verifikasi OTP login → token)
 *   POST /auth/logout         → logout        (revoke token, requires auth)
 *   GET  /auth/me             → me            (data user, requires auth)
 *
 * Semua response menggunakan metode dari ApiController (bukan response()->json() mentah).
 */
class AuthController extends ApiController
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    /**
     * POST /auth/otp
     * Kirim OTP untuk register atau login.
     */
    public function sendOtp(SendOtpRequest $request): JsonResponse
    {
        $data = $request->validated();
        $phone = $data['phone'];
        $purpose = $data['purpose'] ?? $data['type'] ?? 'login';

        if ($purpose === 'register') {
            $registeredUser = User::where('phone', $phone)->first();
            if ($registeredUser && ($registeredUser->is_verified || ! $registeredUser->is_active)) {
                throw new UserAlreadyExistsException;
            }
            $this->authService->getOtpService()->send($phone, 'register', $registeredUser?->name);
        } else {
            // Untuk login: pastikan user ada dan aktif
            $this->authService->requestLoginOtp($phone);
        }

        return $this->success(['message' => 'OTP telah dikirim.']);
    }

    /**
     * POST /auth/register
     * Daftar user baru + kirim OTP verifikasi.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());

        return $this->created([
            'message' => 'Akun berhasil dibuat. OTP telah dikirim ke WhatsApp Anda.',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * POST /auth/verify-register
     * Verifikasi OTP registrasi → dapat Sanctum token.
     */
    public function verifyRegister(VerifyOtpRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->authService->verifyRegistration($data['phone'], $data['code']);

        return $this->success(new TokenResource($result));
    }

    /**
     * POST /auth/login
     * Login: verifikasi OTP → dapat Sanctum token.
     */
    public function login(VerifyOtpRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->authService->login($data['phone'], $data['code']);

        return $this->success(new TokenResource($result));
    }

    /**
     * POST /auth/otp/verify (OpenAPI compatibility)
     */
    public function otpVerify(OtpVerifyRequest $request): JsonResponse
    {
        $data = $request->validated();

        $type = $data['type'] ?? 'login';
        if ($type === 'register') {
            $result = $this->authService->verifyRegistration($data['phone'], $data['code']);
        } else {
            $result = $this->authService->login($data['phone'], $data['code']);
        }

        return $this->success(new TokenResource($result));
    }

    /**
     * POST /auth/logout
     * Revoke token yang sedang digunakan.
     */
    public function logout(LogoutRequest $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return $this->noContent();
    }

    /**
     * GET /auth/me
     * Data user yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('tier')));
    }

    /**
     * PUT /auth/profile
     * Perbarui data profil user (nama & email).
     */
    public function updateProfile(UpdateProfileRequest $request, EmailVerificationService $emailVerificationService): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $oldEmail = mb_strtolower(trim((string) $user->email));
        $newEmail = array_key_exists('email', $validated)
            ? mb_strtolower(trim((string) $validated['email']))
            : $oldEmail;
        $emailChanged = array_key_exists('email', $validated) && $newEmail !== $oldEmail;

        if ($emailChanged) {
            $validated['email_verified_at'] = null;
        }

        $user->update($validated);
        $user = $user->fresh(['tier']);

        $message = 'Profil berhasil diperbarui';
        if ($emailChanged && $newEmail !== '') {
            try {
                $emailVerificationService->sendCode($user);
                $message = 'Profil diperbarui. Kode verifikasi 6 digit telah dikirim ke email Anda.';
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim kode verifikasi email saat update profil', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
                $message = 'Profil diperbarui, namun email verifikasi gagal dikirim. Silakan coba kirim ulang.';
            }
        }

        return $this->success(
            new UserResource($user),
            $message
        );
    }

    /**
     * POST /auth/email/send-verification
     * Kirim ulang kode verifikasi 6 digit ke email user.
     */
    public function sendEmailVerification(Request $request, EmailVerificationService $emailVerificationService): JsonResponse
    {
        $emailVerificationService->sendCode($request->user());

        return $this->success(
            null,
            'Kode verifikasi 6 digit telah dikirim ke email Anda.'
        );
    }

    /**
     * POST /auth/email/verify
     * Verifikasi alamat email dengan kode OTP 6 digit.
     */
    public function verifyEmail(Request $request, EmailVerificationService $emailVerificationService): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ], [
            'code.required' => 'Kode verifikasi wajib diisi.',
            'code.digits' => 'Kode verifikasi harus 6 digit angka.',
        ]);

        $user = $emailVerificationService->verifyCode($request->user(), $validated['code']);

        return $this->success(
            new UserResource($user),
            'Email berhasil diverifikasi.'
        );
    }

    /**
     * POST /auth/fcm-token
     * Daftarkan atau perbarui device push notification token (FCM).
     */
    public function updateFcmToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'max:255'],
        ]);

        $request->user()->update([
            'fcm_token' => $validated['fcm_token'],
        ]);

        return $this->success([
            'fcm_token' => $validated['fcm_token'],
        ], 'Token notifikasi berhasil didaftarkan');
    }
}
