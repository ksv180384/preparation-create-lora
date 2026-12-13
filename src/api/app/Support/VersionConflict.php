<?php

namespace App\Support;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class VersionConflict extends ConflictHttpException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('Версия изменилась.');
    }

    public static function check(int $actual, int $expected): void
    {
        if ($actual !== $expected) {
            throw new self($actual);
        }
    }
}
