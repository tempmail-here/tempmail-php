<?php
declare(strict_types=1);

namespace TempMailHere;

use Closure;
use InvalidArgumentException;

final class Client
{
    private readonly string $key;

    /** @param null|Closure():bool $cancelled Return true to stop a request or polling loop. */
    public function __construct(
        #[\SensitiveParameter] ?string $key = null,
        private readonly int $timeoutMs = 10000,
        private readonly ?Closure $cancelled = null,
    ) {
        $key ??= getenv('TEMPMAIL_KEY') ?: '';
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $key)) {
            throw new InvalidArgumentException('Missing or invalid API key');
        }
        self::duration($timeoutMs);
        $this->key = $key;
    }

    public function __debugInfo(): array
    {
        return ['timeoutMs' => $this->timeoutMs];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Client serialization is disabled');
    }

    private static function duration(int $ms): void
    {
        if ($ms < 1 || $ms > 2147483647) {
            throw new InvalidArgumentException('Invalid duration');
        }
    }

    private static function id(string $id): string
    {
        if (!Decoder::validId($id)) {
            throw new InvalidArgumentException('Invalid ID');
        }
        return $id;
    }

    private static function cursor(?string $before): string
    {
        return $before === null ? '' : '?before=' . self::id($before);
    }

    private static function messages(string $inboxId): string
    {
        return '/inboxes/' . self::id($inboxId) . '/messages';
    }

    private static function message(string $inboxId, string $messageId): string
    {
        return self::messages($inboxId) . '/' . self::id($messageId);
    }

    private function checkCancellation(): void
    {
        if ($this->cancelled && ($this->cancelled)()) {
            throw new ApiError('cancelled');
        }
    }

    private function request(
        string $path,
        string $method = 'GET',
        ?string $body = null,
        string $mime = 'application/json',
        ?int $remainingMs = null,
    ): string {
        $this->checkCancellation();
        $curl = curl_init('https://tempmail.here/api/v1' . $path);
        if (!$curl) {
            throw new ApiError('network_error');
        }
        $headers = [];
        $out = ['Authorization: Bearer ' . $this->key];
        if ($body !== null) {
            $out[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => min($remainingMs ?? $this->timeoutMs, $this->timeoutMs),
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $out,
            CURLOPT_NOPROGRESS => $this->cancelled === null,
            CURLOPT_XFERINFOFUNCTION => fn (): int => $this->cancelled && ($this->cancelled)() ? 1 : 0,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower($name)] = trim($value);
                }
                return strlen($line);
            },
        ]);
        $result = curl_exec($curl);
        if ($result === false) {
            throw new ApiError(match (curl_errno($curl)) {
                CURLE_OPERATION_TIMEDOUT => 'timeout',
                CURLE_ABORTED_BY_CALLBACK => 'cancelled',
                default => 'network_error',
            });
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status >= 300) {
            throw ApiError::fromResponse($status, $result, $headers);
        }
        $expected = match ($method) {
            'DELETE' => 204, 'POST' => 201, default => 200,
        };
        if ($status !== $expected || ($status !== 204 && explode(';', $headers['content-type'] ?? '')[0] !== $mime)) {
            throw new ApiError('invalid_response', $status);
        }
        return $result;
    }

    public function usage(): Usage
    {
        return Decoder::usage(Decoder::envelope($this->request('/usage')));
    }

    public function domains(): Domains
    {
        return Decoder::domains(Decoder::envelope($this->request('/domains')));
    }

    /** @return Page<Inbox> */
    public function listInboxes(?string $before = null): Page
    {
        return Decoder::page(Decoder::envelope($this->request('/inboxes' . self::cursor($before))), false);
    }

    public function createInbox(?string $username = null, ?string $domain = null): InboxResponse
    {
        $fields = array_filter(compact('username', 'domain'), static fn ($value) => $value !== null);
        $body = json_encode((object)$fields, JSON_THROW_ON_ERROR);
        $data = Decoder::envelope($this->request('/inboxes', 'POST', $body));
        return new InboxResponse(Decoder::inbox($data), $data->requestId);
    }

    public function getInbox(string $inboxId): InboxResponse
    {
        $data = Decoder::envelope($this->request('/inboxes/' . self::id($inboxId)));
        return new InboxResponse(Decoder::inbox($data), $data->requestId);
    }

    public function deleteInbox(string $inboxId): void
    {
        $this->request('/inboxes/' . self::id($inboxId), 'DELETE');
    }

    /** @return Page<Summary> */
    public function listMessages(string $inboxId, ?string $before = null): Page
    {
        return $this->messagePage($inboxId, $before, $this->timeoutMs);
    }

    private function messagePage(string $inboxId, ?string $before, int $remainingMs): Page
    {
        $path = self::messages($inboxId) . self::cursor($before);
        return Decoder::page(Decoder::envelope($this->request($path, remainingMs: $remainingMs)), true);
    }

    public function getMessage(string $inboxId, string $messageId): Message
    {
        return Decoder::message(Decoder::envelope($this->request(self::message($inboxId, $messageId))));
    }

    public function deleteMessage(string $inboxId, string $messageId): void
    {
        $this->request(self::message($inboxId, $messageId), 'DELETE');
    }

    public function downloadRaw(string $inboxId, string $messageId): string
    {
        return $this->request(self::message($inboxId, $messageId) . '/raw', mime: 'message/rfc822');
    }

    public function downloadAttachment(string $inboxId, string $messageId, int $index): string
    {
        if ($index < 0 || $index > 9999999) {
            throw new InvalidArgumentException('Invalid attachment index');
        }
        $path = self::message($inboxId, $messageId) . '/attachments/' . $index;
        return $this->request($path, mime: 'application/octet-stream');
    }

    public function waitForMessage(
        string $inboxId,
        ?string $afterId = null,
        int $intervalMs = 10000,
        int $timeoutMs = 60000,
        int $maxAttempts = 6,
    ): Summary {
        self::duration($intervalMs);
        self::duration($timeoutMs);
        if ($maxAttempts < 1) {
            throw new InvalidArgumentException('Invalid attempt count');
        }
        $after = $afterId === null ? '0' : self::id($afterId);
        $deadline = hrtime(true) + $timeoutMs * 1000000;
        for ($i = 0; $i < $maxAttempts; $i++) {
            if ($i > 0) {
                $wake = min($deadline, hrtime(true) + $intervalMs * 1000000);
                while (($ns = $wake - hrtime(true)) > 0) {
                    $this->checkCancellation();
                    usleep((int)min(50000, ceil($ns / 1000)));
                }
            }
            $remaining = (int)ceil(($deadline - hrtime(true)) / 1000000);
            if ($remaining <= 0) {
                break;
            }
            foreach ($this->messagePage($inboxId, null, $remaining)->items as $item) {
                if (strlen($item->id) > strlen($after)
                    || (strlen($item->id) === strlen($after) && strcmp($item->id, $after) > 0)) {
                    return $item;
                }
            }
        }
        throw new ApiError('timeout');
    }
}
