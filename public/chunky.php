<?php
// public/chunky.php
// ─────────────────────────────────────────────────────────────────────────────
// CHUNKY — Fast Client-Side Text & Payload Chunker
// Matches SAGE Studio design system (no tabs). Splits large 300KB+ pastes or
// files into copy/download-ready chunks for paste-limited AI chats.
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
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Chunky — SAGE</title>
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
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
  height: 100%; background: var(--bg); color: var(--text);
  font-family: var(--sans); font-size: 14px; line-height: 1.5;
  -webkit-font-smoothing: antialiased; touch-action: manipulation;
}
::-webkit-scrollbar { width: 5px; height: 5px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }

.ch-shell { display: flex; flex-direction: column; min-height: 100dvh; }

/* Header */
.st-header {
  height: 52px; position: sticky; top: 0; z-index: 50;
  display: flex; align-items: center; justify-content: space-between;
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
  background: var(--card); color: var(--text-dim); font-family: var(--mono); font-size: 0.72rem;
  cursor: pointer; display: inline-flex; align-items: center; gap: 5px; text-decoration: none;
  transition: all 0.15s;
}
.btn-hdr:hover { border-color: var(--teal); color: var(--teal); }

/* Main Content */
.ch-main { flex: 1; padding: 14px; }
.st-container { max-width: 820px; margin: 0 auto; display: flex; flex-direction: column; gap: 14px; padding-bottom: 40px; }

.st-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 14px;
}
.st-section-head {
  display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;
}
.st-section-title {
  font-family: var(--mono); font-size: 0.7rem; color: var(--teal); text-transform: uppercase;
  letter-spacing: 1.4px; font-weight: 700;
}
.stat-pill {
  font-family: var(--mono); font-size: 0.68rem; color: var(--text-dim);
  background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 2px 9px;
}

.f-label {
  display: block; font-family: var(--mono); font-size: 0.66rem; color: var(--text-dim);
  text-transform: uppercase; letter-spacing: 1px; margin-bottom: 5px;
}
.f-input, .f-select, .f-textarea {
  width: 100%; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
  color: var(--text-bright); font-family: var(--mono); font-size: 16px; padding: 9px 11px;
}
.f-textarea {
  font-size: 13px; min-height: 150px; max-height: 45vh; resize: vertical; line-height: 1.45;
}
.f-input:focus, .f-select:focus, .f-textarea:focus { outline: none; border-color: var(--teal); }

.btn-row { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.btn-sec {
  padding: 6px 11px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--surface);
  color: var(--text); font-family: var(--mono); font-size: 0.7rem; cursor: pointer;
  display: inline-flex; align-items: center; gap: 5px; transition: all 0.15s;
}
.btn-sec:hover { border-color: var(--teal); color: var(--teal); }
.btn-sec.danger:hover { border-color: var(--red); color: var(--red); }

.preset-row { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
.preset-pill {
  padding: 4px 10px; border-radius: 14px; border: 1px solid var(--border);
  background: var(--surface); color: var(--text-dim); font-family: var(--mono); font-size: 0.68rem;
  cursor: pointer; transition: all 0.15s;
}
.preset-pill:hover, .preset-pill.active {
  border-color: var(--teal); background: var(--teal-dim); color: var(--teal); font-weight: 700;
}

.ctrl-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media (max-width: 520px) {
  .ctrl-grid { grid-template-columns: 1fr; }
}

.btn-launch {
  width: 100%; padding: 12px 16px; border-radius: var(--radius); border: none;
  background: var(--teal); color: #000; font-family: var(--mono); font-size: 0.82rem;
  font-weight: 700; text-transform: uppercase; letter-spacing: 1px; cursor: pointer;
  display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 12px;
  transition: filter 0.15s;
}
.btn-launch:hover { filter: brightness(1.1); }

/* Chunk Cards */
.chunks-summary {
  display: none; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
  padding: 10px 14px; background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius);
}
.chunks-summary.show { display: flex; }

.chunk-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius-lg);
  padding: 12px 14px; display: flex; flex-direction: column; gap: 9px; transition: border-color 0.2s;
}
.chunk-card.copied {
  border-color: var(--green);
  box-shadow: inset 3px 0 0 var(--green);
}
.chunk-head {
  display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
}
.chunk-title {
  font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--text-bright);
  display: flex; align-items: center; gap: 7px;
}
.chunk-meta {
  font-family: var(--mono); font-size: 0.66rem; color: var(--text-dim);
}
.chunk-actions { display: flex; gap: 6px; align-items: center; }
.btn-copy {
  padding: 6px 12px; border-radius: var(--radius); border: 1px solid var(--teal);
  background: var(--teal-dim); color: var(--teal); font-family: var(--mono); font-size: 0.7rem;
  font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;
}
.btn-copy:hover { background: var(--teal); color: #000; }
.chunk-card.copied .btn-copy {
  border-color: var(--green); background: var(--green-dim); color: var(--green);
}
.chunk-card.copied .btn-copy:hover {
  background: var(--green); color: #000;
}
.chunk-ta {
  width: 100%; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
  color: var(--text); font-family: var(--mono); font-size: 12.5px; line-height: 1.45;
  padding: 8px 10px; resize: vertical; min-height: 96px;
}
.chunk-ta:focus { outline: none; border-color: var(--teal); }

.toast-box { position: fixed; bottom: 18px; right: 18px; z-index: 9999; display: flex; flex-direction: column; gap: 6px; pointer-events: none; }
.toast { padding: 8px 14px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--teal); font-family: var(--mono); font-size: 0.74rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.45); pointer-events: all; }
.toast.error { border-color: var(--red); color: var(--red); }
</style>
</head>
<body>
<div class="ch-shell">
  <header class="st-header">
    <div class="st-brand">
      <div class="st-brand-badge"><i class="bi bi-scissors"></i></div>
      <span>Chunky</span>
    </div>
    <div class="st-header-actions">
      <button class="btn-hdr" id="btnTopClear" onclick="CH.clearAll()" title="Clear &amp; start fresh session" style="color:var(--red);"><i class="bi bi-arrow-counterclockwise"></i> Clear</button>
      <button class="btn-hdr" id="btnTheme" onclick="CH.toggleTheme()" title="Toggle Theme">🌙</button>
      <a href="/studio.php" class="btn-hdr" title="SAGE Studio"><i class="bi bi-stars"></i> Studio</a>
    </div>
  </header>

  <main class="ch-main">
    <div class="st-container">
      <!-- 1. INPUT -->
      <section class="st-card">
        <div class="st-section-head">
          <div class="st-section-title">1. Input Text</div>
          <span class="stat-pill" id="inputStats">0 B · 0 chars</span>
        </div>

        <div class="btn-row" style="margin-bottom:8px;">
          <button type="button" class="btn-sec" onclick="CH.attachFile()"><i class="bi bi-paperclip"></i> Attach File</button>
          <button type="button" class="btn-sec" onclick="CH.pasteFromClipboard()"><i class="bi bi-clipboard-plus"></i> Paste</button>
          <button type="button" class="btn-sec danger" style="margin-left:auto;" onclick="CH.clearAll()"><i class="bi bi-trash"></i> Clear</button>
        </div>

        <textarea class="f-textarea" id="sourceText" placeholder="Paste your 300KB+ text here, or tap Attach File..." oninput="CH.onSourceInput()"></textarea>
      </section>

      <!-- 2. CHUNK SETTINGS -->
      <section class="st-card">
        <div class="st-section-head">
          <div class="st-section-title">2. Chunk Settings</div>
        </div>

        <div class="preset-row" id="presetRow">
          <button type="button" class="preset-pill" data-kb="25" onclick="CH.setPresetKb(25)">25 KB</button>
          <button type="button" class="preset-pill" data-kb="45" onclick="CH.setPresetKb(45)">45 KB</button>
          <button type="button" class="preset-pill" data-kb="48" onclick="CH.setPresetKb(48)">48 KB</button>
          <button type="button" class="preset-pill" data-kb="50" onclick="CH.setPresetKb(50)">50 KB</button>
          <button type="button" class="preset-pill" data-kb="100" onclick="CH.setPresetKb(100)">100 KB</button>
        </div>

        <div class="ctrl-grid">
          <div>
            <label class="f-label" for="chunkSize">Max Size</label>
            <input type="number" class="f-input" id="chunkSize" value="48" min="1" step="1" onchange="CH.savePrefs(); CH.autoResplit();">
          </div>
          <div>
            <label class="f-label" for="chunkUnit">Unit</label>
            <select class="f-select" id="chunkUnit" onchange="CH.savePrefs(); CH.syncPresetHighlight(); CH.autoResplit();">
              <option value="kb">KB (UTF-8 Bytes × 1024)</option>
              <option value="chars">Characters</option>
            </select>
          </div>
          <div>
            <label class="f-label" for="splitMode">Boundary Mode</label>
            <select class="f-select" id="splitMode" onchange="CH.savePrefs(); CH.autoResplit();">
              <option value="lines">Smart (Keep Lines Intact)</option>
              <option value="exact">Exact Cut</option>
            </select>
          </div>
          <div>
            <label class="f-label" for="wrapperMode">GPT Part Header</label>
            <select class="f-select" id="wrapperMode" onchange="CH.savePrefs(); CH.autoResplit();">
              <option value="none">None (Raw Text)</option>
              <option value="simple">Simple ([PART i/N])</option>
              <option value="gpt_hold">GPT Multi-Paste (Wait for all parts)</option>
            </select>
          </div>
        </div>

        <button type="button" class="btn-launch" onclick="CH.splitNow()">
          <i class="bi bi-scissors"></i> Split Into Chunks
        </button>
      </section>

      <!-- 3. OUTPUT CHUNKS -->
      <div class="chunks-summary" id="chunksSummary">
        <div style="font-family:var(--mono); font-size:0.74rem; color:var(--text-bright);" id="chunksSummaryText"></div>
        <div class="btn-row">
          <button type="button" class="btn-sec" id="btnCopyNext" onclick="CH.copyNextUncopied()"><i class="bi bi-skip-forward"></i> Copy Next</button>
          <button type="button" class="btn-sec" style="border-color:var(--amber); color:var(--amber);" onclick="CH.downloadAllZip()"><i class="bi bi-file-earmark-zip"></i> Download All (.zip)</button>
        </div>
      </div>

      <div id="chunksList" style="display:flex; flex-direction:column; gap:10px;"></div>
    </div>
  </main>
</div>

<div class="toast-box" id="toastBox"></div>

<script>
const CH = (() => {
  const encoder = new TextEncoder();
  const PREFS_LS_KEY = 'chunky_prefs';
  const SESSION_LS_KEY = 'chunky_session_v1';
  const IDB_NAME = 'chunky_store';
  const IDB_STORE = 'sessions';
  const IDB_KEY = 'active';

  let currentChunks = [];
  let copiedSet = new Set();
  let sourceFilename = 'chunk';
  let saveTimer = null;

  function toast(msg, type = 'info') {
    const box = document.getElementById('toastBox');
    const el = document.createElement('div');
    el.className = 'toast' + (type === 'error' ? ' error' : '');
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transition = 'opacity 0.25s';
      setTimeout(() => el.remove(), 250);
    }, 2400);
  }

  function fmtBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(2) + ' MB';
  }

  function byteLen(str) {
    return encoder.encode(str).length;
  }

  function openIdb() {
    return new Promise((resolve, reject) => {
      if (!window.indexedDB) return reject(new Error('No IndexedDB'));
      const req = indexedDB.open(IDB_NAME, 1);
      req.onupgradeneeded = () => {
        if (!req.result.objectStoreNames.contains(IDB_STORE)) {
          req.result.createObjectStore(IDB_STORE);
        }
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }

  async function idbPut(text) {
    try {
      const db = await openIdb();
      await new Promise((resolve, reject) => {
        const tx = db.transaction(IDB_STORE, 'readwrite');
        tx.objectStore(IDB_STORE).put(text, IDB_KEY);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
      });
      db.close();
    } catch (e) {}
  }

  async function idbGet() {
    try {
      const db = await openIdb();
      const val = await new Promise((resolve) => {
        const tx = db.transaction(IDB_STORE, 'readonly');
        const r = tx.objectStore(IDB_STORE).get(IDB_KEY);
        r.onsuccess = () => resolve(r.result || '');
        r.onerror = () => resolve('');
      });
      db.close();
      return String(val || '');
    } catch (e) {
      return '';
    }
  }

  async function idbDelete() {
    try {
      const db = await openIdb();
      await new Promise((resolve) => {
        const tx = db.transaction(IDB_STORE, 'readwrite');
        tx.objectStore(IDB_STORE).delete(IDB_KEY);
        tx.oncomplete = () => resolve();
        tx.onerror = () => resolve();
      });
      db.close();
    } catch (e) {}
  }

  function saveSession() {
    const el = document.getElementById('sourceText');
    const text = el ? el.value : '';
    if (!text) {
      try { localStorage.removeItem(SESSION_LS_KEY); } catch (e) {}
      idbDelete();
      return;
    }
    const meta = {
      filename: sourceFilename,
      hasChunks: currentChunks.length > 0,
      copied: Array.from(copiedSet),
      updatedAt: Date.now()
    };
    try {
      localStorage.setItem(SESSION_LS_KEY, JSON.stringify({ ...meta, text, storage: 'ls' }));
      idbDelete();
    } catch (e) {
      // Fallback to IndexedDB if payload exceeds ~5MB localStorage quota
      try {
        localStorage.setItem(SESSION_LS_KEY, JSON.stringify({ ...meta, text: '', storage: 'idb' }));
      } catch (e2) {}
      idbPut(text);
    }
  }

  function scheduleSaveSession() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(saveSession, 200);
  }

  async function restoreSession() {
    let raw = null;
    try { raw = localStorage.getItem(SESSION_LS_KEY); } catch (e) {}
    if (!raw) return;

    let sess = null;
    try { sess = JSON.parse(raw); } catch (e) { return; }
    if (!sess) return;

    let text = typeof sess.text === 'string' ? sess.text : '';
    if (sess.storage === 'idb' && !text) {
      text = await idbGet();
    }
    if (!text) return;

    document.getElementById('sourceText').value = text;
    sourceFilename = sess.filename || 'chunk';
    updateInputStats();

    if (sess.hasChunks) {
      const sizeNum = Math.max(1, parseInt(document.getElementById('chunkSize').value, 10) || 48);
      const unit = document.getElementById('chunkUnit').value;
      const mode = document.getElementById('splitMode').value;
      const wrapper = document.getElementById('wrapperMode').value;
      const limit = unit === 'kb' ? sizeNum * 1024 : sizeNum;

      currentChunks = computeChunks(text, limit, unit, mode, wrapper);
      copiedSet = new Set(
        Array.isArray(sess.copied)
          ? sess.copied.map(Number).filter(i => Number.isInteger(i) && i >= 0 && i < currentChunks.length)
          : []
      );
      renderChunks();
      toast(`Restored ${currentChunks.length} chunk(s) (${copiedSet.size} copied)`);
    } else {
      toast(`Restored ${fmtBytes(byteLen(text))} input`);
    }
  }

  function toggleTheme() {
    const cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', cur);
    try { localStorage.setItem('spw_theme', cur); } catch (e) {}
    document.getElementById('btnTheme').textContent = cur === 'light' ? '☀️' : '🌙';
  }

  function savePrefs() {
    try {
      localStorage.setItem(PREFS_LS_KEY, JSON.stringify({
        size: document.getElementById('chunkSize').value,
        unit: document.getElementById('chunkUnit').value,
        mode: document.getElementById('splitMode').value,
        wrapper: document.getElementById('wrapperMode').value,
      }));
    } catch (e) {}
  }

  function loadPrefs() {
    try {
      const raw = localStorage.getItem(PREFS_LS_KEY);
      if (!raw) return;
      const p = JSON.parse(raw);
      if (p.size) document.getElementById('chunkSize').value = p.size;
      if (p.unit) document.getElementById('chunkUnit').value = p.unit;
      if (p.mode) document.getElementById('splitMode').value = p.mode;
      if (p.wrapper) document.getElementById('wrapperMode').value = p.wrapper;
    } catch (e) {}
  }

  function syncPresetHighlight() {
    const unit = document.getElementById('chunkUnit').value;
    const val = parseInt(document.getElementById('chunkSize').value, 10) || 0;
    document.querySelectorAll('#presetRow .preset-pill').forEach(btn => {
      const kb = parseInt(btn.dataset.kb, 10);
      btn.classList.toggle('active', unit === 'kb' && kb === val);
    });
  }

  function setPresetKb(kb) {
    document.getElementById('chunkUnit').value = 'kb';
    document.getElementById('chunkSize').value = String(kb);
    savePrefs();
    syncPresetHighlight();
    autoResplit();
  }

  let statsTimer = null;
  function onSourceInput() {
    clearTimeout(statsTimer);
    statsTimer = setTimeout(updateInputStats, 120);
    scheduleSaveSession();
  }

  function updateInputStats() {
    const val = document.getElementById('sourceText').value || '';
    const chars = val.length;
    const bytes = byteLen(val);
    const lines = val ? val.split('\n').length : 0;
    document.getElementById('inputStats').textContent =
      `${fmtBytes(bytes)} · ${chars.toLocaleString()} chars · ${lines.toLocaleString()} lines`;
  }

  function attachFile() {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = '.txt,.md,.json,.csv,.sql,.log,.xml,.php,.py,.js,text/*';
    inp.onchange = () => {
      const file = (inp.files || [])[0];
      if (!file) return;
      sourceFilename = (file.name.replace(/\.[^.]+$/, '') || 'chunk').replace(/[^a-zA-Z0-9_-]+/g, '_');
      const reader = new FileReader();
      reader.onload = (e) => {
        document.getElementById('sourceText').value = String(e.target.result || '');
        updateInputStats();
        splitNow();
        toast(`Loaded ${file.name}`);
      };
      reader.readAsText(file);
    };
    inp.click();
  }

  async function pasteFromClipboard() {
    try {
      if (!navigator.clipboard || !navigator.clipboard.readText) {
        toast('Use long-press Paste inside the text box', 'error');
        return;
      }
      const txt = await navigator.clipboard.readText();
      if (!txt) {
        toast('Clipboard is empty', 'error');
        return;
      }
      document.getElementById('sourceText').value = txt;
      updateInputStats();
      splitNow();
      toast('Pasted from clipboard');
    } catch (e) {
      toast('Browser blocked clipboard read — paste directly in box', 'error');
    }
  }

  function clearAll() {
    clearTimeout(saveTimer);
    document.getElementById('sourceText').value = '';
    sourceFilename = 'chunk';
    currentChunks = [];
    copiedSet.clear();
    updateInputStats();
    document.getElementById('chunksList').innerHTML = '';
    document.getElementById('chunksSummary').classList.remove('show');
    saveSession();
    window.scrollTo({ top: 0, behavior: 'smooth' });
    toast('Session cleared');
  }

  function findMaxCharIndexForBytes(str, startIdx, maxBytes) {
    let lo = startIdx + 1;
    let hi = Math.min(str.length, startIdx + maxBytes);
    let best = lo;

    if (byteLen(str.slice(startIdx)) <= maxBytes) {
      return str.length;
    }

    while (lo <= hi) {
      let mid = (lo + hi) >> 1;
      if (mid < str.length) {
        const code = str.charCodeAt(mid);
        if (code >= 0xDC00 && code <= 0xDFFF) mid--;
      }
      if (mid <= startIdx) mid = startIdx + 1;

      const b = byteLen(str.slice(startIdx, mid));
      if (b <= maxBytes) {
        best = mid;
        lo = mid + 1;
      } else {
        hi = mid - 1;
      }
    }
    return best;
  }

  function sliceOversizedText(str, maxLimit, unit, smart) {
    const out = [];
    let pos = 0;
    while (pos < str.length) {
      let end;
      if (unit === 'chars') {
        end = Math.min(str.length, pos + maxLimit);
      } else {
        end = findMaxCharIndexForBytes(str, pos, maxLimit);
      }
      if (smart && end < str.length) {
        const windowStart = Math.max(pos + 1, end - Math.floor((end - pos) * 0.15));
        const slice = str.slice(pos, end);
        const ws = Math.max(slice.lastIndexOf(' '), slice.lastIndexOf(','));
        if (ws > (windowStart - pos)) {
          end = pos + ws + 1;
        }
      }
      if (end <= pos) end = pos + 1;
      out.push(str.slice(pos, end));
      pos = end;
    }
    return out;
  }

  function computeChunks(text, limit, unit, mode, wrapperMode) {
    const reserve = wrapperMode === 'gpt_hold' ? 220 : (wrapperMode === 'simple' ? 40 : 0);
    const effLimit = Math.max(256, limit - reserve);

    let rawBodies = [];
    if (mode === 'exact') {
      rawBodies = sliceOversizedText(text, effLimit, unit, false);
    } else {
      const lines = text.split('\n');
      let buf = [];
      let bufSize = 0;

      for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const lineSize = unit === 'chars' ? line.length : byteLen(line);
        const sepSize = buf.length > 0 ? 1 : 0;

        if (lineSize > effLimit) {
          if (buf.length > 0) {
            rawBodies.push(buf.join('\n'));
            buf = [];
            bufSize = 0;
          }
          const subParts = sliceOversizedText(line, effLimit, unit, true);
          for (const sp of subParts) rawBodies.push(sp);
          continue;
        }

        if (buf.length > 0 && (bufSize + sepSize + lineSize) > effLimit) {
          rawBodies.push(buf.join('\n'));
          buf = [line];
          bufSize = lineSize;
        } else {
          buf.push(line);
          bufSize += sepSize + lineSize;
        }
      }
      if (buf.length > 0) {
        rawBodies.push(buf.join('\n'));
      }
    }

    const total = rawBodies.length;
    return rawBodies.map((body, idx) => {
      const num = idx + 1;
      if (wrapperMode === 'simple') {
        return `=== PART ${num}/${total} ===\n${body}`;
      }
      if (wrapperMode === 'gpt_hold') {
        if (num < total) {
          return `[PART ${num}/${total} — Paste in progress. Reply ONLY "READY ${num}/${total}" and wait for all ${total} parts before responding.]\n\n${body}`;
        }
        return `[PART ${num}/${total} — FINAL PART. You now have all ${total} parts. Proceed with the complete input.]\n\n${body}`;
      }
      return body;
    });
  }

  function autoResplit() {
    if (currentChunks.length > 0 && document.getElementById('sourceText').value.trim() !== '') {
      splitNow(true);
    }
  }

  function splitNow(quiet = false) {
    const text = document.getElementById('sourceText').value;
    if (!text) {
      if (!quiet) toast('Paste or attach some text first', 'error');
      return;
    }

    const sizeNum = Math.max(1, parseInt(document.getElementById('chunkSize').value, 10) || 48);
    const unit = document.getElementById('chunkUnit').value;
    const mode = document.getElementById('splitMode').value;
    const wrapper = document.getElementById('wrapperMode').value;
    const limit = unit === 'kb' ? sizeNum * 1024 : sizeNum;

    copiedSet.clear();
    currentChunks = computeChunks(text, limit, unit, mode, wrapper);
    renderChunks();
    saveSession();
    if (!quiet) {
      toast(`Split into ${currentChunks.length} chunk(s)`);
    }
  }

  function updateCopyNextLabel() {
    const btn = document.getElementById('btnCopyNext');
    if (!btn || !currentChunks.length) return;
    const nextIdx = currentChunks.findIndex((_, i) => !copiedSet.has(i));
    if (nextIdx === -1) {
      btn.innerHTML = '<i class="bi bi-check2-all"></i> All Copied (Copy #1)';
    } else {
      btn.innerHTML = `<i class="bi bi-skip-forward"></i> Copy Next (#${nextIdx + 1})`;
    }
  }

  function renderChunks() {
    const list = document.getElementById('chunksList');
    const summary = document.getElementById('chunksSummary');
    const summaryText = document.getElementById('chunksSummaryText');

    if (!currentChunks.length) {
      list.innerHTML = '';
      summary.classList.remove('show');
      return;
    }

    const totalBytes = currentChunks.reduce((acc, c) => acc + byteLen(c), 0);
    summaryText.textContent = `${currentChunks.length} chunk(s) · ${fmtBytes(totalBytes)} total`;
    summary.classList.add('show');

    list.innerHTML = currentChunks.map((chunk, i) => {
      const b = byteLen(chunk);
      const lineCount = chunk.split('\n').length;
      const rows = Math.max(4, Math.min(9, lineCount));
      const isCopied = copiedSet.has(i);
      return `
        <div class="chunk-card ${isCopied ? 'copied' : ''}" id="chunkCard_${i}">
          <div class="chunk-head">
            <div>
              <div class="chunk-title">
                <span>Chunk ${i + 1} / ${currentChunks.length}</span>
                ${isCopied ? '<span class="copied-tag" style="color:var(--green);font-size:0.68rem;">✓ Copied</span>' : ''}
              </div>
              <div class="chunk-meta">${fmtBytes(b)} · ${chunk.length.toLocaleString()} chars · ${lineCount.toLocaleString()} lines</div>
            </div>
            <div class="chunk-actions">
              <button type="button" class="btn-copy" onclick="CH.copyChunk(${i})">
                <i class="bi ${isCopied ? 'bi-check2' : 'bi-clipboard'}"></i> ${isCopied ? 'Copied' : 'Copy'}
              </button>
              <button type="button" class="btn-sec" onclick="CH.downloadChunk(${i})" title="Download .txt">
                <i class="bi bi-download"></i>
              </button>
            </div>
          </div>
          <textarea class="chunk-ta" id="chunkTa_${i}" rows="${rows}" readonly onclick="this.select()">${escapeHtml(chunk)}</textarea>
        </div>
      `;
    }).join('');

    updateCopyNextLabel();
  }

  async function copyChunk(idx) {
    const text = currentChunks[idx];
    if (text === undefined) return;

    let ok = false;
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        ok = true;
      }
    } catch (e) {}

    if (!ok) {
      const tmp = document.createElement('textarea');
      tmp.value = text;
      tmp.style.cssText = 'position:fixed;top:0;left:-9999px;opacity:0;';
      document.body.appendChild(tmp);
      tmp.focus();
      tmp.select();
      tmp.setSelectionRange(0, text.length);
      try { ok = document.execCommand('copy'); } catch (e) {}
      tmp.remove();
    }

    if (ok) {
      copiedSet.add(idx);
      const card = document.getElementById(`chunkCard_${idx}`);
      if (card) {
        card.classList.add('copied');
        const title = card.querySelector('.chunk-title');
        if (title && !title.querySelector('.copied-tag')) {
          title.innerHTML = `<span>Chunk ${idx + 1} / ${currentChunks.length}</span><span class="copied-tag" style="color:var(--green);font-size:0.68rem;">✓ Copied</span>`;
        }
        const btn = card.querySelector('.btn-copy');
        if (btn) btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
      }
      updateCopyNextLabel();
      saveSession();
      toast(`Copied Chunk ${idx + 1}/${currentChunks.length} (${fmtBytes(byteLen(text))})`);
    } else {
      toast('Copy failed — tap inside box to select manually', 'error');
    }
  }

  function copyNextUncopied() {
    if (!currentChunks.length) return;
    let nextIdx = currentChunks.findIndex((_, i) => !copiedSet.has(i));
    if (nextIdx === -1) nextIdx = 0;
    const card = document.getElementById(`chunkCard_${nextIdx}`);
    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    copyChunk(nextIdx);
  }

  const CRC_TABLE = (() => {
    const t = new Uint32Array(256);
    for (let i = 0; i < 256; i++) {
      let c = i;
      for (let k = 0; k < 8; k++) c = (c & 1) ? (0xEDB88320 ^ (c >>> 1)) : (c >>> 1);
      t[i] = c >>> 0;
    }
    return t;
  })();

  function crc32(bytes) {
    let crc = 0xFFFFFFFF;
    for (let i = 0; i < bytes.length; i++) {
      crc = CRC_TABLE[(crc ^ bytes[i]) & 0xFF] ^ (crc >>> 8);
    }
    return (crc ^ 0xFFFFFFFF) >>> 0;
  }

  function buildZipBlob(files) {
    const now = new Date();
    const dosTime = ((now.getHours() & 0x1F) << 11) | ((now.getMinutes() & 0x3F) << 5) | ((now.getSeconds() >> 1) & 0x1F);
    const dosDate = (((Math.max(1980, now.getFullYear()) - 1980) & 0x7F) << 9) | (((now.getMonth() + 1) & 0x0F) << 5) | (now.getDate() & 0x1F);

    const localParts = [];
    const centralParts = [];
    let offset = 0;
    let cdSize = 0;

    for (const f of files) {
      const nameBytes = encoder.encode(f.name);
      const dataBytes = encoder.encode(f.content);
      const crc = crc32(dataBytes);

      const lh = new ArrayBuffer(30);
      const lv = new DataView(lh);
      lv.setUint32(0, 0x04034b50, true);
      lv.setUint16(4, 20, true);
      lv.setUint16(6, 0x0800, true);
      lv.setUint16(8, 0, true);
      lv.setUint16(10, dosTime, true);
      lv.setUint16(12, dosDate, true);
      lv.setUint32(14, crc, true);
      lv.setUint32(18, dataBytes.length, true);
      lv.setUint32(22, dataBytes.length, true);
      lv.setUint16(26, nameBytes.length, true);
      lv.setUint16(28, 0, true);

      localParts.push(new Uint8Array(lh), nameBytes, dataBytes);

      const ch = new ArrayBuffer(46);
      const cv = new DataView(ch);
      cv.setUint32(0, 0x02014b50, true);
      cv.setUint16(4, 20, true);
      cv.setUint16(6, 20, true);
      cv.setUint16(8, 0x0800, true);
      cv.setUint16(10, 0, true);
      cv.setUint16(12, dosTime, true);
      cv.setUint16(14, dosDate, true);
      cv.setUint32(16, crc, true);
      cv.setUint32(20, dataBytes.length, true);
      cv.setUint32(24, dataBytes.length, true);
      cv.setUint16(28, nameBytes.length, true);
      cv.setUint16(30, 0, true);
      cv.setUint16(32, 0, true);
      cv.setUint16(34, 0, true);
      cv.setUint16(36, 0, true);
      cv.setUint32(38, 0, true);
      cv.setUint32(42, offset, true);

      centralParts.push(new Uint8Array(ch), nameBytes);

      offset += 30 + nameBytes.length + dataBytes.length;
      cdSize += 46 + nameBytes.length;
    }

    const eocd = new ArrayBuffer(22);
    const ev = new DataView(eocd);
    ev.setUint32(0, 0x06054b50, true);
    ev.setUint16(4, 0, true);
    ev.setUint16(6, 0, true);
    ev.setUint16(8, files.length, true);
    ev.setUint16(10, files.length, true);
    ev.setUint32(12, cdSize, true);
    ev.setUint32(16, offset, true);
    ev.setUint16(20, 0, true);

    return new Blob([...localParts, ...centralParts, new Uint8Array(eocd)], { type: 'application/zip' });
  }

  function downloadAllZip() {
    if (!currentChunks.length) {
      toast('Split text into chunks first', 'error');
      return;
    }
    const tot = String(currentChunks.length).padStart(2, '0');
    const files = currentChunks.map((content, idx) => {
      const pad = String(idx + 1).padStart(2, '0');
      return { name: `${sourceFilename}_part_${pad}_of_${tot}.txt`, content };
    });
    const zipBlob = buildZipBlob(files);
    const url = URL.createObjectURL(zipBlob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${sourceFilename}_chunks.zip`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
    toast(`Downloaded ${currentChunks.length} chunk(s) as ZIP`);
  }

  function downloadChunk(idx) {
    const text = currentChunks[idx];
    if (text === undefined) return;
    const pad = String(idx + 1).padStart(2, '0');
    const tot = String(currentChunks.length).padStart(2, '0');
    const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${sourceFilename}_part_${pad}_of_${tot}.txt`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  async function init() {
    const t = localStorage.getItem('spw_theme');
    document.getElementById('btnTheme').textContent = t === 'light' ? '☀️' : '🌙';
    loadPrefs();
    syncPresetHighlight();
    updateInputStats();
    await restoreSession();
  }

  return {
    init, toggleTheme, setPresetKb, savePrefs, syncPresetHighlight,
    onSourceInput, attachFile, pasteFromClipboard, clearAll,
    splitNow, autoResplit, copyChunk, copyNextUncopied, downloadChunk, downloadAllZip, saveSession
  };
})();

document.addEventListener('visibilitychange', () => {
  if (document.hidden) CH.saveSession();
});
window.addEventListener('pagehide', () => CH.saveSession());
document.addEventListener('DOMContentLoaded', () => CH.init());
</script>
</body>
</html>