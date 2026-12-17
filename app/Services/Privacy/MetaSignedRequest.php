<?php

namespace App\Services\Privacy;

/**
 * Parses and verifies a Meta `signed_request` (data deletion callback):
 * "<signature>.<payload>", both base64url; the signature is the raw
 * HMAC-SHA256 of the encoded payload with the app secret.
 */
final class MetaSignedRequest
{
    /**
     * The decoded payload, or null when it is malformed, not HMAC-SHA256 or
     * the signature does not match (also when no secret is configured).
     *
     * @return array<string, mixed>|null
     */
    public static function parse(mixed $signedRequest, ?string $secret): ?array
    {
        if (! is_string($signedRequest) || blank($secret) || substr_count($signedRequest, '.') !== 1) {
            return null;
        }

        [$encodedSignature, $encodedPayload] = explode('.', $signedRequest, 2);

        $signature = self::decode($encodedSignature);
        $json = self::decode($encodedPayload);

        if ($signature === null || $json === null) {
            return null;
        }

        $payload = json_decode($json, true);

        if (! is_array($payload) || strtoupper((string) ($payload['algorithm'] ?? '')) !== 'HMAC-SHA256') {
            return null;
        }

        $expected = hash_hmac('sha256', $encodedPayload, (string) $secret, true);

        return hash_equals($expected, $signature) ? $payload : null;
    }

    /**
     * For tests and docs: what Meta sends.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function make(array $payload, string $secret): string
    {
        $encoded = self::encode((string) json_encode($payload));

        return self::encode(hash_hmac('sha256', $encoded, $secret, true)).'.'.$encoded;
    }

    protected static function decode(string $value): ?string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_\-]+={0,2}$/', $value) !== 1) {
            return null;
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    protected static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
