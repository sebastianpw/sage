"""
AIProvider Service - Python wrapper for AIProvider.php
Exposes AI provider functionality through FastAPI endpoints
"""
from fastapi import APIRouter, HTTPException, BackgroundTasks
from pydantic import BaseModel, Field
from typing import Optional, Dict, Any, List
import subprocess
import logging
from pathlib import Path
import json
import shlex
from services.db_connector import get_db_connection

logger = logging.getLogger(__name__)

# Create router
router = APIRouter(tags=["aiprovider"])

# Configuration: paths relative to pyapi/
PROJECT_ROOT = Path(__file__).resolve().parents[1]

PHP_RUNNER = PROJECT_ROOT.parent / "bash" / "ai_query_runner.php"
CHATTY_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "chatty_bg_runner.php"
AGENT_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "agent_bg_runner.php"
WRISH_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "wrish_bg_runner.php"

SPLASH_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "splash_bg_runner.php"
SPLASHU_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "splashu_bg_runner.php"
SWARMISH_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "swarmish_bg_runner.php"
AGENTISH_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "agentish_bg_runner.php"
SUPERFISH_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "superfish_bg_runner.php"
ASYNC_AI_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "async_ai_bg_runner.php"
STUDIO_TTS_BG_RUNNER = PROJECT_ROOT.parent / "bash" / "studio_tts_bg_runner.php"

# Ensure the PHP runner exists
if not PHP_RUNNER.exists():
    logger.error(f"PHP runner not found at {PHP_RUNNER}")

class AgentBgRequest(BaseModel):
    module: str
    session_id: str
    user_id: int

# =============================================================================
# UNIVERSAL AGENT BACKGROUND TASK
# =============================================================================

@router.post("/agent_bg")
def run_agent_bg(req: AgentBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting agent_bg for module '{req.module}', session '{req.session_id}' (user {req.user_id})")
            result = subprocess.run(
                ["php", str(AGENT_BG_RUNNER), req.module, req.session_id, str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600
            )
            logger.info(f"Finished agent_bg for {req.module} (Exit Code: {result.returncode})")
            if result.returncode != 0:
                logger.error(f"agent_bg stderr: {result.stderr}")
            if result.stdout:
                logger.debug(f"agent_bg stdout: {result.stdout}")
        except subprocess.TimeoutExpired:
            logger.error(f"agent_bg timed out after 3600s for {req.module}")
        except Exception as e:
            logger.error(f"Exception in _run_task for agent_bg: {e}")

    if not AGENT_BG_RUNNER.exists():
        logger.error(f"agent_bg_runner.php not found at {AGENT_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="agent_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "module": req.module, "session_id": req.session_id}

# =============================================================================
# PYDANTIC REQUEST MODELS
# =============================================================================

class AIMessageModel(BaseModel):
    """Single message in a conversation"""
    role: str = Field(..., description="Message role: 'system', 'user', or 'assistant'")
    content: str = Field(..., description="Message content")


class AIPromptRequest(BaseModel):
    """Simple prompt request"""
    model: str = Field(default="openai", description="AI model to use")
    prompt: str = Field(..., description="User prompt text")
    system_prompt: Optional[str] = Field(None, description="Optional system prompt")
    temperature: Optional[float] = Field(None, ge=0.0, le=2.0, description="Temperature (0.0-2.0)")
    max_tokens: Optional[int] = Field(None, ge=1, description="Maximum tokens to generate")


class AIMessageRequest(BaseModel):
    """Multi-message conversation request"""
    model: str = Field(default="openai", description="AI model to use")
    messages: List[AIMessageModel] = Field(..., description="Array of conversation messages")
    temperature: Optional[float] = Field(None, ge=0.0, le=2.0, description="Temperature (0.0-2.0)")
    max_tokens: Optional[int] = Field(None, ge=1, description="Maximum tokens to generate")


class AIStreamPromptRequest(BaseModel):
    """Streaming prompt request (for future SSE implementation)"""
    model: str = Field(default="openai", description="AI model to use")
    prompt: str = Field(..., description="User prompt text")
    system_prompt: Optional[str] = Field(None, description="Optional system prompt")
    temperature: Optional[float] = Field(None, ge=0.0, le=2.0, description="Temperature (0.0-2.0)")
    max_tokens: Optional[int] = Field(None, ge=1, description="Maximum tokens to generate")



class ChattyBgRequest(BaseModel):
    session_id: str
    user_id: int

# =============================================================================
# CHATTY BACKGROUND TASK (DECOUPLED 30 MIN PROCESSOR)
# =============================================================================

@router.post("/chatty_bg")
def run_chatty_bg(req: ChattyBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting chatty_bg for session {req.session_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(CHATTY_BG_RUNNER), req.session_id, str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600 # 30 Minute strict limit
            )
            
            logger.info(f"Finished chatty_bg for session {req.session_id} (Exit Code: {result.returncode})")
            
            if result.returncode != 0:
                logger.error(f"chatty_bg stderr: {result.stderr}")
                
            if result.stdout:
                logger.debug(f"chatty_bg stdout: {result.stdout}")
                
        except subprocess.TimeoutExpired:
            logger.error(f"chatty_bg timed out after 3600s for session {req.session_id}")
        except Exception as e:
            logger.error(f"Exception in _run_task for chatty_bg: {e}")

    if not CHATTY_BG_RUNNER.exists():
        logger.error(f"chatty_bg_runner.php not found at {CHATTY_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="chatty_bg_runner.php not found")

    # Pass entirely to background to instantly unlock the PHP interface
    background_tasks.add_task(_run_task)
    return {"status": "queued", "session_id": req.session_id}


# =============================================================================
# WRISH BACKGROUND TASK (DECOUPLED 30 MIN PROCESSOR)
# =============================================================================

class WrishBgRequest(BaseModel):
    session_id: str
    user_id: int

def _reset_wrish_session(session_id: str, user_id: int):
    try:
        conn = get_db_connection()
        if conn:
            cursor = conn.cursor()
            cursor.execute(
                "UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = %s AND user_id = %s",
                (session_id, user_id)
            )
            cursor.close()
            logger.info(f"Reset is_generating lock for session {session_id}")
    except Exception as e:
        logger.error(f"Failed to reset is_generating for wrish session {session_id}: {e}")

@router.post("/wrish_bg")
def run_wrish_bg(req: WrishBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting wrish_bg for session {req.session_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(WRISH_BG_RUNNER), req.session_id, str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600 # 30 Minute strict limit
            )
            
            logger.info(f"Finished wrish_bg for session {req.session_id} (Exit Code: {result.returncode})")
            
            if result.returncode != 0:
                logger.error(f"wrish_bg stderr: {result.stderr}")
                _reset_wrish_session(req.session_id, req.user_id)
                
            if result.stdout:
                logger.debug(f"wrish_bg stdout: {result.stdout}")
                
        except subprocess.TimeoutExpired:
            logger.error(f"wrish_bg timed out after 3600s for session {req.session_id}")
            _reset_wrish_session(req.session_id, req.user_id)
        except Exception as e:
            logger.error(f"Exception in _run_task for wrish_bg: {e}")
            _reset_wrish_session(req.session_id, req.user_id)

    if not WRISH_BG_RUNNER.exists():
        logger.error(f"wrish_bg_runner.php not found at {WRISH_BG_RUNNER}")
        _reset_wrish_session(req.session_id, req.user_id)
        raise HTTPException(status_code=500, detail="wrish_bg_runner.php not found")

    # Pass entirely to background to instantly unlock the PHP interface
    background_tasks.add_task(_run_task)
    return {"status": "queued", "session_id": req.session_id}



# =============================================================================
# SPLASH BACKGROUND TASK (DECOUPLED 30 MIN PROCESSOR)
# =============================================================================

class SplashBgRequest(BaseModel):
    run_id: int
    user_id: int

@router.post("/splash_bg")
def run_splash_bg(req: SplashBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting splash_bg for run {req.run_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(SPLASH_BG_RUNNER), str(req.run_id), str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600 # 30 Minute strict limit
            )
            
            logger.info(f"Finished splash_bg for run {req.run_id} (Exit Code: {result.returncode})")
            
            if result.returncode != 0:
                logger.error(f"splash_bg stderr: {result.stderr}")
                
            if result.stdout:
                logger.debug(f"splash_bg stdout: {result.stdout}")
                
        except subprocess.TimeoutExpired:
            logger.error(f"splash_bg timed out after 3600s for run {req.run_id}")
        except Exception as e:
            logger.error(f"Exception in _run_task for splash_bg: {e}")

    if not SPLASH_BG_RUNNER.exists():
        logger.error(f"splash_bg_runner.php not found at {SPLASH_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="splash_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "run_id": req.run_id}


# =============================================================================
# SPLASHU BACKGROUND TASK (INTERACTIVE WRITERS ROOM)
# =============================================================================

class SplashuBgRequest(BaseModel):
    session_id: str
    user_id: int

@router.post("/splashu_bg")
def run_splashu_bg(req: SplashuBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting splashu_bg for session {req.session_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(SPLASHU_BG_RUNNER), req.session_id, str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600 # 30 Minute strict limit
            )
            
            logger.info(f"Finished splashu_bg for session {req.session_id} (Exit Code: {result.returncode})")
            
            if result.returncode != 0:
                logger.error(f"splashu_bg stderr: {result.stderr}")
                
            if result.stdout:
                logger.debug(f"splashu_bg stdout: {result.stdout}")
                
        except subprocess.TimeoutExpired:
            logger.error(f"splashu_bg timed out after 3600s for session {req.session_id}")
        except Exception as e:
            logger.error(f"Exception in _run_task for splashu_bg: {e}")

    if not SPLASHU_BG_RUNNER.exists():
        logger.error(f"splashu_bg_runner.php not found at {SPLASHU_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="splashu_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "session_id": req.session_id}





# =============================================================================
# SWARMISH BACKGROUND TASK (PARALLEL COORDINATOR & ITEM WORKER)
# =============================================================================

class SwarmishBgRequest(BaseModel):
    run_id: int
    user_id: int
    item_id: Optional[int] = None

@router.post("/swarmish_bg")
def run_swarmish_bg(req: SwarmishBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            target_desc = f"run {req.run_id}" + (f", item {req.item_id}" if req.item_id else "")
            logger.info(f"Starting swarmish_bg for {target_desc} (user {req.user_id})")
            cmd = ["php", str(SWARMISH_BG_RUNNER), str(req.run_id), str(req.user_id)]
            if req.item_id is not None and req.item_id > 0:
                cmd.append(str(req.item_id))
            result = subprocess.run(
                cmd,
                capture_output=True,
                text=True,
                timeout=3600
            )
            logger.info(f"Finished swarmish_bg for {target_desc} (Exit Code: {result.returncode})")
            if result.returncode != 0:
                logger.error(f"swarmish_bg stderr: {result.stderr}")
            if result.stdout:
                logger.debug(f"swarmish_bg stdout: {result.stdout}")
        except subprocess.TimeoutExpired:
            logger.error(f"swarmish_bg timed out after 3600s for run {req.run_id}")
        except Exception as e:
            logger.error(f"Exception in _run_task for swarmish_bg: {e}")

    if not SWARMISH_BG_RUNNER.exists():
        logger.error(f"swarmish_bg_runner.php not found at {SWARMISH_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="swarmish_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "run_id": req.run_id, "item_id": req.item_id}


# =============================================================================
# AGENTISH BACKGROUND TASK (BOUNDED AGENT WORKER)
# =============================================================================

class AgentishBgRequest(BaseModel):
    run_id: int
    user_id: int

@router.post("/agentish_bg")
def run_agentish_bg(req: AgentishBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting agentish_bg for run {req.run_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(AGENTISH_BG_RUNNER), str(req.run_id), str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600
            )
            logger.info(f"Finished agentish_bg for run {req.run_id} (Exit Code: {result.returncode})")
            if result.returncode != 0:
                logger.error(f"agentish_bg stderr: {result.stderr}")
            if result.stdout:
                logger.debug(f"agentish_bg stdout: {result.stdout}")
        except subprocess.TimeoutExpired:
            logger.error(f"agentish_bg timed out after 3600s for run {req.run_id}")
        except Exception as e:
            logger.error(f"Exception in _run_task for agentish_bg: {e}")

    if not AGENTISH_BG_RUNNER.exists():
        logger.error(f"agentish_bg_runner.php not found at {AGENTISH_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="agentish_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "run_id": req.run_id}



# =============================================================================
# SUPERFISH BACKGROUND TASK (SUPERVISOR RESCUE & QA AGENT)
# =============================================================================

class SuperfishBgRequest(BaseModel):
    incident_id: int
    user_id: int

@router.post("/superfish_bg")
def run_superfish_bg(req: SuperfishBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting superfish_bg for incident {req.incident_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(SUPERFISH_BG_RUNNER), str(req.incident_id), str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600
            )
            logger.info(f"Finished superfish_bg for incident {req.incident_id} (Exit Code: {result.returncode})")
            if result.returncode != 0:
                logger.error(f"superfish_bg stderr: {result.stderr}")
            if result.stdout:
                logger.debug(f"superfish_bg stdout: {result.stdout}")
        except subprocess.TimeoutExpired:
            logger.error(f"superfish_bg timed out after 3600s for incident {req.incident_id}")
        except Exception as e:
            logger.error(f"Exception in _run_task for superfish_bg: {e}")

    if not SUPERFISH_BG_RUNNER.exists():
        logger.error(f"superfish_bg_runner.php not found at {SUPERFISH_BG_RUNNER}")
        raise HTTPException(status_code=500, detail="superfish_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "incident_id": req.incident_id}


# =============================================================================
# ASYNC AI GENERAL BACKGROUND TASK (CONTINUITY REPAIR, ETC.)
# =============================================================================

class AsyncAiBgRequest(BaseModel):
    job_id: int
    user_id: int

def _fail_async_ai_job(job_id: int, user_id: int, err: str):
    try:
        conn = get_db_connection()
        if conn:
            cursor = conn.cursor()
            cursor.execute(
                "UPDATE async_ai_jobs SET status = 'failed', error_text = %s, finished_at = NOW() WHERE id = %s AND user_id = %s AND status IN ('pending', 'running')",
                (err[:2000], job_id, user_id)
            )
            cursor.close()
    except Exception as e:
        logger.error(f"Failed to mark async_ai_job {job_id} failed: {e}")

@router.post("/async_ai_bg")
def run_async_ai_bg(req: AsyncAiBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting async_ai_bg for job {req.job_id} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(ASYNC_AI_BG_RUNNER), str(req.job_id), str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=3600
            )
            logger.info(f"Finished async_ai_bg for job {req.job_id} (Exit Code: {result.returncode})")
            if result.returncode != 0:
                logger.error(f"async_ai_bg stderr: {result.stderr}")
                _fail_async_ai_job(req.job_id, req.user_id, result.stderr or f"Worker exited with code {result.returncode}")
            if result.stdout:
                logger.debug(f"async_ai_bg stdout: {result.stdout}")
        except subprocess.TimeoutExpired:
            logger.error(f"async_ai_bg timed out after 3600s for job {req.job_id}")
            _fail_async_ai_job(req.job_id, req.user_id, "Async AI worker timed out after 3600s")
        except Exception as e:
            logger.error(f"Exception in _run_task for async_ai_bg: {e}")
            _fail_async_ai_job(req.job_id, req.user_id, str(e))

    if not ASYNC_AI_BG_RUNNER.exists():
        logger.error(f"async_ai_bg_runner.php not found at {ASYNC_AI_BG_RUNNER}")
        _fail_async_ai_job(req.job_id, req.user_id, "async_ai_bg_runner.php not found")
        raise HTTPException(status_code=500, detail="async_ai_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "job_id": req.job_id}


# =============================================================================
# STUDIO TTS BACKGROUND TASK
# =============================================================================

class StudioTtsBgRequest(BaseModel):
    job_key: str
    user_id: int

def _fail_tts_job(job_key: str, err: str):
    try:
        safe_key = "".join(c for c in job_key if c in "0123456789abcdef")
        job_path = PROJECT_ROOT.parent / "temp" / "studio_tts" / f"job_{safe_key}.json"
        if job_path.exists():
            data = json.loads(job_path.read_text(encoding="utf-8"))
            if isinstance(data, dict) and data.get("status") == "running":
                data["status"] = "failed"
                data["error"] = str(err)[:500]
                job_path.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
    except Exception as ex:
        logger.error(f"Failed to mark tts job {job_key} failed: {ex}")

@router.post("/tts_bg")
def run_studio_tts_bg(req: StudioTtsBgRequest, background_tasks: BackgroundTasks):
    def _run_task():
        try:
            logger.info(f"Starting tts_bg for job {req.job_key} (user {req.user_id})")
            result = subprocess.run(
                ["php", str(STUDIO_TTS_BG_RUNNER), req.job_key, str(req.user_id)],
                capture_output=True,
                text=True,
                timeout=90
            )
            logger.info(f"Finished tts_bg for job {req.job_key} (Exit Code: {result.returncode})")
            if result.returncode != 0:
                err_msg = (result.stderr or result.stdout or f"TTS worker exited with code {result.returncode}").strip()
                logger.error(f"tts_bg failed: {err_msg}")
                _fail_tts_job(req.job_key, err_msg)
        except Exception as e:
            logger.error(f"Exception in _run_task for tts_bg: {e}")
            _fail_tts_job(req.job_key, str(e))

    if not STUDIO_TTS_BG_RUNNER.exists():
        logger.error(f"studio_tts_bg_runner.php not found at {STUDIO_TTS_BG_RUNNER}")
        _fail_tts_job(req.job_key, "studio_tts_bg_runner.php not found")
        raise HTTPException(status_code=500, detail="studio_tts_bg_runner.php not found")

    background_tasks.add_task(_run_task)
    return {"status": "queued", "job_key": req.job_key}


# =============================================================================
# HELPER FUNCTIONS
# =============================================================================

def _format_cmd_for_log(args: List[str]) -> str:
    """Return a safely-quoted string for logging."""
    return " ".join(shlex.quote(str(a)) for a in args)


def run_php_aiprovider(args: List[str], stdin_data: Optional[str] = None, timeout: int = 300) -> Dict[str, Any]:
    """
    Execute the PHP AIProvider runner with given arguments.
    
    Args:
        args: Command line arguments to pass to the PHP script
        stdin_data: Optional data to pipe to STDIN
        timeout: Timeout in seconds
        
    Returns:
        Dict with stdout, stderr, returncode, and command
    """
    try:
        # Build command: php <runner_script> <args>
        cmd = ["php", str(PHP_RUNNER)] + args
        
        display_cmd = _format_cmd_for_log(cmd)
        logger.info("Executing: %s", display_cmd)
        
        if stdin_data:
            logger.debug("STDIN data length: %d", len(stdin_data))
        
        result = subprocess.run(
            cmd,
            input=stdin_data,
            capture_output=True,
            text=True,
            timeout=timeout,
            check=False
        )
        
        stdout = (result.stdout or "").rstrip("\n")
        stderr = (result.stderr or "").rstrip("\n")
        
        if stdout:
            logger.debug("PHP stdout length: %d", len(stdout))
        if stderr:
            logger.info("PHP stderr: %s", stderr[:500])
        
        return {
            "stdout": stdout,
            "stderr": stderr,
            "returncode": result.returncode,
            "command": display_cmd
        }
        
    except subprocess.TimeoutExpired:
        logger.exception("Command timed out after %s seconds", timeout)
        return {
            "stdout": "",
            "stderr": f"Command timed out after {timeout} seconds",
            "returncode": -1,
            "command": _format_cmd_for_log(cmd)
        }
    except Exception as e:
        logger.exception("Error executing PHP AIProvider: %s", e)
        return {
            "stdout": "",
            "stderr": str(e),
            "returncode": -1,
            "command": _format_cmd_for_log(["php", str(PHP_RUNNER)] + args)
        }


def parse_php_response(result: Dict[str, Any]) -> str:
    """
    Parse PHP script response and extract AI content.
    
    Args:
        result: Result dict from run_php_aiprovider
        
    Returns:
        AI response content as string
        
    Raises:
        HTTPException: If the response indicates an error
    """
    if result["returncode"] != 0:
        error_msg = result["stderr"] or "Unknown error from PHP script"
        logger.error("PHP script error: %s", error_msg)
        raise HTTPException(
            status_code=500,
            detail={
                "error": error_msg,
                "command": result["command"],
                "stdout": result["stdout"][:1000] if result["stdout"] else None
            }
        )
    
    stdout = result["stdout"]
    if not stdout:
        raise HTTPException(
            status_code=500,
            detail={
                "error": "No response from AI provider",
                "command": result["command"],
                "stderr": result["stderr"]
            }
        )
    
    return stdout


# =============================================================================
# ENDPOINTS
# =============================================================================

@router.get("/models")
def list_models():
    """
    Get list of available AI models organized by provider.
    Returns the model catalog from AIProvider.php
    """
    try:
        result = run_php_aiprovider(["--list-models"])
        
        if result["returncode"] != 0:
            raise HTTPException(
                status_code=500,
                detail={
                    "error": result["stderr"],
                    "command": result["command"]
                }
            )
        
        # Parse JSON response from PHP
        try:
            models_data = json.loads(result["stdout"])
            return {
                "status": "success",
                "models": models_data,
                "command": result["command"]
            }
        except json.JSONDecodeError as e:
            logger.error("Failed to parse models JSON: %s", e)
            return {
                "status": "success",
                "models": result["stdout"],
                "command": result["command"],
                "note": "Raw response (JSON parse failed)"
            }
            
    except Exception as e:
        logger.exception("Error listing models: %s", e)
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/prompt")
def send_prompt(req: AIPromptRequest):
    """
    Send a simple prompt to an AI model.
    
    This is the basic endpoint for single-turn interactions.
    """
    try:
        args = ["--model", req.model]
        
        if req.system_prompt:
            args.extend(["--system", req.system_prompt])
        
        if req.temperature is not None:
            args.extend(["--temperature", str(req.temperature)])
        
        if req.max_tokens is not None:
            args.extend(["--max-tokens", str(req.max_tokens)])
        
        args.extend(["--user", req.prompt])
        
        result = run_php_aiprovider(args)
        response_text = parse_php_response(result)
        
        return {
            "status": "success",
            "model": req.model,
            "response": response_text,
            "command": result["command"]
        }
        
    except HTTPException:
        raise
    except Exception as e:
        logger.exception("Error sending prompt: %s", e)
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/messages")
def send_messages(req: AIMessageRequest):
    """
    Send a multi-turn conversation to an AI model.
    
    Supports full conversation history with system, user, and assistant messages.
    """
    try:
        args = ["--model", req.model]
        
        if req.temperature is not None:
            args.extend(["--temperature", str(req.temperature)])
        
        if req.max_tokens is not None:
            args.extend(["--max-tokens", str(req.max_tokens)])
        
        # Add messages flag to indicate we're passing JSON messages
        args.append("--messages")
        
        # Convert messages to JSON for STDIN
        messages_json = json.dumps([
            {"role": msg.role, "content": msg.content}
            for msg in req.messages
        ])
        
        result = run_php_aiprovider(args, stdin_data=messages_json)
        response_text = parse_php_response(result)
        
        return {
            "status": "success",
            "model": req.model,
            "response": response_text,
            "message_count": len(req.messages),
            "command": result["command"]
        }
        
    except HTTPException:
        raise
    except Exception as e:
        logger.exception("Error sending messages: %s", e)
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/pipe")
def pipe_with_context(req: AIPromptRequest):
    """
    Send a prompt with context piped from STDIN.
    
    This mimics the bash script behavior where you can pipe context:
    echo "context" | curl -X POST .../aiprovider/pipe -d '{"prompt":"analyze this"}'
    
    Note: In HTTP context, the "piped" content should be in the prompt itself.
    For true piping behavior, use the bash wrapper script.
    """
    try:
        args = ["--model", req.model]
        
        if req.system_prompt:
            args.extend(["--system", req.system_prompt])
        
        if req.temperature is not None:
            args.extend(["--temperature", str(req.temperature)])
        
        if req.max_tokens is not None:
            args.extend(["--max-tokens", str(req.max_tokens)])
        
        # The prompt is the instruction, stdin would be the context
        # In HTTP context, we combine them
        args.extend(["--user", req.prompt])
        
        result = run_php_aiprovider(args)
        response_text = parse_php_response(result)
        
        return {
            "status": "success",
            "model": req.model,
            "response": response_text,
            "command": result["command"],
            "note": "For true pipe behavior with context files, use the bash wrapper script"
        }
        
    except HTTPException:
        raise
    except Exception as e:
        logger.exception("Error in pipe endpoint: %s", e)
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/status")
def aiprovider_status():
    """
    Check AIProvider service status and available providers.
    """
    try:
        # Check if PHP runner exists
        runner_exists = PHP_RUNNER.exists()
        
        # Try to get models list as a health check
        models_result = None
        if runner_exists:
            try:
                result = run_php_aiprovider(["--list-models"], timeout=10)
                if result["returncode"] == 0:
                    models_result = "available"
                else:
                    models_result = f"error: {result['stderr'][:100]}"
            except Exception as e:
                models_result = f"exception: {str(e)[:100]}"
        
        return {
            "status": "operational" if runner_exists and models_result == "available" else "degraded",
            "message": "AIProvider service is configured and accessible" if runner_exists else "PHP runner not found",
            "php_runner": str(PHP_RUNNER),
            "runner_exists": runner_exists,
            "models_check": models_result,
            "endpoints": {
                "models": "GET /models - List available AI models",
                "prompt": "POST /prompt - Send simple prompt",
                "messages": "POST /messages - Send conversation messages",
                "pipe": "POST /pipe - Send prompt with piped context",
                "status": "GET /status - Service health check"
            },
            "supported_providers": [
                "Pollinations (free & seed models)",
                "Groq API",
                "Mistral API",
                "Google Gemini",
                "Cohere API",
                "Qwen/InternLM (local via zrok)"
            ]
        }
        
    except Exception as e:
        logger.exception("Error checking status: %s", e)
        return {
            "status": "error",
            "message": str(e),
            "php_runner": str(PHP_RUNNER)
        }


@router.get("/health")
def health_check():
    """Simple health check endpoint"""
    return {
        "status": "healthy",
        "service": "aiprovider",
        "php_runner": str(PHP_RUNNER),
        "runner_exists": PHP_RUNNER.exists()
    }
