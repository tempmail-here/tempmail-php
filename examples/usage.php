<?php
require __DIR__ . '/../vendor/autoload.php';

use TempMailHere\ApiError;
use TempMailHere\Client;

try {
    $client = new Client();
    echo $client->usage()->usage->remaining, PHP_EOL;
} catch (ApiError $e) {
    fwrite(STDERR, "$e->status $e->error\n");
    exit(1);
}
