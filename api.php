<?php
// JSON endpoint polled by index.php:  api.php?part=live | stats | history  (&range=1h|6h|24h|7d|14d)
require __DIR__ . '/lib.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$part  = $_GET['part'] ?? 'live';
$range = $_GET['range'] ?? '1h';
if (!isset($ranges[$range])) { $range = '1h'; }
[$start, $every, $secs] = $ranges[$range];

$out = ['ok' => true, 'server_time' => time(), 'online' => influx_online(), 'part' => $part, 'range' => $range];

try {
    if ($part === 'live') {
        // Newest value per sensor, and the newest value from 10-40 minutes ago (for the trend arrow)
        $last = ' |> last() |> group(columns: ["_measurement"]) |> sort(columns: ["_time"]) |> last()';
        $latest = [];
        foreach (influx_query(flux_base('-1d') . $last) as $r) {
            $latest[$r['_measurement']] = ['value' => (float)$r['_value'], 'ts' => strtotime($r['_time'])];
        }
        foreach (influx_query(flux_base('-40m', '-10m') . $last) as $r) {
            if (isset($latest[$r['_measurement']])) { $latest[$r['_measurement']]['prev'] = (float)$r['_value']; }
        }
        $out['latest'] = $latest;
        if (!$latest) {   // diagnostic: which measurement names exist?
            $found = [];
            try {
                foreach (influx_query('import "influxdata/influxdb/schema"' . "\n" . 'schema.measurements(bucket: "' . addslashes($cfg['bucket']) . '", start: -30d)') as $r) { $found[] = $r['_value']; }
            } catch (Exception $e2) {}
            $out['found'] = $found;
        }
    } elseif ($part === 'stats') {
        $stats = [];
        $fns = ['min', 'max', 'mean', 'count'];
        if ($secs <= 86400) { $fns[] = 'stddev'; }   // stddev is slower, only for short ranges
        foreach ($fns as $fn) {
            foreach (influx_query(flux_base($start) . ' |> group(columns: ["_measurement"]) |> ' . $fn . '()') as $r) {
                $stats[$r['_measurement']][$fn] = (float)$r['_value'];
            }
        }
        $total = 0;
        foreach (influx_query(flux_base($cfg['stats_range']) . ' |> group(columns: ["_measurement"]) |> count()') as $r) { $total += (int)$r['_value']; }
        $out['stats'] = $stats;
        $out['total'] = $total;
    } elseif ($part === 'history') {
        $hist = [];
        $q = flux_base($start) . ' |> group(columns: ["_measurement"]) |> aggregateWindow(every: ' . $every . ', fn: mean, createEmpty: false)';
        foreach (influx_query($q) as $r) {
            $hist[$r['_measurement']][] = [strtotime($r['_time']), round((float)$r['_value'], 2)];
        }
        $out['history'] = $hist;
    }
} catch (Exception $e) {
    $out['ok'] = false;
    $out['error'] = $e->getMessage();
}
echo json_encode($out);
