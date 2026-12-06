<?php

namespace Tests\Feature;

use App\Enums\CoinRuleTopic;
use App\Models\Customer;
use App\Models\Report;
use App\Models\Review;
use App\Models\ReviewReward;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class MasterPanelTest extends TestCase
{
    use BuildsAprovData;
    use RefreshDatabase;

    private User $master;

    private Customer $author;

    private Review $review;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = $this->customer();
        $this->review = $this->review($this->author, $this->item($this->company()));
        $this->master = $this->actingAsPanel($this->master());
    }

    private function report(Review $review): Report
    {
        return Report::create([
            'reporter_id' => $this->customer()->user_id,
            'reportable_type' => Report::TARGET_REVIEW,
            'reportable_id' => $review->id,
            'reason' => 'spam',
        ]);
    }

    private function resolve(Review $review, string $decision)
    {
        return $this->postJson('/api/panel/master/reports/resolve', ['targetType' => 'review', 'targetId' => $review->id, 'decision' => $decision]);
    }

    public function test_master_sees_the_system_metrics(): void
    {
        $period = '?from='.now()->subMonth()->toDateString().'&to='.now()->toDateString();

        $this->getJson('/api/panel/master/overview'.$period)->assertOk();
    }

    public function test_report_appears_in_the_queue(): void
    {
        $this->report($this->review);

        $this->getJson('/api/panel/master/queues')->assertOk()->assertJsonPath('data.reports.0.target.id', (string) $this->review->id);
    }

    public function test_master_removes_a_reported_review_and_the_reward_is_reversed(): void
    {
        $this->report($this->review);
        ReviewReward::create(['review_id' => $this->review->id, 'coins' => 0, 'points' => 5, 'xp' => 20, 'topics_awarded' => [CoinRuleTopic::CompletedReview->value], 'releases_at' => now()->addDays(3)]);

        $this->resolve($this->review, 'removed')->assertOk();

        $this->assertSame(Review::STATUS_REMOVED, $this->review->fresh()->status);
        $this->assertNotNull(ReviewReward::where('review_id', $this->review->id)->value('cancelled_at'));
        $this->assertDatabaseHas('customer_strikes', ['customer_id' => $this->author->id]);
    }

    public function test_master_keeps_a_reported_review(): void
    {
        $this->report($this->review);

        $this->resolve($this->review, 'kept')->assertOk();

        $this->assertSame(Review::STATUS_PUBLISHED, $this->review->fresh()->status);
        $this->assertDatabaseMissing('customer_strikes', ['customer_id' => $this->author->id]);
    }

    public function test_third_strike_blocks_new_reviews(): void
    {
        $company = $this->company();

        for ($strike = 1; $strike <= 3; $strike++) {
            $review = $this->review($this->author, $this->item($company));
            $this->report($review);
            $this->resolve($review, 'removed')->assertOk();
        }

        $this->assertNotNull($this->author->fresh()->review_blocked_until);
    }

    public function test_master_suspends_and_reactivates_a_customer(): void
    {
        $this->postJson('/api/panel/master/access', ['kind' => 'customer', 'id' => $this->author->id, 'action' => 'suspend', 'reason' => 'spam'])->assertOk();
        $this->assertSame('inactive', $this->author->user->fresh()->status->value);

        $this->postJson('/api/panel/master/access', ['kind' => 'customer', 'id' => $this->author->id, 'action' => 'reactivate', 'reason' => 'mistake'])->assertOk();
        $this->assertSame('active', $this->author->user->fresh()->status->value);
        $this->assertDatabaseCount('account_access_events', 2);
    }

    public function test_master_searches_accounts_and_opens_one(): void
    {
        $this->getJson('/api/panel/master/accounts?kind=customer&query='.$this->author->username)
            ->assertOk()
            ->assertJsonPath('data.0.username', $this->author->username);

        $this->getJson("/api/panel/master/customers/{$this->author->id}")->assertOk();
    }

    public function test_master_answers_a_support_ticket(): void
    {
        $ticket = $this->author->user->supportTickets()->create(['subject' => 'Moedas', 'topic' => 'coins', 'status' => 'open']);

        $this->postJson("/api/panel/master/tickets/{$ticket->id}/messages", ['text' => 'Já liberamos.', 'status' => 'resolved'])->assertOk();

        $this->assertSame('resolved', SupportTicket::find($ticket->id)->status);
        $this->assertDatabaseHas('support_ticket_messages', ['support_ticket_id' => $ticket->id, 'body' => 'Já liberamos.']);
    }

    public function test_company_cannot_open_the_master_area(): void
    {
        $this->actingAsPanel($this->company()->user);

        $this->getJson('/api/panel/master/queues')->assertForbidden();
    }

    public function test_master_changes_the_ticket_status(): void
    {
        $ticket = $this->author->user->supportTickets()->create(['subject' => 'Cupom', 'topic' => 'coupons', 'status' => 'open']);

        $this->patchJson("/api/panel/master/tickets/{$ticket->id}/status", ['status' => 'waiting'])->assertOk();

        $this->assertSame('waiting', $ticket->fresh()->status);
    }

    public function test_master_sees_the_own_profile(): void
    {
        $this->getJson('/api/panel/me')->assertOk()->assertJsonFragment(['email' => $this->master->email]);
    }

    public function test_master_opens_a_company_account(): void
    {
        $company = $this->company();

        $this->getJson("/api/panel/master/companies/{$company->id}")->assertOk()->assertJsonFragment(['cnpj' => $company->cnpj]);
    }
}
