<?php

namespace App\Services;

use App\Enums\CoinTransactionType;
use App\Models\CoinTransaction;
use App\Models\PointTransaction;
use App\Models\ReviewReward;
use Illuminate\Support\Facades\DB;

class RewardRelease
{
    public function __construct(
        private readonly RewardLedger $ledger,
        private readonly BadgeAwarder $badges,
    ) {}

    public function releaseDue(): int
    {
        $released = 0;

        ReviewReward::query()
            ->whereNull('released_at')
            ->whereNull('cancelled_at')
            ->where('releases_at', '<=', now())
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $rewardId) use (&$released) {
                $customerId = $this->release($rewardId);
                if ($customerId) {
                    $this->badges->sync($customerId);
                    $released++;
                }
            });

        return $released;
    }

    private function release(int $rewardId): ?int
    {
        return DB::transaction(function () use ($rewardId) {
            $reward = ReviewReward::query()->with('review.item')->lockForUpdate()->find($rewardId);

            if (! $reward || $reward->released_at || $reward->cancelled_at) {
                return null;
            }

            $review = $reward->review;

            if (! $review?->customer_id || $review->reversed_at) {
                $reward->forceFill(['cancelled_at' => now()])->save();

                return null;
            }

            $companyId = $review->item?->company_id;

            if ($companyId && $reward->coins > 0) {
                $this->ledger->creditCoins($review->customer_id, $companyId, $reward->coins);

                foreach ($reward->coins_by_topic ?? [] as $topic => $amount) {
                    CoinTransaction::create([
                        'customer_id' => $review->customer_id,
                        'company_id' => $companyId,
                        'type' => CoinTransactionType::Earned,
                        'amount' => (int) $amount,
                        'review_id' => $review->id,
                        'topic' => $topic,
                    ]);
                }
            }

            if ($reward->points > 0) {
                $this->ledger->creditPoints($review->customer_id, $reward->points);
                PointTransaction::create(['customer_id' => $review->customer_id, 'type' => PointTransaction::EARNED, 'amount' => $reward->points, 'review_id' => $review->id]);
            }

            $reward->forceFill(['released_at' => now()])->save();

            return $review->customer_id;
        });
    }
}
