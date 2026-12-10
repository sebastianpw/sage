<?php
// public/studio.php
// ─────────────────────────────────────────────────────────────────────────────
// SAGE STUDIO — Guided Creator Workspace
// Webshop/order-form Kickstarter launcher with payload staging & auto-workflow
// detection + Live WTF monitor & PDF download + Multi-model AI Assistant.
// Shares exact same chatty_api.php and wtf_api.php backend as Chatty/WTF.
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }

$studioLanguages = [];
try {
    global $pdo;
    if (isset($pdo) && $pdo instanceof PDO) {
        $stLang = $pdo->query("SELECT code, name, is_main FROM system_languages ORDER BY is_main DESC, code ASC");
        if ($stLang) {
            $studioLanguages = $stLang->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }
} catch (\Throwable $e) {}
if (empty($studioLanguages)) {
    $studioLanguages = [
        ['code' => 'en', 'name' => 'English', 'is_main' => 1],
        ['code' => 'de', 'name' => 'Deutsch', 'is_main' => 0],
        ['code' => 'pt', 'name' => 'Portugues', 'is_main' => 0],
    ];
}
$mainLangCode = 'en';
foreach ($studioLanguages as $sl) {
    if (!empty($sl['is_main'])) {
        $mainLangCode = strtolower((string)$sl['code']);
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.8, viewport-fit=cover">
<title>SAGE Studio</title>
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

/* Header */
.st-header {
  height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between;
  padding: 0 14px; background: var(--surface); border-bottom: 1px solid var(--border); gap: 8px;
}
.st-brand {
  display: flex; align-items: center; gap: 9px; font-weight: 800; font-size: 0.95rem;
  color: var(--text-bright); letter-spacing: 0.5px;
}
.st-brand-badge {
  width: 30px; height: 30px; border-radius: var(--radius); background: var(--teal-dim);
  border: 1px solid var(--teal); color: var(--teal); display: flex; align-items: center; justify-content: center;
}
.st-header-actions { display: flex; align-items: center; gap: 6px; }
.btn-hdr {
  height: 32px; padding: 0 10px; border-radius: var(--radius); border: 1px solid var(--border);
  background: var(--card); color: var(--text-dim); font-family: var(--mono); font-size: 0.7rem;
  cursor: pointer; display: inline-flex; align-items: center; gap: 5px; text-decoration: none;
  transition: all 0.15s;
}
.btn-hdr:hover { border-color: var(--teal); color: var(--teal); }

/* Language Pill (matches magazine public pages) */
.st-lang-pill {
  height: 32px; padding: 0 9px; border-radius: 16px; border: 1px solid var(--border);
  background: var(--card); color: var(--text); font-family: var(--mono); font-size: 0.7rem;
  display: inline-flex; align-items: center; gap: 4px; transition: border-color 0.15s;
}
.st-lang-pill:hover, .st-lang-pill:focus-within { border-color: var(--teal); }
.st-lang-pill select {
  background: transparent; border: none; color: var(--text-bright); font-family: var(--mono);
  font-size: 0.7rem; font-weight: 700; text-transform: uppercase; cursor: pointer; outline: none;
  padding-right: 2px;
}
.st-lang-pill select option { background: var(--card); color: var(--text-bright); }

/* Workspace Popover Menu (replaces accidental-tap link in top-right) */
.st-menu-wrap { position: relative; }
.st-menu-dropdown {
  position: absolute; top: calc(100% + 8px); right: 0; width: 268px;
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

/* Primary Nav Tabs */
.st-nav {
  display: flex; gap: 6px; padding: 8px 14px; background: var(--surface);
  border-bottom: 1px solid var(--border); flex-shrink: 0;
}
.st-tab-btn {
  flex: 1; padding: 9px 10px; border-radius: var(--radius); border: 1px solid var(--border);
  background: var(--card); color: var(--text-dim); font-family: var(--mono); font-size: 0.74rem;
  font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 6px;
  transition: all 0.15s;
}
.st-tab-btn.active {
  background: var(--teal-dim); border-color: var(--teal); color: var(--teal);
}
.st-badge {
  background: var(--teal); color: #000; border-radius: 10px; padding: 0 6px;
  font-size: 0.65rem; font-weight: 700; display: none;
}
.st-badge.show { display: inline-block; }

/* Panes */
.st-main { flex: 1; min-height: 0; position: relative; overflow: hidden; }
.st-pane { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 16px; }
.st-pane.active { display: block; }
.st-pane.create-pane { padding: 0; display: none; flex-direction: column; overflow: hidden; }
.st-pane.create-pane.active { display: flex; }
.st-create-scroll { flex: 1; min-height: 0; overflow-y: auto; padding: 16px; -webkit-overflow-scrolling: touch; }
.st-create-scroll .st-container { padding-bottom: 12px; }
.st-sticky-cta {
  flex-shrink: 0;
  background: var(--surface);
  border-top: 1px solid var(--border);
  padding: 10px 16px calc(10px + env(safe-area-inset-bottom, 0px));
  box-shadow: 0 -6px 20px rgba(0,0,0,0.22);
  z-index: 20;
}
.st-sticky-cta-inner { max-width: 820px; margin: 0 auto; }
.st-pane.chat-pane { padding: 0; display: none; flex-direction: column; overflow: hidden; }
.st-pane.chat-pane.active { display: flex; }

.st-container { max-width: 820px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px; padding-bottom: 30px; }

/* Order Form Cards */
.st-section-title {
  font-family: var(--mono); font-size: 0.68rem; color: var(--teal); text-transform: uppercase;
  letter-spacing: 1.5px; margin-bottom: 8px; font-weight: 700;
}
.ks-cards-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 10px; }
.ks-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius-lg);
  padding: 13px; cursor: pointer; transition: all 0.15s; display: flex; flex-direction: column; gap: 6px;
}
.ks-card:hover { border-color: var(--teal); background: var(--card-hover); }
.ks-card.selected { border-color: var(--teal); background: var(--teal-dim); box-shadow: 0 0 0 1px var(--teal); }
.ks-card-title { font-weight: 700; font-size: 0.92rem; color: var(--text-bright); display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.ks-card-desc { font-size: 0.78rem; color: var(--text-dim); line-height: 1.45; }

.st-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 16px;
}
.f-group { margin-bottom: 14px; }
.f-group:last-child { margin-bottom: 0; }
.ks-inline-row {
  display: grid;
  grid-template-columns: var(--ks-cols-tpl, repeat(3, minmax(0, 1fr)));
  gap: 8px;
  align-items: end;
  margin-bottom: 14px;
}
.ks-inline-row:last-child { margin-bottom: 0; }
.ks-inline-row > .f-group { margin-bottom: 0; min-width: 0; }
.ks-inline-row .f-label { font-size: 0.62rem; letter-spacing: 0.5px; line-height: 1.25; }
.ks-inline-row .f-input, .ks-inline-row .f-select { padding: 9px 7px; min-width: 0; }
.f-label-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
.f-label { font-family: var(--mono); font-size: 0.68rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; }
.f-input, .f-select, .f-textarea {
  width: 100%; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
  color: var(--text-bright); font-family: var(--mono); font-size: 0.78rem; padding: 9px 11px;
}
.f-textarea { min-height: 110px; resize: vertical; line-height: 1.5; }
.f-input:focus, .f-select:focus, .f-textarea:focus { outline: none; border-color: var(--teal); }
.f-attach-btn {
  padding: 3px 9px; border-radius: 5px; border: 1px solid var(--teal); background: var(--teal-dim);
  color: var(--teal); font-family: var(--mono); font-size: 0.66rem; font-weight: 700; cursor: pointer;
}
.f-attach-btn:hover { background: var(--teal); color: #000; }

.order-preview {
  background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius);
  padding: 12px 14px;
}
.order-steps-list { display: flex; flex-direction: column; gap: 6px; margin-top: 8px; }
.order-step-row { display: flex; align-items: flex-start; gap: 8px; font-size: 0.8rem; color: var(--text); }
.order-step-num {
  width: 20px; height: 20px; border-radius: 50%; background: var(--teal-dim); color: var(--teal);
  font-family: var(--mono); font-size: 0.66rem; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; margin-top: 1px;
}

.btn-launch {
  width: 100%; padding: 13px 18px; border-radius: var(--radius); border: none;
  background: var(--teal); color: #000; font-family: var(--mono); font-size: 0.85rem;
  font-weight: 700; text-transform: uppercase; letter-spacing: 1px; cursor: pointer;
  display: flex; align-items: center; justify-content: center; gap: 8px; transition: filter 0.15s;
}
.btn-launch:hover:not(:disabled) { filter: brightness(1.1); }
.btn-launch:disabled { opacity: 0.5; cursor: not-allowed; }

/* Progress Tracker */
.prog-bar-bg { width: 100%; height: 8px; background: var(--border); border-radius: 99px; overflow: hidden; margin: 10px 0; }
.prog-bar-fill { height: 100%; background: var(--teal); border-radius: 99px; transition: width 0.3s ease; }

.stage-row {
  padding: 12px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--surface);
  display: flex; flex-direction: column; gap: 6px;
}
.stage-row.active { border-color: var(--teal); background: var(--teal-dim); }
.stage-row.done { border-left: 3px solid var(--green); }
.stage-row.failed { border-left: 3px solid var(--red); }
.stage-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.stage-title { font-weight: 700; font-size: 0.88rem; color: var(--text-bright); }
.stage-desc { font-size: 0.76rem; color: var(--text-dim); }

.chip {
  font-family: var(--mono); font-size: 0.62rem; padding: 2px 8px; border-radius: 12px;
  border: 1px solid var(--border-glow); text-transform: uppercase; white-space: nowrap;
}
.chip.running, .chip.active { color: var(--teal); border-color: var(--teal); background: var(--teal-dim); }
.chip.done { color: var(--green); border-color: var(--green); background: var(--green-dim); }
.chip.failed, .chip.cancelled { color: var(--red); border-color: var(--red); background: var(--red-dim); }
.chip.paused { color: var(--amber); border-color: var(--amber); background: var(--amber-dim); }

.st-subcard {
  margin-top: 6px; padding: 8px 10px; background: var(--card);
  border: 1px solid var(--border); border-radius: var(--radius);
  font-family: var(--mono); font-size: 0.72rem;
}
.st-subcard summary {
  cursor: pointer; color: var(--teal); font-weight: 700; user-select: none;
  list-style: none; display: flex; align-items: center; gap: 6px;
}
.st-subcard summary::-webkit-details-marker { display: none; }
.st-subcard summary::before {
  content: '▸'; font-size: 0.72rem; transition: transform 0.15s; display: inline-block; flex-shrink: 0;
}
.st-subcard[open] > summary::before { transform: rotate(90deg); }
.st-subitem {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  padding: 5px 0; border-bottom: 1px dashed var(--border); font-size: 0.68rem;
}
.st-subitem:last-child { border-bottom: none; }
.st-sublog {
  margin-top: 5px; white-space: pre-wrap; word-break: break-word;
  font-size: 0.64rem; color: var(--text-dim); line-height: 1.4;
  max-height: 220px; overflow-y: auto;
}
.st-ev-row {
  display: flex; gap: 8px; padding: 3px 0; border-bottom: 1px dashed var(--border);
  font-size: 0.66rem; color: var(--text-dim); line-height: 1.4;
}
.st-ev-row:last-child { border-bottom: none; }
.st-ev-ts { color: var(--border-glow); width: 46px; flex-shrink: 0; }
.st-ev-msg { flex: 1; word-break: break-word; }
.st-ev-row.type-step_done .st-ev-msg { color: var(--green); }
.st-ev-row.type-step_failed .st-ev-msg { color: var(--red); }
.st-polli-bar {
  display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;
  padding: 9px 12px; border-radius: var(--radius); background: var(--surface); border: 1px solid var(--border);
  font-family: var(--mono); font-size: 0.69rem; margin-bottom: 10px;
}
.st-polli-chip {
  font-family: var(--mono); font-size: 0.6rem; padding: 1px 7px; border-radius: 10px;
  border: 1px solid rgba(167,139,250,0.45); background: var(--violet-dim); color: var(--violet); white-space: nowrap;
}
.st-polli-chip.paid { border-color: var(--green); background: var(--green-dim); color: var(--green); }
.st-polli-tbl { width: 100%; border-collapse: collapse; font-family: var(--mono); font-size: 0.64rem; margin-top: 6px; }
.st-polli-tbl th { text-align: left; padding: 4px 5px; border-bottom: 1px solid var(--border); color: var(--text-dim); }
.st-polli-tbl td { padding: 4px 5px; border-bottom: 1px dashed var(--border); color: var(--text); }

.pdf-hero {
  background: var(--green-dim); border: 1px solid var(--green); border-radius: var(--radius);
  padding: 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
}
.btn-pdf {
  padding: 8px 16px; border-radius: var(--radius); background: var(--green); color: #000;
  font-family: var(--mono); font-size: 0.76rem; font-weight: 700; text-decoration: none;
  display: inline-flex; align-items: center; gap: 6px; transition: filter 0.15s;
}
.btn-pdf:hover { filter: brightness(1.1); }
.btn-sec {
  padding: 6px 12px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card);
  color: var(--text); font-family: var(--mono); font-size: 0.7rem; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;
}
.btn-sec:hover { border-color: var(--teal); color: var(--teal); }

/* Chat Pane */
.chat-topbar {
  padding: 8px 14px; background: var(--card); border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0;
}
.chat-feed { flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 12px; }
.c-msg { display: flex; gap: 10px; max-width: 840px; width: 100%; margin: 0 auto; }
.c-msg.user { flex-direction: row-reverse; }
.c-av {
  width: 30px; height: 30px; border-radius: var(--radius); display: flex; align-items: center;
  justify-content: center; font-family: var(--mono); font-size: 0.72rem; font-weight: 700; flex-shrink: 0;
}
.c-msg.user .c-av { background: var(--violet-dim); border: 1px solid var(--violet); color: var(--violet); }
.c-msg.assistant .c-av { background: var(--teal-dim); border: 1px solid var(--teal); color: var(--teal); }
.c-bubble {
  padding: 11px 14px; border-radius: var(--radius-lg); max-width: calc(100% - 46px);
  font-size: 0.88rem; line-height: 1.65; word-break: break-word;
}
.c-msg.user .c-bubble { background: var(--violet-dim); border: 1px solid var(--violet); color: var(--text-bright); }
.c-msg.assistant .c-bubble { background: var(--card); border: 1px solid var(--border); color: var(--text); }
.c-tool-pill {
  max-width: 840px; width: 100%; margin: 0 auto; padding-left: 40px;
  font-family: var(--mono); font-size: 0.68rem; color: var(--text-dim);
}
.c-tool-pill details { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 5px 10px; }
.c-tool-pill summary { cursor: pointer; color: var(--amber); }
.c-tool-pill pre { margin-top: 6px; white-space: pre-wrap; max-height: 200px; overflow-y: auto; font-size: 0.66rem; color: var(--text); }

.chat-input-wrap {
  padding: 10px 14px; background: var(--surface); border-top: 1px solid var(--border);
  display: flex; flex-direction: column; gap: 8px; flex-shrink: 0;
}
.chat-input-row { display: flex; gap: 8px; align-items: flex-end; max-width: 840px; width: 100%; margin: 0 auto; }
.chat-ta {
  flex: 1; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
  color: var(--text-bright); font-family: var(--sans); font-size: 0.9rem; padding: 10px 12px;
  resize: none; min-height: 44px; max-height: 180px;
}
.chat-ta:focus { outline: none; border-color: var(--teal); }
.btn-send {
  width: 44px; height: 44px; border-radius: var(--radius); border: none;
  background: var(--teal); color: #000; font-size: 16px; cursor: pointer; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; transition: all 0.15s;
}
.btn-send.stop { background: var(--red); color: #fff; }

/* Helper Trigger Buttons & Rich Chat Plugins (Galleries, KG, Downloads, Code, TTS) */
.f-field-actions { display: flex; align-items: center; justify-content: flex-end; gap: 6px; margin-bottom: 5px; flex-wrap: wrap; }
.f-helper-btn {
  padding: 4px 10px; border-radius: 6px; border: 1px solid var(--violet); background: var(--violet-dim);
  color: var(--violet); font-family: var(--mono); font-size: 0.68rem; font-weight: 700; cursor: pointer;
  display: inline-flex; align-items: center; gap: 5px; transition: all 0.15s;
}
.f-helper-btn:hover { background: var(--violet); color: #000; }
.f-helper-btn.style { border-color: var(--amber); background: var(--amber-dim); color: var(--amber); }
.f-helper-btn.style:hover { background: var(--amber); color: #000; }

.c-msg-meta { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
.c-tts-btn {
  padding: 2px 8px; border-radius: 12px; border: 1px solid var(--border-glow); background: var(--surface);
  color: var(--text-dim); font-family: var(--mono); font-size: 0.66rem; cursor: pointer;
  display: inline-flex; align-items: center; gap: 4px; transition: all 0.15s;
}
.c-tts-btn:hover { border-color: var(--teal); color: var(--teal); }
.c-tts-btn.playing { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.c-tts-btn.loading { border-color: var(--amber); color: var(--amber); }
.c-use-btn {
  padding: 2px 8px; border-radius: 12px; border: 1px solid var(--teal); background: var(--teal-dim);
  color: var(--teal); font-family: var(--mono); font-size: 0.64rem; font-weight: 700; cursor: pointer;
  display: inline-flex; align-items: center; gap: 4px;
}
.c-use-btn:hover { background: var(--teal); color: #000; }

.code-block-wrapper { position: relative; margin: 10px 0; }
.code-copy-btn {
  position: absolute; top: 6px; right: 6px; background: var(--surface); border: 1px solid var(--border);
  color: var(--text-dim); border-radius: 4px; padding: 3px 8px; font-family: var(--mono); font-size: 0.64rem; cursor: pointer;
}
.code-copy-btn:hover { color: var(--teal); border-color: var(--teal); }
.code-block-wrapper pre {
  background: var(--bg); padding: 12px; padding-top: 34px; border-radius: var(--radius);
  overflow-x: auto; border: 1px solid var(--border); margin: 0;
}
.code-block-wrapper code { font-family: var(--mono); font-size: 0.76rem; }

.dl-card {
  margin-top: 8px; background: var(--card); border: 1px solid var(--green); border-radius: var(--radius);
  padding: 10px 12px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
}
.dl-card-icon {
  width: 34px; height: 34px; border-radius: var(--radius); background: var(--green-dim); color: var(--green);
  display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;
}
.dl-card-info { flex: 1; min-width: 140px; }
.dl-card-title { font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--text-bright); word-break: break-word; }
.dl-card-meta { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); margin-top: 2px; }
.dl-card-btn {
  padding: 7px 14px; border-radius: var(--radius); background: var(--green); color: #000; border: none;
  font-family: var(--mono); font-size: 0.72rem; font-weight: 700; cursor: pointer;
  display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0;
}
.dl-card.graph-card { border-color: var(--violet); }
.dl-card.graph-card .dl-card-icon { background: var(--violet-dim); color: var(--violet); }
.dl-card.graph-card .dl-card-btn { background: var(--violet); color: #000; }

.inline-gallery-card {
  margin-top: 8px; background: var(--card); border: 1px solid var(--border-glow);
  border-radius: var(--radius); overflow: hidden;
}
.inline-gallery-head {
  padding: 8px 12px; background: var(--surface); border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
}
.inline-gallery-title { font-family: var(--mono); font-size: 0.74rem; font-weight: 700; color: var(--text-bright); flex: 1; min-width: 120px; }
.inline-gallery-meta { font-family: var(--mono); font-size: 0.64rem; color: var(--text-dim); }
.inline-gallery-frame-wrap { position: relative; width: 100%; aspect-ratio: 18 / 22; max-height: 68dvh; background: var(--bg); }
.inline-gallery-frame-wrap > iframe,
.inline-gallery-frame-wrap > .inline-gallery-placeholder { position: absolute; inset: 0; width: 100%; height: 100%; }
.inline-gallery-placeholder {
  background: var(--surface); opacity: 0.84; display: flex; flex-direction: column;
  align-items: center; justify-content: center; gap: 8px; padding: 16px; text-align: center; cursor: pointer;
}
.inline-gallery-placeholder:hover { opacity: 1; background: var(--card-hover); }

.st-inject-card {
  margin-top: 8px; background: var(--teal-dim); border: 1px solid var(--teal);
  border-radius: var(--radius-lg); padding: 12px 14px; display: flex; flex-direction: column; gap: 8px;
}
.st-inject-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.st-inject-title { font-family: var(--mono); font-size: 0.74rem; font-weight: 700; color: var(--teal); }
.st-inject-preview {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 9px 11px; font-size: 0.8rem; color: var(--text-bright); line-height: 1.5; white-space: pre-wrap; max-height: 180px; overflow-y: auto;
}
.btn-inject-apply {
  padding: 8px 14px; border-radius: var(--radius); border: none; background: var(--green); color: #000;
  font-family: var(--mono); font-size: 0.72rem; font-weight: 700; cursor: pointer;
  display: inline-flex; align-items: center; gap: 6px; align-self: flex-start;
}
.btn-inject-apply:hover { filter: brightness(1.1); }

/* Guided Helper Modal */
.st-helper-modal { max-width: 860px; height: 90dvh; max-height: 90dvh; }
.st-helper-subbar {
  padding: 8px 14px; background: var(--card); border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0;
}
.st-helper-polli-wrap {
  padding: 6px 14px; background: var(--surface); border-bottom: 1px solid var(--border); flex-shrink: 0;
}
.st-helper-polli-wrap .st-subcard { margin-top: 0; padding: 6px 10px; }
.st-helper-polli-wrap .st-subcard summary { color: var(--violet); font-size: 0.68rem; flex-wrap: wrap; }
.st-helper-polli-scroll {
  margin-top: 7px; max-height: 185px; overflow-y: auto; overflow-x: auto;
  border-top: 1px dashed var(--border); padding-top: 4px;
}
.st-helper-polli-scroll .st-polli-tbl th {
  position: sticky; top: 0; background: var(--card); z-index: 2;
}
.st-helper-feed {
  flex: 1; min-height: 180px; overflow-y: auto; padding: 14px; display: flex; flex-direction: column; gap: 12px; background: var(--bg);
}
.st-quick-chips { display: flex; flex-wrap: wrap; gap: 7px; justify-content: center; margin-top: 12px; }
.st-quick-chip {
  padding: 7px 12px; border-radius: 16px; border: 1px solid var(--border-glow); background: var(--surface);
  color: var(--text-bright); font-size: 0.76rem; cursor: pointer; transition: all 0.15s; text-align: left;
}
.st-quick-chip:hover { border-color: var(--teal); background: var(--teal-dim); color: var(--teal); }
.st-quick-chip.highlight {
  border-color: var(--amber); background: var(--amber-dim); color: var(--amber);
  font-weight: 700; width: 100%; max-width: 520px; text-align: center;
  box-shadow: 0 0 16px rgba(245,166,35,0.22);
}
.st-quick-chip.highlight:hover { background: var(--amber); color: #000; border-color: var(--amber); }
.st-tts-bar {
  position: fixed; bottom: 74px; left: 50%; transform: translateX(-50%); z-index: 10010;
  width: min(460px, 94vw); border-radius: var(--radius-lg); border: 1px solid var(--teal);
  box-shadow: 0 10px 30px rgba(0,0,0,0.55);
  display: none; align-items: center; gap: 8px; padding: 8px 12px; background: var(--card);
}
.st-tts-bar.open { display: flex; }
.st-tts-bar audio { flex: 1; height: 32px; }

.toast-box { position: fixed; bottom: 18px; right: 18px; z-index: 9999; display: flex; flex-direction: column; gap: 6px; pointer-events: none; }
.toast { padding: 8px 14px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--teal); font-family: var(--mono); font-size: 0.74rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.45); pointer-events: all; }
.toast.error { border-color: var(--red); color: var(--red); }

/* Continuity JSON Info Box & Guide Modal */
.ks-info-box {
  background: var(--teal-dim);
  border: 1px solid var(--teal);
  border-radius: var(--radius);
  padding: 12px 14px;
  margin-bottom: 14px;
  display: none;
  flex-direction: column;
  gap: 9px;
}
.ks-info-head {
  display: flex; align-items: center; gap: 7px;
  font-family: var(--mono); font-size: 0.76rem; font-weight: 700; color: var(--teal);
}
.ks-info-hint {
  font-size: 0.78rem; color: var(--text); line-height: 1.45;
}
.ks-info-actions {
  display: flex; gap: 8px; flex-wrap: wrap;
}
.btn-info-primary {
  padding: 7px 12px; border-radius: var(--radius); border: none;
  background: var(--teal); color: #000; font-family: var(--mono); font-size: 0.7rem;
  font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;
}
.btn-info-primary:hover { filter: brightness(1.1); }
.btn-info-sec {
  padding: 7px 12px; border-radius: var(--radius); border: 1px solid var(--teal);
  background: var(--card); color: var(--teal); font-family: var(--mono); font-size: 0.7rem;
  font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;
}
.btn-info-sec:hover { background: var(--card-hover); }

.st-modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.78); backdrop-filter: blur(3px);
  z-index: 9998; display: none; align-items: center; justify-content: center; padding: 14px;
}
.st-modal-overlay.open { display: flex; }
.st-modal {
  background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg);
  width: 100%; max-width: 780px; max-height: 90dvh; display: flex; flex-direction: column;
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
.st-modal-tabs {
  display: flex; gap: 6px; padding: 10px 16px 0; border-bottom: 1px solid var(--border);
  background: var(--card); flex-shrink: 0;
}
.st-modal-tab {
  padding: 7px 12px; border: none; background: transparent; color: var(--text-dim);
  font-family: var(--mono); font-size: 0.7rem; font-weight: 700; cursor: pointer;
  border-bottom: 2px solid transparent;
}
.st-modal-tab.active { color: var(--teal); border-bottom-color: var(--teal); }
.st-modal-body {
  padding: 14px 16px; overflow-y: auto; flex: 1; background: var(--bg);
}
.st-code-pre {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 12px; font-family: var(--mono); font-size: 0.71rem; line-height: 1.5;
  color: var(--text-bright); white-space: pre-wrap; word-break: break-word;
}
.st-modal-footer {
  padding: 11px 16px; border-top: 1px solid var(--border); background: var(--surface);
  display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap;
}
</style>
</head>
<body>
<div class="st-shell">
  <header class="st-header">
    <div class="st-brand">
      <div class="st-brand-badge">✨</div>
      <span>SAGE Studio</span>
    </div>
    <div class="st-header-actions">
      <div class="st-lang-pill" title="Language / Sprache / Idioma">
        <span>🌐</span>
        <select id="stLangSelect" aria-label="Language" onchange="ST.setLanguage(this.value, true)">
          <?php foreach ($studioLanguages as $sl): $c = strtolower((string)$sl['code']); ?>
            <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>"><?= strtoupper(htmlspecialchars($c, ENT_QUOTES, 'UTF-8')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn-hdr" id="btnTheme" onclick="ST.toggleTheme()" title="Toggle Theme">🌙</button>
      <div class="st-menu-wrap" id="stMenuWrap">
        <button type="button" class="btn-hdr" id="btnStudioMenu" onclick="ST.toggleMenu(event)" title="Workspace &amp; Account Options" aria-expanded="false" aria-haspopup="true" style="position:relative;">
          <i class="bi bi-sliders"></i>
          <span id="stMenuUpdateDot" style="display:none;position:absolute;top:4px;right:4px;width:7px;height:7px;border-radius:50%;background:var(--green);"></span>
        </button>
        <div class="st-menu-dropdown" id="stMenuDropdown">
          <div class="st-menu-head" data-i18n="menu_workspace">Workspace</div>
          <a href="/chatty.php?from=studio" class="st-menu-item">
            <span class="st-menu-icon"><i class="bi bi-terminal"></i></span>
            <span>
              <strong data-i18n="menu_pro_title">Pro Workbench (Chatty)</strong>
              <small class="st-menu-sub" data-i18n="menu_pro_sub">Advanced AI tools, workflows &amp; logs. You can return to Studio anytime.</small>
            </span>
          </a>
          <a href="#" class="st-menu-item" onclick="event.preventDefault(); ST.closeMenu(); ST.openUpdaterModal();">
            <span class="st-menu-icon"><i class="bi bi-cloud-arrow-down"></i></span>
            <span style="flex:1;min-width:0;">
              <strong style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
                <span data-i18n="menu_update_title">System Updates</span>
                <span id="stMenuUpdateBadge" class="chip done" style="display:none;font-size:0.55rem;padding:1px 6px;">NEW</span>
              </strong>
              <small class="st-menu-sub" data-i18n="menu_update_sub">Check for new SAGE features &amp; apply updates</small>
            </span>
          </a>
          <a href="/logout.php" class="st-menu-item">
            <span class="st-menu-icon"><i class="bi bi-box-arrow-right"></i></span>
            <span>
              <strong data-i18n="menu_logout_title">Log Out</strong>
              <small class="st-menu-sub" data-i18n="menu_logout_sub">Sign out of this device</small>
            </span>
          </a>
        </div>
      </div>
    </div>
  </header>

  <nav class="st-nav">
    <button class="st-tab-btn active" data-tab="create" onclick="ST.switchTab('create')">
      <i class="bi bi-bag-plus"></i> <span data-i18n="tab_create">Create</span>
    </button>
    <button class="st-tab-btn" data-tab="progress" onclick="ST.switchTab('progress')">
      <i class="bi bi-activity"></i> <span data-i18n="tab_progress">Progress</span> <span class="st-badge" id="activeRunsBadge">0</span>
    </button>
    <button class="st-tab-btn" data-tab="chat" onclick="ST.switchTab('chat')">
      <i class="bi bi-chat-dots"></i> <span data-i18n="tab_chat">Assistant</span>
    </button>
  </nav>

  <main class="st-main">
    <!-- 1. CREATE (ORDER FORM) -->
    <section class="st-pane create-pane active" id="pane-create">
      <div class="st-create-scroll">
      <div class="st-container">
        <div id="stCreditBar" style="display:none;padding:9px 12px;border-radius:var(--radius);border:1px solid var(--border);background:var(--card);font-family:var(--mono);font-size:0.7rem;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
          <span id="stCreditBarText"></span>
          <button type="button" class="btn-sec" style="padding:3px 9px;font-size:0.65rem;" onclick="ST.openCreditModal()">
            <i class="bi bi-wallet2"></i> <span data-i18n="cred_details_btn">Credits</span>
          </button>
        </div>
        <div>
          <div class="st-section-title" data-i18n="sec_choose">1. Choose What You Want To Create</div>
          <div class="ks-cards-grid" id="ksCardsGrid">
            <div class="st-card" style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);" data-i18n="loading_templates">Loading templates...</div>
          </div>
        </div>

        <div class="st-card" id="orderFormCard" style="display:none;">
          <div class="st-section-title" data-i18n="sec_details">2. Fill In Your Story Details</div>
          <div class="ks-info-box" id="ksContinuityInfoBox">
            <div class="ks-info-head">
              <span>🧩</span>
              <span data-i18n="cont_box_title">Continuity JSON Guide</span>
            </div>
            <div class="ks-info-hint" data-i18n="cont_box_hint">
              Copy these AI instructions into any AI chat (ChatGPT, Claude, Gemini) to generate an episode Continuity JSON in our exact schema, then paste or attach it below.
            </div>
            <div class="ks-info-actions">
              <button type="button" class="btn-info-primary" onclick="ST.copyContinuityAiInstructions()">
                <i class="bi bi-clipboard-check"></i> <span data-i18n="cont_btn_copy_ai">Copy AI Instructions</span>
              </button>
              <button type="button" class="btn-info-sec" onclick="ST.openContinuityGuideModal('example')">
                <i class="bi bi-braces"></i> <span data-i18n="cont_btn_example">View Example JSON</span>
              </button>
            </div>
          </div>
          <div id="ksFormFields"></div>
          <details id="ksAdvancedWrap" style="display:none;margin-top:12px;">
            <summary style="cursor:pointer;font-family:var(--mono);font-size:0.68rem;color:var(--text-dim);" data-i18n="adv_options">Advanced Options &amp; Files</summary>
            <div id="ksAdvancedFields" style="margin-top:10px;"></div>
          </details>
        </div>

        <div class="st-card" id="orderModelCard" style="display:none;">
          <div class="st-section-title" data-i18n="sec_assistant">3. Assistant &amp; Dispatcher</div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="f-group" style="margin-bottom:0;">
              <div class="f-label-row"><label class="f-label" for="orderModelSelect" data-i18n="lbl_order_model">Assistant ([🔧])</label></div>
              <select class="f-select" id="orderModelSelect" onchange="ST.onOrderModelChange()"></select>
            </div>
            <div class="f-group" style="margin-bottom:0;">
              <div class="f-label-row"><label class="f-label" for="orderFallbackSelect" data-i18n="lbl_fallback_model">Fallback (Opt.)</label></div>
              <select class="f-select" id="orderFallbackSelect" onchange="ST.onOrderModelChange()"></select>
            </div>
          </div>
          <div style="font-family:var(--mono);font-size:0.62rem;color:var(--text-dim);margin-top:5px;" data-i18n="dispatcher_hint">
            Directs order setup and chat. Workflow stages use their own specialized models.
          </div>
        </div>

        <div class="order-preview" id="orderPreviewBox" style="display:none;">
          <div class="st-section-title" style="margin-bottom:4px;" data-i18n="sec_preview">4. Production Plan Preview</div>
          <div style="font-size:0.78rem;color:var(--text-dim);" id="orderPreviewDesc"></div>
          <div class="order-steps-list" id="orderPreviewSteps"></div>
        </div>

      </div>
      </div>
      <div class="st-sticky-cta" id="createCtaBar" style="display:none;">
        <div class="st-sticky-cta-inner">
          <button class="btn-launch" id="btnLaunchOrder" style="display:none;" onclick="ST.submitOrder()">
            <i class="bi bi-rocket-takeoff-fill"></i> <span data-i18n="btn_start">Start Creation</span>
          </button>
        </div>
      </div>
    </section>

    <!-- 2. TRACK PROGRESS -->
    <section class="st-pane" id="pane-progress">
      <div class="st-container">
        <div class="st-card">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
            <div class="st-section-title" style="margin-bottom:0;" data-i18n="active_projects">Active Projects</div>
            <div style="display:flex;gap:6px;align-items:center;flex:1;justify-content:flex-end;">
              <select class="f-select" id="runPicker" style="max-width:340px;" onchange="ST.onPickRun()"></select>
              <button class="btn-sec" onclick="ST.refreshRuns(true)" title="Refresh"><i class="bi bi-arrow-clockwise"></i> <span data-i18n="btn_refresh">Refresh</span></button>
            </div>
          </div>
          <div id="runDetailBox" style="font-family:var(--mono);font-size:0.76rem;color:var(--text-dim);" data-i18n="loading_projects">Loading projects...</div>
        </div>
      </div>
    </section>

    <!-- 3. ASSISTANT CHAT -->
    <section class="st-pane chat-pane" id="pane-chat">
      <div class="chat-topbar">
        <select class="f-select" id="chatSessPicker" style="flex:1;min-width:140px;max-width:240px;" onchange="ST.onPickChat()"></select>
        <select class="f-select" id="chatModelSelect" style="width:auto;min-width:150px;" onchange="ST.onChatModelChange()" title="Chat Model ([🔧] = tool support)"></select>
        <select class="f-select" id="chatFallbackSelect" style="width:auto;min-width:130px;" onchange="ST.onChatModelChange()" title="Fallback Model"></select>
        <select class="f-select" id="chatAudienceSelect" style="width:auto;min-width:130px;" onchange="ST.onAudienceChange()" title="Explanation Style">
          <option value="creator" data-i18n="aud_creator">🎨 Creator Mode</option>
          <option value="admin" data-i18n="aud_admin">🛠️ Admin Details</option>
        </select>
        <button class="btn-sec" onclick="ST.newChat()" title="Start New Chat"><i class="bi bi-plus-lg"></i> <span data-i18n="btn_new">New</span></button>
      </div>

      <div class="chat-feed" id="chatFeed"></div>

      <div class="chat-input-wrap">
        <div class="chat-input-row">
          <textarea class="chat-ta" id="chatInput" placeholder="Ask anything about your story, comic, or system status... (Enter to send, Shift+Enter for newline)" rows="1" onkeydown="ST.onChatKey(event)"></textarea>
          <button class="btn-send" id="btnChatSend" onclick="ST.handleSendOrStop()" title="Send">
            <i class="bi bi-send-fill" id="chatSendIcon"></i>
          </button>
        </div>
      </div>
    </section>
  </main>
</div>

<div class="st-modal-overlay" id="continuityGuideModal" onclick="if(event.target===this) ST.closeContinuityGuideModal()">
  <div class="st-modal">
    <div class="st-modal-header">
      <div class="st-modal-title"><i class="bi bi-braces"></i> <span data-i18n="cont_modal_title">Continuity JSON Format &amp; AI Instructions</span></div>
      <button type="button" class="st-modal-close" onclick="ST.closeContinuityGuideModal()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="st-modal-tabs">
      <button type="button" class="st-modal-tab active" data-ctab="example" onclick="ST.switchContinuityGuideTab('example')" data-i18n="cont_tab_example">Example JSON</button>
      <button type="button" class="st-modal-tab" data-ctab="ai" onclick="ST.switchContinuityGuideTab('ai')" data-i18n="cont_tab_ai">AI Instructions</button>
    </div>
    <div class="st-modal-body">
      <div id="contTabPaneExample">
        <pre class="st-code-pre" id="contExamplePre"></pre>
      </div>
      <div id="contTabPaneAi" style="display:none;">
        <pre class="st-code-pre" id="contAiPre"></pre>
      </div>
    </div>
    <div class="st-modal-footer">
      <button type="button" class="btn-sec" onclick="ST.closeContinuityGuideModal()" data-i18n="cont_close">Close</button>
      <button type="button" class="btn-info-sec" onclick="ST.copyContinuityExample()">
        <i class="bi bi-clipboard"></i> <span data-i18n="cont_copy_example">Copy Example JSON</span>
      </button>
      <button type="button" class="btn-info-primary" onclick="ST.copyContinuityAiInstructions()">
        <i class="bi bi-clipboard-check"></i> <span data-i18n="cont_copy_ai">Copy AI Instructions</span>
      </button>
    </div>
  </div>
</div>

<div class="st-modal-overlay" id="stUpdaterModal" onclick="if(event.target===this) ST.closeUpdaterModal()">
  <div class="st-modal" style="max-width:660px;">
    <div class="st-modal-header">
      <div class="st-modal-title"><i class="bi bi-cloud-arrow-down-fill"></i> <span data-i18n="upd_modal_title">SAGE System Updates</span></div>
      <button type="button" class="st-modal-close" onclick="ST.closeUpdaterModal()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="st-modal-body" style="display:flex;flex-direction:column;gap:12px;">
      <div class="st-card" style="padding:13px 14px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;font-family:var(--mono);font-size:0.74rem;">
          <span>
            <span data-i18n="upd_current_ver">Current Version:</span>
            <strong id="stUpdLocalHash" style="color:var(--teal);">...</strong>
            <span id="stUpdLocalDate" style="color:var(--text-dim);font-size:0.68rem;"></span>
          </span>
          <button type="button" class="btn-sec" style="padding:4px 9px;font-size:0.66rem;" onclick="ST.checkUpdates(true)">
            <i class="bi bi-arrow-clockwise"></i> <span data-i18n="btn_refresh">Refresh</span>
          </button>
        </div>
        <div id="stUpdNotice" style="font-family:var(--mono);font-size:0.74rem;color:var(--text-dim);line-height:1.45;">...</div>
      </div>

      <div id="stUpdChangelogWrap" class="st-card" style="display:none;padding:13px 14px;">
        <div class="st-section-title" style="margin-bottom:6px;" data-i18n="upd_whats_new">What's New</div>
        <div id="stUpdChangelogList" style="max-height:160px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;font-family:var(--mono);font-size:0.7rem;"></div>
      </div>

      <div id="stUpdLogWrap" class="st-card" style="display:none;padding:13px 14px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;">
          <span class="st-section-title" style="margin-bottom:0;" data-i18n="upd_progress_log">Update Progress</span>
          <span id="stUpdStatusChip" class="chip running">Running...</span>
        </div>
        <pre id="stUpdLogBox" style="background:#050505;color:#22d3a0;padding:10px;border-radius:var(--radius);font-family:var(--mono);font-size:0.69rem;height:190px;overflow-y:auto;white-space:pre-wrap;word-break:break-word;margin:0;border:1px solid var(--border-glow);"></pre>
      </div>
    </div>
    <div class="st-modal-footer" style="justify-content:space-between;">
      <button type="button" class="btn-sec" onclick="ST.closeUpdaterModal()" data-i18n="cont_close">Close</button>
      <button type="button" class="btn-info-primary" id="stBtnStartUpdate" style="display:none;" onclick="ST.startUpdate()">
        <i class="bi bi-cloud-arrow-down-fill"></i> <span data-i18n="upd_btn_apply">Apply Update Now</span>
      </button>
    </div>
  </div>
</div>

<div class="st-modal-overlay" id="stCreditModal" onclick="if(event.target===this) ST.resolveCreditModal(false)">
  <div class="st-modal" style="max-width:540px;">
    <div class="st-modal-header">
      <div class="st-modal-title" style="color:var(--amber);"><i class="bi bi-exclamation-triangle-fill"></i> <span id="stCredModalTitle" data-i18n="cred_modal_title">Pollinations Credits Notice</span></div>
      <button type="button" class="st-modal-close" onclick="ST.resolveCreditModal(false)"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="st-modal-body" style="display:flex;flex-direction:column;gap:12px;">
      <div id="stCredBreakdown" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;"></div>
      <div id="stCredMessage" style="font-size:0.84rem;line-height:1.55;color:var(--text);"></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a id="stCredTopupLink" href="https://enter.pollinations.ai" target="_blank" rel="noopener noreferrer" class="btn-info-primary" style="text-decoration:none;">
          <i class="bi bi-box-arrow-up-right"></i> <span data-i18n="cred_btn_topup">Top Up on Pollinations</span>
        </a>
        <a id="stCredRefreshKeyBtn" href="/pollinations_login.php?redirect=%2Fstudio.php" class="btn-info-sec" style="display:none;text-decoration:none;">
          <i class="bi bi-key-fill"></i> <span data-i18n="cred_btn_reauth">Reconnect Key</span>
        </a>
        <button type="button" class="btn-sec" onclick="ST.refreshCreditModal()">
          <i class="bi bi-arrow-clockwise"></i> <span data-i18n="cred_btn_recheck">Re-check Balance</span>
        </button>
      </div>
    </div>
    <div class="st-modal-footer" style="justify-content:space-between;">
      <button type="button" class="btn-sec" onclick="ST.resolveCreditModal(false)" data-i18n="btn_cancel">Cancel</button>
      <button type="button" id="stCredProceedBtn" class="btn-info-sec" onclick="ST.resolveCreditModal(true)">
        <i class="bi bi-play-fill"></i> <span id="stCredProceedLabel" data-i18n="cred_btn_continue">Continue Anyway</span>
      </button>
    </div>
  </div>
</div>

<!-- MINI GRAPH / FULLSCREEN GALLERY MODAL -->
<div class="st-modal-overlay" id="miniGraphModal" onclick="if(event.target===this) ST.closeMiniGraphModal()">
  <div class="st-modal" style="max-width:920px;width:96vw;height:86dvh;">
    <div class="st-modal-header">
      <div class="st-modal-title" id="miniGraphModalTitle"><i class="bi bi-diagram-3-fill"></i> <span>Preview</span></div>
      <div style="display:flex;align-items:center;gap:6px;">
        <a id="miniGraphNewTabLink" href="#" target="_blank" rel="noopener" class="btn-hdr" title="Open in new tab"><i class="bi bi-box-arrow-up-right"></i></a>
        <button type="button" class="st-modal-close" onclick="ST.closeMiniGraphModal()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="st-modal-body" style="padding:0;overflow:hidden;display:flex;">
      <iframe id="miniGraphIframe" src="about:blank" style="width:100%;height:100%;border:none;background:var(--bg);flex:1;"></iframe>
    </div>
  </div>
</div>

<!-- GUIDED STYLE & STORY HELPER MODAL -->
<div class="st-modal-overlay" id="studioHelperModal" onclick="if(event.target===this) ST.closeHelperModal()">
  <div class="st-modal st-helper-modal">
    <div class="st-modal-header">
      <div class="st-modal-title" id="helperModalTitle">🪄 <span>Style Helper</span></div>
      <div style="display:flex;align-items:center;gap:6px;">
        <button type="button" class="btn-sec" style="padding:4px 10px;font-size:0.68rem;" onclick="ST.newHelperChat()"><i class="bi bi-plus-lg"></i> <span data-i18n="btn_new">New</span></button>
        <button type="button" class="st-modal-close" onclick="ST.closeHelperModal()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="st-helper-subbar">
      <select class="f-select" id="helperSessPicker" style="flex:1;min-width:130px;" onchange="ST.onPickHelperChat()"></select>
      <select class="f-select" id="helperModelSelect" style="width:auto;min-width:155px;max-width:250px;" onchange="ST.onHelperModelChange()" title="Model for this helper modal"></select>
      <button type="button" id="helperApplyLatestBtn" class="btn-inject-apply" style="display:none;padding:6px 12px;font-size:0.68rem;" onclick="ST.applyLatestHelperDraft()">
        <i class="bi bi-check2-circle"></i> <span data-i18n="helper_apply_latest">Apply Draft to Form</span>
      </button>
    </div>
        <div class="st-helper-polli-wrap" id="helperPolliWrap">
      <details class="st-subcard" id="helperPolliDetails">
        <summary>
          <span id="helperPolliSummary">🌸 <span style="color:var(--text-dim);">Cost: — · 0 call(s)</span></span>
          <button type="button" class="btn-sec" style="margin-left:auto;padding:2px 8px;font-size:0.62rem;" onclick="event.preventDefault(); event.stopPropagation(); ST.syncHelperPolliBilling(this)">
            <i class="bi bi-arrow-clockwise"></i> <span data-i18n="sync_billing">Sync Billing</span>
          </button>
        </summary>
        <div class="st-helper-polli-scroll" id="helperPolliTableWrap">
          <div style="font-size:0.66rem;color:var(--text-dim);padding:6px 2px;">No API calls recorded in this session yet.</div>
        </div>
      </details>
    </div>
    <div class="st-helper-feed" id="helperChatFeed"></div>
    <div class="chat-input-wrap">
      <div class="chat-input-row">
        <textarea class="chat-ta" id="helperChatInput" rows="1" placeholder="Describe what vibe or idea you have in mind..." onkeydown="ST.onHelperKey(event)"></textarea>
        <button class="btn-send" id="btnHelperSend" onclick="ST.handleHelperSendOrStop()" title="Send">
          <i class="bi bi-send-fill" id="helperSendIcon"></i>
        </button>
      </div>
    </div>
  </div>
</div>
    <div class="st-tts-bar" id="stTtsBar">
      <span style="font-family:var(--mono);font-size:0.68rem;color:var(--teal);">🔊</span>
      <audio id="stTtsAudioEl" controls></audio>
      <button type="button" class="btn-sec" style="padding:3px 8px;font-size:0.64rem;" onclick="ST.stopTts()"><i class="bi bi-x-lg"></i></button>
    </div>
<div class="toast-box" id="toastBox"></div>

<script>
// ── Pollinations Models Discovery ───────────────────────────────────────────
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

// ── Studio i18n Dictionary (EN / DE / PT) ───────────────────────────────────
const STUDIO_LANGUAGES = <?= json_encode($studioLanguages, JSON_UNESCAPED_UNICODE) ?>;
const STUDIO_MAIN_LANG = <?= json_encode($mainLangCode) ?>;

const STUDIO_I18N = {
  en: {
    tab_create: 'Create', tab_progress: 'Progress', tab_chat: 'Assistant',
    menu_workspace: 'Workspace',
    menu_pro_title: 'Pro Workbench (Chatty)',
    menu_pro_sub: 'Advanced AI tools, workflows & logs. You can return to Studio anytime.',
    menu_logout_title: 'Log Out',
    menu_logout_sub: 'Sign out of this device',
    menu_update_title: 'System Updates',
    menu_update_sub: 'Check for new SAGE features & apply updates',
    upd_modal_title: 'SAGE System Updates',
    upd_current_ver: 'Current Version:',
    upd_whats_new: 'What\'s New',
    upd_progress_log: 'Update Progress',
    upd_btn_apply: 'Apply Update Now',
    upd_checking: 'Checking for updates...',
    upd_uptodate: 'Your SAGE Studio is up to date ✓',
    upd_available: 'New update available:',
    upd_running: 'An update is currently running in the background...',
    upd_confirm: 'Update SAGE now?\n\nNew code and safe database updates will be applied automatically.',
    upd_done_reload: 'Update completed successfully! Reload SAGE Studio now?',
    upd_status_running: 'Running...',
    upd_status_done: 'Completed ✓',
    upd_status_failed: 'Failed ✕',
    sec_choose: '1. Choose What You Want To Create',
    sec_details: '2. Fill In Your Story Details',
    adv_options: 'Advanced Options & Files',
    sec_assistant: '3. Assistant & Dispatcher',
    lbl_order_model: 'Assistant ([🔧])',
    lbl_fallback_model: 'Fallback (Opt.)',
    no_fallback: '-- No Fallback --',
    dispatcher_hint: 'Directs order setup and chat. Workflow stages use their own specialized models.',
    sec_preview: '4. Production Plan Preview',
    btn_start: 'Start Creation',
    btn_launching: 'Launching...',
    btn_starting_wf: 'Starting workflow...',
    btn_staging: 'Staging Payload...',
    loading_templates: 'Loading templates...',
    loading_projects: 'Loading projects...',
    active_projects: 'Active Projects',
    btn_refresh: 'Refresh',
    btn_new: 'New',
    aud_creator: '🎨 Creator Mode',
    aud_admin: '🛠️ Admin Details',
    chat_welcome_title: 'Ask SAGE Assistant',
    chat_welcome_body: 'Ask how comic creation works, get help crafting a story idea, check on an active project, or switch to Admin Details anytime.',
    chat_input_ph: 'Ask anything about your story, comic, or system status... (Enter to send, Shift+Enter for newline)',
    chat_thinking: '⏳ Thinking / working...',
    popular: 'Popular',
    attach_file: 'Attach File',
    select_wf: '-- Select WTF Workflow --',
    no_projects_opt: 'No projects yet',
    no_projects_html: 'No active projects found. Open Create to start your first comic!',
    pub_complete: '🎉 Publication Complete!',
    pub_desc: 'All pages, dialogue and artwork assembled into high-res PDF.',
    dl_pdf: 'Download Comic PDF',
    stages_finished: 'stages finished',
    sync_billing: 'Sync Billing',
    syncing: 'Syncing...',
    btn_pause: 'Pause', btn_resume: 'Resume', btn_cancel: 'Cancel', btn_retry: 'Retry', btn_approve: 'Approve',
    st_pending: 'pending', st_running: 'running', st_active: 'active', st_done: 'done',
    st_failed: 'failed', st_paused: 'paused', st_cancelled: 'cancelled', st_rescuing: 'rescuing',
    sub_story_plan: '✦ Story Plan',
    sub_writers_room: '🪶 Writers Room Roles',
    sub_parallel: '🌪️ Parallel Tasks',
    sub_illustrations: '🖼️ Illustrations',
    sub_mag_pdf: '📕 Magazine PDF',
    sub_step_log: '📋 Step Activity Log',
    sub_polli_cost: '🌸 Provider Cost & Activity',
    sub_step_logs_roles: 'Step Logs',
    steps_done: 'steps done', roles_done: 'done',
    status_completed: 'Completed', status_drawing: 'Drawing', status_queued: 'Queued', status_failed: 'Failed',
    compiling_pdf: 'Compiling PDF...',
    auto_repair: '🐳 Auto-repair active',
    preview_default_desc: 'Automated creative & publishing pipeline.',
    h_wrish_title: 'Story Invention (Wrish)', h_wrish_desc: 'Outlines world, characters, visual style, and episode beats.',
    h_splash_title: 'Writers Room Polish (Splash)', h_splash_desc: 'Refines dialogue and compiles page-by-page panel script.',
    h_cont_title: 'Character & Visual Ingest (Continuity)', h_cont_desc: 'Ingests character appearances and scene blueprints for visual consistency.',
    h_fb_title: 'Illustration Drawing (Frame Batch)', h_fb_desc: 'Draws all page and cover illustrations in parallel with prompt self-healing.',
    h_cp_title: 'Magazine Assembly & PDF (Comic Publish)', h_cp_desc: 'Compiles high-res illustrations and cover into a downloadable PDF.',
    h_sw_title: 'Parallel Episode Fan-Out (Swarmish)', h_sw_desc: 'Produces multiple episodes simultaneously and merges results.',
    h_ag_title: 'Specialist AI Agent (Agentish)', h_ag_desc: 'Runs bounded AI specialist using configured playbook.',
    h_man_title: 'Review Checkpoint (Manual)', h_man_desc: 'Pauses for creator review and approval.',
    toast_fill: 'Please fill in',
    toast_started: 'started',
    toast_refreshed: 'Projects refreshed',
    toast_new_chat: 'New conversation started',
    toast_stopped: 'Generation stopped',
    toast_lang_set: 'Language switched to',
    cont_box_title: 'Continuity JSON Guide',
    cont_box_hint: 'Use these AI instructions in any AI chat (ChatGPT, Claude, Gemini) to generate a valid Continuity JSON for an episode, then paste or attach it below.',
    cont_btn_copy_ai: 'Copy AI Instructions',
    cont_btn_example: 'View Example JSON',
    cont_modal_title: 'Continuity JSON Format & AI Instructions',
    cont_tab_example: 'Example JSON',
    cont_tab_ai: 'AI Instructions',
    cont_copy_example: 'Copy Example JSON',
    cont_copy_ai: 'Copy AI Instructions',
    cont_copied_ai: 'AI instructions copied! Paste them into any AI to generate an episode Continuity JSON.',
    cont_copied_ex: 'Example Continuity JSON copied!',
    cont_close: 'Close',
    btn_validating: 'Checking JSON...',
    btn_ai_repairing: 'AI repairing JSON...',
    json_repaired_msg: 'Auto-repaired JSON formatting',
    cred_details_btn: 'Credits',
    cred_modal_title: 'Pollinations Credits Notice',
    cred_paid_lbl: 'Paid Credits',
    cred_quest_lbl: 'Quest Credits',
    cred_key_lbl: 'Key Budget',
    cred_btn_topup: 'Top Up on Pollinations',
    cred_btn_reauth: 'Reconnect Key',
    cred_btn_recheck: 'Re-check Balance',
    cred_btn_continue: 'Continue Anyway',
    cred_btn_launch: 'Launch Creation',
    cred_bar_no_paid: 'Paid Credits: $0.00 (Quest: {tier}) — Image generation requires paid credits.',
    cred_bar_key_empty: 'Pollinations key budget is empty or expired — reconnect to continue.',
    cred_bar_ok: 'Paid: {paid} · Quest: {tier}',
    cred_msg_no_paid: 'Your account currently has $0.00 in Paid Credits. Text and story planning can use Quest credits, but comic illustrations require Paid Pollinations credits—so this workflow may not finish unless you add paid credits.',
    cred_msg_key_empty: 'Your Pollinations app key budget is exhausted or expired. Reconnect with Pollinations to refresh your key or top up your account.',
    cred_msg_ok: 'Paid Pollinations credits are available. Your workflow can generate text and illustrations.',
    cred_run_err_title: 'Workflow paused or failed due to missing Paid Credits / Balance',
    cred_run_err_desc: 'Top up Paid Credits on Pollinations (or refresh your key), then tap Retry on the failed stage.',
    cred_bar_low_key: 'Key Budget limit: {key} remaining (Account Paid: {paid}) — Workflow may stop at key limit.',
    cred_bar_low_paid: 'Low Paid Credits: {paid} (Quest: {tier}) — Multi-page comic workflows may need more.',
    cred_bar_ok_capped: 'Key: {key} · Paid: {paid} · Quest: {tier}',
    cred_msg_low_key: 'Your active Pollinations API key only has {key} remaining in its key budget (even though your account has {paid} in Paid Credits). Generating comic pages usually costs more than {key}, so the workflow may stop early unless you raise the key budget or reconnect a higher-budget key.',
    cred_msg_low_paid: 'Your account only has {paid} in Paid Credits remaining. Multi-page comic illustrations may exceed this before finishing unless you top up.',
    cred_btn_keys: 'Manage Keys on Pollinations',
    btn_style_helper: 'Style Helper',
    btn_story_helper: 'Story & Franchise Helper',
    helper_style_title: 'Anime & Comic Style Helper',
    helper_story_title: 'Story & Franchise Helper',
    helper_style_welcome: 'Tell me what mood, favorite anime/comic, or vibe you love—or tap a starter below. I can draw quick sample frames right here and craft a clean style prompt for your order!',
    helper_story_welcome: 'Share a rough spark or pick a starter below. I will break down world-class franchise engines (without copying surfaces) and help you shape an original Show DNA for your order!',
    helper_style_ph: 'Describe a vibe, artist influence, or ask for preview images...',
    helper_story_ph: 'Share your rough idea, genre, or ask for 3 franchise pitches...',
    helper_apply_btn: 'Use in Order Form',
    helper_apply_latest: 'Apply Draft to Form',
    helper_applied_toast: 'Applied to your order form!',
    helper_use_msg: 'Use This',
    helper_chips_style: [
      '90s dark sci-fi OVA (cel-shaded, moody neon)',
      'Warm painted fantasy (watercolor & expressive ink)',
      'Kinetic shonen action (bold brush ink, punchy spot color)',
      'Surprise me! Ask me 2 quick questions'
    ],
    helper_chip_match_story: '✨ Propose 3 visual styles tailored to my story idea',
    helper_chip_match_story_prompt: 'Please analyze my story idea above, propose 3 contrasting visual style directions tailored to its mood and world, and immediately generate preview images with studio_generate_style_previews so I can compare them in a live gallery!',
    helper_chips_story: [
      'Pitch 3 original anime show engines (one-shot or season)',
      'Mystery thriller with a clever hidden-truth clock',
      'Mismatched buddy duo in a strange new world',
      'Help sharpen my rough idea — ask me 2 quick questions'
    ],
    helper_model_default: 'Studio Default',
    tts_speak: 'Listen',
    tts_loading: 'Voice...',
    tts_stop: 'Stop',
    sketches_label: 'sketches',
    lang_names: { en: 'English (EN)', de: 'Deutsch (DE)', pt: 'Português (PT)' }
  },
  de: {
    tab_create: 'Erstellen', tab_progress: 'Fortschritt', tab_chat: 'Assistent',
    menu_workspace: 'Arbeitsbereich',
    menu_pro_title: 'Pro-Workbench (Chatty)',
    menu_pro_sub: 'Erweiterte KI-Tools, Workflows & Logs. Du kannst jederzeit zum Studio zurückkehren.',
    menu_logout_title: 'Abmelden',
    menu_logout_sub: 'Auf diesem Gerät abmelden',
    menu_update_title: 'System-Updates',
    menu_update_sub: 'Nach neuen SAGE-Funktionen suchen & aktualisieren',
    upd_modal_title: 'SAGE System-Updates',
    upd_current_ver: 'Aktuelle Version:',
    upd_whats_new: 'Neuigkeiten',
    upd_progress_log: 'Update-Fortschritt',
    upd_btn_apply: 'Update jetzt installieren',
    upd_checking: 'Suche nach Updates...',
    upd_uptodate: 'Dein SAGE Studio ist auf dem neuesten Stand ✓',
    upd_available: 'Neues Update verfügbar:',
    upd_running: 'Ein Update wird bereits im Hintergrund ausgeführt...',
    upd_confirm: 'SAGE jetzt aktualisieren?\n\nNeuer Code und sichere Datenbank-Updates werden automatisch angewendet.',
    upd_done_reload: 'Update erfolgreich abgeschlossen! SAGE Studio jetzt neu laden?',
    upd_status_running: 'Läuft...',
    upd_status_done: 'Fertig ✓',
    upd_status_failed: 'Fehlgeschlagen ✕',
    sec_choose: '1. Wähle, was du erstellen möchtest',
    sec_details: '2. Story-Details ausfüllen',
    adv_options: 'Erweiterte Optionen & Dateien',
    sec_assistant: '3. Assistent & Steuerung',
    lbl_order_model: 'Assistent ([🔧])',
    lbl_fallback_model: 'Fallback (Opt.)',
    no_fallback: '-- Kein Fallback --',
    dispatcher_hint: 'Steuert Auftragserstellung und Chat. Workflow-Schritte nutzen eigene spezialisierte Modelle.',
    sec_preview: '4. Vorschau des Produktionsplans',
    btn_start: 'Produktion starten',
    btn_launching: 'Wird gestartet...',
    btn_starting_wf: 'Workflow startet...',
    btn_staging: 'Daten werden vorbereitet...',
    loading_templates: 'Vorlagen werden geladen...',
    loading_projects: 'Projekte werden geladen...',
    active_projects: 'Aktive Projekte',
    btn_refresh: 'Aktualisieren',
    btn_new: 'Neu',
    aud_creator: '🎨 Creator-Modus',
    aud_admin: '🛠️ Admin-Details',
    chat_welcome_title: 'Frag den SAGE-Assistenten',
    chat_welcome_body: 'Frag, wie die Comic-Erstellung funktioniert, entwickle gemeinsam eine Story-Idee, prüfe den Status eines Projekts oder wechsle jederzeit zu den Admin-Details.',
    chat_input_ph: 'Frag alles zu deiner Story, deinem Comic oder dem Systemstatus... (Enter zum Senden, Shift+Enter für Zeilenumbruch)',
    chat_thinking: '⏳ Denkt nach / arbeitet...',
    popular: 'Beliebt',
    attach_file: 'Datei anhängen',
    select_wf: '-- WTF-Workflow wählen --',
    no_projects_opt: 'Noch keine Projekte',
    no_projects_html: 'Keine aktiven Projekte gefunden. Öffne „Erstellen“, um deinen ersten Comic zu starten!',
    pub_complete: '🎉 Veröffentlichung fertig!',
    pub_desc: 'Alle Seiten, Dialoge und Illustrationen wurden als hochauflösendes PDF zusammengestellt.',
    dl_pdf: 'Comic-PDF herunterladen',
    stages_finished: 'Schritte abgeschlossen',
    sync_billing: 'Kosten abgleichen',
    syncing: 'Gleiche ab...',
    btn_pause: 'Pausieren', btn_resume: 'Fortsetzen', btn_cancel: 'Abbrechen', btn_retry: 'Wiederholen', btn_approve: 'Freigeben',
    st_pending: 'wartend', st_running: 'läuft', st_active: 'aktiv', st_done: 'fertig',
    st_failed: 'fehlgeschlagen', st_paused: 'pausiert', st_cancelled: 'abgebrochen', st_rescuing: 'reparatur',
    sub_story_plan: '✦ Story-Plan',
    sub_writers_room: '🪶 Autoren-Team Rollen',
    sub_parallel: '🌪️ Parallele Aufgaben',
    sub_illustrations: '🖼️ Illustrationen',
    sub_mag_pdf: '📕 Magazin-PDF',
    sub_step_log: '📋 Schritt-Protokoll',
    sub_polli_cost: '🌸 Anbieter-Kosten & Aktivität',
    sub_step_logs_roles: 'Schritt-Logs',
    steps_done: 'Schritte fertig', roles_done: 'fertig',
    status_completed: 'Fertig', status_drawing: 'Zeichnet', status_queued: 'Warteschlange', status_failed: 'Fehler',
    compiling_pdf: 'PDF wird erstellt...',
    auto_repair: '🐳 Auto-Reparatur aktiv',
    preview_default_desc: 'Automatisierte Kreativ- & Publikations-Pipeline.',
    h_wrish_title: 'Story-Entwicklung (Wrish)', h_wrish_desc: 'Entwirft Welt, Charaktere, visuellen Stil und Episoden-Beats.',
    h_splash_title: 'Autorenraum-Feinschliff (Splash)', h_splash_desc: 'Verfeinert Dialoge und erstellt das seitenweise Panel-Skript.',
    h_cont_title: 'Charakter- & Stil-Erfassung (Continuity)', h_cont_desc: 'Speichert Charakter-Merkmale und Szenen-Blaupausen für konsistente Bilder.',
    h_fb_title: 'Illustrationen zeichnen (Frame Batch)', h_fb_desc: 'Zeichnet alle Seiten- und Cover-Illustrationen parallel mit automatischer Prompt-Korrektur.',
    h_cp_title: 'Magazin-Montage & PDF (Comic Publish)', h_cp_desc: 'Fügt hochauflösende Illustrationen und Cover zu einem herunterladbaren PDF zusammen.',
    h_sw_title: 'Parallele Episoden-Erzeugung (Swarmish)', h_sw_desc: 'Produziert mehrere Episoden gleichzeitig und führt Ergebnisse zusammen.',
    h_ag_title: 'Spezialisierter KI-Agent (Agentish)', h_ag_desc: 'Führt einen begrenzten Spezial-Agenten nach Playbook aus.',
    h_man_title: 'Prüfpunkt (Manuell)', h_man_desc: 'Pausiert zur Prüfung und Freigabe.',
    toast_fill: 'Bitte ausfüllen:',
    toast_started: 'gestartet',
    toast_refreshed: 'Projekte aktualisiert',
    toast_new_chat: 'Neue Unterhaltung gestartet',
    toast_stopped: 'Generierung gestoppt',
    toast_lang_set: 'Sprache geändert auf',
    cont_box_title: 'Continuity-JSON Anleitung',
    cont_box_hint: 'Kopiere diese KI-Anweisungen in eine beliebige KI (z. B. ChatGPT, Claude, Gemini), um ein gültiges Continuity-JSON für eine Episode zu erzeugen, und füge es unten ein.',
    cont_btn_copy_ai: 'KI-Anweisungen kopieren',
    cont_btn_example: 'Beispiel-JSON ansehen',
    cont_modal_title: 'Continuity-JSON Format & KI-Anweisungen',
    cont_tab_example: 'Beispiel-JSON',
    cont_tab_ai: 'KI-Anweisungen',
    cont_copy_example: 'Beispiel-JSON kopieren',
    cont_copy_ai: 'KI-Anweisungen kopieren',
    cont_copied_ai: 'KI-Anweisungen kopiert! Füge sie in eine KI ein, um ein Episoden-Continuity-JSON zu erzeugen.',
    cont_copied_ex: 'Beispiel-Continuity-JSON kopiert!',
    cont_close: 'Schließen',
    btn_validating: 'JSON wird geprüft...',
    btn_ai_repairing: 'KI repariert JSON...',
    json_repaired_msg: 'JSON-Formatierung automatisch repariert',
    cred_details_btn: 'Guthaben',
    cred_modal_title: 'Hinweis zu Pollinations-Credits',
    cred_paid_lbl: 'Paid-Credits',
    cred_quest_lbl: 'Quest-Credits',
    cred_key_lbl: 'Key-Budget',
    cred_btn_topup: 'Bei Pollinations aufladen',
    cred_btn_reauth: 'Key neu verbinden',
    cred_btn_recheck: 'Guthaben neu prüfen',
    cred_btn_continue: 'Trotzdem fortfahren',
    cred_btn_launch: 'Produktion starten',
    cred_bar_no_paid: 'Paid-Credits: $0.00 (Quest: {tier}) — Bilderzeugung erfordert bezahlte Credits.',
    cred_bar_key_empty: 'Dein Pollinations-Key-Budget ist aufgebraucht oder abgelaufen — bitte neu verbinden.',
    cred_bar_ok: 'Paid: {paid} · Quest: {tier}',
    cred_msg_no_paid: 'Dein Konto hat aktuell $0.00 Paid-Credits. Story-Planung nutzt zwar Quest-Credits, aber Comic-Illustrationen erfordern bezahlte Pollinations-Credits — der Workflow kann ohne Paid-Credits möglicherweise nicht abgeschlossen werden.',
    cred_msg_key_empty: 'Dein Pollinations-Key-Budget ist erschöpft oder abgelaufen. Verbinde dich neu mit Pollinations oder lade dein Konto auf.',
    cred_msg_ok: 'Bezahlte Pollinations-Credits sind verfügbar. Text- und Bilderzeugung sind einsatzbereit.',
    cred_run_err_title: 'Workflow wegen fehlender Paid-Credits / Guthaben gestoppt',
    cred_run_err_desc: 'Lade Paid-Credits bei Pollinations auf (oder erneuere den Key) und klicke danach beim fehlgeschlagenen Schritt auf Wiederholen.',
    cred_bar_low_key: 'Key-Limit: nur {key} verfügbar (Konto-Paid: {paid}) — Workflow könnte vorzeitig stoppen.',
    cred_bar_low_paid: 'Wenig Paid-Credits: {paid} (Quest: {tier}) — Für einen ganzen Comic evtl. nicht ausreichend.',
    cred_bar_ok_capped: 'Key: {key} · Paid: {paid} · Quest: {tier}',
    cred_msg_low_key: 'Dein aktiver Pollinations-API-Key ist auf {key} Restbudget begrenzt (obwohl dein Konto {paid} Paid-Credits hat). Ein Comic benötigt meist mehr als {key}, daher könnte der Workflow abbrechen, wenn du das Key-Limit nicht erhöhst oder neu verbindest.',
    cred_msg_low_paid: 'Dein Konto hat nur noch {paid} Paid-Credits. Für mehrseitige Comic-Illustrationen reicht das evtl. nicht bis zum Ende.',
    cred_btn_keys: 'Keys bei Pollinations verwalten',
    btn_style_helper: 'Stil-Helfer',
    btn_story_helper: 'Story- & Franchise-Helfer',
    helper_style_title: 'Anime- & Comic-Stil-Helfer',
    helper_story_title: 'Story- & Franchise-Helfer',
    helper_style_welcome: 'Sag mir, welche Stimmung oder welche Anime/Comics du magst – oder wähle unten einen Schnellstart. Ich kann dir direkt Testbilder zeichnen und eine knackige Stil-Anweisung erstellen!',
    helper_story_welcome: 'Teile eine erste Idee oder wähle unten einen Schnellstart. Ich nutze Erfolgsmechaniken großer Franchises (ohne Kopien), um mit dir eine originelle Show-DNA zu bauen!',
    helper_style_ph: 'Beschreibe einen Stil, Vorbilder oder bitte um Testbilder...',
    helper_story_ph: 'Teile deine grobe Idee oder bitte um 3 Franchise-Konzepte...',
    helper_apply_btn: 'Ins Formular übernehmen',
    helper_apply_latest: 'Entwurf übernehmen',
    helper_applied_toast: 'Ins Auftragsformular übernommen!',
    helper_use_msg: 'Übernehmen',
    helper_chips_style: [
      '90er Dark-Sci-Fi-OVA (Cel-Shading, Neon-Schatten)',
      'Warme Märchen-Fantasy (Aquarell & Tusche)',
      'Dynamischer Shonen-Action-Stil (starke Outlines & Akzentfarbe)',
      'Überrasch mich! Stell mir 2 kurze Fragen'
    ],
    helper_chip_match_story: '✨ 3 passende Stilrichtungen für meine Story-Idee vorschlagen',
    helper_chip_match_story_prompt: 'Bitte analysiere meine obige Story-Idee, schlage mir 3 kontrastreiche visuelle Stilrichtungen passend zu Stimmung und Welt vor und zeichne direkt Testbilder mit studio_generate_style_previews, damit ich sie sofort in einer Live-Galerie vergleichen kann!',
    helper_chips_story: [
      'Schlag mir 3 originelle Anime-Serien-Motoren vor',
      'Mystery-Thriller mit cleverer Enthüllungs-Uhr',
      'Ungleiches Duo in einer seltsamen neuen Welt',
      'Hilf mir bei meiner groben Idee – stell mir 2 Fragen'
    ],
    helper_model_default: 'Studio-Standard',
    tts_speak: 'Anhören',
    tts_loading: 'Stimme...',
    tts_stop: 'Stopp',
    sketches_label: 'Seiten',
    lang_names: { en: 'English (EN)', de: 'Deutsch (DE)', pt: 'Português (PT)' }
  },
  pt: {
    tab_create: 'Criar', tab_progress: 'Progresso', tab_chat: 'Assistente',
    menu_workspace: 'Espaço de Trabalho',
    menu_pro_title: 'Workbench Pro (Chatty)',
    menu_pro_sub: 'Ferramentas avançadas de IA, fluxos e logs. Você pode voltar ao Studio a qualquer momento.',
    menu_logout_title: 'Sair',
    menu_logout_sub: 'Encerrar sessão neste dispositivo',
    menu_update_title: 'Atualizações do Sistema',
    menu_update_sub: 'Verificar novos recursos e atualizar o SAGE',
    upd_modal_title: 'Atualizações do SAGE',
    upd_current_ver: 'Versão Atual:',
    upd_whats_new: 'Novidades',
    upd_progress_log: 'Progresso da Atualização',
    upd_btn_apply: 'Aplicar Atualização Agora',
    upd_checking: 'Verificando atualizações...',
    upd_uptodate: 'Seu SAGE Studio está atualizado ✓',
    upd_available: 'Nova atualização disponível:',
    upd_running: 'Uma atualização já está em andamento em segundo plano...',
    upd_confirm: 'Atualizar o SAGE agora?\n\nO novo código e atualizações seguras do banco serão aplicados automaticamente.',
    upd_done_reload: 'Atualização concluída com sucesso! Recarregar o SAGE Studio agora?',
    upd_status_running: 'Em execução...',
    upd_status_done: 'Concluído ✓',
    upd_status_failed: 'Falhou ✕',
    sec_choose: '1. Escolha o que deseja criar',
    sec_details: '2. Preencha os detalhes da história',
    adv_options: 'Opções Avançadas e Arquivos',
    sec_assistant: '3. Assistente e Despacho',
    lbl_order_model: 'Assistente ([🔧])',
    lbl_fallback_model: 'Alternativo (Opc.)',
    no_fallback: '-- Sem Modelo Alternativo --',
    dispatcher_hint: 'Coordena a criação do pedido e o chat. As etapas do fluxo usam seus próprios modelos especializados.',
    sec_preview: '4. Prévia do Plano de Produção',
    btn_start: 'Iniciar Criação',
    btn_launching: 'Iniciando...',
    btn_starting_wf: 'Iniciando fluxo...',
    btn_staging: 'Preparando dados...',
    loading_templates: 'Carregando modelos...',
    loading_projects: 'Carregando projetos...',
    active_projects: 'Projetos Ativos',
    btn_refresh: 'Atualizar',
    btn_new: 'Novo',
    aud_creator: '🎨 Modo Criador',
    aud_admin: '🛠️ Detalhes Admin',
    chat_welcome_title: 'Pergunte ao Assistente SAGE',
    chat_welcome_body: 'Pergunte como funciona a criação de quadrinhos, peça ajuda para elaborar uma ideia de história, acompanhe um projeto ativo ou mude para Detalhes Admin a qualquer momento.',
    chat_input_ph: 'Pergunte qualquer coisa sobre sua história, quadrinho ou status... (Enter envia, Shift+Enter quebra linha)',
    chat_thinking: '⏳ Pensando / trabalhando...',
    popular: 'Popular',
    attach_file: 'Anexar Arquivo',
    select_wf: '-- Selecione um Fluxo WTF --',
    no_projects_opt: 'Nenhum projeto ainda',
    no_projects_html: 'Nenhum projeto ativo encontrado. Abra „Criar“ para iniciar seu primeiro quadrinho!',
    pub_complete: '🎉 Publicação Concluída!',
    pub_desc: 'Todas as páginas, diálogos e ilustrações foram montados em PDF de alta resolução.',
    dl_pdf: 'Baixar PDF do Quadrinho',
    stages_finished: 'etapas concluídas',
    sync_billing: 'Sincronizar Custos',
    syncing: 'Sincronizando...',
    btn_pause: 'Pausar', btn_resume: 'Retomar', btn_cancel: 'Cancelar', btn_retry: 'Tentar novamente', btn_approve: 'Aprovar',
    st_pending: 'pendente', st_running: 'em execução', st_active: 'ativo', st_done: 'concluído',
    st_failed: 'falhou', st_paused: 'pausado', st_cancelled: 'cancelado', st_rescuing: 'reparando',
    sub_story_plan: '✦ Plano da História',
    sub_writers_room: '🪶 Sala de Roteiristas',
    sub_parallel: '🌪️ Tarefas Paralelas',
    sub_illustrations: '🖼️ Ilustrações',
    sub_mag_pdf: '📕 PDF da Revista',
    sub_step_log: '📋 Registro da Etapa',
    sub_polli_cost: '🌸 Custo e Atividade do Provedor',
    sub_step_logs_roles: 'Logs da Etapa',
    steps_done: 'etapas concluídas', roles_done: 'concluídos',
    status_completed: 'Concluído', status_drawing: 'Desenhando', status_queued: 'Na fila', status_failed: 'Falhou',
    compiling_pdf: 'Compilando PDF...',
    auto_repair: '🐳 Auto-reparo ativo',
    preview_default_desc: 'Pipeline automatizado de criação e publicação.',
    h_wrish_title: 'Invenção da História (Wrish)', h_wrish_desc: 'Estrutura mundo, personagens, estilo visual e batidas dos episódios.',
    h_splash_title: 'Refino de Roteiro (Splash)', h_splash_desc: 'Refina diálogos e compila o roteiro de quadros página por página.',
    h_cont_title: 'Registro Visual e de Personagens (Continuity)', h_cont_desc: 'Registra aparências e referências visuais para manter consistência.',
    h_fb_title: 'Desenho das Ilustrações (Frame Batch)', h_fb_desc: 'Desenha páginas e capa em paralelo com ajuste automático de prompts.',
    h_cp_title: 'Montagem e PDF da Revista (Comic Publish)', h_cp_desc: 'Reúne ilustrações e capa em alta resolução em um PDF para download.',
    h_sw_title: 'Produção Paralela de Episódios (Swarmish)', h_sw_desc: 'Produz vários episódios em paralelo e consolida os resultados.',
    h_ag_title: 'Agente Especialista (Agentish)', h_ag_desc: 'Executa um agente especialista com regras definidas.',
    h_man_title: 'Ponto de Revisão (Manual)', h_man_desc: 'Pausa para revisão e aprovação do criador.',
    toast_fill: 'Por favor preencha',
    toast_started: 'iniciado',
    toast_refreshed: 'Projetos atualizados',
    toast_new_chat: 'Nova conversa iniciada',
    toast_stopped: 'Geração interrompida',
    toast_lang_set: 'Idioma alterado para',
    cont_box_title: 'Guia de JSON de Continuidade',
    cont_box_hint: 'Copie estas instruções para qualquer IA (ChatGPT, Claude, Gemini) para gerar um JSON de Continuidade válido para um episódio e cole ou anexe-o abaixo.',
    cont_btn_copy_ai: 'Copiar Instruções de IA',
    cont_btn_example: 'Ver Exemplo JSON',
    cont_modal_title: 'Formato JSON de Continuidade & Instruções de IA',
    cont_tab_example: 'Exemplo JSON',
    cont_tab_ai: 'Instruções de IA',
    cont_copy_example: 'Copiar Exemplo JSON',
    cont_copy_ai: 'Copiar Instruções de IA',
    cont_copied_ai: 'Instruções de IA copiadas! Cole em qualquer IA para gerar o JSON de Continuidade de um episódio.',
    cont_copied_ex: 'Exemplo de JSON de Continuidade copiado!',
    cont_close: 'Fechar',
    btn_validating: 'Verificando JSON...',
    btn_ai_repairing: 'IA reparando JSON...',
    json_repaired_msg: 'Formatação JSON reparada automaticamente',
    cred_details_btn: 'Créditos',
    cred_modal_title: 'Aviso de Créditos Pollinations',
    cred_paid_lbl: 'Créditos Pagos',
    cred_quest_lbl: 'Créditos Quest',
    cred_key_lbl: 'Limite da Chave',
    cred_btn_topup: 'Recarregar na Pollinations',
    cred_btn_reauth: 'Reconectar Chave',
    cred_btn_recheck: 'Verificar Saldo',
    cred_btn_continue: 'Continuar Mesmo Assim',
    cred_btn_launch: 'Iniciar Criação',
    cred_bar_no_paid: 'Créditos Pagos: $0.00 (Quest: {tier}) — A geração de imagens requer créditos pagos.',
    cred_bar_key_empty: 'O limite da sua chave Pollinations acabou ou expirou — reconecte para continuar.',
    cred_bar_ok: 'Pagos: {paid} · Quest: {tier}',
    cred_msg_no_paid: 'Sua conta está com $0.00 em Créditos Pagos. O roteiro pode usar créditos Quest, mas as ilustrações do quadrinho exigem Créditos Pagos da Pollinations — portanto o fluxo pode não concluir sem recarga.',
    cred_msg_key_empty: 'O limite da sua chave Pollinations acabou ou expirou. Reconecte com a Pollinations ou recarregue sua conta.',
    cred_msg_ok: 'Créditos Pagos disponíveis. Seu fluxo está pronto para gerar textos e ilustrações.',
    cred_run_err_title: 'Fluxo interrompido por falta de Créditos Pagos / Saldo',
    cred_run_err_desc: 'Adicione Créditos Pagos na Pollinations (ou reconecte sua chave) e toque em Tentar novamente na etapa com falha.',
    cred_bar_low_key: 'Limite da Chave: {key} restante (Pago na Conta: {paid}) — O fluxo pode parar no limite.',
    cred_bar_low_paid: 'Créditos Pagos baixos: {paid} (Quest: {tier}) — Pode não bastar para o quadrinho inteiro.',
    cred_bar_ok_capped: 'Chave: {key} · Pagos: {paid} · Quest: {tier}',
    cred_msg_low_key: 'Sua chave Pollinations ativa tem apenas {key} restantes no limite dela (mesmo sua conta tendo {paid} em Créditos Pagos). Gerar páginas de quadrinho geralmente custa mais que {key}, então o fluxo pode parar antes do fim a menos que você aumente o limite ou reconecte.',
    cred_msg_low_paid: 'Sua conta tem apenas {paid} em Créditos Pagos restantes. Ilustrações de várias páginas podem precisar de recarga para concluir.',
    cred_btn_keys: 'Gerenciar Chaves na Pollinations',
    btn_style_helper: 'Guia de Estilo',
    btn_story_helper: 'Guia de História & Franquia',
    helper_style_title: 'Guia de Estilo Anime & Quadrinhos',
    helper_story_title: 'Guia de História & Franquia',
    helper_style_welcome: 'Diga qual clima, anime ou HQ você curte — ou toque em uma opção abaixo. Posso gerar imagens de teste aqui mesmo e criar uma instrução de estilo pronta!',
    helper_story_welcome: 'Compartilhe uma ideia inicial ou escolha um ponto de partida abaixo. Vou usar mecânicas de grandes franquias (sem cópias) para criar um DNA original para sua obra!',
    helper_style_ph: 'Descreva o visual desejado ou peça imagens de teste...',
    helper_story_ph: 'Compartilhe sua ideia ou peça 3 conceitos originais...',
    helper_apply_btn: 'Usar no Formulário',
    helper_apply_latest: 'Aplicar Rascunho',
    helper_applied_toast: 'Aplicado ao formulário do pedido!',
    helper_use_msg: 'Usar Texto',
    helper_chips_style: [
      'OVA Sci-Fi sombrio dos anos 90 (cel-shaded, neon)',
      'Fantasia pintada acolhedora (aquarela e nanquim)',
      'Ação shonen cinética (traço forte e cor de destaque)',
      'Me surpreenda! Faça 2 perguntas rápidas'
    ],
    helper_chip_match_story: '✨ Propor 3 estilos adaptados à minha ideia de história',
    helper_chip_match_story_prompt: 'Por favor, analise a minha ideia de história acima, proponha 3 direções de estilo visual contrastantes adaptadas ao clima e ao mundo dela, e gere imagens de teste imediatamente com studio_generate_style_previews para que eu possa compará-las em uma galeria ao vivo!',
    helper_chips_story: [
      'Crie 3 motores originais de franquia anime',
      'Thriller de mistério com relógio de revelações',
      'Dupla improvável em um mundo estranho',
      'Lapidar minha ideia inicial — faça 2 perguntas'
    ],
    helper_model_default: 'Padrão do Studio',
    tts_speak: 'Ouvir',
    tts_loading: 'Voz...',
    tts_stop: 'Parar',
    sketches_label: 'cenas',
    lang_names: { en: 'English (EN)', de: 'Deutsch (DE)', pt: 'Português (PT)' }
  }
};

// ── Continuity JSON Example & Distilled AI Instructions ─────────────────────
const CONTINUITY_EXAMPLE_OBJ = {
  continuity_tags_new: {
    DP2_PRAINE: "a gaunt male investigator in his thirties with sharp cheekbones, windswept dark hair, pale eyes, and a long charcoal trenchcoat over a slate-gray utility vest",
    DP2_CINDER: "a heavily built, scarred brawler with close-cropped rust-red hair, heavy knuckle wraps, and a battered leather shoulder harness",
    DP1_SKY_CARRIER: "an enormous extraterrestrial Architect sky carrier with colossal asymmetrical structural ribs and cold blue ventral thrusters"
  },
  sketches: [
    {
      name: "DP2 EP04 SCN01_The_Locked_Cellar",
      description: "Anime comic book panel scene, formatted as a full comic book page with multiple panels, black page background, panels separated by black gutters, In a damp stone cellar with cracked brickwork and a low vaulted ceiling illuminated by flickering green lanterns, D Praine ({DP2_PRAINE}) confronts Cinder ({DP2_CINDER}) over an open iron crate resting on a rotting wooden trestle. D Praine demands answers, pointing at the glowing artifact inside, yelling, 'Who unlocked the vault?' A glowing red floating HUD display panel shows the text 'CRITICAL OVERRIDE'. Stylized bold angular text reading 'CLANG!' bursts across the lower panel in crimson lettering. Cel-shaded anime art style, moody directional lighting, crisp ink linework, muted cyberpunk color palette."
    },
    {
      name: "DP2 EP04 SCN02_The_Escape",
      description: "Anime comic book panel scene, formatted as a full comic book page with multiple panels, black page background, panels separated by black gutters, An explosive blast shatters the cellar door as D Praine ({DP2_PRAINE}) flees into pouring rain outside a crumbling stone archway opening onto a cobblestone alley. Cinder ({DP2_CINDER}) fires a heavy sidearm through thick smoke as high above, Sky Carrier ({DP1_SKY_CARRIER}) drifts through storm clouds. Stylized bold angular text reading 'KABOOM!' bursts across the upper panel in jagged yellow lettering. Cel-shaded anime art style, moody directional lighting, crisp ink linework, muted cyberpunk color palette.",
      overrides: {
        DP2_PRAINE: "wearing a torn high-collared trenchcoat drenched in rainwater, with soot smeared across his jaw",
        DP2_CINDER: "his right arm glowing with blue thermal energy"
      }
    },
    {
      name: "DP2 COVER_EP04",
      description: "Anime comic book glossy cover art, full page single key art layout, bold centered title typography, high-impact poster composition, D Praine ({DP2_PRAINE}) stands atop a rain-slicked skyscraper edge looking down at a vast neon-drenched cityscape of glass towers, holographic signage, and glowing traffic arteries below, his hand reaching toward a looming shadow in the storm while Sky Carrier ({DP1_SKY_CARRIER}) looms in the clouds overhead. Cel-shaded anime art style, moody directional lighting, crisp ink linework, muted cyberpunk color palette."
    }
  ]
};
const CONTINUITY_EXAMPLE_JSON = JSON.stringify(CONTINUITY_EXAMPLE_OBJ, null, 2);

const CONTINUITY_AI_INSTRUCTIONS = {
    "en": "# COMIC BOOK EPISODE — CONTINUITY JSON GENERATOR INSTRUCTIONS\n\nYou are writing a complete comic book episode as a **single unified Continuity JSON object** ready for automated ingestion and rendering.\nOutput **ONLY valid raw JSON** (no prose or commentary outside the JSON).\n\n---\n\n## 1. EXACT JSON SCHEMA\n\n```json\n{\n  \"continuity_tags_new\": {\n    \"SSS_TAG_NAME\": \"canonical baseline physical traits ONLY (string)\"\n  },\n  \"sketches\": [\n    {\n      \"name\": \"SSS EPxx SCN01_Title_In_Underscores\",\n      \"description\": \"...\",\n      \"overrides\": {\n        \"SSS_TAG_NAME\": \"optional temporary scene delta (rain, soot, torn clothes)\"\n      }\n    },\n    {\n      \"name\": \"SSS COVER_EPxx\",\n      \"description\": \"...\"\n    }\n  ]\n}\n```\n\n* **STRICT JSON ESCAPING RULE:** Inside `description` strings, **always use single quotes (`'...'`)** for spoken dialogue, HUD text, and SFX (e.g. `yelling, 'Who unlocked the vault?'`, `text 'CRITICAL OVERRIDE'`, `reading 'KABOOM!'`) — NEVER leave unescaped double quotes (`\"`) or raw line breaks inside a JSON string value, and never add trailing commas.\n* **Do NOT include** `img2img_frame_id` or any reference frame fields. Every entry in `continuity_tags_new` must be a plain string description.\n* **No empty or skipped scenes:** `sketches` must contain sequential page objects (`SCN01`, `SCN02`, ... `SCNnn`) followed strictly by **1 final episode cover object** (`SSS COVER_EPxx`).\n\n---\n\n## 2. NAMING & TAG PREFIX PROTOCOL\n\n* **3-Character Series\/Season Prefix (`SSS`):** 2-letter Series abbreviation + 1-digit Season number (e.g., `DP2` for *D Praine* Season 2).\n* **Scene Names:** `SSS EPxx SCNyy_Title_In_Underscores` (e.g. `DP2 EP04 SCN01_The_Locked_Cellar`).\n* **Cover Name (last object):** `SSS COVER_EPxx` (e.g. `DP2 COVER_EP04`).\n* **Tag Format:** `{SSS_TAG_NAME}` in uppercase (e.g. `{DP2_PRAINE}`, `{DP2_CINDER}`). Every tag used in `sketches` MUST be defined in `continuity_tags_new`.\n* **Permitted Tag Categories ONLY:**\n  * Characters (`{DP2_PRAINE}`)\n  * Companions \/ non-human familiars \/ spirits\n  * Persistent vehicles or creatures that always render identically\n  * Reusable style tags\n* **FORBIDDEN Tag Categories (NO EXCEPTIONS):**\n  * **Locations** (NO `_LOCATION`, `LOC_`, `SUB_` tags — always describe locations in rich prose per scene)\n  * **Artifacts, Items, Weapons, Objects** (NO `ART_`, `ITEM_`, `OBJ_` tags — always describe them in prose per scene)\n* **First-Mention Rule per Sketch:**\n  * Every sketch MUST contain at least one `{SSS_TAG_NAME}` tag.\n  * On **first mention** of a character inside a sketch, write: `Canonical Name ({SSS_TAG_NAME})` — e.g. `D Praine ({DP2_PRAINE})`.\n  * On **all later mentions** inside that same sketch, use the canonical name only (`D Praine`) without repeating the `{TAG}`.\n  * In the next sketch, repeat `Canonical Name ({SSS_TAG_NAME})` on first mention again.\n* **Baseline Tag Scope (`continuity_tags_new`):** Permanent physical traits ONLY (face, hair, build, signature baseline attire). Never put temporary poses, camera angles, lighting, or battle damage inside `continuity_tags_new`.\n\n---\n\n## 3. SMART SCENE OVERRIDES\n\n* Add `\"overrides\"` to a sketch object ONLY when a scene requires a temporary physical change (soaked clothes, soot, injury, glowing aura).\n* Keys in `overrides` must be bare tag names without braces (e.g. `\"DP2_PRAINE\"`).\n* **Smart Append (default):** Your override string is automatically appended to the character's baseline description — write only the delta (e.g. `\"drenched in rainwater, soot smeared across his jaw\"`).\n* **Hard Override (optional):** Add `\"hard_override\": 1` to the sketch object ONLY when a tag needs total visual replacement (e.g. full disguise or silhouette).\n\n---\n\n## 4. `description` PROMPT ARCHITECTURE (SINGLE FLOWING PARAGRAPH)\n\nBuild each `description` as **one continuous flowing paragraph** in this exact order:\n\n1. **Mandatory Exact Prefix:**\n   * **Standard Pages (`SCN01`..`SCNnn`):**\n     `Anime comic book panel scene, formatted as a full comic book page with multiple panels, black page background, panels separated by black gutters, `\n   * **Episode Cover (`COVER_EPxx`):**\n     `Anime comic book glossy cover art, full page single key art layout, bold centered title typography, high-impact poster composition, `\n2. **Location & Atmosphere (Stateless Priming):** Describe the entire environment from scratch every time (architecture, weather, lighting, time of day, active damage, mood). Never write *\"same room as before\"* or reference other scenes\/episodes.\n3. **Dramatic Action & Entity Tags:** Describe what happens and why it matters dramatically. **Trust the image model** — do NOT prescribe mechanical camera shot lists or *\"Panel 1 shows... Panel 2 shows...\"*.\n4. **Dialogue, HUD Readouts & Comic SFX (use single quotes inside JSON strings):**\n   * **Dialogue:** Quoted speech attached to a character: `D Praine ({DP2_PRAINE}) slams his fist on the crate, yelling, 'Who unlocked the vault?'`\n   * **Floating UI \/ HUD:** `A glowing red floating HUD display panel shows the text 'CRITICAL OVERRIDE'`\n   * **Comic SFX:** `Stylized bold angular text reading 'KABOOM!' bursts across the upper panel in jagged yellow lettering.`\n5. **Mandatory Style Suffix:** End every paragraph with 3–4 concrete rendering directives, e.g.:\n   `Cel-shaded anime art style, moody directional lighting, crisp ink linework, muted cyberpunk color palette.`\n\n---\n\n## 5. GUARDRAILS & LANGUAGE\n\n* **14+ Rating:** High stakes, tension, and atmosphere; no explicit gore or sexual content.\n* **Zero Commentary:** No writer notes or beat references (e.g. *\"per beat 3\"*). Pure visual scene prose only.\n* **Language:** Keep the JSON keys, mandatory prefix strings, and visual prose\/style suffix in English for reliable image rendering. Write all spoken dialogue, HUD readouts, SFX, and cover title text in English.",
    "de": "# COMIC-EPISODE — CONTINUITY-JSON ANWEISUNGEN FÜR DIE KI\n\nDu erstellst eine vollständige Comic-Episode als **einzelnes einheitliches Continuity-JSON-Objekt**, bereit für die automatisierte Erfassung und das Rendering.\nAusgabe: **AUSSCHLIESSLICH gültiges reines JSON** (keinerlei Fließtext, Erklärungen oder Begleitkommentare außerhalb des JSON).\n\nWICHTIGE SPRACH-REGEL:\n- Die visuelle Bildprosa, die festen Formatierungs-Präfixe und der Stil-Suffix müssen auf **Englisch** verfasst werden, damit die Bildmodelle optimale Ergebnisse liefern.\n- Alle **gesprochenen Charakter-Dialoge**, **Comic-Soundeffekte (SFX)**, **HUD-Bildschirmtexte** und der **Cover-Titeltext** MÜSSEN ZWINGEND AUF DEUTSCH verfasst werden!\n\n---\n\n## 1. EXAKTES JSON-SCHEMA\n\n```json\n{\n  \"continuity_tags_new\": {\n    \"SSS_TAG_NAME\": \"NUR kanonische physische Basis-Merkmale (String auf Englisch)\"\n  },\n  \"sketches\": [\n    {\n      \"name\": \"SSS EPxx SCN01_Title_In_Underscores\",\n      \"description\": \"...\",\n      \"overrides\": {\n        \"SSS_TAG_NAME\": \"optionales temporäres Szenen-Delta (Regen, Ruß, zerrissene Kleidung)\"\n      }\n    },\n    {\n      \"name\": \"SSS COVER_EPxx\",\n      \"description\": \"...\"\n    }\n  ]\n}\n```\n\n* **STRIKTE REGEL FÜR ANFÜHRUNGSZEICHEN:** Verwende innerhalb der `description`-Strings **immer einfache Anführungszeichen (`'...'`)** für deutsche Dialoge, HUD-Texte und SFX (z. B. `yelling, 'Wer hat den Tresor geöffnet?'`, `text 'SYSTEM-NOTABSCHALTUNG'`, `reading 'KABUMM!'`) — NIEMALS unmaskierte doppelte Anführungszeichen (`\"`) oder Zeilenumbrüche innerhalb eines JSON-Strings verwenden, und keine abschließenden Kommas (Trailing Commas) setzen.\n* **KEINE** `img2img_frame_id` oder Frame-Referenzen einfügen. Jeder Eintrag in `continuity_tags_new` muss ein reiner Beschreibungs-String sein.\n* **Keine leeren oder ausgelassenen Szenen:** `sketches` muss fortlaufend nummerierte Seiten-Objekte (`SCN01`, `SCN02`, ... `SCNnn`) enthalten, gefolgt von **genau 1 finalen Episoden-Cover-Objekt** (`SSS COVER_EPxx`).\n\n---\n\n## 2. NAMENSGEBUNG & TAG-PRÄFIX-PROTOKOLL\n\n* **3-Zeichen Serien\/Staffel-Präfix (`SSS`):** 2-Buchstaben Serienkürzel + 1-stellige Staffelnummer (z. B. `DP2` für *D Praine* Staffel 2).\n* **Szenennamen:** `SSS EPxx SCNyy_Title_In_Underscores` (z. B. `DP2 EP04 SCN01_The_Locked_Cellar`).\n* **Covername (letztes Objekt):** `SSS COVER_EPxx` (z. B. `DP2 COVER_EP04`).\n* **Tag-Format:** `{SSS_TAG_NAME}` in Großbuchstaben (z. B. `{DP2_PRAINE}`, `{DP2_CINDER}`). Jeder in `sketches` verwendete Tag MUSS in `continuity_tags_new` definiert sein.\n* **NUR erlaubte Tag-Kategorien:**\n  * Charaktere (`{DP2_PRAINE}`)\n  * Begleiter \/ nicht-menschliche Vertraute \/ Geister\n  * Wiederkehrende Fahrzeuge oder Kreaturen mit identischem Aussehen\n  * Wiederverwendbare Stil-Tags\n* **VERBOTENE Tag-Kategorien (KEINE AUSNAHMEN):**\n  * **Orte \/ Schauplätze** (KEINE `_LOCATION`-, `LOC_`-, `SUB_`-Tags — Umgebungen immer als Fließtext pro Szene beschreiben)\n  * **Artefakte, Gegenstände, Waffen, Objekte** (KEINE `ART_`-, `ITEM_`-, `OBJ_`-Tags — immer als Fließtext pro Szene beschreiben)\n* **Ersterwähnungs-Regel pro Sketch:**\n  * Jeder Sketch MUSS mindestens einen `{SSS_TAG_NAME}`-Tag enthalten.\n  * Bei der **ersten Erwähnung** eines Charakters innerhalb eines Sketches schreibe: `Kanonischer Name ({SSS_TAG_NAME})` — z. B. `D Praine ({DP2_PRAINE})`.\n  * Bei **allen weiteren Erwähnungen** im selben Sketch nur noch den Namen verwenden (`D Praine`), ohne den `{TAG}` zu wiederholen.\n  * Im nächsten Sketch bei der ersten Erwähnung wieder `Kanonischer Name ({SSS_TAG_NAME})` verwenden.\n* **Umfang der Basis-Tags (`continuity_tags_new`):** NUR dauerhafte physische Merkmale (Gesicht, Haare, Statur, charakteristische Grundkleidung auf Englisch beschrieben). Niemals temporäre Posen, Kamerawinkel, Lichtverhältnisse oder Kampfspuren in `continuity_tags_new` packen.\n\n---\n\n## 3. SMARTE SZENEN-OVERRIDES\n\n* Füge ein `\"overrides\"`-Objekt zu einem Sketch NUR hinzu, wenn eine Szene eine vorübergehende physische Veränderung erfordert (durchnässte Kleidung, Ruß, Verletzung, glühende Aura).\n* Schlüssel in `overrides` sind reine Tag-Namen ohne geschweifte Klammern (z. B. `\"DP2_PRAINE\"`).\n* **Smart Append (Standard):** Der Override-Text wird automatisch an die Basisbeschreibung des Charakters angehängt — schreibe nur das Delta auf Englisch (z. B. `\"drenched in rainwater, soot smeared across his jaw\"`).\n* **Hard Override (optional):** Setze `\"hard_override\": 1` im Sketch-Objekt NUR, wenn ein Tag eine vollständige visuelle Neudefinition erfordert (z. B. Verkleidung oder Silhouette).\n\n---\n\n## 4. AUFBAU DES `description`-PROMPTS (EIN EINZIGER FLIESSENDER ABSATZ)\n\nFormuliere jede `description` als **einen einzigen zusammenhängenden Absatz** in exakt dieser Reihenfolge:\n\n1. **Verpflichtendes exaktes Präfix (auf Englisch):**\n   * **Standard-Seiten (`SCN01`..`SCNnn`):**\n     `Anime comic book panel scene, formatted as a full comic book page with multiple panels, black page background, panels separated by black gutters, `\n   * **Episoden-Cover (`COVER_EPxx`):**\n     `Anime comic book glossy cover art, full page single key art layout, bold centered title typography, high-impact poster composition, `\n2. **Ort & Atmosphäre (auf Englisch):** Beschreibe die Umgebung in jedem Sketch von Grund auf neu (Architektur, Wetter, Licht, Tageszeit, Schäden, Stimmung). Schreibe niemals *\"same room as before\"* und verweise nicht auf andere Szenen\/Episoden.\n3. **Dramatische Handlung & Tags (auf Englisch):** Beschreibe, was passiert und warum es dramatisch zählt. **Vertraue dem Bildmodell** — erstelle keine mechanischen Kamera-Listen oder *\"Panel 1 shows... Panel 2 shows...\"*.\n4. **Dialoge, HUD & Comic-SFX (ZWINGEND AUF DEUTSCH, mit einfachen Anführungszeichen!):**\n   * **Deutscher Dialog:** Wörtliche Rede auf Deutsch an den Charakter gekoppelt: `D Praine ({DP2_PRAINE}) slams his fist on the crate, yelling, 'Wer hat den Tresor geöffnet?'`\n   * **Deutscher HUD-Text:** `A glowing red floating HUD display panel shows the text 'SYSTEMÜBERLASTUNG'`\n   * **Deutsche Comic-SFX:** `Stylized bold angular text reading 'KABUMM!' bursts across the upper panel in jagged yellow lettering.`\n5. **Verpflichtender Stil-Suffix (auf Englisch):** Beende jeden Absatz mit 3–4 konkreten Render-Anweisungen, z. B.:\n   `Cel-shaded anime art style, moody directional lighting, crisp ink linework, muted cyberpunk color palette.`\n\n---\n\n## 5. RICHTLINIEN & SPRACHE\n\n* **Altersfreigabe 14+:** Hohe Einsätze, Spannung und Atmosphäre; keine explizite Gewaltdarstellung oder sexuelle Inhalte.\n* **Keinerlei Metatexte:** Keine Notizen des Autors oder Verweise auf Handlungs-Beats (z. B. *\"per beat 3\"*). Nur reine visuelle Szenenprosa.\n* **Sprachregel (Verbindlich):** \n  - Die JSON-Schlüssel, die festen Bild-Präfixe, die visuelle Szenenbeschreibung und die Stil-Suffixe müssen auf **Englisch** sein, um zuverlässige Illustrationen zu erzeugen.\n  - Sämtliche **gesprochenen Dialoge**, **HUD-Texte**, **Comic-SFX** und der **Titeltext auf dem Cover** MÜSSEN AUSNAHMSLOS AUF DEUTSCH formuliert werden!",
    "pt": "# EPISÓDIO DE QUADRINHO — INSTRUÇÕES DO GERADOR JSON DE CONTINUIDADE\n\nVocê está criando um episódio completo de quadrinhos como um **único objeto JSON de Continuidade unificado**, pronto para ingestão e renderização automatizadas.\nSaída: **APENAS JSON bruto e válido** (sem nenhum texto, introdução, explicação ou comentário fora do JSON).\n\nREGRA CRUCIAL DE IDIOMA:\n- A prosa visual dos cenários, os prefixos fixos de layout e o sufixo de estilo devem ser escritos em **inglês** para garantir a renderização de alta qualidade pelos modelos de imagem.\n- Todos os **diálogos falados**, **efeitos sonoros (SFX)**, **textos de telas\/HUD** e o **título da capa** DEVEM OBRIGATORIAMENTE SER ESCRITOS EM PORTUGUÊS!\n\n---\n\n## 1. ESQUEMA JSON EXATO\n\n```json\n{\n  \"continuity_tags_new\": {\n    \"SSS_TAG_NAME\": \"APENAS características físicas canônicas de base (string em inglês)\"\n  },\n  \"sketches\": [\n    {\n      \"name\": \"SSS EPxx SCN01_Title_In_Underscores\",\n      \"description\": \"...\",\n      \"overrides\": {\n        \"SSS_TAG_NAME\": \"delta de cena temporário opcional (chuva, fuligem, roupas rasgadas)\"\n      }\n    },\n    {\n      \"name\": \"SSS COVER_EPxx\",\n      \"description\": \"...\"\n    }\n  ]\n}\n```\n\n* **REGRA RÍGIDA DE ASPAS:** Dentro das strings `description`, **sempre use aspas simples (`'...'`)** para diálogos, textos de HUD e efeitos sonoros em português (ex.: `yelling, 'Quem destrancou o cofre?'`, `text 'SOBRECARGA DO SISTEMA'`, `reading 'CABUM!'`) — NUNCA deixe aspas duplas sem escape (`\"`) ou quebras de linha brutas dentro de um valor de string JSON, e nunca coloque vírgulas finais (trailing commas).\n* **NÃO inclua** `img2img_frame_id` nem campos de referência de quadros. Cada entrada em `continuity_tags_new` deve ser uma string de descrição simples.\n* **Sem cenas vazias ou puladas:** `sketches` deve conter objetos de página sequenciais (`SCN01`, `SCN02`, ... `SCNnn`) seguidos estritamente por **1 objeto final de capa do episódio** (`SSS COVER_EPxx`).\n\n---\n\n## 2. PROTOCOLO DE NOMENCLATURA E PREFIXO DE TAGS\n\n* **Prefixo de Série\/Temporada de 3 Caracteres (`SSS`):** 2 letras de abreviação da série + 1 dígito da temporada (ex.: `DP2` para *D Praine* Temporada 2).\n* **Nomes de Cena:** `SSS EPxx SCNyy_Title_In_Underscores` (ex.: `DP2 EP04 SCN01_The_Locked_Cellar`).\n* **Nome da Capa (último objeto):** `SSS COVER_EPxx` (ex.: `DP2 COVER_EP04`).\n* **Formato de Tag:** `{SSS_TAG_NAME}` em maiúsculas (ex.: `{DP2_PRAINE}`, `{DP2_CINDER}`). Cada tag usada em `sketches` DEVE estar definida em `continuity_tags_new`.\n* **APENAS Categorias Permitidas de Tags:**\n  * Personagens (`{DP2_PRAINE}`)\n  * Companheiros \/ familiares não-humanos \/ espíritos\n  * Veículos ou criaturas recorrentes que renderizam sempre de forma idêntica\n  * Tags de estilo reutilizáveis\n* **Categorias de Tags PROIBIDAS (SEM EXCEÇÕES):**\n  * **Locais \/ Cenários** (NÃO use tags `_LOCATION`, `LOC_`, `SUB_` — sempre descreva cenários em prosa por cena)\n  * **Artefatos, Itens, Armas, Objetos** (NÃO use tags `ART_`, `ITEM_`, `OBJ_` — sempre descreva em prosa por cena)\n* **Regra de Primeira Menção por Sketch:**\n  * Cada sketch DEVE conter pelo menos uma tag `{SSS_TAG_NAME}`.\n  * Na **primeira menção** de um personagem dentro de um sketch, escreva: `Nome Canônico ({SSS_TAG_NAME})` — ex.: `D Praine ({DP2_PRAINE})`.\n  * Em **todas as menções seguintes** dentro do mesmo sketch, use apenas o nome canônico (`D Praine`), sem repetir a `{TAG}`.\n  * No sketch seguinte, repita `Nome Canônico ({SSS_TAG_NAME})` na primeira menção novamente.\n* **Escopo das Tags de Base (`continuity_tags_new`):** APENAS características físicas permanentes (rosto, cabelo, porte físico, traje padrão característico descritos em inglês). Nunca coloque poses temporárias, ângulos de câmera, iluminação ou danos de batalha em `continuity_tags_new`.\n\n---\n\n## 3. OVERRIDES INTELIGENTES DE CENA\n\n* Adicione o objeto `\"overrides\"` a um sketch APENAS quando a cena exigir uma alteração física temporária (roupas encharcadas, fuligem, ferimento, aura brilhante).\n* As chaves em `overrides` são os nomes simples das tags sem chaves (ex.: `\"DP2_PRAINE\"`).\n* **Smart Append (padrão):** O texto do override é automaticamente concatenado à descrição base do personagem — escreva apenas a diferença em inglês (ex.: `\"drenched in rainwater, soot smeared across his jaw\"`).\n* **Hard Override (opcional):** Adicione `\"hard_override\": 1` ao sketch APENAS se a tag necessitar de substituição visual total (ex.: disfarce completo ou silhueta).\n\n---\n\n## 4. ARQUITETURA DO PROMPT `description` (PARÁGRAFO ÚNICO E FLUIDO)\n\nConstrua cada `description` como **um único parágrafo contínuo e fluido** exatamente nesta ordem:\n\n1. **Prefixo Exato Obrigatório (em inglês):**\n   * **Páginas Padrão (`SCN01`..`SCNnn`):**\n     `Anime comic book panel scene, formatted as a full comic book page with multiple panels, black page background, panels separated by black gutters, `\n   * **Capa do Episódio (`COVER_EPxx`):**\n     `Anime comic book glossy cover art, full page single key art layout, bold centered title typography, high-impact poster composition, `\n2. **Localização e Atmosfera (em inglês):** Descreva o ambiente do zero a cada sketch (arquitetura, clima, luz, hora do dia, danos ativos, clima emocional). Nunca escreva *\"same room as before\"* nem faça referência a outras cenas\/episódios.\n3. **Ação Dramática e Tags (em inglês):** Descreva o que acontece e por que importa dramaticamente. **Confie no modelo de imagem** — NÃO prescreva listas mecânicas de enquadramento ou *\"Panel 1 shows... Panel 2 shows...\"*.\n4. **Diálogos, Textos de HUD e SFX (OBRIGATORIAMENTE EM PORTUGUÊS, com aspas simples!):**\n   * **Diálogo em Português:** Fala citada atribuída ao personagem: `D Praine ({DP2_PRAINE}) slams his fist on the crate, yelling, 'Quem destrancou o cofre?'`\n   * **Texto de Tela \/ HUD em Português:** `A glowing red floating HUD display panel shows the text 'SOBRECARGA DO SISTEMA'`\n   * **SFX de Quadrinhos em Português:** `Stylized bold angular text reading 'CABUM!' bursts across the upper panel in jagged yellow lettering.`\n5. **Sufixo de Estilo Obrigatório (em inglês):** Termine cada parágrafo com 3–4 diretrizes concretas de renderização, ex.:\n   `Cel-shaded anime art style, moody directional lighting, crisp ink linework, muted cyberpunk color palette.`\n\n---\n\n## 5. DIRETRIZES E IDIOMA\n\n* **Classificação 14+:** Alto suspense, tensão e atmosfera; sem violência gráfica explícita nem conteúdo sexual.\n* **Zero Comentários:** Sem notas do autor ou referências a etapas de roteiro (ex.: *\"per beat 3\"*). Apenas prosa visual pura da cena.\n* **Regra de Idioma (Obrigatória):**\n  - As chaves JSON, os prefixos fixos de layout, a prosa visual do ambiente e os sufixos de estilo devem ser escritos em **inglês** para manter o padrão dos modelos de imagem.\n  - Todos os **diálogos falados**, **textos de HUD**, **onomatopeias\/SFX** e o **título impresso na capa** DEVEM SER ESCRITOS SEM EXCEÇÃO EM PORTUGUÊS."
};

// ── Studio Main Application ─────────────────────────────────────────────────
const ST = {
  lang: 'en',
  activeTab: 'create',
  kickstarters: [],
  selectedKs: null,
  workflows: [],
  models: [],
  selectedModel: 'openai',
  selectedFallbackModel: '',
  runs: [],
  activeRunId: null,
  openSubKeys: new Set(),
  autoOpenedKeys: new Set(),
  lastRunDetailSig: '',
  chatSessions: [],
  chatSessionId: null,
  audienceLevel: 'creator',
  isGenerating: false,
  pollTimer: null,
  creditModalResolve: null,
  lastBalanceInfo: null,
  updaterPollTimer: null,
  conversation: [],
  pendingNewRun: false,
  prevMaxRunId: 0,
  newRunPollTimer: null,
  helperPreset: null,
  helperTargetFieldId: null,
  helperTargetKey: null,
  helperSessionId: null,
  helperSessions: [],
  helperConversation: [],
  helperIsGenerating: false,
  helperPollTimer: null,
  helperLatestDraft: null,
  helperSelectedModel: '',
  lastHelperPolliSig: '',
  feedRenderState: {
    main: { rendered: [], wasGen: false },
    helper: { rendered: [], wasGen: false }
  },
  ttsAudio: null,
  ttsActiveBtn: null,
  ttsJobCancelled: false,
  ttsSeq: 0,
  ttsAudioUnlocked: false,

  generateUUID() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
      const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  },

  toast(msg, type = 'info') {
    const box = document.getElementById('toastBox');
    if (!box) return;
    const t = document.createElement('div');
    t.className = 'toast' + (type === 'error' ? ' error' : '');
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(() => {
      t.style.opacity = '0';
      t.style.transition = 'opacity 0.3s ease';
      setTimeout(() => t.remove(), 300);
    }, 2800);
  },

  copyTextSafe(text, toastMsg) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(() => {
        this.toast(toastMsg, 'info');
      }).catch(() => {
        this.fallbackCopy(text, toastMsg);
      });
    } else {
      this.fallbackCopy(text, toastMsg);
    }
  },

  fallbackCopy(text, toastMsg) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      this.toast(toastMsg, 'info');
    } catch (e) {
      this.toast('Clipboard copy failed', 'error');
    }
    ta.remove();
  },

  getContinuityAiInstructions() {
    const lang = this.lang || 'en';
    return CONTINUITY_AI_INSTRUCTIONS[lang] || CONTINUITY_AI_INSTRUCTIONS.en;
  },

  copyContinuityAiInstructions() {
    this.copyTextSafe(this.getContinuityAiInstructions(), this.t('cont_copied_ai'));
  },

  copyContinuityExample() {
    this.copyTextSafe(CONTINUITY_EXAMPLE_JSON, this.t('cont_copied_ex'));
  },

  openContinuityGuideModal(tab = 'example') {
    const exPre = document.getElementById('contExamplePre');
    const aiPre = document.getElementById('contAiPre');
    if (exPre) exPre.textContent = CONTINUITY_EXAMPLE_JSON;
    if (aiPre) aiPre.textContent = this.getContinuityAiInstructions();
    this.switchContinuityGuideTab(tab);
    const modal = document.getElementById('continuityGuideModal');
    if (modal) modal.classList.add('open');
  },

  switchContinuityGuideTab(tab) {
    const isEx = (tab !== 'ai');
    document.querySelectorAll('#continuityGuideModal .st-modal-tab').forEach(b => {
      b.classList.toggle('active', b.getAttribute('data-ctab') === (isEx ? 'example' : 'ai'));
    });
    const pEx = document.getElementById('contTabPaneExample');
    const pAi = document.getElementById('contTabPaneAi');
    if (pEx) pEx.style.display = isEx ? 'block' : 'none';
    if (pAi) pAi.style.display = isEx ? 'none' : 'block';
  },

  fmtUsd(v) {
    if (v === null || v === undefined || !Number.isFinite(Number(v))) return '—';
    return '$' + Number(v).toFixed(2);
  },

  async fetchPolliBalance() {
    try {
      const res = await this.api('chatty_api.php', { action: 'polli_balance' }, 'GET');
      if (res && res.success) {
        this.lastBalanceInfo = res;
      }
      return res;
    } catch (e) {
      return { success: false, transient_error: true };
    }
  },

  analyzeCreditState(info) {
    const MIN_WARN = 3.00;
    const ab = info?.account_balance || {};
    const hasAb = !!info?.has_account_breakdown;
    const paid = hasAb && ab.paid !== null ? Number(ab.paid) : null;
    const tier = hasAb && ab.tier !== null ? Number(ab.tier) : null;
    const total = hasAb && ab.total !== null ? Number(ab.total) : null;
    const keyBal = info?.key_balance !== null && info?.key_balance !== undefined ? Number(info.key_balance) : null;
    const isCapped = !!info?.is_key_capped || (keyBal !== null && total !== null && keyBal < (total - 0.0001));

    const keyEmpty = (!info?.connected || (keyBal !== null && keyBal <= 0));
    const paidEmpty = (paid !== null && paid <= 0);
    const lowKey = !keyEmpty && (keyBal !== null && keyBal < MIN_WARN);
    const lowPaid = !paidEmpty && (paid !== null && paid < MIN_WARN);

    return { hasAb, paid, tier, total, keyBal, isCapped, keyEmpty, paidEmpty, lowKey, lowPaid };
  },

  renderCreditBar(info) {
    const bar = document.getElementById('stCreditBar');
    const txt = document.getElementById('stCreditBarText');
    if (!bar || !txt || !info || !info.success) return;

    const st = this.analyzeCreditState(info);

    if (st.keyEmpty) {
      bar.style.display = 'flex';
      bar.style.borderColor = 'var(--red)';
      bar.style.background = 'var(--red-dim)';
      txt.style.color = 'var(--red)';
      txt.textContent = '⚠️ ' + this.t('cred_bar_key_empty');
      return;
    }

    if (st.paidEmpty) {
      bar.style.display = 'flex';
      bar.style.borderColor = 'var(--amber)';
      bar.style.background = 'var(--amber-dim)';
      txt.style.color = 'var(--amber)';
      txt.textContent = '⚠️ ' + this.t('cred_bar_no_paid').replace('{tier}', this.fmtUsd(st.tier));
      return;
    }

    if (st.lowKey) {
      bar.style.display = 'flex';
      bar.style.borderColor = 'var(--amber)';
      bar.style.background = 'var(--amber-dim)';
      txt.style.color = 'var(--amber)';
      txt.textContent = '⚠️ ' + this.t('cred_bar_low_key')
        .replace('{key}', this.fmtUsd(st.keyBal))
        .replace('{paid}', st.hasAb ? this.fmtUsd(st.paid) : '—');
      return;
    }

    if (st.lowPaid) {
      bar.style.display = 'flex';
      bar.style.borderColor = 'var(--amber)';
      bar.style.background = 'var(--amber-dim)';
      txt.style.color = 'var(--amber)';
      txt.textContent = '⚠️ ' + this.t('cred_bar_low_paid')
        .replace('{paid}', this.fmtUsd(st.paid))
        .replace('{tier}', this.fmtUsd(st.tier));
      return;
    }

    if (st.hasAb) {
      bar.style.display = 'flex';
      bar.style.borderColor = 'var(--border)';
      bar.style.background = 'var(--card)';
      txt.style.color = 'var(--text-dim)';
      txt.textContent = st.isCapped
        ? '💳 ' + this.t('cred_bar_ok_capped').replace('{key}', this.fmtUsd(st.keyBal)).replace('{paid}', this.fmtUsd(st.paid)).replace('{tier}', this.fmtUsd(st.tier))
        : '💳 ' + this.t('cred_bar_ok').replace('{paid}', this.fmtUsd(st.paid)).replace('{tier}', this.fmtUsd(st.tier));
    } else if (st.keyBal !== null) {
      bar.style.display = 'flex';
      bar.style.borderColor = 'var(--border)';
      bar.style.background = 'var(--card)';
      txt.style.color = 'var(--text-dim)';
      txt.textContent = '💳 ' + this.t('cred_key_lbl') + ': ' + this.fmtUsd(st.keyBal);
    } else {
      bar.style.display = 'none';
    }
  },

  async refreshBalanceBanner() {
    const info = await this.fetchPolliBalance();
    if (info && info.success) {
      this.renderCreditBar(info);
    }
  },

  populateCreditModal(info, launchMode = false) {
    const bdEl = document.getElementById('stCredBreakdown');
    const msgEl = document.getElementById('stCredMessage');
    const reauthBtn = document.getElementById('stCredRefreshKeyBtn');
    const topupLink = document.getElementById('stCredTopupLink');
    const procBtn = document.getElementById('stCredProceedBtn');
    const procLbl = document.getElementById('stCredProceedLabel');

    const st = this.analyzeCreditState(info);
    const paidColor = st.paidEmpty ? 'var(--red)' : (st.lowPaid ? 'var(--amber)' : 'var(--green)');
    const keyColor = st.keyEmpty ? 'var(--red)' : (st.lowKey ? 'var(--amber)' : 'var(--text-bright)');
    const keyBorder = st.keyEmpty ? 'var(--red)' : (st.lowKey ? 'var(--amber)' : 'var(--border)');

    if (bdEl) {
      bdEl.innerHTML = `
        <div class="st-card" style="padding:10px;border-color:${st.paidEmpty ? 'var(--red)' : (st.lowPaid ? 'var(--amber)' : 'var(--green)')};">
          <div style="font-family:var(--mono);font-size:0.62rem;color:var(--text-dim);text-transform:uppercase;">${this.escapeHtml(this.t('cred_paid_lbl'))}</div>
          <div style="font-family:var(--mono);font-size:1rem;font-weight:700;color:${paidColor};">${this.fmtUsd(st.paid)}</div>
        </div>
        <div class="st-card" style="padding:10px;">
          <div style="font-family:var(--mono);font-size:0.62rem;color:var(--text-dim);text-transform:uppercase;">${this.escapeHtml(this.t('cred_quest_lbl'))}</div>
          <div style="font-family:var(--mono);font-size:1rem;font-weight:700;color:var(--teal);">${this.fmtUsd(st.tier)}</div>
        </div>
        <div class="st-card" style="padding:10px;border-color:${keyBorder};">
          <div style="font-family:var(--mono);font-size:0.62rem;color:var(--text-dim);text-transform:uppercase;">${this.escapeHtml(this.t('cred_key_lbl'))}</div>
          <div style="font-family:var(--mono);font-size:1rem;font-weight:700;color:${keyColor};">${this.fmtUsd(st.keyBal)}</div>
        </div>
      `;
    }

    if (msgEl) {
      if (st.keyEmpty) {
        msgEl.textContent = this.t('cred_msg_key_empty');
      } else if (st.paidEmpty) {
        msgEl.textContent = this.t('cred_msg_no_paid');
      } else if (st.lowKey) {
        msgEl.textContent = this.t('cred_msg_low_key')
          .replace(/\{key\}/g, this.fmtUsd(st.keyBal))
          .replace(/\{paid\}/g, st.hasAb ? this.fmtUsd(st.paid) : '—');
      } else if (st.lowPaid) {
        msgEl.textContent = this.t('cred_msg_low_paid').replace(/\{paid\}/g, this.fmtUsd(st.paid));
      } else {
        msgEl.textContent = this.t('cred_msg_ok');
      }
    }

    if (topupLink) {
      const keyFocus = (st.keyEmpty || st.lowKey) && !st.paidEmpty;
      topupLink.href = keyFocus ? 'https://enter.pollinations.ai/keys' : 'https://enter.pollinations.ai';
      const lblSpan = topupLink.querySelector('span');
      if (lblSpan) {
        lblSpan.textContent = keyFocus ? this.t('cred_btn_keys') : this.t('cred_btn_topup');
      }
    }

    if (reauthBtn) {
      reauthBtn.style.display = (st.keyEmpty || st.lowKey) ? 'inline-flex' : 'none';
    }
    if (procBtn) {
      procBtn.style.display = launchMode ? 'inline-flex' : 'none';
    }
    if (procLbl) {
      const anyWarn = st.keyEmpty || st.paidEmpty || st.lowKey || st.lowPaid;
      procLbl.textContent = anyWarn ? this.t('cred_btn_continue') : this.t('cred_btn_launch');
    }
  },

  async openCreditModal(launchMode = false) {
    const modal = document.getElementById('stCreditModal');
    if (!modal) return true;
    modal.dataset.launchMode = launchMode ? '1' : '0';
    const info = this.lastBalanceInfo || await this.fetchPolliBalance();
    this.populateCreditModal(info, launchMode);
    modal.classList.add('open');
  },

  async refreshCreditModal() {
    const modal = document.getElementById('stCreditModal');
    const launchMode = modal?.dataset.launchMode === '1';
    const info = await this.fetchPolliBalance();
    if (info && info.success) {
      this.renderCreditBar(info);
      this.populateCreditModal(info, launchMode);
      this.toast('Balance updated', 'info');
    } else {
      this.toast('Could not refresh balance right now', 'error');
    }
  },

  resolveCreditModal(proceed) {
    const modal = document.getElementById('stCreditModal');
    if (modal) modal.classList.remove('open');
    if (this.creditModalResolve) {
      const fn = this.creditModalResolve;
      this.creditModalResolve = null;
      fn(!!proceed);
    }
  },

  async checkCreditBeforeLaunch() {
    const info = await this.fetchPolliBalance();
    if (!info || !info.success) {
      return true; // Fail open on transient network error
    }
    this.renderCreditBar(info);

    const st = this.analyzeCreditState(info);
    const needsWarn = st.keyEmpty || st.paidEmpty || st.lowKey || st.lowPaid;
    if (!needsWarn) {
      return true;
    }

    return await new Promise((resolve) => {
      this.creditModalResolve = resolve;
      const modal = document.getElementById('stCreditModal');
      if (modal) {
        modal.dataset.launchMode = '1';
        this.populateCreditModal(info, true);
        modal.classList.add('open');
      } else {
        resolve(true);
      }
    });
  },

  closeContinuityGuideModal() {
    const modal = document.getElementById('continuityGuideModal');
    if (modal) modal.classList.remove('open');
  },

  openUpdaterModal() {
    const modal = document.getElementById('stUpdaterModal');
    if (modal) modal.classList.add('open');
    this.checkUpdates(false);
  },

  closeUpdaterModal() {
    const modal = document.getElementById('stUpdaterModal');
    if (modal) modal.classList.remove('open');
    if (this.updaterPollTimer) {
      clearInterval(this.updaterPollTimer);
      this.updaterPollTimer = null;
    }
  },

  async checkUpdates(showToast = false) {
    const noticeEl = document.getElementById('stUpdNotice');
    const hashEl = document.getElementById('stUpdLocalHash');
    const dateEl = document.getElementById('stUpdLocalDate');
    const menuBadge = document.getElementById('stMenuUpdateBadge');
    const menuDot = document.getElementById('stMenuUpdateDot');
    const clWrap = document.getElementById('stUpdChangelogWrap');
    const clList = document.getElementById('stUpdChangelogList');
    const btnApply = document.getElementById('stBtnStartUpdate');

    try {
      if (noticeEl) noticeEl.textContent = this.t('upd_checking');
      const r = await fetch('/sage_updater_api.php?action=check');
      const d = await r.json();
      if (!d.success) throw new Error(d.error || 'Check failed');

      if (hashEl) hashEl.textContent = d.local_hash || 'unknown';
      if (dateEl) {
        const sub = d.local_date || d.local_subject || '';
        dateEl.textContent = sub ? `(${sub})` : '';
      }

      if (d.is_updating) {
        if (noticeEl) noticeEl.innerHTML = `<span style="color:var(--amber);">${this.escapeHtml(this.t('upd_running'))}</span>`;
        if (btnApply) btnApply.style.display = 'none';
        this.startUpdaterPoll();
        return;
      }

      const canUpdate = (d.can_update !== false);
      if (!canUpdate) {
        if (btnApply) {
          btnApply.disabled = true;
          btnApply.style.opacity = '0.45';
          btnApply.style.cursor = 'not-allowed';
          btnApply.title = d.lock_reason || '';
        }
        if (noticeEl) {
          noticeEl.innerHTML = `<span style="color:var(--amber);font-weight:700;">${this.escapeHtml(d.lock_reason || 'Update locked')}</span>` +
            (d.has_update ? `<br><small style="color:var(--text-dim);">${this.escapeHtml(this.t('upd_available'))} ${this.escapeHtml(d.remote_hash)}</small>` : '');
        }
      } else if (btnApply) {
        btnApply.disabled = false;
        btnApply.style.opacity = '1';
        btnApply.style.cursor = 'pointer';
        btnApply.title = '';
      }

      if (d.remote_error) {
        if (menuBadge) menuBadge.style.display = 'none';
        if (menuDot) menuDot.style.display = 'none';
        if (btnApply) btnApply.style.display = 'none';
        if (clWrap) clWrap.style.display = 'none';
        if (noticeEl && canUpdate) {
          noticeEl.innerHTML = `<span style="color:var(--red);">${this.escapeHtml(d.remote_error)}</span>`;
        }
        return;
      }

      if (d.has_update) {
        if (menuBadge) menuBadge.style.display = 'inline-block';
        if (menuDot) menuDot.style.display = 'block';
        if (noticeEl && canUpdate) {
          noticeEl.innerHTML = `<span style="color:var(--green);font-weight:700;">${this.escapeHtml(this.t('upd_available'))} ${this.escapeHtml(d.remote_hash)}</span>`;
        }
        if (btnApply) btnApply.style.display = 'inline-flex';
        if (clWrap && clList) {
          if (Array.isArray(d.changelog) && d.changelog.length > 0) {
            clWrap.style.display = 'block';
            clList.innerHTML = d.changelog.map(c => `
              <div style="padding-bottom:5px;border-bottom:1px dashed var(--border);">
                <strong style="color:var(--amber);">${this.escapeHtml(c.hash)}</strong>
                <span style="color:var(--text-dim);font-size:0.62rem;">[${this.escapeHtml(c.date)}]</span>:
                <span style="color:var(--text);">${this.escapeHtml(c.message)}</span>
              </div>
            `).join('');
          } else {
            clWrap.style.display = 'none';
          }
        }
        if (showToast) this.toast(`${this.t('upd_available')} ${d.remote_hash}`, 'info');
      } else {
        if (menuBadge) menuBadge.style.display = 'none';
        if (menuDot) menuDot.style.display = 'none';
        if (noticeEl && canUpdate) {
          noticeEl.innerHTML = `<span style="color:var(--green);">${this.escapeHtml(this.t('upd_uptodate'))}</span>`;
        }
        if (btnApply) btnApply.style.display = 'none';
        if (clWrap) clWrap.style.display = 'none';
        if (showToast) this.toast(this.t('upd_uptodate'), 'info');
      }
    } catch (e) {
      if (noticeEl) noticeEl.innerHTML = `<span style="color:var(--red);">${this.escapeHtml(e.message)}</span>`;
      if (showToast) this.toast(e.message, 'error');
    }
  },

  async startUpdate() {
    if (!confirm(this.t('upd_confirm'))) return;
    const btn = document.getElementById('stBtnStartUpdate');
    if (btn) {
      btn.disabled = true;
      btn.style.opacity = '0.5';
    }
    try {
      const r = await fetch('/sage_updater_api.php?action=start_update', { method: 'POST' });
      const d = await r.json();
      if (!d.success) throw new Error(d.error || 'Failed to start update');
      this.startUpdaterPoll();
      this.toast('Update started', 'info');
    } catch (e) {
      if (btn) {
        btn.disabled = false;
        btn.style.opacity = '1';
      }
      this.toast(e.message, 'error');
    }
  },

  startUpdaterPoll() {
    const logWrap = document.getElementById('stUpdLogWrap');
    const logBox = document.getElementById('stUpdLogBox');
    const chip = document.getElementById('stUpdStatusChip');
    const btn = document.getElementById('stBtnStartUpdate');
    if (logWrap) logWrap.style.display = 'block';
    if (btn) btn.style.display = 'none';
    if (chip) {
      chip.className = 'chip running';
      chip.textContent = this.t('upd_status_running');
    }

    if (this.updaterPollTimer) clearInterval(this.updaterPollTimer);
    this.updaterPollTimer = setInterval(async () => {
      try {
        const r = await fetch('/sage_updater_api.php?action=poll_log');
        const d = await r.json();
        if (d.success) {
          if (logBox) {
            logBox.textContent = d.log || '';
            logBox.scrollTop = logBox.scrollHeight;
          }
          if (!d.is_running) {
            clearInterval(this.updaterPollTimer);
            this.updaterPollTimer = null;
            const logTxt = String(d.log || '');
            const failed = (d.status && d.status.ok === false) || logTxt.includes('[-] ABORT:');
            if (chip) {
              chip.className = failed ? 'chip failed' : 'chip done';
              chip.textContent = failed ? this.t('upd_status_failed') : this.t('upd_status_done');
            }
            this.checkUpdates(false);
            if (failed) {
              this.toast('Update aborted — check progress log', 'error');
            } else {
              setTimeout(() => {
                if (confirm(this.t('upd_done_reload'))) {
                  window.location.reload();
                }
              }, 1000);
            }
          }
        }
      } catch (e) {}
    }, 1500);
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
    if (dd) dd.classList.remove('open');
    if (btn) btn.setAttribute('aria-expanded', 'false');
  },

  t(key) {
    const dict = STUDIO_I18N[this.lang] || STUDIO_I18N.en;
    return dict[key] ?? STUDIO_I18N.en[key] ?? key;
  },

  detectInitialLanguage() {
    const valid = new Set((STUDIO_LANGUAGES || []).map(l => String(l.code).toLowerCase()));
    let saved = '';
    try { saved = (localStorage.getItem('sage_studio_lang') || '').toLowerCase(); } catch (e) {}
    if (!saved) {
      const m = document.cookie.match(/(?:^|;\s*)sage_studio_lang=([a-z]{2})/i);
      if (m) saved = m[1].toLowerCase();
    }
    if (saved && valid.has(saved)) return saved;

    const navLangs = Array.isArray(navigator.languages) && navigator.languages.length
      ? navigator.languages
      : [navigator.language || ''];
    for (const nl of navLangs) {
      const two = String(nl || '').toLowerCase().slice(0, 2);
      if (two && valid.has(two)) return two;
    }
    return valid.has(STUDIO_MAIN_LANG) ? STUDIO_MAIN_LANG : 'en';
  },

  setLanguage(code, explicit = false) {
    const valid = new Set((STUDIO_LANGUAGES || []).map(l => String(l.code).toLowerCase()));
    const next = valid.has(String(code || '').toLowerCase()) ? String(code).toLowerCase() : (STUDIO_MAIN_LANG || 'en');
    this.lang = next;
    document.documentElement.setAttribute('lang', next);
    const sel = document.getElementById('stLangSelect');
    if (sel && sel.value !== next) sel.value = next;

    if (explicit) {
      try { localStorage.setItem('sage_studio_lang', next); } catch (e) {}
      try { document.cookie = 'sage_studio_lang=' + encodeURIComponent(next) + '; path=/; max-age=31536000; SameSite=Lax'; } catch (e) {}
    }

    this.applyUiTranslations();
    const aiPre = document.getElementById('contAiPre');
    if (aiPre) aiPre.textContent = this.getContinuityAiInstructions();

    // Re-render Kickstarters while preserving any text the user already typed
    if (this.kickstarters.length > 0) {
      const snap = this.snapshotKickstarterValues();
      const prevSelId = this.selectedKs ? this.selectedKs.id : null;
      this.renderKickstarterCards(this.kickstarters, prevSelId);
      this.restoreKickstarterValues(snap, next, explicit);
    }

    // Optional defensive sync for comic_language if it wasn't intentionally overridden
    const comicLangEl = document.getElementById('ksField_comic_language');
    if (comicLangEl && comicLangEl.dataset.userEdited !== '1') {
      const hasOpt = Array.from(comicLangEl.options).some(o => o.value === next);
      if (hasOpt) comicLangEl.value = next;
    }

    if (this.lastBalanceInfo) { this.renderCreditBar(this.lastBalanceInfo); }
    if (this.activeTab === 'progress' || this.runs.length > 0) {
      this.lastRunDetailSig = '';
      this.refreshRuns();
    }
    this.populateHelperModelSelect();
    if (!this.conversation.length) {
      this.renderChatFeed();
    }
    if (explicit) {
      const langObj = (STUDIO_LANGUAGES || []).find(l => l.code === next);
      this.toast(`${this.t('toast_lang_set')} ${langObj ? langObj.name : next.toUpperCase()}`, 'info');
    }
  },

  applyUiTranslations() {
    document.querySelectorAll('[data-i18n]').forEach(el => {
      const k = el.getAttribute('data-i18n');
      if (k) el.textContent = this.t(k);
    });
    const chatTa = document.getElementById('chatInput');
    if (chatTa) chatTa.placeholder = this.t('chat_input_ph');
    const fbChat = document.getElementById('chatFallbackSelect');
    if (fbChat && fbChat.options[0]) fbChat.options[0].textContent = this.t('no_fallback');
    const fbOrd = document.getElementById('orderFallbackSelect');
    if (fbOrd && fbOrd.options[0]) fbOrd.options[0].textContent = this.t('no_fallback');
  },

  getKsText(ks, prop) {
    const ov = ks?.i18n && typeof ks.i18n === 'object' ? ks.i18n[this.lang] : null;
    if (ov && typeof ov[prop] === 'string' && ov[prop].trim() !== '') return ov[prop];
    return ks?.[prop] || '';
  },

  getKsFieldText(ks, field, prop) {
    const ov = ks?.i18n && typeof ks.i18n === 'object' ? ks.i18n[this.lang] : null;
    const fOv = ov?.fields && typeof ov.fields === 'object' ? ov.fields[field.key] : null;
    if (fOv && typeof fOv[prop] === 'string' && fOv[prop].trim() !== '') return fOv[prop];
    return field?.[prop] || '';
  },

  snapshotKickstarterValues() {
    const snap = { vals: {}, userEditedLang: false, metas: {} };
    document.querySelectorAll('#ksFormFields [data-key], #ksAdvancedFields [data-key]').forEach(el => {
      const k = el.getAttribute('data-key');
      if (!k) return;
      if (el.type === 'checkbox') snap.vals[k] = !!el.checked;
      else snap.vals[k] = el.value;
      if (el.id === 'ksField_comic_language' && el.dataset.userEdited === '1') {
        snap.userEditedLang = true;
      }
      const meta = document.getElementById(el.id + '_meta');
      if (meta && meta.style.display !== 'none') snap.metas[k] = meta.textContent;
    });
    return snap;
  },

  restoreKickstarterValues(snap, newLang, isExplicitSwitch) {
    if (!snap || !snap.vals) return;
    Object.entries(snap.vals).forEach(([k, val]) => {
      const el = document.getElementById(`ksField_${k}`);
      if (!el) return;
      if (k === 'comic_language') {
        if (snap.userEditedLang) {
          el.value = val;
          el.dataset.userEdited = '1';
        } else if (isExplicitSwitch && Array.from(el.options).some(o => o.value === newLang)) {
          el.value = newLang;
        } else {
          el.value = val;
        }
        return;
      }
      if (el.type === 'checkbox') el.checked = !!val;
      else el.value = val;
      if (el.getAttribute('data-type') === 'wtf_workflow_select') {
        this.onKsWorkflowChange(el);
      }
      if (snap.metas && snap.metas[k]) {
        const meta = document.getElementById(el.id + '_meta');
        if (meta) { meta.style.display = 'block'; meta.textContent = snap.metas[k]; }
      }
    });
  },

  assistantLangInstruction() {
    if (this.lang === 'de') {
      return 'Language instruction: Respond naturally in German (Deutsch) unless the user writes in another language.';
    }
    if (this.lang === 'pt') {
      return 'Language instruction: Respond naturally in Portuguese (Português) unless the user writes in another language.';
    }
    return '';
  },

  toggleTheme() {
    const cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', cur);
    try { localStorage.setItem('spw_theme', cur); } catch(e) {}
    const btn = document.getElementById('btnTheme');
    if (btn) btn.textContent = cur === 'light' ? '☀️' : '🌙';
  },

  switchTab(tab) {
    this.activeTab = tab;
    document.querySelectorAll('.st-tab-btn').forEach(b => {
      b.classList.toggle('active', b.getAttribute('data-tab') === tab);
    });
    document.querySelectorAll('.st-pane').forEach(p => {
      p.classList.toggle('active', p.id === `pane-${tab}`);
    });
    if (tab === 'progress') {
      this.refreshRuns();
    } else if (tab === 'chat') {
      const ta = document.getElementById('chatInput');
      if (ta) ta.focus();
      this.scrollChatBottom();
    }
  },

  async api(endpoint, payload, method = 'POST') {
    try {
      const opts = { method, headers: { 'Content-Type': 'application/json' } };
      let url = endpoint;
      if (method === 'GET') {
        url += '?' + new URLSearchParams(payload).toString();
      } else {
        opts.body = JSON.stringify(payload);
      }
      const res = await fetch(url, opts);
      const data = await res.json();
      return data;
    } catch (e) {
      return { ok: false, error: e.message };
    }
  },

  // ── Models Population ─────────────────────────────────────────────────────
  async populateModelSelects() {
    this.models = await PollinationsAPI.getModels();
    const chatSel = document.getElementById('chatModelSelect');
    const orderSel = document.getElementById('orderModelSelect');

    const renderOpts = (curVal) => {
      return this.models.map(m => {
        const sel = (m.id === curVal) ? 'selected' : '';
        const label = m.supportsTools ? `${m.id} [🔧]` : m.id;
        return `<option value="${m.id}" ${sel}>${label}</option>`;
      }).join('');
    };

    if (chatSel) {
      chatSel.innerHTML = renderOpts(this.selectedModel);
      this.ensureModelOption(chatSel, this.selectedModel);
    }
    if (orderSel) {
      orderSel.innerHTML = renderOpts(this.selectedModel);
      this.ensureModelOption(orderSel, this.selectedModel);
    }
    const chatFb = document.getElementById('chatFallbackSelect');
    const orderFb = document.getElementById('orderFallbackSelect');
    const fbOpts = `<option value="">${this.escapeHtml(this.t('no_fallback'))}</option>` + renderOpts(this.selectedFallbackModel);
    if (chatFb) { chatFb.innerHTML = fbOpts; chatFb.value = this.selectedFallbackModel || ''; }
    if (orderFb) { orderFb.innerHTML = fbOpts; orderFb.value = this.selectedFallbackModel || ''; }
    this.populateHelperModelSelect();
  },

  populateHelperModelSelect() {
    const sel = document.getElementById('helperModelSelect');
    if (!sel) return;
    const defLbl = `${this.t('helper_model_default')} (${this.selectedModel || 'openai'})`;
    const opts = [`<option value="">✨ ${this.escapeHtml(defLbl)}</option>`].concat(
      (this.models || []).map(m => {
        const label = m.supportsTools ? `${m.id} [🔧]` : m.id;
        return `<option value="${this.escapeHtml(m.id)}">${this.escapeHtml(label)}</option>`;
      })
    );
    sel.innerHTML = opts.join('');
    if (this.helperSelectedModel) {
      this.ensureModelOption(sel, this.helperSelectedModel);
      sel.value = this.helperSelectedModel;
    } else {
      sel.value = '';
    }
  },

  ensureModelOption(selEl, modelId) {
    if (!selEl || !modelId) return;
    const exists = Array.from(selEl.options).some(o => o.value === modelId);
    if (!exists) {
      const opt = document.createElement('option');
      opt.value = modelId;
      opt.textContent = modelId;
      opt.selected = true;
      selEl.appendChild(opt);
    }
    selEl.value = modelId;
  },

  async onChatModelChange() {
    const sel = document.getElementById('chatModelSelect');
    const fb = document.getElementById('chatFallbackSelect');
    if (!sel) return;
    this.selectedModel = sel.value;
    this.selectedFallbackModel = fb ? fb.value : '';
    const orderSel = document.getElementById('orderModelSelect');
    const orderFb = document.getElementById('orderFallbackSelect');
    if (orderSel) orderSel.value = this.selectedModel;
    if (orderFb) orderFb.value = this.selectedFallbackModel;
    this.populateHelperModelSelect();
    await this.persistModelChoice(this.selectedModel);
    this.toast(`Chat model set to: ${this.selectedModel}`, 'info');
  },

  async onOrderModelChange() {
    const sel = document.getElementById('orderModelSelect');
    const fb = document.getElementById('orderFallbackSelect');
    if (!sel) return;
    this.selectedModel = sel.value;
    this.selectedFallbackModel = fb ? fb.value : '';
    const chatSel = document.getElementById('chatModelSelect');
    const chatFb = document.getElementById('chatFallbackSelect');
    if (chatSel) chatSel.value = this.selectedModel;
    if (chatFb) chatFb.value = this.selectedFallbackModel;
    this.populateHelperModelSelect();
    await this.persistModelChoice(this.selectedModel);
    this.toast(`Order model set to: ${this.selectedModel}`, 'info');
  },

  async persistModelChoice(model) {
    try {
      await this.api('chatty_api.php', {
        action: 'save_settings',
        chat_session_id: this.chatSessionId,
        settings: {
          model,
          fallback_model: this.selectedFallbackModel || '',
          audience_level: this.audienceLevel,
          agent_mode: true,
          tool_profile: 'full'
        }
      });
    } catch(e) {}
  },

  // ── Kickstarters & Create Order Form ──────────────────────────────────────
  async loadKickstarters() {
    const grid = document.getElementById('ksCardsGrid');
    try {
      const [ksRes, wfRes] = await Promise.all([
        this.api('chatty_api.php', { action: 'list_kickstarters' }, 'GET'),
        this.api('wtf_api.php', { action: 'list_workflows', page: 1, limit: 100 }, 'GET')
      ]);

      this.workflows = wfRes.workflows || [];
      const list = ksRes.kickstarters || [];
      this.kickstarters = list;
      this.renderKickstarterCards(list);
    } catch (e) {
      if (grid) grid.innerHTML = `<div style="color:var(--red);font-size:0.75rem;">Failed to load templates: ${e.message}</div>`;
    }
  },

  renderKickstarterCards(list, keepSelectedId = null) {
    const grid = document.getElementById('ksCardsGrid');
    if (!grid) return;
    const targetId = keepSelectedId || (list.find(k => k.is_default) || list[0])?.id;
    grid.innerHTML = list.map(ks => `
      <div class="ks-card ${String(ks.id) === String(targetId) ? 'selected' : ''}" id="ks-card-${ks.id}" onclick="ST.selectKickstarter(${ks.id})">
        <div class="ks-card-title">
          <span>${this.escapeHtml(this.getKsText(ks, 'title'))}</span>
          ${ks.is_default ? `<span class="chip done">${this.escapeHtml(this.t('popular'))}</span>` : ''}
        </div>
        <div class="ks-card-desc">${this.escapeHtml(this.getKsText(ks, 'description'))}</div>
      </div>
    `).join('');

    const chosen = list.find(k => String(k.id) === String(targetId)) || list[0];
    if (chosen) this.selectKickstarter(chosen.id);
  },

  selectKickstarter(id) {
    document.querySelectorAll('.ks-card').forEach(c => c.classList.remove('selected'));
    const card = document.getElementById(`ks-card-${id}`);
    if (card) card.classList.add('selected');

    const ks = this.kickstarters.find(k => k.id == id);
    if (!ks) return;
    this.selectedKs = ks;

    let fields = [];
    if (Array.isArray(ks.fields)) {
      fields = ks.fields;
    } else if (typeof ks.fields_json === 'string') {
      try { fields = JSON.parse(ks.fields_json); } catch(e) {}
    }

    const regular = fields.filter(f => !f.is_advanced);
    const advanced = fields.filter(f => f.is_advanced);

    const formWrap = document.getElementById('orderFormCard');
    const fieldsWrap = document.getElementById('ksFormFields');
    const advWrap = document.getElementById('ksAdvancedWrap');
    const advFields = document.getElementById('ksAdvancedFields');
    const modelCard = document.getElementById('orderModelCard');
    const previewBox = document.getElementById('orderPreviewBox');
    const btnLaunch = document.getElementById('btnLaunchOrder');
    const ctaBar = document.getElementById('createCtaBar');

    const isContinuityKs = (ks.slug === 'continuity_json_wtf') || fields.some(f => f.key === 'payload_json');
    if (formWrap) formWrap.style.display = 'block';
    if (modelCard) modelCard.style.display = isContinuityKs ? 'none' : 'block';
    if (previewBox) previewBox.style.display = 'block';
    if (ctaBar) ctaBar.style.display = 'block';
    if (btnLaunch) btnLaunch.style.display = 'flex';

    if (fieldsWrap) {
      fieldsWrap.innerHTML = this.renderFieldsBlockHtml(regular, ks);
    }
    if (advWrap && advFields) {
      if (advanced.length) {
        advWrap.style.display = 'block';
        advFields.innerHTML = advanced.map(f => this.renderFieldHtml(f, ks)).join('');
      } else {
        advWrap.style.display = 'none';
      }
    }

    const contBox = document.getElementById('ksContinuityInfoBox');
    if (contBox) {
      const isContinuityKs = (ks.slug === 'continuity_json_wtf') || fields.some(f => f.key === 'payload_json');
      contBox.style.display = isContinuityKs ? 'flex' : 'none';
    }

    const wfSel = document.querySelector('#ksFormFields select[data-type="wtf_workflow_select"]');
    if (wfSel) this.onKsWorkflowChange(wfSel);
    else this.renderPreview(ks);
  },

  renderFieldsBlockHtml(fieldList, ks = null) {
    const inlineKeys = new Set(['comic_language', 'episodes', 'pages_per_episode']);
    const isInline = (f) => !!(f && (f.inline === true || inlineKeys.has(f.key)));
    const out = [];
    let buf = [];

    const flushBuf = () => {
      if (!buf.length) return;
      if (buf.length >= 2) {
        const hasLangFirst = buf.length === 3 && buf[0].key === 'comic_language';
        const tpl = hasLangFirst ? '1.25fr 0.85fr 0.9fr' : `repeat(${buf.length}, minmax(0, 1fr))`;
        out.push(`<div class="ks-inline-row" style="--ks-cols-tpl:${tpl};">${buf.map(f => this.renderFieldHtml(f, ks)).join('')}</div>`);
      } else {
        out.push(this.renderFieldHtml(buf[0], ks));
      }
      buf = [];
    };

    for (const f of (fieldList || [])) {
      if (isInline(f)) {
        buf.push(f);
      } else {
        flushBuf();
        out.push(this.renderFieldHtml(f, ks));
      }
    }
    flushBuf();
    return out.join('');
  },

  renderFieldHtml(f, ks = null) {
    const id = `ksField_${f.key}`;
    const req = f.required ? ' *' : '';
    const fLabel = ks ? (this.getKsFieldText(ks, f, 'label') || f.key) : (f.label || f.key);
    const fPlaceholder = ks ? this.getKsFieldText(ks, f, 'placeholder') : (f.placeholder || '');
    let inputHtml = '';
    const def = f.default !== undefined ? f.default : (f.default_value ?? '');

    if (f.type === 'wtf_workflow_select') {
      const allowedCats = Array.isArray(f.allowed_categories) ? f.allowed_categories.map(c => String(c).trim()).filter(Boolean) : [];
      const wfList = allowedCats.length > 0
        ? this.workflows.filter(w => {
            const wc = String(w.category || '').trim();
            if (wc === '') return allowedCats.includes('__uncategorized__');
            return allowedCats.includes(wc);
          })
        : this.workflows;
      const effectiveDef = (String(def) === '' && wfList.length === 1) ? String(wfList[0].id) : String(def);
      const opts = `<option value="">${this.escapeHtml(this.t('select_wf'))}</option>` +
        wfList.map(w => `<option value="${w.id}" data-title="${this.escapeHtml(w.title)}" ${effectiveDef === String(w.id) ? 'selected' : ''}>#${w.id}: ${this.escapeHtml(w.title)}</option>`).join('');
      inputHtml = `
        <select class="f-select" id="${id}" data-key="${this.escapeHtml(f.key)}" data-type="wtf_workflow_select" onchange="ST.onKsWorkflowChange(this)">${opts}</select>
        <div id="${id}_hint" style="font-family:var(--mono);font-size:0.63rem;color:var(--teal);margin-top:4px;display:none;"></div>
      `;
    } else if (f.type === 'textarea') {
      let hp = String(f.helper_preset || '').trim();
      if (!hp) {
        if (f.key === 'style_vibe' || /style|vibe/i.test(String(f.key || ''))) hp = 'style_mastermind';
        else if (f.key === 'story_idea' || /story_idea|premise|concept/i.test(String(f.key || ''))) hp = 'franchise_oracle';
      }
      let helperBtnHtml = '';
      if (hp === 'style_mastermind') {
        helperBtnHtml = `<button type="button" class="f-helper-btn style" onclick="ST.openHelperModal('style_mastermind','${id}','${this.escapeHtml(f.key)}')">🪄 <span>${this.escapeHtml(this.t('btn_style_helper'))}</span></button>`;
      } else if (hp === 'franchise_oracle') {
        helperBtnHtml = `<button type="button" class="f-helper-btn" onclick="ST.openHelperModal('franchise_oracle','${id}','${this.escapeHtml(f.key)}')">🔮 <span>${this.escapeHtml(this.t('btn_story_helper'))}</span></button>`;
      }
      inputHtml = `
        <div class="f-field-actions">
          ${helperBtnHtml}
          <button type="button" class="f-attach-btn" onclick="ST.attachFileToField('${id}')"><i class="bi bi-paperclip"></i> ${this.escapeHtml(this.t('attach_file'))}</button>
        </div>
        <textarea class="f-textarea" id="${id}" data-key="${this.escapeHtml(f.key)}" placeholder="${this.escapeHtml(fPlaceholder)}">${this.escapeHtml(def)}</textarea>
        <div id="${id}_meta" style="display:none;font-family:var(--mono);font-size:0.64rem;color:var(--green);margin-top:4px;"></div>
      `;
    } else if (f.type === 'select') {
      const rawOpts = Array.isArray(f.options) ? f.options : String(f.options || '').split(',').map(s => s.trim()).filter(Boolean);
      const isComicLang = (f.key === 'comic_language');
      const effectiveDef = isComicLang && rawOpts.some(o => String(typeof o === 'object' ? o.value : o) === this.lang)
        ? this.lang
        : def;
      const langMap = (STUDIO_I18N[this.lang]?.lang_names) || STUDIO_I18N.en.lang_names || {};
      const opts = rawOpts.map(opt => {
        const val = typeof opt === 'object' ? opt.value : opt;
        let lab = typeof opt === 'object' ? opt.label : opt;
        if (isComicLang && typeof opt !== 'object' && langMap[String(val).toLowerCase()]) {
          lab = langMap[String(val).toLowerCase()];
        }
        const sel = String(val) === String(effectiveDef) ? 'selected' : '';
        return `<option value="${this.escapeHtml(val)}" ${sel}>${this.escapeHtml(lab)}</option>`;
      }).join('');
      const onChg = isComicLang ? ` onchange="this.dataset.userEdited='1'"` : '';
      inputHtml = `<select class="f-select" id="${id}" data-key="${this.escapeHtml(f.key)}"${onChg}>${opts}</select>`;
    } else if (f.type === 'checkbox') {
      const chk = (def === '1' || def === true || def === 'true') ? 'checked' : '';
      return `
        <div class="f-group">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-family:var(--mono);font-size:0.75rem;">
            <input type="checkbox" id="${id}" data-key="${this.escapeHtml(f.key)}" ${chk} style="accent-color:var(--teal);width:16px;height:16px;">
            ${this.escapeHtml(fLabel)}
          </label>
        </div>
      `;
    } else {
      inputHtml = `<input type="${f.type || 'text'}" class="f-input" id="${id}" data-key="${this.escapeHtml(f.key)}" value="${this.escapeHtml(def)}" placeholder="${this.escapeHtml(fPlaceholder)}" />`;
    }

    return `
      <div class="f-group">
        <div class="f-label-row">
          <label class="f-label" for="${id}">${this.escapeHtml(fLabel)}${req}</label>
        </div>
        ${inputHtml}
      </div>
    `;
  },

  onKsWorkflowChange(selEl) {
    if (!selEl) return;
    const wfId = parseInt(selEl.value, 10) || 0;
    const hintEl = document.getElementById(selEl.id + '_hint');
    const wf = this.workflows.find(w => parseInt(w.id, 10) === wfId);
    let rawSteps = [];
    if (wf) {
      rawSteps = Array.isArray(wf.steps) ? wf.steps : (typeof wf.steps_json === 'string' ? (JSON.parse(wf.steps_json || '[]') || []) : []);
    }
    const step0 = rawSteps[0] || null;
    const sKey = step0?.config?.source_text_context_key ? String(step0.config.source_text_context_key).trim() : '';

    if (hintEl) {
      hintEl.style.display = 'none';
      hintEl.textContent = '';
    }

    const firstKey = sKey.split(',')[0].trim();
    const ctxInp = document.getElementById('ksField_context_key');
    if (ctxInp && (!ctxInp.value.trim() || ctxInp.dataset.autoFilled === '1')) {
      ctxInp.value = firstKey;
      ctxInp.dataset.autoFilled = '1';
      ctxInp.oninput = () => { ctxInp.dataset.autoFilled = '0'; };
    }

    if (this.selectedKs) {
      this.renderPreview(this.selectedKs, wfId);
    }
  },

  attachFileToField(fieldId) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = '.txt,.json,.md,.sql,.csv,.log,text/*';
    inp.onchange = () => {
      const file = inp.files[0];
      if (!file) return;
      if (file.size > 5 * 1024 * 1024) {
        this.toast('File exceeds 5MB limit', 'error');
        return;
      }
      const reader = new FileReader();
      reader.onload = (e) => {
        const ta = document.getElementById(fieldId);
        if (ta) {
          ta.value = String(e.target.result || '');
          ta.dataset.fileExt = (file.name.split('.').pop() || '').toLowerCase();
          const meta = document.getElementById(fieldId + '_meta');
          if (meta) {
            meta.style.display = 'block';
            meta.textContent = `✓ Loaded ${file.name} (${this.formatBytes(file.size)})`;
          }
          this.toast(`Loaded file: ${file.name}`, 'info');
        }
      };
      reader.readAsText(file);
    };
    inp.click();
  },

  formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(1) + ' MB';
  },

  renderPreview(ks, overrideWorkflowId = null) {
    const desc = document.getElementById('orderPreviewDesc');
    const stepsList = document.getElementById('orderPreviewSteps');
    if (!stepsList) return;
    if (desc) desc.textContent = this.getKsText(ks, 'description') || this.t('preview_default_desc');

    const handlerDict = {
      'wrish_run': { title: this.t('h_wrish_title'), desc: this.t('h_wrish_desc') },
      'splash_run': { title: this.t('h_splash_title'), desc: this.t('h_splash_desc') },
      'continuity_ingest': { title: this.t('h_cont_title'), desc: this.t('h_cont_desc') },
      'frame_batch': { title: this.t('h_fb_title'), desc: this.t('h_fb_desc') },
      'comic_publish': { title: this.t('h_cp_title'), desc: this.t('h_cp_desc') },
      'narseq_pdf': { title: this.t('h_cp_title'), desc: this.t('h_cp_desc') },
      'swarmish_run': { title: this.t('h_sw_title'), desc: this.t('h_sw_desc') },
      'agentish_run': { title: this.t('h_ag_title'), desc: this.t('h_ag_desc') },
      'manual': { title: this.t('h_man_title'), desc: this.t('h_man_desc') }
    };

    let wfId = overrideWorkflowId;
    if (!wfId) {
      const wfField = document.querySelector('#ksFormFields select[data-type="wtf_workflow_select"]');
      if (wfField && wfField.value) wfId = wfField.value;
    }
    if (!wfId && ks.fields) {
      const defWf = ks.fields.find(f => f.type === 'wtf_workflow_select');
      if (defWf && defWf.default) wfId = defWf.default;
    }

    let stages = [];
    if (wfId && this.workflows.length) {
      const wf = this.workflows.find(w => String(w.id) === String(wfId));
      if (wf) {
        let rawSteps = [];
        if (Array.isArray(wf.steps)) rawSteps = wf.steps;
        else if (typeof wf.steps_json === 'string') {
          try { rawSteps = JSON.parse(wf.steps_json); } catch(e) {}
        }
        if (rawSteps.length > 0) {
          stages = rawSteps.map((s, idx) => {
            const h = handlerDict[s.handler_key] || {};
            return {
              num: idx + 1,
              title: (s.label ? String(s.label).replace(/\s*\(\d{2}:\d{2}:\d{2}\)$/, '') : '') || h.title || s.handler_key,
              desc: h.desc || (s.handler_key ? `Handler: ${s.handler_key}` : 'Pipeline stage execution.')
            };
          });
        }
      }
    }

    if (!stages.length) {
      const sig = ((ks.slug || '') + ' ' + (ks.title || '')).toLowerCase();
      if (sig.includes('json') || sig.includes('pdf') || sig.includes('ingest') || sig.includes('continuity')) {
        stages = [
          { num: 1, title: handlerDict['continuity_ingest'].title, desc: handlerDict['continuity_ingest'].desc },
          { num: 2, title: handlerDict['frame_batch'].title, desc: handlerDict['frame_batch'].desc },
          { num: 3, title: handlerDict['comic_publish'].title, desc: handlerDict['comic_publish'].desc }
        ];
      } else {
        stages = [
          { num: 1, title: handlerDict['wrish_run'].title, desc: handlerDict['wrish_run'].desc },
          { num: 2, title: handlerDict['splash_run'].title, desc: handlerDict['splash_run'].desc },
          { num: 3, title: handlerDict['continuity_ingest'].title, desc: handlerDict['continuity_ingest'].desc },
          { num: 4, title: handlerDict['frame_batch'].title, desc: handlerDict['frame_batch'].desc },
          { num: 5, title: handlerDict['comic_publish'].title, desc: handlerDict['comic_publish'].desc }
        ];
      }
    }

    stepsList.innerHTML = stages.map(s => `
      <div class="order-step-row">
        <div class="order-step-num">${s.num}</div>
        <div>
          <strong style="color:var(--text-bright);">${s.title}:</strong>
          <span style="color:var(--text-dim);font-size:0.75rem;"> ${s.desc}</span>
        </div>
      </div>
    `).join('');
  },

  async submitOrder() {
    if (!this.selectedKs) return;
    const ks = this.selectedKs;
    let fields = Array.isArray(ks.fields) ? ks.fields : [];
    if (!fields.length && typeof ks.fields_json === 'string') {
      try { fields = JSON.parse(ks.fields_json); } catch(e) {}
    }

    const values = {};
    const stageCandidates = [];

    for (const f of fields) {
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
        this.toast(`Please fill in "${f.label || f.key}"`, 'error');
        el.focus();
        return;
      }
      values[f.key] = val;

      const tplHasFileVar = String(ks.prompt_template || '').includes(`{{${f.key}_file}}`);
      if (f.type === 'textarea' && val !== '' && (tplHasFileVar || val.length > 6000)) {
        stageCandidates.push({ key: f.key, content: val, ext: el.dataset.fileExt || '' });
      }
    }

    
    const proceedWithCredits = await this.checkCreditBeforeLaunch();
    if (!proceedWithCredits) return;

    // Direct launch: when a WTF workflow is selected, start the run ourselves
    // (same path as wtf.php). No LLM, no staged-file placeholder.
    if (values.workflow_id) {
      const launched = await this.directLaunchWorkflow(ks, values);
      if (launched) return;
    }

    const btn = document.getElementById('btnLaunchOrder');
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = `<i class="bi bi-hourglass-split"></i> Launching...`;
    }

    try {
      const rawTpl = String(ks.prompt_template || '');
      const extraStagedNotes = [];
      if (stageCandidates.length > 0) {
        if (btn) btn.innerHTML = `<i class="bi bi-hourglass-split"></i> Staging Payload...`;
        for (const sc of stageCandidates) {
          const stRes = await this.api('chatty_api.php', {
            action: 'stage_kickstart_payload',
            content: sc.content,
            ext: sc.ext
          });
          if (stRes.error) throw new Error(stRes.error);
          values[sc.key + '_file'] = stRes.rel_path;
          if (rawTpl.includes(`{{${sc.key}_file}}`)) {
            values[sc.key] = '';
          } else {
            values[sc.key] = `[Staged payload file: ${stRes.rel_path}]`;
            let targetKey = (values.context_key || '').trim();
            if (!targetKey && values.workflow_id) {
              const wfObj = this.workflows.find(w => String(w.id) === String(values.workflow_id));
              const s0 = (Array.isArray(wfObj?.steps) ? wfObj.steps : [])[0];
              const s0Key = s0?.config?.source_text_context_key ? String(s0.config.source_text_context_key).split(',')[0].trim() : '';
              if (s0Key) targetKey = s0Key;
            }
            if (!targetKey) targetKey = sc.key || 'source_text';
            extraStagedNotes.push({ key: targetKey, path: stRes.rel_path });
          }
        }
      }

      let compiled = rawTpl;
      compiled = compiled.replace(/\{\{#if\s+([a-zA-Z0-9_]+)\}\}([\s\S]*?)\{\{\/if\}\}/g, (_, k, inner) => {
        return (values[k] && String(values[k]).trim() !== '') ? inner : '';
      });
      compiled = compiled.replace(/\{\{([a-zA-Z0-9_]+)\}\}/g, (_, k) => {
        return values[k] !== undefined ? String(values[k]) : '';
      }).trim();

      if (!compiled) {
        compiled = `Kickstarter Order: ${ks.title}\n\n`;
        for (const [k, v] of Object.entries(values)) {
          if (v && typeof v === 'string') compiled += `• ${k}: ${v}\n`;
        }
      }

      if (extraStagedNotes.length > 0) {
        const ctxMap = {};
        extraStagedNotes.forEach(item => { ctxMap[item.key] = item.path; });
        compiled += `\n\n[STAGED PAYLOAD FILES — pass via context_files_json to WtfAgentService::startRun: ${JSON.stringify(ctxMap)}]`;
      }

      const mMeta = this.models.find(m => m.id === this.selectedModel);
      if (mMeta && !mMeta.supportsTools) {
        this.toast(`Note: '${this.selectedModel}' uses Prompt Tools fallback; [🔧] models are recommended for dispatching.`, 'info');
      }

      const sessId = this.generateUUID();

      const sendRes = await this.api('chatty_api.php', {
        action: 'send_message',
        chat_session_id: sessId,
        message: compiled,
        settings: {
          model: this.helperSelectedModel || this.selectedModel,
          fallback_model: this.selectedFallbackModel || (this.helperSelectedModel && this.helperSelectedModel !== this.selectedModel ? this.selectedModel : ''),
          agent_mode: true,
          tool_protocol: 'auto',
          tool_profile: 'full',
          audience_level: this.audienceLevel,
          max_steps: 30,
          max_seconds: 600
        }
      });

      if (!sendRes || sendRes.error || sendRes.ok === false) {
        throw new Error(sendRes?.error || 'Failed to send order to assistant');
      }

      this.chatSessionId = sessId;
      const cPicker = document.getElementById('chatSessPicker');
      if (cPicker) {
        const opt = document.createElement('option');
        opt.value = sessId;
        opt.textContent = ks.title || 'New Order';
        opt.selected = true;
        cPicker.prepend(opt);
      }
      this.isGenerating = true;
      this.updateSendButton();
      this.prevMaxRunId = this.runs.length > 0 ? Math.max(...this.runs.map(r => parseInt(r.id, 10) || 0)) : 0;
      this.pendingNewRun = true;
      this.activeRunId = null;

      this.switchTab('progress');
      const box = document.getElementById('runDetailBox');
      if (box) {
        box.innerHTML = `
          <div style="text-align:center;padding:34px 16px;">
            <div style="font-size:32px;margin-bottom:10px;">⏳</div>
            <div style="font-weight:700;font-size:1rem;color:var(--text-bright);">Initializing New Project...</div>
            <div style="font-size:0.78rem;color:var(--text-dim);margin-top:6px;max-width:440px;margin-left:auto;margin-right:auto;">
              Assistant has received your order and is dispatching the workflow. Tracking will lock onto your new run automatically in a moment...
            </div>
          </div>
        `;
      }

      this.toast('Order launched! Waiting for workflow run...', 'info');

      if (this.newRunPollTimer) clearInterval(this.newRunPollTimer);
      let attempts = 0;
      this.newRunPollTimer = setInterval(async () => {
        attempts++;
        await this.refreshRuns();
        if (!this.pendingNewRun) {
          clearInterval(this.newRunPollTimer);
          this.newRunPollTimer = null;
          return;
        }
        if ((!this.isGenerating && attempts >= 3) || attempts > 45) {
          clearInterval(this.newRunPollTimer);
          this.newRunPollTimer = null;
          if (this.pendingNewRun) {
            this.pendingNewRun = false;
            const b = document.getElementById('runDetailBox');
            if (b) {
              b.innerHTML = `
                <div style="text-align:center;padding:28px 16px;">
                  <div style="font-size:28px;margin-bottom:8px;">💬</div>
                  <div style="font-weight:700;color:var(--text-bright);">Waiting for Assistant Response</div>
                  <div style="font-size:0.78rem;color:var(--text-dim);margin-top:6px;">No new workflow run appeared yet. Check the Assistant tab to view the reply or any question.</div>
                  <button class="btn-sec" style="margin-top:12px;" onclick="ST.switchTab('chat')">Open Assistant</button>
                </div>`;
            }
          }
        }
      }, 1500);

      this.startChatPoll();
    } catch (e) {
      this.toast('Launch failed: ' + e.message, 'error');
    } finally {
      if (btn) {
        btn.disabled = false;
        btn.innerHTML = `<i class="bi bi-rocket-takeoff-fill"></i> <span>Start Creation</span>`;
      }
    }
  },
  
  
  
  
  
 
  async directLaunchWorkflow(ks, values) {
    const btn = document.getElementById('btnLaunchOrder');
    const setBtn = (html, dis) => { if (btn) { btn.disabled = dis; btn.innerHTML = html; } };
    const wfId = parseInt(values.workflow_id, 10) || 0;
    if (!wfId) return false;

    try {
      setBtn('<i class="bi bi-hourglass-split"></i> Starting workflow...', true);

      const wf = this.workflows.find(w => parseInt(w.id, 10) === wfId);
      let steps = [];
      if (wf) {
        if (Array.isArray(wf.steps)) steps = wf.steps;
        else { try { steps = JSON.parse(wf.steps_json || '[]') || []; } catch (e) {} }
      }
      const step0Key = String(steps[0]?.config?.source_text_context_key || '').split(',')[0].trim();

      let fields = Array.isArray(ks.fields) ? ks.fields : [];
      if (!fields.length && typeof ks.fields_json === 'string') {
        try { fields = JSON.parse(ks.fields_json); } catch (e) {}
      }
      const tpl = String(ks.prompt_template || '');

      const ctx = {};
      const v = Object.assign({}, values);
      let payloadMode = false;
      let firstPayload = null;

      // Payload fields (template uses {{key_file}}) go through Stage 1 deterministic + Stage 2 async PyAPI validation/repair
      for (const f of fields) {
        if (f.type === 'textarea' && tpl.includes(`{{${f.key}_file}}`) && String(v[f.key] || '').trim() !== '') {
          const raw = String(v[f.key]);
          const key = String(values.context_key || '').trim() || step0Key || f.key;

          setBtn(`<i class="bi bi-hourglass-split"></i> ${this.escapeHtml(this.t('btn_validating'))}`, true);
          let valRes = await this.api('wtf_api.php', {
            action: 'validate_repair_continuity_json',
            raw_payload: raw,
            model: this.selectedModel,
            fallback_model: this.selectedFallbackModel || ''
          });

          if (valRes && valRes.status === 'processing' && valRes.job_id) {
            const jobId = valRes.job_id;
            setBtn(`<i class="bi bi-hourglass-split"></i> ${this.escapeHtml(this.t('btn_ai_repairing'))}`, true);
            const deadline = Date.now() + 15 * 60 * 1000;
            while (Date.now() < deadline) {
              await new Promise(r => setTimeout(r, 1500));
              const pollRes = await this.api('wtf_api.php', { action: 'poll_async_ai_job', job_id: jobId }, 'GET');
              if (!pollRes || pollRes.ok === false) {
                throw new Error(pollRes?.error || 'Polling async AI repair failed.');
              }
              if (pollRes.progress_msg) {
                setBtn(`<i class="bi bi-hourglass-split"></i> ${this.escapeHtml(pollRes.progress_msg)}`, true);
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
            this.toast(`✓ ${this.t('json_repaired_msg')}${cnt ? ` (${cnt} ${this.t('sketches_label')})` : ''}`, 'info');
          }

          const val = valRes.data;
          ctx[key] = val;
          if (firstPayload === null) firstPayload = val;
          v[f.key] = '';
          v[f.key + '_file'] = '';
          payloadMode = true;
        }
      }

      let promptText = '';
      if (payloadMode) {
        promptText = String(v.extra_notes || '').trim();
      } else {
        let compiled = tpl.replace(/\{\{#if\s+([a-zA-Z0-9_]+)\}\}([\s\S]*?)\{\{\/if\}\}/g, (_, k, inner) => {
          return (v[k] && String(v[k]).trim() !== '') ? inner : '';
        });
        compiled = compiled.replace(/\{\{([a-zA-Z0-9_]+)\}\}/g, (_, k) => {
          return v[k] !== undefined ? String(v[k]) : '';
        }).trim();
        // drop the assistant instruction line, keep the real prompt + FULL story
        compiled = compiled.replace(/^Please start[\s\S]{0,300}?with this prompt:\s*/i, '').trim();
        promptText = compiled;
      }

      if (payloadMode) {
        if (promptText) ctx.extra_notes = promptText;
      } else if (promptText) {
        if (step0Key && step0Key !== 'prompt' && step0Key !== 'source_text') {
          ctx[step0Key] = promptText;
        } else if (step0Key === 'source_text') {
          ctx.source_text = promptText;
        } else {
          ctx.prompt = promptText;
        }
      }

      if (!Object.keys(ctx).length) throw new Error('Nothing to send: story/payload is empty.');

      const res = await this.api('wtf_api.php', {
        action: 'start_run',
        workflow_id: wfId,
        title: String(values.run_title || '').trim() || null,
        context: ctx,
        auto_advance: true
      });
      if (!res || res.error || !res.run) throw new Error(res?.error || 'Workflow start failed');

      this.pendingNewRun = false;
      this.activeRunId = parseInt(res.run.id, 10);
      this.toast(`Project #${res.run.id} started`, 'info');
      this.switchTab('progress');
      await this.refreshRuns();

      const wfTitle = String(values.workflow_title || wf?.title || `Workflow #${wfId}`).trim();
      await this.seedLaunchChat(ks, wfId, wfTitle, res.run);
    } catch (e) {
      this.toast('Launch failed: ' + e.message, 'error');
    } finally {
      setBtn('<i class="bi bi-rocket-takeoff-fill"></i> <span>Start Creation</span>', false);
    }
    return true;
  },

  async seedLaunchChat(ks, wfId, wfTitle, run) {
    try {
      const sessId = this.generateUUID();
      const runId = parseInt(run.id, 10);
      const runTitle = String(run.title || `${wfTitle} (#${runId})`).trim();
      const sessTitle = `Run #${runId}: ${wfTitle}`.slice(0, 80);

      const ksDispTitle = ks ? this.getKsText(ks, 'title') : 'Studio Order';
      let seedPrompt =
        `Production started in SAGE Studio:\n` +
        `• Kickstarter: ${ksDispTitle}\n` +
        `• Workflow: #${wfId} — "${wfTitle}"\n` +
        `• Project Run: #${runId} — "${runTitle}"\n\n` +
        `Please write a short, friendly "Production Started" note confirming that workflow #${wfId} ("${wfTitle}") is now running as Project #${runId}, and remind the user they can watch live stages in the Progress tab or ask you questions here anytime. (This run has already been started directly — do not start another run.)`;
      if (this.lang === 'de') {
        seedPrompt =
          `Produktion in SAGE Studio gestartet:\n` +
          `• Vorlage: ${ksDispTitle}\n` +
          `• Workflow: #${wfId} — "${wfTitle}"\n` +
          `• Projekt-Lauf: #${runId} — "${runTitle}"\n\n` +
          `Bitte schreibe auf Deutsch eine kurze, freundliche Bestätigung („Produktion gestartet“), dass Workflow #${wfId} („${wfTitle}“) jetzt als Projekt #${runId} läuft, und erinnere daran, dass der Live-Fortschritt im Tab „Fortschritt“ verfolgt werden kann. (Dieser Lauf wurde bereits direkt gestartet — starte keinen weiteren Lauf.)`;
      } else if (this.lang === 'pt') {
        seedPrompt =
          `Produção iniciada no SAGE Studio:\n` +
          `• Modelo: ${ksDispTitle}\n` +
          `• Fluxo: #${wfId} — "${wfTitle}"\n` +
          `• Projeto: #${runId} — "${runTitle}"\n\n` +
          `Por favor, escreva em português uma nota curta e amigável confirmando que o fluxo #${wfId} ("${wfTitle}") já está em execução como Projeto #${runId}, e lembre que o progresso ao vivo pode ser acompanhado na aba Progresso. (Esta execução já foi iniciada diretamente — não inicie outra.)`;
      }

      this.chatSessionId = sessId;
      this.chatSessions.unshift({ id: sessId, title: sessTitle });
      this.conversation = [{ role: 'user', content: seedPrompt, id: 'temp_' + Date.now() }];
      this.isGenerating = true;
      this.updateSendButton();
      this.renderChatFeed();

      const cPicker = document.getElementById('chatSessPicker');
      if (cPicker) {
        const opt = document.createElement('option');
        opt.value = sessId;
        opt.textContent = sessTitle;
        opt.selected = true;
        cPicker.prepend(opt);
      }

      const sendRes = await this.api('chatty_api.php', {
        action: 'send_message',
        chat_session_id: sessId,
        message: seedPrompt,
        settings: {
          model: this.helperSelectedModel || this.selectedModel,
          fallback_model: this.selectedFallbackModel || (this.helperSelectedModel && this.helperSelectedModel !== this.selectedModel ? this.selectedModel : ''),
          system_prompt: this.assistantLangInstruction(),
          agent_mode: false,
          tool_protocol: 'auto',
          tool_profile: 'full',
          audience_level: this.audienceLevel
        }
      });

      if (!sendRes || sendRes.error || sendRes.ok === false) {
        throw new Error(sendRes?.error || 'Failed to seed chat session');
      }

      await this.api('chatty_api.php', {
        action: 'rename_chat',
        session_id: sessId,
        title: sessTitle
      });

      this.startChatPoll();
    } catch (e) {
      this.isGenerating = false;
      this.updateSendButton();
      console.warn('Studio chat seed warning:', e);
    }
  },


  
  

  // ── 2. Progress Tracker (Live WTF Monitor) ────────────────────────────────
  async refreshRuns(showToast = false) {
    const picker = document.getElementById('runPicker');
    const badge = document.getElementById('activeRunsBadge');
    try {
      const summaryRes = await fetch('/wtf_api.php?action=monitor_runs&summary_only=1');
      const sData = await summaryRes.json();
      const activeCount = parseInt(sData.active_count || 0, 10);
      if (badge) {
        badge.textContent = activeCount;
        badge.classList.toggle('show', activeCount > 0);
      }

      // If waiting for a new project to appear, query monitor_runs without sticky run_id
      const queryRunId = this.pendingNewRun ? '' : (this.activeRunId ? `&run_id=${this.activeRunId}` : '');
      const dRes = await fetch('/wtf_api.php?action=monitor_runs' + queryRunId);
      const d = await dRes.json();
      const runs = d.runs || [];
      this.runs = runs;

      // Check if newly created run has registered (runs are sorted active-first, so inspect max ID)
      if (this.pendingNewRun && runs.length > 0) {
        const maxId = Math.max(...runs.map(r => parseInt(r.id, 10) || 0));
        if (maxId > this.prevMaxRunId) {
          this.activeRunId = maxId;
          this.pendingNewRun = false;
          if (this.newRunPollTimer) {
            clearInterval(this.newRunPollTimer);
            this.newRunPollTimer = null;
          }
          this.toast(`Now tracking Project #${maxId}`, 'success');
          if (!d.selected_run || parseInt(d.selected_run.id, 10) !== maxId) {
            return await this.refreshRuns(showToast);
          }
        }
      }

      if (picker) {
        if (!runs.length) {
          picker.innerHTML = `<option value="">${this.escapeHtml(this.t('no_projects_opt'))}</option>`;
          document.getElementById('runDetailBox').innerHTML = `
            <div style="text-align:center;padding:24px 0;color:var(--text-dim);">
              ${this.escapeHtml(this.t('no_projects_html'))}
              <div style="margin-top:8px;"><a href="#" onclick="ST.switchTab('create');return false;" style="color:var(--teal);">${this.escapeHtml(this.t('tab_create'))} →</a></div>
            </div>`;
          return;
        }

        if (!this.activeRunId && !this.pendingNewRun) {
          this.activeRunId = parseInt(runs[0].id, 10);
        }

        picker.innerHTML = runs.map(r => {
          const isRun = (r.status === 'running');
          const sel = (this.activeRunId == r.id) ? 'selected' : '';
          return `<option value="${r.id}" ${sel}>${isRun ? '▶ ' : ''}#${r.id}: ${this.escapeHtml(r.title)} [${r.status}]</option>`;
        }).join('');
      }

      // Render full run detail from d.selected_run + step events
      if (!this.pendingNewRun) {
        const cur = d.selected_run;
        if (cur) {
          this.activeRunId = parseInt(cur.id, 10);
          let events = [];
          try {
            const evRes = await fetch('/wtf_api.php?action=get_run_events&id=' + this.activeRunId);
            const evData = await evRes.json();
            if (evData && Array.isArray(evData.events)) events = evData.events;
          } catch (e) {}
          this.renderRunDetail(cur, events);
        }
      }

      if (showToast) this.toast('Projects refreshed', 'info');
    } catch(e) {}
  },

  onPickRun() {
    const val = document.getElementById('runPicker')?.value;
    if (val) {
      this.pendingNewRun = false;
      this.lastRunDetailSig = '';
      if (this.newRunPollTimer) {
        clearInterval(this.newRunPollTimer);
        this.newRunPollTimer = null;
      }
      this.activeRunId = parseInt(val, 10);
      this.refreshRuns();
    }
  },

  isSubOpen(subKey, autoOpenOnce = false) {
    if (this.openSubKeys.has(subKey)) return true;
    if (autoOpenOnce && !this.autoOpenedKeys.has(subKey)) {
      this.autoOpenedKeys.add(subKey);
      this.openSubKeys.add(subKey);
      return true;
    }
    return false;
  },

  formatEvTime(ts) {
    if (!ts) return '';
    return new Date(ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  },

  fmtPollen(v) {
    const n = Number(v);
    if (!Number.isFinite(n) || n === 0) return '0.0000';
    if (n > 0 && n < 0.000001) return n.toFixed(8);
    if (n > 0 && n < 0.0001) return n.toFixed(6);
    return n.toFixed(4);
  },

  fmtTk(n) {
    n = Number(n) || 0;
    if (n >= 1000000) return (n / 1000000).toFixed(2) + 'M';
    if (n >= 1000) return (n / 1000).toFixed(1) + 'k';
    return String(n);
  },

  polliSubBadge(p) {
    if (!p || !p.calls) return '';
    const costPart = p.has_cost ? `${this.fmtPollen(p.cost_pollen)} P` : `${p.calls}c`;
    return `<span class="st-polli-chip ${p.has_cost ? 'paid' : ''}" title="${p.calls} call(s)">🌸 ${costPart}</span>`;
  },

  async syncPolliBilling(runId, btnEl) {
    if (btnEl) { btnEl.disabled = true; btnEl.textContent = 'Syncing...'; }
    try {
      const res = await this.api('wtf_api.php', { action: 'sync_polli_usage', force: true, run_id: runId });
      const sync = res.sync || {};
      this.toast(sync.ok ? `Billing synced (${sync.matched_new || 0} matched)` : (sync.error || 'Sync finished'), sync.error ? 'error' : 'info');
      this.lastRunDetailSig = '';
      await this.refreshRuns();
    } catch (e) {
      this.toast('Sync failed: ' + e.message, 'error');
    } finally {
      if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Sync Billing'; }
    }
  },

  renderRunDetail(run, events = []) {
    const box = document.getElementById('runDetailBox');
    if (!box || !run) return;

    box.querySelectorAll('details[data-sub-key]').forEach(d => {
      if (d.open) this.openSubKeys.add(d.dataset.subKey);
      else this.openSubKeys.delete(d.dataset.subKey);
    });

    const steps = run.steps || [];
    const nextSig = [
      run.id,
      run.status,
      run.current_step_id || '',
      events.length,
      run.polli_summary ? JSON.stringify(run.polli_summary) : '',
      steps.map(s => [
        s.id,
        s.status,
        s.result_summary || '',
        s.error_text || '',
        s.polli ? JSON.stringify(s.polli) : '',
        s.superfish ? JSON.stringify(s.superfish) : '',
        s.sub_tree ? JSON.stringify(s.sub_tree) : ''
      ].join(':')).join('|')
    ].join('#');

    if (nextSig === this.lastRunDetailSig) {
      return;
    }
    this.lastRunDetailSig = nextSig;

    const pane = document.getElementById('pane-progress');
    const prevScrollTop = pane ? pane.scrollTop : 0;

    const total = steps.length || 1;
    const completed = steps.filter(s => s.status === 'done').length;
    const pct = Math.round((completed / total) * 100);

    let pdfUrls = [];
    steps.forEach(s => {
      if (s.sub_tree && (s.sub_tree.type === 'comic_publish' || s.sub_tree.type === 'narseq_pdf') && Array.isArray(s.sub_tree.pdf_urls)) {
        pdfUrls.push(...s.sub_tree.pdf_urls);
      }
    });

    let pdfHtml = '';
    if (pdfUrls.length > 0 || run.status === 'done') {
      const dlBtn = pdfUrls.length > 0
        ? pdfUrls.map(u => `<a href="${this.escapeHtml(u)}" target="_blank" download class="btn-pdf"><i class="bi bi-file-earmark-pdf-fill"></i> ${this.escapeHtml(this.t('dl_pdf'))}</a>`).join(' ')
        : `<a href="/download_pdf.php?run_id=${run.id}" target="_blank" class="btn-pdf"><i class="bi bi-file-earmark-pdf-fill"></i> ${this.escapeHtml(this.t('dl_pdf'))}</a>`;

      pdfHtml = `
        <div class="pdf-hero" style="margin-bottom:14px;">
          <div>
            <div style="font-weight:700;color:var(--text-bright);font-size:0.95rem;">${this.escapeHtml(this.t('pub_complete'))}</div>
            <div style="font-size:0.75rem;color:var(--text-dim);margin-top:2px;">${this.escapeHtml(this.t('pub_desc'))}</div>
          </div>
          <div>${dlBtn}</div>
        </div>
      `;
    }

    const stepsHtml = steps.map((s, idx) => {
      const st = s.status || 'pending';
      const isActive = (st === 'active');
      const label = (s.label ? String(s.label).replace(/\s*\(\d{2}:\d{2}:\d{2}\)$/, '') : '') || s.handler_key || `Step ${idx + 1}`;
      const stepEvents = events.filter(ev => Number(ev.step_id) === Number(s.id));

      let subTreeHtml = '';
      if (s.sub_tree) {
        const sub = s.sub_tree;
        const subKey = `sub_${run.id}_${sub.type}_${s.id}`;
        const isOpen = this.isSubOpen(subKey, isActive);

        if (sub.type === 'wrish') {
          const wDone = (sub.steps || []).filter(x => x.status === 'done').length;
          subTreeHtml += `
            <details class="st-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
              <summary>✦ Story Plan (${wDone}/${(sub.steps || []).length} steps done)</summary>
              <div style="margin-top:6px;">
                ${(sub.steps || []).map(ws => `
                  <div class="st-subitem">
                    <span>${ws.step_order}. ${this.escapeHtml(ws.title)}</span>
                    <span style="display:inline-flex;align-items:center;gap:5px;">
                      ${this.polliSubBadge(ws.polli)}
                      <span class="chip ${ws.status}">${this.escapeHtml(ws.status)}</span>
                    </span>
                  </div>
                `).join('')}
              </div>
            </details>
          `;
        } else if (sub.type === 'splash') {
          const spDone = (sub.roles || []).filter(r => r.status === 'done').length;
          subTreeHtml += `
            <details class="st-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
              <summary>🪶 Writers Room Roles (${spDone}/${(sub.roles || []).length} done)</summary>
              <div style="margin-top:6px;">
                ${(sub.roles || []).map(sr => `
                  <div class="st-subitem">
                    <span>Role ${sr.sort_order + 1}: ${this.escapeHtml(sr.role_name)}</span>
                    <span style="display:inline-flex;align-items:center;gap:5px;">
                      ${this.polliSubBadge(sr.polli)}
                      <span class="chip ${sr.status}">${this.escapeHtml(sr.status)}</span>
                    </span>
                  </div>
                `).join('')}
              </div>
            </details>
          `;
        } else if (sub.type === 'swarmish') {
          subTreeHtml += `
            <details class="st-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
              <summary>🌪️ Parallel Tasks (${this.escapeHtml(sub.counts || '')})</summary>
              <div style="margin-top:6px;">
                ${(sub.items || []).map(it => {
                  const logKey = `swlog_${run.id}_${s.id}_${it.id}`;
                  const logOpen = this.isSubOpen(logKey, false);
                  const hasLog = !!(it.progress_log && it.progress_log.trim()) || (it.child_splash_roles && it.child_splash_roles.length > 0);
                  return `
                    <div style="padding:5px 0;border-bottom:1px dashed var(--border);">
                      <div class="st-subitem" style="border-bottom:none;padding:0;">
                        <span><strong>${this.escapeHtml(it.item_key)}</strong>: ${this.escapeHtml(it.item_title)}${it.progress_text ? ` <span style="color:var(--teal);font-size:0.64rem;">· ${this.escapeHtml(it.progress_text)}</span>` : ''}</span>
                        <span style="display:inline-flex;align-items:center;gap:5px;">
                          ${this.polliSubBadge(it.polli)}
                          <span class="chip ${it.status}">${this.escapeHtml(it.status)}</span>
                        </span>
                      </div>
                      ${hasLog ? `
                        <details class="st-subcard" data-sub-key="${logKey}" ${logOpen ? 'open' : ''} style="margin-top:4px;padding:5px 8px;background:var(--surface);">
                          <summary style="font-size:0.65rem;color:var(--text-dim);">Step Logs${it.child_splash_roles?.length ? ` &amp; Roles (${it.child_splash_roles.filter(r => r.status === 'done').length}/${it.child_splash_roles.length})` : ''}</summary>
                          ${it.child_splash_roles?.length ? `
                            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px;">
                              ${it.child_splash_roles.map(sr => `<span class="chip ${sr.status}" style="font-size:0.56rem;">${sr.sort_order + 1}. ${this.escapeHtml(sr.role_name)}</span>`).join('')}
                            </div>
                          ` : ''}
                          ${it.progress_log ? `<pre class="st-sublog">${this.escapeHtml(it.progress_log)}</pre>` : ''}
                        </details>
                      ` : ''}
                    </div>
                  `;
                }).join('')}
              </div>
            </details>
          `;
        } else if (sub.type === 'frame_batch') {
          const fbPct = sub.total > 0 ? Math.round((sub.completed / sub.total) * 100) : 0;
          subTreeHtml += `
            <details class="st-subcard" data-sub-key="${subKey}" ${isOpen ? 'open' : ''}>
              <summary>🖼️ Illustrations (${sub.completed}/${sub.total} done · ${fbPct}%)</summary>
              <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;font-size:0.65rem;">
                <span class="chip done">Completed: ${sub.completed}</span>
                <span class="chip running">Drawing: ${sub.processing}</span>
                <span class="chip">Queued: ${sub.pending}</span>
                ${sub.failed > 0 ? `<span class="chip failed">Failed: ${sub.failed}</span>` : ''}
              </div>
              ${(sub.rewrite_history && sub.rewrite_history.length) ? `
                <div style="margin-top:6px;border-top:1px dashed var(--border);padding-top:5px;font-size:0.63rem;">
                  ${sub.rewrite_history.map(rh => `<div style="color:${rh.ok ? 'var(--green)' : 'var(--red)'};">${rh.ok ? '✓' : '✕'} Prompt Auto-Adjust #${rh.sketch_id}: ${this.escapeHtml(rh.note || '')}</div>`).join('')}
                </div>
              ` : ''}
            </details>
          `;
        } else if (sub.type === 'narseq_pdf') {
          const pubOpen = this.isSubOpen(subKey, true);
          subTreeHtml += `
            <details class="st-subcard" data-sub-key="${subKey}" ${pubOpen ? 'open' : ''}>
              <summary>📕 Ephemeral PDF (${this.escapeHtml(sub.source_title || 'PDF')} · ${sub.frames_count || 0} pages)</summary>
              <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                ${(sub.pdf_urls || []).map(u => `<a href="${this.escapeHtml(u)}" target="_blank" download class="btn-pdf" style="padding:5px 11px;font-size:0.68rem;"><i class="bi bi-file-earmark-pdf-fill"></i> Download PDF</a>`).join('') || `<span style="color:var(--text-dim);font-size:0.68rem;">Compiling PDF...</span>`}
              </div>
            </details>
          `;
        } else if (sub.type === 'comic_publish') {
          const pubOpen = this.isSubOpen(subKey, true);
          subTreeHtml += `
            <details class="st-subcard" data-sub-key="${subKey}" ${pubOpen ? 'open' : ''}>
              <summary>📕 Magazine PDF (Series #${sub.series_id} · Issue #${sub.sequence_id})</summary>
              <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                ${(sub.pdf_urls || []).map(u => `<a href="${this.escapeHtml(u)}" target="_blank" download class="btn-pdf" style="padding:5px 11px;font-size:0.68rem;"><i class="bi bi-file-earmark-pdf-fill"></i> Download PDF</a>`).join('') || `<span style="color:var(--text-dim);font-size:0.68rem;">Compiling PDF...</span>`}
              </div>
            </details>
          `;
        }
      }

      let evHtml = '';
      if (stepEvents.length > 0) {
        const evKey = `ev_${run.id}_${s.id}`;
        const evOpen = this.isSubOpen(evKey, false);
        evHtml = `
          <details class="st-subcard" data-sub-key="${evKey}" ${evOpen ? 'open' : ''}>
            <summary style="color:var(--text-dim);font-size:0.68rem;">📋 Step Activity Log (${stepEvents.length})</summary>
            <div style="margin-top:6px;">
              ${stepEvents.map(ev => `
                <div class="st-ev-row type-${this.escapeHtml(ev.event_type || '')}">
                  <span class="st-ev-ts">${this.escapeHtml(this.formatEvTime(ev.ts))}</span>
                  <span class="st-ev-msg">${this.escapeHtml(ev.message || '')}</span>
                </div>
              `).join('')}
            </div>
          </details>
        `;
      }

      const sfHtml = (st === 'rescuing' && s.superfish)
        ? `<div style="margin-top:4px;padding:5px 8px;border-radius:5px;border:1px solid var(--amber);background:var(--amber-dim);color:var(--amber);font-family:var(--mono);font-size:0.66rem;">🐳 Auto-repair active: ${s.superfish.steps_taken} step(s) taken (${s.superfish.elapsed_seconds}s)</div>`
        : '';

      const retryBtn = st === 'failed'
        ? `<button class="btn-sec" style="padding:2px 8px;font-size:0.64rem;border-color:var(--amber);color:var(--amber);" onclick="ST.controlStep(${run.id}, 'retry_step', ${s.id})"><i class="bi bi-arrow-repeat"></i> Retry</button>`
        : (st === 'active' && s.handler_key === 'manual'
          ? `<button class="btn-sec" style="padding:2px 8px;font-size:0.64rem;border-color:var(--green);color:var(--green);" onclick="ST.controlStep(${run.id}, 'complete_step', ${s.id})"><i class="bi bi-check-lg"></i> Approve</button>`
          : '');

      let polliChipHtml = '';
      let polliDrawerHtml = '';
      if (s.polli && s.polli.calls > 0) {
        const sp = s.polli;
        polliChipHtml = sp.has_cost
          ? `<span class="st-polli-chip paid" title="${sp.matched_calls}/${sp.calls} matched">🌸 ${this.fmtPollen(sp.cost_pollen)} P</span>`
          : `<span class="st-polli-chip" title="${sp.calls} call(s)">🌸 ${sp.calls}c</span>`;
        if (Array.isArray(sp.requests) && sp.requests.length > 0) {
          const pKey = `polli_${run.id}_${s.id}`;
          const pOpen = this.isSubOpen(pKey, false);
          polliDrawerHtml = `
            <details class="st-subcard" data-sub-key="${pKey}" ${pOpen ? 'open' : ''}>
              <summary style="color:var(--violet);font-size:0.68rem;">🌸 Provider Cost &amp; Activity (${sp.requests.length} call(s) · ${sp.has_cost ? this.fmtPollen(sp.cost_pollen) + ' P' : 'pending'})</summary>
              <div style="overflow-x:auto;">
                <table class="st-polli-tbl">
                  <thead><tr><th>Time</th><th>Ref</th><th>Model</th><th>Tokens</th><th>Cost</th></tr></thead>
                  <tbody>
                    ${sp.requests.map(rq => `
                      <tr>
                        <td>${this.escapeHtml(this.formatEvTime(rq.started_at_ms))}</td>
                        <td><code>${this.escapeHtml(rq.sub_ref || rq.module_key || '')}</code></td>
                        <td>${this.escapeHtml(rq.model || rq.requested_model || '?')}</td>
                        <td>${rq.total_tokens !== null ? `${this.fmtTk(rq.prompt_tokens || 0)}/${this.fmtTk(rq.completion_tokens || 0)}` : rq.media_type}</td>
                        <td style="color:${rq.cost_pollen !== null ? 'var(--green)' : 'var(--text-dim)'};">${rq.cost_pollen !== null ? this.fmtPollen(rq.cost_pollen) + ' P' : '—'}</td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            </details>
          `;
        }
      }

      return `
        <div class="stage-row ${st}">
          <div class="stage-top">
            <span class="stage-title">${idx + 1}. ${this.escapeHtml(label)}</span>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              ${polliChipHtml}
              ${retryBtn}
              <span class="chip ${st}">${this.escapeHtml(st)}</span>
            </div>
          </div>
          ${s.result_summary ? `<div class="stage-desc">${this.escapeHtml(s.result_summary)}</div>` : ''}
          ${s.error_text ? `<div class="stage-desc" style="color:var(--red);">${this.escapeHtml(s.error_text)}</div>` : ''}
          ${sfHtml}
          ${subTreeHtml}
          ${polliDrawerHtml}
          ${evHtml}
        </div>
      `;
    }).join('');

    let runCtrlHtml = '';
    if (run.status === 'running' || run.status === 'pending') {
      runCtrlHtml += `<button class="btn-sec" onclick="ST.controlRun(${run.id}, 'pause_run')"><i class="bi bi-pause-fill"></i> Pause</button>`;
    } else if (run.status === 'paused') {
      runCtrlHtml += `<button class="btn-sec" onclick="ST.controlRun(${run.id}, 'resume_run')"><i class="bi bi-play-fill"></i> Resume</button>`;
    }
    if (run.status === 'running' || run.status === 'pending' || run.status === 'paused') {
      runCtrlHtml += `<button class="btn-sec" style="border-color:var(--red);color:var(--red);" onclick="ST.controlRun(${run.id}, 'cancel_run')">Cancel</button>`;
    }

    const hasCreditErr = steps.some(s => {
      if (s.status !== 'failed') return false;
      const txt = `${s.error_text || ''} ${s.result_summary || ''}`;
      return /(402|insufficient[_\s]?balance|quest[_\s]?pollen|paid\s+balance|key[_\s]?budget)/i.test(txt);
    });
    const creditRunErrHtml = hasCreditErr ? `
      <div style="margin-bottom:14px;padding:12px 14px;border-radius:var(--radius);border:1px solid var(--amber);background:var(--amber-dim);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <div>
          <div style="font-weight:700;color:var(--amber);font-size:0.86rem;">⚠️ ${this.escapeHtml(this.t('cred_run_err_title'))}</div>
          <div style="font-size:0.75rem;color:var(--text);margin-top:2px;">${this.escapeHtml(this.t('cred_run_err_desc'))}</div>
        </div>
        <button type="button" class="btn-info-primary" onclick="ST.openCreditModal(false)">
          <i class="bi bi-wallet2"></i> ${this.escapeHtml(this.t('cred_details_btn'))}
        </button>
      </div>
    ` : '';

    box.innerHTML = `
      ${pdfHtml}
      ${creditRunErrHtml}
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
        <div style="font-weight:700;font-size:1rem;color:var(--text-bright);">${this.escapeHtml(run.title || 'Project #' + run.id)}</div>
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          ${runCtrlHtml}
          <span class="chip ${run.status}">${this.escapeHtml(run.status)}</span>
        </div>
      </div>
      <div style="font-size:0.75rem;color:var(--text-dim);margin-bottom:10px;">${completed} of ${total} stages finished (${pct}%)</div>
      ${(() => {
        const ps = run.polli_summary;
        if (!ps) return '';
        const ab = ps.account_balance || {};
        const balSplit = (ab.paid !== undefined && ab.paid !== null)
          ? ` <span style="color:var(--text-dim);">(Paid: ${this.fmtPollen(ab.paid)} / Quest: ${this.fmtPollen(ab.tier ?? 0)})</span>`
          : '';
        const bal = (ab.total !== null && ab.total !== undefined)
          ? `Balance: <strong>${this.fmtPollen(ab.total)} P</strong>${balSplit}`
          : 'Balance: —';
        const costStr = (ps.matched_calls > 0 || ps.total_cost_pollen > 0)
          ? `Cost: <strong style="color:var(--green);">${this.fmtPollen(ps.total_cost_pollen)} P</strong>`
          : `Cost: <span style="color:var(--text-dim);">pending sync</span>`;
        const tkStr = ps.total_tokens > 0
          ? `${this.fmtTk(ps.prompt_tokens)} in / ${this.fmtTk(ps.completion_tokens)} out`
          : '—';
        return `
          <div class="st-polli-bar">
            <span>🌸 ${costStr} · ${tkStr} · ${ps.total_calls} call(s) · ${bal}</span>
            <button type="button" class="btn-sec" style="padding:3px 9px;font-size:0.64rem;" onclick="ST.syncPolliBilling(${run.id}, this)">
              <i class="bi bi-arrow-clockwise"></i> Sync Billing
            </button>
          </div>
        `;
      })()}
      <div class="prog-bar-bg"><div class="prog-bar-fill" style="width:${pct}%;"></div></div>
      <div style="display:flex;flex-direction:column;gap:8px;margin-top:14px;">${stepsHtml}</div>
    `;

    box.querySelectorAll('details[data-sub-key]').forEach(d => {
      d.addEventListener('toggle', () => {
        if (d.open) this.openSubKeys.add(d.dataset.subKey);
        else this.openSubKeys.delete(d.dataset.subKey);
      });
    });

    if (pane) pane.scrollTop = prevScrollTop;
  },

  async controlRun(runId, action) {
    const res = await this.api('wtf_api.php', { action, run_id: runId });
    if (res.error) { this.toast(res.error, 'error'); return; }
    this.toast('Updated project status', 'info');
    await this.refreshRuns();
  },

  async controlStep(runId, action, stepId) {
    const res = await this.api('wtf_api.php', { action, run_id: runId, step_id: stepId });
    if (res.error) { this.toast(res.error, 'error'); return; }
    this.toast('Step updated', 'info');
    await this.refreshRuns();
  },

  // ── 3. Assistant Chat ─────────────────────────────────────────────────────
  async loadChatState() {
    try {
      const res = await this.api('chatty_api.php', { action: 'load_state' }, 'GET');
      if (res.state) {
        this.chatSessions = res.state.chat_sessions || [];
        this.chatSessionId = res.state.chat_session_id || (this.chatSessions[0]?.id) || this.generateUUID();

        if (res.state.settings) {
          if (res.state.settings.fallback_model !== undefined) {
            this.selectedFallbackModel = res.state.settings.fallback_model || '';
          }
          if (res.state.settings.model) {
            this.selectedModel = res.state.settings.model;
            await this.populateModelSelects();
          }
          if (res.state.settings.audience_level) {
            this.audienceLevel = res.state.settings.audience_level;
            const audSel = document.getElementById('chatAudienceSelect');
            if (audSel) audSel.value = this.audienceLevel;
          }
        }
      }

      const picker = document.getElementById('chatSessPicker');
      if (picker && this.chatSessions.length) {
        picker.innerHTML = this.chatSessions.map(s => {
          const t = s.title || `Chat ${String(s.id).substring(0, 8)}`;
          const sel = (s.id === this.chatSessionId) ? 'selected' : '';
          return `<option value="${s.id}" ${sel}>${this.escapeHtml(t)}</option>`;
        }).join('');
      }

      if (this.chatSessionId) {
        await this.loadChat(this.chatSessionId);
      }
    } catch(e) {}
  },

  async onPickChat() {
    const val = document.getElementById('chatSessPicker')?.value;
    if (val) {
      this.chatSessionId = val;
      this.resetFeedState('main');
      await this.loadChat(val);
    }
  },

  async onAudienceChange() {
    const val = document.getElementById('chatAudienceSelect')?.value || 'creator';
    this.audienceLevel = val;
    try {
      await this.api('chatty_api.php', {
        action: 'save_settings',
        chat_session_id: this.chatSessionId,
        settings: { audience_level: val }
      });
      this.toast(`Explanation style set to: ${val === 'admin' ? 'Admin Details' : 'Creator Mode'}`, 'info');
    } catch(e) {}
  },

  newChat() {
    if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
    this.isGenerating = false;
    this.updateSendButton();
    this.resetFeedState('main');
    this.chatSessionId = this.generateUUID();
    this.conversation = [];
    this.renderChatFeed();
    this.toast('New conversation started', 'info');
    const picker = document.getElementById('chatSessPicker');
    if (picker) {
      const opt = document.createElement('option');
      opt.value = this.chatSessionId;
      opt.textContent = 'New Chat';
      opt.selected = true;
      picker.prepend(opt);
    }
  },

  async loadChat(sessId, silent = false) {
    try {
      const res = await this.api('chatty_api.php', { action: 'load_chat', session_id: sessId, include_polli: 1 }, 'GET');
      this.conversation = res.conversation || [];
      this.isGenerating = !!res.is_generating;

      if (res.settings && res.settings.model && res.settings.model !== this.selectedModel) {
        this.selectedModel = res.settings.model;
        const cSel = document.getElementById('chatModelSelect');
        const oSel = document.getElementById('orderModelSelect');
        if (cSel) cSel.value = this.selectedModel;
        if (oSel) oSel.value = this.selectedModel;
      }

      this.renderChatFeed();
      this.updateSendButton();

      if (this.isGenerating) {
        if (!this.pollTimer) this.startChatPoll();
      } else if (this.pollTimer) {
        clearInterval(this.pollTimer);
        this.pollTimer = null;
      }
    } catch(e) { console.error('loadChat error:', e); }
  },

  handleSendOrStop() {
    if (this.isGenerating) {
      this.stopChat();
    } else {
      this.sendChat();
    }
  },

  async stopChat() {
    try {
      await this.api('chatty_api.php', { action: 'stop_waiting', chat_session_id: this.chatSessionId });
      this.isGenerating = false;
      if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
      this.updateSendButton();
      this.toast('Generation stopped', 'info');
    } catch(e) {}
  },

  async sendChat() {
    const ta = document.getElementById('chatInput');
    if (!ta) return;
    const text = ta.value.trim();
    if (!text || this.isGenerating) return;

    ta.value = '';
    ta.style.height = 'auto';

    if (!this.chatSessionId) {
      this.chatSessionId = this.generateUUID();
    }

    this.conversation.push({ role: 'user', content: text, id: 'temp_' + Date.now() });
    this.renderChatFeed();

    this.isGenerating = true;
    this.updateSendButton();

    try {
      const sendRes = await this.api('chatty_api.php', {
        action: 'send_message',
        chat_session_id: this.chatSessionId,
        message: text,
        settings: {
          model: this.helperSelectedModel || this.selectedModel,
          fallback_model: this.selectedFallbackModel || (this.helperSelectedModel && this.helperSelectedModel !== this.selectedModel ? this.selectedModel : ''),
          system_prompt: this.assistantLangInstruction(),
          agent_mode: true,
          tool_protocol: 'auto',
          tool_profile: 'full',
          audience_level: this.audienceLevel
        }
      });
      if (!sendRes || sendRes.error || sendRes.ok === false) {
        throw new Error(sendRes?.error || 'Failed to send');
      }
      this.startChatPoll();
    } catch(e) {
      this.toast('Failed to send message: ' + e.message, 'error');
      this.isGenerating = false;
      this.updateSendButton();
    }
  },

  startChatPoll() {
    if (this.pollTimer) clearInterval(this.pollTimer);
    this.pollTimer = setInterval(async () => {
      const polledSessId = this.chatSessionId;
      if (!polledSessId) return;
      try {
        const res = await this.api('chatty_api.php', { action: 'load_chat', session_id: polledSessId }, 'GET');
        if (this.chatSessionId !== polledSessId) return;
        if (!res || res.ok === false || res.error) return;

        this.isGenerating = !!res.is_generating;
        if (res.conversation) {
          this.conversation = res.conversation;
        }
        this.renderChatFeed();
        this.updateSendButton();

        if (!this.isGenerating) {
          clearInterval(this.pollTimer);
          this.pollTimer = null;
          this.refreshRuns();
        }
      } catch(e) {
        clearInterval(this.pollTimer);
        this.pollTimer = null;
        this.isGenerating = false;
        this.updateSendButton();
      }
    }, 1500);
  },

  updateSendButton() {
    const btn = document.getElementById('btnChatSend');
    const icon = document.getElementById('chatSendIcon');
    if (!btn || !icon) return;
    if (this.isGenerating) {
      btn.classList.add('stop');
      btn.title = 'Stop Generating';
      icon.className = 'bi bi-stop-fill';
    } else {
      btn.classList.remove('stop');
      btn.title = 'Send';
      icon.className = 'bi bi-send-fill';
    }
  },

  // ── Shared Rich Chat Renderer (Incremental DOM updates — zero gallery iframe flicker) ──
  resetFeedState(scope) {
    if (!this.feedRenderState) this.feedRenderState = {};
    this.feedRenderState[scope] = { rendered: [], wasGen: false };
  },

  msgSignature(m) {
    if (!m) return '';
    const tcLen = Array.isArray(m.tool_calls) ? m.tool_calls.length : 0;
    return `${m.role || ''}|${String(m.content || '')}|${m.tool_name || ''}|${tcLen}`;
  },

  renderSingleMessageHtml(msg, idx, scope, autoLoadGal = false) {
    const isUser = (msg.role === 'user');
    const isTool = (msg.role === 'tool');

    if (isTool) {
      return this.renderToolMessageHtml(msg, idx, autoLoadGal);
    }

    let tcHtml = '';
    if (Array.isArray(msg.tool_calls) && msg.tool_calls.length > 0) {
      tcHtml = msg.tool_calls.map(tc => {
        const fn = tc.function?.name || 'tool';
        const args = tc.function?.arguments || '{}';
        return `<div style="margin-top:6px;font-family:var(--mono);font-size:0.68rem;color:var(--amber);background:var(--surface);border:1px solid var(--border);border-radius:6px;padding:4px 8px;">⚡ Calling <strong>${this.escapeHtml(fn)}</strong> <span style="color:var(--text-dim);">${this.escapeHtml(String(args).slice(0, 120))}</span></div>`;
      }).join('');
    }

    const hasText = !!(msg.content && String(msg.content).trim() !== '');
    const bodyHtml = hasText
      ? (isUser ? this.formatUserContent(msg.content) : this.formatContent(msg.content))
      : (tcHtml ? '' : '<span style="color:var(--text-dim);">…</span>');

    let metaBar = '';
    if (!isUser && hasText) {
      const useBtn = (scope === 'helper' && this.helperTargetKey)
        ? `<button type="button" class="c-use-btn" onclick="ST.applyMessageText('${scope}', ${idx})"><i class="bi bi-check2"></i> ${this.escapeHtml(this.t('helper_use_msg'))}</button>`
        : '';
      metaBar = `
        <div class="c-msg-meta">
          <span style="font-family:var(--mono);font-size:0.62rem;color:var(--text-dim);">✨ SAGE</span>
          <div style="display:flex;align-items:center;gap:6px;">
            ${useBtn}
            <button type="button" class="c-tts-btn" onclick="ST.speakBubble('${scope}', ${idx}, this)" title="${this.escapeHtml(this.t('tts_speak'))}">🔊 <span>${this.escapeHtml(this.t('tts_speak'))}</span></button>
          </div>
        </div>`;
    }

    const av = isUser ? 'U' : (scope === 'helper' ? (this.helperPreset === 'franchise_oracle' ? '🔮' : '🪄') : '✨');
    return `
      <div class="c-msg ${isUser ? 'user' : 'assistant'}" data-msg-idx="${idx}">
        <div class="c-av">${av}</div>
        <div class="c-bubble">${metaBar}${bodyHtml}${tcHtml}</div>
      </div>
    `;
  },

  renderThinkingBubbleHtml(scope) {
    const av = (scope === 'helper') ? (this.helperPreset === 'franchise_oracle' ? '🔮' : '🪄') : '✨';
    return `
      <div class="c-msg assistant c-thinking-msg">
        <div class="c-av">${av}</div>
        <div class="c-bubble" style="color:var(--text-dim);font-family:var(--mono);font-size:0.76rem;">${this.escapeHtml(this.t('chat_thinking'))}</div>
      </div>`;
  },

  renderFeedIncremental(feed, conv, opts = {}) {
    const scope = opts.scope || 'main';
    const isGen = !!opts.isGenerating;
    const autoLoadLatestGal = !!opts.autoLoadLatestGallery;
    const state = this.feedRenderState[scope] || (this.feedRenderState[scope] = { rendered: [], wasGen: false });

    const prev = state.rendered;
    const canIncrement = conv.length >= prev.length && prev.every((pm, i) => this.msgSignature(pm) === this.msgSignature(conv[i]));

    if (canIncrement && prev.length > 0 && feed.querySelector('[data-msg-idx]')) {
      const sameCount = (conv.length === prev.length);
      if (sameCount && state.wasGen === isGen) {
        return; // Zero DOM change -> zero flicker / zero iframe reload
      }

      const wasNearBottom = (feed.scrollHeight - feed.scrollTop - feed.clientHeight) < 160;
      const oldThink = feed.querySelector('.c-thinking-msg');
      if (oldThink) oldThink.remove();

      if (!sameCount) {
        let lastGalIdx = -1;
        if (autoLoadLatestGal) {
          for (let i = conv.length - 1; i >= prev.length; i--) {
            if (conv[i]?.role === 'tool') {
              try {
                const p = JSON.parse(conv[i].content || '{}');
                const g = p?.gallery_item || p?.result?.gallery_item;
                if (g && g.url) { lastGalIdx = i; break; }
              } catch (e) {}
            }
          }
        }
        let appendHtml = '';
        for (let i = prev.length; i < conv.length; i++) {
          appendHtml += this.renderSingleMessageHtml(conv[i], i, scope, i === lastGalIdx);
        }
        feed.insertAdjacentHTML('beforeend', appendHtml);
      }

      if (isGen) {
        feed.insertAdjacentHTML('beforeend', this.renderThinkingBubbleHtml(scope));
      }

      state.rendered = conv.map(m => ({ ...m }));
      state.wasGen = isGen;

      if (wasNearBottom) {
        feed.scrollTop = feed.scrollHeight;
      }
      return;
    }

    // Full initial render for this session
    let lastGalleryIdx = -1;
    if (autoLoadLatestGal) {
      for (let i = conv.length - 1; i >= 0; i--) {
        if (conv[i]?.role === 'tool') {
          try {
            const p = JSON.parse(conv[i].content || '{}');
            const g = p?.gallery_item || p?.result?.gallery_item;
            if (g && g.url) { lastGalleryIdx = i; break; }
          } catch (e) {}
        }
      }
    }

    feed.innerHTML = conv.map((m, idx) => this.renderSingleMessageHtml(m, idx, scope, idx === lastGalleryIdx)).join('')
      + (isGen ? this.renderThinkingBubbleHtml(scope) : '');
    state.rendered = conv.map(m => ({ ...m }));
    state.wasGen = isGen;
    feed.scrollTop = feed.scrollHeight;
  },

  renderChatFeed() {
    const feed = document.getElementById('chatFeed');
    if (!feed) return;
    if (!this.conversation.length) {
      this.resetFeedState('main');
      feed.innerHTML = `
        <div class="st-card" style="max-width:600px;margin:24px auto;text-align:center;">
          <div style="font-size:28px;margin-bottom:6px;">✨</div>
          <div style="font-weight:700;font-size:1rem;color:var(--text-bright);">${this.escapeHtml(this.t('chat_welcome_title'))}</div>
          <p style="font-size:0.82rem;color:var(--text-dim);margin-top:6px;">
            ${this.escapeHtml(this.t('chat_welcome_body'))}
          </p>
        </div>`;
      return;
    }

    this.renderFeedIncremental(feed, this.conversation, {
      scope: 'main',
      isGenerating: this.isGenerating,
      autoLoadLatestGallery: false
    });
  },

  renderToolMessageHtml(msg, idx, autoLoadGallery = false) {
    let parsed = null;
    try { parsed = JSON.parse(msg.content || '{}'); } catch (e) {}
    const isOk = parsed ? (parsed.ok !== false && (!parsed.result || parsed.result.ok !== false)) : true;
    const prettyOut = parsed ? JSON.stringify(parsed, null, 2) : (msg.content || '');
    const tName = msg.tool_name || msg.name || 'tool';

    const dlItem = parsed ? (parsed.download_item || (parsed.result && parsed.result.download_item) || null) : null;
    let dlHtml = '';
    if (dlItem && (dlItem.url || dlItem.post_payload)) {
      const metaParts = [];
      if (dlItem.filename) metaParts.push(dlItem.filename);
      if (typeof dlItem.size_bytes === 'number') metaParts.push(this.formatBytes(dlItem.size_bytes));
      dlHtml = `
        <div class="dl-card">
          <div class="dl-card-icon"><i class="bi bi-file-earmark-arrow-down"></i></div>
          <div class="dl-card-info">
            <div class="dl-card-title">${this.escapeHtml(dlItem.label || dlItem.filename || 'File Download')}</div>
            <div class="dl-card-meta">${this.escapeHtml(metaParts.join(' • '))}</div>
          </div>
          <button type="button" class="dl-card-btn" data-url="${this.escapeHtml(dlItem.url || '')}" data-payload="${this.escapeHtml(JSON.stringify(dlItem.post_payload || null))}" data-filename="${this.escapeHtml(dlItem.filename || 'download')}" onclick="ST.triggerDownload(this)">
            <i class="bi bi-download"></i> Download
          </button>
        </div>`;
    }

    const graphItem = parsed ? (parsed.graph_item || (parsed.result && parsed.result.graph_item) || null) : null;
    let graphHtml = '';
    if (graphItem && graphItem.url) {
      const gMeta = [(graphItem.graph || 'kg').toUpperCase() + ' #' + graphItem.node_id, graphItem.node_type || '', (graphItem.hops || 1) + ' hop(s)'].filter(Boolean).join(' • ');
      graphHtml = `
        <div class="dl-card graph-card">
          <div class="dl-card-icon"><i class="bi bi-diagram-3-fill"></i></div>
          <div class="dl-card-info">
            <div class="dl-card-title">${this.escapeHtml(graphItem.label || ('Node #' + graphItem.node_id))}</div>
            <div class="dl-card-meta">${this.escapeHtml(gMeta)}</div>
          </div>
          <button type="button" class="dl-card-btn" data-url="${this.escapeHtml(graphItem.url)}" data-title="${this.escapeHtml(graphItem.label || ('Mini Graph #' + graphItem.node_id))}" onclick="ST.openMiniGraphModal(this)">
            <i class="bi bi-diagram-2-fill"></i> Open Graph
          </button>
        </div>`;
    }

    const galleryItem = parsed ? (parsed.gallery_item || (parsed.result && parsed.result.gallery_item) || null) : null;
    let galleryHtml = '';
    if (galleryItem && galleryItem.url) {
      const galMeta = [
        galleryItem.frame_count !== undefined ? (galleryItem.frame_count + ' frames') : '',
        galleryItem.note ? galleryItem.note : ''
      ].filter(Boolean).join(' • ');
      const frameBody = autoLoadGallery
        ? `<iframe src="${this.escapeHtml(galleryItem.url)}" loading="lazy" allowfullscreen style="width:100%;height:100%;border:none;background:var(--bg);display:block;"></iframe>`
        : `<div class="inline-gallery-placeholder" onclick="ST.loadInlineGallery(this)">
             <i class="bi bi-collection-play" style="font-size:28px;color:var(--text-dim);"></i>
             <div style="font-family:var(--mono);font-size:0.8rem;font-weight:700;color:var(--text-bright);">Tap to load gallery</div>
             ${galMeta ? `<div style="font-family:var(--mono);font-size:0.66rem;color:var(--text-dim);">${this.escapeHtml(galMeta)}</div>` : ''}
           </div>`;
      galleryHtml = `
        <div class="inline-gallery-card">
          <div class="inline-gallery-head">
            <i class="bi bi-images" style="color:var(--amber);"></i>
            <div class="inline-gallery-title">
              ${this.escapeHtml(galleryItem.label || ('Map Run #' + galleryItem.map_run_id))}
              ${galMeta ? `<div class="inline-gallery-meta">${this.escapeHtml(galMeta)}</div>` : ''}
            </div>
            <button type="button" class="btn-hdr inline-gallery-unload-btn" style="display:${autoLoadGallery ? 'inline-flex' : 'none'};" onclick="ST.unloadInlineGallery(this)" title="Collapse gallery"><i class="bi bi-x-lg"></i></button>
            <button type="button" class="btn-hdr" data-url="${this.escapeHtml(galleryItem.full_url || galleryItem.url)}" data-title="${this.escapeHtml(galleryItem.label || ('Map Run #' + galleryItem.map_run_id))}" onclick="ST.openMiniGraphModal(this)" title="Open in large modal"><i class="bi bi-arrows-fullscreen"></i></button>
          </div>
          <div class="inline-gallery-frame-wrap" data-url="${this.escapeHtml(galleryItem.url)}" data-meta="${this.escapeHtml(galMeta)}">
            ${frameBody}
          </div>
        </div>`;
    }

    const injectItems = parsed ? (parsed.studio_inject_items || (parsed.result && parsed.result.studio_inject_items) || null) : null;
    const injectSingle = parsed ? (parsed.studio_inject_item || (parsed.result && parsed.result.studio_inject_item) || null) : null;
    const injectList = (Array.isArray(injectItems) && injectItems.length > 0)
      ? injectItems
      : ((injectSingle && injectSingle.value) ? [injectSingle] : []);
    let injectHtml = '';
    if (injectList.length > 0) {
      injectHtml = injectList.map((inj, cIdx) => `
        <div class="st-inject-card">
          <div class="st-inject-head">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <span class="st-inject-title">✦ ${this.escapeHtml(inj.title || 'Ready Draft')}</span>
              ${inj.genre ? `<span class="chip">${this.escapeHtml(inj.genre)}</span>` : ''}
            </div>
            <button type="button" class="c-tts-btn" onclick="ST.speakInjectCard(${idx}, ${cIdx}, this)" title="${this.escapeHtml(this.t('tts_speak'))}">🔊 <span>${this.escapeHtml(this.t('tts_speak'))}</span></button>
          </div>
          <div class="st-inject-preview">${this.escapeHtml(inj.value)}</div>
          ${inj.notes ? `<div style="font-size:0.71rem;color:var(--text-dim);line-height:1.4;">${this.escapeHtml(inj.notes)}</div>` : ''}
          <button type="button" class="btn-inject-apply" onclick="ST.applyInjectedFromTool(${idx}, ${cIdx})">
            <i class="bi bi-check2-circle"></i> ${this.escapeHtml(this.t('helper_apply_btn'))}
          </button>
        </div>`).join('');
    }

    return `
      <div class="c-tool-pill" data-msg-idx="${idx}" style="padding-left:0;max-width:840px;width:100%;margin:0 auto;">
        <details>
          <summary style="color:${isOk ? 'var(--teal)' : 'var(--red)'};">🛠️ ${this.escapeHtml(tName)} (${isOk ? 'ok' : 'error'})</summary>
          <pre>${this.escapeHtml(prettyOut)}</pre>
        </details>
        ${dlHtml}
        ${graphHtml}
        ${galleryHtml}
        ${injectHtml}
      </div>
    `;
  },

  loadInlineGallery(placeholderEl) {
    const wrap = placeholderEl.closest('.inline-gallery-frame-wrap');
    if (!wrap) return;
    const url = wrap.getAttribute('data-url');
    if (!url) return;
    const card = wrap.closest('.inline-gallery-card');
    const unloadBtn = card ? card.querySelector('.inline-gallery-unload-btn') : null;
    if (unloadBtn) unloadBtn.style.display = 'inline-flex';
    wrap.innerHTML = `<iframe src="${this.escapeHtml(url)}" loading="lazy" allowfullscreen style="width:100%;height:100%;border:none;background:var(--bg);display:block;"></iframe>`;
  },

  unloadInlineGallery(btn) {
    const card = btn.closest('.inline-gallery-card');
    if (!card) return;
    const wrap = card.querySelector('.inline-gallery-frame-wrap');
    if (!wrap) return;
    const meta = wrap.getAttribute('data-meta') || '';
    btn.style.display = 'none';
    wrap.innerHTML = `
      <div class="inline-gallery-placeholder" onclick="ST.loadInlineGallery(this)">
        <i class="bi bi-collection-play" style="font-size:28px;color:var(--text-dim);"></i>
        <div style="font-family:var(--mono);font-size:0.8rem;font-weight:700;color:var(--text-bright);">Tap to load gallery</div>
        ${meta ? `<div style="font-family:var(--mono);font-size:0.66rem;color:var(--text-dim);">${this.escapeHtml(meta)}</div>` : ''}
      </div>`;
  },

  openMiniGraphModal(btn) {
    const url = btn.getAttribute('data-url');
    const title = btn.getAttribute('data-title') || 'Preview';
    if (!url) return;
    const modal = document.getElementById('miniGraphModal');
    const iframe = document.getElementById('miniGraphIframe');
    const titleEl = document.getElementById('miniGraphModalTitle');
    const extLink = document.getElementById('miniGraphNewTabLink');
    if (titleEl) titleEl.innerHTML = `<i class="bi bi-diagram-3-fill"></i> <span>${this.escapeHtml(title)}</span>`;
    if (extLink) extLink.href = url;
    if (iframe) iframe.src = url;
    if (modal) modal.classList.add('open');
  },

  closeMiniGraphModal() {
    const modal = document.getElementById('miniGraphModal');
    const iframe = document.getElementById('miniGraphIframe');
    if (modal) modal.classList.remove('open');
    if (iframe) iframe.src = 'about:blank';
  },

  async triggerDownload(btn) {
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
      } else throw new Error('No download source');
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const blob = await res.blob();
      const blobUrl = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.style.display = 'none'; a.href = blobUrl; a.download = filename;
      document.body.appendChild(a); a.click();
      setTimeout(() => { URL.revokeObjectURL(blobUrl); a.remove(); }, 2000);
      this.toast('Downloaded: ' + filename, 'info');
    } catch (e) {
      this.toast('Download failed: ' + e.message, 'error');
    } finally {
      btn.disabled = false;
      btn.innerHTML = origHtml;
    }
  },

  copyCode(btn) {
    const code = btn.parentElement?.querySelector('code')?.textContent || '';
    this.copyTextSafe(code, 'Copied code');
  },

  scrollChatBottom() {
    const feed = document.getElementById('chatFeed');
    if (feed) feed.scrollTop = feed.scrollHeight;
  },

  onChatKey(e) {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      this.handleSendOrStop();
    }
  },

  formatUserContent(text) {
    return this.escapeHtml(text).replace(/\n/g, '<br/>');
  },

  formatContent(text) {
    let html = this.escapeHtml(text);
    const codeBlocks = [];
    html = html.replace(/```([\s\S]*?)```/g, (_, p1) => {
      const ph = `__CODEBLOCK_${codeBlocks.length}__`;
      codeBlocks.push(p1);
      return ph;
    });
    html = html.replace(/`([^`\n]+)`/g, '<code style="background:var(--surface);padding:1px 5px;border-radius:4px;font-family:var(--mono);font-size:0.85em;">$1</code>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong style="color:var(--text-bright);">$1</strong>');
    html = html.replace(/\*([^*\n]+)\*/g, '<em>$1</em>');
    html = html.replace(/^(#{1,6})\s+(.+)$/gm, '<div style="font-family:var(--mono);color:var(--teal);margin:8px 0 4px;font-weight:700;">$2</div>');
    html = html.replace(/^[•\-]\s+(.+)$/gm, '<div style="margin-left:8px;border-left:2px solid var(--teal);padding-left:8px;margin-top:3px;">$1</div>');
    html = html.replace(/\n/g, '<br/>');
    html = html.replace(/__CODEBLOCK_(\d+)__/g, (_, idx) => (
      '<div class="code-block-wrapper">' +
      '<button type="button" class="code-copy-btn" onclick="ST.copyCode(this)"><i class="bi bi-clipboard"></i> Copy</button>' +
      '<pre><code>' + codeBlocks[idx] + '</code></pre></div>'
    ));
    return html;
  },

  // ── Pollinations TTS (🔊 on Every Speech Bubble, Async via PyAPI) ─────────
  stopTts() {
    this.ttsSeq = (this.ttsSeq || 0) + 1;
    this.ttsJobCancelled = true;
    const el = document.getElementById('stTtsAudioEl');
    if (el) {
      el.onended = null;
      el.onerror = null;
      try { el.pause(); } catch (e) {}
      try { el.currentTime = 0; } catch (e) {}
    }
    const bar = document.getElementById('stTtsBar');
    if (bar) bar.classList.remove('open');
    if (this.ttsActiveBtn) {
      this.ttsActiveBtn.classList.remove('playing', 'loading');
      this.ttsActiveBtn.disabled = false;
      this.ttsActiveBtn.innerHTML = `🔊 <span>${this.escapeHtml(this.t('tts_speak'))}</span>`;
      this.ttsActiveBtn = null;
    }
  },

  getInjectItemsFromMsg(msg) {
    if (!msg) return [];
    try {
      const p = JSON.parse(msg.content || '{}');
      const arr = p?.studio_inject_items || p?.result?.studio_inject_items;
      if (Array.isArray(arr) && arr.length > 0) return arr;
      const single = p?.studio_inject_item || p?.result?.studio_inject_item;
      if (single && single.value) return [single];
    } catch (e) {}
    return [];
  },

  async speakInjectCard(msgIdx, cardIdx, btn) {
    const msg = this.helperConversation[msgIdx] || this.conversation[msgIdx];
    const items = this.getInjectItemsFromMsg(msg);
    const item = items[cardIdx];
    if (!item || !item.value) return;
    const spoken = [item.title, item.genre, item.value, item.notes].filter(Boolean).join('. ');
    await this.speakText(spoken, btn, this.helperSessionId || this.chatSessionId || '');
  },

  async speakBubble(scope, msgIdx, btn) {
    const conv = (scope === 'helper') ? this.helperConversation : this.conversation;
    const msg = conv[msgIdx];
    const text = String(msg?.content || '').trim();
    if (!text) return;
    const sid = (scope === 'helper') ? this.helperSessionId : this.chatSessionId;
    await this.speakText(text, btn, sid || '');
  },

  async speakText(text, btn, sessionId = '') {
    if (!text) return;
    if (this.ttsActiveBtn === btn && (btn.classList.contains('playing') || btn.classList.contains('loading'))) {
      this.stopTts();
      return;
    }

    this.stopTts();
    const mySeq = ++this.ttsSeq;
    this.ttsJobCancelled = false;
    this.ttsActiveBtn = btn;
    btn.classList.add('loading');
    btn.disabled = true;
    btn.innerHTML = `⏳ <span>${this.escapeHtml(this.t('tts_loading'))}</span>`;

    // Unlock audio element synchronously once per session inside user tap gesture (with handlers cleared!)
    const audioEl = document.getElementById('stTtsAudioEl');
    if (audioEl && !this.ttsAudioUnlocked) {
      try {
        audioEl.onended = null;
        audioEl.onerror = null;
        audioEl.src = 'data:audio/wav;base64,UklGRigAAABXQVZFZm10IBIAAAABAAEARKwAAIhYAQACABAAAABkYXRhAgAAAAEA';
        await audioEl.play().catch(() => {});
        audioEl.pause();
        this.ttsAudioUnlocked = true;
      } catch (e) {}
    }

    try {
      const req = await this.api('chatty_api.php', {
        action: 'tts_request',
        chat_session_id: sessionId || '',
        text,
        voice: 'auto',
        model: 'auto',
        lang: this.lang || 'en'
      });
      if (this.ttsSeq !== mySeq) return;
      if (!req || req.error) throw new Error(req?.error || 'TTS failed');

      let audioUrl = req.audio_url || '';
      if (req.status === 'processing' && req.job_key) {
        const deadline = Date.now() + 65000;
        while (Date.now() < deadline) {
          if (this.ttsSeq !== mySeq) return;
          await new Promise(r => setTimeout(r, 1500));
          if (this.ttsSeq !== mySeq) return;
          const p = await this.api('chatty_api.php', { action: 'tts_poll', job_key: req.job_key }, 'GET');
          if (this.ttsSeq !== mySeq) return;
          if (!p || p.error) throw new Error(p?.error || 'TTS polling failed');
          if (p.status === 'done' && p.audio_url) {
            audioUrl = p.audio_url;
            break;
          }
          if (p.status === 'failed') {
            throw new Error(p.error || 'TTS generation failed');
          }
        }
      }
      if (!audioUrl) throw new Error('TTS timed out');
      if (this.ttsSeq !== mySeq) return;

      btn.disabled = false;
      btn.classList.remove('loading');
      btn.classList.add('playing');
      btn.innerHTML = `⏹ <span>${this.escapeHtml(this.t('tts_stop'))}</span>`;

      if (audioEl) {
        audioEl.onended = () => { if (this.ttsSeq === mySeq) this.stopTts(); };
        audioEl.onerror = () => { if (this.ttsSeq === mySeq) this.stopTts(); };
        audioEl.src = audioUrl;
        const bar = document.getElementById('stTtsBar');
        if (document.getElementById('studioHelperModal')?.classList.contains('open')) {
          this.refreshHelperPolli(false);
        }
        try {
          await audioEl.play();
        } catch (playErr) {
          if (this.ttsSeq !== mySeq) return;
          if (bar) bar.classList.add('open');
        }
      }
    } catch (e) {
      if (this.ttsSeq === mySeq) {
        this.stopTts();
        this.toast('TTS error: ' + e.message, 'error');
      }
    }
  },

  // ── Guided Helper Modal (🪄 Anime Style & 🔮 Story/Franchise Oracle) ───────
  async refreshHelperPolli(sync = false) {
    if (!this.helperSessionId) {
      this.renderHelperPolli(null);
      return;
    }
    try {
      const res = await this.api('chatty_api.php', {
        action: 'get_session_polli_requests',
        session_id: this.helperSessionId,
        sync: sync ? 1 : 0
      }, 'GET');
      if (res && res.success) {
        this.renderHelperPolli(res);
      }
    } catch (e) {}
  },

  async syncHelperPolliBilling(btnEl) {
    if (btnEl) { btnEl.disabled = true; btnEl.textContent = this.t('syncing'); }
    try {
      const res = await this.api('chatty_api.php', {
        action: 'sync_polli_usage',
        session_id: this.helperSessionId || ''
      });
      const sync = res?.sync || {};
      this.toast(sync.ok ? `Billing synced (${sync.matched_new || 0} matched)` : (sync.error || 'Sync finished'), sync.error ? 'error' : 'info');
      if (res?.breakdown) {
        this.lastHelperPolliSig = '';
        this.renderHelperPolli(res.breakdown);
      } else {
        await this.refreshHelperPolli(false);
      }
      this.refreshBalanceBanner();
    } catch (e) {
      this.toast('Sync failed: ' + e.message, 'error');
    } finally {
      if (btnEl) {
        btnEl.disabled = false;
        btnEl.innerHTML = `<i class="bi bi-arrow-clockwise"></i> <span>${this.escapeHtml(this.t('sync_billing'))}</span>`;
      }
    }
  },

  renderHelperPolli(polli) {
    const sumEl = document.getElementById('helperPolliSummary');
    const tblWrap = document.getElementById('helperPolliTableWrap');
    if (!sumEl || !tblWrap) return;

    const ps = polli?.run_summary || null;
    const reqs = Array.isArray(polli?.requests) ? polli.requests : [];
    const sig = ps ? JSON.stringify([ps.total_calls, ps.matched_calls, ps.total_cost_pollen, ps.total_tokens, ps.account_balance, reqs.length, reqs.map(r => r.cost_pollen)]) : 'empty';
    if (sig === this.lastHelperPolliSig) return;
    this.lastHelperPolliSig = sig;

    if (!ps || !ps.total_calls) {
      const ab = ps?.account_balance || {};
      const balStr = (ab.total !== null && ab.total !== undefined) ? ` · Bal: ${this.fmtPollen(ab.total)} P` : '';
      sumEl.innerHTML = `🌸 <span style="color:var(--text-dim);">Cost: — · 0 call(s)${this.escapeHtml(balStr)}</span>`;
      tblWrap.innerHTML = `<div style="font-size:0.66rem;color:var(--text-dim);padding:6px 2px;">No API calls recorded in this session yet.</div>`;
      return;
    }

    const costStr = (ps.matched_calls > 0 || ps.total_cost_pollen > 0)
      ? `<strong style="color:var(--green);">${this.fmtPollen(ps.total_cost_pollen)} P</strong>`
      : `<span style="color:var(--text-dim);">pending</span>`;
    const tkStr = ps.total_tokens > 0
      ? `${this.fmtTk(ps.prompt_tokens)}/${this.fmtTk(ps.completion_tokens)}`
      : '—';
    const ab = ps.account_balance || {};
    const balStr = (ab.total !== null && ab.total !== undefined)
      ? ` · Bal: <strong>${this.fmtPollen(ab.total)} P</strong>`
      : '';

    sumEl.innerHTML = `🌸 Cost: ${costStr} · ${tkStr} tok · ${ps.total_calls} call(s)${balStr}`;

    const prevScroll = tblWrap.scrollTop;
    tblWrap.innerHTML = `
      <table class="st-polli-tbl">
        <thead>
          <tr><th>Time</th><th>Ref</th><th>Type</th><th>Model</th><th>Tokens</th><th>Cost</th></tr>
        </thead>
        <tbody>
          ${reqs.map(rq => {
            const ref = rq.sub_ref || rq.module_key || 'chat';
            const tokCell = rq.total_tokens !== null
              ? `${this.fmtTk(rq.prompt_tokens || 0)}/${this.fmtTk(rq.completion_tokens || 0)}`
              : this.formatBytes(rq.resp_bytes || 0);
            const costCell = rq.cost_pollen !== null
              ? `${this.fmtPollen(rq.cost_pollen)} P`
              : (rq.status === 'error' ? 'err' : '—');
            const costClr = rq.cost_pollen !== null ? 'var(--green)' : (rq.status === 'error' ? 'var(--red)' : 'var(--text-dim)');
            return `
              <tr>
                <td>${this.escapeHtml(this.formatEvTime(rq.started_at_ms))}</td>
                <td><code>${this.escapeHtml(ref)}</code></td>
                <td>${this.escapeHtml(rq.media_type || 'text')}</td>
                <td>${this.escapeHtml(rq.model || rq.requested_model || '?')}</td>
                <td>${this.escapeHtml(tokCell)}</td>
                <td style="color:${costClr};">${this.escapeHtml(costCell)}</td>
              </tr>`;
          }).join('')}
        </tbody>
      </table>
    `;
    tblWrap.scrollTop = prevScroll;
  },

    getHelperSessionKind() {
    return this.helperPreset === 'franchise_oracle' ? 'studio_story' : 'studio_style';
  },

  getHelperGeneratorConfigId() {
    return this.helperPreset === 'franchise_oracle' ? 'studio_franchise_oracle_v1' : 'studio_style_mastermind_v1';
  },

  getHelperModelStorageKey(preset = null) {
    return 'sage_studio_helper_model_' + (preset || this.helperPreset || 'style_mastermind');
  },

  onHelperModelChange() {
    const sel = document.getElementById('helperModelSelect');
    if (!sel) return;
    this.helperSelectedModel = sel.value || '';
    try { localStorage.setItem(this.getHelperModelStorageKey(), this.helperSelectedModel); } catch (e) {}
    const disp = this.helperSelectedModel || `${this.t('helper_model_default')} (${this.selectedModel})`;
    this.toast(`Helper model: ${disp}`, 'info');
  },

  async openHelperModal(preset, targetFieldId, targetKey) {
    this.helperPreset = preset;
    this.helperTargetFieldId = targetFieldId;
    this.helperTargetKey = targetKey || (preset === 'franchise_oracle' ? 'story_idea' : 'style_vibe');
    this.helperLatestDraft = null;
    this.resetFeedState('helper');
    try { this.helperSelectedModel = localStorage.getItem(this.getHelperModelStorageKey(preset)) || ''; } catch (e) { this.helperSelectedModel = ''; }
    this.populateHelperModelSelect();

    const modal = document.getElementById('studioHelperModal');
    const titleEl = document.getElementById('helperModalTitle');
    const ta = document.getElementById('helperChatInput');
    if (titleEl) {
      titleEl.innerHTML = preset === 'franchise_oracle'
        ? `🔮 <span>${this.escapeHtml(this.t('helper_story_title'))}</span>`
        : `🪄 <span>${this.escapeHtml(this.t('helper_style_title'))}</span>`;
    }
    if (ta) {
      ta.placeholder = this.t(preset === 'franchise_oracle' ? 'helper_story_ph' : 'helper_style_ph');
    }
    if (modal) modal.classList.add('open');

    await this.loadHelperSessions();
    if (ta) ta.focus();
  },

  closeHelperModal() {
    this.stopTts();
    const modal = document.getElementById('studioHelperModal');
    if (modal) modal.classList.remove('open');
    if (this.helperPollTimer) {
      clearInterval(this.helperPollTimer);
      this.helperPollTimer = null;
    }
  },

  async loadHelperSessions() {
    const kind = this.getHelperSessionKind();
    const picker = document.getElementById('helperSessPicker');
    try {
      const res = await this.api('chatty_api.php', { action: 'list_chat_sessions', session_kind: kind, page: 1, limit: 20 }, 'GET');
      this.helperSessions = res.chat_sessions || [];
      if (picker) {
        if (this.helperSessions.length > 0) {
          picker.innerHTML = this.helperSessions.map(s => `<option value="${this.escapeHtml(s.id)}">${this.escapeHtml(s.title || 'Session')}</option>`).join('');
          this.helperSessionId = this.helperSessions[0].id;
          picker.value = this.helperSessionId;
          await this.loadHelperChat(this.helperSessionId);
        } else {
          this.newHelperChat(true);
        }
      }
    } catch (e) {
      this.newHelperChat(true);
    }
  },

  async onPickHelperChat() {
    const val = document.getElementById('helperSessPicker')?.value;
    if (val) {
      this.helperSessionId = val;
      this.resetFeedState('helper');
      await this.loadHelperChat(val);
    }
  },

  newHelperChat(silent = false) {
    if (this.helperPollTimer) { clearInterval(this.helperPollTimer); this.helperPollTimer = null; }
    this.helperIsGenerating = false;
    this.helperLatestDraft = null;
    this.resetFeedState('helper');
    this.helperSessionId = this.generateUUID();
    this.helperConversation = [];
    this.lastHelperPolliSig = '';
    this.renderHelperPolli(null);
    this.updateHelperSendButton();
    this.renderHelperFeed();
    const picker = document.getElementById('helperSessPicker');
    if (picker) {
      const opt = document.createElement('option');
      opt.value = this.helperSessionId;
      opt.textContent = this.helperPreset === 'franchise_oracle' ? 'New Story Session' : 'New Style Session';
      opt.selected = true;
      picker.prepend(opt);
    }
    if (!silent) this.toast(this.t('toast_new_chat'), 'info');
  },

  async loadHelperChat(sessId) {
    try {
      const res = await this.api('chatty_api.php', { action: 'load_chat', session_id: sessId, include_polli: 1 }, 'GET');
      if (this.helperSessionId !== sessId) return;
      if (res && res.error) console.error('loadHelperChat error:', res.error);
      this.helperConversation = Array.isArray(res?.conversation) ? res.conversation : [];
      this.helperIsGenerating = !!res?.is_generating;
      this.renderHelperFeed();
      this.updateHelperSendButton();
      try { this.refreshLatestHelperDraft(); } catch (e) { console.error(e); }
      try {
        if (res && res.polli) this.renderHelperPolli(res.polli);
        else this.refreshHelperPolli(false);
      } catch (e) { console.error(e); }
      if (this.helperIsGenerating && !this.helperPollTimer) {
        this.startHelperPoll();
      } else if (!this.helperIsGenerating && this.helperPollTimer) {
        clearInterval(this.helperPollTimer);
        this.helperPollTimer = null;
      }
    } catch (e) {
      console.error('loadHelperChat exception:', e);
    }
  },

  refreshLatestHelperDraft() {
    let latest = null;
    for (let i = this.helperConversation.length - 1; i >= 0; i--) {
      const m = this.helperConversation[i];
      if (m.role === 'tool') {
        const items = this.getInjectItemsFromMsg(m);
        if (items.length === 1 && items[0].value) {
          latest = items[0];
          break;
        }
        if (items.length > 1) {
          // Multiple choices presented; user should pick directly on the card
          latest = null;
          break;
        }
      }
    }
    this.helperLatestDraft = latest;
    const applyBtn = document.getElementById('helperApplyLatestBtn');
    if (applyBtn) applyBtn.style.display = latest ? 'inline-flex' : 'none';
  },

  buildHelperContextHint() {
    const snap = this.snapshotKickstarterValues();
    const v = snap.vals || {};
    const bits = [];
    if (v.episodes) {
      const epN = parseInt(v.episodes, 10) || 1;
      bits.push(epN <= 1 ? 'Format: One-Shot (1 episode)' : `Format: Season (${epN} episodes)`);
    }
    if (v.comic_language) bits.push(`Comic Language: ${v.comic_language}`);

    const styleVal = String(v.style_vibe || v.visual_style || v.style || '').trim();
    const storyVal = String(v.story_idea || v.premise || v.concept || v.story || '').trim();

    if (this.helperPreset === 'franchise_oracle' && styleVal) {
      bits.push(`Chosen Visual Style:\n${styleVal.slice(0, 1000)}`);
    }
    if (this.helperPreset === 'style_mastermind' && storyVal) {
      bits.push(`Current Story Idea (user's chosen/entered concept—use this to tailor visual style suggestions and preview scenes):\n${storyVal.slice(0, 2500)}`);
    }
    return bits.length ? (`Order Form Context:\n- ` + bits.join('\n- ')) : '';
  },

  useHelperQuickChip(encodedText) {
    const ta = document.getElementById('helperChatInput');
    if (!ta) return;
    ta.value = decodeURIComponent(encodedText);
    this.sendHelperChat();
  },

  onHelperKey(e) {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      this.handleHelperSendOrStop();
    }
  },

  handleHelperSendOrStop() {
    if (this.helperIsGenerating) this.stopHelperChat();
    else this.sendHelperChat();
  },

  async stopHelperChat() {
    try {
      await this.api('chatty_api.php', { action: 'stop_waiting', chat_session_id: this.helperSessionId });
      this.helperIsGenerating = false;
      if (this.helperPollTimer) { clearInterval(this.helperPollTimer); this.helperPollTimer = null; }
      this.updateHelperSendButton();
      this.toast(this.t('toast_stopped'), 'info');
    } catch (e) {}
  },

  async sendHelperChat() {
    const ta = document.getElementById('helperChatInput');
    if (!ta) return;
    const text = ta.value.trim();
    if (!text || this.helperIsGenerating) return;

    ta.value = '';
    ta.style.height = 'auto';
    if (!this.helperSessionId) this.helperSessionId = this.generateUUID();

    this.helperConversation.push({ role: 'user', content: text, id: 'temp_' + Date.now() });
    this.helperIsGenerating = true;
    this.lastHelperPolliSig = '';
    this.renderHelperPolli(null);
    this.updateHelperSendButton();
    this.renderHelperFeed();

    const sysParts = [this.assistantLangInstruction(), this.buildHelperContextHint()].filter(Boolean);

    try {
      const res = await this.api('chatty_api.php', {
        action: 'send_message',
        chat_session_id: this.helperSessionId,
        session_kind: this.getHelperSessionKind(),
        message: text,
        settings: {
          model: this.helperSelectedModel || this.selectedModel,
          fallback_model: this.selectedFallbackModel || (this.helperSelectedModel && this.helperSelectedModel !== this.selectedModel ? this.selectedModel : ''),
          system_prompt: sysParts.join('\n\n'),
          generator_config_id: this.getHelperGeneratorConfigId(),
          session_kind: this.getHelperSessionKind(),
          agent_mode: true,
          tool_protocol: 'auto',
          tool_profile: 'production',
          tool_loading: 'all',
          audience_level: 'creator',
          max_steps: 10,
          max_seconds: 240
        }
      });
      if (!res || res.error || res.ok === false) {
        throw new Error(res?.error || 'Failed to send');
      }
      this.startHelperPoll();
    } catch (e) {
      this.toast('Helper error: ' + e.message, 'error');
      this.helperIsGenerating = false;
      this.updateHelperSendButton();
    }
  },

  startHelperPoll() {
    if (this.helperPollTimer) clearInterval(this.helperPollTimer);
    this.helperPollTimer = setInterval(async () => {
      const sid = this.helperSessionId;
      if (!sid) return;
      try {
        const res = await this.api('chatty_api.php', { action: 'load_chat', session_id: sid, include_polli: 1 }, 'GET');
        if (this.helperSessionId !== sid) return;
        if (!res || res.ok === false || res.error) return;
        this.helperIsGenerating = !!res.is_generating;
        if (Array.isArray(res.conversation)) this.helperConversation = res.conversation;
        this.renderHelperFeed();
        this.updateHelperSendButton();
        try { this.refreshLatestHelperDraft(); } catch (e) { console.error(e); }
        try { if (res.polli) this.renderHelperPolli(res.polli); } catch (e) { console.error(e); }
        if (!this.helperIsGenerating) {
          clearInterval(this.helperPollTimer);
          this.helperPollTimer = null;
        }
      } catch (e) {
        clearInterval(this.helperPollTimer);
        this.helperPollTimer = null;
        this.helperIsGenerating = false;
        this.updateHelperSendButton();
      }
    }, 1500);
  },

  updateHelperSendButton() {
    const btn = document.getElementById('btnHelperSend');
    const icon = document.getElementById('helperSendIcon');
    if (!btn || !icon) return;
    if (this.helperIsGenerating) {
      btn.classList.add('stop');
      icon.className = 'bi bi-stop-fill';
    } else {
      btn.classList.remove('stop');
      icon.className = 'bi bi-send-fill';
    }
  },
    getStoryIdeaValue() {
    // 1. Direct ID lookups on Kickstarter textareas
    const directIds = ['ksField_story_idea', 'ksField_premise', 'ksField_concept', 'ksField_story'];
    for (const id of directIds) {
      const el = document.getElementById(id);
      if (el && typeof el.value === 'string' && el.value.trim() !== '') {
        return el.value.trim();
      }
    }
    // 2. Query selector on data-key attributes
    const byKey = document.querySelector('textarea[data-key="story_idea"], textarea[data-key="premise"], textarea[data-key="concept"], textarea[data-key="story"], [data-key="story_idea"]');
    if (byKey && typeof byKey.value === 'string' && byKey.value.trim() !== '') {
      return byKey.value.trim();
    }
    // 3. Textarea linked to the 🔮 story helper button
    const oracleBtn = document.querySelector('.f-helper-btn:not(.style)');
    if (oracleBtn) {
      const parentGroup = oracleBtn.closest('.f-group') || oracleBtn.closest('.st-card');
      const ta = parentGroup?.querySelector('textarea');
      if (ta && typeof ta.value === 'string' && ta.value.trim() !== '') {
        return ta.value.trim();
      }
    }
    // 4. Kickstarter snapshot fallback
    try {
      const snap = this.snapshotKickstarterValues?.() || {};
      const v = snap.vals || {};
      for (const k of ['story_idea', 'premise', 'concept', 'story']) {
        if (v[k] && String(v[k]).trim() !== '') return String(v[k]).trim();
      }
    } catch (e) {}
    return '';
  },

  renderHelperFeed() {
    const feed = document.getElementById('helperChatFeed');
    if (!feed) return;
    if (!this.helperConversation.length) {
      const isStory = (this.helperPreset === 'franchise_oracle');
      const storyVal = this.getStoryIdeaValue();
      const hasStoryIdea = !isStory && (storyVal.length > 0);

      const chips = (STUDIO_I18N[this.lang]?.[isStory ? 'helper_chips_story' : 'helper_chips_style'])
        || STUDIO_I18N.en[isStory ? 'helper_chips_story' : 'helper_chips_style'] || [];

      let storyHighlightHtml = '';
      if (hasStoryIdea) {
        const label = this.t('helper_chip_match_story') || '✨ Propose 3 visual styles tailored to my story idea';
        const promptText = this.t('helper_chip_match_story_prompt') || 'Please analyze my story idea above, propose 3 contrasting visual style directions tailored to its mood and world, and immediately generate preview images with studio_generate_style_previews so I can compare them in a live gallery!';
        const snippet = storyVal.length > 55 ? (storyVal.slice(0, 52) + '...') : storyVal;
        storyHighlightHtml = `
          <button type="button" class="st-quick-chip highlight" onclick="ST.useHelperQuickChip('${encodeURIComponent(promptText)}')">
            <span style="display:block;">${this.escapeHtml(label)}</span>
            <small style="display:block;font-size:0.65rem;opacity:0.85;margin-top:2px;font-weight:400;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">(${this.escapeHtml(snippet)})</small>
          </button>`;
      }

      feed.innerHTML = `
        <div class="st-card" style="max-width:620px;margin:18px auto;text-align:center;">
          <div style="font-size:30px;margin-bottom:6px;">${isStory ? '🔮' : '🪄'}</div>
          <div style="font-weight:700;font-size:1rem;color:var(--text-bright);">
            ${this.escapeHtml(this.t(isStory ? 'helper_story_title' : 'helper_style_title'))}
          </div>
          <p style="font-size:0.82rem;color:var(--text-dim);margin-top:6px;">
            ${this.escapeHtml(this.t(isStory ? 'helper_story_welcome' : 'helper_style_welcome'))}
          </p>
          <div class="st-quick-chips">
            ${storyHighlightHtml}
            ${chips.map(c => `<button type="button" class="st-quick-chip" onclick="ST.useHelperQuickChip('${encodeURIComponent(c)}')">${this.escapeHtml(c)}</button>`).join('')}
          </div>
        </div>`;
      return;
    }

    this.renderFeedIncremental(feed, this.helperConversation, {
      scope: 'helper',
      isGenerating: this.helperIsGenerating,
      autoLoadLatestGallery: true
    });
  },

  applyInjectedFromTool(msgIdx, cardIdx = 0) {
    const msg = this.helperConversation[msgIdx] || this.conversation[msgIdx];
    if (!msg) return;
    const items = this.getInjectItemsFromMsg(msg);
    const inj = items[cardIdx] || items[0];
    if (inj && inj.value) {
      this.injectValueIntoOrderForm(inj.value, inj.target_field);
    }
  },

  applyLatestHelperDraft() {
    if (this.helperLatestDraft && this.helperLatestDraft.value) {
      this.injectValueIntoOrderForm(this.helperLatestDraft.value, this.helperLatestDraft.target_field);
    }
  },

  applyMessageText(scope, msgIdx) {
    const conv = (scope === 'helper') ? this.helperConversation : this.conversation;
    const txt = String(conv[msgIdx]?.content || '').trim();
    if (!txt) return;
    this.injectValueIntoOrderForm(txt, this.helperTargetKey);
  },

  injectValueIntoOrderForm(val, targetFieldKey = null) {
    const targetEl = (this.helperTargetFieldId && document.getElementById(this.helperTargetFieldId))
      || (targetFieldKey ? document.getElementById(`ksField_${targetFieldKey}`) : null);
    if (!targetEl) {
      this.toast('Target order field not found', 'error');
      return;
    }
    targetEl.value = String(val).trim();
    targetEl.dispatchEvent(new Event('input'));
    this.closeHelperModal();
    targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    targetEl.focus();
    this.toast(this.t('helper_applied_toast'), 'info');
  },

    escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  },

  async init() {
    const t = localStorage.getItem('spw_theme');
    const btn = document.getElementById('btnTheme');
    if (btn) btn.textContent = t === 'light' ? '☀️' : '🌙';

    this.setLanguage(this.detectInitialLanguage(), false);

    await this.populateModelSelects();
    this.refreshBalanceBanner();
    await this.loadKickstarters();
    await this.refreshRuns();
    await this.loadChatState();

    setTimeout(() => this.checkUpdates(false), 4000);

    setInterval(() => {
      if (this.activeTab === 'progress' || this.runs.some(r => r.status === 'running')) {
        this.refreshRuns();
      }
    }, 2500);
  }
};

document.addEventListener('click', (e) => {
  const wrap = document.getElementById('stMenuWrap');
  if (wrap && !wrap.contains(e.target)) ST.closeMenu();
});
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') { ST.closeMenu(); ST.closeHelperModal(); ST.closeMiniGraphModal(); ST.closeContinuityGuideModal(); ST.resolveCreditModal(false); ST.closeUpdaterModal(); }
});
document.addEventListener('DOMContentLoaded', () => ST.init());
</script>

<?php //echo $eruda ?? ''; ?>

</body>
</html>
