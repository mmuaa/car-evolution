<?php
// Car Evolution — Lightweight Player Funnel & Retention Telemetry API (PHP 7.4+ / 8.x)
// Upload to: https://carevolution.muharremsarigol.com/telemetry.php
header('Content-Type: application/json; charset=utf-8');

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
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }

define('CE_SECRET', 'cE_9xK4mP2vR7wQ1zL8nB5tY3hJ6fD0s');
$storeFile = __DIR__ . '/telemetry_store.php';
$phpGuard  = "<?php http_response_code(403); exit; ?>\n";

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) { http_response_code(400); echo '{"ok":false}'; exit; }

$uid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($body['uid'] ?? ''));
$ev  = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($body['event'] ?? 'ping'));
$ts  = (int)($body['ts'] ?? 0);
$sig = (string)($body['sig'] ?? '');

if (strlen($uid) < 6 || strlen($uid) > 40 || abs(time() - $ts) > 180) {
    http_response_code(403); echo '{"ok":false,"error":"auth"}'; exit;
}
$expected = hash_hmac('sha256', "{$uid}|{$ev}|{$ts}", CE_SECRET);
if (!hash_equals($expected, $sig)) {
    http_response_code(403); echo '{"ok":false,"error":"sig"}'; exit;
}

$fp = @fopen($storeFile, 'c+');
if (!$fp) { http_response_code(500); echo '{"ok":false}'; exit; }
flock($fp, LOCK_EX);
$raw = stream_get_contents($fp);
$pos = strpos($raw, "\n");
$db  = json_decode(($pos !== false ? substr($raw, $pos + 1) : $raw) ?: '{}', true);
if (!is_array($db)) $db = [];

$now  = time();
$prev = $db[$uid] ?? [];
$stage = max(0, min(20, (int)($body['stage'] ?? 0)));
$runs  = max(0, min(100000, (int)($body['runs'] ?? 0)));

// Track per-stage bumps & fail counts for difficulty balancing!
$stageFails = is_array($prev['stageFails'] ?? null) ? $prev['stageFails'] : [];
if ($ev === 'run_end' && empty($body['cleared'])) {
    $k = (string)$stage;
    $stageFails[$k] = (int)($stageFails[$k] ?? 0) + 1;
}

$db[$uid] = [
    'uid'        => $uid,
    'name'       => mb_substr(trim(strip_tags((string)($body['name'] ?? 'Oyuncu'))), 0, 14, 'UTF-8'),
    'stage'      => $stage,
    'carIdx'     => max(0, min(20, (int)($body['carIdx'] ?? 0))),
    'carName'    => mb_substr(trim(strip_tags((string)($body['carName'] ?? ''))), 0, 24, 'UTF-8'),
    'ownedCnt'   => max(1, min(20, (int)($body['ownedCnt'] ?? 1))),
    'upPct'      => max(0, min(100, (int)($body['upPct'] ?? 0))),
    'runs'       => $runs,
    'bestM'      => max(0, (int)($body['bestM'] ?? 0)),
    'totalM'     => max(0, (int)($body['totalM'] ?? 0)),
    'coins'      => max(0, (int)($body['coins'] ?? 0)),
    'gems'       => max(0, (int)($body['gems'] ?? 0)),
    'lastDist'   => max(0, (int)($body['lastDist'] ?? 0)),
    'lastHits'   => max(0, (int)($body['lastHits'] ?? 0)),
    'manual'     => !empty($body['manual']),
    'lang'       => ($body['lang'] ?? 'tr') === 'en' ? 'en' : 'tr',
    'platform'   => mb_substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($body['platform'] ?? 'web')), 0, 16),
    'lastEvent'  => $ev,
    'stageFails' => $stageFails,
    'firstSeen'  => (int)($prev['firstSeen'] ?? $now),
    'lastSeen'   => $now
];

// Keep most recent 2,000 players
if (count($db) > 2000) {
    uasort($db, fn($a, $b) => ($b['lastSeen'] ?? 0) <=> ($a['lastSeen'] ?? 0));
    $db = array_slice($db, 0, 2000, true);
}

ftruncate($fp, 0);
rewind($fp);
fwrite($fp, $phpGuard . json_encode($db, JSON_UNESCAPED_UNICODE));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

echo '{"ok":true}';
