<?php

namespace App\Modules\Library\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ImportItem extends Model
{
    use HasUuids;

    protected $hidden = ['caption_text', 'pair_key', 'sha256'];

    public function isText(): bool
    {
        return strtolower(pathinfo($this->relative_path, PATHINFO_EXTENSION)) === 'txt';
    }

    public static function pairKey(string $path): string
    {
        return hash('sha256', preg_replace('~\\.[^./]+$~u', '', $path));
    }

    protected $guarded = [];

    public function stagingKey(): string
    {
        return 'imports/'.$this->id.'/'.$this->sha256;
    }
}
