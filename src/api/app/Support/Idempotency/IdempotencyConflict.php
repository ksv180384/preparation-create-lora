<?php

namespace App\Support\Idempotency;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class IdempotencyConflict extends ConflictHttpException {}
