<?php

namespace Jacobv123\UrlData\Exceptions;

use UnexpectedValueException;

/**
 * The payload is malformed, corrupt or cannot be decoded with the current configuration.
 */
class InvalidPayloadException extends UnexpectedValueException implements UrlDataException {}
