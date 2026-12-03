<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerStrike;
use App\Models\Report;
use App\Models\Review;
use App\Models\ReviewComment;
use Illuminate\Support\Facades\DB;

class StrikeIssuer
{
    public function issue(string $targetType, int $targetId, string $reason): void
    {
        $customerId = $this->ownerOf($targetType, $targetId);

        if (! $customerId) {
            return;
        }

        DB::transaction(function () use ($customerId, $targetType, $targetId, $reason) {
            $strike = CustomerStrike::query()->firstOrCreate(
                ['reportable_type' => $targetType, 'reportable_id' => $targetId],
                ['customer_id' => $customerId, 'reason' => $reason, 'expires_at' => now()->addDays((int) config('aprov.antifraud.strike_days'))],
            );

            if (! $strike->wasRecentlyCreated) {
                return;
            }

            $customer = Customer::query()->lockForUpdate()->find($customerId);
            $activeStrikes = $customer->strikes()->active()->count();

            if ($activeStrikes >= (int) config('aprov.antifraud.strikes_to_block')) {
                $customer->forceFill(['review_blocked_until' => now()->addDays((int) config('aprov.antifraud.block_days'))])->save();
            }
        });
    }

    private function ownerOf(string $targetType, int $targetId): ?int
    {
        if ($targetType === Report::TARGET_REVIEW) {
            return Review::withTrashed()->whereKey($targetId)->value('customer_id');
        }

        $userId = ReviewComment::withTrashed()->whereKey($targetId)->value('user_id');

        return $userId ? Customer::query()->where('user_id', $userId)->value('id') : null;
    }
}
