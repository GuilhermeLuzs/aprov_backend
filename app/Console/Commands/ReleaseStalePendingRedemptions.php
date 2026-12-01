<?php

namespace App\Console\Commands;

use App\Models\CouponRedemption;
use App\Services\StoreCouponDelivery;
use Illuminate\Console\Command;

class ReleaseStalePendingRedemptions extends Command
{
    protected $signature = 'coupons:release-stale';

    protected $description = 'Devolve as moedas dos resgates de cupom da loja que ficaram pendentes';

    public function handle(StoreCouponDelivery $delivery): int
    {
        $released = 0;

        CouponRedemption::query()
            ->where('status', CouponRedemption::STATUS_PENDING)
            ->where('created_at', '<', now()->subMinutes(config('aprov.store_webhook.stale_pending_minutes')))
            ->each(function (CouponRedemption $redemption) use ($delivery, &$released) {
                if ($delivery->release($redemption)->status === CouponRedemption::STATUS_FAILED) {
                    $released++;
                }
            });

        $this->info("{$released} resgates pendentes devolvidos.");

        return self::SUCCESS;
    }
}
