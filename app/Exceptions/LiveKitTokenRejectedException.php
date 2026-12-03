<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when the configured LiveKit server actively rejects a freshly signed
 * token during pre-flight verification (e.g. mismatched key/secret or wrong
 * project URL). Its message is already sanitized for safe display to users.
 */
class LiveKitTokenRejectedException extends RuntimeException
{
}
