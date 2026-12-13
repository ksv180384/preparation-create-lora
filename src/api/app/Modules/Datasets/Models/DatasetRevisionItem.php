<?php

namespace App\Modules\Datasets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatasetRevisionItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'revision_id',
        'collection_id',
        'asset_id',
        'source_file_id',
        'artifact_id',
        'export_basename',
        'hashes',
    ];

    protected function casts(): array
    {
        return ['hashes' => 'array'];
    }

    /** @return BelongsTo<DatasetRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(DatasetRevision::class, 'revision_id');
    }
}
