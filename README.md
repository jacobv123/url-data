# url-data

Serialize, compress and URL-encode arrays into compact payloads (and back).

```php
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\UrlData;

$payload = (new UrlData(['name' => 'Example']))->toString();

UrlData::from($payload)->data('name'); // "Example"

$config = new UrlDataConfig(compressionDriver: 'gzip', serializationDriver: 'msgpack');
```

- Serialization drivers: `json` (default), `msgpack` (supports enums and PHP objects).
- Compression drivers: `zstd` (default when `ext-zstd` is installed, otherwise gzip) and `gzip`.

Payloads are encoded as unpadded URL-safe base64 (no percent-encoding needed). Data that compression would not shrink is stored uncompressed behind a 1-byte marker, and the `gzip` driver uses raw deflate to avoid the gzip header. Payloads produced by earlier versions (percent-encoded base64, full gzip streams) can still be decoded.

> The payload is not encrypted. Do not use the `msgpack` driver to decode untrusted input: it restores PHP objects via `unserialize()`.

## Testing

```sh
composer install
composer test
```

## License

This package is open-sourced software licensed under the [MIT license](LICENSE).
