<?php

namespace App\Modules\Library\Actions;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BulkCaptions
{
    public function preview(string $owner, string $collection, array $data): array
    {
        Collection::where('owner_id', $owner)->findOrFail($collection);
        $selected = $data['scope'] === 'selected';
        $query = app(GalleryQuery::class)->filtered($collection, $selected ? [] : $data['filters'] ?? []);
        if ($selected) {
            $query->whereIn('id', $data['ids']);
        }
        $assets = $query->orderBy('id')->get(['id', 'version', 'base_caption_revision_id', 'base_caption_locked', 'original_name']);
        $captions = CaptionRevision::whereIn('id', $assets->pluck('base_caption_revision_id')->filter())->pluck('text', 'id');
        $rows = [];
        foreach ($assets as $asset) {
            $before = (string) ($captions[$asset->base_caption_revision_id] ?? '');
            $after = str_replace($data['find'], $data['replace'] ?? '', $before);
            $state = match (true) {
                $before === $after => 'no_match',mb_strlen($after) > 65535 => 'too_long',(bool) $asset->base_caption_locked && ! ($data['include_locked'] ?? false) => 'locked',default => 'ready'
            };
            $rows[] = [
                'id' => $asset->id,
                'name' => $asset->original_name,
                'version' => $asset->version,
                'revision_id' => $asset->base_caption_revision_id,
                'locked' => (bool) $asset->base_caption_locked,
                'before' => $before,
                'after' => $after,
                'state' => $state,
            ];
        }
        $id = (string) Str::uuid();
        DB::table('caption_batches')->insert([
            'id' => $id,
            'collection_id' => $collection,
            'state' => 'preview',
            'entries' => json_encode($rows, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, 'state' => 'preview', 'entries' => $rows];
    }

    public function execute(string $owner, string $id, bool $undo): array
    {
        return DB::transaction(function () use ($owner, $id, $undo) {
            $batch = DB::table('caption_batches')->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->where('id', $id)->lockForUpdate()->firstOrFail();
            $rows = json_decode($batch->entries, true, flags: JSON_THROW_ON_ERROR);
            $next = $undo ? 'undone' : 'applied';
            if ($batch->state === $next) {
                return ['id' => $id, 'state' => $next, 'entries' => $rows];
            }
            abort_unless($batch->state === ($undo ? 'applied' : 'preview'), 409);
            foreach ($rows as &$row) {
                if ($row['state'] !== ($undo ? 'applied' : 'ready')) {
                    continue;
                }
                $asset = ImageAsset::where('collection_id', $batch->collection_id)->lockForUpdate()->find($row['id']);
                $version = $undo ? $row['applied_version'] : $row['version'];
                $revision = $undo ? $row['applied_revision'] : $row['revision_id'];
                if (! $asset || $asset->version !== $version || $asset->base_caption_revision_id !== $revision) {
                    $row['state'] = $undo ? 'undo_conflict' : 'conflict';

                    continue;
                }
                $saved = app(SaveCaption::class)->execute($asset, $version, $undo ? $row['before'] : $row['after']);
                if ($undo) {
                    $asset->refresh()->forceFill(['base_caption_locked' => $row['locked']])->save();
                } else {
                    $row['applied_revision'] = $saved->id;
                    $row['applied_version'] = $version + 1;
                }
                $row['state'] = $next;
            }
            unset($row);
            DB::table('caption_batches')->where('id', $id)->update([
                'state' => $next,
                'entries' => json_encode($rows, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

            return ['id' => $id, 'state' => $next, 'entries' => $rows];
        }, 3);
    }
}
