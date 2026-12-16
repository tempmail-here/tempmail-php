<?php
$cases = json_decode(file_get_contents(__DIR__ . '/../fixtures.json'), true);
$uri = $_SERVER['REQUEST_URI'];
$method = $_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json');
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer synthetic') {
    http_response_code(401);
    return;
}
$mode = $_SERVER['HTTP_USER_AGENT'] ?? '';
if ($mode === 'slow') {
    usleep(100000);
}
if (str_contains($mode, ':')) {
    [$status, $error] = explode(':', $mode);
    http_response_code((int)$status);
    header('Retry-After: 42');
    header('X-Request-ID: ' . $cases['usage']['response']['requestId']);
    echo json_encode(['error' => $error]);
    return;
}
if ($mode === 'bad') {
    echo '{"text":"private_body"}';
    return;
}
foreach ($cases as $case) {
    $url = '/api/v1' . $case['path'] . ($mode === 'before' ? '?before=34' : '');
    if ($method !== $case['method'] || $uri !== $url) {
        continue;
    }
    if ($method === 'POST' && ($_SERVER['CONTENT_TYPE'] !== 'application/json'
        || file_get_contents('php://input') !== ($mode === 'name' ? '{"username":"qa","domain":"example.org"}' : '{}'))) {
        http_response_code(400);
        return;
    }
    http_response_code($case['status']);
    if ($case['status'] === 204) {
        return;
    }
    header('Content-Type: ' . $case['type']);
    $body = $case['response'];
    if ($mode === 'empty') {
        $body['items'] = [];
    }
    echo $case['type'] === 'application/json' ? json_encode($body) : $body;
    return;
}
http_response_code(404);
