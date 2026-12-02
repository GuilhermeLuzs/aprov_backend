<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgreementReward extends Model
{
    public const POINTS = 2;

    public const MAX_PAID_PER_REVIEW = 20;

    protected $fillable = ['review_id', 'voter_id', 'points'];

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }
}
