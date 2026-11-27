<?php
// Smart Greenhouse dashboard - the page loads once, then JavaScript fetches fresh data from api.php
require __DIR__ . '/lib.php';
$range = $_GET['range'] ?? '1h';
if (!isset($ranges[$range])) { $range = '1h'; }
$jsCfg = [
    'sensors'  => $sensors,
    'ranges'   => array_map(fn($r) => $r[2], $ranges),
    'interval' => (int)$cfg['interval'],
    'stale'    => (int)$cfg['stale_after'],
    'statsRange' => ltrim($cfg['stats_range'], '-'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Smart Greenhouse Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <style>
        :root { --dark:#0f3d36; --green:#1f9d63; --light:#e8f5ee; --bg:#eef2f1; --card:#fff;
                --text:#1b2b28; --muted:#6b7f7a; --orange:#e8743b; --blue:#2f80c9; --red:#c0392b; --amber:#d98e04; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: "Segoe UI", Arial, sans-serif; background: var(--bg); color: var(--text); display: flex; min-height: 100vh; }
        .side { width: 270px; flex-shrink: 0; padding: 16px 0 16px 26px; position: sticky; top: 0; height: 100vh; display: flex; }
        .main { flex: 1; padding: 16px 26px 16px 20px; min-width: 0; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 10px; }
        .header h2 { font-size: 24px; }
        .badges { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .badge { background: var(--dark); color: #fff; padding: 7px 14px; border-radius: 8px; font-size: 12px; }
        .badge.ok { background: var(--green); } .badge.bad { background: var(--red); }
        button.badge, a.badge { border: 0; cursor: pointer; font-family: inherit; text-decoration: none; }
        .dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #9fe3bf; margin-right: 6px; animation: pulse 1.6s infinite; }
        .paused .dot { background: #ccc; animation: none; }
        @keyframes pulse { 50% { opacity: .25; } }
        .cards { display: flex; flex-direction: column; gap: 14px; width: 100%; }
        .card { background: var(--card); border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,.06);
                flex: 1; display: flex; flex-direction: column; justify-content: center; padding: 12px 22px; }
        .card .label { font-size: 14px; color: var(--muted); margin-bottom: 2px; }
        .card .value { font-size: 44px; font-weight: 700; line-height: 1.15; }
        .card .note { font-size: 12px; color: var(--muted); margin-top: 2px; }
        .card.accent { background: var(--dark); color: #fff; }
        .card.accent .label, .card.accent .note { color: #d9f3e5; }
        .panel { background: var(--card); border-radius: 14px; padding: 12px 20px 14px; margin-bottom: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
        .panel h3 { font-size: 16px; margin-bottom: 1px; }
        .panel .sub { font-size: 12px; color: var(--muted); margin-bottom: 8px; }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        thead th { background: var(--dark); color: #fff; text-align: left; padding: 8px 12px; font-weight: 600; white-space: nowrap; }
        thead th:first-child { border-radius: 10px 0 0 0; } thead th:last-child { border-radius: 0 10px 0 0; }
        tbody td { padding: 6px 12px; border-bottom: 1px solid #e3ebe8; white-space: nowrap; }
        tbody tr:nth-child(even) { background: #f6faf8; } tbody tr:hover { background: var(--light); }
        .reading { font-weight: 700; font-size: 14px; }
        .min { color: var(--blue); font-weight: 600; } .max { color: var(--orange); font-weight: 600; } .avg { color: var(--green); font-weight: 700; }
        .pill { padding: 2px 10px; border-radius: 10px; font-size: 11px; font-weight: 600; background: #eee; color: var(--muted); }
        .pill.live, .pill.ok { background: var(--light); color: var(--green); }
        .pill.stale, .pill.high, .pill.low, .pill.check { background: #fdecea; color: var(--red); }
        .pill.low, .pill.high { background: #fff3dc; color: var(--amber); }
        .up { color: var(--orange); } .down { color: var(--blue); } .flat { color: var(--muted); }
        .ranges { display: flex; gap: 6px; margin: 4px 0 10px; flex-wrap: wrap; }
        .ranges button { border: 0; cursor: pointer; font-size: 12px; padding: 5px 12px; border-radius: 8px; background: var(--light); color: var(--dark); font-family: inherit; }
        .ranges button.active { background: var(--dark); color: #fff; }
        .charts { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }
        .chart-box h4 { font-size: 13px; margin-bottom: 4px; }
        .chart-box canvas { max-height: 180px; }
        .error { background: #fdecea; color: var(--red); padding: 12px 16px; border-radius: 10px; margin-bottom: 12px; font-size: 13px; word-break: break-word; }
        .warn { background: #fff3dc; color: #8a5a00; }
        .derived { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
        .tile { background: var(--light); border-radius: 12px; padding: 10px 14px; }
        .tile .t { font-size: 12px; color: var(--muted); } .tile .v { font-size: 26px; font-weight: 700; } .tile .n { font-size: 12px; color: var(--muted); }
        .corr { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px 16px; font-size: 13px; }
        .corr div { padding: 6px 0; border-bottom: 1px solid #e3ebe8; }
        .hidden { display: none; }
        @media (max-width: 800px) {
            body { flex-direction: column; }
            .side { width: 100%; height: auto; position: static; padding: 18px 18px 0; }
            .cards { flex-direction: row; flex-wrap: wrap; } .cards .card { min-width: 200px; }
            .main { padding: 18px; }
        }
    </style>
</head>
<body>

<aside class="side">
    <section class="cards">
        <div class="card accent">
            <div class="label">Total Sensors</div>
            <div class="value"><?= count($sensors) ?></div>
            <div class="note">Measured by the ESP32</div>
        </div>
        <div class="card">
            <div class="label">Total Readings</div>
            <div class="value" id="total">-</div>
            <div class="note">Stored in InfluxDB (<?= h(ltrim($cfg['stats_range'], '-')) ?>)</div>
        </div>
        <div class="card">
            <div class="label">Sensors Live</div>
            <div class="value" id="liveCount">- / <?= count($sensors) ?></div>
            <div class="note">Reported in the last <?= h($cfg['stale_after']) ?> seconds</div>
        </div>
    </section>
</aside>

<main class="main">
    <div class="header">
        <h2>Smart Greenhouse Dashboard</h2>
        <div class="badges" id="badges">
            <div class="badge" id="liveBadge"><span class="dot"></span><span id="liveTxt">Connecting...</span></div>
            <div class="badge bad" id="dbBadge">InfluxDB: ...</div>
            <button class="badge" id="pauseBtn" type="button">Pause</button>
            <a class="badge" id="csvBtn" href="export.php?range=<?= h($range) ?>">Download CSV</a>
        </div>
    </div>

    <div class="error hidden" id="errBox"></div>
    <div class="error warn hidden" id="alertBox"></div>

    <section class="panel">
        <h3>Sensors and Latest Reading</h3>
        <p class="sub">Updates by itself. Trend compares with about 10 minutes ago. Normal ranges are set in lib.php.</p>
        <div class="scroll"><table>
            <thead><tr><th>Sensor</th><th>Type</th><th>Location</th><th>Latest Reading</th><th>Trend</th><th>Normal Range</th><th>Condition</th><th>Recorded At</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($sensors as $m => $s): ?>
                <tr>
                    <td><strong><?= h($s['name']) ?></strong></td>
                    <td><?= h($s['type']) ?></td>
                    <td><?= h($location) ?></td>
                    <td class="reading" id="v-<?= h($m) ?>">-</td>
                    <td id="tr-<?= h($m) ?>">-</td>
                    <td><?= $s['ok'] ? h($s['ok'][0] . ' - ' . $s['ok'][1] . ' ' . $s['unit']) : 'not set' ?></td>
                    <td id="cd-<?= h($m) ?>">-</td>
                    <td id="ts-<?= h($m) ?>">-</td>
                    <td id="st-<?= h($m) ?>"><span class="pill stale">Stale</span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="panel">
        <h3>Derived Greenhouse Readings</h3>
        <p class="sub">Calculated from temperature and humidity, useful for plant health</p>
        <div class="derived">
            <div class="tile"><div class="t">Dew point</div><div class="v" id="dew">-</div><div class="n">Condensation forms if surfaces are colder than this</div></div>
            <div class="tile"><div class="t">Vapour pressure deficit (VPD)</div><div class="v" id="vpd">-</div><div class="n" id="vpdNote">Ideal for most crops: 0.8 - 1.2 kPa</div></div>
            <div class="tile"><div class="t">Gas vs normal limit</div><div class="v" id="gasPct">-</div><div class="n">Latest gas reading as % of its upper limit</div></div>
        </div>
    </section>

    <section class="panel">
        <h3>History</h3>
        <p class="sub">Average value per time window. Dashed lines show the normal range.</p>
        <div class="ranges" id="ranges">
            <?php foreach ($ranges as $key => $_): ?>
                <button type="button" data-range="<?= h($key) ?>" class="<?= $key === $range ? 'active' : '' ?>"><?= h($key) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="charts">
            <?php foreach ($sensors as $m => $s): ?>
                <div class="chart-box">
                    <h4><?= h($s['type']) ?> (<?= h($s['unit']) ?>)</h4>
                    <canvas id="chart-<?= h($m) ?>"></canvas>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel">
        <h3>Statistics per Sensor</h3>
        <p class="sub">For the selected range (<span id="rangeLabel"><?= h($range) ?></span>)</p>
        <div class="scroll"><table>
            <thead><tr><th>Sensor</th><th>Type</th><th>Minimum</th><th>Maximum</th><th>Average</th><th>Std. deviation</th><th>Readings</th><th>Data completeness</th><th>Time outside normal</th></tr></thead>
            <tbody>
            <?php foreach ($sensors as $m => $s): ?>
                <tr>
                    <td><strong><?= h($s['name']) ?></strong></td>
                    <td><?= h($s['type']) ?></td>
                    <td class="min" id="mn-<?= h($m) ?>">-</td>
                    <td class="max" id="mx-<?= h($m) ?>">-</td>
                    <td class="avg" id="av-<?= h($m) ?>">-</td>
                    <td id="sd-<?= h($m) ?>">-</td>
                    <td id="ct-<?= h($m) ?>">-</td>
                    <td id="cp-<?= h($m) ?>">-</td>
                    <td id="ou-<?= h($m) ?>">-</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="sub" style="margin-top:8px">Std. deviation shows how much a reading swings (1h-24h only). Completeness = readings received / readings expected (one every <?= (int)$cfg['interval'] ?> s); low values mean the ESP32 or Wi-Fi dropped out. Time outside normal is the share of time windows whose average left the normal range.</p>
    </section>

    <section class="panel">
        <h3>Relationships Between Sensors</h3>
        <p class="sub">Correlation (r) from the selected range: +1 move together, -1 move opposite, 0 unrelated</p>
        <div class="corr" id="corr"></div>
    </section>
</main>

<script>
const CFG = <?= json_encode($jsCfg, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const S = CFG.sensors;
const $ = id => document.getElementById(id);
const fix = (v, d) => (v === null || v === undefined || isNaN(v)) ? '-' : Number(v).toFixed(d);
let range = <?= json_encode($range) ?>;
let paused = false, lastOk = 0, live = {}, hist = {}, stats = {}, charts = {};

// ---------- helpers ----------
function judge(m, v) {
    const s = S[m];
    if (s.zero_suspect && v === 0) return { k: 'check', t: 'Check sensor' };
    if (s.ok) {
        if (v < s.ok[0]) return { k: 'low', t: 'Low' };
        if (v > s.ok[1]) return { k: 'high', t: 'High' };
    }
    return { k: 'ok', t: 'Normal' };
}
function fmtTime(ts, long) {
    const d = new Date(ts * 1000), p = n => String(n).padStart(2, '0');
    const hm = p(d.getHours()) + ':' + p(d.getMinutes());
    return long ? d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + hm + ':' + p(d.getSeconds())
                : (CFG.ranges[range] > 86400 ? p(d.getDate()) + '/' + p(d.getMonth() + 1) + ' ' : '') + hm;
}
function pearson(a, b) {
    const ma = new Map(a), xs = [], ys = [];
    b.forEach(([t, y]) => { if (ma.has(t)) { xs.push(ma.get(t)); ys.push(y); } });
    const n = xs.length; if (n < 5) return null;
    const mx = xs.reduce((p, c) => p + c, 0) / n, my = ys.reduce((p, c) => p + c, 0) / n;
    let sxy = 0, sxx = 0, syy = 0;
    for (let i = 0; i < n; i++) { sxy += (xs[i] - mx) * (ys[i] - my); sxx += (xs[i] - mx) ** 2; syy += (ys[i] - my) ** 2; }
    return (sxx === 0 || syy === 0) ? null : sxy / Math.sqrt(sxx * syy);
}

async function api(part) {
    const r = await fetch('api.php?part=' + part + '&range=' + range + '&_=' + Date.now(), { cache: 'no-store' });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
}
function showError(msg) { const b = $('errBox'); b.classList.toggle('hidden', !msg); if (msg) b.innerHTML = '<strong>Could not read from InfluxDB:</strong> ' + msg.replace(/</g, '&lt;'); }

// ---------- live values ----------
function renderLive(d) {
    live = d.latest || {};
    const now = d.server_time;
    let liveN = 0; const problems = [];
    Object.keys(S).forEach(m => {
        const s = S[m], l = live[m];
        if (!l) { return; }
        const isLive = (now - l.ts) <= CFG.stale;
        if (isLive) liveN++;
        $('v-' + m).textContent = fix(l.value, s.dec) + ' ' + s.unit;
        $('ts-' + m).textContent = fmtTime(l.ts, true);
        $('st-' + m).innerHTML = '<span class="pill ' + (isLive ? 'live' : 'stale') + '">' + (isLive ? 'Live' : 'Stale') + '</span>';
        const j = judge(m, l.value);
        $('cd-' + m).innerHTML = '<span class="pill ' + j.k + '">' + j.t + '</span>';
        if (l.prev !== undefined) {
            const diff = l.value - l.prev, tol = Math.pow(10, -s.dec) / 2;
            const cls = Math.abs(diff) < tol ? 'flat' : (diff > 0 ? 'up' : 'down');
            const arrow = cls === 'flat' ? '&#9644;' : (diff > 0 ? '&#9650;' : '&#9660;');
            $('tr-' + m).innerHTML = '<span class="' + cls + '">' + arrow + ' ' + (diff > 0 ? '+' : '') + fix(diff, s.dec) + '</span>';
        } else { $('tr-' + m).textContent = '-'; }
        if (isLive && j.k !== 'ok') problems.push(s.type + ': ' + fix(l.value, s.dec) + ' ' + s.unit + ' (' + j.t + ')');
        if (!isLive) problems.push(s.type + ': no data for ' + Math.round(now - l.ts) + ' s');
    });
    $('liveCount').textContent = liveN + ' / ' + Object.keys(S).length;
    // alerts
    const box = $('alertBox');
    box.classList.toggle('hidden', problems.length === 0);
    box.innerHTML = problems.length ? '<strong>Attention (' + problems.length + '):</strong> ' + problems.join(' &nbsp;|&nbsp; ') : '';
    document.title = (problems.length ? '(' + problems.length + ') ' : '') + 'Smart Greenhouse Dashboard';
    // derived readings
    const T = live.temperature && live.temperature.value, RH = live.humidity && live.humidity.value;
    if (T !== undefined && RH !== undefined && RH > 0) {
        const g = Math.log(RH / 100) + 17.62 * T / (243.12 + T);
        $('dew').textContent = fix(243.12 * g / (17.62 - g), 1) + ' °C';
        const vpd = 0.6108 * Math.exp(17.27 * T / (T + 237.3)) * (1 - RH / 100);
        $('vpd').textContent = fix(vpd, 2) + ' kPa';
        $('vpdNote').textContent = vpd < 0.4 ? 'Too low: air very humid, risk of mould' : vpd > 1.5 ? 'Too high: plants may lose water fast' : vpd < 0.8 ? 'Slightly low (ideal 0.8 - 1.2 kPa)' : vpd > 1.2 ? 'Slightly high (ideal 0.8 - 1.2 kPa)' : 'In the ideal 0.8 - 1.2 kPa range';
    }
    if (live.gas && S.gas.ok) $('gasPct').textContent = fix(live.gas.value / S.gas.ok[1] * 100, 0) + ' %';
}

// ---------- history charts ----------
function buildCharts() {
    if (typeof Chart === 'undefined') return;
    Object.keys(S).forEach(m => {
        const s = S[m], el = $('chart-' + m); if (!el) return;
        const ds = [{ data: [], borderColor: s.color, backgroundColor: s.color + '22', fill: true, tension: 0.3, pointRadius: 0, borderWidth: 2 }];
        if (s.ok) s.ok.forEach(() => ds.push({ data: [], borderColor: '#999', borderDash: [5, 5], borderWidth: 1, pointRadius: 0, fill: false }));
        charts[m] = new Chart(el, { type: 'line', data: { labels: [], datasets: ds },
            options: { animation: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { maxTicksLimit: 6 } } } } });
    });
}
function renderHist(d) {
    hist = d.history || {};
    Object.keys(S).forEach(m => {
        const c = charts[m]; if (!c) return;
        const pts = hist[m] || [];
        c.data.labels = pts.map(p => fmtTime(p[0]));
        c.data.datasets[0].data = pts.map(p => p[1]);
        if (S[m].ok) S[m].ok.forEach((v, i) => { c.data.datasets[i + 1].data = pts.map(() => v); });
        // Zoom the scale to the data itself, so small changes are visible
        // (normal-range lines outside the zoomed view are simply not drawn)
        if (pts.length) {
            const vals = pts.map(p => p[1]), lo = Math.min(...vals), hi = Math.max(...vals);
            const pad = (hi - lo) > 0 ? (hi - lo) * 0.15 : Math.max(Math.abs(hi) * 0.01, 1);
            c.options.scales.y = { min: lo - pad, max: hi + pad };
        }
        c.update('none');
    });
    renderAnalytics();
}

// ---------- statistics + analytics ----------
function renderStats(d) {
    stats = d.stats || {};
    $('total').textContent = Number(d.total || 0).toLocaleString();
    $('rangeLabel').textContent = range;
    Object.keys(S).forEach(m => {
        const s = S[m], st = stats[m], u = ' ' + s.unit;
        $('mn-' + m).textContent = st ? fix(st.min, 2) + u : '-';
        $('mx-' + m).textContent = st ? fix(st.max, 2) + u : '-';
        $('av-' + m).textContent = st ? fix(st.mean, 2) + u : '-';
        $('sd-' + m).textContent = st && st.stddev !== undefined ? '± ' + fix(st.stddev, 2) : '-';
        $('ct-' + m).textContent = st ? Number(st.count).toLocaleString() : '0';
    });
    renderAnalytics();
}
function renderAnalytics() {
    const now = Date.now() / 1000;
    Object.keys(S).forEach(m => {
        const s = S[m], pts = hist[m] || [], st = stats[m];
        // completeness
        if (st && pts.length) {
            const elapsed = Math.min(CFG.ranges[range], now - pts[0][0]);
            const exp = Math.max(1, elapsed / CFG.interval);
            $('cp-' + m).textContent = Math.min(100, st.count / exp * 100).toFixed(0) + ' %';
        } else { $('cp-' + m).textContent = '-'; }
        // time outside normal range
        if (!s.ok) $('ou-' + m).textContent = 'no range set';
        else if (!pts.length) $('ou-' + m).textContent = '-';
        else {
            const out = pts.filter(p => p[1] < s.ok[0] || p[1] > s.ok[1]).length;
            $('ou-' + m).textContent = (out / pts.length * 100).toFixed(0) + ' %';
        }
    });
    // correlations
    const pairs = [['temperature', 'humidity'], ['temperature', 'lux'], ['humidity', 'moisture'], ['lux', 'humidity']];
    $('corr').innerHTML = pairs.map(([a, b]) => {
        const r = (hist[a] && hist[b]) ? pearson(hist[a], hist[b]) : null;
        let txt = 'not enough data yet';
        if (r !== null) {
            const k = Math.abs(r) >= 0.7 ? 'strong' : Math.abs(r) >= 0.4 ? 'moderate' : 'weak';
            txt = '<strong>r = ' + r.toFixed(2) + '</strong> (' + k + (Math.abs(r) < 0.2 ? ', basically unrelated' : r > 0 ? ' positive' : ' negative') + ')';
        }
        return '<div>' + S[a].type + ' &harr; ' + S[b].type + '<br>' + txt + '</div>';
    }).join('');
}

// ---------- scheduling ----------
function loop(fn, ms) {
    const run = async () => {
        if (!paused) { try { await fn(); } catch (e) { setDisconnected(e); } }
        setTimeout(run, ms());
    };
    run();
}
function setDisconnected(e) {
    $('liveTxt').textContent = 'Server unreachable';
    $('dbBadge').className = 'badge bad'; $('dbBadge').textContent = 'Check that XAMPP/Apache is running';
}
function setStatus(d) {
    $('dbBadge').className = 'badge ' + (d.online ? 'ok' : 'bad');
    $('dbBadge').textContent = 'InfluxDB: ' + (d.online ? 'Online' : 'Offline');
    if (d.ok) { showError(null); lastOk = Date.now(); }
    else showError(d.error || 'unknown error');
}
async function fetchLive() {
    const d = await api('live'); setStatus(d);
    if (d.ok) {
        renderLive(d);
        if (!Object.keys(d.latest || {}).length) showError('No readings found. Measurements in bucket: ' + ((d.found && d.found.length) ? d.found.join(', ') : 'none') + '. Expected: ' + Object.keys(S).join(', '));
    }
}
async function fetchSlow() {
    const h = await api('history'); if (h.ok) renderHist(h); else showError(h.error);
    const s = await api('stats');   if (s.ok) renderStats(s); else showError(s.error);
}
setInterval(() => {
    if (!lastOk) return;
    const age = Math.round((Date.now() - lastOk) / 1000);
    $('liveTxt').textContent = paused ? 'Paused' : 'Live - updated ' + age + ' s ago';
}, 1000);

$('pauseBtn').onclick = () => {
    paused = !paused;
    $('pauseBtn').textContent = paused ? 'Resume' : 'Pause';
    $('liveBadge').classList.toggle('paused', paused);
    if (!paused) { fetchLive().catch(setDisconnected); fetchSlow().catch(setDisconnected); }
};
$('ranges').onclick = e => {
    const b = e.target.closest('button'); if (!b) return;
    range = b.dataset.range;
    document.querySelectorAll('#ranges button').forEach(x => x.classList.toggle('active', x === b));
    $('csvBtn').href = 'export.php?range=' + range;
    history.replaceState(null, '', '?range=' + range);
    fetchSlow().catch(setDisconnected);
};

buildCharts();
loop(fetchLive, () => Math.max(2, CFG.interval) * 1000);
loop(fetchSlow, () => (CFG.ranges[range] > 86400 ? 60000 : 30000));
</script>
</body>
</html>