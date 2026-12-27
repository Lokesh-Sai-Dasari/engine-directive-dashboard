<?php
declare(strict_types=1);
// GET api.php?what=summary | search (q, maker, kind, status, page) | chain (number)
require __DIR__ . '/../src/Store.php';
require __DIR__ . '/../src/Reader.php';
header('Content-Type: application/json');
$get = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
try {
    $store = new Store(__DIR__ . '/../data/directives.sqlite');
    $out = match ($get('what')) {
        'summary' => $store->summary(),
        'search' => $store->search(['q' => mb_substr($get('q'), 0, 200), 'maker' => $get('maker'), 'kind' => $get('kind'), 'status' => $get('status')], max(1, (int)$get('page'))),
        'chain' => Reader::numbers($get('number')) ? $store->chain(Reader::numbers($get('number'))[0]) : null,
        default => null,
    };
    if ($out === null) { http_response_code(400); $out = ['error' => 'Use what=summary, what=search or what=chain with a directive number such as 2019-03-04']; }
} catch (Throwable $e) {
    error_log((string)$e); http_response_code(500); $out = ['error' => 'The data could not be read'];
}
echo json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
