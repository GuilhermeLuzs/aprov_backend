<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCoinBalance;

class RewardLedger
{
    public const XP_PER_LEVEL = 200;

    public function creditCoins(int $customerId, int $companyId, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $balance = $this->lockedBalance($customerId, $companyId);
        $settled = min($balance->debt, $amount);
        $balance->debt -= $settled;
        $balance->balance += $amount - $settled;
        $balance->save();
    }

    public function debitCoins(int $customerId, int $companyId, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $balance = $this->lockedBalance($customerId, $companyId);
        $taken = min($balance->balance, $amount);
        $balance->balance -= $taken;
        $balance->debt += $amount - $taken;
        $balance->save();
    }

    public function creditPoints(int $customerId, int $points, int $xp = 0): void
    {
        $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
        $settled = min($customer->points_debt, $points);
        $customer->points_debt -= $settled;
        $customer->points_balance += $points - $settled;
        $this->setXp($customer, $customer->xp + $xp);
        $customer->save();
    }

    public function debitPoints(int $customerId, int $points, int $xp = 0): void
    {
        $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
        $taken = min($customer->points_balance, $points);
        $customer->points_balance -= $taken;
        $customer->points_debt += $points - $taken;
        $this->setXp($customer, max(0, $customer->xp - $xp));
        $customer->save();
    }

    private function setXp(Customer $customer, int $xp): void
    {
        $customer->xp = $xp;
        $customer->level = intdiv($xp, self::XP_PER_LEVEL) + 1;
    }

    private function lockedBalance(int $customerId, int $companyId): CustomerCoinBalance
    {
        CustomerCoinBalance::query()->firstOrCreate(['customer_id' => $customerId, 'company_id' => $companyId]);

        return CustomerCoinBalance::query()
            ->where('customer_id', $customerId)
            ->where('company_id', $companyId)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
