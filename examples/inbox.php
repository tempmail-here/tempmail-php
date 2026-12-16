<?php
require __DIR__ . '/../vendor/autoload.php';

use TempMailHere\Client;

function firstOriginal(Client $client, string $inboxId): ?string
{
    $summary = $client->listMessages($inboxId)->items[0] ?? null;
    if (!$summary) {
        return null;
    }
    return $client->downloadRaw($inboxId, $summary->id);
}
