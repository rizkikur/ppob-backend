<?php

namespace App\Domain\Favorite\Http\Controllers;

use App\Domain\Favorite\Http\Resources\FavoriteResource;
use App\Domain\Favorite\Models\Favorite;
use App\Domain\Shared\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FavoriteController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'service' => ['sometimes', 'required', 'string', Rule::in(Favorite::SERVICES)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $userId = $request->user()->id;
        $paginator = Favorite::query()
            ->where('user_id', $userId)
            ->when(
                $filters['service'] ?? null,
                fn ($query, $service) => $query->where('service', $service)
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20));

        return $this->paginated($paginator, fn (Favorite $favorite) => new FavoriteResource($favorite));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', 'string', Rule::in(Favorite::SERVICES)],
            'label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'customer_number' => ['required', 'string', 'max:64'],
            'provider_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $identity = [
            'user_id' => $request->user()->id,
            'service' => $data['service'],
            'provider_code' => strtolower(trim((string) ($data['provider_code'] ?? ''))),
            'customer_number' => trim($data['customer_number']),
        ];

        $favorite = Favorite::query()->firstOrCreate(
            $identity,
            ['label' => $data['label'] ?? null]
        );

        if (! $favorite->wasRecentlyCreated) {
            return $this->conflict(
                'FAVORITE_ALREADY_EXISTS',
                'Nomor ini sudah tersimpan sebagai favorit untuk layanan tersebut.',
                new FavoriteResource($favorite)
            );
        }

        return $this->created(new FavoriteResource($favorite));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $userId = $request->user()->id;
        $favorite = Favorite::query()
            ->where('user_id', $userId)
            ->whereKey($id)
            ->firstOrFail();

        $data = $request->validate([
            'service' => ['sometimes', 'required', 'string', Rule::in(Favorite::SERVICES)],
            'label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'customer_number' => ['sometimes', 'required', 'string', 'max:64'],
            'provider_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $identity = [
            'service' => $data['service'] ?? $favorite->service,
            'provider_code' => array_key_exists('provider_code', $data)
                ? strtolower(trim((string) $data['provider_code']))
                : $favorite->provider_code,
            'customer_number' => array_key_exists('customer_number', $data)
                ? trim($data['customer_number'])
                : $favorite->customer_number,
        ];

        $duplicate = Favorite::query()
            ->where('user_id', $userId)
            ->where($identity)
            ->where('id', '<>', $favorite->id)
            ->first();

        if ($duplicate !== null) {
            return $this->conflict(
                'FAVORITE_ALREADY_EXISTS',
                'Nomor ini sudah tersimpan sebagai favorit untuk layanan tersebut.',
                new FavoriteResource($duplicate)
            );
        }

        $favorite->service = $identity['service'];
        $favorite->provider_code = $identity['provider_code'];
        $favorite->customer_number = $identity['customer_number'];

        if (array_key_exists('label', $data)) {
            $favorite->label = $data['label'];
        }

        $favorite->save();

        return $this->success(new FavoriteResource($favorite), 'Favorit berhasil diperbarui');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $favorite = Favorite::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->firstOrFail();

        $favorite->delete();

        return $this->noContent();
    }
}
