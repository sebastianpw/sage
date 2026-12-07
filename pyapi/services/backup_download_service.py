# pyapi/services/backup_download_service.py
"""
Backup Download Service — FastAPI service for browsing and downloading
backup files from any configured backup destination (SCP or Local).

This is a READ-ONLY service — it never writes to the destination.
For 'scp' destinations: reuses SCPDestination's SSH infrastructure.
For 'local' destinations: directly inspects and streams from the local filesystem.

Register in serv.conf.json as:
  "backup_download": {
    "active": true,
    "module": "services.backup_download_service",
    "router_var": "router",
    "prefix": "/backup-dl",
    "tags": ["backup-download"]
  }

Endpoints:
  GET /backup-dl/destinations
      — list all active destinations (reuses backup service DB)

  GET /backup-dl/destinations/{dest_id}/tree?path=sage_backup/media
      — list files and subdirectories at a path

  GET /backup-dl/destinations/{dest_id}/fetch?path=sage_backup/media/frames/backup_42_frames_xxx.tar
      — stream the file to the client as a download
"""
from __future__ import annotations
from datetime import datetime
import logging
import os
import shutil
import subprocess
import tempfile
from pathlib import Path
from typing import Optional

from fastapi import APIRouter, HTTPException, Query
from fastapi.responses import FileResponse, JSONResponse

from services.db_connector import get_db_connection

logger = logging.getLogger(__name__)
router = APIRouter(tags=["backup-download"])

# Reuse the same SSH options as scp_destination.py
_SSH_OPTS = [
    '-o', 'StrictHostKeyChecking=no',
    '-o', 'BatchMode=yes',
    '-o', 'ConnectTimeout=20',
    '-o', 'ServerAliveInterval=30',
]

# Temp dir for staging SCP downloaded files before streaming to client
_STAGE_DIR = Path(tempfile.gettempdir()) / 'bkpdl_stage'
_STAGE_DIR.mkdir(parents=True, exist_ok=True)


# ── Project Root & DB helpers ──────────────────────────────────────────────

def _resolve_project_root() -> Path:
    """Resolve PROJECT_ROOT from .env.local or parent directories."""
    env_root = os.environ.get('PROJECT_ROOT')
    if env_root and Path(env_root).exists():
        return Path(env_root)

    here = Path(__file__).resolve()
    for parent in [here.parent, here.parent.parent, here.parent.parent.parent]:
        env_file = parent / '.env.local'
        if env_file.exists():
            for line in env_file.read_text().splitlines():
                if line.startswith('PROJECT_ROOT='):
                    val = line.split('=', 1)[1].strip().strip('"').strip("'")
                    if val and Path(val).exists():
                        return Path(val)

    return Path(__file__).resolve().parents[2]


def _load_destination(dest_id: int):
    """Load a single destination row from DB. Returns dict or None."""
    conn = get_db_connection(use_cache=False)
    if not conn:
        return None
    try:
        cur = conn.cursor(dictionary=True)
        cur.execute("SELECT * FROM backup_destinations WHERE id = %s", (dest_id,))
        row = cur.fetchone()
        cur.close()
        return row
    finally:
        conn.close()


def _load_all_destinations():
    conn = get_db_connection(use_cache=False)
    if not conn:
        return []
    try:
        cur = conn.cursor(dictionary=True)
        cur.execute("SELECT * FROM backup_destinations WHERE active = 1 ORDER BY id")
        rows = cur.fetchall()
        cur.close()
        return rows
    finally:
        conn.close()


# ── SSH helpers (Used for 'scp' destinations) ──────────────────────────────

def _resolve_host(dest: dict) -> str:
    """Resolve the SSH host for SCP destinations."""
    if dest['host_mode'] == 'static':
        if not dest.get('host'):
            raise ValueError("Destination has no static host configured")
        return dest['host']

    # ap0_scan — import the discovery function from scp_destination
    from backup.destinations.scp_destination import discover_tablet_ip
    host = discover_tablet_ip(port=dest['port'])
    if not host:
        raise ConnectionError("Could not discover tablet IP via ap0 scan")
    return host


def _ssh_run(host: str, port: int, remote_cmd: str, timeout: int = 30) -> str:
    """Run a single SSH command and return stdout. Raises on failure."""
    cmd = ['ssh', '-p', str(port), *_SSH_OPTS, host, remote_cmd]
    result = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
    if result.returncode != 0:
        logger.warning("SSH cmd failed (rc=%d): %s", result.returncode, result.stderr.strip()[:200])
    return result.stdout


def _scp_pull(host: str, port: int, remote_path: str, local_path: str, timeout: int = 3600):
    """Pull a single file from remote to local_path via scp."""
    cmd = [
        'scp',
        '-P', str(port),
        *_SSH_OPTS,
        f"{host}:{remote_path}",
        local_path,
    ]
    result = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
    if result.returncode != 0:
        raise RuntimeError(
            f"scp pull failed (rc={result.returncode}): {result.stderr.strip()[:300]}"
        )


# ── Endpoints ──────────────────────────────────────────────────────────────

@router.get("/destinations")
def list_destinations():
    """List all active backup destinations."""
    rows = _load_all_destinations()
    return {"ok": True, "data": rows}


@router.get("/destinations/{dest_id}/tree")
def list_remote_tree(
    dest_id: int,
    path: str = Query(default="sage_backup", description="Path to list"),
):
    """
    List files and subdirectories at a path (SCP or Local).
    """
    dest = _load_destination(dest_id)
    if not dest:
        raise HTTPException(404, "Destination not found")

    # Security: prevent path traversal
    if '..' in path or path.startswith('/'):
        raise HTTPException(400, "Invalid path")

    # ── BRANCH A: LOCAL DESTINATION ────────────────────────────────────────
    if dest.get('type') == 'local':
        project_root = _resolve_project_root()
        full_dir = project_root / path

        if not full_dir.exists() or not full_dir.is_dir():
            raise HTTPException(404, f"Local path not found: {path}")

        entries = []
        try:
            for item in full_dir.iterdir():
                if item.name.startswith('.'):
                    continue
                is_dir = item.is_dir()
                try:
                    stat = item.stat()
                    size = stat.st_size if not is_dir else None
                    mtime = datetime.fromtimestamp(stat.st_mtime).strftime("%Y-%m-%d %H:%M")
                except OSError:
                    size = None
                    mtime = ""

                entries.append({
                    "name": item.name,
                    "type": "dir" if is_dir else "file",
                    "size": size,
                    "mtime": mtime,
                })
        except Exception as e:
            raise HTTPException(500, f"Failed to read local directory: {e}")

        entries.sort(key=lambda e: (0 if e['type'] == 'dir' else 1, e['name'].lower()))
        return {"ok": True, "path": path, "host": "localhost", "entries": entries}

    # ── BRANCH B: SCP DESTINATION ──────────────────────────────────────────
    try:
        host = _resolve_host(dest)
    except (ValueError, ConnectionError) as e:
        raise HTTPException(503, str(e))

    remote_cmd = f'ls -lap --time-style=long-iso "{path}" 2>&1'
    try:
        stdout = _ssh_run(host, dest['port'], remote_cmd, timeout=15)
    except subprocess.TimeoutExpired:
        raise HTTPException(504, "SSH command timed out")
    except Exception as e:
        raise HTTPException(503, f"SSH error: {str(e)[:200]}")

    if 'No such file or directory' in stdout:
        raise HTTPException(404, f"Remote path not found: {path}")

    entries = _parse_ls_output(stdout)
    return {"ok": True, "path": path, "host": host, "entries": entries}


@router.get("/destinations/{dest_id}/fetch")
def fetch_remote_file(
    dest_id: int,
    path: str = Query(..., description="Full path to the file"),
):
    """
    Download a single file from the backup destination.
    For local destinations: streams directly using FileResponse.
    For SCP destinations: pulls to staging temp file and streams.
    """
    dest = _load_destination(dest_id)
    if not dest:
        raise HTTPException(404, "Destination not found")

    # Security: prevent path traversal
    if '..' in path or path.startswith('/'):
        raise HTTPException(400, "Invalid path")

    filename = Path(path).name
    if not filename:
        raise HTTPException(400, "Path must point to a file, not a directory")

    media_type = _guess_media_type(filename)

    # ── BRANCH A: LOCAL DESTINATION ────────────────────────────────────────
    if dest.get('type') == 'local':
        project_root = _resolve_project_root()
        local_file = project_root / path

        if not local_file.exists() or not local_file.is_file():
            raise HTTPException(404, f"Local backup file not found: {path}")

        return FileResponse(
            path=str(local_file),
            media_type=media_type,
            filename=filename,
        )

    # ── BRANCH B: SCP DESTINATION ──────────────────────────────────────────
    try:
        host = _resolve_host(dest)
    except (ValueError, ConnectionError) as e:
        raise HTTPException(503, str(e))

    stage_path = _STAGE_DIR / f"dl_{dest_id}_{os.getpid()}_{filename}"

    try:
        logger.info("Pulling %s:%s -> %s", host, path, stage_path)
        _scp_pull(host, dest['port'], path, str(stage_path), timeout=3600)
    except RuntimeError as e:
        raise HTTPException(502, str(e))
    except subprocess.TimeoutExpired:
        raise HTTPException(504, "scp transfer timed out")
    except Exception as e:
        raise HTTPException(503, f"Transfer error: {str(e)[:200]}")

    if not stage_path.exists():
        raise HTTPException(502, "File transfer appeared to succeed but file not found locally")

    from starlette.background import BackgroundTask

    def _cleanup():
        try:
            stage_path.unlink(missing_ok=True)
            logger.info("Cleaned up staged file: %s", stage_path.name)
        except Exception:
            pass

    response = FileResponse(
        path=str(stage_path),
        media_type=media_type,
        filename=filename,
    )
    response.background = BackgroundTask(_cleanup)
    return response


# ── Parsers / utils ────────────────────────────────────────────────────────

def _parse_ls_output(ls_text: str) -> list:
    """Parse `ls -lap --time-style=long-iso` output into entry dicts."""
    entries = []
    for line in ls_text.splitlines():
        line = line.rstrip()
        if not line or line.startswith('total') or line.startswith('ls:'):
            continue

        parts = line.split(None, 7)
        if len(parts) < 8:
            continue

        perms, _, _, _, size_str, date_str, time_str, name = parts
        if name in ('.', '..', './', '../'):
            continue

        is_dir  = perms.startswith('d') or name.endswith('/')
        name    = name.rstrip('/')

        try:
            size = int(size_str) if not is_dir else None
        except ValueError:
            size = None

        mtime = f"{date_str} {time_str}"

        entries.append({
            "name":  name,
            "type":  "dir" if is_dir else "file",
            "size":  size,
            "mtime": mtime,
        })

    entries.sort(key=lambda e: (0 if e['type'] == 'dir' else 1, e['name'].lower()))
    return entries


def _guess_media_type(filename: str) -> str:
    ext = Path(filename).suffix.lower()
    return {
        '.tar':    'application/x-tar',
        '.gz':     'application/gzip',
        '.sql':    'text/plain',
        '.sql.gz': 'application/gzip',
        '.zip':    'application/zip',
        '.mp4':    'video/mp4',
        '.webm':   'video/webm',
        '.png':    'image/png',
        '.jpg':    'image/jpeg',
        '.jpeg':   'image/jpeg',
    }.get(ext, 'application/octet-stream')
