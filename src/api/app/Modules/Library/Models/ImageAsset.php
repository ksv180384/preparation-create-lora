<?php

namespace App\Modules\Library\Models;

use Database\Factories\ImageAssetFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array{source: array<int>, target: array<int>, rect: array<int>}|null $frame_crop
 */
#[UseFactory(ImageAssetFactory::class)]
class ImageAsset extends Model
{
    /** @use HasFactory<ImageAssetFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    protected $fillable = ['original_name', 'relative_import_path'];

    protected function casts(): array
    {
        return ['frame_crop' => 'array', 'frame_crop_version' => 'integer'];
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<SourceFile, $this> */
    public function sourceFile(): BelongsTo
    {
        return $this->belongsTo(SourceFile::class);
    }
}
