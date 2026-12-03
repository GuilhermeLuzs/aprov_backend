<?php

namespace App\Models;

use App\Enums\CollectionsVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'username',
        'cpf',
        'birth_date',
        'bio',
        'collections_visibility',
        'preferred_categories',
        'discovery_source',
    ];

    protected $hidden = [
        'cpf',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'collections_visibility' => CollectionsVisibility::class,
            'preferred_categories' => 'array',
            'points_balance' => 'integer',
            'points_debt' => 'integer',
            'xp' => 'integer',
            'level' => 'integer',
            'review_blocked_until' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coinBalances(): HasMany
    {
        return $this->hasMany(CustomerCoinBalance::class);
    }

    public function strikes(): HasMany
    {
        return $this->hasMany(CustomerStrike::class);
    }

    public function isReviewBlocked(): bool
    {
        return $this->review_blocked_until !== null && $this->review_blocked_until->isFuture();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function collectionVisibleTo(?Customer $viewer): bool
    {
        if ($viewer?->is($this)) {
            return true;
        }

        return match ($this->collections_visibility ?? CollectionsVisibility::Public) {
            CollectionsVisibility::Public => true,
            CollectionsVisibility::Followers => $viewer !== null && $this->followers()->whereKey($viewer->id)->exists(),
            CollectionsVisibility::Private => false,
        };
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'followed_id', 'follower_id')->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'follower_id', 'followed_id')->withTimestamps();
    }

    public function itemStates(): HasMany
    {
        return $this->hasMany(CustomerItemState::class);
    }

    public function badges(): HasMany
    {
        return $this->hasMany(CustomerBadge::class);
    }

    public function followedCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }
}
