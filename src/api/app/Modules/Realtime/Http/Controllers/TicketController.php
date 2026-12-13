<?php

namespace App\Modules\Realtime\Http\Controllers;

use App\Modules\Realtime\Actions\IssueTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController
{
    public function __invoke(Request $request, IssueTicket $issuer): JsonResponse
    {
        $data = $request->validate(['rooms' => 'required|array|list|min:1|max:32', 'rooms.*' => 'required|string|max:80|distinct']);

        return response()->json([
            'data' => $issuer->execute($request->session()->get('owner_id'), $data['rooms']),
            'meta' => (object) [],
        ])->header('Cache-Control', 'private, no-store');
    }
}
