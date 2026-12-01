<?php

namespace App\Services;

use App\Enums\CoinTransactionType;
use App\Exceptions\StoreWebhookFailed;
use App\Models\CoinTransaction;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\CustomerCoinBalance;
use Illuminate\Support\Facades\DB;

class StoreCouponDelivery
{
    public function __construct(private readonly StoreWebhook $webhook) {}

    public function deliver(CouponRedemption $redemption, Coupon $coupon): CouponRedemption
    {
        try {
            $code = $this->webhook->redeem($coupon->company->coin, $redemption, $coupon);
        } catch (StoreWebhookFailed $failure) {
            report($failure);

            return $this->release($redemption);
        }

        return DB::transaction(function () use ($redemption, $code) {
            $locked = CouponRedemption::query()->whereKey($redemption->id)->lockForUpdate()->first();

            if ($locked->status !== CouponRedemption::STATUS_PENDING) {
                return $locked;
            }

            $locked->update(['status' => CouponRedemption::STATUS_DELIVERED, 'code' => $code]);
            CoinTransaction::create([
                'customer_id' => $locked->customer_id,
                'company_id' => $locked->company_id,
                'type' => CoinTransactionType::Spent,
                'amount' => $locked->coins_spent,
                'coupon_redemption_id' => $locked->id,
            ]);

            return $locked;
        });
    }

    public function release(CouponRedemption $redemption): CouponRedemption
    {
        return DB::transaction(function () use ($redemption) {
            $locked = CouponRedemption::query()->whereKey($redemption->id)->lockForUpdate()->first();

            if ($locked->status !== CouponRedemption::STATUS_PENDING) {
                return $locked;
            }

            CustomerCoinBalance::query()
                ->where('customer_id', $locked->customer_id)
                ->where('company_id', $locked->company_id)
                ->lockForUpdate()
                ->first()
                ?->increment('balance', $locked->coins_spent);
            $locked->update(['status' => CouponRedemption::STATUS_FAILED]);

            return $locked;
        });
    }
}
