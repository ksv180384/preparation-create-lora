<?php

namespace App\Modules\Library\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class GalleryQuery
{
    public const SORT = 'sometimes|in:newest,oldest,name,size';

    public const FILTERS = [
        'state' => 'sometimes|in:active,trash', 'q' => 'nullable|string|max:255',
        'processing' => 'sometimes|in:queued,processing,ready,failed', 'caption' => 'sometimes|in:with,without,needs_review',
    ];

    public function ordered(string $id, array $data): Builder
    {
        [$field, $direction] = match ($data['sort'] ?? 'newest') {
            'name' => ['original_name', 'asc'],
            'size' => ['byte_size', 'desc'],
            'oldest' => ['created_at', 'asc'],
            default => ['created_at', 'desc'],
        };

        return $this->filtered($id, $data)->orderBy($field, $direction)->orderBy('id', $direction);
    }

    public function filtered(string $id, array $data): Builder
    {
        $source = DB::table('image_assets as a')->where('a.collection_id', $id)->whereNull('a.deleted_at', 'and', ($data['state'] ?? 'active') === 'trash')
            ->whereNotIn('a.id', DB::table('pending_image_deletions')->select('asset_id'))
            ->join('source_files as s', 's.id', '=', 'a.source_file_id');
        foreach (['thumbnail' => 't', 'normalize' => 'n'] as $stage => $alias) {
            $source->leftJoin("asset_outputs as $alias", fn ($join) => $join->on("$alias.asset_id", '=', 'a.id')->where("$alias.stage", $stage))
                ->leftJoin('job_items as '.$alias.'j', $alias.'j.id', '=', "$alias.item_id");
        }
        $source->leftJoin('artifacts as normalized', 'normalized.id', '=', 'n.artifact_id');
        $source->select(['normalized.width as normalized_width', 'normalized.height as normalized_height', 'a.id', 'a.frame_crop', 'a.frame_crop_version', 'a.original_name', 'a.relative_import_path', 'a.version', 'a.created_at', 'a.base_caption_locked',
            'a.base_caption_revision_id', 's.width', 's.height', 's.byte_size', 's.mime', 't.artifact_id as thumbnail_id', 'n.artifact_id as normalized_id', 'n.warning'])
            ->selectRaw("CASE WHEN tj.status IN ('failed','cancelled') OR nj.status IN ('failed','cancelled') THEN 'failed'
                WHEN t.artifact_id IS NOT NULL AND n.artifact_id IS NOT NULL THEN 'ready'
                WHEN tj.status IN ('running','publishing','succeeded') OR nj.status IN ('running','publishing','succeeded') THEN 'processing'
                ELSE 'queued' END AS processing");
        $query = DB::query()->fromSub($source, 'gallery');
        if (! empty($data['q']) || ($data['q'] ?? null) === '0') {
            $query->whereLike('relative_import_path', '%'.$data['q'].'%');
        }
        if (isset($data['processing'])) {
            $query->where('processing', $data['processing']);
        }
        if (($data['caption'] ?? null) === 'needs_review') {
            $query->whereExists(function (Builder $draft) {
                $draft->selectRaw('1')->from('draft_items as item')
                    ->join('caption_revisions as caption', 'caption.id', '=', 'item.active_caption_id')
                    ->whereColumn('item.asset_id', 'gallery.id')
                    ->whereIn('item.caption_review_state', ['stale', 'needs_review'])
                    ->whereRaw("caption.text ~ '[^[:space:]]'");
            });
        } elseif (isset($data['caption'])) {
            $query->whereNull('base_caption_revision_id', 'and', $data['caption'] === 'with');
        }

        return $query;
    }
}
