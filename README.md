# url-data

Serialize arrays into compact, URL-safe strings (and back), for carrying state in a URL.

```php
use Jacobv123\UrlData\UrlData;

$payload = (new UrlData(['page' => 2, 'filters' => ['status' => 'active']]))->toString();
// "AHsicGFnZSI6MiwiZmlsdGVycyI6eyJzdGF0dXMiOiJhY3RpdmUifX0" - only [A-Za-z0-9_-], no percent-encoding needed

$data = UrlData::from($payload);
$data->data('page');             // 2
$data['filters']['status'];      // "active"
```

## How it works

```
array -> serialize (json | msgpack) -> compress (smallest of none | gzip | zstd) -> sign? -> base64url
```

- The smallest result wins: data that compression would not shrink is stored as is, so small payloads never grow.
- Payloads are **self-describing**. A 1 byte header records the serializer, compression and options used, so decoding does not depend on how the payload was encoded (signing keys and dictionaries must still match).
- Output is unpadded base64url, which is safe in query strings, paths and fragments.

## Requirements

PHP 8.3+. `ext-zlib` provides gzip compression. Install `ext-zstd` to also let zstd compete for the smallest result.

## Usage

### Encoding and decoding

```php
$url = UrlData::make(['id' => 42])->toUrl('https://example.com/report');
// https://example.com/report?data=AHsiaWQiOjQyfQ

$data = UrlData::fromUrl($url);                        // reads the `data` query parameter
$data = UrlData::fromUrl($url, parameter: 'state');    // or any other parameter

$data = UrlData::from($payload);       // throws a UrlDataException when invalid
$data = UrlData::tryFrom($payload);    // returns null instead
```

`UrlData` behaves like an array: `ArrayAccess`, `Countable` and `IteratorAggregate`, plus `data($key, $default)`, `has($key)` and `toArray()`.

### Configuration

Pass a `UrlDataConfig` to any method. Every option is optional.

```php
use Jacobv123\UrlData\Config\UrlDataConfig;

$config = new UrlDataConfig(
    compressionDriver: 'auto',        // 'auto' (default, smallest wins), 'none', 'gzip' or 'zstd'
    compressionLevel: 9,              // clamped to the algorithm's range (gzip 1-9, zstd 1-22)
    serializationDriver: 'json',      // 'json' (default) or 'msgpack'
    signingKey: null,                 // see "Signing"
    dictionary: null,                 // see "Dictionaries"
    maxLength: null,                  // maximum encoded length, checked when encoding and decoding
    maxDecompressedLength: 1_048_576, // decompression bomb guard
    allowedClasses: [],               // classes msgpack may restore, see "Objects and enums"
);

UrlData::from($payload, $config);
(new UrlData($data, $config))->toString();
```

Invalid options throw `InvalidConfigurationException` as soon as the config is created. Choosing `zstd` without `ext-zstd` falls back to gzip when encoding.

### Signing

Payloads are readable by anyone. Set a `signingKey` to make them tamper-proof: a 16 byte HMAC-SHA256 is appended (about 22 characters), and decoding rejects payloads that are unsigned, modified or signed with another key.

```php
$config = new UrlDataConfig(signingKey: config('app.key'));

$url = UrlData::make(['invoice' => 1001], $config)->toUrl('https://example.com/pay');
UrlData::from($payload, $config); // throws InvalidSignatureException if it was modified
```

Signing does not encrypt: the data is still visible.

### Expiry

```php
$payload = UrlData::make(['invoice' => 1001], $config)
    ->expireIn(3600)                      // or ->expireAt(new DateTimeImmutable('+1 day'))
    ->toString();

UrlData::from($payload, $config);            // throws ExpiredPayloadException once expired
UrlData::from($payload, $config)->expiresAt; // Unix timestamp
```

Expiry costs 4 bytes. Combine it with a signing key, otherwise anyone can edit the timestamp.

### Size limits

```php
$config = new UrlDataConfig(maxLength: 2000);

UrlData::make($data, $config)->toString(); // throws PayloadTooLargeException when longer than 2000 characters
```

`maxLength` is also applied to incoming payloads before any work is done. `maxDecompressedLength` (1 MiB by default) limits the decompressed size for both gzip and zstd, so a tiny malicious payload cannot expand into a huge one.

### Dictionaries

Small payloads compress poorly because they lack repetition. A dictionary is a string of the keys and values you use most. Both sides must configure the same one.

```php
$config = new UrlDataConfig(
    serializationDriver: 'msgpack',
    dictionary: 'user_id filters status active tags sort created_at page',
);
```

For a five key array this shrinks a 106 character payload to 67. Changing the dictionary invalidates existing URLs, so treat it as append-only or version it.

### Objects and enums

The `msgpack` driver can store enums and PHP objects, which `json` cannot.

```php
$config = new UrlDataConfig(serializationDriver: 'msgpack', allowedClasses: [Address::class]);
```

Enums are always restored. Objects are only restored when their class is listed in `allowedClasses`, because restoring arbitrary classes from untrusted input is unsafe. An unlisted class throws `InvalidPayloadException`. Prefer signing payloads that contain objects.

### Lower level API

`Serializer` is the stateless encode/decode pipeline that `UrlData` uses.

```php
use Jacobv123\UrlData\Serializer;

$serializer = new Serializer($config);
$payload = $serializer->encode(['a' => 1], expiresAt: time() + 60);
$decoded = $serializer->decode($payload);   // Payload { data, expiresAt }
```

## Errors

Every exception implements `Jacobv123\UrlData\Exceptions\UrlDataException`.

| Exception | Thrown when |
|---|---|
| `InvalidPayloadException` | the payload is malformed, corrupt or cannot be decoded with this config |
| `InvalidSignatureException` | (extends `InvalidPayloadException`) the signature is missing, wrong or unexpected |
| `ExpiredPayloadException` | (extends `InvalidPayloadException`) the payload has expired |
| `PayloadTooLargeException` | the encoded or decompressed size exceeds a limit |
| `InvalidConfigurationException` | a config option or expiry is invalid |
| `DriverUnavailableException` | a payload needs an extension that is not installed (e.g. `ext-zstd`) |
| `SerializationException` | the data could not be serialized or compressed |

## Payload format

After base64url decoding:

```
header (1) | expiry (4, optional) | body | signature (16, optional)
```

Header bits: `0-1` compression (0 none, 1 deflate, 2 zstd) · `2-3` serializer (0 json, 1 msgpack) · `4` signed · `5` has expiry · `6` uses dictionary · `7` reserved. The `gzip` body is raw deflate and the zstd body omits the 4 byte frame magic number.

Payloads from earlier versions (percent-encoded base64 of a bare gzip or zstd stream) can still be decoded.

## Upgrading

- `Serializer` is now a stateless class with `encode()` / `decode()`. The old fluent `Serializer::make()->decode()->decompress()->toArray()` chain is gone; use `UrlData::from()` or `Serializer::decode()`.
- The `msgpack` driver no longer restores arbitrary objects. List the classes you need in `allowedClasses`.
- `compressionDriver: null` now means "smallest wins" instead of "zstd if installed".
- Drivers throw package exceptions (`UrlDataException`) rather than `JsonException` / `RuntimeException`.
- Payloads created by this version cannot be read by earlier versions.

## Testing

```sh
composer install
composer test
```

## License

This package is open-sourced software licensed under the [MIT license](LICENSE).
