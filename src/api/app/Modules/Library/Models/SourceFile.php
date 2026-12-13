<?php

namespace App\Modules\Library\Models;

use Database\Factories\SourceFileFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(SourceFileFactory::class)]
class SourceFile extends Model
{
    /** @use HasFactory<SourceFileFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['sha256', 'storage_key', 'byte_size', 'mime', 'width', 'height', 'original_metadata'];

    protected function casts(): array
    {
        return ['original_metadata' => 'array'];
    }

    /** @return HasMany<ImageAsset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(ImageAsset::class);
    }
}
