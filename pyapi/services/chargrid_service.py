# pyapi/services/chargrid_service.py
"""
SAGE CharGrid Studio — Asynchronous Multi-Step Character Reference Pipeline
Registered in serv.conf.json as 'chargrid' with prefix '/chargrid'.

Pipeline per session:
  Step 1: Generate Group Images (sketches -> map_run_queue -> genworker_queue.sh)
  Step 2: Grid Reorganization (frame_enhancements -> map_run_queue -> genworker_queue.sh, same sketch_id)
  Step 3: Griditor Auto-Cut -> Transfer each non-blank cell into a NEW clean sketch + frame + mappings
  Step 4 (optional): Auto-describe extracted character frames via cv_service
  Final (optional): Collect all extracted character sketches into a narrative_sequences row
"""

from __future__ import annotations

import json
import logging
import os
import re
import subprocess
import threading
import time
import uuid
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

from fastapi import APIRouter, HTTPException
from PIL import Image, ImageOps
from pydantic import BaseModel

from services.db_connector import get_db_connection

logger = logging.getLogger(__name__)
router = APIRouter(tags=["chargrid"])

EXECUTOR = ThreadPoolExecutor(max_workers=2)
RUN_LOCK = threading.Lock()
RUNNING_SESSIONS: Dict[int, Dict[str, Any]] = {}


# ── Pydantic Request Models ──────────────────────────────────────────────────

class StartPipelineRequest(BaseModel):
    session_id: int
    project_root: str
    frames_dir_abs: str
    frames_dir_rel: str
    user_id: Optional[int] = None
    mode: str = "full"  # full | resume | cut_only


class CutItemRequest(BaseModel):
    session_id: int
    item_id: int
    project_root: str
    frames_dir_abs: str
    frames_dir_rel: str
    user_id: Optional[int] = None


# ── DB Schema & Connection Helpers ───────────────────────────────────────────

def _db():
    conn = get_db_connection(use_cache=False)
    if not conn:
        raise RuntimeError("MariaDB connection unavailable")
    return conn


def _ensure_tables():
    conn = _db()
    try:
        cur = conn.cursor()
        cur.execute("""
            CREATE TABLE IF NOT EXISTS `chargrid_sessions` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `name` varchar(255) NOT NULL,
              `status` enum('idle','queued','running','completed','stopped','error') NOT NULL DEFAULT 'idle',
              `current_stage` varchar(64) NOT NULL DEFAULT 'idle',
              `config_json` longtext DEFAULT NULL,
              `progress_json` longtext DEFAULT NULL,
              `logs_text` longtext DEFAULT NULL,
              `narrative_sequence_id` int(11) DEFAULT NULL,
              `cancel_requested` tinyint(1) NOT NULL DEFAULT 0,
              `error_message` text DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        """)
        cur.execute("""
            CREATE TABLE IF NOT EXISTS `chargrid_items` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `session_id` int(11) NOT NULL,
              `sort_order` int(11) NOT NULL DEFAULT 0,
              `source_sketch_id` int(11) NOT NULL,
              `source_sketch_name` varchar(100) DEFAULT NULL,
              `group_frame_id` int(11) DEFAULT NULL,
              `group_map_run_id` int(11) DEFAULT NULL,
              `group_queue_id` bigint(20) DEFAULT NULL,
              `enhancement_id` int(11) DEFAULT NULL,
              `grid_frame_id` int(11) DEFAULT NULL,
              `grid_map_run_id` int(11) DEFAULT NULL,
              `grid_queue_id` bigint(20) DEFAULT NULL,
              `cut_map_run_id` int(11) DEFAULT NULL,
              `output_json` longtext DEFAULT NULL,
              `status` varchar(32) NOT NULL DEFAULT 'pending',
              `message` text DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `idx_cg_session` (`session_id`),
              KEY `idx_cg_source_sketch` (`source_sketch_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        """)
        conn.commit()
        cur.close()
    finally:
        conn.close()


def _append_log(session_id: int, msg: str, level: str = "info"):
    ts = time.strftime("%H:%M:%S")
    prefix = {"ok": "✓", "warn": "⚠", "err": "✕"}.get(level, "•")
    line = f"[{ts}] {prefix} {msg}\n"
    conn = _db()
    try:
        cur = conn.cursor()
        cur.execute(
            """
            UPDATE chargrid_sessions
            SET logs_text = CONCAT(RIGHT(COALESCE(logs_text, ''), 60000), %s)
            WHERE id = %s
            """,
            (line, session_id),
        )
        conn.commit()
        cur.close()
    except Exception as e:
        logger.warning(f"Failed to append chargrid log: {e}")
    finally:
        conn.close()


def _is_cancelled(session_id: int) -> bool:
    conn = _db()
    try:
        cur = conn.cursor()
        cur.execute("SELECT cancel_requested FROM chargrid_sessions WHERE id = %s", (session_id,))
        row = cur.fetchone()
        cur.close()
        return bool(row and row[0])
    finally:
        conn.close()


def _update_session(session_id: int, **fields):
    if not fields:
        return
    cols = []
    vals = []
    for k, v in fields.items():
        cols.append(f"`{k}` = %s")
        if k in ("progress_json", "config_json") and isinstance(v, (dict, list)):
            vals.append(json.dumps(v, ensure_ascii=False))
        else:
            vals.append(v)
    vals.append(session_id)
    conn = _db()
    try:
        cur = conn.cursor()
        cur.execute(f"UPDATE chargrid_sessions SET {', '.join(cols)} WHERE id = %s", tuple(vals))
        conn.commit()
        cur.close()
    finally:
        conn.close()


def _update_item(item_id: int, **fields):
    if not fields:
        return
    cols = []
    vals = []
    for k, v in fields.items():
        cols.append(f"`{k}` = %s")
        if k == "output_json" and isinstance(v, (dict, list)):
            vals.append(json.dumps(v, ensure_ascii=False))
        else:
            vals.append(v)
    vals.append(item_id)
    conn = _db()
    try:
        cur = conn.cursor()
        cur.execute(f"UPDATE chargrid_items SET {', '.join(cols)} WHERE id = %s", tuple(vals))
        conn.commit()
        cur.close()
    finally:
        conn.close()


def _get_session_and_items(session_id: int) -> Tuple[Dict[str, Any], List[Dict[str, Any]]]:
    conn = _db()
    try:
        cur = conn.cursor(dictionary=True)
        cur.execute("SELECT * FROM chargrid_sessions WHERE id = %s", (session_id,))
        sess = cur.fetchone()
        if not sess:
            raise ValueError(f"Session #{session_id} not found")
        cur.execute(
            "SELECT * FROM chargrid_items WHERE session_id = %s ORDER BY sort_order ASC, id ASC",
            (session_id,),
        )
        items = cur.fetchall()
        cur.close()
        return sess, items
    finally:
        conn.close()


# ── Worker Execution / Polling Helpers ───────────────────────────────────────

def _run_worker_for_map_run(
    session_id: int,
    project_root: str,
    map_run_id: int,
    expected_count: int,
    worker_mode: str,
    scheduled_task_id: int = 63,
    sync_step: Optional[str] = None,
) -> None:
    """
    Executes or waits for map_run_queue completion for a given map_run_id.
    worker_mode:
      - 'direct_worker': launches bash/genworker_queue.sh <N> manual <map_run_id>
      - 'scheduler_task': sets scheduled_tasks.run_now = 1 on scheduled_task_id and polls
      - 'queue_only': polls map_run_queue until completed/failed/cancelled
    """
    if worker_mode == "scheduler_task":
        conn = _db()
        try:
            cur = conn.cursor()
            cur.execute(
                "UPDATE scheduled_tasks SET args = %s, run_now = 1 WHERE id = %s",
                (f"{max(1, expected_count)} manual {map_run_id}", scheduled_task_id),
            )
            conn.commit()
            cur.close()
        finally:
            conn.close()
        _append_log(session_id, f"Triggered scheduled_task #{scheduled_task_id} for MapRun #{map_run_id}. Polling queue...")

    elif worker_mode == "queue_only":
        _append_log(session_id, f"Queued MapRun #{map_run_id} in map_run_queue. Waiting for worker completion...")

    script_path = Path(project_root) / "bash" / "genworker_queue.sh"
    max_passes = 5
    passes = 0

    while True:
        if _is_cancelled(session_id):
            _append_log(session_id, f"Cancellation detected while processing MapRun #{map_run_id}.", "warn")
            return

        # Check remaining pending/processing items in this map_run_id
        conn = _db()
        try:
            cur = conn.cursor(dictionary=True)
            cur.execute(
                """
                SELECT
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
                    SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) AS proc_cnt,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS done_cnt,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS fail_cnt,
                    COUNT(*) AS total_cnt
                FROM map_run_queue
                WHERE map_run_id = %s
                """,
                (map_run_id,),
            )
            stats = cur.fetchone() or {}
            cur.close()
        finally:
            conn.close()

        pending_cnt = int(stats.get("pending_cnt") or 0)
        proc_cnt = int(stats.get("proc_cnt") or 0)
        done_cnt = int(stats.get("done_cnt") or 0)
        fail_cnt = int(stats.get("fail_cnt") or 0)
        total_cnt = int(stats.get("total_cnt") or 0)

        if pending_cnt == 0 and proc_cnt == 0:
            _append_log(
                session_id,
                f"MapRun #{map_run_id} finished: {done_cnt}/{total_cnt} completed, {fail_cnt} failed.",
                "ok" if fail_cnt == 0 else "warn",
            )
            return

        if worker_mode == "direct_worker" and pending_cnt > 0 and passes < max_passes:
            passes += 1
            if not script_path.exists():
                raise FileNotFoundError(f"Worker script missing: {script_path}")

            cmd = ["bash", str(script_path), str(max(1, pending_cnt)), "manual", str(map_run_id)]
            _append_log(session_id, f"Running genworker_queue.sh (pass {passes}) for {pending_cnt} pending task(s) in MapRun #{map_run_id}...")

            proc = subprocess.Popen(
                cmd,
                cwd=str(project_root),
                stdout=subprocess.PIPE,
                stderr=subprocess.STDOUT,
                text=True,
                bufsize=1,
            )
            with RUN_LOCK:
                if session_id in RUNNING_SESSIONS:
                    RUNNING_SESSIONS[session_id]["proc"] = proc

            def _drain_output(p):
                if not p.stdout:
                    return
                for raw_line in p.stdout:
                    line = raw_line.strip()
                    if not line:
                        continue
                    # Log milestone lines without flooding DB
                    if any(tok in line for tok in ("[Task", "Generating image", "Saved valid", "Task Failed", "Generation complete", "ERROR", "WARNING", "→ endpoint")):
                        _append_log(session_id, f"[worker] {line}")

            reader = threading.Thread(target=_drain_output, args=(proc,), daemon=True)
            reader.start()

            ticks = 0
            while proc.poll() is None:
                if _is_cancelled(session_id):
                    try:
                        proc.terminate()
                        time.sleep(0.5)
                        if proc.poll() is None:
                            proc.kill()
                    except Exception:
                        pass
                    break
                ticks += 1
                if sync_step and ticks % 3 == 0:
                    try:
                        _sync_queue_results_for_step(session_id, sync_step)
                    except Exception:
                        pass
                time.sleep(1.0)

            reader.join(timeout=3.0)
            with RUN_LOCK:
                if session_id in RUNNING_SESSIONS:
                    RUNNING_SESSIONS[session_id]["proc"] = None
        else:
            time.sleep(2.5)


def _sync_queue_results_for_step(session_id: int, step: str) -> None:
    """Reads completed/failed queue statuses back into chargrid_items."""
    conn = _db()
    try:
        cur = conn.cursor(dictionary=True)
        if step == "step1":
            cur.execute(
                "SELECT id, group_queue_id FROM chargrid_items WHERE session_id = %s AND group_queue_id IS NOT NULL",
                (session_id,),
            )
            rows = cur.fetchall()
            for r in rows:
                cur.execute(
                    "SELECT status, asset_id, error_msg FROM map_run_queue WHERE id = %s",
                    (r["group_queue_id"],),
                )
                qr = cur.fetchone()
                if not qr:
                    continue
                if qr["status"] == "completed" and qr["asset_id"]:
                    cur.execute(
                        "UPDATE chargrid_items SET group_frame_id = %s, status = 'step1_done', message = %s WHERE id = %s",
                        (int(qr["asset_id"]), f"Group Frame #{qr['asset_id']} generated", r["id"]),
                    )
                elif qr["status"] in ("failed", "cancelled"):
                    cur.execute(
                        "UPDATE chargrid_items SET status = 'failed', message = %s WHERE id = %s",
                        (f"Step 1 {qr['status']}: {qr.get('error_msg') or 'unknown'}", r["id"]),
                    )
        elif step == "step2":
            cur.execute(
                "SELECT id, grid_queue_id FROM chargrid_items WHERE session_id = %s AND grid_queue_id IS NOT NULL",
                (session_id,),
            )
            rows = cur.fetchall()
            for r in rows:
                cur.execute(
                    "SELECT status, asset_id, error_msg FROM map_run_queue WHERE id = %s",
                    (r["grid_queue_id"],),
                )
                qr = cur.fetchone()
                if not qr:
                    continue
                if qr["status"] == "completed" and qr["asset_id"]:
                    cur.execute(
                        "UPDATE chargrid_items SET grid_frame_id = %s, status = 'step2_done', message = %s WHERE id = %s",
                        (int(qr["asset_id"]), f"Grid Frame #{qr['asset_id']} generated", r["id"]),
                    )
                elif qr["status"] in ("failed", "cancelled"):
                    cur.execute(
                        "UPDATE chargrid_items SET status = 'failed', message = %s WHERE id = %s",
                        (f"Step 2 {qr['status']}: {qr.get('error_msg') or 'unknown'}", r["id"]),
                    )
        conn.commit()
        cur.close()
    finally:
        conn.close()


# ── Grid Cutting & FramesManager-Compliant Transfer ──────────────────────────

def _parse_num_list(raw: Any) -> List[float]:
    if isinstance(raw, list):
        vals = raw
    else:
        vals = re.split(r"[\s,;]+", str(raw or "").strip())
    out = []
    for v in vals:
        v = str(v).strip()
        if not v:
            continue
        try:
            out.append(float(v))
        except ValueError:
            pass
    return out


def _compute_guides(width: int, height: int, cut_cfg: Dict[str, Any]) -> Tuple[List[int], List[int]]:
    mode = cut_cfg.get("cut_mode", "equal")
    cols = max(1, int(cut_cfg.get("cols") or 3))
    rows = max(1, int(cut_cfg.get("rows") or 3))

    if mode == "pixels":
        vg = [int(round(x)) for x in _parse_num_list(cut_cfg.get("v_guides"))]
        hg = [int(round(y)) for y in _parse_num_list(cut_cfg.get("h_guides"))]
    elif mode == "percent":
        vp = _parse_num_list(cut_cfg.get("v_guides"))
        hp = _parse_num_list(cut_cfg.get("h_guides"))
        vg = [int(round(width * (p / 100.0))) for p in vp]
        hg = [int(round(height * (p / 100.0))) for p in hp]
    else:
        vg = [int(round(width * i / cols)) for i in range(1, cols)]
        hg = [int(round(height * i / rows)) for i in range(1, rows)]

    vg = sorted(set([x for x in vg if 0 < x < width] + [0, width]))
    hg = sorted(set([y for y in hg if 0 < y < height] + [0, height]))
    return hg, vg


def _is_cell_blank_white(crop_img: Image.Image, white_pct_threshold: float = 99.0, white_luma_floor: int = 242) -> bool:
    """Pure-Pillow fast check for empty #FFFFFF grid cells (no numpy needed on Termux)."""
    thumb = crop_img.convert("RGB")
    thumb.thumbnail((64, 64), Image.Resampling.BILINEAR)
    pixels = list(thumb.getdata())
    if not pixels:
        return True
    white_count = sum(1 for (r, g, b) in pixels if r >= white_luma_floor and g >= white_luma_floor and b >= white_luma_floor)
    pct = (white_count / len(pixels)) * 100.0
    return pct >= white_pct_threshold


def _next_frame_basename(cur) -> str:
    cur.execute("UPDATE frame_counter SET next_frame = LAST_INSERT_ID(next_frame + 1)")
    cur.execute("SELECT LAST_INSERT_ID()")
    num = int(cur.fetchone()[0])
    return "frame" + str(num).zfill(7)


def _unique_sketch_name(cur, base_name: str) -> str:
    clean = re.sub(r"\s+", " ", str(base_name or "CharRef")).strip()
    if not clean:
        clean = "CharRef"
    candidate = clean[:100]
    cur.execute("SELECT id FROM sketches WHERE name = %s LIMIT 1", (candidate,))
    if not cur.fetchone():
        return candidate
    for attempt in range(1, 20):
        suffix = f"_{uuid.uuid4().hex[:5]}"
        cand = clean[: 100 - len(suffix)] + suffix
        cur.execute("SELECT id FROM sketches WHERE name = %s LIMIT 1", (cand,))
        if not cur.fetchone():
            return cand
    return f"CharRef_{uuid.uuid4().hex[:10]}"


def _cut_grid_item_to_new_sketches(
    session_id: int,
    item: Dict[str, Any],
    cut_cfg: Dict[str, Any],
    project_root: str,
    frames_dir_abs: str,
    frames_dir_rel: str,
    user_id: Optional[int],
    shared_cut_map_run_id: Optional[int] = None,
) -> List[Dict[str, Any]]:
    """
    Cuts a single item's grid_frame_id (or group_frame_id if Step 2 was skipped)
    and creates one clean NEW sketch + frame + mappings per non-blank cell.
    """
    target_frame_id = item.get("grid_frame_id") or item.get("group_frame_id")
    if not target_frame_id:
        raise ValueError("No grid or group frame available to cut")

    conn = _db()
    try:
        cur = conn.cursor(dictionary=True)
        cur.execute("SELECT * FROM frames WHERE id = %s LIMIT 1", (int(target_frame_id),))
        orig_frame = cur.fetchone()
        cur.close()
    finally:
        conn.close()

    if not orig_frame:
        raise ValueError(f"Target frame #{target_frame_id} not found in frames table")

    rel_fn = str(orig_frame["filename"]).lstrip("/")
    src_path = Path(project_root) / "public" / rel_fn
    if not src_path.exists():
        raise FileNotFoundError(f"Source grid image missing on disk: {src_path}")

    with Image.open(src_path) as im_raw:
        img = ImageOps.exif_transpose(im_raw).convert("RGBA")

    w, h = img.size
    hg, vg = _compute_guides(w, h, cut_cfg)

    trim_px = max(0, int(cut_cfg.get("trim_px") or 0))
    skip_blank = bool(cut_cfg.get("skip_blank_cells", True))
    white_threshold = float(cut_cfg.get("white_threshold") or 99.0)
    name_prefix = str(cut_cfg.get("name_prefix") or "").strip()

    frames_abs_dir = Path(frames_dir_abs)
    frames_abs_dir.mkdir(parents=True, exist_ok=True)
    frames_rel_clean = frames_dir_rel.strip("/")

    src_sketch_id = int(item["source_sketch_id"])
    src_sketch_name = str(item.get("source_sketch_name") or f"Sketch_{src_sketch_id}")

    conn = _db()
    outputs: List[Dict[str, Any]] = []
    try:
        cur = conn.cursor()

        # Ensure map_run exists for the cut batch
        cut_map_run_id = shared_cut_map_run_id
        if not cut_map_run_id:
            parent_mr = item.get("grid_map_run_id") or item.get("group_map_run_id") or orig_frame.get("map_run_id")
            note = f"CharGrid Cut (Session #{session_id} · Source Sketch #{src_sketch_id})"
            cur.execute(
                "INSERT INTO map_runs (entity_type, note, parent_map_run_id, created_at, updated_at) VALUES ('sketches', %s, %s, NOW(), NOW())",
                (note, parent_mr),
            )
            cut_map_run_id = int(cur.lastrowid)

        cur.execute("SELECT id FROM styles WHERE visible = 1 ORDER BY active DESC, id ASC LIMIT 1")
        st_row = cur.fetchone()
        if not st_row:
            cur.execute("SELECT id FROM styles ORDER BY id ASC LIMIT 1")
            st_row = cur.fetchone()
        valid_style_id = int(st_row[0]) if st_row else (int(orig_frame.get("style_id") or 1))

        cell_idx = 0
        for r_idx in range(len(hg) - 1):
            y1, y2 = hg[r_idx], hg[r_idx + 1]
            for c_idx in range(len(vg) - 1):
                x1, x2 = vg[c_idx], vg[c_idx + 1]
                cell_idx += 1

                cx1 = min(x2 - 1, x1 + trim_px)
                cy1 = min(y2 - 1, y1 + trim_px)
                cx2 = max(cx1 + 1, x2 - trim_px)
                cy2 = max(cy1 + 1, y2 - trim_px)

                crop_img = img.crop((cx1, cy1, cx2, cy2))

                if skip_blank and _is_cell_blank_white(crop_img, white_pct_threshold=white_threshold):
                    outputs.append({
                        "cell_index": cell_idx,
                        "row": r_idx + 1,
                        "col": c_idx + 1,
                        "coords": {"x1": cx1, "y1": cy1, "x2": cx2, "y2": cy2},
                        "skipped_blank": True,
                    })
                    continue

                # 1. Generate canonical frame filename via frame_counter
                basename = _next_frame_basename(cur)
                filename_only = f"{basename}.png"
                out_abs = frames_abs_dir / filename_only
                out_rel = f"{frames_rel_clean}/{filename_only}"
                crop_img.save(out_abs, "PNG")

                # 2. Create a clean NEW sketch row for this character reference
                if name_prefix:
                    raw_sk_name = f"{name_prefix}_{src_sketch_id}_c{cell_idx:02d}"
                else:
                    raw_sk_name = f"{src_sketch_name}_c{cell_idx:02d}"

                new_sketch_name = _unique_sketch_name(cur, raw_sk_name)
                init_desc = f"Character reference #{cell_idx} extracted from {src_sketch_name} (#{src_sketch_id}, grid frame #{target_frame_id})."

                cur.execute(
                    """
                    INSERT INTO sketches (`name`, `order`, `description`, `description_raw`, `searchable`, `regenerate_images`, `active_map_run_id`)
                    VALUES (%s, %s, %s, %s, 1, 0, %s)
                    """,
                    (new_sketch_name, cell_idx, init_desc, init_desc, cut_map_run_id),
                )
                new_sketch_id = int(cur.lastrowid)

                # 3. Insert frame row mapped to the NEW sketch
                cur.execute(
                    """
                    INSERT INTO frames (
                        map_run_id, model, name, filename, prompt, prompt_negative, seed,
                        entity_type, entity_id, style, style_id, img2img_frame_id, created_at
                    ) VALUES (%s, %s, %s, %s, %s, %s, %s, 'sketches', %s, %s, %s, %s, NOW())
                    """,
                    (
                        cut_map_run_id,
                        orig_frame.get("model"),
                        basename,
                        out_rel,
                        init_desc,
                        orig_frame.get("prompt_negative"),
                        orig_frame.get("seed"),
                        new_sketch_id,
                        "chargrid",
                        valid_style_id,
                        int(target_frame_id),
                    ),
                )
                new_frame_id = int(cur.lastrowid)

                # 4. Map frame -> new sketch via frames_2_sketches
                cur.execute(
                    "INSERT IGNORE INTO frames_2_sketches (from_id, to_id) VALUES (%s, %s)",
                    (new_frame_id, new_sketch_id),
                )

                # 5. Record FramesManager-compatible lineage (frames_chains + image_edits)
                cur.execute(
                    "INSERT INTO frames_chains (frame_id, parent_frame_id, created_at, rolled_back) VALUES (%s, %s, NOW(), 0)",
                    (new_frame_id, int(target_frame_id)),
                )
                chain_id = int(cur.lastrowid)

                coords_meta = json.dumps({
                    "x1": cx1, "y1": cy1, "x2": cx2, "y2": cy2,
                    "cell_index": cell_idx, "row": r_idx + 1, "col": c_idx + 1,
                    "source_sketch_id": src_sketch_id, "target_sketch_id": new_sketch_id,
                })
                note_txt = f"CharGrid cell {cell_idx} -> New Sketch #{new_sketch_id}"
                cur.execute(
                    """
                    INSERT INTO image_edits (
                        chain_id, parent_frame_id, derived_frame_id, derived_filename,
                        map_run_id, tool, mode, coords_json, created_by, note,
                        applied, applied_at, created_at
                    ) VALUES (%s, %s, %s, %s, %s, 'chargrid', 'cut_to_sketch', %s, %s, %s, 1, NOW(), NOW())
                    """,
                    (
                        chain_id,
                        int(target_frame_id),
                        new_frame_id,
                        out_rel,
                        cut_map_run_id,
                        coords_meta,
                        user_id or 0,
                        note_txt,
                    ),
                )

                outputs.append({
                    "cell_index": cell_idx,
                    "row": r_idx + 1,
                    "col": c_idx + 1,
                    "coords": {"x1": cx1, "y1": cy1, "x2": cx2, "y2": cy2},
                    "skipped_blank": False,
                    "sketch_id": new_sketch_id,
                    "sketch_name": new_sketch_name,
                    "frame_id": new_frame_id,
                    "filename": out_rel,
                    "cv_description": None,
                })

        cur.execute(
            "UPDATE chargrid_items SET cut_map_run_id = %s WHERE id = %s",
            (cut_map_run_id, int(item["id"])),
        )
        conn.commit()
        cur.close()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()

    return outputs


def _clean_cv_description(raw: str) -> str:
    txt = re.sub(r"```(?:json|text|markdown)?", "", str(raw or ""), flags=re.IGNORECASE)
    txt = txt.replace("```", "").replace("**", "")
    txt = re.sub(r"^(Here is|Sure|I can|Certainly|The image|This image).*?:", "", txt, flags=re.IGNORECASE | re.DOTALL)
    return re.sub(r"\s+", " ", txt).strip()


def _run_cv_on_outputs(
    session_id: int,
    item_id: int,
    outputs: List[Dict[str, Any]],
    project_root: str,
    cv_prompt: str,
    cv_model: str,
) -> List[Dict[str, Any]]:
    try:
        from services.cv_service import upload_image_to_host, analyze_with_pollinations
    except Exception as e:
        _append_log(session_id, f"CV service unavailable: {e}", "warn")
        return outputs

    changed = False
    for entry in outputs:
        if entry.get("skipped_blank") or not entry.get("frame_id") or entry.get("cv_description"):
            continue
        if _is_cancelled(session_id):
            break

        abs_path = Path(project_root) / "public" / str(entry["filename"]).lstrip("/")
        if not abs_path.exists():
            continue

        try:
            file_bytes = abs_path.read_bytes()
            pub_url = upload_image_to_host(file_bytes, abs_path.name)
            raw_desc = analyze_with_pollinations(pub_url, cv_prompt, cv_model)
            cleaned = _clean_cv_description(raw_desc)
            if cleaned:
                entry["cv_description"] = cleaned
                changed = True
                conn = _db()
                try:
                    cur = conn.cursor()
                    cur.execute(
                        "UPDATE sketches SET description_raw = description, description = %s WHERE id = %s",
                        (cleaned, int(entry["sketch_id"])),
                    )
                    cur.execute(
                        "UPDATE frames SET prompt = %s WHERE id = %s",
                        (cleaned, int(entry["frame_id"])),
                    )
                    conn.commit()
                    cur.close()
                finally:
                    conn.close()
                _append_log(session_id, f"CV described Sketch #{entry['sketch_id']} (Frame #{entry['frame_id']}).", "ok")
        except Exception as e:
            _append_log(session_id, f"CV failed for Frame #{entry.get('frame_id')}: {e}", "warn")

        if changed:
            _update_item(item_id, output_json=outputs)

    return outputs


def _upsert_output_narseq(session_id: int, sess_name: str, seq_name_cfg: str) -> Optional[int]:
    """Collects all newly created character (sketch_id, frame_id) into a narrative_sequences row."""
    sess, items = _get_session_and_items(session_id)
    seq_entries = []
    for it in items:
        if not it.get("output_json"):
            continue
        try:
            outs = json.loads(it["output_json"])
        except Exception:
            continue
        for o in outs:
            if not o.get("skipped_blank") and o.get("sketch_id") and o.get("frame_id"):
                seq_entries.append({"sketch_id": int(o["sketch_id"]), "frame_id": int(o["frame_id"])})

    if not seq_entries:
        return None

    seq_json = json.dumps(seq_entries)
    existing_seq_id = sess.get("narrative_sequence_id")
    final_name = (seq_name_cfg or f"CharGrid: {sess_name} (#{session_id})")[:255]

    conn = _db()
    try:
        cur = conn.cursor()
        if existing_seq_id:
            cur.execute("SELECT id FROM narrative_sequences WHERE id = %s", (int(existing_seq_id),))
            if cur.fetchone():
                cur.execute(
                    "UPDATE narrative_sequences SET name = %s, sequence_data = %s WHERE id = %s",
                    (final_name, seq_json, int(existing_seq_id)),
                )
                conn.commit()
                cur.close()
                return int(existing_seq_id)

        cur.execute(
            "INSERT INTO narrative_sequences (name, description, sequence_data) VALUES (%s, %s, %s)",
            (final_name, f"Auto-extracted character references from CharGrid Session #{session_id}", seq_json),
        )
        new_seq_id = int(cur.lastrowid)
        cur.execute(
            "UPDATE chargrid_sessions SET narrative_sequence_id = %s WHERE id = %s",
            (new_seq_id, session_id),
        )
        conn.commit()
        cur.close()
        return new_seq_id
    finally:
        conn.close()


# ── Main Background Pipeline Runner ──────────────────────────────────────────

def _run_pipeline(req: StartPipelineRequest):
    session_id = req.session_id
    try:
        sess, items = _get_session_and_items(session_id)
        cfg = json.loads(sess.get("config_json") or "{}")
        step1_cfg = cfg.get("step1") or {}
        step2_cfg = cfg.get("step2") or {}
        step3_cfg = cfg.get("step3") or {}
        step4_cfg = cfg.get("step4") or {}

        worker_mode = cfg.get("worker_mode") or "direct_worker"
        sched_task_id = int(cfg.get("scheduled_task_id") or 63)

        _update_session(
            session_id,
            status="running",
            cancel_requested=0,
            error_message=None,
            progress_json={"total": len(items), "done": 0, "stage": "starting", "message": "Pipeline started"},
        )
        _append_log(session_id, f"Started CharGrid pipeline (mode={req.mode}, items={len(items)}, worker={worker_mode}).")

        if not items:
            _update_session(session_id, status="completed", current_stage="done")
            _append_log(session_id, "No source items in session.", "warn")
            return

        # ─────────────────────────────────────────────────────────────────────
        # STEP 1: Group Image Generation
        # ─────────────────────────────────────────────────────────────────────
        s1_mode = step1_cfg.get("mode", "skip_if_exists")  # always_generate | skip_if_exists | skip_all
        if req.mode != "cut_only" and s1_mode != "skip_all":
            _update_session(session_id, current_stage="step1_group_gen")
            to_queue_s1 = []
            for it in items:
                if it["status"] == "completed":
                    continue
                if s1_mode == "skip_if_exists" and it.get("group_frame_id"):
                    continue
                to_queue_s1.append(it)

            if to_queue_s1:
                _append_log(session_id, f"Step 1: Queueing {len(to_queue_s1)} group image generation task(s)...")
                s1_model = (step1_cfg.get("model") or "").strip()
                s1_w = int(step1_cfg.get("width") or 1536)
                s1_h = int(step1_cfg.get("height") or 1024)
                s1_no_styles = 1 if int(bool(step1_cfg.get("no_styles", 0))) else 0

                prov: Dict[str, Any] = {"width": s1_w, "height": s1_h}
                if s1_model:
                    prov["model"] = s1_model
                api_cfg = json.dumps({"limit": 1, "no_styles": s1_no_styles, "provider": prov})

                conn = _db()
                try:
                    cur = conn.cursor()
                    cur.execute(
                        "INSERT INTO map_runs (entity_type, note, created_at, updated_at) VALUES ('sketches', %s, NOW(), NOW())",
                        (f"CharGrid Step 1 Group Gen (Session #{session_id}, {len(to_queue_s1)} items)",),
                    )
                    mr1_id = int(cur.lastrowid)

                    for it in to_queue_s1:
                        cur.execute(
                            """
                            INSERT INTO map_run_queue (map_run_id, entity_type, entity_id, asset_type, status, priority, api_provider_config)
                            VALUES (%s, 'sketches', %s, 'frames', 'pending', 1, %s)
                            """,
                            (mr1_id, int(it["source_sketch_id"]), api_cfg),
                        )
                        qid = int(cur.lastrowid)
                        cur.execute("UPDATE sketches SET active_map_run_id = %s, regenerate_images = 0 WHERE id = %s", (mr1_id, int(it["source_sketch_id"])))
                        cur.execute(
                            "UPDATE chargrid_items SET group_map_run_id = %s, group_queue_id = %s, status = 'step1_queued', message = 'Queued for group generation' WHERE id = %s",
                            (mr1_id, qid, int(it["id"])),
                        )
                    conn.commit()
                    cur.close()
                finally:
                    conn.close()

                _run_worker_for_map_run(session_id, req.project_root, mr1_id, len(to_queue_s1), worker_mode, sched_task_id, sync_step="step1")
                _sync_queue_results_for_step(session_id, "step1")
            else:
                _append_log(session_id, "Step 1: All source sketches already have group frames (skipped).")

        if _is_cancelled(session_id):
            _update_session(session_id, status="stopped", current_stage="stopped")
            return

        # Reload items after Step 1
        _, items = _get_session_and_items(session_id)

        # ─────────────────────────────────────────────────────────────────────
        # STEP 2: Grid Reorganization via Enhancement Worker (same sketch_id)
        # ─────────────────────────────────────────────────────────────────────
        enable_step2 = bool(step2_cfg.get("enabled", True))
        if req.mode != "cut_only" and enable_step2:
            _update_session(session_id, current_stage="step2_grid_edit")
            grid_prompt = (step2_cfg.get("prompt") or "").strip()
            if not grid_prompt:
                raise ValueError("Step 2 grid edit prompt is empty")

            to_queue_s2 = []
            for it in items:
                if it["status"] in ("completed", "failed"):
                    continue
                if it.get("grid_frame_id"):
                    continue
                if not it.get("group_frame_id"):
                    _update_item(int(it["id"]), status="failed", message="Missing group_frame_id for Step 2")
                    continue
                to_queue_s2.append(it)

            if to_queue_s2:
                _append_log(session_id, f"Step 2: Creating frame_enhancements & queueing {len(to_queue_s2)} grid reorganization task(s)...")
                s2_model = (step2_cfg.get("model") or "").strip()
                s2_w = int(step2_cfg.get("width") or 1024)
                s2_h = int(step2_cfg.get("height") or 1536)

                prov2: Dict[str, Any] = {"width": s2_w, "height": s2_h}
                if s2_model:
                    prov2["model"] = s2_model
                api_cfg2 = json.dumps({"limit": 1, "no_styles": 1, "provider": prov2})

                conn = _db()
                try:
                    cur = conn.cursor()
                    cur.execute(
                        "INSERT INTO map_runs (entity_type, note, created_at, updated_at) VALUES ('sketches', %s, NOW(), NOW())",
                        (f"CharGrid Step 2 Grid Edit (Session #{session_id}, {len(to_queue_s2)} items)",),
                    )
                    mr2_id = int(cur.lastrowid)

                    for it in to_queue_s2:
                        sk_id = int(it["source_sketch_id"])
                        sk_name = str(it.get("source_sketch_name") or f"Sketch #{sk_id}")
                        enh_name = f"CharGrid 3x3: {sk_name}"[:100]
                        grp_fid = int(it["group_frame_id"])

                        cur.execute(
                            """
                            INSERT INTO frame_enhancements (
                                entity_type, entity_id, name, description, img2img, img2img_frame_id, active_map_run_id, regenerate_images
                            ) VALUES ('sketches', %s, %s, %s, 1, %s, %s, 0)
                            """,
                            (sk_id, enh_name, grid_prompt, grp_fid, mr2_id),
                        )
                        enh_id = int(cur.lastrowid)

                        cur.execute(
                            """
                            INSERT INTO map_run_queue (map_run_id, entity_type, entity_id, asset_type, status, priority, api_provider_config)
                            VALUES (%s, 'frame_enhancements', %s, 'frames', 'pending', 1, %s)
                            """,
                            (mr2_id, enh_id, api_cfg2),
                        )
                        qid2 = int(cur.lastrowid)

                        cur.execute(
                            """
                            UPDATE chargrid_items
                            SET enhancement_id = %s, grid_map_run_id = %s, grid_queue_id = %s,
                                status = 'step2_queued', message = 'Queued for 3x3 Grid Edit'
                            WHERE id = %s
                            """,
                            (enh_id, mr2_id, qid2, int(it["id"])),
                        )
                    conn.commit()
                    cur.close()
                finally:
                    conn.close()

                _run_worker_for_map_run(session_id, req.project_root, mr2_id, len(to_queue_s2), worker_mode, sched_task_id, sync_step="step2")
                _sync_queue_results_for_step(session_id, "step2")
            else:
                _append_log(session_id, "Step 2: All eligible items already have grid frames (skipped).")

        if _is_cancelled(session_id):
            _update_session(session_id, status="stopped", current_stage="stopped")
            return

        # Reload items before Step 3
        _, items = _get_session_and_items(session_id)

        # ─────────────────────────────────────────────────────────────────────
        # STEP 3: Griditor Auto-Cut -> Transfer Each Cell to a NEW Clean Sketch
        # ─────────────────────────────────────────────────────────────────────
        enable_step3 = bool(step3_cfg.get("enabled", True))
        shared_cut_mr_id = None
        if enable_step3 or req.mode == "cut_only":
            _update_session(session_id, current_stage="step3_cutting")

            to_cut = []
            for it in items:
                if req.mode != "cut_only" and it["status"] in ("completed", "failed"):
                    continue
                if it.get("output_json") and req.mode != "cut_only":
                    continue
                if not (it.get("grid_frame_id") or it.get("group_frame_id")):
                    _update_item(int(it["id"]), status="failed", message="No frame available to cut")
                    continue
                to_cut.append(it)

            if to_cut:
                conn = _db()
                try:
                    cur = conn.cursor()
                    cur.execute(
                        "INSERT INTO map_runs (entity_type, note, created_at, updated_at) VALUES ('sketches', %s, NOW(), NOW())",
                        (f"CharGrid Step 3 Cut -> New Sketches (Session #{session_id})",),
                    )
                    shared_cut_mr_id = int(cur.lastrowid)
                    conn.commit()
                    cur.close()
                finally:
                    conn.close()

                _append_log(session_id, f"Step 3: Cutting {len(to_cut)} grid image(s) into new character sketches (Cut MapRun #{shared_cut_mr_id})...")

                for idx, it in enumerate(to_cut):
                    if _is_cancelled(session_id):
                        _update_session(session_id, status="stopped", current_stage="stopped")
                        return

                    item_id = int(it["id"])
                    _update_item(item_id, status="step3_cutting", message="Cutting grid into new character sketches...")

                    try:
                        outputs = _cut_grid_item_to_new_sketches(
                            session_id=session_id,
                            item=it,
                            cut_cfg=step3_cfg,
                            project_root=req.project_root,
                            frames_dir_abs=req.frames_dir_abs,
                            frames_dir_rel=req.frames_dir_rel,
                            user_id=req.user_id,
                            shared_cut_map_run_id=shared_cut_mr_id,
                        )
                        created_cnt = sum(1 for o in outputs if not o.get("skipped_blank"))
                        blank_cnt = sum(1 for o in outputs if o.get("skipped_blank"))

                        # Optional Step 4: CV Auto-Describe
                        if bool(step4_cfg.get("enabled", False)) and created_cnt > 0:
                            _update_item(item_id, status="step4_cv", output_json=outputs, message=f"Running CV analysis on {created_cnt} character(s)...")
                            cv_prompt = step4_cfg.get("prompt") or "Describe this single character reference image in concise comma-separated Stable Diffusion prompt tags covering appearance, face, hair, outfit, accessories, pose, and art style."
                            cv_model = step4_cfg.get("model") or "openai-fast"
                            outputs = _run_cv_on_outputs(session_id, item_id, outputs, req.project_root, cv_prompt, cv_model)

                        _update_item(
                            item_id,
                            status="completed",
                            output_json=outputs,
                            message=f"Extracted {created_cnt} character sketch(es)" + (f" ({blank_cnt} blank skipped)" if blank_cnt else ""),
                        )
                        _append_log(session_id, f"Source Sketch #{it['source_sketch_id']}: created {created_cnt} new character sketch(es).", "ok")
                        if bool(step3_cfg.get("create_narseq", True)) and created_cnt > 0:
                            _upsert_output_narseq(session_id, sess["name"], str(step3_cfg.get("narseq_name") or ""))
                    except Exception as e:
                        _update_item(item_id, status="failed", message=f"Cut error: {e}")
                        _append_log(session_id, f"Source Sketch #{it['source_sketch_id']} cut failed: {e}", "err")

                    _update_session(
                        session_id,
                        progress_json={"total": len(to_cut), "done": idx + 1, "stage": "step3_cutting", "message": f"Cut {idx + 1}/{len(to_cut)}"},
                    )

        # ─────────────────────────────────────────────────────────────────────
        # FINAL: Optional Narrative Sequence Creation
        # ─────────────────────────────────────────────────────────────────────
        if bool(step3_cfg.get("create_narseq", True)):
            seq_id = _upsert_output_narseq(session_id, sess["name"], str(step3_cfg.get("narseq_name") or ""))
            if seq_id:
                _append_log(session_id, f"Updated Narrative Sequence #{seq_id} with extracted character references.", "ok")

        _, final_items = _get_session_and_items(session_id)
        done_count = sum(1 for it in final_items if it["status"] == "completed")
        fail_count = sum(1 for it in final_items if it["status"] == "failed")

        _update_session(
            session_id,
            status="completed",
            current_stage="done",
            progress_json={
                "total": len(final_items),
                "done": done_count,
                "failed": fail_count,
                "stage": "done",
                "message": f"Done ({done_count} completed, {fail_count} failed)",
            },
        )
        _append_log(session_id, f"Pipeline finished: {done_count} completed, {fail_count} failed.", "ok")

    except Exception as e:
        logger.exception(f"CharGrid pipeline error in session #{session_id}")
        _append_log(session_id, f"Pipeline error: {e}", "err")
        _update_session(session_id, status="error", current_stage="error", error_message=str(e))
    finally:
        with RUN_LOCK:
            RUNNING_SESSIONS.pop(session_id, None)


# ── FastAPI Endpoints ────────────────────────────────────────────────────────

@router.get("/health")
def health():
    _ensure_tables()
    return {"status": "ok", "service": "chargrid", "running_sessions": list(RUNNING_SESSIONS.keys())}


@router.post("/start")
def start_pipeline(req: StartPipelineRequest):
    _ensure_tables()
    with RUN_LOCK:
        if req.session_id in RUNNING_SESSIONS:
            return {"ok": True, "already_running": True, "session_id": req.session_id}
        RUNNING_SESSIONS[req.session_id] = {"started_at": time.time(), "proc": None}

    _update_session(req.session_id, status="queued", cancel_requested=0, error_message=None)
    EXECUTOR.submit(_run_pipeline, req)
    return {"ok": True, "status": "queued", "session_id": req.session_id}


@router.post("/stop/{session_id}")
def stop_pipeline(session_id: int):
    _ensure_tables()
    _update_session(session_id, cancel_requested=1)
    _append_log(session_id, "Stop requested by user...", "warn")

    with RUN_LOCK:
        entry = RUNNING_SESSIONS.get(session_id)
        proc = entry.get("proc") if entry else None
    if proc and proc.poll() is None:
        try:
            proc.terminate()
        except Exception:
            pass

    return {"ok": True, "session_id": session_id, "message": "Stop signal sent"}


@router.get("/running/{session_id}")
def is_running(session_id: int):
    with RUN_LOCK:
        running = session_id in RUNNING_SESSIONS
    return {"ok": True, "running": running, "session_id": session_id}


@router.post("/cut_item")
def cut_single_item(req: CutItemRequest):
    """Synchronously re-cuts a single item's grid frame into new character sketches."""
    _ensure_tables()
    sess, items = _get_session_and_items(req.session_id)
    cfg = json.loads(sess.get("config_json") or "{}")
    step3_cfg = cfg.get("step3") or {}
    step4_cfg = cfg.get("step4") or {}

    target_item = next((it for it in items if int(it["id"]) == req.item_id), None)
    if not target_item:
        raise HTTPException(404, "CharGrid item not found")

    outputs = _cut_grid_item_to_new_sketches(
        session_id=req.session_id,
        item=target_item,
        cut_cfg=step3_cfg,
        project_root=req.project_root,
        frames_dir_abs=req.frames_dir_abs,
        frames_dir_rel=req.frames_dir_rel,
        user_id=req.user_id,
    )
    created_cnt = sum(1 for o in outputs if not o.get("skipped_blank"))
    blank_cnt = sum(1 for o in outputs if o.get("skipped_blank"))

    if bool(step4_cfg.get("enabled", False)) and created_cnt > 0:
        cv_prompt = step4_cfg.get("prompt") or "Describe this single character reference image in concise comma-separated Stable Diffusion prompt tags."
        cv_model = step4_cfg.get("model") or "openai-fast"
        outputs = _run_cv_on_outputs(req.session_id, req.item_id, outputs, req.project_root, cv_prompt, cv_model)

    _update_item(
        req.item_id,
        status="completed",
        output_json=outputs,
        message=f"Re-cut extracted {created_cnt} character sketch(es)" + (f" ({blank_cnt} blank skipped)" if blank_cnt else ""),
    )
    _append_log(req.session_id, f"Manual re-cut item #{req.item_id}: extracted {created_cnt} character sketch(es).", "ok")

    if bool(step3_cfg.get("create_narseq", True)):
        _upsert_output_narseq(req.session_id, sess["name"], str(step3_cfg.get("narseq_name") or ""))

    return {"ok": True, "outputs": outputs, "created": created_cnt}