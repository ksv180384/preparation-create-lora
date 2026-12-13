<?php

namespace App\Support\Idempotency;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ExecuteIdempotentCommand
{
    /** @param Closure(): JsonResponse $command */
    public function execute(string $scope, ?string $key, mixed $payload, Closure $command): JsonResponse
    {
        if ($key === null) {
            return $command();
        }
        if (trim($key) === '' || strlen($key) > 255) {
            throw ValidationException::withMessages(['Idempotency-Key' => ['Укажите ключ длиной от 1 до 255 байт.']]);
        }
        $hash = hash('sha256', json_encode($this->canonicalize($payload), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));

        return DB::transaction(function () use ($scope, $key, $hash, $command) {
            $identity = ['scope' => $scope, 'idempotency_key' => $key];
            $values = ['request_hash' => $hash, 'expires_at' => now()->addDay()];
            $record = DB::table('idempotency_records')->where($identity);
            // Уникальная пара сериализует в том числе два первых запроса с одним ключом.
            $inserted = $record->insertOrIgnore($identity + $values);
            if (! $inserted) {
                $saved = $record->lockForUpdate()->firstOrFail();
                if (Carbon::parse($saved->expires_at)->isFuture()) {
                    if ($saved->request_hash !== $hash) {
                        throw new IdempotencyConflict;
                    }

                    return JsonResponse::fromJsonString($saved->response_body, (int) $saved->response_status);
                }
            }

            $response = $command();
            $record->update($values + ['response_status' => $response->getStatusCode(), 'response_body' => $response->getContent()]);

            return $response;
        });
    }

    private function canonicalize(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);

            return (object) array_map($this->canonicalize(...), $fields);
        }
        if (is_array($value)) {
            return array_map($this->canonicalize(...), $value);
        }

        return $value;
    }
}
