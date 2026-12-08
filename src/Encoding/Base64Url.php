<?php

namespace Jacobv123\UrlData\Encoding;

use Jacobv123\UrlData\Exceptions\InvalidPayloadException;

/**
 * Unpadded base64url (RFC 4648 §5), which is safe to use in URLs without percent-encoding.
 */
final class Base64Url
{
    public static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Also accepts the legacy format: standard base64 that was percent-encoded with urlencode().
     *
     * @throws InvalidPayloadException
     */
    public static function decode(string $data): string
    {
        if (str_contains($data, '%')) {
            $data = rawurldecode($data);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        if ($decoded === false) {
            throw new InvalidPayloadException('The payload is not valid base64.');
        }

        return $decoded;
    }
}
