<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Coupon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CozinhaCouponSeeder extends Seeder
{
    private const COMPANY_NAME = 'Cozinha da Vó Marlene Comidas Caseiras e Congelados Artesanais';

    private const RANDOM_SEED = 20261201;

    private const CODES_PER_COUPON = 30;

    private const CODE_COUPONS = [
        ['title' => 'Caldo verde grátis', 'description' => 'Um pote de caldo verde de 500 ml em qualquer pedido.', 'coin_cost' => 60, 'valid_until' => '2027-01-31', 'code_prefix' => 'VOCALDO'],
        ['title' => 'Marmita fit pela metade', 'description' => '50% em uma marmita fit de frango com legumes.', 'coin_cost' => 70, 'valid_until' => '2027-01-31', 'code_prefix' => 'VOFIT50'],
        ['title' => 'Frete grátis em dezembro', 'description' => 'Entrega sem custo em um pedido pelo delivery.', 'coin_cost' => 30, 'valid_until' => '2026-12-31', 'code_prefix' => 'VOFRETEDEZ'],
        ['title' => 'R$ 20 no buffet caseiro', 'description' => 'Desconto no orçamento do buffet caseiro para festas.', 'coin_cost' => 120, 'valid_until' => '2027-02-28', 'code_prefix' => 'VOBUFFET'],
    ];

    private const STORE_COUPONS = [
        ['title' => 'R$ 10 na loja online', 'description' => 'Desconto em qualquer pedido pela loja online.', 'coin_cost' => 60, 'valid_until' => '2027-01-31', 'discount_type' => Coupon::DISCOUNT_FIXED, 'discount_value' => 10],
        ['title' => '15% na loja online', 'description' => 'Desconto em qualquer pedido pela loja online.', 'coin_cost' => 80, 'valid_until' => '2027-01-31', 'discount_type' => Coupon::DISCOUNT_PERCENT, 'discount_value' => 15],
    ];

    public function run(): void
    {
        $companyId = Company::query()->where('name', self::COMPANY_NAME)->value('id');

        if (! $companyId) {
            return;
        }

        mt_srand(self::RANDOM_SEED);

        DB::transaction(function () use ($companyId) {
            foreach (self::CODE_COUPONS as $seed) {
                $coupon = Coupon::query()->firstOrCreate(
                    ['company_id' => $companyId, 'title' => $seed['title']],
                    [
                        'source' => Coupon::SOURCE_CODES,
                        'description' => $seed['description'],
                        'coin_cost' => $seed['coin_cost'],
                        'valid_until' => $seed['valid_until'],
                    ],
                );

                if ($coupon->codes()->exists()) {
                    continue;
                }

                $codes = [];
                while (count($codes) < self::CODES_PER_COUPON) {
                    $codes[$seed['code_prefix'].'-'.str_pad((string) mt_rand(0, 99999), 5, '0', STR_PAD_LEFT)] = true;
                }
                $coupon->codes()->createMany(array_map(fn (string $code) => ['code' => $code], array_keys($codes)));
            }

            foreach (self::STORE_COUPONS as $seed) {
                Coupon::query()->firstOrCreate(
                    ['company_id' => $companyId, 'title' => $seed['title']],
                    [
                        'source' => Coupon::SOURCE_STORE,
                        'description' => $seed['description'],
                        'coin_cost' => $seed['coin_cost'],
                        'valid_until' => $seed['valid_until'],
                        'discount_type' => $seed['discount_type'],
                        'discount_value' => $seed['discount_value'],
                    ],
                );
            }
        });
    }
}
