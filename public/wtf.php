<?php
// public/wtf.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Deterministic workflow orchestration control panel. UI shell cloned from
// wrish.php (same Forge design language) but restructured for orchestration
// rather than conversation: left flyout = Workflows & Runs, main area =
// unified CLI-like status monitor and live activity feed.
//
// This file and wtf_api.php know NOTHING about wrish, image generation, or
// any other SAGE module — see src/Wtf/HandlerRegistry.php for the extension
// point where tool-specific behavior is plugged in later.
//
// ── CHANGES IN THIS VERSION ─────────────────────────────────────────────────
// 1. THE UI NO LONGER TRIGGERS advance_run AUTOMATICALLY, EVER.
//    Previously a 2-second timer polled get_run/get_run_events AND called
//    advance_run in a loop whenever a run's status was 'running' — regardless
//    of whether the run was auto_advance or manual. That made the frontend a
//    second, uncontrolled driver of step execution, racing against the
//    scheduler heartbeat (which now exclusively drives auto_advance runs
//    forward — see App\Wtf\WorkflowExecutor::advanceAllAutoRuns() and
//    App\Core\TaskRunnerScheduler::advanceWtfRuns()).
//
//    Now:
//      - For an AUTO-ADVANCE run that's 'running', the UI polls get_run /
//        get_run_events on a timer PURELY TO REFRESH THE DISPLAY. It never
//        calls advance_run itself. The backend heartbeat is doing the actual
//        advancing; the UI is just watching.
//      - For a MANUAL (non-auto-advance) run, there is no polling loop at
//        all. The only way a step ever advances is the human clicking
//        "Proceed", which calls advance_run exactly once, exactly on click.
//
// 2. The "Auto-Advance" checkbox on Start Run now defaults to CHECKED.
//
// 3. Header gained two buttons cloned from Scheduler Forge: a Logs viewer
//    and a Global Locks manager, wired to the small set of read-only
//    passthrough actions added to wtf_api.php (list_log_files,
//    fetch_log_file, get_global_locks, release_lock, cleanup_locks,
//    scheduler_heartbeat). Same visual behavior as scheduler_forge.php's
//    modals (auto-refresh toggle, file picker, tail-follow), just reachable
//    from WTF directly so you don't need to leave this screen to check on
//    what the scheduler is doing with a task a workflow step triggered.
//
// 4. INTEGRATED: 'swarmish_run' handler configuration, templates loader,
//    and visual wiring ports (Source, Shared, Writeback) replacing legacy
//    rushed fan-out stubs.
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.7, viewport-fit=cover">
<title>WTF — Work The Flow</title>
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
window.WTF_USER_ID = <?= json_encode($userId ?? 1) ?>;
</script>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   WTF — Design System
   Same Forge design language as wrish/wroom, but with a teal/cyan accent so
   the orchestration layer reads as visually distinct from wroom's amber
   (authoring) and wrish's violet (invention) at a glance.
═══════════════════════════════════════════════════════════════════════════ */
:root {
  --bg:           #080b10;
  --surface:      #0e1319;
  --card:         #111820;
  --card-hover:   #141e28;
  --border:       #1c2535;
  --border-glow:  #2a3a52;
  --text:         #c8d4e8;
  --text-dim:     #5a6a80;
  --text-bright:  #e8f0ff;
  --amber:        #f5a623;
  --amber-dim:    rgba(245,166,35,0.08);
  --green:        #22d3a0;
  --green-dim:    rgba(34,211,160,0.1);
  --red:          #f05060;
  --red-dim:      rgba(240,80,96,0.1);
  --blue:         #4da6ff;
  --blue-dim:     rgba(77,166,255,0.1);
  --teal:         #2dd4bf;
  --teal-dim:     rgba(45,212,191,0.1);
  --teal-mid:     rgba(45,212,191,0.18);
  --teal-glow:    rgba(45,212,191,0.45);
  --mono:         'Space Mono', 'Fira Mono', monospace;
  --sans:         'Syne', system-ui, sans-serif;
  --radius:       6px;
  --radius-lg:    10px;
}

:root[data-theme="light"], html[data-theme="light"] {
  --bg:           #f6f8fa;
  --surface:      #e1e4e8;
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
  --green-dim:    rgba(5,150,105,0.1);
  --red:          #dc2626;
  --red-dim:      rgba(220,38,38,0.1);
  --blue:         #2563eb;
  --blue-dim:     rgba(37,99,235,0.1);
  --teal:         #0d9488;
  --teal-dim:     rgba(13,148,136,0.1);
  --teal-mid:     rgba(13,148,136,0.18);
  --teal-glow:    rgba(13,148,136,0.4);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

html, body {
  height: 100%; background: var(--bg); color: var(--text);
  font-family: var(--sans); font-size: 14px; line-height: 1.5;
  -webkit-font-smoothing: antialiased; overflow: hidden;
}

::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }
::-webkit-scrollbar-thumb:hover { background: var(--text-dim); }

/* ── LAYOUT ─────────────────────────────────────────────────────────────── */
.wf-layout { display: flex; flex-direction: column; height: 100vh; height: 100dvh; overflow: hidden; }

/* ── HEADER ─────────────────────────────────────────────────────────────── */
.wf-header {
  height: 52px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between;
  padding: 0 16px; background: var(--surface); border-bottom: 1px solid var(--border);
  position: relative; z-index: 100;
}
.wf-logo {
  display: flex; align-items: center; gap: 10px;
  font-family: var(--mono); font-size: 0.82rem; font-weight: 700;
  color: var(--teal); letter-spacing: 2px; text-transform: uppercase;
}
.wf-logo-icon {
  width: 28px; height: 28px; background: var(--teal-mid);
  border: 1px solid var(--teal-glow); border-radius: var(--radius);
  display: flex; align-items: center; justify-content: center; font-size: 13px;
}
.phase-indicator {
  font-family: var(--mono); font-size: 0.68rem; color: var(--text-dim);
  padding: 4px 10px; background: var(--card);
  border: 1px solid var(--border); border-radius: var(--radius);
  display: flex; align-items: center; gap: 6px;
}
.phase-indicator .phase-dot {
  width: 6px; height: 6px; border-radius: 50%; background: var(--teal);
  animation: pulse-dot 2s ease-in-out infinite;
}
.phase-indicator.status-paused .phase-dot { background: var(--amber); animation: none !important; }
.phase-indicator.status-failed .phase-dot { background: var(--red); animation: none !important; }
.phase-indicator.status-done .phase-dot { background: var(--green); animation: none !important; }
.phase-indicator.status-cancelled .phase-dot { background: var(--text-dim); animation: none !important; }

/* Sub-card details inside WTF steps */
.wtf-subcard {
  margin-top: 8px; padding: 8px 10px; background: var(--surface);
  border: 1px solid var(--border); border-radius: 6px; font-family: var(--mono); font-size: 0.72rem;
}
.wtf-subcard summary { cursor: pointer; color: var(--teal); font-weight: 700; user-select: none; }
.wtf-subitem { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 4px 0; border-bottom: 1px dashed var(--border); font-size: 0.68rem; }
.wtf-subitem:last-child { border-bottom: none; }
.payload-pill {
  font-family: var(--mono); font-size: 0.59rem; padding: 1px 6px; border-radius: 4px;
  border: 1px solid var(--border); background: var(--bg); color: var(--text-dim); white-space: nowrap;
}
.payload-pill.payload-ok { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.payload-pill.payload-warn { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.payload-pill.payload-hot { border-color: var(--red); color: var(--red); background: var(--red-dim); }
.cli-ctx-bar {
  display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 8px;
  font-family: var(--mono); font-size: 0.64rem; color: var(--text-dim);
}
.polli-pill {
  font-family: var(--mono); font-size: 0.59rem; padding: 1px 7px; border-radius: 4px;
  border: 1px solid rgba(167,139,250,0.45); background: rgba(167,139,250,0.1); color: #c4b5fd; white-space: nowrap;
}
.polli-pill.paid { border-color: rgba(34,211,160,0.5); background: var(--green-dim); color: var(--green); }
.polli-pill.pending { border-color: var(--amber); background: var(--amber-dim); color: var(--amber); }
.polli-run-bar {
  display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px;
  padding: 8px 10px; border-radius: 6px; background: var(--card); border: 1px solid var(--border);
  font-family: var(--mono); font-size: 0.68rem;
}
.polli-req-table {
  width: 100%; border-collapse: collapse; margin-top: 6px; font-family: var(--mono); font-size: 0.63rem;
}
.polli-req-table th {
  text-align: left; padding: 4px 6px; border-bottom: 1px solid var(--border); color: var(--text-dim); font-weight: 700;
}
.polli-req-table td {
  padding: 4px 6px; border-bottom: 1px dashed var(--border); color: var(--text); vertical-align: top;
}
@keyframes pulse-dot { 0%,100% { opacity: 1; } 50% { opacity: 0.3; } }

.btn-icon-sm {
  width: 32px; height: 32px; border-radius: var(--radius);
  border: 1px solid var(--border); background: var(--card);
  color: var(--text-dim); cursor: pointer; transition: all 0.15s;
  display: flex; align-items: center; justify-content: center; font-size: 14px;
}
.btn-icon-sm:hover { border-color: var(--teal); color: var(--teal); background: var(--teal-dim); }

/* ── FLYOUTS ────────────────────────────────────────────────────────────── */
.wf-flyout {
  position: fixed; top: 52px; bottom: 0; width: min(300px, 88vw);
  background: var(--surface); border-color: var(--border); z-index: 500;
  display: flex; flex-direction: column; overflow: hidden;
  transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1);
  box-shadow: 0 0 40px rgba(0,0,0,0.6);
}
.wf-flyout-left  { left: 0;  border-right: 1px solid var(--border); transform: translateX(-100%); }
.wf-flyout.open  { transform: translateX(0); }

.wf-flyout-backdrop {
  position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.45);
  z-index: 499; display: none; backdrop-filter: blur(2px);
}
.wf-flyout-backdrop.visible { display: block; }

.wf-hamburger {
  display: flex; align-items: center; justify-content: center;
  width: 36px; height: 36px; border-radius: var(--radius);
  border: 1px solid var(--border); background: var(--card);
  color: var(--text-dim); cursor: pointer; transition: all 0.15s;
  flex-shrink: 0; font-size: 16px; position: relative;
}
.wf-hamburger:hover, .wf-hamburger.open { border-color: var(--teal); color: var(--teal); background: var(--teal-dim); }

.flyout-head {
  padding: 12px 14px 10px; border-bottom: 1px solid var(--border); flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between;
}
.flyout-head-title {
  font-family: var(--mono); font-size: 0.65rem; color: var(--teal);
  text-transform: uppercase; letter-spacing: 2px;
}
.flyout-close {
  width: 24px; height: 24px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer; font-size: 12px;
  display: flex; align-items: center; justify-content: center; transition: all 0.15s;
}
.flyout-close:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab {
  flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem;
  color: var(--text-dim); text-align: center; cursor: pointer;
  text-transform: uppercase; letter-spacing: 1px;
  border-bottom: 2px solid transparent; transition: all 0.15s;
  background: none; border-top: none; border-left: none; border-right: none;
}
.left-tab.active { color: var(--teal); border-bottom-color: var(--teal); }
.left-tab:hover:not(.active) { color: var(--text); }

.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

/* ── Shared form fields ─────────────────────────────────────────────────── */
.ctx-group { margin-bottom: 12px; }
.ctx-label {
  font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim);
  text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 5px; display: block;
}
.ctx-textarea {
  width: 100%; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text); font-family: var(--mono);
  font-size: 0.73rem; line-height: 1.5; padding: 8px 10px; resize: vertical;
  min-height: 60px; transition: border-color 0.15s;
}
.ctx-textarea:focus { outline: none; border-color: var(--teal); }
.ctx-textarea.tall { min-height: 100px; }

.ctx-input {
  width: 100%; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text); font-family: var(--mono);
  font-size: 0.73rem; padding: 7px 10px; transition: border-color 0.15s;
}
.ctx-input:focus { outline: none; border-color: var(--teal); }

.ctx-select {
  width: 100%; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text); font-family: var(--mono);
  font-size: 0.73rem; padding: 7px 10px; cursor: pointer;
  appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
  background-repeat: no-repeat; background-position: right 10px center; padding-right: 28px;
}
.ctx-select:focus { outline: none; border-color: var(--teal); }
.ctx-select:disabled { opacity: 0.5; cursor: not-allowed; }

.empty-state { text-align: center; padding: 24px 12px; color: var(--text-dim); font-family: var(--mono); font-size: 0.75rem; }
.empty-icon { font-size: 28px; opacity: 0.2; margin-bottom: 6px; }

/* Workflow / run list items */
.wf-item {
  display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px;
  background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); cursor: pointer; transition: all 0.15s;
  font-family: var(--mono); font-size: 0.7rem; position: relative; margin-bottom: 6px;
}
.wf-item:hover { border-color: var(--teal); background: var(--teal-dim); }
.wf-item.active-run { border-color: var(--teal); background: var(--teal-dim); }
.wf-item-body { flex: 1; min-width: 0; }
.wf-item-title { color: var(--text); font-weight: 700; padding-right: 20px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wf-item-meta { color: var(--text-dim); margin-top: 3px; font-size: 0.63rem; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.status-chip {
  font-size: 0.58rem; padding: 1px 6px; border-radius: 10px; border: 1px solid var(--border-glow);
  text-transform: uppercase; letter-spacing: 0.5px;
}
.status-chip.pending  { color: var(--text-dim); }
.status-chip.running  { color: var(--teal); border-color: var(--teal); }
.status-chip.paused   { color: var(--amber); border-color: var(--amber); }
.status-chip.done     { color: var(--green); border-color: var(--green); }
.status-chip.failed   { color: var(--red); border-color: var(--red); }
.status-chip.cancelled{ color: var(--text-dim); text-decoration: line-through; }
.status-chip.active   { color: var(--teal); border-color: var(--teal); }
.status-chip.skipped  { color: var(--text-dim); text-decoration: line-through; }

.item-delete-btn {
  position: absolute; right: 6px; top: 6px; width: 20px; height: 20px;
  border-radius: 4px; border: 1px solid transparent; background: transparent;
  color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center;
  transition: all 0.15s; font-size: 10px;
}
.item-delete-btn:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

/* ── MAIN AREA & CLI VIEW ─────────────────────────────────────────────── */
.wf-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; background: var(--bg); min-height: 0; }
.wf-feed { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 10px; }

.wf-welcome {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  height: 100%; text-align: center; gap: 20px; padding: 40px;
}
.wf-welcome-sigil { font-size: 52px; opacity: 0.15; line-height: 1; font-family: var(--mono); }
.wf-welcome-title { font-family: var(--mono); font-size: 1rem; color: var(--teal); text-transform: uppercase; letter-spacing: 3px; }
.wf-welcome-body { font-size: 0.85rem; color: var(--text-dim); line-height: 1.7; max-width: 480px; }
.wf-welcome-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }

/* CLI View Styles */
.cli-view { padding: 0; font-family: var(--mono); font-size: 0.75rem; color: var(--text); }
.cli-run-header { margin-bottom: 20px; border-bottom: 1px solid var(--border); padding-bottom: 15px; }
.cli-step { margin-bottom: 24px; border-left: 2px solid var(--border); padding-left: 14px; position: relative; }
.cli-step::before { content: ''; position: absolute; left: -6px; top: 0; width: 10px; height: 10px; border-radius: 50%; background: var(--surface); border: 2px solid var(--border); }
.cli-step.status-active { border-color: var(--teal); }
.cli-step.status-active::before { border-color: var(--teal); background: var(--teal); box-shadow: 0 0 8px var(--teal); }
.cli-step.status-done { border-color: var(--green); }
.cli-step.status-done::before { border-color: var(--green); background: var(--bg); }
.cli-step.status-failed { border-color: var(--red); }
.cli-step.status-failed::before { border-color: var(--red); background: var(--red); }
.cli-step.status-skipped { border-color: var(--text-dim); border-style: dashed; }
.cli-step.status-skipped::before { border-color: var(--text-dim); background: var(--bg); }

.cli-header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; font-weight: bold; flex-wrap: wrap; }
.cli-num { color: var(--teal); font-size: 0.8rem; }
.cli-title { color: var(--text-bright); font-family: var(--sans); font-size: 0.95rem; }
.cli-handler { color: var(--text-dim); font-size: 0.7rem; }
.cli-status { margin-left: auto; font-size: 0.65rem; text-transform: uppercase; padding: 2px 8px; border-radius: 12px; border: 1px solid var(--border); }
.cli-status.active { color: var(--teal); border-color: var(--teal); background: var(--teal-dim); }
.cli-status.done { color: var(--green); border-color: var(--green); background: var(--green-dim); }
.cli-status.failed { color: var(--red); border-color: var(--red); background: var(--red-dim); }
.cli-status.pending { color: var(--text-dim); }

.cli-events { margin-bottom: 12px; display: flex; flex-direction: column; gap: 6px; }
.cli-event { display: flex; gap: 10px; color: var(--text-dim); line-height: 1.5; font-size: 0.75rem; }
.cli-event .ts { color: var(--border-glow); width: 65px; flex-shrink: 0; }
.cli-event .msg { flex: 1; word-break: break-word; }
.cli-event.type-step_done .msg { color: var(--green); }
.cli-event.type-step_failed .msg { color: var(--red); }
.cli-event.type-run_started .msg { color: var(--teal); }

.cli-result { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 12px; margin-top: 8px; color: var(--text); white-space: pre-wrap; font-family: var(--sans); font-size: 0.85rem; line-height: 1.6; }
.cli-actions { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; }

.spin-sm {
  display: inline-block; width: 14px; height: 14px; border: 2px solid rgba(45,212,191,0.3);
  border-top-color: var(--teal); border-radius: 50%; animation: spin 0.7s linear infinite; vertical-align: middle; margin-right: 4px;
}

/* ── INPUT BAR — Note / Start Run ─────────────────────────────────────── */
.wf-input-bar { padding: 12px 16px; border-top: 1px solid var(--border); background: var(--surface); flex-shrink: 0; }
.input-bar-bottom { display: flex; gap: 8px; align-items: flex-end; }
.wf-textarea {
  flex: 1; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text-bright);
  font-family: var(--sans); font-size: 0.88rem; padding: 10px 14px;
  resize: none; min-height: 44px; max-height: 160px;
  transition: border-color 0.15s; line-height: 1.5; overflow-y: auto;
}
.wf-textarea:focus { outline: none; border-color: var(--teal); }
.wf-textarea::placeholder { color: var(--text-dim); }
.wf-textarea:disabled { opacity: 0.5; }

.btn-send {
  width: 44px; height: 44px; border-radius: var(--radius);
  background: var(--teal); color: #000; border: none;
  cursor: pointer; transition: all 0.15s; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 16px;
}
.btn-send:hover:not(:disabled) { filter: brightness(1.15); transform: translateY(-1px); }
.btn-send:disabled { opacity: 0.4; cursor: not-allowed; transform: none; }

/* ── MODALS ─────────────────────────────────────────────────────────────── */
.wf-modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.8); backdrop-filter: blur(3px);
  z-index: 9999; display: none; align-items: center; justify-content: center; padding: 16px;
}
.wf-modal-overlay.open { display: flex; }
.wf-modal {
  background: var(--surface); border: 1px solid var(--border-glow);
  border-radius: var(--radius-lg); width: 100%; max-width: 640px; max-height: 90vh;
  display: flex; flex-direction: column; box-shadow: 0 20px 60px rgba(0,0,0,0.7); animation: modalIn 0.2s ease;
}
.wf-modal.wide { max-width: 900px; }
.wf-modal.tall { height: 85vh; max-height: 85vh; }
.wf-modal-header {
  padding: 16px 20px; border-bottom: 1px solid var(--border);
  display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;
  flex-wrap: wrap; gap: 10px;
}
.wf-modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--teal); text-transform: uppercase; letter-spacing: 1.5px; display: flex; align-items: center; gap: 8px; }
.wf-modal-close {
  width: 26px; height: 26px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer;
  display: flex; align-items: center; justify-content: center; font-size: 13px; transition: all 0.15s;
}
.wf-modal-close:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }
.wf-modal-body { padding: 20px; overflow-y: auto; flex: 1; }
.wf-modal-body.flush { padding: 0; overflow: hidden; display: flex; flex-direction: column; }
.wf-modal-footer {
  padding: 12px 20px; border-top: 1px solid var(--border);
  display: flex; justify-content: flex-end; gap: 8px; flex-shrink: 0; background: var(--bg);
}

.btn-forge-primary {
  padding: 8px 18px; background: var(--teal); color: #000; border: none;
  border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem;
  font-weight: 700; text-transform: uppercase; letter-spacing: 1px; transition: all 0.15s;
}
.btn-forge-primary:hover { filter: brightness(1.1); }
.btn-forge-secondary {
  padding: 8px 18px; background: transparent; color: var(--text-dim); border: 1px solid var(--border);
  border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem; transition: all 0.15s;
}
.btn-forge-secondary:hover { border-color: var(--border-glow); color: var(--text); }
.btn-forge-secondary.danger:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }
.btn-forge-secondary.warn:hover { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.btn-forge-danger {
  padding: 6px 14px; background: var(--red-dim); color: var(--red); border: 1px solid var(--red);
  border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.72rem; transition: all 0.15s;
}
.btn-forge-danger:hover { background: var(--red); color: #fff; }

/* Step editor rows inside the workflow-builder modal */
.step-editor-row {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 10px; margin-bottom: 8px;
}
.step-editor-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px; }
.step-editor-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }
.step-editor-num { font-family: var(--mono); font-size: 0.65rem; color: var(--teal); }
.step-move-btn, .step-remove-btn {
  width: 22px; height: 22px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer; font-size: 11px;
  display: flex; align-items: center; justify-content: center; transition: all 0.15s;
}
.step-move-btn:hover { border-color: var(--teal); color: var(--teal); background: var(--teal-dim); }
.step-remove-btn:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

.sep { height: 1px; background: var(--border); margin: 10px 0; }
.hint { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); margin-top: 3px; }

/* Cloned scheduler tables (Logs / Locks modals) */
.table-responsive { width: 100%; overflow: auto; max-height: 100%; }
.forge-table { width: 100%; border-collapse: collapse; font-family: var(--mono); font-size: 0.75rem; text-align: left; }
.forge-table th { padding: 8px 12px; border-bottom: 1px solid var(--border); color: var(--text-dim); font-weight: normal; text-transform: uppercase; letter-spacing: 1px; }
.forge-table td { padding: 10px 12px; border-bottom: 1px solid var(--border); color: var(--text); }
.forge-table tr:hover td { background: var(--card-hover); }

/* ── TOAST ──────────────────────────────────────────────────────────────── */
.toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 99999; display: flex; flex-direction: column; gap: 6px; pointer-events: none; }
.toast {
  padding: 8px 14px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--border);
  font-family: var(--mono); font-size: 0.76rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.5);
  animation: toastIn 0.2s ease; pointer-events: all; cursor: pointer; display: flex; gap: 6px; align-items: center; max-width: 300px;
}
.toast.success { border-color: var(--green); }
.toast.error   { border-color: var(--red); color: var(--red); }
.toast.info    { border-color: var(--teal); }
.toast.out     { animation: toastOut 0.2s forwards; }

@keyframes spin { to { transform: rotate(360deg); } }
@keyframes toastIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
@keyframes toastOut { to { opacity: 0; transform: translateY(8px); } }
@keyframes modalIn { from { opacity: 0; transform: scale(0.96) translateY(-8px); } to { opacity: 1; transform: none; } }

@media (max-width: 900px) {
    .workspace-body { grid-template-columns: 1fr; grid-template-rows: auto auto 1fr; }
    .generate-bar { grid-row: 2; border-right: none; }
    .result-panel { grid-row: 3; grid-column: 1; border-top: 1px solid var(--border); }
    .forge-layout { grid-template-columns: 1fr; grid-template-rows: 52px 200px 1fr; grid-template-areas: "header" "sidebar" "main"; }
    .forge-sidebar { border-right: none; border-bottom: 1px solid var(--border); }
}

input[type=number]::-webkit-inner-spin-button, 
input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }

/* ── PAGINATION BAR ── */
.pg-bar { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 4px 2px; margin-top: 4px; font-family: var(--mono); }
.pg-btn { width: 26px; height: 26px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; transition: all 0.15s; flex-shrink: 0; }
.pg-btn:hover:not(:disabled) { border-color: var(--teal); color: var(--teal); background: var(--teal-dim); }
.pg-btn:disabled { opacity: 0.35; cursor: not-allowed; }
.pg-input { width: 40px; height: 26px; text-align: center; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.72rem; padding: 0 2px; }
.pg-input:focus { outline: none; border-color: var(--teal); }
.pg-of { font-size: 0.68rem; color: var(--text-dim); white-space: nowrap; }

/* ── VISUAL WIRING STYLES ── */
.wire-workspace {
    position: relative; flex: 1; overflow-y: auto; overflow-x: hidden;
    background: var(--bg); padding: 20px 10px;
}
.wire-canvas {
    position: absolute; top: 0; left: 0; width: 100%; height: 100%;
    pointer-events: none; z-index: 10;
}
.wire-path {
    fill: none; stroke: var(--teal); stroke-width: 3px;
    stroke-dasharray: 6; animation: flowDash 1s linear infinite;
}
@keyframes flowDash { to { stroke-dashoffset: -12; } }

.wire-node {
    background: var(--card); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 12px; margin-bottom: 20px;
    position: relative; z-index: 20; box-shadow: 0 4px 10px rgba(0,0,0,0.3);
}
.wire-node-title { font-family: var(--sans); font-weight: 700; color: var(--text-bright); font-size: 0.85rem; text-align: center; margin-bottom: 10px; }
.wire-ports { display: flex; justify-content: space-between; position: relative; }

.wire-port-group { display: flex; flex-direction: column; gap: 10px; }
.wire-port-group.right { align-items: flex-end; }

.wire-port-wrap { display: flex; align-items: center; gap: 6px; cursor: pointer; }
.wire-port-label { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-transform: uppercase; }

.wire-port {
    width: 16px; height: 16px; border-radius: 50%; background: var(--surface);
    border: 2px solid var(--text-dim); transition: all 0.2s; position: relative;
}
/* Left side (Inputs) */
.wire-port-wrap.in { flex-direction: row; }
.wire-port.in:hover { border-color: var(--amber); box-shadow: 0 0 8px var(--amber-glow); }
.wire-port.in.connected { background: var(--teal); border-color: var(--teal); }

/* Right side (Outputs) */
.wire-port-wrap.out { flex-direction: row-reverse; }
.wire-port.out:hover { border-color: var(--teal); box-shadow: 0 0 8px var(--teal-glow); }
.wire-port.out.active { background: var(--teal); border-color: var(--teal); box-shadow: 0 0 12px var(--teal); transform: scale(1.2); }
.wire-port.out.connected { border-color: var(--teal); }

.wire-help { text-align: center; font-family: var(--mono); font-size: 0.7rem; color: var(--text-dim); margin-bottom: 15px; }

/* Wiring Manifest List */
.wire-manifest {
    border-top: 1px solid var(--border);
    background: var(--surface);
    padding: 12px;
    max-height: 180px;
    overflow-y: auto;
    flex-shrink: 0;
}
.wire-manifest-empty {
    color: var(--text-dim); font-family: var(--mono); font-size: 0.7rem; 
    text-align: center; padding: 10px;
}
.wire-manifest-title {
    font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); 
    text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 8px;
}
.wire-manifest-item {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    padding: 6px 8px; background: var(--card); border: 1px solid var(--border); 
    border-radius: 4px; margin-bottom: 6px;
}
.wire-var-badge {
    font-family: var(--mono); color: var(--amber); background: var(--amber-dim); 
    border: 1px solid var(--amber-glow); padding: 2px 6px; border-radius: 4px; 
    font-size: 0.7rem; font-weight: bold;
}
.wire-node-badge {
    font-family: var(--sans); color: var(--text-bright); font-size: 0.75rem; 
    font-weight: 600; display: flex; align-items: center; gap: 4px;
}
.wire-node-type {
    font-family: var(--mono); color: var(--text-dim); font-size: 0.65rem; 
    font-weight: normal;
}
.wf-ac-wrap { position: relative; }
.wf-ac-input-row { display: flex; gap: 6px; align-items: center; }
.wf-ac-clear {
    width: 30px; height: 30px; flex-shrink: 0; border-radius: var(--radius);
    border: 1px solid var(--border); background: var(--surface); color: var(--text-dim);
    cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 12px;
}
.wf-ac-clear:hover { border-color: var(--red); color: var(--red); }
.wf-ac-dropdown {
    position: absolute; top: calc(100% + 4px); left: 0; right: 0; z-index: 250;
    background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius);
    max-height: 210px; overflow-y: auto; display: none;
    box-shadow: 0 8px 24px rgba(0,0,0,0.55); overscroll-behavior: contain; touch-action: pan-y;
}
.wf-ac-dropdown.open { display: block; }
.wf-ac-item {
    padding: 8px 10px; border-bottom: 1px solid var(--border); cursor: pointer;
    display: flex; justify-content: space-between; align-items: center; gap: 8px;
    font-family: var(--mono); font-size: 0.7rem; color: var(--text);
}
.wf-ac-item:last-child { border-bottom: none; }
.wf-ac-item:hover { background: var(--teal-dim); color: var(--teal); }
.wf-ac-item-label { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wf-ac-item-meta { font-size: 0.62rem; color: var(--text-dim); flex-shrink: 0; }
.wf-ac-empty { padding: 9px 10px; font-family: var(--mono); font-size: 0.7rem; color: var(--text-dim); }
</style>
</head>
<body>
<div class="wf-layout">

<div class="wf-flyout-backdrop" id="flyoutBackdrop" onclick="WF.closeFlyouts()"></div>

<header class="wf-header">
  <button class="wf-hamburger" id="hamburgerLeft" onclick="WF.toggleFlyout('left')" title="Workflows &amp; Runs">
    <i class="bi bi-layout-text-sidebar"></i>
  </button>
  <div class="wf-logo" style="flex:1; justify-content:center;">
    <div class="wf-logo-icon">⚙</div>
    <span>WTF</span>
  </div>
  <div style="display:flex;align-items:center;gap:6px;">
    <div class="phase-indicator" id="headerPhaseWrap" style="display:none;">
      <div class="phase-dot"></div>
      <span id="headerPhase">—</span>
    </div>
    <div class="phase-indicator" id="heartbeatWrap" title="Scheduler heartbeat">
      <div class="phase-dot" id="heartbeatDot" style="background:var(--red);"></div>
      <span>scheduler</span>
    </div>
    <button class="btn-icon-sm" onclick="WF.openLogsModal()" title="WTF &amp; Scheduler Logs">
      <i class="bi bi-terminal"></i>
    </button>
    <button class="btn-icon-sm" onclick="WF.openLocksModal()" title="Global Locks">
      <i class="bi bi-lock-fill"></i>
    </button>
    <button class="btn-icon-sm" onclick="WF.openNewWorkflowModal()" title="New Workflow">
      <i class="bi bi-plus-circle"></i>
    </button>
    <button class="btn-icon-sm" onclick="WF.toggleTheme()" id="themeBtn" title="Toggle Theme" style="display:none;">
      <i class="bi bi-moon-stars"></i>
    </button>
  </div>
</header>

<!-- LEFT FLYOUT — Workflows / Runs -->
<div class="wf-flyout wf-flyout-left" id="flyoutLeft">
  <div class="flyout-head">
    <span class="flyout-head-title">Workflows &amp; Runs</span>
    <button class="flyout-close" onclick="WF.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
  </div>
  <div style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
    <div class="left-tabs">
      <button class="left-tab active" data-ltab="runs">Runs</button>
      <button class="left-tab" data-ltab="workflows">Workflows</button>
    </div>
    <div class="left-tab-body">

      <!-- RUNS TAB -->
      <div class="left-tab-content active" id="ltab-runs">
        <div id="runsList">
          <div class="empty-state"><div class="empty-icon">⚙</div>No runs yet</div>
        </div>
        <div class="pg-bar" id="runsListPager" style="display:none;">
          <button class="pg-btn" id="runsListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="runsListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="runsListPagerTotal">1</span></span>
          <button class="pg-btn" id="runsListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
      </div>

      <!-- WORKFLOWS TAB -->
      <div class="left-tab-content" id="ltab-workflows">
        <div id="workflowsList">
          <div class="empty-state"><div class="empty-icon">⚙</div>No workflows yet</div>
        </div>
        <div class="pg-bar" id="workflowsListPager" style="display:none;">
          <button class="pg-btn" id="workflowsListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="workflowsListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="workflowsListPagerTotal">1</span></span>
          <button class="pg-btn" id="workflowsListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div style="margin-top:10px;">
          <button class="btn-forge-secondary" style="width:100%;font-size:0.7rem;" onclick="WF.openNewWorkflowModal()">
            <i class="bi bi-plus-lg"></i> New Workflow
          </button>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- MAIN -->
<main class="wf-main">
  <div class="wf-feed" id="feed">
    <div class="wf-welcome" id="welcomeState">
      <div class="wf-welcome-sigil">⚙</div>
      <div class="wf-welcome-title">WTF — Work The Flow</div>
      <div class="wf-welcome-body">
        A deterministic orchestration control panel. Define a workflow as an ordered
        list of steps, start a run, and track/execute each step here — with full
        human gating, retries, and an audit trail. WTF has no built-in dependency on
        any other SAGE tool; step behavior is entirely pluggable.
      </div>
      <div class="wf-welcome-actions">
        <button class="btn-forge-primary" onclick="WF.openNewWorkflowModal()"><i class="bi bi-plus-lg"></i> New Workflow</button>
      </div>
    </div>
  </div>

  <div class="wf-input-bar">
    <div class="input-bar-bottom">
      <textarea class="wf-textarea" id="noteInput"
        placeholder="Add a note to this run's activity log…"
        rows="1" disabled></textarea>
      <button class="btn-send" id="btnAddNote" onclick="WF.addNote()" disabled title="Add note">
        <i class="bi bi-chat-left-text"></i>
      </button>
    </div>
  </div>
</main>

</div><!-- /wf-layout -->

<!-- NEW/EDIT WORKFLOW MODAL -->
<div class="wf-modal-overlay" id="workflowModal">
  <div class="wf-modal">
    <div class="wf-modal-header">
      <div class="wf-modal-title" id="workflowModalTitle">New Workflow</div>
      <div style="display:flex; gap:8px; align-items:center; flex:1; justify-content:flex-end;">
          <button class="btn-forge-secondary" onclick="WF.openBlueprintModal()"><i class="bi bi-file-earmark-code"></i> Blueprint</button>
          <button class="btn-forge-secondary" style="border-color:var(--teal); color:var(--teal);" onclick="WF.openWiringModal()">
              <i class="bi bi-bezier2"></i> Visual Wiring
          </button>
          <button class="wf-modal-close" onclick="WF.closeModal('workflowModal')"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="wf-modal-body">
      <input type="hidden" id="editWorkflowId" value="">
      <div class="ctx-group">
        <label class="ctx-label">Title</label>
        <input class="ctx-input" type="text" id="editWorkflowTitle" placeholder="e.g. Episode Compile &amp; Publish">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Category (optional — for Studio / Kickstarter filtering)</label>
        <input class="ctx-input" type="text" id="editWorkflowCategory" list="wtfCategorySuggestions" placeholder="e.g. comic_production, continuity_json (or leave blank)">
        <datalist id="wtfCategorySuggestions">
          <option value="comic_production">
          <option value="continuity_json">
          <option value="automation">
        </datalist>
        <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:6px;">
          <button type="button" class="btn-forge-secondary" style="padding:2px 8px; font-size:0.65rem;" onclick="document.getElementById('editWorkflowCategory').value='comic_production'">comic_production</button>
          <button type="button" class="btn-forge-secondary" style="padding:2px 8px; font-size:0.65rem;" onclick="document.getElementById('editWorkflowCategory').value='continuity_json'">continuity_json</button>
          <button type="button" class="btn-forge-secondary" style="padding:2px 8px; font-size:0.65rem;" onclick="document.getElementById('editWorkflowCategory').value=''">Clear</button>
        </div>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Description</label>
        <textarea class="ctx-textarea" id="editWorkflowDescription" placeholder="What this workflow does…"></textarea>
      </div>
      <div class="sep"></div>
      <div class="ctx-group">
        <label class="ctx-label">Steps (executed in order)</label>
        <div id="stepEditorList"></div>
        <button class="btn-forge-secondary" style="width:100%;font-size:0.7rem;margin-top:4px;" onclick="WF.addStepEditorRow()">
          <i class="bi bi-plus-lg"></i> Add Step
        </button>
      </div>
      <div class="hint">"manual" steps wait for you to mark them done. "noop_delay" auto-completes instantly — useful as a placeholder while designing a workflow. More handlers (e.g. wrish, image generation) get added over time without changing this form.</div>
    </div>
    <div class="wf-modal-footer">
      <button class="btn-forge-secondary" id="btnDeleteWorkflow" style="display:none; margin-right:auto;" onclick="WF.deleteWorkflow()">
        <i class="bi bi-trash"></i> Delete
      </button>
      <button class="btn-forge-secondary" onclick="WF.closeModal('workflowModal')">Cancel</button>
      <button class="btn-forge-primary" onclick="WF.saveWorkflow()">Save Workflow</button>
    </div>
  </div>
</div>

<!-- START RUN MODAL -->
<div class="wf-modal-overlay" id="startRunModal">
  <div class="wf-modal">
    <div class="wf-modal-header">
      <div class="wf-modal-title">Start Run</div>
      <button class="wf-modal-close" onclick="WF.closeModal('startRunModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wf-modal-body">
      <input type="hidden" id="startRunWorkflowId" value="">
      <div class="ctx-group">
        <label class="ctx-label">Run Title (optional)</label>
        <input class="ctx-input" type="text" id="startRunTitle" placeholder="Defaults to workflow title + timestamp">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Initial Source Text / Wrish Export (optional) <span style="float:right; display:inline-flex; gap:6px; flex-wrap:wrap;"><button type="button" style="background:none; border:1px solid var(--border); color:var(--teal); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="WF.openMdDocPickerModal()">📄 Attach MD Doc</button><button type="button" style="background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="WF.attachFileToStartSource(this)">📎 Attach File</button></span></label>
        <textarea class="ctx-textarea tall" id="startRunSourceText" placeholder="Paste or attach a story brief, prompt, or lore here. Sets context.prompt (or Step 1's source key) automatically."></textarea>
      </div>
      <div id="startRunNarseqPdfWrap" style="display:none; padding:10px; background:var(--card); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div style="font-family:var(--mono); font-size:0.65rem; color:var(--amber); text-transform:uppercase; letter-spacing:1px; margin-bottom:8px;">
          <i class="bi bi-file-earmark-pdf"></i> Runtime PDF Source (This Run Only)
        </div>
        <div class="ctx-group" style="margin-bottom:8px;">
          <label class="ctx-label">Source Kind</label>
          <select class="ctx-select" id="startRunPdfKind" onchange="WF.onStartRunPdfKindChange()">
            <option value="">-- From Pipeline / Custom Context JSON --</option>
            <option value="sequence">Narrative Sequence</option>
            <option value="map_run">Map Run (Sketches)</option>
          </select>
        </div>
        <div class="ctx-group wf-ac-wrap" id="startRunPdfSeqWrap" style="display:none; margin-bottom:0;">
          <label class="ctx-label">Narrative Sequence (focus for latest, type to filter)</label>
          <input type="hidden" id="startRunPdfSeqId" value="">
          <div class="wf-ac-input-row">
            <input type="text" class="ctx-input" id="startRunPdfSeqSearch" autocomplete="off"
                   placeholder="Search by ID or sequence name..."
                   onfocus="WF.searchStartRunPdf('sequence', this.value, true)"
                   oninput="WF.searchStartRunPdf('sequence', this.value, false)">
            <button type="button" class="wf-ac-clear" title="Clear" onclick="WF.clearStartRunPdfItem('sequence')">✕</button>
          </div>
          <div class="wf-ac-dropdown" id="startRunPdfSeqDrop"></div>
          <div class="hint" id="startRunPdfSeqPicked" style="color:var(--teal); display:none;"></div>
        </div>
        <div class="ctx-group wf-ac-wrap" id="startRunPdfMrWrap" style="display:none; margin-bottom:0;">
          <label class="ctx-label">Map Run (focus for latest, type to filter)</label>
          <input type="hidden" id="startRunPdfMrId" value="">
          <div class="wf-ac-input-row">
            <input type="text" class="ctx-input" id="startRunPdfMrSearch" autocomplete="off"
                   placeholder="Search by ID or map run note..."
                   onfocus="WF.searchStartRunPdf('map_run', this.value, true)"
                   oninput="WF.searchStartRunPdf('map_run', this.value, false)">
            <button type="button" class="wf-ac-clear" title="Clear" onclick="WF.clearStartRunPdfItem('map_run')">✕</button>
          </div>
          <div class="wf-ac-dropdown" id="startRunPdfMrDrop"></div>
          <div class="hint" id="startRunPdfMrPicked" style="color:var(--teal); display:none;"></div>
        </div>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Initial Context (optional JSON) <span style="float:right; display:inline-flex; gap:6px; flex-wrap:wrap;"><button type="button" style="background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="WF.attachFileToStartContext(this)">📎 Attach File / JSON</button></span></label>
        <textarea class="ctx-textarea" id="startRunContext" placeholder='{"episode_key": "EP29"}'></textarea>
        <div class="hint">Free-form key/value data handlers may read from and write back to during the run.</div>
      </div>
      <div class="ctx-group" style="margin-top:12px;">
        <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.75rem; color:var(--text);">
            <input type="checkbox" id="startRunAutoAdvance" checked> Auto-Advance (scheduler heartbeat drives this run automatically)
        </label>
        <div class="hint">Unchecked = manual mode: nothing advances until you click "Proceed" yourself.</div>
      </div>
    </div>
    <div class="wf-modal-footer">
      <button class="btn-forge-secondary" onclick="WF.closeModal('startRunModal')">Cancel</button>
      <button class="btn-forge-primary" onclick="WF.confirmStartRun()">Start Run</button>
    </div>
  </div>
</div>

<!-- CLONED: SCHEDULER LOGS MODAL -->
<div class="wf-modal-overlay" id="logsModal">
  <div class="wf-modal wide tall">
    <div class="wf-modal-header">
      <div class="wf-modal-title"><i class="bi bi-terminal"></i> WTF &amp; Scheduler Logs</div>
      <div style="display:flex; gap:8px; align-items:center; flex:1; justify-content:flex-end; flex-wrap:wrap;">
        <select id="logFileSelect" class="ctx-select" style="max-width:280px;" onchange="WF.changeLogFile()"></select>
        <button class="btn-icon-sm" id="btnToggleLogRefresh" onclick="WF.toggleLogRefresh()" title="Toggle Auto-Refresh">
          <i class="bi bi-pause-fill"></i>
        </button>
        <button class="wf-modal-close" onclick="WF.closeLogsModal()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="wf-modal-body flush" style="background:#050505;">
      <pre id="logContentBox" style="margin:0; padding:15px; flex:1; overflow-y:auto; color:#0f0; font-family:var(--mono); font-size:13px; white-space:pre-wrap; word-break:break-all;">Loading...</pre>
    </div>
  </div>
</div>

<!-- CLONED: GLOBAL LOCKS MODAL -->
<div class="wf-modal-overlay" id="locksModal">
  <div class="wf-modal wide">
    <div class="wf-modal-header">
      <div class="wf-modal-title"><i class="bi bi-lock-fill"></i> Global Lock Manager</div>
      <div style="display:flex; gap:8px;">
        <button class="btn-forge-secondary" onclick="WF.cleanupLocks()">Cleanup Expired</button>
        <button class="wf-modal-close" onclick="WF.closeModal('locksModal')"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="wf-modal-body flush">
      <div class="table-responsive" style="flex:1;">
        <table class="forge-table">
          <thead>
            <tr>
              <th>Task</th>
              <th>Lock Key</th>
              <th>Age</th>
              <th>TTL</th>
              <th>PID</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody id="locksTableBody"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ATTACH MD DOC PICKER MODAL (for Start Run) -->
<div class="wf-modal-overlay" id="mdDocPickerModal">
  <div class="wf-modal">
    <div class="wf-modal-header">
      <div class="wf-modal-title"><i class="bi bi-file-earmark-text"></i> Attach MD Doc to Context</div>
      <button class="wf-modal-close" onclick="WF.closeModal('mdDocPickerModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wf-modal-body">
      <div class="ctx-group">
        <label class="ctx-label">Filter by Category</label>
        <select class="ctx-select" id="mdPickerCategory" onchange="WF.filterMdPickerDocs()"></select>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Search Title or #ID</label>
        <input class="ctx-input" type="search" id="mdPickerSearch" placeholder="Type title or ID…" oninput="WF.filterMdPickerDocs()">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">MD Document</label>
        <select class="ctx-select" id="mdPickerDocSelect"></select>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Target Context Key</label>
        <input class="ctx-input" type="text" id="mdPickerContextKey" placeholder="e.g. worldbuilding_lore">
        <div class="hint">Key inside Initial Context JSON (defaults to Step 1's source key if set).</div>
      </div>
      <div class="ctx-group" style="margin-bottom:0;">
        <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.75rem; color:var(--text);">
          <input type="checkbox" id="mdPickerIncludeHeader"> Prepend <code># Title (doc #ID)</code> header
        </label>
      </div>
    </div>
    <div class="wf-modal-footer">
      <button class="btn-forge-secondary" onclick="WF.closeModal('mdDocPickerModal')">Cancel</button>
      <button class="btn-forge-primary" onclick="WF.confirmAttachMdDoc()">Inject into Context</button>
    </div>
  </div>
</div>

<!-- SYSTEM BLUEPRINT & WIRING EXPORT MODAL -->
<div class="wf-modal-overlay" id="wtfBlueprintModal" style="z-index:10006;">
  <div class="wf-modal wide">
    <div class="wf-modal-header">
      <div class="wf-modal-title"><i class="bi bi-file-earmark-code"></i> Workflow System Blueprint &amp; Wiring Export</div>
      <button class="wf-modal-close" onclick="WF.closeModal('wtfBlueprintModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wf-modal-body">
      <div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:10px;font-family:var(--mono);font-size:0.72rem;">
        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="checkbox" id="wfBpIncConfigs" checked onchange="WF.reloadBlueprint()" style="accent-color:var(--teal);"> Include Full Generator Configs</label>
        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="checkbox" id="wfBpIncSpec" checked onchange="WF.reloadBlueprint()" style="accent-color:var(--teal);"> Include Wiring &amp; SQL Spec</label>
        <span id="wfBpMeta" style="margin-left:auto;color:var(--text-dim);"></span>
      </div>
      <textarea class="ctx-textarea" id="wfBpText" readonly style="min-height:380px;font-size:0.7rem;"></textarea>
    </div>
    <div class="wf-modal-footer">
      <button class="btn-forge-secondary" onclick="WF.closeModal('wtfBlueprintModal')">Close</button>
      <button class="btn-forge-secondary" onclick="WF.copyBlueprint()"><i class="bi bi-clipboard"></i> Copy All</button>
      <button class="btn-forge-primary" onclick="WF.downloadBlueprint()"><i class="bi bi-download"></i> Download .md</button>
    </div>
  </div>
</div>

<!-- VISUAL WIRING MODAL (FULL-SCREEN COMFY LITEGRAPH CANVAS) -->
<div class="wf-modal-overlay" id="wiringModal" style="padding:0; z-index:10005;">
  <div class="wf-modal" style="width:100vw; height:100dvh; max-width:100vw; max-height:100dvh; border-radius:0; border:none;">
    <iframe id="wtfWiringIframe" style="width:100%; height:100%; border:none; background:#0e0f12;"></iframe>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
window.WF = (function() {
  'use strict';

  // ── State ─────────────────────────────────────────────────────────────
  let _workflows        = [];
  let _runs             = [];
  let _wrishSessions    = [];
  let _wrishGenConfigs  = [];
  let _wrishDefaultCfg  = 'wrish_showrunner_v1';
  let _sqlishTemplates  = [];
  let _splashTemplates  = [];
  let _swarmishTemplates = [];
  let _agentishTemplates = [];
  let _kickstarters      = [];
  let _mdDocs            = [];
  let _mdCategories      = [];
  let _schedTasks        = [];
  let _aiModels          = [];
  let _imgModels         = [];
  let _frameEndpoints    = [];
  let _frameDefaults     = [];
  let _cpSeries          = [];
  let _cpCinemagics      = [];
  let _cpCategories      = [];
  let _npAcTimer         = null;
  const AI_HANDLERS      = ['wrish_run', 'sqlish_run', 'splash_run', 'swarmish_run', 'agentish_run'];
  let _schedWrappers    = [];
  let _currentRun       = null;   
  let _events           = [];
  let _pollTimer        = null;
  let _isBusy           = false;
  let _openSubKeys      = new Set();
  let _lastWtfCliSig    = '';

  // Pagination state — one entry per paginated list container id.
  let _pg = {
    runsList: { page: 1, limit: 10, total_pages: 1 },
    workflowsList: { page: 1, limit: 10, total_pages: 1 }
  };

  // Logs modal state
  let _logRefreshInterval = null;
  let _logFileListInterval = null;
  let _logAutoRefresh = true;
  let _currentLogFile = '';

  const HANDLER_LABELS = {
    manual: 'Manual (human-gated)',
    noop_delay: 'Noop / Placeholder (auto-completes)',
    scheduler_task: 'Scheduler Task (runs a Scheduler Forge task, waits for it)',
    wrish_run: 'Wrish Run (executes a Wrish session step)',
    sqlish_run: 'Sqlish Run (Structured SQL Extraction)',
    splash_run: 'Splash Run (Writers Room)',
    sub_workflow: 'Sub-Workflow (Run another WTF Workflow)',
    swarmish_run: 'Swarmish (Split → Fan-Out → Merge)',
    agentish_run: 'Agentish (Bounded Agent Step)',
    md_doc: 'MD Doc (Load / Save DB Markdown)',
    continuity_ingest: 'Continuity Ingest (Extract tags & sketches to DB)',
    frame_batch: 'Frame Batch (Isolated Image Queue + 4 Workers)',
    comic_publish: 'Comic Publish (Deterministic Narseq → Cinemagic → PDF)',
    narseq_pdf: 'Narseq / MapRun PDF (Ephemeral A4 Bleed Download)'
  };

  const HANDLER_CONFIG_HINTS = {
    manual: '{}',
    noop_delay: '{}',
    scheduler_task: '{"scheduled_task_id": 42, "wait_mode": "trigger_new"}\n\n"scheduled_task_id" = id from Scheduler Forge.\n"wait_mode": "trigger_new" (default, sets run_now=1) or "watch_latest" (just watches, doesn\'t trigger).',
    wrish_run: '{\n  "wrish_session_id": "your-session-uuid",\n  "wrish_user_id": 1,\n  "initial_message": "Optional initial prompt",\n  "max_steps": 100,\n  "source_text_context_key": "worldbuilding_lore",\n  "writeback_context_key": "wrish_plot_output"\n}',
    sqlish_run: '{\n  "template_id": 1,\n  "source_text_context_key": "wrish_plot_output"\n}',
    splash_run: '{\n  "template_id": 1,\n  "source_text_context_key": "wrish_plot_output",\n  "writeback_context_key": "splash_script_output"\n}',
    sub_workflow: '{\n  "workflow_id": 12,\n  "input_mapping": {"child_key": "parent_key"},\n  "output_mapping": {"parent_key": "child_key"}\n}',
    swarmish_run: '{\n  "template_id": 1,\n  "source_text_context_key": "wrish_plot_output",\n  "shared_text_context_key": "worldbuilding_lore",\n  "writeback_context_key": "swarmish_merged_output"\n}',
    agentish_run: '{\n  "template_id": 1,\n  "source_text_context_key": "wrish_plot_output",\n  "shared_text_context_key": "worldbuilding_lore",\n  "writeback_context_key": "agent_output"\n}',
    md_doc: '{\n  "mode": "load",\n  "doc_id": 1,\n  "writeback_context_key": "md_doc_content",\n  "include_header": false\n}',
    continuity_ingest: '{\n  "source_text_context_key": "splash_output",\n  "writeback_context_key": "ingest_result"\n}',
    frame_batch: '{\n  "source_text_context_key": "ingest_result",\n  "concurrency": 4,\n  "batch_per_worker": 2,\n  "worker_scope": "global"\n}',
    comic_publish: '{\n  "source_text_context_key": "ingest_result",\n  "cover_mode": "auto_cover_name",\n  "languages": "en",\n  "enforce_house_defaults": true\n}',
    narseq_pdf: '{\n  "input_mode": "auto",\n  "source_text_context_key": "",\n  "writeback_context_key": "pdf_result"\n}'
  };

  function getAutoLabel(handlerKey) {
      if (HANDLER_LABELS[handlerKey]) {
          return HANDLER_LABELS[handlerKey].split(' (')[0].trim();
      }
      return handlerKey || 'Step';
  }
  
  // ── VISUAL WIRING ENGINE (Comfy LiteGraph Full-Screen Bridge) ───────────
  let _wiringRows = [];

  function readPortInput(row, handler, port) {
      const map = {
          wrish_run: { source: '.wrish-source-key', writeback: '.wrish-writeback-key' },
          sqlish_run: { source: '.sqlish-source-key' },
          splash_run: { source: '.splash-source-key', writeback: '.splash-writeback-key' },
          swarmish_run: { source: '.swarmish-source-key', shared: '.swarmish-shared-key', writeback: '.swarmish-writeback-key' },
          agentish_run: { source: '.agentish-source-key', shared: '.agentish-shared-key', writeback: '.agentish-writeback-key' },
          continuity_ingest: { source: '.continuity-source-key', writeback: '.continuity-writeback-key' },
          md_doc: { source: '.mddoc-source-key', writeback: '.mddoc-writeback-key' },
          frame_batch: { source: '.framebatch-source-key', writeback: '.framebatch-writeback-key' },
          comic_publish: { source: '.cp-source-key', writeback: '.cp-writeback-key' },
          narseq_pdf: { source: '.np-source-key', writeback: '.np-writeback-key' }
      };
      const sel = map[handler]?.[port];
      return sel ? (row.querySelector(sel)?.value.trim() || '') : '';
  }

  function writePortInput(row, handler, port, val) {
      const map = {
          wrish_run: { source: '.wrish-source-key', writeback: '.wrish-writeback-key' },
          sqlish_run: { source: '.sqlish-source-key' },
          splash_run: { source: '.splash-source-key', writeback: '.splash-writeback-key' },
          swarmish_run: { source: '.swarmish-source-key', shared: '.swarmish-shared-key', writeback: '.swarmish-writeback-key' },
          agentish_run: { source: '.agentish-source-key', shared: '.agentish-shared-key', writeback: '.agentish-writeback-key' },
          continuity_ingest: { source: '.continuity-source-key', writeback: '.continuity-writeback-key' },
          md_doc: { source: '.mddoc-source-key', writeback: '.mddoc-writeback-key' },
          frame_batch: { source: '.framebatch-source-key', writeback: '.framebatch-writeback-key' },
          comic_publish: { source: '.cp-source-key', writeback: '.cp-writeback-key' },
          narseq_pdf: { source: '.np-source-key', writeback: '.np-writeback-key' }
      };
      const sel = map[handler]?.[port];
      const el = sel ? row.querySelector(sel) : null;
      if (el) {
          el.value = val;
          el.dispatchEvent(new Event('input'));
      }
  }

  let _wfBpId = 0, _wfBpFilename = 'wtf_blueprint.md';

  async function openBlueprintModal(explicitId = 0) {
    const id = explicitId || parseInt(document.getElementById('editWorkflowId').value, 10) || 0;
    if (!id) { toast('Save the workflow first before exporting its blueprint.', 'error'); return; }
    _wfBpId = id;
    document.getElementById('wtfBlueprintModal').classList.add('open');
    await reloadBlueprint();
  }

  async function reloadBlueprint() {
    if (!_wfBpId) return;
    const ta = document.getElementById('wfBpText');
    const meta = document.getElementById('wfBpMeta');
    ta.value = 'Building recursive blueprint...';
    try {
      const incC = document.getElementById('wfBpIncConfigs').checked ? 1 : 0;
      const incS = document.getElementById('wfBpIncSpec').checked ? 1 : 0;
      const d = await api({ action: 'export_workflow_blueprint', id: _wfBpId, include_configs: incC, include_spec: incS });
      _wfBpFilename = d.filename || `wtf_blueprint_${_wfBpId}.md`;
      ta.value = d.markdown || '';
      meta.textContent = `${(ta.value.length / 1024).toFixed(1)} KB (~${Math.round(ta.value.length / 4)} tokens)`;
    } catch (e) {
      ta.value = 'Error: ' + e.message;
    }
  }

  function copyBlueprint() {
    const txt = document.getElementById('wfBpText').value;
    navigator.clipboard?.writeText(txt).then(() => toast('Blueprint copied!', 'success')).catch(() => {});
  }

  function downloadBlueprint() {
    const txt = document.getElementById('wfBpText').value;
    const blob = new Blob([txt], { type: 'text/markdown;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = _wfBpFilename; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function openWiringModal() {
      const rows = Array.from(document.querySelectorAll('#stepEditorList .step-editor-row'));
      if (rows.length === 0) { toast('Add steps before wiring.', 'error'); return; }
      _wiringRows = rows;

      const iframe = document.getElementById('wtfWiringIframe');
      iframe.src = '/wtf_wiring.php?_=' + Date.now();
      document.getElementById('wiringModal').classList.add('open');
  }

  window.addEventListener('message', (e) => {
      if (!e.data) return;
      if (e.data.type === 'WTF_WIRING_READY') {
          const title = document.getElementById('editWorkflowTitle').value.trim() || 'Workflow Wiring';
          const listEl = document.getElementById('stepEditorList');
          const sourceUiPos = (listEl && listEl.dataset.sourceUiX !== undefined && listEl.dataset.sourceUiX !== '' && listEl.dataset.sourceUiY !== undefined && listEl.dataset.sourceUiY !== '')
              ? { x: Number(listEl.dataset.sourceUiX), y: Number(listEl.dataset.sourceUiY) }
              : null;
          const steps = _wiringRows.map((row, index) => {
              const label = row.querySelector('.step-field-label').value.trim() || `Step ${index + 1}`;
              const handler = row.querySelector('.step-field-handler').value;
              const uiPos = (row.dataset.uiX !== undefined && row.dataset.uiX !== '' && row.dataset.uiY !== undefined && row.dataset.uiY !== '')
                  ? { x: Number(row.dataset.uiX), y: Number(row.dataset.uiY) }
                  : null;
              return {
                  index, label, handler,
                  mdMode: handler === 'md_doc' ? (row.querySelector('.mddoc-mode')?.value || 'load') : undefined,
                  sourceKey: readPortInput(row, handler, 'source'),
                  sharedKey: readPortInput(row, handler, 'shared'),
                  writebackKey: readPortInput(row, handler, 'writeback'),
                  uiPos
              };
          });
          document.getElementById('wtfWiringIframe').contentWindow?.postMessage({ type: 'WTF_WIRING_INIT', title, steps, sourceUiPos }, '*');
      } else if (e.data.type === 'WTF_WIRING_APPLY') {
          const listEl = document.getElementById('stepEditorList');
          if (listEl) {
              if (e.data.sourceUiPos && Number.isFinite(Number(e.data.sourceUiPos.x)) && Number.isFinite(Number(e.data.sourceUiPos.y))) {
                  listEl.dataset.sourceUiX = String(Math.round(Number(e.data.sourceUiPos.x)));
                  listEl.dataset.sourceUiY = String(Math.round(Number(e.data.sourceUiPos.y)));
              } else {
                  delete listEl.dataset.sourceUiX;
                  delete listEl.dataset.sourceUiY;
              }
          }
          (e.data.assignments || []).forEach(a => {
              const row = _wiringRows[a.index];
              if (!row) return;
              if (a.sourceKey !== undefined) writePortInput(row, a.handler, 'source', a.sourceKey);
              if (a.sharedKey !== undefined) writePortInput(row, a.handler, 'shared', a.sharedKey);
              if (a.writebackKey !== undefined) writePortInput(row, a.handler, 'writeback', a.writebackKey);
              if (a.uiPos && Number.isFinite(Number(a.uiPos.x)) && Number.isFinite(Number(a.uiPos.y))) {
                  row.dataset.uiX = String(Math.round(Number(a.uiPos.x)));
                  row.dataset.uiY = String(Math.round(Number(a.uiPos.y)));
              } else {
                  delete row.dataset.uiX;
                  delete row.dataset.uiY;
              }
          });
          toast('Wiring applied!', 'success');
          closeModal('wiringModal');
      } else if (e.data.type === 'WTF_WIRING_CLOSED') {
          closeModal('wiringModal');
      }
  });

  // ── API helper ───────────────────────────────────────────────────────
  async function api(payload, method) {
    method = method || 'POST';
    const opts = { method, headers: { 'Content-Type': 'application/json' } };
    let url = '/wtf_api.php';
    if (method === 'GET') {
      const qs = new URLSearchParams(payload).toString();
      url += '?' + qs;
    } else {
      opts.body = JSON.stringify(payload);
    }
    const res = await fetch(url, opts);
    const data = await res.json();
    if (data.error) throw new Error(data.error);
    return data;
  }

  // ── Shared pagination bar wiring ──────────────────────────────────────
  function bindPager(listId, loader) {
    const prevBtn = document.getElementById(listId + 'PagerPrev');
    const nextBtn = document.getElementById(listId + 'PagerNext');
    const input = document.getElementById(listId + 'PagerInput');
    if (!prevBtn || !nextBtn || !input) return;

    prevBtn.addEventListener('click', () => {
      const st = _pg[listId];
      if (st.page > 1) loader(st.page - 1);
    });
    nextBtn.addEventListener('click', () => {
      const st = _pg[listId];
      if (st.page < st.total_pages) loader(st.page + 1);
    });
    input.addEventListener('change', () => {
      const st = _pg[listId];
      let p = parseInt(input.value, 10);
      if (!Number.isFinite(p) || p < 1) p = 1;
      if (p > st.total_pages) p = st.total_pages;
      loader(p);
    });
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); input.blur(); input.dispatchEvent(new Event('change')); }
    });
  }

  function renderPager(listId) {
    const st = _pg[listId];
    const bar = document.getElementById(listId + 'Pager');
    const input = document.getElementById(listId + 'PagerInput');
    const total = document.getElementById(listId + 'PagerTotal');
    const prevBtn = document.getElementById(listId + 'PagerPrev');
    const nextBtn = document.getElementById(listId + 'PagerNext');
    if (!bar) return;

    bar.style.display = st.total_pages > 1 ? 'flex' : 'none';
    input.value = st.page;
    total.textContent = st.total_pages;
    prevBtn.disabled = st.page <= 1;
    nextBtn.disabled = st.page >= st.total_pages;
  }

  // ── Init / load ──────────────────────────────────────────────────────
  async function init() {
    bindStaticEvents();
    bindPager('runsList', p => loadRuns(p));
    bindPager('workflowsList', p => loadWorkflows(p));
    await Promise.all([
        loadWrishSessions(),
        loadWrishGeneratorConfigs(), 
        loadSchedulerRefs(), 
        loadSqlishTemplates(),
        loadSplashTemplates(),
        loadSwarmishTemplates(),
        loadAgentishTemplates(),
        loadKickstarters(),
        loadMdDocs(),
        loadAiModels(),
        loadFrameProviderConfig(),
        loadComicPublishRefs(),
        loadWorkflows(),
        loadRuns()
    ]);

    const theme = document.documentElement.getAttribute('data-theme');
    document.getElementById('themeBtn').querySelector('i').className = theme === 'light' ? 'bi bi-sun' : 'bi bi-moon-stars';

    checkHeartbeat();
    setInterval(checkHeartbeat, 10000);

    const active = _runs.find(r => r.status === 'running' || r.status === 'paused');
    if (active) await openRun(active.id);
  }

  function bindStaticEvents() {
    document.querySelectorAll('.left-tab').forEach(btn => {
      btn.addEventListener('click', () => setLeftTab(btn.dataset.ltab));
    });

    const noteInput = document.getElementById('noteInput');
    noteInput.addEventListener('input', () => autoResizeTextarea(noteInput));
    noteInput.addEventListener('keydown', e => {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); addNote(); }
    });

    document.querySelectorAll('.wf-modal-overlay').forEach(overlay => {
      overlay.addEventListener('click', e => {
        if (e.target === overlay) {
          overlay.classList.remove('open');
          if (overlay.id === 'logsModal') stopLogIntervals();
        }
      });
    });

    document.addEventListener('click', e => {
      if (!e.target.closest('.wf-ac-wrap')) {
        document.querySelectorAll('.wf-ac-dropdown.open').forEach(d => d.classList.remove('open'));
      }
    });

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') {
        closeFlyouts();
        document.querySelectorAll('.wf-modal-overlay.open').forEach(m => {
          m.classList.remove('open');
          if (m.id === 'logsModal') stopLogIntervals();
        });
      }
    });

    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && _currentRun && !_isBusy) {
        openRun(_currentRun.id, true);
      }
    });
  }

  async function loadWrishSessions() {
      try {
          const res = await fetch('/wtf_api.php?action=list_wrish_sessions');
          const data = await res.json();
          if (data.success) _wrishSessions = data.sessions || [];
      } catch (e) {}
  }

  async function loadWrishGeneratorConfigs() {
      try {
          const data = await api({ action: 'list_wrish_generator_configs' }, 'GET');
          if (data.success) { _wrishGenConfigs = data.configs || []; _wrishDefaultCfg = data.global_default || 'wrish_showrunner_v1'; }
      } catch (e) {}
  }

  async function loadSchedulerRefs() {
      try {
          const res = await fetch('/wtf_api.php?action=list_scheduler_refs');
          const data = await res.json();
          if (data.success) {
              _schedTasks = data.tasks || [];
              _schedWrappers = data.wrappers || [];
          }
      } catch (e) {}
  }

  async function loadSqlishTemplates() {
      try {
          const data = await api({action: 'list_sqlish_templates'}, 'GET');
          if (data.success) _sqlishTemplates = data.templates || [];
      } catch (e) {}
  }
  
  async function loadSplashTemplates() {
      try {
          const data = await api({action: 'list_splash_templates'}, 'GET');
          if (data.success) _splashTemplates = data.templates || [];
      } catch (e) {}
  }

  async function loadSwarmishTemplates() {
      try {
          const data = await api({action: 'list_swarmish_templates'}, 'GET');
          if (data.success) _swarmishTemplates = data.templates || [];
      } catch (e) {}
  }

  async function loadAgentishTemplates() {
      try {
          const data = await api({action: 'list_agentish_templates'}, 'GET');
          if (data.success) _agentishTemplates = data.templates || [];
      } catch (e) {}
  }

  async function loadKickstarters() {
      try {
          const data = await api({action: 'list_kickstarters'}, 'GET');
          if (data.success) _kickstarters = data.kickstarters || [];
      } catch (e) {}
  }

  async function loadMdDocs() {
      try {
          const data = await api({action: 'list_md_docs'}, 'GET');
          if (data.success) {
              _mdCategories = data.categories || [];
              _mdDocs = data.docs || [];
          }
      } catch (e) {}
  }

  async function loadComicPublishRefs() {
      try {
          const d = await api({ action: 'list_comic_publish_refs' }, 'GET');
          if (d.success) { _cpSeries = d.series || []; _cpCinemagics = d.cinemagics || []; _cpCategories = d.categories || []; }
      } catch (e) {}
  }

  async function loadFrameProviderConfig() {
      try {
          const d = await api({ action: 'list_frame_provider_config' }, 'GET');
          if (d.success) {
              _frameEndpoints = d.endpoints || [];
              _frameDefaults = d.defaults || [];
          }
      } catch (e) {}
      try {
          const r = await fetch('https://gen.pollinations.ai/image/models');
          const d = await r.json();
          const items = Array.isArray(d) ? d : (Array.isArray(d.data) ? d.data : []);
          _imgModels = items.map(x => x.name || x.id || x).filter(Boolean);
      } catch (e) {
          _imgModels = ['flux', 'turbo', 'nanobanana', 'gptimage', 'seedream', 'klein'];
      }
  }

  async function loadAiModels() {
      try {
          const r = await fetch('https://gen.pollinations.ai/text/models');
          const d = await r.json();
          const items = Array.isArray(d) ? d : (Array.isArray(d.data) ? d.data : []);
          _aiModels = items.map(x => ({
              id: x.name || x.id,
              supportsTools: (x.tools === true) || (Array.isArray(x.capabilities) && x.capabilities.includes('tools'))
          })).filter(x => !!x.id);
      } catch (e) {
          _aiModels = [
              { id: 'openai', supportsTools: true },
              { id: 'claude', supportsTools: true },
              { id: 'llama', supportsTools: false }
          ];
      }
  }

  // ── Scheduler heartbeat indicator (header) ──────────────────────────
  async function checkHeartbeat() {
    try {
      const data = await api({ action: 'scheduler_heartbeat' }, 'GET');
      const dot = document.getElementById('heartbeatDot');
      if (!data.last_seen) { dot.style.background = 'var(--red)'; return; }
      const lastSeen = new Date(data.last_seen + ' Z');
      const serverNow = new Date(data.server_time + ' Z');
      const diffSec = (serverNow - lastSeen) / 1000;
      dot.style.background = diffSec <= 15 ? 'var(--green)' : 'var(--red)';
    } catch (e) {
      document.getElementById('heartbeatDot').style.background = 'var(--red)';
    }
  }

  // ── Workflows list / CRUD ────────────────────────────────────────────
  async function loadWorkflows(page) {
    page = page || _pg.workflowsList.page || 1;
    try {
      const data = await api({ action: 'list_workflows', page, limit: _pg.workflowsList.limit });
      _workflows = data.workflows || [];
      _pg.workflowsList = { page: data.page || page, limit: data.limit || _pg.workflowsList.limit, total_pages: data.total_pages || 1 };
      renderWorkflowsList();
    } catch (e) { toast('Error loading workflows: ' + e.message, 'error'); }
  }

  function renderWorkflowsList() {
    const list = document.getElementById('workflowsList');
    if (_workflows.length === 0) {
      list.innerHTML = `<div class="empty-state"><div class="empty-icon">⚙</div>No workflows yet</div>`;
      renderPager('workflowsList');
      return;
    }
    list.innerHTML = _workflows.map(w => `
      <div class="wf-item" onclick="WF.openStartRunModal(${w.id})">
        <div class="wf-item-body">
          <div class="wf-item-title">${escHtml(w.title)}</div>
          <div class="wf-item-meta">
            <span>${(w.steps || []).length} step${(w.steps||[]).length === 1 ? '' : 's'}</span>
            ${w.category ? `<span class="status-chip active" style="font-size:0.56rem;">${escHtml(w.category)}</span>` : ''}
            <span>·</span>
            <span style="text-decoration:underline;cursor:pointer;margin-left:auto;" onclick="event.stopPropagation();WF.openEditWorkflowModal(${w.id})">edit</span>
            <span style="text-decoration:underline;cursor:pointer;margin-left:8px;" onclick="event.stopPropagation();WF.cloneWorkflow(${w.id})">clone</span><span style="text-decoration:underline;cursor:pointer;margin-left:8px;color:var(--teal);" onclick="event.stopPropagation();WF.openBlueprintModal(${w.id})">blueprint</span>
          </div>
        </div>
      </div>`).join('');
    renderPager('workflowsList');
  }

  function refreshWtfCategorySuggestions() {
    const dl = document.getElementById('wtfCategorySuggestions');
    if (!dl) return;
    const cats = new Set(['comic_production', 'continuity_json', 'automation']);
    (_workflows || []).forEach(w => {
      if (w.category && String(w.category).trim() !== '') cats.add(String(w.category).trim());
    });
    dl.innerHTML = Array.from(cats).map(c => `<option value="${escAttr(c)}">`).join('');
  }

  async function cloneWorkflow(id) {
    if(!confirm('Clone this workflow?')) return;
    try {
      await api({ action: 'clone_workflow', id: parseInt(id) });
      toast('Workflow cloned', 'success');
      await loadWorkflows(_pg.workflowsList.page);
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  function openNewWorkflowModal() {
    document.getElementById('workflowModalTitle').textContent = 'New Workflow';
    document.getElementById('editWorkflowId').value = '';
    document.getElementById('editWorkflowTitle').value = '';
    refreshWtfCategorySuggestions();
    document.getElementById('editWorkflowCategory').value = '';
    document.getElementById('editWorkflowDescription').value = '';
    document.getElementById('btnDeleteWorkflow').style.display = 'none';
    const stepList = document.getElementById('stepEditorList');
    stepList.innerHTML = '';
    delete stepList.dataset.sourceUiX;
    delete stepList.dataset.sourceUiY;
    addStepEditorRow();
    document.getElementById('workflowModal').classList.add('open');
  }

  function openEditWorkflowModal(id) {
    const w = _workflows.find(x => x.id === id);
    if (!w) return;
    document.getElementById('workflowModalTitle').textContent = 'Edit Workflow';
    document.getElementById('editWorkflowId').value = w.id;
    document.getElementById('editWorkflowTitle').value = w.title || '';
    refreshWtfCategorySuggestions();
    document.getElementById('editWorkflowCategory').value = w.category || '';
    document.getElementById('editWorkflowDescription').value = w.description || '';
    document.getElementById('btnDeleteWorkflow').style.display = 'inline-flex';

    const stepList = document.getElementById('stepEditorList');
    stepList.innerHTML = '';
    const srcPos = (w.steps && w.steps[0] && w.steps[0].source_ui_pos) ? w.steps[0].source_ui_pos : null;
    if (srcPos && Number.isFinite(Number(srcPos.x)) && Number.isFinite(Number(srcPos.y))) {
      stepList.dataset.sourceUiX = String(Math.round(Number(srcPos.x)));
      stepList.dataset.sourceUiY = String(Math.round(Number(srcPos.y)));
    } else {
      delete stepList.dataset.sourceUiX;
      delete stepList.dataset.sourceUiY;
    }
    (w.steps || []).forEach(s => addStepEditorRow(s));
    if ((w.steps || []).length === 0) addStepEditorRow();

    document.getElementById('workflowModal').classList.add('open');
  }

  function addStepEditorRow(step) {
    step = step || { key: '', label: '', handler_key: 'manual', config: {} };
    
    let currentLabel = step.label || '';
    if (!currentLabel) {
        currentLabel = getAutoLabel(step.handler_key);
    }
    const list = document.getElementById('stepEditorList');
    const idx = list.children.length;
    const row = document.createElement('div');
    row.className = 'step-editor-row';
    row.dataset.stepRow = '1';
    if (step.ui_pos && Number.isFinite(Number(step.ui_pos.x)) && Number.isFinite(Number(step.ui_pos.y))) {
      row.dataset.uiX = String(Math.round(Number(step.ui_pos.x)));
      row.dataset.uiY = String(Math.round(Number(step.ui_pos.y)));
    }

    const handlerOptions = Object.keys(HANDLER_LABELS).map(k =>
      `<option value="${k}" ${step.handler_key === k ? 'selected' : ''}>${HANDLER_LABELS[k]}</option>`
    ).join('');

    let isWrish = step.handler_key === 'wrish_run';
    let isScheduler = step.handler_key === 'scheduler_task';
    let isSqlish = step.handler_key === 'sqlish_run';
    let isSplash = step.handler_key === 'splash_run';
    let isSubWf = step.handler_key === 'sub_workflow';
    let isSwarmish = step.handler_key === 'swarmish_run';
    let isAgentish = step.handler_key === 'agentish_run';
    let isMdDoc = step.handler_key === 'md_doc';
    let isContinuity = step.handler_key === 'continuity_ingest';
    let isFrameBatch = step.handler_key === 'frame_batch';
    let isComicPublish = step.handler_key === 'comic_publish';
    let isNarseqPdf = step.handler_key === 'narseq_pdf';
    let mdMode = ((step.config || {}).mode || 'load');
    let mdSavedDocId = (step.config || {}).doc_id ? String((step.config || {}).doc_id) : '';
    let mdSavedDocIds = Array.isArray((step.config || {}).doc_ids) ? (step.config || {}).doc_ids.join(',') : ((step.config || {}).doc_ids || '');
    let isAiStep = AI_HANDLERS.includes(step.handler_key);
    let savedModel = (step.config || {}).model_override || '';
    let savedFallbackModel = (step.config || {}).fallback_model || '';
    let modelList = [..._aiModels];
    if (savedModel && !modelList.some(m => m.id === savedModel)) modelList.push({ id: savedModel, supportsTools: false });
    if (savedFallbackModel && !modelList.some(m => m.id === savedFallbackModel)) modelList.push({ id: savedFallbackModel, supportsTools: false });
    const modelOptions = '<option value="">-- Template / Config Default --</option>' +
        modelList.map(m => `<option value="${escAttr(m.id)}" ${savedModel === m.id ? 'selected' : ''}>${escHtml(m.supportsTools ? m.id + ' [🔧]' : m.id)}</option>`).join('');
    const fallbackOptions = '<option value="">-- No Fallback --</option>' +
        modelList.map(m => `<option value="${escAttr(m.id)}" ${savedFallbackModel === m.id ? 'selected' : ''}>${escHtml(m.supportsTools ? m.id + ' [🔧]' : m.id)}</option>`).join('');
    let configJsonStr = Object.keys(step.config||{}).length ? JSON.stringify(step.config, null, 2) : '';

    row.innerHTML = `
      <div class="step-editor-head">
        <span class="step-editor-num">Step ${idx + 1}</span>
        <div style="display:flex; gap:4px; align-items:center;">
          <button type="button" class="step-move-btn" onclick="WF.moveStepEditorRowUp(this)" title="Move Step Up"><i class="bi bi-arrow-up"></i></button>
          <button type="button" class="step-move-btn" onclick="WF.moveStepEditorRowDown(this)" title="Move Step Down"><i class="bi bi-arrow-down"></i></button>
          <button type="button" class="step-remove-btn" onclick="WF.removeStepEditorRow(this)" title="Remove Step"><i class="bi bi-x"></i></button>
        </div>
      </div>
      <div class="step-editor-grid">
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Label</label>
          <input class="ctx-input step-field-label" type="text" value="${escAttr(currentLabel)}" placeholder="e.g. Review draft">
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Handler</label>
          <select class="ctx-select step-field-handler">${handlerOptions}</select>
        </div>
      </div>
      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Key (optional, stable identifier)</label>
        <input class="ctx-input step-field-key" type="text" value="${escAttr(step.key || '')}" placeholder="e.g. review_draft">
      </div>
      <div class="step-editor-grid step-model-area" style="display: ${isAiStep ? 'grid' : 'none'}; margin-top:8px; margin-bottom:0;">
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">AI Model Override (Optional — [🔧] = tools)</label>
          <select class="ctx-select step-field-model">${modelOptions}</select>
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Fallback Model (3 Retries if Main Fails)</label>
          <select class="ctx-select step-field-fallback-model">${fallbackOptions}</select>
        </div>
      </div>
      
      <div class="wrish-config-area" style="display: ${isWrish ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
            <label class="ctx-label">Wrish Session (Leave blank to auto-create fresh session per run)</label>
            <div style="display:flex; gap:8px;">
                <select class="ctx-select wrish-session-select">
                    <option value="">-- Auto-Create New Session per Run (Recommended) --</option>
                    ${_wrishSessions.map(s => `<option value="${s.session_id}" ${(step.config||{}).wrish_session_id===s.session_id?'selected':''}>${escHtml(s.title || s.session_id)}</option>`).join('')}
                </select>
                <button type="button" class="btn-forge-secondary" style="padding: 4px 10px;" onclick="WF.generateWrishSession(this)" title="Pin a specific new UUID">Pin UUID</button>
            </div>
            <input type="text" class="ctx-input wrish-session-id" placeholder="Blank = auto-create fresh Wrish session each run" style="margin-top:6px;" value="${escAttr((step.config||{}).wrish_session_id || '')}">
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Wrish Generator Config (Model Override above still takes precedence)</label>
            <select class="ctx-select wrish-generator-config">
                <option value="">-- Use Wrish Global Default (${escHtml(_wrishDefaultCfg)}) --</option>
                ${_wrishGenConfigs.map(c => `<option value="${escAttr(c.config_id)}" ${(step.config||{}).generator_config_id===c.config_id?'selected':''}>${escHtml(c.title)} (${escHtml(c.config_id)} · ${escHtml(c.model)})</option>`).join('')}
            </select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Initial Message (Optional static prompt; supports {{key}})</label>
            <textarea class="ctx-textarea wrish-initial-message" placeholder="Leave blank to auto-read 'prompt' / 'user_prompt' from Start Run context...">${escHtml((step.config||{}).initial_message || '')}</textarea>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Initial Prompt Context Key (Optional)</label>
            <input type="text" class="ctx-input wrish-init-msg-key" placeholder="Auto-reads user_prompt / prompt if blank" value="${escAttr((step.config||{}).initial_message_context_key || '')}">
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Max Steps</label>
            <input type="number" class="ctx-input wrish-max-steps" placeholder="100" value="${(step.config||{}).max_steps || ''}">
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Source Text Context Key (Optional)</label>
            <input type="text" class="ctx-input wrish-source-key" placeholder="e.g. worldbuilding_lore" value="${escAttr((step.config||{}).source_text_context_key || '')}">
            <div class="hint">Passes output from a prior step into this Wrish session's context.</div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Writeback Context Key (Optional)</label>
            <input type="text" class="ctx-input wrish-writeback-key" placeholder="e.g. wrish_plot_output" value="${escAttr((step.config||{}).writeback_context_key || '')}">
            <div class="hint">Saves the compiled plot back to WTF context when run finishes.</div>
          </div>
      </div>

      <div class="scheduler-config-area" style="display: ${isScheduler ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Load Preset (Optional)</label>
              <select class="ctx-select sched-preset-select">
                  <option value="">-- Select Preset --</option>
                  ${_schedWrappers.map(w => `<option value="${w.id}">${escHtml(w.name)}</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Target Task</label>
              <select class="ctx-select sched-task-select">
                  <option value="">-- Select Task --</option>
                  ${_schedTasks.map(t => `<option value="${t.id}" ${step.config.scheduled_task_id == t.id ? 'selected' : ''}>${escHtml(t.name)}</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Arguments Override</label>
              <input type="text" class="ctx-input sched-args" placeholder="e.g. --ids={{sqlish_out.ids}}" value="${escAttr(step.config.args !== undefined ? step.config.args : '')}">
              <div class="hint">Use <code>{{context_key.subkey}}</code> to dynamically inject outputs from prior steps! Arrays are converted to comma-separated strings automatically.</div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Wait Mode</label>
              <select class="ctx-select sched-wait-mode">
                  <option value="trigger_new" ${(step.config||{}).wait_mode !== 'watch_latest' ? 'selected' : ''}>Trigger New & Wait</option>
                  <option value="watch_latest" ${(step.config||{}).wait_mode === 'watch_latest' ? 'selected' : ''}>Watch Latest Run (Don't Trigger)</option>
              </select>
          </div>
      </div>

      <div class="sqlish-config-area" style="display: ${isSqlish ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Target Template</label>
              <select class="ctx-select sqlish-template-select">
                  <option value="">-- Select Sqlish Template --</option>
                  ${_sqlishTemplates.map(t => `<option value="${t.id}" ${step.config.template_id == t.id ? 'selected' : ''}>${escHtml(t.name)} (${t.operation_type})</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Source Text Context Key (Optional)</label>
              <input type="text" class="ctx-input sqlish-source-key" placeholder="e.g. wrish_plot_output" value="${escAttr((step.config||{}).source_text_context_key || '')}">
              <div class="hint">The WTF context key holding the prose for the AI to parse. Leave blank if the template requires no parsing text.</div>
          </div>
      </div>
      
      <div class="splash-config-area" style="display: ${isSplash ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Splash Template</label>
              <select class="ctx-select splash-template-select">
                  <option value="">-- Select Splash Template --</option>
                  ${_splashTemplates.map(t => `<option value="${t.id}" ${step.config.template_id == t.id ? 'selected' : ''}>${escHtml(t.name)}</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Source Text Context Key (Optional)</label>
              <input type="text" class="ctx-input splash-source-key" placeholder="e.g. wrish_plot_output" value="${escAttr((step.config||{}).source_text_context_key || '')}">
              <div class="hint">The WTF context key holding the prose to feed into the Writers' Room.</div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input splash-writeback-key" placeholder="e.g. splash_script_output" value="${escAttr((step.config||{}).writeback_context_key || '')}">
              <div class="hint">Saves the final script back to WTF context for downstream steps (e.g. Sqlish).</div>
          </div>
      </div>
      
      <div class="subwf-config-area" style="display: ${isSubWf ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Target Workflow</label>
              <select class="ctx-select subwf-target-select">
                  <option value="">-- Select Workflow to Run --</option>
                  ${_workflows.map(w => `<option value="${w.id}" ${step.config.workflow_id == w.id ? 'selected' : ''}>${escHtml(w.title)}</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Input Mapping (JSON)</label>
              <textarea class="ctx-textarea subwf-input-mapping" placeholder='{"child_context_key": "parent_context_key"}'>${escHtml(step.config.input_mapping ? JSON.stringify(step.config.input_mapping) : '')}</textarea>
              <div class="hint">Injects variables from this workflow into the child's starting context.</div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Output Mapping (JSON)</label>
              <textarea class="ctx-textarea subwf-output-mapping" placeholder='{"parent_context_key": "child_context_key"}'>${escHtml(step.config.output_mapping ? JSON.stringify(step.config.output_mapping) : '')}</textarea>
              <div class="hint">Extracts variables from the child's final context back into this workflow.</div>
          </div>
      </div>
      
      <div class="swarmish-config-area" style="display: ${isSwarmish ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Swarmish Template</label>
              <select class="ctx-select swarmish-template-select">
                  <option value="">-- Select Swarmish Template --</option>
                  ${_swarmishTemplates.map(t => `<option value="${t.id}" ${step.config.template_id == t.id ? 'selected' : ''}>${escHtml(t.name)} (${escHtml(t.target_type)})</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Splitter Input Context Key (Phase 1 — to Split / Fan)</label>
              <input type="text" class="ctx-input swarmish-source-key" placeholder="e.g. wrish_plot_output" value="${escAttr((step.config||{}).source_text_context_key || '')}">
              <div class="hint">Single input text (or JSON array) fed into Swarmish's Phase 1 Splitter.</div>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Shared Worker Context Keys (Phase 2 — comma-separated)</label>
              <input type="text" class="ctx-input swarmish-shared-key" placeholder="e.g. worldbuilding_lore, prompt" value="${escAttr((step.config||{}).shared_text_context_key || '')}">
              <div class="hint">One or more context keys passed intact to every Phase 2 child worker (never fed to the Splitter).</div>
              <div class="swarmish-shared-warn" style="display:${((step.config||{}).shared_text_context_key || '').trim() === '' ? 'block' : 'none'}; margin-top:6px; padding:6px 8px; border-radius:4px; border:1px solid var(--amber); background:var(--amber-dim); color:var(--amber); font-family:var(--mono); font-size:0.65rem; line-height:1.4;">
                <i class="bi bi-exclamation-triangle-fill"></i> Currently no input is wired to Shared — Phase 2 workers will receive only their split item (no shared lore/context).
              </div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input swarmish-writeback-key" placeholder="e.g. swarmish_merged_output" value="${escAttr((step.config||{}).writeback_context_key || '')}">
              <div class="hint">Stores the merged Swarmish output back into WTF context.</div>
          </div>
      </div>

      <div class="continuity-config-area" style="display: ${isContinuity ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Source Text Context Key (Required)</label>
              <input type="text" class="ctx-input continuity-source-key" placeholder="e.g. splash_script_output" value="${escAttr((step.config||{}).source_text_context_key || '')}">
              <div class="hint">The WTF context key holding the JSON payload containing 'continuity_tags_new' and/or 'sketches'.</div>
          </div>
          <div class="ctx-group" style="margin-bottom:0; margin-top:12px;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input continuity-writeback-key" placeholder="e.g. ingest_result" value="${escAttr((step.config||{}).writeback_context_key || '')}">
              <div class="hint">Saves <code>{min_id, max_id, count, ids, has_new_tags, processed_tags}</code> back to WTF context for downstream steps.</div>
          </div>
      </div>
      
      <div class="agentish-config-area" style="display: ${isAgentish ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Agentish Template (Bounded Agent)</label>
              <select class="ctx-select agentish-template-select">
                  <option value="">-- Select Agentish Template --</option>
                  ${_agentishTemplates.map(t => `<option value="${t.id}" ${step.config.template_id == t.id ? 'selected' : ''}>${escHtml(t.name)} (${escHtml(t.tool_profile)}${t.recipe_slug ? ' · ' + escHtml(t.recipe_slug) : ''})</option>`).join('')}
              </select>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Kickstarter Template (Optional)</label>
              <select class="ctx-select agentish-kickstarter-select">
                  <option value="">-- None (Use Template Default / Raw Source) --</option>
                  ${_kickstarters.map(k => `<option value="${k.id}" ${(step.config||{}).kickstarter_id == k.id ? 'selected' : ''}>${escHtml(k.title)} (${escHtml(k.slug)})</option>`).join('')}
              </select>
              <div class="hint">Compiles a Chatty Kickstarter into this step's prompt. Supports <code>{{source}}</code>, <code>{{shared}}</code>, or <code>{{context_key}}</code>.</div>
          </div>
          <div class="agentish-ks-fields" style="display:none; padding:8px; margin-bottom:10px; background:var(--bg); border:1px dashed var(--border-glow); border-radius:var(--radius);"></div>
          <div class="ctx-group">
              <label class="ctx-label">Source Text Context Key (Optional)</label>
              <input type="text" class="ctx-input agentish-source-key" placeholder="e.g. wrish_plot_output" value="${escAttr((step.config||{}).source_text_context_key || '')}">
              <div class="hint">Passed as {{source}} into the bounded agent's task prompt.</div>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Shared Context Key (Optional)</label>
              <input type="text" class="ctx-input agentish-shared-key" placeholder="e.g. worldbuilding_lore" value="${escAttr((step.config||{}).shared_text_context_key || '')}">
              <div class="hint">Passed as {{shared}} alongside {{source}}.</div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input agentish-writeback-key" placeholder="e.g. agent_output" value="${escAttr((step.config||{}).writeback_context_key || '')}">
              <div class="hint">Stores the agent's final text or parsed JSON output back into WTF context.</div>
          </div>
      </div>

      <div class="mddoc-config-area" style="display: ${isMdDoc ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Mode</label>
              <select class="ctx-select mddoc-mode">
                  <option value="load" ${mdMode === 'load' ? 'selected' : ''}>Load MD Doc → Context (Read from DB)</option>
                  <option value="save" ${mdMode === 'save' ? 'selected' : ''}>Save / Update MD Doc ← Context (Write to DB)</option>
                  <option value="append" ${mdMode === 'append' ? 'selected' : ''}>Append Context → Existing MD Doc</option>
              </select>
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Category Filter</label>
                  <select class="ctx-select mddoc-cat-filter">
                      <option value="">-- All Categories --</option>
                      ${_mdCategories.map(c => `<option value="${c.id}">${escHtml(c.name)}</option>`).join('')}
                  </select>
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Search Docs</label>
                  <input type="search" class="ctx-input mddoc-search" placeholder="Title or #ID…">
              </div>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Target MD Document</label>
              <select class="ctx-select mddoc-doc-select"></select>
          </div>
          <div class="ctx-group mddoc-load-only" style="display: ${mdMode === 'load' ? 'block' : 'none'};">
              <label class="ctx-label">Extra Doc IDs CSV (Optional — multi-doc)</label>
              <input type="text" class="ctx-input mddoc-doc-ids" placeholder="e.g. 1593,1594" value="${escAttr(mdSavedDocIds)}">
          </div>
          <div class="ctx-group mddoc-save-only" style="display: ${mdMode === 'save' ? 'block' : 'none'};">
              <label class="ctx-label">Doc Name (for new doc or rename; supports {{key}})</label>
              <input type="text" class="ctx-input mddoc-doc-name" placeholder="e.g. Agent Report" value="${escAttr((step.config||{}).doc_name || '')}">
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Dynamic Doc ID Context Key (Optional)</label>
              <input type="text" class="ctx-input mddoc-doc-id-key" placeholder="e.g. target_doc_id" value="${escAttr((step.config||{}).doc_id_context_key || '')}">
              <div class="hint">Overrides selected doc if this key exists in run context.</div>
          </div>
          <div class="ctx-group mddoc-load-only" style="display: ${mdMode === 'load' ? 'block' : 'none'};">
              <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.72rem; color:var(--text);">
                  <input type="checkbox" class="mddoc-include-header" ${((step.config||{}).include_header) ? 'checked' : ''}> Prepend <code># Title (doc #ID)</code> header
              </label>
          </div>
          <div class="ctx-group mddoc-write-only" style="display: ${mdMode !== 'load' ? 'block' : 'none'};">
              <label class="ctx-label">Source Text Context Key (Input)</label>
              <input type="text" class="ctx-input mddoc-source-key" placeholder="e.g. agent_output" value="${escAttr((step.config||{}).source_text_context_key || '')}">
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (${mdMode === 'load' ? 'Output' : 'Optional Pass-Through'})</label>
              <input type="text" class="ctx-input mddoc-writeback-key" placeholder="e.g. md_doc_content" value="${escAttr((step.config||{}).writeback_context_key || (isMdDoc && mdMode === 'load' ? 'md_doc_content' : ''))}">
              <div class="hint">Wire this to Agentish / Splash / Wrish / Swarmish Source in Visual Wiring.</div>
          </div>
      </div>

      <div class="framebatch-config-area" style="display: ${isFrameBatch ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div style="font-family:var(--mono); font-size:0.65rem; color:var(--teal); margin-bottom:8px;">
            System Defaults: ${escHtml((_frameDefaults||[]).map(d => `${d.scope}: ${d.provider_name}/${d.endpoint_code}${d.model_override ? ' ['+d.model_override+']' : ''}`).join(' · ') || 'default')}
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Source Sketch IDs Context Key (Required)</label>
              <input type="text" class="ctx-input framebatch-source-key" placeholder="e.g. ingest_result (reads .ids)" value="${escAttr((step.config||{}).source_text_context_key || '')}">
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Parallel Workers (1–6)</label>
                  <input type="number" class="ctx-input framebatch-concurrency" min="1" max="6" value="${(step.config||{}).concurrency || 4}">
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Items / Worker</label>
                  <input type="number" class="ctx-input framebatch-batch" min="1" max="20" value="${(step.config||{}).batch_per_worker || 2}">
              </div>
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Default Scope Fallback</label>
                  <select class="ctx-select framebatch-scope">
                      <option value="global" ${((step.config||{}).worker_scope || 'global') === 'global' ? 'selected' : ''}>global (Cron Default)</option>
                      <option value="manual" ${((step.config||{}).worker_scope || '') === 'manual' ? 'selected' : ''}>manual (Ad-hoc Default)</option>
                  </select>
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Endpoint Override</label>
                  <select class="ctx-select framebatch-endpoint">
                      <option value="">-- System Default --</option>
                      ${_frameEndpoints.map(ep => `<option value="${ep.id}" ${parseInt((step.config||{}).endpoint_id,10)===parseInt(ep.id,10)?'selected':''}>${escHtml(ep.provider_name)} — ${escHtml(ep.endpoint_code)}</option>`).join('')}
                  </select>
              </div>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Image Model Override (Blank = System Default)</label>
              <select class="ctx-select framebatch-model">
                  <option value="">-- System Default --</option>
                  ${(() => {
                      const savedImgM = (step.config||{}).image_model || '';
                      const list = [..._imgModels];
                      if (savedImgM && !list.includes(savedImgM)) list.push(savedImgM);
                      return list.map(m => `<option value="${escAttr(m)}" ${savedImgM===m?'selected':''}>${escHtml(m)}</option>`).join('');
                  })()}
              </select>
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Width Override (0=default)</label>
                  <input type="number" class="ctx-input framebatch-width" placeholder="0" value="${(step.config||{}).width || ''}">
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Height Override (0=default)</label>
                  <input type="number" class="ctx-input framebatch-height" placeholder="0" value="${(step.config||{}).height || ''}">
              </div>
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Style Limit (0=all)</label>
                  <input type="number" class="ctx-input framebatch-style-limit" placeholder="0" value="${(step.config||{}).style_limit || ''}">
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Style Offset</label>
                  <input type="number" class="ctx-input framebatch-style-offset" placeholder="0" value="${(step.config||{}).style_offset || ''}">
              </div>
          </div>
          <div class="ctx-group">
              <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.72rem; color:var(--text);">
                  <input type="checkbox" class="framebatch-nostyles" ${((step.config||{}).no_styles) ? 'checked' : ''}> No Styles (raw prompt only)
              </label>
          </div>
          <div style="border-top:1px dashed var(--border); padding-top:8px; margin-top:4px; margin-bottom:8px;">
              <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.72rem; color:var(--teal); margin-bottom:6px;">
                  <input type="checkbox" class="framebatch-autorewrite" ${((step.config||{}).auto_rewrite_failed !== false) ? 'checked' : ''}> Auto-Rewrite Failed Prompts (v2.1 Spec before Superfish)
              </label>
              <div class="step-editor-grid">
                  <div class="ctx-group" style="margin-bottom:0;">
                      <label class="ctx-label">Max Rewrite Passes (0–2)</label>
                      <input type="number" class="ctx-input framebatch-rw-passes" min="0" max="2" value="${(step.config||{}).max_rewrite_passes !== undefined ? (step.config||{}).max_rewrite_passes : 1}">
                  </div>
                  <div class="ctx-group" style="margin-bottom:0;">
                      <label class="ctx-label">Rewrite AI Model</label>
                      <select class="ctx-select framebatch-rw-model">
                          <option value="">-- Config Default (sketch_prompt_rewriter_v1) --</option>
                          ${(() => {
                              const savedRwM = (step.config||{}).rewrite_model || '';
                              const list = [..._aiModels];
                              if (savedRwM && !list.some(m => m.id === savedRwM)) list.push({ id: savedRwM, supportsTools: false });
                              return list.map(m => `<option value="${escAttr(m.id)}" ${savedRwM===m.id?'selected':''}>${escHtml(m.id)}</option>`).join('');
                          })()}
                      </select>
                  </div>
              </div>
              <div class="ctx-group" style="margin-top:8px; margin-bottom:0;">
                  <label class="ctx-label">Rewrite Fallback Model (3 Retries if Main Fails)</label>
                  <select class="ctx-select framebatch-rw-fallback-model">
                      <option value="">-- No Fallback --</option>
                      ${(() => {
                          const savedRwFb = (step.config||{}).rewrite_fallback_model || '';
                          const list = [..._aiModels];
                          if (savedRwFb && !list.some(m => m.id === savedRwFb)) list.push({ id: savedRwFb, supportsTools: false });
                          return list.map(m => `<option value="${escAttr(m.id)}" ${savedRwFb===m.id?'selected':''}>${escHtml(m.id)}</option>`).join('');
                      })()}
                  </select>
              </div>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">Add to Prompt (Optional)</label>
              <input type="text" class="ctx-input framebatch-addprompt" placeholder="Optional suffix..." value="${escAttr((step.config||{}).add_to_prompt || '')}">
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input framebatch-writeback-key" placeholder="e.g. frame_batch_result" value="${escAttr((step.config||{}).writeback_context_key || '')}">
          </div>
      </div>
      <div class="comicpublish-config-area" style="display: ${isComicPublish ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div class="ctx-group">
              <label class="ctx-label">Source Sketch IDs / Frame Batch Context Key (Required)</label>
              <input type="text" class="ctx-input cp-source-key" placeholder="e.g. ingest_result or frame_batch_result" value="${escAttr((step.config||{}).source_text_context_key || '')}">
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Target Magazine Series</label>
                  <select class="ctx-select cp-series-select">
                      <option value="">-- Auto-Create New Series (House Defaults) --</option>
                      ${_cpSeries.map(s => `<option value="${s.id}" ${parseInt((step.config||{}).series_id,10)===parseInt(s.id,10)?'selected':''}>#${s.id}: ${escHtml(s.title)}</option>`).join('')}
                  </select>
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Target Cinemagic</label>
                  <select class="ctx-select cp-cinemagic-select">
                      <option value="">-- Auto-Create / Reuse Series Collection --</option>
                      ${_cpCinemagics.map(cm => `<option value="${cm.id}" ${parseInt((step.config||{}).cinemagic_id,10)===parseInt(cm.id,10)?'selected':''}>#${cm.id}: ${escHtml(cm.name)}</option>`).join('')}
                  </select>
              </div>
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Series / Episode Title (Optional)</label>
                  <input type="text" class="ctx-input cp-title" placeholder="Auto-derived from prompt/sketches" value="${escAttr((step.config||{}).series_title || (step.config||{}).episode_title || '')}">
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Sequence Category</label>
                  <select class="ctx-select cp-category">
                      <option value="0">-- Default (0) --</option>
                      ${_cpCategories.map(cat => `<option value="${cat.id}" ${parseInt((step.config||{}).category_id,10)===parseInt(cat.id,10)?'selected':''}>${escHtml(cat.name)}</option>`).join('')}
                  </select>
              </div>
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Cover Handling (RULE 0)</label>
                  <select class="ctx-select cp-cover-mode">
                      <option value="auto_cover_name" ${((step.config||{}).cover_mode || 'auto_cover_name') === 'auto_cover_name' ? 'selected' : ''}>Auto-detect COVER_ name</option>
                      <option value="last_is_cover" ${((step.config||{}).cover_mode || '') === 'last_is_cover' ? 'selected' : ''}>Last sketch is Cover</option>
                      <option value="all_scenes" ${((step.config||{}).cover_mode || '') === 'all_scenes' ? 'selected' : ''}>All Scenes (No Cover)</option>
                  </select>
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Languages CSV</label>
                  <input type="text" class="ctx-input cp-langs" placeholder="en" value="${escAttr((step.config||{}).languages || 'en')}">
              </div>
          </div>
          <div style="display:flex;gap:14px;flex-wrap:wrap;margin:8px 0;font-family:var(--mono);font-size:0.7rem;">
              <label style="display:flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" class="cp-house" ${((step.config||{}).enforce_house_defaults !== false) ? 'checked' : ''}> House Defaults (anime_bleed + A4_auto + no texts/fuki)</label>
              <label style="display:flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" class="cp-nucovers" ${((step.config||{}).add_cover_to_nucovers) ? 'checked' : ''}> Also add cover to NUCOVERS (#7)</label>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input cp-writeback-key" placeholder="e.g. pdf_result" value="${escAttr((step.config||{}).writeback_context_key || '')}">
          </div>
      </div>
      <div class="narseqpdf-config-area" style="display: ${isNarseqPdf ? 'block' : 'none'}; padding: 10px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); margin-top: 8px;">
          <div style="font-family:var(--mono); font-size:0.65rem; color:var(--teal); margin-bottom:8px;">
            Ephemeral PDF (No Series, No Stored Files). IDs are supplied at runtime when starting the run or via an upstream step.
          </div>
          <div class="step-editor-grid">
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Runtime Input Mode</label>
                  <select class="ctx-select np-input-mode">
                      <option value="auto" ${((step.config||{}).input_mode || 'auto') === 'auto' ? 'selected' : ''}>Auto (Sequence / MapRun / FrameBatch)</option>
                      <option value="sequence" ${((step.config||{}).input_mode || '') === 'sequence' ? 'selected' : ''}>Narrative Sequence ID</option>
                      <option value="map_run" ${((step.config||{}).input_mode || '') === 'map_run' ? 'selected' : ''}>Map Run ID</option>
                  </select>
              </div>
              <div class="ctx-group" style="margin-bottom:0;">
                  <label class="ctx-label">Source Context Key (Optional)</label>
                  <input type="text" class="ctx-input np-source-key" placeholder="e.g. frame_batch_result (or blank for runtime keys)" value="${escAttr((step.config||{}).source_text_context_key || '')}">
              </div>
          </div>
          <div class="ctx-group">
              <label class="ctx-label">PyAPI URL Override (Optional)</label>
              <input type="text" class="ctx-input np-pyapi-url" placeholder="Leave blank for system default (http://127.0.0.1:8009)" value="${escAttr((step.config||{}).pyapi_url || '')}">
          </div>
          <div style="display:flex;gap:12px;flex-wrap:wrap;margin:6px 0 8px;font-family:var(--mono);font-size:0.68rem;color:var(--text-dim);">
              <span>Profile: <strong style="color:var(--amber);">anime_bleed · A4_auto · full upright/landscape · no texts · no fuki</strong></span>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
              <label class="ctx-label">Writeback Context Key (Optional)</label>
              <input type="text" class="ctx-input np-writeback-key" placeholder="e.g. pdf_result" value="${escAttr((step.config||{}).writeback_context_key || '')}">
          </div>
      </div>
      <div class="json-config-area" style="display: ${(!isWrish && !isScheduler && !isSqlish && !isSplash && !isSubWf && !isSwarmish && !isAgentish && !isMdDoc && !isContinuity && !isFrameBatch && !isComicPublish && !isNarseqPdf) ? 'block' : 'none'}; margin-top:8px;">
        <label class="ctx-label">Config (optional JSON — e.g. {"prompt": "..."})</label>
        <textarea class="ctx-textarea step-field-config" style="min-height:44px;" placeholder="${escAttr(HANDLER_CONFIG_HINTS[step.handler_key] || '')}">${escHtml(configJsonStr)}</textarea>
      </div>
    `;
    list.appendChild(row);

    const handlerSelect = row.querySelector('.step-field-handler');
    const modelArea = row.querySelector('.step-model-area');
    const modelOverrideSel = row.querySelector('.step-field-model');
    const fallbackModelSel = row.querySelector('.step-field-fallback-model');
    const jsonArea = row.querySelector('.json-config-area');
    const wrishArea = row.querySelector('.wrish-config-area');
    const schedArea = row.querySelector('.scheduler-config-area');
    const sqlishArea = row.querySelector('.sqlish-config-area');
    const splashArea = row.querySelector('.splash-config-area');
    const subwfArea = row.querySelector('.subwf-config-area');
    const swarmishArea = row.querySelector('.swarmish-config-area');
    const swarmishTpl = row.querySelector('.swarmish-template-select');
    const swarmishSrcKey = row.querySelector('.swarmish-source-key');
    const swarmishSharedKey = row.querySelector('.swarmish-shared-key');
    const swarmishSharedWarn = row.querySelector('.swarmish-shared-warn');
    const swarmishWritebackKey = row.querySelector('.swarmish-writeback-key');
    const agentishArea = row.querySelector('.agentish-config-area');
    const agentishTpl = row.querySelector('.agentish-template-select');
    const agentishSrcKey = row.querySelector('.agentish-source-key');
    const agentishSharedKey = row.querySelector('.agentish-shared-key');
    const agentishWritebackKey = row.querySelector('.agentish-writeback-key');
    const mddocArea = row.querySelector('.mddoc-config-area');
    const mddocMode = row.querySelector('.mddoc-mode');
    const mddocCatFilter = row.querySelector('.mddoc-cat-filter');
    const mddocSearch = row.querySelector('.mddoc-search');
    const mddocDocSel = row.querySelector('.mddoc-doc-select');
    const mddocDocIds = row.querySelector('.mddoc-doc-ids');
    const mddocDocName = row.querySelector('.mddoc-doc-name');
    const mddocDocIdKey = row.querySelector('.mddoc-doc-id-key');
    const mddocIncludeHeader = row.querySelector('.mddoc-include-header');
    const mddocSourceKey = row.querySelector('.mddoc-source-key');
    const mddocWritebackKey = row.querySelector('.mddoc-writeback-key');
    const continuityArea = row.querySelector('.continuity-config-area');
    const fbArea = row.querySelector('.framebatch-config-area');
    const cpArea = row.querySelector('.comicpublish-config-area');
    const npArea = row.querySelector('.narseqpdf-config-area');
    const npInputMode = row.querySelector('.np-input-mode');
    const npSrcKey = row.querySelector('.np-source-key');
    const npPyUrl = row.querySelector('.np-pyapi-url');
    const npWb = row.querySelector('.np-writeback-key');
    const cpSrcKey = row.querySelector('.cp-source-key');
    const cpSeriesSel = row.querySelector('.cp-series-select');
    const cpCmSel = row.querySelector('.cp-cinemagic-select');
    const cpTitle = row.querySelector('.cp-title');
    const cpCat = row.querySelector('.cp-category');
    const cpCoverMode = row.querySelector('.cp-cover-mode');
    const cpLangs = row.querySelector('.cp-langs');
    const cpHouse = row.querySelector('.cp-house');
    const cpNucovers = row.querySelector('.cp-nucovers');
    const cpWb = row.querySelector('.cp-writeback-key');
    const fbSrcKey = row.querySelector('.framebatch-source-key');
    const fbConc = row.querySelector('.framebatch-concurrency');
    const fbBatch = row.querySelector('.framebatch-batch');
    const fbScope = row.querySelector('.framebatch-scope');
    const fbEp = row.querySelector('.framebatch-endpoint');
    const fbModel = row.querySelector('.framebatch-model');
    const fbW = row.querySelector('.framebatch-width');
    const fbH = row.querySelector('.framebatch-height');
    const fbSLim = row.querySelector('.framebatch-style-limit');
    const fbSOff = row.querySelector('.framebatch-style-offset');
    const fbNoSt = row.querySelector('.framebatch-nostyles');
    const fbAddP = row.querySelector('.framebatch-addprompt');
    const fbWb = row.querySelector('.framebatch-writeback-key');
    const fbAutoRw = row.querySelector('.framebatch-autorewrite');
    const fbRwPasses = row.querySelector('.framebatch-rw-passes');
    const fbRwModel = row.querySelector('.framebatch-rw-model');
    const fbRwFallbackModel = row.querySelector('.framebatch-rw-fallback-model');

    const continuitySrcKey = row.querySelector('.continuity-source-key');
    const continuityWritebackKey = row.querySelector('.continuity-writeback-key');
    const configField = row.querySelector('.step-field-config');
    
    // Wrish
    const wrishSessId = row.querySelector('.wrish-session-id');
    const wrishSessSel = row.querySelector('.wrish-session-select');
    const wrishGenCfg  = row.querySelector('.wrish-generator-config');
    const wrishInitMsg = row.querySelector('.wrish-initial-message');
    const wrishInitMsgKey = row.querySelector('.wrish-init-msg-key');
    const wrishMaxSteps = row.querySelector('.wrish-max-steps');
    const wrishSrcKey = row.querySelector('.wrish-source-key');
    const wrishWritebackKey = row.querySelector('.wrish-writeback-key');
    
    // Scheduler
    const schedPreset = row.querySelector('.sched-preset-select');
    const schedTask = row.querySelector('.sched-task-select');
    const schedArgs = row.querySelector('.sched-args');
    const schedWait = row.querySelector('.sched-wait-mode');

    // Sqlish
    const sqlishTpl = row.querySelector('.sqlish-template-select');
    const sqlishSrcKey = row.querySelector('.sqlish-source-key');
    
    // Splash
    const splashTpl = row.querySelector('.splash-template-select');
    const splashSrcKey = row.querySelector('.splash-source-key');
    const splashWritebackKey = row.querySelector('.splash-writeback-key');
    
    // Sub Workflow
    const subwfTarget = row.querySelector('.subwf-target-select');
    const subwfInMap = row.querySelector('.subwf-input-mapping');
    const subwfOutMap = row.querySelector('.subwf-output-mapping');

    const _autoDefaults = new Set(Object.keys(HANDLER_LABELS).map(k => getAutoLabel(k)));
    handlerSelect.addEventListener('change', () => {
        const labelInput = row.querySelector('.step-field-label');
        const curVal = labelInput.value.trim();
        if (!curVal || /Step \(\d{2}:\d{2}:\d{2}\)$/.test(curVal) || _autoDefaults.has(curVal)) {
            labelInput.value = getAutoLabel(handlerSelect.value);
        }
        
        modelArea.style.display = AI_HANDLERS.includes(handlerSelect.value) ? 'grid' : 'none';
        wrishArea.style.display = 'none';
        schedArea.style.display = 'none';
        sqlishArea.style.display = 'none';
        splashArea.style.display = 'none';
        subwfArea.style.display = 'none';
        swarmishArea.style.display = 'none';
        agentishArea.style.display = 'none';
        mddocArea.style.display = 'none';
        continuityArea.style.display = 'none';
        fbArea.style.display = 'none';
        cpArea.style.display = 'none';
        npArea.style.display = 'none';
        jsonArea.style.display = 'none';

        if (handlerSelect.value === 'wrish_run') {
            wrishArea.style.display = 'block';
            syncWrishToJson();
        } else if (handlerSelect.value === 'scheduler_task') {
            schedArea.style.display = 'block';
            syncSchedToJson();
        } else if (handlerSelect.value === 'sqlish_run') {
            sqlishArea.style.display = 'block';
            syncSqlishToJson();
        } else if (handlerSelect.value === 'splash_run') {
            splashArea.style.display = 'block';
            syncSplashToJson();
        } else if (handlerSelect.value === 'sub_workflow') {
            subwfArea.style.display = 'block';
            syncSubWfToJson();
        } else if (handlerSelect.value === 'swarmish_run') {
            swarmishArea.style.display = 'block';
            syncSwarmishToJson();
        } else if (handlerSelect.value === 'agentish_run') {
            agentishArea.style.display = 'block';
            syncAgentishToJson();
        } else if (handlerSelect.value === 'md_doc') {
            mddocArea.style.display = 'block';
            if (!mddocWritebackKey.value.trim() && mddocMode.value === 'load') {
                mddocWritebackKey.value = 'md_doc_content';
            }
            syncMdDocToJson();
        } else if (handlerSelect.value === 'continuity_ingest') {
            continuityArea.style.display = 'block';
            syncContinuityToJson();
        } else if (handlerSelect.value === 'frame_batch') {
            fbArea.style.display = 'block';
            syncFrameBatchToJson();
        } else if (handlerSelect.value === 'comic_publish') {
            cpArea.style.display = 'block';
            syncComicPublishToJson();
        } else if (handlerSelect.value === 'narseq_pdf') {
            npArea.style.display = 'block';
            syncNarseqPdfToJson();
        } else {
            jsonArea.style.display = 'block';
            configField.placeholder = HANDLER_CONFIG_HINTS[handlerSelect.value] || '';
            if (!configField.value.trim()) {
                configField.value = HANDLER_CONFIG_HINTS[handlerSelect.value] || '';
            }
        }
    });

    function attachModelOverride(cfg) {
        const m = modelOverrideSel ? modelOverrideSel.value.trim() : '';
        if (m !== '') cfg.model_override = m;
        const fb = fallbackModelSel ? fallbackModelSel.value.trim() : '';
        if (fb !== '') cfg.fallback_model = fb;
        return cfg;
    }

    function syncWrishToJson() {
        if (handlerSelect.value !== 'wrish_run') return;
        const cfg = {
            wrish_user_id: window.WTF_USER_ID
        };
        if (wrishSessId.value.trim() !== '') cfg.wrish_session_id = wrishSessId.value.trim();
        if (wrishGenCfg && wrishGenCfg.value.trim() !== '') cfg.generator_config_id = wrishGenCfg.value.trim();
        if (wrishInitMsg.value.trim() !== '') cfg.initial_message = wrishInitMsg.value.trim();
        if (wrishInitMsgKey && wrishInitMsgKey.value.trim() !== '') cfg.initial_message_context_key = wrishInitMsgKey.value.trim();
        if (wrishMaxSteps.value) cfg.max_steps = parseInt(wrishMaxSteps.value, 10);
        if (wrishSrcKey.value.trim() !== '') cfg.source_text_context_key = wrishSrcKey.value.trim();
        if (wrishWritebackKey.value.trim() !== '') cfg.writeback_context_key = wrishWritebackKey.value.trim();
        configField.value = JSON.stringify(attachModelOverride(cfg), null, 2);
    }

    function syncSchedToJson() {
        if (handlerSelect.value !== 'scheduler_task') return;
        const cfg = {
            scheduled_task_id: parseInt(schedTask.value, 10) || 0,
            wait_mode: schedWait.value
        };
        if (schedArgs.value !== '') {
            cfg.args = schedArgs.value.trim();
        }
        configField.value = JSON.stringify(cfg, null, 2);
    }

    function syncSqlishToJson() {
        if (handlerSelect.value !== 'sqlish_run') return;
        const cfg = {
            template_id: parseInt(sqlishTpl.value, 10) || 0,
        };
        if (sqlishSrcKey.value.trim() !== '') {
            cfg.source_text_context_key = sqlishSrcKey.value.trim();
        }
        configField.value = JSON.stringify(attachModelOverride(cfg), null, 2);
    }
    
    function syncSplashToJson() {
        if (handlerSelect.value !== 'splash_run') return;
        const cfg = {
            template_id: parseInt(splashTpl.value, 10) || 0,
        };
        if (splashSrcKey.value.trim() !== '') {
            cfg.source_text_context_key = splashSrcKey.value.trim();
        }
        if (splashWritebackKey.value.trim() !== '') {
            cfg.writeback_context_key = splashWritebackKey.value.trim();
        }
        configField.value = JSON.stringify(attachModelOverride(cfg), null, 2);
    }
    
    function syncSwarmishToJson() {
        if (handlerSelect.value !== 'swarmish_run') return;
        const cfg = { template_id: parseInt(swarmishTpl.value, 10) || 0 };
        if (swarmishSrcKey.value.trim() !== '') cfg.source_text_context_key = swarmishSrcKey.value.trim();
        if (swarmishSharedKey.value.trim() !== '') cfg.shared_text_context_key = swarmishSharedKey.value.trim();
        if (swarmishSharedWarn) swarmishSharedWarn.style.display = swarmishSharedKey.value.trim() === '' ? 'block' : 'none';
        if (swarmishWritebackKey.value.trim() !== '') cfg.writeback_context_key = swarmishWritebackKey.value.trim();
        configField.value = JSON.stringify(attachModelOverride(cfg), null, 2);
    }

    function syncContinuityToJson() {
        if (handlerSelect.value !== 'continuity_ingest') return;
        const cfg = {};
        if (continuitySrcKey.value.trim() !== '') {
            cfg.source_text_context_key = continuitySrcKey.value.trim();
        }
        if (continuityWritebackKey.value.trim() !== '') {
            cfg.writeback_context_key = continuityWritebackKey.value.trim();
        }
        configField.value = JSON.stringify(cfg, null, 2);
    }

    function syncSubWfToJson() {
        if (handlerSelect.value !== 'sub_workflow') return;
        const cfg = { workflow_id: parseInt(subwfTarget.value, 10) || 0 };
        try { if (subwfInMap.value.trim() !== '') cfg.input_mapping = JSON.parse(subwfInMap.value.trim()); } catch(e){}
        try { if (subwfOutMap.value.trim() !== '') cfg.output_mapping = JSON.parse(subwfOutMap.value.trim()); } catch(e){}
        configField.value = JSON.stringify(cfg, null, 2);
    }

    function syncComicPublishToJson() {
        if (handlerSelect.value !== 'comic_publish') return;
        const cfg = {
            source_text_context_key: cpSrcKey.value.trim(),
            cover_mode: cpCoverMode.value || 'auto_cover_name',
            languages: cpLangs.value.trim() || 'en',
            enforce_house_defaults: !!cpHouse.checked,
        };
        if (parseInt(cpSeriesSel.value, 10) > 0) cfg.series_id = parseInt(cpSeriesSel.value, 10);
        if (parseInt(cpCmSel.value, 10) > 0) cfg.cinemagic_id = parseInt(cpCmSel.value, 10);
        if (cpTitle.value.trim() !== '') { cfg.series_title = cpTitle.value.trim(); cfg.episode_title = cpTitle.value.trim(); }
        if (parseInt(cpCat.value, 10) > 0) cfg.category_id = parseInt(cpCat.value, 10);
        if (cpNucovers.checked) cfg.add_cover_to_nucovers = true;
        if (cpWb.value.trim() !== '') cfg.writeback_context_key = cpWb.value.trim();
        configField.value = JSON.stringify(cfg, null, 2);
    }
    [cpSrcKey, cpTitle, cpLangs, cpWb].forEach(el => el && el.addEventListener('input', syncComicPublishToJson));
    [cpSeriesSel, cpCmSel, cpCat, cpCoverMode, cpHouse, cpNucovers].forEach(el => el && el.addEventListener('change', syncComicPublishToJson));

    function syncNarseqPdfToJson() {
        if (handlerSelect.value !== 'narseq_pdf') return;
        const cfg = {
            input_mode: npInputMode.value || 'auto',
            pdf_full_upright: true,
            pdf_full_landscape: true,
            pdf_disable_texts: true,
            pdf_disable_fuki: true,
            pdf_layout: 'anime_bleed',
            pdf_page_size: 'A4_auto'
        };
        if (npSrcKey.value.trim() !== '') cfg.source_text_context_key = npSrcKey.value.trim();
        if (npPyUrl.value.trim() !== '') cfg.pyapi_url = npPyUrl.value.trim();
        if (npWb.value.trim() !== '') cfg.writeback_context_key = npWb.value.trim();
        configField.value = JSON.stringify(cfg, null, 2);
    }
    [npSrcKey, npPyUrl, npWb].forEach(el => el && el.addEventListener('input', syncNarseqPdfToJson));
    if (npInputMode) npInputMode.addEventListener('change', syncNarseqPdfToJson);

    function syncFrameBatchToJson() {
        if (handlerSelect.value !== 'frame_batch') return;
        const cfg = {
            source_text_context_key: fbSrcKey.value.trim(),
            concurrency: parseInt(fbConc.value, 10) || 4,
            batch_per_worker: parseInt(fbBatch.value, 10) || 2,
            worker_scope: fbScope.value || 'global',
        };
        if (parseInt(fbEp.value, 10) > 0) cfg.endpoint_id = parseInt(fbEp.value, 10);
        if (fbModel.value.trim() !== '') cfg.image_model = fbModel.value.trim();
        if (parseInt(fbW.value, 10) > 0) cfg.width = parseInt(fbW.value, 10);
        if (parseInt(fbH.value, 10) > 0) cfg.height = parseInt(fbH.value, 10);
        if (parseInt(fbSLim.value, 10) > 0) cfg.style_limit = parseInt(fbSLim.value, 10);
        if (parseInt(fbSOff.value, 10) > 0) cfg.style_offset = parseInt(fbSOff.value, 10);
        if (fbNoSt.checked) cfg.no_styles = 1;
        if (fbAddP.value.trim() !== '') cfg.add_to_prompt = fbAddP.value.trim();
        if (fbWb.value.trim() !== '') cfg.writeback_context_key = fbWb.value.trim();
        cfg.auto_rewrite_failed = fbAutoRw ? !!fbAutoRw.checked : true;
        cfg.max_rewrite_passes = fbRwPasses ? (parseInt(fbRwPasses.value, 10) || 0) : 1;
        if (fbRwModel && fbRwModel.value.trim() !== '') cfg.rewrite_model = fbRwModel.value.trim();
        if (fbRwFallbackModel && fbRwFallbackModel.value.trim() !== '') cfg.rewrite_fallback_model = fbRwFallbackModel.value.trim();
        configField.value = JSON.stringify(cfg, null, 2);
    }

    [fbSrcKey, fbConc, fbBatch, fbW, fbH, fbSLim, fbSOff, fbAddP, fbWb, fbRwPasses].forEach(el => el && el.addEventListener('input', syncFrameBatchToJson));
    [fbScope, fbEp, fbModel, fbNoSt, fbAutoRw, fbRwModel, fbRwFallbackModel].forEach(el => el && el.addEventListener('change', syncFrameBatchToJson));

    continuitySrcKey.addEventListener('input', syncContinuityToJson);
    continuityWritebackKey.addEventListener('input', syncContinuityToJson);

    wrishSessId.addEventListener('input', syncWrishToJson);
    if (wrishGenCfg) wrishGenCfg.addEventListener('change', syncWrishToJson);
    wrishInitMsg.addEventListener('input', syncWrishToJson);
    if (wrishInitMsgKey) wrishInitMsgKey.addEventListener('input', syncWrishToJson);
    wrishMaxSteps.addEventListener('input', syncWrishToJson);
    wrishSrcKey.addEventListener('input', syncWrishToJson);
    wrishWritebackKey.addEventListener('input', syncWrishToJson);
    
    wrishSessSel.addEventListener('change', () => {
        wrishSessId.value = wrishSessSel.value || '';
        syncWrishToJson();
    });

    schedTask.addEventListener('change', syncSchedToJson);
    schedArgs.addEventListener('input', syncSchedToJson);
    schedWait.addEventListener('change', syncSchedToJson);

    schedPreset.addEventListener('change', () => {
        const wId = parseInt(schedPreset.value, 10);
        const w = _schedWrappers.find(x => x.id === wId);
        if (w) {
            schedTask.value = w.task_id;
            schedArgs.value = w.fixed_args || '';
            syncSchedToJson();
        }
    });

    sqlishTpl.addEventListener('change', syncSqlishToJson);
    sqlishSrcKey.addEventListener('input', syncSqlishToJson);
    
    splashTpl.addEventListener('change', syncSplashToJson);
    splashSrcKey.addEventListener('input', syncSplashToJson);
    splashWritebackKey.addEventListener('input', syncSplashToJson);
    
    swarmishTpl.addEventListener('change', syncSwarmishToJson);
    swarmishSrcKey.addEventListener('input', syncSwarmishToJson);
    swarmishSharedKey.addEventListener('input', syncSwarmishToJson);
    swarmishWritebackKey.addEventListener('input', syncSwarmishToJson);

    const agentishKsSel = row.querySelector('.agentish-kickstarter-select');
    const agentishKsBox = row.querySelector('.agentish-ks-fields');
    let _savedAgentishKsVals = Object.assign({}, (step.config || {}).kickstarter_values || {});

    function renderAgentishKsFields() {
        if (!agentishKsSel || !agentishKsBox) return;
        const ksId = parseInt(agentishKsSel.value, 10) || 0;
        const ks = _kickstarters.find(x => x.id === ksId);
        if (!ks || !Array.isArray(ks.fields) || !ks.fields.length) {
            agentishKsBox.style.display = 'none';
            agentishKsBox.innerHTML = '';
            return;
        }
        agentishKsBox.style.display = 'block';
        agentishKsBox.innerHTML = ks.fields.map(f => {
            const curVal = (_savedAgentishKsVals[f.key] !== undefined) ? String(_savedAgentishKsVals[f.key]) : (f.default !== undefined ? String(f.default) : '');
            if (f.type === 'wtf_workflow_select') {
                const opts = '<option value="">-- Select WTF Workflow --</option>' +
                    _workflows.map(w => `<option value="${w.id}" ${String(curVal) === String(w.id) ? 'selected' : ''}>#${w.id}: ${escHtml(w.title)}</option>`).join('');
                return `<div class="ctx-group" style="margin-bottom:8px;"><label class="ctx-label">${escHtml(f.label)}</label><select class="ctx-select agentish-ks-val" data-ks-key="${escAttr(f.key)}" data-ks-type="wtf_workflow_select">${opts}</select></div>`;
            }
            if (f.type === 'textarea') {
                return `<div class="ctx-group" style="margin-bottom:8px;"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;"><label class="ctx-label" style="margin-bottom:0;">${escHtml(f.label)}</label><button type="button" class="btn-forge-secondary" style="padding:1px 7px;font-size:0.6rem;" onclick="WF.attachFileToAgentishField(this)">📎 Attach</button></div><textarea class="ctx-textarea agentish-ks-val" data-ks-key="${escAttr(f.key)}" data-ks-type="textarea" placeholder="${escAttr(f.placeholder || 'Paste value or use {{source}} / {{shared}}')}">${escHtml(curVal)}</textarea></div>`;
            }
            if (f.type === 'select') {
                const rawOpts = Array.isArray(f.options) ? f.options : String(f.options || '').split(',').map(s => s.trim()).filter(Boolean);
                const opts = rawOpts.map(o => `<option value="${escAttr(o)}" ${curVal === o ? 'selected' : ''}>${escHtml(o)}</option>`).join('');
                return `<div class="ctx-group" style="margin-bottom:8px;"><label class="ctx-label">${escHtml(f.label)}</label><select class="ctx-select agentish-ks-val" data-ks-key="${escAttr(f.key)}" data-ks-type="select">${opts}</select></div>`;
            }
            if (f.type === 'checkbox') {
                const chk = (curVal === 'yes' || curVal === '1' || curVal === 'true') ? 'checked' : '';
                return `<div class="ctx-group" style="margin-bottom:8px;"><label style="display:flex;align-items:center;gap:6px;font-family:var(--mono);font-size:0.7rem;cursor:pointer;"><input type="checkbox" class="agentish-ks-val" data-ks-key="${escAttr(f.key)}" data-ks-type="checkbox" ${chk}> ${escHtml(f.label)}</label></div>`;
            }
            return `<div class="ctx-group" style="margin-bottom:8px;"><label class="ctx-label">${escHtml(f.label)}</label><input type="${f.type === 'number' ? 'number' : 'text'}" class="ctx-input agentish-ks-val" data-ks-key="${escAttr(f.key)}" data-ks-type="${escAttr(f.type || 'text')}" value="${escAttr(curVal)}" placeholder="${escAttr(f.placeholder || '')}"></div>`;
        }).join('');

        agentishKsBox.querySelectorAll('.agentish-ks-val').forEach(el => {
            el.addEventListener('input', syncAgentishToJson);
            el.addEventListener('change', syncAgentishToJson);
        });
    }

    function syncAgentishToJson() {
        if (handlerSelect.value !== 'agentish_run') return;
        const cfg = { template_id: parseInt(agentishTpl.value, 10) || 0 };
        const ksId = agentishKsSel ? (parseInt(agentishKsSel.value, 10) || 0) : 0;
        if (ksId > 0) {
            cfg.kickstarter_id = ksId;
            const vals = {};
            agentishKsBox.querySelectorAll('.agentish-ks-val').forEach(el => {
                const k = el.dataset.ksKey;
                const t = el.dataset.ksType;
                if (t === 'checkbox') vals[k] = el.checked ? 'yes' : '';
                else vals[k] = el.value;
            });
            _savedAgentishKsVals = vals;
            cfg.kickstarter_values = vals;
        }
        if (agentishSrcKey.value.trim() !== '') cfg.source_text_context_key = agentishSrcKey.value.trim();
        if (agentishSharedKey.value.trim() !== '') cfg.shared_text_context_key = agentishSharedKey.value.trim();
        if (agentishWritebackKey.value.trim() !== '') cfg.writeback_context_key = agentishWritebackKey.value.trim();
        configField.value = JSON.stringify(attachModelOverride(cfg), null, 2);
    }

    if (isAgentish && agentishKsSel && agentishKsSel.value) {
        renderAgentishKsFields();
    }
    agentishTpl.addEventListener('change', () => {
        const tObj = _agentishTemplates.find(x => String(x.id) === String(agentishTpl.value));
        if (tObj && tObj.kickstarter_id && agentishKsSel && !agentishKsSel.value) {
            agentishKsSel.value = String(tObj.kickstarter_id);
            renderAgentishKsFields();
        }
        syncAgentishToJson();
    });
    if (agentishKsSel) {
        agentishKsSel.addEventListener('change', () => {
            renderAgentishKsFields();
            syncAgentishToJson();
        });
    }
    agentishSrcKey.addEventListener('input', syncAgentishToJson);
    agentishSharedKey.addEventListener('input', syncAgentishToJson);
    agentishWritebackKey.addEventListener('input', syncAgentishToJson);

    function populateMdDocSelect(preserveVal) {
        const catId = mddocCatFilter.value;
        const q = mddocSearch.value.trim().toLowerCase();
        const curVal = preserveVal !== undefined ? String(preserveVal) : mddocDocSel.value;
        const filtered = _mdDocs.filter(d => {
            if (catId && String(d.category_id || '') !== catId) return false;
            if (q) {
                const hay = `#${d.id} ${d.name || ''} ${d.category_name || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
        let opts = `<option value="">${mddocMode.value === 'save' ? '-- Create New Doc (use Doc Name) --' : '-- Select MD Document --'}</option>`;
        const limited = filtered.slice(0, 250);
        if (curVal && !limited.some(d => String(d.id) === curVal)) {
            const exact = _mdDocs.find(d => String(d.id) === curVal);
            if (exact) {
                const kb = Math.max(1, Math.round((exact.content_len || 0) / 1024));
                opts += `<option value="${exact.id}">#${exact.id} — ${escHtml(exact.name)}${exact.category_name ? ' [' + escHtml(exact.category_name) + ']' : ''} (~${kb}KB)</option>`;
            } else {
                opts += `<option value="${escAttr(curVal)}">#${escHtml(curVal)} — (Saved Doc)</option>`;
            }
        }
        limited.forEach(d => {
            const kb = Math.max(1, Math.round((d.content_len || 0) / 1024));
            opts += `<option value="${d.id}">#${d.id} — ${escHtml(d.name)}${d.category_name ? ' [' + escHtml(d.category_name) + ']' : ''} (~${kb}KB)</option>`;
        });
        if (filtered.length > 250) {
            opts += `<option value="" disabled>… ${filtered.length - 250} more (refine search/category)</option>`;
        }
        mddocDocSel.innerHTML = opts;
        if (curVal) mddocDocSel.value = curVal;
    }

    function updateMdDocModeVisibility() {
        const m = mddocMode.value;
        mddocArea.querySelectorAll('.mddoc-load-only').forEach(el => el.style.display = (m === 'load') ? 'block' : 'none');
        mddocArea.querySelectorAll('.mddoc-save-only').forEach(el => el.style.display = (m === 'save') ? 'block' : 'none');
        mddocArea.querySelectorAll('.mddoc-write-only').forEach(el => el.style.display = (m !== 'load') ? 'block' : 'none');
    }

    function syncMdDocToJson() {
        if (handlerSelect.value !== 'md_doc') return;
        const m = mddocMode.value;
        const cfg = { mode: m };
        const docId = parseInt(mddocDocSel.value, 10) || 0;
        if (docId > 0) cfg.doc_id = docId;
        if (m === 'load' && mddocDocIds.value.trim() !== '') cfg.doc_ids = mddocDocIds.value.trim();
        if (m === 'save' && mddocDocName.value.trim() !== '') cfg.doc_name = mddocDocName.value.trim();
        if (m === 'save' && mddocCatFilter.value !== '') cfg.category_id = parseInt(mddocCatFilter.value, 10) || 0;
        if (mddocDocIdKey.value.trim() !== '') cfg.doc_id_context_key = mddocDocIdKey.value.trim();
        if (m === 'load') cfg.include_header = !!mddocIncludeHeader.checked;
        if (m !== 'load' && mddocSourceKey.value.trim() !== '') cfg.source_text_context_key = mddocSourceKey.value.trim();
        if (mddocWritebackKey.value.trim() !== '') cfg.writeback_context_key = mddocWritebackKey.value.trim();
        configField.value = JSON.stringify(cfg, null, 2);
    }

    populateMdDocSelect(mdSavedDocId);
    mddocMode.addEventListener('change', () => { updateMdDocModeVisibility(); populateMdDocSelect(); syncMdDocToJson(); });
    mddocCatFilter.addEventListener('change', () => { populateMdDocSelect(); syncMdDocToJson(); });
    mddocSearch.addEventListener('input', () => { populateMdDocSelect(); });
    mddocDocSel.addEventListener('change', syncMdDocToJson);
    mddocDocIds.addEventListener('input', syncMdDocToJson);
    mddocDocName.addEventListener('input', syncMdDocToJson);
    mddocDocIdKey.addEventListener('input', syncMdDocToJson);
    mddocIncludeHeader.addEventListener('change', syncMdDocToJson);
    mddocSourceKey.addEventListener('input', syncMdDocToJson);
    mddocWritebackKey.addEventListener('input', syncMdDocToJson);

    const onStepModelSelectChange = () => {
        if (handlerSelect.value === 'wrish_run') syncWrishToJson();
        else if (handlerSelect.value === 'sqlish_run') syncSqlishToJson();
        else if (handlerSelect.value === 'splash_run') syncSplashToJson();
        else if (handlerSelect.value === 'swarmish_run') syncSwarmishToJson();
        else if (handlerSelect.value === 'agentish_run') syncAgentishToJson();
    };
    modelOverrideSel.addEventListener('change', onStepModelSelectChange);
    if (fallbackModelSel) fallbackModelSel.addEventListener('change', onStepModelSelectChange);

    
    subwfTarget.addEventListener('change', syncSubWfToJson);
    subwfInMap.addEventListener('input', syncSubWfToJson);
    subwfOutMap.addEventListener('input', syncSubWfToJson);

    renumberStepEditorRows();
  }

  function removeStepEditorRow(btn) {
    const row = btn.closest('.step-editor-row');
    row.remove();
    renumberStepEditorRows();
  }

  function moveStepEditorRowUp(btn) {
    const row = btn.closest('.step-editor-row');
    const prev = row.previousElementSibling;
    if (prev && prev.classList.contains('step-editor-row')) {
      row.parentNode.insertBefore(row, prev);
      renumberStepEditorRows();
    }
  }

  function moveStepEditorRowDown(btn) {
    const row = btn.closest('.step-editor-row');
    const next = row.nextElementSibling;
    if (next && next.classList.contains('step-editor-row')) {
      row.parentNode.insertBefore(next, row);
      renumberStepEditorRows();
    }
  }

  function renumberStepEditorRows() {
    document.querySelectorAll('#stepEditorList .step-editor-row').forEach((row, i) => {
      row.querySelector('.step-editor-num').textContent = 'Step ' + (i + 1);
    });
  }

  async function saveWorkflow() {
    const id = document.getElementById('editWorkflowId').value;
    const title = document.getElementById('editWorkflowTitle').value.trim();
    if (!title) { toast('Title is required', 'error'); return; }

    const rows = document.querySelectorAll('#stepEditorList .step-editor-row');
    if (rows.length === 0) { toast('Add at least one step', 'error'); return; }

    const stepListEl = document.getElementById('stepEditorList');
    const sourceUiPos = (stepListEl && stepListEl.dataset.sourceUiX !== undefined && stepListEl.dataset.sourceUiX !== '' && stepListEl.dataset.sourceUiY !== undefined && stepListEl.dataset.sourceUiY !== '')
      ? { x: Number(stepListEl.dataset.sourceUiX), y: Number(stepListEl.dataset.sourceUiY) }
      : null;

    const steps = [];
    for (const row of rows) {
      const label = row.querySelector('.step-field-label').value.trim();
      const handler_key = row.querySelector('.step-field-handler').value;
      const key = row.querySelector('.step-field-key').value.trim();
      const configRaw = row.querySelector('.step-field-config').value.trim();
      let config = {};
      if (configRaw) {
        try { config = JSON.parse(configRaw); }
        catch (e) { toast('Invalid JSON in step config: ' + e.message, 'error'); return; }
      }
      if (!label) { toast('Every step needs a label', 'error'); return; }
      const stepObj = { key: key || null, label, handler_key, config };
      if (row.dataset.uiX !== undefined && row.dataset.uiX !== '' && row.dataset.uiY !== undefined && row.dataset.uiY !== '') {
        stepObj.ui_pos = { x: Number(row.dataset.uiX), y: Number(row.dataset.uiY) };
      }
      if (steps.length === 0 && sourceUiPos) {
        stepObj.source_ui_pos = sourceUiPos;
      }
      steps.push(stepObj);
    }

    const workflow = {
      id: id ? parseInt(id) : null,
      title,
      category: document.getElementById('editWorkflowCategory').value.trim() || null,
      description: document.getElementById('editWorkflowDescription').value.trim(),
      steps
    };

    try {
      const data = await api({ action: 'save_workflow', workflow });
      closeModal('workflowModal');
      toast('Workflow saved', 'success');
      await loadWorkflows(_pg.workflowsList.page);
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  async function deleteWorkflow() {
    const id = document.getElementById('editWorkflowId').value;
    if (!id) return;
    if (!confirm('Delete this workflow? Existing runs from it are kept for history.')) return;
    try {
      await api({ action: 'delete_workflow', id: parseInt(id) });
      closeModal('workflowModal');
      toast('Workflow deleted', 'info');
      await loadWorkflows(1);
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  // ── Start run ────────────────────────────────────────────────────────
  function attachFileToStartContext(btnEl) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.multiple = false;
    inp.accept = '.txt,.json,.md,.sql,.csv,.log,.xml,text/*';
    inp.onchange = () => {
      const file = (inp.files || [])[0];
      if (!file) return;
      if (file.size > 5 * 1024 * 1024) { toast(`File ${file.name} exceeds 5MB limit.`, 'error'); return; }
      const reader = new FileReader();
      reader.onload = (e) => {
        const text = String(e.target.result || '');
        const ta = document.getElementById('startRunContext');
        let cur = {};
        try { cur = JSON.parse(ta.value.trim() || '{}'); } catch (_) { cur = {}; }
        if (typeof cur !== 'object' || cur === null || Array.isArray(cur)) cur = {};

        try {
          const parsed = JSON.parse(text);
          if (typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed)) {
            ta.value = JSON.stringify(Object.assign(cur, parsed), null, 2);
            toast(`Merged JSON from ${file.name}`, 'success');
            return;
          }
        } catch (_) {}

        const wfId = parseInt(document.getElementById('startRunWorkflowId').value, 10);
        const wf = _workflows.find(w => w.id === wfId);
        const step0 = wf && Array.isArray(wf.steps) && wf.steps[0] ? wf.steps[0] : null;
        const targetKey = (step0 && step0.config && step0.config.source_text_context_key) ? step0.config.source_text_context_key : 'source_text';
        cur[targetKey] = text;
        ta.value = JSON.stringify(cur, null, 2);
        toast(`Wrapped ${file.name} into "${targetKey}"`, 'success');
      };
      reader.readAsText(file);
    };
    inp.click();
  }

  function openMdDocPickerModal() {
    const catSel = document.getElementById('mdPickerCategory');
    catSel.innerHTML = '<option value="">-- All Categories --</option>' +
      _mdCategories.map(c => `<option value="${c.id}">${escHtml(c.name)}</option>`).join('');
    document.getElementById('mdPickerSearch').value = '';
    document.getElementById('mdPickerIncludeHeader').checked = false;

    const wfId = parseInt(document.getElementById('startRunWorkflowId').value, 10);
    const wf = _workflows.find(w => w.id === wfId);
    const step0 = wf && Array.isArray(wf.steps) && wf.steps[0] ? wf.steps[0] : null;
    const defaultKey = (step0 && step0.config && step0.config.source_text_context_key) ? step0.config.source_text_context_key : 'source_text';
    document.getElementById('mdPickerContextKey').value = defaultKey;

    filterMdPickerDocs();
    document.getElementById('mdDocPickerModal').classList.add('open');
  }

  function filterMdPickerDocs() {
    const catId = document.getElementById('mdPickerCategory').value;
    const q = document.getElementById('mdPickerSearch').value.trim().toLowerCase();
    const sel = document.getElementById('mdPickerDocSelect');
    const filtered = _mdDocs.filter(d => {
      if (catId && String(d.category_id || '') !== catId) return false;
      if (q) {
        const hay = `#${d.id} ${d.name || ''} ${d.category_name || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
    if (filtered.length === 0) {
      sel.innerHTML = '<option value="">No matching MD docs found</option>';
      return;
    }
    const limited = filtered.slice(0, 250);
    sel.innerHTML = limited.map(d => {
      const kb = Math.max(1, Math.round((d.content_len || 0) / 1024));
      return `<option value="${d.id}">#${d.id} — ${escHtml(d.name)}${d.category_name ? ' [' + escHtml(d.category_name) + ']' : ''} (~${kb}KB)</option>`;
    }).join('') + (filtered.length > 250 ? `<option value="" disabled>… ${filtered.length - 250} more (refine search/category)</option>` : '');
  }

  async function confirmAttachMdDoc() {
    const docId = parseInt(document.getElementById('mdPickerDocSelect').value, 10) || 0;
    const targetKey = document.getElementById('mdPickerContextKey').value.trim() || 'source_text';
    const includeHeader = document.getElementById('mdPickerIncludeHeader').checked;
    if (!docId) { toast('Select an MD document first', 'error'); return; }
    try {
      const data = await api({ action: 'get_md_doc', id: docId }, 'GET');
      const doc = data.doc;
      let content = String(doc.content || '');
      if (includeHeader) {
        const catPart = doc.category_name ? ` [${doc.category_name}]` : '';
        content = `# ${doc.name} (doc #${doc.id}${catPart})\n\n` + content;
      }
      const ta = document.getElementById('startRunContext');
      let cur = {};
      try { cur = JSON.parse(ta.value.trim() || '{}'); } catch (_) { cur = {}; }
      if (typeof cur !== 'object' || cur === null || Array.isArray(cur)) cur = {};
      cur[targetKey] = content;
      ta.value = JSON.stringify(cur, null, 2);
      closeModal('mdDocPickerModal');
      toast(`Injected "${doc.name}" into "${targetKey}"`, 'success');
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  function attachFileToStartSource(btnEl) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = '.txt,.json,.md,.sql,.csv,.log,.xml,text/*';
    inp.onchange = () => {
      const file = (inp.files || [])[0];
      if (!file) return;
      if (file.size > 5 * 1024 * 1024) { toast(`File ${file.name} exceeds 5MB limit.`, 'error'); return; }
      const reader = new FileReader();
      reader.onload = (e) => {
        const ta = document.getElementById('startRunSourceText');
        if (ta) ta.value = String(e.target.result || '');
        toast(`Loaded ${file.name} into Initial Source`, 'success');
      };
      reader.readAsText(file);
    };
    inp.click();
  }

  function getPdfAcEls(mode) {
    const isMr = mode === 'map_run';
    return {
      idEl:     document.getElementById(isMr ? 'startRunPdfMrId' : 'startRunPdfSeqId'),
      searchEl: document.getElementById(isMr ? 'startRunPdfMrSearch' : 'startRunPdfSeqSearch'),
      dropEl:   document.getElementById(isMr ? 'startRunPdfMrDrop' : 'startRunPdfSeqDrop'),
      pickedEl: document.getElementById(isMr ? 'startRunPdfMrPicked' : 'startRunPdfSeqPicked'),
    };
  }

  function searchStartRunPdf(mode, rawVal, immediate = false) {
    const { idEl, dropEl, pickedEl } = getPdfAcEls(mode);
    const trimmed = String(rawVal || '').trim();
    if (!immediate) {
      if (/^\d+$/.test(trimmed)) {
        idEl.value = trimmed;
      } else {
        idEl.value = '';
      }
      if (pickedEl) pickedEl.style.display = 'none';
    }

    clearTimeout(_npAcTimer);
    const runFetch = async () => {
      // If user focused an already-selected item ("#1253 — Name"), query empty to show latest list
      const q = /^#\d+\s+—\s+/.test(trimmed) ? '' : trimmed;
      dropEl.innerHTML = '<div class="wf-ac-empty">Loading…</div>';
      dropEl.classList.add('open');
      try {
        const res = await api({ action: 'search_narseq_pdf_refs', mode, q }, 'GET');
        const items = res.items || [];
        if (!items.length) {
          dropEl.innerHTML = '<div class="wf-ac-empty">No matches found</div>';
          return;
        }
        dropEl.innerHTML = items.map(it => {
          const safeLbl = escAttr(it.label || '');
          const safeMeta = escAttr(it.meta || '');
          return `<div class="wf-ac-item" onclick="WF.selectStartRunPdfItem('${mode}', ${it.id}, '${safeLbl}', '${safeMeta}')">
            <span class="wf-ac-item-label">#${it.id} — ${escHtml(it.label)}</span>
            <span class="wf-ac-item-meta">${escHtml(it.meta)}</span>
          </div>`;
        }).join('');
      } catch (e) {
        dropEl.innerHTML = `<div class="wf-ac-empty" style="color:var(--red);">Search failed</div>`;
      }
    };

    if (immediate) {
      runFetch();
    } else {
      _npAcTimer = setTimeout(runFetch, 220);
    }
  }

  function selectStartRunPdfItem(mode, id, label, meta) {
    const { idEl, searchEl, dropEl, pickedEl } = getPdfAcEls(mode);
    idEl.value = String(id);
    searchEl.value = `#${id} — ${label}`;
    dropEl.classList.remove('open');
    if (pickedEl) {
      pickedEl.textContent = `Selected #${id}${meta ? ' (' + meta + ')' : ''}`;
      pickedEl.style.display = 'block';
    }
  }

  function clearStartRunPdfItem(mode) {
    const { idEl, searchEl, pickedEl } = getPdfAcEls(mode);
    idEl.value = '';
    searchEl.value = '';
    if (pickedEl) pickedEl.style.display = 'none';
    searchEl.focus();
  }

  function onStartRunPdfKindChange() {
    const k = document.getElementById('startRunPdfKind').value;
    document.getElementById('startRunPdfSeqWrap').style.display = (k === 'sequence') ? 'block' : 'none';
    document.getElementById('startRunPdfMrWrap').style.display  = (k === 'map_run')  ? 'block' : 'none';
    document.querySelectorAll('.wf-ac-dropdown.open').forEach(d => d.classList.remove('open'));
  }

  function openStartRunModal(workflowId) {
    document.getElementById('startRunWorkflowId').value = workflowId;
    document.getElementById('startRunTitle').value = '';
    const srcTa = document.getElementById('startRunSourceText');
    if (srcTa) srcTa.value = '';
    document.getElementById('startRunContext').value = '';
    document.getElementById('startRunAutoAdvance').checked = true;

    const wf = _workflows.find(w => w.id === workflowId);
    const steps = (wf && Array.isArray(wf.steps)) ? wf.steps : [];
    const npStep = steps.find(s => s.handler_key === 'narseq_pdf');
    const npWrap = document.getElementById('startRunNarseqPdfWrap');
    if (npWrap) {
      if (npStep) {
        npWrap.style.display = 'block';
        ['sequence', 'map_run'].forEach(m => {
          const els = getPdfAcEls(m);
          if (els.idEl) els.idEl.value = '';
          if (els.searchEl) els.searchEl.value = '';
          if (els.dropEl) els.dropEl.classList.remove('open');
          if (els.pickedEl) els.pickedEl.style.display = 'none';
        });

        const mode = (npStep.config && npStep.config.input_mode) ? npStep.config.input_mode : 'auto';
        const hasUpstream = steps.indexOf(npStep) > 0 && !!(npStep.config && npStep.config.source_text_context_key);
        const kindSel = document.getElementById('startRunPdfKind');
        if (hasUpstream) {
          kindSel.value = '';
        } else if (mode === 'map_run') {
          kindSel.value = 'map_run';
        } else {
          kindSel.value = 'sequence';
        }
        onStartRunPdfKindChange();
      } else {
        npWrap.style.display = 'none';
      }
    }

    document.getElementById('startRunModal').classList.add('open');
  }

  async function confirmStartRun() {
    const workflowId = parseInt(document.getElementById('startRunWorkflowId').value);
    const title = document.getElementById('startRunTitle').value.trim();
    const srcText = (document.getElementById('startRunSourceText')?.value || '').trim();
    const contextRaw = document.getElementById('startRunContext').value.trim();
    const autoAdvance = document.getElementById('startRunAutoAdvance').checked;
    
    let context = {};
    if (contextRaw) {
      try { context = JSON.parse(contextRaw); }
      catch (e) { toast('Invalid JSON in initial context: ' + e.message, 'error'); return; }
    }

    if (srcText) {
      const wf = _workflows.find(w => w.id === workflowId);
      const step0 = wf && Array.isArray(wf.steps) && wf.steps[0] ? wf.steps[0] : null;
      const rawSKey = step0?.config?.source_text_context_key ? String(step0.config.source_text_context_key) : '';
      const firstKey = rawSKey.split(',')[0].trim();
      if (firstKey && firstKey !== 'prompt' && firstKey !== 'source_text') {
        if (context[firstKey] === undefined) context[firstKey] = srcText;
      } else if (firstKey === 'source_text') {
        if (context.source_text === undefined) context.source_text = srcText;
      } else {
        if (context.prompt === undefined) context.prompt = srcText;
      }
    }

    const npWrap = document.getElementById('startRunNarseqPdfWrap');
    if (npWrap && npWrap.style.display !== 'none') {
      const pdfKind = document.getElementById('startRunPdfKind').value;
      const wfObj = _workflows.find(w => w.id === workflowId);
      const npStep = (wfObj && Array.isArray(wfObj.steps)) ? wfObj.steps.find(s => s.handler_key === 'narseq_pdf') : null;
      const npTargetKey = (npStep && npStep.config && npStep.config.source_text_context_key)
        ? String(npStep.config.source_text_context_key).split(',')[0].trim()
        : '';

      if (pdfKind === 'sequence') {
        const rawSeqTxt = document.getElementById('startRunPdfSeqSearch').value.trim();
        const sid = parseInt(document.getElementById('startRunPdfSeqId').value, 10) || (/^\d+$/.test(rawSeqTxt) ? parseInt(rawSeqTxt, 10) : 0);
        if (!sid) { toast('Pick a Narrative Sequence from suggestions or enter its ID.', 'error'); return; }
        if (npTargetKey && npTargetKey !== 'sequence_id') context[npTargetKey] = { sequence_id: sid };
        else context.sequence_id = sid;
      } else if (pdfKind === 'map_run') {
        const rawMrTxt = document.getElementById('startRunPdfMrSearch').value.trim();
        const mrid = parseInt(document.getElementById('startRunPdfMrId').value, 10) || (/^\d+$/.test(rawMrTxt) ? parseInt(rawMrTxt, 10) : 0);
        if (!mrid) { toast('Pick a Map Run from suggestions or enter its ID.', 'error'); return; }
        if (npTargetKey && npTargetKey !== 'map_run_id') context[npTargetKey] = { map_run_id: mrid };
        else context.map_run_id = mrid;
      }
    }

    try {
      const data = await api({ action: 'start_run', workflow_id: workflowId, title: title || null, context, auto_advance: autoAdvance });
      closeModal('startRunModal');
      toast('Run started', 'success');
      await loadRuns(1);
      await openRun(data.run.id);
      setLeftTab('runs');
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  // ── Runs list ────────────────────────────────────────────────────────
  async function loadRuns(page) {
    page = page || _pg.runsList.page || 1;
    try {
      const data = await api({ action: 'list_runs', page, limit: _pg.runsList.limit });
      _runs = data.runs || [];
      _pg.runsList = { page: data.page || page, limit: data.limit || _pg.runsList.limit, total_pages: data.total_pages || 1 };
      renderRunsList();
    } catch (e) { toast('Error loading runs: ' + e.message, 'error'); }
  }

  function renderRunsList() {
    const list = document.getElementById('runsList');
    if (_runs.length === 0) {
      list.innerHTML = `<div class="empty-state"><div class="empty-icon">⚙</div>No runs yet</div>`;
      renderPager('runsList');
      return;
    }
    list.innerHTML = _runs.map(r => `
      <div class="wf-item ${_currentRun && _currentRun.id === r.id ? 'active-run' : ''}" onclick="WF.openRun(${r.id})">
        <div class="wf-item-body">
          <div class="wf-item-title">${escHtml(r.title || r.workflow_title)}</div>
          <div class="wf-item-meta">
            <span class="status-chip ${r.status}">${r.status}</span>
            <span>${escHtml(r.workflow_title)}</span>
            ${r.auto_advance == 1 ? '<span title="Scheduler-driven"><i class="bi bi-robot"></i></span>' : '<span title="Manual"><i class="bi bi-hand-index"></i></span>'}
            <span style="text-decoration:underline;cursor:pointer;margin-left:auto;" onclick="event.stopPropagation();WF.exportRun(${r.id})">export</span>
          </div>
        </div>
      </div>`).join('');
    renderPager('runsList');
  }

  async function exportRun(id) {
      try {
          const data = await api({ action: 'export_run', id: parseInt(id) }, 'GET');
          const blob = new Blob([JSON.stringify(data.export, null, 2)], { type: 'application/json' });
          const url = URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = `wtf_run_${id}_export.json`;
          a.click();
          URL.revokeObjectURL(url);
          toast('Run exported', 'success');
      } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  // ── Open / render a run ──────────────────────────────────────────────
  async function openRun(runId) {
    try {
      const [runData, eventsData] = await Promise.all([
        api({ action: 'get_run', id: runId }, 'GET'),
        api({ action: 'get_run_events', id: runId }, 'GET')
      ]);
      _currentRun = runData.run;
      _events = eventsData.events || [];
      _lastWtfCliSig = '';

      renderCLI(true);
      renderHeaderPhase();
      renderRunsList();
      closeFlyouts();
      updateInputBarState();

      startOrStopDisplayPolling();
    } catch (e) {
      toast('Error loading run: ' + e.message, 'error');
    }
  }

  function startOrStopDisplayPolling() {
    if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; }
    if (_currentRun && _currentRun.status === 'running' && _currentRun.auto_advance) {
      _pollTimer = setInterval(async () => {
        if (!_currentRun || _isBusy) return;
        try {
          const [runData, eventsData] = await Promise.all([
            api({ action: 'get_run', id: _currentRun.id }, 'GET'),
            api({ action: 'get_run_events', id: _currentRun.id }, 'GET')
          ]);
          _currentRun = runData.run;
          _events = eventsData.events || [];
          renderCLI();
          renderHeaderPhase();
          if (!(_currentRun.status === 'running' && _currentRun.auto_advance)) startOrStopDisplayPolling();
        } catch (e) {}
      }, 2000);
    }
  }

  // ── CLI View Rendering ───────────────────────────────────────────────
  function renderCLI(forceBottom = false) {
    const feed = document.getElementById('feed');
    if (feed) {
      feed.querySelectorAll('details[data-sub-key]').forEach(d => {
        if (d.open) _openSubKeys.add(d.dataset.subKey);
        else _openSubKeys.delete(d.dataset.subKey);
      });
    }
    if (!_currentRun) {
      feed.innerHTML = `
        <div class="wf-welcome" id="welcomeState">
          <div class="wf-welcome-sigil">⚙</div>
          <div class="wf-welcome-title">WTF — Work The Flow</div>
          <div class="wf-welcome-body">
            A deterministic orchestration control panel. Define a workflow as an ordered
            list of steps, start a run, and track/execute each step here — with full
            human gating, retries, and an audit trail.
          </div>
          <div class="wf-welcome-actions">
            <button class="btn-forge-primary" onclick="WF.openNewWorkflowModal()"><i class="bi bi-plus-lg"></i> New Workflow</button>
          </div>
        </div>
      `;
      return;
    }

    // Signature diff: if nothing changed in this poll tick, do not touch the DOM
    const nextSig = [
      _currentRun.id, _currentRun.status, _currentRun.current_step_id, _events.length,
      _currentRun.polli_summary ? JSON.stringify(_currentRun.polli_summary) : '',
      _currentRun.steps.map(s => s.status + ':' + (s.result_summary || '').length + ':' + (s.error_text || '').length + ':' + (s.context_io ? JSON.stringify(s.context_io) : '') + ':' + (s.polli ? JSON.stringify(s.polli) : '') + ':' + (s.sub_tree ? JSON.stringify(s.sub_tree) : '')).join('|')
    ].join('#');

    if (!forceBottom && nextSig === _lastWtfCliSig) {
      return;
    }
    _lastWtfCliSig = nextSig;

    let html = `<div class="cli-view">`;
    html += `
      <div class="cli-run-header">
        <div style="font-size:1.2rem; color:var(--teal); font-weight:bold; font-family:var(--sans); margin-bottom: 6px;">${escHtml(_currentRun.title)}</div>
        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <span class="cli-status ${_currentRun.status}">${_currentRun.status}</span>
            ${_currentRun.auto_advance
              ? `<span class="cli-status active" style="border-color:var(--amber); color:var(--amber); background:var(--amber-dim);"><i class="bi bi-robot"></i> AUTO-ADVANCE (scheduler-driven)</span>`
              : `<span class="cli-status pending" style="border-color:var(--text-dim);"><i class="bi bi-hand-index"></i> MANUAL (human-gated)</span>`}
        </div>
        <div class="cli-actions" style="margin-top: 12px;">
    `;

    const s = _currentRun.status;
    if ((s === 'running' || s === 'pending') && !_currentRun.auto_advance) {
      html += `<button class="btn-forge-secondary" onclick="WF.advanceRun(this)"><i class="bi bi-play-fill"></i> Proceed</button>`;
    }
    if (s === 'running' || s === 'pending') {
      html += `<button class="btn-forge-secondary warn" onclick="WF.pauseRun(this)"><i class="bi bi-pause-fill"></i> Pause</button>`;
    } else if (s === 'paused') {
      html += `<button class="btn-forge-secondary" onclick="WF.resumeRun(this)"><i class="bi bi-play-fill"></i> Resume</button>`;
    }
    if (s === 'running' || s === 'pending' || s === 'paused') {
      html += `<button class="btn-forge-secondary danger" onclick="WF.cancelRun(this)"><i class="bi bi-x-circle"></i> Cancel Run</button>`;
    }
    html += `</div>`;
    const ps = _currentRun.polli_summary;
    if (ps) {
      const bal = ps.account_balance && ps.account_balance.total !== null
        ? `Balance: <strong>${fmtPollen(ps.account_balance.total)} P</strong>`
        : 'Balance: —';
      const costStr = ps.matched_calls > 0 || ps.total_cost_pollen > 0
        ? `Run Cost: <strong style="color:var(--green);">${fmtPollen(ps.total_cost_pollen)} P</strong> (Text ${fmtPollen(ps.text_cost_pollen)} · Img ${fmtPollen(ps.image_cost_pollen)})`
        : `Run Cost: <span style="color:var(--text-dim);">pending sync</span>`;
      const tkStr = ps.total_tokens > 0
        ? `Tokens: ${fmtTk(ps.prompt_tokens)} in / ${fmtTk(ps.completion_tokens)} out` + (ps.cached_tokens > 0 ? ` (${fmtTk(ps.cached_tokens)} cached)` : '')
        : 'Tokens: —';
      html += `
        <div class="polli-run-bar">
          <span>🌸 ${costStr}</span>
          <span>·</span>
          <span>${tkStr}</span>
          <span>·</span>
          <span>${ps.total_calls} call(s) (${ps.matched_calls} billed-matched)</span>
          <span>·</span>
          <span>${bal}</span>
          <button type="button" class="btn-forge-secondary" style="margin-left:auto;padding:2px 9px;font-size:0.64rem;" onclick="WF.syncPolliBilling(this)">
            <i class="bi bi-arrow-clockwise"></i> Sync Polli Billing
          </button>
        </div>
      `;
      if (Array.isArray(ps.unattributed_window_activity) && ps.unattributed_window_activity.length > 0) {
        const uwKey = `polli_unattr_${_currentRun.id}`;
        const uwOpen = _openSubKeys.has(uwKey);
        html += `
          <details class="wtf-subcard" data-sub-key="${uwKey}" ${uwOpen ? 'open' : ''}>
            <summary style="color:var(--amber);">🌸 Unattributed Pollinations Activity During Run Window (${ps.unattributed_window_activity.length})</summary>
            <div class="table-responsive" style="margin-top:6px;">
              <table class="polli-req-table">
                <thead><tr><th>UTC Time</th><th>Model</th><th>Tokens (In/Out)</th><th>Cost</th></tr></thead>
                <tbody>
                  ${ps.unattributed_window_activity.map(ua => `
                    <tr>
                      <td>${escHtml(String(ua.event_at_utc || '').slice(11, 23))}</td>
                      <td>${escHtml(ua.model || '?')}</td>
                      <td>${ua.prompt_tokens ?? '-'} / ${ua.completion_tokens ?? '-'}</td>
                      <td style="color:var(--green);">${fmtPollen(ua.cost_pollen)} P</td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </details>
        `;
      }
    }
    html += `</div>`;

    // Run-level events
    const runEvents = _events.filter(e => !e.step_id);
    if (runEvents.length > 0) {
      html += `
      <div class="cli-step status-done" style="border-color:var(--border-glow);">
        <div class="cli-header">
          <span class="cli-title">Run Log</span>
        </div>
        <div class="cli-events">
      `;
      html += runEvents.map(ev => `
        <div class="cli-event type-${ev.event_type}">
          <span class="ts">${formatTime(ev.ts)}</span>
          <span class="msg">[${ev.event_type.replace(/_/g,' ')}] ${escHtml(ev.message)}</span>
        </div>
      `).join('');
      html += `</div></div>`;
    }

    // Steps
    _currentRun.steps.forEach((step, i) => {
        const stepEvents = _events.filter(e => e.step_id === step.id);
        const isActive = step.status === 'active';
        const isDone = step.status === 'done';
        const isFailed = step.status === 'failed';
        
        let statusHtml = step.status;
        if (isActive) statusHtml = `<span class="spin-sm"></span> ACTIVE`;

        let ctxBarPills = [];
        if (step.context_io) {
          (step.context_io.inputs || []).forEach(ci => {
            ctxBarPills.push(`<span class="payload-pill ${reqBadgeClass(ci.bytes)}" title="WTF Input Context">📥 ${escHtml(ci.key)}: ${formatBytes(ci.bytes)}</span>`);
          });
          (step.context_io.outputs || []).forEach(co => {
            ctxBarPills.push(`<span class="payload-pill" title="WTF Writeback Context">📤 ${escHtml(co.key)}: ${formatBytes(co.bytes)}</span>`);
          });
        }
        if (step.sub_tree) {
          const sb = step.sub_tree;
          const totApi = Number(sb.total_req_bytes || sb.req_total_bytes || 0);
          const peakApi = Number(sb.peak_req_bytes || sb.req_peak_bytes || 0);
          if (totApi > 0) {
            ctxBarPills.push(`<span class="payload-pill ${reqBadgeClass(peakApi || totApi)}" title="Total &amp; peak outgoing AI API payload bytes">📡 API Sent: ${formatBytes(totApi)}${peakApi > 0 ? ' · peak ' + formatBytes(peakApi) : ''}</span>`);
          }
        }
        if (step.polli && step.polli.calls > 0) {
          const p = step.polli;
          if (p.has_cost) {
            ctxBarPills.push(`<span class="polli-pill paid" title="Matched ${p.matched_calls}/${p.calls} Pollinations billing record(s)">🌸 ${fmtPollen(p.cost_pollen)} P</span>`);
          } else {
            ctxBarPills.push(`<span class="polli-pill pending" title="${p.calls} Pollinations call(s) awaiting /account/usage match">🌸 ${p.calls} call(s) (syncing)</span>`);
          }
          if (p.total_tokens > 0) {
            ctxBarPills.push(`<span class="polli-pill" title="Prompt / Completion / Cached tokens">🔤 ${fmtTk(p.prompt_tokens)} in / ${fmtTk(p.completion_tokens)} out${p.cached_tokens > 0 ? ' · ' + fmtTk(p.cached_tokens) + ' cached' : ''}</span>`);
          }
        }

        html += `
        <div class="cli-step status-${step.status}">
          <div class="cli-header">
            <span class="cli-num">[Step ${i+1}]</span>
            <span class="cli-title">${escHtml(step.label)}</span>
            <span class="cli-handler">(${escHtml(step.handler_key)})</span>
            <span class="cli-status ${step.status}">${statusHtml}</span>
          </div>
          ${ctxBarPills.length ? `<div class="cli-ctx-bar">${ctxBarPills.join('')}</div>` : ''}
          <div class="cli-events">
        `;

        html += stepEvents.map(ev => `
          <div class="cli-event type-${ev.event_type}">
            <span class="ts">${formatTime(ev.ts)}</span>
            <span class="msg">${escHtml(ev.message)}</span>
          </div>
        `).join('');

        if (step.error_text) {
             html += `<div class="cli-result" style="color:var(--red); border-color:var(--red-dim);"><i class="bi bi-exclamation-triangle"></i> ${escHtml(step.error_text)}</div>`;
        } else if (step.result_summary) {
             html += `<div class="cli-result">${escHtml(step.result_summary)}</div>`;
        }

        // Live Sub-Tree (Wrish / Splash / Swarmish)
        if (step.sub_tree) {
          const sub = step.sub_tree;
          const subKey = `sub_${sub.type}_${step.id}`;
          const isOpen = _openSubKeys.has(subKey) || isActive;

          if (sub.type === 'wrish') {
            const wDone = (sub.steps || []).filter(x => x.status === 'done').length;
            const wrApiMeta = sub.total_req_bytes ? ` · ↑ ${formatBytes(sub.total_req_bytes)}` : '';
            const planRow = sub.plan_req_bytes ? `
              <div class="wtf-subitem">
                <span>0. Battle Plan (Turn 1)${sub.plan_model ? ` <span style="color:var(--text-dim);font-size:0.62rem;">(${escHtml(sub.plan_model)})</span>` : ''}</span>
                <span style="display:inline-flex;align-items:center;gap:5px;">
                  ${polliSubBadge(sub.plan_polli)}
                  <span class="payload-pill ${reqBadgeClass(sub.plan_req_bytes)}">↑ ${formatBytes(sub.plan_req_bytes)} → ↓ ${formatBytes(sub.plan_out_bytes || 0)}</span>
                  <span class="status-chip done">done</span>
                </span>
              </div>` : '';
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
                <summary>✦ Wrish Battle Plan (${wDone}/${sub.steps.length} steps done${wrApiMeta})</summary>
                <div style="margin-top:6px;">
                  ${planRow}
                  ${(sub.steps || []).map(ws => {
                    const reqB = Number(ws.req_bytes || 0);
                    const outB = Number(ws.out_bytes || 0);
                    const peakB = Number(ws.req_peak_bytes || 0);
                    const ioPill = (reqB > 0 || outB > 0)
                      ? `<span class="payload-pill ${reqBadgeClass(peakB || reqB)}" title="${ws.api_calls ? ws.api_calls + ' call(s), peak ' + formatBytes(peakB || reqB) : ''}">${reqB > 0 ? '↑ ' + formatBytes(reqB) + ' → ' : ''}↓ ${formatBytes(outB)}</span>`
                      : '';
                    return `
                    <div class="wtf-subitem">
                      <span>${ws.step_order}. ${escHtml(ws.title)}</span>
                      <span style="display:inline-flex;align-items:center;gap:5px;">
                        ${polliSubBadge(ws.polli)}
                        ${ioPill}
                        <span class="status-chip ${ws.status}">${ws.status}</span>
                      </span>
                    </div>`;
                  }).join('')}
                </div>
              </details>
            `;
          } else if (sub.type === 'splash') {
            const spDone = (sub.roles || []).filter(x => x.status === 'done').length;
            const spApiMeta = sub.total_req_bytes ? ` · ↑ ${formatBytes(sub.total_req_bytes)}` : '';
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
                <summary>🪶 Splash Room Roles (${spDone}/${sub.roles.length} done${spApiMeta})</summary>
                <div style="margin-top:6px;">
                  ${(sub.roles || []).map(sr => {
                    const reqB = Number(sr.req_bytes || 0);
                    const outB = Number(sr.out_bytes || 0);
                    const peakB = Number(sr.req_peak_bytes || 0);
                    const ioPill = (reqB > 0 || outB > 0)
                      ? `<span class="payload-pill ${reqBadgeClass(peakB || reqB)}" title="${sr.api_calls ? sr.api_calls + ' call(s), peak ' + formatBytes(peakB || reqB) : ''}">${reqB > 0 ? '↑ ' + formatBytes(reqB) + ' → ' : ''}↓ ${formatBytes(outB)}</span>`
                      : '';
                    return `
                    <div class="wtf-subitem">
                      <span>Role ${sr.sort_order + 1}: ${escHtml(sr.role_name)}</span>
                      <span style="display:inline-flex;align-items:center;gap:5px;">
                        ${polliSubBadge(sr.polli)}
                        ${ioPill}
                        <span class="status-chip ${sr.status}">${sr.status}</span>
                      </span>
                    </div>`;
                  }).join('')}
                </div>
              </details>
            `;
          } else if (sub.type === 'agentish') {
            const agMeta = sub.req_total_bytes ? ` · ↑ ${formatBytes(sub.req_total_bytes)} (peak ${formatBytes(sub.req_peak_bytes || 0)})` : '';
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
                <summary>🤖 Agentish Turns (${sub.steps_taken} step(s), ${sub.elapsed_seconds}s${agMeta})</summary>
                <div style="margin-top:6px;">
                  ${(sub.turns || []).map(tr => {
                    const reqB = Number(tr.req_bytes || 0);
                    const respB = Number(tr.resp_bytes || 0);
                    return `
                    <div class="wtf-subitem">
                      <span>Turn ${tr.turn}: ${escHtml(tr.label)}${tr.model_used ? ` <span style="color:var(--text-dim);font-size:0.62rem;">(${escHtml(tr.model_used)})</span>` : ''}</span>
                      <span style="display:inline-flex;align-items:center;gap:5px;">
                        ${polliSubBadge(tr.polli)}
                        <span class="payload-pill ${reqBadgeClass(reqB)}">${reqB > 0 ? '↑ ' + formatBytes(reqB) + ' → ' : ''}↓ ${formatBytes(respB)}</span>
                      </span>
                    </div>`;
                  }).join('')}
                </div>
              </details>
            `;
          } else if (sub.type === 'narseq_pdf') {
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" open>
                <summary>📕 Ephemeral PDF (${escHtml(sub.source_title || 'PDF')} · ${sub.frames_count || 0} page(s))</summary>
                <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                  ${(sub.pdf_urls || []).map(u => `<a href="${escAttr(u)}" target="_blank" download class="btn-forge-primary" style="padding:4px 10px;font-size:0.68rem;text-decoration:none;"><i class="bi bi-file-earmark-pdf"></i> Download PDF</a>`).join('') || `<span style="color:var(--text-dim);font-size:0.68rem;">PyAPI job ${escHtml(sub.pyapi_job_id || '')} processing...</span>`}
                </div>
              </details>
            `;
          } else if (sub.type === 'comic_publish') {
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" open>
                <summary>📕 Magazine PDF (Series #${sub.series_id} · Seq #${sub.sequence_id})</summary>
                <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                  ${(sub.pdf_urls || []).map(u => `<a href="${escAttr(u)}" target="_blank" download class="btn-forge-primary" style="padding:4px 10px;font-size:0.68rem;text-decoration:none;"><i class="bi bi-file-earmark-pdf"></i> Download PDF</a>`).join('') || `<span style="color:var(--text-dim);font-size:0.68rem;">Job #${sub.pdf_job_db_id} processing...</span>`}
                </div>
              </details>
            `;
          } else if (sub.type === 'frame_batch') {
            const pct = sub.total > 0 ? Math.round((sub.completed / sub.total) * 100) : 0;
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
                <summary>🖼️ Frame Batch MapRun #${sub.map_run_id} (${sub.completed}/${sub.total} done · ${pct}%)</summary>
                <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;font-size:0.66rem;">
                  <span class="status-chip done">Completed: ${sub.completed}</span>
                  <span class="status-chip running">Processing: ${sub.processing}</span>
                  <span class="status-chip pending">Pending: ${sub.pending}</span>
                  ${sub.failed > 0 ? `<span class="status-chip failed">Failed: ${sub.failed}</span>` : ''}
                </div>
                ${(sub.rewrite_history && sub.rewrite_history.length) ? `<div style="margin-top:6px;border-top:1px dashed var(--border);padding-top:5px;font-size:0.63rem;">${sub.rewrite_history.map(rh => `<div style="color:${rh.ok?'var(--green)':'var(--red)'};">${rh.ok?'✓':'✕'} Rewrite Sketch #${rh.sketch_id} (${escHtml(rh.model||'')}): ${escHtml(rh.note||'')}</div>`).join('')}</div>` : ''}
              </details>
            `;
          
          } else if (sub.type === 'swarmish') {
            const swPhases = [];
            if (sub.split_req_bytes) swPhases.push('Split ↑ ' + formatBytes(sub.split_req_bytes));
            if (sub.merge_req_bytes) swPhases.push('Merge ↑ ' + formatBytes(sub.merge_req_bytes));
            if (sub.total_req_bytes) swPhases.push('Total ↑ ' + formatBytes(sub.total_req_bytes));
            const swApiMeta = swPhases.length ? ' · ' + swPhases.join(' · ') : '';
            html += `
              <details class="wtf-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
                <summary>🌪️ Swarmish Items (${sub.counts}${swApiMeta})</summary>
                <div style="margin-top:6px;">
                  <div style="display:flex;justify-content:flex-end;margin-bottom:4px;">
                    <a href="/swarmish.php?run_id=${sub.run_id}" target="_blank" class="btn-forge-secondary" style="padding:2px 8px;font-size:0.62rem;text-decoration:none;"><i class="bi bi-box-arrow-up-right"></i> Open Swarmish #${sub.run_id} (Retry Splitter)</a>
                  </div>
                  ${(sub.split_raw_output || sub.split_debug_log) ? `
                    <details class="wtf-subcard" data-sub-key="swsplit_${step.id}_${sub.run_id}" ${_openSubKeys.has(`swsplit_${step.id}_${sub.run_id}`) ? 'open' : ''} style="margin-bottom:6px;padding:5px 8px;">
                      <summary style="font-size:0.64rem;color:var(--amber);">Splitter Debug &amp; Raw Answer${sub.split_model_used ? ` (${escHtml(sub.split_model_used)})` : ''}</summary>
                      ${sub.split_debug_log ? `<pre style="margin-top:5px;white-space:pre-wrap;font-size:0.62rem;color:var(--amber);line-height:1.35;">${escHtml(sub.split_debug_log)}</pre>` : ''}
                      ${sub.split_raw_output ? `<pre style="margin-top:5px;white-space:pre-wrap;font-size:0.62rem;color:var(--text-dim);line-height:1.35;max-height:200px;overflow-y:auto;">${escHtml(sub.split_raw_output)}</pre>` : ''}
                    </details>
                  ` : ''}
                  ${(sub.items || []).map(it => {
                    const logKey = `swlog_${step.id}_${it.id}`;
                    const logOpen = _openSubKeys.has(logKey);
                    const hasLog = !!(it.progress_log && it.progress_log.trim()) || (it.child_splash_roles && it.child_splash_roles.length > 0);
                    const itReq = Number(it.req_bytes || 0);
                    const itOut = Number(it.out_bytes || 0);
                    const itIo = (itReq > 0 || itOut > 0)
                      ? `<span class="payload-pill ${reqBadgeClass(itReq)}">${itReq > 0 ? '↑ ' + formatBytes(itReq) + ' → ' : ''}↓ ${formatBytes(itOut)}</span>`
                      : '';
                    return `
                    <div style="padding:5px 0; border-bottom:1px dashed var(--border);">
                      <div class="wtf-subitem" style="border-bottom:none; padding:0;">
                        <span><strong>${escHtml(it.item_key)}</strong>: ${escHtml(it.item_title)}${it.progress_text ? ` <span style="color:var(--teal);font-size:0.64rem;">· ${escHtml(it.progress_text)}</span>` : ''}</span>
                        <span style="display:inline-flex;align-items:center;gap:5px;">
                          ${polliSubBadge(it.polli)}
                          ${itIo}
                          <span class="status-chip ${it.status}">${it.status}</span>
                        </span>
                      </div>
                      ${hasLog ? `
                        <details class="wtf-subcard" data-sub-key="${logKey}" ${logOpen ? 'open' : ''} style="margin-top:4px; padding:5px 8px;">
                          <summary style="font-size:0.65rem; color:var(--text-dim);">Step Logs${it.child_splash_roles?.length ? ` &amp; Splash Roles (${it.child_splash_roles.filter(r=>r.status==='done').length}/${it.child_splash_roles.length})` : ''}</summary>
                          ${it.child_splash_roles?.length ? `
                            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:5px;">
                              ${it.child_splash_roles.map(sr => {
                                const rB = Number(sr.req_bytes || 0);
                                const oB = Number(sr.out_bytes || 0);
                                const sz = (rB > 0 || oB > 0) ? ` (${rB > 0 ? '↑' + formatBytes(rB) + '→' : ''}↓${formatBytes(oB)})` : '';
                                return `<span class="status-chip ${sr.status}" style="font-size:0.56rem;">${sr.sort_order + 1}.${escHtml(sr.role_name)}${sz}</span>`;
                              }).join('')}
                            </div>
                          ` : ''}
                          ${it.progress_log ? `<pre style="margin-top:5px;white-space:pre-wrap;font-size:0.63rem;color:var(--text-dim);line-height:1.35;">${escHtml(it.progress_log)}</pre>` : ''}
                        </details>
                      ` : ''}
                    </div>`;
                  }).join('')}
                </div>
              </details>
            `;
          }
        }

        if (step.polli && Array.isArray(step.polli.requests) && step.polli.requests.length > 0) {
          const prKey = `polli_reqs_${step.id}`;
          const prOpen = _openSubKeys.has(prKey);
          const p = step.polli;
          html += `
            <details class="wtf-subcard" data-sub-key="${prKey}" ${prOpen ? 'open' : ''}>
              <summary style="color:#c4b5fd;">🌸 Pollinations Activity &amp; Billing (${p.requests.length} call(s) · ${p.has_cost ? fmtPollen(p.cost_pollen) + ' P' : 'pending match'})</summary>
              <div class="table-responsive" style="margin-top:6px;">
                <table class="polli-req-table">
                  <thead>
                    <tr>
                      <th>Time</th>
                      <th>Ref</th>
                      <th>Model</th>
                      <th>HTTP / Dur</th>
                      <th>Tokens (In/Out)</th>
                      <th>Cost (Pollen)</th>
                      <th>Match</th>
                    </tr>
                  </thead>
                  <tbody>
                    ${p.requests.map(rq => {
                      const tkText = rq.total_tokens !== null
                        ? `${fmtTk(rq.prompt_tokens || 0)} / ${fmtTk(rq.completion_tokens || 0)}` + (rq.cached_tokens ? ` <span style="color:var(--green);" title="Cached tokens">(${fmtTk(rq.cached_tokens)}c)</span>` : '')
                        : (rq.media_type === 'image' ? 'image' : '—');
                      const costText = rq.cost_pollen !== null
                        ? `<strong style="color:var(--green);">${fmtPollen(rq.cost_pollen)} P</strong>`
                        : `<span style="color:var(--text-dim);">—</span>`;
                      const stCol = rq.status === 'ok' ? 'var(--green)' : 'var(--red)';
                      return `
                        <tr>
                          <td>${formatTime(rq.started_at_ms)}</td>
                          <td><code>${escHtml(rq.sub_ref || rq.module_key || '')}</code></td>
                          <td title="Requested: ${escAttr(rq.requested_model || '')}">${escHtml(rq.model || rq.requested_model || '?')}</td>
                          <td><span style="color:${stCol};">${rq.http_code || rq.status}</span> · ${(rq.duration_ms / 1000).toFixed(1)}s</td>
                          <td>${tkText}</td>
                          <td>${costText}</td>
                          <td><span class="status-chip ${rq.cost_pollen !== null ? 'done' : 'pending'}" style="font-size:0.54rem;">${escHtml(rq.match_confidence)}</span></td>
                        </tr>
                      `;
                    }).join('')}
                  </tbody>
                </table>
              </div>
            </details>
          `;
        }
        html += `</div>`; // end events

        // Actions
        if (isActive) {
            html += `<div class="cli-actions">`;
            if (step.handler_key === 'manual') {
                html += `
                    <button class="btn-forge-primary" onclick="WF.completeStep(${step.id}, this)"><i class="bi bi-check-lg"></i> Mark Done</button>
                    <button class="btn-forge-secondary danger" onclick="WF.skipStep(${step.id}, this)"><i class="bi bi-skip-forward"></i> Skip</button>
                `;
            } else {
                if (!_currentRun.auto_advance) {
                    html += `<button class="btn-forge-primary" onclick="WF.advanceRun(this)"><i class="bi bi-play-fill"></i> Run Step</button>`;
                }
                html += `<button class="btn-forge-secondary danger" onclick="WF.skipStep(${step.id}, this)"><i class="bi bi-skip-forward"></i> Skip</button>`;
            }
            html += `</div>`;
        } else if (isFailed) {
            html += `<div class="cli-actions">
                <button class="btn-forge-primary" onclick="WF.retryStep(${step.id}, this)"><i class="bi bi-arrow-repeat"></i> Retry</button>
                <button class="btn-forge-secondary danger" onclick="WF.skipStep(${step.id}, this)"><i class="bi bi-skip-forward"></i> Skip</button>
            </div>`;
        } else if (isDone || step.status === 'skipped') {
            html += `<div class="cli-actions">
                <button class="btn-forge-secondary" style="font-size:0.68rem;padding:4px 10px;" onclick="WF.rewindToStep(${step.id}, '${escAttr(step.label)}', this)" title="Keep earlier steps intact and rerun from this step"><i class="bi bi-arrow-counterclockwise"></i> Rerun from here</button>
            </div>`;
        }

        html += `</div>`; // end step
    });

    html += `</div>`; // end cli-view

    const wasNearBottom = (feed.scrollHeight - feed.scrollTop - feed.clientHeight) <= 100;
    const prevScrollTop = feed.scrollTop;

    feed.innerHTML = html;
    feed.querySelectorAll('details[data-sub-key]').forEach(d => {
      d.addEventListener('toggle', () => {
        if (d.open) _openSubKeys.add(d.dataset.subKey);
        else _openSubKeys.delete(d.dataset.subKey);
      });
    });

    if (forceBottom || wasNearBottom) {
      feed.scrollTop = feed.scrollHeight;
    } else {
      feed.scrollTop = prevScrollTop;
    }
  }

  function updateInputBarState() {
    const noteInput = document.getElementById('noteInput');
    const btnAddNote = document.getElementById('btnAddNote');
    if (!_currentRun) {
      noteInput.disabled = true;
      btnAddNote.disabled = true;
    } else {
      noteInput.disabled = false;
      btnAddNote.disabled = false;
    }
  }

  function renderHeaderPhase() {
    const wrap = document.getElementById('headerPhaseWrap');
    const label = document.getElementById('headerPhase');
    if (!_currentRun) { wrap.style.display = 'none'; return; }

    wrap.style.display = 'flex';
    wrap.className = 'phase-indicator status-' + _currentRun.status;

    const activeStep = _currentRun.steps.find(s => s.status === 'active');
    label.textContent = activeStep ? activeStep.label : (_currentRun.status === 'done' ? 'Complete' : _currentRun.status);
  }

  // ── Step / run actions ───────────────────────────────────────────────
  async function withBusy(fn) {
    if (_isBusy) return;
    _isBusy = true;
    try { await fn(); }
    catch (e) { toast('Error: ' + e.message, 'error'); }
    finally { _isBusy = false; }
  }

  function advanceRun(btnEl) {
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Advancing...'; }
    withBusy(async () => {
      const data = await api({ action: 'advance_run', run_id: _currentRun.id });
      _currentRun = data.run;
      await refreshEventsAndRender();
    });
  }

  function completeStep(stepId, btnEl) {
    const note = prompt('Optional note for this step:', '') || '';
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Marking Done...'; }
    withBusy(async () => {
      const data = await api({ action: 'complete_step', run_id: _currentRun.id, step_id: stepId, note });
      _currentRun = data.run;
      await refreshEventsAndRender();
      toast('Step marked done', 'success');
    });
  }

  function skipStep(stepId, btnEl) {
    if (!confirm('Skip this step?')) return;
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Skipping...'; }
    withBusy(async () => {
      const data = await api({ action: 'skip_step', run_id: _currentRun.id, step_id: stepId });
      _currentRun = data.run;
      await refreshEventsAndRender();
      toast('Step skipped', 'info');
    });
  }

  function rewindToStep(stepId, stepLabel, btnEl) {
    const idx = (_currentRun?.steps || []).findIndex(s => s.id === stepId);
    const keepCount = idx > 0 ? idx : 0;
    const msg = keepCount > 0
      ? `Rewind and rerun from Step ${idx + 1} ("${stepLabel}")?\n\nSteps 1–${keepCount} (including completed Wrish/earlier outputs) stay completely intact. This step and any later steps will reset and rerun.`
      : `Rewind and rerun from Step 1 ("${stepLabel}")?\n\nAll steps in this run will reset and rerun.`;
    if (!confirm(msg)) return;

    if (btnEl) {
      btnEl.disabled = true;
      btnEl.innerHTML = '<span class="spin-sm"></span> Rewinding...';
    }
    if (_currentRun) {
      _currentRun.status = 'running';
      _currentRun.steps.forEach((s, i) => {
        if (i === idx) { s.status = 'active'; s.error_text = null; }
        else if (i > idx) { s.status = 'pending'; s.error_text = null; s.result_summary = null; }
      });
      _lastWtfCliSig = '';
      renderHeaderPhase();
      renderCLI();
      startOrStopDisplayPolling();
    }
    withBusy(async () => {
      const data = await api({ action: 'rewind_to_step', run_id: _currentRun.id, step_id: stepId });
      _currentRun = data.run;
      await refreshEventsAndRender();
      toast('Rewound & restarted from ' + stepLabel, 'success');
    });
  }

  function retryStep(stepId, btnEl) {
    if (btnEl) {
      btnEl.disabled = true;
      btnEl.innerHTML = '<span class="spin-sm"></span> Retrying...';
    }
    // Instant optimistic UI update (0ms)
    if (_currentRun) {
      _currentRun.status = 'running';
      _currentRun.steps.forEach(s => {
        if (s.id === stepId) { s.status = 'active'; s.error_text = null; }
      });
      renderHeaderPhase();
      renderCLI();
      startOrStopDisplayPolling();
    }
    withBusy(async () => {
      const data = await api({ action: 'retry_step', run_id: _currentRun.id, step_id: stepId });
      _currentRun = data.run;
      await refreshEventsAndRender();
    });
  }

  function pauseRun(btnEl) {
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Pausing...'; }
    withBusy(async () => {
      const data = await api({ action: 'pause_run', run_id: _currentRun.id });
      _currentRun = data.run;
      await refreshEventsAndRender();
      toast('Run paused', 'info');
    });
  }

  function resumeRun(btnEl) {
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Resuming...'; }
    if (_currentRun) {
      _currentRun.status = 'running';
      renderHeaderPhase();
      startOrStopDisplayPolling();
    }
    withBusy(async () => {
      const data = await api({ action: 'resume_run', run_id: _currentRun.id });
      _currentRun = data.run;
      await refreshEventsAndRender();
      toast('Run resumed', 'success');
    });
  }

  function cancelRun(btnEl) {
    if (!confirm('Cancel this run? This cannot be undone.')) return;
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Cancelling...'; }
    // Instant optimistic UI update (0ms)
    if (_currentRun) {
      _currentRun.status = 'cancelled';
      _currentRun.steps.forEach(s => {
        if (s.status === 'active' || s.status === 'rescuing') {
          s.status = 'failed';
          s.error_text = 'Cancelled by human.';
        }
      });
      renderHeaderPhase();
      renderCLI();
      if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; }
    }
    withBusy(async () => {
      const data = await api({ action: 'cancel_run', run_id: _currentRun.id });
      _currentRun = data.run;
      await refreshEventsAndRender();
      toast('Run cancelled', 'info');
    });
  }

  async function addNote() {
    const input = document.getElementById('noteInput');
    const note = input.value.trim();
    if (!note || !_currentRun) return;
    input.value = '';
    autoResizeTextarea(input);
    try {
      await api({ action: 'add_note', run_id: _currentRun.id, note });
      await refreshEventsAndRender();
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  async function refreshEventsAndRender() {
    const eventsData = await api({ action: 'get_run_events', id: _currentRun.id }, 'GET');
    _events = eventsData.events || [];
    renderCLI();
    renderHeaderPhase();
    renderRunsList();
    updateInputBarState();
    await loadRuns(_pg.runsList.page);
    startOrStopDisplayPolling();
  }

  // ── Cloned Scheduler Forge: Logs modal ──────────────────────────────
  async function openLogsModal() {
    document.getElementById('logsModal').classList.add('open');
    await fetchLogFiles();
    await refreshLogContent(true);
    if (_logAutoRefresh) startLogIntervals();
  }

  function closeLogsModal() {
    document.getElementById('logsModal').classList.remove('open');
    stopLogIntervals();
  }

  function startLogIntervals() {
    if (!_logRefreshInterval) _logRefreshInterval = setInterval(refreshLogContent, 2000);
    if (!_logFileListInterval) _logFileListInterval = setInterval(fetchLogFiles, 10000);
  }

  function stopLogIntervals() {
    if (_logRefreshInterval) { clearInterval(_logRefreshInterval); _logRefreshInterval = null; }
    if (_logFileListInterval) { clearInterval(_logFileListInterval); _logFileListInterval = null; }
  }

  async function fetchLogFiles() {
    try {
      const data = await api({ action: 'list_log_files' }, 'GET');
      const files = data.files || [];
      const sel = document.getElementById('logFileSelect');
      if (files.length > 0) {
        const currentVal = sel.value;
        sel.innerHTML = files.map(f => `<option value="${escAttr(f)}">${escHtml(f)}</option>`).join('');
        if (currentVal && files.includes(currentVal)) {
          sel.value = currentVal;
        } else if (!_currentLogFile || !files.includes(_currentLogFile)) {
          _currentLogFile = files[0];
          sel.value = _currentLogFile;
        }
      } else {
        sel.innerHTML = '<option value="">No logs found</option>';
        _currentLogFile = '';
      }
    } catch (e) {}
  }

  async function refreshLogContent(forceScroll) {
    if (!_currentLogFile) return;
    try {
      const data = await api({ action: 'fetch_log_file', file: _currentLogFile }, 'GET');
      const box = document.getElementById('logContentBox');
      const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 20;
      box.textContent = data.content || '';
      if (_logAutoRefresh && (nearBottom || forceScroll)) {
        box.scrollTop = box.scrollHeight;
      }
    } catch (e) {}
  }

  function changeLogFile() {
    _currentLogFile = document.getElementById('logFileSelect').value;
    document.getElementById('logContentBox').textContent = 'Loading...';
    refreshLogContent(true);
  }

  function toggleLogRefresh() {
    _logAutoRefresh = !_logAutoRefresh;
    const btn = document.getElementById('btnToggleLogRefresh');
    if (_logAutoRefresh) {
      btn.innerHTML = '<i class="bi bi-pause-fill"></i>';
      startLogIntervals();
      refreshLogContent(true);
    } else {
      btn.innerHTML = '<i class="bi bi-play-fill"></i>';
      stopLogIntervals();
    }
  }
  
  function openQueueModal() {
    if (window.showIframeModal) {
      window.showIframeModal('/view_queue.php?embed=1', 'Loading Map Run Queue...');
    }
  }

  async function releaseLock(id, isGlobal = false) {
    if (!confirm('Force release this lock?')) return;
    const r = await api({ action: 'release_lock', lock_id: id });
    if (r.success) {
      toast('Lock released', 'success');
      openLocksModal();
    } else {
      toast('Release failed', 'error');
    }
  }

  async function cleanupLocks() {
    try {
      const data = await api({ action: 'cleanup_locks' });
      toast(`Cleaned up ${data.count} expired locks`, 'success');
      openLocksModal();
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  async function openLocksModal() {
    const data = await api({ action: 'get_global_locks' }, 'GET');
    const tbody = document.getElementById('locksTableBody');
    const locks = data.locks || [];
    if (locks.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; color:var(--text-dim); padding:30px;">All clear. No active locks found.</td></tr>';
    } else {
      tbody.innerHTML = locks.map(l => `
        <tr>
          <td><strong>${escHtml(l.task_name || ('#' + l.task_id))}</strong><br><small>#${l.task_id}</small></td>
          <td><span style="font-family:var(--mono); font-size:0.7rem; background:var(--bg); padding:2px 4px; border-radius:3px;">${escHtml(l.lock_key)}</span></td>
          <td>${l.age_seconds}s</td>
          <td>${l.ttl_seconds > 0 ? l.ttl_seconds + 's' : '<span style="color:var(--red);">Expired</span>'}</td>
          <td>${l.pid || '-'}</td>
          <td><button class="btn-forge-danger" onclick="WF.releaseLock(${l.id})">Release</button></td>
        </tr>`).join('');
    }
    document.getElementById('locksModal').classList.add('open');
  }

  // ── Flyouts / tabs ───────────────────────────────────────────────────
  function toggleFlyout(side) {
    const openingLeft  = side === 'left';
    const leftEl       = document.getElementById('flyoutLeft');
    const backdrop     = document.getElementById('flyoutBackdrop');
    const hLeft        = document.getElementById('hamburgerLeft');

    const leftOpen  = leftEl.classList.contains('open');

    if (openingLeft && leftOpen) { closeFlyouts(); return; }

    leftEl.classList.remove('open');
    hLeft.classList.remove('open');

    if (openingLeft)  { leftEl.classList.add('open');  hLeft.classList.add('open'); }
    backdrop.classList.add('visible');
  }

  function closeFlyouts() {
    document.getElementById('flyoutLeft').classList.remove('open');
    document.getElementById('flyoutBackdrop').classList.remove('visible');
    document.getElementById('hamburgerLeft').classList.remove('open');
  }

  function setLeftTab(tab) {
    document.querySelectorAll('.left-tab').forEach(t => t.classList.toggle('active', t.dataset.ltab === tab));
    document.querySelectorAll('.left-tab-content').forEach(c => c.classList.toggle('active', c.id === `ltab-${tab}`));
  }

  // ── Utilities ────────────────────────────────────────────────────────
  function toggleTheme() {
    const html = document.documentElement;
    const curr = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', curr);
    try { localStorage.setItem('spw_theme', curr); } catch(e) {}
    document.getElementById('themeBtn').querySelector('i').className = curr === 'dark' ? 'bi bi-moon-stars' : 'bi bi-sun';
  }

  function closeModal(id) {
    document.getElementById(id).classList.remove('open');
    if (id === 'logsModal') stopLogIntervals();
  }

  function toast(msg, type, duration) {
    type = type || 'info';
    duration = duration || 2800;
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    const icons = { success: '✓', error: '✕', info: '⚙' };
    el.innerHTML = `<span>${icons[type]||'⚙'}</span> ${escHtml(msg)}`;
    el.onclick = () => { el.classList.add('out'); setTimeout(()=>el.remove(), 250); };
    document.getElementById('toastContainer').appendChild(el);
    setTimeout(() => { el.classList.add('out'); setTimeout(()=>el.remove(), 250); }, duration);
  }

  function formatTime(ts) { return new Date(ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); }
  function fmtPollen(v) {
    const n = Number(v);
    if (!Number.isFinite(n) || n === 0) return '0.0000';
    if (n > 0 && n < 0.000001) return n.toFixed(8);
    if (n > 0 && n < 0.0001) return n.toFixed(6);
    return n.toFixed(4);
  }
  function fmtTk(n) {
    n = Number(n) || 0;
    if (n >= 1000000) return (n / 1000000).toFixed(2) + 'M';
    if (n >= 1000) return (n / 1000).toFixed(1) + 'k';
    return String(n);
  }
  function polliSubBadge(p) {
    if (!p || !p.calls) return '';
    const costPart = p.has_cost ? `${fmtPollen(p.cost_pollen)} P` : `${p.calls}c`;
    const tkPart = (p.prompt_tokens || p.completion_tokens) ? ` · ${fmtTk(p.prompt_tokens)}/${fmtTk(p.completion_tokens)}` : '';
    return `<span class="polli-pill ${p.has_cost ? 'paid' : 'pending'}" title="Pollinations: ${p.calls} call(s)${tkPart}">🌸 ${costPart}${tkPart}</span>`;
  }
  async function syncPolliBilling(btnEl) {
    if (!_currentRun) return;
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spin-sm"></span> Syncing...'; }
    try {
      const res = await api({ action: 'sync_polli_usage', force: true, run_id: _currentRun.id });
      const sync = res.sync || {};
      if (sync.ok) {
        toast(`Pollinations synced: ${sync.matched_new || 0} newly matched`, 'success');
      } else {
        toast('Polli sync: ' + (sync.error || 'done'), sync.error ? 'error' : 'info');
      }
      await openRun(_currentRun.id);
    } catch (e) {
      toast('Sync error: ' + e.message, 'error');
    } finally {
      if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Sync Polli Billing'; }
    }
  }
  function formatBytes(b) {
    b = Number(b) || 0;
    if (b <= 0) return '0 B';
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(2) + ' MB';
  }
  function reqBadgeClass(b) {
    b = Number(b) || 0;
    if (b <= 0) return '';
    if (b > 524288) return 'payload-hot';
    if (b >= 153600) return 'payload-warn';
    return 'payload-ok';
  }
  function escHtml(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
  function escAttr(s) { return escHtml(s).replace(/"/g, '&quot;'); }
  function autoResizeTextarea(el) { el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 160) + 'px'; }

  function attachFileToAgentishField(btn) {
      const group = btn.closest('.ctx-group');
      const ta = group ? group.querySelector('textarea') : null;
      if (!ta) return;
      const inp = document.createElement('input');
      inp.type = 'file';
      inp.accept = '.txt,.json,.md,.sql,.csv,.log,.xml,text/*,application/json';
      inp.onchange = () => {
          const f = (inp.files || [])[0];
          if (!f) return;
          if (f.size > 5 * 1024 * 1024) { toast('File exceeds 5MB limit.', 'error'); return; }
          const r = new FileReader();
          r.onload = (e) => {
              ta.value = String(e.target.result || '');
              ta.dispatchEvent(new Event('input'));
              toast('Loaded ' + f.name, 'success');
          };
          r.readAsText(f);
      };
      inp.click();
  }

  function generateWrishSession(btn) {
      const row = btn.closest('.step-editor-row');
      const input = row.querySelector('.wrish-session-id');
      input.value = 'wrish-' + Math.random().toString(36).substring(2, 10) + '-' + Date.now();
      input.dispatchEvent(new Event('input'));
  }

  return {
    init,
    openNewWorkflowModal, openEditWorkflowModal, cloneWorkflow, addStepEditorRow, removeStepEditorRow,
    moveStepEditorRowUp, moveStepEditorRowDown,
    saveWorkflow, deleteWorkflow,
    openStartRunModal, onStartRunPdfKindChange, searchStartRunPdf, selectStartRunPdfItem, clearStartRunPdfItem, confirmStartRun, attachFileToStartSource, attachFileToStartContext, attachFileToAgentishField,
    openMdDocPickerModal, filterMdPickerDocs, confirmAttachMdDoc,
    openRun, exportRun, advanceRun, completeStep, skipStep, retryStep, rewindToStep,
    pauseRun, resumeRun, cancelRun, addNote,
    toggleFlyout, closeFlyouts, toggleTheme, closeModal,
    generateWrishSession,
    openLogsModal, closeLogsModal, changeLogFile, toggleLogRefresh,
    openLocksModal, releaseLock, cleanupLocks, openWiringModal, openBlueprintModal, reloadBlueprint, copyBlueprint, downloadBlueprint, syncPolliBilling
  };
})();

document.addEventListener('DOMContentLoaded', function() {
  if (typeof window.WF !== 'undefined' && window.WF.init) {
    window.WF.init();
  } else {
    console.error('WF engine failed to initialize.');
  }
});
</script>

<?php //echo $eruda ?? ''; ?>

</body>
</html>
