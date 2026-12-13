<?php

namespace App\Modules\Realtime\Actions;

use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Str;

class IssueTicket
{
    public function execute(string $owner, array $rooms): array
    {
        $secret = config('studio.ticket_secret');
        abort_unless(is_string($secret) && strlen($secret) >= 32, 503);
        $collections = Collection::where('owner_id', $owner);
        foreach ($rooms as $room) {
            if ($room === 'owner:notifications') {
                continue;
            }
            [$type,$id] = array_pad(explode(':', $room, 2), 2, '');
            abort_unless(Str::isUuid($id), 403);
            $allowed = match ($type) {
                'collection' => (clone $collections)->whereKey($id)->exists(),
                'job' => Job::whereIn('collection_id', (clone $collections)->select('id'))->whereKey($id)->exists(),
                default => false,
            };
            abort_unless($allowed, 403);
        }
        $issued = now()->timestamp;
        $expires = $issued + 300;
        $header = $this->encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $body = $this->encode(json_encode([
            'iss' => 'studio-api',
            'aud' => 'realtime',
            'sub' => $owner,
            'iat' => $issued,
            'exp' => $expires,
            'jti' => (string) Str::uuid(),
            'rooms' => array_values(array_unique($rooms)),
        ], JSON_THROW_ON_ERROR));
        $signed = $header.'.'.$body;

        return [
            'ticket' => $signed.'.'.$this->encode(hash_hmac('sha256', $signed, $secret, true)),
            'expires_at' => $expires,
        ];
    }

    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
