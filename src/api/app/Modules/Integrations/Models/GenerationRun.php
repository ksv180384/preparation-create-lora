<?php

namespace App\Modules\Integrations\Models;

use App\Support\FailureMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property array<string,mixed> $parameters
 * @property array<string,mixed> $model_versions
 */
class GenerationRun extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return HasOne<ResultQa, $this> */
    public function qa(): HasOne
    {
        return $this->hasOne(ResultQa::class, 'run_id');
    }

    protected $appends = ['error_message'];

    public function getErrorMessageAttribute(): ?string
    {
        return FailureMessage::forCode($this->error);
    }

    protected function casts(): array
    {
        return ['parameters' => 'array', 'model_versions' => 'array', 'cancel_requested' => 'boolean'];
    }
}
