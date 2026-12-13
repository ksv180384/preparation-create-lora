<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\SourceFile;
use InvalidArgumentException;

class RegisterSourceFile
{
    public function execute(string $sha256, int $bytes, string $mime, int $width, int $height, array $metadata = []): SourceFile
    {
        $hash = strtolower($sha256);
        if (! preg_match('/^[a-f0-9]{64}$/D', $hash) || $bytes < 0 || $width < 1 || $height < 1) {
            throw new InvalidArgumentException('Invalid original image metadata');
        }

        return SourceFile::firstOrCreate(['sha256' => $hash], [
            'storage_key' => 'originals/'.substr($hash, 0, 2).'/'.$hash,
            'byte_size' => $bytes,
            'mime' => $mime,
            'width' => $width,
            'height' => $height,
            'original_metadata' => $metadata,
        ]);
    }
}
