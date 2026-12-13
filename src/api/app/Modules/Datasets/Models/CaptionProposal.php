<?php

namespace App\Modules\Datasets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CaptionProposal extends Model
{
    use HasUuids;

    protected $fillable = ['caption_revision_id', 'conflict_reason'];
}
