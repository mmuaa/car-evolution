<?php
// Car Evolution — Admin Funnel & Drop-Off Dashboard
// Open in browser: https://carevolution.muharremsarigol.com/rapor.php?key=ce_admin_2026
define('ADMIN_KEY', 'ce_admin_2026');
if (($_GET['key'] ?? '') !== ADMIN_KEY) {
    http_response_code(403);
    echo '403 Forbidden';
    exit;
}

$storeFile = __DIR__ . '/telemetry_store.php';
$players = [];
if (file_exists($storeFile)) {
    $raw = @file_get_contents($storeFile);
    $pos = strpos($raw, "\n");
    $db = json_decode(($pos !== false ? substr($raw, $pos + 1) : $raw) ?: '{}', true);
    if (is_array($db)) $players = array_values($db);
}

usort($players, fn($a, $b) => ($b['lastSeen'] ?? 0) <=> ($a['lastSeen'] ?? 0));

$now = time();
$totalPlayers = count($players);
$active24h = count(array_filter($players, fn($p) => ($now - ($p['lastSeen'] ?? 0)) < 86400));
$avgRuns = $totalPlayers ? round(array_sum(array_column($players, 'runs')) / $totalPlayers, 1) : 0;
$manualPct = $totalPlayers ? round(count(array_filter($players, fn($p) => !empty($p['manual']))) * 100 / $totalPlayers) : 0;

// Stage drop-off & failure counts
$stageCounts = array_fill(0, 9, 0); // 0..7 = Stage 1..8, 8 = Endless
$stageFailTotals = array_fill(0, 9, 0);
$carCounts = [];
foreach ($players as $p) {
    $st = min(8, max(0, (int)($p['stage'] ?? 0)));
    $stageCounts[$st]++;
    $cn = $p['carName'] ?: ('Car #' . ((int)($p['carIdx'] ?? 0) + 1));
    $carCounts[$cn] = ($carCounts[$cn] ?? 0) + 1;
    foreach (($p['stageFails'] ?? []) as $k => $v) {
        $ki = min(8, max(0, (int)$k));
        $stageFailTotals[$ki] += (int)$v;
    }
}
arsort($carCounts);

function ago($ts) {
    $d = max(0, time() - (int)$ts);
    if ($d < 60) return $d . ' sn önce';
    if ($d < 3600) return floor($d / 60) . ' dk önce';
    if ($d < 86400) return floor($d / 3600) . ' sa önce';
    return floor($d / 86400) . ' gün önce';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Car Evolution — Oyuncu Raporu</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#090f1e;color:#e6efff;padding:24px 16px}
  .wrap{max-width:1080px;margin:0 auto}
  h1{font-size:24px;color:#ffd54a;margin-bottom:4px}
  .sub{font-size:13px;color:#8ea6d0;margin-bottom:20px}
  .kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px}
  .kpi{background:#121c34;border:1px solid rgba(56,232,255,0.22);border-radius:14px;padding:14px}
  .kpi-v{font-size:26px;font-weight:900;color:#38e8ff}
  .kpi-l{font-size:12px;color:#9eb5dc;margin-top:4px}
  .grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;margin-bottom:20px}
  .card{background:#121c34;border:1px solid rgba(255,255,255,0.1);border-radius:16px;padding:16px}
  .card h2{font-size:15px;color:#ffd54a;margin-bottom:12px}
  .bar-row{display:flex;align-items:center;gap:10px;margin-bottom:8px;font-size:12.5px}
  .bar-lbl{width:110px;flex-shrink:0;color:#dbe7ff;font-weight:700}
  .bar-bg{flex:1;height:14px;background:rgba(255,255,255,0.08);border-radius:99px;overflow:hidden}
  .bar-fill{height:100%;background:linear-gradient(90deg,#29b6ff,#64f596);border-radius:99px}
  .bar-num{width:115px;text-align:right;color:#9eb5dc;font-size:11.5px;flex-shrink:0}
  table{width:100%;border-collapse:collapse;font-size:12.5px}
  th,td{text-align:left;padding:9px 8px;border-bottom:1px solid rgba(255,255,255,0.08)}
  th{color:#7ef0ff;font-size:11.5px;text-transform:uppercase}
  .pill{display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:800;background:rgba(56,232,255,0.15);color:#7ef0ff}
  .tbl-wrap{overflow-x:auto}
</style>
</head>
<body>
<div class="wrap">
  <h1>🏁 Car Evolution — Oyuncu & Takılma Raporu</h1>
  <div class="sub">Canlı telemetri özeti · Son güncelleme: <?= date('d.m.Y H:i:s') ?></div>

  <div class="kpis">
    <div class="kpi"><div class="kpi-v"><?= $totalPlayers ?></div><div class="kpi-l">Toplam Oyuncu</div></div>
    <div class="kpi"><div class="kpi-v" style="color:#64f596"><?= $active24h ?></div><div class="kpi-l">Son 24 Saat Aktif</div></div>
    <div class="kpi"><div class="kpi-v" style="color:#ffd54a"><?= $avgRuns ?></div><div class="kpi-l">Ort. Sürüş / Oyuncu</div></div>
    <div class="kpi"><div class="kpi-v"><?= $manualPct ?>%</div><div class="kpi-l">Manuel Mod Oranı</div></div>
  </div>

  <div class="grid2">
    <div class="card">
      <h2>📊 Bölüm Bazlı Takılma / Bırakma Hunisi</h2>
      <?php
      $maxS = max(1, max($stageCounts));
      for ($i = 0; $i <= 8; $i++):
        $lbl = $i === 8 ? '🏆 Sonsuz Mod' : ('Bölüm ' . ($i + 1));
        $cnt = $stageCounts[$i];
        $pct = round(($cnt / $maxS) * 100);
        $fails = $stageFailTotals[$i];
      ?>
      <div class="bar-row">
        <div class="bar-lbl"><?= $lbl ?></div>
        <div class="bar-bg"><div class="bar-fill" style="width:<?= $pct ?>%"></div></div>
        <div class="bar-num"><b><?= $cnt ?></b> kişi · <?= $fails ?> deneme</div>
      </div>
      <?php endfor; ?>
    </div>

    <div class="card">
      <h2>🚗 Araç Dağılımı (Son Kullanılan)</h2>
      <?php
      $maxC = max(1, !empty($carCounts) ? max($carCounts) : 1);
      foreach ($carCounts as $cn => $cnt):
        $pct = round(($cnt / $maxC) * 100);
      ?>
      <div class="bar-row">
        <div class="bar-lbl" style="width:130px"><?= htmlspecialchars($cn) ?></div>
        <div class="bar-bg"><div class="bar-fill" style="width:<?= $pct ?>%;background:linear-gradient(90deg,#ffd026,#ff7a24)"></div></div>
        <div class="bar-num"><b><?= $cnt ?></b> oyuncu</div>
      </div>
      <?php endforeach; if (empty($carCounts)) echo '<div style="color:#8ea6d0;font-size:13px">Henüz veri yok.</div>'; ?>
    </div>
  </div>

  <div class="card">
    <h2>🕒 Son Aktif Oyuncular (En Yeni 100)</h2>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr><th>Oyuncu</th><th>Kaldığı Bölüm</th><th>Araç (%Geliş.)</th><th>Tur</th><th>Rekor</th><th>Son Mesafe / Çarpma</th><th>Son Olay</th><th>Son Giriş</th></tr>
        </thead>
        <tbody>
          <?php foreach (array_slice($players, 0, 100) as $p):
            $stLbl = ($p['stage'] ?? 0) >= 8 ? '🏆 Sonsuz' : ('Bölüm ' . ((int)($p['stage'] ?? 0) + 1));
          ?>
          <tr>
            <td><b><?= htmlspecialchars($p['name'] ?: 'Oyuncu') ?></b> <span style="color:#7890b8;font-size:11px">(<?= htmlspecialchars($p['platform'] ?? '') ?>)</span></td>
            <td><span class="pill"><?= $stLbl ?></span></td>
            <td><?= htmlspecialchars($p['carName'] ?? '') ?> (<?= (int)($p['upPct'] ?? 0) ?>%)</td>
            <td><?= (int)($p['runs'] ?? 0) ?></td>
            <td><?= (int)($p['bestM'] ?? 0) ?> m</td>
            <td><?= (int)($p['lastDist'] ?? 0) ?> m / <?= (int)($p['lastHits'] ?? 0) ?>💥</td>
            <td><?= htmlspecialchars($p['lastEvent'] ?? '') ?></td>
            <td style="color:#9eb5dc"><?= ago($p['lastSeen'] ?? 0) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
