<?php
/**
 * public/bang_page_plans.php
 * Lean, mobile-first BANG! Page Plans & Page Templates Manager
 * Uses lightweight HTML/CSS previews (no Konva) to avoid mobile OOM.
 */
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';

$spw = \App\Core\SpwBase::getInstance();
$seqFilter = isset($_GET['seq_id']) ? (int)$_GET['seq_id'] : 0;

$writerSpecMd = <<<'MD'
# BANG! Page Plans & Continuity Production — AI Writer JSON Specification

This document defines the exact JSON contract, layout rules, Continuity tag syntax, and pipeline behavior for producing comic book pages with **BANG! Page Plans** (`public/bang_page_plans.php`) and **Continuity / Render Queue** (`ContinuityEngine.php`, `map_run_queue`, `narseq.php`).

---

## 1. System Pipeline Overview (How Your JSON Is Used)

1. **Ingestion (`bang_page_plans.php` → Import JSON)**:
   - Optional `continuity_tags_new` and `sketches` (or inline panel `description`s) are sent to `ContinuityEngine::ingestPayload()`, expanding `{TAG}` placeholders into `sketches.description` (while preserving raw templates in `sketches.description_raw`).
   - Each page in `pages[]` is validated and saved to `narrative_sequence_panel_configs` and linked to a `narrative_sequences` row (by default one sequence per page, named `page_id`).
2. **Individual Panel Rendering (`Queue` → `map_run_queue` → `genworker_queue.sh`)**:
   - Each panel is queued individually into `map_run_queue` with its own `provider.width` and `provider.height` matching `render_w × render_h` (if set) or the panel's `w × h`.
   - This gives the image model (e.g. `openai/gpt-image-2.5-flare`) full attention on one panel at a time at the exact target aspect ratio.
3. **Frame Selection & Pinning (`narseq.php` ↔ `bang_page_plans.php`)**:
   - Writers should **omit `frame_id`** on panels during initial authoring because frames are not rendered yet.
   - After frames are generated, panels automatically resolve their frame in this priority order:
     1. Explicit `frame_id` pinned on the panel item in the Page Plan
     2. Pinned `frame_id` for that `sketch_id` in the linked `narrative_sequences.sequence_data` (selected/rotated in `narseq.php`)
     3. Latest frame in `frames_2_sketches` / `sketch_frames`
4. **Final Page Compositing (`Render` → PyAPI `/bang/render`)**:
   - Places every panel onto the canvas at `(x, y, w, h)` applying `fit`, `align`/`focus_x`/`focus_y`, `zoom`, `offset_x`/`offset_y`, and borders.
   - Outputs a registered BANG! composite, canvas, arrangement, and PNG frame (`frames_2_composites` + `bang_exports`), ready for optional speech balloons / SFX / captions in `bang.php`.

---

## 2. Two Supported Authoring Modes

### Mode A: Unified Drop-In JSON (Recommended)
A single JSON file contains:
- `continuity_tags_new` *(optional)* — new `{TAG}` definitions
- `sketches` *(optional)* — sketch prompt definitions (or put `description` directly inside each `panel` item)
- `pages` *(required)* — page canvas + panel coordinates

Drop this once into **BANG! Page Plans → Import JSON** and the system creates/updates tags, sketches, sequences, and page plans in one step.

### Mode B: Placement-Only JSON (Separate from Continuity)
If sketches were already ingested via `continuity_crud.php` (or exist in `sketches`), provide only the placement structure (`schema_version`, `project`, `sequence`, `pages[]`) linked by `sketch_name` (and/or `sketch_id`).

---

## 3. Top-Level JSON Schema

```json
{
  "schema_version": "0.1",
  "project": "XL1",
  "sequence": "XL1_ST01_SEQ03",
  "narrative_sequence_id": 1256,
  "continuity_tags_new": {},
  "sketches": [],
  "pages": []
}
```

| Field | Required | Type | Default / Notes |
|---|---|---|---|
| `schema_version` | Optional | `string` | `"0.1"` |
| `project` | Optional | `string` | Project code (max 64 chars), e.g. `"XL1"` |
| `sequence` | Optional | `string` | Sequence/chapter key (max 128 chars), e.g. `"XL1_ST01_SEQ03"` |
| `narrative_sequence_id` | Optional | `int` | Explicitly binds all pages to an existing `narrative_sequences.id`. Usually omitted so each page auto-matches/creates its own sequence named `page_id`. |
| `continuity_tags_new` | Optional | `object` | Aliases accepted: `continuity_tags`, `new_tags`. New `{TAG}` definitions ingested into `continuity_entities`. |
| `sketches` | Optional | `array` | Sketch prompt definitions ingested into `sketches`. Not needed if sketches already exist in DB or if prompts are supplied inline on each panel item. |
| `pages` | Required* | `array` | Array of Page Objects. (*If a single Page Object with `items[]` is passed at root, the importer wraps it automatically.) |

---

## 4. Continuity Fields (`continuity_tags_new` & `sketches`)

### 4.1 `continuity_tags_new` Object (Optional)
Keys must be **uppercase** `A-Z0-9_` (e.g. `XL1_SCROOGE`, `XL1_STYLE_BASE`). Values can be either a plain string or an object:

```json
"continuity_tags_new": {
  "XL1_SCROOGE": "elderly thin Victorian man with sharp hooked nose, silver sideburns, dark wool frock coat, wire spectacles",
  "XL1_MARLEY_GHOST": {
    "description": "translucent spectral Victorian gentleman wrapped in heavy iron chains and padlocks, pale blue luminescence",
    "img2img_frame_id": 71012
  }
}
```

- `description` *(required if object)*: Expansion text substituted wherever `{TAG_NAME}` appears.
- `img2img_frame_id` *(optional int)*: Reference frame ID stored on `continuity_entities`. When `Auto-inherit character reference frames from {TAGS}` is enabled, sketches referencing `{TAG_NAME}` link that reference frame via `sketch_frames`.

### 4.2 `sketches` Array (Optional)
```json
"sketches": [
  {
    "name": "XL1_ST01_SEQ03_P005_PANEL_A",
    "description": "Hand-inked comic panel, low-angle wide shot of ({XL1_SCROOGE}) counting coins at a frost-covered oak desk, {XL1_STYLE_BASE}",
    "img2img_frame_id": 71012,
    "overrides": {
      "XL1_SCROOGE": "wearing a tattered nightshirt instead of his frock coat"
    },
    "hard_override": false
  }
]
```

| Field | Required | Type | Notes |
|---|---|---|---|
| `name` | Required | `string` | Unique identifier (max 100 chars, `uq_sketches_name`). Must match `sketch_name` in `pages[].items[]`. |
| `description` | Required | `string` | Alias: `prompt`. Raw prompt containing `{TAG}` placeholders. Do **not** manually expand tags here—the Continuity Engine expands `{TAG}` on ingest. |
| `img2img_frame_id` | Optional | `int` | Sets sketch-level `img2img = 1` and `img2img_frame_id`. |
| `overrides` | Optional | `object` | Map of `TAG_NAME -> string` modifying how a tag expands for this sketch only. |
| `hard_override` | Optional | `bool` | Default `false`. `false` appends override to base tag description (`base, override`); `true` replaces base tag description completely. |

### 4.3 Continuity Prompt Rules (Strict Validator Compatibility)
If prompts will also pass through `ContinuityEngine::validatePayload()`:
1. Wrap entity tag references in `({TAG_NAME})` (parentheses + curly braces) — never bare `(TAG_NAME)` without braces.
2. Ensure every `{TAG_NAME}` exists either in the database (`continuity_entities.active = 1`) or in `continuity_tags_new`.
3. Avoid double spaces (`"  "`).
4. Place the trailing style tag at the end of `description`, e.g. `{PREFIX_STYLE_BASE}` (or `{PREFIX_STYLE_DISTORTION}` / `{PREFIX_STYLE_NOTE}` / `{PREFIX_STYLE_SUBJECT}`). Do not stack `STYLE_DISTORTION` with `STYLE_BASE` in the same sketch.

---

## 5. Page Object Schema (`pages[]`)

```json
{
  "page_id": "XL1_ST01_SEQ03_P005",
  "narrative_sequence_id": 1256,
  "canvas": { "w": 1024, "h": 1536, "bg": "#000000" },
  "export_size": { "w": 1024, "h": 1536 },
  "border_style": "borderless",
  "stroke_color": "#222222",
  "stroke_width": 2,
  "items": []
}
```

| Field | Required | Type | Default / Notes |
|---|---|---|---|
| `page_id` | Recommended | `string` | Unique page identifier (max 128 chars), e.g. `"XL1_ST01_SEQ03_P005"`. Auto-generated if omitted. Also used as default `narrative_sequences.name` in `per_page` link mode. |
| `narrative_sequence_id` | Optional | `int` | Overrides top-level `narrative_sequence_id` for this page. |
| `canvas` | Optional | `object` | Default `{"w": 1024, "h": 1536, "bg": "#000000"}`. Minimum `w`/`h` is `64`. |
| `export_size` | Optional | `object` | Default equals `canvas`. If different, panel coordinates/offsets scale proportionally during final export render. |
| `border_style` | Optional | `string` | Default `"borderless"` (recommended for clean black gutters and full-bleed splashes). Allowed: `"borderless"`, `"solid"`, `"dashed"`, `"wavy"`, `"jagged"`, `"organic"`, `"chain"`, `"water_ripple"`. |
| `stroke_color` | Optional | `string` | Hex color for panel borders when `border_style != "borderless"`. Default `"#222222"`. |
| `stroke_width` | Optional | `number` | Border thickness in px. Default `2.0`. |
| `items` | Required | `array` | Ordered list of `panel` and optional `spacer` items. |

---

## 6. Item Objects (`pages[].items[]`)

### 6.1 Panel Item (`"type": "panel"`)

```json
{
  "type": "panel",
  "sketch_name": "XL1_ST01_SEQ03_P005_PANEL_A",
  "sketch_id": 12345,
  "order": 1,
  "x": 24,
  "y": 24,
  "w": 976,
  "h": 416,
  "render_w": 976,
  "render_h": 416,
  "fit": "cover",
  "align": "top",
  "focus_x": 0.5,
  "focus_y": 0.0,
  "zoom": 1.0,
  "offset_x": 0,
  "offset_y": 0,
  "fill_color": "transparent",
  "border_style": "borderless",
  "stroke_color": "#222222",
  "stroke_width": 2,
  "description": "Optional inline prompt if not in top-level sketches[]",
  "img2img_frame_id": 71012
}
```

#### Identification & Continuity Fields
| Field | Required | Type | Notes |
|---|---|---|---|
| `type` | Recommended | `string` | `"panel"` (assumed if omitted). |
| `sketch_name` | Required* | `string` | Max 100 chars. Primary link to `sketches.name`. (*At least one of `sketch_name` or `sketch_id` is required; `sketch_name` is checked first, with `sketch_id` as fallback.) |
| `sketch_id` | Optional | `int` | Fallback lookup in `sketches.id` if `sketch_name` is omitted. |
| `frame_id` | Optional | `int` | **Omit during initial writing.** Only use when pinning a known rendered `frames.id`. |
| `description` | Optional | `string` | Alias: `prompt`. Inline Continuity prompt for this panel. Requires `sketch_name`. Automatically ingested into `sketches` on import (if not already in top-level `sketches[]`) and stripped from stored placement `config_json`. |
| `img2img_frame_id` | Optional | `int` | Inline sketch `img2img_frame_id` (used only when inline `description` is present). |
| `overrides` | Optional | `object` | Inline tag overrides (used only when inline `description` is present). |
| `hard_override` | Optional | `bool` | Inline `hard_override` flag (used only when inline `description` is present). |

#### Geometry & Render Size Fields
| Field | Required | Type | Notes |
|---|---|---|---|
| `order` | Required | `int` | Reading order (`1, 2, 3...`). Controls `z_index` layer order and NarSeq sync order. |
| `x` | Required | `int` | Left X coordinate in px (`>= 0`). |
| `y` | Required | `int` | Top Y coordinate in px (`>= 0`). |
| `w` | Required | `int` | Panel width in px (`> 0`). |
| `h` | Required | `int` | Panel height in px (`> 0`). |
| `render_w` | Optional | `int` | Overrides `w` when enqueueing AI image generation (`map_run_queue`). Useful for supersampling small panels or rendering wider/taller source art for slivers before cropping. |
| `render_h` | Optional | `int` | Overrides `h` when enqueueing AI image generation (`map_run_queue`). |

#### Crop, Alignment, Zoom & Styling Fields (All Optional)
| Field | Required | Type | Default | Notes |
|---|---|---|---|---|
| `fit` | Optional | `string` | `"cover"` | `"cover"` fills the panel box and crops excess along the focal point; `"contain"` fits the entire image inside the panel without cropping. |
| `align` | Optional | `string` | `"center"` | Named focal anchor: `"center"`, `"top"`, `"bottom"`, `"left"`, `"right"`, `"top-left"`, `"top-right"`, `"bottom-left"`, `"bottom-right"`. Use `"top"` for portraits/tall figures so heads are never cropped. |
| `focus_x` | Optional | `float` | `0.5` | `0.0` (left) to `1.0` (right). Overrides horizontal `align` when set. |
| `focus_y` | Optional | `float` | `0.5` | `0.0` (top) to `1.0` (bottom). Overrides vertical `align` when set. |
| `zoom` | Optional | `float` | `1.0` | Scale multiplier (`0.1` to `5.0`) applied after `fit`. E.g. `1.2` zooms in 20% around `(focus_x, focus_y)`. |
| `offset_x` | Optional | `int` | `0` | Additional horizontal pixel nudge after alignment. |
| `offset_y` | Optional | `int` | `0` | Additional vertical pixel nudge after alignment. |
| `fill_color` | Optional | `string` | `"transparent"` | Panel background fill color (hex or `"transparent"`), visible when `fit: "contain"` or `zoom < 1.0`. |
| `border_style` | Optional | `string` | *(page default)* | Per-panel override: `"borderless"`, `"solid"`, `"dashed"`, `"wavy"`, `"jagged"`, `"organic"`, `"chain"`, `"water_ripple"`. |
| `stroke_color` | Optional | `string` | *(page default)* | Per-panel hex border color. |
| `stroke_width` | Optional | `number` | *(page default)* | Per-panel border width in px. |

### 6.2 Spacer Item (`"type": "spacer"`, Optional)
```json
{ "type": "spacer", "h": 140 }
```
- Represents an intentional vertical gap filled by `canvas.bg` (e.g. `#000000`).
- Preserved in `config_json` for layout documentation; skipped during Pillow rendering because the canvas background already fills the gap.

---

## 7. Geometry, Aspect & Validation Rules

### Hard Errors (Must Pass — Rendering Is Blocked Otherwise)
1. **Positive Dimensions**: Every panel must have `w > 0` and `h > 0`.
2. **Inside Canvas Bounds**: Every panel must satisfy `x >= 0`, `y >= 0`, `x + w <= canvas.w`, `y + h <= canvas.h`.
3. **No Overlaps**: No two panels on the same page may intersect (`A.x < B.x + B.w && A.x + A.w > B.x && A.y < B.y + B.h && A.y + A.h > B.y`). Touching edges (`A.x + A.w == B.x`) is valid.

### Layout Conventions & Soft Warnings
1. **Standard Page Canvas**: `1024 × 1536`, `bg: "#000000"`.
2. **Margins & Gutters**: Outer margin `24 px`, inner gutter `16 px` (gives usable area `976 × 1488`).
3. **8 px Grid**: Keep `x`, `y`, `w`, `h` divisible by `8` (`val % 8 === 0`). Non-multiples trigger a soft warning.
4. **Aspect Ratios & No Extreme Slivers**:
   - Keep `max(w / h, h / w) <= 3.0` (avoid `< 1:3` or `> 3:1` slivers).
   - Preferred shapes for image models: wide (`~3:2`, `~2:1`), square-ish (`~1:1`, `~5:4`), tall (`~2:3`, `~1:2`).
   - If a layout genuinely needs a narrow strip, either set `render_w` / `render_h` to a healthier aspect ratio and use `fit: "cover"` + `align` to crop cleanly, or widen/heighten the panel.
5. **Splash Pages**: Full bleed `x: 0, y: 0, w: 1024, h: 1536` with `border_style: "borderless"`.

---

## 8. Verified 8px-Aligned Layout Templates (`1024 × 1536`, Margin `24`, Gutter `16`)

### 1. Splash (Full Bleed)
- Panel 1: `x: 0, y: 0, w: 1024, h: 1536`

### 2. 1 Big Framed
- Panel 1: `x: 24, y: 24, w: 976, h: 1488`

### 3. 2 Stacked
- Panel 1: `x: 24, y: 24, w: 976, h: 736`
- Panel 2: `x: 24, y: 776, w: 976, h: 736`

### 4. 3 Big-Top
- Panel 1: `x: 24, y: 24, w: 976, h: 736`
- Panel 2: `x: 24, y: 776, w: 480, h: 736`
- Panel 3: `x: 520, y: 776, w: 480, h: 736`

### 5. 4 Grid (2×2)
- Panel 1: `x: 24, y: 24, w: 480, h: 736`
- Panel 2: `x: 520, y: 24, w: 480, h: 736`
- Panel 3: `x: 24, y: 776, w: 480, h: 736`
- Panel 4: `x: 520, y: 776, w: 480, h: 736`

### 6. 4 Reaction Strips (`976 × 360` each)
- Panel 1: `x: 24, y: 24, w: 976, h: 360`
- Panel 2: `x: 24, y: 400, w: 976, h: 360`
- Panel 3: `x: 24, y: 776, w: 976, h: 360`
- Panel 4: `x: 24, y: 1152, w: 976, h: 360`

### 7. 6 Asymmetric
- Panel 1 (top wide): `x: 24, y: 24, w: 976, h: 416`
- Panel 2 (mid left 2/3): `x: 24, y: 456, w: 640, h: 512`
- Panel 3 (mid right 1/3): `x: 680, y: 456, w: 320, h: 512`
- Panel 4 (bot left): `x: 24, y: 984, w: 312, h: 528`
- Panel 5 (bot mid): `x: 352, y: 984, w: 320, h: 528`
- Panel 6 (bot right): `x: 688, y: 984, w: 312, h: 528`

*(Free-form layouts and spacers are also valid as long as panels stay inside `canvas`, do not overlap, and preferably snap to `8 px`.)*

---

## 9. Complete Drop-In Example (Unified Continuity + Page Placement)

```json
{
  "schema_version": "0.1",
  "project": "XC1",
  "sequence": "XC1_ST01_SEQ01",
  "continuity_tags_new": {
    "XC1_SCROOGE": "gaunt elderly Victorian miser with sharp nose, white side-whiskers, threadbare black frock coat, spectacles",
    "XC1_COUNTING_HOUSE": "dimly lit 1840s London counting-house, frosted mullion windows, heavy oak ledgers, single tallow candle",
    "XC1_STYLE_BASE": "classic Victorian storybook ink and watercolor comic art, crisp black linework, rich atmospheric shadows"
  },
  "sketches": [
    {
      "name": "XC1_ST01_SEQ01_P001_PANEL_A",
      "description": "Hand-inked comic panel, wide establishing shot inside ({XC1_COUNTING_HOUSE}), ({XC1_SCROOGE}) hunched over a ledger in candlelight, {XC1_STYLE_BASE}"
    },
    {
      "name": "XC1_ST01_SEQ01_P001_PANEL_B",
      "description": "Hand-inked comic panel, medium shot of ({XC1_SCROOGE}) glaring upward over his spectacles, frost creeping on the window behind him, {XC1_STYLE_BASE}"
    },
    {
      "name": "XC1_ST01_SEQ01_P001_PANEL_C",
      "description": "Hand-inked comic panel, close-up on ink-stained fingers clutching a brass coin beside a guttering candle flame, {XC1_STYLE_BASE}"
    }
  ],
  "pages": [
    {
      "page_id": "XC1_ST01_SEQ01_P001",
      "canvas": { "w": 1024, "h": 1536, "bg": "#000000" },
      "export_size": { "w": 1024, "h": 1536 },
      "border_style": "borderless",
      "items": [
        {
          "type": "panel",
          "sketch_name": "XC1_ST01_SEQ01_P001_PANEL_A",
          "order": 1,
          "x": 24,
          "y": 24,
          "w": 976,
          "h": 736,
          "fit": "cover",
          "align": "center"
        },
        {
          "type": "panel",
          "sketch_name": "XC1_ST01_SEQ01_P001_PANEL_B",
          "order": 2,
          "x": 24,
          "y": 776,
          "w": 480,
          "h": 736,
          "fit": "cover",
          "align": "top"
        },
        {
          "type": "panel",
          "sketch_name": "XC1_ST01_SEQ01_P001_PANEL_C",
          "order": 3,
          "x": 520,
          "y": 776,
          "w": 480,
          "h": 736,
          "fit": "cover",
          "align": "center",
          "zoom": 1.1
        }
      ]
    }
  ]
}
```

---

## 10. Writer Checklist Before Outputting JSON

1. Output **valid raw JSON** (no trailing commas, no comments).
2. Every panel has a unique `sketch_name` (≤ 100 chars) that matches either `sketches[].name` (or uses inline `description` / already exists in DB).
3. Omit `frame_id` unless intentionally pinning an already-rendered frame.
4. Verify for every page: `x >= 0`, `y >= 0`, `x + w <= canvas.w`, `y + h <= canvas.h`, and **zero overlapping panels**.
5. Keep coordinates/sizes aligned to `8 px` multiples and aspect ratios within `1:3` to `3:1` (set `render_w`/`render_h` if an intermediate source ratio is needed).
6. Use `"align": "top"` (or `"focus_y": 0.0`) on portrait/character panels so faces are preserved under `fit: "cover"`.
MD;

$pageTitle = 'BANG! — Page Plans';
ob_start();
?>
<link rel="stylesheet" href="/css/base.css">
<link rel="stylesheet" href="/css/toast.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

<style>
:root, [data-theme="dark"] {
    --pp-bg:      #080a0f;
    --pp-surface: #0d1017;
    --pp-card:    #111620;
    --pp-border:  #1b2333;
    --pp-text:    #c8d4e8;
    --pp-muted:   #63738b;
    --pp-amber:   #f5a623;
    --pp-teal:    #3ab5c8;
    --pp-green:   #22c55e;
    --pp-red:     #ef4444;
    --pp-purple:  #8b5cf6;
}
[data-theme="light"] {
    --pp-bg:      #f4f6fa;
    --pp-surface: #ffffff;
    --pp-card:    #ffffff;
    --pp-border:  #d0d8e8;
    --pp-text:    #1a2233;
    --pp-muted:   #6c7a93;
    --pp-amber:   #c8880a;
    --pp-teal:    #1a8090;
    --pp-green:   #16a34a;
    --pp-red:     #dc2626;
    --pp-purple:  #7c3aed;
}

* { box-sizing: border-box; }
body { background: var(--pp-bg); color: var(--pp-text); font-family: 'DM Sans', system-ui, sans-serif; margin: 0; padding-bottom: 60px; }

.pp-nav {
    position: sticky; top: 0; z-index: 100;
    display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
    padding: 10px 12px 10px 68px;
    background: var(--pp-surface); border-bottom: 1px solid var(--pp-border);
}
.pp-brand { font-family: 'Syne', sans-serif; font-weight: 800; font-size: 0.98rem; color: var(--pp-amber); display: flex; align-items: center; gap: 6px; margin-right: auto; }
.pp-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 5px;
    padding: 7px 11px; border-radius: 6px; border: 1px solid var(--pp-border);
    background: var(--pp-card); color: var(--pp-text); cursor: pointer;
    font-family: 'Space Mono', monospace; font-size: 0.72rem; text-decoration: none;
    transition: border-color 0.15s, filter 0.15s; white-space: nowrap;
}
.pp-nav .pp-btn { padding: 6px 9px; font-size: 0.7rem; }
.pp-btn:hover:not(:disabled) { border-color: var(--pp-amber); color: var(--pp-amber); }
.pp-btn:disabled { opacity: 0.45; cursor: not-allowed; }
.pp-btn-amber { background: var(--pp-amber); color: #000; border-color: var(--pp-amber); font-weight: 700; }
.pp-btn-amber:hover:not(:disabled) { color: #000; filter: brightness(1.08); }
.pp-btn-teal { background: var(--pp-teal); color: #000; border-color: var(--pp-teal); font-weight: 700; }
.pp-btn-teal:hover:not(:disabled) { color: #000; filter: brightness(1.08); }
.pp-btn-purple { background: var(--pp-purple); color: #fff; border-color: var(--pp-purple); font-weight: 700; }
.pp-btn-purple:hover:not(:disabled) { color: #fff; filter: brightness(1.08); }
.pp-btn-danger { color: var(--pp-red); border-color: rgba(239,68,68,0.35); }

.pp-wrap { max-width: 980px; margin: 18px auto; padding: 0 14px; }

.pp-tabs { display: flex; gap: 8px; border-bottom: 1px solid var(--pp-border); padding-bottom: 10px; margin-bottom: 18px; overflow-x: auto; }
.pp-tab {
    background: transparent; border: 1px solid transparent; color: var(--pp-muted);
    padding: 7px 13px; border-radius: 6px; cursor: pointer;
    font-family: 'Space Mono', monospace; font-size: 0.76rem; font-weight: 700; white-space: nowrap;
}
.pp-tab.active { background: rgba(245,166,35,0.12); color: var(--pp-amber); border-color: rgba(245,166,35,0.35); }
.pp-pane { display: none; }
.pp-pane.active { display: block; }

.pp-card { background: var(--pp-card); border: 1px solid var(--pp-border); border-radius: 8px; padding: 14px; margin-bottom: 12px; }
.pp-input, .pp-select, .pp-textarea {
    width: 100%; background: var(--pp-surface); color: var(--pp-text);
    border: 1px solid var(--pp-border); border-radius: 6px; padding: 9px 11px;
    font-size: 16px; outline: none; font-family: inherit;
}
.pp-input:focus, .pp-select:focus, .pp-textarea:focus { border-color: var(--pp-amber); }
.pp-textarea { font-family: 'Space Mono', monospace; font-size: 0.8rem; min-height: 200px; resize: vertical; line-height: 1.45; }
.pp-label { display: block; font-family: 'Space Mono', monospace; font-size: 0.68rem; color: var(--pp-muted); text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 5px; }

.pp-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media (max-width: 600px) { .pp-grid-2 { grid-template-columns: 1fr; } }

.pp-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 12px; }
.pp-item-card {
    background: var(--pp-card); border: 1px solid var(--pp-border); border-radius: 8px;
    padding: 13px; display: flex; flex-direction: column; gap: 10px;
}
.pp-item-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.pp-item-title { font-family: 'Space Mono', monospace; font-weight: 700; font-size: 0.86rem; color: var(--pp-text); word-break: break-word; }
.pp-badge {
    display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 4px;
    font-family: 'Space Mono', monospace; font-size: 0.65rem; border: 1px solid var(--pp-border);
    color: var(--pp-muted); background: var(--pp-surface);
}
.pp-badge.ok { color: var(--pp-green); border-color: rgba(34,197,94,0.35); }
.pp-badge.warn { color: var(--pp-amber); border-color: rgba(245,166,35,0.35); }
.pp-badge.err { color: var(--pp-red); border-color: rgba(239,68,68,0.4); }
.pp-badge.purple { color: var(--pp-purple); border-color: rgba(139,92,246,0.4); }
.pp-badge.teal { color: var(--pp-teal); border-color: rgba(58,181,200,0.4); }

.pp-thumb-row { display: flex; gap: 10px; align-items: center; }
.pp-rendered-thumb {
    width: 68px; height: 96px; border-radius: 4px; object-fit: cover;
    border: 1px solid var(--pp-border); background: #000; flex-shrink: 0;
}
.pp-tpl-wire {
    width: 64px; flex-shrink: 0; position: relative;
    border: 1px solid var(--pp-border); border-radius: 3px; overflow: hidden;
    background: #000;
}
.pp-tpl-wire-slot {
    position: absolute; border: 1px solid rgba(58,181,200,0.65);
    background: rgba(58,181,200,0.12); font-family: 'Space Mono', monospace;
    font-size: 0.55rem; color: var(--pp-teal); display: flex; align-items: center; justify-content: center;
}
.pp-actions { display: flex; gap: 6px; flex-wrap: wrap; margin-top: auto; padding-top: 6px; border-top: 1px solid var(--pp-border); }

/* Modals */
.pp-modal-bg {
    position: fixed; inset: 0; background: rgba(0,0,0,0.78); z-index: 300000;
    display: none; align-items: center; justify-content: center; padding: 10px;
}
.pp-modal-bg.active { display: flex; }
.pp-modal {
    width: 100%; max-width: 960px; max-height: 92vh; overflow-y: auto;
    background: var(--pp-surface); border: 1px solid var(--pp-border);
    border-radius: 10px; padding: 16px; box-shadow: 0 12px 45px rgba(0,0,0,0.65);
}
.pp-inspector-grid { display: grid; grid-template-columns: minmax(0, 320px) minmax(0, 1fr); gap: 16px; align-items: start; }
.pp-inspector-grid > div, .pp-item-card, .pp-card { min-width: 0; overflow-wrap: anywhere; }
.pp-seq-selected { max-width: 100%; overflow: hidden; }
.pp-badge { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 760px) { .pp-inspector-grid { grid-template-columns: minmax(0, 1fr); } }

/* Pure CSS/HTML Page Wireframe Preview (no Konva!) */
.pp-canvas-preview {
    position: relative; width: 100%; margin: 0 auto; max-width: 340px;
    border: 1px solid var(--pp-border); border-radius: 4px; overflow: hidden;
    box-shadow: 0 6px 24px rgba(0,0,0,0.45);
}
.pp-panel-box {
    position: absolute; overflow: hidden; display: flex; align-items: center; justify-content: center;
    background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.22);
}
.pp-panel-box.has-err { border: 2px solid var(--pp-red); background: rgba(239,68,68,0.18); }
.pp-panel-box img { width: 100%; height: 100%; display: block; }
.pp-panel-tag {
    position: absolute; top: 3px; left: 3px; background: rgba(0,0,0,0.76); color: #fff;
    font-family: 'Space Mono', monospace; font-size: 0.6rem; padding: 2px 5px; border-radius: 3px;
    pointer-events: none;
}

.pp-panel-row {
    background: var(--pp-card); border: 1px solid var(--pp-border); border-radius: 6px;
    padding: 10px; margin-bottom: 8px; display: flex; gap: 10px; align-items: flex-start; flex-wrap: wrap;
}
.pp-panel-mini { width: 54px; height: 54px; border-radius: 4px; object-fit: cover; border: 1px solid var(--pp-border); background: #000; flex-shrink: 0; }
.pp-mini-controls { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 6px; }
.pp-mini-controls .pp-select, .pp-mini-controls .pp-input { font-size: 0.78rem; padding: 4px 6px; }

.pp-slot-row {
    background: var(--pp-card); border: 1px solid var(--pp-border); border-radius: 6px;
    padding: 9px; margin-bottom: 8px;
}
.pp-slot-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; margin-bottom: 6px; }
.pp-slot-grid2 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
.pp-slot-row .pp-input, .pp-slot-row .pp-select { font-size: 0.78rem; padding: 4px 6px; }

/* CLI Log Modal Overlay */
.pp-cli-bg {
    position: fixed; inset: 0; background: rgba(0,0,0,0.72); z-index: 450000;
    display: none; align-items: center; justify-content: center; padding: 14px;
    backdrop-filter: blur(2px);
}
.pp-cli-bg.active { display: flex; }
.pp-cli-box {
    width: 100%; max-width: 480px; background: #06080d;
    border: 1px solid #263248; border-radius: 8px; overflow: hidden;
    box-shadow: 0 14px 45px rgba(0,0,0,0.85); color: #c8d4e8;
    font-family: 'Space Mono', monospace;
}
.pp-cli-head {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 9px 12px; background: #0d121c; border-bottom: 1px solid #1e293b;
    font-size: 0.75rem;
}
.pp-cli-title { color: #f5a623; font-weight: 700; display: flex; align-items: center; gap: 7px; }
.pp-cli-spinner {
    display: inline-block; width: 11px; height: 11px; border-radius: 50%;
    border: 2px solid rgba(245,166,35,0.25); border-top-color: #f5a623;
    animation: cliSpin 0.8s linear infinite;
}
@keyframes cliSpin { to { transform: rotate(360deg); } }
.pp-cli-timer { color: #64748b; font-size: 0.7rem; }
.pp-cli-log {
    padding: 10px 12px; max-height: 240px; min-height: 110px; overflow-y: auto;
    font-size: 0.72rem; line-height: 1.5; display: flex; flex-direction: column; gap: 3px;
}
.cli-line { word-break: break-word; }
.cli-ts { color: #475569; margin-right: 6px; }
.cli-info { color: #cbd5e1; }
.cli-ok   { color: #22c55e; }
.cli-warn { color: #f5a623; }
.cli-err  { color: #ef4444; }
.pp-cli-foot {
    display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
    padding: 9px 12px; background: #0d121c; border-top: 1px solid #1e293b;
}

/* Fullscreen Writer Docs Modal */
.pp-docs-bg {
    position: fixed; inset: 0; background: var(--pp-bg); z-index: 460000;
    display: none; flex-direction: column;
}
.pp-docs-bg.active { display: flex; }
.pp-docs-head {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 10px 14px; background: var(--pp-surface); border-bottom: 1px solid var(--pp-border);
    flex-shrink: 0;
}
.pp-docs-body { flex: 1; padding: 12px 14px; display: flex; min-height: 0; }
.pp-docs-ta {
    width: 100%; height: 100%; flex: 1; resize: none;
    background: var(--pp-card); color: var(--pp-text); border: 1px solid var(--pp-border);
    border-radius: 6px; padding: 12px; font-family: 'Space Mono', monospace;
    font-size: 0.78rem; line-height: 1.5; outline: none;
}
.pp-docs-ta:focus { border-color: var(--pp-amber); }
.pp-docs-foot {
    display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;
    padding: 10px 14px; background: var(--pp-surface); border-top: 1px solid var(--pp-border);
    flex-shrink: 0;
}
.pp-seq-wrap { position: relative; }
.pp-seq-drop {
    position: absolute; top: calc(100% + 4px); left: 0; right: 0; z-index: 250;
    background: var(--pp-card); border: 1px solid var(--pp-amber); border-radius: 6px;
    max-height: 230px; overflow-y: auto; display: none;
    box-shadow: 0 8px 26px rgba(0,0,0,0.65);
    overscroll-behavior: contain; touch-action: pan-y;
}
.pp-seq-drop.open { display: block; }
.pp-seq-item {
    padding: 9px 11px; border-bottom: 1px solid var(--pp-border); cursor: pointer;
    display: flex; justify-content: space-between; align-items: center; gap: 8px;
    font-size: 0.8rem; color: var(--pp-text);
}
.pp-seq-item:last-child { border-bottom: none; }
.pp-seq-item:hover, .pp-seq-item:active { background: rgba(58,181,200,0.12); color: var(--pp-teal); }
.pp-seq-selected {
    display: none; align-items: center; justify-content: space-between; gap: 8px;
    margin-top: 6px; padding: 7px 10px; border-radius: 6px;
    background: rgba(58,181,200,0.12); border: 1px solid rgba(58,181,200,0.4);
    font-family: 'Space Mono', monospace; font-size: 0.75rem; color: var(--pp-teal);
}
</style>

<div class="pp-nav">
    <div class="pp-brand">📐 Plans</div>
    <button type="button" class="pp-btn" onclick="openWriterDocsModal()" title="AI Writer JSON Specification"><i class="bi bi-file-earmark-code"></i> Docs</button>
    <a href="view_queue.php" class="pp-btn" title="Open Map Run Queue"><i class="bi bi-list-task"></i> Queue</a>
    <a href="bang.php" class="pp-btn" title="BANG! Start"><i class="bi bi-grid"></i> BANG</a>
    <a href="narseq.php" class="pp-btn" title="Narrative Sequences"><i class="bi bi-film"></i> Seq</a>
</div>

<div class="pp-wrap">
    <div class="pp-tabs">
        <button class="pp-tab active" data-tab="plans" onclick="switchPpTab('plans')">📋 Page Plans</button>
        <button class="pp-tab" data-tab="templates" onclick="switchPpTab('templates')">🧩 Templates</button>
        <button class="pp-tab" data-tab="import" onclick="switchPpTab('import')">📥 Import JSON</button>
        <button class="pp-tab" data-tab="generate" onclick="switchPpTab('generate')">⚡ From NarSeq</button>
    </div>

    <!-- TAB 1: SAVED PAGE PLANS -->
    <div id="pane-plans" class="pp-pane active">
        <div class="pp-card" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <input type="text" id="filterSearch" class="pp-input" style="flex:1; min-width:150px;" placeholder="Search page_id, sequence, project…" oninput="debounceLoadConfigs()">
            <input type="number" id="filterSeqId" class="pp-input" style="width:110px;" placeholder="NarSeq ID" value="<?= $seqFilter ?: '' ?>" oninput="debounceLoadConfigs()">
            <button class="pp-btn" onclick="loadConfigs(1, true)"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
            <button class="pp-btn pp-btn-purple" onclick="openQueueModal(null)" title="Enqueue missing panel renders for all listed plans">🚀 Batch Queue</button>
            <button class="pp-btn pp-btn-amber" id="batchRenderBtn" onclick="batchRenderVisible()" title="Render all ready/valid plans currently listed">⚡ Batch Render</button>
        </div>

        <div id="plansList" class="pp-list"></div>
        <div id="plansPager" style="display:none; justify-content:center; align-items:center; gap:10px; margin-top:16px;">
            <button class="pp-btn" id="pgPrev" onclick="loadConfigs(curPage - 1)">← Prev</button>
            <span id="pgLabel" style="font-family:'Space Mono',monospace; font-size:0.75rem; color:var(--pp-muted);"></span>
            <button class="pp-btn" id="pgNext" onclick="loadConfigs(curPage + 1)">Next →</button>
        </div>
    </div>

    <!-- TAB 2: PAGE TEMPLATES CRUD -->
    <div id="pane-templates" class="pp-pane">
        <div class="pp-card" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <input type="text" id="tplSearch" class="pp-input" style="flex:1; min-width:140px;" placeholder="Search template name or key…" oninput="debounceLoadTemplates()">
            <select id="tplPackFilter" class="pp-select" style="width:165px;" onchange="loadTemplates()">
                <option value="">All Packs</option>
            </select>
            <select id="tplPanelFilter" class="pp-select" style="width:120px;" onchange="loadTemplates()">
                <option value="">Any Panels</option>
                <option value="1">1 panel</option>
                <option value="2">2 panels</option>
                <option value="3">3 panels</option>
                <option value="4">4 panels</option>
                <option value="5">5 panels</option>
                <option value="6">6 panels</option>
                <option value="8">8 panels</option>
                <option value="9">9 panels</option>
            </select>
            <button class="pp-btn pp-btn-amber" onclick="openNewTemplateEditor()">＋ New</button>
            <button class="pp-btn pp-btn-teal" onclick="openTplImportModal()">📥 Import Pack</button>
            <button class="pp-btn" onclick="openTplExportModal(0)">📤 Export Pack</button>
        </div>

        <div id="templatesList" class="pp-list"></div>
    </div>

    <!-- TAB 3: IMPORT JSON -->
    <div id="pane-import" class="pp-pane">
        <div class="pp-card">
            <div class="pp-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pp-label">Upload .json File (Optional)</label>
                    <input type="file" accept=".json,application/json" class="pp-input" onchange="loadJsonFile(this)">
                </div>
                <div>
                    <label class="pp-label">NarSeq Linking Mode</label>
                    <select id="impLinkMode" class="pp-select" onchange="toggleImpSeqSelect()">
                        <option value="per_page" selected>Auto-create / match NarSeq per Page</option>
                        <option value="single_sequence">Link all pages to one NarSeq</option>
                        <option value="none">Store config only (link later)</option>
                    </select>
                </div>
            </div>

            <div id="impSeqWrap" style="display:none; margin-bottom:12px;">
                <label class="pp-label">Target Narrative Sequence</label>
                <select id="impTargetSeqId" class="pp-select"></select>
            </div>

            <div class="pp-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pp-label">Default Panel Border</label>
                    <select id="impBorderStyle" class="pp-select">
                        <option value="borderless" selected>Borderless (Clean Gutter)</option>
                        <option value="solid">Solid Line</option>
                        <option value="dashed">Dashed</option>
                    </select>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div>
                        <label class="pp-label">Stroke Color</label>
                        <input type="color" id="impStrokeColor" class="pp-input" value="#222222" style="height:40px; padding:3px;">
                    </div>
                    <div>
                        <label class="pp-label">Stroke Width</label>
                        <input type="number" id="impStrokeWidth" class="pp-input" value="2" min="0" step="0.5">
                    </div>
                </div>
            </div>

            <label class="pp-label">JSON Payload (Placement JSON + optional Continuity tags/sketches or inline panel prompts)</label>
            <textarea id="impJsonText" class="pp-textarea" placeholder='Paste JSON here (e.g. {"schema_version":"0.1","project":"XL1","sequence":"XL1_ST01_SEQ03","pages":[...]})'></textarea>

            <div style="display:flex; flex-direction:column; gap:8px; margin-top:12px; padding:10px; background:var(--pp-surface); border:1px solid var(--pp-border); border-radius:6px;">
                <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;">
                    <input type="checkbox" id="impOverwrite" checked> Update existing page_id if present
                </label>
                <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;">
                    <input type="checkbox" id="impIngestContinuity" checked> Auto-ingest <code>continuity_tags_new</code>, <code>sketches[]</code>, or inline panel prompts via ContinuityEngine
                </label>
                <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer; padding-left:20px; color:var(--pp-muted);">
                    <input type="checkbox" id="impInheritFrames" checked> Auto-inherit character reference frames from <code>{TAGS}</code>
                </label>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:12px; flex-wrap:wrap;">
                <button class="pp-btn" onclick="fillSampleJson()">Load Example</button>
                <button class="pp-btn pp-btn-amber" onclick="submitImportJson()">📥 Import &amp; Save Page Plans</button>
            </div>
        </div>
    </div>

    <!-- TAB 4: GENERATE FROM NARSEQ -->
    <div id="pane-generate" class="pp-pane">
        <div class="pp-card">
            <div class="pp-inspector-grid" style="grid-template-columns: 1fr 160px;">
                <div>
                    <div style="margin-bottom:12px;">
                        <label class="pp-label">Source Narrative Sequence</label>
                        <input type="hidden" id="genSeqId" value="">
                        <div class="pp-seq-wrap">
                            <input type="text" id="genSeqSearch" class="pp-input" style="font-size:16px;"
                                   placeholder="Tap for latest or type ID / name…" autocomplete="off"
                                   onfocus="openGenSeqPicker()"
                                   oninput="debounceGenSeqSearch(this.value)">
                            <div id="genSeqDrop" class="pp-seq-drop"></div>
                        </div>
                        <div id="genSeqSelectedPill" class="pp-seq-selected">
                            <span id="genSeqSelectedText" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
                            <button type="button" class="pp-btn" style="padding:2px 7px;font-size:0.68rem;" onclick="clearGenSequence()">✕</button>
                        </div>
                    </div>
                    <div style="margin-bottom:12px;">
                        <label class="pp-label">Page Template (from Templates tab) or Auto Grid</label>
                        <select id="genTemplateSelect" class="pp-select" onchange="onGenTemplateChange()"></select>
                    </div>
                </div>
                <div style="display:flex; flex-direction:column; align-items:center;">
                    <label class="pp-label">Preview</label>
                    <div id="genTplPreview" class="pp-tpl-wire" style="width:110px; aspect-ratio:1024/1536;"></div>
                </div>
            </div>

            <div id="genAutoGridOpts">
                <div class="pp-grid-2" style="margin-bottom:12px;">
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div>
                            <label class="pp-label">Canvas W</label>
                            <input type="number" id="genW" class="pp-input" value="1024">
                        </div>
                        <div>
                            <label class="pp-label">Canvas H</label>
                            <input type="number" id="genH" class="pp-input" value="1536">
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div>
                            <label class="pp-label">Margin (px)</label>
                            <input type="number" id="genMargin" class="pp-input" value="24">
                        </div>
                        <div>
                            <label class="pp-label">Gutter (px)</label>
                            <input type="number" id="genGutter" class="pp-input" value="16">
                        </div>
                    </div>
                </div>

                <div class="pp-grid-2" style="margin-bottom:14px;">
                    <div>
                        <label class="pp-label">Background Color</label>
                        <input type="color" id="genBg" class="pp-input" value="#000000" style="height:40px; padding:3px;">
                    </div>
                    <div>
                        <label class="pp-label">Panel Border</label>
                        <select id="genBorder" class="pp-select">
                            <option value="borderless" selected>Borderless</option>
                            <option value="solid">Solid Line</option>
                        </select>
                    </div>
                </div>
            </div>

            <button class="pp-btn pp-btn-teal" style="width:100%;" onclick="submitGenerateFromSeq()">⚡ Generate Page Plan</button>
        </div>
    </div>
</div>

<!-- INSPECTOR / PREVIEW MODAL -->
<div class="pp-modal-bg" id="inspectorBg" onmousedown="if(event.target===this) closeInspector()">
    <div class="pp-modal">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; gap:8px;">
            <div style="font-family:'Space Mono',monospace; font-weight:700; color:var(--pp-amber); font-size:0.95rem;" id="insTitle">Page Plan</div>
            <button class="pp-btn" onclick="closeInspector()">✕ Close</button>
        </div>

        <div id="insAlerts" style="margin-bottom:12px;"></div>

        <div class="pp-inspector-grid">
            <div>
                <div class="pp-canvas-preview" id="insPreviewBox"></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:10px; justify-content:center;">
                    <button class="pp-btn pp-btn-amber" id="insRenderBtn" onclick="renderCurrentConfig()">⚡ Render Page</button>
                    <button class="pp-btn pp-btn-purple" onclick="openQueueModal(activeInspectorId)">🚀 Queue Frames</button>
                </div>
                <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:6px; justify-content:center;">
                    <button class="pp-btn pp-btn-teal" onclick="pullPinnedFromNarSeq()" title="Pull rotated/pinned frame_ids from linked NarSeq into this Page Plan">📌 Pull Pinned ← NarSeq</button>
                    <button class="pp-btn" onclick="syncCurrentToNarSeq()" title="Push Page Plan panels & frames to NarSeq">🔄 Sync → NarSeq</button>
                    <button class="pp-btn" onclick="unpinCurrentFrames()" title="Clear hardcoded frame_ids in this Page Plan so it follows NarSeq live">🔓 Unpin</button>
                    <button class="pp-btn" onclick="saveCurrentPlanAsTemplate()" title="Save this page geometry as a reusable template">🧩 Save as Template</button>
                </div>
                <div id="insRenderLinks" style="margin-top:10px; text-align:center;"></div>
            </div>

            <div>
                <div class="pp-grid-2" style="margin-bottom:10px;">
                    <div>
                        <label class="pp-label">Page ID</label>
                        <input type="text" id="insPageId" class="pp-input">
                    </div>
                    <div>
                        <label class="pp-label">Linked NarSeq</label>
                        <input type="hidden" id="insSeqId" value="">
                        <div class="pp-seq-wrap">
                            <input type="text" id="insSeqSearch" class="pp-input" style="font-size:16px;"
                                   placeholder="Tap for latest or type ID / name…" autocomplete="off"
                                   onfocus="openInsSeqPicker()"
                                   oninput="debounceInsSeqSearch(this.value)">
                            <div id="insSeqDrop" class="pp-seq-drop"></div>
                        </div>
                        <div id="insSeqSelectedPill" class="pp-seq-selected">
                            <span id="insSeqSelectedText" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;"></span>
                            <button type="button" class="pp-btn" style="padding:2px 7px;font-size:0.68rem;flex-shrink:0;" onclick="clearInsSequence()">✕</button>
                        </div>
                    </div>
                </div>
                <div class="pp-grid-2" style="margin-bottom:10px;">
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                        <div><label class="pp-label">Canvas W</label><input type="number" id="insCanvasW" class="pp-input"></div>
                        <div><label class="pp-label">Canvas H</label><input type="number" id="insCanvasH" class="pp-input"></div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                        <div><label class="pp-label">Export W</label><input type="number" id="insExportW" class="pp-input"></div>
                        <div><label class="pp-label">Export H</label><input type="number" id="insExportH" class="pp-input"></div>
                    </div>
                </div>
                <div class="pp-grid-2" style="margin-bottom:12px;">
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                        <div><label class="pp-label">BG Color</label><input type="color" id="insBg" class="pp-input" style="height:40px; padding:3px;" oninput="renderInspectorPreview()"></div>
                        <div>
                            <label class="pp-label">Border</label>
                            <select id="insBorder" class="pp-select">
                                <option value="borderless">borderless</option>
                                <option value="solid">solid</option>
                                <option value="dashed">dashed</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                        <div><label class="pp-label">Stroke</label><input type="color" id="insStrokeColor" class="pp-input" style="height:40px; padding:3px;"></div>
                        <div><label class="pp-label">Stroke W</label><input type="number" id="insStrokeWidth" class="pp-input" step="0.5" min="0"></div>
                    </div>
                </div>

                <label class="pp-label">Panels, Frame &amp; Crop Selection</label>
                <div id="insPanelsList" style="max-height:290px; overflow-y:auto; margin-bottom:10px;"></div>

                <details style="margin-bottom:12px;">
                    <summary style="cursor:pointer; font-family:'Space Mono',monospace; font-size:0.72rem; color:var(--pp-muted);">Edit Raw Page JSON</summary>
                    <textarea id="insConfigJson" class="pp-textarea" style="margin-top:8px; min-height:160px;"></textarea>
                </details>

                <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <button class="pp-btn pp-btn-danger" onclick="deleteCurrentConfig()">🗑 Delete</button>
                    <button class="pp-btn pp-btn-amber" onclick="saveCurrentConfig()">💾 Save Changes</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- TEMPLATE EDITOR MODAL -->
<div class="pp-modal-bg" id="tplEditorBg" onmousedown="if(event.target===this) closeTemplateEditor()">
    <div class="pp-modal">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; gap:8px;">
            <div style="font-family:'Space Mono',monospace; font-weight:700; color:var(--pp-teal); font-size:0.95rem;" id="tplEdTitle">Page Template</div>
            <button class="pp-btn" onclick="closeTemplateEditor()">✕ Close</button>
        </div>

        <div id="tplEdAlerts" style="margin-bottom:10px;"></div>

        <div class="pp-inspector-grid">
            <div>
                <div class="pp-canvas-preview" id="tplEdPreviewBox"></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:10px; justify-content:center;">
                    <button class="pp-btn" onclick="addTemplateSlot()">＋ Add Slot</button>
                    <button class="pp-btn" onclick="snapTemplateSlots8px()">🧲 Snap 8px</button>
                    <button class="pp-btn" id="tplEdExportBtn" onclick="openTplExportModal(activeTplId)">📤 Export</button>
                </div>
            </div>

            <div>
                <div class="pp-grid-2" style="margin-bottom:8px;">
                    <div>
                        <label class="pp-label">Template Name</label>
                        <input type="text" id="tplEdName" class="pp-input" placeholder="e.g. 4 Panel Dramatic">
                    </div>
                    <div>
                        <label class="pp-label">Template Key (Unique)</label>
                        <input type="text" id="tplEdKey" class="pp-input" placeholder="e.g. xc_4_dramatic">
                    </div>
                </div>

                <div class="pp-grid-2" style="margin-bottom:8px;">
                    <div>
                        <label class="pp-label">Pack Name</label>
                        <input type="text" id="tplEdPack" class="pp-input" value="Custom" placeholder="e.g. XMAS_CAROL_V1">
                    </div>
                    <div>
                        <label class="pp-label">Description</label>
                        <input type="text" id="tplEdDesc" class="pp-input" placeholder="Optional usage notes">
                    </div>
                </div>

                <div class="pp-grid-2" style="margin-bottom:10px;">
                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:6px;">
                        <div><label class="pp-label">W</label><input type="number" id="tplEdW" class="pp-input" value="1024" oninput="renderTemplateEditorPreview()"></div>
                        <div><label class="pp-label">H</label><input type="number" id="tplEdH" class="pp-input" value="1536" oninput="renderTemplateEditorPreview()"></div>
                        <div><label class="pp-label">BG</label><input type="color" id="tplEdBg" class="pp-input" value="#000000" style="height:40px; padding:3px;" oninput="renderTemplateEditorPreview()"></div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:6px;">
                        <div>
                            <label class="pp-label">Border</label>
                            <select id="tplEdBorder" class="pp-select" onchange="renderTemplateEditorPreview()">
                                <option value="borderless">borderless</option>
                                <option value="solid">solid</option>
                                <option value="dashed">dashed</option>
                            </select>
                        </div>
                        <div><label class="pp-label">Stroke</label><input type="color" id="tplEdStrokeColor" class="pp-input" value="#222222" style="height:40px; padding:3px;" oninput="renderTemplateEditorPreview()"></div>
                        <div><label class="pp-label">SW</label><input type="number" id="tplEdStrokeW" class="pp-input" value="2" step="0.5" min="0" oninput="renderTemplateEditorPreview()"></div>
                    </div>
                </div>

                <label class="pp-label">Panel Slots</label>
                <div id="tplEdSlotsList" style="max-height:260px; overflow-y:auto; margin-bottom:10px;"></div>

                <details style="margin-bottom:12px;">
                    <summary style="cursor:pointer; font-family:'Space Mono',monospace; font-size:0.72rem; color:var(--pp-muted);">Raw Slots JSON</summary>
                    <textarea id="tplEdRawJson" class="pp-textarea" style="margin-top:8px; min-height:130px;" oninput="onTplRawJsonInput()"></textarea>
                </details>

                <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <button class="pp-btn pp-btn-danger" id="tplEdDelBtn" onclick="deleteCurrentTemplate()">🗑 Delete</button>
                    <button class="pp-btn pp-btn-teal" onclick="saveCurrentTemplate()">💾 Save Template</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- IMPORT TEMPLATE PACK MODAL -->
<div class="pp-modal-bg" id="tplImportBg" onmousedown="if(event.target===this) closeTplImportModal()">
    <div class="pp-modal" style="max-width:640px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <div style="font-family:'Space Mono',monospace; font-weight:700; color:var(--pp-teal); font-size:0.92rem;">📥 Import Page Template Pack</div>
            <button class="pp-btn" onclick="closeTplImportModal()">✕</button>
        </div>

        <div class="pp-grid-2" style="margin-bottom:10px;">
            <div>
                <label class="pp-label">Upload Pack .json (Optional)</label>
                <input type="file" accept=".json,application/json" class="pp-input" onchange="loadTplPackFile(this)">
            </div>
            <div>
                <label class="pp-label">Override Pack Name (Optional)</label>
                <input type="text" id="tplImpPackOverride" class="pp-input" placeholder="Leave blank to use JSON pack_name">
            </div>
        </div>

        <label class="pp-label">Template Pack JSON</label>
        <textarea id="tplImpJson" class="pp-textarea" style="min-height:210px;" placeholder='{"pack_name":"XMAS_CAROL_V1","templates":[...]}'></textarea>

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-top:10px;">
            <label style="display:flex; align-items:center; gap:6px; font-size:0.82rem; cursor:pointer;">
                <input type="checkbox" id="tplImpOverwrite" checked> Update existing template_key if present
            </label>
            <div style="display:flex; gap:8px;">
                <button class="pp-btn" onclick="fillSampleTplPack()">Load Sample Pack</button>
                <button class="pp-btn pp-btn-teal" onclick="submitImportTplPack()">📥 Import Pack</button>
            </div>
        </div>
    </div>
</div>

<!-- EXPORT TEMPLATE PACK MODAL -->
<div class="pp-modal-bg" id="tplExportBg" onmousedown="if(event.target===this) closeTplExportModal()">
    <div class="pp-modal" style="max-width:680px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <div style="font-family:'Space Mono',monospace; font-weight:700; color:var(--pp-amber); font-size:0.92rem;">📤 Export Page Template Pack</div>
            <button class="pp-btn" onclick="closeTplExportModal()">✕</button>
        </div>

        <div style="display:flex; gap:8px; align-items:flex-end; margin-bottom:10px; flex-wrap:wrap;" id="tplExpScopeRow">
            <div style="flex:1; min-width:180px;">
                <label class="pp-label">Export Pack Scope</label>
                <select id="tplExpPackSelect" class="pp-select" onchange="refreshTplExportJson()"></select>
            </div>
            <button class="pp-btn" onclick="refreshTplExportJson()">↻ Reload</button>
        </div>

        <textarea id="tplExpJson" class="pp-textarea" style="min-height:260px;" readonly></textarea>

        <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:10px;">
            <button class="pp-btn pp-btn-teal" onclick="copyTplExportJson()"><i class="bi bi-clipboard"></i> Copy JSON</button>
            <button class="pp-btn pp-btn-amber" onclick="downloadTplExportJson()"><i class="bi bi-download"></i> Download .json</button>
        </div>
    </div>
</div>

<!-- ENQUEUE PANEL RENDERS MODAL -->
<div class="pp-modal-bg" id="queueModalBg" onmousedown="if(event.target===this) closeQueueModal()">
    <div class="pp-modal" style="max-width:460px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <div style="font-family:'Space Mono',monospace; font-weight:700; color:var(--pp-purple); font-size:0.95rem;" id="qModalTitle">🚀 Enqueue Panel Renders</div>
            <button class="pp-btn" onclick="closeQueueModal()">✕</button>
        </div>

        <p style="font-size:0.8rem; color:var(--pp-muted); margin:0 0 12px 0; line-height:1.45;">
            Inserts <code>map_run_queue</code> tasks using each panel's own <code>w × h</code> (or <code>render_w × render_h</code>) via your active <code>worker_img_provider_default</code>.
        </p>

        <div style="display:flex; flex-direction:column; gap:10px;">
            <div>
                <label class="pp-label">Panel Render Size Policy</label>
                <select id="qMinDim" class="pp-select">
                    <option value="0" selected>Exact panel w × h (or render_w × render_h)</option>
                    <option value="512">Ensure min side ≥ 512px (aspect-preserving, 8px grid)</option>
                    <option value="768">Ensure min side ≥ 768px (aspect-preserving, 8px grid)</option>
                    <option value="2">2× Supersampled (2w × 2h)</option>
                </select>
            </div>

            <div class="pp-grid-2">
                <div>
                    <label class="pp-label">Style Limit (v_styles_helper)</label>
                    <input type="number" id="qLimit" class="pp-input" value="1" min="0">
                </div>
                <div>
                    <label class="pp-label">Priority</label>
                    <select id="qPriority" class="pp-select">
                        <option value="1" selected>High (1)</option>
                        <option value="0">Normal (0)</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="pp-label">Model Override (blank = scope default)</label>
                <input type="text" id="qModelOverride" class="pp-input" placeholder="e.g. openai/gpt-image-2.5-flare">
            </div>

            <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;">
                <input type="checkbox" id="qOnlyMissing" checked> Queue only panels missing frames (uncheck to re-render all)
            </label>
            <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;">
                <input type="checkbox" id="qNoStyles" checked> <code>no_styles = 0</code> 
            </label>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:16px; border-top:1px solid var(--pp-border); padding-top:12px;">
            <button class="pp-btn" onclick="closeQueueModal()">Cancel</button>
            <button class="pp-btn pp-btn-purple" id="qSubmitBtn" onclick="submitEnqueue()">🚀 Enqueue to Queue</button>
        </div>
    </div>
</div>

<!-- WRITER DOCS FULLSCREEN MODAL -->
<div class="pp-docs-bg" id="writerDocsBg">
    <div class="pp-docs-head">
        <div style="font-family:'Space Mono',monospace; font-weight:700; color:var(--pp-amber); font-size:0.9rem;">
            📘 Writer JSON Specification (Markdown)
        </div>
        <button type="button" class="pp-btn" onclick="closeWriterDocsModal()">✕ Close</button>
    </div>
    <div class="pp-docs-body">
        <textarea id="writerDocsTa" class="pp-docs-ta" readonly><?= htmlspecialchars($writerSpecMd, ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>
    <div class="pp-docs-foot">
        <button type="button" class="pp-btn pp-btn-teal" onclick="copyWriterDocs()"><i class="bi bi-clipboard"></i> Copy to Clipboard</button>
        <button type="button" class="pp-btn pp-btn-amber" onclick="downloadWriterDocs()"><i class="bi bi-download"></i> Download .md</button>
    </div>
</div>

<!-- CLI PROGRESS LOG MODAL -->
<div class="pp-cli-bg" id="cliModalBg">
    <div class="pp-cli-box">
        <div class="pp-cli-head">
            <div class="pp-cli-title">
                <span class="pp-cli-spinner" id="cliSpinner"></span>
                <span id="cliTitle">Processing…</span>
            </div>
            <div class="pp-cli-timer" id="cliTimer">0.0s</div>
        </div>
        <div class="pp-cli-log" id="cliLog"></div>
        <div class="pp-cli-foot">
            <div id="cliLinks" style="display:flex; gap:6px; flex-wrap:wrap;"></div>
            <button class="pp-btn" id="cliCloseBtn" onclick="cliClose()" disabled>Close</button>
        </div>
    </div>
</div>

<div id="toast-container"></div>
<script src="/js/toast.js"></script>
<script>
let curPage = 1;
let totalPages = 1;
let searchTimer = null;
let tplSearchTimer = null;
let loadedConfigs = [];
let loadedTemplates = [];
let allTemplatesCache = [];
let sequencesCache = [];
let activeInspectorId = null;
let activeInspectorConfig = null;
let activeInspectorItems = [];
let activeTplId = 0;
let activeTplSlots = [];
let queueTargetConfigId = null;

const ALIGN_TO_FOCUS = {
    'top-left': [0, 0], 'left-top': [0, 0],
    'top': [0.5, 0], 'top-center': [0.5, 0],
    'top-right': [1, 0], 'right-top': [1, 0],
    'left': [0, 0.5], 'center-left': [0, 0.5],
    'center': [0.5, 0.5],
    'right': [1, 0.5], 'center-right': [1, 0.5],
    'bottom-left': [0, 1], 'left-bottom': [0, 1],
    'bottom': [0.5, 1], 'bottom-center': [0.5, 1],
    'bottom-right': [1, 1], 'right-bottom': [1, 1],
};

// ── Writer Docs Modal Controller ─────────────────────────────────────────────
function openWriterDocsModal() {
    document.getElementById('writerDocsBg').classList.add('active');
}
function closeWriterDocsModal() {
    document.getElementById('writerDocsBg').classList.remove('active');
}
async function copyTextSafe(text, taEl, okMsg) {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            showToast(okMsg, 'success');
            return;
        }
    } catch (e) {}
    try {
        taEl.focus();
        taEl.select();
        taEl.setSelectionRange(0, text.length);
        const ok = document.execCommand('copy');
        showToast(ok ? okMsg : 'Select text manually to copy', ok ? 'success' : 'error');
    } catch (e) {
        showToast('Clipboard copy failed', 'error');
    }
}
function copyWriterDocs() {
    const ta = document.getElementById('writerDocsTa');
    copyTextSafe(ta.value, ta, 'Specification copied to clipboard');
}
function downloadWriterDocs() {
    const ta = document.getElementById('writerDocsTa');
    downloadBlob(ta.value, 'bang_page_plans_writer_spec.md', 'text/markdown;charset=utf-8');
}
function downloadBlob(text, filename, mime) {
    const blob = new Blob([text], { type: mime });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    showToast('Downloaded ' + filename, 'success');
}

// ── CLI Log Modal Controller ─────────────────────────────────────────────────
let cliStartMs = 0;
let cliTimerInt = null;

function cliOpen(title) {
    document.getElementById('cliTitle').textContent = title;
    document.getElementById('cliSpinner').style.display = 'inline-block';
    document.getElementById('cliLog').innerHTML = '';
    document.getElementById('cliLinks').innerHTML = '';
    document.getElementById('cliCloseBtn').disabled = true;
    document.getElementById('cliTimer').textContent = '0.0s';
    document.getElementById('cliModalBg').classList.add('active');

    cliStartMs = performance.now();
    clearInterval(cliTimerInt);
    cliTimerInt = setInterval(() => {
        const sec = ((performance.now() - cliStartMs) / 1000).toFixed(1);
        document.getElementById('cliTimer').textContent = sec + 's';
    }, 100);
}
function cliWrite(msg, level = 'info') {
    const log = document.getElementById('cliLog');
    const sec = ((performance.now() - cliStartMs) / 1000).toFixed(1).padStart(5, ' ');
    const line = document.createElement('div');
    line.className = `cli-line cli-${level}`;
    line.innerHTML = `<span class="cli-ts">[${sec}s]</span>${escHtml(msg)}`;
    log.appendChild(line);
    log.scrollTop = log.scrollHeight;
}
function cliDone(linksHtml = '') {
    clearInterval(cliTimerInt);
    const sec = ((performance.now() - cliStartMs) / 1000).toFixed(1);
    document.getElementById('cliTimer').textContent = sec + 's';
    document.getElementById('cliSpinner').style.display = 'none';
    document.getElementById('cliLinks').innerHTML = linksHtml;
    document.getElementById('cliCloseBtn').disabled = false;
}
function cliClose() {
    clearInterval(cliTimerInt);
    document.getElementById('cliModalBg').classList.remove('active');
}

// ── Init & Tabs ──────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', async () => {
    await Promise.all([loadSequencesDropdowns(), loadAllTemplatesForSelect()]);
    loadConfigs(1);
});

let genSeqTimer = null;

function openGenSeqPicker() {
    const q = document.getElementById('genSeqSearch').value.trim();
    if (!q && sequencesCache.length > 0) {
        renderGenSeqDropdown(sequencesCache);
    } else {
        fetchGenSeqOptions(q);
    }
}

function debounceGenSeqSearch(q) {
    clearTimeout(genSeqTimer);
    genSeqTimer = setTimeout(() => fetchGenSeqOptions(q.trim()), 250);
}

async function fetchGenSeqOptions(q) {
    const drop = document.getElementById('genSeqDrop');
    drop.innerHTML = '<div style="padding:10px;font-size:0.75rem;color:var(--pp-muted);">Searching sequences…</div>';
    drop.classList.add('open');

    const res = await getApi('bang_page_plans_api.php?action=list_sequences&q=' + encodeURIComponent(q || ''));
    if (!res.success) {
        drop.innerHTML = '<div style="padding:10px;font-size:0.75rem;color:var(--pp-red);">Error loading sequences</div>';
        return;
    }
    renderGenSeqDropdown(res.sequences || []);
}

const genSeqResultsMap = {};

function truncStr(str, maxLen = 44) {
    const s = String(str ?? '');
    return s.length > maxLen ? s.slice(0, maxLen - 1) + '…' : s;
}

function renderGenSeqDropdown(rows) {
    const drop = document.getElementById('genSeqDrop');
    if (!rows.length) {
        drop.innerHTML = '<div style="padding:10px;font-size:0.75rem;color:var(--pp-muted);">No matching sequences</div>';
        drop.classList.add('open');
        return;
    }
    rows.forEach(s => { genSeqResultsMap[String(s.id)] = s; });
    drop.innerHTML = rows.map(s => `
        <div class="pp-seq-item" onclick="pickGenSeqById(${Number(s.id)})" title="${escAttr(s.name || '')}">
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;min-width:0;">#${Number(s.id)} — ${escHtml(truncStr(s.name, 42))}</span>
            <span class="pp-badge" style="flex-shrink:0;">${Number(s.item_count ?? 0)}p</span>
        </div>
    `).join('');
    drop.classList.add('open');
}

function pickGenSeqById(id) {
    const s = genSeqResultsMap[String(id)] || sequencesCache.find(x => Number(x.id) === Number(id));
    if (s) {
        selectGenSequence(s.id, s.name || '', s.item_count ?? 0);
    } else {
        selectGenSequence(id, 'Sequence #' + id, '?');
    }
}

function selectGenSequence(id, name, itemCount) {
    document.getElementById('genSeqId').value = id;
    document.getElementById('genSeqSearch').value = '';
    const el = document.getElementById('genSeqSelectedText');
    el.textContent = `#${id} — ${truncStr(name, 38)} (${itemCount})`;
    el.title = `#${id} — ${name}`;
    document.getElementById('genSeqSelectedPill').style.display = 'flex';
    document.getElementById('genSeqDrop').classList.remove('open');
}

function clearGenSequence() {
    document.getElementById('genSeqId').value = '';
    document.getElementById('genSeqSelectedText').textContent = '';
    document.getElementById('genSeqSelectedPill').style.display = 'none';
}

// ── Inspector Linked NarSeq Picker ──
let insSeqTimer = null;

function openInsSeqPicker() {
    const q = document.getElementById('insSeqSearch').value.trim();
    if (!q && sequencesCache.length > 0) {
        renderInsSeqDropdown(sequencesCache);
    } else {
        fetchInsSeqOptions(q);
    }
}

function debounceInsSeqSearch(q) {
    clearTimeout(insSeqTimer);
    insSeqTimer = setTimeout(() => fetchInsSeqOptions(q.trim()), 250);
}

async function fetchInsSeqOptions(q) {
    const drop = document.getElementById('insSeqDrop');
    drop.innerHTML = '<div style="padding:10px;font-size:0.75rem;color:var(--pp-muted);">Searching sequences…</div>';
    drop.classList.add('open');

    const res = await getApi('bang_page_plans_api.php?action=list_sequences&q=' + encodeURIComponent(q || ''));
    if (!res.success) {
        drop.innerHTML = '<div style="padding:10px;font-size:0.75rem;color:var(--pp-red);">Error loading sequences</div>';
        return;
    }
    renderInsSeqDropdown(res.sequences || []);
}

function renderInsSeqDropdown(rows) {
    const drop = document.getElementById('insSeqDrop');
    if (!rows.length) {
        drop.innerHTML = '<div style="padding:10px;font-size:0.75rem;color:var(--pp-muted);">No matching sequences</div>';
        drop.classList.add('open');
        return;
    }
    rows.forEach(s => { genSeqResultsMap[String(s.id)] = s; });
    drop.innerHTML = rows.map(s => `
        <div class="pp-seq-item" onclick="pickInsSeqById(${Number(s.id)})" title="${escAttr(s.name || '')}">
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;min-width:0;">#${Number(s.id)} — ${escHtml(truncStr(s.name, 42))}</span>
            <span class="pp-badge" style="flex-shrink:0;">${Number(s.item_count ?? 0)}p</span>
        </div>
    `).join('');
    drop.classList.add('open');
}

function pickInsSeqById(id) {
    const s = genSeqResultsMap[String(id)] || sequencesCache.find(x => Number(x.id) === Number(id));
    selectInsSequence(id, s ? (s.name || '') : ('Sequence #' + id));
}

function selectInsSequence(id, name) {
    document.getElementById('insSeqId').value = id;
    document.getElementById('insSeqSearch').value = '';
    const el = document.getElementById('insSeqSelectedText');
    el.textContent = `#${id} — ${truncStr(name, 36)}`;
    el.title = `#${id} — ${name}`;
    document.getElementById('insSeqSelectedPill').style.display = 'flex';
    document.getElementById('insSeqDrop').classList.remove('open');
}

function clearInsSequence() {
    document.getElementById('insSeqId').value = '';
    document.getElementById('insSeqSelectedText').textContent = '';
    document.getElementById('insSeqSelectedPill').style.display = 'none';
}

document.addEventListener('click', (e) => {
    if (!e.target.closest('.pp-seq-wrap')) {
        document.querySelectorAll('.pp-seq-drop.open').forEach(d => d.classList.remove('open'));
    }
});

function switchPpTab(tab) {
    document.querySelectorAll('.pp-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    document.querySelectorAll('.pp-pane').forEach(p => p.classList.toggle('active', p.id === 'pane-' + tab));
    if (tab === 'templates' && loadedTemplates.length === 0) {
        loadTemplates();
    }
}

function toggleImpSeqSelect() {
    document.getElementById('impSeqWrap').style.display =
        document.getElementById('impLinkMode').value === 'single_sequence' ? 'block' : 'none';
}

function debounceLoadConfigs() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadConfigs(1), 300);
}

function debounceLoadTemplates() {
    clearTimeout(tplSearchTimer);
    tplSearchTimer = setTimeout(() => loadTemplates(), 250);
}

async function loadSequencesDropdowns() {
    try {
        const res = await fetch('bang_page_plans_api.php?action=list_sequences').then(r => r.json());
        if (!res.success) return;
        sequencesCache = res.sequences || [];
        const opts = sequencesCache.map(s => `<option value="${s.id}">#${s.id} — ${escHtml(truncStr(s.name, 42))} (${s.item_count})</option>`).join('');
        document.getElementById('impTargetSeqId').innerHTML = opts;
        const seqFilter = document.getElementById('filterSeqId').value;
        if (seqFilter) {
            const match = sequencesCache.find(s => String(s.id) === String(seqFilter));
            if (match) selectGenSequence(match.id, match.name, match.item_count);
            else selectGenSequence(seqFilter, 'Sequence #' + seqFilter, '?');
        }
    } catch (e) {}
}

// ── Wireframe Helper ─────────────────────────────────────────────────────────
function renderWireframeHtml(items, cw, ch, bg) {
    const w = Math.max(1, cw || 1024);
    const h = Math.max(1, ch || 1536);
    const slots = (items || []).filter(it => (it.type || 'panel') === 'panel').map(it => {
        const l = (it.x / w * 100).toFixed(2) + '%';
        const t = (it.y / h * 100).toFixed(2) + '%';
        const wp = (it.w / w * 100).toFixed(2) + '%';
        const hp = (it.h / h * 100).toFixed(2) + '%';
        return `<div class="pp-tpl-wire-slot" style="left:${l};top:${t};width:${wp};height:${hp};">${it.order || ''}</div>`;
    }).join('');
    return { aspect: `${w}/${h}`, bg: bg || '#000000', html: slots };
}

// ── Templates Management ─────────────────────────────────────────────────────
async function loadAllTemplatesForSelect() {
    const res = await getApi('bang_page_plans_api.php?action=list_templates');
    if (!res.success) return;
    allTemplatesCache = res.templates || [];
    const packs = res.packs || [];

    // Update Template Pack dropdowns
    const packFilter = document.getElementById('tplPackFilter');
    const prevPack = packFilter.value;
    packFilter.innerHTML = '<option value="">All Packs</option>' +
        packs.map(p => `<option value="${escAttr(p)}">${escHtml(p)}</option>`).join('');
    if (prevPack) packFilter.value = prevPack;

    const expSel = document.getElementById('tplExpPackSelect');
    expSel.innerHTML = '<option value="">All Templates</option>' +
        packs.map(p => `<option value="${escAttr(p)}">${escHtml(p)}</option>`).join('');

    // Update Generate tab template dropdown
    const genSel = document.getElementById('genTemplateSelect');
    const prevGen = genSel.value;
    const byPack = {};
    allTemplatesCache.forEach(t => {
        const pk = t.pack_name || 'Default';
        if (!byPack[pk]) byPack[pk] = [];
        byPack[pk].push(t);
    });
    let genHtml = '<option value="auto_grid">⚡ Auto Grid (fits any panel count)</option>';
    Object.keys(byPack).forEach(pk => {
        genHtml += `<optgroup label="${escAttr(pk)}">`;
        byPack[pk].forEach(t => {
            genHtml += `<option value="tpl:${t.id}">${escHtml(t.name)} (${t.panel_count}p · ${t.canvas_width}×${t.canvas_height})</option>`;
        });
        genHtml += '</optgroup>';
    });
    genSel.innerHTML = genHtml;
    if (prevGen) genSel.value = prevGen;
    onGenTemplateChange();
}

function onGenTemplateChange() {
    const val = document.getElementById('genTemplateSelect').value;
    const isTpl = val.startsWith('tpl:');
    document.getElementById('genAutoGridOpts').style.display = isTpl ? 'none' : 'block';
    const box = document.getElementById('genTplPreview');

    if (isTpl) {
        const tid = parseInt(val.slice(4), 10);
        const tpl = allTemplatesCache.find(t => t.id === tid);
        if (tpl) {
            const wf = renderWireframeHtml(tpl.items, tpl.canvas_width, tpl.canvas_height, tpl.bg_color);
            box.style.aspectRatio = wf.aspect;
            box.style.background = wf.bg;
            box.innerHTML = wf.html;
            return;
        }
    }
    box.style.aspectRatio = '1024/1536';
    box.style.background = '#000';
    box.innerHTML = '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:\'Space Mono\',monospace;font-size:0.65rem;color:var(--pp-muted);text-align:center;padding:6px;">Auto Grid</div>';
}

async function loadTemplates() {
    const q = document.getElementById('tplSearch').value.trim();
    const pack = document.getElementById('tplPackFilter').value;
    const pc = document.getElementById('tplPanelFilter').value;
    const list = document.getElementById('templatesList');
    list.innerHTML = '<div class="pp-card" style="grid-column:1/-1;text-align:center;color:var(--pp-muted);">Loading templates…</div>';

    const params = new URLSearchParams({ action: 'list_templates' });
    if (q) params.set('q', q);
    if (pack) params.set('pack_name', pack);
    if (pc) params.set('panel_count', pc);

    const res = await getApi('bang_page_plans_api.php?' + params.toString());
    if (!res.success) {
        list.innerHTML = `<div class="pp-card" style="grid-column:1/-1;color:var(--pp-red);">${escHtml(res.message || 'Load failed')}</div>`;
        return;
    }

    loadedTemplates = res.templates || [];
    if (!loadedTemplates.length) {
        list.innerHTML = '<div class="pp-card" style="grid-column:1/-1;text-align:center;color:var(--pp-muted);">No matching templates. Create one or import a Template Pack!</div>';
        return;
    }

    list.innerHTML = loadedTemplates.map(t => {
        const wf = renderWireframeHtml(t.items, t.canvas_width, t.canvas_height, t.bg_color);
        const hasErr = t.errors && t.errors.length > 0;
        return `
        <div class="pp-item-card">
            <div class="pp-item-head">
                <div>
                    <div class="pp-item-title">${escHtml(t.name)}</div>
                    <div style="font-size:0.7rem; color:var(--pp-muted); margin-top:2px;">
                        key: <code>${escHtml(t.template_key)}</code>
                    </div>
                </div>
                <span class="pp-badge ${hasErr ? 'err' : 'teal'}">${t.panel_count}p</span>
            </div>

            <div class="pp-thumb-row">
                <div class="pp-tpl-wire" style="aspect-ratio:${wf.aspect}; background:${escAttr(wf.bg)};">${wf.html}</div>
                <div style="display:flex; flex-direction:column; gap:5px; flex:1; min-width:0;">
                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                        <span class="pp-badge">${escHtml(t.pack_name || 'Default')}</span>
                        <span class="pp-badge">${t.canvas_width}×${t.canvas_height}</span>
                        <span class="pp-badge">${escHtml(t.border_style || 'borderless')}</span>
                    </div>
                    ${t.description ? `<div style="font-size:0.74rem; color:var(--pp-muted); line-height:1.35;">${escHtml(t.description)}</div>` : ''}
                </div>
            </div>

            <div class="pp-actions">
                <button class="pp-btn" onclick="openTemplateEditor(${t.id})">✏️ Edit</button>
                <button class="pp-btn" onclick="cloneTemplate(${t.id})">📋 Clone</button>
                <button class="pp-btn pp-btn-teal" onclick="useTemplateOnSeq(${t.id})">⚡ Use</button>
                <button class="pp-btn pp-btn-danger" onclick="deleteTemplateFromList(${t.id})" style="margin-left:auto;"><i class="bi bi-trash"></i></button>
            </div>
        </div>`;
    }).join('');
}

function useTemplateOnSeq(tplId) {
    switchPpTab('generate');
    const sel = document.getElementById('genTemplateSelect');
    sel.value = 'tpl:' + tplId;
    onGenTemplateChange();
}

function openNewTemplateEditor(prefill = null) {
    activeTplId = 0;
    document.getElementById('tplEdTitle').textContent = 'New Page Template';
    document.getElementById('tplEdName').value = prefill?.name || '';
    document.getElementById('tplEdKey').value = prefill?.template_key || '';
    document.getElementById('tplEdPack').value = prefill?.pack_name || 'Custom';
    document.getElementById('tplEdDesc').value = prefill?.description || '';
    document.getElementById('tplEdW').value = prefill?.canvas_width || 1024;
    document.getElementById('tplEdH').value = prefill?.canvas_height || 1536;
    document.getElementById('tplEdBg').value = prefill?.bg_color || '#000000';
    document.getElementById('tplEdBorder').value = prefill?.border_style || 'borderless';
    document.getElementById('tplEdStrokeColor').value = prefill?.stroke_color || '#222222';
    document.getElementById('tplEdStrokeW').value = prefill?.stroke_width ?? 2;
    activeTplSlots = prefill?.items ? JSON.parse(JSON.stringify(prefill.items)) : [
        { type: 'panel', order: 1, x: 24, y: 24, w: 976, h: 736, fit: 'cover', align: 'center' },
        { type: 'panel', order: 2, x: 24, y: 776, w: 976, h: 736, fit: 'cover', align: 'center' }
    ];
    document.getElementById('tplEdDelBtn').style.display = 'none';
    document.getElementById('tplEdExportBtn').style.display = 'none';
    renderTemplateSlotsEditor();
    renderTemplateEditorPreview();
    document.getElementById('tplEditorBg').classList.add('active');
}

async function openTemplateEditor(id) {
    const res = await getApi(`bang_page_plans_api.php?action=get_template&id=${id}`);
    if (!res.success) return showToast(res.message || 'Load failed', 'error');
    const t = res.template;
    activeTplId = t.id;
    document.getElementById('tplEdTitle').textContent = `Template: ${t.name} (#${t.id})`;
    document.getElementById('tplEdName').value = t.name || '';
    document.getElementById('tplEdKey').value = t.template_key || '';
    document.getElementById('tplEdPack').value = t.pack_name || 'Custom';
    document.getElementById('tplEdDesc').value = t.description || '';
    document.getElementById('tplEdW').value = t.canvas_width;
    document.getElementById('tplEdH').value = t.canvas_height;
    document.getElementById('tplEdBg').value = t.bg_color || '#000000';
    document.getElementById('tplEdBorder').value = t.border_style || 'borderless';
    document.getElementById('tplEdStrokeColor').value = t.stroke_color || '#222222';
    document.getElementById('tplEdStrokeW').value = t.stroke_width ?? 2;
    activeTplSlots = t.items || [];
    document.getElementById('tplEdDelBtn').style.display = 'inline-flex';
    document.getElementById('tplEdExportBtn').style.display = 'inline-flex';
    renderTemplateSlotsEditor();
    renderTemplateEditorPreview();
    document.getElementById('tplEditorBg').classList.add('active');
}

function closeTemplateEditor() {
    document.getElementById('tplEditorBg').classList.remove('active');
}

function renderTemplateSlotsEditor() {
    const alignChoices = ['center','top','bottom','left','right','top-left','top-right','bottom-left','bottom-right'];
    const list = document.getElementById('tplEdSlotsList');
    list.innerHTML = activeTplSlots.map((s, idx) => {
        if ((s.type || 'panel') === 'spacer') {
            return `<div class="pp-slot-row" style="display:flex;gap:8px;align-items:center;">
                <span class="pp-badge">Spacer</span>
                <input type="number" class="pp-input" style="width:90px;" value="${s.h || 16}" oninput="activeTplSlots[${idx}].h=+this.value;syncTplRawJson();renderTemplateEditorPreview();">
                <button class="pp-btn pp-btn-danger" style="margin-left:auto;" onclick="removeTplSlot(${idx})">✕</button>
            </div>`;
        }
        return `<div class="pp-slot-row">
            <div class="pp-slot-grid">
                <div><label class="pp-label">Ord</label><input type="number" class="pp-input" value="${s.order || idx+1}" oninput="activeTplSlots[${idx}].order=+this.value;syncTplRawJson();renderTemplateEditorPreview();"></div>
                <div><label class="pp-label">X</label><input type="number" class="pp-input" value="${s.x ?? 0}" oninput="activeTplSlots[${idx}].x=+this.value;syncTplRawJson();renderTemplateEditorPreview();"></div>
                <div><label class="pp-label">Y</label><input type="number" class="pp-input" value="${s.y ?? 0}" oninput="activeTplSlots[${idx}].y=+this.value;syncTplRawJson();renderTemplateEditorPreview();"></div>
                <div><label class="pp-label">W</label><input type="number" class="pp-input" value="${s.w ?? 0}" oninput="activeTplSlots[${idx}].w=+this.value;syncTplRawJson();renderTemplateEditorPreview();"></div>
                <div><label class="pp-label">H</label><input type="number" class="pp-input" value="${s.h ?? 0}" oninput="activeTplSlots[${idx}].h=+this.value;syncTplRawJson();renderTemplateEditorPreview();"></div>
            </div>
            <div class="pp-slot-grid2">
                <select class="pp-select" onchange="activeTplSlots[${idx}].fit=this.value;syncTplRawJson();">
                    <option value="cover" ${(s.fit||'cover')==='cover'?'selected':''}>cover</option>
                    <option value="contain" ${s.fit==='contain'?'selected':''}>contain</option>
                </select>
                <select class="pp-select" onchange="activeTplSlots[${idx}].align=this.value;syncTplRawJson();">
                    ${alignChoices.map(a => `<option value="${a}" ${(s.align||'center')===a?'selected':''}>${a}</option>`).join('')}
                </select>
                <input type="text" class="pp-input" placeholder="role (opt)" value="${escAttr(s.role || '')}" oninput="activeTplSlots[${idx}].role=this.value;syncTplRawJson();">
                <button class="pp-btn pp-btn-danger" onclick="removeTplSlot(${idx})">✕ Remove</button>
            </div>
        </div>`;
    }).join('');
    syncTplRawJson();
}

function syncTplRawJson() {
    document.getElementById('tplEdRawJson').value = JSON.stringify(activeTplSlots, null, 2);
}

function onTplRawJsonInput() {
    try {
        const parsed = JSON.parse(document.getElementById('tplEdRawJson').value);
        if (Array.isArray(parsed)) {
            activeTplSlots = parsed;
            renderTemplateEditorPreview();
        }
    } catch (e) {}
}

function addTemplateSlot() {
    const nextOrder = activeTplSlots.filter(s => (s.type || 'panel') === 'panel').length + 1;
    activeTplSlots.push({ type: 'panel', order: nextOrder, x: 24, y: 24, w: 480, h: 480, fit: 'cover', align: 'center' });
    renderTemplateSlotsEditor();
    renderTemplateEditorPreview();
}

function removeTplSlot(idx) {
    activeTplSlots.splice(idx, 1);
    renderTemplateSlotsEditor();
    renderTemplateEditorPreview();
}

function snapTemplateSlots8px() {
    const snap = v => Math.round((Number(v) || 0) / 8) * 8;
    activeTplSlots.forEach(s => {
        if ((s.type || 'panel') !== 'panel') return;
        s.x = Math.max(0, snap(s.x));
        s.y = Math.max(0, snap(s.y));
        s.w = Math.max(8, snap(s.w));
        s.h = Math.max(8, snap(s.h));
    });
    renderTemplateSlotsEditor();
    renderTemplateEditorPreview();
    showToast('Snapped all slots to 8px grid', 'info');
}

function renderTemplateEditorPreview() {
    const cw = Math.max(64, parseInt(document.getElementById('tplEdW').value, 10) || 1024);
    const ch = Math.max(64, parseInt(document.getElementById('tplEdH').value, 10) || 1536);
    const bg = document.getElementById('tplEdBg').value || '#000000';
    const border = document.getElementById('tplEdBorder').value || 'borderless';
    const strokeC = document.getElementById('tplEdStrokeColor').value || '#222222';
    const strokeW = parseFloat(document.getElementById('tplEdStrokeW').value) || 1;

    const errors = [];
    const warnings = [];
    const panels = activeTplSlots.filter(s => (s.type || 'panel') === 'panel');

    panels.forEach((p, idx) => {
        const o = p.order || idx + 1;
        if (p.w <= 0 || p.h <= 0) errors.push(`Slot #${o} invalid dimensions.`);
        if (p.x < 0 || p.y < 0 || p.x + p.w > cw || p.y + p.h > ch) errors.push(`Slot #${o} out of canvas bounds.`);
        if (p.w > 0 && p.h > 0 && Math.max(p.w / p.h, p.h / p.w) > 3.0) warnings.push(`Slot #${o} sliver > 3:1.`);
        if (p.x % 8 || p.y % 8 || p.w % 8 || p.h % 8) warnings.push(`Slot #${o} off 8px grid.`);
    });
    for (let i = 0; i < panels.length; i++) {
        for (let j = i + 1; j < panels.length; j++) {
            const a = panels[i], b = panels[j];
            if (a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y) {
                errors.push(`Overlap between Slot #${a.order || i+1} and Slot #${b.order || j+1}.`);
            }
        }
    }

    const alerts = [];
    errors.forEach(e => alerts.push(`<div class="pp-badge err" style="display:block;margin-bottom:4px;padding:5px 8px;">✕ ${escHtml(e)}</div>`));
    warnings.forEach(w => alerts.push(`<div class="pp-badge warn" style="display:block;margin-bottom:4px;padding:5px 8px;">⚠ ${escHtml(w)}</div>`));
    if (!alerts.length) alerts.push(`<div class="pp-badge ok" style="display:block;padding:5px 8px;">✓ Valid ${panels.length}-panel template (8px aligned, no overlaps)</div>`);
    document.getElementById('tplEdAlerts').innerHTML = alerts.join('');

    const box = document.getElementById('tplEdPreviewBox');
    box.style.aspectRatio = `${cw} / ${ch}`;
    box.style.background = bg;
    box.innerHTML = panels.map((it, idx) => {
        const left = (it.x / cw * 100).toFixed(3) + '%';
        const top  = (it.y / ch * 100).toFixed(3) + '%';
        const wPct = (it.w / cw * 100).toFixed(3) + '%';
        const hPct = (it.h / ch * 100).toFixed(3) + '%';
        const oob  = it.x < 0 || it.y < 0 || (it.x + it.w) > cw || (it.y + it.h) > ch;
        const bStyle = (it.border_style || border) === 'solid'
            ? `border:${Math.max(1, Math.round(strokeW))}px solid ${escAttr(it.stroke_color || strokeC)};` : '';
        return `<div class="pp-panel-box ${oob ? 'has-err' : ''}" style="left:${left};top:${top};width:${wPct};height:${hPct};${bStyle}">
            <div style="font-family:'Space Mono',monospace;font-size:0.65rem;color:var(--pp-muted);text-align:center;">
                #${it.order || idx+1}<br>${it.w}×${it.h}${it.role ? '<br>' + escHtml(it.role) : ''}
            </div>
        </div>`;
    }).join('');
}

async function saveCurrentTemplate() {
    const fd = new FormData();
    fd.append('action', 'save_template');
    fd.append('id', activeTplId);
    fd.append('name', document.getElementById('tplEdName').value.trim());
    fd.append('template_key', document.getElementById('tplEdKey').value.trim());
    fd.append('pack_name', document.getElementById('tplEdPack').value.trim());
    fd.append('description', document.getElementById('tplEdDesc').value.trim());
    fd.append('canvas_width', document.getElementById('tplEdW').value);
    fd.append('canvas_height', document.getElementById('tplEdH').value);
    fd.append('bg_color', document.getElementById('tplEdBg').value);
    fd.append('border_style', document.getElementById('tplEdBorder').value);
    fd.append('stroke_color', document.getElementById('tplEdStrokeColor').value);
    fd.append('stroke_width', document.getElementById('tplEdStrokeW').value);
    fd.append('items_json', document.getElementById('tplEdRawJson').value);

    const res = await postApi(fd);
    if (res.success) {
        showToast(res.message || 'Template saved!', 'success');
        closeTemplateEditor();
        await loadAllTemplatesForSelect();
        loadTemplates();
    } else {
        showToast(res.message || 'Save failed', 'error');
    }
}

async function cloneTemplate(id) {
    const fd = new FormData();
    fd.append('action', 'clone_template');
    fd.append('id', id);
    const res = await postApi(fd);
    if (res.success) {
        showToast(res.message || 'Cloned', 'success');
        await loadAllTemplatesForSelect();
        loadTemplates();
    } else {
        showToast(res.message || 'Clone failed', 'error');
    }
}

async function deleteCurrentTemplate() {
    if (!activeTplId || !confirm('Delete this template? Existing Page Plans already generated from it are unaffected.')) return;
    const fd = new FormData();
    fd.append('action', 'delete_template');
    fd.append('id', activeTplId);
    const res = await postApi(fd);
    if (res.success) {
        showToast('Template deleted', 'info');
        closeTemplateEditor();
        await loadAllTemplatesForSelect();
        loadTemplates();
    } else {
        showToast(res.message || 'Delete failed', 'error');
    }
}

async function deleteTemplateFromList(id) {
    const t = loadedTemplates.find(x => x.id === id);
    const label = t ? t.name : ('#' + id);
    if (!confirm(`Delete template "${label}"? Existing Page Plans will not be affected.`)) return;
    const fd = new FormData();
    fd.append('action', 'delete_template');
    fd.append('id', id);
    const res = await postApi(fd);
    if (res.success) {
        showToast('Deleted ' + label, 'info');
        await loadAllTemplatesForSelect();
        loadTemplates();
    } else {
        showToast(res.message || 'Delete failed', 'error');
    }
}

function saveCurrentPlanAsTemplate() {
    if (!activeInspectorConfig) return;
    const c = activeInspectorConfig;
    const cleanSlots = (activeInspectorItems || []).map(it => {
        if (it.type === 'spacer') return { type: 'spacer', h: it.h };
        const slot = {
            type: 'panel', order: it.order, x: it.x, y: it.y, w: it.w, h: it.h,
            fit: it.fit || 'cover', align: it.align || 'center'
        };
        if (it.zoom && it.zoom !== 1) slot.zoom = it.zoom;
        if (it.render_w) slot.render_w = it.render_w;
        if (it.render_h) slot.render_h = it.render_h;
        return slot;
    });
    closeInspector();
    switchPpTab('templates');
    openNewTemplateEditor({
        name: c.page_id + ' Template',
        template_key: (c.page_id || 'custom').toLowerCase().replace(/[^a-z0-9_]+/g, '_') + '_tpl',
        pack_name: c.project_code || 'Custom',
        canvas_width: c.canvas_width,
        canvas_height: c.canvas_height,
        bg_color: c.bg_color,
        border_style: c.border_style,
        stroke_color: c.stroke_color,
        stroke_width: c.stroke_width,
        items: cleanSlots,
    });
}

// ── Template Pack Import / Export ────────────────────────────────────────────
function openTplImportModal() {
    document.getElementById('tplImportBg').classList.add('active');
}
function closeTplImportModal() {
    document.getElementById('tplImportBg').classList.remove('active');
}
function loadTplPackFile(input) {
    const f = input.files && input.files[0];
    if (!f) return;
    const r = new FileReader();
    r.onload = () => {
        document.getElementById('tplImpJson').value = r.result;
        showToast('Template pack loaded into editor', 'info');
    };
    r.readAsText(f);
}

function fillSampleTplPack() {
    document.getElementById('tplImpJson').value = JSON.stringify({
        schema_version: "0.1",
        pack_name: "XMAS_CAROL_CORE",
        templates: [
            {
                template_key: "xc_3_tall_left",
                name: "3 Panel — Tall Left + 2 Right",
                description: "Full-height left panel with two stacked right panels",
                canvas: { w: 1024, h: 1536, bg: "#000000" },
                border_style: "borderless",
                items: [
                    { type: "panel", order: 1, x: 24, y: 24, w: 480, h: 1488, fit: "cover", align: "top", role: "character_tall" },
                    { type: "panel", order: 2, x: 520, y: 24, w: 480, h: 736, fit: "cover", align: "center", role: "reaction" },
                    { type: "panel", order: 3, x: 520, y: 776, w: 480, h: 736, fit: "cover", align: "center", role: "detail" }
                ]
            }
        ]
    }, null, 2);
}

async function submitImportTplPack() {
    const jsonText = document.getElementById('tplImpJson').value.trim();
    if (!jsonText) return showToast('Paste or upload a template pack JSON first', 'error');

    const fd = new FormData();
    fd.append('action', 'import_template_pack');
    fd.append('json_text', jsonText);
    fd.append('pack_name_override', document.getElementById('tplImpPackOverride').value.trim());
    fd.append('overwrite', document.getElementById('tplImpOverwrite').checked ? '1' : '0');

    const res = await postApi(fd);
    if (res.success) {
        showToast(res.message || 'Templates imported!', 'success');
        closeTplImportModal();
        await loadAllTemplatesForSelect();
        loadTemplates();
    } else {
        showToast(res.message || 'Import failed', 'error');
    }
}

let tplExportSingleId = 0;
async function openTplExportModal(singleId = 0) {
    tplExportSingleId = singleId || 0;
    document.getElementById('tplExpScopeRow').style.display = tplExportSingleId > 0 ? 'none' : 'flex';
    document.getElementById('tplExportBg').classList.add('active');
    await refreshTplExportJson();
}
function closeTplExportModal() {
    document.getElementById('tplExportBg').classList.remove('active');
}
async function refreshTplExportJson() {
    const params = new URLSearchParams({ action: 'export_template_pack' });
    if (tplExportSingleId > 0) {
        params.set('id', tplExportSingleId);
    } else {
        const pk = document.getElementById('tplExpPackSelect').value;
        if (pk) params.set('pack_name', pk);
    }
    document.getElementById('tplExpJson').value = 'Loading…';
    const res = await getApi('bang_page_plans_api.php?' + params.toString());
    if (res.success) {
        document.getElementById('tplExpJson').value = JSON.stringify(res.pack, null, 2);
    } else {
        document.getElementById('tplExpJson').value = '';
        showToast(res.message || 'Export failed', 'error');
    }
}
function copyTplExportJson() {
    const ta = document.getElementById('tplExpJson');
    copyTextSafe(ta.value, ta, 'Template pack JSON copied');
}
function downloadTplExportJson() {
    const ta = document.getElementById('tplExpJson');
    const pk = document.getElementById('tplExpPackSelect').value || 'bang_page_templates';
    const safeName = pk.toLowerCase().replace(/[^a-z0-9_-]+/g, '_') + '.json';
    downloadBlob(ta.value, safeName, 'application/json;charset=utf-8');
}

// ── Page Plans List & Import ─────────────────────────────────────────────────
async function loadConfigs(page, showCli = false) {
    curPage = Math.max(1, page);
    const q = document.getElementById('filterSearch').value.trim();
    const seqId = document.getElementById('filterSeqId').value.trim();
    const list = document.getElementById('plansList');
    list.innerHTML = '<div class="pp-card" style="grid-column:1/-1;text-align:center;color:var(--pp-muted);">Loading page plans…</div>';

    if (showCli) {
        cliOpen('Refreshing Page Plans');
        cliWrite('Querying narrative_sequence_panel_configs...');
    }

    const params = new URLSearchParams({ action: 'list_configs', page: curPage, q });
    if (seqId) params.set('sequence_id', seqId);

    const res = await getApi('bang_page_plans_api.php?' + params.toString());
    if (!res.success) {
        list.innerHTML = `<div class="pp-card" style="grid-column:1/-1;color:var(--pp-red);">${escHtml(res.message || 'Load failed')}</div>`;
        if (showCli) { cliWrite('✕ ' + (res.message || 'Load failed'), 'err'); cliDone(); }
        return;
    }

    loadedConfigs = res.configs || [];
    totalPages = res.pages || 1;

    if (showCli) {
        cliWrite(`✓ Loaded ${loadedConfigs.length} plan(s) (total ${res.total || loadedConfigs.length}).`, 'ok');
        cliDone();
        setTimeout(() => { if (document.getElementById('cliModalBg').classList.contains('active')) cliClose(); }, 600);
    }

    if (!loadedConfigs.length) {
        list.innerHTML = '<div class="pp-card" style="grid-column:1/-1;text-align:center;color:var(--pp-muted);">No page plans yet. Import JSON or generate one from a NarSeq.</div>';
    } else {
        list.innerHTML = loadedConfigs.map(c => {
            const sum = c.summary || {};
            const qs  = c.queue_status || {};
            const activeQ = (qs.pending || 0) + (qs.processing || 0);
            const readyText = `${sum.ready_frames || 0}/${sum.panel_count || 0} frames`;
            const statusClass = (c.errors && c.errors.length) ? 'err' : ((sum.missing_frames || sum.missing_sketches) ? 'warn' : 'ok');
            const thumbUrl = c.last_frame_filename ? '/' + c.last_frame_filename.replace(/^\/+/, '') : '';
            return `
            <div class="pp-item-card">
                <div class="pp-item-head">
                    <div>
                        <div class="pp-item-title" title="${escAttr(c.page_id)}">${escHtml(truncStr(c.page_id, 46))}</div>
                        <div style="font-size:0.72rem; color:var(--pp-muted); margin-top:2px;">
                            ${c.project_code ? escHtml(c.project_code) + ' · ' : ''}${c.sequence_key ? escHtml(c.sequence_key) + ' · ' : ''}${c.canvas_width}×${c.canvas_height}
                        </div>
                    </div>
                    <span class="pp-badge ${statusClass}">${readyText}</span>
                </div>

                <div class="pp-thumb-row">
                    ${thumbUrl ? `<img src="${escAttr(thumbUrl)}" class="pp-rendered-thumb" loading="lazy">` : ''}
                    <div style="display:flex; flex-direction:column; gap:5px; flex:1; min-width:0;">
                        <div style="display:flex; gap:5px; flex-wrap:wrap;">
                            ${c.narrative_sequence_id
                                ? `<a href="narseq.php?id=${c.narrative_sequence_id}" class="pp-badge" style="text-decoration:none; color:var(--pp-teal);">🎬 NarSeq #${c.narrative_sequence_id}</a>`
                                : `<span class="pp-badge">Unlinked NarSeq</span>`}
                            ${activeQ > 0 ? `<a href="view_queue.php" target="_blank" class="pp-badge purple" style="text-decoration:none;">⏳ ${activeQ} queued</a>` : ''}
                            ${(qs.failed || 0) > 0 ? `<a href="view_queue.php" target="_blank" class="pp-badge err" style="text-decoration:none;">⚠ ${qs.failed} failed</a>` : ''}
                        </div>
                        ${c.last_frame_id
                            ? `<div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <a href="view_frame.php?frame_id=${c.last_frame_id}" target="_blank" class="pp-badge ok" style="text-decoration:none;">🖼 Frame #${c.last_frame_id}</a>
                                <a href="bang.php?composite_id=${c.last_composite_id}&canvas_id=${c.last_canvas_id}" target="_blank" class="pp-badge" style="text-decoration:none; color:var(--pp-amber);">💥 Open BANG!</a>
                               </div>`
                            : `<div style="font-size:0.72rem; color:var(--pp-muted);">Not rendered yet</div>`}
                    </div>
                </div>

                <div class="pp-actions">
                    <button class="pp-btn" onclick="openInspector(${c.id})">🔍 Preview</button>
                    <button class="pp-btn pp-btn-purple" onclick="openQueueModal(${c.id})" title="Queue panel renders">🚀 Queue</button>
                    <button class="pp-btn pp-btn-amber" onclick="quickRender(${c.id}, this)" ${!sum.is_valid ? 'disabled' : ''}>⚡ Render</button>
                    <button class="pp-btn pp-btn-danger" onclick="deleteConfigFromList(${c.id})" title="Delete page plan (keeps NarSeq)" style="margin-left:auto;"><i class="bi bi-trash"></i></button>
                </div>
            </div>`;
        }).join('');
    }

    const pager = document.getElementById('plansPager');
    pager.style.display = totalPages > 1 ? 'flex' : 'none';
    document.getElementById('pgLabel').textContent = `Page ${curPage} / ${totalPages}`;
    document.getElementById('pgPrev').disabled = curPage <= 1;
    document.getElementById('pgNext').disabled = curPage >= totalPages;
}

function loadJsonFile(input) {
    const file = input.files && input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
        document.getElementById('impJsonText').value = reader.result;
        showToast('JSON file loaded into editor', 'info');
    };
    reader.readAsText(file);
}

function fillSampleJson() {
    document.getElementById('impJsonText').value = JSON.stringify({
        schema_version: "0.1",
        project: "XL1",
        sequence: "XL1_ST01_SEQ03",
        pages: [{
            page_id: "XL1_ST01_SEQ03_P005",
            canvas: { w: 1024, h: 1536, bg: "#000000" },
            export_size: { w: 1024, h: 1536 },
            items: [
                { type: "panel", sketch_name: "XL1_ST01_SEQ03_P005_PANEL_A", order: 1, x: 24, y: 24, w: 976, h: 360, fit: "cover", align: "center" },
                { type: "spacer", h: 16 },
                { type: "panel", sketch_name: "XL1_ST01_SEQ03_P005_PANEL_B", order: 2, x: 24, y: 400, w: 480, h: 520, fit: "cover", align: "top" },
                { type: "panel", sketch_name: "XL1_ST01_SEQ03_P005_PANEL_C", order: 3, x: 520, y: 400, w: 480, h: 520, fit: "cover", align: "center", zoom: 1.15 },
                { type: "panel", sketch_name: "XL1_ST01_SEQ03_P005_PANEL_D", order: 4, x: 24, y: 936, w: 976, h: 576 }
            ]
        }]
    }, null, 2);
}

async function submitImportJson() {
    const jsonText = document.getElementById('impJsonText').value.trim();
    if (!jsonText) return showToast('Paste or upload JSON first', 'error');

    cliOpen('Importing JSON');
    cliWrite('Validating JSON payload...');

    const fd = new FormData();
    fd.append('action', 'import_json');
    fd.append('json_text', jsonText);
    fd.append('link_mode', document.getElementById('impLinkMode').value);
    fd.append('narrative_sequence_id', document.getElementById('impTargetSeqId').value);
    fd.append('border_style', document.getElementById('impBorderStyle').value);
    fd.append('stroke_color', document.getElementById('impStrokeColor').value);
    fd.append('stroke_width', document.getElementById('impStrokeWidth').value);
    fd.append('overwrite', document.getElementById('impOverwrite').checked ? '1' : '0');
    fd.append('ingest_continuity', document.getElementById('impIngestContinuity').checked ? '1' : '0');
    fd.append('inherit_frames', document.getElementById('impInheritFrames').checked ? '1' : '0');

    cliWrite('Sending to server (Continuity expand + Page Plan save)...');
    const res = await postApi(fd);
    if (res.success) {
        cliWrite('✓ ' + (res.message || 'Imported!'), 'ok');
        (res.results || []).forEach(r => {
            cliWrite(`  → Plan #${r.id} (${r.page_id})${r.sequence_id ? ' linked to NarSeq #' + r.sequence_id : ''}`, 'info');
        });
        cliDone();
        showToast(res.message || 'Imported!', 'success');
        await loadSequencesDropdowns();
        switchPpTab('plans');
        loadConfigs(1);
        if (res.saved_ids && res.saved_ids.length === 1) {
            setTimeout(() => { cliClose(); openInspector(res.saved_ids[0]); }, 650);
        }
    } else {
        cliWrite('✕ ' + (res.message || 'Import failed'), 'err');
        cliDone();
        showToast(res.message || 'Import failed', 'error');
    }
}

async function submitGenerateFromSeq() {
    const seqId = document.getElementById('genSeqId').value;
    if (!seqId) return showToast('Select a Narrative Sequence', 'error');

    const tplChoice = document.getElementById('genTemplateSelect').value;
    const isTpl = tplChoice.startsWith('tpl:');

    cliOpen('Generating Page Plan');
    cliWrite(isTpl ? `Applying Template #${tplChoice.slice(4)} to NarSeq #${seqId}...` : `Generating Auto Grid for NarSeq #${seqId}...`);

    const fd = new FormData();
    fd.append('action', 'generate_from_sequence');
    fd.append('sequence_id', seqId);
    if (isTpl) {
        fd.append('template_id', tplChoice.slice(4));
    } else {
        fd.append('preset', 'auto_grid');
        fd.append('canvas_width', document.getElementById('genW').value);
        fd.append('canvas_height', document.getElementById('genH').value);
        fd.append('margin', document.getElementById('genMargin').value);
        fd.append('gutter', document.getElementById('genGutter').value);
        fd.append('bg_color', document.getElementById('genBg').value);
        fd.append('border_style', document.getElementById('genBorder').value);
    }

    const res = await postApi(fd);
    if (res.success) {
        cliWrite('✓ ' + (res.message || 'Generated!'), 'ok');
        cliDone();
        showToast(res.message || 'Generated!', 'success');
        switchPpTab('plans');
        await loadConfigs(1);
        if (res.config_id) {
            setTimeout(() => { cliClose(); openInspector(res.config_id); }, 450);
        }
    } else {
        cliWrite('✕ ' + (res.message || 'Generation failed'), 'err');
        cliDone();
        showToast(res.message || 'Generation failed', 'error');
    }
}

// ── Inspector Modal ──────────────────────────────────────────────────────────
async function openInspector(id) {
    activeInspectorId = id;
    const loadingTimer = setTimeout(() => {
        cliOpen(`Loading Page Plan #${id}`);
        cliWrite('Resolving sketches, frames & checking dimensions...');
    }, 350);

    const res = await getApi(`bang_page_plans_api.php?action=get_config&id=${id}`);
    clearTimeout(loadingTimer);
    if (document.getElementById('cliModalBg').classList.contains('active')) {
        cliClose();
    }

    if (!res.success) return showToast(res.message || 'Could not load config', 'error');

    const c = res.config;
    activeInspectorConfig = c;
    activeInspectorItems  = res.items || [];

    document.getElementById('insTitle').textContent = `${c.page_id} (#${c.id})`;
    document.getElementById('insPageId').value = c.page_id || '';
    if (c.narrative_sequence_id) {
        selectInsSequence(c.narrative_sequence_id, c.sequence_name || ('Sequence #' + c.narrative_sequence_id));
    } else {
        clearInsSequence();
    }
    document.getElementById('insCanvasW').value = c.canvas_width;
    document.getElementById('insCanvasH').value = c.canvas_height;
    document.getElementById('insExportW').value = c.export_width;
    document.getElementById('insExportH').value = c.export_height;
    document.getElementById('insBg').value = c.bg_color || '#000000';
    document.getElementById('insBorder').value = c.border_style || 'borderless';
    document.getElementById('insStrokeColor').value = c.stroke_color || '#222222';
    document.getElementById('insStrokeWidth').value = c.stroke_width ?? 2;
    document.getElementById('insConfigJson').value = JSON.stringify(c.config_data || {}, null, 2);

    const alerts = [];
    const qs = res.queue_status || {};
    const activeQ = (qs.pending || 0) + (qs.processing || 0);
    if (activeQ > 0) alerts.push(`<div class="pp-badge purple" style="display:block; margin-bottom:4px; padding:6px 8px;">⏳ ${activeQ} panel job(s) currently pending/processing in queue</div>`);
    (res.errors || []).forEach(e => alerts.push(`<div class="pp-badge err" style="display:block; margin-bottom:4px; padding:6px 8px;">✕ ${escHtml(e)}</div>`));
    (res.warnings || []).forEach(w => alerts.push(`<div class="pp-badge warn" style="display:block; margin-bottom:4px; padding:6px 8px;">⚠ ${escHtml(w)}</div>`));
    if (!alerts.length) alerts.push(`<div class="pp-badge ok" style="display:block; padding:6px 8px;">✓ Valid layout &amp; all panel frames ready</div>`);
    document.getElementById('insAlerts').innerHTML = alerts.join('');

    renderInspectorPreview();

    const items = activeInspectorItems;
    const alignChoices = ['center','top','bottom','left','right','top-left','top-right','bottom-left','bottom-right'];
    const srcBadgeMap = {
        pinned:   '<span class="pp-badge ok" style="font-size:0.6rem;">📌 pinned</span>',
        sequence: '<span class="pp-badge" style="font-size:0.6rem;color:var(--pp-teal);">🎬 NarSeq</span>',
        latest:   '<span class="pp-badge warn" style="font-size:0.6rem;">🕒 latest</span>',
    };

    const panelsHtml = items.map(it => {
        if (it.type === 'spacer') {
            return `<div class="pp-panel-row" style="opacity:0.7;"><span class="pp-badge">Spacer h=${it.h}px</span></div>`;
        }
        const rf = it.resolved_frame;
        const imgUrl = rf && rf.filename ? '/' + rf.filename.replace(/^\/+/, '') : '';
        const avail = it.available_frames || [];
        const selectHtml = avail.length > 0
            ? `<div style="display:flex; gap:6px; align-items:center;">
                <select class="pp-select" style="font-size:0.78rem; padding:5px 8px; flex:1;" onchange="setPanelFrame(${c.id}, ${it.item_index}, this.value)">
                    ${avail.map(f => `<option value="${f.id}" ${rf && rf.id == f.id ? 'selected' : ''}>Frame #${f.id}</option>`).join('')}
                </select>
                ${rf && srcBadgeMap[rf.source] ? srcBadgeMap[rf.source] : ''}
               </div>`
            : `<span class="pp-badge warn">No frames</span>`;

        const curFit   = it.fit || 'cover';
        const curAlign = it.align || 'center';
        const curZoom  = it.zoom ?? 1.0;

        return `
        <div class="pp-panel-row">
            ${imgUrl ? `<img src="${escAttr(imgUrl)}" class="pp-panel-mini" loading="lazy">` : `<div class="pp-panel-mini" style="display:flex;align-items:center;justify-content:center;font-size:0.6rem;color:var(--pp-muted);">—</div>`}
            <div style="flex:1; min-width:160px;">
                <div style="font-family:'Space Mono',monospace; font-size:0.75rem; font-weight:700;">
                    <span title="${escAttr(it.sketch_name || '')}">#${it.order} · ${escHtml(truncStr(it.sketch_name || ('Sketch #' + it.sketch_id_input), 46))}</span>
                </div>
                <div style="font-size:0.7rem; color:var(--pp-muted); margin:2px 0 5px;">
                    x:${it.x} y:${it.y} w:${it.w} h:${it.h} ${it.resolved_sketch_id ? `· Sketch #${it.resolved_sketch_id}` : '· Sketch Missing'}
                </div>
                ${selectHtml}
                <div class="pp-mini-controls">
                    <select class="pp-select" title="Fit Mode" onchange="updatePanelOpt(${c.id}, ${it.item_index}, 'fit', this.value)">
                        <option value="cover" ${curFit === 'cover' ? 'selected' : ''}>cover</option>
                        <option value="contain" ${curFit === 'contain' ? 'selected' : ''}>contain</option>
                    </select>
                    <select class="pp-select" title="Crop Align" onchange="updatePanelOpt(${c.id}, ${it.item_index}, 'align', this.value)">
                        ${alignChoices.map(a => `<option value="${a}" ${curAlign === a ? 'selected' : ''}>${a}</option>`).join('')}
                    </select>
                    <input type="number" class="pp-input" title="Zoom (1.0 = default)" step="0.05" min="0.2" max="4" value="${curZoom}" onchange="updatePanelOpt(${c.id}, ${it.item_index}, 'zoom', this.value)">
                </div>
            </div>
        </div>`;
    }).join('');
    document.getElementById('insPanelsList').innerHTML = panelsHtml || '<div style="color:var(--pp-muted);font-size:0.8rem;">No items.</div>';

    const rLinks = document.getElementById('insRenderLinks');
    if (c.last_frame_id) {
        rLinks.innerHTML = `
            <a href="view_frame.php?frame_id=${c.last_frame_id}" target="_blank" class="pp-btn" style="margin:2px;">🖼 View Frame #${c.last_frame_id}</a>
            <a href="bang.php?composite_id=${c.last_composite_id}&canvas_id=${c.last_canvas_id}" target="_blank" class="pp-btn" style="margin:2px; color:var(--pp-amber);">💥 Open in BANG!</a>
        `;
    } else {
        rLinks.innerHTML = '';
    }

    document.getElementById('insRenderBtn').disabled = (res.errors && res.errors.length > 0);
    document.getElementById('inspectorBg').classList.add('active');
}

function renderInspectorPreview() {
    if (!activeInspectorConfig) return;
    const c = activeInspectorConfig;
    const preview = document.getElementById('insPreviewBox');
    const cw = Math.max(1, parseInt(document.getElementById('insCanvasW').value || c.canvas_width, 10) || 1024);
    const ch = Math.max(1, parseInt(document.getElementById('insCanvasH').value || c.canvas_height, 10) || 1536);
    preview.style.aspectRatio = `${cw} / ${ch}`;
    preview.style.background = document.getElementById('insBg').value || c.bg_color || '#000000';

    preview.innerHTML = (activeInspectorItems || []).filter(it => it.type === 'panel').map(it => {
        const left = (it.x / cw * 100).toFixed(3) + '%';
        const top  = (it.y / ch * 100).toFixed(3) + '%';
        const wPct = (it.w / cw * 100).toFixed(3) + '%';
        const hPct = (it.h / ch * 100).toFixed(3) + '%';
        const outOfBounds = it.x < 0 || it.y < 0 || (it.x + it.w) > cw || (it.y + it.h) > ch;
        const imgUrl = it.resolved_frame && it.resolved_frame.filename
            ? '/' + it.resolved_frame.filename.replace(/^\/+/, '') : '';
        const fit = it.fit === 'contain' ? 'contain' : 'cover';
        const fxPct = ((it.focus_x ?? 0.5) * 100).toFixed(1) + '%';
        const fyPct = ((it.focus_y ?? 0.5) * 100).toFixed(1) + '%';
        const zoom = parseFloat(it.zoom ?? 1.0) || 1.0;
        const boxBg = (it.fill_color && it.fill_color !== 'transparent') ? `background:${escAttr(it.fill_color)};` : '';
        const imgStyle = `object-fit:${fit}; object-position:${fxPct} ${fyPct}; transform:scale(${zoom}); transform-origin:${fxPct} ${fyPct};`;

        return `
        <div class="pp-panel-box ${outOfBounds ? 'has-err' : ''}" style="left:${left}; top:${top}; width:${wPct}; height:${hPct}; ${boxBg}">
            ${imgUrl ? `<img src="${escAttr(imgUrl)}" style="${imgStyle}" loading="lazy">` : `<span style="font-size:0.65rem;color:var(--pp-muted);padding:4px;text-align:center;">No frame</span>`}
            <div class="pp-panel-tag">#${it.order}${zoom !== 1 ? ' · ' + zoom + '×' : ''}</div>
        </div>`;
    }).join('');
}

function syncLocalJsonField(itemIndex, patchObj) {
    try {
        const raw = document.getElementById('insConfigJson').value;
        const cfg = JSON.parse(raw);
        if (cfg && cfg.items && cfg.items[itemIndex]) {
            Object.assign(cfg.items[itemIndex], patchObj);
            if ('focus_x' in patchObj && patchObj.focus_x === undefined) delete cfg.items[itemIndex].focus_x;
            if ('focus_y' in patchObj && patchObj.focus_y === undefined) delete cfg.items[itemIndex].focus_y;
            document.getElementById('insConfigJson').value = JSON.stringify(cfg, null, 2);
        }
    } catch (e) {}
}

function closeInspector() {
    document.getElementById('inspectorBg').classList.remove('active');
}

function openQueueModal(configId) {
    queueTargetConfigId = configId;
    document.getElementById('qModalTitle').textContent = configId
        ? `🚀 Enqueue Panel Renders (Plan #${configId})`
        : `🚀 Batch Enqueue Listed Plans (${loadedConfigs.length})`;
    document.getElementById('queueModalBg').classList.add('active');
}

function closeQueueModal() {
    document.getElementById('queueModalBg').classList.remove('active');
}

async function submitEnqueue() {
    const targets = queueTargetConfigId ? [{ id: queueTargetConfigId, page_id: '#' + queueTargetConfigId }] : loadedConfigs;
    closeQueueModal();

    cliOpen('Enqueueing Panel Renders');
    cliWrite(`Preparing ${targets.length} page plan(s) for map_run_queue...`);

    let totalQueued = 0;
    let lastRunId = 0;

    for (let i = 0; i < targets.length; i++) {
        const c = targets[i];
        cliWrite(`[${i + 1}/${targets.length}] Checking panels for ${c.page_id || '#' + c.id}...`);

        const fd = new FormData();
        fd.append('action', 'enqueue_page_renders');
        fd.append('id', c.id);
        fd.append('min_dim', document.getElementById('qMinDim').value);
        fd.append('limit', document.getElementById('qLimit').value);
        fd.append('priority', document.getElementById('qPriority').value);
        fd.append('model_override', document.getElementById('qModelOverride').value.trim());
        fd.append('only_missing', document.getElementById('qOnlyMissing').checked ? '1' : '0');
        fd.append('no_styles', document.getElementById('qNoStyles').checked ? '0' : '1');

        const res = await postApi(fd);
        if (res.success) {
            totalQueued += (res.queued || 0);
            if (res.map_run_id) lastRunId = res.map_run_id;
            cliWrite('  ✓ ' + res.message, res.queued > 0 ? 'ok' : 'warn');
        } else {
            cliWrite('  ✕ ' + (res.message || 'Enqueue failed'), 'err');
        }
    }

    const qLink = totalQueued > 0 ? `<a href="view_queue.php" target="_blank" class="pp-btn pp-btn-purple">Open Queue</a>` : '';
    cliDone(qLink);

    if (activeInspectorId && document.getElementById('inspectorBg').classList.contains('active')) {
        openInspector(activeInspectorId);
    }
    loadConfigs(curPage);
}

async function setPanelFrame(configId, itemIndex, frameId) {
    const it = activeInspectorItems.find(x => x.item_index === itemIndex);
    if (it && it.available_frames) {
        const fObj = it.available_frames.find(f => String(f.id) === String(frameId));
        if (fObj) {
            it.resolved_frame = Object.assign({}, fObj, { source: 'pinned' });
            renderInspectorPreview();
            const rowImgs = document.querySelectorAll('#insPanelsList .pp-panel-row');
            const domPos = activeInspectorItems.filter(x => x.item_index <= itemIndex).length - 1;
            const mini = rowImgs[domPos] && rowImgs[domPos].querySelector('img.pp-panel-mini');
            if (mini) mini.src = '/' + fObj.filename.replace(/^\/+/, '');
        }
    }
    syncLocalJsonField(itemIndex, { frame_id: parseInt(frameId, 10) });

    const fd = new FormData();
    fd.append('action', 'set_panel_frame');
    fd.append('id', configId);
    fd.append('item_index', itemIndex);
    fd.append('frame_id', frameId);
    fd.append('sync_narseq', '1');

    postApi(fd).then(res => {
        if (res.success) showToast('Panel frame pinned', 'success');
        else showToast(res.message || 'Update failed', 'error');
    });
}

async function updatePanelOpt(configId, itemIndex, field, value) {
    const it = activeInspectorItems.find(x => x.item_index === itemIndex);
    if (it) {
        if (field === 'fit') {
            it.fit = value;
            syncLocalJsonField(itemIndex, { fit: value });
        } else if (field === 'align') {
            it.align = value;
            const [fx, fy] = ALIGN_TO_FOCUS[value] || [0.5, 0.5];
            it.focus_x = fx;
            it.focus_y = fy;
            syncLocalJsonField(itemIndex, { align: value, focus_x: undefined, focus_y: undefined });
        } else if (field === 'zoom') {
            const z = Math.max(0.1, Math.min(5.0, parseFloat(value) || 1.0));
            it.zoom = z;
            syncLocalJsonField(itemIndex, { zoom: z });
        }
        renderInspectorPreview();
    }

    const fd = new FormData();
    fd.append('action', 'update_panel_options');
    fd.append('id', configId);
    fd.append('item_index', itemIndex);
    fd.append(field, value);

    postApi(fd).then(res => {
        if (res.success) showToast('Panel crop updated', 'success');
        else showToast(res.message || 'Update failed', 'error');
    });
}

async function pullPinnedFromNarSeq() {
    if (!activeInspectorId) return;
    cliOpen('Pulling Pinned Frames ← NarSeq');
    cliWrite('Reading sequence_data from linked narrative_sequence...');

    const fd = new FormData();
    fd.append('action', 'pull_from_narseq');
    fd.append('id', activeInspectorId);
    const res = await postApi(fd);
    if (res.success) {
        cliWrite('✓ ' + (res.message || 'Pulled pinned frames!'), 'ok');
        cliDone();
        await openInspector(activeInspectorId);
        loadConfigs(curPage);
    } else {
        cliWrite('✕ ' + (res.message || 'Pull failed'), 'err');
        cliDone();
    }
}

async function unpinCurrentFrames() {
    if (!activeInspectorId) return;
    const fd = new FormData();
    fd.append('action', 'unpin_frames');
    fd.append('id', activeInspectorId);
    const res = await postApi(fd);
    if (res.success) {
        showToast(res.message || 'Unpinned frames', 'info');
        await openInspector(activeInspectorId);
        loadConfigs(curPage);
    } else {
        showToast(res.message || 'Unpin failed', 'error');
    }
}

async function saveCurrentConfig() {
    if (!activeInspectorId) return;
    cliOpen('Saving Page Plan');
    cliWrite('Updating narrative_sequence_panel_configs...');

    const fd = new FormData();
    fd.append('action', 'save_config');
    fd.append('id', activeInspectorId);
    fd.append('page_id', document.getElementById('insPageId').value.trim());
    fd.append('narrative_sequence_id', document.getElementById('insSeqId').value);
    fd.append('canvas_width', document.getElementById('insCanvasW').value);
    fd.append('canvas_height', document.getElementById('insCanvasH').value);
    fd.append('export_width', document.getElementById('insExportW').value);
    fd.append('export_height', document.getElementById('insExportH').value);
    fd.append('bg_color', document.getElementById('insBg').value);
    fd.append('border_style', document.getElementById('insBorder').value);
    fd.append('stroke_color', document.getElementById('insStrokeColor').value);
    fd.append('stroke_width', document.getElementById('insStrokeWidth').value);
    fd.append('config_json', document.getElementById('insConfigJson').value);

    const res = await postApi(fd);
    if (res.success) {
        cliWrite('✓ Saved!', 'ok');
        cliDone();
        await openInspector(activeInspectorId);
        loadConfigs(curPage);
        setTimeout(cliClose, 250);
    } else {
        cliWrite('✕ ' + (res.message || 'Save failed'), 'err');
        cliDone();
    }
}

async function syncCurrentToNarSeq() {
    if (!activeInspectorId) return;
    cliOpen('Syncing → NarSeq');
    cliWrite('Writing panel order & selected frames to narrative_sequences...');

    const fd = new FormData();
    fd.append('action', 'sync_to_narseq');
    fd.append('id', activeInspectorId);

    const res = await postApi(fd);
    if (res.success) {
        cliWrite('✓ ' + (res.message || 'Synced!'), 'ok');
        cliDone();
        await loadSequencesDropdowns();
        await openInspector(activeInspectorId);
        loadConfigs(curPage);
    } else {
        cliWrite('✕ ' + (res.message || 'Sync failed'), 'err');
        cliDone();
    }
}

async function renderSingleWithCli(id, label) {
    cliWrite(`Resolving layout & frames for ${label}...`);
    const prep = await getApi(`bang_page_plans_api.php?action=get_config&id=${id}`);
    if (prep.success) {
        const sum = prep.summary || {};
        const c = prep.config || {};
        cliWrite(`Layout: ${c.canvas_width}×${c.canvas_height} → export ${c.export_width}×${c.export_height}, ${sum.ready_frames}/${sum.panel_count} frame(s) ready.`);
        if (prep.errors && prep.errors.length) {
            cliWrite('✕ ' + prep.errors.join('; '), 'err');
            return { success: false, message: prep.errors.join('; ') };
        }
    }
    cliWrite(`Sending payload to PyAPI /bang/render (compositing PNG)...`);
    const res = await executeRender(id);
    if (res.success) {
        cliWrite(`✓ ${res.message} (Composite #${res.composite_id})`, 'ok');
        if (res.missing_panels && res.missing_panels.length) {
            cliWrite(`⚠ Skipped missing panels: ${res.missing_panels.join(', ')}`, 'warn');
        }
    } else {
        cliWrite(`✕ Render failed: ${res.message || 'Unknown error'}`, 'err');
    }
    return res;
}

async function renderCurrentConfig() {
    if (!activeInspectorId) return;
    const label = document.getElementById('insPageId').value.trim() || ('#' + activeInspectorId);
    cliOpen(`Rendering ${label}`);
    const res = await renderSingleWithCli(activeInspectorId, label);
    const links = res.success
        ? `<a href="view_frame.php?frame_id=${res.frame_id}" target="_blank" class="pp-btn pp-btn-teal">🖼 View Frame #${res.frame_id}</a>
           <a href="bang.php?composite_id=${res.composite_id}&canvas_id=${res.canvas_id}" target="_blank" class="pp-btn pp-btn-amber">💥 Open BANG!</a>`
        : '';
    cliDone(links);
    if (res.success) {
        await openInspector(activeInspectorId);
        loadConfigs(curPage);
    }
}

async function quickRender(id, btn) {
    const cfg = loadedConfigs.find(x => x.id === id);
    const label = cfg ? cfg.page_id : ('#' + id);
    btn.disabled = true;
    cliOpen(`Rendering ${label}`);
    const res = await renderSingleWithCli(id, label);
    btn.disabled = false;
    const links = res.success
        ? `<a href="view_frame.php?frame_id=${res.frame_id}" target="_blank" class="pp-btn pp-btn-teal">🖼 View Frame #${res.frame_id}</a>
           <a href="bang.php?composite_id=${res.composite_id}&canvas_id=${res.canvas_id}" target="_blank" class="pp-btn pp-btn-amber">💥 Open BANG!</a>`
        : '';
    cliDone(links);
    if (res.success) loadConfigs(curPage);
}

async function batchRenderVisible() {
    const targets = loadedConfigs.filter(c => c.summary && c.summary.is_valid && (c.summary.ready_frames || 0) > 0);
    if (!targets.length) return showToast('No valid page plans with ready frames in current list', 'error');
    if (!confirm(`Render ${targets.length} page plan(s) sequentially via BANG!?`)) return;

    const btn = document.getElementById('batchRenderBtn');
    btn.disabled = true;
    cliOpen(`Batch Render (${targets.length} page(s))`);
    cliWrite(`Starting sequential render of ${targets.length} page(s)...`);

    let okCount = 0;
    let lastOk = null;
    for (let i = 0; i < targets.length; i++) {
        const c = targets[i];
        cliWrite(`── [${i + 1}/${targets.length}] ${c.page_id} ──`, 'warn');
        const res = await renderSingleWithCli(c.id, c.page_id);
        if (res.success) {
            okCount++;
            lastOk = res;
        }
    }

    cliWrite(`Done: ${okCount} / ${targets.length} page(s) rendered.`, okCount === targets.length ? 'ok' : 'warn');
    const links = lastOk
        ? `<a href="view_frame.php?frame_id=${lastOk.frame_id}" target="_blank" class="pp-btn pp-btn-teal">🖼 Latest Frame #${lastOk.frame_id}</a>`
        : '';
    cliDone(links);
    btn.disabled = false;
    loadConfigs(curPage);
}

async function executeRender(id) {
    const fd = new FormData();
    fd.append('action', 'render_page_config');
    fd.append('id', id);
    fd.append('allow_incomplete', '1');
    fd.append('pyapi_url', localStorage.getItem('sage_pyapi_url') || 'http://127.0.0.1:8009');
    return await postApi(fd);
}

async function deleteConfigFromList(id) {
    const cfg = loadedConfigs.find(x => x.id === id);
    const label = cfg ? cfg.page_id : ('#' + id);
    if (!confirm(`Delete page plan "${label}" (#${id})?\n\nThe linked Narrative Sequence will NOT be touched.`)) return;

    const fd = new FormData();
    fd.append('action', 'delete_config');
    fd.append('id', id);
    const res = await postApi(fd);
    if (res.success) {
        showToast(`Deleted page plan ${label}`, 'info');
        loadConfigs(curPage);
    } else {
        showToast(res.message || 'Delete failed', 'error');
    }
}

async function deleteCurrentConfig() {
    if (!activeInspectorId || !confirm('Delete this page plan configuration? The linked Narrative Sequence will NOT be touched.')) return;
    const fd = new FormData();
    fd.append('action', 'delete_config');
    fd.append('id', activeInspectorId);
    const res = await postApi(fd);
    if (res.success) {
        showToast('Deleted', 'info');
        closeInspector();
        loadConfigs(curPage);
    } else {
        showToast(res.message || 'Delete failed', 'error');
    }
}

async function getApi(url) {
    try {
        const r = await fetch(url);
        const txt = await r.text();
        return JSON.parse(txt);
    } catch (e) {
        return { success: false, message: 'Invalid response or network error' };
    }
}

async function postApi(fd) {
    try {
        const r = await fetch('bang_page_plans_api.php', { method: 'POST', body: fd });
        const txt = await r.text();
        return JSON.parse(txt);
    } catch (e) {
        return { success: false, message: 'Invalid response or network error' };
    }
}

function showToast(msg, type = 'info') {
    if (window.Toast && typeof Toast.show === 'function') {
        Toast.show(msg, type);
        return;
    }
    const el = document.createElement('div');
    el.textContent = msg;
    el.style.cssText = 'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:#151b28;color:#fff;padding:10px 16px;border-radius:6px;z-index:999999;border:1px solid #3ab5c8;';
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3000);
}

function escHtml(s) { return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function escAttr(s) { return String(s ?? '').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
</script>
<?php
$content = ob_get_clean();
$content .= $eruda ?? '';
$spw->renderLayout($content, $pageTitle, $spw->getProjectPath() . '/templates/curation.php');
