<?php

namespace Tests\Feature;

use App\Enums\CoinRuleTopic;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use BuildsAprovData;
    use RefreshDatabase;

    private Company $company;

    private Item $item;

    private Customer $author;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->company = $this->company();
        $this->item = $this->item($this->company);
        $this->author = $this->actingAsCustomer($this->customer());
    }

    private function payload(Item $item, array $overrides = []): array
    {
        return $overrides + [
            'itemId' => $item->id,
            'deliveryRating' => 5,
            'qualityRating' => 4,
            'conformityRating' => 5,
            'valueRating' => 4,
            'tagIds' => [$this->tag()->id, $this->tag()->id],
            'comment' => 'Chegou rápido, bem embalado e muito saboroso.',
            'wouldBuyAgain' => true,
            'media' => [UploadedFile::fake()->image('foto.jpg')],
            'mediaConsent' => true,
        ];
    }

    public function test_customer_publishes_a_product_review_with_photo(): void
    {
        $response = $this->post('/api/reviews', $this->payload($this->item), ['Accept' => 'application/json'])
            ->assertCreated();

        $review = Review::findOrFail($response->json('data.id'));
        $this->assertSame(4.5, (float) $review->average_rating);
        $this->assertCount(2, $review->tags);
        $this->assertCount(1, $review->media);
        Storage::disk('public')->assertExists($review->media->first()->path);
    }

    public function test_product_review_without_photo_or_video_is_rejected(): void
    {
        $this->postJson('/api/reviews', $this->payload($this->item, ['media' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['media']);
    }

    public function test_review_without_tags_is_rejected(): void
    {
        $this->post('/api/reviews', $this->payload($this->item, ['tagIds' => []]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tagIds']);
    }

    public function test_customer_cannot_review_the_same_item_twice(): void
    {
        $this->review($this->author, $this->item);

        $this->post('/api/reviews', $this->payload($this->item), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['itemId']);
    }

    public function test_sixth_review_on_the_same_day_is_rejected(): void
    {
        for ($number = 1; $number <= 5; $number++) {
            $this->review($this->author, $this->item($this->company));
        }

        $this->post('/api/reviews', $this->payload($this->item), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['itemId']);
    }

    public function test_item_that_requires_qr_code_rejects_review_without_the_code(): void
    {
        $this->item->update(['requires_qr' => true]);
        $this->item->regenerateQrToken();

        $this->post('/api/reviews', $this->payload($this->item), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['qrToken']);
    }

    public function test_review_with_the_qr_code_is_marked_as_verified(): void
    {
        $this->item->update(['requires_qr' => true]);
        $this->item->regenerateQrToken();

        $response = $this->post('/api/reviews', $this->payload($this->item, ['qrToken' => $this->item->fresh()->qr_token]), ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertNotNull(Review::find($response->json('data.id'))->verified_at);
    }

    public function test_review_credits_xp_now_and_coins_and_points_after_the_hold(): void
    {
        $this->coin($this->company);
        $this->rewardTopic($this->company, CoinRuleTopic::CompletedReview, ['coins' => 10, 'points' => 5, 'xp' => 20]);

        $this->post('/api/reviews', $this->payload($this->item), ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(20, $this->author->fresh()->xp);
        $this->assertSame(0, $this->author->fresh()->points_balance);
        $this->assertDatabaseMissing('customer_coin_balances', ['customer_id' => $this->author->id, 'balance' => 10]);

        $this->travel(3)->days();
        $this->artisan('rewards:release')->assertSuccessful();

        $this->assertSame(5, $this->author->fresh()->points_balance);
        $this->assertDatabaseHas('customer_coin_balances', ['customer_id' => $this->author->id, 'company_id' => $this->company->id, 'balance' => 10]);
    }

    public function test_company_with_coins_turned_off_gives_no_coins(): void
    {
        $this->coin($this->company, enabled: false);
        $this->rewardTopic($this->company, CoinRuleTopic::CompletedReview, ['coins' => 10, 'points' => 5, 'xp' => 20]);

        $response = $this->post('/api/reviews', $this->payload($this->item), ['Accept' => 'application/json'])->assertCreated();

        $this->assertDatabaseHas('review_rewards', ['review_id' => $response->json('data.id'), 'coins' => 0, 'points' => 5]);
    }

    public function test_reward_preview_lists_what_the_draft_earns(): void
    {
        $this->coin($this->company);
        $this->rewardTopic($this->company, CoinRuleTopic::MinTags, ['threshold' => 2, 'coins' => 3, 'points' => 1, 'xp' => 5]);

        $this->postJson("/api/items/{$this->item->id}/reward-preview", ['draft' => [
            'completed' => false, 'tagCount' => 2, 'hasVideo' => false, 'photoCount' => 0, 'commentLength' => 0,
        ]])->assertOk()->assertJsonFragment(['topic' => 'min_tags']);
    }

    public function test_tags_of_the_item_are_listed_for_the_review(): void
    {
        $general = $this->tag(['name' => 'Chegou no prazo']);
        $this->tag(['name' => 'Bateria dura', 'categories' => ['eletronicos']]);

        $this->getJson("/api/items/{$this->item->id}/tags")
            ->assertOk()
            ->assertJsonFragment(['id' => $general->id])
            ->assertJsonMissing(['name' => 'Bateria dura']);
    }

    public function test_author_edits_the_review_and_the_previous_version_is_kept(): void
    {
        $review = $this->review($this->author, $this->item);
        $review->tags()->attach($this->tag()->id);
        $photo = $review->media()->create(['type' => 'photo', 'path' => 'reviews/foto.jpg', 'position' => 0]);

        $this->patchJson("/api/reviews/{$review->id}", [
            'deliveryRating' => 3,
            'qualityRating' => 3,
            'conformityRating' => 3,
            'valueRating' => 3,
            'tagIds' => [$this->tag()->id],
            'comment' => 'Mudei de ideia depois de uns dias.',
            'wouldBuyAgain' => false,
            'keepMediaIds' => [$photo->id],
            'mediaConsent' => true,
        ])->assertOk();

        $this->assertNotNull($review->fresh()->edited_at);
        $this->assertDatabaseHas('review_versions', ['review_id' => $review->id, 'comment' => 'Muito bom, chegou rápido e bem embalado.']);
    }

    public function test_other_customer_cannot_edit_the_review(): void
    {
        $review = $this->review($this->customer(), $this->item);

        $this->patch("/api/reviews/{$review->id}", [
            'deliveryRating' => 1, 'qualityRating' => 1, 'conformityRating' => 1, 'valueRating' => 1,
            'tagIds' => [$this->tag()->id], 'comment' => 'Tentativa.', 'wouldBuyAgain' => false,
            'media' => [UploadedFile::fake()->image('foto.jpg')], 'mediaConsent' => true,
        ], ['Accept' => 'application/json'])->assertNotFound();

        $this->assertNull($review->fresh()->edited_at);
    }

    public function test_author_removes_the_name_and_the_review_becomes_anonymous(): void
    {
        $review = $this->review($this->author, $this->item);

        $this->deleteJson("/api/reviews/{$review->id}/author")->assertOk();

        $this->assertNotNull($review->fresh()->author_removed_at);
        $this->getJson("/api/reviews/{$review->id}")->assertOk()->assertJsonPath('data.customerId', null);
    }

    public function test_review_details_show_ratings_and_comment(): void
    {
        $review = $this->review($this->customer(), $this->item);

        $this->getJson("/api/reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $review->id)
            ->assertJsonFragment(['comment' => $review->comment]);
    }

    public function test_mauricio_answers_with_the_language_model_reply(): void
    {
        config(['services.groq.key' => 'chave-de-teste']);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'Conte como foi a entrega.']]]])]);

        $this->postJson("/api/items/{$this->item->id}/mauricio-chat", [
            'messages' => [['author' => 'user', 'text' => 'O que eu escrevo?']],
            'draft' => [
                'completed' => false, 'tagCount' => 1, 'hasVideo' => false, 'photoCount' => 1, 'commentLength' => 0,
                'characteristics' => ['entrega' => 5, 'qualidade' => 4, 'conformidade' => 5, 'custo_beneficio' => 4],
                'positiveTagIds' => [], 'negativeTagIds' => [], 'comment' => '',
            ],
        ])->assertOk()->assertJsonPath('data.reply', 'Conte como foi a entrega.');
    }

    public function test_guided_camera_returns_the_box_from_the_vision_service(): void
    {
        config(['aprov.guided_camera.url' => 'http://visao.teste', 'aprov.guided_camera.key' => 'chave']);
        Http::fake(['visao.teste/*' => Http::response(['found' => true, 'centered' => false, 'hint' => 'closer', 'box' => [0.1, 0.2, 0.5, 0.6], 'label' => 'cake'])]);

        $this->post('/api/guided-camera/frames', ['frame' => UploadedFile::fake()->image('quadro.jpg')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.found', true)
            ->assertJsonPath('data.hint', 'closer');
    }
}
