<?php
declare(strict_types=1);

namespace TempMailHere;

use RuntimeException;

require __DIR__ . '/../vendor/autoload.php';

// Route only this test process through the loopback server.
function curl_init(string $url): \CurlHandle
{
    global $port, $mode, $calls;
    $calls++;
    check(str_starts_with($url, 'https://tempmail.here/api/v1/'));
    $curl = \curl_init("http://127.0.0.1:$port" . parse_url($url, PHP_URL_PATH)
        . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : ''));
    \curl_setopt($curl, CURLOPT_PROXY, '');
    \curl_setopt($curl, CURLOPT_USERAGENT, $mode);
    return $curl;
}

function check(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Check failed at line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
    }
}

function fails(callable $run, string $code): ApiError
{
    try {
        $run();
    } catch (ApiError $e) {
        check($e->error === $code);
        return $e;
    }
    throw new RuntimeException('Expected ' . $code);
}

$socket = stream_socket_server('tcp://127.0.0.1:0');
$port = explode(':', stream_socket_get_name($socket, false))[1];
fclose($socket);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/router.php'], [
    1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w'],
], $pipes);
try {
    for ($i = 0; $i < 100; $i++) {
        if ($ready = @fsockopen('127.0.0.1', (int)$port)) {
            fclose($ready);
            break;
        }
        usleep(20000);
    }
    check((bool)$ready);
    $calls = 0;
    $mode = 'ok';
    $client = new Client('synthetic');
    $cases = json_decode(file_get_contents(__DIR__ . '/../fixtures.json'), true);
    foreach ($cases as $name => $case) {
        preg_match_all('~/([0-9]+)~', $case['path'], $ids);
        $args = array_map(fn ($id) => $id === '0' ? 0 : $id, $ids[1]);
        $actual = $client->$name(...$args);
        check(json_decode(json_encode($actual), true) == $case['response']);
    }
    check($calls === count($cases));
    $mode = 'name';
    check($client->createInbox('qa', 'example.org')->id === '12');
    $mode = 'before';
    check($client->listMessages('12', '34')->next === null);
    check($client->listInboxes('34')->items[0]->id === '12');
    $mode = 'empty';
    $start = $calls;
    fails(fn () => $client->waitForMessage('12', intervalMs: 1, maxAttempts: 2), 'timeout');
    check($calls === $start + 2);
    $mode = 'ok';
    check($client->waitForMessage('12', '33')->id === '34');
    fails(fn () => $client->waitForMessage('12', '34', timeoutMs: 30), 'timeout');
    fails(fn () => (new Client('synthetic', cancelled: fn () => true))->usage(), 'cancelled');
    foreach (['401:invalid_key','403:insufficient_scope','404:inbox_not_found','429:quota_exhausted',
        '429:rate_limited','503:service_unavailable','500:private_body'] as $mode) {
        [$status, $error] = explode(':', $mode);
        $start = $calls;
        $code = $error === 'private_body' ? 'http_error' : $error;
        $e = fails(fn () => $client->createInbox(), $code);
        check($e->status === (int)$status && $e->retryAfter === 42 && $e->requestId !== null);
        fails(fn () => $client->deleteInbox('12'), $code);
        fails(fn () => $client->waitForMessage('12'), $code);
        check($calls === $start + 3);
    }
    $mode = 'bad';
    fails(fn () => $client->usage(), 'invalid_response');
    fails(fn () => $client->downloadRaw('12', '34'), 'invalid_response');
    foreach (['../','0','18446744073709551616'] as $bad) {
        try {
            $client->getInbox($bad);
            throw new RuntimeException('Expected invalid ID');
        } catch (\InvalidArgumentException) {}
    }
    $mode = 'ok';
    putenv('TEMPMAIL_KEY=synthetic');
    ob_start();
    require __DIR__ . '/../examples/usage.php';
    check(trim(ob_get_clean()) === '199');
    require __DIR__ . '/../examples/inbox.php';
    check(\firstOriginal($client, '12') === $cases['downloadRaw']['response']);
    $mode = 'slow';
    fails(fn () => (new Client('synthetic', 10))->usage(), 'timeout');
    echo "Passed all contract, loopback HTTP, error, polling and example checks.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
}
