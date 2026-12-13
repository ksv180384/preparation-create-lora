<?php

namespace App\Modules\Exports\Models;

use App\Modules\Datasets\Models\DatasetRevision;
use App\Support\FailureMessage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Export extends Model
{
    use HasUuids;

    protected $fillable = [
        'revision_id',
        'revision_published_at',
        'root_id',
        'relative_path',
        'format',
        'status',
        'manifest_hash',
        'published_at',
    ];

    protected $appends = ['error_message'];

    public function getErrorMessageAttribute(): ?string
    {
        return FailureMessage::forCode($this->error_code);
    }

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime', 'revision_published_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<DatasetRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(DatasetRevision::class, 'revision_id');
    }
}
