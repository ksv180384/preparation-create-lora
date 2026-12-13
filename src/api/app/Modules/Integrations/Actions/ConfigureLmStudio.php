<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Library\Models\Owner;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConfigureLmStudio
{
    public function show(string $owner): array
    {
        $row = DB::table('lm_settings')->where('owner_id', $owner)->latest('version')->first();

        return [
            'version' => $row->version ?? 0,
            'base_url' => $row->base_url ?? 'http://host.docker.internal:1234/v1',
            'native_url' => $row->native_url ?? null,
            'model' => $row->model ?? '',
            'timeout' => $row->timeout ?? 180,
            'has_token' => ! empty($row->secret),
            'confirmed_external_url' => $row->confirmed_external_url ?? null,
        ];
    }

    public function save(string $owner, array $data): array
    {
        return DB::transaction(function () use ($owner, $data) {
            Owner::lockForUpdate()->findOrFail($owner);
            $previous = DB::table('lm_settings')->where('owner_id', $owner)->latest('version')->first();
            VersionConflict::check((int) ($previous->version ?? 0), $data['expected_version']);
            $base = $this->url($data['base_url']);
            $native = empty($data['native_url']) ? null : $this->url($data['native_url']);
            if ($native && $this->origin($native) !== $this->origin($base)) {
                throw ValidationException::withMessages(['native_url' => 'Оба API должны принадлежать одному серверу.']);
            }
            $confirmed = $this->checkDestination($base, $data['confirmed_external_url'] ?? null);
            $secret = array_key_exists('token', $data) ? (filled($data['token']) ? Crypt::encryptString($data['token']) : null) : ($previous->secret ?? null);
            if ($previous && $this->origin($base) !== $this->origin($previous->base_url) && ! array_key_exists('token', $data)) {
                $secret = null;
            }
            DB::table('lm_settings')->insert([
                'id' => (string) Str::uuid(),
                'owner_id' => $owner,
                'version' => ($previous->version ?? 0) + 1,
                'base_url' => $base,
                'confirmed_external_url' => $confirmed,
                'native_url' => $native,
                'model' => $data['model'],
                'secret' => $secret,
                'timeout' => $data['timeout'] ?? 180,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $this->show($owner);
        });
    }

    public function checkDestination(string $base, ?string $confirmation): ?string
    {
        $base = $this->url($base);
        $host = strtolower((string) parse_url($base, PHP_URL_HOST));
        if (in_array($host, ['host.docker.internal', 'localhost', '127.0.0.1', '[::1]'], true)) {
            return null;
        }
        if ($confirmation === null || ! hash_equals($base, rtrim($confirmation, '/'))) {
            throw ValidationException::withMessages([
                'confirmed_external_url' => 'Подтвердите отправку данных на указанный внешний адрес.',
            ]);
        }

        return $base;
    }

    private function origin(string $url): string
    {
        return strtolower(parse_url($url, PHP_URL_SCHEME).'://'.parse_url($url, PHP_URL_HOST)).':'.(parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https:') ? 443 : 80));
    }

    private function url(string $url): string
    {
        $parts = parse_url($url);
        if (str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url) || ! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw ValidationException::withMessages(['base_url' => 'Укажите адрес HTTP(S) без учётных данных и параметров.']);
        }

        return rtrim($url, '/');
    }
}
