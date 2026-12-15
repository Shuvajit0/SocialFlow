<?php

namespace App\Services\Posts\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The approver decided on an older version of the post than the one stored
 * (someone edited it in between). Rendered as 409.
 */
class StalePostVersion extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('This post changed since you opened it. Review the latest version.');
    }
}
