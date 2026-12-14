<?php

namespace App\Domain\Wallet\Http\Controllers;

use App\Domain\Shared\Http\ApiController;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Http\Requests\TopupRequestForm;
use App\Domain\Wallet\Http\Resources\TopupResource;
use App\Domain\Wallet\Models\ManualTopupDestination;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Services\TopupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TopupController extends ApiController
{
    public function __construct(
        private readonly TopupService $topupService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = TopupRequest::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate(15);

        return $this->paginated($paginator, fn ($t) => new TopupResource($t));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $topup = TopupRequest::query()
            ->where('user_id', $request->user()->id)
            ->find($id);

        if ($topup === null) {
            return $this->notFound('Top-up tidak ditemukan.');
        }

        return $this->success(new TopupResource($topup));
    }

    public function topup(TopupRequestForm $request): JsonResponse
    {
        $amount = Money::fromCents($request->integer('amount'));
        $method = $request->string('method')->toString();
        $gateway = $request->input('payment_gateway');
        $idempotencyKey = $request->header('Idempotency-Key');

        $topup = $this->topupService->createTopup(
            $request->user(),
            $amount,
            $method,
            $gateway,
            $idempotencyKey
        );

        return $this->created(new TopupResource($topup));
    }

    /**
     * POST /wallet/topup/{id}/proof — Unggah bukti transfer manual.
     */
    public function uploadProof(Request $request, int $id): JsonResponse
    {
        $topup = TopupRequest::query()
            ->where('user_id', $request->user()->id)
            ->find($id);

        if ($topup === null) {
            return $this->notFound('Top-up tidak ditemukan.');
        }

        $validated = $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $updated = $this->topupService->uploadProof($topup, $validated['proof']);

        return $this->success(new TopupResource($updated));
    }

    /**
     * GET /wallet/channels — Daftar metode/channel pembayaran top-up aktif.
     */
    public function channels(): JsonResponse
    {
        $destinations = Cache::rememberForever('manual_topup_destinations_active', function () {
            return ManualTopupDestination::query()
                ->where('is_active', true)
                ->orderBy('bank_name')
                ->get(['id', 'bank_name', 'account_number', 'account_name'])
                ->map(fn (ManualTopupDestination $dest) => [
                    'id' => $dest->id,
                    'bank_name' => $dest->bank_name,
                    'account_number' => $dest->account_number,
                    'account_name' => $dest->account_name,
                ])
                ->all();
        });
        $channels = [
            [
                'group' => 'Virtual Account',
                'items' => [
                    [
                        'code' => 'bca_va',
                        'name' => 'BCA Virtual Account',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 1000000,
                        'max_amount_cents' => 2000000000,
                        'fee_cents' => 250000,
                        'fee_display' => 'Rp 2.500',
                        'fee_type' => 'flat',
                        'is_active' => true,
                    ],
                    [
                        'code' => 'mandiri_va',
                        'name' => 'Mandiri Virtual Account',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 1000000,
                        'max_amount_cents' => 2000000000,
                        'fee_cents' => 250000,
                        'fee_display' => 'Rp 2.500',
                        'fee_type' => 'flat',
                        'is_active' => true,
                    ],
                    [
                        'code' => 'bni_va',
                        'name' => 'BNI Virtual Account',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 1000000,
                        'max_amount_cents' => 2000000000,
                        'fee_cents' => 250000,
                        'fee_display' => 'Rp 2.500',
                        'fee_type' => 'flat',
                        'is_active' => true,
                    ],
                    [
                        'code' => 'bri_va',
                        'name' => 'BRI Virtual Account',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 1000000,
                        'max_amount_cents' => 2000000000,
                        'fee_cents' => 250000,
                        'fee_display' => 'Rp 2.500',
                        'fee_type' => 'flat',
                        'is_active' => true,
                    ],
                ],
            ],
            [
                'group' => 'QRIS & E-Wallet',
                'items' => [
                    [
                        'code' => 'qris',
                        'name' => 'QRIS Instant (Semua E-Wallet & M-Banking)',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 500000,
                        'max_amount_cents' => 500000000,
                        'fee_cents' => 0,
                        'fee_display' => '0.7%',
                        'fee_type' => 'percentage',
                        'is_active' => true,
                    ],
                    [
                        'code' => 'gopay',
                        'name' => 'GoPay',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 1000000,
                        'max_amount_cents' => 200000000,
                        'fee_cents' => 0,
                        'fee_display' => '1.5%',
                        'fee_type' => 'percentage',
                        'is_active' => true,
                    ],
                    [
                        'code' => 'shopeepay',
                        'name' => 'ShopeePay',
                        'method' => 'payment_gateway',
                        'payment_gateway' => 'midtrans',
                        'min_amount_cents' => 1000000,
                        'max_amount_cents' => 200000000,
                        'fee_cents' => 0,
                        'fee_display' => '1.5%',
                        'fee_type' => 'percentage',
                        'is_active' => true,
                    ],
                ],
            ],
            [
                'group' => 'Transfer Bank Manual',
                'items' => collect($destinations)->map(fn (array $dest) => [
                    'code' => 'manual_'.strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $dest['bank_name'])).'_'.$dest['id'],
                    'name' => 'Transfer '.$dest['bank_name'].' (Konfirmasi Manual)',
                    'method' => 'manual_transfer',
                    'payment_gateway' => null,
                    'destination_id' => $dest['id'],
                    'bank_name' => $dest['bank_name'],
                    'account_number' => $dest['account_number'],
                    'account_name' => $dest['account_name'],
                    'min_amount_cents' => 5000000,
                    'max_amount_cents' => 10000000000,
                    'fee_cents' => 0,
                    'fee_display' => 'Gratis',
                    'fee_type' => 'flat',
                    'is_active' => true,
                ])->values()->all(),
            ],
        ];

        return $this->success($channels, 'Daftar metode pembayaran berhasil dimuat');
    }
}
