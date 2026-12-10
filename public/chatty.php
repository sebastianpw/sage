<?php
// public/chatty.php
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
<title>Chatty — General Chat</title>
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
/* ═══════════════════════════════════════════════════════════════════════════
   CHATTY — Design System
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
  --amber-dim:    rgba(245,166,35,0.1);
  --green:        #22d3a0;
  --green-dim:    rgba(34,211,160,0.1);
  --red:          #f05060;
  --red-dim:      rgba(240,80,96,0.1);
  --blue:         #4da6ff;
  --blue-dim:     rgba(77,166,255,0.1);
  --violet:       #a78bfa;
  --violet-dim:   rgba(167,139,250,0.1);
  --violet-mid:   rgba(167,139,250,0.18);
  --violet-glow:  rgba(167,139,250,0.45);
  --teal:         #2dd4bf;
  --teal-dim:     rgba(45,212,191,0.14);
  --teal-mid:     rgba(45,212,191,0.22);
  --mono:         'Space Mono', 'Fira Mono', monospace;
  --sans:         'Syne', system-ui, sans-serif;
  --radius:       6px;
  --radius-lg:    10px;
}

:root[data-theme="light"], html[data-theme="light"] {
  --bg:           #f6f8fa;
  --surface:      #e1e4e8;
  --card:         #ffffff;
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
  --violet:       #7c3aed;
  --violet-dim:   rgba(124,58,237,0.1);
  --violet-mid:   rgba(124,58,237,0.18);
  --violet-glow:  rgba(124,58,237,0.4);
  --teal:         #0d9488;
  --teal-dim:     rgba(13,148,136,0.14);
  --teal-mid:     rgba(13,148,136,0.22);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

html, body {
  height: 100%; background: var(--bg); color: var(--text);
  font-family: var(--sans); font-size: 14px; line-height: 1.5;
  -webkit-font-smoothing: antialiased; overflow: hidden;
  touch-action: manipulation;
}

::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }
::-webkit-scrollbar-thumb:hover { background: var(--text-dim); }

/* ── LAYOUT ─────────────────────────────────────────────────────────────── */
.wi-layout { display: flex; flex-direction: column; height: 100vh; height: 100dvh; overflow: hidden; }

/* ── HEADER ─────────────────────────────────────────────────────────────── */
.wi-header {
  height: 52px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between; gap: 4px;
  padding: 0 8px; background: var(--surface); border-bottom: 1px solid var(--border);
  position: relative; z-index: 100;
}
.header-group-fixed {
  display: flex; align-items: center; gap: 4px; flex-shrink: 0;
}
.header-sage-scroll {
  flex: 1; min-width: 0; display: flex; align-items: center; gap: 4px;
  overflow-x: auto; overflow-y: hidden; scrollbar-width: none;
  -webkit-overflow-scrolling: touch; padding: 0 2px;
}
.header-sage-scroll::-webkit-scrollbar { display: none; }

.btn-icon-sm {
  width: 30px; height: 30px; border-radius: var(--radius);
  border: 1px solid var(--border); background: var(--card);
  color: var(--text-dim); cursor: pointer; transition: all 0.15s;
  display: flex; align-items: center; justify-content: center; font-size: 14px;
  flex-shrink: 0;
}
.btn-icon-sm:hover { border-color: var(--violet); color: var(--violet); background: var(--violet-dim); }
.btn-icon-sm.active {
  border-color: var(--violet) !important;
  color: var(--violet) !important;
  background: var(--violet-dim) !important;
}
#btnSageDashboard.active {
  border-color: var(--amber) !important;
  color: var(--amber) !important;
  background: var(--amber-dim) !important;
  box-shadow: inset 0 -2px 0 var(--amber);
}
.sage-nav-btn {
  width: 30px; height: 30px; border-radius: var(--radius);
  border: 1px solid var(--border); background: var(--card);
  color: var(--text); cursor: pointer; transition: all 0.15s;
  display: inline-flex; align-items: center; justify-content: center;
  font-size: 15px; line-height: 1; flex-shrink: 0; touch-action: manipulation;
}
.sage-nav-btn:hover { border-color: var(--amber); background: var(--amber-dim); }
.sage-nav-btn.active {
  border-color: var(--amber) !important;
  background: var(--amber-dim) !important;
  box-shadow: inset 0 -2px 0 var(--amber);
}
.wi-header, .wi-header button, .wi-header .phase-indicator, .wi-header .sched-mon-pill {
  touch-action: manipulation;
}
.wi-header button > i, .wi-header button > span {
  pointer-events: none;
}

/* ── FLYOUTS ────────────────────────────────────────────────────────────── */
.wi-flyout {
  position: fixed; top: 52px; bottom: 0; width: min(300px, 88vw);
  background: var(--surface); border-color: var(--border); z-index: 500;
  display: flex; flex-direction: column; overflow: hidden;
  transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1);
  box-shadow: 0 0 40px rgba(0,0,0,0.6);
}
.wi-flyout-left  { left: 0;  border-right: 1px solid var(--border); transform: translateX(-100%); }
.wi-flyout-right { right: 0; border-left: 1px solid var(--border);  transform: translateX(100%); }
.wi-flyout.open  { transform: translateX(0); }

.wi-flyout-backdrop {
  position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.45);
  z-index: 499; display: none; backdrop-filter: blur(2px);
}
.wi-flyout-backdrop.visible { display: block; }

.wi-hamburger {
  display: flex; align-items: center; justify-content: center;
  width: 32px; height: 32px; border-radius: var(--radius);
  border: 1px solid var(--border); background: var(--card);
  color: var(--text-dim); cursor: pointer; transition: all 0.15s;
  flex-shrink: 0; font-size: 15px; position: relative;
}
.wi-hamburger:hover, .wi-hamburger.open { border-color: var(--violet); color: var(--violet); background: var(--violet-dim); }
.hamburger-dot {
  position: absolute; top: 5px; right: 5px; width: 7px; height: 7px;
  border-radius: 50%; background: var(--green); display: none;
}
.hamburger-dot.active { display: block; }

.flyout-head {
  padding: 12px 14px 10px; border-bottom: 1px solid var(--border); flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between; gap: 6px;
}
.flyout-head-title {
  font-family: var(--mono); font-size: 0.65rem; color: var(--violet);
  text-transform: uppercase; letter-spacing: 2px;
}
.flyout-close {
  width: 24px; height: 24px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer; font-size: 12px;
  display: flex; align-items: center; justify-content: center; transition: all 0.15s;
}
.flyout-close:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }
.flyout-tool-btn {
  padding: 3px 8px; border-radius: 4px; border: 1px solid var(--violet);
  background: var(--violet-dim); color: var(--violet); cursor: pointer;
  font-family: var(--mono); font-size: 0.65rem; font-weight: 700;
  display: inline-flex; align-items: center; gap: 4px; transition: all 0.15s;
}
.flyout-tool-btn:hover { background: var(--violet); color: #000; }

.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab {
  flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem;
  color: var(--text-dim); text-align: center; cursor: pointer;
  text-transform: uppercase; letter-spacing: 1px;
  border-bottom: 2px solid transparent; transition: all 0.15s;
  background: none; border-top: none; border-left: none; border-right: none;
}
.left-tab.active { color: var(--violet); border-bottom-color: var(--violet); }
.left-tab:hover:not(.active) { color: var(--text); }

.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

/* ── Context / form fields ─────────────────────────────────────────────── */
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
.ctx-textarea:focus { outline: none; border-color: var(--violet); }
.ctx-textarea.tall { min-height: 100px; }

.ctx-input {
  width: 100%; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text); font-family: var(--mono);
  font-size: 0.73rem; padding: 7px 10px; transition: border-color 0.15s;
}
.ctx-input:focus { outline: none; border-color: var(--violet); }

.ctx-select {
  width: 100%; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text); font-family: var(--mono);
  font-size: 0.73rem; padding: 7px 10px; cursor: pointer;
  appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
  background-repeat: no-repeat; background-position: right 10px center; padding-right: 28px;
}
.ctx-select:focus { outline: none; border-color: var(--violet); }

.item-delete-btn {
  position: absolute; right: 6px; top: 6px; width: 20px; height: 20px;
  border-radius: 4px; border: 1px solid transparent; background: transparent;
  color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center;
  transition: all 0.15s; font-size: 10px;
}
.item-delete-btn:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

.delta-list { display: flex; flex-direction: column; gap: 4px; }
.delta-item {
  padding: 6px 10px; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); cursor: pointer; transition: all 0.15s;
  display: flex; flex-direction: column; position: relative;
}
.delta-item:hover { border-color: var(--violet); }
.delta-item.active-chat { border-color: var(--violet); background: var(--violet-dim); }
.delta-date { font-family: var(--mono); font-size: 0.6rem; color: var(--violet); }
.delta-topic { font-family: var(--mono); font-size: 0.72rem; color: var(--text); margin-top: 2px; padding-right: 76px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.empty-state { text-align: center; padding: 24px 12px; color: var(--text-dim); font-family: var(--mono); font-size: 0.75rem; }
.empty-icon { font-size: 28px; opacity: 0.2; margin-bottom: 6px; }

/* ── RIGHT FLYOUT — Agent Plan & Chat Navigation ───────────────────────── */
.agent-plan-panel {
  border-bottom: 1px solid var(--border);
  background: var(--bg);
  max-height: 46%;
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
}
.agent-plan-head {
  padding: 8px 12px;
  font-family: var(--mono);
  font-size: 0.65rem;
  color: var(--green);
  text-transform: uppercase;
  letter-spacing: 1px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-bottom: 1px solid var(--border);
}
.agent-plan-steps {
  overflow-y: auto;
  padding: 8px 10px;
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.agent-plan-step {
  padding: 6px 8px;
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-family: var(--mono);
  font-size: 0.7rem;
  display: flex;
  align-items: flex-start;
  gap: 6px;
}
.agent-plan-step.st-active { border-color: var(--violet); background: var(--violet-dim); }
.agent-plan-step.st-done { border-left: 3px solid var(--green); opacity: 0.85; }
.agent-plan-step.st-failed { border-left: 3px solid var(--red); }
.agent-plan-step.st-skipped { opacity: 0.45; text-decoration: line-through; }
.agent-plan-step-notes { font-size: 0.62rem; color: var(--text-dim); margin-top: 2px; }

.chat-nav-list { flex: 1; overflow-y: auto; padding: 10px; display: flex; flex-direction: column; gap: 6px; }
.chat-nav-item { padding: 9px 11px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; transition: all 0.15s; }
.chat-nav-item:hover { border-color: var(--violet); background: var(--violet-dim); }
.chat-nav-time { font-family: var(--mono); font-size: 0.6rem; color: var(--text-dim); margin-bottom: 4px; }
.chat-nav-snippet { font-family: var(--sans); font-size: 0.78rem; color: var(--text); line-height: 1.4; word-break: break-word; }
.nav-empty { text-align: center; padding: 24px 16px; color: var(--text-dim); font-family: var(--mono); font-size: 0.75rem; }

/* ── WTF WORKFLOW LIVE MONITOR (Chatty Extension) ───────────────────────── */
.wtf-mon-pill {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 4px 10px; border-radius: 16px;
  border: 1px solid var(--teal); background: var(--teal-dim); color: var(--teal);
  font-family: var(--mono); font-size: 0.68rem; font-weight: 700;
  cursor: pointer; transition: all 0.2s; white-space: nowrap;
}
.wtf-mon-pill:hover { filter: brightness(1.15); box-shadow: 0 0 10px rgba(45,212,191,0.35); }
.wtf-mon-pill.idle { border-color: var(--border); background: var(--card); color: var(--text-dim); }
.wtf-mon-pill.idle:hover { border-color: var(--teal); color: var(--teal); }

.wtf-mon-subcard {
  margin-top: 8px; padding: 8px 10px; background: var(--bg);
  border: 1px solid var(--border); border-radius: 6px; font-family: var(--mono); font-size: 0.72rem;
}
.wtf-mon-subcard summary { cursor: pointer; color: var(--teal); font-weight: 700; }
.wtf-mon-subitem { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 4px 0; border-bottom: 1px dashed var(--border); font-size: 0.68rem; }
.wtf-mon-subitem:last-child { border-bottom: none; }

.wtf-progress-bar-bg { width: 100%; height: 6px; background: var(--border); border-radius: 99px; overflow: hidden; margin: 8px 0; }
.wtf-progress-bar-fill { height: 100%; background: var(--teal); border-radius: 99px; transition: width 0.3s ease; }

.wi-modal.wide { max-width: 880px; }
.wi-modal.tall { height: 86vh; max-height: 86vh; }
.sched-mon-pill {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 3px 8px; border-radius: 14px; flex-shrink: 0;
  border: 1px solid var(--border); background: var(--card); color: var(--text-dim);
  font-family: var(--mono); font-size: 0.66rem; font-weight: 700;
  cursor: pointer; transition: all 0.2s; white-space: nowrap;
}
.sched-mon-pill:hover { border-color: var(--green); color: var(--text); }
.sched-mon-pill .sched-dot {
  width: 6px; height: 6px; border-radius: 50%; background: var(--red); flex-shrink: 0;
}
.sched-mon-pill.alive .sched-dot { background: var(--green); }
.sched-mon-pill.alive { border-color: rgba(34,211,160,0.45); color: var(--green); }
.sched-tab-btn {
  padding: 4px 10px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer;
  font-family: var(--mono); font-size: 0.68rem; font-weight: 700;
}
.sched-tab-btn.active { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.sched-table { width: 100%; border-collapse: collapse; font-family: var(--mono); font-size: 0.72rem; text-align: left; }
.sched-table th { padding: 8px 10px; border-bottom: 1px solid var(--border); color: var(--text-dim); text-transform: uppercase; font-size: 0.64rem; }
.sched-table td { padding: 9px 10px; border-bottom: 1px solid var(--border); color: var(--text); }

/* ── STUDIO RETURN STRIP & MENU LINK ────────────────────────────────────── */
.studio-return-bar {
  flex-shrink: 0; display: none; align-items: center; justify-content: space-between;
  gap: 8px; padding: 6px 14px;
  background: linear-gradient(90deg, var(--teal-dim), var(--surface));
  border-bottom: 1px solid var(--teal);
  font-family: var(--mono); font-size: 0.7rem; flex-wrap: wrap;
}
.studio-return-bar.visible { display: flex; }
.studio-return-info { display: flex; align-items: center; gap: 7px; color: var(--text); }
.studio-return-actions { display: flex; align-items: center; gap: 6px; margin-left: auto; }
.studio-ret-btn {
  padding: 4px 10px; border-radius: 14px; background: var(--teal); color: #000;
  font-family: var(--mono); font-size: 0.68rem; font-weight: 700; text-decoration: none;
  display: inline-flex; align-items: center; gap: 4px; transition: filter 0.15s;
}
.studio-ret-btn:hover { filter: brightness(1.1); }
.studio-stay-btn {
  padding: 4px 9px; border-radius: 14px; border: 1px solid var(--border-glow);
  background: var(--card); color: var(--text-dim); font-family: var(--mono);
  font-size: 0.65rem; cursor: pointer; transition: all 0.15s;
}
.studio-stay-btn:hover { border-color: var(--amber); color: var(--amber); }

.flyout-studio-link {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  padding: 9px 14px; background: var(--teal-dim); border-bottom: 1px solid var(--border);
  color: var(--teal); text-decoration: none; font-family: var(--mono); font-size: 0.72rem;
  flex-shrink: 0; transition: background 0.15s;
}
.flyout-studio-link:hover { background: var(--teal-mid); }

/* ── MAIN AREA ──────────────────────────────────────────────────────────── */
.wi-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; background: var(--bg); min-height: 0; }
.wi-conversation { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 14px; }

.wi-welcome {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  height: 100%; text-align: center; gap: 20px; padding: 40px;
}
.wi-welcome-sigil { font-size: 52px; opacity: 0.15; line-height: 1; font-family: var(--mono); }
.wi-welcome-title { font-family: var(--mono); font-size: 1rem; color: var(--violet); text-transform: uppercase; letter-spacing: 3px; }
.wi-welcome-body { font-size: 0.85rem; color: var(--text-dim); line-height: 1.7; max-width: 480px; }

/* ── LAZY LOAD EARLIER BAR ──────────────────────────────────────────────── */
.load-earlier-wrap {
  display: flex; align-items: center; justify-content: center; gap: 8px;
  padding: 8px 10px; border-radius: var(--radius);
  background: var(--surface); border: 1px dashed var(--border-glow);
  flex-shrink: 0; flex-wrap: wrap;
}
.load-earlier-btn {
  padding: 5px 12px; border-radius: 16px;
  border: 1px solid var(--violet); background: var(--violet-dim); color: var(--violet);
  font-family: var(--mono); font-size: 0.68rem; font-weight: 700;
  cursor: pointer; display: inline-flex; align-items: center; gap: 5px;
  min-height: 30px; transition: all 0.15s;
}
.load-earlier-btn:hover { background: var(--violet); color: #000; }
.load-earlier-all-btn {
  padding: 5px 10px; border-radius: 16px;
  border: 1px solid var(--border); background: transparent; color: var(--text-dim);
  font-family: var(--mono); font-size: 0.66rem;
  cursor: pointer; min-height: 30px; transition: all 0.15s;
}
.load-earlier-all-btn:hover { border-color: var(--text); color: var(--text); }

.msg { display: flex; gap: 12px; animation: msgIn 0.25s ease; }
@keyframes msgIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
.msg-user { flex-direction: row-reverse; }

.msg-avatar {
  width: 32px; height: 32px; border-radius: var(--radius);
  display: flex; align-items: center; justify-content: center;
  font-size: 14px; flex-shrink: 0; font-family: var(--mono); font-weight: bold;
}
.msg-avatar.user-av { background: var(--violet-dim); border: 1px solid var(--violet-glow); color: var(--violet); }
.msg-avatar.ai-av   { background: var(--blue-dim);   border: 1px solid var(--blue);        color: var(--blue); }
.msg-avatar.tool-av { background: var(--amber-dim);  border: 1px solid var(--amber);       color: var(--amber); font-size: 12px; }

.msg-bubble { max-width: calc(100% - 56px); padding: 12px 16px; border-radius: var(--radius-lg); font-size: 0.85rem; line-height: 1.7; }
.msg-user .msg-bubble { background: var(--violet-dim); border: 1px solid var(--violet-glow); color: var(--text-bright); border-top-right-radius: 3px; }
.msg-ai .msg-bubble   { background: var(--card); border: 1px solid var(--border); color: var(--text); border-top-left-radius: 3px; }
.msg-bubble-meta { display: flex; gap: 8px; align-items: center; margin-bottom: 6px; flex-wrap: wrap; }
.msg-protocol-badge {
  font-family: var(--mono); font-size: 0.6rem; padding: 1px 6px; border-radius: 3px;
  background: var(--violet-dim); border: 1px solid var(--violet); color: var(--violet);
  text-transform: uppercase; letter-spacing: 1px;
}
.msg-timestamp { font-family: var(--mono); font-size: 0.6rem; color: var(--text-dim); }

.msg-action-btn {
  background: none; border: none; color: var(--text-dim); cursor: pointer; font-size: 13px; 
  padding: 2px 4px; transition: color 0.15s; display: flex; align-items: center; justify-content: center;
}
.msg-action-btn:hover { color: var(--violet); }
.msg-action-btn.delete-btn:hover { color: var(--red); }

.ai-section-body, .user-section-body { font-size: 0.84rem; line-height: 1.75; }
.ai-section-body { color: var(--text); }
.user-section-body { color: var(--text-bright); }

/* ── INLINE TOOL CALL / RESULT CARDS ────────────────────────────────────── */
.tool-calls-list { display: flex; flex-direction: column; gap: 6px; margin-top: 6px; }
.tool-card {
  background: var(--surface); border: 1px solid var(--border);
  border-radius: var(--radius); font-family: var(--mono); font-size: 0.72rem;
  overflow: hidden;
}
.tool-card summary {
  padding: 7px 10px; cursor: pointer; display: flex; align-items: center; gap: 8px;
  list-style: none; user-select: none; color: var(--text);
}
.tool-card summary::-webkit-details-marker { display: none; }
.tool-card summary:hover { background: var(--card-hover); }
.tool-card-name { color: var(--amber); font-weight: 700; }
.tool-card-status { margin-left: auto; font-size: 0.65rem; padding: 1px 6px; border-radius: 10px; }
.tool-card-status.ok { color: var(--green); border: 1px solid var(--green); background: var(--green-dim); }
.tool-card-status.err { color: var(--red); border: 1px solid var(--red); background: var(--red-dim); }
.tool-card-body {
  padding: 8px 10px; border-top: 1px solid var(--border); background: var(--bg);
  max-height: 260px; overflow-y: auto; white-space: pre-wrap; word-break: break-word;
  font-size: 0.7rem; color: var(--text-dim);
}

/* ── DOWNLOAD & GRAPH DELIVERY CARDS ────────────────────────────────────── */
.dl-card {
  margin-top: 8px;
  background: var(--card);
  border: 1px solid var(--green);
  border-radius: var(--radius);
  padding: 10px 12px;
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.dl-card-icon {
  width: 34px; height: 34px; border-radius: var(--radius);
  background: var(--green-dim); color: var(--green);
  display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;
}
.dl-card-info { flex: 1; min-width: 140px; }
.dl-card-title { font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--text-bright); word-break: break-word; }
.dl-card-meta { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); margin-top: 2px; }
.dl-card-btn {
  padding: 7px 14px; border-radius: var(--radius); background: var(--green); color: #000;
  border: none; font-family: var(--mono); font-size: 0.72rem; font-weight: 700;
  text-decoration: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;
  min-height: 34px; transition: filter 0.15s; flex-shrink: 0;
}
.dl-card-btn:hover { filter: brightness(1.1); }
.dl-card.graph-card { border-color: var(--violet); }
.dl-card.graph-card .dl-card-icon { background: var(--violet-dim); color: var(--violet); }
.dl-card.graph-card .dl-card-btn { background: var(--violet); color: #000; }

/* ── INLINE LAZY GALLERY CARD ───────────────────────────────────────────── */
.inline-gallery-card {
  margin-top: 8px;
  background: var(--card);
  border: 1px solid var(--border-glow);
  border-radius: var(--radius);
  overflow: hidden;
}
.inline-gallery-head {
  padding: 8px 12px;
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.inline-gallery-title {
  font-family: var(--mono);
  font-size: 0.76rem;
  font-weight: 700;
  color: var(--text-bright);
  flex: 1;
  min-width: 140px;
}
.inline-gallery-meta {
  font-family: var(--mono);
  font-size: 0.65rem;
  color: var(--text-dim);
}
.inline-gallery-frame-wrap {
  position: relative;
  width: 100%;
  aspect-ratio: 20 / 26;
  max-height: 82dvh;
  background: var(--bg);
}
.inline-gallery-frame-wrap > iframe,
.inline-gallery-frame-wrap > .inline-gallery-placeholder {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}
.inline-gallery-placeholder {
  width: 100%;
  height: 100%;
  background: var(--surface);
  opacity: 0.78;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 16px;
  text-align: center;
  cursor: pointer;
  transition: opacity 0.15s, background 0.15s;
  user-select: none;
}
.inline-gallery-placeholder:hover {
  opacity: 0.98;
  background: var(--card-hover);
}
.inline-gallery-placeholder-title {
  font-family: var(--mono);
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--text-bright);
  letter-spacing: 0.5px;
}
.inline-gallery-placeholder-sub {
  font-family: var(--mono);
  font-size: 0.68rem;
  color: var(--text-dim);
  max-width: 90%;
}

/* CODE BLOCKS */
.code-block-wrapper { position: relative; margin: 12px 0; }
.code-copy-btn {
  position: absolute; top: 6px; right: 6px;
  background: var(--surface); border: 1px solid var(--border);
  color: var(--text-dim); border-radius: 4px; padding: 4px 8px;
  font-family: var(--mono); font-size: 0.65rem; cursor: pointer;
  display: flex; align-items: center; gap: 6px; transition: all 0.15s;
}
.code-copy-btn:hover { color: var(--violet); border-color: var(--violet); }
.code-block-wrapper pre {
  background: var(--bg); padding: 12px; padding-top: 38px;
  border-radius: var(--radius); overflow-x: auto; margin: 0;
  border: 1px solid var(--border);
}
.code-block-wrapper code { font-family: var(--mono); font-size: 0.8rem; }

.msg-loading .msg-bubble { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 12px 16px; }
.typing-dots span {
  display: inline-block; width: 6px; height: 6px; border-radius: 50%;
  background: var(--blue); margin: 0 2px; animation: typing 1.2s ease-in-out infinite;
}
.typing-dots span:nth-child(2) { animation-delay: 0.2s; }
.typing-dots span:nth-child(3) { animation-delay: 0.4s; }
@keyframes typing { 0%,80%,100% { transform: translateY(0); opacity: 0.4; } 40% { transform: translateY(-6px); opacity: 1; } }

.bubble-stop-btn {
  background: transparent; border: 1px solid var(--border); color: var(--text-dim);
  border-radius: var(--radius); font-family: var(--mono); font-size: 0.68rem; padding: 3px 8px;
  cursor: pointer; display: flex; align-items: center; gap: 4px; transition: all 0.15s;
}
.bubble-stop-btn:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

/* ── INPUT BAR ──────────────────────────────────────────────────────────── */
.wi-input-bar { padding: 10px 16px 12px; border-top: 1px solid var(--border); background: var(--surface); flex-shrink: 0; display: flex; flex-direction: column; gap: 8px; }
.input-bar-top { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.mode-pill {
  padding: 4px 10px; border-radius: 20px; border: 1px solid var(--border);
  font-family: var(--mono); font-size: 0.66rem; color: var(--text-dim);
  cursor: pointer; background: var(--card); transition: all 0.15s;
  display: inline-flex; align-items: center; gap: 5px; min-height: 28px;
}
.mode-pill:hover { border-color: var(--violet); color: var(--violet); }
.mode-pill.on { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.mode-pill.sandboxed { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.mode-pill.plan-pill { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.mode-pill.model-pill { border-color: var(--border-glow); color: var(--text); max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.input-bar-bottom { display: flex; gap: 8px; align-items: flex-end; }
.wi-textarea {
  flex: 1; background: var(--card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text-bright);
  font-family: var(--sans); font-size: 0.88rem; padding: 10px 14px;
  resize: none; min-height: 44px; max-height: 200px;
  transition: border-color 0.15s; line-height: 1.5; overflow-y: auto;
}
.wi-textarea:focus { outline: none; border-color: var(--violet); }
.wi-textarea::placeholder { color: var(--text-dim); }

.btn-send {
  width: 44px; height: 44px; border-radius: var(--radius);
  background: var(--violet); color: #000; border: none;
  cursor: pointer; transition: all 0.15s; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 16px;
}
.btn-send:hover { filter: brightness(1.15); transform: translateY(-1px); }
.btn-send.loading { background: var(--red); color: #fff; }
.btn-send.loading:hover { background: #b91c1c; }

.btn-icon {
  width: 44px; height: 44px; border-radius: var(--radius);
  background: var(--surface); color: var(--text-dim); border: 1px solid var(--border);
  cursor: pointer; transition: all 0.15s; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 18px;
}
.btn-icon:hover { color: var(--violet); border-color: var(--violet); }

/* File Attachments */
.attached-files-container { display: flex; gap: 8px; flex-wrap: wrap; }
.file-chip {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 4px 8px; border-radius: var(--radius);
  background: var(--card); border: 1px solid var(--border);
  font-family: var(--mono); font-size: 0.75rem; color: var(--text);
}
.file-chip button {
  background: none; border: none; color: var(--text-dim);
  cursor: pointer; padding: 0; font-size: 0.9rem; margin-left: 2px;
}
.file-chip button:hover { color: var(--red); }

/* ── MODALS ─────────────────────────────────────────────────────────────── */
.wi-modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.8); backdrop-filter: blur(3px);
  z-index: 9999; display: none; align-items: center; justify-content: center; padding: 12px;
}
.wi-modal-overlay.open { display: flex; }
.wi-modal {
  background: var(--surface); border: 1px solid var(--border-glow);
  border-radius: var(--radius-lg); width: 100%; max-width: 680px; max-height: 92vh;
  display: flex; flex-direction: column; box-shadow: 0 20px 60px rgba(0,0,0,0.7); animation: modalIn 0.2s ease;
}
.wi-modal-header {
  padding: 14px 16px; border-bottom: 1px solid var(--border);
  display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; gap: 8px;
}
.wi-modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--violet); text-transform: uppercase; letter-spacing: 1.5px; }
.wi-modal-close {
  width: 30px; height: 30px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer;
  display: flex; align-items: center; justify-content: center; font-size: 14px; transition: all 0.15s;
}
.wi-modal-close:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }
.wi-modal-body { padding: 16px; overflow-y: auto; flex: 1; }
.wi-modal-footer {
  padding: 12px 16px; border-top: 1px solid var(--border);
  display: flex; justify-content: flex-end; gap: 8px; flex-shrink: 0; background: var(--bg);
}

.btn-primary {
  padding: 8px 16px; background: var(--violet); color: #000; border: none;
  border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem;
  font-weight: 700; text-transform: uppercase; letter-spacing: 1px; transition: all 0.15s;
  min-height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px;
}
.btn-primary:hover { filter: brightness(1.1); }
.btn-secondary {
  padding: 8px 14px; background: transparent; color: var(--text-dim); border: 1px solid var(--border);
  border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem; transition: all 0.15s;
  min-height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px;
}
.btn-secondary:hover { border-color: var(--border-glow); color: var(--text); }
.btn-danger {
  padding: 8px 14px; background: var(--red-dim); color: var(--red); border: 1px solid var(--red);
  border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem; transition: all 0.15s;
  min-height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px;
}
.btn-danger:hover { background: var(--red); color: #fff; }

/* ── TOOL & RECIPE CRUD MODAL STYLES ────────────────────────────────────── */
.tools-toolbar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.tools-list { display: flex; flex-direction: column; gap: 8px; }
.tool-item-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 10px 12px; display: flex; flex-direction: column; gap: 6px;
}
.tool-item-card.disabled { opacity: 0.55; }
.tool-item-top { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.tool-item-name { font-family: var(--mono); font-size: 0.82rem; font-weight: 700; color: var(--text-bright); }
.tool-type-badge {
  font-family: var(--mono); font-size: 0.62rem; padding: 2px 7px; border-radius: 10px;
  border: 1px solid var(--border-glow); color: var(--amber); background: var(--amber-dim); text-transform: uppercase;
}
.tool-cat-badge {
  font-family: var(--mono); font-size: 0.6rem; padding: 2px 6px; border-radius: 10px;
  border: 1px solid var(--violet); color: var(--violet); background: var(--violet-dim);
}
.tool-ondemand-badge {
  font-family: var(--mono); font-size: 0.6rem; padding: 2px 6px; border-radius: 10px;
  border: 1px solid var(--green); color: var(--green); background: var(--green-dim);
}
.tool-builtin-badge {
  font-family: var(--mono); font-size: 0.6rem; padding: 2px 6px; border-radius: 10px;
  border: 1px solid var(--blue); color: var(--blue); background: var(--blue-dim);
}
.tool-item-desc { font-size: 0.76rem; color: var(--text-dim); line-height: 1.45; }
.tool-item-actions { display: flex; gap: 6px; align-items: center; margin-left: auto; }
.tool-toggle-btn {
  padding: 4px 10px; border-radius: 14px; font-family: var(--mono); font-size: 0.65rem;
  font-weight: 700; cursor: pointer; border: 1px solid var(--border); background: var(--bg); color: var(--text-dim);
  min-height: 30px;
}
.tool-toggle-btn.on { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.json-valid-pill {
  font-family: var(--mono); font-size: 0.68rem; padding: 4px 8px; border-radius: 4px; margin-top: 4px;
}
.json-valid-pill.ok { color: var(--green); background: var(--green-dim); border: 1px solid var(--green); }
.json-valid-pill.err { color: var(--red); background: var(--red-dim); border: 1px solid var(--red); }

/* ── TOAST ──────────────────────────────────────────────────────────────── */
.toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 99999; display: flex; flex-direction: column; gap: 6px; pointer-events: none; }
.toast {
  padding: 8px 14px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--border);
  font-family: var(--mono); font-size: 0.76rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.5);
  animation: toastIn 0.2s ease; pointer-events: all; cursor: pointer; display: flex; gap: 6px; align-items: center; max-width: 300px;
}
.toast.success { border-color: var(--green); }
.toast.error   { border-color: var(--red); color: var(--red); }
.toast.info    { border-color: var(--violet); }
.toast.out     { animation: toastOut 0.2s forwards; }

.sep { height: 1px; background: var(--border); margin: 10px 0; }

@keyframes toastIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
@keyframes toastOut { to { opacity: 0; transform: translateY(8px); } }
@keyframes modalIn { from { opacity: 0; transform: scale(0.96) translateY(-8px); } to { opacity: 1; transform: none; } }

/* ── PAGINATION BAR ── */
.pg-bar { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 4px 2px; margin-top: 4px; font-family: var(--mono); }
.pg-btn { width: 26px; height: 26px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; transition: all 0.15s; flex-shrink: 0; }
.pg-btn:hover:not(:disabled) { border-color: var(--violet); color: var(--violet); background: var(--violet-dim); }
.pg-btn:disabled { opacity: 0.35; cursor: not-allowed; }
.pg-input { width: 40px; height: 26px; text-align: center; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.72rem; padding: 0 2px; }
.pg-input:focus { outline: none; border-color: var(--violet); }
.pg-of { font-size: 0.68rem; color: var(--text-dim); white-space: nowrap; }
</style>
</head>
<body>

<div class="wi-layout">

<div class="wi-flyout-backdrop" id="flyoutBackdrop" onclick="Chatty.closeFlyouts()"></div>










<header class="wi-header">
  <!-- Fixed Left Controls (always visible) -->
  <div class="header-group-fixed">
    <button class="wi-hamburger" id="hamburgerLeft" onclick="Chatty.toggleFlyout('left')" title="Chats &amp; Settings">
      <i class="bi bi-layout-text-sidebar"></i>
    </button>
    <button class="btn-icon-sm"
            id="btnSageOverlay"
            onclick="Chatty.handleSageOverlayTap()"
            title="SAGE Tools (Tap: Toggle / Double-tap: Reset)"
            style="width:30px;height:30px;touch-action:manipulation;">
      <i class="bi bi-speedometer2"></i>
    </button>
    <button class="btn-icon-sm"
            id="btnSageDashboard"
            onclick="Chatty.openSageDashboard()"
            title="SAGE Dashboard"
            style="width:30px;height:30px;touch-action:manipulation;">
      <i class="bi bi-lightning-charge-fill"></i>
    </button>

    
    <button class="sage-nav-btn" data-sage-tab="scheduler" onclick="Chatty.openSageTab('scheduler')" title="Scheduler / Control Deck">🌀</button>
    <button class="sage-nav-btn" data-sage-tab="queue" onclick="Chatty.openSageTab('queue')" title="Queue">☰</button>
    <button class="sage-nav-btn" data-sage-tab="polli" onclick="Chatty.openSageTab('polli')" title="Polly">🌱</button>
  </div>

  <!-- Horizontally Scrollable SAGE Tabs Strip -->
  <div class="header-sage-scroll" id="sageHeaderTabsScroll">
    <button class="sage-nav-btn" data-sage-tab="clipboard" onclick="Chatty.openSageTab('clipboard')" title="Clipboard">📋</button>
    <button class="sage-nav-btn" data-sage-tab="creatives" onclick="Chatty.openSageTab('creatives')" title="Creatives &amp; Entities">💡</button>
    <button class="sage-nav-btn" data-sage-tab="legacy" onclick="Chatty.openSageTab('legacy')" title="Legacy Dashboard">🧭</button>
    <span id="sageCustomTabsWrap" style="display:inline-flex;align-items:center;gap:4px;"></span>
  </div>

  <!-- Fixed Right Controls (always visible) -->
  <div class="header-group-fixed">
    <button id="themeToggle"
            class="btn-icon-sm"
            title="Toggle theme"
            style="font-size:14px;">
      <span id="themeIcon">🌙</span>
    </button>
    <button class="btn-icon-sm" onclick="Chatty.downloadChat()" title="Download Chat">
      <i class="bi bi-download"></i>
    </button>
    <div class="phase-indicator wtf-mon-pill idle" id="wtfMonitorPill" onclick="Chatty.openWtfMonitorModal()" title="Live WTF Workflow Progress" style="padding:3px 7px;font-size:0.64rem;"><span class="phase-dot" id="wtfMonitorPillDot" style="background:var(--text-dim);"></span><span id="wtfMonitorPillText">⚙ WTF</span></div>
    <div class="sched-mon-pill" id="chattySchedPill" onclick="Chatty.openSchedModal()" title="Scheduler Heartbeat, Logs &amp; Locks" style="padding:3px 7px;gap:4px;height:30px;"><span class="sched-dot" id="chattySchedDot"></span><span style="font-size:13px;line-height:1;">📒</span></div>
    <button class="btn-icon-sm" onclick="Chatty.clearConversation()" title="New Chat">
      <i class="bi bi-plus-circle"></i>
    </button>
    <button class="wi-hamburger" id="hamburgerRight" onclick="Chatty.toggleFlyout('right')" title="Plan &amp; Chat Navigation">
      <i class="bi bi-list-nested"></i>
      <span class="hamburger-dot" id="rightNavDot"></span>
    </button>
  </div>
</header>

<!-- LEFT FLYOUT — Chats / Settings / Tools & Recipes Launchers -->
<div class="wi-flyout wi-flyout-left" id="flyoutLeft">
  <div class="flyout-head">
    <span class="flyout-head-title">Menu</span>
    <div style="display:flex; align-items:center; gap:5px;">
      <button class="flyout-tool-btn" onclick="Chatty.cloneChat(event, null)" title="Clone Active Chat">
        <i class="bi bi-copy"></i>
      </button>
      <button class="flyout-tool-btn" onclick="Chatty.openRecipesModal()" title="Agent Recipes">
        <i class="bi bi-journal-bookmark"></i> Recipes
      </button>
      <button class="flyout-tool-btn" onclick="Chatty.openToolsModal()" title="Manage Tools">
        <i class="bi bi-wrench-adjustable"></i> Tools
      </button>
      <button class="flyout-close" onclick="Chatty.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
    </div>
  </div>
  <div style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
    <a href="/studio.php" target="_top" class="flyout-studio-link" title="Switch to simplified SAGE Studio view">
      <span>✨ <strong>SAGE Studio</strong> <span style="opacity:0.75;font-weight:400;">(Simple View)</span></span>
      <i class="bi bi-arrow-right-short" style="font-size:16px;"></i>
    </a>
    <div class="left-tabs">
      <button class="left-tab active" data-ltab="chats">Chats</button>
      <button class="left-tab" data-ltab="settings">Settings</button>
    </div>
    <div class="left-tab-body">

      <!-- CHATS TAB -->
      <div class="left-tab-content active" id="ltab-chats">
        <div class="delta-list" id="chatSessionsList">
          <div class="empty-state"><div class="empty-icon">💬</div>No past chats</div>
        </div>
        <div class="pg-bar" id="chatSessionsListPager" style="display:none;">
          <button class="pg-btn" id="chatSessionsListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="chatSessionsListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="chatSessionsListPagerTotal">1</span></span>
          <button class="pg-btn" id="chatSessionsListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
      </div>
      
      <!-- SETTINGS TAB -->
      <div class="left-tab-content" id="ltab-settings">
        <div class="ctx-group">
          <button type="button" class="btn-secondary" style="width:100%;font-size:0.72rem;border-color:var(--amber);color:var(--amber);" onclick="Chatty.openSageSettingsModal()">
            <i class="bi bi-sliders"></i> Dashboard Profiles &amp; Settings
          </button>
        </div>
        <div class="ctx-group">
          <button type="button" class="btn-secondary" id="btnOpenUpdaterFlyout" style="width:100%;font-size:0.72rem;border-color:var(--teal);color:var(--teal);display:flex;align-items:center;justify-content:center;gap:6px;" onclick="Chatty.openUpdaterModal()">
            <i class="bi bi-cloud-arrow-down"></i> <span>System Updates</span>
            <span id="updaterFlyoutBadge" style="display:none;padding:1px 6px;border-radius:10px;background:var(--green);color:#000;font-size:0.6rem;font-weight:700;">UPDATE</span>
          </button>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Chat Model ([🔧] = native tools)</label>
          <select class="ctx-select" id="setModel" onchange="Chatty.onSettingLiveChange()"></select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">System Prompt</label>
          <textarea class="ctx-textarea tall" id="setSystemPrompt"
            placeholder="You are a helpful and detailed AI assistant..." onchange="Chatty.onSettingLiveChange()"></textarea>
        </div>

        <div class="sep"></div>
        <div class="ctx-group" style="display:flex; align-items:center; gap:8px;">
          <input type="checkbox" id="setAgentMode" style="accent-color:var(--green); width:16px; height:16px;" onchange="Chatty.onSettingLiveChange(true)">
          <label class="ctx-label" style="margin:0; cursor:pointer; color:var(--green);" for="setAgentMode">
            Agent Mode (Multi-Step + Tools)
          </label>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Protocol</label>
          <select class="ctx-select" id="setToolProtocol" onchange="Chatty.onSettingLiveChange(true)">
            <option value="auto">Auto (Native if supported, else Prompt)</option>
            <option value="native">Native OpenAI Tools</option>
            <option value="prompt">Prompt Tools (Universal Fallback)</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Profile (Sandbox)</label>
          <select class="ctx-select" id="setToolProfile" onchange="Chatty.onSettingLiveChange(true)">
            <option value="full">Full (All Tools + Shell)</option>
            <option value="production">Production (Blocks run_shell)</option>
            <option value="kg">KG Curation (Blocks run_shell &amp; write_file)</option>
            <option value="readonly">Read-Only (Inspect &amp; Search Only)</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Loading Strategy</label>
          <select class="ctx-select" id="setToolLoading" onchange="Chatty.onSettingLiveChange(true)">
            <option value="manifest">Full Manifest (Compact + load_tools)</option>
            <option value="all">Send All Schemas Upfront</option>
          </select>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px;">
          <div>
            <label class="ctx-label">Max Steps</label>
            <input type="number" class="ctx-input" id="setMaxSteps" min="1" max="200" value="15" onchange="Chatty.onSettingLiveChange()">
          </div>
          <div>
            <label class="ctx-label">Time Limit (s)</label>
            <input type="number" class="ctx-input" id="setMaxSeconds" min="10" max="3600" value="300" onchange="Chatty.onSettingLiveChange()">
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px;">
          <button class="btn-secondary" id="btnManageToolsSidebar" style="font-size:0.7rem;border-color:var(--violet);color:var(--violet);" onclick="Chatty.openToolsModal()">
            <i class="bi bi-wrench-adjustable"></i> Tools
          </button>
          <button class="btn-secondary" id="btnManageRecipesSidebar" style="font-size:0.7rem;border-color:var(--green);color:var(--green);" onclick="Chatty.openRecipesModal()">
            <i class="bi bi-journal-bookmark"></i> Recipes
          </button>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Home Screen (Landing Mode)</label>
          <select class="ctx-select" id="setLandingMode" onchange="Chatty.onLandingModeChange(this.value)">
            <option value="studio">✨ SAGE Studio (Guided Front Door)</option>
            <option value="chatty">💬 Chatty (Pro Workbench)</option>
            <option value="sage">⚡ SAGE Dashboard</option>
            <option value="legacy">🧭 Legacy Dashboard</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Explanation Style (Audience Level)</label>
          <select class="ctx-select" id="setAudienceLevel" onchange="Chatty.onSettingLiveChange(true)">
            <option value="creator">🎨 Creator (Plain Language, Guided)</option>
            <option value="admin">🛠️ Admin (Technical Details &amp; Internals)</option>
          </select>
          <div style="font-family:var(--mono);font-size:0.61rem;color:var(--text-dim);margin-top:4px;">Adjusts how technical AI explanations are (or ask the AI to switch).</div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px;">
          <button class="btn-secondary" style="font-size:0.7rem;border-color:var(--teal);color:var(--teal);" onclick="Chatty.openKickstartersAdminModal()">
            <i class="bi bi-rocket-takeoff"></i> Kickstarters
          </button>
          <a href="/studio.php" class="btn-secondary" style="font-size:0.7rem;border-color:var(--green);color:var(--green);text-decoration:none;">
            ✨ Studio UI
          </a>
        </div>

        <div class="sep"></div>
        <div class="ctx-group" style="display:flex; align-items:center; gap:8px;">
          <input type="checkbox" id="setMuteNotifs" style="accent-color:var(--violet);">
          <label class="ctx-label" style="margin:0; cursor:pointer;" for="setMuteNotifs">Mute Dashboard Notifications</label>
        </div>
        <div class="ctx-group" style="margin-bottom:16px;">
          <button class="btn-secondary" style="width:100%;font-size:0.72rem;" onclick="Chatty.manualMarkAllAsRead()">
            <i class="bi bi-check2-all"></i> Mark All as Read
          </button>
        </div>
        <div class="sep"></div>
        <button class="btn-primary" style="width:100%;font-size:0.72rem;" onclick="Chatty.saveSettings()">
          <i class="bi bi-floppy"></i> Save Settings
        </button>
      </div>

    </div>
  </div>
</div>

<!-- RIGHT FLYOUT — Live Agent Plan + Chat Navigation -->
<div class="wi-flyout wi-flyout-right" id="flyoutRight">
  <div class="flyout-head">
    <span class="flyout-head-title">Plan &amp; Navigation</span>
    <button class="flyout-close" onclick="Chatty.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
  </div>
  <div style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
    <div class="agent-plan-panel" id="agentPlanPanel" style="display:none;">
      <div class="agent-plan-head">
        <span id="agentPlanTitle">Agent Plan</span>
        <span id="agentPlanProgress">0/0</span>
      </div>
      <div class="agent-plan-steps" id="agentPlanSteps"></div>
    </div>
    <div class="chat-nav-list" id="chatNavList">
      <div class="nav-empty empty-state">
        <div class="empty-icon">💬</div>
        No AI messages yet.
      </div>
    </div>
  </div>
</div>

<!-- MAIN -->
<main class="wi-main">
  <div class="studio-return-bar" id="studioReturnBar">
    <div class="studio-return-info">
      <span>✨</span>
      <span><strong>Pro Workbench</strong> — looking for the simple view?</span>
    </div>
    <div class="studio-return-actions">
      <a href="/studio.php" target="_top" class="studio-ret-btn"><i class="bi bi-arrow-left"></i> Back to Studio</a>
      <button type="button" class="studio-stay-btn" id="btnStayInPro" onclick="Chatty.stayInProMode()">Make Pro Home ✕</button>
    </div>
  </div>
  <div class="wi-conversation" id="conversation">
    <div class="wi-welcome" id="welcomeState">
      <div class="wi-welcome-sigil">💬</div>
      <div class="wi-welcome-title">Chatty</div>
      <div class="wi-welcome-body">
        General-purpose autonomous chat engine. Type a message, attach files, or pick a Recipe below. Toggle Agent Mode for multi-step planning and sandboxed tool calling.
      </div>
    </div>
  </div>

  <div class="wi-input-bar">
    <div class="input-bar-top">
      <button class="mode-pill" id="btnAgentToggle" onclick="Chatty.quickToggleAgentMode()" title="Toggle Multi-Step Agent &amp; Tool Calling">
        <i class="bi bi-lightning-charge"></i> <span id="agentToggleLabel">Agent: OFF</span>
      </button>
      <button class="mode-pill" id="btnProfilePill" onclick="Chatty.cycleToolProfile()" title="Cycle Tool Profile Sandbox (full / production / kg / readonly)">
        <i class="bi bi-shield-check"></i> <span id="profilePillLabel">full</span>
      </button>
      <button class="mode-pill" onclick="Chatty.openRecipesModal()" title="Browse &amp; Manage Recipes">
        <i class="bi bi-journal-bookmark"></i> <span id="recipesCountLabel">Recipes</span>
      </button>
      <button class="mode-pill" id="btnKickstartPill" onclick="Chatty.openKickstartModal()" title="Guided Quick-Start Launcher" style="border-color:var(--teal);color:var(--teal);">
        <i class="bi bi-rocket-takeoff"></i> <span>Kickstart</span>
      </button>
      <button class="mode-pill" onclick="Chatty.openToolsModal()" title="Manage Tool Calling">
        <i class="bi bi-wrench-adjustable"></i> <span id="toolsCountLabel">Tools</span>
      </button>
      <button class="mode-pill model-pill" onclick="Chatty.openSettingsFlyout()" title="Change Model">
        <i class="bi bi-cpu"></i> <span id="activeModelPill">openai</span>
      </button>
      <button class="mode-pill plan-pill" id="btnPlanBadge" onclick="Chatty.toggleFlyout('right')" style="display:none;" title="View Agent Plan">
        <i class="bi bi-list-check"></i> <span id="planBadgeLabel">Plan</span>
      </button>
    </div>

    <div class="attached-files-container" id="attachedFilesContainer" style="display:none;"></div>
    
    <div class="input-bar-bottom">
      <button class="btn-icon" onclick="document.getElementById('fileInput').click()" title="Attach Text Files">
        <i class="bi bi-paperclip"></i>
      </button>
      <input type="file" id="fileInput" multiple accept=".txt,.json,.md,.sql,.csv,.log,.xml,text/*" style="display:none;">

      <textarea class="wi-textarea" id="msgInput" placeholder="Type a message..." rows="1"></textarea>

      <button class="btn-send" id="btnSendMain" onclick="Chatty.handleSendOrStop()" title="Send">
        <i class="bi bi-send-fill" id="sendIcon"></i>
      </button>
    </div>
  </div>
</main>

<!-- SAGE TOOLS OVERLAY (IFRAME) -->
<div id="sageToolsOverlay" style="position:fixed; top:52px; left:0; right:0; bottom:0; z-index:450; display:none; flex-direction:column; background:var(--bg);">
  <iframe id="sageToolsIframe" src="" style="width:100%; height:100%; border:none; display:block; background:var(--bg);" allow="clipboard-read; clipboard-write" allowfullscreen></iframe>
</div>

</div><!-- /wi-layout -->

<!-- RENAME CHAT MODAL -->
<div class="wi-modal-overlay" id="renameChatModal">
  <div class="wi-modal" style="max-width:400px;">
    <div class="wi-modal-header">
      <div class="wi-modal-title">Rename Session</div>
      <button class="wi-modal-close" onclick="Chatty.closeModal('renameChatModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wi-modal-body">
      <input type="hidden" id="renameChatId" value="">
      <div class="ctx-group">
        <label class="ctx-label">Session Name</label>
        <input class="ctx-input" type="text" id="renameChatTitle" placeholder="e.g. Chat #1">
      </div>
    </div>
    <div class="wi-modal-footer">
      <button class="btn-secondary" onclick="Chatty.closeModal('renameChatModal')">Cancel</button>
      <button class="btn-primary" onclick="Chatty.saveRenameChat()">Save</button>
    </div>
  </div>
</div>

<!-- RECIPES CRUD & LAUNCHER MODAL -->
<div class="wi-modal-overlay" id="recipesCrudModal">
  <div class="wi-modal" style="max-width:740px; height:90vh;">
    <div class="wi-modal-header">
      <div class="modal-title wi-modal-title" id="recipesModalTitle">
        <i class="bi bi-journal-bookmark"></i> Agent Recipes &amp; Playbooks
      </div>
      <button class="wi-modal-close" onclick="Chatty.closeModal('recipesCrudModal')"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- VIEW 1: RECIPES LIST -->
    <div class="wi-modal-body" id="recipesListView">
      <div class="tools-toolbar">
        <input type="text" class="ctx-input" id="recipeSearchInput" placeholder="Filter by slug, title, category..." style="flex:1; min-width:140px;" oninput="Chatty.renderRecipesList()">
        <button class="btn-primary" onclick="Chatty.openRecipeEditor(0)">
          <i class="bi bi-plus-lg"></i> New Recipe
        </button>
        <button class="btn-secondary" onclick="Chatty.syncDefaultRecipes()" title="Sync built-in recipes">
          <i class="bi bi-arrow-repeat"></i> Sync Defaults
        </button>
      </div>
      <div class="tools-list" id="recipesListContainer">
        <div class="empty-state">Loading recipes...</div>
      </div>
    </div>

    <!-- VIEW 2: RECIPE EDITOR -->
    <div class="wi-modal-body" id="recipeEditorView" style="display:none;">
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px;">
        <button class="btn-secondary" onclick="Chatty.showRecipesListView()">
          <i class="bi bi-arrow-left"></i> Back to Recipes
        </button>
        <span style="font-family:var(--mono); font-size:0.7rem; color:var(--text-dim);" id="recipeEditModeLabel">New Recipe</span>
      </div>

      <input type="hidden" id="recipeEditId" value="0">

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Slug (a-z, 0-9, _)</label>
          <input type="text" class="ctx-input" id="recipeEditSlug" placeholder="e.g. comic_book_production">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Category</label>
          <input type="text" class="ctx-input" id="recipeEditCategory" placeholder="production, kg, queue, general">
        </div>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Title</label>
        <input type="text" class="ctx-input" id="recipeEditTitle" placeholder="Recipe title">
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Recommended Tool Profile</label>
          <select class="ctx-select" id="recipeEditProfile">
            <option value="auto">auto</option>
            <option value="production">production (blocks run_shell)</option>
            <option value="kg">kg (blocks run_shell &amp; write_file)</option>
            <option value="readonly">readonly</option>
            <option value="full">full</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Linked MD Doc ID (optional)</label>
          <input type="number" class="ctx-input" id="recipeEditDocId" placeholder="e.g. 1559">
        </div>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Trigger Description (1-line summary in prompt index)</label>
        <textarea class="ctx-textarea" id="recipeEditDesc" placeholder="When should the AI load and follow this recipe?"></textarea>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Required Tools (comma-separated, auto-loaded by load_recipe)</label>
        <input type="text" class="ctx-input" id="recipeEditReqTools" placeholder="queue_enqueue, queue_run_worker, magazine_compile...">
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Forbidden Tools (comma-separated, blocked once recipe loads)</label>
        <input type="text" class="ctx-input" id="recipeEditForbTools" placeholder="run_shell">
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Playbook Markdown (body_md)</label>
        <textarea class="ctx-textarea tall" id="recipeEditBody" style="min-height:190px;" placeholder="# Step-by-step authoritative instructions..."></textarea>
      </div>

      <div class="ctx-group" style="display:flex; align-items:center; gap:8px;">
        <input type="checkbox" id="recipeEditEnabled" checked style="accent-color:var(--green); width:16px; height:16px;">
        <label class="ctx-label" style="margin:0; cursor:pointer;" for="recipeEditEnabled">Enabled</label>
      </div>

      <div style="display:flex; gap:8px; justify-content:flex-end; padding-top:8px; border-top:1px solid var(--border);">
        <button class="btn-danger" id="btnDeleteRecipe" style="display:none; margin-right:auto;" onclick="Chatty.deleteCurrentRecipe()">
          <i class="bi bi-trash"></i> Delete
        </button>
        <button class="btn-secondary" onclick="Chatty.showRecipesListView()">Cancel</button>
        <button class="btn-primary" onclick="Chatty.saveRecipeForm()">
          <i class="bi bi-check-lg"></i> Save Recipe
        </button>
      </div>
    </div>

    <div class="wi-modal-footer" id="recipesModalFooter">
      <button class="btn-secondary" onclick="Chatty.closeModal('recipesCrudModal')">Close</button>
    </div>
  </div>
</div>

<!-- TOOL REGISTRY CRUD MODAL (Mobile-First Responsive) -->
<div class="wi-modal-overlay" id="toolsCrudModal">
  <div class="wi-modal" style="max-width:740px; height:90vh;">
    <div class="wi-modal-header">
      <div class="wi-modal-title" id="toolsModalTitle">
        <i class="bi bi-wrench-adjustable"></i> Agent Tools Registry
      </div>
      <button class="wi-modal-close" onclick="Chatty.closeModal('toolsCrudModal')"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- VIEW 1: TOOLS LIST -->
    <div class="wi-modal-body" id="toolsListView">
      <div class="tools-toolbar">
        <input type="text" class="ctx-input" id="toolSearchInput" placeholder="Filter by name, category, type..." style="flex:1; min-width:140px;" oninput="Chatty.renderToolsList()">
        <button class="btn-primary" onclick="Chatty.openToolEditor(0)">
          <i class="bi bi-plus-lg"></i> New Tool
        </button>
        <button class="btn-secondary" onclick="Chatty.seedDefaultTools()" title="Restore missing built-in tools">
          <i class="bi bi-arrow-repeat"></i> Seed Defaults
        </button>
      </div>
      <div class="tools-list" id="toolsListContainer">
        <div class="empty-state">Loading tools...</div>
      </div>
    </div>

    <!-- VIEW 2: TOOL EDITOR -->
    <div class="wi-modal-body" id="toolEditorView" style="display:none;">
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px;">
        <button class="btn-secondary" onclick="Chatty.showToolsListView()">
          <i class="bi bi-arrow-left"></i> Back to List
        </button>
        <span style="font-family:var(--mono); font-size:0.7rem; color:var(--text-dim);" id="toolEditModeLabel">New Tool</span>
      </div>

      <input type="hidden" id="toolEditId" value="0">

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Tool Name (a-z, 0-9, _, -)</label>
          <input type="text" class="ctx-input" id="toolEditName" placeholder="e.g. search_lore">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Type</label>
          <select class="ctx-select" id="toolEditType" onchange="Chatty.onToolTypeChange()">
            <option value="php_service">php_service (PHP Service Class)</option>
            <option value="shell_template">shell_template (CLI Command)</option>
            <option value="sql_query">sql_query (MariaDB Query)</option>
            <option value="http_webhook">http_webhook (HTTP / PyAPI)</option>
            <option value="generator_config">generator_config (AI Sub-Tool)</option>
            <option value="builtin">builtin (System Handler)</option>
          </select>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Category</label>
          <input type="text" class="ctx-input" id="toolEditCategory" placeholder="general, core, continuity...">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Autoload Strategy</label>
          <select class="ctx-select" id="toolEditAutoload">
            <option value="always">Always Loaded</option>
            <option value="on_demand">On-Demand (via load_tools)</option>
          </select>
        </div>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Description (shown to AI)</label>
        <textarea class="ctx-textarea" id="toolEditDesc" placeholder="Explain clearly what this tool does and when the AI should call it..."></textarea>
      </div>

      <div class="ctx-group" style="display:flex; align-items:center; gap:8px;">
        <input type="checkbox" id="toolEditEnabled" checked style="accent-color:var(--green); width:16px; height:16px;">
        <label class="ctx-label" style="margin:0; cursor:pointer;" for="toolEditEnabled">Enabled (available to AI)</label>
      </div>

      <!-- Dynamic Type Config Sections -->
      <div id="toolCfgPanel_php_service" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">Service Class (App\Service\* or App\Wtf\*)</label>
          <input type="text" class="ctx-input" id="cfgPhpClass" placeholder="App\Service\ContinuityEngine" oninput="Chatty.syncTypeConfigToJson()">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Method Name</label>
            <input type="text" class="ctx-input" id="cfgPhpMethod" placeholder="ingestPayload" oninput="Chatty.syncTypeConfigToJson()">
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Pass Mode</label>
            <select class="ctx-select" id="cfgPhpPassMode" onchange="Chatty.syncTypeConfigToJson()">
              <option value="named_params">named_params</option>
              <option value="args_as_first_param">args_as_first_param</option>
            </select>
          </div>
        </div>
      </div>

      <div id="toolCfgPanel_shell_template" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">Command Template (use {{param}} placeholders)</label>
          <input type="text" class="ctx-input" id="cfgShellCmd" placeholder="php bash/wrish_run.php --session_id={{session_id}}" oninput="Chatty.syncTypeConfigToJson()">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Timeout (sec)</label>
            <input type="number" class="ctx-input" id="cfgShellTimeout" value="60" oninput="Chatty.syncTypeConfigToJson()">
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Working Dir (optional)</label>
            <input type="text" class="ctx-input" id="cfgShellCwd" placeholder="project root" oninput="Chatty.syncTypeConfigToJson()">
          </div>
        </div>
      </div>

      <div id="toolCfgPanel_sql_query" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">SQL Query (use :param bindings)</label>
          <textarea class="ctx-textarea" id="cfgSqlQuery" placeholder="SELECT id, tag_name, description FROM continuity_entities WHERE tag_name LIKE :query LIMIT 20" oninput="Chatty.syncTypeConfigToJson()"></textarea>
        </div>
        <div style="display:flex; align-items:center; gap:8px;">
          <input type="checkbox" id="cfgSqlAllowWrite" style="accent-color:var(--amber);" onchange="Chatty.syncTypeConfigToJson()">
          <label class="ctx-label" style="margin:0; cursor:pointer;" for="cfgSqlAllowWrite">Allow Write Statements (INSERT/UPDATE)</label>
        </div>
      </div>

      <div id="toolCfgPanel_http_webhook" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div style="display:grid; grid-template-columns:110px 1fr; gap:8px;">
          <div class="ctx-group">
            <label class="ctx-label">Method</label>
            <select class="ctx-select" id="cfgHttpMethod" onchange="Chatty.syncTypeConfigToJson()">
              <option value="POST">POST</option>
              <option value="GET">GET</option>
              <option value="PUT">PUT</option>
            </select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">URL (use {{param}})</label>
            <input type="text" class="ctx-input" id="cfgHttpUrl" placeholder="http://127.0.0.1:8009/..." oninput="Chatty.syncTypeConfigToJson()">
          </div>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Headers JSON</label>
          <input type="text" class="ctx-input" id="cfgHttpHeaders" value='{"Content-Type":"application/json"}' oninput="Chatty.syncTypeConfigToJson()">
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Body Template (optional, use {{json:param}})</label>
          <textarea class="ctx-textarea" id="cfgHttpBody" placeholder='{"query": {{json:query}}}' oninput="Chatty.syncTypeConfigToJson()"></textarea>
        </div>
      </div>

      <div id="toolCfgPanel_generator_config" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">Generator Config</label>
          <select class="ctx-select" id="cfgGenConfigId" onchange="Chatty.syncTypeConfigToJson()">
            <option value="">-- Loading Configs --</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Prompt Template (optional, use {{param}})</label>
          <textarea class="ctx-textarea" id="cfgGenPrompt" placeholder="{{input}}" oninput="Chatty.syncTypeConfigToJson()"></textarea>
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Model Override (optional)</label>
          <input type="text" class="ctx-input" id="cfgGenModel" placeholder="Leave blank to use config default" oninput="Chatty.syncTypeConfigToJson()">
        </div>
      </div>

      <div id="toolCfgPanel_builtin" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Built-in Handler Key</label>
          <select class="ctx-select" id="cfgBuiltinKey" onchange="Chatty.syncTypeConfigToJson()">
            <option value="search_tools">search_tools</option>
            <option value="load_tools">load_tools</option>
            <option value="manage_plan">manage_plan</option>
            <option value="ask_human">ask_human</option>
            <option value="list_files">list_files</option>
            <option value="read_file">read_file</option>
            <option value="write_file">write_file</option>
            <option value="run_shell">run_shell</option>
            <option value="query_db_readonly">query_db_readonly</option>
            <option value="http_fetch">http_fetch</option>
          </select>
        </div>
      </div>

      <!-- Parameters JSON Schema -->
      <div class="ctx-group">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
          <label class="ctx-label" style="margin:0;">Parameters JSON Schema</label>
          <button type="button" class="flyout-tool-btn" onclick="Chatty.insertToolParamPreset()">
            <i class="bi bi-magic"></i> Insert Preset
          </button>
        </div>
        <textarea class="ctx-textarea tall" id="toolEditParamsJson" spellcheck="false" oninput="Chatty.validateToolJsonFields()"></textarea>
        <div class="json-valid-pill ok" id="toolParamsStatus">✓ Valid JSON Schema</div>
      </div>

      <!-- Raw Handler Config JSON -->
      <details style="margin-bottom:10px;">
        <summary style="cursor:pointer; font-family:var(--mono); font-size:0.7rem; color:var(--text-dim); margin-bottom:6px;">
          Raw Handler Config JSON
        </summary>
        <textarea class="ctx-textarea" id="toolEditConfigJson" spellcheck="false" oninput="Chatty.validateToolJsonFields()"></textarea>
        <div class="json-valid-pill ok" id="toolConfigStatus">✓ Valid Config JSON</div>
      </details>

      <div style="display:flex; gap:8px; justify-content:flex-end; padding-top:8px; border-top:1px solid var(--border);">
        <button class="btn-danger" id="btnDeleteTool" style="display:none; margin-right:auto;" onclick="Chatty.deleteCurrentTool()">
          <i class="bi bi-trash"></i> Delete
        </button>
        <button class="btn-secondary" onclick="Chatty.showToolsListView()">Cancel</button>
        <button class="btn-primary" onclick="Chatty.saveToolForm()">
          <i class="bi bi-check-lg"></i> Save Tool
        </button>
      </div>
    </div>

    <div class="wi-modal-footer" id="toolsModalFooter">
      <button class="btn-secondary" onclick="Chatty.closeModal('toolsCrudModal')">Close</button>
    </div>
  </div>
</div>

<!-- MINI GRAPH IFRAME MODAL -->
<div class="wi-modal-overlay" id="miniGraphModal">
  <div class="wi-modal" style="max-width:920px; width:96vw; height:86vh; height:86dvh;">
    <div class="wi-modal-header">
      <div class="wi-modal-title" id="miniGraphModalTitle">
        <i class="bi bi-diagram-3-fill"></i> Mini Graph
      </div>
      <div style="display:flex; align-items:center; gap:6px;">
        <a id="miniGraphNewTabLink" href="#" target="_blank" rel="noopener" class="btn-icon-sm" title="Open in new tab" style="text-decoration:none;">
          <i class="bi bi-box-arrow-up-right"></i>
        </a>
        <button class="wi-modal-close" onclick="Chatty.closeMiniGraphModal()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="wi-modal-body" style="padding:0; overflow:hidden; display:flex;">
      <iframe id="miniGraphIframe" src="about:blank" style="width:100%; height:100%; border:none; background:var(--bg); flex:1;"></iframe>
    </div>
  </div>
</div>

<!-- MODAL: WTF WORKFLOW MONITOR -->
<div class="wi-modal-overlay" id="wtfMonitorModal" style="z-index:10002;">
  <div class="wi-modal wide tall" style="max-width:820px;">
    <div class="wi-modal-header" style="flex-wrap:wrap; gap:8px;">
      <div class="wi-modal-title" style="color:var(--teal); display:flex; align-items:center; gap:8px;">
        <span>⚙</span> <span>WTF Workflow Monitor</span>
      </div>
      <div style="display:flex; align-items:center; gap:8px; flex:1; justify-content:flex-end;">
        <select class="ctx-select" id="wtfMonRunSelect" style="max-width:320px; font-size:0.75rem;" onchange="Chatty.changeWtfMonRun()"></select>
        <button class="btn-icon-sm" onclick="Chatty.refreshWtfMonitor()" title="Refresh"><i class="bi bi-arrow-clockwise"></i></button>
        <button class="wi-modal-close" onclick="Chatty.closeModal('wtfMonitorModal')"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="wi-modal-body" id="wtfMonBody" style="padding:16px;">
      <div style="text-align:center; padding:40px; color:var(--text-dim); font-family:var(--mono);">Loading workflow progress...</div>
    </div>
    <div class="wi-modal-footer" id="wtfMonFooter" style="display:flex; justify-content:space-between; align-items:center;">
      <div style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);" id="wtfMonFooterMeta">—</div>
      <div style="display:flex; gap:8px;" id="wtfMonFooterActions"></div>
    </div>
  </div>
</div>

<!-- KICKSTART LAUNCHER MODAL (Guided User Form) -->
<div class="wi-modal-overlay" id="kickstartModal" style="z-index:10003;">
  <div class="wi-modal" style="max-width:620px; max-height:92vh;">
    <div class="wi-modal-header">
      <div class="wi-modal-title" style="color:var(--teal); display:flex; align-items:center; gap:8px;">
        <i class="bi bi-rocket-takeoff"></i> <span>Kickstart</span>
      </div>
      <div style="display:flex; align-items:center; gap:6px;">
        <button class="btn-icon-sm" onclick="Chatty.closeModal('kickstartModal'); Chatty.openKickstartersAdminModal();" title="Kickstarter Admin">
          <i class="bi bi-sliders"></i>
        </button>
        <button class="wi-modal-close" onclick="Chatty.closeModal('kickstartModal')"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="wi-modal-body">
      <div class="ctx-group">
        <label class="ctx-label">Kickstarter Preset</label>
        <select class="ctx-select" id="ksSelect" onchange="Chatty.onSelectKickstarter()"></select>
        <div id="ksDescLine" style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim); margin-top:5px;"></div>
      </div>

      <div id="ksAgentWarnBox" style="display:none; padding:10px 12px; margin-bottom:14px; border-radius:var(--radius); border:1px solid var(--amber); background:var(--amber-dim); color:var(--amber); font-family:var(--mono); font-size:0.73rem; line-height:1.45;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
          <span><i class="bi bi-exclamation-triangle-fill"></i> <strong>Agent Mode is OFF.</strong> Turn on Agent Mode before launching so the AI can start workflows automatically.</span>
          <button type="button" class="btn-primary" style="background:var(--amber); color:#000; padding:5px 12px; font-size:0.68rem;" onclick="Chatty.enableAgentModeFromKickstart()">
            <i class="bi bi-lightning-charge-fill"></i> Turn Agent Mode ON
          </button>
        </div>
      </div>

      <div id="ksFieldsContainer"></div>
    </div>
    <div class="wi-modal-footer" style="justify-content:space-between;">
      <button class="btn-secondary" onclick="Chatty.closeModal('kickstartModal')">Cancel</button>
      <div style="display:flex; gap:8px;">
        <button class="btn-secondary" id="btnKickstartFillOnly" onclick="Chatty.launchKickstart(false)" title="Place compiled prompt into chat input without sending">Fill Input</button>
        <button class="btn-primary" id="btnKickstartLaunch" style="background:var(--teal); color:#000;" onclick="Chatty.launchKickstart(true)">
          <i class="bi bi-rocket-takeoff-fill"></i> Launch
        </button>
      </div>
    </div>
  </div>
</div>

<!-- KICKSTARTER ADMIN CRUD MODAL -->
<div class="wi-modal-overlay" id="kickstartersCrudModal" style="z-index:10004;">
  <div class="wi-modal" style="max-width:760px; height:90vh;">
    <div class="wi-modal-header">
      <div class="wi-modal-title" id="ksAdminModalTitle" style="color:var(--teal);">
        <i class="bi bi-rocket-takeoff"></i> Kickstarter Admin
      </div>
      <button class="wi-modal-close" onclick="Chatty.closeModal('kickstartersCrudModal')"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="wi-modal-body" id="ksAdminListView">
      <div class="tools-toolbar">
        <input type="text" class="ctx-input" id="ksAdminSearch" placeholder="Filter kickstarters..." style="flex:1; min-width:140px;" oninput="Chatty.renderKickstartersAdminList()">
        <button class="btn-primary" style="background:var(--teal); color:#000;" onclick="Chatty.openKickstarterEditor(0)">
          <i class="bi bi-plus-lg"></i> New Kickstarter
        </button>
        <button class="btn-secondary" onclick="Chatty.seedDefaultKickstarters()" title="Restore default Comic Book WTF Kickstarter">
          <i class="bi bi-arrow-repeat"></i> Seed Default
        </button>
      </div>
      <div class="tools-list" id="ksAdminListContainer">
        <div class="empty-state">Loading kickstarters...</div>
      </div>
    </div>

    <div class="wi-modal-body" id="ksAdminEditorView" style="display:none;">
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px;">
        <button class="btn-secondary" onclick="Chatty.showKsListView()">
          <i class="bi bi-arrow-left"></i> Back to Kickstarters
        </button>
        <span style="font-family:var(--mono); font-size:0.7rem; color:var(--text-dim);" id="ksEditModeLabel">New Kickstarter</span>
      </div>

      <input type="hidden" id="ksEditId" value="0">

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Title</label>
          <input type="text" class="ctx-input" id="ksEditTitle" placeholder="e.g. Comic Book WTF Production">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Slug (a-z, 0-9, _)</label>
          <input type="text" class="ctx-input" id="ksEditSlug" placeholder="comic_book_wtf">
        </div>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Description (shown to users)</label>
        <input type="text" class="ctx-input" id="ksEditDesc" placeholder="Short friendly explanation...">
      </div>

      <div style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:12px;">
        <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.72rem;">
          <input type="checkbox" id="ksEditEnabled" checked style="accent-color:var(--green); width:16px; height:16px;"> Enabled
        </label>
        <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.72rem;">
          <input type="checkbox" id="ksEditReqAgent" checked style="accent-color:var(--amber); width:16px; height:16px;"> Requires Agent Mode
        </label>
        <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.72rem;">
          <input type="checkbox" id="ksEditIsDefault" style="accent-color:var(--teal); width:16px; height:16px;"> Default Kickstarter
        </label>
      </div>

      <div class="sep"></div>
      <div class="ctx-group">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
          <label class="ctx-label" style="margin:0;">Form Fields</label>
          <button type="button" class="flyout-tool-btn" onclick="Chatty.addKsEditorField()">+ Add Field</button>
        </div>
        <div id="ksEditFieldsList" style="display:flex; flex-direction:column; gap:8px;"></div>
      </div>

      <div class="sep"></div>
      <div class="ctx-group">
        <label class="ctx-label">Prompt Template (tap a chip to insert variable)</label>
        <div id="ksVarChips" style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px;"></div>
        <textarea class="ctx-textarea tall" id="ksEditPromptTpl" style="min-height:170px;" placeholder="Use {{field_key}} (or {{workflow_id}} / {{workflow_title}} for wtf_workflow_select) and optional {{#if key}}...{{/if}} blocks."></textarea>
      </div>

      <details id="ksI18nDetails" style="margin-bottom:14px; border:1px solid var(--border); border-radius:var(--radius); background:var(--bg); padding:10px 12px;">
        <summary style="cursor:pointer; font-family:var(--mono); font-size:0.72rem; color:var(--teal); font-weight:700;">
          🌐 Studio Translations (i18n_json)
        </summary>
        <div style="margin-top:10px;">
          <div style="font-family:var(--mono); font-size:0.63rem; color:var(--text-dim); margin-bottom:8px;">
            Optional per-language labels &amp; placeholders shown in SAGE Studio (falls back to English above).
          </div>
          <div id="ksI18nLangTabs" style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:10px;"></div>
          <div id="ksI18nLangBody"></div>
        </div>
      </details>

      <div style="display:flex; gap:8px; justify-content:flex-end; padding-top:8px; border-top:1px solid var(--border);">
        <button class="btn-danger" id="btnDeleteKs" style="display:none; margin-right:auto;" onclick="Chatty.deleteCurrentKickstarter()">
          <i class="bi bi-trash"></i> Delete
        </button>
        <button class="btn-secondary" onclick="Chatty.showKsListView()">Cancel</button>
        <button class="btn-primary" style="background:var(--teal); color:#000;" onclick="Chatty.saveKickstarterForm()">
          <i class="bi bi-check-lg"></i> Save Kickstarter
        </button>
      </div>
    </div>

    <div class="wi-modal-footer" id="ksAdminModalFooter">
      <button class="btn-secondary" onclick="Chatty.closeModal('kickstartersCrudModal')">Close</button>
    </div>
  </div>
</div>

<!-- SYSTEM UPDATER MODAL -->
<div class="wi-modal-overlay" id="updaterModal" style="z-index:10007;">
  <div class="wi-modal" style="max-width:680px; width:94vw; max-height:90vh; display:flex; flex-direction:column;">
    <div class="wi-modal-header" style="justify-content:space-between; align-items:center;">
      <div class="wi-modal-title" style="color:var(--teal); display:flex; align-items:center; gap:8px;">
        <i class="bi bi-cloud-arrow-down-fill"></i> <span>SAGE System Updater</span>
      </div>
      <button class="wi-modal-close" onclick="Chatty.closeModal('updaterModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wi-modal-body" style="padding:16px;">
      <div style="background:var(--card); border:1px solid var(--border); border-radius:var(--radius); padding:12px; margin-bottom:14px; font-family:var(--mono); font-size:0.75rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
          <span>Current Commit: <strong id="updaterLocalHash" style="color:var(--teal);">...</strong> (<span id="updaterLocalDate">...</span>)</span>
          <button class="btn-icon-sm" onclick="Chatty.checkUpdates(true)" title="Check GitHub for Updates" style="width:28px;height:28px;"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
        <div id="updaterNotice" style="color:var(--text-dim);">Checking GitHub for new commits...</div>
      </div>

      <!-- Changelog list -->
      <div id="updaterChangelogPanel" style="display:none; margin-bottom:14px;">
        <div style="font-family:var(--mono); font-size:0.68rem; color:var(--amber); text-transform:uppercase; margin-bottom:6px; font-weight:700;">
          Incoming Commits from GitHub
        </div>
        <div id="updaterChangelogList" style="max-height:140px; overflow-y:auto; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); padding:8px; font-family:var(--mono); font-size:0.68rem;"></div>
      </div>

      <!-- Console output -->
      <div id="updaterTerminalPanel" style="display:none;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
          <span style="font-family:var(--mono); font-size:0.68rem; color:var(--teal);">Console Log</span>
          <span id="updaterStatusSpinner" style="font-family:var(--mono); font-size:0.68rem; color:var(--amber);">Running...</span>
        </div>
        <pre id="updaterLogBox" style="background:#050505; color:#00ff66; padding:10px; border-radius:var(--radius); font-family:var(--mono); font-size:0.72rem; height:200px; overflow-y:auto; white-space:pre-wrap; word-break:break-word; margin:0; border:1px solid var(--border-glow);"></pre>
      </div>
    </div>
    <div class="wi-modal-footer" style="justify-content:space-between; flex-wrap:wrap; gap:8px;">
      <div style="display:flex; gap:8px; align-items:center;">
        <button class="btn-secondary" onclick="Chatty.closeModal('updaterModal')">Close</button>
        <a href="/view_db_migration_admin.php" target="_blank" class="btn-secondary" style="text-decoration:none; border-color:var(--violet); color:var(--violet);">
          <i class="bi bi-database-gear"></i> Schema Studio
        </a>
      </div>
      <button class="btn-primary" id="btnStartUpdate" style="background:var(--teal); color:#000;" onclick="Chatty.startUpdate()">
        <i class="bi bi-cloud-arrow-down-fill"></i> Apply Update Now
      </button>
    </div>
  </div>
</div>

<!-- MODAL: SAGE DASHBOARD PROFILES & SETTINGS -->
<div class="wi-modal-overlay" id="sageSettingsModal" style="z-index:10006;">
  <div class="wi-modal wide tall">
    <div class="wi-modal-header">
      <div class="wi-modal-title" style="color:var(--amber); display:flex; align-items:center; gap:8px;">
        <i class="bi bi-sliders"></i> <span>Dashboard Profiles &amp; Settings</span>
      </div>
      <button class="wi-modal-close" onclick="Chatty.closeModal('sageSettingsModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wi-modal-body" style="padding:0; overflow:hidden; display:flex;">
      <iframe id="sageSettingsIframe" src="about:blank" style="width:100%; height:100%; border:none; background:var(--bg); flex:1;"></iframe>
    </div>
  </div>
</div>

<!-- MODAL: SCHEDULER LOGS & GLOBAL LOCKS -->
<div class="wi-modal-overlay" id="chattySchedModal" style="z-index:10005;">
  <div class="wi-modal wide tall">
    <div class="wi-modal-header" style="flex-wrap:wrap; gap:8px;">
      <div class="wi-modal-title" style="color:var(--green); display:flex; align-items:center; gap:8px;">
        <i class="bi bi-terminal"></i> <span>Scheduler &amp; Logs</span>
      </div>
      <div style="display:flex; gap:6px; align-items:center; flex:1; justify-content:flex-end; flex-wrap:wrap;">
        <button type="button" class="sched-tab-btn active" id="schedTabLogs" onclick="Chatty.switchSchedTab('logs')">Logs</button>
        <button type="button" class="sched-tab-btn" id="schedTabLocks" onclick="Chatty.switchSchedTab('locks')">Locks</button>
        <button class="wi-modal-close" onclick="Chatty.closeSchedModal()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>

    <!-- LOGS VIEW -->
    <div id="schedLogsPane" style="display:flex; flex-direction:column; flex:1; overflow:hidden;">
      <div style="padding:8px 12px; border-bottom:1px solid var(--border); background:var(--bg); display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
        <select id="chattyLogSelect" class="ctx-select" style="flex:1; min-width:160px;" onchange="Chatty.changeSchedLogFile()"></select>
        <button class="btn-icon-sm" id="btnChattyLogRefresh" onclick="Chatty.toggleSchedLogRefresh()" title="Toggle Auto-Refresh"><i class="bi bi-pause-fill"></i></button>
        <button class="btn-icon-sm" onclick="Chatty.copySchedLog()" title="Copy Log"><i class="bi bi-clipboard"></i></button>
        <button class="btn-icon-sm" onclick="Chatty.scrollSchedLogBottom()" title="Scroll to Bottom"><i class="bi bi-arrow-down-short"></i></button>
      </div>
      <pre id="chattyLogBox" style="margin:0; padding:12px; flex:1; overflow-y:auto; background:#050505; color:#00ff66; font-family:var(--mono); font-size:12px; line-height:1.45; white-space:pre-wrap; word-break:break-word;">Loading...</pre>
    </div>

    <!-- LOCKS VIEW -->
    <div id="schedLocksPane" style="display:none; flex-direction:column; flex:1; overflow:hidden;">
      <div style="padding:8px 12px; border-bottom:1px solid var(--border); background:var(--bg); display:flex; justify-content:space-between; align-items:center;">
        <span style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">Active Task Locks</span>
        <div style="display:flex; gap:6px;">
          <button class="btn-secondary" style="padding:4px 10px; min-height:28px; font-size:0.68rem;" onclick="Chatty.cleanupSchedLocks()">Cleanup Expired</button>
          <button class="btn-icon-sm" style="width:28px; height:28px;" onclick="Chatty.loadSchedLocks()" title="Refresh Locks"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
      </div>
      <div style="flex:1; overflow:auto;">
        <table class="sched-table">
          <thead>
            <tr><th>Task</th><th>Lock Key</th><th>Age</th><th>TTL</th><th>PID</th><th>Action</th></tr>
          </thead>
          <tbody id="chattyLocksBody"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
window.Chatty = (function() {
  'use strict';

  function generateUUID() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
      const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  // ── Pollinations API Integration ─────────────────────────────────────────
  const PollinationsAPI = (() => {
      let _models = [];
      async function getModels() {
          if (_models.length > 0) return _models;
          try {
              const r = await fetch('https://gen.pollinations.ai/text/models');
              const d = await r.json();
              const items = Array.isArray(d) ? d : (Array.isArray(d.data) ? d.data : []);
              _models = items.map(x => {
                  const id = x.name || x.id;
                  const supportsTools = (x.tools === true) || (Array.isArray(x.capabilities) && x.capabilities.includes('tools'));
                  return { id, supportsTools };
              }).filter(x => !!x.id);
          } catch(e) {
              console.error('Model fetch failed', e);
              _models = [
                  { id: 'openai', supportsTools: true },
                  { id: 'claude', supportsTools: true },
                  { id: 'llama', supportsTools: false }
              ];
          }
          return _models;
      }
      return { getModels };
  })();

  function ensureModelOption(modelId) {
      const sel = document.getElementById('setModel');
      if (!sel || !modelId) return;
      const exists = Array.from(sel.options).some(o => o.value === modelId);
      if (!exists) {
          const opt = document.createElement('option');
          opt.value = modelId;
          opt.textContent = modelId;
          sel.appendChild(opt);
      }
      sel.value = modelId;
  }

  async function populateModelSelect() {
      const sel = document.getElementById('setModel');
      if (!sel) return;
      let models = await PollinationsAPI.getModels();
      sel.innerHTML = '';
      models.forEach(m => {
          const opt = document.createElement('option');
          opt.value = m.id;
          opt.textContent = m.supportsTools ? `${m.id} [🔧]` : m.id;
          sel.appendChild(opt);
      });
      if (_settings.model) ensureModelOption(_settings.model);
  }

  // ── State ─────────────────────────────────────────────────────────────
  const INITIAL_VISIBLE_MSGS = 30;
  const LOAD_MORE_BATCH      = 25;
  const TOOL_PROFILES        = ['full', 'production', 'kg', 'readonly'];

  let _conversation      = [];
  let _visibleStartIndex = 0;
  let _earlierObserver   = null;
  let _scrollReadyForObs = false;
  let _chatSessions      = [];
  let _chatSessionId     = generateUUID();
  let _chatSessionTitle  = 'New Chat';
  let _plan              = null;
  let _tools             = [];
  let _recipes           = [];
  let _genConfigs        = [];
  let _settings = {
    model: 'openai',
    system_prompt: '',
    mute_notifications: false,
    agent_mode: false,
    tool_protocol: 'auto',
    tool_profile: 'full',
    tool_loading: 'manifest',
    audience_level: 'creator',
    landing_mode: 'studio',
    max_steps: 15,
    max_seconds: 300
  };
  let _isLoading = false;
  let attachedFiles = [];

  let _chatSessionsPg = { page: 1, limit: 12, total_pages: 1 };
  let _isPolling = false;
  let _pollTimer = null;
  let _pollStartTime = 0;
  let _muteNotifs = false;
  let _isChattyVisible = (window.self === window.top);
  const _fromStudio = (new URLSearchParams(window.location.search).get('from') === 'studio');
  let _studioBarDismissed = false;

  function getLandingMode() {
    return _settings.landing_mode || 'studio';
  }

  function syncStudioReturnBar() {
    const bar = document.getElementById('studioReturnBar');
    const stayBtn = document.getElementById('btnStayInPro');
    if (!bar) return;
    if (window.self !== window.top) {
      bar.classList.remove('visible');
      return;
    }
    const show = !_studioBarDismissed && (_fromStudio || getLandingMode() === 'studio');
    bar.classList.toggle('visible', show);
    if (stayBtn) {
      stayBtn.textContent = (getLandingMode() === 'studio') ? 'Make Pro Home ✕' : 'Dismiss ✕';
    }
  }

  async function onLandingModeChange(mode) {
    const next = mode || 'studio';
    _settings.landing_mode = next;
    try {
      document.cookie = 'sage_landing_mode=' + encodeURIComponent(next) + '; path=/; max-age=31536000; SameSite=Lax';
    } catch (e) {}
    const sel = document.getElementById('setLandingMode');
    if (sel) sel.value = next;
    if (next !== 'studio') _studioBarDismissed = true;
    syncStudioReturnBar();
    try {
      await api({ action: 'set_landing_mode', landing_mode: next });
      toast(`Home screen set to ${next}`, 'success', 2200);
    } catch (e) {
      toast('Failed to update home screen: ' + e.message, 'error');
    }
  }

  async function stayInProMode() {
    _studioBarDismissed = true;
    if (_fromStudio && window.history && window.history.replaceState) {
      try {
        const u = new URL(window.location.href);
        u.searchParams.delete('from');
        window.history.replaceState({}, '', u.pathname + u.search + u.hash);
      } catch (e) {}
    }
    if (getLandingMode() === 'studio') {
      await onLandingModeChange('chatty');
    } else {
      syncStudioReturnBar();
    }
  }

  // ── API helper ───────────────────────────────────────────────────────
  async function api(payload, method = 'POST') {
    const opts = { method, headers: { 'Content-Type': 'application/json' } };
    let url = '/chatty_api.php';
    if (method === 'GET') {
      url += '?' + new URLSearchParams(payload).toString();
    } else {
      opts.body = JSON.stringify(payload);
    }
    const res = await fetch(url, opts);
    const data = await res.json();
    if (data.error) throw new Error(data.error);
    return data;
  }

  // ── WTF WORKFLOW LIVE MONITOR (State-Preserving & Steady Pill) ─────────
  let _wtfMonInterval = null;
  let _wtfActiveCount = 0;
  let _wtfSelectedRunId = 0;
  let _wtfMonData = null;
  let _openMonKeys = new Set();
  let _lastMonSig = '';

  async function pollWtfPill() {
    try {
      const res = await fetch('/wtf_api.php?action=monitor_runs&summary_only=1');
      const d = await res.json();
      const pill = document.getElementById('wtfMonitorPill');
      const txt = document.getElementById('wtfMonitorPillText');
      const dot = document.getElementById('wtfMonitorPillDot');
      if (!pill || !txt || !dot) return;

      _wtfActiveCount = parseInt(d.active_count || 0, 10);
      pill.style.display = 'inline-flex';

      if (_wtfActiveCount > 0) {
        pill.className = 'phase-indicator wtf-mon-pill active';
        dot.style.background = 'var(--teal)';
        dot.style.animation = 'none';
        txt.textContent = _wtfActiveCount > 1 ? `⚙ WTF · ${_wtfActiveCount}` : '⚙ WTF';
      } else {
        pill.className = 'phase-indicator wtf-mon-pill idle';
        dot.style.background = (d.latest_run && d.latest_run.status === 'done') ? 'var(--green)' : 'var(--text-dim)';
        dot.style.animation = 'none';
        txt.textContent = '⚙ WTF';
      }
    } catch (e) {}
  }

  async function openWtfMonitorModal(runId = 0) {
    if (runId > 0) _wtfSelectedRunId = runId;
    _lastMonSig = '';
    document.getElementById('wtfMonitorModal').classList.add('open');
    await refreshWtfMonitor();
    if (!_wtfMonInterval) {
      _wtfMonInterval = setInterval(() => {
        if (!document.getElementById('wtfMonitorModal').classList.contains('open')) {
          clearInterval(_wtfMonInterval);
          _wtfMonInterval = null;
          return;
        }
        refreshWtfMonitor(true);
      }, 3000);
    }
  }

  async function refreshWtfMonitor(silent = false) {
    try {
      const url = '/wtf_api.php?action=monitor_runs' + (_wtfSelectedRunId > 0 ? `&run_id=${_wtfSelectedRunId}` : '');
      const res = await fetch(url);
      const d = await res.json();
      _wtfMonData = d;
      renderWtfMonitor();
    } catch (e) {
      if (!silent) toast('Error loading monitor: ' + e.message, 'error');
    }
  }

  function changeWtfMonRun() {
    const sel = document.getElementById('wtfMonRunSelect');
    _wtfSelectedRunId = parseInt(sel.value, 10) || 0;
    _openMonKeys.clear();
    _lastMonSig = '';
    refreshWtfMonitor();
  }

  function renderWtfMonitor() {
    if (!_wtfMonData) return;
    const body = document.getElementById('wtfMonBody');
    if (!body) return;

    // 1. Snapshot open state before re-render so expandables never collapse
    body.querySelectorAll('details[data-mon-key]').forEach(d => {
      if (d.open) _openMonKeys.add(d.dataset.monKey);
      else _openMonKeys.delete(d.dataset.monKey);
    });

    const runs = _wtfMonData.runs || [];
    const sel = document.getElementById('wtfMonRunSelect');
    if (sel) {
      sel.innerHTML = runs.map(r => {
        const isRun = (r.status === 'running');
        return `<option value="${r.id}" ${(_wtfSelectedRunId == r.id || (!_wtfSelectedRunId && runs[0].id == r.id)) ? 'selected' : ''}>${isRun ? '▶ ' : ''}#${r.id}: ${r.title} [${r.status}]</option>`;
      }).join('') || '<option value="">No runs</option>';
    }

    const cur = _wtfMonData.selected_run;
    const footerMeta = document.getElementById('wtfMonFooterMeta');
    const footerActions = document.getElementById('wtfMonFooterActions');
    if (!cur) {
      body.innerHTML = '<div style="text-align:center; padding:30px; color:var(--text-dim); font-family:var(--mono);">No workflow run selected.</div>';
      return;
    }

    _wtfSelectedRunId = cur.id;
    const steps = cur.steps || [];
    const doneCnt = steps.filter(s => s.status === 'done').length;
    const pct = steps.length > 0 ? Math.round((doneCnt / steps.length) * 100) : 0;

    // 2. Signature check: if nothing changed in this 3s tick, don't touch the DOM at all (zero flicker)
    const nextSig = [
      cur.id, cur.status, cur.current_step_id, doneCnt, steps.length,
      steps.map(s => s.status + ':' + (s.result_summary || '').length + ':' + (s.sub_tree ? JSON.stringify(s.sub_tree) : '')).join('|')
    ].join('#');

    if (nextSig === _lastMonSig) {
      return; // DOM already up to date, keep user's scroll & focus untouched!
    }
    _lastMonSig = nextSig;

    let html = `
      <div style="margin-bottom:12px; font-family:var(--mono);">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
          <span style="font-size:0.95rem; font-weight:700; color:var(--text-bright);">${escHtml(cur.title)}</span>
          <span class="status-chip ${cur.status}">${cur.status}</span>
        </div>
        <div class="wtf-progress-bar-bg"><div class="wtf-progress-bar-fill" style="width:${pct}%;"></div></div>
        <div style="display:flex; justify-content:space-between; font-size:0.68rem; color:var(--text-dim);">
          <span>${doneCnt}/${steps.length} steps complete (${pct}%)</span>
          <span>${cur.auto_advance ? 'Auto-Advance ON (heartbeat driven)' : 'Manual (human-gated)'}</span>
        </div>
      </div>
      <div style="display:flex; flex-direction:column; gap:8px;">
    `;

    steps.forEach(s => {
      const isActive = (s.status === 'active');
      const isRescuing = (s.status === 'rescuing');
      const isFailed = (s.status === 'failed');
      const isDone = (s.status === 'done');

      html += `
        <div style="padding:10px 12px; border-radius:var(--radius); border:1px solid ${isActive ? 'var(--teal)' : (isRescuing ? 'var(--amber)' : (isFailed ? 'var(--red)' : 'var(--border)'))}; background:var(--card); font-family:var(--mono); font-size:0.75rem;">
          <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
            <div style="display:flex; align-items:center; gap:8px; min-width:0;">
              <span style="color:var(--teal); font-weight:700;">#${s.order}</span>
              <span style="font-weight:700; color:var(--text-bright); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escHtml(s.label)}</span>
              <span style="font-size:0.62rem; color:var(--text-dim);">(${escHtml(s.handler_key)})</span>
            </div>
            <span class="status-chip ${s.status}">${isRescuing ? '🐳 RESCUING' : s.status}</span>
          </div>
      `;

      if (s.result_summary) {
        html += `<div style="font-size:0.7rem; color:var(--text); margin-top:6px; line-height:1.4; white-space:pre-wrap; word-break:break-word;">${escHtml(s.result_summary)}</div>`;
      }
      if (s.error_text && !isRescuing) {
        html += `<div style="font-size:0.7rem; color:var(--red); margin-top:6px;"><i class="bi bi-exclamation-triangle"></i> ${escHtml(s.error_text)}</div>`;
      }

      // Active Superfish rescue banner
      if (isRescuing && s.superfish) {
        html += `
          <div style="margin-top:8px; padding:6px 10px; border-radius:4px; border:1px solid var(--amber); background:var(--amber-dim); color:var(--amber); font-size:0.68rem;">
            <strong>🐳 Superfish Supervisor active:</strong> ${s.superfish.steps_taken} steps taken (${s.superfish.elapsed_seconds}s)
          </div>
        `;
      }

      // Nested Sub-Tree (Wrish / Splash / Swarmish) with persistent key
      if (s.sub_tree) {
        const sub = s.sub_tree;
        const monKey = `mon_${sub.type}_${cur.id}_${s.id}`;
        const isOpen = _openMonKeys.has(monKey);

        if (sub.type === 'wrish') {
          const wDone = (sub.steps || []).filter(x => x.status === 'done').length;
          html += `
            <details class="wtf-mon-subcard" data-mon-key="${monKey}" ${isOpen ? 'open' : ''}>
              <summary style="cursor:pointer; font-weight:700; color:var(--teal);">✦ Wrish Battle Plan (${wDone}/${sub.steps.length} steps done)</summary>
              <div style="margin-top:6px;">
                ${(sub.steps || []).map(ws => `
                  <div class="wtf-mon-subitem">
                    <span>${ws.step_order}. ${escHtml(ws.title)}</span>
                    <span class="status-chip ${ws.status}">${ws.status}</span>
                  </div>
                `).join('')}
              </div>
            </details>
          `;
        } else if (sub.type === 'splash') {
          const spDone = (sub.roles || []).filter(x => x.status === 'done').length;
          html += `
            <details class="wtf-mon-subcard" data-mon-key="${monKey}" ${isOpen ? 'open' : ''}>
              <summary style="cursor:pointer; font-weight:700; color:var(--teal);">🪶 Splash Room Roles (${spDone}/${sub.roles.length} done)</summary>
              <div style="margin-top:6px;">
                ${(sub.roles || []).map(sr => `
                  <div class="wtf-mon-subitem">
                    <span>Role ${sr.sort_order + 1}: ${escHtml(sr.role_name)}</span>
                    <span class="status-chip ${sr.status}">${sr.status}</span>
                  </div>
                `).join('')}
              </div>
            </details>
          `;
        } else if (sub.type === 'comic_publish') {
          html += `
            <details class="wtf-mon-subcard" data-mon-key="${monKey}" open>
              <summary style="cursor:pointer; font-weight:700; color:var(--green);">📕 Magazine PDF (Series #${sub.series_id} · Seq #${sub.sequence_id})</summary>
              <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                ${(sub.pdf_urls || []).map(u => `<a href="${escAttr(u)}" target="_blank" download class="btn-primary" style="padding:4px 10px;font-size:0.68rem;text-decoration:none;"><i class="bi bi-file-earmark-pdf"></i> Download PDF</a>`).join('') || `<span style="color:var(--text-dim);font-size:0.68rem;">Job #${sub.pdf_job_db_id} processing...</span>`}
              </div>
            </details>
          `;
        } else if (sub.type === 'frame_batch') {
          const pct = sub.total > 0 ? Math.round((sub.completed / sub.total) * 100) : 0;
          html += `
            <details class="wtf-mon-subcard" data-mon-key="${monKey}" ${isOpen ? 'open' : ''}>
              <summary style="cursor:pointer; font-weight:700; color:var(--teal);">🖼️ Frame Batch MapRun #${sub.map_run_id} (${sub.completed}/${sub.total} done · ${pct}%)</summary>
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
          html += `
            <details class="wtf-mon-subcard" data-mon-key="${monKey}" ${isOpen ? 'open' : ''}>
              <summary style="cursor:pointer; font-weight:700; color:var(--teal);">🌪️ Swarmish Items (${sub.counts})</summary>
              <div style="margin-top:6px;">
                ${(sub.items || []).map(it => {
                  const logKey = `mon_swlog_${cur.id}_${s.id}_${it.id}`;
                  const logOpen = _openMonKeys.has(logKey);
                  const hasLog = !!(it.progress_log && it.progress_log.trim()) || (it.child_splash_roles && it.child_splash_roles.length > 0);
                  return `
                  <div style="padding:5px 0; border-bottom:1px dashed var(--border);">
                    <div class="wtf-mon-subitem" style="border-bottom:none; padding:0;">
                      <span><strong>${escHtml(it.item_key)}</strong>: ${escHtml(it.item_title)}${it.progress_text ? ` <span style="color:var(--teal);font-size:0.64rem;">· ${escHtml(it.progress_text)}</span>` : ''}</span>
                      <span class="status-chip ${it.status}">${it.status}</span>
                    </div>
                    ${hasLog ? `
                      <details class="wtf-mon-subcard" data-mon-key="${logKey}" ${logOpen ? 'open' : ''} style="margin-top:4px; padding:5px 8px;">
                        <summary style="font-size:0.65rem; color:var(--text-dim);">Step Logs${it.child_splash_roles?.length ? ` &amp; Splash Roles (${it.child_splash_roles.filter(r=>r.status==='done').length}/${it.child_splash_roles.length})` : ''}</summary>
                        ${it.child_splash_roles?.length ? `
                          <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:5px;">
                            ${it.child_splash_roles.map(sr => `<span class="status-chip ${sr.status}" style="font-size:0.56rem;">${sr.sort_order + 1}.${escHtml(sr.role_name)}</span>`).join('')}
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

      // Step action buttons
      if (isActive && s.handler_key === 'manual') {
        html += `<div style="margin-top:8px; display:flex; gap:6px;"><button class="btn-primary" style="padding:4px 10px; font-size:0.68rem;" onclick="Chatty.controlWtfStep(${cur.id}, 'complete_step', ${s.id})"><i class="bi bi-check-lg"></i> Approve &amp; Proceed</button></div>`;
      } else if (isFailed) {
        html += `<div style="margin-top:8px; display:flex; gap:6px;"><button class="btn-primary" style="padding:4px 10px; font-size:0.68rem;" onclick="Chatty.controlWtfStep(${cur.id}, 'retry_step', ${s.id})"><i class="bi bi-arrow-repeat"></i> Retry Step</button></div>`;
      }

      html += `</div>`;
    });

    html += `</div>`;
    body.innerHTML = html;

    // 3. Re-bind toggle listeners so user taps immediately update _openMonKeys
    body.querySelectorAll('details[data-mon-key]').forEach(d => {
      d.addEventListener('toggle', () => {
        if (d.open) _openMonKeys.add(d.dataset.monKey);
        else _openMonKeys.delete(d.dataset.monKey);
      });
    });

    if (footerMeta) {
      footerMeta.textContent = `Run #${cur.id} · Updated: ${new Date(cur.updated_at).toLocaleTimeString()}`;
    }

    if (footerActions) {
      let actHtml = '';
      if (cur.status === 'running' || cur.status === 'pending') {
        actHtml += `<button class="btn-secondary" style="padding:4px 10px; font-size:0.7rem;" onclick="Chatty.controlWtfRun(${cur.id}, 'pause')"><i class="bi bi-pause-fill"></i> Pause</button>`;
      } else if (cur.status === 'paused') {
        actHtml += `<button class="btn-secondary" style="padding:4px 10px; font-size:0.7rem;" onclick="Chatty.controlWtfRun(${cur.id}, 'resume')"><i class="bi bi-play-fill"></i> Resume</button>`;
      }
      if (cur.status === 'running' || cur.status === 'pending' || cur.status === 'paused') {
        actHtml += `<button class="btn-secondary" style="border-color:var(--red); color:var(--red); padding:4px 10px; font-size:0.7rem;" onclick="Chatty.controlWtfRun(${cur.id}, 'cancel')">Cancel</button>`;
      }
      actHtml += `<a href="/wtf.php" class="btn-secondary" style="padding:4px 10px; font-size:0.7rem; text-decoration:none;"><i class="bi bi-box-arrow-up-right"></i> Open in WTF</a>`;
      footerActions.innerHTML = actHtml;
    }
  }

  async function controlWtfRun(runId, action) {
    try {
      const res = await fetch('/wtf_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: action + '_run', run_id: runId })
      });
      const d = await res.json();
      if (d.error) throw new Error(d.error);
      toast(`Workflow ${action}d`, 'success');
      _lastMonSig = '';
      await refreshWtfMonitor();
      await pollWtfPill();
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  async function controlWtfStep(runId, action, stepId) {
    try {
      const res = await fetch('/wtf_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, run_id: runId, step_id: stepId })
      });
      const d = await res.json();
      if (d.error) throw new Error(d.error);
      toast('Step updated', 'success');
      _lastMonSig = '';
      await refreshWtfMonitor();
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  function bindPager(listId, loader) {
    const prevBtn = document.getElementById(listId + 'PagerPrev');
    const nextBtn = document.getElementById(listId + 'PagerNext');
    const input = document.getElementById(listId + 'PagerInput');
    if (!prevBtn || !nextBtn || !input) return;

    prevBtn.addEventListener('click', () => { if (_chatSessionsPg.page > 1) loader(_chatSessionsPg.page - 1); });
    nextBtn.addEventListener('click', () => { if (_chatSessionsPg.page < _chatSessionsPg.total_pages) loader(_chatSessionsPg.page + 1); });
    input.addEventListener('change', () => {
      let p = parseInt(input.value, 10);
      if (!Number.isFinite(p) || p < 1) p = 1;
      if (p > _chatSessionsPg.total_pages) p = _chatSessionsPg.total_pages;
      loader(p);
    });
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); input.blur(); input.dispatchEvent(new Event('change')); }
    });
  }

  function renderPager(listId, state) {
    const bar = document.getElementById(listId + 'Pager');
    const input = document.getElementById(listId + 'PagerInput');
    const total = document.getElementById(listId + 'PagerTotal');
    const prevBtn = document.getElementById(listId + 'PagerPrev');
    const nextBtn = document.getElementById(listId + 'PagerNext');
    if (!bar) return;

    bar.style.display = state.total_pages > 1 ? 'flex' : 'none';
    input.value = state.page;
    total.textContent = state.total_pages;
    prevBtn.disabled = state.page <= 1;
    nextBtn.disabled = state.page >= state.total_pages;
  }

  // ── Unread Badge Notifications ──────────────────────────────────────────
  async function markAllAsRead() {
    if (_muteNotifs) return;
    try {
        await api({ action: 'mark_read' }, 'GET');
        if (window.self !== window.top) {
            window.parent.postMessage({ type: 'CHATTY_UNREAD', count: 0 }, '*');
        }
    } catch(e) {}
  }

  async function manualMarkAllAsRead() {
      await markAllAsRead();
      toast('All messages marked as read', 'success');
  }

  async function checkUnreadGlobal() {
      if (_muteNotifs) return;
      try {
          const res = await api({ action: 'check_unread' }, 'GET');
          if (res.unread > 0) {
              if (_isChattyVisible) {
                  markAllAsRead();
              } else if (window.self !== window.top) {
                  window.parent.postMessage({ type: 'CHATTY_UNREAD', count: res.unread }, '*');
              }
          }
      } catch(e) {}
  }

  // ── Agent Mode, Tool Profile & Plan UI Sync ────────────────────────────
  function syncAgentModeUI() {
    const isOn = !!_settings.agent_mode;
    const pill = document.getElementById('btnAgentToggle');
    const label = document.getElementById('agentToggleLabel');
    if (pill && label) {
      pill.classList.toggle('on', isOn);
      label.textContent = isOn ? 'Agent: ON' : 'Agent: OFF';
    }
    const prof = _settings.tool_profile || 'full';
    const pPill = document.getElementById('btnProfilePill');
    const pLbl = document.getElementById('profilePillLabel');
    if (pPill && pLbl) {
      pLbl.textContent = prof;
      pPill.classList.toggle('sandboxed', prof !== 'full');
    }
    const modelPill = document.getElementById('activeModelPill');
    if (modelPill) modelPill.textContent = _settings.model || 'openai';

    const chk = document.getElementById('setAgentMode');
    if (chk) chk.checked = isOn;
    const tp = document.getElementById('setToolProtocol');
    if (tp) tp.value = _settings.tool_protocol || 'auto';
    const tprof = document.getElementById('setToolProfile');
    if (tprof) tprof.value = prof;
    const tload = document.getElementById('setToolLoading');
    if (tload) tload.value = _settings.tool_loading || 'manifest';
    const ms = document.getElementById('setMaxSteps');
    if (ms) ms.value = _settings.max_steps || 15;
    const mt = document.getElementById('setMaxSeconds');
    if (mt) mt.value = _settings.max_seconds || 300;
    const al = document.getElementById('setAudienceLevel');
    if (al) al.value = _settings.audience_level || 'creator';
    if (typeof updateKickstartAgentGate === 'function') updateKickstartAgentGate();
  }
  


  async function onSettingLiveChange(showToast = false) {
    _settings.model = document.getElementById('setModel').value;
    _settings.system_prompt = document.getElementById('setSystemPrompt').value.trim();
    _settings.agent_mode = document.getElementById('setAgentMode').checked;
    _settings.tool_protocol = document.getElementById('setToolProtocol').value || 'auto';
    _settings.tool_profile = document.getElementById('setToolProfile').value || 'full';
    _settings.tool_loading = document.getElementById('setToolLoading')?.value || 'manifest';
    _settings.audience_level = document.getElementById('setAudienceLevel')?.value || 'creator';
    const lmEl = document.getElementById('setLandingMode');
    if (lmEl) _settings.landing_mode = lmEl.value || _settings.landing_mode || 'studio';
    _settings.max_steps = Math.max(1, Math.min(200, parseInt(document.getElementById('setMaxSteps').value, 10) || 15));
    _settings.max_seconds = Math.max(10, Math.min(3600, parseInt(document.getElementById('setMaxSeconds').value, 10) || 300));
    syncAgentModeUI();
    try {
      await api({ action: 'save_settings', chat_session_id: _chatSessionId, settings: _settings });
      if (showToast) {
        toast(`Agent ${_settings.agent_mode ? 'ON' : 'OFF'} • ${_settings.audience_level} • profile=${_settings.tool_profile}`, 'info', 1800);
      }
    } catch (e) {}
  }

  async function cycleToolProfile() {
    const cur = _settings.tool_profile || 'full';
    const next = TOOL_PROFILES[(TOOL_PROFILES.indexOf(cur) + 1) % TOOL_PROFILES.length];
    _settings.tool_profile = next;
    syncAgentModeUI();
    try {
      await api({ action: 'save_settings', chat_session_id: _chatSessionId, settings: _settings });
      const hints = {
        full: 'Full (All tools + run_shell)',
        production: 'Production (run_shell blocked)',
        kg: 'KG Curation (run_shell & write_file blocked)',
        readonly: 'Read-Only (inspect/search only)'
      };
      toast('Profile: ' + (hints[next] || next), 'info', 2200);
    } catch (e) { toast('Failed to update profile', 'error'); }
  }

  function openSettingsFlyout() {
    setLeftTab('settings');
    const leftEl = document.getElementById('flyoutLeft');
    if (!leftEl.classList.contains('open')) toggleFlyout('left');
  }

  async function quickToggleAgentMode() {
    _settings.agent_mode = !_settings.agent_mode;
    syncAgentModeUI();
    try {
      await api({ action: 'save_settings', chat_session_id: _chatSessionId, settings: _settings });
      toast(_settings.agent_mode ? 'Agent Mode ON (Multi-step + Tools)' : 'Agent Mode OFF (Classic Chat)', 'info');
    } catch (e) {
      toast('Error toggling Agent Mode', 'error');
    }
  }

  function renderAgentPlan() {
    const panel = document.getElementById('agentPlanPanel');
    const stepsEl = document.getElementById('agentPlanSteps');
    const titleEl = document.getElementById('agentPlanTitle');
    const progEl = document.getElementById('agentPlanProgress');
    const badge = document.getElementById('btnPlanBadge');
    const badgeLbl = document.getElementById('planBadgeLabel');
    const dot = document.getElementById('rightNavDot');

    const steps = (_plan && Array.isArray(_plan.steps)) ? _plan.steps : [];
    if (steps.length === 0) {
      if (panel) panel.style.display = 'none';
      if (badge) badge.style.display = 'none';
      if (dot) dot.classList.remove('active');
      return;
    }

    const doneCount = steps.filter(s => s.status === 'done').length;
    const hasActive = steps.some(s => s.status === 'active');

    if (panel) panel.style.display = 'flex';
    if (titleEl) titleEl.textContent = _plan.title || 'Agent Plan';
    if (progEl) progEl.textContent = `${doneCount}/${steps.length}`;
    if (badge) badge.style.display = 'inline-flex';
    if (badgeLbl) badgeLbl.textContent = `Plan (${doneCount}/${steps.length})`;
    if (dot) dot.classList.toggle('active', hasActive);

    const iconMap = { pending: 'bi-circle', active: 'bi-play-circle-fill', done: 'bi-check-circle-fill', failed: 'bi-x-circle-fill', skipped: 'bi-slash-circle' };
    const colorMap = { pending: 'var(--text-dim)', active: 'var(--violet)', done: 'var(--green)', failed: 'var(--red)', skipped: 'var(--text-dim)' };

    if (stepsEl) {
      stepsEl.innerHTML = steps.map(s => `
        <div class="agent-plan-step st-${escAttr(s.status || 'pending')}">
          <i class="bi ${iconMap[s.status] || 'bi-circle'}" style="color:${colorMap[s.status] || 'var(--text-dim)'}; margin-top:2px;"></i>
          <div style="flex:1; min-width:0;">
            <div>${escHtml(s.title || '')}</div>
            ${s.notes ? `<div class="agent-plan-step-notes">${escHtml(s.notes)}</div>` : ''}
          </div>
        </div>
      `).join('');
    }
  }

  // ── Recipes CRUD & Launcher Modal ──────────────────────────────────────
  async function loadRecipesCatalog() {
    try {
      const data = await api({ action: 'list_recipes' }, 'GET');
      _recipes = data.recipes || [];
      const enabledCount = _recipes.filter(r => r.is_enabled).length;
      const lbl = document.getElementById('recipesCountLabel');
      if (lbl) lbl.textContent = `Recipes (${enabledCount})`;
    } catch (e) {}
  }

  async function openRecipesModal() {
    closeFlyouts();
    document.getElementById('recipesCrudModal').classList.add('open');
    showRecipesListView();
    await loadRecipesCatalog();
    renderRecipesList();
  }

  function showRecipesListView() {
    document.getElementById('recipesListView').style.display = 'block';
    document.getElementById('recipeEditorView').style.display = 'none';
    document.getElementById('recipesModalFooter').style.display = 'flex';
    document.getElementById('recipesModalTitle').innerHTML = '<i class="bi bi-journal-bookmark"></i> Agent Recipes &amp; Playbooks';
  }

  function renderRecipesList() {
    const container = document.getElementById('recipesListContainer');
    const q = (document.getElementById('recipeSearchInput')?.value || '').trim().toLowerCase();
    const filtered = q
      ? _recipes.filter(r =>
          r.slug.toLowerCase().includes(q) ||
          r.title.toLowerCase().includes(q) ||
          (r.category || '').toLowerCase().includes(q) ||
          (r.description || '').toLowerCase().includes(q)
        )
      : _recipes;

    if (!filtered.length) {
      container.innerHTML = '<div class="empty-state">No matching recipes found.</div>';
      return;
    }

    container.innerHTML = filtered.map(r => `
      <div class="tool-item-card ${r.is_enabled ? '' : 'disabled'}">
        <div class="tool-item-top">
          <span class="tool-item-name">${escHtml(r.title)}</span>
          <span class="tool-cat-badge">${escHtml(r.category || 'general')}</span>
          <span class="tool-type-badge">${escHtml(r.tool_profile || 'auto')}</span>
          ${r.is_system ? '<span class="tool-builtin-badge">system</span>' : ''}
          <div class="tool-item-actions">
            <button class="tool-toggle-btn on" style="border-color:var(--violet);color:var(--violet);background:var(--violet-dim);" onclick="Chatty.useRecipe(${r.id})" title="Activate Agent Mode + Profile &amp; prefill prompt">
              Use
            </button>
            <button class="tool-toggle-btn ${r.is_enabled ? 'on' : ''}" onclick="Chatty.toggleRecipe(${r.id})">
              ${r.is_enabled ? 'ON' : 'OFF'}
            </button>
            <button class="btn-icon-sm" onclick="Chatty.openRecipeEditor(${r.id})" title="Edit">
              <i class="bi bi-pencil"></i>
            </button>
            ${!r.is_system ? `<button class="btn-icon-sm" onclick="Chatty.deleteRecipe(${r.id})" title="Delete" style="color:var(--red);"><i class="bi bi-trash"></i></button>` : ''}
          </div>
        </div>
        <div class="tool-item-desc"><code>${escHtml(r.slug)}</code> — ${escHtml(r.description)}</div>
      </div>
    `).join('');
  }

  async function useRecipe(id) {
    const r = _recipes.find(x => x.id === id);
    if (!r) return;
    _settings.agent_mode = true;
    if (r.tool_profile && r.tool_profile !== 'auto' && TOOL_PROFILES.includes(r.tool_profile)) {
      _settings.tool_profile = r.tool_profile;
    }
    syncAgentModeUI();
    try { await api({ action: 'save_settings', chat_session_id: _chatSessionId, settings: _settings }); } catch (e) {}

    closeModal('recipesCrudModal');
    const inp = document.getElementById('msgInput');
    if (inp) {
      const prefix = `Load and strictly follow recipe "${r.slug}": `;
      if (!inp.value.trim().startsWith('Load and strictly follow recipe')) {
        inp.value = prefix + inp.value;
      }
      autoResizeTextarea(inp);
      inp.focus();
    }
    toast(`Recipe '${r.slug}' ready (Agent ON, profile=${_settings.tool_profile})`, 'success', 2600);
  }

  async function toggleRecipe(id) {
    try {
      await api({ action: 'toggle_recipe', id });
      await loadRecipesCatalog();
      renderRecipesList();
    } catch (e) { toast('Toggle failed: ' + e.message, 'error'); }
  }

  async function deleteRecipe(id) {
    const r = _recipes.find(x => x.id === id);
    if (!confirm(`Delete recipe "${r ? r.slug : id}"?`)) return;
    try {
      await api({ action: 'delete_recipe', id });
      await loadRecipesCatalog();
      renderRecipesList();
      toast('Recipe deleted', 'success');
    } catch (e) { toast('Delete failed: ' + e.message, 'error'); }
  }

  async function syncDefaultRecipes() {
    try {
      const r = await api({ action: 'sync_recipes' });
      _recipes = r.recipes || [];
      renderRecipesList();
      toast('System recipes synced ✓', 'success');
    } catch (e) { toast('Sync failed: ' + e.message, 'error'); }
  }

  function openRecipeEditor(id) {
    document.getElementById('recipesListView').style.display = 'none';
    document.getElementById('recipeEditorView').style.display = 'block';
    document.getElementById('recipesModalFooter').style.display = 'none';

    if (!id) {
      document.getElementById('recipesModalTitle').innerHTML = '<i class="bi bi-plus-circle"></i> New Recipe';
      document.getElementById('recipeEditModeLabel').textContent = 'Creating custom recipe';
      document.getElementById('recipeEditId').value = '0';
      document.getElementById('recipeEditSlug').value = '';
      document.getElementById('recipeEditCategory').value = 'production';
      document.getElementById('recipeEditTitle').value = '';
      document.getElementById('recipeEditProfile').value = 'production';
      document.getElementById('recipeEditDocId').value = '';
      document.getElementById('recipeEditDesc').value = '';
      document.getElementById('recipeEditReqTools').value = '';
      document.getElementById('recipeEditForbTools').value = 'run_shell';
      document.getElementById('recipeEditBody').value = '';
      document.getElementById('recipeEditEnabled').checked = true;
      document.getElementById('btnDeleteRecipe').style.display = 'none';
    } else {
      const r = _recipes.find(x => x.id === id);
      if (!r) return;
      document.getElementById('recipesModalTitle').innerHTML = `<i class="bi bi-pencil"></i> Edit: ${escHtml(r.slug)}`;
      document.getElementById('recipeEditModeLabel').textContent = r.is_system ? 'System recipe (edits save as your override)' : 'Custom recipe';
      document.getElementById('recipeEditId').value = r.id;
      document.getElementById('recipeEditSlug').value = r.slug;
      document.getElementById('recipeEditCategory').value = r.category || 'general';
      document.getElementById('recipeEditTitle').value = r.title;
      document.getElementById('recipeEditProfile').value = r.tool_profile || 'auto';
      document.getElementById('recipeEditDocId').value = r.doc_id || '';
      document.getElementById('recipeEditDesc').value = r.description;
      document.getElementById('recipeEditReqTools').value = (r.required_tools || []).join(', ');
      document.getElementById('recipeEditForbTools').value = (r.forbidden_tools || []).join(', ');
      document.getElementById('recipeEditBody').value = r.body_md || '';
      document.getElementById('recipeEditEnabled').checked = !!r.is_enabled;
      document.getElementById('btnDeleteRecipe').style.display = r.is_system ? 'none' : 'inline-flex';
    }
  }

  async function saveRecipeForm() {
    const payload = {
      id: parseInt(document.getElementById('recipeEditId').value, 10) || 0,
      slug: document.getElementById('recipeEditSlug').value.trim(),
      category: document.getElementById('recipeEditCategory').value.trim() || 'general',
      title: document.getElementById('recipeEditTitle').value.trim(),
      tool_profile: document.getElementById('recipeEditProfile').value || 'auto',
      doc_id: parseInt(document.getElementById('recipeEditDocId').value, 10) || null,
      description: document.getElementById('recipeEditDesc').value.trim(),
      required_tools: document.getElementById('recipeEditReqTools').value.trim(),
      forbidden_tools: document.getElementById('recipeEditForbTools').value.trim(),
      body_md: document.getElementById('recipeEditBody').value,
      is_enabled: document.getElementById('recipeEditEnabled').checked,
    };
    try {
      await api({ action: 'save_recipe', recipe: payload });
      toast('Recipe saved ✓', 'success');
      await loadRecipesCatalog();
      renderRecipesList();
      showRecipesListView();
    } catch (e) { toast('Save failed: ' + e.message, 'error'); }
  }

  async function deleteCurrentRecipe() {
    const id = parseInt(document.getElementById('recipeEditId').value, 10) || 0;
    if (!id) return;
    await deleteRecipe(id);
    showRecipesListView();
  }

  // ── Tool Registry CRUD Modal ───────────────────────────────────────────
  async function loadToolsCatalog() {
    try {
      const data = await api({ action: 'list_tools' }, 'GET');
      _tools = data.tools || [];
      updateToolsCountBadges();
    } catch (e) {
      console.error('Failed to load tools:', e);
    }
  }

  function updateToolsCountBadges() {
    const enabledCount = _tools.filter(t => t.is_enabled).length;
    const lbl = document.getElementById('toolsCountLabel');
    if (lbl) lbl.textContent = `Tools (${enabledCount})`;
    const sbBtn = document.getElementById('btnManageToolsSidebar');
    if (sbBtn) sbBtn.innerHTML = `<i class="bi bi-wrench-adjustable"></i> Tools (${enabledCount})`;
  }

  async function openToolsModal() {
    closeFlyouts();
    document.getElementById('toolsCrudModal').classList.add('open');
    showToolsListView();
    await loadToolsCatalog();
    renderToolsList();
    if (_genConfigs.length === 0) {
      try {
        const cfgRes = await api({ action: 'list_generator_configs' }, 'GET');
        _genConfigs = cfgRes.configs || [];
      } catch (e) {}
    }
  }

  function showToolsListView() {
    document.getElementById('toolsListView').style.display = 'block';
    document.getElementById('toolEditorView').style.display = 'none';
    document.getElementById('toolsModalFooter').style.display = 'flex';
    document.getElementById('toolsModalTitle').innerHTML = '<i class="bi bi-wrench-adjustable"></i> Agent Tools Registry';
  }

  function renderToolsList() {
    const container = document.getElementById('toolsListContainer');
    const q = (document.getElementById('toolSearchInput')?.value || '').trim().toLowerCase();
    const filtered = q
      ? _tools.filter(t =>
          t.name.toLowerCase().includes(q) ||
          (t.description || '').toLowerCase().includes(q) ||
          (t.category || '').toLowerCase().includes(q) ||
          (t.autoload || '').toLowerCase().includes(q) ||
          t.tool_type.toLowerCase().includes(q)
        )
      : _tools;

    if (filtered.length === 0) {
      container.innerHTML = `<div class="empty-state">No matching tools found.</div>`;
      return;
    }

    container.innerHTML = filtered.map(t => `
      <div class="tool-item-card ${t.is_enabled ? '' : 'disabled'}">
        <div class="tool-item-top">
          <span class="tool-item-name">${escHtml(t.name)}</span>
          <span class="tool-type-badge">${escHtml(t.tool_type)}</span>
          <span class="tool-cat-badge">${escHtml(t.category || 'general')}</span>
          ${t.autoload === 'on_demand' ? '<span class="tool-ondemand-badge">on-demand</span>' : ''}
          ${t.is_builtin ? '<span class="tool-builtin-badge">built-in</span>' : ''}
          <div class="tool-item-actions">
            <button class="tool-toggle-btn ${t.is_enabled ? 'on' : ''}" onclick="Chatty.toggleTool(${t.id})">
              ${t.is_enabled ? 'ON' : 'OFF'}
            </button>
            <button class="btn-icon-sm" onclick="Chatty.openToolEditor(${t.id})" title="Edit">
              <i class="bi bi-pencil"></i>
            </button>
            <button class="btn-icon-sm" onclick="Chatty.deleteTool(${t.id})" title="Delete" style="color:var(--red);">
              <i class="bi bi-trash"></i>
            </button>
          </div>
        </div>
        <div class="tool-item-desc">${escHtml(t.description)}</div>
      </div>
    `).join('');
  }

  async function toggleTool(id) {
    try {
      const r = await api({ action: 'toggle_tool', id });
      if (r.tool) {
        const idx = _tools.findIndex(x => x.id === id);
        if (idx !== -1) _tools[idx] = r.tool;
      }
      updateToolsCountBadges();
      renderToolsList();
      toast(r.tool?.is_enabled ? `Enabled ${r.tool.name}` : `Disabled ${r.tool?.name || ''}`, 'info', 1800);
    } catch (e) {
      toast('Toggle failed: ' + e.message, 'error');
    }
  }

  async function deleteTool(id) {
    const t = _tools.find(x => x.id === id);
    if (!confirm(`Delete tool "${t ? t.name : id}"?`)) return;
    try {
      await api({ action: 'delete_tool', id });
      _tools = _tools.filter(x => x.id !== id);
      updateToolsCountBadges();
      renderToolsList();
      toast('Tool deleted', 'success');
    } catch (e) {
      toast('Delete failed: ' + e.message, 'error');
    }
  }

  async function seedDefaultTools() {
    try {
      const r = await api({ action: 'seed_tools' });
      _tools = r.tools || [];
      updateToolsCountBadges();
      renderToolsList();
      toast(`Restored ${r.added || 0} built-in tool(s)`, 'success');
    } catch (e) {
      toast('Seed failed: ' + e.message, 'error');
    }
  }

  function openToolEditor(id) {
    document.getElementById('toolsListView').style.display = 'none';
    document.getElementById('toolEditorView').style.display = 'block';
    document.getElementById('toolsModalFooter').style.display = 'none';

    const genSel = document.getElementById('cfgGenConfigId');
    if (genSel) {
      genSel.innerHTML = '<option value="">-- Select Generator Config --</option>' +
        _genConfigs.map(c => `<option value="${escAttr(c.config_id)}">${escHtml(c.title)} (${escHtml(c.config_id)})</option>`).join('');
    }

    if (!id) {
      document.getElementById('toolsModalTitle').innerHTML = '<i class="bi bi-plus-circle"></i> New Tool';
      document.getElementById('toolEditModeLabel').textContent = 'Creating custom tool';
      document.getElementById('toolEditId').value = '0';
      document.getElementById('toolEditName').value = '';
      document.getElementById('toolEditType').value = 'php_service';
      document.getElementById('toolEditCategory').value = 'general';
      document.getElementById('toolEditAutoload').value = 'on_demand';
      document.getElementById('toolEditDesc').value = '';
      document.getElementById('toolEditEnabled').checked = true;
      document.getElementById('btnDeleteTool').style.display = 'none';

      document.getElementById('toolEditParamsJson').value = JSON.stringify({
        type: 'object',
        properties: { input: { type: 'string', description: 'Input parameter' } },
        required: ['input']
      }, null, 2);
      document.getElementById('toolEditConfigJson').value = JSON.stringify({
        class: 'App\\Service\\MyEngine',
        method: 'run',
        pass_mode: 'named_params'
      }, null, 2);
    } else {
      const t = _tools.find(x => x.id === id);
      if (!t) return;
      document.getElementById('toolsModalTitle').innerHTML = `<i class="bi bi-pencil"></i> Edit: ${escHtml(t.name)}`;
      document.getElementById('toolEditModeLabel').textContent = t.is_builtin ? 'Built-in tool' : 'Custom tool';
      document.getElementById('toolEditId').value = t.id;
      document.getElementById('toolEditName').value = t.name;
      document.getElementById('toolEditType').value = t.tool_type;
      document.getElementById('toolEditCategory').value = t.category || 'general';
      document.getElementById('toolEditAutoload').value = t.autoload || 'always';
      document.getElementById('toolEditDesc').value = t.description;
      document.getElementById('toolEditEnabled').checked = !!t.is_enabled;
      document.getElementById('btnDeleteTool').style.display = 'inline-flex';

      document.getElementById('toolEditParamsJson').value = t.parameters_json || JSON.stringify(t.parameters || {}, null, 2);
      document.getElementById('toolEditConfigJson').value = t.handler_config_json || JSON.stringify(t.handler_config || {}, null, 2);
    }

    populateTypeConfigFieldsFromJson();
    validateToolJsonFields();
  }

  function onToolTypeChange() {
    const type = document.getElementById('toolEditType').value;
    document.querySelectorAll('.tool-cfg-panel').forEach(p => p.style.display = 'none');
    const panel = document.getElementById('toolCfgPanel_' + type);
    if (panel) panel.style.display = 'block';
    syncTypeConfigToJson();
  }

  function populateTypeConfigFieldsFromJson() {
    const type = document.getElementById('toolEditType').value;
    document.querySelectorAll('.tool-cfg-panel').forEach(p => p.style.display = 'none');
    const panel = document.getElementById('toolCfgPanel_' + type);
    if (panel) panel.style.display = 'block';

    let cfg = {};
    try { cfg = JSON.parse(document.getElementById('toolEditConfigJson').value || '{}') || {}; } catch (e) {}

    if (type === 'php_service') {
      document.getElementById('cfgPhpClass').value = cfg.class || '';
      document.getElementById('cfgPhpMethod').value = cfg.method || '';
      document.getElementById('cfgPhpPassMode').value = cfg.pass_mode || 'named_params';
    } else if (type === 'shell_template') {
      document.getElementById('cfgShellCmd').value = cfg.command_template || '';
      document.getElementById('cfgShellTimeout').value = cfg.timeout || 60;
      document.getElementById('cfgShellCwd').value = cfg.working_dir || '';
    } else if (type === 'sql_query') {
      document.getElementById('cfgSqlQuery').value = cfg.sql || '';
      document.getElementById('cfgSqlAllowWrite').checked = !!cfg.allow_write;
    } else if (type === 'http_webhook') {
      document.getElementById('cfgHttpMethod').value = cfg.method || 'POST';
      document.getElementById('cfgHttpUrl').value = cfg.url || '';
      document.getElementById('cfgHttpHeaders').value = JSON.stringify(cfg.headers || {'Content-Type': 'application/json'});
      document.getElementById('cfgHttpBody').value = cfg.body_template || '';
    } else if (type === 'generator_config') {
      document.getElementById('cfgGenConfigId').value = cfg.config_id || '';
      document.getElementById('cfgGenPrompt').value = cfg.prompt_template || '';
      document.getElementById('cfgGenModel').value = cfg.model_override || '';
    } else if (type === 'builtin') {
      document.getElementById('cfgBuiltinKey').value = cfg.builtin_key || 'manage_plan';
    }
  }

  function syncTypeConfigToJson() {
    const type = document.getElementById('toolEditType').value;
    let cfg = {};
    if (type === 'php_service') {
      cfg = {
        class: document.getElementById('cfgPhpClass').value.trim(),
        method: document.getElementById('cfgPhpMethod').value.trim(),
        pass_mode: document.getElementById('cfgPhpPassMode').value || 'named_params',
      };
    } else if (type === 'shell_template') {
      cfg = {
        command_template: document.getElementById('cfgShellCmd').value.trim(),
        timeout: parseInt(document.getElementById('cfgShellTimeout').value, 10) || 60,
      };
      const cwd = document.getElementById('cfgShellCwd').value.trim();
      if (cwd) cfg.working_dir = cwd;
    } else if (type === 'sql_query') {
      cfg = {
        sql: document.getElementById('cfgSqlQuery').value.trim(),
        allow_write: document.getElementById('cfgSqlAllowWrite').checked,
      };
    } else if (type === 'http_webhook') {
      let headers = {'Content-Type': 'application/json'};
      try { headers = JSON.parse(document.getElementById('cfgHttpHeaders').value || '{}'); } catch (e) {}
      cfg = {
        method: document.getElementById('cfgHttpMethod').value,
        url: document.getElementById('cfgHttpUrl').value.trim(),
        headers,
      };
      const bodyTpl = document.getElementById('cfgHttpBody').value.trim();
      if (bodyTpl) cfg.body_template = bodyTpl;
    } else if (type === 'generator_config') {
      cfg = {
        config_id: document.getElementById('cfgGenConfigId').value,
        prompt_template: document.getElementById('cfgGenPrompt').value.trim(),
      };
      const m = document.getElementById('cfgGenModel').value.trim();
      if (m) cfg.model_override = m;
    } else if (type === 'builtin') {
      cfg = { builtin_key: document.getElementById('cfgBuiltinKey').value };
    }

    document.getElementById('toolEditConfigJson').value = JSON.stringify(cfg, null, 2);
    validateToolJsonFields();
  }

  function insertToolParamPreset() {
    const preset = {
      type: 'object',
      properties: {
        query: { type: 'string', description: 'Search query or input value' },
        limit: { type: 'integer', description: 'Optional max results' }
      },
      required: ['query']
    };
    document.getElementById('toolEditParamsJson').value = JSON.stringify(preset, null, 2);
    validateToolJsonFields();
  }

  function validateToolJsonFields() {
    let ok = true;
    const pPill = document.getElementById('toolParamsStatus');
    const cPill = document.getElementById('toolConfigStatus');
    try {
      const p = JSON.parse(document.getElementById('toolEditParamsJson').value || '{}');
      if (typeof p !== 'object' || Array.isArray(p)) throw new Error('Must be JSON object');
      pPill.className = 'json-valid-pill ok';
      pPill.textContent = '✓ Valid JSON Schema';
    } catch (e) {
      pPill.className = 'json-valid-pill err';
      pPill.textContent = '✕ ' + e.message;
      ok = false;
    }
    try {
      const c = JSON.parse(document.getElementById('toolEditConfigJson').value || '{}');
      if (typeof c !== 'object' || Array.isArray(c)) throw new Error('Must be JSON object');
      cPill.className = 'json-valid-pill ok';
      cPill.textContent = '✓ Valid Config JSON';
    } catch (e) {
      cPill.className = 'json-valid-pill err';
      cPill.textContent = '✕ ' + e.message;
      ok = false;
    }
    return ok;
  }

  async function saveToolForm() {
    if (!validateToolJsonFields()) {
      toast('Fix JSON syntax errors first', 'error');
      return;
    }
    const payload = {
      id: parseInt(document.getElementById('toolEditId').value, 10) || 0,
      name: document.getElementById('toolEditName').value.trim(),
      tool_type: document.getElementById('toolEditType').value,
      category: document.getElementById('toolEditCategory').value.trim() || 'general',
      autoload: document.getElementById('toolEditAutoload').value || 'always',
      description: document.getElementById('toolEditDesc').value.trim(),
      is_enabled: document.getElementById('toolEditEnabled').checked,
      parameters_json: document.getElementById('toolEditParamsJson').value.trim(),
      handler_config_json: document.getElementById('toolEditConfigJson').value.trim(),
    };

    try {
      await api({ action: 'save_tool', tool: payload });
      toast('Tool saved ✓', 'success');
      await loadToolsCatalog();
      renderToolsList();
      showToolsListView();
    } catch (e) {
      toast('Save failed: ' + e.message, 'error');
    }
  }

  async function deleteCurrentTool() {
    const id = parseInt(document.getElementById('toolEditId').value, 10) || 0;
    if (!id) return;
    await deleteTool(id);
    showToolsListView();
  }

  // ── Polling & Core Actions ─────────────────────────────────────────────
  function startPolling(sessionId) {
    if (_pollTimer) clearInterval(_pollTimer);
    _isPolling = true;
    _pollStartTime = Date.now();
    _pollTimer = setInterval(async () => {
        if (_sessionIdMismatch(sessionId)) { stopWaitingLocal(); return; }
        if (Date.now() - _pollStartTime > 60 * 60 * 1000) {
            stopWaitingLocal();
            toast('Generation reached safety timeout', 'error');
            return;
        }
        await loadChat(sessionId, true);
    }, 3000);
  }
  function _sessionIdMismatch(sid) { return _chatSessionId !== sid; }

  function stopWaitingLocal() {
    if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; }
    _isPolling = false;
    _isLoading = false;
    setMainButtonLoading(false);
    const bubble = document.querySelector('.msg-loading');
    if (bubble) bubble.remove();
  }

  async function stopWaiting() {
    stopWaitingLocal();
    try { await api({ action: 'stop_waiting', chat_session_id: _chatSessionId }); } catch(e) {}
    toast('Generation stopped', 'info');
  }

  function handleSendOrStop() {
    if (_isLoading || _isPolling) { stopWaiting(); return; }
    sendMessage();
  }

  // ── Lazy Loading & Incremental Rendering ───────────────────────────────
  function disconnectEarlierObserver() {
    if (_earlierObserver) { _earlierObserver.disconnect(); _earlierObserver = null; }
  }

  function setupEarlierObserver(conv) {
    disconnectEarlierObserver();
    const wrap = document.getElementById('loadEarlierWrap');
    if (!wrap || typeof IntersectionObserver === 'undefined') return;
    _earlierObserver = new IntersectionObserver((entries) => {
      if (!_scrollReadyForObs) return;
      for (const entry of entries) {
        if (entry.isIntersecting && _visibleStartIndex > 0 && conv.scrollTop <= 240) {
          loadEarlierMessages();
          break;
        }
      }
    }, { root: conv, rootMargin: '120px 0px 0px 0px', threshold: 0.01 });
    _earlierObserver.observe(wrap);
  }

  function renderLoadEarlierBar(conv) {
    let wrap = document.getElementById('loadEarlierWrap');
    if (_visibleStartIndex <= 0) {
      if (wrap) wrap.remove();
      disconnectEarlierObserver();
      return;
    }

    const html = `
      <button type="button" class="load-earlier-btn" onclick="Chatty.loadEarlierMessages()">
        <i class="bi bi-arrow-up-circle"></i> Load ${Math.min(LOAD_MORE_BATCH, _visibleStartIndex)} earlier (${_visibleStartIndex} hidden)
      </button>
      ${_visibleStartIndex > LOAD_MORE_BATCH ? `
      <button type="button" class="load-earlier-all-btn" onclick="Chatty.loadEarlierMessages(0)">
        Load all
      </button>` : ''}
    `;

    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'loadEarlierWrap';
      wrap.className = 'load-earlier-wrap';
      wrap.innerHTML = html;
      const welcome = document.getElementById('welcomeState');
      if (welcome && welcome.nextSibling) conv.insertBefore(wrap, welcome.nextSibling);
      else conv.prepend(wrap);
      setupEarlierObserver(conv);
    } else {
      wrap.innerHTML = html;
    }
  }

  function loadEarlierMessages(targetStartIdx = null) {
    if (_visibleStartIndex <= 0) return;
    const conv = document.getElementById('conversation');
    const newStart = targetStartIdx !== null ? Math.max(0, targetStartIdx) : Math.max(0, _visibleStartIndex - LOAD_MORE_BATCH);
    if (newStart >= _visibleStartIndex) return;

    const prevScrollHeight = conv.scrollHeight;
    const prevScrollTop = conv.scrollTop;

    const frag = document.createDocumentFragment();
    for (let i = newStart; i < _visibleStartIndex; i++) {
      const node = createMessageNode(_conversation[i], i);
      if (node) frag.appendChild(node);
    }

    const wrap = document.getElementById('loadEarlierWrap');
    if (wrap && wrap.nextSibling) conv.insertBefore(frag, wrap.nextSibling);
    else conv.appendChild(frag);

    _visibleStartIndex = newStart;
    renderLoadEarlierBar(conv);
    conv.scrollTop = prevScrollTop + (conv.scrollHeight - prevScrollHeight);
  }

  function createMessageNode(msg, convIdx) {
    if (!msg) return null;
    if (msg.role === 'user') return buildUserMsgNode(msg, convIdx);
    if (msg.role === 'tool') return buildToolMsgNode(msg, convIdx);
    return buildAiMsgNode(msg, convIdx);
  }

  function redrawConversation(resetWindow = true) {
      const conv = document.getElementById('conversation');
      disconnectEarlierObserver();
      _scrollReadyForObs = false;
      [...conv.children].forEach(el => { if (!el.classList.contains('wi-welcome')) el.remove(); });
      
      if (_conversation.length === 0) {
          _visibleStartIndex = 0;
          document.getElementById('welcomeState').style.display = 'flex';
      } else {
          document.getElementById('welcomeState').style.display = 'none';
          _visibleStartIndex = resetWindow
            ? Math.max(0, _conversation.length - INITIAL_VISIBLE_MSGS)
            : Math.max(0, Math.min(_visibleStartIndex, _conversation.length - 1));

          renderLoadEarlierBar(conv);
          const frag = document.createDocumentFragment();
          for (let i = _visibleStartIndex; i < _conversation.length; i++) {
            const node = createMessageNode(_conversation[i], i);
            if (node) frag.appendChild(node);
          }
          conv.appendChild(frag);
      }
      conv.scrollTop = conv.scrollHeight;
      setTimeout(() => { _scrollReadyForObs = true; }, 120);
      renderChatNav();
      renderAgentPlan();
  }

  function appendIncrementalMessages(newConv) {
    const conv = document.getElementById('conversation');
    const wasNearBottom = (conv.scrollHeight - conv.scrollTop - conv.clientHeight) < 180;
    const loadingBubble = conv.querySelector('.msg-loading');
    const startIdx = _conversation.length;
    _conversation = newConv;

    const frag = document.createDocumentFragment();
    for (let i = startIdx; i < _conversation.length; i++) {
      const node = createMessageNode(_conversation[i], i);
      if (node) frag.appendChild(node);
    }

    if (loadingBubble) conv.insertBefore(frag, loadingBubble);
    else conv.appendChild(frag);

    if (wasNearBottom) conv.scrollTop = conv.scrollHeight;
    renderChatNav();
    renderAgentPlan();
  }

  function renderChatNav() {
      const list = document.getElementById('chatNavList');
      if (!list) return;

      const beats = [];
      _conversation.forEach((m, convIdx) => {
        if (m.role === 'assistant' && m.content && m.content.trim() !== '') {
          beats.push({ msg: m, convIdx });
        }
      });

      if (beats.length === 0) {
          list.innerHTML = `<div class="nav-empty empty-state"><div class="empty-icon">💬</div>No AI messages yet.</div>`;
          return;
      }

      list.innerHTML = beats.map((b, idx) => {
          let plainText = (b.msg.content || '').replace(/<[^>]*>?/gm, '').replace(/[*_#`]/g, '').trim();
          let snippet = plainText.substring(0, 85).replace(/\n/g, ' ');
          if (plainText.length > 85) snippet += '...';
          return `
              <div class="chat-nav-item" onclick="Chatty.scrollToMessage(${b.convIdx})">
                  <div class="chat-nav-time">Beat ${idx + 1} • ${formatTime(b.msg.ts)}</div>
                  <div class="chat-nav-snippet">${escHtml(snippet)}</div>
              </div>
          `;
      }).join('');
  }

  function scrollToMessage(convIdx) {
      const convNode = document.getElementById('conversation');
      if (convIdx < _visibleStartIndex) loadEarlierMessages(Math.max(0, convIdx - 2));
      const targetNode = convNode.querySelector(`.msg-ai[data-conv-idx="${convIdx}"]:not(.msg-loading)`);
      if (targetNode) {
          targetNode.scrollIntoView({ behavior: 'smooth', block: 'start' });
          const bubble = targetNode.querySelector('.msg-bubble');
          if (bubble) {
              const oldTrans = bubble.style.transition, oldBox = bubble.style.boxShadow;
              bubble.style.transition = 'box-shadow 0.3s ease';
              bubble.style.boxShadow = '0 0 0 2px var(--violet), 0 0 20px var(--violet-glow)';
              setTimeout(() => { bubble.style.boxShadow = oldBox; setTimeout(() => { bubble.style.transition = oldTrans; }, 300); }, 1500);
          }
          if (window.innerWidth <= 768) closeFlyouts();
      }
  }

  async function sendMessage() {
    if (_isLoading || _isPolling) return;
    const input = document.getElementById('msgInput');
    let text = input.value.trim();
    if (!text && attachedFiles.length === 0) return;

    if (attachedFiles.length > 0) {
        text += (text ? "\n\n" : "") + attachedFiles.map(f => `=== FILE: ${f.name} ===\n${f.content}\n====================`).join("\n\n");
    }

    input.value = '';
    autoResizeTextarea(input);
    attachedFiles = [];
    renderAttachedFiles();
    document.getElementById('welcomeState').style.display = 'none';

    _isLoading = true;
    setMainButtonLoading(true);

    const ts = Date.now();
    const pendingIdx = _conversation.length;
    const pendingMsg = { id: null, role: 'user', content: text, ts: ts };
    _conversation.push(pendingMsg);

    const userNode = renderUserMsg(pendingMsg, pendingIdx);
    addLoadingBubble();

    try {
      const data = await api({
        action: 'send_message',
        chat_session_id: _chatSessionId,
        message: text,
        settings: _settings
      });

      pendingMsg.id = data.user_msg_id;
      if (userNode && data.user_msg_id) {
        userNode.replaceWith(buildUserMsgNode(pendingMsg, pendingIdx));
      }

      if (_conversation.length === 1 && !_chatSessions.find(x => x.id === _chatSessionId)) {
          const titleRaw = text.replace(/=== FILE:.*?===.*?====================/gs, '').trim();
          _chatSessionTitle = (titleRaw || 'File Upload').substring(0, 40);
          _chatSessions.unshift({ id: _chatSessionId, title: _chatSessionTitle, updated_at: new Date().toISOString() });
          renderChatSessionsList();
      }
      startPolling(_chatSessionId);
    } catch (e) {
      toast('Error: ' + e.message, 'error');
      stopWaitingLocal();
      await loadChat(_chatSessionId, true);
    }
  }

  async function retryMessage(msgId) {
    if (_isLoading || _isPolling) return;
    _isLoading = true;
    setMainButtonLoading(true);
    addLoadingBubble();
    try {
      await api({ action: 'retry_message', chat_session_id: _chatSessionId, msg_id: msgId });
      startPolling(_chatSessionId);
    } catch(e) {
      toast('Retry error: ' + e.message, 'error');
      stopWaitingLocal();
    }
  }

  function setMainButtonLoading(loading) {
    const btn = document.getElementById('btnSendMain');
    const icon = document.getElementById('sendIcon');
    if (!btn || !icon) return;
    if (loading) {
      btn.classList.add('loading'); btn.title = "Stop Waiting / Cancel"; icon.className = "bi bi-stop-fill";
    } else {
      btn.classList.remove('loading'); btn.title = "Send"; icon.className = "bi bi-send-fill";
    }
    btn.disabled = false;
  }

  async function cloneChat(e, sessionId) {
    if (e) e.stopPropagation();
    const targetId = sessionId || _chatSessionId;
    if (!targetId) return;
    toast('Cloning chat...', 'info');
    const newSessionId = generateUUID();
    try {
      let msgs = _conversation, title = _chatSessionTitle;
      if (targetId !== _chatSessionId || !msgs.length) {
        const loaded = await api({ action: 'load_chat', session_id: targetId }, 'GET');
        msgs = loaded.conversation || [];
        const sess = _chatSessions.find(c => c.id === targetId);
        if (sess) title = sess.title;
      }
      if (!msgs.length) { toast('Cannot clone an empty chat', 'error'); return; }
      await api({ action: 'branch_chat', msg_id: msgs[msgs.length - 1].id, old_session_id: targetId, new_session_id: newSessionId });
      try {
        const cleanTitle = (title || 'Chat').replace(/\s*\((?:Copy|Branch)(?:\s*\d+)?\)$/i, '');
        await api({ action: 'rename_chat', session_id: newSessionId, title: cleanTitle + ' (Copy)' });
      } catch (errRename) {}
      toast('Chat cloned!', 'success');
      await loadChatSessions(1);
      await loadChat(newSessionId);
    } catch (err) { toast('Clone failed: ' + err.message, 'error'); }
  }

  async function branchChat(msgId) {
    if (!confirm('Branch a new chat session from this message?')) return;
    const newSessionId = generateUUID();
    try {
        await api({ action: 'branch_chat', msg_id: msgId, old_session_id: _chatSessionId, new_session_id: newSessionId });
        toast('Chat branched!', 'success');
        await loadChatSessions(1);
        await loadChat(newSessionId);
    } catch(e) { toast('Error: ' + e.message, 'error'); }
  }

  async function deleteMsg(msgId) {
    if (!confirm('Permanently delete this message?')) return;
    try {
        await api({ action: 'delete_msg', msg_id: msgId, chat_session_id: _chatSessionId });
        _conversation = _conversation.filter(m => String(m.id) !== String(msgId));
        stopWaitingLocal();
        redrawConversation(false);
        toast('Message deleted', 'info');
    } catch(e) { toast('Error: ' + e.message, 'error'); }
  }

  // ── Download Export & Delivery Cards + Mini-Graph Modal ──────────────────
  async function downloadChat() {
    if (_conversation.length === 0) { toast('Chat is empty', 'error'); return; }
    try {
      const data = await api({ action: 'export_chat', chat_session_id: _chatSessionId }, 'GET');
      const blob = new Blob([data.export_text], { type: 'text/plain;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = `chatty_export_${_chatSessionId}.txt`; a.click();
      setTimeout(() => URL.revokeObjectURL(url), 1500);
      toast('Chat downloaded', 'success');
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  async function triggerDownload(btn) {
    const url = btn.getAttribute('data-url');
    const payloadRaw = btn.getAttribute('data-payload');
    const filename = btn.getAttribute('data-filename') || 'download';
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Downloading...';
    try {
      let res;
      if (payloadRaw && payloadRaw !== 'null') {
        res = await fetch('/chatty_download.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payloadRaw });
      } else if (url) {
        res = await fetch(url, { method: 'GET' });
      } else throw new Error('No download source provided.');
      if (!res.ok) throw new Error(await res.text() || ('HTTP ' + res.status));
      const blob = await res.blob();
      const blobUrl = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.style.display = 'none'; a.href = blobUrl; a.download = filename;
      document.body.appendChild(a); a.click();
      setTimeout(() => { URL.revokeObjectURL(blobUrl); a.remove(); }, 2000);
      toast('Download complete: ' + filename, 'success');
    } catch (e) {
      toast('Download failed: ' + e.message, 'error');
    } finally {
      btn.disabled = false; btn.innerHTML = origHtml;
    }
  }

  function openMiniGraphModal(btn) {
    const url = btn.getAttribute('data-url');
    const title = btn.getAttribute('data-title') || 'Mini Graph';
    if (!url) return;
    const modal = document.getElementById('miniGraphModal');
    const iframe = document.getElementById('miniGraphIframe');
    const titleEl = document.getElementById('miniGraphModalTitle');
    const extLink = document.getElementById('miniGraphNewTabLink');
    if (titleEl) titleEl.innerHTML = `<i class="bi bi-diagram-3-fill"></i> ${escHtml(title)}`;
    if (extLink) extLink.href = url;
    if (iframe) iframe.src = url;
    if (modal) modal.classList.add('open');
  }

  function closeMiniGraphModal() {
    const modal = document.getElementById('miniGraphModal');
    const iframe = document.getElementById('miniGraphIframe');
    if (modal) modal.classList.remove('open');
    if (iframe) iframe.src = 'about:blank';
  }

  function loadInlineGallery(placeholderEl) {
    const wrap = placeholderEl.closest('.inline-gallery-frame-wrap');
    if (!wrap) return;
    const url = wrap.getAttribute('data-url');
    if (!url) return;
    const card = wrap.closest('.inline-gallery-card');
    const unloadBtn = card ? card.querySelector('.inline-gallery-unload-btn') : null;
    if (unloadBtn) unloadBtn.style.display = 'flex';
    wrap.innerHTML = `<iframe src="${escAttr(url)}" loading="lazy" allowfullscreen style="width:100%;height:100%;border:none;background:var(--bg);display:block;"></iframe>`;
  }

  function unloadInlineGallery(btn) {
    const card = btn.closest('.inline-gallery-card');
    if (!card) return;
    const wrap = card.querySelector('.inline-gallery-frame-wrap');
    if (!wrap) return;
    const meta = wrap.getAttribute('data-meta') || '';
    btn.style.display = 'none';
    wrap.innerHTML = `
      <div class="inline-gallery-placeholder" onclick="Chatty.loadInlineGallery(this)">
        <i class="bi bi-collection-play" style="font-size:28px;color:var(--text-dim);"></i>
        <div class="inline-gallery-placeholder-title">Tap to load gallery</div>
        ${meta ? `<div class="inline-gallery-placeholder-sub">${escHtml(meta)}</div>` : ''}
      </div>
    `;
  }

  function formatBytes(b) {
    if (b === null || b === undefined) return '';
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(1) + ' MB';
  }

  function getDownloadIcon(filename, mime) {
    const f = (filename || '').toLowerCase(), m = (mime || '').toLowerCase();
    if (f.endsWith('.pdf') || m.includes('pdf')) return 'bi-file-earmark-pdf';
    if (f.endsWith('.mp4') || f.endsWith('.webm') || f.endsWith('.mov') || m.startsWith('video/')) return 'bi-film';
    if (f.endsWith('.wav') || f.endsWith('.mp3') || f.endsWith('.ogg') || m.startsWith('audio/')) return 'bi-music-note-beamed';
    if (f.endsWith('.jpg') || f.endsWith('.jpeg') || f.endsWith('.png') || f.endsWith('.webp') || m.startsWith('image/')) return 'bi-image';
    if (f.endsWith('.zip') || m.includes('zip')) return 'bi-file-earmark-zip';
    return 'bi-file-earmark-text';
  }

  // ── File Attachments ──────────────────────────────────────────────────
  function attachFile(file) {
      if (file.size > 5 * 1024 * 1024) { toast(`File ${file.name} is too large. Max 5MB.`, 'error'); return; }
      const reader = new FileReader();
      reader.onload = (e) => { attachedFiles.push({ name: file.name, content: e.target.result }); renderAttachedFiles(); };
      reader.onerror = () => toast(`Failed to read ${file.name}`, 'error');
      reader.readAsText(file);
  }

  function renderAttachedFiles() {
      const container = document.getElementById('attachedFilesContainer');
      if (attachedFiles.length === 0) { container.style.display = 'none'; return; }
      container.style.display = 'flex';
      container.innerHTML = attachedFiles.map((f, i) => `
          <div class="file-chip">
              <i class="bi bi-file-text"></i> ${escHtml(f.name)}
              <button onclick="Chatty.removeFile(${i})"><i class="bi bi-x"></i></button>
          </div>
      `).join('');
  }

  function removeFile(i) { attachedFiles.splice(i, 1); renderAttachedFiles(); }

  // ── Rendering ────────────────────────────────────────────────────────────
  function getActionHtml(msg) {
    if (!msg.id) return '';
    return `
      <span style="margin-left:auto; display:flex; align-items:center; gap: 4px;">
        <button onclick="Chatty.copyMsg(this)" data-content="${escAttr(msg.content || '')}" class="msg-action-btn" title="Copy text">
          <i class="bi bi-clipboard"></i>
        </button>
        ${msg.role === 'user' ? `
        <button onclick="Chatty.retryMessage('${msg.id}')" class="msg-action-btn" title="Regenerate / Send again">
          <i class="bi bi-arrow-clockwise"></i>
        </button>` : ''}
        <button onclick="Chatty.branchChat('${msg.id}')" class="msg-action-btn" title="Branch from here">
          <i class="bi bi-diagram-2"></i>
        </button>
        <div style="width:1px; height:12px; background:var(--border-glow); margin:0 6px;"></div>
        <button onclick="Chatty.deleteMsg('${msg.id}')" class="msg-action-btn delete-btn" title="Delete message">
          <i class="bi bi-trash"></i>
        </button>
      </span>
    `;
  }

  function buildUserMsgNode(msg, convIdx) {
    const rendered = renderUserContent(msg.display_content || msg.content || '');
    const msgNode = document.createElement('div');
    msgNode.className = 'msg msg-user';
    if (convIdx !== undefined) msgNode.setAttribute('data-conv-idx', String(convIdx));
    msgNode.innerHTML = `
      <div class="msg-avatar user-av">U</div>
      <div class="msg-bubble">
        <div class="msg-bubble-meta">
           <span class="msg-timestamp">${formatTime(msg.ts)}</span>
           ${getActionHtml(msg)}
        </div>
        ${rendered}
      </div>
    `;
    return msgNode;
  }

  function renderUserMsg(msg, convIdx) {
    const conv = document.getElementById('conversation');
    const msgNode = buildUserMsgNode(msg, convIdx);
    conv.appendChild(msgNode);
    conv.scrollTop = conv.scrollHeight;
    return msgNode;
  }

  function renderUserContent(text) {
    let html = escHtml(text);
    html = html.replace(/=== FILE: (.*?) ===[\s\S]*?====================/g, '<div class="file-chip" style="margin: 4px 0;"><i class="bi bi-file-text"></i> $1 (attached)</div>');
    const codeBlocks = [];
    html = html.replace(/```([\s\S]*?)```/g, function(m, p1) {
        const placeholder = `__USER_CODEBLOCK_${codeBlocks.length}__`;
        codeBlocks.push(p1);
        return placeholder;
    });
    html = html.replace(/`([^`\n]+)`/g, '<code style="background:var(--bg);padding:2px 4px;border-radius:4px;">$1</code>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong style="color:var(--text-bright)">$1</strong>');
    html = html.replace(/\n/g, '<br>');
    html = html.replace(/__USER_CODEBLOCK_(\d+)__/g, function(m, idx) {
        return '<div class="code-block-wrapper">' +
               '<button class="code-copy-btn" onclick="Chatty.copyCode(this)" title="Copy Code"><i class="bi bi-clipboard"></i> Copy</button>' +
               '<pre><code>' + codeBlocks[idx] + '</code></pre></div>';
    });
    return `<div class="user-section-body">${html}</div>`;
  }

  function buildAiMsgNode(msg, convIdx) {
    const msgNode = document.createElement('div');
    msgNode.className = 'msg msg-ai';
    if (convIdx !== undefined) msgNode.setAttribute('data-conv-idx', String(convIdx));
    const hasProse = !!(msg.content && msg.content.trim() !== '');
    if (hasProse) msgNode.setAttribute('data-nav-beat', '1');

    const rendered = hasProse ? renderAiContent(msg.content) : '';
    let toolCallsHtml = '';
    if (Array.isArray(msg.tool_calls) && msg.tool_calls.length > 0) {
      toolCallsHtml = `<div class="tool-calls-list">` + msg.tool_calls.map(tc => {
        const fnName = tc.function?.name || 'tool';
        let prettyArgs = tc.function?.arguments || '{}';
        try { prettyArgs = JSON.stringify(JSON.parse(prettyArgs), null, 2); } catch (e) {}
        return `
          <details class="tool-card">
            <summary>
              <i class="bi bi-lightning-charge-fill" style="color:var(--violet);"></i>
              <span>Calling <span class="tool-card-name">${escHtml(fnName)}</span></span>
              <span class="tool-card-status ok">call</span>
            </summary>
            <div class="tool-card-body">${escHtml(prettyArgs)}</div>
          </details>
        `;
      }).join('') + `</div>`;
    }

    msgNode.innerHTML = `
      <div class="msg-avatar ai-av">AI</div>
      <div class="msg-bubble" style="max-width:calc(100% - 56px);">
        <div class="msg-bubble-meta">
          <span class="msg-protocol-badge">${msg.tool_calls && msg.tool_calls.length ? 'Agent Step' : 'Chatty'}</span>
          <span class="msg-timestamp">${formatTime(msg.ts)}</span>
          ${getActionHtml(msg)}
        </div>
        ${rendered}
        ${toolCallsHtml}
      </div>
    `;
    return msgNode;
  }

  function buildToolMsgNode(msg, convIdx) {
    const msgNode = document.createElement('div');
    msgNode.className = 'msg msg-tool';
    if (convIdx !== undefined) msgNode.setAttribute('data-conv-idx', String(convIdx));

    let parsed = null;
    try { parsed = JSON.parse(msg.content || '{}'); } catch (e) {}
    const isOk = parsed ? (parsed.ok !== false && (!parsed.result || parsed.result.ok !== false)) : true;
    const prettyOut = parsed ? JSON.stringify(parsed, null, 2) : (msg.content || '');
    const tName = msg.tool_name || 'tool';

    const dlItem = parsed ? (parsed.download_item || (parsed.result && parsed.result.download_item) || null) : null;
    let dlHtml = '';
    if (dlItem && (dlItem.url || dlItem.post_payload)) {
      const iconCls = getDownloadIcon(dlItem.filename, dlItem.mime);
      const metaParts = [];
      if (dlItem.filename) metaParts.push(dlItem.filename);
      if (typeof dlItem.size_bytes === 'number') metaParts.push(formatBytes(dlItem.size_bytes));
      else if (dlItem.persisted === false) metaParts.push('On-the-fly');
      dlHtml = `
        <div class="dl-card">
          <div class="dl-card-icon"><i class="bi ${iconCls}"></i></div>
          <div class="dl-card-info">
            <div class="dl-card-title">${escHtml(dlItem.label || dlItem.filename || 'File Download')}</div>
            <div class="dl-card-meta">${escHtml(metaParts.join(' • '))}</div>
          </div>
          <button type="button" class="dl-card-btn" data-url="${escAttr(dlItem.url || '')}" data-payload="${escAttr(JSON.stringify(dlItem.post_payload || null))}" data-filename="${escAttr(dlItem.filename || 'download')}" onclick="Chatty.triggerDownload(this)"><i class="bi bi-download"></i> Download</button>
        </div>
      `;
    }

    const graphItem = parsed ? (parsed.graph_item || (parsed.result && parsed.result.graph_item) || null) : null;
    let graphHtml = '';
    if (graphItem && graphItem.url) {
      const gMeta = [(graphItem.graph || 'kg').toUpperCase() + ' #' + graphItem.node_id, graphItem.node_type || '', (graphItem.hops || 1) + (Number(graphItem.hops || 1) === 1 ? ' hop' : ' hops')].filter(Boolean).join(' • ');
      graphHtml = `
        <div class="dl-card graph-card">
          <div class="dl-card-icon"><i class="bi bi-diagram-3-fill"></i></div>
          <div class="dl-card-info">
            <div class="dl-card-title">${escHtml(graphItem.label || ('Node #' + graphItem.node_id))}</div>
            <div class="dl-card-meta">${escHtml(gMeta)}</div>
          </div>
          <button type="button" class="dl-card-btn" data-url="${escAttr(graphItem.url)}" data-title="${escAttr(graphItem.label || ('Mini Graph #' + graphItem.node_id))}" onclick="Chatty.openMiniGraphModal(this)">
            <i class="bi bi-diagram-2-fill"></i> Open Graph
          </button>
        </div>
      `;
    }

    const galleryItem = parsed ? (parsed.gallery_item || (parsed.result && parsed.result.gallery_item) || null) : null;
    let galleryHtml = '';
    if (galleryItem && galleryItem.url) {
      const galMeta = [
        galleryItem.frame_count !== undefined ? (galleryItem.frame_count + ' frames') : '',
        galleryItem.note ? galleryItem.note : ''
      ].filter(Boolean).join(' • ');
      galleryHtml = `
        <div class="inline-gallery-card">
          <div class="inline-gallery-head">
            <i class="bi bi-images" style="color:var(--amber);"></i>
            <div class="inline-gallery-title">
              ${escHtml(galleryItem.label || ('Map Run #' + galleryItem.map_run_id))}
              ${galMeta ? `<div class="inline-gallery-meta">${escHtml(galMeta)}</div>` : ''}
            </div>
            <button type="button" class="btn-icon-sm inline-gallery-unload-btn" style="display:none;" onclick="Chatty.unloadInlineGallery(this)" title="Collapse gallery">
              <i class="bi bi-x-lg"></i>
            </button>
            <button type="button" class="btn-icon-sm" data-url="${escAttr(galleryItem.full_url || galleryItem.url)}" data-title="${escAttr(galleryItem.label || ('Map Run #' + galleryItem.map_run_id))}" onclick="Chatty.openMiniGraphModal(this)" title="Open in large modal">
              <i class="bi bi-arrows-fullscreen"></i>
            </button>
          </div>
          <div class="inline-gallery-frame-wrap" data-url="${escAttr(galleryItem.url)}" data-title="${escAttr(galleryItem.label || '')}" data-meta="${escAttr(galMeta)}">
            <div class="inline-gallery-placeholder" onclick="Chatty.loadInlineGallery(this)">
              <i class="bi bi-collection-play" style="font-size:28px;color:var(--text-dim);"></i>
              <div class="inline-gallery-placeholder-title">Tap to load gallery</div>
              ${galMeta ? `<div class="inline-gallery-placeholder-sub">${escHtml(galMeta)}</div>` : ''}
            </div>
          </div>
        </div>
      `;
    }

    msgNode.innerHTML = `
      <div class="msg-avatar tool-av"><i class="bi bi-wrench-adjustable"></i></div>
      <div style="flex:1; min-width:0; max-width:calc(100% - 56px);">
        <details class="tool-card">
          <summary>
            <i class="bi ${isOk ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'}" style="color:${isOk ? 'var(--green)' : 'var(--red)'};"></i>
            <span>Result: <span class="tool-card-name">${escHtml(tName)}</span></span>
            <span class="tool-card-status ${isOk ? 'ok' : 'err'}">${isOk ? 'ok' : 'error'}</span>
          </summary>
          <div class="tool-card-body">${escHtml(prettyOut)}</div>
        </details>
        ${dlHtml}
        ${graphHtml}
        ${galleryHtml}
      </div>
    `;
    return msgNode;
  }

  function renderAiContent(text) {
    let html = escHtml(text);
    const codeBlocks = [];
    html = html.replace(/```([\s\S]*?)```/g, function(m, p1) {
        const placeholder = `__CODEBLOCK_${codeBlocks.length}__`;
        codeBlocks.push(p1);
        return placeholder;
    });
    html = html.replace(/`([^`\n]+)`/g, '<code style="background:var(--bg);padding:2px 4px;border-radius:4px;">$1</code>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong style="color:var(--text-bright)">$1</strong>');
    html = html.replace(/^(#{1,6})\s+(.+)$/gm, '<div style="font-family:var(--mono);color:var(--violet);margin:10px 0 6px;font-weight:bold;">$2</div>');
    html = html.replace(/^[•\-]\s+(.+)$/gm, '<div style="margin-left: 10px; border-left: 2px solid var(--violet); padding-left: 8px;">$1</div>');
    html = html.replace(/\n/g, '<br>');
    html = html.replace(/__CODEBLOCK_(\d+)__/g, function(m, idx) {
        return '<div class="code-block-wrapper">' +
               '<button class="code-copy-btn" onclick="Chatty.copyCode(this)" title="Copy Code"><i class="bi bi-clipboard"></i> Copy</button>' +
               '<pre><code>' + codeBlocks[idx] + '</code></pre></div>';
    });
    return `<div class="ai-section-body">${html}</div>`;
  }

  function addLoadingBubble() {
    let msgNode = document.querySelector('.msg-loading');
    if (msgNode) return msgNode;
    const conv = document.getElementById('conversation');
    msgNode = document.createElement('div');
    msgNode.className = 'msg msg-ai msg-loading';
    msgNode.innerHTML = `
      <div class="msg-avatar ai-av">AI</div>
      <div class="msg-bubble">
        <div class="typing-dots"><span></span><span></span><span></span></div>
        <button class="bubble-stop-btn" onclick="Chatty.stopWaiting()" title="Cancel generation">
          <i class="bi bi-x-circle"></i> Stop
        </button>
      </div>`;
    conv.appendChild(msgNode);
    conv.scrollTop = conv.scrollHeight;
    return msgNode;
  }

  // ── Chat Sessions ────────────────────────────────────────────────────
  async function loadChatSessions(page) {
    page = page || _chatSessionsPg.page || 1;
    try {
      const data = await api({ action: 'list_chat_sessions', page, limit: _chatSessionsPg.limit }, 'GET');
      _chatSessions = data.chat_sessions || [];
      _chatSessionsPg = { page: data.page || page, limit: data.limit || _chatSessionsPg.limit, total_pages: data.total_pages || 1 };
      renderChatSessionsList();
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }


  function renderChatSessionsList() {
    const list = document.getElementById('chatSessionsList');
    if (_chatSessions.length === 0) {
      list.innerHTML = `<div class="empty-state"><div class="empty-icon">💬</div>No past chats</div>`;
      renderPager('chatSessionsList', _chatSessionsPg);
      return;
    }
    list.innerHTML = _chatSessions.map(c => `
      <div class="delta-item ${c.id === _chatSessionId ? 'active-chat' : ''}" onclick="Chatty.loadChat('${c.id}')">
        <div class="delta-date">${new Date(c.updated_at).toLocaleDateString()}</div>
        <div class="delta-topic">${escHtml(c.title || 'Chat')}</div>
        <button class="item-delete-btn" style="right: 50px;" onclick="Chatty.cloneChat(event, '${c.id}')" title="Clone Chat Thread">
          <i class="bi bi-copy"></i>
        </button>
        <button class="item-delete-btn" style="right: 28px;" onclick="Chatty.openRenameChatModal(event, '${c.id}')" title="Rename Session">
          <i class="bi bi-pencil"></i>
        </button>
        <button class="item-delete-btn" style="right: 6px;" onclick="Chatty.deleteChat(event, '${c.id}')" title="Delete Session">
          <i class="bi bi-trash"></i>
        </button>
      </div>`).join('');
    renderPager('chatSessionsList', _chatSessionsPg);
  }

  function openRenameChatModal(e, id, legacyTitle) {
    e.stopPropagation();
    const session = _chatSessions.find(c => String(c.id) === String(id));
    let finalTitle = '';
    if (session && session.title) {
      finalTitle = session.title;
    } else if (legacyTitle && legacyTitle !== 'undefined') {
      finalTitle = legacyTitle;
    }

    document.getElementById('renameChatId').value = id || '';
    document.getElementById('renameChatTitle').value = finalTitle;
    document.getElementById('renameChatModal').classList.add('open');
  }

  async function saveRenameChat() {
    const id = document.getElementById('renameChatId').value;
    const title = document.getElementById('renameChatTitle').value.trim();
    if (!id || !title) return;
    try {
      await api({ action: 'rename_chat', session_id: id, title });
      const c = _chatSessions.find(x => x.id === id);
      if (c) c.title = title;
      if (_chatSessionId === id) _chatSessionTitle = title;
      renderChatSessionsList();
      closeModal('renameChatModal');
      toast('Session renamed', 'success');
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  async function loadChat(id, silent = false) {
    if (!silent && id === _chatSessionId && _conversation.length > 0) return;
    try {
      const data = await api({ action: 'load_chat', session_id: id }, 'GET');

      if (silent && _chatSessionId === id && data.conversation) {
        const planChanged = JSON.stringify(data.plan || null) !== JSON.stringify(_plan || null);
        if (data.conversation.length === _conversation.length && !planChanged && data.is_generating) {
          return;
        }
        if (data.conversation.length > _conversation.length &&
            (_conversation.length === 0 || (data.conversation[0]?.id === _conversation[0]?.id))) {
          if (data.settings && data.settings.audience_level && data.settings.audience_level !== _settings.audience_level) {
            _settings.audience_level = data.settings.audience_level;
            syncAgentModeUI();
          }
          _plan = data.plan || null;
          appendIncrementalMessages(data.conversation);
          if (data.is_generating) {
            addLoadingBubble();
          } else {
            stopWaitingLocal();
          }
          if (_isChattyVisible) markAllAsRead();
          else checkUnreadGlobal();
          return;
        }
      }

      _chatSessionId = id;
      const sess = _chatSessions.find(c => c.id === id);
      _chatSessionTitle = sess ? sess.title : 'Loaded Session';
      _conversation = data.conversation || [];
      _plan = data.plan || null;

      if (data.settings) {
        _settings = Object.assign(_settings, data.settings);
        ensureModelOption(_settings.model || 'openai');
        document.getElementById('setSystemPrompt').value = _settings.system_prompt || '';
        syncAgentModeUI();
      }

      redrawConversation(!silent);

      const isActivelyGenerating = !!data.is_generating;
      const lastMsg = _conversation[_conversation.length - 1];
      const isRecent = lastMsg && (Date.now() - (lastMsg.ts || 0) < 60 * 60 * 1000);

      if (_isPolling && silent) {
        if (isActivelyGenerating) {
          addLoadingBubble();
        } else {
          stopWaitingLocal();
        }
      }

      if (_isChattyVisible) {
        markAllAsRead();
      } else {
        checkUnreadGlobal();
      }

      renderChatSessionsList();
      if (!silent) closeFlyouts();
      if (!silent) toast('Chat loaded', 'info');

      if (!silent && _conversation.length > 0) {
        if (isActivelyGenerating && isRecent) {
          addLoadingBubble();
          _isLoading = true;
          setMainButtonLoading(true);
          startPolling(_chatSessionId);
        } else {
          stopWaitingLocal();
        }
      }
    } catch (e) {
      if (!silent) toast('Error: ' + e.message, 'error');
    }
  }

  async function deleteChat(e, id) {
    e.stopPropagation();
    if (!confirm('Permanently delete this chat?')) return;
    try {
      await api({ action: 'delete_chat', session_id: id });
      _chatSessions = _chatSessions.filter(c => c.id !== id);
      if (_chatSessionId === id) clearConversation(true);
      else renderChatSessionsList();
      toast('Chat deleted', 'success');
    } catch (e) {
      toast('Error: ' + e.message, 'error');
    }
  }

  // ── Settings ─────────────────────────────────────────────────────────
  async function saveSettings() {
    _settings.model = document.getElementById('setModel').value;
    _settings.system_prompt = document.getElementById('setSystemPrompt').value.trim();
    _settings.mute_notifications = document.getElementById('setMuteNotifs').checked;
    _settings.agent_mode = document.getElementById('setAgentMode').checked;
    _settings.tool_protocol = document.getElementById('setToolProtocol').value || 'auto';
    _settings.tool_profile = document.getElementById('setToolProfile').value || 'full';
    _settings.tool_loading = document.getElementById('setToolLoading')?.value || 'manifest';
    _settings.audience_level = document.getElementById('setAudienceLevel')?.value || 'creator';
    const lmEl = document.getElementById('setLandingMode');
    if (lmEl) _settings.landing_mode = lmEl.value || _settings.landing_mode || 'studio';
    _settings.max_steps = Math.max(1, Math.min(200, parseInt(document.getElementById('setMaxSteps').value, 10) || 15));
    _settings.max_seconds = Math.max(10, Math.min(3600, parseInt(document.getElementById('setMaxSeconds').value, 10) || 300));
    _muteNotifs = _settings.mute_notifications;
    syncAgentModeUI();

    try {
      await api({ action: 'save_settings', chat_session_id: _chatSessionId, settings: _settings });
      toast('Settings saved', 'success');

      if (_muteNotifs && window.self !== window.top) {
        window.parent.postMessage({ type: 'CHATTY_UNREAD', count: 0 }, '*');
      }
    } catch (e) {
      toast('Error saving settings', 'error');
    }
  }

  // ── Conversation management ──────────────────────────────────────────
  function clearConversation(force) {
    if (!force && _conversation.length > 0 &&
        !confirm('Start a new blank chat? Your current chat will be saved in the "Chats" tab.')) return;

    stopWaitingLocal();

    _conversation = [];
    _visibleStartIndex = 0;
    _plan = null;
    _chatSessionId = generateUUID();
    _chatSessionTitle = 'New Chat';
    redrawConversation(true);
    setLeftTab('chats');
    renderChatSessionsList();
    toast('New blank chat started', 'info');
  }

  // ── Flyouts ──────────────────────────────────────────────────────────
  function toggleFlyout(side) {
    const openingLeft  = side === 'left';
    const openingRight = side === 'right';
    const leftEl       = document.getElementById('flyoutLeft');
    const rightEl      = document.getElementById('flyoutRight');
    const backdrop     = document.getElementById('flyoutBackdrop');
    const hLeft        = document.getElementById('hamburgerLeft');
    const hRight       = document.getElementById('hamburgerRight');

    const leftOpen  = leftEl.classList.contains('open');
    const rightOpen = rightEl.classList.contains('open');

    if ((openingLeft && leftOpen) || (openingRight && rightOpen)) { closeFlyouts(); return; }

    leftEl.classList.remove('open');
    rightEl.classList.remove('open');
    hLeft.classList.remove('open');
    hRight.classList.remove('open');

    if (openingLeft)  { leftEl.classList.add('open');  hLeft.classList.add('open'); }
    if (openingRight) { rightEl.classList.add('open'); hRight.classList.add('open'); }
    backdrop.classList.add('visible');
  }

  function closeFlyouts() {
    document.getElementById('flyoutLeft').classList.remove('open');
    document.getElementById('flyoutRight').classList.remove('open');
    document.getElementById('flyoutBackdrop').classList.remove('visible');
    document.getElementById('hamburgerLeft').classList.remove('open');
    document.getElementById('hamburgerRight').classList.remove('open');
  }

  function setLeftTab(tab) {
    document.querySelectorAll('.left-tab').forEach(t => t.classList.toggle('active', t.dataset.ltab === tab));
    document.querySelectorAll('.left-tab-content').forEach(c => c.classList.toggle('active', c.id === `ltab-${tab}`));
  }

  // ── Utilities ────────────────────────────────────────────────────────
  function copyMsg(btn) {
    const text = btn.getAttribute('data-content');
    navigator.clipboard?.writeText(text).then(() => toast('Copied', 'success', 1500)).catch(() => {});
  }

  function copyCode(btn) {
    const codeEl = btn.parentElement.querySelector('code');
    if (!codeEl) return;
    const text = codeEl.textContent;
    navigator.clipboard?.writeText(text).then(() => {
      const oldHtml = btn.innerHTML;
      btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
      btn.style.color = 'var(--green)';
      btn.style.borderColor = 'var(--green)';
      setTimeout(() => {
        btn.innerHTML = oldHtml;
        btn.style.color = '';
        btn.style.borderColor = '';
      }, 2000);
    }).catch(() => toast('Copy failed', 'error'));
  }

  function toggleTheme() {
    const cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    const next = (cur === 'dark') ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    try { localStorage.setItem('spw_theme', next); } catch(e) {}
    const themeIcon = document.getElementById('themeIcon');
    if (themeIcon) themeIcon.textContent = next === 'dark' ? '☀️' : '🌙';
  }

  function closeModal(id) {
    document.getElementById(id).classList.remove('open');
    if (id === 'sageSettingsModal') {
      const f = document.getElementById('sageSettingsIframe');
      if (f) f.src = 'about:blank';
    }
    if (id === 'updaterModal' && _updaterPollTimer) {
      clearInterval(_updaterPollTimer);
      _updaterPollTimer = null;
    }
  }

  function toast(msg, type, duration) {
    type = type || 'info';
    duration = duration || 2800;
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    const icons = { success: '✓', error: '✕', info: '💬' };
    el.innerHTML = `<span>${icons[type]||'💬'}</span> ${escHtml(msg)}`;
    el.onclick = () => { el.classList.add('out'); setTimeout(()=>el.remove(), 250); };
    document.getElementById('toastContainer').appendChild(el);
    setTimeout(() => { el.classList.add('out'); setTimeout(()=>el.remove(), 250); }, duration);
  }



  
  
  
  
  
 // ── SAGE TOOLS OVERLAY ─────────────────────────────────────

const SAGE_OVERLAY_STORAGE_KEY = 'chatty_sage_overlay_open_v1';
const SAGE_IFRAME_LOCATION_KEY = 'chatty_sage_iframe_location_v1';
const SAGE_OVERLAY_URL = '/sage.php?no_header=1&embed_tabs=1';

let _sageOverlayTapTimer = null;
let _sageIframeLocationWatcher = null;
let _activeSageTab = sageStorageGet('sage_active_tab') || 'shortcuts';

function sageStorageGet(key) {
    try { return localStorage.getItem(key); } catch (e) { return null; }
}
function sageStorageSet(key, value) {
    try { localStorage.setItem(key, value); } catch (e) {}
}
function sageStorageRemove(key) {
    try { localStorage.removeItem(key); } catch (e) {}
}

function getSageIframeLocation() {
    const iframe = document.getElementById('sageToolsIframe');
    if (!iframe) return null;
    try {
        const url = new URL(iframe.contentWindow.location.href);
        if (url.origin !== window.location.origin) return null;
        return url.pathname + url.search + url.hash;
    } catch (e) {
        return null;
    }
}

function isIframeOnSageDashboard() {
    const loc = getSageIframeLocation();
    if (!loc) return false;
    try {
        const url = new URL(loc, window.location.origin);
        return url.pathname === '/sage.php';
    } catch (e) {
        return false;
    }
}

function saveSageIframeLocation() {
    const overlay = document.getElementById('sageToolsOverlay');
    if (!overlay || overlay.style.display !== 'flex') return;
    const location = getSageIframeLocation();
    if (location) sageStorageSet(SAGE_IFRAME_LOCATION_KEY, location);
}

function startSageIframeLocationWatcher() {
    if (_sageIframeLocationWatcher !== null) return;
    _sageIframeLocationWatcher = setInterval(saveSageIframeLocation, 500);
}

function stopSageIframeLocationWatcher() {
    if (_sageIframeLocationWatcher !== null) {
        clearInterval(_sageIframeLocationWatcher);
        _sageIframeLocationWatcher = null;
    }
}

function getStoredSageLocation() {
    const stored = sageStorageGet(SAGE_IFRAME_LOCATION_KEY);
    if (!stored) return SAGE_OVERLAY_URL;
    try {
        const url = new URL(stored, window.location.origin);
        if (url.origin !== window.location.origin) return SAGE_OVERLAY_URL;
        if (url.pathname === '/sage.php' && !url.searchParams.has('embed_tabs')) {
            url.searchParams.set('embed_tabs', '1');
        }
        return url.pathname + url.search + url.hash;
    } catch (e) {
        return SAGE_OVERLAY_URL;
    }
}

function syncHeaderSageTabUI() {
    const overlay = document.getElementById('sageToolsOverlay');
    const isOpen = !!(overlay && overlay.style.display === 'flex');
    document.querySelectorAll('.sage-nav-btn[data-sage-tab]').forEach(btn => {
        btn.classList.toggle('active', isOpen && btn.dataset.sageTab === _activeSageTab);
    });
    const dashBtn = document.getElementById('btnSageDashboard');
    if (dashBtn) dashBtn.classList.toggle('active', isOpen && _activeSageTab === 'shortcuts');
}

function renderHeaderCustomTabs(tabs) {
    const wrap = document.getElementById('sageCustomTabsWrap');
    if (!wrap) return;
    wrap.innerHTML = (tabs || []).map(t =>
        `<button class="sage-nav-btn" data-sage-tab="${escAttr(t.tab)}" onclick="Chatty.openSageTab('${escAttr(t.tab)}')" title="${escAttr(t.label || 'Tab')}">${escHtml(t.icon || '🗂')}</button>`
    ).join('');
    syncHeaderSageTabUI();
}

function resetSageIframe(tab = 'shortcuts') {
    const iframe = document.getElementById('sageToolsIframe');
    if (!iframe) return;
    _activeSageTab = tab;
    sageStorageSet('sage_active_tab', tab);
    const cleanUrl = SAGE_OVERLAY_URL + '#tab=' + encodeURIComponent(tab);
    const sep = SAGE_OVERLAY_URL.includes('?') ? '&' : '?';
    iframe.src = SAGE_OVERLAY_URL + sep + '_r=' + Date.now() + '#tab=' + encodeURIComponent(tab);
    sageStorageSet(SAGE_IFRAME_LOCATION_KEY, cleanUrl);
    syncHeaderSageTabUI();
}

function setSageOverlayOpen(isOpen, restoreLocation = null) {
    const overlay = document.getElementById('sageToolsOverlay');
    const iframe = document.getElementById('sageToolsIframe');
    const btn = document.getElementById('btnSageOverlay');
    const dashBtn = document.getElementById('btnSageDashboard');
    if (!overlay || !iframe) return;

    if (isOpen) {
        iframe.src = restoreLocation || SAGE_OVERLAY_URL;
        overlay.style.display = 'flex';
        if (btn) btn.classList.add('active');
        if (dashBtn) dashBtn.classList.toggle('active', _activeSageTab === 'shortcuts');
        sageStorageSet(SAGE_OVERLAY_STORAGE_KEY, '1');
        startSageIframeLocationWatcher();
    } else {
        overlay.style.display = 'none';
        if (btn) btn.classList.remove('active');
        if (dashBtn) dashBtn.classList.remove('active');
        sageStorageRemove(SAGE_OVERLAY_STORAGE_KEY);
        sageStorageRemove(SAGE_IFRAME_LOCATION_KEY);
        stopSageIframeLocationWatcher();
    }
    syncHeaderSageTabUI();
}

function openSageTab(tab) {
    const overlay = document.getElementById('sageToolsOverlay');
    const iframe = document.getElementById('sageToolsIframe');
    if (!overlay || !iframe) return;

    const isOpen = (overlay.style.display === 'flex');
    const onSage = isIframeOnSageDashboard();

    // Tapping the already active SAGE tab while viewing sage.php returns to Chatty
    if (isOpen && onSage && _activeSageTab === tab) {
        setSageOverlayOpen(false);
        return;
    }

    _activeSageTab = tab;
    sageStorageSet('sage_active_tab', tab);

    if (!isOpen) {
        setSageOverlayOpen(true, SAGE_OVERLAY_URL + '#tab=' + encodeURIComponent(tab));
        return;
    }

    if (onSage && iframe.contentWindow) {
        iframe.contentWindow.postMessage({ type: 'SAGE_SWITCH_TAB', tab }, '*');
    } else {
        resetSageIframe(tab);
    }
    syncHeaderSageTabUI();
}

function openSageDashboard() {
    openSageTab('shortcuts');
}

function openSageSettingsModal() {
    closeFlyouts();
    const modal = document.getElementById('sageSettingsModal');
    const iframe = document.getElementById('sageSettingsIframe');
    if (!modal || !iframe) return;
    iframe.src = '/sage.php?no_header=1&embed_tabs=1&only_tab=settings&_=' + Date.now();
    modal.classList.add('open');
}

function toggleSageOverlay() {
    if (_sageOverlayTapTimer !== null) {
        clearTimeout(_sageOverlayTapTimer);
        _sageOverlayTapTimer = null;
    }
    const overlay = document.getElementById('sageToolsOverlay');
    if (!overlay) return;
    setSageOverlayOpen(overlay.style.display !== 'flex');
}

function handleSageOverlayTap() {
    const overlay = document.getElementById('sageToolsOverlay');
    if (!overlay) return;
    if (_sageOverlayTapTimer !== null) {
        clearTimeout(_sageOverlayTapTimer);
        _sageOverlayTapTimer = null;
        _activeSageTab = 'shortcuts';
        sageStorageSet('sage_active_tab', 'shortcuts');
        const sep = SAGE_OVERLAY_URL.includes('?') ? '&' : '?';
        const resetUrl = SAGE_OVERLAY_URL + sep + '_r=' + Date.now() + '#tab=shortcuts';
        setSageOverlayOpen(true, resetUrl);
        sageStorageSet(SAGE_IFRAME_LOCATION_KEY, SAGE_OVERLAY_URL + '#tab=shortcuts');
        return;
    }
    _sageOverlayTapTimer = setTimeout(() => {
        _sageOverlayTapTimer = null;
        toggleSageOverlay();
    }, 340);
}

function restoreSageOverlayState() {
    if (sageStorageGet(SAGE_OVERLAY_STORAGE_KEY) !== '1') return;
    setSageOverlayOpen(true, getStoredSageLocation());
}

function initializeSageOverlayPersistence() {
    const iframe = document.getElementById('sageToolsIframe');
    if (!iframe) return;
    iframe.addEventListener('load', saveSageIframeLocation);
    restoreSageOverlayState();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeSageOverlayPersistence, { once: true });
} else {
    initializeSageOverlayPersistence();
}

  function formatTime(ts) { return new Date(ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); }
  function escHtml(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
  function escAttr(s) { return escHtml(s).replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
  function autoResizeTextarea(el) { el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 200) + 'px'; }

  // ── KICKSTART LAUNCHER & ADMIN ─────────────────────────────────────────
  let _kickstarters = [];
  let _ksWtfWorkflows = [];
  let _ksSystemLanguages = [
    { code: 'en', name: 'English', is_main: 1 },
    { code: 'de', name: 'Deutsch', is_main: 0 },
    { code: 'pt', name: 'Portugues', is_main: 0 }
  ];
  let _ksEditI18n = {};
  let _ksEditI18nLang = 'de';

  async function loadKickstartersCatalog() {
    try {
      const d = await api({ action: 'list_kickstarters' }, 'GET');
      _kickstarters = d.kickstarters || [];
      if (Array.isArray(d.languages) && d.languages.length > 0) {
        _ksSystemLanguages = d.languages;
      }
    } catch (e) {}
  }

  async function loadKickstartWorkflows() {
    try {
      const r = await fetch('/wtf_api.php?action=list_workflows&page=1&limit=100');
      const d = await r.json();
      if (d.success) _ksWtfWorkflows = d.workflows || [];
    } catch (e) {}
  }

  function updateKickstartAgentGate() {
    const sel = document.getElementById('ksSelect');
    const warn = document.getElementById('ksAgentWarnBox');
    const btn = document.getElementById('btnKickstartLaunch');
    if (!sel || !warn || !btn) return;
    const ks = _kickstarters.find(x => String(x.id) === String(sel.value));
    const hasWtfField = !!(ks && Array.isArray(ks.fields) && ks.fields.some(f => f.type === 'wtf_workflow_select'));
    const blocked = !hasWtfField && !!(ks && ks.requires_agent_mode && !_settings.agent_mode);
    warn.style.display = blocked ? 'block' : 'none';
    btn.disabled = blocked;
    btn.style.opacity = blocked ? '0.45' : '1';
    btn.style.cursor = blocked ? 'not-allowed' : 'pointer';
    const wfSel = document.querySelector('#ksFieldsContainer select[data-type="wtf_workflow_select"]');
    const isDirectWtf = !!(wfSel && wfSel.value);
    btn.innerHTML = isDirectWtf
      ? '<i class="bi bi-rocket-takeoff-fill"></i> Start Workflow'
      : '<i class="bi bi-rocket-takeoff-fill"></i> Launch';
  }

  async function enableAgentModeFromKickstart() {
    _settings.agent_mode = true;
    syncAgentModeUI();
    try {
      await api({ action: 'save_settings', chat_session_id: _chatSessionId, settings: _settings });
      toast('Agent Mode enabled!', 'success');
    } catch (e) {}
    updateKickstartAgentGate();
  }

  async function openKickstartModal() {
    closeFlyouts();
    document.getElementById('kickstartModal').classList.add('open');
    await Promise.all([loadKickstartersCatalog(), loadKickstartWorkflows()]);

    const enabled = _kickstarters.filter(k => k.is_enabled);
    const sel = document.getElementById('ksSelect');
    if (enabled.length === 0) {
      sel.innerHTML = '<option value="">-- No enabled kickstarters --</option>';
      document.getElementById('ksDescLine').textContent = '';
      document.getElementById('ksFieldsContainer').innerHTML = '<div class="empty-state">Create or enable a Kickstarter in Kickstarter Admin.</div>';
      updateKickstartAgentGate();
      return;
    }

    const defKs = enabled.find(k => k.is_default) || enabled[0];
    sel.innerHTML = enabled.map(k => `<option value="${k.id}" ${k.id === defKs.id ? 'selected' : ''}>${escHtml(k.title)}${k.is_default ? ' (Default)' : ''}</option>`).join('');
    onSelectKickstarter();
  }

  function onSelectKickstarter() {
    const id = document.getElementById('ksSelect').value;
    const ks = _kickstarters.find(x => String(x.id) === String(id));
    const descEl = document.getElementById('ksDescLine');
    const cont = document.getElementById('ksFieldsContainer');
    if (!ks) {
      descEl.textContent = '';
      cont.innerHTML = '';
      updateKickstartAgentGate();
      return;
    }

    descEl.textContent = ks.description || '';
    cont.innerHTML = (ks.fields || []).map(f => {
      const fid = `ksField_${escAttr(f.key)}`;
      const reqMark = f.required ? ' <span style="color:var(--red);">*</span>' : '';
      const defVal = f.default !== undefined && f.default !== null ? String(f.default) : '';

      if (f.type === 'wtf_workflow_select') {
        const allowedCats = Array.isArray(f.allowed_categories) ? f.allowed_categories.map(c => String(c).trim()).filter(Boolean) : [];
        const wfList = allowedCats.length > 0
          ? _ksWtfWorkflows.filter(w => {
              const wc = String(w.category || '').trim();
              if (wc === '') return allowedCats.includes('__uncategorized__');
              return allowedCats.includes(wc);
            })
          : _ksWtfWorkflows;
        const effectiveDef = (defVal === '' && wfList.length === 1) ? String(wfList[0].id) : String(defVal);
        const emptyOpt = wfList.length === 0 ? '-- No workflows in selected categories --' : '-- Select WTF Workflow --';
        const opts = `<option value="">${emptyOpt}</option>` +
          wfList.map(w => `<option value="${w.id}" data-title="${escAttr(w.title)}" ${effectiveDef === String(w.id) ? 'selected' : ''}>#${w.id}: ${escHtml(w.title)}</option>`).join('');
        return `<div class="ctx-group"><label class="ctx-label" for="${fid}">${escHtml(f.label)}${reqMark}</label><select class="ctx-select ks-dyn-field" id="${fid}" data-key="${escAttr(f.key)}" data-type="wtf_workflow_select" onchange="Chatty.onKsWorkflowChange(this)">${opts}</select><div id="${fid}_hint" style="font-family:var(--mono);font-size:0.63rem;color:var(--teal);margin-top:4px;display:none;"></div></div>`;
      }
      if (f.type === 'textarea') {
        const tall = /story|prompt|idea|lore|desc|payload|json/i.test(f.key) ? 'min-height:130px;' : 'min-height:68px;';
        return `<div class="ctx-group"><div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:5px;"><label class="ctx-label" for="${fid}" style="margin-bottom:0;">${escHtml(f.label)}${reqMark}</label><button type="button" class="flyout-tool-btn" onclick="Chatty.attachFileToKsField('${escAttr(fid)}', this)" title="Inject .json, .md, .txt, or text file into this textarea"><i class="bi bi-paperclip"></i> Attach File</button></div><textarea class="ctx-textarea ks-dyn-field" id="${fid}" data-key="${escAttr(f.key)}" data-type="textarea" style="${tall}" placeholder="${escAttr(f.placeholder || '')}">${escHtml(defVal)}</textarea><div id="${fid}_meta" style="display:none;font-family:var(--mono);font-size:0.64rem;color:var(--green);margin-top:4px;"></div></div>`;
      }
      if (f.type === 'number') {
        return `<div class="ctx-group"><label class="ctx-label" for="${fid}">${escHtml(f.label)}${reqMark}</label><input type="number" class="ctx-input ks-dyn-field" id="${fid}" data-key="${escAttr(f.key)}" data-type="number" value="${escAttr(defVal)}" placeholder="${escAttr(f.placeholder || '')}"></div>`;
      }
      if (f.type === 'select') {
        const rawOpts = Array.isArray(f.options) ? f.options : String(f.options || '').split(',').map(s => s.trim()).filter(Boolean);
        const opts = rawOpts.map(o => `<option value="${escAttr(o)}" ${defVal === o ? 'selected' : ''}>${escHtml(o)}</option>`).join('');
        return `<div class="ctx-group"><label class="ctx-label" for="${fid}">${escHtml(f.label)}${reqMark}</label><select class="ctx-select ks-dyn-field" id="${fid}" data-key="${escAttr(f.key)}" data-type="select">${opts}</select></div>`;
      }
      if (f.type === 'checkbox') {
        const chk = (defVal === '1' || defVal === 'true') ? 'checked' : '';
        return `<div class="ctx-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-family:var(--mono);font-size:0.75rem;"><input type="checkbox" class="ks-dyn-field" id="${fid}" data-key="${escAttr(f.key)}" data-type="checkbox" ${chk} style="accent-color:var(--teal);width:16px;height:16px;"> ${escHtml(f.label)}</label></div>`;
      }
      return `<div class="ctx-group"><label class="ctx-label" for="${fid}">${escHtml(f.label)}${reqMark}</label><input type="text" class="ctx-input ks-dyn-field" id="${fid}" data-key="${escAttr(f.key)}" data-type="text" value="${escAttr(defVal)}" placeholder="${escAttr(f.placeholder || '')}"></div>`;
    }).join('');

    const wfSel = document.querySelector('#ksFieldsContainer select[data-type="wtf_workflow_select"]');
    if (wfSel) onKsWorkflowChange(wfSel);
    updateKickstartAgentGate();
  }

  function onKsWorkflowChange(selEl) {
    if (!selEl) return;
    const wfId = parseInt(selEl.value, 10) || 0;
    const hintEl = document.getElementById(selEl.id + '_hint');
    const wf = _ksWtfWorkflows.find(w => parseInt(w.id, 10) === wfId);
    const step0 = wf && Array.isArray(wf.steps) && wf.steps[0] ? wf.steps[0] : null;
    const sKey = step0 && step0.config && step0.config.source_text_context_key ? String(step0.config.source_text_context_key).trim() : '';

    if (hintEl) {
      if (step0) {
        hintEl.style.display = 'block';
        hintEl.textContent = `Step 1: ${step0.label || step0.handler_key} (${step0.handler_key})` + (sKey ? ` · expects key: "${sKey}"` : '');
      } else {
        hintEl.style.display = 'none';
        hintEl.textContent = '';
      }
    }

    const firstKey = sKey.split(',')[0].trim();
    const ctxInp = document.getElementById('ksField_context_key');
    if (ctxInp && (!ctxInp.value.trim() || ctxInp.dataset.autoFilled === '1')) {
      ctxInp.value = firstKey;
      ctxInp.dataset.autoFilled = '1';
      ctxInp.oninput = () => { ctxInp.dataset.autoFilled = '0'; };
    }
    updateKickstartAgentGate();
  }

  function attachFileToKsField(fieldId, btnEl) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.multiple = false;
    inp.accept = '.txt,.json,.md,.sql,.csv,.log,.xml,text/*,application/json';
    inp.onchange = () => {
      const file = (inp.files || [])[0];
      if (!file) return;
      if (file.size > 5 * 1024 * 1024) {
        toast(`File ${file.name} exceeds 5MB limit.`, 'error');
        return;
      }
      const reader = new FileReader();
      reader.onload = (e) => {
        const text = String(e.target.result || '');
        const ta = document.getElementById(fieldId);
        if (!ta) return;
        ta.value = text;
        ta.dataset.fileExt = (file.name.split('.').pop() || '').toLowerCase();
        ta.dispatchEvent(new Event('input'));
        const meta = document.getElementById(fieldId + '_meta');
        if (meta) {
          meta.style.display = 'block';
          meta.textContent = `✓ Loaded ${file.name} (${formatBytes(file.size)})`;
        }
        toast(`Injected ${file.name}`, 'success');
      };
      reader.onerror = () => toast(`Failed to read ${file.name}`, 'error');
      reader.readAsText(file);
    };
    inp.click();
  }

  async function directLaunchWtfFromKickstart(ks, values) {
    const launchBtn = document.getElementById('btnKickstartLaunch');
    const wfId = parseInt(values.workflow_id, 10) || 0;
    if (!wfId) return false;

    try {
      if (launchBtn) {
        launchBtn.disabled = true;
        launchBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Starting workflow...';
      }

      const wf = _ksWtfWorkflows.find(w => parseInt(w.id, 10) === wfId);
      let steps = [];
      if (wf) {
        if (Array.isArray(wf.steps)) steps = wf.steps;
        else { try { steps = JSON.parse(wf.steps_json || '[]') || []; } catch (e) {} }
      }
      const step0Key = String(steps[0]?.config?.source_text_context_key || '').split(',')[0].trim();

      const fields = Array.isArray(ks.fields) ? ks.fields : [];
      const tpl = String(ks.prompt_template || '');
      const ctx = {};
      const v = Object.assign({}, values);
      let payloadMode = false;

      for (const f of fields) {
        if (f.type === 'textarea' && tpl.includes(`{{${f.key}_file}}`) && String(v[f.key] || '').trim() !== '') {
          const raw = String(v[f.key]);
          const key = String(values.context_key || '').trim() || step0Key || f.key;

          if (launchBtn) {
            launchBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Checking JSON...';
          }
          const valResp = await fetch('/wtf_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'validate_repair_continuity_json',
              raw_payload: raw,
              model: _settings.model || 'openai',
              fallback_model: _settings.fallback_model || ''
            })
          });
          let valRes = await valResp.json();

          if (valRes && valRes.status === 'processing' && valRes.job_id) {
            const jobId = valRes.job_id;
            if (launchBtn) launchBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> AI repairing JSON...';
            const deadline = Date.now() + 15 * 60 * 1000;
            while (Date.now() < deadline) {
              await new Promise(r => setTimeout(r, 1500));
              const pr = await fetch('/wtf_api.php?action=poll_async_ai_job&job_id=' + encodeURIComponent(jobId));
              const pollRes = await pr.json();
              if (!pollRes || pollRes.ok === false) {
                throw new Error(pollRes?.error || 'Polling async AI repair failed.');
              }
              if (pollRes.progress_msg && launchBtn) {
                launchBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> ' + escHtml(pollRes.progress_msg);
              }
              if (pollRes.status === 'done' && pollRes.result) {
                valRes = pollRes.result;
                break;
              }
              if (pollRes.status === 'failed' || pollRes.status === 'cancelled') {
                throw new Error(pollRes.error || 'Async AI repair failed.');
              }
            }
            if (!valRes || valRes.status === 'processing') {
              throw new Error('Async AI repair timed out waiting for completion.');
            }
          }

          if (!valRes || !valRes.ok || !valRes.data) {
            throw new Error(valRes?.error || 'Invalid Continuity JSON.');
          }
          if (valRes.repaired) {
            const taEl = document.getElementById(`ksField_${f.key}`);
            if (taEl) taEl.value = JSON.stringify(valRes.data, null, 2);
            const cnt = valRes.stats?.sketches_count ?? '';
            toast(`✓ Auto-repaired JSON formatting${cnt ? ` (${cnt} sketches)` : ''}`, 'info', 2600);
          }

          ctx[key] = valRes.data;
          v[f.key] = '';
          v[f.key + '_file'] = '';
          payloadMode = true;
        }
      }

      let promptText = '';
      if (payloadMode) {
        promptText = String(v.extra_notes || '').trim();
        if (promptText) ctx.extra_notes = promptText;
      } else {
        let compiled = tpl.replace(/\{\{#if\s+([a-zA-Z0-9_]+)\}\}([\s\S]*?)\{\{\/if\}\}/g, (_, k, inner) => {
          return (v[k] && String(v[k]).trim() !== '') ? inner : '';
        });
        compiled = compiled.replace(/\{\{([a-zA-Z0-9_]+)\}\}/g, (_, k) => {
          return v[k] !== undefined ? String(v[k]) : '';
        }).trim();
        compiled = compiled.replace(/^Please start[\s\S]{0,300}?with this prompt:\s*/i, '').trim();
        promptText = compiled;

        if (promptText) {
          if (step0Key && step0Key !== 'prompt' && step0Key !== 'source_text') {
            ctx[step0Key] = promptText;
          } else if (step0Key === 'source_text') {
            ctx.source_text = promptText;
          } else {
            ctx.prompt = promptText;
          }
        }
      }

      if (!Object.keys(ctx).length) {
        throw new Error('Nothing to send: story/payload is empty.');
      }

      const startResp = await fetch('/wtf_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'start_run',
          workflow_id: wfId,
          title: String(values.run_title || '').trim() || null,
          context: ctx,
          auto_advance: true
        })
      });
      const startData = await startResp.json();
      if (!startData || startData.error || !startData.run) {
        throw new Error(startData?.error || 'Workflow start failed');
      }

      const run = startData.run;
      const runId = parseInt(run.id, 10);
      const wfTitle = String(values.workflow_title || wf?.title || `Workflow #${wfId}`).trim();

      try {
        const rec = await api({
          action: 'record_kickstart_launch',
          chat_session_id: _chatSessionId,
          run_id: runId,
          workflow_id: wfId,
          workflow_title: wfTitle,
          run_title: String(run.title || '').trim(),
          kickstarter_title: String(ks.title || 'Kickstart')
        });
        if (rec && rec.message) {
          const welcomeEl = document.getElementById('welcomeState');
          if (welcomeEl) welcomeEl.style.display = 'none';
          _conversation.push(rec.message);
          redrawConversation(false);
          if (rec.is_new_session) {
            _chatSessionTitle = rec.session_title || _chatSessionTitle;
            await loadChatSessions(1);
          }
        }
      } catch (eRec) {
        console.warn('record_kickstart_launch warning:', eRec);
      }

      closeModal('kickstartModal');
      pollWtfPill();
      toast(`Project #${runId} started (${wfTitle})`, 'success', 3200);
      openWtfMonitorModal(runId);
      return true;
    } catch (e) {
      toast('Start workflow failed: ' + e.message, 'error');
      return false;
    } finally {
      if (launchBtn) {
        launchBtn.disabled = false;
        updateKickstartAgentGate();
      }
    }
  }

  async function launchKickstart(sendNow = true) {
    const id = document.getElementById('ksSelect').value;
    const ks = _kickstarters.find(x => String(x.id) === String(id));
    if (!ks) { toast('Select a Kickstarter preset first.', 'error'); return; }

    const values = {};
    const stageCandidates = [];
    for (const f of (ks.fields || [])) {
      const el = document.getElementById(`ksField_${f.key}`);
      if (!el) continue;
      let val = '';
      if (f.type === 'checkbox') {
        val = el.checked ? 'yes' : '';
      } else if (f.type === 'wtf_workflow_select') {
        val = el.value;
        const opt = el.options[el.selectedIndex];
        values[f.key + '_id'] = val;
        values[f.key + '_title'] = opt ? (opt.getAttribute('data-title') || opt.textContent) : '';
        values['workflow_id'] = val;
        values['workflow_title'] = values[f.key + '_title'];
      } else {
        val = el.value.trim();
      }
      if (f.required && !val) {
        toast(`Please fill in "${f.label}"`, 'error');
        el.focus();
        return;
      }
      values[f.key] = val;

      const tplHasFileVar = String(ks.prompt_template || '').includes(`{{${f.key}_file}}`);
      if (f.type === 'textarea' && val !== '' && tplHasFileVar && (sendNow || val.length > 6000)) {
        stageCandidates.push({ key: f.key, content: val, ext: el.dataset.fileExt || '' });
      }
    }

    // Direct API launch whenever a WTF workflow is selected
    if (sendNow && values.workflow_id) {
      await directLaunchWtfFromKickstart(ks, values);
      return;
    }

    if (sendNow && ks.requires_agent_mode && !_settings.agent_mode) {
      updateKickstartAgentGate();
      toast('Enable Agent Mode before launching.', 'error');
      return;
    }
    if (sendNow && (_isLoading || _isPolling)) {
      toast('Chatty is currently generating — wait or stop first.', 'error');
      return;
    }

    const launchBtn = document.getElementById('btnKickstartLaunch');
    if (stageCandidates.length > 0) {
      try {
        if (launchBtn) { launchBtn.disabled = true; launchBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Staging...'; }
        for (const sc of stageCandidates) {
          const stRes = await api({ action: 'stage_kickstart_payload', content: sc.content, ext: sc.ext });
          values[sc.key + '_file'] = stRes.rel_path;
          values[sc.key] = '';
        }
      } catch (e) {
        toast('Failed staging payload: ' + e.message, 'error');
        if (launchBtn) { launchBtn.disabled = false; updateKickstartAgentGate(); }
        return;
      } finally {
        if (launchBtn) { launchBtn.disabled = false; updateKickstartAgentGate(); }
      }
    }

    let compiled = String(ks.prompt_template || '');
    compiled = compiled.replace(/\{\{#if\s+([a-zA-Z0-9_]+)\}\}([\s\S]*?)\{\{\/if\}\}/g, (_, k, inner) => {
      return (values[k] && String(values[k]).trim() !== '') ? inner : '';
    });
    compiled = compiled.replace(/\{\{([a-zA-Z0-9_]+)\}\}/g, (_, k) => {
      return values[k] !== undefined ? String(values[k]) : '';
    }).trim();

    closeModal('kickstartModal');
    const msgInput = document.getElementById('msgInput');
    msgInput.value = compiled;
    autoResizeTextarea(msgInput);

    if (sendNow) {
      sendMessage();
    } else {
      msgInput.focus();
      toast('Prompt placed in input box.', 'info');
    }
  }

  // ── KICKSTARTER ADMIN MODAL ─────────────────────────────────────────────
  async function openKickstartersAdminModal() {
    closeFlyouts();
    document.getElementById('kickstartersCrudModal').classList.add('open');
    showKsListView();
    await Promise.all([loadKickstartersCatalog(), loadKickstartWorkflows()]);
    renderKickstartersAdminList();
  }

  function showKsListView() {
    document.getElementById('ksAdminListView').style.display = 'block';
    document.getElementById('ksAdminEditorView').style.display = 'none';
    document.getElementById('ksAdminModalFooter').style.display = 'flex';
    document.getElementById('ksAdminModalTitle').innerHTML = '<i class="bi bi-rocket-takeoff"></i> Kickstarter Admin';
  }

  function renderKickstartersAdminList() {
    const container = document.getElementById('ksAdminListContainer');
    const q = (document.getElementById('ksAdminSearch')?.value || '').trim().toLowerCase();
    const filtered = q
      ? _kickstarters.filter(k => k.title.toLowerCase().includes(q) || k.slug.toLowerCase().includes(q) || (k.description || '').toLowerCase().includes(q))
      : _kickstarters;

    if (!filtered.length) {
      container.innerHTML = '<div class="empty-state">No kickstarters found.</div>';
      return;
    }

    container.innerHTML = filtered.map(k => `
      <div class="tool-item-card ${k.is_enabled ? '' : 'disabled'}">
        <div class="tool-item-top">
          <span class="tool-item-name">${escHtml(k.title)}</span>
          ${k.is_default ? '<span class="tool-ondemand-badge">DEFAULT</span>' : ''}
          ${k.requires_agent_mode ? '<span class="tool-type-badge">Agent Required</span>' : ''}
          <span class="tool-cat-badge">${(k.fields || []).length} fields</span>
          <div class="tool-item-actions">
            ${!k.is_default ? `<button class="tool-toggle-btn" style="border-color:var(--teal);color:var(--teal);" onclick="Chatty.setDefaultKickstarter(${k.id})" title="Make Default">Set Default</button>` : ''}
            <button class="tool-toggle-btn ${k.is_enabled ? 'on' : ''}" onclick="Chatty.toggleKickstarter(${k.id})">${k.is_enabled ? 'ON' : 'OFF'}</button>
            <button class="btn-icon-sm" onclick="Chatty.openKickstarterEditor(${k.id})" title="Edit"><i class="bi bi-pencil"></i></button>
            <button class="btn-icon-sm" onclick="Chatty.deleteKickstarter(${k.id})" title="Delete" style="color:var(--red);"><i class="bi bi-trash"></i></button>
          </div>
        </div>
        <div class="tool-item-desc"><code>${escHtml(k.slug)}</code> — ${escHtml(k.description || '')}</div>
      </div>
    `).join('');
  }

  async function toggleKickstarter(id) {
    try {
      const r = await api({ action: 'toggle_kickstarter', id });
      _kickstarters = r.kickstarters || [];
      renderKickstartersAdminList();
    } catch (e) { toast('Toggle failed: ' + e.message, 'error'); }
  }

  async function setDefaultKickstarter(id) {
    try {
      const r = await api({ action: 'set_default_kickstarter', id });
      _kickstarters = r.kickstarters || [];
      renderKickstartersAdminList();
      toast('Default kickstarter updated ✓', 'success');
    } catch (e) { toast('Failed: ' + e.message, 'error'); }
  }

  async function deleteKickstarter(id) {
    const k = _kickstarters.find(x => x.id === id);
    if (!confirm(`Delete kickstarter "${k ? k.title : id}"?`)) return;
    try {
      const r = await api({ action: 'delete_kickstarter', id });
      _kickstarters = r.kickstarters || [];
      renderKickstartersAdminList();
      toast('Deleted', 'success');
    } catch (e) { toast('Delete failed: ' + e.message, 'error'); }
  }

  async function seedDefaultKickstarters() {
    try {
      const r = await api({ action: 'seed_kickstarters' });
      _kickstarters = r.kickstarters || [];
      renderKickstartersAdminList();
      toast('Default kickstarter synced ✓', 'success');
    } catch (e) { toast('Seed failed: ' + e.message, 'error'); }
  }

  function openKickstarterEditor(id) {
    document.getElementById('ksAdminListView').style.display = 'none';
    document.getElementById('ksAdminEditorView').style.display = 'block';
    document.getElementById('ksAdminModalFooter').style.display = 'none';
    document.getElementById('ksEditFieldsList').innerHTML = '';

    if (!id) {
      document.getElementById('ksAdminModalTitle').innerHTML = '<i class="bi bi-plus-circle"></i> New Kickstarter';
      document.getElementById('ksEditModeLabel').textContent = 'New Kickstarter';
      document.getElementById('ksEditId').value = '0';
      document.getElementById('ksEditTitle').value = '';
      document.getElementById('ksEditSlug').value = '';
      document.getElementById('ksEditDesc').value = '';
      document.getElementById('ksEditEnabled').checked = true;
      document.getElementById('ksEditReqAgent').checked = true;
      document.getElementById('ksEditIsDefault').checked = false;
      document.getElementById('ksEditPromptTpl').value = '';
      document.getElementById('btnDeleteKs').style.display = 'none';
      _ksEditI18n = {};
      addKsEditorField({ key: 'input_text', label: 'Details', type: 'textarea', required: true });
    } else {
      const k = _kickstarters.find(x => x.id === id);
      if (!k) return;
      document.getElementById('ksAdminModalTitle').innerHTML = `<i class="bi bi-pencil"></i> Edit: ${escHtml(k.title)}`;
      document.getElementById('ksEditModeLabel').textContent = k.is_system ? 'Built-in preset (customizable)' : 'Custom kickstarter';
      document.getElementById('ksEditId').value = k.id;
      document.getElementById('ksEditTitle').value = k.title;
      document.getElementById('ksEditSlug').value = k.slug;
      document.getElementById('ksEditDesc').value = k.description || '';
      document.getElementById('ksEditEnabled').checked = !!k.is_enabled;
      document.getElementById('ksEditReqAgent').checked = !!k.requires_agent_mode;
      document.getElementById('ksEditIsDefault').checked = !!k.is_default;
      document.getElementById('ksEditPromptTpl').value = k.prompt_template || '';
      document.getElementById('btnDeleteKs').style.display = 'inline-flex';
      _ksEditI18n = (k.i18n && typeof k.i18n === 'object' && !Array.isArray(k.i18n))
        ? JSON.parse(JSON.stringify(k.i18n))
        : {};
      (k.fields || []).forEach(f => addKsEditorField(f));
    }
    const nonMain = _ksSystemLanguages.filter(l => !l.is_main);
    if (nonMain.length > 0 && !nonMain.some(l => l.code === _ksEditI18nLang)) {
      _ksEditI18nLang = nonMain[0].code;
    }
    refreshKsVarChips();
    renderKsI18nEditor();
  }

  function updateKsFieldMoveButtons() {
    const rows = Array.from(document.querySelectorAll('#ksEditFieldsList .ks-editor-field-row'));
    rows.forEach((r, idx) => {
      const up = r.querySelector('.ks-f-up');
      const down = r.querySelector('.ks-f-down');
      if (up) {
        up.disabled = (idx === 0);
        up.style.opacity = (idx === 0) ? '0.35' : '1';
        up.style.cursor = (idx === 0) ? 'not-allowed' : 'pointer';
      }
      if (down) {
        const isLast = (idx === rows.length - 1);
        down.disabled = isLast;
        down.style.opacity = isLast ? '0.35' : '1';
        down.style.cursor = isLast ? 'not-allowed' : 'pointer';
      }
    });
  }

  function moveKsEditorField(btn, dir) {
    const row = btn && btn.closest ? btn.closest('.ks-editor-field-row') : null;
    const list = document.getElementById('ksEditFieldsList');
    if (!row || !list) return;
    if (dir < 0 && row.previousElementSibling) {
      list.insertBefore(row, row.previousElementSibling);
    } else if (dir > 0 && row.nextElementSibling) {
      list.insertBefore(row.nextElementSibling, row);
    } else {
      return;
    }
    updateKsFieldMoveButtons();
    refreshKsVarChips();
    row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function addKsEditorField(f = {}) {
    const list = document.getElementById('ksEditFieldsList');
    const row = document.createElement('div');
    row.className = 'tool-item-card ks-editor-field-row';
    if (f.is_advanced) row.dataset.isAdvanced = '1';
    if (f.inline) row.dataset.inline = '1';
    const fType = f.type || 'text';
    const optsStr = Array.isArray(f.options) ? f.options.join(', ') : (f.options || '');
    const allowedCats = Array.isArray(f.allowed_categories) ? f.allowed_categories.map(c => String(c).trim()).filter(Boolean) : [];

    const allCats = new Set(['comic_production', 'continuity_json', 'automation']);
    (_ksWtfWorkflows || []).forEach(w => {
      if (w.category && String(w.category).trim() !== '') allCats.add(String(w.category).trim());
    });
    allowedCats.forEach(c => { if (c !== '__uncategorized__') allCats.add(c); });

    const catPillsHtml = Array.from(allCats).map(c => `
      <label style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:12px;border:1px solid var(--border-glow);background:var(--surface);font-family:var(--mono);font-size:0.64rem;cursor:pointer;">
        <input type="checkbox" class="ks-f-wf-cat" value="${escAttr(c)}" ${allowedCats.includes(c) ? 'checked' : ''} style="accent-color:var(--teal);">
        <span>${escHtml(c)}</span>
      </label>
    `).join('') + `
      <label style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:12px;border:1px solid var(--border-glow);background:var(--surface);font-family:var(--mono);font-size:0.64rem;cursor:pointer;">
        <input type="checkbox" class="ks-f-wf-cat" value="__uncategorized__" ${allowedCats.includes('__uncategorized__') ? 'checked' : ''} style="accent-color:var(--teal);">
        <span>(Uncategorized)</span>
      </label>
    `;

    row.innerHTML = `
      <div style="display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(88px,118px) auto; gap:5px; align-items:center;">
        <input type="text" class="ctx-input ks-f-key" style="min-width:0;" placeholder="key (e.g. episodes)" value="${escAttr(f.key || '')}" oninput="Chatty.refreshKsVarChips()">
        <input type="text" class="ctx-input ks-f-label" style="min-width:0;" placeholder="Label" value="${escAttr(f.label || '')}">
        <select class="ctx-select ks-f-type" style="min-width:0;" onchange="const row=this.closest('.ks-editor-field-row'); const b=row.querySelector('.ks-f-wf-cats-box'); if(b) b.style.display=(this.value==='wtf_workflow_select'?'block':'none'); const h=row.querySelector('.ks-f-helper-box'); if(h) h.style.display=(this.value==='textarea'?'flex':'none'); Chatty.refreshKsVarChips();">
          <option value="text" ${fType==='text'?'selected':''}>Text</option>
          <option value="textarea" ${fType==='textarea'?'selected':''}>Textarea</option>
          <option value="number" ${fType==='number'?'selected':''}>Number</option>
          <option value="select" ${fType==='select'?'selected':''}>Select</option>
          <option value="checkbox" ${fType==='checkbox'?'selected':''}>Checkbox</option>
          <option value="wtf_workflow_select" ${fType==='wtf_workflow_select'?'selected':''}>WTF Workflow</option>
        </select>
        <div style="display:flex; gap:3px; align-items:center; flex-shrink:0;">
          <button type="button" class="btn-icon-sm ks-f-up" style="width:26px;height:28px;font-size:12px;" onclick="Chatty.moveKsEditorField(this, -1)" title="Move Up"><i class="bi bi-arrow-up"></i></button>
          <button type="button" class="btn-icon-sm ks-f-down" style="width:26px;height:28px;font-size:12px;" onclick="Chatty.moveKsEditorField(this, 1)" title="Move Down"><i class="bi bi-arrow-down"></i></button>
          <button type="button" class="btn-icon-sm" style="width:26px;height:28px;color:var(--red);" onclick="this.closest('.ks-editor-field-row').remove(); Chatty.updateKsFieldMoveButtons(); Chatty.refreshKsVarChips();" title="Remove"><i class="bi bi-x"></i></button>
        </div>
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr 1fr auto; gap:6px; align-items:center; margin-top:4px;">
        <input type="text" class="ctx-input ks-f-def" placeholder="Default value" value="${escAttr(f.default || '')}">
        <input type="text" class="ctx-input ks-f-ph" placeholder="Placeholder" value="${escAttr(f.placeholder || '')}">
        <input type="text" class="ctx-input ks-f-opts" placeholder="Options CSV (select)" value="${escAttr(optsStr)}">
        <label style="display:flex;align-items:center;gap:4px;font-family:var(--mono);font-size:0.66rem;cursor:pointer;">
          <input type="checkbox" class="ks-f-req" ${f.required ? 'checked' : ''}> Req
        </label>
      </div>
      <div class="ks-f-helper-box" style="display:${fType==='textarea'?'flex':'none'}; align-items:center; gap:8px; margin-top:6px;">
        <span style="font-family:var(--mono);font-size:0.62rem;color:var(--teal);white-space:nowrap;">Studio Helper:</span>
        <select class="ctx-select ks-f-helper" style="max-width:260px;">
          <option value="" ${!f.helper_preset?'selected':''}>Auto / None</option>
          <option value="style_mastermind" ${f.helper_preset==='style_mastermind'?'selected':''}>🪄 Anime Style Mastermind</option>
          <option value="franchise_oracle" ${f.helper_preset==='franchise_oracle'?'selected':''}>🔮 Story &amp; Franchise Oracle</option>
          <option value="none" ${f.helper_preset==='none'?'selected':''}>Disabled (No Helper Button)</option>
        </select>
      </div>
      <div class="ks-f-wf-cats-box" style="display:${fType==='wtf_workflow_select'?'block':'none'}; margin-top:8px; padding:8px; border:1px dashed var(--border-glow); border-radius:var(--radius); background:var(--bg);">
        <div style="font-family:var(--mono);font-size:0.62rem;color:var(--teal);margin-bottom:6px;">
          Allowed Workflow Categories (leave all unchecked to show all workflows):
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px;">${catPillsHtml}</div>
      </div>
    `;
    list.appendChild(row);
    updateKsFieldMoveButtons();
    refreshKsVarChips();
  }

  function refreshKsVarChips() {
    const chipsEl = document.getElementById('ksVarChips');
    if (!chipsEl) return;
    const vars = [];
    document.querySelectorAll('#ksEditFieldsList .ks-editor-field-row').forEach(r => {
      const k = r.querySelector('.ks-f-key').value.trim();
      const t = r.querySelector('.ks-f-type').value;
      if (!k) return;
      if (t === 'wtf_workflow_select') {
        vars.push(k + '_id', k + '_title');
      } else if (t === 'textarea') {
        vars.push(k, k + '_file');
      } else {
        vars.push(k);
      }
    });
    chipsEl.innerHTML = vars.map(v => `<button type="button" class="flyout-tool-btn" onclick="Chatty.insertKsVar('${escAttr(v)}')">{{${escHtml(v)}}}</button>`).join('');
    renderKsI18nEditor();
  }

  function switchKsI18nLang(code) {
    _ksEditI18nLang = code;
    renderKsI18nEditor();
  }

  function updateKsI18nValue(lang, section, key, prop, value) {
    if (!_ksEditI18n[lang] || typeof _ksEditI18n[lang] !== 'object') _ksEditI18n[lang] = {};
    if (section === 'root') {
      if (value === '') delete _ksEditI18n[lang][key];
      else _ksEditI18n[lang][key] = value;
    } else if (section === 'fields') {
      if (!_ksEditI18n[lang].fields || typeof _ksEditI18n[lang].fields !== 'object') _ksEditI18n[lang].fields = {};
      if (!_ksEditI18n[lang].fields[key] || typeof _ksEditI18n[lang].fields[key] !== 'object') _ksEditI18n[lang].fields[key] = {};
      if (value === '') delete _ksEditI18n[lang].fields[key][prop];
      else _ksEditI18n[lang].fields[key][prop] = value;
      if (Object.keys(_ksEditI18n[lang].fields[key]).length === 0) delete _ksEditI18n[lang].fields[key];
      if (Object.keys(_ksEditI18n[lang].fields).length === 0) delete _ksEditI18n[lang].fields;
    }
    if (Object.keys(_ksEditI18n[lang]).length === 0) delete _ksEditI18n[lang];
  }

  function renderKsI18nEditor() {
    const tabsEl = document.getElementById('ksI18nLangTabs');
    const bodyEl = document.getElementById('ksI18nLangBody');
    if (!tabsEl || !bodyEl) return;

    const nonMain = _ksSystemLanguages.filter(l => !l.is_main);
    if (!nonMain.length) {
      tabsEl.innerHTML = '';
      bodyEl.innerHTML = '<div style="font-family:var(--mono);font-size:0.7rem;color:var(--text-dim);">No secondary languages configured in system_languages.</div>';
      return;
    }

    tabsEl.innerHTML = nonMain.map(l => {
      const active = (l.code === _ksEditI18nLang);
      const hasData = !!(_ksEditI18n[l.code] && Object.keys(_ksEditI18n[l.code]).length > 0);
      return `<button type="button" class="mode-pill ${active ? 'on' : ''}" onclick="Chatty.switchKsI18nLang('${escAttr(l.code)}')">🌐 ${escHtml(l.code.toUpperCase())} (${escHtml(l.name)})${hasData ? ' ✓' : ''}</button>`;
    }).join('');

    const lang = _ksEditI18nLang;
    const cur = _ksEditI18n[lang] || {};
    const curFields = cur.fields || {};

    const editorFields = [];
    document.querySelectorAll('#ksEditFieldsList .ks-editor-field-row').forEach(r => {
      const k = r.querySelector('.ks-f-key').value.trim().replace(/[^a-zA-Z0-9_]/g, '_');
      const lbl = r.querySelector('.ks-f-label').value.trim();
      const t = r.querySelector('.ks-f-type').value;
      if (k) editorFields.push({ key: k, label: lbl || k, type: t });
    });

    bodyEl.innerHTML = `
      <div class="ctx-group">
        <label class="ctx-label">Localized Title (${escHtml(lang.toUpperCase())})</label>
        <input type="text" class="ctx-input" value="${escAttr(cur.title || '')}" placeholder="Translated title..." oninput="Chatty.updateKsI18nValue('${escAttr(lang)}','root','title',null,this.value)">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Localized Description (${escHtml(lang.toUpperCase())})</label>
        <input type="text" class="ctx-input" value="${escAttr(cur.description || '')}" placeholder="Translated description..." oninput="Chatty.updateKsI18nValue('${escAttr(lang)}','root','description',null,this.value)">
      </div>
      ${editorFields.map(ef => {
        const fv = curFields[ef.key] || {};
        const showPh = ['text', 'textarea', 'number'].includes(ef.type);
        return `
          <div style="padding:8px; border:1px dashed var(--border); border-radius:var(--radius); margin-bottom:8px;">
            <div style="font-family:var(--mono); font-size:0.64rem; color:var(--amber); margin-bottom:5px;"><code>${escHtml(ef.key)}</code> (${escHtml(ef.label)})</div>
            <div style="display:grid; grid-template-columns:${showPh ? '1fr 1fr' : '1fr'}; gap:6px;">
              <input type="text" class="ctx-input" value="${escAttr(fv.label || '')}" placeholder="Label (${escHtml(lang.toUpperCase())})" oninput="Chatty.updateKsI18nValue('${escAttr(lang)}','fields','${escAttr(ef.key)}','label',this.value)">
              ${showPh ? `<input type="text" class="ctx-input" value="${escAttr(fv.placeholder || '')}" placeholder="Placeholder (${escHtml(lang.toUpperCase())})" oninput="Chatty.updateKsI18nValue('${escAttr(lang)}','fields','${escAttr(ef.key)}','placeholder',this.value)">` : ''}
            </div>
          </div>
        `;
      }).join('')}
    `;
  }

  function insertKsVar(varName) {
    const ta = document.getElementById('ksEditPromptTpl');
    if (!ta) return;
    const tag = `{{${varName}}}`;
    const start = ta.selectionStart ?? ta.value.length;
    const end = ta.selectionEnd ?? ta.value.length;
    ta.value = ta.value.slice(0, start) + tag + ta.value.slice(end);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = start + tag.length;
  }

  async function saveKickstarterForm() {
    const fields = [];
    document.querySelectorAll('#ksEditFieldsList .ks-editor-field-row').forEach(r => {
      const key = r.querySelector('.ks-f-key').value.trim().replace(/[^a-zA-Z0-9_]/g, '_');
      const label = r.querySelector('.ks-f-label').value.trim();
      const type = r.querySelector('.ks-f-type').value;
      if (!key || !label) return;
      const obj = {
        key, label, type,
        required: !!r.querySelector('.ks-f-req').checked,
        default: r.querySelector('.ks-f-def').value,
        placeholder: r.querySelector('.ks-f-ph').value,
      };
      if (r.dataset.isAdvanced === '1') obj.is_advanced = true;
      if (r.dataset.inline === '1') obj.inline = true;
      const opts = r.querySelector('.ks-f-opts').value.trim();
      if (type === 'select' && opts) obj.options = opts.split(',').map(s => s.trim()).filter(Boolean);
      if (type === 'textarea') {
        const hp = r.querySelector('.ks-f-helper')?.value || '';
        if (hp) obj.helper_preset = hp;
      }
      if (type === 'wtf_workflow_select') {
        const cats = Array.from(r.querySelectorAll('.ks-f-wf-cat:checked')).map(cb => cb.value).filter(Boolean);
        if (cats.length > 0) obj.allowed_categories = cats;
      }
      fields.push(obj);
    });

    const payload = {
      id: parseInt(document.getElementById('ksEditId').value, 10) || 0,
      title: document.getElementById('ksEditTitle').value.trim(),
      slug: document.getElementById('ksEditSlug').value.trim(),
      description: document.getElementById('ksEditDesc').value.trim(),
      is_enabled: document.getElementById('ksEditEnabled').checked,
      requires_agent_mode: document.getElementById('ksEditReqAgent').checked,
      is_default: document.getElementById('ksEditIsDefault').checked,
      fields,
      prompt_template: document.getElementById('ksEditPromptTpl').value,
      i18n: _ksEditI18n,
    };

    try {
      const r = await api({ action: 'save_kickstarter', kickstarter: payload });
      _kickstarters = r.kickstarters || [];
      toast('Kickstarter saved ✓', 'success');
      renderKickstartersAdminList();
      showKsListView();
    } catch (e) { toast('Save failed: ' + e.message, 'error'); }
  }

  async function deleteCurrentKickstarter() {
    const id = parseInt(document.getElementById('ksEditId').value, 10) || 0;
    if (!id) return;
    await deleteKickstarter(id);
    showKsListView();
  }

  // ── SAGE SYSTEM UPDATER ────────────────────────────────────────────────
  let _updaterPollTimer = null;

  async function openUpdaterModal() {
    closeFlyouts();
    const modal = document.getElementById('updaterModal');
    if (modal) modal.classList.add('open');
    checkUpdates(false);
  }

  async function checkUpdates(showToast = false) {
    const noticeEl = document.getElementById('updaterNotice');
    const hashEl = document.getElementById('updaterLocalHash');
    const dateEl = document.getElementById('updaterLocalDate');
    const badgeEl = document.getElementById('updaterFlyoutBadge');
    const clPanel = document.getElementById('updaterChangelogPanel');
    const clList = document.getElementById('updaterChangelogList');
    const btnUpdate = document.getElementById('btnStartUpdate');

    try {
      if (noticeEl) noticeEl.textContent = 'Checking GitHub repository...';
      const r = await fetch('/sage_updater_api.php?action=check');
      const d = await r.json();
      if (!d.success) throw new Error(d.error || 'Check failed');

      if (hashEl) hashEl.textContent = d.local_hash || 'unknown';
      if (dateEl) dateEl.textContent = d.local_date || d.local_subject || '';

      if (d.is_updating) {
        if (noticeEl) noticeEl.innerHTML = '<span style="color:var(--amber);">An update is currently running in the background...</span>';
        if (btnUpdate) btnUpdate.style.display = 'none';
        startUpdaterLogPolling();
        return;
      }

      const canUpdate = (d.can_update !== false);
      if (!canUpdate) {
        if (btnUpdate) {
          btnUpdate.disabled = true;
          btnUpdate.style.opacity = '0.4';
          btnUpdate.style.cursor = 'not-allowed';
          btnUpdate.title = d.lock_reason || 'Updates locked on this host';
        }
        if (noticeEl) {
          noticeEl.innerHTML = `<span style="color:var(--amber);font-weight:700;">${escHtml(d.lock_reason || 'Dev Protection Active')}</span>` +
            (d.has_update ? `<br><small style="color:var(--text-dim);">Remote commit ${escHtml(d.remote_hash)} is available.</small>` : '');
        }
      } else if (btnUpdate) {
        btnUpdate.disabled = false;
        btnUpdate.style.opacity = '1';
        btnUpdate.style.cursor = 'pointer';
        btnUpdate.title = 'Apply Update';
      }

      if (d.remote_error) {
        if (badgeEl) badgeEl.style.display = 'none';
        if (btnUpdate) btnUpdate.style.display = 'none';
        if (clPanel) clPanel.style.display = 'none';
        if (noticeEl && canUpdate) {
          noticeEl.innerHTML = `<span style="color:var(--red);">GitHub check warning: ${escHtml(d.remote_error)}</span>`;
        }
        return;
      }

      if (d.has_update) {
        if (badgeEl) badgeEl.style.display = 'inline-block';
        if (noticeEl && canUpdate) {
          noticeEl.innerHTML = `<span style="color:var(--green);font-weight:700;">New version available: ${escHtml(d.remote_hash)}</span>`;
        }
        if (btnUpdate) btnUpdate.style.display = 'inline-flex';

        if (clPanel && clList) {
          if (Array.isArray(d.changelog) && d.changelog.length > 0) {
            clPanel.style.display = 'block';
            clList.innerHTML = d.changelog.map(c => `
              <div style="margin-bottom:5px; padding-bottom:4px; border-bottom:1px dashed var(--border);">
                <strong style="color:var(--amber);">${escHtml(c.hash)}</strong>
                <span style="color:var(--text-dim);font-size:0.62rem;">[${escHtml(c.date)}]</span>:
                <span style="color:var(--text);">${escHtml(c.message)}</span>
              </div>
            `).join('');
          } else {
            clPanel.style.display = 'none';
          }
        }
        if (showToast) toast(`New update available: ${d.remote_hash}`, 'info');
      } else {
        if (badgeEl) badgeEl.style.display = 'none';
        if (noticeEl) noticeEl.innerHTML = '<span style="color:var(--text-dim);">System is up to date with GitHub main ✓</span>';
        if (btnUpdate) btnUpdate.style.display = 'none';
        if (clPanel) clPanel.style.display = 'none';
        if (showToast) toast('System is up to date ✓', 'success');
      }
    } catch (e) {
      if (noticeEl) noticeEl.innerHTML = `<span style="color:var(--red);">Error checking updates: ${escHtml(e.message)}</span>`;
      if (showToast) toast('Update check failed: ' + e.message, 'error');
    }
  }

  async function startUpdate() {
    if (!confirm('Start SAGE update now?\n\nCode will be pulled from GitHub main, dependencies checked, and database safely migrated.')) return;
    const btn = document.getElementById('btnStartUpdate');
    if (btn) {
      btn.disabled = true;
      btn.style.opacity = '0.5';
    }

    try {
      const r = await fetch('/sage_updater_api.php?action=start_update', { method: 'POST' });
      const d = await r.json();
      if (!d.success) throw new Error(d.error || 'Failed to start update');
      startUpdaterLogPolling();
      toast('Update started in background', 'info');
    } catch (e) {
      if (btn) {
        btn.disabled = false;
        btn.style.opacity = '1';
      }
      toast('Start failed: ' + e.message, 'error');
    }
  }

  function startUpdaterLogPolling() {
    const termPanel = document.getElementById('updaterTerminalPanel');
    const logBox = document.getElementById('updaterLogBox');
    const spinEl = document.getElementById('updaterStatusSpinner');
    const btn = document.getElementById('btnStartUpdate');
    if (termPanel) termPanel.style.display = 'block';
    if (btn) btn.style.display = 'none';

    if (_updaterPollTimer) clearInterval(_updaterPollTimer);
    _updaterPollTimer = setInterval(async () => {
      try {
        const r = await fetch('/sage_updater_api.php?action=poll_log');
        const d = await r.json();
        if (d.success) {
          if (logBox) {
            logBox.textContent = d.log || '';
            logBox.scrollTop = logBox.scrollHeight;
          }
          if (!d.is_running) {
            clearInterval(_updaterPollTimer);
            _updaterPollTimer = null;
            const logTxt = String(d.log || '');
            const failed = (d.status && d.status.ok === false) || logTxt.includes('[-] ABORT:');
            if (spinEl) {
              spinEl.textContent = failed ? 'Failed ✕' : 'Completed ✓';
              spinEl.style.color = failed ? 'var(--red)' : 'var(--green)';
            }
            checkUpdates(false);
            if (failed) {
              toast('Update aborted — check console log', 'error');
            } else {
              setTimeout(() => {
                if (confirm('Update completed successfully! Reload page now?')) {
                  window.location.reload();
                }
              }, 1200);
            }
          }
        }
      } catch (e) {}
    }, 1500);
  }

  // ── SCHEDULER HEARTBEAT, LOGS & LOCKS MODAL ────────────────────────────
  let _schedLogTimer = null;
  let _schedFilesTimer = null;
  let _schedAutoRefresh = true;
  let _schedCurLog = '';

  async function pollSchedulerHeartbeat() {
    try {
      const r = await fetch('/wtf_api.php?action=scheduler_heartbeat');
      const d = await r.json();
      const pill = document.getElementById('chattySchedPill');
      if (!pill) return;
      if (!d.last_seen) {
        pill.classList.remove('alive');
        pill.title = 'Scheduler: offline';
        return;
      }
      const lastSeen = new Date(d.last_seen + ' Z');
      const serverNow = new Date(d.server_time + ' Z');
      const diffSec = (serverNow - lastSeen) / 1000;
      const alive = diffSec <= 15;
      pill.classList.toggle('alive', alive);
      pill.title = alive ? `Scheduler alive (${Math.round(diffSec)}s ago) — tap for Logs & Locks` : `Scheduler stale (${Math.round(diffSec)}s ago) — tap for Logs & Locks`;
    } catch (e) {}
  }

  async function openSchedModal(tab = 'logs') {
    document.getElementById('chattySchedModal').classList.add('open');
    switchSchedTab(tab);
  }

  function closeSchedModal() {
    document.getElementById('chattySchedModal').classList.remove('open');
    stopSchedTimers();
  }

  function switchSchedTab(tab) {
    const isLogs = (tab === 'logs');
    document.getElementById('schedTabLogs').classList.toggle('active', isLogs);
    document.getElementById('schedTabLocks').classList.toggle('active', !isLogs);
    document.getElementById('schedLogsPane').style.display = isLogs ? 'flex' : 'none';
    document.getElementById('schedLocksPane').style.display = isLogs ? 'none' : 'flex';
    if (isLogs) {
      fetchSchedLogFiles().then(() => refreshSchedLog(true));
      if (_schedAutoRefresh) startSchedTimers();
    } else {
      stopSchedTimers();
      loadSchedLocks();
    }
  }

  function startSchedTimers() {
    if (!_schedLogTimer) _schedLogTimer = setInterval(() => refreshSchedLog(false), 2000);
    if (!_schedFilesTimer) _schedFilesTimer = setInterval(fetchSchedLogFiles, 10000);
  }

  function stopSchedTimers() {
    if (_schedLogTimer) { clearInterval(_schedLogTimer); _schedLogTimer = null; }
    if (_schedFilesTimer) { clearInterval(_schedFilesTimer); _schedFilesTimer = null; }
  }

  async function fetchSchedLogFiles() {
    try {
      const r = await fetch('/wtf_api.php?action=list_log_files');
      const d = await r.json();
      const files = d.files || [];
      const sel = document.getElementById('chattyLogSelect');
      if (!sel) return;
      if (files.length > 0) {
        const cur = sel.value || _schedCurLog;
        sel.innerHTML = files.map(f => `<option value="${escAttr(f)}">${escHtml(f)}</option>`).join('');
        if (cur && files.includes(cur)) {
          sel.value = cur;
          _schedCurLog = cur;
        } else {
          _schedCurLog = files[0];
          sel.value = _schedCurLog;
        }
      } else {
        sel.innerHTML = '<option value="">No logs found</option>';
        _schedCurLog = '';
      }
    } catch (e) {}
  }

  async function refreshSchedLog(forceBottom = false) {
    if (!_schedCurLog) return;
    try {
      const r = await fetch('/wtf_api.php?action=fetch_log_file&file=' + encodeURIComponent(_schedCurLog));
      const d = await r.json();
      const box = document.getElementById('chattyLogBox');
      if (!box) return;
      const nearBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 30;
      box.textContent = d.content || '';
      if ((_schedAutoRefresh && nearBottom) || forceBottom) {
        box.scrollTop = box.scrollHeight;
      }
    } catch (e) {}
  }

  function changeSchedLogFile() {
    _schedCurLog = document.getElementById('chattyLogSelect').value;
    document.getElementById('chattyLogBox').textContent = 'Loading...';
    refreshSchedLog(true);
  }

  function toggleSchedLogRefresh() {
    _schedAutoRefresh = !_schedAutoRefresh;
    const btn = document.getElementById('btnChattyLogRefresh');
    if (btn) btn.innerHTML = _schedAutoRefresh ? '<i class="bi bi-pause-fill"></i>' : '<i class="bi bi-play-fill"></i>';
    if (_schedAutoRefresh) {
      startSchedTimers();
      refreshSchedLog(true);
    } else {
      stopSchedTimers();
    }
  }

  function copySchedLog() {
    const txt = document.getElementById('chattyLogBox')?.textContent || '';
    if (!txt) return;
    navigator.clipboard?.writeText(txt).then(() => toast('Log copied', 'success', 1500)).catch(() => {});
  }

  function scrollSchedLogBottom() {
    const box = document.getElementById('chattyLogBox');
    if (box) box.scrollTop = box.scrollHeight;
  }

  async function loadSchedLocks() {
    const tbody = document.getElementById('chattyLocksBody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-dim);padding:20px;">Loading locks...</td></tr>';
    try {
      const r = await fetch('/wtf_api.php?action=get_global_locks');
      const d = await r.json();
      const locks = d.locks || [];
      if (!locks.length) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-dim);padding:24px;">All clear. No active locks found.</td></tr>';
        return;
      }
      tbody.innerHTML = locks.map(l => `
        <tr>
          <td><strong>${escHtml(l.task_name || ('#' + l.task_id))}</strong><br><small style="color:var(--text-dim);">#${l.task_id}</small></td>
          <td><span style="background:var(--bg);padding:2px 5px;border-radius:3px;">${escHtml(l.lock_key)}</span></td>
          <td>${l.age_seconds}s</td>
          <td>${l.ttl_seconds > 0 ? l.ttl_seconds + 's' : '<span style="color:var(--red);">Expired</span>'}</td>
          <td>${l.pid || '-'}</td>
          <td><button class="btn-danger" style="padding:3px 8px;min-height:26px;font-size:0.66rem;" onclick="Chatty.releaseSchedLock(${l.id})">Release</button></td>
        </tr>`).join('');
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="6" style="color:var(--red);padding:20px;">Error: ${escHtml(e.message)}</td></tr>`;
    }
  }

  async function releaseSchedLock(lockId) {
    if (!confirm('Force release this lock?')) return;
    try {
      const r = await fetch('/wtf_api.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'release_lock', lock_id: lockId })
      });
      const d = await r.json();
      if (d.success) { toast('Lock released', 'success'); loadSchedLocks(); }
      else toast('Release failed', 'error');
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  async function cleanupSchedLocks() {
    try {
      const r = await fetch('/wtf_api.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'cleanup_locks' })
      });
      const d = await r.json();
      toast(`Cleaned up ${d.count || 0} expired lock(s)`, 'success');
      loadSchedLocks();
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  // ── Init ─────────────────────────────────────────────────────────────
  async function init() {
    pollWtfPill();
    setInterval(pollWtfPill, 3500);
    pollSchedulerHeartbeat();
    setInterval(pollSchedulerHeartbeat, 10000);
    setTimeout(() => checkUpdates(false), 5000);
    await populateModelSelect();
    await loadToolsCatalog();
    await loadRecipesCatalog();

    window.addEventListener('message', e => {
      if (!e.data) return;
      if (e.data.type === 'SAGE_TAB_VISIBLE') {
        _isChattyVisible = true;
        markAllAsRead();
      } else if (e.data.type === 'SAGE_TAB_HIDDEN') {
        _isChattyVisible = false;
      } else if (e.data.type === 'SAGE_ACTIVE_TAB' && e.data.tab) {
        _activeSageTab = e.data.tab;
        syncHeaderSageTabUI();
      } else if (e.data.type === 'SAGE_CUSTOM_TABS') {
        renderHeaderCustomTabs(e.data.tabs || []);
      } else if (e.data.type === 'SAGE_SETTINGS_SAVED') {
        const mainIf = document.getElementById('sageToolsIframe');
        if (mainIf && mainIf.contentWindow && isIframeOnSageDashboard()) {
          mainIf.contentWindow.postMessage({ type: 'SAGE_RELOAD_SETTINGS' }, '*');
        }
      }
    });

    if (window.self !== window.top) {
      window.parent.postMessage({ type: 'CHATTY_READY' }, '*');
    }

    try {
      const data = await api({ action: 'load_state' }, 'GET');
      if (data.success && data.state) {
        if (data.state.chat_session_id) _chatSessionId = data.state.chat_session_id;

        if (data.state.chat_sessions) {
          _chatSessions = data.state.chat_sessions;
          const cur = _chatSessions.find(c => c.id === _chatSessionId);
          if (cur) _chatSessionTitle = cur.title;
        }

        if (data.state.settings) {
          _settings = Object.assign(_settings, data.state.settings);
          ensureModelOption(_settings.model || 'openai');
          document.getElementById('setSystemPrompt').value = _settings.system_prompt || '';

          const muteChk = document.getElementById('setMuteNotifs');
          if (muteChk) muteChk.checked = _settings.mute_notifications;
          _muteNotifs = _settings.mute_notifications;
          syncAgentModeUI();
          const lSelLoaded = document.getElementById('setLandingMode');
          if (lSelLoaded) lSelLoaded.value = getLandingMode();
          syncStudioReturnBar();
        }

        _plan = data.state.plan || null;
        renderAgentPlan();

        if (data.state.conversation && data.state.conversation.length > 0) {
          _conversation = data.state.conversation;
          redrawConversation(true);

          const isActivelyGenerating = !!data.state.is_generating;
          const lastMsg = _conversation[_conversation.length - 1];
          const isRecent = lastMsg && (Date.now() - (lastMsg.ts || 0) < 60 * 60 * 1000);

          if (isActivelyGenerating && isRecent) {
            addLoadingBubble();
            _isLoading = true;
            setMainButtonLoading(true);
            startPolling(_chatSessionId);
          } else {
            stopWaitingLocal();
          }
        }
      }
      await loadChatSessions(1);
    } catch(e) { console.error('Chatty Load Error:', e); }

    
    const lSel = document.getElementById('setLandingMode');
    if (lSel) lSel.value = getLandingMode();
    syncStudioReturnBar();
    
    bindPager('chatSessionsList', p => loadChatSessions(p));

    document.querySelectorAll('.left-tab').forEach(btn => {
      btn.addEventListener('click', () => setLeftTab(btn.dataset.ltab));
    });

    const msgInput = document.getElementById('msgInput');
    msgInput.addEventListener('input', () => autoResizeTextarea(msgInput));

    msgInput.addEventListener('keydown', e => {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
        e.preventDefault();
        handleSendOrStop();
      }
    });

    const renameInput = document.getElementById('renameChatTitle');
    if (renameInput) {
      renameInput.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
          e.preventDefault();
          saveRenameChat();
        }
      });
    }

    document.getElementById('fileInput').addEventListener('change', (e) => {
      for (let f of e.target.files) attachFile(f);
      e.target.value = '';
    });

    document.querySelectorAll('.wi-modal-overlay').forEach(overlay => {
      overlay.addEventListener('click', e => {
        if (e.target === overlay) {
          if (overlay.id === 'miniGraphModal') closeMiniGraphModal();
          else if (overlay.id === 'chattySchedModal') closeSchedModal();
          else overlay.classList.remove('open');
        }
      });
    });

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') {
        const sageOverlay = document.getElementById('sageToolsOverlay');
        if (sageOverlay && sageOverlay.style.display === 'flex') {
          toggleSageOverlay();
          return;
        }
        closeFlyouts();
        document.querySelectorAll('.wi-modal-overlay.open').forEach(m => {
          if (m.id === 'miniGraphModal') closeMiniGraphModal();
          else if (m.id === 'chattySchedModal') closeSchedModal();
          else m.classList.remove('open');
        });
      }
    });

    const themeIcon = document.getElementById('themeIcon');
    if (themeIcon) {
      themeIcon.textContent = document.documentElement.getAttribute('data-theme') === 'dark' ? '☀️' : '🌙';
    }
    const themeBtn = document.getElementById('themeToggle');
    if (themeBtn) {
      themeBtn.addEventListener('click', toggleTheme);
    }
    
  }

  return {
    init, sendMessage, handleSendOrStop, stopWaiting, retryMessage, toggleFlyout, closeFlyouts,
    saveSettings, clearConversation,
    loadChat, deleteChat, renderChatSessionsList,
    copyMsg, copyCode, toggleTheme, closeModal, toast,
    openRenameChatModal, saveRenameChat,
    removeFile, downloadChat, triggerDownload, openMiniGraphModal, closeMiniGraphModal, loadInlineGallery, unloadInlineGallery, branchChat, cloneChat, deleteMsg, manualMarkAllAsRead,
    scrollToMessage, loadEarlierMessages,
    quickToggleAgentMode, cycleToolProfile, onSettingLiveChange, onLandingModeChange, stayInProMode, openSettingsFlyout, openSageTab, openSageDashboard, openSageSettingsModal, openUpdaterModal, checkUpdates, startUpdate,
    openToolsModal, showToolsListView, renderToolsList,
    toggleTool, deleteTool, seedDefaultTools, openToolEditor, onToolTypeChange,
    syncTypeConfigToJson, insertToolParamPreset, validateToolJsonFields,
    saveToolForm, deleteCurrentTool,
    openRecipesModal, showRecipesListView, renderRecipesList,
    useRecipe, toggleRecipe, deleteRecipe, syncDefaultRecipes,
    openRecipeEditor, saveRecipeForm, deleteCurrentRecipe, openWtfMonitorModal, refreshWtfMonitor, changeWtfMonRun, controlWtfRun, controlWtfStep, openKickstartModal, onSelectKickstarter, onKsWorkflowChange, attachFileToKsField, enableAgentModeFromKickstart, launchKickstart, openKickstartersAdminModal, showKsListView, renderKickstartersAdminList, openKickstarterEditor, addKsEditorField, moveKsEditorField, updateKsFieldMoveButtons, refreshKsVarChips, insertKsVar, switchKsI18nLang, updateKsI18nValue, saveKickstarterForm, toggleKickstarter, setDefaultKickstarter, deleteKickstarter, deleteCurrentKickstarter, seedDefaultKickstarters, openSchedModal, closeSchedModal, switchSchedTab, changeSchedLogFile, toggleSchedLogRefresh, copySchedLog, scrollSchedLogBottom, loadSchedLocks, releaseSchedLock, cleanupSchedLocks, toggleSageOverlay, handleSageOverlayTap
  };
})();

document.addEventListener('DOMContentLoaded', function() {
  if (typeof window.Chatty !== 'undefined' && window.Chatty.pollWtfPill) window.Chatty.pollWtfPill();
  if (typeof window.Chatty !== 'undefined' && window.Chatty.init) {
    window.Chatty.init();
  }
});
</script>

</body>
</html>
