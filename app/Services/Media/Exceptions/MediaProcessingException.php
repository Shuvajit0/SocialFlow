<?php

namespace App\Services\Media\Exceptions;

use RuntimeException;

/**
 * Processing failed in a known, non-retryable way (too large, corrupt, ffmpeg error).
 */
class MediaProcessingException extends RuntimeException {}
