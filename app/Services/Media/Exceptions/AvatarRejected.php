<?php

namespace App\Services\Media\Exceptions;

use RuntimeException;

/**
 * The avatar URL or its content was refused (not https, private address,
 * too big, not an image...). The channel then shows its initials.
 */
class AvatarRejected extends RuntimeException {}
