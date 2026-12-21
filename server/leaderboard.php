<?php
// Car Evolution — Hardened Zero-Dependency Global Leaderboard API (PHP 7.4+ / 8.x)
// Upload this single file to: https://carevolution.muharremsarigol.com/leaderboard.php
header('Content-Type: application/json; charset=utf-8');

// 1) Strict CORS Allowlist (Capacitor Android, GitHub Pages, Own Domain)
$allowedOrigins = [
    'https://localhost',
    'http://localhost',
    'http://localhost:8791',
    'capacitor://localhost',
    'https://mmuaa.github.io',
    'https://carevolution.muharremsarigol.com'
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Shared HMAC signing secret (must match index.html)
define('CE_SECRET', 'cE_9xK4mP2vR7wQ1zL8nB5tY3hJ6fD0s');
// Protected PHP-prefixed storage files (direct browser access returns 403!)
$dataFile = __DIR__ . '/scores_store.php';
$rateFile = __DIR__ . '/ratelimit_store.php';
$phpGuard = "<?php http_response_code(403); exit; ?>\n";

function readProtectedJson($file, $guard) {
    if (!file_exists($file)) return [];
    $raw = @file_get_contents($file);
    if (!$raw) return [];
    $pos = strpos($raw, "\n");
    $json = $pos !== false ? substr($raw, $pos + 1) : $raw;
    $arr = json_decode($json ?: '{}', true);
    return is_array($arr) ? $arr : [];
}

function checkRateLimit($file, $guard, $ip, $maxPerMin = 15) {
    $now = time();
    $fp = @fopen($file, 'c+');
    if (!$fp) return true;
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $pos = strpos($raw, "\n");
    $data = json_decode(($pos !== false ? substr($raw, $pos + 1) : $raw) ?: '{}', true);
    if (!is_array($data)) $data = [];
    $hits = array_values(array_filter($data[$ip] ?? [], fn($t) => ($now - $t) < 60));
    $allowed = count($hits) < $maxPerMin;
    if ($allowed) $hits[] = $now;
    $data[$ip] = $hits;
    // Prune stale IPs occasionally
    if (count($data) > 400) {
        $data = array_filter($data, fn($arr) => !empty($arr) && ($now - end($arr)) < 60);
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, $guard . json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $allowed;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 2) Per-IP Rate Limit
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!checkRateLimit($rateFile, $phpGuard, $ip, 15)) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Too many requests']);
        exit;
    }

    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        exit;
    }

    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($body['uid'] ?? ''));
    if (strlen($uid) < 6 || strlen($uid) > 40) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid uid']);
        exit;
    }

    $totalM = max(0, min(50000000, (int)($body['totalM'] ?? 0)));
    $totalScore = max(0, min(350000000, (int)($body['totalScore'] ?? 0)));
    $ts = (int)($body['ts'] ?? 0);
    $sig = (string)($body['sig'] ?? '');

    // 3) HMAC-SHA256 Signature + Timestamp Freshness Window (±180s)
    if (abs(time() - $ts) > 180) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Expired timestamp']);
        exit;
    }
    $expected = hash_hmac('sha256', "{$uid}|{$totalM}|{$totalScore}|{$ts}", CE_SECRET);
    if (!hash_equals($expected, $sig)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
        exit;
    }

    // Score can never exceed 7x totalM (max car tier is 7)
    if ($totalScore > $totalM * 7 + 100) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid score ratio']);
        exit;
    }

    $name = trim(strip_tags((string)($body['name'] ?? 'Player')));
    $name = mb_substr($name !== '' ? $name : 'Player', 0, 14, 'UTF-8');
    $car = mb_substr(trim(strip_tags((string)($body['car'] ?? ''))), 0, 24, 'UTF-8');
    $flag = mb_substr(trim((string)($body['flag'] ?? '🏁')), 0, 8, 'UTF-8');

    $fp = @fopen($dataFile, 'c+');
    if (!$fp) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Storage not writable']);
        exit;
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $pos = strpos($raw, "\n");
    $scores = json_decode(($pos !== false ? substr($raw, $pos + 1) : $raw) ?: '{}', true);
    if (!is_array($scores)) $scores = [];

    $prev = $scores[$uid] ?? null;
    $prevM = (int)($prev['totalM'] ?? 0);
    $prevS = (int)($prev['totalScore'] ?? 0);

    // 4) Anti-Cheat Single-Submission Jump Cap (blocks fake 10M score injection)
    if (($totalM - $prevM) > 30000 || ($totalScore - $prevS) > 210000) {
        flock($fp, LOCK_UN);
        fclose($fp);
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unrealistic score jump']);
        exit;
    }

    $scores[$uid] = [
        'uid'        => $uid,
        'name'       => $name,
        'totalM'     => max($totalM, $prevM),
        'totalScore' => max($totalScore, $prevS),
        'car'        => $car,
        'flag'       => $flag ?: '🏁',
        'updatedAt'  => time()
    ];

    if (count($scores) > 500) {
        uasort($scores, fn($a, $b) => ($b['totalScore'] ?? 0) <=> ($a['totalScore'] ?? 0));
        $scores = array_slice($scores, 0, 500, true);
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, $phpGuard . json_encode($scores, JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    echo json_encode(['ok' => true]);
    exit;
}

// GET /leaderboard.php?type=dist | score
$type = ($_GET['type'] ?? 'score') === 'dist' ? 'dist' : 'score';
$field = $type === 'dist' ? 'totalM' : 'totalScore';
$scores = array_values(readProtectedJson($dataFile, $phpGuard));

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
