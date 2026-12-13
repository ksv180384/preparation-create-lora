<?php

namespace App\Modules\Datasets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DatasetDraft extends Model
{
    use HasUuids;

    protected $fillable = [
        'collection_id',
        'name',
        'goal',
        'trigger',
        'profile_id',
        'profile_revision',
        'settings_snapshot',
        'base_revision_id',
    ];

    protected function casts(): array
    {
        return ['settings_snapshot' => 'array'];
    }

    /** @return HasMany<DraftItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DraftItem::class, 'draft_id');
    }
}
