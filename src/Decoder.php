<?php
declare(strict_types=1);

namespace TempMailHere;

/** @internal */
final class Decoder
{
    public static function isUuid(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $id);
    }

    public static function validId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[1-9][0-9]{0,19}$/D', $value)
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }

    private static function require(bool $valid): void
    {
        if (!$valid) {
            throw new ApiError('invalid_response');
        }
    }

    private static function check(#[\SensitiveParameter] mixed $object, array $fields): void
    {
        self::require(is_object($object));
        foreach ($fields as $name => $type) {
            self::require(property_exists($object, $name));
            $v = $object->$name;
            if ($v === null && str_starts_with($type, '?')) {
                continue;
            }
            self::require(match (ltrim($type, '?')) {
                'id' => self::validId($v),
                'string' => is_string($v),
                'int' => is_int($v) && $v >= 0,
                'bool' => is_bool($v),
                'flag' => $v === 0 || $v === 1,
                'list' => is_array($v),
            });
        }
    }

    private const MAIL = [
        'id' => 'id', 'sender' => '?string', 'subject' => '?string',
        'receivedAt' => 'string', 'rawSize' => '?int',
    ];

    public static function envelope(#[\SensitiveParameter] string $body): object
    {
        $data = json_decode($body);
        self::require(self::isUuid($data->requestId ?? null));
        return $data;
    }

    public static function usage(#[\SensitiveParameter] object $data): Usage
    {
        $u = $data->usage ?? null;
        self::check($u, [
            'included' => 'int', 'cap' => '?int', 'limit' => 'int', 'used' => 'int',
            'remaining' => 'int', 'resetAt' => 'string', 'perMinute' => 'int',
        ]);
        return new Usage(new Limits($u->included, $u->cap, $u->limit, $u->used, $u->remaining, $u->resetAt, $u->perMinute), $data->requestId);
    }

    public static function domains(#[\SensitiveParameter] object $data): Domains
    {
        self::check($data, ['domains' => 'list']);
        foreach ($data->domains as $domain) {
            self::require(is_string($domain));
        }
        return new Domains($data->domains, $data->requestId);
    }

    public static function inbox(#[\SensitiveParameter] mixed $v): Inbox
    {
        self::check($v, ['id' => 'id', 'address' => 'string', 'expiresAt' => 'string', 'short' => 'bool']);
        return new Inbox($v->id, $v->address, $v->expiresAt, $v->short);
    }

    private static function summary(#[\SensitiveParameter] mixed $v): Summary
    {
        self::check($v, self::MAIL + ['hasAttachments' => '?flag']);
        return new Summary($v->id, $v->sender, $v->subject, $v->receivedAt, $v->rawSize, $v->hasAttachments);
    }

    public static function page(#[\SensitiveParameter] object $data, bool $messages): Page
    {
        self::check($data, ['items' => 'list', 'next' => '?id']);
        $items = [];
        foreach ($data->items as $item) {
            $items[] = $messages ? self::summary($item) : self::inbox($item);
        }
        return new Page($items, $data->next, $data->requestId);
    }

    public static function message(#[\SensitiveParameter] object $v): Message
    {
        self::check($v, self::MAIL + ['text' => '?string', 'attachments' => 'list']);
        $files = [];
        foreach ($v->attachments as $file) {
            self::check($file, ['id' => 'int', 'filename' => 'string']);
            $files[] = new Attachment($file->id, $file->filename);
        }
        return new Message($v->id, $v->sender, $v->subject, $v->receivedAt, $v->rawSize, $v->text, $files, $v->requestId);
    }
}
