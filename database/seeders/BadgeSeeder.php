<?php

namespace Database\Seeders;

use App\Models\Badge;
use App\Models\Customer;
use App\Models\CustomerBadge;
use App\Services\BadgeAwarder;
use Illuminate\Database\Seeder;

class BadgeSeeder extends Seeder
{
    private const TIER_RANK = ['ouro' => 3, 'prata' => 2, 'bronze' => 1];

    public function run(BadgeAwarder $awarder): void
    {
        foreach (require database_path('data/badges_seed.php') as $seed) {
            Badge::query()->updateOrCreate(['slug' => $seed['slug']], $seed);
        }

        Customer::query()->pluck('id')->each(fn (int $customerId) => $awarder->sync($customerId));

        $this->featureTopBadges();
    }

    private function featureTopBadges(): void
    {
        CustomerBadge::query()
            ->held()
            ->with('badge')
            ->get()
            ->groupBy('customer_id')
            ->filter(fn ($held) => $held->count() >= CustomerBadge::MAX_FEATURED && ! $held->contains('is_featured', true))
            ->each(fn ($held) => $held
                ->sortBy([
                    fn (CustomerBadge $a, CustomerBadge $b) => self::TIER_RANK[$b->badge->tier] <=> self::TIER_RANK[$a->badge->tier],
                    fn (CustomerBadge $a, CustomerBadge $b) => $a->badge->position <=> $b->badge->position,
                ])
                ->take(CustomerBadge::MAX_FEATURED)
                ->each(fn (CustomerBadge $row) => $row->update(['is_featured' => true])));
    }
}
