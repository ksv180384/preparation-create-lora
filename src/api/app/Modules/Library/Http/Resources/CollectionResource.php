<?php

namespace App\Modules\Library\Http\Resources;

use App\Modules\Library\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Collection */
class CollectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'name', 'image_kind', 'description', 'crop_resolution', 'version', 'archived_at', 'deleted_at']),
            'assets_count' => $this->whenCounted('assets'),
            'cover_thumbnail_id' => $this->whenHas('cover_thumbnail_id'),
        ];
    }
}
