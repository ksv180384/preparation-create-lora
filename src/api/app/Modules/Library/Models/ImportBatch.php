<?php

namespace App\Modules\Library\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    use HasUuids;

    protected $fillable = ['collection_id'];

    public static function owned(string $id, string $owner): self
    {
        return self::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);
    }
}
