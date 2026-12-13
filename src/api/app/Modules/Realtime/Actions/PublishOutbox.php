<?php

namespace App\Modules\Realtime\Actions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use stdClass;

class PublishOutbox
{
    public function execute(int $limit = 20): int
    {
        $count = 0;
        while ($count < min(50, $limit) && ($event = $this->reserve())) {
            try {
                $payload = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
                $owner = DB::table('collections')->where('id', $payload['collection_id'])->value('owner_id');
                $sent = Http::withToken((string) config('studio.event_token'))
                    ->withHeaders(['X-Notification-Owner' => (string) $owner])
                    ->timeout(2)
                    ->connectTimeout(1)
                    ->withoutRedirecting()
                    ->post(rtrim(config('studio.realtime_url'), '/').'/internal/events', $payload)
                    ->ok();
            } catch (ConnectionException) {
                $sent = false;
            }
            DB::table('outbox_events')->where('id', $event->id)->where('delivery_token', $event->delivery_token)->update([
                'delivery_token' => null,
                'status' => $sent ? 'delivered' : ($event->attempt_count >= 8 ? 'needs_attention' : 'pending'),
                'available_at' => now()->addSeconds(min(300, 2 ** min(8, $event->attempt_count)) + random_int(0, 3)),
                'published_at' => $sent ? now() : null,
                'updated_at' => now(),
            ]);
            $count++;
        }

        return $count;
    }

    private function reserve(): ?stdClass
    {
        return DB::transaction(function () {
            $query = DB::table('outbox_events')->whereIn('status', ['pending', 'sending'])->where('available_at', '<=', now());
            $event = $query->orderBy('available_at')->orderBy('id')->lock(DB::getDriverName() === 'pgsql' ? 'for update skip locked' : true)->first();
            if (! $event) {
                return null;
            }
            $event->attempt_count++;
            $event->delivery_token = (string) Str::uuid();
            DB::table('outbox_events')->where('id', $event->id)->update([
                'status' => 'sending',
                'delivery_token' => $event->delivery_token,
                'attempt_count' => $event->attempt_count,
                'available_at' => now()->addSeconds(15),
                'updated_at' => now(),
            ]);

            return $event;
        });
    }
}
