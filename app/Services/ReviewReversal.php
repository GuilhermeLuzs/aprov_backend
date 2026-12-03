<?php

namespace App\Services;

use App\Enums\CoinTransactionType;
use App\Models\AgreementReward;
use App\Models\CoinTransaction;
use App\Models\PointTransaction;
use App\Models\Review;
use App\Models\ReviewReward;
use Illuminate\Support\Facades\DB;

class ReviewReversal
{
    public function __construct(
        private readonly RewardLedger $ledger,
        private readonly BadgeAwarder $badges,
    ) {}

    public function reverse(int $reviewId): void
    {
        $customerId = DB::transaction(function () use ($reviewId) {
            $review = Review::withTrashed()->with('item')->lockForUpdate()->find($reviewId);

            if (! $review || $review->reversed_at || ! $review->customer_id) {
                return null;
            }

            $coins = CoinTransaction::query()
                ->where('review_id', $review->id)
                ->where('type', CoinTransactionType::Earned)
                ->selectRaw('company_id, SUM(amount) as total')
                ->groupBy('company_id')
                ->pluck('total', 'company_id');

            foreach ($coins as $companyId => $amount) {
                $this->ledger->debitCoins($review->customer_id, (int) $companyId, (int) $amount);
                CoinTransaction::create([
                    'customer_id' => $review->customer_id,
                    'company_id' => $companyId,
                    'type' => CoinTransactionType::Reversed,
                    'amount' => (int) $amount,
                    'review_id' => $review->id,
                ]);
            }

            $reward = ReviewReward::query()->where('review_id', $review->id)->lockForUpdate()->first();
            $rewardReleased = $reward?->released_at !== null;

            if ($reward && ! $rewardReleased && ! $reward->cancelled_at) {
                $reward->forceFill(['cancelled_at' => now()])->save();
            }

            $points = ($rewardReleased ? (int) $reward->points : 0) + (int) AgreementReward::query()->where('review_id', $review->id)->sum('points');
            $xp = (int) ($reward?->xp ?? 0);

            $this->ledger->debitPoints($review->customer_id, $points, $xp);
            if ($points > 0) {
                PointTransaction::create([
                    'customer_id' => $review->customer_id,
                    'type' => PointTransaction::REVERSED,
                    'amount' => $points,
                    'review_id' => $review->id,
                ]);
            }

            $review->forceFill(['reversed_at' => now()])->save();

            return $review->customer_id;
        });

        if ($customerId) {
            $this->badges->sync($customerId, revoke: true);
        }
    }
}
