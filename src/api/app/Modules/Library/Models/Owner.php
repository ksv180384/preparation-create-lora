<?php

namespace App\Modules\Library\Models;

use Database\Factories\OwnerFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(OwnerFactory::class)]
class Owner extends Model
{
    /** @use HasFactory<OwnerFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['name'];

    /** @return HasMany<Collection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }
}
