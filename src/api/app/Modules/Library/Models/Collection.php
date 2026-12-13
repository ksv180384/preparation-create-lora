<?php

namespace App\Modules\Library\Models;

use Database\Factories\CollectionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UseFactory(CollectionFactory::class)]
class Collection extends Model
{
    /** @use HasFactory<CollectionFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    protected $fillable = ['name', 'image_kind', 'description', 'crop_resolution'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'version' => 'integer', 'crop_resolution' => 'array'];
    }

    /** @return BelongsTo<Owner, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    /** @return HasMany<ImageAsset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(ImageAsset::class);
    }
}
