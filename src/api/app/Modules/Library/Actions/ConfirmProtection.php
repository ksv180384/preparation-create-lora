<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\UserFacingHttpException;
use Illuminate\Support\Facades\DB;

class ConfirmProtection
{
    public function execute(string $owner, string $id, string $revision, string $image): void
    {
        DB::transaction(function () use ($owner, $id, $revision, $image) {
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            throw_unless($asset->active_protection_id === $revision, UserFacingHttpException::class, 409, 'Маска изменилась. Проверьте новое выделение.');
            $mask = ProtectionRevision::where('asset_id', $id)->findOrFail($revision);
            $sameImage = DB::table('asset_outputs as o')->join('artifacts as a', 'a.id', '=', 'o.artifact_id')
                ->where('o.asset_id', $id)->where('o.stage', 'normalize')->where('a.id', $image)
                ->where('a.width', $mask->normalized_width)->where('a.height', $mask->normalized_height)->exists();
            throw_unless($sameImage, UserFacingHttpException::class, 409, 'Исходник изменился. Обновите просмотр маски.');
            if ($mask->reviewStateFor($asset) === 'confirmed') {
                return;
            }
            $asset->confirmed_protection_id = $revision;
            $asset->version++;
            $asset->save();
            app(RecordEvent::class)->execute('asset.updated', 'asset', $id, $asset->version, $asset->collection_id, ['protection_revision_id' => $revision]);
        }, 3);
    }
}
