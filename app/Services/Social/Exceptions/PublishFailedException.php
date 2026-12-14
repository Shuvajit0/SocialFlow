<?php

namespace App\Services\Social\Exceptions;

/**
 * The platform certainly did NOT accept the post, so it is safe to retry.
 */
class PublishFailedException extends SocialProviderException {}
