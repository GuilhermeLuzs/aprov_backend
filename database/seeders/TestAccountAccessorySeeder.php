<?php

namespace Database\Seeders;

use App\Models\Accessory;
use App\Models\Customer;
use App\Models\PointTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TestAccountAccessorySeeder extends Seeder
{
    private const USERNAME = 'mari.cavalcanti';

    private const PURCHASES = ['skin-cow', 'frame-rubi', 'frame-grafite'];

    public function run(): void
    {
        $customerId = Customer::query()->where('username', self::USERNAME)->value('id');

        if (! $customerId) {
            return;
        }

        DB::transaction(function () use ($customerId) {
            foreach (self::PURCHASES as $slug) {
                $this->buy($customerId, $slug);
            }
        });
    }

    private function buy(int $customerId, string $slug): void
    {
        $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
        $accessory = Accessory::query()->where('slug', $slug)->first();

        if (! $accessory
            || $customer->level < $accessory->required_level
            || $customer->points_balance < $accessory->price
            || DB::table('accessory_customer')->where('customer_id', $customerId)->where('accessory_id', $accessory->id)->exists()) {
            return;
        }

        $customer->decrement('points_balance', $accessory->price);
        DB::table('accessory_customer')->insert(['customer_id' => $customerId, 'accessory_id' => $accessory->id, 'created_at' => now(), 'updated_at' => now()]);
        PointTransaction::create(['customer_id' => $customerId, 'type' => PointTransaction::SPENT, 'amount' => $accessory->price, 'accessory_id' => $accessory->id]);
    }
}
