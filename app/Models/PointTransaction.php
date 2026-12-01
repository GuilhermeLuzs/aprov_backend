<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointTransaction extends Model
{
    public const EARNED = 'earned';

    public const SPENT = 'spent';

    public const AGREEMENT = 'agreement';

    public const BADGE = 'badge';

    public const REVERSED = 'reversed';

    protected $fillable = ['customer_id', 'type', 'amount', 'review_id', 'accessory_id', 'customer_badge_id'];
}
