<?php

namespace TranslationsClient\Commands\Concerns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

trait CallsTranslationManager
{
    protected function translationManager(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->connectTimeout((int) config('translations-client.connect_timeout', 10))
            ->timeout((int) config('translations-client.timeout', 300))
            ->retry(
                max(1, (int) config('translations-client.retries', 2)),
                1000,
                fn (\Throwable $exception): bool => $exception instanceof ConnectionException,
                throw: false,
            );
    }
}
