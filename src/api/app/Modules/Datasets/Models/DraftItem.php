<?php

namespace App\Modules\Datasets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string,mixed>|null $transform_spec */
class DraftItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'collection_id',
        'draft_id',
        'asset_id',
        'included',
        'pinned',
        'transform_spec',
        'artifact_id',
    ];

    protected function casts(): array
    {
        return ['transform_spec' => 'array', 'included' => 'boolean', 'pinned' => 'boolean'];
    }

    public static function geometryVerified(array $spec, ?string $protection, array $dimensions): bool
    {
        $plan = $spec['plan'] ?? [];

        return ($spec['confirmed'] ?? false) && in_array($plan['kind'] ?? '', ['original', 'crop_scale'], true)
            && ($plan['retained'] ?? null) === $dimensions && ($plan['protection_revision_id'] ?? null) === $protection;
    }

    public function reviewCaptionForImage(string $sha256): void
    {
        $this->caption_review_state = ! $this->active_caption_id ? 'missing'
            : ($this->caption_image_sha256 === $sha256 ? 'confirmed' : 'stale');
    }

    /** @return BelongsTo<DatasetDraft, $this> */
    public function draft(): BelongsTo
    {
        return $this->belongsTo(DatasetDraft::class, 'draft_id');
    }
}
