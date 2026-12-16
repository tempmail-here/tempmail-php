<?php
declare(strict_types=1);

namespace TempMailHere;

final class ApiError extends \RuntimeException
{
    private const KNOWN = [
        'invalid_request', 'invalid_cursor', 'invalid_domain', 'invalid_username',
        'invalid_key', 'premium_required', 'insufficient_scope', 'not_found',
        'inbox_not_found', 'message_not_found', 'attachment_not_found',
        'download_unavailable', 'method_not_allowed', 'address_unavailable',
        'mailbox_limit', 'rate_limited', 'quota_exhausted', 'premium_custom_limit',
        'service_unavailable', 'domains_unavailable', 'storage_unavailable',
    ];

    public function __construct(
        public readonly string $error,
        public readonly int $status = 0,
        public readonly ?int $retryAfter = null,
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($error, $status);
    }

    /** @internal */
    public static function fromResponse(int $status, #[\SensitiveParameter] string $body, array $headers): self
    {
        $error = json_decode($body)?->error ?? null;
        $delay = $headers['retry-after'] ?? '';
        $id = $headers['x-request-id'] ?? '';
        return new self(
            in_array($error, self::KNOWN, true) ? $error : 'http_error',
            $status,
            preg_match('/^[0-9]{1,10}$/D', $delay) ? (int)$delay : null,
            Decoder::isUuid($id) ? $id : null,
        );
    }
}
