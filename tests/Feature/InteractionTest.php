<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Review;
use App\Models\ReviewComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class InteractionTest extends TestCase
{
    use BuildsAprovData;
    use RefreshDatabase;

    private Company $company;

    private Item $item;

    private Customer $author;

    private Customer $viewer;

    private Review $review;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->company();
        $this->item = $this->item($this->company);
        $this->author = $this->customer();
        $this->review = $this->review($this->author, $this->item);
        $this->viewer = $this->actingAsCustomer($this->customer());
    }

    public function test_customer_comments_on_a_review(): void
    {
        $this->postJson("/api/reviews/{$this->review->id}/comments", ['body' => 'Também gostei desse bolo.'])
            ->assertCreated();

        $this->assertDatabaseHas('review_comments', ['review_id' => $this->review->id, 'user_id' => $this->viewer->user_id, 'parent_id' => null]);
    }

    public function test_customer_replies_to_a_comment(): void
    {
        $comment = ReviewComment::create(['review_id' => $this->review->id, 'user_id' => $this->author->user_id, 'body' => 'Obrigado!']);

        $this->postJson("/api/reviews/{$this->review->id}/comments", ['body' => 'De nada.', 'parentId' => $comment->id])
            ->assertCreated();

        $this->assertDatabaseHas('review_comments', ['parent_id' => $comment->id, 'body' => 'De nada.']);
    }

    public function test_comment_longer_than_the_limit_is_rejected(): void
    {
        $this->postJson("/api/reviews/{$this->review->id}/comments", ['body' => str_repeat('a', 501)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_comments_of_a_review_are_listed(): void
    {
        ReviewComment::create(['review_id' => $this->review->id, 'user_id' => $this->author->user_id, 'body' => 'Primeiro comentário.']);

        $this->getJson("/api/reviews/{$this->review->id}/comments")
            ->assertOk()
            ->assertJsonFragment(['body' => 'Primeiro comentário.']);
    }

    public function test_author_edits_and_deletes_the_own_comment(): void
    {
        $comment = ReviewComment::create(['review_id' => $this->review->id, 'user_id' => $this->viewer->user_id, 'body' => 'Texto antigo.']);

        $this->patchJson("/api/comments/{$comment->id}", ['body' => 'Texto novo.'])->assertOk();
        $this->assertNotNull($comment->fresh()->edited_at);

        $this->deleteJson("/api/comments/{$comment->id}")->assertOk();
        $this->assertNull(ReviewComment::find($comment->id));
    }

    public function test_customer_cannot_edit_a_comment_of_someone_else(): void
    {
        $comment = ReviewComment::create(['review_id' => $this->review->id, 'user_id' => $this->author->user_id, 'body' => 'Meu texto.']);

        $this->patchJson("/api/comments/{$comment->id}", ['body' => 'Alterado.'])->assertNotFound();
        $this->assertSame('Meu texto.', $comment->fresh()->body);
    }

    public function test_agreeing_with_a_review_gives_two_points_to_the_author_once(): void
    {
        $this->putJson("/api/reviews/{$this->review->id}/reaction", ['type' => 'agree'])->assertOk();
        $this->deleteJson("/api/reviews/{$this->review->id}/reaction")->assertOk();
        $this->putJson("/api/reviews/{$this->review->id}/reaction", ['type' => 'agree'])->assertOk();

        $this->assertSame(2, $this->author->fresh()->points_balance);
        $this->assertDatabaseCount('agreement_rewards', 1);
    }

    public function test_customer_cannot_react_to_the_own_review(): void
    {
        $own = $this->review($this->viewer, $this->item($this->company));

        $this->putJson("/api/reviews/{$own->id}/reaction", ['type' => 'agree'])->assertForbidden();
    }

    public function test_customer_reacts_to_a_comment(): void
    {
        $comment = ReviewComment::create(['review_id' => $this->review->id, 'user_id' => $this->author->user_id, 'body' => 'Concordam?']);

        $this->putJson("/api/comments/{$comment->id}/reaction", ['type' => 'disagree'])->assertOk();

        $this->assertDatabaseHas('comment_reactions', ['review_comment_id' => $comment->id, 'type' => 'disagree']);
    }

    public function test_customer_reports_a_review(): void
    {
        $this->postJson('/api/reports', ['targetType' => 'review', 'targetId' => $this->review->id, 'reason' => 'spam'])
            ->assertCreated();

        $this->assertDatabaseHas('reports', ['reportable_id' => $this->review->id, 'reason' => 'spam', 'reporter_id' => $this->viewer->user_id]);
    }

    public function test_report_with_other_reason_needs_a_description(): void
    {
        $this->postJson('/api/reports', ['targetType' => 'review', 'targetId' => $this->review->id, 'reason' => 'other'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);
    }

    public function test_customer_follows_and_unfollows_another_customer(): void
    {
        $this->putJson("/api/customers/{$this->author->id}/follow")->assertOk();
        $this->assertDatabaseHas('follows', ['follower_id' => $this->viewer->id, 'followed_id' => $this->author->id]);

        $this->getJson("/api/customers/{$this->author->id}/followers")->assertOk()->assertJsonFragment(['id' => $this->viewer->id]);

        $this->deleteJson("/api/customers/{$this->author->id}/follow")->assertOk();
        $this->assertDatabaseMissing('follows', ['follower_id' => $this->viewer->id, 'followed_id' => $this->author->id]);
    }

    public function test_people_suggestions_are_listed_before_searching(): void
    {
        $this->getJson('/api/customers/suggestions')->assertOk();
        $this->getJson('/api/customers')->assertOk()->assertJsonFragment(['id' => $this->author->id]);
    }

    public function test_feed_lists_published_reviews(): void
    {
        $this->getJson('/api/feed?tab=for_you')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->review->id]);
    }

    public function test_following_tab_only_shows_reviews_of_followed_people(): void
    {
        $this->getJson('/api/feed?tab=following')->assertOk()->assertJsonMissing(['id' => $this->review->id]);

        $this->putJson("/api/customers/{$this->author->id}/follow")->assertOk();

        $this->getJson('/api/feed?tab=following')->assertOk()->assertJsonFragment(['id' => $this->review->id]);
    }

    public function test_customer_saves_marks_as_bought_and_removes_an_item(): void
    {
        $this->putJson("/api/me/items/{$this->item->id}/saved")->assertOk();
        $this->putJson("/api/me/items/{$this->item->id}/purchased")->assertOk();

        $this->getJson('/api/me/items?state=saved')->assertOk()->assertJsonFragment(['id' => $this->item->id]);

        $this->deleteJson("/api/me/items/{$this->item->id}/saved")->assertOk();
        $this->assertDatabaseMissing('customer_item_states', ['item_id' => $this->item->id, 'type' => 'saved']);
        $this->assertDatabaseHas('customer_item_states', ['item_id' => $this->item->id, 'type' => 'purchased']);
    }

    public function test_home_shows_companies_with_their_items(): void
    {
        $this->getJson('/api/home')->assertOk()->assertJsonFragment(['id' => $this->item->id]);
    }

    public function test_company_catalog_and_item_details_are_shown(): void
    {
        $this->getJson("/api/companies/{$this->company->id}")->assertOk();
        $this->getJson("/api/companies/{$this->company->id}/items")->assertOk()->assertJsonFragment(['id' => $this->item->id]);
        $this->getJson("/api/items/{$this->item->id}")->assertOk()->assertJsonPath('data.title', $this->item->title);
        $this->getJson("/api/items/{$this->item->id}/reviews")->assertOk()->assertJsonFragment(['id' => $this->review->id]);
    }

    public function test_inactive_item_leaves_the_catalog_but_keeps_its_reviews(): void
    {
        $this->item->update(['is_active' => false]);

        $this->getJson("/api/companies/{$this->company->id}/items")->assertOk()->assertJsonMissing(['id' => $this->item->id]);
        $this->getJson("/api/items/{$this->item->id}/reviews")->assertOk()->assertJsonFragment(['id' => $this->review->id]);
    }

    public function test_qr_code_of_the_item_opens_it_in_the_app(): void
    {
        $this->item->update(['requires_qr' => true]);
        $this->item->regenerateQrToken();

        $this->postJson('/api/qr-codes/resolve', ['token' => $this->item->fresh()->qr_token])
            ->assertOk()
            ->assertJsonPath('data.itemId', $this->item->id);

        $this->postJson('/api/qr-codes/resolve', ['token' => str_repeat('a', 32)])->assertNotFound();
    }

    public function test_items_and_companies_are_listed_in_the_app(): void
    {
        $this->getJson('/api/companies')->assertOk()->assertJsonFragment(['id' => $this->company->id]);
        $this->getJson('/api/items')->assertOk()->assertJsonFragment(['id' => $this->item->id]);
    }

    public function test_routes_need_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/me/wallet')->assertUnauthorized();
    }
}
