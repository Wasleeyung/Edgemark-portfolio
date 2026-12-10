<?php
/**
 * EDGEMARK Engineering Consult — Private Download Analytics Dashboard
 * Visit: https://www.edgemarkconsult.com/download-stats.php?key=edgemark-stats-2026
 */

$ACCESS_KEY = 'edgemark-stats-2026';

$provided = isset($_GET['key']) ? (string)$_GET['key'] : '';
if (!hash_equals($ACCESS_KEY, $provided)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><body style="background:#0d0f14;color:#e2e8f0;font-family:Segoe UI,sans-serif;padding:40px;text-align:center;"><h2>403 Forbidden</h2><p style="color:#94a3b8;">Valid access key required (?key=...).</p></body></html>';
    exit;
}

// Catalog of all downloadable apps on the website (always shown distinctly)
$CATALOG = [
    'safe-transfer' => [
        'name' => 'AutoStruct Tekla to SAFE Foundation Transfer',
        'version' => 'V1.0',
        'accent' => '#10b981',
        'tag' => 'Foundation / SAFE',
    ],
    'rebar-pro' => [
        'name' => 'AutoStruct Rebar Engineering Pro',
        'version' => 'V1.11',
        'accent' => '#ff5722',
        'tag' => 'RC Detailing / Rebar',
    ],
];

$statsFile = __DIR__ . '/download-stats/counts.json';
$data = [];
if (is_file($statsFile)) {
    $raw = file_get_contents($statsFile);
    $parsed = json_decode((string)$raw, true);
    if (is_array($parsed)) {
        $data = $parsed;
    }
}

// Merge any extra keys logged in counts.json that might not be in $CATALOG
$allKeys = array_unique(array_merge(array_keys($CATALOG), array_keys($data)));

function countryFlagEmoji(string $code): string
{
    $code = strtoupper(trim($code));
    if (!preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX') {
        return '🌍';
    }
    $first = 0x1F1E6 + (ord($code[0]) - ord('A'));
    $second = 0x1F1E6 + (ord($code[1]) - ord('A'));
    return mb_chr($first, 'UTF-8') . mb_chr($second, 'UTF-8');
}

$totalAll = 0;
$uniqueAll = 0;
$globalCountries = [];
foreach ($allKeys as $k) {
    $info = $data[$k] ?? [];
    $totalAll += (int)($info['total_downloads'] ?? 0);
    $uniqueAll += (int)($info['unique_downloads'] ?? 0);
    $appCountries = is_array($info['countries'] ?? null) ? $info['countries'] : [];
    foreach ($appCountries as $cName => $cInfo) {
        if (!is_array($cInfo)) {
            continue;
        }
        $cnt = (int)($cInfo['count'] ?? 0);
        $code = (string)($cInfo['code'] ?? 'XX');
        $label = (string)($cInfo['name'] ?? $cName);
        if (!isset($globalCountries[$label])) {
            $globalCountries[$label] = ['code' => $code, 'name' => $label, 'count' => 0];
        }
        $globalCountries[$label]['count'] += $cnt;
    }
}
uasort($globalCountries, fn($a, $b) => $b['count'] <=> $a['count']);
$countriesReached = count(array_filter($globalCountries, fn($c) => $c['name'] !== 'Unknown'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>AutoStruct Download Analytics | EDGEMARK Engineering Consult</title>
  <style>
    body { margin: 0; background: #0d0f14; color: #e2e8f0; font-family: 'Segoe UI', system-ui, sans-serif; padding: 36px 20px; }
    .wrap { max-width: 1020px; margin: 0 auto; }
    h1 { font-size: 1.6rem; margin: 0 0 6px; color: #ffffff; }
    .sub { color: #94a3b8; font-size: 0.9rem; margin-bottom: 28px; }
    .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 28px; }
    .kpi { background: #131924; border: 1px solid rgba(0,229,255,0.28); border-radius: 12px; padding: 18px 20px; }
    .kpi-label { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.08em; color: #94a3b8; }
    .kpi-val { font-size: 2rem; font-weight: 800; color: #00e5ff; margin-top: 4px; }
    .apps-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 20px; }
    .card { background: #131924; border: 1px solid rgba(255,255,255,0.1); border-top: 3px solid #00e5ff; border-radius: 14px; padding: 22px 24px; }
    .card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px; }
    .card h2 { margin: 0; font-size: 1.08rem; color: #ffffff; }
    .tag { font-size: 0.72rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: rgba(0,229,255,0.12); color: #00e5ff; border: 1px solid rgba(0,229,255,0.35); white-space: nowrap; }
    .stat-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; }
    .stat-box { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.07); border-radius: 10px; padding: 12px 14px; }
    .stat-box .lbl { font-size: 0.74rem; text-transform: uppercase; letter-spacing: 0.06em; color: #94a3b8; }
    .stat-box .num { font-size: 1.65rem; font-weight: 800; margin-top: 2px; color: #ffffff; }
    .last { font-size: 0.82rem; color: #94a3b8; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.84rem; margin-top: 8px; }
    th, td { text-align: left; padding: 7px 10px; border-bottom: 1px solid rgba(255,255,255,0.07); }
    th { color: #94a3b8; font-weight: 600; }
    .muted { color: #64748b; font-size: 0.84rem; font-style: italic; }
  </style>
</head>
<body>
  <div class="wrap">
    <h1>AutoStruct Desktop Download Analytics</h1>
    <div class="sub">EDGEMARK Engineering Consult &bull; Distinct per-app counts via <code>download.php</code></div>

    <div class="summary">
      <div class="kpi">
        <div class="kpi-label">Total Downloads (All Apps)</div>
        <div class="kpi-val"><?php echo number_format($totalAll); ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-label">Unique Users (Sum Per App)</div>
        <div class="kpi-val" style="color:#ff5722;"><?php echo number_format($uniqueAll); ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-label">Tracked Apps</div>
        <div class="kpi-val" style="color:#10b981;"><?php echo count($allKeys); ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-label">Countries Reached</div>
        <div class="kpi-val" style="color:#fbbf24;"><?php echo number_format($countriesReached); ?></div>
      </div>
    </div>

    <div class="apps-grid">
      <?php foreach ($allKeys as $key): ?>
        <?php
          $cat = $CATALOG[$key] ?? ['name' => $key, 'version' => '', 'accent' => '#00e5ff', 'tag' => 'Desktop App'];
          $info = is_array($data[$key] ?? null) ? $data[$key] : [];
          $name = htmlspecialchars((string)($info['name'] ?? $cat['name']), ENT_QUOTES, 'UTF-8');
          $tag = htmlspecialchars((string)($cat['tag'] ?? 'Desktop App'), ENT_QUOTES, 'UTF-8');
          $accent = htmlspecialchars((string)($cat['accent'] ?? '#00e5ff'), ENT_QUOTES, 'UTF-8');
          $total = (int)($info['total_downloads'] ?? 0);
          $unique = (int)($info['unique_downloads'] ?? 0);
          $last = $info['last_downloaded_at'] ?? null;
          $lastStr = $last ? htmlspecialchars((string)$last, ENT_QUOTES, 'UTF-8') : 'No downloads yet';
          $daily = is_array($info['daily'] ?? null) ? $info['daily'] : [];
          krsort($daily);
          $daily = array_slice($daily, 0, 14, true);
          $appCountries = is_array($info['countries'] ?? null) ? $info['countries'] : [];
          uasort($appCountries, fn($a, $b) => ((int)($b['count'] ?? 0)) <=> ((int)($a['count'] ?? 0)));
        ?>
        <div class="card" style="border-top-color: <?php echo $accent; ?>;">
          <div class="card-head">
            <h2><?php echo $name; ?></h2>
            <span class="tag" style="color:<?php echo $accent; ?>; border-color:<?php echo $accent; ?>55; background:<?php echo $accent; ?>18;"><?php echo $tag; ?></span>
          </div>

          <div class="stat-row">
            <div class="stat-box">
              <div class="lbl">Total Downloads</div>
              <div class="num" style="color:<?php echo $accent; ?>;"><?php echo number_format($total); ?></div>
            </div>
            <div class="stat-box">
              <div class="lbl">Unique Users</div>
              <div class="num" style="color:#00e5ff;"><?php echo number_format($unique); ?></div>
            </div>
          </div>

          <div class="last">Last Download (UTC): <strong><?php echo $lastStr; ?></strong></div>

          <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.06em; color:#94a3b8; margin-top:10px;">Downloads by Country</div>
          <?php if (!empty($appCountries)): ?>
            <table>
              <thead><tr><th>Country</th><th style="width:36%;">Share</th><th>Downloads</th></tr></thead>
              <tbody>
                <?php foreach ($appCountries as $cName => $cInfo): ?>
                  <?php
                    $cCnt = (int)($cInfo['count'] ?? 0);
                    $cPct = $total > 0 ? round(($cCnt / $total) * 100, 1) : 0;
                  ?>
                  <tr>
                    <td><?php echo countryFlagEmoji((string)($cInfo['code'] ?? 'XX')) . ' ' . htmlspecialchars((string)($cInfo['name'] ?? $cName), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>
                      <div style="background:rgba(255,255,255,0.06); border-radius:999px; height:7px; overflow:hidden;">
                        <div style="width:<?php echo $cPct; ?>%; height:100%; background:<?php echo $accent; ?>;"></div>
                      </div>
                    </td>
                    <td><strong><?php echo number_format($cCnt); ?></strong> <span style="color:#94a3b8; font-size:0.76rem;">(<?php echo $cPct; ?>%)</span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="muted" style="margin-top:6px;">No country downloads recorded for this app yet.</div>
          <?php endif; ?>

          <?php if (!empty($daily)): ?>
            <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.06em; color:#94a3b8; margin-top:14px;">Recent Daily Activity</div>
            <table>
              <thead><tr><th>Date (UTC)</th><th>Downloads</th></tr></thead>
              <tbody>
                <?php foreach ($daily as $day => $cnt): ?>
                  <tr>
                    <td><?php echo htmlspecialchars((string)$day, ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo number_format((int)$cnt); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="muted">Waiting for first download via <code>download.php?app=<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?></code></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</body>
</html>
