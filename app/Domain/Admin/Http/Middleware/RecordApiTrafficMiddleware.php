<?php

namespace App\Domain\Admin\Http\Middleware;

use App\Domain\Admin\Models\ApiTrafficLog;
use App\Domain\Admin\Services\ApiTrafficSanitizer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordApiTrafficMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);

        // Ensure X-Request-Id exists
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        $request->headers->set('X-Request-Id', $requestId);

        $response = null;
        $errorMessage = null;

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $errorMessage = $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
            throw $e;
        } finally {
            $durationMs = (int) max(1, round((microtime(true) - $startTime) * 1000));
            $this->recordTraffic($request, $response, $requestId, $durationMs, $errorMessage);
        }

        if ($response !== null && method_exists($response, 'headers') && !$response->headers->has('X-Request-Id')) {
            $response->headers->set('X-Request-Id', $requestId);
        }

        return $response;
    }

    /**
     * Dispatch the log recording after the HTTP response has been sent to the client.
     */
    protected function recordTraffic(
        Request $request,
        ?Response $response,
        string $requestId,
        int $durationMs,
        ?string $errorMessage = null
    ): void {
        try {
            // Attach X-Request-Id to response header if response object is available
            if ($response !== null && method_exists($response, 'headers') && !$response->headers->has('X-Request-Id')) {
                $response->headers->set('X-Request-Id', $requestId);
            }

            // Resolve client metadata
            $clientInfo = $this->resolveClientInfo($request);

            // Capture and sanitize request payload
            $requestBody = $this->extractRequestBody($request);
            $requestHeaders = ApiTrafficSanitizer::sanitizeHeaders($request->headers->all());

            // Capture and sanitize response payload
            $httpStatus = $response ? $response->getStatusCode() : 500;
            $responseHeaders = $response ? ApiTrafficSanitizer::sanitizeHeaders($response->headers->all()) : [];
            $responseBody = $response ? $this->extractResponseBody($response) : null;

            $route = $request->route();
            $routeName = $route ? $route->getName() : null;

            $logData = [
                'request_id' => $requestId,
                'client_type' => $clientInfo['type'],
                'client_id' => $clientInfo['id'],
                'client_name' => $clientInfo['name'],
                'ip_address' => (string) $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'method' => strtoupper($request->method()),
                'endpoint' => '/' . ltrim($request->path(), '/'),
                'route_name' => $routeName,
                'http_status' => $httpStatus,
                'response_time_ms' => $durationMs,
                'request_headers' => $requestHeaders,
                'request_body' => $requestBody,
                'response_headers' => $responseHeaders,
                'response_body' => $responseBody,
                'error_message' => $errorMessage,
                'created_at' => now(),
            ];

            // Record asynchronously after response is sent (zero latency added)
            dispatch(function () use ($logData) {
                try {
                    ApiTrafficLog::create($logData);
                } catch (\Throwable $dbException) {
                    Log::warning('ApiTrafficLog insertion failed: ' . $dbException->getMessage(), [
                        'request_id' => $logData['request_id'] ?? null,
                    ]);
                }
            })->afterResponse();
        } catch (\Throwable $e) {
            // Never let logging crashes affect the API response
            Log::warning('RecordApiTrafficMiddleware error: ' . $e->getMessage());
        }
    }

    /**
     * Resolve caller identity (mobile user, b2b partner, vendor callback, public guest).
     *
     * @return array{type: string, id: string|null, name: string|null}
     */
    protected function resolveClientInfo(Request $request): array
    {
        // 1. Check authenticated user (Mobile App Sanctum or Web session)
        $user = $request->user('sanctum') ?? $request->user();
        if ($user) {
            return [
                'type' => 'mobile_user',
                'id' => (string) ($user->id ?? ''),
                'name' => $user->name ?? $user->phone ?? $user->email ?? 'User #' . $user->id,
            ];
        }

        // 2. Check B2B Partner attribute
        $partner = $request->attributes->get('partner');
        if ($partner) {
            return [
                'type' => 'b2b_partner',
                'id' => (string) ($partner->id ?? ''),
                'name' => $partner->name ?? 'Partner #' . $partner->id,
            ];
        }

        // Check if path is under partner/ but unauthenticated
        if (str_starts_with($request->path(), 'partner')) {
            return [
                'type' => 'b2b_partner',
                'id' => null,
                'name' => 'Unauthenticated Partner',
            ];
        }

        // 3. Check Vendor Callback / Webhook routes
        if (str_contains($request->path(), 'callback') || str_contains($request->path(), 'webhook')) {
            return [
                'type' => 'vendor_callback',
                'id' => null,
                'name' => 'Supplier / Vendor Webhook',
            ];
        }

        // 4. Default: Public Guest
        return [
            'type' => 'public_guest',
            'id' => null,
            'name' => 'Guest / Public API',
        ];
    }

    /**
     * Safely extract and sanitize request body.
     */
    protected function extractRequestBody(Request $request): mixed
    {
        $all = $request->all();
        if (!empty($all)) {
            return ApiTrafficSanitizer::sanitizePayload($all);
        }

        $raw = $request->getContent();
        if (!empty($raw)) {
            return ApiTrafficSanitizer::sanitizePayload($raw);
        }

        return null;
    }

    /**
     * Safely extract and sanitize response body.
     */
    protected function extractResponseBody(Response $response): mixed
    {
        $content = $response->getContent();
        if (empty($content)) {
            return null;
        }

        return ApiTrafficSanitizer::sanitizePayload($content);
    }
}
