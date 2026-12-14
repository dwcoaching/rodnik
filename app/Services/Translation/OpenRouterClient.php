<?php

declare(strict_types=1);

namespace App\Services\Translation;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class OpenRouterClient
{
    /**
     * Send a chat completion request.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> The decoded response body.
     *
     * @throws TranslationFailed
     */
    public function chat(array $payload): array
    {
        $key = config('services.openrouter.key');

        if (! is_string($key) || $key === '') {
            throw new TranslationFailed('The OpenRouter API key is not configured.', retryable: false);
        }

        try {
            $response = Http::baseUrl(mb_rtrim((string) config('services.openrouter.base_uri'), '/'))
                ->withToken($key)
                ->withOptions(array_filter(['proxy' => config('services.openrouter.proxy')]))
                ->connectTimeout(10)
                ->timeout((int) config('translation.request_timeout'))
                ->acceptJson()
                ->asJson()
                ->post('/chat/completions', $payload);
        } catch (ConnectionException $exception) {
            throw new TranslationFailed('OpenRouter could not be reached: '.$exception->getMessage(), retryable: true, previous: $exception);
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        // A failure during generation arrives with status 200 and an error in the body.
        $error = $body['error'] ?? $body['choices'][0]['error'] ?? null;

        if ($response->successful() && $error === null) {
            return $body;
        }

        $status = $response->successful() ? (int) ($error['code'] ?? 502) : $response->status();
        $message = is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : 'no error message';
        $retryAfter = $response->header('Retry-After');

        throw new TranslationFailed(
            "OpenRouter answered {$status}: {$message}",
            retryable: in_array($status, [408, 409, 425, 429], true) || $status >= 500,
            retryAfter: is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null,
        );
    }
}
