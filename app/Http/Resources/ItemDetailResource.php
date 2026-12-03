<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;

/** @mixin Item */
class ItemDetailResource extends ItemResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'company' => new CompanySummaryResource($this->company),
            'requiresQr' => (bool) $this->requires_qr,
            'myReviewId' => $this->whenHas('my_review_id'),
        ];
    }
}
