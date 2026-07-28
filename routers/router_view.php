<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator']);

$id = (int) ($_GET['id'] ?? 0);
$routerModel = new Router();
$r = $id ? $routerModel->find($id) : null;

if (!$r) {
    http_response_code(404);
    die('Router not found.');
}

$recentLogs = $routerModel->recentLogs($id, 20);

$pageTitle = $r['name'];
$currentPage = 'routers';
$extraCss = ['customers.css', 'reports.css'];
$cdnJs = ['https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js'];

include __DIR__ . '/../includes/header.php';
?>

<?= Auth::csrfField() ?>
<input type="hidden" id="routerId" value="<?= (int) $r['id'] ?>">

<div style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center;">
    <a href="<?= APP_URL ?>/routers/routers.php" style="font-size:13px;">&larr; Back to Routers</a>
    <div style="display:flex; gap:10px;">
        <button type="button" class="btn btn-outline" id="testConnBtn"><i class="fa-solid fa-plug"></i> Test Connection</button>
        <button type="button" class="btn btn-outline" id="rebootBtn"><i class="fa-solid fa-power-off"></i> Reboot</button>
        <button type="button" class="btn btn-outline" id="backupBtn"><i class="fa-solid fa-floppy-disk"></i> Backup</button>
        <button type="button" class="btn btn-primary" id="showAutoConfigBtn"><i class="fa-solid fa-wand-magic-sparkles"></i> Auto Configure</button>
        <button type="button" class="btn btn-outline" id="showNetworkSetupBtn"><i class="fa-solid fa-network-wired"></i> Network Setup</button>
        <button type="button" class="btn btn-outline" id="syncProfilesBtn"><i class="fa-solid fa-gauge-high"></i> Sync Package Profiles</button>
        <a href="<?= APP_URL ?>/routers/edit_router.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline"><i class="fa-solid fa-pen"></i> Edit</a>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="profile-header">
        <div class="profile-photo-placeholder"><i class="fa-solid fa-server"></i></div>
        <div style="flex:1;">
            <div style="font-size:18px; font-weight:700;"><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></div>
            <div class="mono text-muted" style="font-size:13px;"><?= htmlspecialchars($r['ip_address'], ENT_QUOTES) ?>:<?= (int) $r['api_port'] ?><?= (int) $r['use_ssl'] === 1 ? ' (SSL)' : '' ?></div>
            <?php if ($r['location']): ?><div class="text-muted" style="font-size:12.5px;"><?= htmlspecialchars($r['location'], ENT_QUOTES) ?></div><?php endif; ?>
        </div>
        <span class="badge badge-<?= $r['status'] === 'online' ? 'active' : ($r['status'] === 'offline' ? 'expired' : 'pending') ?>" id="statusBadge" style="font-size:13px; padding:6px 14px;"><?= htmlspecialchars($r['status'], ENT_QUOTES) ?></span>
    </div>
    <div id="connInfo" class="card-body" style="display:none; border-top:1px solid var(--color-border); font-size:13.5px;"></div>
</div>

<div class="card" id="autoConfigPanel" style="display:none; margin-bottom:16px;">
    <div class="card-header">Auto Configure — Hotspot + PPPoE</div>
    <div class="card-body">
        <div class="alert alert-error" style="margin-bottom:16px;">
            <strong>This modifies live configuration on the router</strong> — bridges, ports,
            IP addresses, DHCP, Hotspot, and PPPoE server. It's safe to run more than once
            (each step checks what's already there before changing anything), but it does
            <em>not</em> undo config it created. Double-check the port names and networks
            below before running, especially on a router already in production.
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label">Hotspot Bridge Name</label>
                <input type="text" id="hotspotBridge" class="form-control" value="bridge1">
            </div>
            <div class="form-group">
                <label class="form-label">Hotspot Ports (comma-separated)</label>
                <input type="text" id="hotspotPorts" class="form-control" value="ether2,ether3">
            </div>
            <div class="form-group">
                <label class="form-label">Hotspot Network (CIDR)</label>
                <input type="text" id="hotspotNetwork" class="form-control" value="10.10.0.0/21">
                <div class="form-hint">/21 = 2046 usable addresses (2045 in the pool once the gateway is reserved).</div>
            </div>

            <div class="form-group">
                <label class="form-label">PPPoE Bridge Name</label>
                <input type="text" id="pppoeBridge" class="form-control" value="bridge-pppoe">
            </div>
            <div class="form-group">
                <label class="form-label">PPPoE Ports (comma-separated)</label>
                <input type="text" id="pppoePorts" class="form-control" value="ether4,ether5">
            </div>
            <div class="form-group">
                <label class="form-label">PPPoE Network (CIDR)</label>
                <input type="text" id="pppoeNetwork" class="form-control" value="10.20.0.0/21">
                <div class="form-hint">Must not overlap the Hotspot network above.</div>
            </div>
        </div>

        <div style="display:flex; gap:10px; margin-top:6px;">
            <button type="button" class="btn btn-primary" id="runAutoConfigBtn">
                <i class="fa-solid fa-play"></i> Run Auto Configuration
            </button>
            <button type="button" class="btn btn-outline" id="cancelAutoConfigBtn">Cancel</button>
        </div>

        <div id="autoConfigResults" style="margin-top:18px; display:none;">
            <div class="label" style="font-size:11px; text-transform:uppercase; color:var(--color-text-muted); margin-bottom:8px;">Result Log</div>
            <div id="autoConfigStepList"></div>
        </div>
    </div>
</div>

<div class="card" id="networkSetupPanel" style="display:none; margin-bottom:16px;">
    <div class="card-header">Network Setup</div>
    <div class="card-body">
        <div class="alert alert-error" style="margin-bottom:16px;">
            <strong>Each section below is independent</strong> — tick only what you want to run.
            Firewall and RADIUS are unticked by default since they're the highest-impact and most
            setup-specific sections. All rules/config this creates are tagged so re-running is
            safe, but review the result log (and WinBox, for firewall) afterward regardless.
        </div>

        <div class="form-grid" style="margin-bottom:10px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_api_services" checked> <strong>Enable API services</strong> (api + api-ssl)</label>
            </div>
        </div>

        <div class="form-grid" style="margin-bottom:10px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_lan"> <strong>LAN bridge</strong></label>
            </div>
            <div class="form-group">
                <label class="form-label">Bridge Name</label>
                <input type="text" id="ns_lan_bridge" class="form-control" value="bridge-LAN">
            </div>
            <div class="form-group">
                <label class="form-label">Ports (comma-separated)</label>
                <input type="text" id="ns_lan_ports" class="form-control" value="ether2,ether3">
                <div class="form-hint">Use ports not already claimed by Hotspot/PPPoE above.</div>
            </div>
        </div>

        <div class="form-grid" style="margin-bottom:10px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_wan" checked> <strong>WAN</strong></label>
            </div>
            <div class="form-group">
                <label class="form-label">WAN Interface</label>
                <input type="text" id="ns_wan_interface" class="form-control" value="ether1">
            </div>
            <div class="form-group">
                <label class="form-label">Mode</label>
                <select id="ns_wan_mode" class="form-control">
                    <option value="dhcp">DHCP Client</option>
                    <option value="static">Static Address</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Static Address (if static)</label>
                <input type="text" id="ns_wan_static_address" class="form-control" placeholder="192.168.1.2/24">
            </div>
        </div>

        <div class="form-grid" style="margin-bottom:10px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_dns" checked> <strong>DNS</strong></label>
            </div>
            <div class="form-group">
                <label class="form-label">Servers</label>
                <input type="text" id="ns_dns_servers" class="form-control" value="8.8.8.8,1.1.1.1">
            </div>
        </div>

        <div class="form-grid" style="margin-bottom:10px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_nat" checked> <strong>NAT</strong> (masquerade outbound)</label>
            </div>
            <div class="form-group">
                <label class="form-label">Out Interface</label>
                <input type="text" id="ns_nat_interface" class="form-control" placeholder="Defaults to WAN interface above">
            </div>
        </div>

        <div class="form-grid" style="margin-bottom:10px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_firewall"> <strong>Firewall baseline</strong></label>
            </div>
            <div class="form-group">
                <label class="form-label">Admin Port to Protect</label>
                <input type="text" id="ns_firewall_port" class="form-control" value="8291">
                <div class="form-hint">8291 = Winbox. Use your API port instead if that's your remote admin path.</div>
            </div>
        </div>

        <div class="form-grid" style="margin-bottom:16px;">
            <div class="form-group">
                <label class="form-check"><input type="checkbox" id="ns_radius"> <strong>RADIUS</strong> (optional)</label>
            </div>
            <div class="form-group">
                <label class="form-label">RADIUS Server Address</label>
                <input type="text" id="ns_radius_address" class="form-control" placeholder="10.0.0.5">
            </div>
            <div class="form-group">
                <label class="form-label">RADIUS Secret</label>
                <input type="text" id="ns_radius_secret" class="form-control">
            </div>
        </div>

        <div style="display:flex; gap:10px;">
            <button type="button" class="btn btn-primary" id="runNetworkSetupBtn"><i class="fa-solid fa-play"></i> Run Selected Sections</button>
            <button type="button" class="btn btn-outline" id="cancelNetworkSetupBtn">Cancel</button>
        </div>

        <div id="networkSetupResults" style="margin-top:18px; display:none;">
            <div class="label" style="font-size:11px; text-transform:uppercase; color:var(--color-text-muted); margin-bottom:8px;">Result Log</div>
            <div id="networkSetupStepList"></div>
        </div>
    </div>
</div>

<div class="panel-grid" style="margin-bottom:16px;">
    <div class="card">
        <div class="card-header">Ping Tool</div>
        <div class="card-body">
            <div style="display:flex; gap:10px; margin-bottom:14px;">
                <input type="text" id="pingTarget" class="form-control" placeholder="8.8.8.8 or a customer IP" style="max-width:260px;">
                <button type="button" class="btn btn-outline" id="pingBtn">Ping</button>
            </div>
            <div id="pingResult" class="text-muted" style="font-size:13px;">No ping run yet.</div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Active Sessions</div>
        <div class="card-body">
            <div id="sessionCounts" class="text-muted" style="font-size:13px; margin-bottom:10px;">Click refresh to load live session counts.</div>
            <button type="button" class="btn btn-outline" id="refreshSessionsBtn" style="padding:7px 14px; font-size:12.5px;">
                <i class="fa-solid fa-arrows-rotate"></i> Refresh
            </button>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header">Active PPPoE Sessions</div>
    <div class="card-body" id="pppoeSessionsBox">
        <p class="text-muted" style="font-size:13px;">Click "Refresh" above to load.</p>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header">Active Hotspot Sessions</div>
    <div class="card-body" id="hotspotSessionsBox">
        <p class="text-muted" style="font-size:13px;">Click "Refresh" above to load.</p>
    </div>
</div>

<div class="card">
    <div class="card-header">Recent Activity (this system)</div>
    <table class="data-table">
        <thead>
            <tr><th>Date</th><th>Action</th><th>Message</th><th>Status</th></tr>
        </thead>
        <tbody>
            <?php if (empty($recentLogs)): ?>
            <tr><td colspan="4" class="text-muted" style="padding:16px;">No activity recorded yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($recentLogs as $log): ?>
            <tr>
                <td class="text-muted"><?= htmlspecialchars(date('M j, g:i A', strtotime($log['created_at'])), ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $log['action'])), ENT_QUOTES) ?></td>
                <td class="text-muted" style="font-size:12.5px;"><?= htmlspecialchars($log['message'], ENT_QUOTES) ?></td>
                <td><span class="badge badge-<?= $log['status'] === 'success' ? 'active' : 'expired' ?>"><?= htmlspecialchars($log['status'], ENT_QUOTES) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
const routerId = document.getElementById('routerId').value;

function routerPost(payload) {
    return apiRequest(window.APP_URL + '/api/router.php', { method: 'POST', body: Object.assign({ id: routerId }, payload) });
}

document.getElementById('testConnBtn').addEventListener('click', async function () {
    const btn = this;
    btn.disabled = true;
    const res = await routerPost({ action: 'test_connection' });
    const badge = document.getElementById('statusBadge');
    const infoBox = document.getElementById('connInfo');
    infoBox.style.display = 'block';

    if (res.success) {
        badge.textContent = 'online';
        badge.className = 'badge badge-active';
        infoBox.innerHTML = 'Identity: <strong>' + (res.identity || '—') + '</strong> &middot; RouterOS ' + (res.version || '—')
            + ' &middot; Uptime ' + (res.uptime || '—') + ' &middot; Latency ' + res.latency_ms + 'ms';
    } else {
        badge.textContent = 'offline';
        badge.className = 'badge badge-expired';
        infoBox.innerHTML = '<span style="color:var(--color-red);">' + (res.message || 'Connection failed.') + '</span>';
    }
    btn.disabled = false;
});

document.getElementById('rebootBtn').addEventListener('click', function () {
    Swal.fire({
        title: 'Reboot this router?',
        text: 'It will be unreachable for a minute or two.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Reboot',
        confirmButtonColor: '#D64545',
    }).then(async function (result) {
        if (!result.isConfirmed) return;
        const res = await routerPost({ action: 'reboot' });
        Swal.fire(res.success ? 'Reboot sent' : 'Error', res.message, res.success ? 'success' : 'error');
    });
});

document.getElementById('backupBtn').addEventListener('click', async function () {
    const btn = this;
    btn.disabled = true;
    const res = await routerPost({ action: 'backup' });
    Swal.fire(res.success ? 'Backup saved' : 'Error', res.message, res.success ? 'success' : 'error');
    btn.disabled = false;
});

const autoConfigPanel = document.getElementById('autoConfigPanel');
document.getElementById('showAutoConfigBtn').addEventListener('click', function () {
    autoConfigPanel.style.display = autoConfigPanel.style.display === 'none' ? '' : 'none';
    if (autoConfigPanel.style.display !== 'none') {
        autoConfigPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});
document.getElementById('cancelAutoConfigBtn').addEventListener('click', function () {
    autoConfigPanel.style.display = 'none';
});

document.getElementById('runAutoConfigBtn').addEventListener('click', function () {
    const payload = {
        action: 'auto_configure',
        hotspot_bridge: document.getElementById('hotspotBridge').value.trim(),
        hotspot_ports: document.getElementById('hotspotPorts').value.trim(),
        hotspot_network: document.getElementById('hotspotNetwork').value.trim(),
        pppoe_bridge: document.getElementById('pppoeBridge').value.trim(),
        pppoe_ports: document.getElementById('pppoePorts').value.trim(),
        pppoe_network: document.getElementById('pppoeNetwork').value.trim(),
    };

    Swal.fire({
        title: 'Run auto configuration?',
        html: 'This will create/verify bridges <strong>' + payload.hotspot_bridge + '</strong> and <strong>' + payload.pppoe_bridge
            + '</strong>, their ports, IP addressing, DHCP, Hotspot server, and PPPoE server on <strong><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></strong> right now.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Run it',
        confirmButtonColor: '#12B3A6',
    }).then(async function (result) {
        if (!result.isConfirmed) return;

        const runBtn = document.getElementById('runAutoConfigBtn');
        runBtn.disabled = true;
        const resultsBox = document.getElementById('autoConfigResults');
        const stepList = document.getElementById('autoConfigStepList');
        resultsBox.style.display = 'block';
        stepList.innerHTML = '<p class="text-muted" style="font-size:13px;">Running…</p>';

        const res = await routerPost(payload);
        renderStepResults(stepList, res, 'Could not run auto configuration.');
        showToast(res.success ? 'Auto configuration complete.' : 'Auto configuration finished with some failures — see the log.', res.success ? 'success' : 'error');
        runBtn.disabled = false;
    });
});

function renderStepResults(stepListEl, res, fallbackMessage) {
    if (!res.steps) {
        stepListEl.innerHTML = '<p style="color:var(--color-red); font-size:13px;">' + (res.message || fallbackMessage) + '</p>';
        return;
    }
    const icons = { ok: '<i class="fa-solid fa-circle-check" style="color:var(--color-green);"></i>', failed: '<i class="fa-solid fa-circle-xmark" style="color:var(--color-red);"></i>', skipped: '<i class="fa-solid fa-circle-minus" style="color:var(--color-amber);"></i>' };
    let html = '<table class="data-table"><thead><tr><th>Step</th><th>Result</th></tr></thead><tbody>';
    res.steps.forEach(function (s) {
        html += '<tr><td>' + (icons[s.status] || '') + ' ' + s.step + '</td><td style="font-size:12.5px;">' + s.message + '</td></tr>';
    });
    html += '</tbody></table>';
    stepListEl.innerHTML = html;
}

const networkSetupPanel = document.getElementById('networkSetupPanel');
document.getElementById('showNetworkSetupBtn').addEventListener('click', function () {
    networkSetupPanel.style.display = networkSetupPanel.style.display === 'none' ? '' : 'none';
    if (networkSetupPanel.style.display !== 'none') {
        networkSetupPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});
document.getElementById('cancelNetworkSetupBtn').addEventListener('click', function () {
    networkSetupPanel.style.display = 'none';
});

document.getElementById('runNetworkSetupBtn').addEventListener('click', function () {
    const payload = {
        action: 'network_setup',
        api_services: document.getElementById('ns_api_services').checked ? 1 : 0,
        lan: document.getElementById('ns_lan').checked ? 1 : 0,
        lan_bridge: document.getElementById('ns_lan_bridge').value.trim(),
        lan_ports: document.getElementById('ns_lan_ports').value.trim(),
        wan: document.getElementById('ns_wan').checked ? 1 : 0,
        wan_interface: document.getElementById('ns_wan_interface').value.trim(),
        wan_mode: document.getElementById('ns_wan_mode').value,
        wan_static_address: document.getElementById('ns_wan_static_address').value.trim(),
        dns: document.getElementById('ns_dns').checked ? 1 : 0,
        dns_servers: document.getElementById('ns_dns_servers').value.trim(),
        nat: document.getElementById('ns_nat').checked ? 1 : 0,
        nat_interface: document.getElementById('ns_nat_interface').value.trim(),
        firewall: document.getElementById('ns_firewall').checked ? 1 : 0,
        firewall_admin_port: document.getElementById('ns_firewall_port').value.trim(),
        radius: document.getElementById('ns_radius').checked ? 1 : 0,
        radius_address: document.getElementById('ns_radius_address').value.trim(),
        radius_secret: document.getElementById('ns_radius_secret').value.trim(),
    };

    const sections = [];
    if (payload.api_services) sections.push('API services');
    if (payload.lan) sections.push('LAN bridge');
    if (payload.wan) sections.push('WAN');
    if (payload.dns) sections.push('DNS');
    if (payload.nat) sections.push('NAT');
    if (payload.firewall) sections.push('Firewall baseline');
    if (payload.radius) sections.push('RADIUS');

    if (sections.length === 0) {
        showToast('Tick at least one section to run.', 'error');
        return;
    }

    Swal.fire({
        title: 'Run network setup?',
        html: 'This will run: <strong>' + sections.join(', ') + '</strong> on <strong><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></strong> right now.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Run it',
        confirmButtonColor: '#12B3A6',
    }).then(async function (result) {
        if (!result.isConfirmed) return;

        const runBtn = document.getElementById('runNetworkSetupBtn');
        runBtn.disabled = true;
        const resultsBox = document.getElementById('networkSetupResults');
        const stepList = document.getElementById('networkSetupStepList');
        resultsBox.style.display = 'block';
        stepList.innerHTML = '<p class="text-muted" style="font-size:13px;">Running…</p>';

        const res = await routerPost(payload);
        renderStepResults(stepList, res, 'Could not run network setup.');
        showToast(res.success ? 'Network setup complete.' : 'Network setup finished with some failures — see the log.', res.success ? 'success' : 'error');
        runBtn.disabled = false;
    });
});

document.getElementById('syncProfilesBtn').addEventListener('click', function () {
    Swal.fire({
        title: 'Sync package profiles?',
        text: 'Creates/updates a rate-limited PPP and/or Hotspot profile on this router for every active package in the system.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sync',
    }).then(async function (result) {
        if (!result.isConfirmed) return;
        const btn = document.getElementById('syncProfilesBtn');
        btn.disabled = true;
        const res = await routerPost({ action: 'sync_package_profiles' });

        if (res.steps) {
            Swal.fire({
                title: res.success ? 'Profiles synced' : 'Finished with some failures',
                html: '<div style="text-align:left; max-height:300px; overflow:auto;">' + res.steps.map(function (s) {
                    const color = s.status === 'ok' ? 'var(--color-green)' : (s.status === 'failed' ? 'var(--color-red)' : 'var(--color-amber)');
                    return '<div style="margin-bottom:6px; font-size:13px;"><strong style="color:' + color + ';">' + s.step + ':</strong> ' + s.message + '</div>';
                }).join('') + '</div>',
                icon: res.success ? 'success' : 'warning',
            });
        } else {
            Swal.fire('Error', res.message || 'Could not sync profiles.', 'error');
        }
        btn.disabled = false;
    });
});

document.getElementById('pingBtn').addEventListener('click', async function () {
    const target = document.getElementById('pingTarget').value.trim();
    const resultBox = document.getElementById('pingResult');
    if (!target) { showToast('Enter a target address.', 'error'); return; }

    resultBox.textContent = 'Pinging ' + target + '…';
    const res = await routerPost({ action: 'ping', target: target });

    if (res.success) {
        resultBox.innerHTML = 'Avg: <strong>' + res.avg_ms.toFixed(1) + 'ms</strong> &middot; Loss: <strong>' + res.packet_loss_percent + '%</strong>';
    } else {
        resultBox.innerHTML = '<span style="color:var(--color-red);">' + (res.message || 'Ping failed.') + '</span>';
    }
});

function renderSessionTable(rows, columns) {
    if (!rows.length) {
        return '<p class="text-muted" style="font-size:13px;">No active sessions.</p>';
    }
    let html = '<table class="data-table"><thead><tr>';
    columns.forEach(function (c) { html += '<th>' + c.label + '</th>'; });
    html += '<th></th></tr></thead><tbody>';
    rows.forEach(function (row) {
        html += '<tr>';
        columns.forEach(function (c) { html += '<td class="mono">' + (row[c.key] || '—') + '</td>'; });
        html += '<td><button type="button" class="danger disconnect-btn" data-name="' + (row.name || row.user || '') + '" data-type="' + c.type + '" style="padding:5px 10px; font-size:12px;">Disconnect</button></td>';
        html += '</tr>';
    });
    html += '</tbody></table>';
    return html;
}

async function refreshSessions() {
    const countsBox = document.getElementById('sessionCounts');
    countsBox.textContent = 'Loading…';

    const res = await routerPost({ action: 'get_active_sessions' });
    if (!res.success) {
        countsBox.innerHTML = '<span style="color:var(--color-red);">Could not load sessions — is the router reachable?</span>';
        return;
    }

    countsBox.textContent = res.pppoe.length + ' active PPPoE, ' + res.hotspot.length + ' active Hotspot session(s).';

    document.getElementById('pppoeSessionsBox').innerHTML = renderSessionTable(
        res.pppoe.map(function (r) { return Object.assign({}, r, { type: 'pppoe' }); }),
        [{ key: 'name', label: 'Username', type: 'pppoe' }, { key: 'address', label: 'IP Address', type: 'pppoe' }, { key: 'uptime', label: 'Uptime', type: 'pppoe' }]
    );
    document.getElementById('hotspotSessionsBox').innerHTML = renderSessionTable(
        res.hotspot.map(function (r) { return Object.assign({}, r, { type: 'hotspot' }); }),
        [{ key: 'user', label: 'User', type: 'hotspot' }, { key: 'address', label: 'IP Address', type: 'hotspot' }, { key: 'uptime', label: 'Uptime', type: 'hotspot' }]
    );

    document.querySelectorAll('.disconnect-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            btn.disabled = true;
            const action = btn.dataset.type === 'pppoe' ? 'disconnect_pppoe' : 'disconnect_hotspot';
            const res = await routerPost({ action: action, username: btn.dataset.name });
            showToast(res.message || 'Done.', res.success ? 'success' : 'error');
            if (res.success) refreshSessions();
            btn.disabled = false;
        });
    });
}

document.getElementById('refreshSessionsBtn').addEventListener('click', refreshSessions);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
