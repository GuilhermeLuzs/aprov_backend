<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerBadge extends Model
{
    public const MAX_FEATURED = 3;

    protected $fillable = ['customer_id', 'badge_id', 'company_id', 'is_featured', 'earned_at', 'revoked_at'];

    protected function casts(): array
    {
        return [
            'badge_id' => 'integer',
            'company_id' => 'integer',
            'is_featured' => 'boolean',
            'earned_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeHeld(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
