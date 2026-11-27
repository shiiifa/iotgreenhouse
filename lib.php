<?php
// Shared settings and InfluxDB helpers used by index.php, api.php and export.php
date_default_timezone_set('Africa/Accra');
$cfg = require __DIR__ . '/config.php';
$cfg += ['stats_range' => '-14d', 'stale_after' => 60, 'timeout' => 60, 'interval' => 5, 'site' => ''];

// Measurement name written by Node-RED => display details.
// 'ok' = [min, max] normal range (null = no alert). Change these to suit your crop.
// 'zero_suspect' = a reading of exactly 0 probably means a wiring/sensor problem.
$sensors = [
    'temperature' => ['name' => 'TEMP-01',  'type' => 'Temperature',   'unit' => '°C',  'color' => '#e8743b', 'dec' => 1, 'ok' => [18, 30],   'zero_suspect' => false],
    'humidity'    => ['name' => 'HUM-01',   'type' => 'Humidity',      'unit' => '%',   'color' => '#2f80c9', 'dec' => 1, 'ok' => [50, 85],   'zero_suspect' => false],
    'lux'         => ['name' => 'LIGHT-01', 'type' => 'Light',         'unit' => '%',   'color' => '#d4a017', 'dec' => 0, 'ok' => null,       'zero_suspect' => false],
    'moisture'    => ['name' => 'SOIL-01',  'type' => 'Soil Moisture', 'unit' => '%',   'color' => '#1f9d63', 'dec' => 0, 'ok' => [30, 80],   'zero_suspect' => true],
    'gas'         => ['name' => 'GAS-01',   'type' => 'Gas (MQ-3)',    'unit' => 'raw', 'color' => '#7a5cc7', 'dec' => 0, 'ok' => [0, 2000],  'zero_suspect' => true],
];
// Optional overrides from config.php, e.g. 'thresholds' => ['temperature' => [20, 28]]
foreach (($cfg['thresholds'] ?? []) as $m => $r) { if (isset($sensors[$m])) { $sensors[$m]['ok'] = $r; } }
$location = 'Greenhouse';

// History range => [Flux start, aggregation window, seconds in the range]
$ranges = [
    '1h'  => ['-1h',  '1m',  3600],
    '6h'  => ['-6h',  '5m',  21600],
    '24h' => ['-24h', '15m', 86400],
    '7d'  => ['-7d',  '1h',  604800],
    '14d' => ['-14d', '3h',  1209600],
];

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function parse_csv($csv) {
    $rows = []; $header = null;
    foreach (preg_split('/\r\n|\n/', $csv) as $line) {
        if (trim($line) === '') { $header = null; continue; }
        $cells = str_getcsv($line);
        if ($header === null) { $header = $cells; continue; }
        if (count($cells) !== count($header)) { continue; }
        $rows[] = array_combine($header, $cells);
    }
    return $rows;
}

function influx_query($flux) {
    global $cfg;
    $ch = curl_init(rtrim($cfg['url'], '/') . '/api/v2/query?org=' . rawurlencode($cfg['org']));
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => (int)$cfg['timeout'],
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Token ' . $cfg['token'],
            'Content-Type: application/json',
            'Accept: application/csv',
        ],
        CURLOPT_POSTFIELDS     => json_encode(['query' => $flux, 'type' => 'flux', 'dialect' => ['annotations' => [], 'header' => true]]),
    ]);
    $out  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($out === false) { $e = curl_error($ch); curl_close($ch); throw new Exception($e); }
    curl_close($ch);
    if ($code !== 200) { throw new Exception("InfluxDB returned HTTP $code: " . $out); }
    return parse_csv($out);
}

function influx_online() {
    global $cfg;
    $ch = curl_init(rtrim($cfg['url'], '/') . '/health');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2]);
    $out = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($out !== false && $code === 200);
}

// Start of every query: bucket, time range, the "value" field and the optional site tag
function flux_base($start, $stop = null) {
    global $cfg;
    $site = $cfg['site'] !== '' ? ' |> filter(fn: (r) => r.site == "' . addslashes($cfg['site']) . '")' : '';
    $range = 'range(start: ' . $start . ($stop ? ', stop: ' . $stop : '') . ')';
    return 'from(bucket: "' . addslashes($cfg['bucket']) . '") |> ' . $range
         . ' |> filter(fn: (r) => r._field == "value")' . $site;
}
