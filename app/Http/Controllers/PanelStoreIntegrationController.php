<?php

namespace App\Http\Controllers;

use App\Exceptions\StoreWebhookFailed;
use App\Models\CompanyCoin;
use App\Services\StoreWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as Status;

class PanelStoreIntegrationController extends Controller
{
    private const KEY_PREFIX = 'aprov_';

    private const KEY_LENGTH = 40;

    public function __construct(private readonly StoreWebhook $webhook) {}

    public function show(Request $request): JsonResponse
    {
        $coin = $this->coin($request);

        if (! $coin->webhook_secret) {
            $coin->forceFill(['webhook_secret' => $this->newKey()])->save();
        }

        return $this->sendResponse($this->integration($coin));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['webhookUrl' => ['required', 'string', 'max:255', 'url']],
            ['webhookUrl.*' => 'Cole o endereço do webhook que o N8N mostra, começando com https://.'],
        );
        $url = trim($data['webhookUrl']);
        $problem = $this->webhook->urlProblem($url);

        if ($problem) {
            return $this->sendError($problem, ['webhookUrl' => [$problem]], Status::HTTP_UNPROCESSABLE_ENTITY);
        }

        $coin = $this->coin($request);
        $coin->forceFill([
            'webhook_url' => $url,
            'webhook_secret' => $coin->webhook_secret ?: $this->newKey(),
            'webhook_verified_at' => null,
        ])->save();

        return $this->sendResponse($this->integration($coin), 'Endereço salvo. Agora teste a conexão.');
    }

    public function regenerateKey(Request $request): JsonResponse
    {
        $coin = $this->coin($request);
        $coin->forceFill(['webhook_secret' => $this->newKey(), 'webhook_verified_at' => null])->save();

        return $this->sendResponse($this->integration($coin), 'Chave nova gerada. Troque a chave no N8N e teste a conexão de novo.');
    }

    public function test(Request $request): JsonResponse
    {
        $coin = $this->coin($request);

        try {
            $code = $this->webhook->test($coin->load('company'));
        } catch (StoreWebhookFailed $failure) {
            $coin->forceFill(['webhook_verified_at' => null])->save();

            return $this->sendError($failure->getMessage(), [], Status::HTTP_BAD_GATEWAY);
        }

        $coin->forceFill(['webhook_verified_at' => now()])->save();

        return $this->sendResponse(
            [...$this->integration($coin), 'testCode' => $code],
            "Conexão funcionando. A loja devolveu o código {$code}.",
        );
    }

    public function disconnect(Request $request): JsonResponse
    {
        $coin = $this->coin($request);
        $coin->forceFill(['webhook_url' => null, 'webhook_verified_at' => null])->save();

        return $this->sendResponse($this->integration($coin), 'Loja desconectada. Os cupons gerados por ela saíram do app.');
    }

    private function coin(Request $request): CompanyCoin
    {
        $coin = $request->user()->company?->coin;
        abort_unless($coin, Status::HTTP_CONFLICT, 'Configure sua moeda antes de conectar a loja virtual.');

        return $coin;
    }

    private function newKey(): string
    {
        return self::KEY_PREFIX.Str::random(self::KEY_LENGTH);
    }

    private function integration(CompanyCoin $coin): array
    {
        return [
            'webhookUrl' => $coin->webhook_url,
            'key' => $coin->webhook_secret,
            'keyHeader' => StoreWebhook::KEY_HEADER,
            'verifiedAt' => $coin->webhook_verified_at?->timezone(config('aprov.panel_timezone'))->toIso8601String(),
            'ready' => $coin->isStoreReady(),
        ];
    }
}
