<?php

namespace App\Services;

use App\Enums\CoinRuleTopic;
use App\Enums\ReviewMediaType;
use App\Models\Review;
use App\Models\ReviewReward;
use App\Support\CoinRuleTopicEvaluator;
use App\Support\CoinRuleTopicFacts;
use Illuminate\Support\Facades\DB;

class ReviewRewardCalculator
{
    public function __construct(
        private readonly CommentCoherenceChecker $coherenceChecker,
        private readonly RewardLedger $ledger,
    ) {}

    public function credit(Review $review): ReviewReward
    {
        if (Review::customerReviewedBefore($review->customer_id, $review->item_id, $review->id)) {
            return $this->creditNothing($review);
        }

        $review->loadMissing(['item.company.coin', 'item.company.coinRuleTopics', 'tags', 'media']);

        $company = $review->item->company;
        $topics = $review->item->rewardTopics();

        $needsCoherenceCheck = $topics->contains('topic', CoinRuleTopic::CoherentComment);

        $facts = new CoinRuleTopicFacts(
            completed: true,
            tagCount: $review->tags->count(),
            hasVideo: $review->media->contains('type', ReviewMediaType::Video),
            photoCount: $review->media->where('type', ReviewMediaType::Photo)->where('valid', true)->count(),
            commentLength: mb_strlen($review->comment),
            coherentComment: $needsCoherenceCheck && $this->coherenceChecker->isCoherent($review->comment, $review->tags->pluck('name')->all()),
        );

        $awarded = $topics->filter(fn ($topic) => CoinRuleTopicEvaluator::satisfies($topic->topic, $topic->threshold, $facts));

        $coins = $company ? (int) $awarded->sum('coins') : 0;
        $points = (int) $awarded->sum('points');
        $verified = $review->verified_at !== null;
        $xp = (int) $awarded->sum('xp') + ($verified ? (int) config('aprov.antifraud.verified_xp_bonus') : 0);
        $holdDays = (int) config($verified ? 'aprov.antifraud.verified_reward_hold_days' : 'aprov.antifraud.reward_hold_days');
        $nothingToHold = $coins === 0 && $points === 0;

        return DB::transaction(function () use ($review, $awarded, $coins, $points, $xp, $holdDays, $nothingToHold) {
            $this->ledger->creditPoints($review->customer_id, 0, $xp);

            return ReviewReward::create([
                'review_id' => $review->id,
                'coins' => $coins,
                'points' => $points,
                'xp' => $xp,
                'topics_awarded' => $awarded->pluck('topic')->map(fn (CoinRuleTopic $topic) => $topic->value)->values()->all(),
                'coins_by_topic' => $awarded->where('coins', '>', 0)->mapWithKeys(fn ($topic) => [$topic->topic->value => (int) $topic->coins])->all(),
                'releases_at' => now()->addDays($holdDays),
                'released_at' => $nothingToHold ? now() : null,
            ]);
        });
    }

    private function creditNothing(Review $review): ReviewReward
    {
        return ReviewReward::create([
            'review_id' => $review->id,
            'coins' => 0,
            'points' => 0,
            'xp' => 0,
            'topics_awarded' => [],
            'releases_at' => now(),
            'released_at' => now(),
        ]);
    }
}
