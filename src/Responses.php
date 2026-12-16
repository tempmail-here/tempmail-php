<?php
declare(strict_types=1);

namespace TempMailHere;

final readonly class Usage
{
    public function __construct(public Limits $usage, public string $requestId) {}
}

final readonly class Limits
{
    public function __construct(
        public int $included,
        public ?int $cap,
        public int $limit,
        public int $used,
        public int $remaining,
        public string $resetAt,
        public int $perMinute,
    ) {}
}

final readonly class Domains
{
    /** @param list<string> $domains */
    public function __construct(public array $domains, public string $requestId) {}
}

readonly class Inbox
{
    public function __construct(
        public string $id,
        public string $address,
        public string $expiresAt,
        public bool $short,
    ) {}
}

final readonly class InboxResponse extends Inbox
{
    public function __construct(Inbox $inbox, public string $requestId)
    {
        parent::__construct($inbox->id, $inbox->address, $inbox->expiresAt, $inbox->short);
    }
}

/** @template T of Inbox|Summary */
final readonly class Page
{
    /** @param list<T> $items */
    public function __construct(public array $items, public ?string $next, public string $requestId) {}
}

final readonly class Summary
{
    public function __construct(
        public string $id,
        public ?string $sender,
        public ?string $subject,
        public string $receivedAt,
        public ?int $rawSize,
        public ?int $hasAttachments,
    ) {}
}

final readonly class Attachment
{
    public function __construct(public int $id, public string $filename) {}
}

final readonly class Message
{
    /** @param list<Attachment> $attachments */
    public function __construct(
        public string $id,
        public ?string $sender,
        public ?string $subject,
        public string $receivedAt,
        public ?int $rawSize,
        public ?string $text,
        public array $attachments,
        public string $requestId,
    ) {}

    public function __debugInfo(): array
    {
        return ['requestId' => $this->requestId];
    }
}
