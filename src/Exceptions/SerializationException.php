<?php

namespace Jacobv123\UrlData\Exceptions;

use RuntimeException;

/**
 * The data could not be serialized or compressed.
 */
class SerializationException extends RuntimeException implements UrlDataException {}
