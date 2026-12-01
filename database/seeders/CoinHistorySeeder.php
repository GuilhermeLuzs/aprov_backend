<?php

namespace Database\Seeders;

use App\Enums\CoinRuleTopic;
use App\Enums\CoinTransactionType;
use App\Enums\ReactionType;
use App\Enums\ReviewMediaType;
use App\Models\AgreementReward;
use App\Models\CoinTransaction;
use App\Models\CustomerCoinBalance;
use App\Models\PointTransaction;
use App\Models\Review;
use App\Models\ReviewReward;
use App\Services\RewardLedger;
use App\Support\CoinRuleTopicEvaluator;
use App\Support\CoinRuleTopicFacts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CoinHistorySeeder extends Seeder
{
    private RewardLedger $ledger;

    public function run(RewardLedger $ledger): void
    {
        $this->ledger = $ledger;

        Review::query()
            ->published()
            ->whereDoesntHave('reward')
            ->with(['tags', 'media', 'item.company.coin', 'item.company.coinRuleTopics'])
            ->orderBy('id')
            ->chunkById(200, function ($reviews) {
                DB::transaction(fn () => $reviews->each(fn (Review $review) => $this->credit($review)));
            });

        Review::query()
            ->published()
            ->whereNotNull('customer_id')
            ->with('customer:id,user_id')
            ->orderBy('id')
            ->chunkById(200, function ($reviews) {
                DB::transaction(fn () => $reviews->each(fn (Review $review) => $this->payAgreements($review)));
            });
    }

    private function payAgreements(Review $review): void
    {
        $paid = AgreementReward::query()->where('review_id', $review->id)->pluck('voter_id');
        $room = AgreementReward::MAX_PAID_PER_REVIEW - $paid->count();

        if ($room <= 0) {
            return;
        }

        $reactions = DB::table('review_reactions')
            ->where('review_id', $review->id)
            ->where('type', ReactionType::Agree->value)
            ->where('user_id', '!=', $review->customer->user_id)
            ->whereNotIn('user_id', $paid)
            ->orderBy('created_at')
            ->limit($room)
            ->get(['user_id', 'created_at']);

        foreach ($reactions as $reaction) {
            $moment = ['created_at' => $reaction->created_at, 'updated_at' => $reaction->created_at];
            (new AgreementReward(['review_id' => $review->id, 'voter_id' => $reaction->user_id, 'points' => AgreementReward::POINTS]))->forceFill($moment)->save();
            $this->ledger->creditPoints($review->customer_id, AgreementReward::POINTS);
            (new PointTransaction(['customer_id' => $review->customer_id, 'type' => PointTransaction::AGREEMENT, 'amount' => AgreementReward::POINTS, 'review_id' => $review->id]))->forceFill($moment)->save();
        }
    }

    private function credit(Review $review): void
    {
        $company = $review->item?->company;
        $topics = $review->item->rewardTopics();

        $facts = new CoinRuleTopicFacts(
            completed: true,
            tagCount: $review->tags->count(),
            hasVideo: $review->media->contains('type', ReviewMediaType::Video),
            photoCount: $review->media->where('type', ReviewMediaType::Photo)->count(),
            commentLength: mb_strlen($review->comment),
            coherentComment: $review->tags->isNotEmpty(),
        );

        $awarded = $topics->filter(fn ($topic) => CoinRuleTopicEvaluator::satisfies($topic->topic, $topic->threshold, $facts));
        $coins = (int) $awarded->sum('coins');
        $points = (int) $awarded->sum('points');
        $moment = ['created_at' => $review->created_at, 'updated_at' => $review->created_at];

        $reward = new ReviewReward([
            'review_id' => $review->id,
            'coins' => $coins,
            'points' => $points,
            'xp' => (int) $awarded->sum('xp'),
            'topics_awarded' => $awarded->pluck('topic')->map(fn (CoinRuleTopic $topic) => $topic->value)->values()->all(),
        ]);
        $reward->forceFill($moment)->save();

        foreach ($company ? $awarded->where('coins', '>', 0) : [] as $topic) {
            (new CoinTransaction([
                'customer_id' => $review->customer_id,
                'company_id' => $company->id,
                'type' => CoinTransactionType::Earned,
                'amount' => $topic->coins,
                'review_id' => $review->id,
                'topic' => $topic->topic,
            ]))->forceFill($moment)->save();
        }

        if ($company && $coins > 0) {
            CustomerCoinBalance::query()
                ->firstOrCreate(['customer_id' => $review->customer_id, 'company_id' => $company->id])
                ->increment('balance', $coins);
        }
        $this->ledger->creditPoints($review->customer_id, $points, $reward->xp);
        if ($points > 0) {
            (new PointTransaction(['customer_id' => $review->customer_id, 'type' => PointTransaction::EARNED, 'amount' => $points, 'review_id' => $review->id]))->forceFill($moment)->save();
        }
    }
}
