<?php

namespace App\Http\Controllers;

use App\Http\Resources\CoinBalanceResource;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\CustomerStrike;
use App\Models\ReviewReward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $customer = $request->user()->customer;

        $balances = $customer->coinBalances()->where(fn ($query) => $query->where('balance', '>', 0)->orWhere('debt', '>', 0))->with('company.coin')->orderByDesc('balance')->get();
        $couponCounts = Coupon::query()
            ->available()
            ->whereIn('company_id', $balances->pluck('company_id'))
            ->selectRaw('company_id, COUNT(*) as total')
            ->groupBy('company_id')
            ->pluck('total', 'company_id');
        $balances->each(fn ($balance) => $balance->setAttribute('available_coupons_count', (int) ($couponCounts[$balance->company_id] ?? 0)));

        return $this->sendResponse([
            'aprovPoints' => $customer->points_balance,
            'aprovPointsDebt' => (int) $customer->points_debt,
            'xp' => (int) $customer->xp,
            'level' => (int) $customer->level,
            'coins' => CoinBalanceResource::collection($balances),
            'held' => $this->heldRewards($customer),
            'account' => $this->accountStanding($customer),
        ]);
    }

    private function heldRewards(Customer $customer): array
    {
        return ReviewReward::query()
            ->whereNull('released_at')
            ->whereNull('cancelled_at')
            ->whereHas('review', fn ($query) => $query->where('customer_id', $customer->id))
            ->with('review.item.company')
            ->orderBy('releases_at')
            ->get()
            ->map(fn (ReviewReward $reward) => [
                'reviewId' => $reward->review_id,
                'itemTitle' => $reward->review->item?->title,
                'companyName' => $reward->review->item?->company?->name,
                'coins' => $reward->coins,
                'aprovPoints' => $reward->points,
                'releasesAt' => $reward->releases_at->toIso8601String(),
            ])
            ->all();
    }

    private function accountStanding(Customer $customer): array
    {
        return [
            'strikes' => $customer->strikes()->active()->orderBy('expires_at')->get()->map(fn (CustomerStrike $strike) => [
                'reason' => $strike->reason,
                'target' => $strike->reportable_type,
                'expiresAt' => $strike->expires_at->toIso8601String(),
            ])->all(),
            'strikesToBlock' => (int) config('aprov.antifraud.strikes_to_block'),
            'blockedUntil' => $customer->isReviewBlocked() ? $customer->review_blocked_until->toIso8601String() : null,
        ];
    }
}
