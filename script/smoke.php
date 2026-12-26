<?php

// Uses a running demo the way a visitor and a program would, for a bit more than a minute.
// Usage: php script/smoke.php http://127.0.0.1:8080   (inside the container)

[, $base] = $argv;
$failed = false;

/** @return array{int, string, list<string>} status, body, headers */
function call(string $method, string $url, array $headers = [], array $form = []): array
{
    $body = @file_get_contents($url, false, stream_context_create(['http' => [
        'method' => $method, 'header' => ['Content-Type: application/x-www-form-urlencoded', ...$headers],
        'content' => http_build_query($form), 'ignore_errors' => true, 'timeout' => 20, 'follow_location' => 0,
    ]]));
    $answer = http_get_last_response_headers() ?? [];
    preg_match('/ (\d{3})/', $answer[0] ?? '', $status);

    return [(int) ($status[1] ?? 0), (string) $body, $answer];
}

function check(string $what, bool $ok, string $seen = ''): void
{
    global $failed;
    $failed = $failed || ! $ok;
    echo $ok ? "ok    $what\n" : "FAIL  $what: $seen\n";
}

for ($i = 0; call('GET', "$base/up")[0] !== 200; $i++) {
    $i < 60 || exit("The server did not start.\n");
    sleep(1);
}

// A program adds 20 requests, and one of them twice.
preg_match('/Token: (\S+)/', (string) shell_exec('php artisan fairshare:manager smoke@example.test --token=smoke'), $token);
$program = ["Authorization: Bearer $token[1]", 'Accept: application/json'];
$add = fn (int $n) => call('POST', "$base/api/requests", [...$program, "Idempotency-Key: $n"], [
    'area' => 'north', 'skill' => 'plumbing', 'details' => "Tap $n", 'day' => gmdate('Y-m-d', time() + 86400),
]);
$codes = array_map(fn (int $n) => $add($n)[0], [...range(1, 20), 20]);
check('adds 20 requests, and the repeated one only once', $codes === [...array_fill(0, 20, 201), 200], implode(' ', $codes));

$requests = function () use ($base, $program): array {
    $found = [];
    foreach (json_decode(call('GET', "$base/api/requests", $program)[1], true)['data'] as $request) {
        $found[$request['status']][] = $request['id'];
    }

    return $found;
};
for ($i = 0; isset($requests()['waiting']) && $i < 40; $i++) {
    usleep(500_000);
}
// Ada 4, Bram 3, Emeka 4 and Hana 2 places, and 4 of the 5 made-up requests of today.
$now = array_map(count(...), $requests());
check('the worker shares them out, and stops when everyone is full', ($now['offered'] ?? 0) >= 13 && ! isset($now['waiting']), json_encode($now));

// A visitor behind a proxy opens the board and answers for a technician.
$proxy = ['X-Forwarded-Proto: https', 'X-Forwarded-Host: fairshare.example', 'X-Forwarded-Port: 443', 'X-Forwarded-For: 203.0.113.7'];
[$status, $board] = call('GET', "$base/", $proxy);
check('shows the board', $status === 200 && str_contains($board, 'Ada'), (string) $status);
preg_match('~https://fairshare\.example(/offers/\d+/answer\?signature=\w+)~', $board, $link);
check('writes links with the public address', isset($link[1]));
[$status, $page, $headers] = call('GET', $base.($link[1] ?? ''), $proxy);
preg_match('/_token" value="([^"]+)"/', $page, $csrf);
$cookies = implode('; ', array_map(fn (string $h) => explode(';', substr($h, 12))[0], preg_grep('/^set-cookie: /i', $headers)));
check('keeps cookies on https', (bool) preg_grep('/^set-cookie: .*session.*; secure/i', $headers), implode(' | ', $headers));
[$status] = call('POST', $base.($link[1] ?? ''), [...$proxy, "Cookie: $cookies"], ['_token' => $csrf[1] ?? '', 'answer' => 'accept']);
check('takes a yes', $status === 302 && str_contains(call('GET', $base.$link[1], $proxy)[1], 'It is yours'), (string) $status);
check('refuses the same link when it is changed', call('GET', $base.($link[1] ?? '').'0', $proxy)[0] === 403);

foreach (['/livewire' => '~src="([^"]*livewire[^"]*\.js[^"]*)"~', '/style.css' => '~href="(/style\.css[^"]*)"~'] as $name => $pattern) {
    preg_match($pattern, $board, $file);
    $path = (string) parse_url($file[1] ?? '/missing', PHP_URL_PATH);
    check("serves $name", call('GET', $base.$path)[0] === 200, $path);
}
check('hides the .env file and the database', call('GET', "$base/.env")[0] === 404 && call('GET', "$base/../storage/demo/demo.sqlite")[0] !== 200);

// Nobody answers request 6. After a minute the next person is asked.
$offers = fn () => json_decode(call('GET', "$base/api/requests/6", $program)[1], true)['data']['offers'];
for ($i = 0; count($history = $offers()) < 2 && $i < 90; $i++) {
    sleep(1);
}
check('passes offers on when the time is up', count($history) >= 2 && $history[0]['status'] === 'expired', json_encode($history));
exit($failed ? 1 : 0);
