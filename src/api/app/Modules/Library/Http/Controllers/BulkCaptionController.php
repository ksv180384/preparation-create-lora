<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Library\Actions\BulkCaptions;
use App\Modules\Library\Actions\GalleryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BulkCaptionController
{
    public function preview(Request $r, string $id, BulkCaptions $action): JsonResponse
    {
        $rules = [
            'scope' => 'required|in:selected,filtered',
            'ids' => 'required_if:scope,selected|array|list', 'ids.*' => 'uuid|distinct',
            'filters' => 'sometimes|array:q,processing,caption,state',
            'find' => 'required|string|max:4096',
            'replace' => 'present|nullable|string|max:4096',
            'include_locked' => 'boolean',
        ];
        foreach (GalleryQuery::FILTERS as $field => $rule) {
            $rules['filters.'.$field] = $rule;
        }
        $data = $r->validate($rules);
        abort_if(($data['filters']['state'] ?? 'active') === 'trash', 422);

        return response()->json(['data' => $action->preview($r->session()->get('owner_id'), $id, $data)]);
    }

    public function change(Request $r, string $id, string $command, BulkCaptions $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($r->session()->get('owner_id'), $id, $command === 'undo')]);
    }
}
