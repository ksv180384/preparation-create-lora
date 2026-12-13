<?php

namespace App\Support;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** An HTTP failure whose message is intended for the studio user. */
final class UserFacingHttpException extends HttpException {}
