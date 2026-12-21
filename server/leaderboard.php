<?php
// Car Evolution — Zero-Dependency Global Leaderboard API (PHP 7.4+ / 8.x)
// Upload this single file to: https://carevolution.muharremsarigol.com/leaderboard.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$dataFile = __DIR__ . '/scores.json';
if (!file_exists($dataFile)) {
    @file_put_contents($dataFile, '{}');
}

function loadScores($file) {
    $raw = @file_get_contents($file);
    $arr = json_decode($raw ?: '{}', true);
    return is_array($arr) ? $arr : [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        exit;
    }

    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($body['uid'] ?? ''));
    if (strlen($uid) < 4 || strlen($uid) > 40) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid uid']);
        exit;
    }

    $name = trim(strip_tags((string)($body['name'] ?? 'Player')));
    $name = mb_substr($name !== '' ? $name : 'Player', 0, 14, 'UTF-8');
    $totalM = max(0, min(50000000, (int)($body['totalM'] ?? 0)));
    $totalScore = max(0, min(350000000, (int)($body['totalScore'] ?? 0)));
    $car = mb_substr(trim(strip_tags((string)($body['car'] ?? ''))), 0, 24, 'UTF-8');
    $flag = mb_substr(trim((string)($body['flag'] ?? '🏁')), 0, 8, 'UTF-8');

    $fp = fopen($dataFile, 'c+');
    if (!$fp) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Storage not writable']);
        exit;
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $scores = json_decode($raw ?: '{}', true);
    if (!is_array($scores)) $scores = [];

    $prev = $scores[$uid] ?? null;
    $scores[$uid] = [
        'uid'        => $uid,
        'name'       => $name,
        'totalM'     => max($totalM, (int)($prev['totalM'] ?? 0)),
        'totalScore' => max($totalScore, (int)($prev['totalScore'] ?? 0)),
        'car'        => $car,
        'flag'       => $flag ?: '🏁',
        'updatedAt'  => time()
    ];

    // Keep top 500 entries by totalScore so file stays tiny and fast
    if (count($scores) > 500) {
        uasort($scores, fn($a, $b) => ($b['totalScore'] ?? 0) <=> ($a['totalScore'] ?? 0));
        $scores = array_slice($scores, 0, 500, true);
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($scores, JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    echo json_encode(['ok' => true]);
    exit;
}

// GET /leaderboard.php?type=dist | score
$type = ($_GET['type'] ?? 'score') === 'dist' ? 'dist' : 'score';
$field = $type === 'dist' ? 'totalM' : 'totalScore';
$scores = array_values(loadScores($dataFile));

usort($scores, fn($a, $b) => ($b[$field] ?? 0) <=> ($a[$field] ?? 0));
$top = array_slice($scores, 0, 50);

$out = array_map(fn($r) => [
    'uid'   => $r['uid'] ?? '',
    'name'  => $r['name'] ?? 'Player',
    'score' => (int)($r[$field] ?? 0),
    'car'   => $r['car'] ?? '',
    'flag'  => $r['flag'] ?? '🏁'
], $top);

echo json_encode($out, JSON_UNESCAPED_UNICODE);
