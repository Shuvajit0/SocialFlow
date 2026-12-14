<?php

namespace App\Services\Media\Exceptions;

use RuntimeException;

/**
 * A post's media is still being processed; publishing must wait.
 */
class MediaNotReadyException extends RuntimeException {}
