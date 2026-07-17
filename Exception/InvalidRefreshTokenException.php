<?php

declare(strict_types=1);

namespace Inpost\VonHalsky\Exception;

use Exception;

/**
 * Exception thrown when OAuth refresh token is invalid or expired.
 *
 * This exception indicates that the refresh token has been revoked,
 * expired, or is otherwise invalid - requiring the user to re-authenticate.
 * It should NOT be thrown for temporary failures (network issues, API timeouts).
 */
class InvalidRefreshTokenException extends Exception
{
}
