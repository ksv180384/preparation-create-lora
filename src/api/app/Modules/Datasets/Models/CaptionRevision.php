<?php

namespace App\Modules\Datasets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property array<string,mixed>|null $model_metadata */
class CaptionRevision extends Model
{
    use HasUuids;

    protected $fillable = ['asset_id', 'draft_item_id', 'text', 'source', 'based_on_version', 'input_fingerprint', 'model_metadata'];

    protected function casts(): array
    {
        return ['model_metadata' => 'array'];
    }
}
