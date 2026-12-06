<?php

namespace Tests\Feature;

use App\Enums\CoinRuleTopic;
use App\Enums\ItemKind;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\Item;
use App\Models\ItemMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class CompanyPanelTest extends TestCase
{
    use BuildsAprovData;
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->company = $this->company();
        $this->actingAsPanel($this->company->user);
    }

    private function uploadPhoto(): int
    {
        return $this->post('/api/panel/item-media', ['file' => UploadedFile::fake()->image('bolo.jpg', 800, 800)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
    }

    private function rewards(int $coins): array
    {
        $rewards = [];
        foreach (ItemKind::cases() as $kind) {
            foreach (CoinRuleTopic::forKind($kind) as $topic) {
                $threshold = in_array($topic, [CoinRuleTopic::MinTags, CoinRuleTopic::MinValidPhotos, CoinRuleTopic::MinCommentLength], true) ? ['threshold' => 2] : [];
                $rewards[$kind->value][$topic->value] = ['coins' => $coins] + $threshold;
            }
        }

        return $rewards;
    }

    public function test_company_registers_a_product_with_photo(): void
    {
        $mediaId = $this->uploadPhoto();

        $itemId = $this->postJson('/api/panel/items', [
            'kind' => 'product',
            'title' => 'Bolo de cenoura',
            'description' => 'Com cobertura de chocolate.',
            'categories' => ['alimentacao'],
            'mediaIds' => [$mediaId],
            'brand' => 'Vó Marlene',
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('items', ['id' => $itemId, 'company_id' => $this->company->id, 'is_active' => true]);
        $this->assertDatabaseHas('item_media', ['id' => $mediaId, 'item_id' => $itemId]);
    }

    public function test_item_without_media_is_rejected(): void
    {
        $this->postJson('/api/panel/items', [
            'kind' => 'product', 'title' => 'Bolo', 'description' => 'Sem foto.', 'categories' => ['alimentacao'], 'mediaIds' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['mediaIds']);
    }

    public function test_service_needs_duration_recurrence_and_modality(): void
    {
        $this->postJson('/api/panel/items', [
            'kind' => 'service', 'title' => 'Aula de confeitaria', 'description' => 'Aula prática.',
            'categories' => ['alimentacao'], 'mediaIds' => [$this->uploadPhoto()],
        ])->assertUnprocessable()->assertJsonValidationErrors(['durationMinutes', 'recurrence', 'modality']);
    }

    public function test_company_edits_and_inactivates_an_item(): void
    {
        $item = $this->item($this->company);
        $mediaId = $this->uploadPhoto();

        $this->putJson("/api/panel/items/{$item->id}", [
            'title' => 'Bolo de fubá', 'description' => 'Receita da vó.', 'categories' => ['alimentacao'], 'mediaIds' => [$mediaId],
        ])->assertOk();
        $this->patchJson("/api/panel/items/{$item->id}/status", ['active' => false])->assertOk();

        $this->assertDatabaseHas('items', ['id' => $item->id, 'title' => 'Bolo de fubá', 'is_active' => false]);
    }

    public function test_company_cannot_touch_an_item_of_another_company(): void
    {
        $foreign = $this->item($this->company());

        $this->patchJson("/api/panel/items/{$foreign->id}/status", ['active' => false])->assertNotFound();
        $this->assertTrue($foreign->fresh()->is_active);
    }

    public function test_catalog_lists_only_the_company_items(): void
    {
        $own = $this->item($this->company);
        $foreign = $this->item($this->company(), ['title' => 'Pizza de outra loja']);

        $this->getJson('/api/panel/items')
            ->assertOk()
            ->assertJsonFragment(['id' => $own->id])
            ->assertJsonMissing(['title' => $foreign->title]);
    }

    public function test_company_turns_on_the_qr_code_and_regenerates_it(): void
    {
        $item = $this->item($this->company);

        $this->patchJson("/api/panel/items/{$item->id}/qr-code", ['requiresQr' => true])->assertOk();
        $first = $item->fresh()->qr_token;

        $this->postJson("/api/panel/items/{$item->id}/qr-code/regenerate")->assertOk();

        $this->assertTrue($item->fresh()->requires_qr);
        $this->assertNotSame($first, $item->fresh()->qr_token);
    }

    public function test_company_configures_the_coin_and_the_rewards(): void
    {
        $this->putJson('/api/panel/coin', [
            'name' => 'Vózinha', 'color' => '#C34F0C', 'icon' => 'utensils', 'valueInReais' => 0.1, 'rewards' => $this->rewards(5),
        ])->assertOk();

        $this->assertDatabaseHas('company_coins', ['company_id' => $this->company->id, 'name' => 'Vózinha']);
        $this->assertDatabaseHas('company_coin_rule_topics', ['company_id' => $this->company->id, 'topic' => 'completed_review', 'coins' => 5]);
    }

    public function test_company_turns_the_coin_off(): void
    {
        $this->coin($this->company);

        $this->patchJson('/api/panel/coin/status', ['active' => false])->assertOk();

        $this->assertFalse($this->company->coin->fresh()->is_enabled);
    }

    public function test_company_creates_a_coupon_with_codes_and_inactivates_it(): void
    {
        $this->coin($this->company);

        $couponId = $this->postJson('/api/panel/coupons', [
            'source' => 'codes', 'title' => '10% no bolo', 'coinCost' => 50,
            'validUntil' => now()->addMonth()->toDateString(), 'codes' => ['BOLO10', 'BOLO11'],
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseCount('coupon_codes', 2);

        $this->patchJson("/api/panel/coupons/{$couponId}/status", ['active' => false])->assertOk();
        $this->assertFalse(Coupon::find($couponId)->is_active);
    }

    public function test_store_coupon_needs_the_store_connected(): void
    {
        $this->coin($this->company);

        $this->postJson('/api/panel/coupons', [
            'source' => 'store', 'title' => 'Frete grátis', 'coinCost' => 50,
            'validUntil' => now()->addMonth()->toDateString(), 'discountType' => 'percent', 'discountValue' => 10,
        ])->assertConflict();
    }

    public function test_company_dashboards_answer(): void
    {
        $item = $this->item($this->company);
        $this->review($this->customer(), $item);

        $period = '?from='.now()->subMonth()->toDateString().'&to='.now()->toDateString();

        $this->getJson('/api/panel/overview'.$period)->assertOk();
        $this->getJson("/api/panel/items/{$item->id}/metrics".$period)->assertOk();
        $this->getJson('/api/panel/coin/performance'.$period)->assertOk();
    }

    public function test_company_updates_the_account_and_deactivates_it(): void
    {
        $this->patchJson('/api/panel/me', ['name' => 'Marlene Souza', 'email' => 'marlene@cozinha.com'])->assertOk();
        $this->assertDatabaseHas('users', ['id' => $this->company->user_id, 'email' => 'marlene@cozinha.com']);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Referer' => 'http://localhost:5173', 'Origin' => 'http://localhost:5173']);
        $this->postJson('/api/panel/login', ['email' => 'marlene@cozinha.com', 'password' => self::PASSWORD])->assertOk();

        $this->postJson('/api/panel/deactivate', ['password' => self::PASSWORD])->assertOk();
        $this->assertSame('inactive', $this->company->user->fresh()->status->value);
    }

    public function test_customer_cannot_open_the_company_panel(): void
    {
        $this->actingAsPanel($this->customer()->user);

        $this->getJson('/api/panel/items')->assertForbidden();
    }

    public function test_company_edits_the_business_profile(): void
    {
        $this->patchJson('/api/panel/company', [
            'name' => 'Cozinha da Vó Marlene', 'email' => 'contato@cozinha.com', 'phone' => '11999999999',
            'zipCode' => '01001000', 'street' => 'Praça da Sé', 'number' => '10', 'district' => 'Sé',
            'city' => 'São Paulo', 'state' => 'SP', 'niche' => 'alimentacao', 'modality' => 'online', 'size' => 'small',
            'responsibleName' => 'Marlene Silva', 'responsiblePhone' => '11988887777', 'description' => 'Bolos caseiros.',
        ])->assertOk();

        $this->assertDatabaseHas('companies', ['id' => $this->company->id, 'name' => 'Cozinha da Vó Marlene', 'description' => 'Bolos caseiros.']);
    }

    public function test_company_changes_the_password(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Referer' => 'http://localhost:5173', 'Origin' => 'http://localhost:5173']);
        $this->postJson('/api/panel/login', ['email' => $this->company->user->email, 'password' => self::PASSWORD])->assertOk();

        $this->putJson('/api/panel/me/password', ['currentPassword' => self::PASSWORD, 'password' => 'novaSenha99'])->assertOk();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('novaSenha99', $this->company->user->fresh()->password));
    }

    public function test_company_connects_and_tests_the_virtual_store(): void
    {
        $this->coin($this->company);
        config(['aprov.store_webhook.allow_private_hosts' => true]);
        \Illuminate\Support\Facades\Http::fake(['127.0.0.1/*' => \Illuminate\Support\Facades\Http::response(['code' => 'TESTE-1'])]);

        $this->putJson('/api/panel/store-integration', ['webhookUrl' => 'http://127.0.0.1/webhook/aprov'])->assertOk();
        $this->postJson('/api/panel/store-integration/test')->assertOk()->assertJsonPath('data.testCode', 'TESTE-1');

        $this->assertNotNull($this->company->coin->fresh()->webhook_verified_at);
    }

    public function test_company_logs_out_of_the_panel(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Referer' => 'http://localhost:5173', 'Origin' => 'http://localhost:5173']);
        $this->postJson('/api/panel/login', ['email' => $this->company->user->email, 'password' => self::PASSWORD])->assertOk();

        $this->postJson('/api/panel/logout')->assertOk();

        $this->assertGuest('web');
    }
}
