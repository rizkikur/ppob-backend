<?php

namespace App\Domain\Shared\Middleware;

use App\Domain\Shared\Http\ApiResponse;
use App\Domain\Transaction\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reserve each user's key before processing and commit it with the original response.
 */
class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! $key) {
            return ApiResponse::error(
                'IDEMPOTENCY_KEY_REQUIRED',
                'Header Idempotency-Key wajib diisi',
                422
            );
        }

        if (strlen($key) > 100) {
            return ApiResponse::error(
                'VALIDATION_ERROR',
                'Idempotency-Key tidak boleh lebih dari 100 karakter',
                422
            );
        }

        $userId = $request->user()?->id ?? Auth::id();
        $requestHash = hash('sha256', serialize([
            $request->method(),
            $request->route()->getActionName(),
            $this->sortInput($request->input()),
        ]));

        try {
            return DB::transaction(function () use ($request, $next, $userId, $key, $requestHash): Response {
                $inserted = IdempotencyKey::query()->insertOrIgnore([
                    'user_id' => $userId,
                    'key_value' => $key,
                    'endpoint' => $request->path(),
                    'request_hash' => $requestHash,
                    'response_code' => 0,
                    'response_body' => 'null',
                    'created_at' => now(),
                ]);

                $record = IdempotencyKey::query()
                    ->where('user_id', $userId)
                    ->where('key_value', $key)
                    ->firstOrFail();

                if ($inserted === 0) {
                    if ($record->request_hash !== null && $record->request_hash !== $requestHash) {
                        return ApiResponse::conflict(
                            'IDEMPOTENCY_PAYLOAD_MISMATCH',
                            'Idempotency-Key sudah digunakan untuk request yang berbeda'
                        );
                    }

                    return ApiResponse::conflict(
                        'IDEMPOTENCY_CONFLICT',
                        'Request dengan Idempotency-Key ini sudah pernah diproses',
                        $record->request_hash === null ? null : $record->response_body
                    );
                }

                $response = $next($request);
                if (! $response->isSuccessful()) {
                    throw new HttpResponseException($response);
                }

                $content = $response->getContent();
                $record->update([
                    'response_code' => $response->getStatusCode(),
                    'response_body' => json_decode((string) $content, true) ?? $content,
                ]);

                return $response;
            });
        } catch (HttpResponseException $exception) {
            return $exception->getResponse();
        }
    }

    private function sortInput(array $input): array
    {
        if (! array_is_list($input)) {
            ksort($input, SORT_STRING);
        }

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->sortInput($value);
            }
        }

        return $input;
    }
}
