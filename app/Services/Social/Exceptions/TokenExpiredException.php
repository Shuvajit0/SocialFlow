<?php

namespace App\Services\Social\Exceptions;

/**
 * The access/refresh token is invalid or revoked. Nothing was published;
 * the channel must be reconnected by the user.
 */
class TokenExpiredException extends SocialProviderException {}
