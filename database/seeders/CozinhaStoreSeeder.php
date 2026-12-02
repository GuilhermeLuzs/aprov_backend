<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\CompanyCoin;
use Illuminate\Database\Seeder;

class CozinhaStoreSeeder extends Seeder
{
    private const COMPANY_NAME = 'Cozinha da Vó Marlene Comidas Caseiras e Congelados Artesanais';

    public function run(): void
    {
        $url = config('aprov.demo_store.webhook_url');
        $key = config('aprov.demo_store.webhook_key');

        if (! $url || ! $key) {
            $this->command?->warn('DEMO_STORE_WEBHOOK_URL ou DEMO_STORE_WEBHOOK_KEY vazio: a Cozinha fica sem loja virtual conectada.');

            return;
        }

        $companyId = Company::query()->where('name', self::COMPANY_NAME)->value('id');
        $coin = $companyId ? CompanyCoin::query()->where('company_id', $companyId)->first() : null;

        $coin?->forceFill([
            'webhook_url' => $url,
            'webhook_secret' => $key,
            'webhook_verified_at' => now(),
        ])->save();
    }
}
