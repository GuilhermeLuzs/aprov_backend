<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Accessory extends Model
{
    public const KIND_SKIN = 'skin';

    public const KIND_FRAME = 'frame';

    protected $fillable = ['slug', 'kind', 'asset', 'name', 'description', 'price', 'required_level', 'position'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'required_level' => 'integer'];
    }

    public static function frameAsset(?int $accessoryId): ?string
    {
        if ($accessoryId === null) {
            return null;
        }

        return once(fn (): Collection => self::query()->where('kind', self::KIND_FRAME)->pluck('asset', 'id'))->get($accessoryId);
    }
}
