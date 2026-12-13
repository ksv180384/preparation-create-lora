<?php

namespace App\Modules\Jobs\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Job extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $table = 'studio_jobs';
}
