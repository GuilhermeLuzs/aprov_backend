<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Badge extends Model
{
    public const SCOPE_PLATFORM = 'platform';

    public const SCOPE_COMPANY = 'company';

    public const CRITERIA_REVIEWS = 'reviews';

    public const CRITERIA_MEDIA = 'media';

    public const CRITERIA_AGREEMENTS = 'agreements';

    public const CRITERIA_COMPANIES = 'companies';

    protected $fillable = ['slug', 'scope', 'group', 'tier', 'name', 'description', 'criteria', 'threshold', 'xp_reward', 'points_reward', 'position'];

    protected function casts(): array
    {
        return [
            'threshold' => 'integer',
            'xp_reward' => 'integer',
            'points_reward' => 'integer',
            'position' => 'integer',
        ];
    }
}
