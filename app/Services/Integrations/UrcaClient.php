<?php

namespace App\Services\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Talks to URCA ERP's /api/commerce-app/* endpoints on the merchant's ERP domain. */
class UrcaClient
{
    public const ROOT_DOMAIN = 'urca-eg.com';

    private string $baseUrl;

    public function __construct(string $url)
    {
        $this->baseUrl = self::normalizeUrl($url);
    }

    /** Keeps only scheme://host[:port]; the ERP picks the company from the subdomain. */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            throw new IntegrationException('رابط يوركا غير صالح.');
        }

        $host = strtolower($parts['host']);

        // Just the company name (e.g. "a1111") means a subdomain of the main URCA domain.
        if (! str_contains($host, '.') && $host !== 'localhost') {
            $host .= '.'.self::ROOT_DOMAIN;
        }

        return strtolower($parts['scheme'] ?? 'https').'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * @return array{token: string, stores: list<array{id: int, name: string}>}
     */
    public function login(string $username, string $password): array
    {
        $body = $this->decode($this->send(fn (PendingRequest $http) => $http->post('/api/commerce-app/login', [
            'username' => $username,
            'password' => $password,
            'device_name' => (string) (tenant('id') ?? 'shop'),
        ])));

        if (empty($body['token'])) {
            throw new IntegrationException('لم يرجع يوركا توكن الدخول.');
        }

        return [
            'token' => (string) $body['token'],
            'stores' => array_values(array_map(
                fn (array $store) => ['id' => (int) $store['id'], 'name' => (string) $store['name']],
                $body['stores'] ?? [],
            )),
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, next_after_id: int|null}
     */
    public function products(string $token, int $storeId, int $afterId = 0, int $limit = 500): array
    {
        $body = $this->decode($this->send(fn (PendingRequest $http) => $http->withToken($token)->get('/api/commerce-app/products', [
            'store_id' => $storeId,
            'after_id' => $afterId,
            'limit' => $limit,
        ])));

        return [
            'data' => array_values($body['data'] ?? []),
            'next_after_id' => isset($body['next_after_id']) ? (int) $body['next_after_id'] : null,
        ];
    }

    public function logout(string $token): void
    {
        try {
            Http::baseUrl($this->baseUrl)->acceptJson()->timeout(10)->withToken($token)->post('/api/commerce-app/logout');
        } catch (\Throwable) {
            // The token only grants read access to the sync endpoints; a failed revoke is not worth failing the sync.
        }
    }

    /** @param callable(PendingRequest): Response $call */
    private function send(callable $call): Response
    {
        try {
            return $call(Http::baseUrl($this->baseUrl)->acceptJson()->asJson()->timeout(60)->connectTimeout(10));
        } catch (ConnectionException) {
            throw new IntegrationException("تعذر الاتصال بيوركا على {$this->baseUrl}، تأكد من الرابط.");
        }
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            throw new IntegrationException($response->status() === 404
                ? 'الرابط لا يدعم مزامنة المتجر، تأكد أنه رابط شركتك على يوركا وأن النظام محدث.'
                : "رد غير متوقع من يوركا (HTTP {$response->status()}).");
        }

        if ($response->failed() || ($body['success'] ?? true) === false) {
            $message = $body['message'] ?? null;

            if (! empty($body['errors']) && is_array($body['errors'])) {
                $message = collect($body['errors'])->flatten()->first() ?? $message;
            }

            throw new IntegrationException($message ?: "فشل الطلب على يوركا (HTTP {$response->status()}).");
        }

        return $body;
    }
}
