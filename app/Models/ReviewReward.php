<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewReward extends Model
{
    protected $fillable = [
        'review_id',
        'coins',
        'points',
        'xp',
        'topics_awarded',
        'coins_by_topic',
        'releases_at',
        'released_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'coins' => 'integer',
            'points' => 'integer',
            'xp' => 'integer',
            'topics_awarded' => 'array',
            'coins_by_topic' => 'array',
            'releases_at' => 'datetime',
            'released_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }
}
