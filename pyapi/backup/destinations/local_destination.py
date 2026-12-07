# pyapi/backup/destinations/local_destination.py
"""
Local destination — copies backup archives directly to local storage.
Zero network dependencies.
"""
from __future__ import annotations
import hashlib
import logging
import os
import shutil
from pathlib import Path
from typing import Optional

logger = logging.getLogger(__name__)


class LocalDestination:
    """
    Handles local filesystem destination.
    Implements the same interface as SCPDestination:
      - ensure_remote_dir(path)
      - upload(local_path, remote_path)
      - verify_sha256(local_path, remote_path)
    """

    def __init__(self, dest_cfg, project_root: Optional[str] = None):
        self.cfg = dest_cfg
        if project_root:
            self.project_root = Path(project_root)
        else:
            self.project_root = self._resolve_project_root()

    def __enter__(self):
        return self

    def __exit__(self, *_):
        pass

    def _resolve_project_root(self) -> Path:
        env_root = os.environ.get('PROJECT_ROOT')
        if env_root and Path(env_root).exists():
            return Path(env_root)
        return Path(__file__).resolve().parents[3]

    def _resolve_path(self, target_path: str) -> Path:
        p = Path(target_path)
        if p.is_absolute():
            return p
        return self.project_root / p

    def ensure_remote_dir(self, remote_path: str):
        target_dir = self._resolve_path(remote_path)
        target_dir.mkdir(parents=True, exist_ok=True)
        logger.info("Local destination dir ready: %s", target_dir)

    def upload(self, local_path: str, remote_path: str):
        src = Path(local_path)
        dst = self._resolve_path(remote_path)
        dst.parent.mkdir(parents=True, exist_ok=True)
        size = src.stat().st_size
        logger.info("Writing local backup file: %s -> %s (%s bytes)", src.name, dst, f"{size:,}")
        shutil.copy2(src, dst)
        logger.info("Local write complete: %s", dst.name)

    def verify_sha256(self, local_path: str, remote_path: str) -> bool:
        dst = self._resolve_path(remote_path)
        if not dst.exists():
            logger.error("Local destination file missing: %s", dst)
            return False

        local_sha = self._hash_file(Path(local_path))
        remote_sha = self._hash_file(dst)

        ok = (local_sha == remote_sha)
        if ok:
            logger.info("Local SHA256 verified OK: %s", dst.name)
        else:
            logger.error("Local SHA256 mismatch: local=%s dest=%s", local_sha, remote_sha)
        return ok

    @staticmethod
    def _hash_file(path: Path) -> str:
        h = hashlib.sha256()
        with open(path, 'rb') as f:
            for chunk in iter(lambda: f.read(65536), b''):
                h.update(chunk)
        return h.hexdigest()
