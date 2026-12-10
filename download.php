<?php
/**
 * EDGEMARK Engineering Consult — Download Counter & File Streamer
 * Tracks total, unique (anonymized IP hash), and daily downloads per app.
 */

$APPS = [
    'safe-transfer' => [
        'name' => 'AutoStruct Tekla to SAFE Foundation Transfer V1.0',
        'file' => __DIR__ . '/downloads/AutoStruct_Tekla_to_SAFE_Foundation_Transfer_V1.0_Setup.exe',
        'filename' => 'AutoStruct_Tekla_to_SAFE_Foundation_Transfer_V1.0_Setup.exe',
    ],
    'rebar-pro' => [
        'name' => 'AutoStruct Rebar Engineering Pro V1.11',
        'file' => __DIR__ . '/downloads/AutoStruct_Rebar_Engineering_Pro_V1.11_Setup.exe',
        'filename' => 'AutoStruct_Rebar_Engineering_Pro_V1.11_Setup.exe',
    ],
    'staircase-basic' => [
        'name' => 'EDGEMARK AutoStruct Staircase (Basic) V1.0',
        'file' => __DIR__ . '/downloads/EDGEMARK_AutoStruct_Staircase_Basic_V1.0_Web_Setup.exe',
        'filename' => 'EDGEMARK_AutoStruct_Staircase_Basic_V1.0_Web_Setup.exe',
    ],
];

$appKey = isset($_GET['app']) ? trim((string)$_GET['app']) : '';
if (!isset($APPS[$appKey])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Requested application not found.';
    exit;
}

$app = $APPS[$appKey];
$filePath = $app['file'];

if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Installer file is currently unavailable.';
    exit;
}

// Ignore HEAD requests and obvious automated bots when counting
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
$isBot = ($ua === '' || preg_match('/bot|crawl|spider|slurp|curl|wget|python-requests|go-http-client|headless/', $ua));

/**
 * Fetch JSON cleanly with short timeout (never blocks installer download).
 */
function fetchGeoJson(string $url): ?array
{
    $json = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_USERAGENT => 'EDGEMARK-DownloadTracker/1.0',
        ]);
        $json = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 1.5,
                'header' => "User-Agent: EDGEMARK-DownloadTracker/1.0\r\n",
            ],
        ]);
        $json = @file_get_contents($url, false, $ctx);
    }

    if (!is_string($json) || $json === '') {
        return null;
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Resolve visitor country from CDN/server headers, local cache, or fast GeoIP providers.
 * Never throws or blocks file delivery.
 */
function resolveCountryInfo(string $clientIp, string $statsDir): array
{
    $headerCode = strtoupper(trim((string)(
        $_SERVER['HTTP_CF_IPCOUNTRY']
        ?? $_SERVER['HTTP_CF_COUNTRY']
        ?? $_SERVER['GEOIP_COUNTRY_CODE']
        ?? $_SERVER['HTTP_X_COUNTRY_CODE']
        ?? ''
    )));

    $isPublicIp = ($clientIp !== 'unknown'
        && filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false);

    $cacheFile = $statsDir . '/geo_cache.json';
    $ipKey = hash('sha256', 'geo|' . $clientIp);
    $cache = [];
    if (is_file($cacheFile)) {
        $rawCache = @file_get_contents($cacheFile);
        $decoded = json_decode((string)$rawCache, true);
        if (is_array($decoded)) {
            $cache = $decoded;
        }
    }

    if (isset($cache[$ipKey]['name']) && isset($cache[$ipKey]['code']) && $cache[$ipKey]['name'] !== 'Unknown') {
        return $cache[$ipKey];
    }

    $result = ['code' => 'XX', 'name' => 'Unknown'];
    if (preg_match('/^[A-Z]{2}$/', $headerCode) && $headerCode !== 'XX' && $headerCode !== 'T1') {
        $result = ['code' => $headerCode, 'name' => $headerCode];
    }

    // Look up full country name if we have a public IP and don't yet have a full country name
    if ($isPublicIp && ($result['name'] === 'Unknown' || $result['name'] === $result['code'])) {
        // 1. ipwho.is (HTTPS, fast, no key)
        $geo = fetchGeoJson('https://ipwho.is/' . rawurlencode($clientIp));
        if ($geo && !empty($geo['success']) && !empty($geo['country'])) {
            $result = [
                'code' => strtoupper(substr((string)($geo['country_code'] ?? 'XX'), 0, 2)),
                'name' => (string)$geo['country'],
            ];
        } else {
            // 2. ipapi.co (HTTPS)
            $geo2 = fetchGeoJson('https://ipapi.co/' . rawurlencode($clientIp) . '/json/');
            if ($geo2 && !empty($geo2['country_name'])) {
                $result = [
                    'code' => strtoupper(substr((string)($geo2['country_code'] ?? 'XX'), 0, 2)),
                    'name' => (string)$geo2['country_name'],
                ];
            } else {
                // 3. ip-api.com (HTTP fallback)
                $geo3 = fetchGeoJson('http://ip-api.com/json/' . rawurlencode($clientIp) . '?fields=status,country,countryCode');
                if ($geo3 && ($geo3['status'] ?? '') === 'success' && !empty($geo3['country'])) {
                    $result = [
                        'code' => strtoupper(substr((string)($geo3['countryCode'] ?? 'XX'), 0, 2)),
                        'name' => (string)$geo3['country'],
                    ];
                }
            }
        }
    }

    if ($result['name'] !== 'Unknown') {
        $cache[$ipKey] = $result;
        @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    return $result;
}

if ($method === 'GET' && !$isBot && empty($_SERVER['HTTP_RANGE'])) {
    $statsDir = __DIR__ . '/download-stats';
    if (!is_dir($statsDir)) {
        @mkdir($statsDir, 0755, true);
    }

    // Protect stats folder from direct web access on Apache/cPanel
    $htaccessPath = $statsDir . '/.htaccess';
    if (!file_exists($htaccessPath)) {
        @file_put_contents($htaccessPath, "Require all denied\nDeny from all\n");
    }

    $statsFile = $statsDir . '/counts.json';
    $fp = @fopen($statsFile, 'c+');
    if ($fp !== false) {
        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $data = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];
            if (!is_array($data)) {
                $data = [];
            }

            if (!isset($data[$appKey]) || !is_array($data[$appKey])) {
                $data[$appKey] = [
                    'name' => $app['name'],
                    'total_downloads' => 0,
                    'unique_downloads' => 0,
                    'unique_hashes' => [],
                    'daily' => [],
                    'last_downloaded_at' => null,
                ];
            }

            $data[$appKey]['name'] = $app['name'];
            $data[$appKey]['total_downloads'] = (int)($data[$appKey]['total_downloads'] ?? 0) + 1;

            $today = gmdate('Y-m-d');
            if (!isset($data[$appKey]['daily']) || !is_array($data[$appKey]['daily'])) {
                $data[$appKey]['daily'] = [];
            }
            $data[$appKey]['daily'][$today] = (int)($data[$appKey]['daily'][$today] ?? 0) + 1;

            $clientIp = $_SERVER['HTTP_CF_CONNECTING_IP']
                ?? $_SERVER['HTTP_X_REAL_IP']
                ?? $_SERVER['HTTP_X_FORWARDED_FOR']
                ?? $_SERVER['REMOTE_ADDR']
                ?? 'unknown';
            // Take first IP if X-Forwarded-For contains a list
            if (strpos($clientIp, ',') !== false) {
                $clientIp = trim(explode(',', $clientIp)[0]);
            }
            $ipHash = hash('sha256', $appKey . '|' . $clientIp);

            $hashes = $data[$appKey]['unique_hashes'] ?? [];
            if (!is_array($hashes)) {
                $hashes = [];
            }
            if (!in_array($ipHash, $hashes, true)) {
                $hashes[] = $ipHash;
            }
            $data[$appKey]['unique_hashes'] = $hashes;
            $data[$appKey]['unique_downloads'] = count($hashes);
            $data[$appKey]['last_downloaded_at'] = gmdate('c');

            $country = resolveCountryInfo($clientIp, $statsDir);
            if (!isset($data[$appKey]['countries']) || !is_array($data[$appKey]['countries'])) {
                $data[$appKey]['countries'] = [];
            }
            $cCode = $country['code'];
            $cName = $country['name'];
            if (!isset($data[$appKey]['countries'][$cName]) || !is_array($data[$appKey]['countries'][$cName])) {
                $data[$appKey]['countries'][$cName] = ['code' => $cCode, 'name' => $cName, 'count' => 0];
            }
            $data[$appKey]['countries'][$cName]['count'] = (int)($data[$appKey]['countries'][$cName]['count'] ?? 0) + 1;

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
}

// Stream the installer cleanly
while (ob_get_level() > 0) {
    ob_end_clean();
}

$fileSize = filesize($filePath);
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $app['filename'] . '"');
header('Content-Transfer-Encoding: binary');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('X-Content-Type-Options: nosniff');
if ($fileSize !== false) {
    header('Content-Length: ' . $fileSize);
}

$stream = fopen($filePath, 'rb');
if ($stream !== false) {
    while (!feof($stream)) {
        echo fread($stream, 8192);
        flush();
    }
    fclose($stream);
}
exit;

