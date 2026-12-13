<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionProposal;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class ResolveCaption
{
    public function item(string $owner, string $draft, string $id): DraftItem
    {
        return DraftItem::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->where('draft_id', $draft)->findOrFail($id);
    }

    public function proposals(DraftItem $item): array
    {
        return ['version' => $item->version, 'active' => CaptionRevision::whereKey($item->active_caption_id)->value('text'), 'proposals' => DB::table('caption_proposals as p')->join('caption_revisions as c', 'c.id', '=', 'p.caption_revision_id')->where('c.draft_item_id', $item->id)->whereNull('p.resolution')->orderByDesc('p.created_at')->get(['p.id', 'c.text', 'p.conflict_reason'])];
    }

    public function resolve(DraftItem $target, string $id, array $data): void
    {
        DB::transaction(function () use ($target, $id, $data) {
            $item = DraftItem::lockForUpdate()->findOrFail($target->id);
            VersionConflict::check($item->version, $data['expected_version']);
            $p = CaptionProposal::whereIn('caption_revision_id', CaptionRevision::where('draft_item_id', $item->id)->select('id'))->whereNull('resolution')->lockForUpdate()->findOrFail($id);
            if ($data['decision'] === 'apply') {
                $revision = CaptionRevision::findOrFail($p->caption_revision_id);
                $actual = app(CaptionFrame::class)->current($item);
                $item->active_caption_id = $revision->id;
                $item->caption_locked = true;
                $item->caption_image_sha256 = $revision->model_metadata['image_sha256'] ?? DB::table('studio_artifacts')->where('id', $revision->model_metadata['artifact_id'] ?? null)->value('sha256');
                $item->caption_review_state = 'confirmed';
                if ($actual) {
                    $item->reviewCaptionForImage($actual->sha256);
                }
                $item->version++;
                $item->save();
                $draft = $item->draft()->firstOrFail();
                app(RecordEvent::class)->execute('draft.updated', 'draft', $draft->id, $draft->version, $draft->collection_id, ['item_id' => $item->id]);
            }
            $p->resolution = $data['decision'];
            $p->save();
        });
    }
}
