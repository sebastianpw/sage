# pyapi/services/magazine_mp4_service.py
"""
SAGE Magazine MP4 Export Service
---------------------------------
Receives a multipart POST with:
  - job_meta   : JSON string describing the issue
  - image_*    : uploaded image files keyed as "image_{frame_id}"

To avoid the JPEG 65,500 pixel height limit, this service:
  1. Stacks images into multiple JPEG "strips" (max ~30,000 pixels tall).
  2. Carries over exactly 1920px of overlap between strips so cuts are seamless.
  3. Uses FFmpeg to animate a vertical scroll on each strip -> part_N.mp4
  4. Concatenates all part_N.mp4 files into the final magazine_seqX.mp4
"""

import json
import logging
import os
import shutil
import subprocess
import tempfile
import threading
import uuid
from pathlib import Path
from typing import Dict, List, Optional, Any

from fastapi import APIRouter, File, Form, HTTPException, UploadFile, Request
from fastapi.responses import FileResponse, JSONResponse
from pydantic import BaseModel
from PIL import Image

logger = logging.getLogger(__name__)
router = APIRouter()

# --- Config matching bash script ---
OUT_W = 1080
OUT_H = 1920
SPEED = 240
FPS = 60
LEAD_IN = 1920
MAX_STRIP_HEIGHT = 30000  # Safely below the 65,500px JPEG limit

# ---------------------------------------------------------------------------
# Job store
# ---------------------------------------------------------------------------
_jobs: Dict[str, dict] = {}
_JOBS_DIR = Path(tempfile.gettempdir()) / "sage_magazine_mp4_jobs"
_JOBS_DIR.mkdir(parents=True, exist_ok=True)

def _job_dir(job_id: str) -> Path:
    d = _JOBS_DIR / job_id
    d.mkdir(parents=True, exist_ok=True)
    return d

def _save_job(job_id: str, data: dict) -> None:
    _jobs[job_id] = data
    state_file = _job_dir(job_id) / "state.json"
    try:
        state_file.write_text(json.dumps(data))
    except Exception as e:
        logger.warning(f"Could not save job state to disk for {job_id}: {e}")

def _get_job(job_id: str) -> Optional[dict]:
    if job_id in _jobs:
        return _jobs[job_id]
    state_file = _job_dir(job_id) / "state.json"
    if state_file.exists():
        try:
            data = json.loads(state_file.read_text())
            _jobs[job_id] = data
            return data
        except Exception:
            pass
    return None

# ---------------------------------------------------------------------------
# Models
# ---------------------------------------------------------------------------
class FrameEntry(BaseModel):
    frame_id: int
    sketch_id: int

class MagazineJobMeta(BaseModel):
    series_title: str
    sequence_name: str
    sequence_id: int
    series_id: int
    frames: List[FrameEntry]
    cover_frame_id: Optional[int] = None

# ---------------------------------------------------------------------------
# Builder
# ---------------------------------------------------------------------------
def _image_path(job_id: str, frame_id: int) -> Optional[Path]:
    job_dir = _job_dir(job_id)
    for ext in ("jpg", "jpeg", "png", "webp"):
        p = job_dir / f"img_{frame_id}.{ext}"
        if p.exists():
            return p
    return None

def _build_job(job_id: str, meta: MagazineJobMeta) -> None:
    job_data = _get_job(job_id)
    if not job_data: return

    job_data["status"] = "processing"
    _save_job(job_id, job_data)
    job_dir = _job_dir(job_id)

    try:
        # 1. Image Slicing Logic
        current_strip_images = []
        current_strip_height = 0
        strip_paths = []

        def flush_strip(is_last=False):
            nonlocal current_strip_images, current_strip_height, strip_paths
            if not current_strip_images: return
            
            strip_img = Image.new('RGB', (OUT_W, current_strip_height))
            y = 0
            for img in current_strip_images:
                strip_img.paste(img, (0, y))
                y += img.height
                
            strip_path = job_dir / f"strip_{len(strip_paths)}.jpg"
            strip_img.save(strip_path, "JPEG", quality=92)
            strip_paths.append(strip_path)
            
            if not is_last and current_strip_height > OUT_H:
                # OVERLAP: Carry the bottom 1920px over to the top of the next slice
                # This guarantees a perfectly seamless cut between the concatenated MP4s
                overlap = strip_img.crop((0, current_strip_height - OUT_H, OUT_W, current_strip_height))
                current_strip_images = [overlap]
                current_strip_height = OUT_H
            else:
                current_strip_images = []
                current_strip_height = 0
            
            # Free memory
            del strip_img

        def add_image(img_path: Path):
            nonlocal current_strip_images, current_strip_height
            with Image.open(img_path) as img:
                img = img.convert('RGB')
                ratio = OUT_W / float(img.width)
                new_h = int(float(img.height) * ratio)
                img = img.resize((OUT_W, new_h), Image.Resampling.LANCZOS)
                
                current_strip_images.append(img)
                current_strip_height += new_h
                
                if current_strip_height >= MAX_STRIP_HEIGHT:
                    flush_strip(is_last=False)

        # 1a. Lead-in Black screen
        black_img = Image.new('RGB', (OUT_W, LEAD_IN), (0, 0, 0))
        current_strip_images.append(black_img)
        current_strip_height += LEAD_IN

        # 1b. Cover
        if meta.cover_frame_id is not None:
            p = _image_path(job_id, meta.cover_frame_id)
            if p: add_image(p)
                    
        # 1c. Frames
        for frame in meta.frames:
            p = _image_path(job_id, frame.frame_id)
            if p: add_image(p)

        # 1d. Finalize last strip
        flush_strip(is_last=True)

        # 2. Render MP4 Segments
        mp4_paths = []
        for i, sp in enumerate(strip_paths):
            with Image.open(sp) as s_img:
                h = s_img.height
                
            dur = (h - OUT_H) / float(SPEED)
            if dur <= 0: dur = 0.5

            out_part = job_dir / f"part_{i}.mp4"
            cmd = [
                "ffmpeg", "-hide_banner", "-y",
                "-i", str(sp),
                "-vf", f"loop=loop=-1:size=1:start=0,crop={OUT_W}:{OUT_H}:0:'t*{SPEED}',format=yuv420p",
                "-c:v", "libx264", "-preset", "superfast", "-tune", "film",
                "-crf", "20", "-r", str(FPS), "-threads", "0", "-g", "120",
                "-t", str(dur),
                str(out_part)
            ]
            subprocess.run(cmd, check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            mp4_paths.append(out_part)

        # 3. Concatenate MP4 Segments seamlessly
        out_mp4 = job_dir / f"magazine_seq{meta.sequence_id}.mp4"
        
        if len(mp4_paths) == 1:
            # Skip concat if only 1 segment was needed
            shutil.move(str(mp4_paths[0]), str(out_mp4))
        else:
            concat_list = job_dir / "concat.txt"
            with open(concat_list, "w") as f:
                for mp4 in mp4_paths:
                    f.write(f"file '{mp4.name}'\n")
                    
            cmd_concat = [
                "ffmpeg", "-hide_banner", "-y",
                "-f", "concat", "-safe", "0",
                "-i", str(concat_list),
                "-c", "copy",
                "-movflags", "+faststart",
                str(out_mp4)
            ]
            subprocess.run(cmd_concat, check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)

        # 4. Clean up all intermediate files immediately to save disk space
        for sp in strip_paths: sp.unlink(missing_ok=True)
        for mp4 in mp4_paths: mp4.unlink(missing_ok=True)
        (job_dir / "concat.txt").unlink(missing_ok=True)
        for frame in meta.frames:
            p = _image_path(job_id, frame.frame_id)
            if p: p.unlink(missing_ok=True)
        if meta.cover_frame_id is not None:
            p = _image_path(job_id, meta.cover_frame_id)
            if p: p.unlink(missing_ok=True)

        # 5. Finish
        job_data["status"]     = "done"
        job_data["result_mp4"] = str(out_mp4)
        _save_job(job_id, job_data)
        logger.info("MP4 job %s done seamlessly across %d slices → %s", job_id, len(strip_paths), out_mp4)

    except subprocess.CalledProcessError as e:
        logger.exception("FFmpeg failed: %s", e.stderr.decode('utf-8', errors='ignore'))
        job_data["status"] = "error"
        job_data["error_message"] = "FFmpeg Error: " + e.stderr.decode('utf-8', errors='ignore')[-500:]
        _save_job(job_id, job_data)
    except Exception as exc:
        logger.exception("MP4 job %s failed: %s", job_id, exc)
        job_data["status"] = "error"
        job_data["error_message"] = str(exc)
        _save_job(job_id, job_data)

# ---------------------------------------------------------------------------
# Endpoints
# ---------------------------------------------------------------------------
@router.post("/submit")
async def submit_mp4_job(request: Request):
    form = await request.form()
    job_meta_str = form.get("job_meta")
    images = form.getlist("images")

    if not job_meta_str:
        raise HTTPException(status_code=400, detail="Missing job_meta")

    try:
        if hasattr(job_meta_str, "file"):
            meta_raw = await job_meta_str.read()
            meta_dict = json.loads(meta_raw)
        else:
            meta_dict = json.loads(job_meta_str)
        meta = MagazineJobMeta(**meta_dict)
    except Exception as e:
        raise HTTPException(status_code=400, detail=f"Invalid job_meta: {e}")

    job_id  = str(uuid.uuid4())
    job_dir = _job_dir(job_id)

    saved = 0
    for upload in images:
        if not hasattr(upload, "filename"): continue
        fname  = upload.filename or ""
        stem   = Path(fname).stem
        suffix = Path(fname).suffix or ".jpg"
        parts  = stem.split("_")
        if len(parts) >= 2 and parts[-1].isdigit():
            frame_id = int(parts[-1])
        else:
            try: frame_id = int("".join(filter(str.isdigit, stem)))
            except ValueError: continue

        dest    = job_dir / f"img_{frame_id}{suffix}"
        content = await upload.read()
        dest.write_bytes(content)
        saved += 1

    job_data = {
        "status":        "pending",
        "series_id":     meta.series_id,
        "sequence_id":   meta.sequence_id,
        "result_mp4":    None,
        "error_message": None,
    }
    _save_job(job_id, job_data)

    t = threading.Thread(target=_build_job, args=(job_id, meta), daemon=True)
    t.start()

    return JSONResponse({"job_id": job_id, "status": "pending", "images_received": saved})

@router.get("/status/{job_id}")
async def poll_mp4_job(job_id: str):
    job = _get_job(job_id)
    if not job: raise HTTPException(status_code=404, detail="Job not found")
    return JSONResponse({
        "job_id":        job_id,
        "status":        job["status"],
        "series_id":     job.get("series_id"),
        "sequence_id":   job.get("sequence_id"),
        "error_message": job.get("error_message"),
    })

@router.get("/download/{job_id}")
async def download_mp4_job(job_id: str):
    job = _get_job(job_id)
    if not job: raise HTTPException(status_code=404, detail="Job not found")
    if job["status"] != "done": raise HTTPException(status_code=409, detail="Job is not done yet")

    mp4_path = job.get("result_mp4")
    if not mp4_path or not Path(mp4_path).exists():
        raise HTTPException(status_code=410, detail="Result file no longer available")

    return FileResponse(
        path=mp4_path,
        media_type="video/mp4",
        filename=f"magazine_seq{job.get('sequence_id')}.mp4",
    )

@router.delete("/cleanup/{job_id}")
async def cleanup_mp4_job(job_id: str):
    _jobs.pop(job_id, None)
    try: shutil.rmtree(str(_JOBS_DIR / job_id), ignore_errors=True)
    except Exception: pass
    return JSONResponse({"deleted": job_id})