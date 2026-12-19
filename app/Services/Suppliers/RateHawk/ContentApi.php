<?php

namespace App\Services\Suppliers\RateHawk;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ContentApi
{
    private const MAX_BYTES = 4 * 1024 * 1024;

    public function filters(): array
    {
        return $this->request('filter_values');
    }

    public function ids(array $filters): array
    {
        return $this->request('hotel_ids_by_filter/', $filters)['hids']
            ?? throw new RuntimeException('Missing hotel IDs.');
    }

    public function hotels(array $hids, string $language): array
    {
        return $this->request('hotel_content_by_ids/', compact('hids', 'language'));
    }

    private function request(string $endpoint, ?array $payload = null): array
    {
        $environment = config('etg_content.environment');
        $url = config("services.ratehawk.{$environment}_url").'/api/content/v1/'.$endpoint;
        $pacing = DB::table('rt_etg_request_pacing')->where('environment', $environment);
        for ($attempt = 0; $attempt <= config('etg_content.retries'); $attempt++) {
            $wait = (int) (clone $pacing)->value('next_ms') - $this->milliseconds();
            if ($wait > 60000) {
                throw new RuntimeException('Supplier pacing requires a later run.');
            }
            if ($wait > 0) {
                usleep($wait * 1000);
            }
            $next = $this->milliseconds() + (int) config('etg_content.interval_ms');
            DB::table('rt_etg_request_pacing')->upsert(['environment' => $environment, 'next_ms' => $next],
                ['environment'], ['next_ms']);
            $http = Http::withBasicAuth(config('etg_content.key_id'), config('etg_content.api_key'))
                ->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->withOptions(['decode_content' => false, 'progress' => static function ($total, $received) {
                    if (max($total, $received) > self::MAX_BYTES) {
                        throw new RuntimeException('Content response exceeds the byte limit.');
                    }
                }]);
            try {
                $response = $payload === null ? $http->get($url) : $http->post($url, $payload);
            } catch (ConnectionException) {
                $pacing->update(['next_ms' => max($next, $this->milliseconds() + 1000 * (2 ** $attempt))]);
                continue;
            }

            if (strlen($response->body()) > self::MAX_BYTES) {
                throw new RuntimeException('Content response exceeds the byte limit.');
            }
            $limited = $response->status() === 429 || $response->json('error') === 'endpoint_exceeded_limit';
            $retry = $limited || $response->serverError();
            if ($retry || $response->header('X-RateLimit-Remaining') === '0') {
                $after = $response->header('Retry-After');
                $retryAt = ctype_digit($after) ? time() + (int) $after : strtotime($after);
                $resetHeader = $response->header('X-RateLimit-Reset');
                $reset = $resetHeader === '' ? 0 : strtotime($resetHeader.' UTC');
                $pacing->update(['next_ms' => max($next, $this->milliseconds() + (2 ** $attempt) * 1000,
                    1000 * max((int) $retryAt, (int) $reset))]);
            }
            if ($retry) {
                continue;
            }
            if (!$response->successful() || $response->json('status') !== 'ok' || !is_array($response->json('data'))) {
                throw new RuntimeException('Invalid Content API response for '.$endpoint);
            }

            return $response->json('data');
        }
        throw new RuntimeException('Content API retry budget exhausted for '.$endpoint);
    }

    private function milliseconds(): int
    {
        return (int) ceil(microtime(true) * 1000);
    }
}
