<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Coupon extends Model
{
    use SoftDeletes;

    public const SOURCE_CODES = 'codes';

    public const SOURCE_STORE = 'store';

    public const DISCOUNT_PERCENT = 'percent';

    public const DISCOUNT_FIXED = 'fixed';

    protected $fillable = ['company_id', 'source', 'title', 'description', 'discount_type', 'discount_value', 'coin_cost', 'valid_until', 'is_active'];

    protected function casts(): array
    {
        return ['coin_cost' => 'integer', 'valid_until' => 'date', 'discount_value' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function codes(): HasMany
    {
        return $this->hasMany(CouponCode::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function isFromStore(): bool
    {
        return $this->source === self::SOURCE_STORE;
    }

    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereDate('valid_until', '>=', now(config('aprov.panel_timezone'))->toDateString())
            ->where(fn (Builder $source) => $source
                ->where(fn (Builder $codes) => $codes
                    ->where('source', self::SOURCE_CODES)
                    ->whereHas('codes', fn (Builder $free) => $free->whereNull('coupon_redemption_id')))
                ->orWhere(fn (Builder $store) => $store
                    ->where('source', self::SOURCE_STORE)
                    ->whereHas('company.coin', fn (Builder $coin) => $coin->storeReady())))
            ->whereHas('company', fn (Builder $company) => $company->active())
            ->whereHas('company.coin', fn (Builder $coin) => $coin->where('is_enabled', true));
    }
}
