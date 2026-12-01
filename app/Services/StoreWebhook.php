<?php

namespace App\Services;

use App\Exceptions\StoreWebhookFailed;
use App\Models\CompanyCoin;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class StoreWebhook
{
    public const KEY_HEADER = 'X-Aprov-Key';

    private const CODE_PATTERN = '/^[A-Za-z0-9_-]{3,60}$/';

    public function urlProblem(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return 'Informe o endereço completo do webhook, como https://seu-n8n.com/webhook/aprov.';
        }

        if ($scheme !== 'https' && ! ($scheme === 'http' && $this->allowsPrivateHosts())) {
            return 'O endereço do webhook precisa começar com https://.';
        }

        if ($this->resolvePublicAddress($host) === null) {
            return 'Esse endereço não aponta para um servidor público. Use o endereço que o N8N mostra no nó Webhook.';
        }

        return null;
    }

    public function redeem(CompanyCoin $coin, CouponRedemption $redemption, Coupon $coupon): string
    {
        return $this->send($coin, [
            'event' => 'coupon.redeemed',
            'test' => false,
            'redemptionId' => (string) $redemption->id,
            'coupon' => $this->couponPayload($coupon),
            'company' => ['id' => (string) $coin->company_id, 'name' => $coin->company?->name],
        ]);
    }

    public function test(CompanyCoin $coin): string
    {
        return $this->send($coin, [
            'event' => 'coupon.test',
            'test' => true,
            'redemptionId' => 'teste-'.now()->format('YmdHis'),
            'coupon' => [
                'id' => 'teste',
                'title' => 'Cupom de teste da APROV',
                'description' => 'Pedido de teste enviado pelo painel. Pode apagar este cupom da loja.',
                'discountType' => Coupon::DISCOUNT_PERCENT,
                'discountValue' => 1,
                'validUntil' => now(config('aprov.panel_timezone'))->addDay()->toDateString(),
            ],
            'company' => ['id' => (string) $coin->company_id, 'name' => $coin->company?->name],
        ]);
    }

    private function couponPayload(Coupon $coupon): array
    {
        return [
            'id' => (string) $coupon->id,
            'title' => $coupon->title,
            'description' => $coupon->description,
            'discountType' => $coupon->discount_type,
            'discountValue' => (float) $coupon->discount_value,
            'validUntil' => $coupon->valid_until->toDateString(),
        ];
    }

    private function send(CompanyCoin $coin, array $payload): string
    {
        if (! $coin->webhook_url || ! $coin->webhook_secret) {
            throw new StoreWebhookFailed('A conexão com a loja não está configurada.');
        }

        $parts = parse_url($coin->webhook_url);
        $host = $parts['host'] ?? '';
        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? '') === 'http' ? 80 : 443);
        $address = $this->urlProblem($coin->webhook_url) === null ? $this->resolvePublicAddress($host) : null;

        if ($address === null) {
            throw new StoreWebhookFailed('O endereço do webhook não é aceito.');
        }

        $config = config('aprov.store_webhook');

        try {
            $response = Http::acceptJson()
                ->withHeaders([self::KEY_HEADER => $coin->webhook_secret])
                ->timeout($config['timeout_seconds'])
                ->connectTimeout($config['connect_timeout_seconds'])
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]],
                ])
                ->post($coin->webhook_url, $payload);
        } catch (ConnectionException) {
            throw new StoreWebhookFailed('A loja não respondeu a tempo.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new StoreWebhookFailed('O N8N recusou a chave da APROV. Confira a credencial do nó Webhook.');
        }

        if (! $response->successful()) {
            throw new StoreWebhookFailed("O N8N respondeu com erro ({$response->status()}).");
        }

        if (strlen($response->body()) > $config['max_response_bytes']) {
            throw new StoreWebhookFailed('A resposta do N8N veio grande demais.');
        }

        $code = $response->json('code');

        if (! is_string($code) || ! preg_match(self::CODE_PATTERN, $code)) {
            throw new StoreWebhookFailed('O N8N não devolveu um código válido. Ele precisa responder { "code": "SEU-CODIGO" }.');
        }

        return $code;
    }

    private function resolvePublicAddress(string $host): ?string
    {
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->lookup($host);

        if ($addresses === []) {
            return null;
        }

        foreach ($addresses as $address) {
            if (! $this->allowsPrivateHosts() && ! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }

        $ipv4 = array_values(array_filter($addresses, fn (string $address) => ! str_contains($address, ':')));

        return $ipv4[0] ?? '['.$addresses[0].']';
    }

    private function lookup(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $addresses = array_values(array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records)));

        if ($addresses === []) {
            $addresses = @gethostbynamel($host) ?: [];
        }

        return $addresses;
    }

    private function allowsPrivateHosts(): bool
    {
        return (bool) config('aprov.store_webhook.allow_private_hosts');
    }
}
