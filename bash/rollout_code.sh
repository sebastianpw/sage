#!/bin/bash
# ─────────────────────────────────────────────────────────────────────────────
# bash/rollout_code.sh — Extract file contents from code dumps (supporting both
# Gemini/LLM markdown fenced blocks and plain PHP/recipe syntax dumps), back up
# existing files with progressive .bak suffixes, and apply the new content.
#
# Hardened for scheduler environments (cron, systemd, termux-job-scheduler,
# termux-boot, CI runners, PHP exec).
#
# Usage: ./bash/rollout_code.sh [--dry-run|--env-info] [dump-file] [project-root]
# Default dump-file: download/gemcode01.txt
# ─────────────────────────────────────────────────────────────────────────────

# ── 1. Early Environment Hardening (do this BEFORE re-exec and set -e) ───────
EXTRA_PATH="/data/data/com.termux/files/usr/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
export PATH="$EXTRA_PATH:${PATH:-}"

# 1a. HOME — try fallbacks if unset/empty/missing.
if [ -z "${HOME:-}" ] || [ ! -d "${HOME:-}" ]; then
    for cand in \
        "/data/data/com.termux/files/home" \
        "$(getent passwd "$(id -un 2>/dev/null || echo nobody)" 2>/dev/null | cut -d: -f6)" \
        "/root" \
        "/home/$(id -un 2>/dev/null || echo user)"
    do
        if [ -n "$cand" ] && [ -d "$cand" ]; then
            HOME="$cand"
            break
        fi
    done
fi
export HOME

# ── 2. Re-exec under bash if invoked as `sh script.sh` ─────────────────────
if [ -z "${BASH_VERSION:-}" ]; then
    BASH_BIN="$(command -v bash 2>/dev/null || echo "/data/data/com.termux/files/usr/bin/bash")"
    if [ -x "$BASH_BIN" ]; then
        exec "$BASH_BIN" "$0" "$@"
    else
        echo "[rollout_code] FATAL: bash shell not found in PATH or Termux prefix." >&2
        exit 3
    fi
fi

# ── 3. TMPDIR Hardening ───────────────────────────────────────────────────
TMPROOT=""
for d in "${TMPDIR:-}" "/data/data/com.termux/files/usr/tmp" "/tmp" "$HOME"; do
    if [ -n "$d" ] && [ -d "$d" ] && [ -w "$d" ]; then
        TMPROOT="$d"
        break
    fi
done
if [ -z "$TMPROOT" ]; then
    echo "[rollout_code] FATAL: no writable temp directory (TMPDIR, \$PREFIX/tmp, /tmp, \$HOME)"
    exit 2
fi
TMPDIR="$TMPROOT"
export TMPDIR

# Verify required tools exist
_missing=""
for _t in awk cat cp mkdir mktemp rm basename dirname date grep sed; do
    command -v "$_t" >/dev/null 2>&1 || _missing="$_missing $_t"
done
if [ -n "$_missing" ]; then
    echo "[rollout_code] FATAL: missing required tools:$_missing"
    echo "[rollout_code] PATH=$PATH"
    exit 3
fi
unset _missing _t

# ── 4. Logging Helper (STDOUT for Scheduler Log File + optional file) ──────
LOG_FILE="${ROLLOUT_LOG:-}"
log() {
    local ts
    ts="$(date '+%Y-%m-%d %H:%M:%S' 2>/dev/null || echo '-')"
    printf '[%s] %s\n' "$ts" "$*"
    [ -n "$LOG_FILE" ] && printf '[%s] %s\n' "$ts" "$*" >> "$LOG_FILE" 2>/dev/null || true
}

# ── 5. Arg Parsing ────────────────────────────────────────────────────────
DRY_RUN=0

show_env() {
    echo "=== rollout_code env info ==="
    echo "BASH_VERSION = ${BASH_VERSION:-<not bash>}"
    echo "HOME         = ${HOME:-<empty>}"
    echo "PATH         = ${PATH:-<empty>}"
    echo "TMPDIR       = ${TMPDIR:-<empty>}"
    echo "PWD          = $(pwd)"
    echo "UID          = $(id -u 2>/dev/null || echo '?')"
    echo "USER         = $(id -un 2>/dev/null || echo '?')"
    for t in awk cat cp mkdir mktemp rm basename dirname date grep php bash; do
        printf '%-10s = %s\n' "$t" "$(command -v "$t" 2>/dev/null || echo '<not found>')"
    done
}

while [ $# -gt 0 ]; do
    case "$1" in
        --dry-run)  DRY_RUN=1; shift ;;
        --env-info) show_env; exit 0 ;;
        -h|--help)
            cat <<'EOF'
Usage: rollout_code.sh [--dry-run|--env-info] [dump-file] [project-root]

  [dump-file]     Path to dump file (default: download/gemcode01.txt)
  [project-root]  Project root (default: resolved via load_root.sh, falling
                  back to parent of script dir, then $PWD)

  --dry-run       Show what would happen without modifying anything
  --env-info      Print the runtime environment (HOME, PATH, tool paths) and exit
  -h, --help      Show this help
EOF
            exit 0
            ;;
        --) shift; break ;;
        -*) log "FATAL: unknown option: $1"; exit 1 ;;
        *) break ;;
    esac
done

expand_tilde() {
    case "$1" in
        "~")    printf '%s' "$HOME" ;;
        "~/"*)  printf '%s/%s' "$HOME" "${1#\~/}" ;;
        *)      printf '%s' "$1" ;;
    esac
}

# ── 6. Resolve Project Root and Dump File ─────────────────────────────────
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" 2>/dev/null && pwd || pwd)"
SCRIPT_PARENT="$(dirname "$SCRIPT_DIR")"

# Source load_root.sh if present
if [ -f "$SCRIPT_DIR/load_root.sh" ]; then
    # shellcheck source=/dev/null
    source "$SCRIPT_DIR/load_root.sh"
fi

INPUT_FILE=""
if [ $# -ge 1 ]; then
    INPUT_FILE="$(expand_tilde "$1")"
    shift
fi

if [ $# -ge 1 ]; then
    PROJECT_ROOT="$(expand_tilde "$1")"
elif [ -z "${PROJECT_ROOT:-}" ]; then
    if [ -d "$SCRIPT_PARENT/public" ] || [ -d "$SCRIPT_PARENT/src" ] || [ -d "$SCRIPT_PARENT/bash" ]; then
        PROJECT_ROOT="$SCRIPT_PARENT"
    else
        PROJECT_ROOT="$(pwd)"
    fi
fi

if ! PROJECT_ROOT="$(cd "$PROJECT_ROOT" 2>/dev/null && pwd)"; then
    log "FATAL: cannot resolve project root: $PROJECT_ROOT"
    exit 1
fi

# Default dump file: download/gemcode01.txt
if [ -z "$INPUT_FILE" ]; then
    for cand in \
        "$PROJECT_ROOT/download/gemcode01.txt" \
        "$PROJECT_ROOT/Download/gemcode01.txt" \
        "$HOME/Download/gemcode01.txt" \
        "$HOME/download/gemcode01.txt"
    do
        if [ -f "$cand" ]; then
            INPUT_FILE="$cand"
            break
        fi
    done
    if [ -z "$INPUT_FILE" ]; then
        INPUT_FILE="$PROJECT_ROOT/download/gemcode01.txt"
    fi
fi

log "rollout_files starting"
log "  dump         = $INPUT_FILE"
log "  project-root = $PROJECT_ROOT"
log "  tmpdir       = $TMPDIR"
log "  dry-run      = $DRY_RUN"

if [ ! -f "$INPUT_FILE" ]; then
    log "Dump file not found: $INPUT_FILE (idle, nothing to do)"
    exit 0
fi
if [ ! -d "$PROJECT_ROOT" ]; then
    log "FATAL: project root not found: $PROJECT_ROOT"
    exit 1
fi

set -euo pipefail

# ── 7. Extraction Engine (Markdown Fences & Plain Code / Recipes) ─────────
WORK_DIR="$(mktemp -d)" || { log "FATAL: mktemp failed"; exit 2; }
trap 'rm -rf "$WORK_DIR"' EXIT
MANIFEST="$WORK_DIR/manifest"
: > "$MANIFEST"

HAS_FENCES=$(grep -c '^[[:space:]]*```' "$INPUT_FILE" 2>/dev/null || true)

if [ "$HAS_FENCES" -ge 2 ]; then
    # ── 7a. Markdown Fenced Parser (``` blocks) ───────────────────────────
    awk -v outdir="$WORK_DIR" -v manifest="$MANIFEST" '
    BEGIN { in_code=0; block=""; path=""; idx=0 }
    /^[[:space:]]*```/ {
        if (in_code) {
            if (path != "" && block != "") {
                idx++
                outfile = outdir "/extracted_" idx
                printf "%s", block > outfile
                close(outfile)
                printf "%s\t%s\n", path, outfile >> manifest
            }
            in_code=0; block=""; path=""
        } else {
            in_code=1; block=""
        }
        next
    }
    in_code {
        # If path was not above the fence, check the first line of code
        if (path == "" && block == "") {
            m = $0
            sub(/^[[:space:]]*(\/\/|#|\/\*)[[:space:]]*/, "", m)
            sub(/[[:space:]]*\*\/$/, "", m)
            gsub(/[`*:]/, "", m)
            gsub(/^[[:space:]]+|[[:space:]]+$/, "", m)
            if (m ~ /^[a-zA-Z0-9_.\/-]+\.[a-zA-Z0-9]{1,10}$/) {
                path = m
            }
        }
        block = block $0 "\n"
        next
    }
    /^[[:space:]]*$/ { next }
    /^#/ {
        if (match($0, /`[a-zA-Z0-9_.\/-]+\.[a-zA-Z0-9]{1,10}`/)) {
            m = substr($0, RSTART, RLENGTH)
            gsub(/`/, "", m)
            path = m
        } else if (match($0, /[a-zA-Z0-9_.\/-]+\.[a-zA-Z0-9]{1,10}/)) {
            m = substr($0, RSTART, RLENGTH)
            path = m
        } else {
            path = ""
        }
        next
    }
    ' "$INPUT_FILE"
else
    # ── 7b. Plain Syntax / Recipe Parser (no fences) ───────────────────────
    awk -v outdir="$WORK_DIR" -v manifest="$MANIFEST" '
    function save_file(p, b) {
        if (p != "" && b != "") {
            idx++
            outfile = outdir "/extracted_" idx
            printf "%s", b > outfile
            close(outfile)
            printf "%s\t%s\n", p, outfile >> manifest
        }
    }
    function check_path(line,   m) {
        if (line ~ /^==== NEXT:[[:space:]]*.+====$/) {
            m = line
            sub(/^==== NEXT:[[:space:]]*/, "", m)
            sub(/[[:space:]]*====$/, "", m)
            gsub(/^[[:space:]]+|[[:space:]]+$/, "", m)
            return m
        }
        # Matches comment lines like: // public/test.php or # bash/script.sh
        if (line ~ /^[[:space:]]*(\/\/|#|\/\*)[[:space:]]*[a-zA-Z0-9_.\/-]+\.[a-zA-Z0-9]{1,10}[[:space:]]*(\*\/)?$/) {
            m = line
            sub(/^[[:space:]]*(\/\/|#|\/\*)[[:space:]]*/, "", m)
            sub(/[[:space:]]*\*\/$/, "", m)
            gsub(/^[[:space:]]+|[[:space:]]+$/, "", m)
            if (m ~ /^Ingredients/ || m ~ /^To regenerate/ || m ~ /^-/) return ""
            return m
        }
        # Matches bare path on its own line: public/test.php
        if (line ~ /^[[:space:]]*[a-zA-Z0-9_.\/-]+\.[a-zA-Z0-9]{1,10}[[:space:]]*$/) {
            m = line
            gsub(/^[[:space:]]+|[[:space:]]+$/, "", m)
            return m
        }
        return ""
    }
    BEGIN { curr_path=""; block=""; idx=0 }
    /^--- (START|END) OF FILE/ { next }
    /^# To regenerate/ { next }
    /^# Ingredients/ { next }
    /^# - / { next }
    /^# -{10,}/ { next }
    {
        detected = check_path($0)
        if (detected != "") {
            if (curr_path == "" && block != "") {
                # Pre-code like <?php preceded the path comment
                curr_path = detected
                block = block $0 "\n"
                next
            } else if (curr_path != "") {
                # Multi-file plain dump: check if previous file ended with <?php meant for the new file
                pre = ""
                if (block ~ /\n<\?php[[:space:]]*\n$/) {
                    sub(/<\?php[[:space:]]*\n$/, "", block)
                    pre = "<?php\n"
                }
                save_file(curr_path, block)
                curr_path = detected
                block = pre $0 "\n"
                next
            } else {
                curr_path = detected
                next
            }
        }
        block = block $0 "\n"
    }
    END {
        if (curr_path != "" && block != "") {
            save_file(curr_path, block)
        }
    }
    ' "$INPUT_FILE"
fi

if [ ! -s "$MANIFEST" ]; then
    log "FATAL: no file blocks found in $INPUT_FILE"
    exit 1
fi

# ── 8. Apply Each File (Backup + Write + Lint) ────────────────────────────
processed=0; backed_up=0; skipped=0

while IFS=$'\t' read -r rel_path extracted; do
    [ -z "$rel_path" ] && continue

    if [[ "$rel_path" =~ (^|/)\.\.(/|$) ]]; then
        log "  SKIP (path traversal): $rel_path"
        skipped=$((skipped+1)); continue
    fi

    rel_path="${rel_path#/}"
    target="$PROJECT_ROOT/$rel_path"
    target_dir="$(dirname "$target")"

    # Pre-write PHP lint so a broken dump cannot corrupt an existing file
    if [[ "$rel_path" == *.php ]] && command -v php >/dev/null 2>&1; then
        if ! php -l "$extracted" >/dev/null 2>&1; then
            log "  SKIP (php -l failed): $rel_path"
            php -l "$extracted" 2>&1 | sed 's/^/    /' || true
            skipped=$((skipped+1)); continue
        fi
    fi

    if [ "$DRY_RUN" -eq 1 ]; then
        if [ -f "$target" ]; then
            log "  [dry-run] would back up + overwrite: $rel_path"
        else
            log "  [dry-run] would create: $rel_path"
        fi
        processed=$((processed+1)); continue
    fi

    mkdir -p "$target_dir"

    if [ -f "$target" ]; then
        backup="${target}.bak"
        while [ -e "$backup" ]; do backup="${backup}.bak"; done
        if ! cp -p "$target" "$backup"; then
            log "  ERROR: backup failed for $rel_path"
            skipped=$((skipped+1)); continue
        fi
        log "  backed up: $rel_path -> $(basename "$backup")"
        backed_up=$((backed_up+1))
    fi

    if ! cat "$extracted" > "$target"; then
        log "  ERROR: write failed for $rel_path"
        skipped=$((skipped+1)); continue
    fi

    if [[ "$rel_path" == *.sh ]]; then
        chmod +x "$target" 2>/dev/null || true
    fi

    log "  wrote: $rel_path"
    processed=$((processed+1))
done < "$MANIFEST"

if [ "$DRY_RUN" -eq 1 ]; then
    log "done (dry-run): $processed would be processed, $skipped skipped"
else
    log "done: $processed processed, $backed_up backed up, $skipped skipped"
fi
