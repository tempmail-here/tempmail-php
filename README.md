# TempMail.here for PHP

Receive temporary email in applications you control. This synchronous [TempMail.here](https://tempmail.here/) client covers all 11 [public API operations](https://tempmail.here/docs/) with typed responses, bounded polling and binary downloads.

## Install from source

Use PHP 8.2 or newer with ext-curl and Composer. To try the checkout directly:

```sh
git clone https://github.com/tempmail-here/tempmail-php.git
cd tempmail-php
composer install
```

For an existing application, add the checkout as a Composer path repository and require `tempmail-here/sdk:@dev`. Pin a reviewed revision of the checkout. A Packagist release is not required.

## Quick start

Create a read-only key in [API keys](https://tempmail.here/account/api-keys/) with active Premium. Set TEMPMAIL_KEY in your server's secret manager. You can also pass the key to the Client constructor. Only creation and deletion require read/write access.

Run `php examples/usage.php` to check the remaining quota. In your application, load Composer's autoloader and call:

```php
use TempMailHere\ApiError;
use TempMailHere\Client;

try {
    $client = new Client();
    echo $client->usage()->usage->remaining, PHP_EOL;
} catch (ApiError $e) {
    fwrite(STDERR, "$e->status $e->error\n");
    exit(1);
}
```

## Inboxes and messages

[Read the first original email](examples/inbox.php) by calling this function with a client and an active inbox ID. An empty page costs one call. A successful download brings the total to two.

```php
function firstOriginal(Client $client, string $inboxId): ?string
{
    $summary = $client->listMessages($inboxId)->items[0] ?? null;
    if (!$summary) {
        return null;
    }
    return $client->downloadRaw($inboxId, $summary->id);
}
```

| Operation | Method |
| --- | --- |
| Domains and quota | `domains()`, `usage()` |
| Inboxes | `listInboxes($before)`, `createInbox($username, $domain)`, `getInbox($inboxId)`, `deleteInbox($inboxId)` |
| Messages | `listMessages($inboxId, $before)`, `getMessage($inboxId, $messageId)`, `deleteMessage($inboxId, $messageId)` |
| Binary strings | `downloadRaw($inboxId, $messageId)`, `downloadAttachment($inboxId, $messageId, $index)` |

Omit both creation parameters for a random address. Choose a domain from the domains response for explicit selection. Use decimal strings for inbox and message IDs. The attachment index is a zero-based integer from message detail. Omit the cursor on the first page and pass the response's next value as before until null. Pages hold up to 25 results.

## Waiting and quotas

`waitForMessage($inboxId, afterId: $lastId)` looks for a larger numeric ID on the newest page. Omit afterId to accept existing mail. Use pagination to handle bursts. Defaults are intervalMs 10000, timeoutMs 60000 and maxAttempts 6. The first request runs immediately. The Client timeoutMs defaults to 10000 per request. For cooperative cancellation, pass a cancelled closure returning true to the Client constructor. It runs before requests, during cURL progress and between checks. Each request uses a local cURL handle released on return.

All account keys share 10 requests per UTC minute. Usage checks count only against the minute limit. Other successes, including empty polls and downloads, each cost one monthly call. Monthly and annual Premium include 200 and 300 calls respectively per UTC month, subject to a lower account cap.

## Errors and security

ApiError exposes status, error, retryAfter in seconds when present and requestId when available. Handle timeout and cancelled separately. Check your key on 401, scope and Premium on 403, and expiry or ownership on 404. Stop on 429 and respect retryAfter or the monthly reset. No calls are retried automatically. Retry transient reads only with bounded backoff and adequate budget. Check existing resources before repeating uncertain writes.

Keep keys out of browser code. Never log headers, mailbox data, verification codes or exception arguments. Treat attachment names and content as untrusted. Deleting an inbox ends access.

## Development

Run `composer test` for offline fixture checks, examples and loopback HTTP integration tests. See the [contract](https://github.com/tempmail-here/tempmail-api), [release guide](https://github.com/tempmail-here/tempmail-api/blob/main/MAINTENANCE.md) and [contribution guide](https://github.com/tempmail-here/.github/blob/main/CONTRIBUTING.md). Contact support@tempmail.here privately with a request ID.

## License

[MIT](LICENSE)
