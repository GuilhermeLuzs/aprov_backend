<?php

namespace Tests\Feature;

use App\Enums\CoinRuleTopic;
use App\Models\Accessory;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class WalletAndShopTest extends TestCase
{
    use BuildsAprovData;
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->company();
        $this->coin($this->company);
        $this->customer = $this->actingAsCustomer($this->customer());
    }

    private function codesCoupon(int $cost = 50): Coupon
    {
        $coupon = Coupon::create([
            'company_id' => $this->company->id,
            'source' => Coupon::SOURCE_CODES,
            'title' => '10% de desconto',
            'description' => 'Vale para qualquer bolo.',
            'coin_cost' => $cost,
            'valid_until' => now()->addMonth()->toDateString(),
            'is_active' => true,
        ]);
        $coupon->codes()->create(['code' => 'BOLO10']);

        return $coupon;
    }

    private function accessory(array $attributes = []): Accessory
    {
        return Accessory::create($attributes + [
            'slug' => 'moldura-ouro',
            'kind' => Accessory::KIND_FRAME,
            'asset' => 'frame-gold',
            'name' => 'Moldura de ouro',
            'description' => 'Moldura dourada para o avatar.',
            'price' => 30,
            'required_level' => 1,
        ]);
    }

    private function redeem(Coupon $coupon)
    {
        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/coupons/{$coupon->id}/redeem");
    }

    public function test_wallet_shows_points_and_coins_by_company(): void
    {
        $this->customer->forceFill(['points_balance' => 40])->save();
        $this->balance($this->customer, $this->company, 120);

        $this->getJson('/api/me/wallet')
            ->assertOk()
            ->assertJsonPath('data.coins.0.amount', 120)
            ->assertJsonPath('data.aprovPoints', 40);
    }

    public function test_customer_redeems_a_coupon_and_receives_the_code(): void
    {
        $this->balance($this->customer, $this->company, 80);
        $coupon = $this->codesCoupon(50);

        $this->redeem($coupon)
            ->assertCreated()
            ->assertJsonPath('data.redemption.code', 'BOLO10')
            ->assertJsonPath('data.balance', 30);
    }

    public function test_redeem_without_enough_coins_is_refused_and_keeps_the_balance(): void
    {
        $this->balance($this->customer, $this->company, 20);
        $coupon = $this->codesCoupon(50);

        $this->redeem($coupon)->assertConflict();

        $this->assertDatabaseHas('customer_coin_balances', ['customer_id' => $this->customer->id, 'balance' => 20]);
        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_store_coupon_gets_the_code_from_the_company_webhook(): void
    {
        config(['aprov.store_webhook.allow_private_hosts' => true]);
        Http::fake(['127.0.0.1/*' => Http::response(['code' => 'LOJA-123'])]);
        $this->company->coin->forceFill([
            'webhook_url' => 'http://127.0.0.1/webhook/aprov',
            'webhook_secret' => 'chave-da-loja',
            'webhook_verified_at' => now(),
        ])->save();
        $this->balance($this->customer, $this->company, 100);
        $coupon = Coupon::create([
            'company_id' => $this->company->id,
            'source' => Coupon::SOURCE_STORE,
            'title' => 'Frete grátis',
            'discount_type' => Coupon::DISCOUNT_PERCENT,
            'discount_value' => 10,
            'coin_cost' => 60,
            'valid_until' => now()->addMonth()->toDateString(),
            'is_active' => true,
        ]);

        $this->redeem($coupon)->assertCreated()->assertJsonPath('data.redemption.code', 'LOJA-123');

        Http::assertSent(fn ($request) => $request->hasHeader('X-Aprov-Key') || $request['event'] === 'coupon.redeemed');
    }

    public function test_redeemed_coupons_are_listed_with_validity(): void
    {
        $this->balance($this->customer, $this->company, 80);
        $this->redeem($this->codesCoupon(50))->assertCreated();

        $this->getJson('/api/me/redemptions')
            ->assertOk()
            ->assertJsonFragment(['code' => 'BOLO10'])
            ->assertJsonFragment(['description' => 'Vale para qualquer bolo.']);
    }

    public function test_coupons_are_listed_by_company(): void
    {
        $coupon = $this->codesCoupon();

        $this->getJson("/api/companies/{$this->company->id}/coupons")->assertOk()->assertJsonFragment(['id' => $coupon->id]);
        $this->getJson('/api/coupons/companies')->assertOk();
    }

    public function test_accessories_are_listed_with_price_and_level(): void
    {
        $this->accessory();

        $this->getJson('/api/accessories')->assertOk()->assertJsonFragment(['name' => 'Moldura de ouro']);
    }

    public function test_customer_buys_an_accessory_with_points(): void
    {
        $this->customer->forceFill(['points_balance' => 50])->save();
        $accessory = $this->accessory();

        $this->postJson("/api/accessories/{$accessory->slug}/buy")->assertOk();

        $this->assertSame(20, $this->customer->fresh()->points_balance);
        $this->assertDatabaseHas('accessory_customer', ['customer_id' => $this->customer->id, 'accessory_id' => $accessory->id]);
    }

    public function test_buying_without_enough_points_or_level_is_refused(): void
    {
        $this->customer->forceFill(['points_balance' => 10])->save();
        $this->accessory();
        $this->accessory(['slug' => 'skin-chef', 'kind' => Accessory::KIND_SKIN, 'price' => 5, 'required_level' => 9]);

        $this->postJson('/api/accessories/moldura-ouro/buy')->assertConflict();
        $this->postJson('/api/accessories/skin-chef/buy')->assertConflict();

        $this->assertSame(10, $this->customer->fresh()->points_balance);
    }

    public function test_customer_equips_an_owned_accessory_only(): void
    {
        $this->customer->forceFill(['points_balance' => 50])->save();
        $accessory = $this->accessory();

        $this->putJson('/api/me/equipped', ['kind' => 'frame', 'accessoryId' => 'moldura-ouro'])->assertNotFound();

        $this->postJson("/api/accessories/{$accessory->slug}/buy")->assertOk();
        $this->putJson('/api/me/equipped', ['kind' => 'frame', 'accessoryId' => 'moldura-ouro'])->assertOk();

        $this->assertSame($accessory->id, $this->customer->fresh()->equipped_frame_id);
    }

    public function test_private_collection_is_hidden_from_other_customers(): void
    {
        $this->putJson('/api/me/privacy', ['collectionsVisibility' => 'private'])->assertOk();

        $this->actingAsCustomer($this->customer());

        $this->getJson("/api/customers/{$this->customer->id}/collection")->assertForbidden();
    }

    public function test_badge_is_earned_and_can_be_featured(): void
    {
        $badge = \App\Models\Badge::create([
            'slug' => 'avaliador-bronze', 'scope' => 'general', 'group' => 'reviewer', 'tier' => 'bronze',
            'name' => 'Avaliador', 'description' => 'Avaliou 1 item.', 'criteria' => 'reviews', 'threshold' => 1,
        ]);
        $this->rewardTopic($this->company, CoinRuleTopic::CompletedReview);
        Storage::fake('public');

        $this->post('/api/reviews', [
            'itemId' => $this->item($this->company)->id,
            'deliveryRating' => 5, 'qualityRating' => 5, 'conformityRating' => 5, 'valueRating' => 5,
            'tagIds' => [$this->tag()->id], 'comment' => 'Excelente.', 'wouldBuyAgain' => true,
            'media' => [UploadedFile::fake()->image('foto.jpg')], 'mediaConsent' => true,
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.earnedBadges.0.slug', 'avaliador-bronze');

        $this->putJson("/api/me/badges/{$badge->id}/featured", ['featured' => true])->assertOk();
        $this->getJson('/api/me/badges')->assertOk()->assertJsonFragment(['slug' => 'avaliador-bronze']);
    }

    public function test_profile_shows_the_customer_and_the_reviews(): void
    {
        $other = $this->customer(['username' => 'bia']);
        $review = $this->review($other, $this->item($this->company));

        $this->getJson('/api/me')->assertOk()->assertJsonFragment(['username' => $this->customer->username]);
        $this->getJson("/api/customers/{$other->id}")->assertOk()->assertJsonFragment(['username' => 'bia']);
        $this->getJson("/api/customers/{$other->id}/reviews")->assertOk()->assertJsonFragment(['id' => $review->id]);
    }

    public function test_customer_edits_profile_photo_and_interests(): void
    {
        Storage::fake('public');
        $companies = [$this->company->id, $this->company()->id];

        $this->patchJson('/api/me/profile', ['name' => 'Ana Lima', 'username' => 'ana.lima', 'bio' => 'Gosto de doces.'])->assertOk();
        $this->post('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('eu.jpg', 400, 400)], ['Accept' => 'application/json'])->assertOk();
        $this->putJson('/api/me/preferences', ['categories' => ['alimentacao', 'moda', 'beleza'], 'companyIds' => $companies, 'discoverySource' => 'friend'])->assertOk();

        $this->assertSame('ana.lima', $this->customer->fresh()->username);
        $this->assertNotNull($this->customer->user->fresh()->avatar_path);
        $this->assertSame(['alimentacao', 'moda', 'beleza'], $this->customer->fresh()->preferred_categories);
    }

    public function test_bio_longer_than_150_characters_is_rejected(): void
    {
        $this->patchJson('/api/me/profile', ['name' => 'Ana', 'username' => 'ana', 'bio' => str_repeat('a', 151)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bio']);
    }

    public function test_preferences_need_three_categories_and_two_companies(): void
    {
        $this->putJson('/api/me/preferences', ['categories' => ['moda'], 'companyIds' => [$this->company->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['categories', 'companyIds']);
    }

    public function test_customer_deactivates_the_account_and_cannot_log_in_again(): void
    {
        $this->postJson('/api/me/deactivate', ['password' => self::PASSWORD])->assertOk();

        $this->assertSame('inactive', $this->customer->user->fresh()->status->value);
        $this->postJson('/api/login', ['email' => $this->customer->user->email, 'password' => self::PASSWORD])->assertForbidden();
    }

    public function test_customer_opens_a_support_ticket_and_replies(): void
    {
        $ticketId = $this->postJson('/api/me/tickets', ['subject' => 'Moedas não chegaram', 'topic' => 'coins', 'message' => 'Avaliei há 4 dias.'])
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/me/tickets/{$ticketId}/messages", ['text' => 'Alguma novidade?'])->assertOk();

        $this->getJson('/api/me/tickets')->assertOk()->assertJsonFragment(['subject' => 'Moedas não chegaram']);
        $this->assertDatabaseCount('support_ticket_messages', 2);
    }
}
