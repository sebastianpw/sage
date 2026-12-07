# pyapi/services/magazine_pdf_service.py
"""
SAGE Magazine PDF Export Service
---------------------------------
Receives a multipart POST with:
  - job_meta   : JSON string describing the issue (see MagazineJobMeta)
  - image_*    : uploaded image files keyed as "image_{frame_id}"

Returns a job_id immediately.  Client polls /magazine-pdf/status/{job_id}.
When done, /magazine-pdf/download/{job_id} streams the ZIP.

PDF library: reportlab (pip install reportlab)
  — pure Python, no native compilation, works on Termux and Debian proot.

Fonts: Cinzel (titles) + Lora (body) — downloaded once on first use and
  cached next to this file in pyapi/assets/fonts/.
"""

import io
import json
import logging
import os
import re
import shutil
import tempfile
import threading
import time
import urllib.request
import uuid
import zipfile
from pathlib import Path
from typing import Dict, List, Optional, Any

from fastapi import APIRouter, File, Form, HTTPException, UploadFile, Request
from fastapi.responses import FileResponse, JSONResponse
from pydantic import BaseModel

logger = logging.getLogger(__name__)

router = APIRouter()

# ---------------------------------------------------------------------------
# Font bootstrap — downloads Cinzel + Lora variable TTFs once, caches them
# ---------------------------------------------------------------------------
_FONT_DIR = Path(__file__).resolve().parent.parent / "assets" / "fonts"

_FONT_URLS: Dict[str, str] = {
    "Cinzel.ttf":        "https://raw.githubusercontent.com/google/fonts/main/ofl/cinzel/Cinzel%5Bwght%5D.ttf",
    "Lora.ttf":          "https://raw.githubusercontent.com/google/fonts/main/ofl/lora/Lora%5Bwght%5D.ttf",
    "Lora-Italic.ttf":   "https://raw.githubusercontent.com/google/fonts/main/ofl/lora/Lora-Italic%5Bwght%5D.ttf",
}


def _ensure_fonts() -> bool:
    """
    Downloads any missing font files into _FONT_DIR.
    Returns True if all fonts are present after the call.
    """
    _FONT_DIR.mkdir(parents=True, exist_ok=True)
    all_ok = True
    for filename, url in _FONT_URLS.items():
        dest = _FONT_DIR / filename
        if dest.exists() and dest.stat().st_size > 10_000:
            continue  # already cached
        logger.info("Downloading font %s …", filename)
        try:
            req = urllib.request.Request(url, headers={"User-Agent": "curl/7.0"})
            with urllib.request.urlopen(req, timeout=30) as resp:
                data = resp.read()
            dest.write_bytes(data)
            logger.info("Font saved: %s (%d bytes)", filename, len(data))
        except Exception as exc:
            logger.warning("Could not download font %s: %s — falling back to Helvetica", filename, exc)
            all_ok = False
    return all_ok


def _register_fonts() -> bool:
    """
    Registers Cinzel and Lora with ReportLab.
    Called once per process (subsequent calls are no-ops).
    Returns True if custom fonts are available.
    """
    from reportlab.pdfbase import pdfmetrics
    from reportlab.pdfbase.ttfonts import TTFont
    from reportlab.lib.fonts import addMapping

    if "Cinzel" in pdfmetrics.getRegisteredFontNames():
        return True  # already registered

    if not _ensure_fonts():
        return False

    try:
        cinzel_path      = str(_FONT_DIR / "Cinzel.ttf")
        lora_path        = str(_FONT_DIR / "Lora.ttf")
        lora_italic_path = str(_FONT_DIR / "Lora-Italic.ttf")

        pdfmetrics.registerFont(TTFont("Cinzel",          cinzel_path))
        pdfmetrics.registerFont(TTFont("Cinzel-Bold",     cinzel_path))      # variable; bold axis baked in
        pdfmetrics.registerFont(TTFont("Lora",            lora_path))
        pdfmetrics.registerFont(TTFont("Lora-Bold",       lora_path))        # bold weight from variable
        pdfmetrics.registerFont(TTFont("Lora-Italic",     lora_italic_path))
        pdfmetrics.registerFont(TTFont("Lora-BoldItalic", lora_italic_path)) # bold italic from italic variable

        addMapping("Cinzel", 0, 0, "Cinzel")
        addMapping("Cinzel", 1, 0, "Cinzel-Bold")
        addMapping("Lora",   0, 0, "Lora")
        addMapping("Lora",   1, 0, "Lora-Bold")
        addMapping("Lora",   0, 1, "Lora-Italic")
        addMapping("Lora",   1, 1, "Lora-BoldItalic")

        # --- NEW: Load the comic fonts from pyapi/fonts/ ---
        custom_fonts_dir = Path(__file__).resolve().parent.parent / "fonts"
        
        comic_fonts = {
            "Bangers": "Bangers-Regular.ttf",
            "PermanentMarker": "PermanentMarker-Regular.ttf",
            "Oswald": "Oswald-Bold.ttf",
            "SpaceMono": "SpaceMono-Regular.ttf"
        }
        
        for family_name, file_name in comic_fonts.items():
            font_path = custom_fonts_dir / file_name
            if font_path.exists():
                pdfmetrics.registerFont(TTFont(family_name, str(font_path)))

        logger.info("Cinzel + Lora + Comic fonts registered with ReportLab")
        return True

    except Exception as exc:
        logger.warning("Font registration failed (%s) — falling back to Helvetica", exc)
        return False


# ---------------------------------------------------------------------------
# Job store — file-backed dictionary to survive Uvicorn reloads
# ---------------------------------------------------------------------------
_jobs: Dict[str, dict] = {}
_JOBS_DIR = Path(tempfile.gettempdir()) / "sage_magazine_pdf_jobs"
_JOBS_DIR.mkdir(parents=True, exist_ok=True)

_JOB_STUCK_TIMEOUT_SECONDS = 3600   # 60 min max for pending/processing
_JOB_DONE_TTL_SECONDS      = 7200   # Keep finished/errored PDFs for 2 hours if uncollected
_EPHEMERAL_DONE_TTL_SECONDS = 300    # Ephemeral narseq PDFs auto-expire after 5 min

def _job_dir(job_id: str) -> Path:
    d = _JOBS_DIR / job_id
    d.mkdir(parents=True, exist_ok=True)
    return d

def _save_job(job_id: str, data: dict) -> None:
    now = time.time()
    data.setdefault("created_ts", now)
    data["updated_ts"] = now
    data.setdefault("pid", os.getpid())
    _jobs[job_id] = data
    state_file = _job_dir(job_id) / "state.json"
    try:
        state_file.write_text(json.dumps(data))
    except Exception as e:
        logger.warning(f"Could not save job state to disk for {job_id}: {e}")

def _get_job(job_id: str) -> Optional[dict]:
    data = _jobs.get(job_id)
    if data is None:
        state_file = _JOBS_DIR / job_id / "state.json"
        if not state_file.exists():
            return None
        try:
            data = json.loads(state_file.read_text())
        except Exception:
            return None

    # Detect orphaned in-flight jobs after a PyAPI restart/reload
    if data.get("status") in ("pending", "processing"):
        if job_id not in _jobs or data.get("pid") != os.getpid():
            data["status"] = "error"
            data["error_message"] = "PyAPI restarted before job finished"
            _save_job(job_id, data)
        elif time.time() - float(data.get("updated_ts") or data.get("created_ts") or time.time()) > _JOB_STUCK_TIMEOUT_SECONDS:
            data["status"] = "error"
            data["error_message"] = "Job timed out on PyAPI"
            _save_job(job_id, data)

    _jobs[job_id] = data
    return data

def _cleanup_stale_jobs() -> None:
    now = time.time()
    if not _JOBS_DIR.exists():
        return
    for entry in _JOBS_DIR.iterdir():
        if not entry.is_dir():
            continue
        job_id = entry.name
        state_file = entry / "state.json"
        if not state_file.exists():
            try:
                if now - entry.stat().st_mtime > _JOB_STUCK_TIMEOUT_SECONDS:
                    shutil.rmtree(str(entry), ignore_errors=True)
                    _jobs.pop(job_id, None)
            except Exception:
                pass
            continue

        try:
            data = json.loads(state_file.read_text())
        except Exception:
            continue

        status = data.get("status")
        ref_ts = float(data.get("updated_ts") or data.get("created_ts") or state_file.stat().st_mtime)

        if status in ("pending", "processing"):
            if job_id not in _jobs or data.get("pid") != os.getpid():
                data["status"] = "error"
                data["error_message"] = "PyAPI restarted before job finished"
                _save_job(job_id, data)
            elif now - ref_ts > _JOB_STUCK_TIMEOUT_SECONDS:
                data["status"] = "error"
                data["error_message"] = "Job timed out on PyAPI"
                _save_job(job_id, data)
        elif status in ("done", "error"):
            custom_ttl = data.get("ttl_seconds")
            if isinstance(custom_ttl, (int, float)) and custom_ttl > 0:
                ttl = max(60, min(86400, int(custom_ttl)))
            else:
                ttl = _EPHEMERAL_DONE_TTL_SECONDS if data.get("ephemeral") else _JOB_DONE_TTL_SECONDS
            if now - ref_ts > ttl:
                _jobs.pop(job_id, None)
                shutil.rmtree(str(entry), ignore_errors=True)

# ---------------------------------------------------------------------------
# Pydantic models (used for documentation only — actual input via Form/File)
# ---------------------------------------------------------------------------
class FrameEntry(BaseModel):
    frame_id: int
    sketch_id: int
    overlay_texts: Dict[str, List[str]]   # lang_code → [text lines]
    fuki_texts: Dict[str, List[Dict[str, Any]]] = {} # lang_code → [{x, y, text_content, ...}]


class MagazineJobMeta(BaseModel):
    series_title: str
    sequence_name: str
    sequence_id: int
    series_id: int
    languages: List[str]
    asset_url_prefix: Optional[str] = ""
    frames: List[FrameEntry]
    cover_frame_id: Optional[int] = None
    description: Optional[str] = ""
    localized_sequence_names: Dict[str, str] = {}
    localized_descriptions: Dict[str, str] = {}
    pdf_full_upright: bool = False
    pdf_full_landscape: bool = False
    pdf_disable_texts: bool = False
    pdf_disable_fuki: bool = False
    pdf_layout: str = "sgtac"
    pdf_page_size: str = "A4"
    ephemeral: bool = False
    ttl_seconds: Optional[int] = None


# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------

def _image_path(job_id: str, frame_id: int) -> Optional[Path]:
    """Return the saved image path for a frame, or None if missing."""
    job_dir = _job_dir(job_id)
    for ext in ("jpg", "jpeg", "png", "webp"):
        p = job_dir / f"img_{frame_id}.{ext}"
        if p.exists():
            return p
    return None


def _markdown_to_reportlab(text: str) -> str:
    """
    Safely converts basic markdown (**bold**, *italic*, - bullets) 
    into ReportLab-compatible XML tags.
    """
    # 1. Escape HTML reserved chars EXCEPT the ones we actually want
    text = text.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')
    
    # 2. Bold and Italic
    text = re.sub(r'\*\*(.+?)\*\*', r'<b>\1</b>', text)
    text = re.sub(r'__(.+?)__', r'<b>\1</b>', text)
    text = re.sub(r'\*(.+?)\*', r'<i>\1</i>', text)
    text = re.sub(r'_(.+?)_', r'<i>\1</i>', text)
    
    # 3. Bullets (Convert lines starting with - or * into a bullet char)
    text = re.sub(r'(?m)^[\-\*]\s+(.+)$', r'&bull; \1', text)
    
    # 4. Linebreaks
    text = text.replace('\n', '<br/>')
    
    return text


# ---------------------------------------------------------------------------
# PDF builder & Custom Flowables
# ---------------------------------------------------------------------------

from reportlab.platypus import Flowable
from reportlab.platypus import Image as RLImage
from reportlab.platypus import Paragraph
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.enums import TA_CENTER, TA_LEFT, TA_RIGHT
from reportlab.lib.colors import HexColor
from reportlab.lib.utils import ImageReader

class FrameImageWithFuki(Flowable):
    """
    A custom ReportLab Flowable that draws a base image and then layers 
    absolute positioned Fuki texts on top of it.
    """
    def __init__(self, img_path: str, fuki_list: List[Dict[str, Any]], body_w: float, default_max_h: float, full_page_max_h: float = None, pdf_full_upright: bool = False, pdf_full_landscape: bool = False, pdf_page_size: str = "A4"):
        Flowable.__init__(self)
        self.hAlign = 'CENTER' # Forces ReportLab layout engine to horizontally center this flowable
        
        self.img = RLImage(img_path)
        self.fuki_list = fuki_list
        
        is_upright = self.img.imageHeight > self.img.imageWidth
        is_square = self.img.imageHeight == self.img.imageWidth
        
        if pdf_full_upright and is_upright and full_page_max_h is not None:
            max_h = full_page_max_h
        elif pdf_full_landscape and not is_upright and not is_square and full_page_max_h is not None:
            max_h = full_page_max_h
        else:
            max_h = default_max_h
            
        # In square mode, we want square and landscape images to fill the width.
        # But we must respect the max_h boundary so it doesn't break the page.
        if pdf_page_size.lower() == 'square' and not is_upright and full_page_max_h is not None:
            max_h = full_page_max_h
        
        scale = body_w / self.img.imageWidth
        self.img.drawWidth = body_w
        self.img.drawHeight = self.img.imageHeight * scale
        
        if self.img.drawHeight > max_h:
            scale2 = max_h / self.img.drawHeight
            self.img.drawWidth *= scale2
            self.img.drawHeight = max_h
            self.scale = scale * scale2
        else:
            self.scale = scale
            
        self.width = self.img.drawWidth - 0.01  # Prevent micro-pixel float rounding overflow
        self.height = self.img.drawHeight

    def wrap(self, availWidth, availHeight):
        return self.width, self.height

    def draw(self):
        c = self.canv
        
        # 1. Draw the image (RLImage uses (0,0) as its bottom-left relative to the flowable's position)
        self.img.drawOn(c, 0, 0)
        
        # 2. Draw fuki texts if any
        if not self.fuki_list:
            return
            
        c.saveState()
        
        # Shift coordinate system so (0,0) is top-left of the image, matching Konva
        c.translate(0, self.height)
        
        for ft in self.fuki_list:
            text = ft.get("text_content", "")
            if not text: continue
            
            x = ft.get("x", 0) * self.scale
            y = ft.get("y", 0) * self.scale
            w = ft.get("width", 200) * self.scale
            rot = ft.get("rotation", 0)
            font_size = max(4, ft.get("font_size", 24) * self.scale)
            
            family = ft.get("font_family", "Bangers")
            is_bold = ft.get("is_bold", 0) == 1
            is_italic = ft.get("is_italic", 0) == 1
            
            # Font Mapping Fallback Logic
            rl_font = "Helvetica"
            if family == "Cinzel":
                rl_font = "Cinzel-Bold" if is_bold else "Cinzel"
            elif family == "Lora":
                if is_bold and is_italic: rl_font = "Lora-BoldItalic"
                elif is_bold: rl_font = "Lora-Bold"
                elif is_italic: rl_font = "Lora-Italic"
                else: rl_font = "Lora"
            elif family == "Bangers":
                rl_font = "Bangers"
            elif family == "Permanent Marker":
                rl_font = "PermanentMarker"
            elif family == "Oswald":
                rl_font = "Oswald"
            elif family == "Space Mono":
                rl_font = "SpaceMono"
            else:
                if is_bold and is_italic: rl_font = "Helvetica-BoldOblique"
                elif is_bold: rl_font = "Helvetica-Bold"
                elif is_italic: rl_font = "Helvetica-Oblique"
                else: rl_font = "Helvetica"
                
            color_hex = ft.get("fill_color", "#111111")
            try:
                c.setFillColor(HexColor(color_hex))
            except:
                c.setFillColor(HexColor("#111111"))
                
            c.saveState()
            
            # Position the context for this specific text block
            c.translate(x, -y)
            c.rotate(-rot) # Reportlab rotates counter-clockwise
            
            align_str = ft.get("text_align", "center")
            if align_str == "right": align = TA_RIGHT
            elif align_str == "left": align = TA_LEFT
            else: align = TA_CENTER
            
            under = ft.get("is_underline", 0) == 1
            
            style = ParagraphStyle(
                name="FukiStyle",
                fontName=rl_font,
                fontSize=font_size,
                leading=font_size * 1.2,
                textColor=HexColor(color_hex),
                alignment=align
            )
            
            text_html = text.replace('\n', '<br/>')
            if under:
                text_html = f"<u>{text_html}</u>"
                
            p = Paragraph(text_html, style)
            pw, ph = p.wrap(w, self.height)
            
            # Paragraphs draw starting from bottom-left corner
            p.drawOn(c, 0, -ph)
            
            c.restoreState()
            
        c.restoreState()


def _build_pdf_for_language(
    meta: MagazineJobMeta,
    lang: str,
    job_id: str,
    out_path: Path,
) -> None:

    # Resolve the correct localized strings for this specific language iteration
    actual_seq_name = meta.localized_sequence_names.get(lang) or meta.sequence_name
    actual_desc     = meta.localized_descriptions.get(lang)   or meta.description

    from reportlab.lib.pagesizes import A4
    from reportlab.lib import colors
    from reportlab.lib.units import mm
    from reportlab.platypus import (
        BaseDocTemplate, Frame, PageTemplate, Paragraph, Spacer,
        Image as RLImage, PageBreak, NextPageTemplate
    )
    from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
    from reportlab.lib.enums import TA_CENTER, TA_LEFT

    PAGE_W_PORTRAIT, PAGE_H_PORTRAIT = A4
    PAGE_W_LANDSCAPE, PAGE_H_LANDSCAPE = PAGE_H_PORTRAIT, PAGE_W_PORTRAIT
    SQ_W, SQ_H = PAGE_W_PORTRAIT, PAGE_W_PORTRAIT
    
    # ── PDF Layout Profiles ───────────────────────────────────────────────────
    layout_style = meta.pdf_layout
    is_bleed     = (layout_style == 'anime_bleed')
    
    if layout_style == 'light_minimal':
        bg_color    = "#ffffff"
        line_color  = "#e5e5e5"
        title_color = "#111111"
        sub_color   = "#555555"
        desc_color  = "#333333"
        text_color  = "#111111"
        page_color  = "#999999"
        line_width  = 0.5
    elif layout_style == 'manga_classic':
        bg_color    = "#fcfcfc"
        line_color  = "#000000"
        title_color = "#000000"
        sub_color   = "#333333"
        desc_color  = "#222222"
        text_color  = "#000000"
        page_color  = "#000000"
        line_width  = 1.0
    elif is_bleed:
        bg_color    = "#000000"
        line_color  = "#000000" # Hidden
        title_color = "#ffffff"
        sub_color   = "#cccccc"
        desc_color  = "#aaaaaa"
        text_color  = "#ffffff"
        page_color  = "#000000" # Hidden
        line_width  = 0
    else: # sgtac (default)
        bg_color    = "#0d0d11"
        line_color  = "#f59e0b"
        title_color = "#f59e0b"
        sub_color   = "#b0b0be"
        desc_color  = "#c8b88a"
        text_color  = "#a8a8ac"
        page_color  = "#6b6b80"
        line_width  = 0.5

    MARGIN  = 0 if is_bleed else 14 * mm

    # ── Font selection ────────────────────────────────────────────────────────
    use_custom = _register_fonts()

    f_title    = "Cinzel"          if use_custom else "Helvetica-Bold"
    f_body     = "Lora"            if use_custom else "Times-Roman"
    f_italic   = "Lora-Italic"     if use_custom else "Times-Italic"
    f_bold     = "Lora-Bold"       if use_custom else "Times-Bold"

    # ── Styles ────────────────────────────────────────────────────────────────
    style_title = ParagraphStyle(
        "MagTitle",
        fontName=f_title, fontSize=29, leading=35,
        alignment=TA_CENTER,
        textColor=colors.HexColor(title_color),
        spaceAfter=6,
        tracking=120,
    )
    style_subtitle = ParagraphStyle(
        "MagSubtitle",
        fontName=f_title, fontSize=16, leading=21,
        alignment=TA_CENTER,
        textColor=colors.HexColor(sub_color),
        spaceAfter=4,
        tracking=60,
    )
    style_lang_badge = ParagraphStyle(
        "LangBadge",
        fontName=f_title, fontSize=11, leading=15,
        alignment=TA_CENTER,
        textColor=colors.HexColor(title_color),
        spaceAfter=16,
        tracking=180,
    )
    style_desc = ParagraphStyle(
        "MagDesc",
        fontName=f_italic, fontSize=14, leading=20,
        alignment=TA_LEFT,
        textColor=colors.HexColor(desc_color),
        spaceAfter=8,
    )
    style_overlay = ParagraphStyle(
        "OverlayText",
        fontName=f_body, fontSize=13, leading=18,
        alignment=TA_LEFT,
        textColor=colors.HexColor(text_color),
        spaceBefore=4, spaceAfter=2,
    )

    # ── Page Dimensions & Templates ───────────────────────────────────────────
    pdf_page_size = getattr(meta, 'pdf_page_size', 'A4').lower()
    is_auto = (pdf_page_size == 'a4_auto')
    
    if pdf_page_size == 'square':
        pw_p, ph_p = SQ_W, SQ_H
        pw_l, ph_l = SQ_W, SQ_H
    elif pdf_page_size == 'a4_landscape':
        pw_p, ph_p = PAGE_W_LANDSCAPE, PAGE_H_LANDSCAPE
        pw_l, ph_l = PAGE_W_LANDSCAPE, PAGE_H_LANDSCAPE
    else: 
        # A4 or A4_Auto
        pw_p, ph_p = PAGE_W_PORTRAIT, PAGE_H_PORTRAIT
        # The trick to perfectly full-zoom landscape images in standard PDF viewers without bumping/re-scaling:
        # Create a "short" page with the exact identical width of the Portrait Page, but scaled height.
        pw_l, ph_l = PAGE_W_PORTRAIT, PAGE_W_PORTRAIT * (PAGE_W_PORTRAIT / PAGE_H_PORTRAIT)

    # Dynamically generates a background-drawing hook baked with exact physical page bounds per-template
    def make_draw_page_bg(pw, ph, bg_color, line_color, line_width, f_title, page_color, is_bleed):
        def draw_page_bg(canvas_obj, doc):
            canvas_obj.saveState()
            canvas_obj.setFillColor(colors.HexColor(bg_color))
            canvas_obj.rect(0, 0, pw, ph, fill=1, stroke=0)
            if not is_bleed:
                margin = 14 * mm
                canvas_obj.setStrokeColor(colors.HexColor(line_color))
                canvas_obj.setLineWidth(line_width)
                canvas_obj.line(margin, 8 * mm, pw - margin, 8 * mm)
                canvas_obj.setFont(f_title, 10)
                canvas_obj.setFillColor(colors.HexColor(page_color))
                canvas_obj.drawCentredString(pw / 2, 5 * mm, str(doc.page))
            canvas_obj.restoreState()
        return draw_page_bg

    def create_page_template(name, pw, ph):
        bw = pw - 2 * MARGIN
        fh = ph - 2 * MARGIN - (0 if is_bleed else 6 * mm)
        frame_main = Frame(
            MARGIN, MARGIN + (0 if is_bleed else 6 * mm),
            bw, fh, id=name, leftPadding=0, bottomPadding=0, rightPadding=0, topPadding=0
        )
        on_page_func = make_draw_page_bg(pw, ph, bg_color, line_color, line_width, f_title, page_color, is_bleed)
        return PageTemplate(id=name, frames=[frame_main], onPage=on_page_func, pagesize=(pw, ph))

    tpl_portrait = create_page_template("portrait", pw_p, ph_p)
    tpl_landscape = create_page_template("landscape", pw_l, ph_l)
    
    # Analyze cover for doc init mapping
    cover_img_path = None
    if meta.cover_frame_id is not None:
        cover_img_path = _image_path(job_id, meta.cover_frame_id)

    is_upright_cover = False
    is_square_cover = False
    if cover_img_path:
        try:
            ir = ImageReader(str(cover_img_path))
            orig_cw, orig_ch = ir.getSize()
            is_upright_cover = orig_ch > orig_cw
            is_square_cover = orig_ch == orig_cw
        except Exception:
            pass

    show_intro_page = (
        not (cover_img_path is None and meta.pdf_disable_texts)
        and not ((is_upright_cover and meta.pdf_full_upright) or (not is_upright_cover and not is_square_cover and getattr(meta, 'pdf_full_landscape', False)) or pdf_page_size == 'square')
    )

    first_frame_landscape = False
    if is_auto and not cover_img_path and not show_intro_page and meta.frames:
        first_img_path = _image_path(job_id, meta.frames[0].frame_id)
        if first_img_path:
            try:
                ir0 = ImageReader(str(first_img_path))
                fw0, fh0 = ir0.getSize()
                first_frame_landscape = fw0 > fh0
            except Exception:
                pass

    if is_auto and ((cover_img_path and not is_upright_cover and not is_square_cover) or first_frame_landscape):
        doc_pw, doc_ph = pw_l, ph_l
        page_templates = [tpl_landscape, tpl_portrait]
    else:
        doc_pw, doc_ph = pw_p, ph_p
        page_templates = [tpl_portrait, tpl_landscape]
    
    doc = BaseDocTemplate(
        str(out_path), pagesize=(doc_pw, doc_ph), pageTemplates=page_templates,
        title=f"{meta.series_title} — {actual_seq_name}",
        author="SAGE AI", subject=lang.upper(),
        leftMargin=MARGIN, rightMargin=MARGIN,
        topMargin=MARGIN, bottomMargin=MARGIN + (0 if is_bleed else 6 * mm),
    )

    story = []

    # ── Cover / Intro page ────────────────────────────────────────────────────
    if cover_img_path:
        try:
            img = RLImage(str(cover_img_path))
            
            cur_body_w = doc_pw - 2 * MARGIN
            cur_frame_h = doc_ph - 2 * MARGIN - (0 if is_bleed else 6 * mm)

            cover_pad  = 0 if is_bleed else 6
            cover_max_w = cur_body_w - (2 * cover_pad)
            cover_max_h = cur_frame_h - (2 * cover_pad)

            if is_upright_cover or pdf_page_size == 'square':
                max_h = cover_max_h
            elif getattr(meta, 'pdf_full_landscape', False) and not is_upright_cover and not is_square_cover:
                max_h = cover_max_h
            else:
                max_h = doc_ph * 0.42

            scale = min(cover_max_w / img.imageWidth, max_h / img.imageHeight)
            img.drawWidth  = img.imageWidth  * scale
            img.drawHeight = img.imageHeight * scale
            
            img.hAlign = 'CENTER'
            story.append(img)

            if not is_upright_cover and pdf_page_size != 'square' and not getattr(meta, 'pdf_full_landscape', False):
                story.append(Spacer(1, 8 * mm))

        except Exception as e:
            logger.warning("Cover image load failed for job %s: %s", job_id, e)

    # Only show the text intro if allowed (explicitly suppressed when no cover + pdf_disable_texts)
    if show_intro_page:
        if is_bleed and ((is_upright_cover and meta.pdf_full_upright) or (not is_upright_cover and not is_square_cover and getattr(meta, 'pdf_full_landscape', False))):
            if is_auto:
                story.append(NextPageTemplate("portrait"))
            story.append(PageBreak())
            
        story.append(Paragraph(meta.series_title, style_title))
        story.append(Paragraph(actual_seq_name,   style_subtitle))
        story.append(Paragraph(lang.upper(),       style_lang_badge))

        if actual_desc:
            story.append(Spacer(1, 4 * mm))
            for line in actual_desc.strip().split("\n"):
                if line.strip():
                    story.append(Paragraph(line.strip(), style_desc))

    # ── Frame pages ───────────────────────────────────────────────────────────
    for idx, frame in enumerate(meta.frames):
        img_path = _image_path(job_id, frame.frame_id)
        
        is_upright = False
        is_square = False
        
        if img_path:
            try:
                ir = ImageReader(str(img_path))
                orig_w, orig_h = ir.getSize()
                is_upright = orig_h > orig_w
                is_square = orig_h == orig_w
            except Exception:
                pass

        tpl_id = 'portrait'
        cur_pw, cur_ph = pw_p, ph_p
        
        if is_auto and not is_upright and not is_square:
            tpl_id = 'landscape'
            cur_pw, cur_ph = pw_l, ph_l
            
        cur_body_w = cur_pw - 2 * MARGIN
        cur_frame_h = cur_ph - 2 * MARGIN - (0 if is_bleed else 6 * mm)
        
        # Enforce page template orientation switch right before spawning the new frame page
        if len(story) > 0:
            if is_auto:
                story.append(NextPageTemplate(tpl_id))
            story.append(PageBreak())

        if meta.pdf_disable_texts:
            texts = []
        else:
            texts = frame.overlay_texts.get(lang) or frame.overlay_texts.get("en") or []
            texts = [line for line in texts if line.strip()]

        img_w = cur_body_w # Default fallback

        if img_path:
            try:
                if meta.pdf_disable_fuki:
                    fuki_list = []
                else:
                    fuki_list = frame.fuki_texts.get(lang) or frame.fuki_texts.get("en") or []
                
                if (is_upright and meta.pdf_full_upright) or (not is_upright and not is_square and getattr(meta, 'pdf_full_landscape', False)) or pdf_page_size == 'square':
                    fp_max_h = cur_frame_h - 0.1 # Safely fill the frame exactly
                else:
                    fp_max_h = cur_ph * 0.55
                
                img_flowable = FrameImageWithFuki(
                    img_path=str(img_path), 
                    fuki_list=fuki_list, 
                    body_w=cur_body_w - 0.1, 
                    default_max_h=cur_ph * 0.55,
                    full_page_max_h=fp_max_h,
                    pdf_full_upright=meta.pdf_full_upright,
                    pdf_full_landscape=getattr(meta, 'pdf_full_landscape', False),
                    pdf_page_size=pdf_page_size
                )
                img_w = img_flowable.width
                story.append(img_flowable)
            except Exception as e:
                logger.warning("Frame image load failed frame_id=%d: %s", frame.frame_id, e)
        
        if texts:
            if (is_upright and meta.pdf_full_upright) or (not is_upright and not is_square and getattr(meta, 'pdf_full_landscape', False)) or pdf_page_size == 'square':
                if is_auto:
                    story.append(NextPageTemplate("portrait"))
                story.append(PageBreak())
            else:
                story.append(Spacer(1, 10))
            
            # Calculate exactly how much margin is needed so the text is the exact same width as the image
            extra_margin = max(0, (cur_body_w - img_w) / 2.0)
            
            dynamic_style = ParagraphStyle(
                f"Overlay_{idx}",
                parent=style_overlay,
                leftIndent=extra_margin,
                rightIndent=extra_margin
            )
            
            for line in texts:
                md_line = _markdown_to_reportlab(line.strip())
                story.append(Paragraph(md_line, dynamic_style))

    doc.build(story)

def _build_job(job_id: str, meta: MagazineJobMeta) -> None:
    """
    Background thread: builds one PDF per language and keeps them directly (no ZIP).
    Updates _jobs[job_id] throughout.
    """
    job_data = _get_job(job_id)
    if not job_data:
        return

    job_data["status"] = "processing"
    _save_job(job_id, job_data)

    job_dir = _job_dir(job_id)

    try:
        pdf_files = {}
        for lang in meta.languages:
            pdf_name = f"magazine_seq{meta.sequence_id}_{lang}.pdf"
            pdf_path = job_dir / pdf_name
            logger.info("Building PDF job=%s lang=%s → %s", job_id, lang, pdf_path)
            _build_pdf_for_language(meta, lang, job_id, pdf_path)
            pdf_files[lang] = str(pdf_path)

        for img_file in job_dir.glob("img_*"):
            try:
                img_file.unlink()
            except Exception:
                pass

        job_data["status"]    = "done"
        job_data["pdf_files"] = pdf_files
        _save_job(job_id, job_data)
        logger.info("PDF job %s done (%d PDFs)", job_id, len(pdf_files))

    except Exception as exc:
        logger.exception("PDF job %s failed: %s", job_id, exc)
        job_data["status"]        = "error"
        job_data["error_message"] = str(exc)
        _save_job(job_id, job_data)


# ---------------------------------------------------------------------------
# Endpoints
# ---------------------------------------------------------------------------

@router.post("/submit")
async def submit_pdf_job(request: Request):
    _cleanup_stale_jobs()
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

    if not meta.frames:
        raise HTTPException(status_code=400, detail="job_meta.frames must not be empty")
    if not meta.languages:
        raise HTTPException(status_code=400, detail="job_meta.languages must not be empty")

    job_id  = str(uuid.uuid4())
    job_dir = _job_dir(job_id)

    saved = 0
    for upload in images:
        if not hasattr(upload, "filename"):
            continue
        fname  = upload.filename or ""
        stem   = Path(fname).stem
        suffix = Path(fname).suffix or ".jpg"
        parts  = stem.split("_")
        if len(parts) >= 2 and parts[-1].isdigit():
            frame_id = int(parts[-1])
        else:
            try:
                frame_id = int("".join(filter(str.isdigit, stem)))
            except ValueError:
                logger.warning("Cannot parse frame_id from filename '%s', skipping", fname)
                continue

        dest    = job_dir / f"img_{frame_id}{suffix}"
        content = await upload.read()
        dest.write_bytes(content)
        saved += 1

    logger.info("Job %s created, %d images saved, languages=%s", job_id, saved, meta.languages)

    job_data = {
        "status":        "pending",
        "series_id":     meta.series_id,
        "sequence_id":   meta.sequence_id,
        "languages":     meta.languages,
        "result_zip":    None,
        "error_message": None,
        "ephemeral":     bool(getattr(meta, "ephemeral", False)),
        "ttl_seconds":   getattr(meta, "ttl_seconds", None),
    }
    _save_job(job_id, job_data)

    t = threading.Thread(target=_build_job, args=(job_id, meta), daemon=True)
    t.start()

    return JSONResponse({"job_id": job_id, "status": "pending", "images_received": saved})


@router.get("/status/{job_id}")
async def poll_pdf_job(job_id: str):
    _cleanup_stale_jobs()
    job = _get_job(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")

    return JSONResponse({
        "job_id":        job_id,
        "status":        job["status"],
        "series_id":     job.get("series_id"),
        "sequence_id":   job.get("sequence_id"),
        "languages":     job.get("languages"),
        "error_message": job.get("error_message"),
    })


@router.get("/download/{job_id}/{lang}")
async def download_pdf_job_lang(job_id: str, lang: str):
    job = _get_job(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")
    if job["status"] != "done":
        raise HTTPException(status_code=409, detail=f"Job is not done yet (status: {job['status']})")

    pdf_files = job.get("pdf_files") or {}
    pdf_path = pdf_files.get(lang)
    if not pdf_path or not Path(pdf_path).exists():
        raise HTTPException(status_code=410, detail=f"PDF for language '{lang}' no longer available")

    return FileResponse(
        path=pdf_path,
        media_type="application/pdf",
        filename=Path(pdf_path).name,
    )


@router.get("/download/{job_id}")
async def download_pdf_job(job_id: str, lang: Optional[str] = None):
    job = _get_job(job_id)
    if not job:
        raise HTTPException(status_code=404, detail="Job not found")
    if job["status"] != "done":
        raise HTTPException(status_code=409, detail=f"Job is not done yet (status: {job['status']})")

    pdf_files = job.get("pdf_files") or {}
    if lang and lang in pdf_files:
        pdf_path = pdf_files[lang]
    elif pdf_files:
        pdf_path = next(iter(pdf_files.values()))
    else:
        pdf_path = None

    if not pdf_path or not Path(pdf_path).exists():
        raise HTTPException(status_code=410, detail="Result PDF no longer available")

    return FileResponse(
        path=pdf_path,
        media_type="application/pdf",
        filename=Path(pdf_path).name,
    )


@router.delete("/cleanup/{job_id}")
async def cleanup_pdf_job(job_id: str):
    _jobs.pop(job_id, None)
    try:
        shutil.rmtree(str(_JOBS_DIR / job_id), ignore_errors=True)
    except Exception:
        pass
    return JSONResponse({"deleted": job_id})


@router.get("/_health")
async def health():
    fonts_ready = "Cinzel" in __import__("reportlab.pdfbase.pdfmetrics", fromlist=["pdfmetrics"]).getRegisteredFontNames()
    return {
        "status":      "ok",
        "service":     "magazine_pdf_service",
        "active_jobs": len(_jobs),
        "custom_fonts": fonts_ready,
    }