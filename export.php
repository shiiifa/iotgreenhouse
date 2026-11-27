<?php
// Download readings as CSV (opens in Excel):  export.php?range=24h
require __DIR__ . '/lib.php';
$range = $_GET['range'] ?? '24h';
if (!isset($ranges[$range])) { $range = '24h'; }
$start = $ranges[$range][0];
$every = ['1h' => '1m', '6h' => '1m', '24h' => '1m', '7d' => '5m', '14d' => '10m'][$range];

try {
    $q = flux_base($start) . ' |> group(columns: ["_measurement"]) |> aggregateWindow(every: ' . $every . ', fn: mean, createEmpty: false)'
       . ' |> group() |> pivot(rowKey: ["_time"], columnKey: ["_measurement"], valueColumn: "_value") |> sort(columns: ["_time"])';
    $rows = influx_query($q);
} catch (Exception $e) {
    http_response_code(500);
    exit('Could not read from InfluxDB: ' . $e->getMessage());
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="greenhouse_' . $range . '_' . date('Ymd_His') . '.csv"');
$f = fopen('php://output', 'w');
$cols = array_keys($sensors);
fputcsv($f, array_merge(['time'], $cols));
foreach ($rows as $r) {
    $line = [date('Y-m-d H:i:s', strtotime($r['_time']))];
    foreach ($cols as $c) { $line[] = isset($r[$c]) && $r[$c] !== '' ? round((float)$r[$c], 2) : ''; }
    fputcsv($f, $line);
}
fclose($f);
