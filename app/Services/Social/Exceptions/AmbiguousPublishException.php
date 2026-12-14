<?php

namespace App\Services\Social\Exceptions;

/**
 * The request may have reached the platform (timeout, lost response).
 * The post may or may not exist; never retry blindly.
 */
class AmbiguousPublishException extends SocialProviderException {}
