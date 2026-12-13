<?php

namespace App\Modules\Library\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property array{float, float, float, float} $bounds */
class ProtectionRevision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    public function reviewStateFor(ImageAsset $asset): string
    {
        return $asset->confirmed_protection_id === $this->id && $asset->active_protection_id === $this->id ? 'confirmed' : $this->review_state;
    }

    protected function casts(): array
    {
        return ['bounds' => 'array', 'margin' => 'float', 'confidence' => 'float'];
    }
}
