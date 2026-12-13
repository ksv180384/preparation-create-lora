<?php

namespace App\Modules\Datasets\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** @property array<string,mixed> $frozen_settings */
class DatasetRevision extends Model
{
    use HasUuids;

    protected $fillable = [
        'collection_id',
        'draft_id',
        'draft_version',
        'revision_number',
        'frozen_settings',
        'manifest_hash',
        'published_at',
    ];

    protected function casts(): array
    {
        return ['frozen_settings' => 'array', 'published_at' => 'immutable_datetime'];
    }

    /** @return Builder<self> */
    public static function published(): Builder
    {
        return self::query()->whereNotNull('published_at')
            ->whereNotIn('id', DB::table('dataset_revision_removals')->select('revision_id'));
    }

    /** @return HasMany<DatasetRevisionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DatasetRevisionItem::class, 'revision_id');
    }
}
