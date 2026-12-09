<?php

namespace Jacobv123\UrlData\Exceptions;

use RuntimeException;

/**
 * The encoded payload exceeds `maxLength`, or the decompressed data exceeds `maxDecompressedLength`.
 */
class PayloadTooLargeException extends RuntimeException implements UrlDataException {}
