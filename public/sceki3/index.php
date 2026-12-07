<?php
// public/sceki3/index.php
// Scene Kitchen v3 — Mobile-First KG + Continuity + AniVoc Studio
// Tuned for Android Chrome (initial-scale=0.8) & expands to 3-column on desktop.
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../env_locals.php';
require_once __DIR__ . '/ScekiSchema.php';
require_once __DIR__ . '/ScekiEngine.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }

ScekiSchema::ensure($pdo);

$generators = $pdo->query("SELECT id, title, model FROM generator_config WHERE active=1 ORDER BY list_order ASC, title ASC")->fetchAll(PDO::FETCH_ASSOC);
$kgCats     = $pdo->query("SELECT id, parent_id, name FROM kg_categories ORDER BY sort_order ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
$prefixes   = $pdo->query("SELECT DISTINCT SUBSTRING_INDEX(tag_name, '_', 1) AS prefix FROM continuity_entities WHERE active=1 AND tag_name LIKE '%\\_%' ORDER BY prefix ASC")->fetchAll(PDO::FETCH_COLUMN);
$anivocCats = $pdo->query("SELECT id, name, table_name FROM anivoc_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$sketchCats = $pdo->query("SELECT id, name FROM sketch_categories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$intGroups  = $pdo->query("SELECT DISTINCT interaction_group FROM interactions WHERE active=1 ORDER BY interaction_group ASC")->fetchAll(PDO::FETCH_COLUMN);

$styleTags  = $pdo->query("
    SELECT tag_name, canonical_name
    FROM continuity_entities
    WHERE active=1 AND (entity_type='style' OR UPPER(tag_name) LIKE '%\\_STYLE\\_%')
    ORDER BY tag_name ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en" data-theme="">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.8, viewport-fit=cover">
<title>Scene Kitchen v3 — KG Continuity Studio</title>

<script>
(function() {
    try {
        var t = localStorage.getItem('spw_theme');
        if (t) document.documentElement.setAttribute('data-theme', t);
    } catch(e) {}
})();
</script>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/photoswipe@5/dist/photoswipe.css" />
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<style>
:root {
    --bg:           #080b10;
    --surface:      #0e1319;
    --card:         #111820;
    --card-hover:   #151f2b;
    --border:       #1c2535;
    --border-glow:  #2a3a52;
    --text:         #c8d4e8;
    --text-dim:     #6d8099;
    --text-bright:  #eef4ff;
    --amber:        #f5a623;
    --amber-dim:    rgba(245,166,35,0.10);
    --amber-mid:    rgba(245,166,35,0.20);
    --green:        #22d3a0;
    --green-dim:    rgba(34,211,160,0.12);
    --red:          #f05060;
    --purple:       #a78bfa;
    --purple-dim:   rgba(167,139,250,0.14);
    --teal:         #14b8a6;
    --teal-dim:     rgba(20,184,166,0.14);
    --mono:         'Space Mono', monospace;
    --sans:         'Syne', system-ui, sans-serif;
    --radius:       7px;
    --radius-lg:    11px;
}

html[data-theme="light"] {
    --bg:           #f5f7fa;
    --surface:      #ebedf2;
    --card:         #ffffff;
    --card-hover:   #f1f5f9;
    --border:       #cfd7e2;
    --border-glow:  #94a3b8;
    --text:         #1e293b;
    --text-dim:     #64748b;
    --text-bright:  #020617;
    --amber:        #d97706;
    --amber-dim:    rgba(217,119,6,0.09);
    --amber-mid:    rgba(217,119,6,0.18);
    --green:        #059669;
    --green-dim:    rgba(5,150,105,0.12);
    --red:          #dc2626;
    --purple:       #7c3aed;
    --purple-dim:   rgba(124,58,237,0.11);
    --teal:         #0d9488;
    --teal-dim:     rgba(13,148,136,0.11);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
    height: 100%; background: var(--bg); color: var(--text);
    font-family: var(--sans); font-size: 15px; overflow: hidden;
    -webkit-tap-highlight-color: transparent;
}
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 3px; }

/* ══════════════════════════════════════════════════
   MOBILE-FIRST APP SHELL
══════════════════════════════════════════════════ */
.s3-app {
    display: flex; flex-direction: column;
    height: 100vh; height: 100dvh; overflow: hidden;
}

/* Header */
.s3-header {
    flex-shrink: 0; height: 54px;
    background: var(--surface); border-bottom: 1px solid var(--border);
    display: flex; align-items: center; padding: 0 10px; gap: 8px;
}
.s3-logo {
    display: flex; align-items: center; gap: 6px;
    font-family: var(--mono); font-size: 0.8rem; font-weight: 700;
    color: var(--amber); letter-spacing: 1px; white-space: nowrap; flex-shrink: 0;
}
.s3-logo-badge {
    font-size: 0.62rem; padding: 2px 6px; border-radius: 4px;
    background: var(--purple-dim); color: var(--purple); border: 1px solid rgba(167,139,250,0.35);
}
.s3-header-actions {
    flex: 1; display: flex; align-items: center; justify-content: flex-end;
    gap: 6px; overflow-x: auto; scrollbar-width: none;
}
.s3-header-actions::-webkit-scrollbar { display: none; }

.s3-hbtn {
    flex-shrink: 0; min-height: 36px; padding: 6px 10px; border-radius: var(--radius);
    border: 1px solid var(--border); background: var(--card);
    color: var(--text-dim); font-family: var(--mono); font-size: 0.72rem; font-weight: 700;
    cursor: pointer; display: inline-flex; align-items: center; gap: 5px;
    white-space: nowrap;
}
.s3-hbtn:hover { border-color: var(--amber); color: var(--amber); }
.s3-hbtn.purple { border-color: rgba(167,139,250,0.45); color: var(--purple); background: var(--purple-dim); }
.s3-hbtn .hbtn-txt { display: none; }

/* Body: mobile stacks one active workspace at a time */
.s3-body {
    flex: 1; min-height: 0; display: flex; flex-direction: column; overflow: hidden;
}

.s3-left, .s3-center, .s3-right {
    display: none; flex: 1; min-height: 0; flex-direction: column; overflow: hidden;
}
.s3-left.mob-active,
.s3-center.mob-active,
.s3-right.mob-active {
    display: flex;
}

/* Mobile Bottom Nav */
.s3-mob-nav {
    flex-shrink: 0;
    background: var(--surface); border-top: 1px solid var(--border);
    display: grid; grid-template-columns: repeat(3, 1fr);
    padding: 4px 6px calc(4px + env(safe-area-inset-bottom));
    gap: 6px;
}
.s3-mob-btn {
    min-height: 46px; border: 1px solid transparent; border-radius: var(--radius);
    background: transparent; color: var(--text-dim);
    font-family: var(--mono); font-size: 0.7rem; font-weight: 700;
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
    cursor: pointer; position: relative;
}
.s3-mob-btn i { font-size: 1.05rem; }
.s3-mob-btn.active {
    background: var(--amber-dim); border-color: rgba(245,166,35,0.4); color: var(--amber);
}
.mob-badge {
    position: absolute; top: 4px; right: 18%;
    min-width: 18px; height: 18px; padding: 0 5px; border-radius: 99px;
    background: var(--purple); color: #fff; font-size: 0.62rem; line-height: 18px; text-align: center;
}
.mob-badge.empty { display: none; }

/* ── PALETTE (LEFT) ── */
.s3-left { background: var(--surface); }
.s3-mode-tabs {
    display: grid; grid-template-columns: 1fr 1fr;
    border-bottom: 1px solid var(--border); background: var(--card); flex-shrink: 0;
}
.s3-mtab {
    padding: 11px 8px; text-align: center;
    font-family: var(--mono); font-size: 0.72rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: 0.5px;
    color: var(--text-dim); cursor: pointer; border-bottom: 2px solid transparent;
}
.s3-mtab.active { color: var(--amber); border-bottom-color: var(--amber); background: var(--amber-dim); }

.s3-left-pane { flex: 1; display: none; flex-direction: column; overflow: hidden; min-height: 0; }
.s3-left-pane.active { display: flex; }

.s3-filter-bar {
    padding: 9px; border-bottom: 1px solid var(--border);
    display: flex; flex-direction: column; gap: 7px; flex-shrink: 0;
}
.s3-input, .s3-select {
    width: 100%; min-height: 38px; padding: 7px 10px;
    background: var(--bg); border: 1px solid var(--border);
    border-radius: var(--radius); color: var(--text);
    font-family: var(--mono); font-size: 14px; outline: none;
}
.s3-input:focus, .s3-select:focus { border-color: var(--amber); }

.s3-type-chips {
    display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; padding: 2px 0;
}
.s3-type-chips::-webkit-scrollbar { display: none; }
.s3-tchip {
    flex-shrink: 0; min-height: 30px; padding: 4px 10px; border-radius: 14px;
    border: 1px solid var(--border); background: var(--card);
    color: var(--text-dim); font-family: var(--mono); font-size: 0.68rem; font-weight: 700;
    cursor: pointer; text-transform: uppercase;
}
.s3-tchip.active { border-color: var(--purple); color: var(--purple); background: var(--purple-dim); }

.s3-scroll-list {
    flex: 1; overflow-y: auto; padding: 9px; display: flex; flex-direction: column; gap: 7px;
    -webkit-overflow-scrolling: touch;
}
.s3-cat-header {
    font-family: var(--mono); font-size: 0.68rem; font-weight: 700;
    color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.8px;
    padding: 8px 4px 3px; display: flex; align-items: center; gap: 6px;
}
.s3-cat-header::after { content: ''; flex: 1; height: 1px; background: var(--border); }

.kg-card {
    background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 8px 9px; display: flex; align-items: center; gap: 9px;
}
.kg-card.in-scene { border-color: var(--amber); background: var(--amber-dim); }
.kg-thumb {
    width: 38px; height: 38px; border-radius: 6px; flex-shrink: 0;
    background: var(--bg); border: 1px solid var(--border);
    display: flex; align-items: center; justify-content: center; overflow: hidden; font-size: 16px;
}
.kg-thumb a.s3-pswp-item { display: block; width: 100%; height: 100%; }
.kg-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.kg-thumb-col { display: flex; flex-direction: column; align-items: center; gap: 3px; flex-shrink: 0; }
.kg-cycle-row { display: flex; align-items: center; gap: 3px; }
.kg-cycle-btn {
    width: 18px; height: 16px; padding: 0; border-radius: 3px;
    border: 1px solid var(--border); background: var(--bg); color: var(--text-dim);
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 10px; cursor: pointer; line-height: 1;
}
.kg-cycle-btn:hover { border-color: var(--teal); color: var(--teal); }
.pswp { z-index: 400000 !important; }
.kg-card-info { flex: 1; min-width: 0; }
.kg-card-name {
    font-size: 0.84rem; font-weight: 700; color: var(--text-bright);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.kg-card-sub { display: flex; align-items: center; gap: 5px; margin-top: 3px; flex-wrap: wrap; }
.tag-pill {
    font-family: var(--mono); font-size: 0.64rem; font-weight: 700;
    padding: 2px 6px; border-radius: 4px;
    background: var(--teal-dim); color: var(--teal); border: 1px solid rgba(20,184,166,0.35);
}
.tag-pill.unmapped {
    background: transparent; color: var(--text-dim); border-style: dashed; border-color: var(--border-glow); cursor: pointer;
}
.kg-card-btns { display: flex; gap: 6px; flex-shrink: 0; }
.mini-icon-btn {
    width: 34px; height: 34px; border-radius: 6px;
    border: 1px solid var(--border); background: var(--bg); color: var(--text-dim);
    display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 14px;
}
.mini-icon-btn:hover { border-color: var(--purple); color: var(--purple); }
.mini-icon-btn.add { border-color: rgba(245,166,35,0.45); color: var(--amber); }

.vocab-grid {
    flex: 1; overflow-y: auto; padding: 9px;
    display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; align-content: start;
    -webkit-overflow-scrolling: touch;
}
.vocab-card {
    background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 10px; display: flex; flex-direction: column; gap: 5px; min-height: 86px;
    cursor: pointer;
}
.vocab-card.in-scene { border-color: var(--amber); background: var(--amber-dim); }
.vocab-title { font-size: 0.78rem; font-weight: 700; color: var(--text-bright); line-height: 1.25; }
.vocab-meta { font-family: var(--mono); font-size: 0.64rem; color: var(--text-dim); overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.vocab-top { display: flex; align-items: center; justify-content: space-between; gap: 4px; }
.vocab-edit-btn {
    width: 24px; height: 24px; border-radius: 4px; border: 1px solid var(--border);
    background: var(--bg); color: var(--text-dim); display: inline-flex;
    align-items: center; justify-content: center; font-size: 11px; cursor: pointer;
}
.vocab-edit-btn:hover { border-color: var(--amber); color: var(--amber); }
.vocab-tag-row { display: flex; flex-wrap: wrap; gap: 3px; margin-top: auto; padding-top: 2px; }
.vtag-pill {
    font-family: var(--mono); font-size: 0.56rem; font-weight: 700;
    padding: 1px 5px; border-radius: 4px; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    background: var(--teal-dim); color: var(--teal); border: 1px solid rgba(20,184,166,0.35);
}
.kgf-dot {
    width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0;
    background: var(--border-glow); display: inline-block;
}
.kgf-dot.active { background: var(--amber); box-shadow: 0 0 6px var(--amber); }
.kgf-tree-actions {
    display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
    padding: 4px 2px; font-family: var(--mono); font-size: 0.68rem;
}
.kgf-link-btn {
    background: none; border: none; color: var(--teal);
    font-family: var(--mono); font-size: 0.7rem; font-weight: 700; cursor: pointer; padding: 2px 4px;
}
.kgf-link-btn.danger { color: var(--red); }
.kgf-tree-wrap {
    background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius);
    overflow-y: auto; max-height: 52dvh; min-height: 160px; padding: 6px 0;
    -webkit-overflow-scrolling: touch;
}
.kgf-tree-node {
    display: flex; align-items: center; gap: 7px;
    padding: 6px 10px; cursor: pointer; user-select: none;
    font-size: 0.82rem; border-radius: 4px; margin: 1px 4px;
}
.kgf-tree-node:hover { background: var(--purple-dim); }
.kgf-tree-node input[type=checkbox] {
    width: 16px; height: 16px; accent-color: var(--amber); cursor: pointer; flex-shrink: 0; margin: 0;
}
.kgf-tree-node input[type=checkbox]:indeterminate { opacity: 0.75; }
.kgf-node-toggle {
    width: 20px; height: 20px; display: inline-flex; align-items: center; justify-content: center;
    flex-shrink: 0; font-size: 0.68rem; color: var(--text-dim); cursor: pointer;
    border-radius: 4px; transition: transform 0.15s;
}
.kgf-node-toggle.open { transform: rotate(90deg); }
.kgf-node-label { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.kgf-tree-node.is-folder > .kgf-node-label { font-weight: 700; color: var(--text-bright); }
.kgf-tree-node.is-node > .kgf-node-label { color: var(--text); }
.kgf-tree-node.is-selected {
    background: var(--purple-dim);
    border: 1px solid rgba(167,139,250,0.45);
}
.kgf-tree-node input[type=radio] {
    width: 15px; height: 15px; accent-color: var(--purple); cursor: pointer; flex-shrink: 0; margin: 0;
}
.kgf-tree-children { display: none; }
.kgf-tree-children.open { display: block; }
.vtag-pill.ov {
    background: var(--amber-dim); color: var(--amber); border-color: rgba(245,166,35,0.45);
}

/* ── FORGE (CENTER) ── */
.s3-center { background: var(--bg); }
.forge-scroll {
    flex: 1; overflow-y: auto; padding: 10px; display: flex; flex-direction: column; gap: 10px;
    -webkit-overflow-scrolling: touch;
}
.forge-card {
    background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg);
    padding: 11px; display: flex; flex-direction: column; gap: 8px;
}
.forge-sec-title {
    font-family: var(--mono); font-size: 0.68rem; font-weight: 700;
    color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.8px;
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
}
.meta-row { display: grid; grid-template-columns: 1fr; gap: 8px; }

.endurant-tray { display: flex; flex-direction: column; gap: 7px; }
.endurant-row {
    background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 9px; display: flex; flex-direction: column; gap: 7px;
}
.endurant-top { display: flex; align-items: center; gap: 8px; }
.endurant-override { display: flex; gap: 8px; align-items: center; }
.endurant-override input[type=text] {
    flex: 1; min-width: 0; min-height: 34px; padding: 5px 8px; background: var(--bg);
    border: 1px solid var(--border); border-radius: 5px; color: var(--text);
    font-family: var(--mono); font-size: 13px;
}
.endurant-override label {
    font-family: var(--mono); font-size: 0.68rem; color: var(--text-dim);
    display: flex; align-items: center; gap: 5px; white-space: nowrap; cursor: pointer;
}

.edge-list { display: flex; flex-wrap: wrap; gap: 6px; }
.edge-pill {
    font-family: var(--mono); font-size: 0.68rem; padding: 5px 10px; border-radius: 16px;
    border: 1px solid var(--purple); background: var(--purple-dim); color: var(--text);
    display: inline-flex; align-items: center; gap: 5px; cursor: pointer;
}
.edge-pill.disabled { opacity: 0.45; border-color: var(--border); background: transparent; }

.chip-wrap {
    display: flex; flex-wrap: wrap; gap: 6px; min-height: 46px;
    border: 1px dashed var(--border); border-radius: var(--radius); padding: 8px; align-content: flex-start;
}
.s3-chip {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 5px 10px; border-radius: 18px; background: var(--card); border: 1px solid var(--border);
    font-family: var(--mono); font-size: 0.72rem; color: var(--text);
}
.s3-chip .rm { color: var(--text-dim); cursor: pointer; font-size: 14px; padding: 0 2px; }
.style-chip-wrap {
    display: flex; flex-wrap: wrap; gap: 6px; margin-top: 2px;
}
.s3-style-chip {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 4px 10px; border-radius: 16px;
    background: var(--purple-dim); border: 1px solid rgba(167,139,250,0.45);
    color: var(--purple); font-family: var(--mono); font-size: 0.7rem; font-weight: 700;
}
.s3-style-chip .rm { color: var(--text-dim); cursor: pointer; font-size: 14px; }
.s3-style-chip .rm:hover { color: var(--red); }
.style-warn-badge {
    font-family: var(--mono); font-size: 0.65rem; color: var(--amber);
    background: var(--amber-dim); border: 1px solid rgba(245,166,35,0.4);
    border-radius: var(--radius); padding: 4px 8px;
}

.forge-footer {
    flex-shrink: 0; padding: 9px 10px; border-top: 1px solid var(--border);
    background: var(--surface); display: flex; flex-direction: column; gap: 8px;
}
.forge-toggles {
    display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
}
.chk-label {
    font-family: var(--mono); font-size: 0.7rem; color: var(--text-dim);
    display: inline-flex; align-items: center; gap: 6px; cursor: pointer;
}
.chk-label input { width: 16px; height: 16px; }
.cook-btn {
    width: 100%; min-height: 42px; padding: 10px 18px; border-radius: var(--radius); border: none;
    background: var(--amber); color: #000;
    font-family: var(--mono); font-size: 0.82rem; font-weight: 700; text-transform: uppercase;
    cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
}
.cook-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* ── OUTPUT & HISTORY (RIGHT) ── */
.s3-right { background: var(--surface); }
.right-tabs {
    display: grid; grid-template-columns: 1fr 1fr; border-bottom: 1px solid var(--border); background: var(--card); flex-shrink: 0;
}
.rtab {
    padding: 11px 6px; text-align: center;
    font-family: var(--mono); font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
    color: var(--text-dim); cursor: pointer; border-bottom: 2px solid transparent;
}
.rtab.active { color: var(--teal); border-bottom-color: var(--teal); }
.rpane { flex: 1; display: none; flex-direction: column; overflow-y: auto; padding: 11px; gap: 10px; -webkit-overflow-scrolling: touch; }
.rpane.active { display: flex; }

.code-box {
    width: 100%; min-height: 130px; resize: vertical;
    background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius);
    color: var(--text); font-family: var(--mono); font-size: 14px; line-height: 1.5; padding: 10px;
}
.code-box:focus { outline: none; border-color: var(--teal); }

.hist-item {
    background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 10px; cursor: pointer; display: flex; flex-direction: column; gap: 4px;
}

/* ── MODALS & TOASTS ── */
.forge-modal-overlay {
    position: fixed; inset: 0; z-index: 10000;
    background: rgba(0,0,0,0.82); backdrop-filter: blur(3px);
    display: none; align-items: center; justify-content: center; padding: 10px;
}
.forge-modal-overlay.open { display: flex; }
.forge-modal {
    background: var(--surface); border: 1px solid var(--border-glow);
    border-radius: var(--radius-lg); width: 100%; max-width: 520px;
    display: flex; flex-direction: column; overflow: hidden;
    box-shadow: 0 20px 60px rgba(0,0,0,0.65);
}
.forge-modal-header {
    padding: 12px 14px; border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center;
}
.forge-modal-title { font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--amber); text-transform: uppercase; }
.forge-modal-close {
    width: 32px; height: 32px; border-radius: 5px; border: 1px solid var(--border);
    background: transparent; color: var(--text-dim); cursor: pointer; font-size: 16px;
}
.forge-modal-body { padding: 14px; overflow-y: auto; max-height: 75dvh; display: flex; flex-direction: column; gap: 10px; }
.forge-modal-footer { padding: 10px 14px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 8px; }

.forge-toasts { position: fixed; bottom: 64px; right: 12px; left: 12px; z-index: 99999; display: flex; flex-direction: column; align-items: flex-end; gap: 6px; pointer-events: none; }
.forge-toast {
    padding: 10px 14px; background: var(--card); border: 1px solid var(--border);
    border-radius: var(--radius); font-family: var(--mono); font-size: 0.76rem; color: var(--text);
    box-shadow: 0 4px 18px rgba(0,0,0,0.5); cursor: pointer; pointer-events: auto; max-width: 100%;
}
.forge-toast.success { border-color: var(--green); }
.forge-toast.error { border-color: var(--red); color: var(--red); }

/* ══════════════════════════════════════════════════
   TABLET & DESKTOP ENHANCEMENT (>= 960px)
══════════════════════════════════════════════════ */
@media (min-width: 600px) {
    .s3-hbtn .hbtn-txt { display: inline; }
    .meta-row { grid-template-columns: 1.4fr 1fr 1.2fr; }
    .forge-footer { flex-direction: row; align-items: center; }
    .cook-btn { width: auto; }
}

@media (min-width: 960px) {
    .s3-mob-nav { display: none; }
    .s3-body {
        display: grid;
        grid-template-columns: 320px 1fr 340px;
    }
    .s3-left, .s3-center, .s3-right {
        display: flex !important;
        flex-direction: column;
    }
    .s3-left { border-right: 1px solid var(--border); }
    .s3-right { border-left: 1px solid var(--border); }
    .forge-toasts { bottom: 18px; left: auto; right: 18px; }
}
</style>
</head>
<body>

<div class="s3-app">
    <header class="s3-header">
        <div class="s3-logo">
            <span>🍳 SCEKI</span>
            <span class="s3-logo-badge">v3 • KG</span>
        </div>
        <div class="s3-header-actions">
            <button class="s3-hbtn purple" onclick="Sceki3.openBridgeModal()" title="KG ↔ Continuity Bridge">
                <i class="bi bi-arrow-left-right"></i><span class="hbtn-txt">Bridge</span>
            </button>
            <button class="s3-hbtn" style="border-color:rgba(20,184,166,0.45); color:var(--teal); background:var(--teal-dim);" onclick="Sceki3.openAlmanacModal()" title="Vocab Continuity Sync & Writers' Room Almanac">
                <i class="bi bi-book"></i><span class="hbtn-txt">Almanac</span>
            </button>
            <button class="s3-hbtn" onclick="Sceki3.randomRecipe()" title="Random Scene">
                <i class="bi bi-dice-5"></i><span class="hbtn-txt">Random</span>
            </button>
            <button class="s3-hbtn" onclick="Sceki3.openSaveRecipe()" title="Save Recipe">
                <i class="bi bi-bookmark"></i><span class="hbtn-txt">Save</span>
            </button>
            <button class="s3-hbtn" onclick="Sceki3.openLoadRecipe()" title="Load Recipe">
                <i class="bi bi-folder2-open"></i><span class="hbtn-txt">Load</span>
            </button>
            <button class="s3-hbtn" onclick="Forge.openModal('configModal')" title="Settings">
                <i class="bi bi-gear"></i>
            </button>
            <button class="s3-hbtn" onclick="Forge.toggleTheme()" title="Theme">
                <i class="bi bi-circle-half"></i>
            </button>
        </div>
    </header>

    <div class="s3-body">
        <!-- ═══ PALETTE (LEFT) ═══ -->
        <aside class="s3-left mob-active" id="mobPaneLeft">
            <div class="s3-mode-tabs">
                <div class="s3-mtab active" data-pane="kgPane">🌳 KG Endurants</div>
                <div class="s3-mtab" data-pane="vocabPane">🎬 Directing & AniVoc</div>
            </div>

            <!-- KG ENDURANTS -->
            <div class="s3-left-pane active" id="kgPane">
                <div class="s3-filter-bar">
                    <div style="display:flex; gap:6px; align-items:center;">
                        <button type="button" class="s3-hbtn" id="btnOpenKgFilter" style="flex:1; min-height:38px; justify-content:space-between;" onclick="Sceki3.openKgFilterModal()">
                            <span style="display:flex; align-items:center; gap:7px; min-width:0;">
                                <span class="kgf-dot" id="kgFilterDot"></span>
                                <span id="kgFilterBtnText" style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">KG Filter: All Nodes</span>
                            </span>
                            <i class="bi bi-funnel"></i>
                        </button>
                        <button type="button" class="mini-icon-btn" id="btnClearKgFilter" title="Reset Filter to All Nodes" style="display:none; width:38px; height:38px;" onclick="Sceki3.clearKgFilter()">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <input type="text" class="s3-input" id="kgSearch" placeholder="Search KG nodes or {TAGS}…">
                    <div class="s3-type-chips" id="kgTypeChips">
                        <button class="s3-tchip active" data-type="">All</button>
                        <button class="s3-tchip" data-type="character">Char</button>
                        <button class="s3-tchip" data-type="location">Loc</button>
                        <button class="s3-tchip" data-type="style">Style</button>
                        <button class="s3-tchip" data-type="artifact">Artifact</button>
                        <button class="s3-tchip" data-type="vehicle">Vehicle</button>
                        <button class="s3-tchip" data-type="concept">Concept</button>
                    </div>
                </div>
                <div class="s3-scroll-list" id="kgNodeList">
                    <div style="padding:20px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">Loading KG…</div>
                </div>
            </div>

            <!-- DIRECTING & ANIVOC -->
            <div class="s3-left-pane" id="vocabPane">
                <div class="s3-filter-bar">
                    <select class="s3-select" id="vocabSourceSelect">
                        <optgroup label="Core Directing">
                            <option value="sketch_templates">🎬 Sketch Templates</option>
                            <option value="interactions">🤝 Interactions</option>
                            <option value="camera_angles">📷 Camera Angles</option>
                            <option value="camera_perspectives">🔭 Camera Perspectives</option>
                            <option value="style_tags">🖌️ Continuity Style Tags</option>
                            <option value="style_profiles">🎨 Legacy Style Profiles</option>
                        </optgroup>
                        <optgroup label="AniVoc Cinematography">
                            <?php foreach ($anivocCats as $ac): ?>
                                <option value="<?= htmlspecialchars($ac['table_name']) ?>">📘 <?= htmlspecialchars($ac['name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>

                    <select class="s3-select" id="vocabTemplateCat" style="display:block;">
                        <option value="">All Template Categories</option>
                        <?php foreach ($sketchCats as $sc): ?>
                            <option value="<?= (int)$sc['id'] ?>"><?= htmlspecialchars($sc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="s3-select" id="vocabIntGroup" style="display:none;">
                        <option value="">All Interaction Groups</option>
                        <?php foreach ($intGroups as $g): ?>
                            <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <input type="text" class="s3-input" id="vocabSearch" placeholder="Filter vocabulary…">
                </div>
                <div class="vocab-grid" id="vocabGrid"></div>
            </div>
        </aside>

        <!-- ═══ FORGE (CENTER) ═══ -->
        <main class="s3-center" id="mobPaneCenter">
            <div class="forge-scroll">
                <div class="forge-card">
                    <div class="forge-sec-title">
                        <span><i class="bi bi-sliders"></i> Scene Contract</span>
                        <button class="s3-hbtn" style="min-height:28px; padding:3px 9px; font-size:0.65rem;" onclick="Sceki3.clearAll()">
                            <i class="bi bi-trash"></i> Clear
                        </button>
                    </div>
                    <div class="meta-row">
                        <input type="text" class="s3-input" id="sceneNameInput" placeholder="Sketch name (auto if blank)">
                        <div style="display:flex; flex-direction:column; gap:5px;">
                            <select class="s3-select" id="panelCountSelect">
                                <option value="">Panel Format: Auto</option>
                                <option value="1-panel single splash illustration">1-Panel Splash</option>
                                <option value="2-panel comic page">2-Panel Page</option>
                                <option value="3-panel comic page">3-Panel Page</option>
                                <option value="4-panel dynamic comic page">4-Panel Page</option>
                                <option value="5-panel comic page">5-Panel Page</option>
                                <option value="6-panel comic page">6-Panel Page (Standard)</option>
                                <option value="7-panel comic page">7-Panel Page</option>
                                <option value="8-panel comic page">8-Panel Page</option>
                                <option value="9-panel dynamic comic grid">9-Panel Grid</option>
                                <option value="10-panel action-crammed comic page">10-Panel Action-Crammed</option>
                                <option value="12-panel rapid montage comic page">12-Panel Rapid Montage</option>
                                <option value="Hand-inked comic cover art">Comic Cover Art</option>
                                <option value="__custom__">Custom panel format…</option>
                            </select>
                            <input type="text" class="s3-input" id="panelCountCustom" style="display:none; min-height:32px; padding:4px 8px;" placeholder="e.g. 14-panel double-page spread">
                        </div>
                        <select class="s3-select" id="styleTagPicker">
                            <option value="">+ Add Continuity Style {TAG}…</option>
                            <?php foreach ($styleTags as $st): ?>
                                <option value="<?= htmlspecialchars(strtoupper($st['tag_name'])) ?>">
                                    {<?= htmlspecialchars(strtoupper($st['tag_name'])) ?>}<?= $st['canonical_name'] ? ' — ' . htmlspecialchars($st['canonical_name']) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="selectedStyleTags" class="style-chip-wrap"></div>
                    <div id="styleValveWarn" class="style-warn-badge" style="display:none;">
                        ⚠ DISTORTION replaces BASE per Production Bible — consider removing BASE.
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; margin-top:4px; flex-wrap:wrap;">
                        <label style="font-family:var(--mono); font-size:0.66rem; color:var(--text-dim); white-space:nowrap;">
                            AUTO-TAG TERRITORY:
                        </label>
                        <input type="text" class="s3-input" id="contractPrefixInput" list="prefixDatalist"
                               style="width:120px; min-height:32px; padding:4px 8px; text-transform:uppercase;"
                               placeholder="e.g. SC0" value="KG">
                        <datalist id="prefixDatalist">
                            <?php foreach ($prefixes as $p): ?>
                                <option value="<?= htmlspecialchars($p) ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <span style="font-family:var(--mono); font-size:0.62rem; color:var(--text-dim);">
                            Unmapped nodes auto-tag as {PREFIX_NAME}
                        </span>
                    </div>
                </div>

                <div class="forge-card">
                    <div class="forge-sec-title">
                        <span><i class="bi bi-people-fill"></i> KG Endurants & {TAGS}</span>
                        <span id="endurantCount" style="color:var(--amber);">0</span>
                    </div>
                    <div class="endurant-tray" id="endurantTray">
                        <div style="font-family:var(--mono); font-size:0.72rem; color:var(--text-dim); padding:12px; border:1px dashed var(--border); border-radius:var(--radius); text-align:center;">
                            Tap + on KG Endurants in Palette to add cast, locations, or objects.
                        </div>
                    </div>

                    <div id="edgesWrap" style="display:none; margin-top:4px;">
                        <div class="forge-sec-title" style="margin-bottom:6px;">
                            <span><i class="bi bi-share"></i> KG Relationships (tap to toggle)</span>
                        </div>
                        <div class="edge-list" id="edgeList"></div>
                    </div>
                </div>

                <div class="forge-card">
                    <div class="forge-sec-title">
                        <span><i class="bi bi-film"></i> Directing, Camera & AniVoc</span>
                        <span id="vocabCount" style="color:var(--amber);">0</span>
                    </div>
                    <div class="chip-wrap" id="vocabTray">
                        <span style="font-family:var(--mono); font-size:0.72rem; color:var(--text-dim);">Tap cards in Directing & AniVoc to add…</span>
                    </div>
                </div>

                <div class="forge-card">
                    <div class="forge-sec-title">
                        <span><i class="bi bi-chat-quote"></i> Chef's Notes & Dialogue Beats</span>
                    </div>
                    <textarea class="code-box" id="chefNotes" style="min-height:90px;" placeholder='Describe beats, dialogue lines (e.g. "We move at dawn."), or instructions…'></textarea>
                </div>
            </div>

            <div class="forge-footer">
                <div class="forge-toggles">
                    <label class="chk-label">
                        <input type="checkbox" id="chkLinkToKg" style="accent-color:var(--purple);"> Link → KG
                    </label>
                    <label class="chk-label">
                        <input type="checkbox" id="chkInheritFrames" checked style="accent-color:var(--teal);"> Inherit Source Frames
                    </label>
                    <label class="chk-label">
                        <input type="checkbox" id="chkAutoBind" checked style="accent-color:var(--amber);"> Auto-Bind {TAG}
                    </label>
                </div>
                <div style="flex:1;"></div>
                <button class="cook-btn" id="btnCook" onclick="Sceki3.cook()">
                    <i class="bi bi-fire"></i> Cook Continuity Scene
                </button>
            </div>
        </main>

        <!-- ═══ OUTPUT & HISTORY (RIGHT) ═══ -->
        <aside class="s3-right" id="mobPaneRight">
            <div class="right-tabs">
                <div class="rtab active" data-rpane="inspectorPane">📜 Raw & Expanded</div>
                <div class="rtab" data-rpane="historyPane">🕒 History</div>
            </div>

            <div class="rpane active" id="inspectorPane">
                <div class="forge-sec-title">
                    <span>Raw Continuity Prompt ({TAGS})</span>
                    <span id="activeSketchBadge" style="color:var(--amber);">—</span>
                </div>
                <textarea class="code-box" id="outRaw" placeholder="Cooked prompt with {TAGS} appears here…"></textarea>

                <div style="display:flex; gap:8px;">
                    <button class="s3-hbtn" style="flex:1; justify-content:center;" onclick="Sceki3.reExpandPreview()">
                        <i class="bi bi-magic"></i> Preview Expand
                    </button>
                    <button class="s3-hbtn" style="flex:1; justify-content:center;" onclick="Sceki3.saveEditedSketch()">
                        <i class="bi bi-save"></i> Update Sketch
                    </button>
                </div>

                <div class="forge-sec-title" style="margin-top:4px;">
                    <span>Expanded Production Prompt</span>
                </div>
                <textarea class="code-box" id="outExpanded" readonly placeholder="Expanded description ready for map runs…"></textarea>

                <button class="s3-hbtn purple" style="width:100%; justify-content:center;" onclick="Sceki3.exportContinuityJson()">
                    <i class="bi bi-braces"></i> Export Continuity JSON
                </button>
            </div>

            <div class="rpane" id="historyPane">
                <div id="historyList" style="display:flex; flex-direction:column; gap:8px;"></div>
            </div>
        </aside>
    </div>

    <!-- Mobile Bottom Workspace Switcher -->
    <nav class="s3-mob-nav" id="mobNav">
        <button class="s3-mob-btn active" data-target="mobPaneLeft" onclick="Sceki3.switchMob('left')">
            <i class="bi bi-diagram-3"></i>
            <span>Palette</span>
        </button>
        <button class="s3-mob-btn" data-target="mobPaneCenter" onclick="Sceki3.switchMob('center')">
            <i class="bi bi-fire"></i>
            <span>Forge</span>
            <span class="mob-badge empty" id="mobForgeBadge">0</span>
        </button>
        <button class="s3-mob-btn" data-target="mobPaneRight" onclick="Sceki3.switchMob('right')">
            <i class="bi bi-file-earmark-code"></i>
            <span>Output</span>
            <span class="mob-badge empty" id="mobOutBadge"></span>
        </button>
    </nav>
</div>

<!-- ── BIND TAG MODAL ── -->
<div class="forge-modal-overlay" id="bindTagModal">
    <div class="forge-modal" style="max-width:440px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title">Bind KG Node → Continuity {TAG}</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('bindTagModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <input type="hidden" id="bindNodeId">
            <input type="hidden" id="bindOldTag">
            <div style="font-family:var(--mono); font-size:0.78rem;" id="bindNodeLabel"></div>
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">CONTINUITY TAG NAME (UPPERCASE)</label>
            <input type="text" class="s3-input" id="bindTagInput" placeholder="e.g. SC0_ARIA">
            <label class="chk-label" id="bindRenameRow" style="display:none;">
                <input type="checkbox" id="bindRenameCe" checked style="accent-color:var(--amber);">
                Rename existing Continuity Entity tag too (moves old tag → new tag)
            </label>
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">SOURCE / REFERENCE FRAME ID (OPTIONAL)</label>
            <input type="number" class="s3-input" id="bindFrameInput" placeholder="img2img_frame_id">
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">DESCRIPTION (OPTIONAL)</label>
            <textarea class="code-box" id="bindDescInput" style="min-height:90px;"></textarea>
        </div>
        <div class="forge-modal-footer">
            <button class="s3-hbtn" onclick="Forge.closeModal('bindTagModal')">Cancel</button>
            <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Sceki3.confirmBindTag()">Save Mapping</button>
        </div>
    </div>
</div>

<!-- ── KG <-> CONTINUITY BRIDGE MODAL ── -->
<div class="forge-modal-overlay" id="bridgeModal">
    <div class="forge-modal">
        <div class="forge-modal-header">
            <div class="forge-modal-title"><i class="bi bi-arrow-left-right"></i> KG ↔ Continuity Bridge</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('bridgeModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <p style="font-family:var(--mono); font-size:0.74rem; color:var(--text-dim); line-height:1.5;">
                Sync an existing Continuity prefix (from <code>continuity_entities</code>) into a project <code>kg_category</code>.
                Creates missing KG nodes and maps them in <code>sceki_kg_tag_map</code> without touching live tables.
            </p>
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">CONTINUITY TAG PREFIX</label>
            <select class="s3-select" id="bridgePrefixSelect">
                <?php foreach ($prefixes as $p): ?>
                    <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?>_*</option>
                <?php endforeach; ?>
            </select>
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">TARGET KG PROJECT CATEGORY</label>
            <input type="hidden" id="bridgeCategorySelect" value="">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span style="font-family:var(--mono); font-size:0.7rem; color:var(--amber); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" id="bridgeCatPickedText">No category selected</span>
                <div style="display:flex; gap:8px; flex-shrink:0;">
                    <button type="button" class="kgf-link-btn" onclick="Sceki3.bridgeExpandAll(true)">Expand</button>
                    <button type="button" class="kgf-link-btn" onclick="Sceki3.bridgeExpandAll(false)">Collapse</button>
                </div>
            </div>
            <input type="text" class="s3-input" id="bridgeCatSearch" placeholder="Filter categories in tree…">
            <div class="kgf-tree-wrap" id="bridgeCatTreeWrap" style="max-height:210px; min-height:110px;">
                <div style="padding:16px; text-align:center; font-family:var(--mono); font-size:0.72rem; color:var(--text-dim);">Loading category tree…</div>
            </div>
            <div id="bridgeResPreview" style="font-family:var(--mono); font-size:0.68rem; padding:7px 9px; border-radius:var(--radius); background:var(--bg); border:1px solid var(--border); color:var(--text-dim);">
                Checking ID reservation…
            </div>
            <label class="chk-label">
                <input type="checkbox" id="bridgeGroupByType" checked style="accent-color:var(--purple);">
                Auto-organize into Characters / Locations / Styles subcategories
            </label>
        </div>
        <div class="forge-modal-footer">
            <a href="../kg_manager.php" target="_blank" class="s3-hbtn" style="text-decoration:none; margin-right:auto;" title="Open Agentic AI KG Manager">
                <i class="bi bi-robot"></i> KG Manager
            </a>
            <button class="s3-hbtn" onclick="Forge.closeModal('bridgeModal')">Close</button>
            <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Sceki3.runBridgeSync()">Sync Prefix → KG</button>
        </div>
    </div>
</div>

<!-- ── SETTINGS MODAL ── -->
<div class="forge-modal-overlay" id="configModal">
    <div class="forge-modal">
        <div class="forge-modal-header">
            <div class="forge-modal-title">Scene Kitchen v3 Settings</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('configModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">SCENE GENERATOR</label>
            <select class="s3-select" id="descGenId">
                <?php foreach ($generators as $g): ?>
                    <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">NAME GENERATOR</label>
            <select class="s3-select" id="nameGenId">
                <option value="0">— Auto Timestamp / Custom —</option>
                <?php foreach ($generators as $g): ?>
                    <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <label style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">DEFAULT AUTO-TAG PREFIX</label>
            <input type="text" class="s3-input" id="autoTagPrefix" value="KG" placeholder="e.g. DP1 or KG">
        </div>
        <div class="forge-modal-footer">
            <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Sceki3.saveConfig(); Forge.closeModal('configModal')">Save</button>
        </div>
    </div>
</div>

<!-- ── SAVE / LOAD RECIPE MODALS ── -->
<div class="forge-modal-overlay" id="saveRecipeModal">
    <div class="forge-modal" style="max-width:440px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title">Save Scene Recipe</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('saveRecipeModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <div id="recipeLoadedHint" style="display:none; font-family:var(--mono); font-size:0.7rem; color:var(--teal);"></div>
            <input type="text" class="s3-input" id="recipeNameInput" placeholder="Recipe name…">
        </div>
        <div class="forge-modal-footer">
            <button class="s3-hbtn" onclick="Forge.closeModal('saveRecipeModal')">Cancel</button>
            <button class="s3-hbtn purple" id="btnSaveAsNewRecipe" style="display:none;" onclick="Sceki3.confirmSaveRecipe(true)">Save as New</button>
            <button class="cook-btn" id="btnSavePrimaryRecipe" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Sceki3.confirmSaveRecipe(false)">Save</button>
        </div>
    </div>
</div>

<div class="forge-modal-overlay" id="loadRecipeModal">
    <div class="forge-modal" style="max-width:480px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title">Load Scene Recipe</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('loadRecipeModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body" id="recipeListBody"></div>
    </div>
</div>

<!-- ── CONTINUITY JSON MODAL ── -->
<div class="forge-modal-overlay" id="jsonExportModal">
    <div class="forge-modal" style="max-width:640px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title">Continuity JSON Payload</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('jsonExportModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <textarea class="code-box" id="jsonExportText" style="min-height:260px;" readonly></textarea>
        </div>
        <div class="forge-modal-footer">
            <button class="s3-hbtn" onclick="Sceki3.copyJsonExport()"><i class="bi bi-clipboard"></i> Copy</button>
            <button class="s3-hbtn purple" onclick="Sceki3.downloadJsonExport()"><i class="bi bi-download"></i> Download .json</button>
            <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Forge.closeModal('jsonExportModal')">Done</button>
        </div>
    </div>
</div>

<!-- ── VOCAB DIRECTIVE & PROJECT OVERRIDE MODAL ── -->
<div class="forge-modal-overlay" id="vocabOverrideModal">
    <div class="forge-modal" style="max-width:500px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title"><i class="bi bi-sliders2"></i> Vocab Continuity & Project Override</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('vocabOverrideModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <input type="hidden" id="voSource">
            <input type="hidden" id="voSourceId">
            <div style="font-family:var(--mono); font-size:0.78rem; color:var(--text-bright);" id="voHeaderLabel"></div>
            <div style="font-family:var(--mono); font-size:0.7rem; color:var(--teal);" id="voTagBadge"></div>

            <label style="font-family:var(--mono); font-size:0.66rem; color:var(--text-dim);">GLOBAL CONTINUITY PHRASE (`continuity_entities`)</label>
            <textarea class="code-box" id="voGlobalInput" style="min-height:86px;"></textarea>

            <div style="border-top:1px solid var(--border); padding-top:10px; display:flex; flex-direction:column; gap:8px;">
                <div style="font-family:var(--mono); font-size:0.68rem; font-weight:700; color:var(--amber);" id="voProjectTitle">
                    PROJECT OVERRIDE
                </div>
                <select class="s3-select" id="voModeSelect">
                    <option value="none">No project override (use Global default)</option>
                    <option value="replace">Replace default in this project (Hard Override)</option>
                    <option value="append">Append to default in this project</option>
                </select>
                <textarea class="code-box" id="voOverrideInput" style="min-height:80px;" placeholder="Project-specific visual wording (e.g. stroboscopic trails, sharp analog ink)..."></textarea>
            </div>
        </div>
        <div class="forge-modal-footer">
            <button class="s3-hbtn" onclick="Forge.closeModal('vocabOverrideModal')">Cancel</button>
            <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Sceki3.saveVocabOverride()">Save Directive</button>
        </div>
    </div>
</div>

<!-- ── WRITERS' ROOM ALMANAC & VOCAB SYNC MODAL ── -->
<div class="forge-modal-overlay" id="almanacModal">
    <div class="forge-modal" style="max-width:680px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title"><i class="bi bi-book"></i> AniVoc & Direction Continuity Almanac</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('almanacModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <p style="font-family:var(--mono); font-size:0.72rem; color:var(--text-dim); line-height:1.45;">
                Sync all <code>anivoc_*</code> (<code>ANV_*</code>) and directing tables (<code>MVC_*</code>) into <code>continuity_entities</code>, then export a Writers' Room Almanac (<code>.md</code>) or CRUZZ Seed JSON (<code>.json</code>) with optional project overrides.
            </p>

            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                <label class="chk-label"><input type="checkbox" class="alm-scope" value="anivoc" checked> AniVoc (17)</label>
                <label class="chk-label"><input type="checkbox" class="alm-scope" value="camera" checked> Camera</label>
                <label class="chk-label"><input type="checkbox" class="alm-scope" value="templates" checked> Templates</label>
                <label class="chk-label"><input type="checkbox" class="alm-scope" value="interactions" checked> Interactions</label>
                <label class="chk-label"><input type="checkbox" class="alm-scope" value="style_profiles"> Style Profiles</label>
            </div>

            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 14px;" onclick="Sceki3.syncVocabContinuity()">
                    <i class="bi bi-arrow-repeat"></i> Sync DB → Continuity ({ANV_*} / {MVC_*})
                </button>
                <input type="text" class="s3-input" id="almPrefixInput" list="prefixDatalist" style="width:130px; text-transform:uppercase;" placeholder="Territory (opt)">
                <button class="s3-hbtn purple" onclick="Sceki3.generateAlmanacPreview()">
                    <i class="bi bi-file-text"></i> Build Almanac
                </button>
            </div>

            <div style="font-family:var(--mono); font-size:0.68rem; color:var(--teal);" id="almStatusText"></div>
            <textarea class="code-box" id="almOutputBox" style="min-height:220px;" readonly placeholder="Click Build Almanac to preview Markdown or JSON…"></textarea>
        </div>
        <div class="forge-modal-footer">
            <button class="s3-hbtn" onclick="Sceki3.copyAlmanac()"><i class="bi bi-clipboard"></i> Copy</button>
            <button class="s3-hbtn" onclick="Sceki3.downloadAlmanac('md')"><i class="bi bi-markdown"></i> .md</button>
            <button class="s3-hbtn purple" onclick="Sceki3.downloadAlmanac('json')"><i class="bi bi-braces"></i> CRUZZ .json</button>
            <button class="s3-hbtn" onclick="Forge.closeModal('almanacModal')">Close</button>
        </div>
    </div>
</div>

<!-- ── KG TREE FILTER MODAL (tri-state categories & nodes) ── -->
<div class="forge-modal-overlay" id="kgFilterModal">
    <div class="forge-modal" style="max-width:600px;">
        <div class="forge-modal-header">
            <div class="forge-modal-title"><i class="bi bi-funnel-fill"></i> KG Endurants Tree Filter</div>
            <button class="forge-modal-close" onclick="Forge.closeModal('kgFilterModal')"><i class="bi bi-x"></i></button>
        </div>
        <div class="forge-modal-body">
            <input type="text" class="s3-input" id="kgfSearchInput" placeholder="Search categories or nodes in tree…">
            <div class="kgf-tree-actions">
                <button type="button" class="kgf-link-btn" onclick="Sceki3.kgfToggleAll()">Check all</button>
                <button type="button" class="kgf-link-btn danger" onclick="Sceki3.kgfUncheckAll()">Uncheck all</button>
                <span style="flex:1;"></span>
                <button type="button" class="kgf-link-btn" onclick="Sceki3.kgfExpandAll(true)">Expand all</button>
                <button type="button" class="kgf-link-btn" onclick="Sceki3.kgfExpandAll(false)">Collapse all</button>
            </div>
            <div class="kgf-tree-wrap" id="kgfTreeWrap">
                <div style="padding:24px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">Loading KG tree…</div>
            </div>
            <div style="font-family:var(--mono); font-size:0.7rem; color:var(--text-dim); display:flex; align-items:center; gap:6px;">
                <span class="kgf-dot" id="kgfModalDot"></span>
                <span id="kgfModalCountText">—</span>
            </div>
        </div>
        <div class="forge-modal-footer">
            <button class="s3-hbtn" onclick="Forge.closeModal('kgFilterModal')">Cancel</button>
            <button class="cook-btn" style="width:auto; min-height:36px; padding:7px 16px;" onclick="Sceki3.applyKgFilter()">Apply Filter</button>
        </div>
    </div>
</div>

<div class="forge-toasts" id="forgeToasts"></div>

<?php require __DIR__ . '/graph.php'; ?>

<script>
const Forge = (() => {
    function toast(msg, type = 'info', ms = 3200) {
        const c = document.getElementById('forgeToasts');
        const t = document.createElement('div');
        t.className = `forge-toast ${type}`;
        t.textContent = msg;
        t.onclick = () => t.remove();
        c.appendChild(t);
        setTimeout(() => t.remove(), ms);
    }
    function openModal(id)  { document.getElementById(id).classList.add('open'); }
    function closeModal(id) { document.getElementById(id).classList.remove('open'); }
    function toggleTheme() {
        const cur = document.documentElement.getAttribute('data-theme') || '';
        const next = cur === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('spw_theme', next); } catch(e) {}
    }
    function escHtml(s) {
        const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML;
    }
    document.querySelectorAll('.forge-modal-overlay').forEach(o => {
        o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); });
    });
    return { toast, openModal, closeModal, toggleTheme, escHtml };
})();

const Sceki3 = (() => {
    'use strict';

    let kgData            = { categories: [], nodes: [] };
    let kgNodeMap         = new Map();
    let vocabItemMap      = new Map();
    let kgTypeFilter      = '';
    let selectedEndurants = [];
    let discoveredEdges   = [];
    let disabledEdgeIds   = new Set();
    let selectedVocab     = [];
    let activeSketchId    = 0;
    let activeRecipeId    = null;
    let activeRecipeName  = '';
    let selectedStyleTags = [];
    let kgFilterNodeIds   = null; // null = all nodes
    let kgfRawTree        = [];
    let kgfChecked        = new Set();
    const KGF_STORAGE_KEY = 's3_kg_filter_ids';
    const KGF_OPEN_KEY    = 's3_kg_filter_tree_open';

    function init() {
        loadConfig();
        bindEvents();
        loadKgTree();
        loadVocab('sketch_templates');
        loadHistory();
        updateMobBadges();
    }

    function getPanelCountValue() {
        const sel = $('#panelCountSelect').val() || '';
        if (sel === '__custom__') return $('#panelCountCustom').val().trim();
        return sel;
    }

    function setPanelCountValue(val) {
        const v = String(val || '').trim();
        if (v !== '' && $(`#panelCountSelect option[value="${CSS.escape(v)}"]`).length && v !== '__custom__') {
            $('#panelCountSelect').val(v);
            $('#panelCountCustom').hide().val('');
        } else if (v !== '') {
            $('#panelCountSelect').val('__custom__');
            $('#panelCountCustom').val(v).show();
        } else {
            $('#panelCountSelect').val('');
            $('#panelCountCustom').hide().val('');
        }
    }

    function switchMob(which) {
        const map = { left: 'mobPaneLeft', center: 'mobPaneCenter', right: 'mobPaneRight' };
        document.querySelectorAll('.s3-left, .s3-center, .s3-right').forEach(el => el.classList.remove('mob-active'));
        document.getElementById(map[which]).classList.add('mob-active');
        document.querySelectorAll('.s3-mob-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.target === map[which]);
        });
        if (which === 'right') {
            document.getElementById('mobOutBadge').classList.add('empty');
            document.getElementById('mobOutBadge').textContent = '';
        }
    }

    function updateMobBadges() {
        const total = selectedEndurants.length + selectedVocab.length + selectedStyleTags.length;
        const b = document.getElementById('mobForgeBadge');
        b.textContent = String(total);
        b.classList.toggle('empty', total === 0);
    }

    function loadConfig() {
        try {
            const d = localStorage.getItem('s3_desc_gen');
            if (d && $(`#descGenId option[value="${d}"]`).length) {
                $('#descGenId').val(d);
            } else {
                const neutralOpt = $('#descGenId option').filter(function() {
                    return $(this).text().includes('Sceki3 NuBloom Continuity');
                }).first();
                if (neutralOpt.length) $('#descGenId').val(neutralOpt.val());
            }

            const n = localStorage.getItem('s3_name_gen');
            if (n !== null && $(`#nameGenId option[value="${n}"]`).length) $('#nameGenId').val(n);

            const p = localStorage.getItem('s3_auto_prefix');
            if (p) {
                $('#autoTagPrefix').val(p);
                $('#contractPrefixInput').val(p);
            }

            const linkKg = localStorage.getItem('s3_chk_link_to_kg');
            if (linkKg !== null) $('#chkLinkToKg').prop('checked', linkKg === '1');

            const inhFrames = localStorage.getItem('s3_chk_inherit_frames');
            if (inhFrames !== null) $('#chkInheritFrames').prop('checked', inhFrames === '1');

            const autoBind = localStorage.getItem('s3_chk_auto_bind');
            if (autoBind !== null) $('#chkAutoBind').prop('checked', autoBind === '1');

            const grpBridge = localStorage.getItem('s3_bridge_group');
            if (grpBridge !== null) $('#bridgeGroupByType').prop('checked', grpBridge === '1');

            const rawFilter = localStorage.getItem(KGF_STORAGE_KEY);
            if (rawFilter) {
                const parsedF = JSON.parse(rawFilter);
                if (Array.isArray(parsedF)) {
                    kgFilterNodeIds = parsedF.map(x => parseInt(x, 10)).filter(x => x > 0);
                }
            }
            updateKgFilterButton();

            const panelFmt = localStorage.getItem('s3_panel_count');
            if (panelFmt !== null) setPanelCountValue(panelFmt);

            const rawStyles = localStorage.getItem('s3_style_tags');
            if (rawStyles) {
                const parsed = JSON.parse(rawStyles);
                if (Array.isArray(parsed)) selectedStyleTags = parsed.map(s => String(s).toUpperCase()).filter(Boolean);
            } else {
                const legacyStyle = localStorage.getItem('s3_style_tag');
                if (legacyStyle) selectedStyleTags = [String(legacyStyle).toUpperCase()];
            }
            renderStyleTags();
        } catch(e) {}
    }

    function saveConfig() {
        try {
            localStorage.setItem('s3_desc_gen', $('#descGenId').val());
            localStorage.setItem('s3_name_gen', $('#nameGenId').val());
            const pf = ($('#autoTagPrefix').val().trim() || 'KG').toUpperCase(); localStorage.setItem('s3_auto_prefix', pf); $('#contractPrefixInput').val(pf);
            Forge.toast('Settings saved', 'success');
        } catch(e) {}
    }

    function persistPref(key, val) {
        try { localStorage.setItem(key, String(val)); } catch(e) {}
    }

    function bindEvents() {
        $('.s3-mtab').on('click', function() {
            $('.s3-mtab').removeClass('active');
            $(this).addClass('active');
            $('.s3-left-pane').removeClass('active');
            $('#' + $(this).data('pane')).addClass('active');
        });

        $('.rtab').on('click', function() {
            $('.rtab').removeClass('active');
            $(this).addClass('active');
            $('.rpane').removeClass('active');
            $('#' + $(this).data('rpane')).addClass('active');
        });

                let kgfSearchTimer = null;
        $('#kgfSearchInput').on('input', function() {
            clearTimeout(kgfSearchTimer);
            kgfSearchTimer = setTimeout(kgfRenderTree, 150);
        });
        let bridgeSearchTimer = null;
        $('#bridgeCatSearch').on('input', function() {
            clearTimeout(bridgeSearchTimer);
            bridgeSearchTimer = setTimeout(renderBridgeCategoryTree, 150);
        });
        $('#chkLinkToKg').on('change', function() { persistPref('s3_chk_link_to_kg', this.checked ? '1' : '0'); });
        $('#chkInheritFrames').on('change', function() { persistPref('s3_chk_inherit_frames', this.checked ? '1' : '0'); });
        $('#chkAutoBind').on('change', function() { persistPref('s3_chk_auto_bind', this.checked ? '1' : '0'); });
        $('#bridgeGroupByType').on('change', function() { persistPref('s3_bridge_group', this.checked ? '1' : '0'); });
        $('#panelCountSelect').on('change', function() {
            const v = $(this).val() || '';
            if (v === '__custom__') {
                $('#panelCountCustom').show().focus();
                persistPref('s3_panel_count', $('#panelCountCustom').val().trim());
            } else {
                $('#panelCountCustom').hide();
                persistPref('s3_panel_count', v);
            }
        });
        $('#panelCountCustom').on('input change', function() {
            persistPref('s3_panel_count', $(this).val().trim());
        });
                $('#styleTagPicker').on('change', function() {
            const val = $(this).val();
            if (val) addStyleTag(val);
            $(this).val('');
        });
        $('#descGenId').on('change', function() { persistPref('s3_desc_gen', $(this).val()); });
        $('#nameGenId').on('change', function() { persistPref('s3_name_gen', $(this).val()); });
                $('#autoTagPrefix').on('change input', function() {
            const pf = ($(this).val().trim() || 'KG').toUpperCase();
            $('#contractPrefixInput').val(pf);
            persistPref('s3_auto_prefix', pf);
        });
        let prefixReloadTimer = null;
        $('#contractPrefixInput').on('change input', function() {
            const pf = ($(this).val().trim() || 'KG').toUpperCase();
            $('#autoTagPrefix').val(pf);
            persistPref('s3_auto_prefix', pf);
            clearTimeout(prefixReloadTimer);
            prefixReloadTimer = setTimeout(() => loadVocab($('#vocabSourceSelect').val()), 280);
        });
        let kgSearchTimer = null;
        $('#kgSearch').on('input', function() {
            renderKgList();
            clearTimeout(kgSearchTimer);
            kgSearchTimer = setTimeout(loadKgTree, 260);
        });
        $('#kgTypeChips').on('click', '.s3-tchip', function() {
            $('#kgTypeChips .s3-tchip').removeClass('active');
            $(this).addClass('active');
            kgTypeFilter = $(this).data('type') || '';
            loadKgTree();
        });

        $('#vocabSourceSelect').on('change', function() {
            const src = $(this).val();
            $('#vocabTemplateCat').toggle(src === 'sketch_templates');
            $('#vocabIntGroup').toggle(src === 'interactions');
            loadVocab(src);
        });
        $('#vocabTemplateCat').on('change', () => loadVocab('sketch_templates', { category_id: $('#vocabTemplateCat').val() }));
        $('#vocabIntGroup').on('change', () => loadVocab('interactions', { group: $('#vocabIntGroup').val() }));
        $('#vocabSearch').on('input', function() {
            const q = $(this).val().toLowerCase().trim();
            $('#vocabGrid .vocab-card').each(function() {
                $(this).toggle(($(this).data('kw') || '').toLowerCase().includes(q));
            });
        });
    }

    function loadKgTree() {
        $('#kgNodeList').html('<div style="padding:20px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">Loading KG…</div>');
        $.ajax({
            url: 'api.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({
                action: 'fetch_kg_tree',
                node_ids: kgFilterNodeIds,
                node_type: kgTypeFilter,
                q: ($('#kgSearch').val() || '').trim()
            }),
            success: function(res) {
                if (!res.ok) { Forge.toast(res.error || 'Failed to load KG', 'error'); return; }
                kgData = { categories: res.categories || [], nodes: res.nodes || [] };
                kgNodeMap = new Map(kgData.nodes.map(n => [parseInt(n.id, 10), n]));
                let touchedEndurants = false;
                selectedEndurants.forEach(e => {
                    const eid = parseInt(e.id, 10);
                    e.id = eid;
                    const n = kgNodeMap.get(eid);
                    if (n) {
                        if (!Array.isArray(e.frames) || !e.frames.length) e.frames = n.frames || [];
                        if (!e.thumb_url && n.thumb_url) e.thumb_url = n.thumb_url;
                        if (!e.frame_id && n.frame_id) e.frame_id = n.frame_id;
                        if (!e.tag_name && n.tag_name) e.tag_name = n.tag_name;
                        touchedEndurants = true;
                    }
                });
                renderKgList();
                if (touchedEndurants) renderEndurantTray();
            }
        });
    }

    function iconForType(t) {
        return { character:'🦸', location:'🗺️', style:'🖌️', artifact:'🏺', vehicle:'🛸', concept:'💡', relationship:'🔗' }[t] || '📝';
    }

    function renderKgList() {
        const list = document.getElementById('kgNodeList');
        const q = ($('#kgSearch').val() || '').toLowerCase().trim();
        const catMap = new Map(kgData.categories.map(c => [c.id, c.name]));
        const inSceneIds = new Set(selectedEndurants.map(e => e.id));

        const filtered = kgData.nodes.filter(n => {
            if (!q) return true;
            return n.name.toLowerCase().includes(q)
                || (n.tag_name && n.tag_name.toLowerCase().includes(q))
                || (n.keywords && n.keywords.toLowerCase().includes(q));
        });

        if (!filtered.length) {
            list.innerHTML = '<div style="padding:20px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">No matching KG nodes.</div>';
            return;
        }

        const groups = new Map();
        filtered.forEach(n => {
            const cname = n.category_id && catMap.has(n.category_id) ? catMap.get(n.category_id) : 'Uncategorized';
            if (!groups.has(cname)) groups.set(cname, []);
            groups.get(cname).push(n);
        });

        let html = '';
        groups.forEach((nodes, cname) => {
            html += `<div class="s3-cat-header">${Forge.escHtml(cname)} (${nodes.length})</div>`;
            nodes.forEach(n => {
                const thumb = n.thumb_url
                    ? `<a href="${Forge.escHtml(n.thumb_url)}" class="s3-pswp-item" data-pswp-width="1024" data-pswp-height="1024" target="_blank"><img src="${Forge.escHtml(n.thumb_url)}" loading="lazy" alt="" onload="this.parentElement.dataset.pswpWidth=this.naturalWidth||1024; this.parentElement.dataset.pswpHeight=this.naturalHeight||1024;" onerror="this.closest('.kg-thumb').textContent=this.dataset.fb" data-fb="${iconForType(n.node_type)}"></a>`
                    : iconForType(n.node_type);
                const cycleBtns = (n.frames && n.frames.length > 1)
                    ? `<div class="kg-cycle-row">
                         <button type="button" class="kg-cycle-btn" title="Prev Frame" onclick="event.stopPropagation(); Sceki3.cycleNodeFrame(${n.id}, -1)"><i class="bi bi-chevron-left"></i></button>
                         <button type="button" class="kg-cycle-btn" title="Next Frame" onclick="event.stopPropagation(); Sceki3.cycleNodeFrame(${n.id}, 1)"><i class="bi bi-chevron-right"></i></button>
                       </div>`
                    : '';
                const tagBadge = n.tag_name
                    ? `<span class="tag-pill" style="cursor:pointer;" title="Tap to edit/rename {TAG}" onclick="event.stopPropagation(); Sceki3.openBindModal(${n.id})">{${Forge.escHtml(n.tag_name)}}</span>`
                    : `<span class="tag-pill unmapped" onclick="event.stopPropagation(); Sceki3.openBindModal(${n.id})">+ Bind {TAG}</span>`;
                html += `
                <div class="kg-card ${inSceneIds.has(n.id) ? 'in-scene' : ''}" data-nid="${n.id}">
                    <div class="kg-thumb-col"><div class="kg-thumb">${thumb}</div>${cycleBtns}</div>
                    <div class="kg-card-info">
                        <div class="kg-card-name" title="${Forge.escHtml(n.name)}">${Forge.escHtml(n.name)}</div>
                        <div class="kg-card-sub">
                            <span style="font-family:var(--mono); font-size:0.62rem; color:var(--text-dim); text-transform:uppercase;">${Forge.escHtml(n.node_type)}</span>
                            ${tagBadge}
                        </div>
                    </div>
                    <div class="kg-card-btns">
                        <button class="mini-icon-btn" title="Explore KG Graph" onclick="ScekiGraph.open(${n.id})"><i class="bi bi-diagram-2"></i></button>
                        <button class="mini-icon-btn add" title="Add to Scene" onclick="Sceki3.addEndurantById(${n.id})"><i class="bi bi-plus-lg"></i></button>
                    </div>
                </div>`;
            });
        });
        list.innerHTML = html;
        if (window.initScekiLightbox) window.initScekiLightbox();
    }

    function hasEndurant(id) {
        const nid = parseInt(id, 10);
        return selectedEndurants.some(e => parseInt(e.id, 10) === nid);
    }

    function addEndurantById(id) {
        if (hasEndurant(id)) { Forge.toast('Already in Forge', 'info', 1200); return; }
        const n = kgNodeMap.get(id);
        if (!n) {
            $.post('api.php', { action: 'fetch_kg_tree' }, function(res) {
                if (res.ok) {
                    (res.nodes || []).forEach(x => kgNodeMap.set(x.id, x));
                    const found = kgNodeMap.get(id);
                    if (found) addEndurant(found);
                }
            }, 'json');
            return;
        }
        addEndurant(n);
    }

    function addStyleTag(tag) {
        const clean = String(tag || '').toUpperCase().replace(/[^A-Z0-9_]/g, '');
        if (!clean) return;
        if (!selectedStyleTags.includes(clean)) {
            selectedStyleTags.push(clean);
            persistPref('s3_style_tags', JSON.stringify(selectedStyleTags));
            renderStyleTags();
            updateMobBadges();
            Forge.toast(`+ {${clean}}`, 'success', 1100);
        }
    }

    function removeStyleTag(tag) {
        selectedStyleTags = selectedStyleTags.filter(t => t !== tag);
        persistPref('s3_style_tags', JSON.stringify(selectedStyleTags));
        renderStyleTags();
        updateMobBadges();
    }

    function renderStyleTags() {
        const wrap = document.getElementById('selectedStyleTags');
        if (!wrap) return;
        if (!selectedStyleTags.length) {
            wrap.innerHTML = '<span style="font-family:var(--mono); font-size:0.68rem; color:var(--text-dim);">No Continuity Style {TAG}s selected (optional)</span>';
        } else {
            wrap.innerHTML = selectedStyleTags.map(t => `
                <span class="s3-style-chip">
                    <span>{${Forge.escHtml(t)}}</span>
                    <i class="bi bi-x rm" onclick="Sceki3.removeStyleTag('${Forge.escHtml(t)}')"></i>
                </span>
            `).join('');
        }
        const hasBase = selectedStyleTags.some(t => t.includes('STYLE_BASE'));
        const hasDist = selectedStyleTags.some(t => t.includes('DISTORTION'));
        const warn = document.getElementById('styleValveWarn');
        if (warn) warn.style.display = (hasBase && hasDist) ? 'block' : 'none';
    }

    function addEndurant(n) {
        if (hasEndurant(n.id)) return;
        if (n.node_type === 'style' && n.tag_name) {
            addStyleTag(n.tag_name);
            return;
        }
        selectedEndurants.push({
            id: n.id, name: n.name, node_type: n.node_type,
            tag_name: n.tag_name || null,
            frame_id: n.frame_id || null,
            thumb_url: n.thumb_url || null,
            frames: Array.isArray(n.frames) ? n.frames : [],
            override: '', hard_override: false,
        });
        renderEndurantTray();
        refreshPairwiseEdges();
        renderKgList();
        updateMobBadges();
        Forge.toast(`+ ${n.name}`, 'success', 1200);
    }

    function removeEndurant(id) {
        const nid = parseInt(id, 10);
        selectedEndurants = selectedEndurants.filter(e => parseInt(e.id, 10) !== nid);
        renderEndurantTray();
        refreshPairwiseEdges();
        renderKgList();
        updateMobBadges();
    }

    function cycleNodeFrame(nodeId, direction) {
        const nid = parseInt(nodeId, 10);
        const n = kgNodeMap.get(nid);
        const end = selectedEndurants.find(e => parseInt(e.id, 10) === nid);
        const frames = (n && n.frames && n.frames.length) ? n.frames : ((end && end.frames) ? end.frames : []);
        if (!frames || frames.length < 2) return;

        const curFid = (n && n.frame_id) || (end && end.frame_id) || frames[0].id;
        let idx = frames.findIndex(f => f.id === curFid);
        if (idx === -1) idx = 0;

        let nextIdx = idx + direction;
        if (nextIdx < 0) nextIdx = frames.length - 1;
        if (nextIdx >= frames.length) nextIdx = 0;

        const nextFrame = frames[nextIdx];
        if (n) {
            n.frame_id  = nextFrame.id;
            n.thumb_url = nextFrame.url;
        }
        if (end) {
            end.frame_id  = nextFrame.id;
            end.thumb_url = nextFrame.url;
            end.frames    = frames;
        }

        renderKgList();
        renderEndurantTray();

        $.post('api.php', { action: 'pin_node_frame', kg_node_id: nodeId, frame_id: nextFrame.id }, function(res) {
            if (res.ok) {
                Forge.toast(`Pinned Frame #${nextFrame.id} (${nextIdx + 1}/${frames.length})`, 'success', 1400);
            } else {
                Forge.toast(res.error || 'Failed to pin frame', 'error');
            }
        }, 'json');
    }

    function renderEndurantTray() {
        const tray = document.getElementById('endurantTray');
        document.getElementById('endurantCount').textContent = selectedEndurants.length;
        if (!selectedEndurants.length) {
            tray.innerHTML = '<div style="font-family:var(--mono); font-size:0.72rem; color:var(--text-dim); padding:12px; border:1px dashed var(--border); border-radius:var(--radius); text-align:center;">Tap + on KG Endurants in Palette to add cast, locations, or objects.</div>';
            return;
        }
        tray.innerHTML = selectedEndurants.map((e, idx) => {
            const eid     = parseInt(e.id, 10);
            const nodeObj = kgNodeMap.get(eid);
            const frames  = (Array.isArray(e.frames) && e.frames.length) ? e.frames : ((nodeObj && Array.isArray(nodeObj.frames)) ? nodeObj.frames : []);
            const tUrl    = e.thumb_url || (nodeObj ? nodeObj.thumb_url : null);
            const thumbHtml = tUrl
                ? `<a href="${Forge.escHtml(tUrl)}" class="s3-pswp-item" data-pswp-width="1024" data-pswp-height="1024" target="_blank"><img src="${Forge.escHtml(tUrl)}" alt="" onload="this.parentElement.dataset.pswpWidth=this.naturalWidth||1024; this.parentElement.dataset.pswpHeight=this.naturalHeight||1024;"></a>`
                : iconForType(e.node_type);
            const cycHtml = (frames.length > 1)
                ? `<div class="kg-cycle-row">
                     <button type="button" class="kg-cycle-btn" title="Prev Frame" onclick="Sceki3.cycleNodeFrame(${eid}, -1)"><i class="bi bi-chevron-left"></i></button>
                     <button type="button" class="kg-cycle-btn" title="Next Frame" onclick="Sceki3.cycleNodeFrame(${eid}, 1)"><i class="bi bi-chevron-right"></i></button>
                   </div>`
                : '';
            return `
            <div class="endurant-row">
                <div class="endurant-top">
                    <div class="kg-thumb-col"><div class="kg-thumb" style="width:38px;height:38px;">${thumbHtml}</div>${cycHtml}</div>
                    <div style="flex:1; min-width:0;">
                        <span style="font-weight:700; font-size:0.82rem;">${Forge.escHtml(e.name)}</span>
                        ${e.tag_name
                            ? `<span class="tag-pill" style="margin-left:6px; cursor:pointer;" title="Tap to edit/rename {TAG}" onclick="Sceki3.openBindModal(${e.id})">{${Forge.escHtml(e.tag_name)}}</span>`
                            : `<span class="tag-pill unmapped" style="margin-left:6px;" onclick="Sceki3.openBindModal(${e.id})">+ Bind {TAG}</span>`}
                    </div>
                    <button class="mini-icon-btn" title="Graph" onclick="ScekiGraph.open(${e.id})"><i class="bi bi-diagram-2"></i></button>
                    <button class="mini-icon-btn" title="Remove" onclick="Sceki3.removeEndurant(${e.id})"><i class="bi bi-x"></i></button>
                </div>
                <div class="endurant-override">
                    <input type="text" placeholder="Scene override (wardrobe, injury, mood)…"
                           value="${Forge.escHtml(e.override)}"
                           oninput="Sceki3._setOverride(${idx}, this.value)">
                    <label title="Replace base tag description instead of appending">
                        <input type="checkbox" ${e.hard_override ? 'checked' : ''} onchange="Sceki3._setHard(${idx}, this.checked)"> Hard
                    </label>
                </div>
            </div>
        `; }).join('');
        if (window.initScekiLightbox) window.initScekiLightbox();
    }

    function refreshPairwiseEdges() {
        if (selectedEndurants.length < 2) {
            discoveredEdges = [];
            $('#edgesWrap').hide();
            return;
        }
        $.post('api.php', { action: 'fetch_pairwise_edges', node_ids: selectedEndurants.map(e => e.id) }, function(res) {
            if (!res.ok) return;
            discoveredEdges = res.edges || [];
            renderEdges();
        }, 'json');
    }

    function renderEdges() {
        const wrap = $('#edgesWrap');
        const list = $('#edgeList').empty();
        if (!discoveredEdges.length) { wrap.hide(); return; }
        wrap.show();
        discoveredEdges.forEach(edge => {
            const s = edge.source_tag ? `{${edge.source_tag}}` : edge.source_name;
            const t = edge.target_tag ? `{${edge.target_tag}}` : edge.target_name;
            const dis = disabledEdgeIds.has(edge.id) ? 'disabled' : '';
            const el = $(`<span class="edge-pill ${dis}">${Forge.escHtml(s)} <strong>—[${Forge.escHtml(edge.relationship || 'relates')}]→</strong> ${Forge.escHtml(t)}</span>`);
            el.on('click', () => {
                if (disabledEdgeIds.has(edge.id)) disabledEdgeIds.delete(edge.id);
                else disabledEdgeIds.add(edge.id);
                renderEdges();
            });
            list.append(el);
        });
    }

    function activePrefix() {
        return ($('#contractPrefixInput').val() || $('#autoTagPrefix').val() || 'KG').trim().toUpperCase();
    }

    function loadVocab(source, filters = {}) {
        const pf = activePrefix();
        $('#vocabGrid').html('<div style="grid-column:1/-1; padding:20px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">Loading…</div>');
        $.post('api.php', { action: 'fetch_ingredients', source, filters, project_prefix: pf }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Error', 'error'); return; }
            const items = res.items || [];
            vocabItemMap.clear();
            const inPot = new Set(selectedVocab.map(v => `${v.type}__${v.id}`));
            const html = items.map(it => {
                const key = `${it.type}__${it.id}`;
                vocabItemMap.set(key, it);
                const canOverride = it.type !== 'style_tag';
                const editBtn = canOverride
                    ? `<button class="vocab-edit-btn" title="Edit Global / Project Override" onclick="event.stopPropagation(); Sceki3.openVocabOverrideModal('${Forge.escHtml(it.type)}', ${it.id})"><i class="bi bi-pencil"></i></button>`
                    : '';
                const tagRow = it.tag_name
                    ? `<div class="vocab-tag-row">
                         <span class="vtag-pill" title="{${Forge.escHtml(it.tag_name)}}">{${Forge.escHtml(it.tag_name)}}</span>
                         ${it.has_override ? `<span class="vtag-pill ov">${Forge.escHtml(pf)} OVR</span>` : ''}
                       </div>`
                    : '';
                return `
                <div class="vocab-card ${inPot.has(key) ? 'in-scene' : ''}"
                     data-vkey="${Forge.escHtml(key)}"
                     data-kw="${Forge.escHtml(it.kw)}"
                     onclick="Sceki3.toggleVocabByKey('${Forge.escHtml(key)}')">
                    <div class="vocab-top">
                        <span style="font-size:19px;">${it.icon}</span>
                        ${editBtn}
                    </div>
                    <div class="vocab-title">${Forge.escHtml(it.label)}</div>
                    <div class="vocab-meta">${Forge.escHtml(it.meta || '')}</div>
                    ${tagRow}
                </div>`;
            }).join('');
            $('#vocabGrid').html(html || '<div style="grid-column:1/-1; padding:20px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">No items.</div>');
        }, 'json');
    }

    function toggleVocabByKey(key) {
        const item = vocabItemMap.get(key);
        if (!item) return;
        if (item.type === 'style_tag' && item.tag_name) {
            if (selectedStyleTags.includes(item.tag_name)) removeStyleTag(item.tag_name);
            else addStyleTag(item.tag_name);
            return;
        }
        const idx = selectedVocab.findIndex(v => v.type === item.type && v.id === item.id);
        const card = document.querySelector(`.vocab-card[data-vkey="${CSS.escape(key)}"]`);
        if (idx >= 0) {
            selectedVocab.splice(idx, 1);
            if (card) card.classList.remove('in-scene');
        } else {
            selectedVocab.push({ type: item.type, id: item.id, label: item.label, icon: item.icon, tag_name: item.tag_name || null, has_override: !!item.has_override });
            if (card) card.classList.add('in-scene');
            Forge.toast(`+ ${item.label}`, 'success', 1100);
        }
        renderVocabTray();
        updateMobBadges();
    }

    function renderVocabTray() {
        const tray = document.getElementById('vocabTray');
        document.getElementById('vocabCount').textContent = selectedVocab.length;
        if (!selectedVocab.length) {
            tray.innerHTML = '<span style="font-family:var(--mono); font-size:0.72rem; color:var(--text-dim);">Tap cards in Directing & AniVoc to add…</span>';
            return;
        }
        tray.innerHTML = selectedVocab.map((v, idx) => `
            <span class="s3-chip">
                <span>${v.icon}</span>
                <span>${Forge.escHtml(v.label)}</span>
                ${v.tag_name ? `<span class="vtag-pill ${v.has_override ? 'ov' : ''}" style="cursor:pointer;" onclick="Sceki3.openVocabOverrideModal('${Forge.escHtml(v.type)}', ${v.id})">{${Forge.escHtml(v.tag_name)}}</span>` : ''}
                <i class="bi bi-sliders2" style="cursor:pointer; color:var(--text-dim); font-size:11px;" title="Override" onclick="Sceki3.openVocabOverrideModal('${Forge.escHtml(v.type)}', ${v.id})"></i>
                <i class="bi bi-x rm" onclick="Sceki3._rmVocab(${idx})"></i>
            </span>
        `).join('');
    }

    function openBindModal(nodeId) {
        const n = kgNodeMap.get(nodeId);
        if (!n) return;
        const prefix = ($('#contractPrefixInput').val() || $('#autoTagPrefix').val() || 'KG').toUpperCase().replace(/[^A-Z0-9]/g, '');
        const slug = n.name.toUpperCase().replace(/[^A-Z0-9]+/g, '_').replace(/^_|_$/g, '');
        $('#bindNodeId').val(n.id);
        $('#bindOldTag').val(n.tag_name || '');
        $('#bindNodeLabel').text(`KG Node #${n.id}: ${n.name} (${n.node_type})`);
        $('#bindTagInput').val(n.tag_name || `${prefix}_${slug}`.slice(0, 48));
        $('#bindFrameInput').val(n.frame_id || '');
        $('#bindDescInput').val(n.tag_desc || n.description || '');
        $('#bindRenameRow').toggle(!!n.tag_name);
        Forge.openModal('bindTagModal');
    }

    function confirmBindTag() {
        const nid    = parseInt($('#bindNodeId').val(), 10);
        const oldTag = $('#bindOldTag').val().trim();
        const tag    = $('#bindTagInput').val().trim();
        const fid    = parseInt($('#bindFrameInput').val(), 10) || null;
        const desc   = $('#bindDescInput').val();
        const rename = $('#bindRenameCe').is(':checked') ? 1 : 0;
        $.post('api.php', {
            action: 'bind_node_tag', kg_node_id: nid, tag_name: tag, frame_id: fid, description: desc,
            old_tag_name: oldTag, rename_entity: rename
        }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Bind failed', 'error'); return; }
            Forge.toast(`Mapped {${res.binding.tag_name}}!`, 'success');
            Forge.closeModal('bindTagModal');
            loadKgTree();
            const existing = selectedEndurants.find(e => e.id === nid);
            if (existing) {
                existing.tag_name = res.binding.tag_name;
                renderEndurantTray();
            }
        }, 'json');
    }

    let kgReservationsCache = [];
    const BRIDGE_OPEN_KEY   = 's3_bridge_tree_open';
    const BRIDGE_CAT_KEY    = 's3_bridge_cat_id';

    function openBridgeModal() {
        Forge.openModal('bridgeModal');
        const resPromise = $.post('api.php', { action: 'get_kg_reservations' }, null, 'json').then(res => {
            if (res && res.ok) kgReservationsCache = res.reservations || [];
        }).catch(() => {});

        const treePromise = kgfRawTree.length
            ? Promise.resolve()
            : fetch('../kg_api.php?action=fetch_tree').then(r => r.json()).then(res => {
                if (res && res.ok) kgfRawTree = res.tree || [];
              }).catch(() => {});

        Promise.all([resPromise, treePromise]).then(() => {
            let curId = parseInt($('#bridgeCategorySelect').val(), 10) || 0;
            if (!curId) {
                try { curId = parseInt(localStorage.getItem(BRIDGE_CAT_KEY) || '0', 10) || 0; } catch(e) {}
            }
            const folders = kgfRawTree.filter(n => n.type === 'folder');
            if (curId && !folders.some(f => parseInt(f.data.db_id, 10) === curId)) curId = 0;
            if (!curId && folders.length) {
                const firstRoot = folders.find(f => !f.parent || f.parent === '#') || folders[0];
                curId = parseInt(firstRoot.data.db_id, 10) || 0;
            }
            if (curId) {
                const picked = folders.find(f => parseInt(f.data.db_id, 10) === curId);
                $('#bridgeCategorySelect').val(String(curId));
                $('#bridgeCatPickedText').text(picked ? `Selected: #${curId} — ${picked.text}` : `Selected: #${curId}`);
            }
            renderBridgeCategoryTree();
            updateBridgeReservationPreview();
        });
    }

    function bridgeSaveOpenState() {
        const open = [];
        document.querySelectorAll('#bridgeCatTreeWrap .kgf-tree-children.open').forEach(el => {
            open.push(el.id.replace('brkids-', ''));
        });
        try { localStorage.setItem(BRIDGE_OPEN_KEY, JSON.stringify(open)); } catch(e) {}
    }

    function bridgeLoadOpenState() {
        try {
            const raw = localStorage.getItem(BRIDGE_OPEN_KEY);
            if (raw) return new Set(JSON.parse(raw));
        } catch(e) {}
        return new Set();
    }

    function renderBridgeCategoryTree() {
        const wrap = document.getElementById('bridgeCatTreeWrap');
        if (!wrap) return;
        const folders = kgfRawTree.filter(n => n.type === 'folder');
        if (!folders.length) {
            wrap.innerHTML = '<div style="padding:16px; text-align:center; font-family:var(--mono); font-size:0.72rem; color:var(--text-dim);">No KG categories found.</div>';
            return;
        }

        const q = ($('#bridgeCatSearch').val() || '').trim().toLowerCase();
        const selectedId = parseInt($('#bridgeCategorySelect').val(), 10) || 0;

        // Count direct leaf nodes per folder for helpful context
        const nodeCounts = {};
        kgfRawTree.forEach(n => {
            if (n.type === 'node' && n.parent && n.parent !== '#') {
                nodeCounts[n.parent] = (nodeCounts[n.parent] || 0) + 1;
            }
        });

        const childFolders = {};
        const folderById = {};
        folders.forEach(f => {
            folderById[f.id] = f;
            const p = f.parent || '#';
            if (!childFolders[p]) childFolders[p] = [];
            childFolders[p].push(f);
        });

        let visibleSet = null;
        if (q) {
            visibleSet = new Set();
            folders.forEach(f => {
                const dbStr = f.data && f.data.db_id ? String(f.data.db_id) : '';
                if ((f.text || '').toLowerCase().includes(q) || dbStr === q) {
                    visibleSet.add(f.id);
                    let cur = f;
                    while (cur && cur.parent && cur.parent !== '#') {
                        visibleSet.add(cur.parent);
                        cur = folderById[cur.parent];
                    }
                    // Include descendant subfolders of matched folder
                    const queue = [f.id];
                    while (queue.length) {
                        const cid = queue.shift();
                        (childFolders[cid] || []).forEach(sub => { visibleSet.add(sub.id); queue.push(sub.id); });
                    }
                }
            });
        }

        function buildCatLevel(parentId, depth) {
            const kids = (childFolders[parentId] || []).filter(f => !visibleSet || visibleSet.has(f.id));
            if (!kids.length) return '';
            const indent = depth * 14;
            let html = '';
            kids.forEach(f => {
                const dbId    = parseInt(f.data.db_id, 10);
                const subKids = (childFolders[f.id] || []).filter(sub => !visibleSet || visibleSet.has(sub.id));
                const hasKids = subKids.length > 0;
                const isSel   = dbId === selectedId;
                const cnt     = nodeCounts[f.id] || 0;

                const toggleBtn = hasKids
                    ? `<span class="kgf-node-toggle" data-jid="${f.id}" onclick="event.stopPropagation(); Sceki3.bridgeToggleFolder('${f.id}', this)">▶</span>`
                    : `<span style="width:20px; display:inline-block; flex-shrink:0;"></span>`;

                html += `
                <div class="kgf-tree-node is-folder ${isSel ? 'is-selected' : ''}"
                     style="padding-left:${8 + indent}px;"
                     onclick="Sceki3.selectBridgeCategory(${dbId}, '${Forge.escHtml(f.text).replace(/'/g, "\\'")}')">
                    ${toggleBtn}
                    <input type="radio" name="bridge_cat_radio" ${isSel ? 'checked' : ''} onclick="event.stopPropagation(); Sceki3.selectBridgeCategory(${dbId}, '${Forge.escHtml(f.text).replace(/'/g, "\\'")}')">
                    <span>📁</span>
                    <span class="kgf-node-label">${Forge.escHtml(f.text)}</span>
                    <span style="font-family:var(--mono); font-size:0.62rem; color:var(--text-dim); flex-shrink:0;">#${dbId}${cnt ? ` (${cnt})` : ''}</span>
                </div>`;

                if (hasKids) {
                    html += `<div class="kgf-tree-children" id="brkids-${f.id}">`;
                    html += buildCatLevel(f.id, depth + 1);
                    html += `</div>`;
                }
            });
            return html;
        }

        wrap.innerHTML = buildCatLevel('#', 0) || '<div style="padding:16px; text-align:center; font-family:var(--mono); font-size:0.72rem; color:var(--text-dim);">No matching categories.</div>';

        const savedOpen = bridgeLoadOpenState();
        wrap.querySelectorAll('.kgf-tree-children').forEach(el => {
            const jsId = el.id.replace('brkids-', '');
            const isOpen = q ? true : savedOpen.has(jsId);
            el.classList.toggle('open', isOpen);
            const tgl = wrap.querySelector(`.kgf-node-toggle[data-jid="${jsId}"]`);
            if (tgl) tgl.classList.toggle('open', isOpen);
        });
    }

    function bridgeToggleFolder(jsId, btn) {
        const kids = document.getElementById('brkids-' + jsId);
        if (!kids) return;
        kids.classList.toggle('open');
        btn.classList.toggle('open');
        bridgeSaveOpenState();
    }

    function bridgeExpandAll(open) {
        const wrap = document.getElementById('bridgeCatTreeWrap');
        if (!wrap) return;
        wrap.querySelectorAll('.kgf-tree-children').forEach(el => el.classList.toggle('open', open));
        wrap.querySelectorAll('.kgf-node-toggle').forEach(el => el.classList.toggle('open', open));
        bridgeSaveOpenState();
    }

    function selectBridgeCategory(catId, catName) {
        $('#bridgeCategorySelect').val(String(catId));
        $('#bridgeCatPickedText').text(`Selected: #${catId} — ${catName}`);
        try { localStorage.setItem(BRIDGE_CAT_KEY, String(catId)); } catch(e) {}
        renderBridgeCategoryTree();
        updateBridgeReservationPreview();
    }

    function updateBridgeReservationPreview() {
        const box = document.getElementById('bridgeResPreview');
        if (!box) return;
        const catId = parseInt($('#bridgeCategorySelect').val(), 10) || 0;
        if (!catId) {
            box.style.color = 'var(--text-dim)';
            box.textContent = 'Select a project category above.';
            return;
        }
        const catRes = kgReservationsCache.find(r => r.target_table === 'kg_categories' && catId >= parseInt(r.start_id, 10) && catId <= parseInt(r.end_id, 10));
        if (!catRes) {
            box.style.color = 'var(--amber)';
            box.innerHTML = '⚠ Category #' + catId + ' is outside all <code>kg_id_reservations</code> blocks. Sync is blocked to protect project boundaries — use <strong>KG Manager</strong> or select a project category.';
            return;
        }
        const nodeRes = kgReservationsCache.find(r => r.project_name === catRes.project_name && r.target_table === 'kg_nodes');
        box.style.color = 'var(--teal)';
        box.innerHTML = `✓ Project: <strong>${Forge.escHtml(catRes.project_name)}</strong> • Cat ${catRes.start_id}–${catRes.end_id} (next: ${catRes.current_id})`
            + (nodeRes ? ` • Nodes ${nodeRes.start_id}–${nodeRes.end_id} (next: ${nodeRes.current_id})` : '');
    }

    function runBridgeSync() {
        const prefix = $('#bridgePrefixSelect').val();
        const catId  = parseInt($('#bridgeCategorySelect').val(), 10);
        const group  = $('#bridgeGroupByType').is(':checked') ? 1 : 0;
        $.post('api.php', {
            action: 'sync_prefix_to_kg', prefix, category_id: catId, group_by_type: group
        }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Sync failed', 'error'); return; }
            const s = res.stats;
            Forge.toast(`Synced ${s.synced} tags (${s.created_nodes} new KG nodes, ${s.linked_existing} linked)`, 'success', 4500);
            Forge.closeModal('bridgeModal');
            loadKgTree();
        }, 'json');
    }

    function cook() {
        const activeEdges = discoveredEdges.filter(e => !disabledEdgeIds.has(e.id));
        const btn = document.getElementById('btnCook');
        btn.disabled = true;

        $.ajax({
            url: 'api.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({
                action:            'cook',
                kg_endurants:      selectedEndurants,
                ingredients:       selectedVocab,
                edges:             activeEdges,
                style_tags:        selectedStyleTags,
                sketch_name:       $('#sceneNameInput').val().trim(),
                panel_count:       getPanelCountValue(),
                notes:             $('#chefNotes').val().trim(),
                desc_gen_id:       parseInt($('#descGenId').val(), 10) || 0,
                name_gen_id:       parseInt($('#nameGenId').val(), 10) || 0,
                auto_bind_tags:    $('#chkAutoBind').is(':checked'),
                auto_tag_prefix:   ($('#contractPrefixInput').val().trim() || $('#autoTagPrefix').val().trim() || 'KG').toUpperCase(),
                link_to_kg:        $('#chkLinkToKg').is(':checked'),
                inherit_frames:    $('#chkInheritFrames').is(':checked'),
            }),
            success: function(res) {
            btn.disabled = false;
            if (!res.ok) { Forge.toast(res.error || 'Cook failed', 'error', 5000); return; }
            activeSketchId = res.sketch_id;
            $('#activeSketchBadge').text(`Sketch #${res.sketch_id}`);
            $('#outRaw').val(res.description_raw);
            $('#outExpanded').val(res.description_expanded);
            Forge.toast(`Cooked Sketch #${res.sketch_id}`, 'success', 3500);
            loadHistory();
            loadKgTree();
            if (window.innerWidth < 960) {
                switchMob('right');
            } else {
                const ob = document.getElementById('mobOutBadge');
                ob.textContent = '1';
                ob.classList.remove('empty');
            }
            },
            error: function() {
                btn.disabled = false;
                Forge.toast('Network error while cooking', 'error');
            }
        });
    }

    function reExpandPreview() {
        const rawText = $('#outRaw').val();
        if (!rawText.trim()) return;
        const overrides = {};
        selectedEndurants.forEach(e => {
            if (e.tag_name && e.override.trim()) overrides[e.tag_name] = e.override.trim();
        });
        $.post('api.php', { action: 'expand_preview', raw_text: rawText, overrides }, function(res) {
            if (res.ok) {
                $('#outExpanded').val(res.expanded);
                Forge.toast('Expanded preview updated', 'success', 1500);
            }
        }, 'json');
    }

    function saveEditedSketch() {
        if (!activeSketchId) { Forge.toast('No active sketch selected', 'error'); return; }
        const rawText = $('#outRaw').val().trim();
        $.post('api.php', { action: 'update_sketch_text', sketch_id: activeSketchId, description_raw: rawText }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Update failed', 'error'); return; }
            $('#outExpanded').val(res.description_expanded);
            Forge.toast(`Updated Sketch #${activeSketchId}`, 'success');
            loadHistory();
        }, 'json');
    }

    function exportContinuityJson() {
        if (!activeSketchId) { Forge.toast('Cook or select a sketch from History first', 'error'); return; }
        $.post('api.php', { action: 'export_sketch_json', sketch_id: activeSketchId, project_prefix: activePrefix() }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Export failed', 'error'); return; }
            $('#jsonExportText').val(JSON.stringify(res.payload, null, 2));
            Forge.openModal('jsonExportModal');
        }, 'json');
    }

    function copyJsonExport() {
        navigator.clipboard.writeText($('#jsonExportText').val())
            .then(() => Forge.toast('Copied Continuity JSON', 'success'));
    }

    function downloadJsonExport() {
        const text = $('#jsonExportText').val();
        if (!text) return;
        const blob = new Blob([text], { type: 'application/json;charset=utf-8' });
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href     = url;
        a.download = `sceki3_sketch_${activeSketchId || 'export'}_${Date.now()}.json`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        Forge.toast('Downloaded JSON', 'success');
    }

    function loadHistory() {
        $.post('api.php', { action: 'recent_history' }, function(res) {
            if (!res.ok) return;
            const list = $('#historyList').empty();
            (res.rows || []).forEach(r => {
                const el = $(`
                    <div class="hist-item">
                        <div style="display:flex; justify-content:space-between; font-family:var(--mono); font-size:0.68rem;">
                            <span style="color:var(--amber); font-weight:700;">#${r.sketch_id}</span>
                            <span style="color:var(--text-dim);">${r.linked_to_kg == 1 ? '🌳 KG Linked' : ''}</span>
                        </div>
                        <div style="font-size:0.8rem; font-weight:700; color:var(--text-bright);">${Forge.escHtml(r.sketch_name)}</div>
                    </div>
                `);
                el.on('click', () => {
                    activeSketchId = r.sketch_id;
                    $('#activeSketchBadge').text(`Sketch #${r.sketch_id}`);
                    $('#outRaw').val(r.description_raw || '');
                    $('#outExpanded').val(r.description_expanded || '');
                    $('.rtab[data-rpane="inspectorPane"]').click();
                });
                list.append(el);
            });
        }, 'json');
    }

    function openSaveRecipe() {
        const hint = $('#recipeLoadedHint');
        if (activeRecipeId) {
            hint.text(`Loaded Recipe #${activeRecipeId} — Save updates it, or use Save as New.`).show();
            $('#recipeNameInput').val(activeRecipeName || '');
            $('#btnSavePrimaryRecipe').text('Save Update');
            $('#btnSaveAsNewRecipe').show();
        } else {
            hint.hide();
            $('#recipeNameInput').val('');
            $('#btnSavePrimaryRecipe').text('Save');
            $('#btnSaveAsNewRecipe').hide();
        }
        Forge.openModal('saveRecipeModal');
        $('#recipeNameInput').focus();
    }

    function confirmSaveRecipe(saveAsNew = false) {
        const name = ($('#recipeNameInput').val().trim() || activeRecipeName || '').trim();
        if (!name) { Forge.toast('Enter a recipe name', 'error'); return; }
        const targetId = (!saveAsNew && activeRecipeId) ? activeRecipeId : 0;

        $.ajax({
            url: 'api.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({
                action: 'save_recipe',
                id: targetId,
                name,
                project_category_id: null,
                notes: $('#chefNotes').val(),
                recipe: {
                    kg_endurants: selectedEndurants,
                    ingredients:  selectedVocab,
                    style_tags:   selectedStyleTags,
                    style_tag:    selectedStyleTags.join(' '),
                    panel_count:  getPanelCountValue(),
                    sketch_name:  $('#sceneNameInput').val(),
                    auto_tag_prefix: ($('#contractPrefixInput').val().trim() || 'KG').toUpperCase(),
                }
            }),
            success: function(res) {
                if (res.ok) {
                    activeRecipeId   = res.id;
                    activeRecipeName = res.name || name;
                    Forge.toast(res.updated ? `Updated Recipe #${res.id}` : `Saved Recipe #${res.id}`, 'success');
                    Forge.closeModal('saveRecipeModal');
                }
            }
        });
    }

    function openLoadRecipe() {
        Forge.openModal('loadRecipeModal');
        $.post('api.php', { action: 'list_recipes' }, function(res) {
            if (!res.ok) return;
            const body = $('#recipeListBody').empty();
            if (!(res.rows || []).length) { body.html('<div style="font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">No saved recipes.</div>'); return; }
            res.rows.forEach(r => {
                const row = $(`
                    <div class="hist-item" style="flex-direction:row; align-items:center; justify-content:space-between;">
                        <div style="flex:1; cursor:pointer;">
                            <div style="font-weight:700; font-size:0.8rem;">${Forge.escHtml(r.name)}</div>
                            <div style="font-family:var(--mono); font-size:0.64rem; color:var(--text-dim);">${Forge.escHtml(r.created_at)}</div>
                        </div>
                        <button class="mini-icon-btn" onclick="Sceki3.deleteRecipe(${r.id})"><i class="bi bi-trash"></i></button>
                    </div>
                `);
                row.children().first().on('click', () => loadRecipe(r.id));
                body.append(row);
            });
        }, 'json');
    }

    function loadRecipe(id) {
        $.post('api.php', { action: 'load_recipe', id }, function(res) {
            if (!res.ok) return;
            activeRecipeId   = id;
            activeRecipeName = res.name || '';
            const rec = res.recipe || {};
            selectedEndurants = (rec.kg_endurants || []).map(e => {
                const eid = parseInt(e.id, 10);
                const n = kgNodeMap.get(eid);
                return {
                    ...e,
                    id: eid,
                    frames: (Array.isArray(e.frames) && e.frames.length) ? e.frames : ((n && n.frames) ? n.frames : []),
                    thumb_url: e.thumb_url || (n ? n.thumb_url : null),
                    frame_id: e.frame_id || (n ? n.frame_id : null),
                };
            });
            const missingFrameIds = selectedEndurants.filter(e => !e.frames || !e.frames.length).map(e => e.id);
            if (missingFrameIds.length) {
                $.ajax({
                    url: 'api.php',
                    method: 'POST',
                    contentType: 'application/json',
                    dataType: 'json',
                    data: JSON.stringify({ action: 'fetch_kg_tree', node_ids: missingFrameIds }),
                    success: function(fRes) {
                        if (fRes && fRes.ok && Array.isArray(fRes.nodes)) {
                            fRes.nodes.forEach(n => {
                                kgNodeMap.set(parseInt(n.id, 10), n);
                                const target = selectedEndurants.find(e => e.id === parseInt(n.id, 10));
                                if (target) {
                                    target.frames    = n.frames || [];
                                    target.thumb_url = target.thumb_url || n.thumb_url || null;
                                    target.frame_id  = target.frame_id || n.frame_id || null;
                                }
                            });
                            renderEndurantTray();
                        }
                    }
                });
            }
            selectedVocab     = rec.ingredients || [];
            if (Array.isArray(rec.style_tags)) {
                selectedStyleTags = rec.style_tags.map(s => String(s).toUpperCase()).filter(Boolean);
            } else if (rec.style_tag) {
                selectedStyleTags = String(rec.style_tag).split(/[\s,]+/).map(s => s.trim().toUpperCase()).filter(Boolean);
            } else {
                selectedStyleTags = [];
            }
            persistPref('s3_style_tags', JSON.stringify(selectedStyleTags));
            renderStyleTags();

            setPanelCountValue(rec.panel_count || '');
            persistPref('s3_panel_count', getPanelCountValue());
            $('#sceneNameInput').val(rec.sketch_name || '');
            if (rec.auto_tag_prefix) { $('#contractPrefixInput').val(rec.auto_tag_prefix); $('#autoTagPrefix').val(rec.auto_tag_prefix); persistPref('s3_auto_prefix', rec.auto_tag_prefix); }
            $('#chefNotes').val(res.notes || '');
            renderEndurantTray();
            refreshPairwiseEdges();
            renderVocabTray();
            renderKgList();
            updateMobBadges();
            Forge.closeModal('loadRecipeModal');
            Forge.toast('Recipe loaded', 'success');
            if (window.innerWidth < 960) switchMob('center');
        }, 'json');
    }

    function deleteRecipe(id) {
        $.post('api.php', { action: 'delete_recipe', id }, () => openLoadRecipe(), 'json');
    }

    function randomRecipe() {
        $.ajax({ url: 'api.php', method: 'POST', contentType: 'application/json', dataType: 'json', data: JSON.stringify({ action: 'random_recipe', node_ids: kgFilterNodeIds }), success: function(res) {
            if (!res.ok) return;
            selectedEndurants = (res.kg_nodes || []).map(n => ({
                id: n.id, name: n.name, node_type: n.node_type, tag_name: n.tag_name || null,
                thumb_url: n.thumb_url || null, override: '', hard_override: false
            }));
            selectedVocab = res.ingredients || [];
            if (Array.isArray(res.style_tags)) {
                selectedStyleTags = res.style_tags;
            } else if (res.style_tag) {
                selectedStyleTags = [res.style_tag];
            }
            persistPref('s3_style_tags', JSON.stringify(selectedStyleTags));
            renderStyleTags();
            renderEndurantTray();
            refreshPairwiseEdges();
            renderVocabTray();
            renderKgList();
            updateMobBadges();
            Forge.toast('Random KG + AniVoc scene loaded!', 'success');
            if (window.innerWidth < 960) switchMob('center');
        }});
    }

    function clearAll() {
        activeRecipeId = null;
        activeRecipeName = '';
        selectedEndurants = [];
        selectedVocab = [];
        selectedStyleTags = [];
        discoveredEdges = [];
        disabledEdgeIds.clear();
        persistPref('s3_style_tags', '[]');
        $('#chefNotes').val('');
        $('#sceneNameInput').val('');
        renderStyleTags();
        renderEndurantTray();
        renderEdges();
        renderVocabTray();
        renderKgList();
        updateMobBadges();
    }

    let lastAlmanacData = null;

    function updateKgFilterButton() {
        const dot = document.getElementById('kgFilterDot');
        const txt = document.getElementById('kgFilterBtnText');
        const clr = document.getElementById('btnClearKgFilter');
        if (!dot || !txt) return;
        if (kgFilterNodeIds === null) {
            dot.classList.remove('active');
            txt.textContent = 'KG Filter: All Nodes';
            if (clr) clr.style.display = 'none';
        } else {
            dot.classList.add('active');
            txt.textContent = `KG Filter: ${kgFilterNodeIds.length} node${kgFilterNodeIds.length === 1 ? '' : 's'}`;
            if (clr) clr.style.display = 'flex';
        }
    }

    function clearKgFilter() {
        kgFilterNodeIds = null;
        try { localStorage.removeItem(KGF_STORAGE_KEY); } catch(e) {}
        updateKgFilterButton();
        loadKgTree();
        Forge.toast('KG Filter cleared — showing all nodes', 'info', 1600);
    }

    function openKgFilterModal() {
        Forge.openModal('kgFilterModal');
        const wrap = document.getElementById('kgfTreeWrap');
        if (kgfRawTree.length) {
            syncCheckedFromFilterIds();
            kgfRenderTree();
            kgfUpdateFooter();
            return;
        }
        wrap.innerHTML = '<div style="padding:24px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">Loading KG tree…</div>';
        fetch('../kg_api.php?action=fetch_tree')
            .then(r => r.json())
            .then(res => {
                if (!res.ok) {
                    wrap.innerHTML = '<div style="padding:20px; color:var(--red); font-family:var(--mono);">Failed to load tree.</div>';
                    return;
                }
                kgfRawTree = res.tree || [];
                syncCheckedFromFilterIds();
                kgfRenderTree();
                kgfUpdateFooter();
            })
            .catch(() => {
                wrap.innerHTML = '<div style="padding:20px; color:var(--red); font-family:var(--mono);">Network error.</div>';
            });
    }

    function getFolderDepth(jsId) {
        let d = 0, cur = jsId;
        while (true) {
            const node = kgfRawTree.find(n => n.id === cur);
            if (!node || !node.parent || node.parent === '#') break;
            cur = node.parent; d++;
        }
        return d;
    }

    function syncCheckedFromFilterIds() {
        if (kgFilterNodeIds === null) {
            kgfChecked = new Set(kgfRawTree.map(n => n.id));
            return;
        }
        const stored = new Set(kgFilterNodeIds.map(String));
        kgfChecked = new Set();
        kgfRawTree.forEach(n => {
            if (n.type === 'node' && stored.has(String(n.data.db_id))) {
                kgfChecked.add(n.id);
            }
        });
        const folders = kgfRawTree.filter(n => n.type === 'folder');
        folders.sort((a, b) => getFolderDepth(b.id) - getFolderDepth(a.id));
        folders.forEach(folder => {
            const children = kgfRawTree.filter(n => n.parent === folder.id);
            if (!children.length) return;
            const cc = children.filter(c => kgfChecked.has(c.id)).length;
            if (cc === children.length) kgfChecked.add(folder.id);
            else kgfChecked.delete(folder.id);
        });
    }

    function kgfSaveOpenState() {
        const open = [];
        document.querySelectorAll('#kgfTreeWrap .kgf-tree-children.open').forEach(el => {
            open.push(el.id.replace('kgfkids-', ''));
        });
        try { localStorage.setItem(KGF_OPEN_KEY, JSON.stringify(open)); } catch(e) {}
    }

    function kgfLoadOpenState() {
        try {
            const raw = localStorage.getItem(KGF_OPEN_KEY);
            if (raw) return new Set(JSON.parse(raw));
        } catch(e) {}
        return new Set(); // default collapsed on mobile for clean project overview
    }

    function kgfRenderTree() {
        const wrap = document.getElementById('kgfTreeWrap');
        const q = ($('#kgfSearchInput').val() || '').trim().toLowerCase();

        // Build parent->children map & optional search match set
        const childMap = {};
        const nodeById = {};
        kgfRawTree.forEach(n => {
            nodeById[n.id] = n;
            const p = n.parent || '#';
            if (!childMap[p]) childMap[p] = [];
            childMap[p].push(n);
        });

        let visibleSet = null;
        if (q) {
            visibleSet = new Set();
            kgfRawTree.forEach(n => {
                if ((n.text || '').toLowerCase().includes(q)) {
                    visibleSet.add(n.id);
                    // Include ancestors
                    let cur = n;
                    while (cur && cur.parent && cur.parent !== '#') {
                        visibleSet.add(cur.parent);
                        cur = nodeById[cur.parent];
                    }
                    // Include descendants if folder matched
                    if (n.type === 'folder') {
                        kgfDescendants(n.id).forEach(did => visibleSet.add(did));
                    }
                }
            });
        }

        function buildLevel(parentId, depth) {
            const children = (childMap[parentId] || []).filter(n => !visibleSet || visibleSet.has(n.id));
            if (!children.length) return '';
            const indent = depth * 14;
            let html = '';
            children.forEach(node => {
                const isFolder = node.type === 'folder';
                const jsId     = node.id;
                const checked  = kgfChecked.has(jsId);
                const subKids  = (childMap[jsId] || []).filter(n => !visibleSet || visibleSet.has(n.id));
                const hasKids  = subKids.length > 0;
                const icon     = isFolder ? '📁' : iconForType(node.data && node.data.node_type ? node.data.node_type : 'note');

                const toggleBtn = (isFolder && hasKids)
                    ? `<span class="kgf-node-toggle" data-jid="${jsId}" onclick="event.stopPropagation(); Sceki3.kgfToggleFolder('${jsId}', this)">▶</span>`
                    : `<span style="width:20px; display:inline-block; flex-shrink:0;"></span>`;

                html += `
                <div class="kgf-tree-node ${isFolder ? 'is-folder' : 'is-node'}"
                     style="padding-left:${8 + indent}px;" data-jid="${jsId}">
                    ${toggleBtn}
                    <input type="checkbox" ${checked ? 'checked' : ''}
                           onchange="Sceki3.kgfCheck('${jsId}', this.checked)">
                    <span>${icon}</span>
                    <span class="kgf-node-label" onclick="Sceki3.kgfRowClick('${jsId}', ${isFolder})">${Forge.escHtml(node.text)}</span>
                </div>`;

                if (hasKids) {
                    html += `<div class="kgf-tree-children" id="kgfkids-${jsId}">`;
                    html += buildLevel(jsId, depth + 1);
                    html += `</div>`;
                }
            });
            return html;
        }

        wrap.innerHTML = buildLevel('#', 0) || '<div style="padding:20px; text-align:center; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">No matching categories or nodes.</div>';

        const savedOpen = kgfLoadOpenState();
        wrap.querySelectorAll('.kgf-tree-children').forEach(el => {
            const jsId = el.id.replace('kgfkids-', '');
            const isOpen = q ? true : savedOpen.has(jsId);
            el.classList.toggle('open', isOpen);
            const tgl = wrap.querySelector(`.kgf-node-toggle[data-jid="${jsId}"]`);
            if (tgl) tgl.classList.toggle('open', isOpen);
        });

        // Indeterminate pass for folders
        kgfRawTree.filter(n => n.type === 'folder').forEach(folder => {
            const el = wrap.querySelector(`.kgf-tree-node[data-jid="${folder.id}"] input[type=checkbox]`);
            if (!el) return;
            const children = kgfRawTree.filter(n => n.parent === folder.id);
            if (!children.length) return;
            const cc = children.filter(c => kgfChecked.has(c.id)).length;
            el.indeterminate = (cc > 0 && cc < children.length);
        });
    }

    function kgfRowClick(jsId, isFolder) {
        if (isFolder) {
            const btn = document.querySelector(`#kgfTreeWrap .kgf-node-toggle[data-jid="${jsId}"]`);
            if (btn) kgfToggleFolder(jsId, btn);
        } else {
            const cb = document.querySelector(`#kgfTreeWrap .kgf-tree-node[data-jid="${jsId}"] input[type=checkbox]`);
            if (cb) { cb.checked = !cb.checked; kgfCheck(jsId, cb.checked); }
        }
    }

    function kgfToggleFolder(jsId, btn) {
        const kids = document.getElementById('kgfkids-' + jsId);
        if (!kids) return;
        kids.classList.toggle('open');
        btn.classList.toggle('open');
        kgfSaveOpenState();
    }

    function kgfExpandAll(open) {
        const wrap = document.getElementById('kgfTreeWrap');
        wrap.querySelectorAll('.kgf-tree-children').forEach(el => el.classList.toggle('open', open));
        wrap.querySelectorAll('.kgf-node-toggle').forEach(el => el.classList.toggle('open', open));
        kgfSaveOpenState();
    }

    function kgfDescendants(jsId) {
        const result = [jsId], queue = [jsId];
        while (queue.length) {
            const cur = queue.shift();
            kgfRawTree.filter(n => n.parent === cur).forEach(n => { result.push(n.id); queue.push(n.id); });
        }
        return result;
    }

    function kgfCheck(jsId, checked) {
        const ids = kgfDescendants(jsId);
        ids.forEach(id => { if (checked) kgfChecked.add(id); else kgfChecked.delete(id); });
        ids.forEach(id => {
            const el = document.querySelector(`#kgfTreeWrap .kgf-tree-node[data-jid="${id}"] input[type=checkbox]`);
            if (el) { el.checked = checked; el.indeterminate = false; }
        });
        kgfSyncAncestors(jsId);
        kgfUpdateFooter();
    }

    function kgfSyncAncestors(jsId) {
        const node = kgfRawTree.find(n => n.id === jsId);
        if (!node || !node.parent || node.parent === '#') return;
        const parentJid   = node.parent;
        const siblings    = kgfRawTree.filter(n => n.parent === parentJid);
        const allChecked  = siblings.every(s => kgfChecked.has(s.id));
        const noneChecked = siblings.every(s => !kgfChecked.has(s.id));
        const el = document.querySelector(`#kgfTreeWrap .kgf-tree-node[data-jid="${parentJid}"] input[type=checkbox]`);
        if (el) {
            if (allChecked)       { el.checked = true;  el.indeterminate = false; kgfChecked.add(parentJid); }
            else if (noneChecked) { el.checked = false; el.indeterminate = false; kgfChecked.delete(parentJid); }
            else                  { el.checked = false; el.indeterminate = true;  kgfChecked.delete(parentJid); }
        }
        kgfSyncAncestors(parentJid);
    }

    function kgfToggleAll() {
        kgfRawTree.forEach(n => kgfChecked.add(n.id));
        kgfRenderTree();
        kgfUpdateFooter();
    }

    function kgfUncheckAll() {
        kgfChecked.clear();
        kgfRenderTree();
        kgfUpdateFooter();
    }

    function kgfUpdateFooter() {
        const total   = kgfRawTree.filter(n => n.type === 'node').length;
        const checked = kgfRawTree.filter(n => n.type === 'node' && kgfChecked.has(n.id)).length;
        const isAll   = total > 0 && checked === total;
        const dot     = document.getElementById('kgfModalDot');
        const txt     = document.getElementById('kgfModalCountText');
        if (dot) dot.className = 'kgf-dot' + (isAll ? '' : ' active');
        if (txt) txt.textContent = isAll ? `All ${total} nodes — no filter active` : `${checked} of ${total} nodes selected`;
    }

    function applyKgFilter() {
        const total   = kgfRawTree.filter(n => n.type === 'node').length;
        const checkedNodes = kgfRawTree.filter(n => n.type === 'node' && kgfChecked.has(n.id));
        if (total > 0 && checkedNodes.length === total) {
            kgFilterNodeIds = null;
            try { localStorage.removeItem(KGF_STORAGE_KEY); } catch(e) {}
        } else {
            kgFilterNodeIds = checkedNodes.map(n => parseInt(n.data.db_id, 10)).filter(x => x > 0);
            try { localStorage.setItem(KGF_STORAGE_KEY, JSON.stringify(kgFilterNodeIds)); } catch(e) {}
        }
        updateKgFilterButton();
        Forge.closeModal('kgFilterModal');
        loadKgTree();
    }

    function openVocabOverrideModal(sourceType, sourceId) {
        const pf = activePrefix();
        $.post('api.php', {
            action: 'get_vocab_override',
            source: sourceType,
            source_id: sourceId,
            project_prefix: pf
        }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Failed to load directive', 'error'); return; }
            const it = res.item;
            $('#voSource').val(sourceType);
            $('#voSourceId').val(sourceId);
            $('#voHeaderLabel').text(`${it.label} (${it.source_table} #${it.source_id})`);
            $('#voTagBadge').text(`Continuity Tag: {${it.continuity_tag}}`);
            $('#voGlobalInput').val(it.prompt_directive || '');
            $('#voProjectTitle').text(`PROJECT OVERRIDE FOR TERRITORY: ${pf || 'NONE'}`);
            if (res.override) {
                $('#voModeSelect').val(res.override.override_mode || 'replace');
                $('#voOverrideInput').val(res.override.prompt_override || '');
            } else {
                $('#voModeSelect').val('none');
                $('#voOverrideInput').val('');
            }
            Forge.openModal('vocabOverrideModal');
        }, 'json');
    }

    function saveVocabOverride() {
        const src    = $('#voSource').val();
        const sid    = parseInt($('#voSourceId').val(), 10);
        const global = $('#voGlobalInput').val().trim();
        const pf     = activePrefix();
        const mode   = $('#voModeSelect').val();
        const ovTxt  = $('#voOverrideInput').val().trim();

        $.post('api.php', {
            action: 'save_vocab_override',
            source: src,
            source_id: sid,
            global_directive: global,
            project_prefix: pf,
            override_mode: mode,
            prompt_override: ovTxt
        }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Save failed', 'error'); return; }
            const savedTag = res.saved.continuity_tag;
            selectedVocab.forEach(v => {
                if (v.type === src && v.id === sid) {
                    v.tag_name = savedTag;
                    v.has_override = (mode !== 'none' && ovTxt !== '');
                }
            });
            renderVocabTray();
            loadVocab($('#vocabSourceSelect').val());
            Forge.closeModal('vocabOverrideModal');
            Forge.toast(`Saved {${savedTag}}!`, 'success');
        }, 'json');
    }

    function getAlmanacScopes() {
        return Array.from(document.querySelectorAll('.alm-scope:checked')).map(el => el.value);
    }

    function openAlmanacModal() {
        const pf = activePrefix();
        $('#almPrefixInput').val(pf === 'KG' ? '' : pf);
        Forge.openModal('almanacModal');
    }

    function syncVocabContinuity() {
        const scopes = getAlmanacScopes();
        if (!scopes.length) { Forge.toast('Select at least one vocabulary scope', 'error'); return; }
        $('#almStatusText').text('Syncing vocabulary tables into sceki_ingredients & continuity_entities…');
        $.post('api.php', { action: 'sync_vocab_continuity', scopes }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Sync failed', 'error'); return; }
            const s = res.stats;
            const msg = `Synced ${s.synced} tags across ${s.tables} tables (${s.created} new, ${s.updated} updated).`;
            $('#almStatusText').text(msg);
            Forge.toast(msg, 'success', 4000);
            loadVocab($('#vocabSourceSelect').val());
        }, 'json');
    }

    function generateAlmanacPreview() {
        const scopes = getAlmanacScopes();
        const pf = ($('#almPrefixInput').val() || '').trim().toUpperCase();
        $('#almStatusText').text('Generating Almanac…');
        $.post('api.php', { action: 'export_almanac', project_prefix: pf, scopes }, function(res) {
            if (!res.ok) { Forge.toast(res.error || 'Export failed', 'error'); return; }
            lastAlmanacData = res;
            $('#almStatusText').text(`Built Almanac with ${res.total_tags} synced Continuity tags (${pf || 'GLOBAL'}).`);
            $('#almOutputBox').val(res.markdown || '');
        }, 'json');
    }

    function copyAlmanac() {
        const txt = $('#almOutputBox').val();
        if (!txt) return;
        navigator.clipboard.writeText(txt).then(() => Forge.toast('Copied Almanac', 'success'));
    }

    function downloadAlmanac(fmt) {
        if (!lastAlmanacData) {
            generateAlmanacPreview();
            Forge.toast('Building Almanac first—tap again once ready', 'info');
            return;
        }
        const pf = ($('#almPrefixInput').val() || 'GLOBAL').trim().toUpperCase() || 'GLOBAL';
        const isJson = fmt === 'json';
        const content = isJson ? JSON.stringify(lastAlmanacData.json_seed, null, 2) : (lastAlmanacData.markdown || '');
        const blob = new Blob([content], { type: isJson ? 'application/json;charset=utf-8' : 'text/markdown;charset=utf-8' });
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href     = url;
        a.download = isJson ? `cruzz_vocab_seed_${pf}.json` : `writers_room_almanac_${pf}.md`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    }

    return {
        init, switchMob, saveConfig, hasEndurant, addEndurantById, removeEndurant, cycleNodeFrame, addStyleTag, removeStyleTag,
        toggleVocabByKey, openBindModal, confirmBindTag, openBridgeModal, bridgeToggleFolder, bridgeExpandAll, selectBridgeCategory, updateBridgeReservationPreview, runBridgeSync,
        cook, reExpandPreview, saveEditedSketch, exportContinuityJson, copyJsonExport, downloadJsonExport,
        openVocabOverrideModal, saveVocabOverride, openAlmanacModal, syncVocabContinuity, generateAlmanacPreview, copyAlmanac, downloadAlmanac,
        openKgFilterModal, clearKgFilter, applyKgFilter, kgfToggleFolder, kgfExpandAll, kgfCheck, kgfRowClick, kgfToggleAll, kgfUncheckAll,
        openSaveRecipe, confirmSaveRecipe, openLoadRecipe, deleteRecipe,
        randomRecipe, clearAll,
        _setOverride: (i, val) => { if (selectedEndurants[i]) selectedEndurants[i].override = val; },
        _setHard:     (i, val) => { if (selectedEndurants[i]) selectedEndurants[i].hard_override = val; },
        _rmVocab:     (i) => { selectedVocab.splice(i, 1); renderVocabTray(); updateMobBadges(); },
    };
})();

document.addEventListener('DOMContentLoaded', () => Sceki3.init());
</script>
<script type="module">
    import PhotoSwipeLightbox from 'https://cdn.jsdelivr.net/npm/photoswipe@5/dist/photoswipe-lightbox.esm.js';

    let s3LightboxList = [];
    window.initScekiLightbox = () => {
        s3LightboxList.forEach(lb => { try { lb.destroy(); } catch(e) {} });
        s3LightboxList = [];
        ['#kgNodeList', '#endurantTray'].forEach(sel => {
            if (!document.querySelector(sel)) return;
            const lb = new PhotoSwipeLightbox({
                gallery: sel,
                children: 'a.s3-pswp-item',
                pswpModule: () => import('https://cdn.jsdelivr.net/npm/photoswipe@5/dist/photoswipe.esm.js'),
                initialZoomLevel: 'fit',
                secondaryZoomLevel: 1
            });
            lb.init();
            s3LightboxList.push(lb);
        });
    };
    document.addEventListener('DOMContentLoaded', () => {
        if (window.initScekiLightbox) window.initScekiLightbox();
    });
</script>
<?php echo $eruda ?? ''; ?>
</body>
</html>