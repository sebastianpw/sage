<?php
// public/view_db_migration_admin.php
// ─────────────────────────────────────────────────────────────────────────────
// SAGE Schema Studio
// Unified 2-tab Studio UI:
//   1. Rollout & Update (init_main_structure.sql + init_main_data.sql + ShadowDB)
//   2. Parallel Sync (Live DB-to-DB diff & migration)
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
$fileLogger = $spw->getFileLogger();

$databases = [];
try {
    $stmt = $pdo->query("SHOW DATABASES");
    while ($row = $stmt->fetch(PDO::FETCH_COLUMN)) {
        if (
            !in_array($row, ['information_schema', 'mysql', 'performance_schema', 'sys'], true)
            && strpos($row, '_sage_shadow_') !== 0
            && strpos($row, '_sage_pkg_base_') !== 0
        ) {
            $databases[] = $row;
        }
    }
} catch (Exception $e) {
    if ($fileLogger) {
        $fileLogger->error(['Failed to list databases' => $e->getMessage()]);
    }
}

$currentDb = $spw->getDbName();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.7, viewport-fit=cover">
<title>SAGE Schema Studio</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<script>
(function() {
  try {
    var t = localStorage.getItem('spw_theme');
    if (t) document.documentElement.setAttribute('data-theme', t);
  } catch(e) {}
})();
</script>
<style>
:root {
  --bg:           #080b10;
  --surface:      #0e1319;
  --card:         #111820;
  --card-hover:   #151f2b;
  --border:       #1c2535;
  --border-glow:  #2a3a52;
  --text:         #c8d4e8;
  --text-dim:     #6a7b94;
  --text-bright:  #eef4ff;
  --amber:        #f5a623;
  --amber-dim:    rgba(245,166,35,0.1);
  --green:        #22d3a0;
  --green-dim:    rgba(34,211,160,0.12);
  --red:          #f05060;
  --red-dim:      rgba(240,80,96,0.1);
  --teal:         #2dd4bf;
  --teal-dim:     rgba(45,212,191,0.12);
  --violet:       #a78bfa;
  --violet-dim:   rgba(167,139,250,0.12);
  --mono:         'Space Mono', monospace;
  --sans:         'Syne', system-ui, sans-serif;
  --radius:       8px;
  --radius-lg:    12px;
}

:root[data-theme="light"], html[data-theme="light"] {
  --bg:           #f6f8fa;
  --surface:      #e5e9f0;
  --card:         #ffffff;
  --card-hover:   #f3f4f6;
  --border:       #d1d5db;
  --border-glow:  #9ca3af;
  --text:         #111827;
  --text-dim:     #4b5563;
  --text-bright:  #000000;
  --amber:        #d97706;
  --amber-dim:    rgba(217,119,6,0.1);
  --green:        #059669;
  --green-dim:    rgba(5,150,105,0.12);
  --red:          #dc2626;
  --red-dim:      rgba(220,38,38,0.1);
  --teal:         #0d9488;
  --teal-dim:     rgba(13,148,136,0.12);
  --violet:       #7c3aed;
  --violet-dim:   rgba(124,58,237,0.12);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
  height: 100%; background: var(--bg); color: var(--text);
  font-family: var(--sans); font-size: 14px; line-height: 1.5;
  -webkit-font-smoothing: antialiased; overflow: hidden; touch-action: manipulation;
}
::-webkit-scrollbar { width: 5px; height: 5px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }

.st-shell { display: flex; flex-direction: column; height: 100dvh; overflow: hidden; }

.st-header {
  height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between;
  padding: 0 14px; background: var(--surface); border-bottom: 1px solid var(--border); gap: 8px;
}
.st-brand {
  display: flex; align-items: center; gap: 9px; font-weight: 800; font-size: 0.95rem;
  color: var(--text-bright); letter-spacing: 0.5px; min-width: 0;
}
.st-brand-badge {
  width: 30px; height: 30px; border-radius: var(--radius); background: var(--teal-dim);
  border: 1px solid var(--teal); color: var(--teal); display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.st-db-pill {
  font-family: var(--mono); font-size: 0.66rem; padding: 2px 9px; border-radius: 12px;
  border: 1px solid var(--teal); background: var(--teal-dim); color: var(--teal);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;
}
.st-header-actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
.btn-hdr {
  height: 32px; padding: 0 10px; border-radius: var(--radius); border: 1px solid var(--border);
  background: var(--card); color: var(--text-dim); font-family: var(--mono); font-size: 0.7rem;
  cursor: pointer; display: inline-flex; align-items: center; gap: 5px; text-decoration: none;
  transition: all 0.15s;
}
.btn-hdr:hover { border-color: var(--teal); color: var(--teal); }

.st-menu-wrap { position: relative; }
.st-menu-dropdown {
  position: absolute; top: calc(100% + 8px); right: 0; width: 274px;
  background: var(--card); border: 1px solid var(--border-glow); border-radius: var(--radius-lg);
  box-shadow: 0 12px 34px rgba(0,0,0,0.55); z-index: 300; display: none; overflow: hidden;
}
.st-menu-dropdown.open { display: block; }
.st-menu-head {
  padding: 8px 12px; font-family: var(--mono); font-size: 0.62rem; text-transform: uppercase;
  letter-spacing: 1.2px; color: var(--text-dim); border-bottom: 1px solid var(--border);
  background: var(--surface);
}
.st-menu-item {
  display: flex; align-items: flex-start; gap: 10px; padding: 11px 12px;
  text-decoration: none; color: var(--text-bright); border-bottom: 1px solid var(--border);
  transition: background 0.15s;
}
.st-menu-item:last-child { border-bottom: none; }
.st-menu-item:hover { background: var(--card-hover); }
.st-menu-icon {
  width: 28px; height: 28px; border-radius: var(--radius); background: var(--teal-dim);
  color: var(--teal); display: flex; align-items: center; justify-content: center; flex-shrink: 0;
  margin-top: 2px;
}
.st-menu-item strong { display: block; font-size: 0.82rem; }
.st-menu-sub { display: block; font-size: 0.7rem; color: var(--text-dim); line-height: 1.35; margin-top: 2px; }

.st-nav {
  display: flex; gap: 6px; padding: 8px 14px; background: var(--surface);
  border-bottom: 1px solid var(--border); flex-shrink: 0; overflow-x: auto;
}
.st-tab-btn {
  flex: 1; min-width: 140px; padding: 9px 10px; border-radius: var(--radius); border: 1px solid var(--border);
  background: var(--card); color: var(--text-dim); font-family: var(--mono); font-size: 0.74rem;
  font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 6px;
  transition: all 0.15s; white-space: nowrap;
}
.st-tab-btn.active {
  background: var(--teal-dim); border-color: var(--teal); color: var(--teal);
}

.st-main { flex: 1; min-height: 0; position: relative; overflow: hidden; }
.st-pane { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 16px; -webkit-overflow-scrolling: touch; }
.st-pane.active { display: block; }
.st-pane.has-sticky { padding: 0; display: none; flex-direction: column; overflow: hidden; }
.st-pane.has-sticky.active { display: flex; }
.st-scroll-inner { flex: 1; min-height: 0; overflow-y: auto; padding: 16px; -webkit-overflow-scrolling: touch; }
.st-scroll-inner .st-container { padding-bottom: 16px; }
.st-sticky-cta {
  flex-shrink: 0; background: var(--surface); border-top: 1px solid var(--border);
  padding: 10px 16px calc(10px + env(safe-area-inset-bottom, 0px));
  box-shadow: 0 -6px 20px rgba(0,0,0,0.22); z-index: 20;
}
.st-sticky-cta-inner { max-width: 880px; margin: 0 auto; display: flex; gap: 10px; flex-wrap: wrap; }

.st-container { max-width: 880px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px; padding-bottom: 30px; }

.st-section-title {
  font-family: var(--mono); font-size: 0.68rem; color: var(--teal); text-transform: uppercase;
  letter-spacing: 1.5px; margin-bottom: 8px; font-weight: 700; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
}
.st-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 16px;
}

.f-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.f-group { margin-bottom: 14px; }
.f-group:last-child { margin-bottom: 0; }
.f-label-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
.f-label { font-family: var(--mono); font-size: 0.66rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; }
.f-input, .f-select, .f-textarea {
  width: 100%; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
  color: var(--text-bright); font-family: var(--mono); font-size: 0.77rem; padding: 9px 11px;
}
.f-textarea { min-height: 110px; resize: vertical; line-height: 1.5; }
.f-input:focus, .f-select:focus, .f-textarea:focus { outline: none; border-color: var(--teal); }
.f-attach-btn {
  padding: 3px 9px; border-radius: 5px; border: 1px solid var(--teal); background: var(--teal-dim);
  color: var(--teal); font-family: var(--mono); font-size: 0.64rem; font-weight: 700; cursor: pointer;
}
.f-attach-btn:hover { background: var(--teal); color: #000; }

.seed-checks { display: flex; flex-wrap: wrap; gap: 8px; }
.seed-chip {
  display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px;
  background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
  font-family: var(--mono); font-size: 0.7rem; color: var(--text); cursor: pointer; transition: all 0.15s;
}
.seed-chip:hover { border-color: var(--teal); }
.seed-chip input { accent-color: var(--teal); }
.seed-chip-del {
  background: transparent; border: none; color: var(--text-dim); cursor: pointer;
  font-size: 0.78rem; line-height: 1; padding: 0 2px; margin-left: 2px;
}
.seed-chip-del:hover { color: var(--red); }
.seed-modal-row {
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
  padding: 8px 10px; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); cursor: pointer; transition: border-color 0.12s;
}
.seed-modal-row:hover { border-color: var(--teal); }

.btn-launch {
  flex: 1; min-width: 180px; padding: 12px 16px; border-radius: var(--radius); border: none;
  background: var(--teal); color: #000; font-family: var(--mono); font-size: 0.8rem;
  font-weight: 700; text-transform: uppercase; letter-spacing: 1px; cursor: pointer;
  display: flex; align-items: center; justify-content: center; gap: 8px; transition: filter 0.15s;
}
.btn-launch:hover:not(:disabled) { filter: brightness(1.1); }
.btn-launch:disabled { opacity: 0.5; cursor: not-allowed; }
.btn-launch.violet { background: var(--violet); color: #000; }
.btn-launch.amber { background: var(--amber); color: #000; }

.btn-sec {
  padding: 7px 12px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--surface);
  color: var(--text); font-family: var(--mono); font-size: 0.7rem; cursor: pointer;
  display: inline-flex; align-items: center; gap: 5px; transition: all 0.15s;
}
.btn-sec:hover:not(:disabled) { border-color: var(--teal); color: var(--teal); }
.btn-sec:disabled { opacity: 0.5; cursor: not-allowed; }
.btn-sec.amber { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.btn-sec.green { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.btn-sec.violet { border-color: var(--violet); color: var(--violet); background: var(--violet-dim); }

.chip {
  font-family: var(--mono); font-size: 0.61rem; padding: 2px 8px; border-radius: 12px;
  border: 1px solid var(--border-glow); text-transform: uppercase; white-space: nowrap;
}
.chip.running, .chip.active { color: var(--teal); border-color: var(--teal); background: var(--teal-dim); }
.chip.done { color: var(--green); border-color: var(--green); background: var(--green-dim); }
.chip.failed, .chip.danger { color: var(--red); border-color: var(--red); background: var(--red-dim); }
.chip.pending, .chip.warning { color: var(--amber); border-color: var(--amber); background: var(--amber-dim); }

.st-subcard {
  margin-top: 8px; padding: 9px 11px; background: var(--surface);
  border: 1px solid var(--border); border-radius: var(--radius);
  font-family: var(--mono); font-size: 0.72rem;
}
.st-subcard summary {
  cursor: pointer; color: var(--teal); font-weight: 700; user-select: none;
  list-style: none; display: flex; align-items: center; justify-content: space-between; gap: 8px;
}
.st-subcard summary::-webkit-details-marker { display: none; }
.st-subcard summary .sum-left { display: flex; align-items: center; gap: 6px; }
.st-subcard summary .sum-left::before {
  content: '▸'; font-size: 0.72rem; transition: transform 0.15s; display: inline-block; flex-shrink: 0;
}
.st-subcard[open] > summary .sum-left::before { transform: rotate(90deg); }
.st-subitem {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  padding: 5px 0; border-bottom: 1px dashed var(--border); font-size: 0.69rem;
}
.st-subitem:last-child { border-bottom: none; }
.st-sublog {
  margin-top: 6px; padding: 10px; background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius);
  white-space: pre-wrap; word-break: break-word; font-family: var(--mono); font-size: 0.68rem;
  color: var(--text); line-height: 1.45; max-height: 320px; overflow-y: auto;
}

.stage-row {
  padding: 12px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--surface);
  display: flex; flex-direction: column; gap: 6px;
}
.stage-row.done { border-left: 3px solid var(--green); }
.stage-row.warning { border-left: 3px solid var(--amber); }
.stage-row.failed { border-left: 3px solid var(--red); }
.stage-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.stage-title { font-weight: 700; font-size: 0.85rem; color: var(--text-bright); font-family: var(--mono); }

.ks-info-box {
  background: var(--teal-dim); border: 1px solid var(--teal); border-radius: var(--radius);
  padding: 11px 13px; display: flex; flex-direction: column; gap: 6px;
}
.ks-info-head {
  display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
  font-family: var(--mono); font-size: 0.74rem; font-weight: 700; color: var(--teal);
}

.st-modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.78); backdrop-filter: blur(3px);
  z-index: 9998; display: none; align-items: center; justify-content: center; padding: 14px;
}
.st-modal-overlay.open { display: flex; }
.st-modal {
  background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg);
  width: 100%; max-width: 820px; max-height: 90dvh; display: flex; flex-direction: column;
  box-shadow: 0 20px 60px rgba(0,0,0,0.65); overflow: hidden;
}
.st-modal-header {
  padding: 13px 16px; border-bottom: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
}
.st-modal-title {
  font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--teal);
  text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 7px;
}
.st-modal-close {
  width: 30px; height: 30px; border-radius: var(--radius); border: 1px solid var(--border);
  background: var(--card); color: var(--text-dim); cursor: pointer; font-size: 14px;
  display: flex; align-items: center; justify-content: center;
}
.st-modal-close:hover { border-color: var(--red); color: var(--red); }
.st-modal-body { padding: 14px 16px; overflow-y: auto; flex: 1; background: var(--bg); }
.st-modal-footer {
  padding: 11px 16px; border-top: 1px solid var(--border); background: var(--surface);
  display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap;
}

/* Tree Picker inside Doc Modal */
.doc-picker-tree-wrap {
  flex: 1; min-height: 220px; max-height: 52vh; overflow-y: auto; padding: 6px;
  background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
}
.doc-tree-node {
  display: flex; align-items: center; gap: 6px; padding: 5px 8px; cursor: pointer;
  user-select: none; transition: background 0.1s; font-size: 0.76rem; border-radius: 4px; margin: 1px 0;
  font-family: var(--mono);
}
.doc-tree-node:hover { background: var(--card-hover); }
.doc-tree-node input[type=checkbox] { width: 14px; height: 14px; accent-color: var(--teal); cursor: pointer; flex-shrink: 0; margin: 0; }
.doc-tree-node input[type=checkbox]:indeterminate { opacity: 0.7; }
.doc-node-toggle {
  width: 16px; height: 16px; display: flex; align-items: center; justify-content: center;
  flex-shrink: 0; font-size: 0.65rem; color: var(--text-dim); cursor: pointer; border-radius: 3px;
  transition: transform 0.15s;
}
.doc-node-toggle.open { transform: rotate(90deg); }
.doc-node-label { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text); }
.doc-tree-node.is-folder > .doc-node-label { font-weight: 700; color: var(--teal); }
.doc-tree-children { display: none; }
.doc-tree-children.open { display: block; }

.toast-box { position: fixed; bottom: 18px; right: 18px; z-index: 9999; display: flex; flex-direction: column; gap: 6px; pointer-events: none; }
.toast { padding: 8px 14px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--teal); font-family: var(--mono); font-size: 0.74rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.45); pointer-events: all; }
.toast.error { border-color: var(--red); color: var(--red); }
.toast.warn { border-color: var(--amber); color: var(--amber); }

.spinner-inline {
  display: inline-block; width: 13px; height: 13px; border: 2px solid currentColor;
  border-top-color: transparent; border-radius: 50%; animation: stspin 0.65s linear infinite;
}
@keyframes stspin { to { transform: rotate(360deg); } }
</style>
</head>
<body>
<div class="st-shell">
  <header class="st-header">
    <div class="st-brand">
      <div class="st-brand-badge"><i class="bi bi-database-gear"></i></div>
      <span>SAGE Schema Studio</span>
      <span class="st-db-pill" title="Current configured database"><?= htmlspecialchars($currentDb, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <div class="st-header-actions">
      <button class="btn-hdr" id="btnTheme" onclick="DBM.toggleTheme()" title="Toggle Theme">🌙</button>
      <div class="st-menu-wrap" id="stMenuWrap">
        <button type="button" class="btn-hdr" id="btnStudioMenu" onclick="DBM.toggleMenu(event)" title="Workspace Menu" aria-expanded="false" aria-haspopup="true">
          <i class="bi bi-sliders"></i>
        </button>
        <div class="st-menu-dropdown" id="stMenuDropdown">
          <div class="st-menu-head">Workspace</div>
          <a href="/studio.php" class="st-menu-item">
            <span class="st-menu-icon"><i class="bi bi-stars"></i></span>
            <span>
              <strong>SAGE Studio</strong>
              <small class="st-menu-sub">Guided comic &amp; creative production workspace.</small>
            </span>
          </a>
          <a href="/chatty.php" class="st-menu-item">
            <span class="st-menu-icon"><i class="bi bi-terminal"></i></span>
            <span>
              <strong>Pro Workbench (Chatty)</strong>
              <small class="st-menu-sub">Advanced AI tools, workflows, system updater &amp; logs.</small>
            </span>
          </a>
          <a href="/logout.php" class="st-menu-item">
            <span class="st-menu-icon"><i class="bi bi-box-arrow-right"></i></span>
            <span>
              <strong>Log Out</strong>
              <small class="st-menu-sub">Sign out of this device</small>
            </span>
          </a>
        </div>
      </div>
    </div>
  </header>

  <nav class="st-nav">
    <button class="st-tab-btn active" data-tab="rollout" onclick="DBM.switchTab('rollout')">
      <i class="bi bi-filetype-sql"></i> <span>Rollout</span>
    </button>
    <button class="st-tab-btn" data-tab="parallel" onclick="DBM.switchTab('parallel')">
      <i class="bi bi-arrow-left-right"></i> <span>Parallel Sync</span>
    </button>
  </nav>

  <main class="st-main">
    <!-- ==================== 1. ROLLOUT & UPDATE ==================== -->
    <section class="st-pane has-sticky active" id="pane-rollout">
      <div class="st-scroll-inner">
        <div class="st-container">
          <div class="ks-info-box">
            <div class="ks-info-head">
              <span><i class="bi bi-cloud-check"></i> GitHub Rollout Baseline</span>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <span class="chip running" id="rolloutStructBadge">init_main_structure.sql: ...</span>
                <span class="chip running" id="rolloutSeedBadge">init_main_data.sql: ...</span>
                <span class="chip warning" id="rolloutRewriteBadge" style="display:none;"></span>
              </div>
            </div>
            <div style="font-size:0.78rem;color:var(--text);">
              Generate, download, or write your leading dev DB to <code>rollout/init_main_structure.sql</code> (full structure) and <code>rollout/init_main_data.sql</code> (idempotent seed data &amp; selected MD documentations) for Docker builds and the GitHub Updater.
            </div>
          </div>

          <div class="st-card">
            <div class="st-section-title">1. Source &amp; Seed Table Selection</div>
            <div class="f-group">
              <div class="f-label-row"><label class="f-label" for="pubSourceDb">Source Database (Leading Dev DB)</label></div>
              <select id="pubSourceDb" class="f-select" onchange="DBM.onSourceDbChange()">
                <?php foreach ($databases as $db): ?>
                  <option value="<?= htmlspecialchars($db, ENT_QUOTES, 'UTF-8') ?>" <?= $db === $currentDb ? 'selected' : '' ?>>
                    <?= htmlspecialchars($db, ENT_QUOTES, 'UTF-8') ?><?= $db === $currentDb ? ' (current)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="f-group">
              <div class="f-label-row">
                <label class="f-label">Include Idempotent Seed Tables (→ rollout/init_main_data.sql)</label>
                <button type="button" class="f-attach-btn" onclick="DBM.openSeedTablesModal()" title="Configure &amp; add seed data table sources">
                  <i class="bi bi-plus-lg"></i> Add Tables
                </button>
              </div>
              <div class="seed-checks" id="pkgSeedChecks">
                <span style="font-family:var(--mono);font-size:0.72rem;color:var(--text-dim);">Loading saved seed sources...</span>
              </div>
            </div>

            <div class="f-group">
              <div class="f-label-row">
                <label class="f-label">Seed Documentation Articles (→ rollout/init_main_data.sql)</label>
                <button type="button" class="f-attach-btn" onclick="DBM.openDocPickerModal()" title="Select specific documentation articles to include in seed data">
                  <i class="bi bi-journal-text"></i> Pick Docs
                </button>
              </div>
              <div class="seed-checks" id="pkgDocChecks">
                <span style="font-family:var(--mono);font-size:0.72rem;color:var(--text-dim);">No documentation articles selected — click "Pick Docs" to select.</span>
              </div>
            </div>

            <details class="st-subcard" style="margin-top:0;">
              <summary><span class="sum-left">Advanced: Custom Extra Seed SQL &amp; Diff Options</span></summary>
              <div style="margin-top:10px;display:flex;flex-direction:column;gap:10px;">
                <label style="font-family:var(--mono);font-size:0.72rem;display:flex;align-items:center;gap:8px;cursor:pointer;">
                  <input type="checkbox" id="pubIncludeModify" style="accent-color:var(--teal);width:15px;height:15px;">
                  Show MODIFY COLUMN differences in diff preview
                </label>
                <div class="f-group" style="margin-bottom:0;">
                  <div class="f-label-row">
                    <label class="f-label" for="pubCustomSeedSql">Custom Extra Seed SQL (appended to init_main_data.sql)</label>
                    <button type="button" class="f-attach-btn" onclick="DBM.attachSqlFile('pubCustomSeedSql')"><i class="bi bi-paperclip"></i> Attach .sql</button>
                  </div>
                  <textarea id="pubCustomSeedSql" class="f-textarea" style="min-height:80px;" placeholder="-- Optional INSERT ... ON DUPLICATE KEY UPDATE or data migration SQL"></textarea>
                </div>
              </div>
            </details>
          </div>

          <!-- Preview & Publish Card -->
          <div id="rolloutPreviewCard" class="st-card" style="display:none;">
            <div class="st-section-title">
              <span>2. Preview, Download &amp; Write to <code>rollout/</code></span>
              <span id="rolloutPreviewStats" class="chip running"></span>
            </div>

            <details class="st-subcard" open>
              <summary><span class="sum-left">Schema Diff vs Existing <code>rollout/init_main_structure.sql</code></span><span class="chip running" id="rolloutDiffCountChip">0</span></summary>
              <div id="rolloutDiffPreviewList" style="margin-top:8px;display:flex;flex-direction:column;gap:6px;"></div>
            </details>

            <details class="st-subcard" style="margin-top:12px;">
              <summary><span class="sum-left">Structure SQL: <code>init_main_structure.sql</code></span><span class="chip" id="pubStructSizeChip">0 KB</span></summary>
              <div style="margin-top:10px;">
                <div style="display:flex;gap:8px;justify-content:flex-end;margin-bottom:8px;flex-wrap:wrap;">
                  <button type="button" class="btn-sec" onclick="DBM.downloadStructureSql()"><i class="bi bi-download"></i> Download init_main_structure.sql</button>
                  <button type="button" id="btnWriteStructOnly" class="btn-sec violet" onclick="DBM.writeRolloutFiles(true, false)"><i class="bi bi-cloud-upload"></i> Write rollout/init_main_structure.sql</button>
                </div>
                <textarea id="pubStructureSqlText" class="f-textarea" style="min-height:220px;"></textarea>
              </div>
            </details>

            <details class="st-subcard" open style="margin-top:12px;">
              <summary><span class="sum-left">Seed Data SQL: <code>init_main_data.sql</code></span><span class="chip" id="pubSeedSizeChip">0 KB</span></summary>
              <div style="margin-top:10px;">
                <div style="display:flex;gap:8px;justify-content:flex-end;margin-bottom:8px;flex-wrap:wrap;">
                  <button type="button" class="btn-sec" onclick="DBM.downloadSeedSql()"><i class="bi bi-download"></i> Download init_main_data.sql</button>
                  <button type="button" id="btnWriteSeedOnly" class="btn-sec violet" onclick="DBM.writeRolloutFiles(false, true)"><i class="bi bi-cloud-upload"></i> Write rollout/init_main_data.sql</button>
                </div>
                <textarea id="pubSeedSqlText" class="f-textarea" style="min-height:200px;"></textarea>
              </div>
            </details>

            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;">
              <button id="btnWriteRollout" class="btn-launch violet" onclick="DBM.writeRolloutFiles(true, true)">
                <i class="bi bi-cloud-upload"></i> Write Both to rollout/
              </button>
            </div>
            <div id="rolloutWrittenNotice" style="display:none;margin-top:10px;padding:10px;border-radius:var(--radius);border:1px solid var(--green);background:var(--green-dim);font-family:var(--mono);font-size:0.74rem;color:var(--green);"></div>
          </div>

        </div>
      </div>
      <div class="st-sticky-cta">
        <div class="st-sticky-cta-inner">
          <button id="btnPreviewRollout" class="btn-launch" onclick="DBM.previewRollout()">
            <i class="bi bi-eye"></i> <span>Generate &amp; Preview Rollout</span>
          </button>
        </div>
      </div>
    </section>

    <!-- ==================== 2. PARALLEL SYNC ==================== -->
    <section class="st-pane has-sticky" id="pane-parallel">
      <div class="st-scroll-inner">
        <div class="st-container">
          <div class="st-card">
            <div class="st-section-title">
              <span>Compare Parallel Databases</span>
              <button type="button" class="btn-sec" onclick="DBM.resetParallel()">Reset</button>
            </div>
            <div class="f-grid-2">
              <div class="f-group" style="margin-bottom:0;">
                <div class="f-label-row"><label class="f-label" for="sourceDb">Source (Leading)</label></div>
                <select id="sourceDb" class="f-select">
                  <option value="">-- Select Source --</option>
                  <?php foreach ($databases as $db): ?>
                    <option value="<?= htmlspecialchars($db, ENT_QUOTES, 'UTF-8') ?>" <?= $db === $currentDb ? 'selected' : '' ?>>
                      <?= htmlspecialchars($db, ENT_QUOTES, 'UTF-8') ?><?= $db === $currentDb ? ' (current)' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="f-group" style="margin-bottom:0;">
                <div class="f-label-row"><label class="f-label" for="targetDb">Target (To Update)</label></div>
                <select id="targetDb" class="f-select">
                  <option value="">-- Select Target --</option>
                  <?php foreach ($databases as $db): ?>
                    <option value="<?= htmlspecialchars($db, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($db, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>

          <div id="parallelResults" class="st-card" style="display:none;">
            <div class="st-section-title">
              <span>Comparison Results</span>
              <span id="analysisStats" class="chip running"></span>
            </div>
            <div id="analysisContent"></div>
            <div style="margin-top:12px;">
              <button id="btnGenerateSql" class="btn-launch violet" onclick="DBM.generateMigrationSql()">
                <i class="bi bi-code-square"></i> Generate Migration SQL
              </button>
            </div>
          </div>

          <div id="migrationPlan" class="st-card" style="display:none;">
            <div class="st-section-title">
              <span>Migration Plan</span>
              <span id="planStats" class="chip running"></span>
            </div>
            <div id="migrationSteps" style="display:flex;flex-direction:column;gap:8px;"></div>

            <div style="margin-top:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <label style="font-family:var(--mono);font-size:0.75rem;display:flex;align-items:center;gap:6px;cursor:pointer;padding:7px 10px;border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);">
                <input type="checkbox" id="dryRun" checked style="accent-color:var(--teal);width:15px;height:15px;">
                Dry run (preview only, don't execute)
              </label>
              <button id="btnExecute" class="btn-launch amber" onclick="DBM.executeMigration()">
                <i class="bi bi-lightning-charge-fill"></i> Execute Migration
              </button>
              <button id="btnDownloadSql" class="btn-sec" onclick="DBM.downloadParallelSql()">
                <i class="bi bi-download"></i> Download SQL
              </button>
            </div>
          </div>

          <div id="executionResults" class="st-card" style="display:none;">
            <div class="st-section-title">Execution Results</div>
            <div id="executionContent"></div>
          </div>
        </div>
      </div>
      <div class="st-sticky-cta">
        <div class="st-sticky-cta-inner">
          <button id="btnAnalyze" class="btn-launch" onclick="DBM.analyzeParallelSync()">
            <i class="bi bi-search"></i> <span>Analyze Differences</span>
          </button>
        </div>
      </div>
    </section>
  </main>
</div>

<!-- Table Sources Modal -->
<div class="st-modal-overlay" id="seedTablesModal" onclick="if(event.target===this) DBM.closeSeedTablesModal()">
  <div class="st-modal" style="max-width:700px;">
    <div class="st-modal-header">
      <div class="st-modal-title">
        <i class="bi bi-table"></i> <span>Seed Data Table Sources</span>
        <span class="chip running" id="seedModalDbBadge" style="margin-left:4px;"></span>
      </div>
      <button type="button" class="st-modal-close" onclick="DBM.closeSeedTablesModal()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div style="padding:10px 16px;border-bottom:1px solid var(--border);background:var(--card);display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
      <input type="text" id="seedModalSearch" class="f-input" style="flex:1;min-width:160px;" placeholder="Filter tables..." oninput="DBM.renderSeedModalList()">
      <button type="button" class="btn-sec" onclick="DBM.toggleAllVisibleSeedModal(true)">Select Visible</button>
      <button type="button" class="btn-sec" onclick="DBM.toggleAllVisibleSeedModal(false)">Clear</button>
      <button type="button" class="btn-sec" onclick="DBM.refreshSeedModalTables()" title="Reload tables from Source DB"><i class="bi bi-arrow-clockwise"></i></button>
    </div>
    <div class="st-modal-body" style="display:flex;flex-direction:column;gap:8px;">
      <div style="font-family:var(--mono);font-size:0.68rem;color:var(--text-dim);">
        Check any tables to include their rows in <code>rollout/init_main_data.sql</code>. Checked tables are added to your saved presets in <code>rollout/seed_tables.json</code>.
      </div>
      <div id="seedModalList" style="display:flex;flex-direction:column;gap:6px;">
        <div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);">Loading tables...</div>
      </div>
    </div>
    <div class="st-modal-footer">
      <button type="button" class="btn-sec" onclick="DBM.closeSeedTablesModal()">Cancel</button>
      <button type="button" id="btnSaveSeedModal" class="btn-launch" style="flex:none;min-width:170px;padding:9px 16px;" onclick="DBM.saveAndApplySeedModal()">
        <i class="bi bi-check2-circle"></i> Save &amp; Apply
      </button>
    </div>
  </div>
</div>

<!-- Documentation Articles Picker Modal -->
<div class="st-modal-overlay" id="docPickerModal" onclick="if(event.target===this) DBM.closeDocPickerModal()">
  <div class="st-modal" style="max-width:760px;">
    <div class="st-modal-header">
      <div class="st-modal-title">
        <i class="bi bi-journal-text"></i> <span>Seed Documentation Articles</span>
        <span class="chip running" id="docModalDbBadge" style="margin-left:4px;"></span>
      </div>
      <button type="button" class="st-modal-close" onclick="DBM.closeDocPickerModal()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div style="padding:10px 16px;border-bottom:1px solid var(--border);background:var(--card);display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
      <input type="text" id="docPickerSearch" class="f-input" style="flex:1;min-width:180px;" placeholder="Search docs by ID, title or content..." oninput="DBM.debounceDocSearch()">
      <span id="docSearchSpinner" style="display:none;font-size:0.8rem;color:var(--teal);"><i class="spinner-inline"></i></span>
      <button type="button" class="btn-sec" onclick="DBM.docPickerToggleAll(true)">Select All</button>
      <button type="button" class="btn-sec" onclick="DBM.docPickerToggleAll(false)">Clear</button>
      <button type="button" class="btn-sec" onclick="DBM.refreshDocPickerTree()" title="Reload documentation tree"><i class="bi bi-arrow-clockwise"></i></button>
    </div>
    <div class="st-modal-body" style="display:flex;flex-direction:column;gap:8px;">
      <div style="font-family:var(--mono);font-size:0.68rem;color:var(--text-dim);">
        Select specific documentation articles to include in <code>rollout/init_main_data.sql</code>. All selected articles and their category references are exported with safe escaping.
      </div>
      <div class="doc-picker-tree-wrap" id="docPickerTreeWrap">
        <div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);padding:14px;text-align:center;">Loading tree…</div>
      </div>
    </div>
    <div class="st-modal-footer">
      <span style="flex:1;font-family:var(--mono);font-size:0.74rem;color:var(--text-dim);" id="docPickerCount">0 selected</span>
      <button type="button" class="btn-sec" onclick="DBM.closeDocPickerModal()">Cancel</button>
      <button type="button" id="btnSaveDocPicker" class="btn-launch" style="flex:none;min-width:170px;padding:9px 16px;" onclick="DBM.saveAndApplyDocPicker()">
        <i class="bi bi-check2-circle"></i> Save &amp; Apply
      </button>
    </div>
  </div>
</div>

<div class="toast-box" id="toastBox"></div>

<script>
const DBM = {
  activeTab: 'rollout',
  seedConfig: { sources: [], checked: [], doc_ids: [], doc_titles: {} },
  seedModalTables: [],
  seedModalChecked: new Set(),

  docTreeRaw: [],
  docTreeChecked: new Set(),
  docSearchTimer: null,

  currentComparison: null,
  currentStatements: null,

  toast(msg, type = 'info') {
    const box = document.getElementById('toastBox');
    if (!box) return;
    const t = document.createElement('div');
    t.className = 'toast' + (type === 'error' ? ' error' : (type === 'warn' ? ' warn' : ''));
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(() => {
      t.style.opacity = '0';
      t.style.transition = 'opacity 0.3s ease';
      setTimeout(() => t.remove(), 300);
    }, 3000);
  },

  esc(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
  },

  downloadBlob(text, filename) {
    const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  },

  toggleTheme() {
    const cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', cur);
    try { localStorage.setItem('spw_theme', cur); } catch(e) {}
    const btn = document.getElementById('btnTheme');
    if (btn) btn.textContent = cur === 'light' ? '☀️' : '🌙';
  },

  toggleMenu(e) {
    if (e) e.stopPropagation();
    const dd = document.getElementById('stMenuDropdown');
    const btn = document.getElementById('btnStudioMenu');
    if (!dd) return;
    const next = !dd.classList.contains('open');
    dd.classList.toggle('open', next);
    if (btn) btn.setAttribute('aria-expanded', next ? 'true' : 'false');
  },

  closeMenu() {
    const dd = document.getElementById('stMenuDropdown');
    const btn = document.getElementById('btnStudioMenu');
    if (!dd) return;
    dd.classList.remove('open');
    if (btn) btn.setAttribute('aria-expanded', 'false');
  },

  switchTab(tab) {
    this.activeTab = tab;
    document.querySelectorAll('.st-tab-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-tab') === tab));
    document.querySelectorAll('.st-pane').forEach(p => p.classList.toggle('active', p.id === `pane-${tab}`));
    if (tab === 'rollout') {
      this.loadRolloutInfo();
    }
  },

  onSourceDbChange() {
    this.refreshSeedModalTables();
  },

  attachSqlFile(fieldId) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = '.sql,.txt,text/*';
    inp.onchange = () => {
      const file = inp.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (e) => {
        const el = document.getElementById(fieldId);
        if (el) {
          el.value = String(e.target.result || '');
          this.toast(`Loaded ${file.name}`, 'info');
        }
      };
      reader.readAsText(file);
    };
    inp.click();
  },

  async apiPost(action, body) {
    const res = await fetch(`db_migration_api.php?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {})
    });
    const text = await res.text();
    try {
      return JSON.parse(text);
    } catch (e) {
      throw new Error(`HTTP ${res.status}: ${text.slice(0, 200)}`);
    }
  },

  // ── 1. ROLLOUT & SEED CONFIG ───────────────────────────────────────────
  async loadRolloutInfo() {
    try {
      const r = await fetch('db_migration_api.php?action=get_rollout_info');
      const data = await r.json();
      if (data.status !== 'ok') return;

      const sb = document.getElementById('rolloutStructBadge');
      const db = document.getElementById('rolloutSeedBadge');
      if (sb) {
        if (data.structure?.exists) {
          sb.textContent = `init_main_structure.sql: ${Math.max(1, Math.round(data.structure.size / 1024))} KB`;
          sb.className = 'chip done';
        } else {
          sb.textContent = 'init_main_structure.sql: missing';
          sb.className = 'chip pending';
        }
      }
      if (db) {
        if (data.seed_data?.exists) {
          db.textContent = `init_main_data.sql: ${Math.max(1, Math.round(data.seed_data.size / 1024))} KB`;
          db.className = 'chip done';
        } else {
          db.textContent = 'init_main_data.sql: missing';
          db.className = 'chip pending';
        }
      }
      const rb = document.getElementById('rolloutRewriteBadge');
      if (rb) {
        const rws = Array.isArray(data.path_rewrites) ? data.path_rewrites : [];
        if (rws.length > 0) {
          rb.style.display = 'inline-block';
          rb.textContent = `Path Rewrite: ${rws[0].from} → ${rws[0].to}` + (rws.length > 1 ? ` (+${rws.length - 1})` : '');
          rb.title = rws.map(r => `${r.from} → ${r.to}`).join('\n');
        } else {
          rb.style.display = 'none';
        }
      }
    } catch(e) {}
  },

  async loadSeedTableConfig() {
    try {
      const r = await fetch('db_migration_api.php?action=get_seed_table_config');
      const data = await r.json();
      if (data.status === 'ok' && data.config) {
        this.seedConfig = {
          sources: Array.isArray(data.config.sources) ? data.config.sources : [],
          checked: Array.isArray(data.config.checked) ? data.config.checked : [],
          doc_ids: Array.isArray(data.config.doc_ids) ? data.config.doc_ids.map(Number) : [],
          doc_titles: (typeof data.config.doc_titles === 'object' && data.config.doc_titles !== null) ? data.config.doc_titles : {}
        };
        this.renderSeedChips();
        this.renderDocChips();
      }
    } catch (e) {}
  },

  renderSeedChips() {
    const wrap = document.getElementById('pkgSeedChecks');
    if (!wrap) return;
    const sources = this.seedConfig.sources || [];
    const checkedSet = new Set(this.seedConfig.checked || []);
    if (!sources.length) {
      wrap.innerHTML = '<span style="font-family:var(--mono);font-size:0.72rem;color:var(--text-dim);">No seed tables configured — click "+ Add Tables" to select tables.</span>';
      return;
    }
    wrap.innerHTML = sources.map(tbl => {
      const chk = checkedSet.has(tbl) ? 'checked' : '';
      return `
        <label class="seed-chip">
          <input type="checkbox" class="pkg-seed-cb" value="${this.esc(tbl)}" ${chk} onchange="DBM.onSeedChipToggle()">
          <span>${this.esc(tbl)}</span>
          <button type="button" class="seed-chip-del" title="Remove from saved presets" onclick="event.preventDefault(); event.stopPropagation(); DBM.removeSeedSource('${this.esc(tbl)}')">&times;</button>
        </label>
      `;
    }).join('');
  },

  renderDocChips() {
    const wrap = document.getElementById('pkgDocChecks');
    if (!wrap) return;
    const docIds = this.seedConfig.doc_ids || [];
    if (!docIds.length) {
      wrap.innerHTML = '<span style="font-family:var(--mono);font-size:0.72rem;color:var(--text-dim);">No documentation articles selected — click "Pick Docs" to select.</span>';
      return;
    }
    wrap.innerHTML = docIds.map(id => {
      const title = this.seedConfig.doc_titles?.[id] || `Doc #${id}`;
      return `
        <label class="seed-chip">
          <i class="bi bi-file-earmark-text" style="color:var(--teal);"></i>
          <span title="#${id}: ${this.esc(title)}"><strong>#${id}</strong> ${this.esc(title)}</span>
          <button type="button" class="seed-chip-del" title="Remove document from seed data" onclick="event.preventDefault(); event.stopPropagation(); DBM.removeSeedDoc(${id})">&times;</button>
        </label>
      `;
    }).join('');
  },

  async persistSeedConfig(showToast = false) {
    try {
      const data = await this.apiPost('save_seed_table_config', {
        sources: this.seedConfig.sources,
        checked: this.seedConfig.checked,
        doc_ids: this.seedConfig.doc_ids
      });
      if (data.status === 'ok' && data.config) {
        this.seedConfig.sources = data.config.sources || [];
        this.seedConfig.checked = data.config.checked || [];
        this.seedConfig.doc_ids = data.config.doc_ids || [];
        if (data.config.doc_titles) {
          this.seedConfig.doc_titles = data.config.doc_titles;
        }
        if (showToast) this.toast('Seed configuration saved', 'info');
      } else if (data.message) {
        this.toast('Save failed: ' + data.message, 'error');
      }
    } catch (e) {
      this.toast('Failed saving seed config', 'error');
    }
  },

  onSeedChipToggle() {
    this.seedConfig.checked = Array.from(document.querySelectorAll('.pkg-seed-cb:checked')).map(el => el.value);
    this.persistSeedConfig(false);
  },

  async removeSeedSource(tbl) {
    this.seedConfig.sources = (this.seedConfig.sources || []).filter(t => t !== tbl);
    this.seedConfig.checked = (this.seedConfig.checked || []).filter(t => t !== tbl);
    this.renderSeedChips();
    await this.persistSeedConfig(true);
  },

  async removeSeedDoc(id) {
    this.seedConfig.doc_ids = (this.seedConfig.doc_ids || []).filter(i => Number(i) !== Number(id));
    this.renderDocChips();
    await this.persistSeedConfig(true);
  },

  // ── TABLE SOURCES MODAL ──
  async openSeedTablesModal() {
    const db = document.getElementById('pubSourceDb').value;
    document.getElementById('seedModalDbBadge').textContent = db || 'DB';
    document.getElementById('seedModalSearch').value = '';
    this.seedModalChecked = new Set(Array.from(document.querySelectorAll('.pkg-seed-cb:checked')).map(el => el.value));
    document.getElementById('seedTablesModal').classList.add('open');
    await this.refreshSeedModalTables();
  },

  closeSeedTablesModal() {
    document.getElementById('seedTablesModal').classList.remove('open');
  },

  async refreshSeedModalTables() {
    const db = document.getElementById('pubSourceDb').value;
    const listEl = document.getElementById('seedModalList');
    listEl.innerHTML = '<div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);">Loading tables from ' + this.esc(db) + '...</div>';
    try {
      const data = await this.apiPost('list_db_tables', { db_name: db });
      if (data.status !== 'ok') throw new Error(data.message || 'Failed to load tables');
      this.seedModalTables = data.tables || [];
      this.renderSeedModalList();
    } catch (e) {
      listEl.innerHTML = `<div style="color:var(--red);font-family:var(--mono);font-size:0.75rem;">${this.esc(e.message)}</div>`;
    }
  },

  renderSeedModalList() {
    const listEl = document.getElementById('seedModalList');
    const q = (document.getElementById('seedModalSearch')?.value || '').trim().toLowerCase();
    const savedSet = new Set(this.seedConfig.sources || []);
    const filtered = (this.seedModalTables || []).filter(t => !q || t.name.toLowerCase().includes(q));

    filtered.sort((a, b) => {
      const ac = this.seedModalChecked.has(a.name) ? 0 : (savedSet.has(a.name) ? 1 : 2);
      const bc = this.seedModalChecked.has(b.name) ? 0 : (savedSet.has(b.name) ? 1 : 2);
      if (ac !== bc) return ac - bc;
      return a.name.localeCompare(b.name);
    });

    if (!filtered.length) {
      listEl.innerHTML = '<div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);padding:12px;text-align:center;">No matching tables.</div>';
      return;
    }

    listEl.innerHTML = filtered.map(t => {
      const isChecked = this.seedModalChecked.has(t.name);
      const isSaved = savedSet.has(t.name);
      const kb = Math.max(1, Math.round((Number(t.data_length) || 0) / 1024));
      return `
        <label class="seed-modal-row">
          <span style="display:flex;align-items:center;gap:9px;min-width:0;">
            <input type="checkbox" value="${this.esc(t.name)}" ${isChecked ? 'checked' : ''} style="accent-color:var(--teal);width:15px;height:15px;" onchange="DBM.toggleSeedModalItem('${this.esc(t.name)}', this.checked)">
            <strong style="font-family:var(--mono);font-size:0.78rem;color:var(--text-bright);">${this.esc(t.name)}</strong>
            ${isSaved ? '<span class="chip done">Preset</span>' : ''}
          </span>
          <span style="font-family:var(--mono);font-size:0.66rem;color:var(--text-dim);white-space:nowrap;">
            ~${Number(t.row_count || 0)} rows · ${kb} KB
          </span>
        </label>
      `;
    }).join('');
  },

  toggleSeedModalItem(name, checked) {
    if (checked) this.seedModalChecked.add(name);
    else this.seedModalChecked.delete(name);
  },

  toggleAllVisibleSeedModal(state) {
    const q = (document.getElementById('seedModalSearch')?.value || '').trim().toLowerCase();
    (this.seedModalTables || []).forEach(t => {
      if (!q || t.name.toLowerCase().includes(q)) {
        if (state) this.seedModalChecked.add(t.name);
        else this.seedModalChecked.delete(t.name);
      }
    });
    this.renderSeedModalList();
  },

  async saveAndApplySeedModal() {
    const btn = document.getElementById('btnSaveSeedModal');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Saving...';
    btn.disabled = true;

    try {
      const mergedSources = Array.from(this.seedConfig.sources || []);
      const checkedArr = Array.from(this.seedModalChecked);
      checkedArr.forEach(t => {
        if (!mergedSources.includes(t)) mergedSources.push(t);
      });
      this.seedConfig.sources = mergedSources;
      this.seedConfig.checked = checkedArr;
      await this.persistSeedConfig(false);
      this.renderSeedChips();
      this.closeSeedTablesModal();
      this.toast(`Saved & applied (${checkedArr.length} active seed table(s))`, 'info');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  // ── DOCUMENTATION PICKER MODAL ──
  async openDocPickerModal() {
    const db = document.getElementById('pubSourceDb').value;
    document.getElementById('docModalDbBadge').textContent = db || 'DB';
    document.getElementById('docPickerSearch').value = '';
    document.getElementById('docPickerModal').classList.add('open');

    this.docTreeChecked = new Set((this.seedConfig.doc_ids || []).map(id => 'd_' + id));
    await this.refreshDocPickerTree();
  },

  closeDocPickerModal() {
    document.getElementById('docPickerModal').classList.remove('open');
    document.getElementById('docPickerSearch').value = '';
  },

  async refreshDocPickerTree() {
    const db = document.getElementById('pubSourceDb').value;
    const wrap = document.getElementById('docPickerTreeWrap');
    wrap.innerHTML = '<div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);padding:14px;text-align:center;"><span class="spinner-inline"></span> Loading documentation tree from ' + this.esc(db) + '...</div>';

    try {
      const res = await this.apiPost('get_doc_tree', { db_name: db });
      if (res.status !== 'ok') throw new Error(res.message || 'Failed to load docs');

      this.docTreeRaw = [];
      this.docTreeRaw.push({ id: 'c_0', parent: '#', text: 'Uncategorized', type: 'folder' });

      (res.categories || []).forEach(c => {
        this.docTreeRaw.push({ id: 'c_' + c.id, parent: '#', text: c.name, type: 'folder' });
      });

      (res.docs || []).forEach(d => {
        const catId = d.category_id ? 'c_' + d.category_id : 'c_0';
        this.docTreeRaw.push({ id: 'd_' + d.id, parent: catId, text: d.name, type: 'node', doc_id: Number(d.id) });
        if (!this.seedConfig.doc_titles) this.seedConfig.doc_titles = {};
        this.seedConfig.doc_titles[Number(d.id)] = d.name;
      });

      // Sync checked state with parent folders
      (this.seedConfig.doc_ids || []).forEach(id => {
        this.docPickerSyncAncestors('d_' + id);
      });

      this.renderDocTree(null);
    } catch (e) {
      wrap.innerHTML = `<div style="color:var(--red);font-family:var(--mono);font-size:0.75rem;padding:12px;">${this.esc(e.message)}</div>`;
    }
  },

  renderDocTree(hits = null) {
    const wrap = document.getElementById('docPickerTreeWrap');
    const childMap = {};
    this.docTreeRaw.forEach(n => {
      if (!childMap[n.parent]) childMap[n.parent] = [];
      childMap[n.parent].push(n);
    });
    wrap.innerHTML = this.buildDocLevel('#', childMap, 0, hits);
    this.updateDocPickerCount();
  },

  getDescendantDocs(folderId, childMap) {
    const docs = [];
    const children = childMap[folderId] || [];
    children.forEach(n => {
      if (n.type === 'node') docs.push(n.doc_id);
      if (n.type === 'folder') docs.push(...this.getDescendantDocs(n.id, childMap));
    });
    return docs;
  },

  buildDocLevel(parentId, childMap, depth, hits) {
    const children = childMap[parentId] || [];
    if (!children.length) return '';
    const indent = depth * 14;
    let html = '';

    children.forEach(node => {
      const isFolder = node.type === 'folder';
      const jsId = node.id;
      const checked = this.docTreeChecked.has(jsId);
      const hasKids = !!(childMap[jsId] && childMap[jsId].length);
      const icon = isFolder
        ? '<i class="bi bi-folder-fill" style="color:var(--amber);"></i>'
        : '<i class="bi bi-file-earmark-text" style="color:var(--teal);"></i>';

      let isVisible = true;
      let labelHtml = isFolder
        ? this.esc(node.text)
        : `<span style="color:var(--teal);font-weight:700;margin-right:5px;">#${node.doc_id}</span>${this.esc(node.text)}`;
      let excerptHtml = '';

      if (hits !== null) {
        if (isFolder) {
          const descendantDocs = this.getDescendantDocs(jsId, childMap);
          isVisible = descendantDocs.some(dId => hits[dId]);
        } else {
          if (hits[node.doc_id]) {
            isVisible = true;
            labelHtml = `<span style="color:var(--teal);font-weight:700;margin-right:5px;">#${node.doc_id}</span>${hits[node.doc_id].name_hl}`;
            if (hits[node.doc_id].excerpt) {
              excerptHtml = `<div style="font-size:0.7rem; color:var(--text-dim); margin-top:2px; margin-bottom:6px; margin-left:26px; padding-left:8px; border-left:2px solid var(--teal);">${hits[node.doc_id].excerpt}</div>`;
            }
          } else {
            isVisible = false;
          }
        }
      }

      if (!isVisible) return;

      const isOpenClass = (isFolder && hasKids && hits !== null) ? 'open' : '';
      const toggleBtn = (isFolder && hasKids)
        ? `<span class="doc-node-toggle ${isOpenClass}" onclick="DBM.docPickerToggleFolder('${jsId}', this)"><i class="bi bi-chevron-right"></i></span>`
        : `<span style="width:16px;display:inline-block;flex-shrink:0;"></span>`;

      html += `
        <div style="display:flex; flex-direction:column;">
          <div class="doc-tree-node ${isFolder ? 'is-folder' : 'is-node'}"
               style="padding-left:${8 + indent}px;"
               data-jid="${jsId}">
            ${toggleBtn}
            <input type="checkbox" ${checked ? 'checked' : ''} onchange="DBM.docPickerCheck('${jsId}', this.checked)">
            <span style="font-size:0.85rem;display:flex;align-items:center;">${icon}</span>
            <span class="doc-node-label">${labelHtml}</span>
          </div>
          ${excerptHtml ? `<div style="padding-left:${8 + indent + 24}px;">${excerptHtml}</div>` : ''}
        </div>`;

      if (hasKids) {
        html += `<div class="doc-tree-children ${isOpenClass}" id="doc-kids-${jsId}">`;
        html += this.buildDocLevel(jsId, childMap, depth + 1, hits);
        html += `</div>`;
      }
    });

    return html;
  },

  docPickerToggleFolder(jsId, btn) {
    const kids = document.getElementById('doc-kids-' + jsId);
    if (!kids) return;
    kids.classList.toggle('open');
    btn.classList.toggle('open');
  },

  docPickerCheck(jsId, checked) {
    const ids = this.docPickerDescendants(jsId);
    ids.forEach(id => {
      if (checked) this.docTreeChecked.add(id);
      else this.docTreeChecked.delete(id);
    });
    ids.forEach(id => {
      const el = document.querySelector(`.doc-tree-node[data-jid="${id}"] input[type=checkbox]`);
      if (el) { el.checked = checked; el.indeterminate = false; }
    });
    this.docPickerSyncAncestors(jsId);
    this.updateDocPickerCount();
  },

  docPickerDescendants(jsId) {
    const result = [jsId];
    const queue = [jsId];
    while (queue.length) {
      const cur = queue.shift();
      this.docTreeRaw.filter(n => n.parent === cur).forEach(n => {
        result.push(n.id);
        queue.push(n.id);
      });
    }
    return result;
  },

  docPickerSyncAncestors(jsId) {
    const node = this.docTreeRaw.find(n => n.id === jsId);
    if (!node || !node.parent || node.parent === '#') return;
    const parentJid = node.parent;
    const siblings = this.docTreeRaw.filter(n => n.parent === parentJid);
    const allChecked = siblings.every(s => this.docTreeChecked.has(s.id));
    const noneChecked = siblings.every(s => !this.docTreeChecked.has(s.id));
    const el = document.querySelector(`.doc-tree-node[data-jid="${parentJid}"] input[type=checkbox]`);
    if (el) {
      if (allChecked) {
        el.checked = true; el.indeterminate = false;
        this.docTreeChecked.add(parentJid);
      } else if (noneChecked) {
        el.checked = false; el.indeterminate = false;
        this.docTreeChecked.delete(parentJid);
      } else {
        el.checked = false; el.indeterminate = true;
        this.docTreeChecked.delete(parentJid);
      }
    }
    this.docPickerSyncAncestors(parentJid);
  },

  docPickerToggleAll(state) {
    if (state) {
      this.docTreeRaw.forEach(n => this.docTreeChecked.add(n.id));
    } else {
      this.docTreeChecked.clear();
    }
    const q = (document.getElementById('docPickerSearch')?.value || '').trim();
    if (q === '') { this.renderDocTree(null); } else { this.docSearch(); }
  },

  updateDocPickerCount() {
    const count = this.docTreeRaw.filter(n => n.type === 'node' && this.docTreeChecked.has(n.id)).length;
    const total = this.docTreeRaw.filter(n => n.type === 'node').length;
    const el = document.getElementById('docPickerCount');
    if (el) el.textContent = `${count} of ${total} documentation article(s) selected`;
  },

  debounceDocSearch() {
    clearTimeout(this.docSearchTimer);
    this.docSearchTimer = setTimeout(() => this.docSearch(), 280);
  },

  async docSearch() {
    const q = (document.getElementById('docPickerSearch')?.value || '').trim();
    if (q === '') {
      this.renderDocTree(null);
      return;
    }
    const db = document.getElementById('pubSourceDb').value;
    const spinner = document.getElementById('docSearchSpinner');
    if (spinner) spinner.style.display = 'inline-block';

    try {
      const res = await this.apiPost('search_docs', { db_name: db, q: q });
      if (spinner) spinner.style.display = 'none';
      if (res.status === 'ok') {
        const hitMap = {};
        (res.hits || []).forEach(h => hitMap[h.id] = h);
        this.renderDocTree(hitMap);
      }
    } catch (e) {
      if (spinner) spinner.style.display = 'none';
    }
  },

  async saveAndApplyDocPicker() {
    const btn = document.getElementById('btnSaveDocPicker');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Saving...';
    btn.disabled = true;

    try {
      const selectedDocIds = this.docTreeRaw
        .filter(n => n.type === 'node' && this.docTreeChecked.has(n.id))
        .map(n => Number(n.doc_id));

      this.seedConfig.doc_ids = selectedDocIds;
      await this.persistSeedConfig(false);
      this.renderDocChips();
      this.closeDocPickerModal();
      this.toast(`Saved & applied (${selectedDocIds.length} seed doc(s))`, 'info');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  buildPublishPayload(writeStructure, writeSeed) {
    const seedTables = Array.from(document.querySelectorAll('.pkg-seed-cb:checked')).map(el => el.value);
    const payload = {
      source_db: document.getElementById('pubSourceDb').value,
      seed_tables: seedTables,
      seed_doc_ids: this.seedConfig.doc_ids || [],
      custom_seed_sql: document.getElementById('pubCustomSeedSql').value,
      include_modify_column: document.getElementById('pubIncludeModify').checked,
      write_to_repo: !!(writeStructure && writeSeed),
      write_structure: !!writeStructure,
      write_seed: !!writeSeed
    };
    if (writeStructure) {
      payload.override_structure_sql = document.getElementById('pubStructureSqlText').value;
    }
    if (writeSeed) {
      payload.override_seed_sql = document.getElementById('pubSeedSqlText').value;
    }
    return payload;
  },

  async previewRollout() {
    const btn = document.getElementById('btnPreviewRollout');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Generating & Diffing...';
    btn.disabled = true;
    try {
      const data = await this.apiPost('publish_rollout', this.buildPublishPayload(false, false));
      if (data.status === 'ok') {
        const ro = data.rollout;
        const stmts = ro.diff_statements || [];
        const structSql = ro.structure_sql || '';
        const seedSql = ro.seed_update_sql || '';

        document.getElementById('rolloutPreviewCard').style.display = 'block';
        document.getElementById('rolloutPreviewStats').textContent = `${ro.diff_engine} · ${stmts.length} diff(s) · ${(ro.stats?.seed_docs || 0)} doc(s)`;
        document.getElementById('rolloutDiffCountChip').textContent = stmts.length;
        document.getElementById('pubStructureSqlText').value = structSql;
        document.getElementById('pubSeedSqlText').value = seedSql;
        document.getElementById('pubStructSizeChip').textContent = `${Math.max(1, Math.round(structSql.length / 1024))} KB`;
        document.getElementById('pubSeedSizeChip').textContent = `${Math.max(1, Math.round(seedSql.length / 1024))} KB`;
        document.getElementById('rolloutWrittenNotice').style.display = 'none';

        const diffList = document.getElementById('rolloutDiffPreviewList');
        if (!stmts.length) {
          diffList.innerHTML = '<div style="font-family:var(--mono);font-size:0.76rem;color:var(--green);">✓ Schema matches existing rollout/init_main_structure.sql.</div>';
        } else {
          diffList.innerHTML = stmts.map((s, idx) => `
            <div class="stage-row ${s.safe ? 'done' : 'warning'}">
              <div class="stage-top">
                <span class="stage-title">${idx + 1}. ${this.esc(s.type)} <span style="color:var(--text-dim);font-weight:400;">on ${this.esc(s.table || '-')}</span></span>
                <span class="chip ${s.safe ? 'done' : 'warning'}">${s.safe ? 'Safe' : 'Caution'}</span>
              </div>
              <pre class="st-sublog">${this.esc(s.sql)}</pre>
            </div>
          `).join('');
        }

        document.getElementById('rolloutPreviewCard').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        this.toast('Structure & seed rollout generated', 'info');
      } else {
        this.toast('Error: ' + (data.message || 'Failed'), 'error');
      }
    } catch(e) {
      this.toast('Error: ' + e.message, 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  async writeRolloutFiles(writeStructure, writeSeed) {
    const targets = [];
    if (writeStructure) targets.push('rollout/init_main_structure.sql');
    if (writeSeed) targets.push('rollout/init_main_data.sql');
    if (!targets.length) return;
    if (!confirm(`Write ${targets.join(' and ')}?`)) return;

    const btnId = (writeStructure && writeSeed) ? 'btnWriteRollout' : (writeStructure ? 'btnWriteStructOnly' : 'btnWriteSeedOnly');
    const btn = document.getElementById(btnId);
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Writing...';
    btn.disabled = true;
    try {
      const data = await this.apiPost('publish_rollout', this.buildPublishPayload(writeStructure, writeSeed));
      if (data.status === 'ok') {
        const notice = document.getElementById('rolloutWrittenNotice');
        notice.style.display = 'block';
        notice.innerHTML = '<strong>✓ Written to repository:</strong><br>' +
          (data.rollout.written_files || []).map(f => `<code>${this.esc(f)}</code>`).join('<br>');
        this.toast(`Written ${targets.join(' & ')}`, 'info');
        await this.loadRolloutInfo();
      } else {
        this.toast('Error: ' + (data.message || 'Failed'), 'error');
      }
    } catch(e) {
      this.toast('Error: ' + e.message, 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  downloadStructureSql() {
    const sql = document.getElementById('pubStructureSqlText').value;
    if (sql) this.downloadBlob(sql, 'init_main_structure.sql');
  },

  downloadSeedSql() {
    const sql = document.getElementById('pubSeedSqlText').value;
    if (sql) this.downloadBlob(sql, 'init_main_data.sql');
  },

  // ── 2. PARALLEL SYNC ───────────────────────────────────────────────────
  resetParallel() {
    this.currentComparison = null;
    this.currentStatements = null;
    document.getElementById('parallelResults').style.display = 'none';
    document.getElementById('migrationPlan').style.display = 'none';
    document.getElementById('executionResults').style.display = 'none';
  },

  async analyzeParallelSync() {
    const sourceDb = document.getElementById('sourceDb').value;
    const targetDb = document.getElementById('targetDb').value;
    if (!sourceDb || !targetDb) return this.toast('Select both source and target databases', 'warn');
    if (sourceDb === targetDb) return this.toast('Source and target must differ', 'warn');

    const btn = document.getElementById('btnAnalyze');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Analyzing...';
    btn.disabled = true;
    try {
      const data = await this.apiPost('compare_schemas', { source_db: sourceDb, target_db: targetDb });
      if (data.status === 'ok') {
        this.currentComparison = data;
        this.displayComparisonResults(data);
      } else {
        this.toast('Analysis failed: ' + (data.message || 'Error'), 'error');
      }
    } catch(e) {
      this.toast('Error: ' + e.message, 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  displayComparisonResults(data) {
    document.getElementById('parallelResults').style.display = 'block';
    document.getElementById('migrationPlan').style.display = 'none';
    document.getElementById('executionResults').style.display = 'none';

    const diffs = data.differences || {};
    const total = (diffs.missing_tables?.length||0) + (diffs.missing_views?.length||0) +
                  (diffs.altered_views?.length||0) + (diffs.missing_columns?.length||0) +
                  (diffs.column_changes?.length||0) + (diffs.missing_indexes?.length||0) +
                  (diffs.missing_constraints?.length||0);

    document.getElementById('analysisStats').textContent = `${total} change(s)`;
    const content = document.getElementById('analysisContent');

    if (total === 0) {
      content.innerHTML = '<div style="font-family:var(--mono);font-size:0.78rem;color:var(--green);">✓ Databases are completely in sync!</div>';
      document.getElementById('btnGenerateSql').style.display = 'none';
      return;
    }

    document.getElementById('btnGenerateSql').style.display = 'flex';
    const sec = (title, items, fmt) => items?.length
      ? `<details class="st-subcard" open><summary><span class="sum-left">${this.esc(title)}</span><span class="chip running">${items.length}</span></summary><div style="margin-top:6px;">${items.map(fmt).join('')}</div></details>`
      : '';

    content.innerHTML =
      sec('Missing Tables', diffs.missing_tables, t => `<div class="st-subitem"><span>${this.esc(t)}</span></div>`) +
      sec('Missing Views', diffs.missing_views, v => `<div class="st-subitem"><span>${this.esc(v)}</span></div>`) +
      sec('Altered Views', diffs.altered_views, v => `<div class="st-subitem"><span>${this.esc(v.view)}</span></div>`) +
      sec('Missing Columns', diffs.missing_columns, c => `<div class="st-subitem"><span>${this.esc(c.table)}.<strong>${this.esc(c.column.COLUMN_NAME)}</strong></span><span style="color:var(--text-dim);">${this.esc(c.column.COLUMN_TYPE)}</span></div>`) +
      sec('Modified Columns', diffs.column_changes, c => `<div class="st-subitem"><span>${this.esc(c.table)}.<strong>${this.esc(c.column)}</strong></span></div>`) +
      sec('Missing Indexes', diffs.missing_indexes, i => `<div class="st-subitem"><span>${this.esc(i.table)}: ${this.esc(i.index.Key_name)}</span></div>`) +
      sec('Missing Foreign Keys', diffs.missing_constraints, fk => `<div class="st-subitem"><span>${this.esc(fk.table)}: ${this.esc(fk.constraint.CONSTRAINT_NAME)}</span></div>`);
  },

  async generateMigrationSql() {
    if (!this.currentComparison) return;
    const btn = document.getElementById('btnGenerateSql');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Generating...';
    btn.disabled = true;
    try {
      const data = await this.apiPost('generate_migration', { comparison: this.currentComparison });
      if (data.status === 'ok') {
        this.currentStatements = data.statements || [];
        this.displayMigrationPlan();
        document.getElementById('migrationPlan').scrollIntoView({ behavior: 'smooth' });
      } else {
        this.toast('Failed: ' + (data.message || 'Error'), 'error');
      }
    } catch(e) {
      this.toast('Error: ' + e.message, 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  displayMigrationPlan() {
    document.getElementById('migrationPlan').style.display = 'block';
    document.getElementById('planStats').textContent = `${this.currentStatements.length} step(s)`;
    document.getElementById('migrationSteps').innerHTML = this.currentStatements.map((stmt, idx) => {
      const cls = stmt.safe ? 'done' : (stmt.warning ? 'warning' : 'failed');
      return `
        <div class="stage-row ${cls}">
          <div class="stage-top">
            <span class="stage-title">${idx + 1}. ${this.esc(stmt.type)} <span style="color:var(--text-dim);font-weight:400;">on ${this.esc(stmt.table || 'N/A')}</span></span>
            <span class="chip ${stmt.safe ? 'done' : 'warning'}">${stmt.safe ? 'Safe' : 'Caution'}</span>
          </div>
          ${stmt.warning ? `<div style="font-family:var(--mono);font-size:0.7rem;color:var(--amber);">⚠️ ${this.esc(stmt.warning)}</div>` : ''}
          <pre class="st-sublog">${this.esc(stmt.sql)}</pre>
        </div>
      `;
    }).join('');
  },

  async executeMigration() {
    if (!this.currentStatements?.length) return;
    const dryRun = document.getElementById('dryRun').checked;
    if (!dryRun && !confirm('This will modify the target database. Continue?')) return;

    const btn = document.getElementById('btnExecute');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-inline"></span> Executing...';
    btn.disabled = true;
    try {
      const data = await this.apiPost('execute_migration', {
        statements: this.currentStatements,
        dry_run: dryRun,
        target_db: this.currentComparison.target_db
      });
      if (data.status === 'ok') {
        this.displayExecutionResults(data, dryRun);
        this.toast(dryRun ? 'Dry run finished safely' : 'Migration executed', 'info');
      } else {
        this.toast('Execution failed: ' + (data.message || 'Error'), 'error');
      }
    } catch(e) {
      this.toast('Error: ' + e.message, 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled = false;
    }
  },

  displayExecutionResults(data, dryRun) {
    const card = document.getElementById('executionResults');
    card.style.display = 'block';
    const r = data.results || {};
    const ex = r.executed || [];
    const fa = r.failed || [];

    let html = `
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px;font-family:var(--mono);font-size:0.75rem;">
        <span class="chip ${r.success ? 'done' : 'failed'}">${r.success ? '✓ Success' : '✗ Failed'}</span>
        ${dryRun ? '<span class="chip running">Dry Run</span>' : ''}
        <span style="color:var(--text-dim);">${ex.length} executed, ${fa.length} failed</span>
      </div>`;

    if (fa.length > 0) {
      html += fa.map(f => `
        <div class="stage-row failed" style="margin-top:8px;">
          <div class="stage-top"><span class="stage-title">${this.esc(f.statement.type)}</span></div>
          <div style="font-family:var(--mono);font-size:0.72rem;color:var(--red);">${this.esc(f.error)}</div>
          <pre class="st-sublog">${this.esc(f.statement.sql)}</pre>
        </div>
      `).join('');
    }
    document.getElementById('executionContent').innerHTML = html;
    card.scrollIntoView({ behavior: 'smooth' });
  },

  downloadParallelSql() {
    if (!this.currentStatements?.length) return;
    const txt = this.currentStatements.map(s => `-- ${s.type} on ${s.table || '?'}\n${s.sql}\n`).join('\n');
    this.downloadBlob(txt, `migration_${this.currentComparison.source_db}_to_${this.currentComparison.target_db}.sql`);
  },

  init() {
    const t = localStorage.getItem('spw_theme');
    const btn = document.getElementById('btnTheme');
    if (btn) btn.textContent = t === 'light' ? '☀️' : '🌙';
    this.loadRolloutInfo();
    this.loadSeedTableConfig();
  }
};

document.addEventListener('click', (e) => {
  const wrap = document.getElementById('stMenuWrap');
  if (wrap && !wrap.contains(e.target)) DBM.closeMenu();
});
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    DBM.closeMenu();
    DBM.closeSeedTablesModal();
    DBM.closeDocPickerModal();
  }
});
document.addEventListener('DOMContentLoaded', () => DBM.init());
</script>
</body>
</html>