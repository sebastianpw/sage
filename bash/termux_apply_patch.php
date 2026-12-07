<?php
// Ensure strict error reporting for the patch environment
ini_set('display_errors', '1');
error_reporting(E_ALL);

echo "🤖 Termux Intelligent Multi-Patch Engine Active...\n";

$cliArgs = $argv ?? $GLOBALS['argv'] ?? [];
$isRollback = in_array('--rollback', $cliArgs, true)
    || in_array('-r', $cliArgs, true)
    || in_array('rollback', $cliArgs, true);

if ($isRollback) {
    echo "⏪ ROLLBACK MODE ACTIVE — restoring latest rolling backups for clipboard targets...\n";
}

// 1. Fetch Clipboard Content via Termux API
$clipboard = shell_exec('termux-clipboard-get');
if (empty($clipboard)) {
    echo "❌ Error: Clipboard is empty or Termux API failed.\n";
    exit(1);
}

// 2. Parse Multi-File Payload
$normalizedClipboard = str_replace("\r\n", "\n", $clipboard);
preg_match_all('/===\s*FILE:\s*([^\s=]+)\s*===/', $normalizedClipboard, $matches, PREG_OFFSET_CAPTURE);

if (empty($matches[1])) {
    echo "⚠️ No multi-file block delimiters found. Falling back to single-file layout.\n";
    $lines = explode("\n", $normalizedClipboard);
    $targetFile = trim(array_shift($lines));
    $patchCode = implode("\n", $lines);
    $payloads = [$targetFile => $patchCode];
} else {
    $payloads = [];
    $count = count($matches[0]);
    echo "📦 Detected " . $count . " file patch block(s) in clipboard.\n";
    
    for ($i = 0; $i < $count; $i++) {
        $filePath = trim($matches[1][$i][0]);
        $startPos = $matches[0][$i][1] + strlen($matches[0][$i][0]);
        $endPos = ($i + 1 < $count) ? $matches[0][$i + 1][1] : strlen($normalizedClipboard);
        $blockCode = trim(substr($normalizedClipboard, $startPos, $endPos - $startPos));
        $payloads[$filePath] = $blockCode;
    }
}

// 3. Process Each File Payload
foreach ($payloads as $targetFile => $patchCode) {
    echo "\n----------------------------------------\n";
    echo "📁 Target: $targetFile\n";
    echo "----------------------------------------\n";
    
    if (empty($targetFile)) {
        echo "❌ Error: Extracted file path is empty. Skipping block.\n";
        continue;
    }

    if ($isRollback) {
        $latestBackup = null;
        $candidate = $targetFile . '.befai.bak';
        while (file_exists($candidate)) {
            $latestBackup = $candidate;
            $candidate .= '.bak';
        }

        if ($latestBackup === null) {
            echo "⚠️ No rolling backup (*.befai.bak) found for '$targetFile'. Skipping.\n";
            continue;
        }

        if (!copy($latestBackup, $targetFile)) {
            echo "❌ Error: Failed to restore '$targetFile' from '$latestBackup'.\n";
            continue;
        }

        @unlink($latestBackup);
        echo "↩️ Restored '$targetFile' from: $latestBackup (backup popped from stack)\n";

        if (pathinfo($targetFile, PATHINFO_EXTENSION) === 'php') {
            $restoredCode = file_get_contents($targetFile);
            if (lintPhpCode($restoredCode, "Restored File ($targetFile)", false)) {
                echo "✅ Success: Restored file compiles cleanly.\n";
            } else {
                echo "⚠️ Warning: Restored file failed php -l syntax check.\n";
            }
        }
        continue;
    }

    // A. Pre-Lint the Patch script itself
    if (!lintPhpCode($patchCode, "Patch Code Syntax", true)) {
        echo "❌ Aborting patch processing for this block due to syntax errors.\n";
        continue;
    }

    $fileExists = file_exists($targetFile);

    // B. Handle Rolling Backups (Only for updates)
    if ($fileExists) {
        $backupFile = $targetFile . '.befai.bak';
        while (file_exists($backupFile)) {
            $backupFile .= '.bak';
        }
        if (!copy($targetFile, $backupFile)) {
            echo "❌ Error: Failed to create backup '$backupFile'. Skipping file.\n";
            continue;
        }
        echo "💾 Rolling backup successfully saved to: $backupFile\n";
    } else {
        echo "✨ Target file does not exist yet. Running in CREATION mode.\n";
        $dir = dirname($targetFile);
        if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
            echo "❌ Error: Failed to create directory structure: $dir/\n";
            continue;
        }
    }

    // C. Smart Execution Strategy Selection
    try {
        $GLOBALS['targetFile'] = $targetFile;
        $initialContent = $fileExists ? file_get_contents($targetFile) : '';
        $initialMtime = $fileExists ? filemtime($targetFile) : 0;

        // Check if the block is raw file contents rather than an active modification script
        $isRawFile = (bool)preg_match('/^<\?(php)?/i', trim($patchCode)) || (bool)preg_match('/^\s*<!DOCTYPE/i', trim($patchCode));
        
        if ($isRawFile) {
            echo "📝 Smart routing: Writing raw source block directly onto disk...\n";
            file_put_contents($targetFile, $patchCode);
        } else {
            echo "⚡ Smart routing: Executing patch script logic via runtime engine...\n";
            $cleanCode = preg_replace('/^<\?(php)?/i', '', trim($patchCode));
            $cleanCode = preg_replace('/\?>$/', '', $cleanCode);
            eval($cleanCode);
        }
        
        // D. Post-Execution Verifications
        if (!file_exists($targetFile)) {
            echo "⚠️ Post-Check: Target file was not found on disk.\n";
            continue;
        }

        $finalContent = file_get_contents($targetFile);
        $finalMtime = filemtime($targetFile);

        if ($initialContent === $finalContent && $initialMtime === $finalMtime) {
            echo "⚠️ Warning: The patch completed but file contents did not change.\n";
        } else {
            echo "🎯 Changes successfully committed onto disk.\n";
        }

        // Verification Rule 2: Post-Lint the actual targeted system file
        if (pathinfo($targetFile, PATHINFO_EXTENSION) === 'php') {
            if (lintPhpCode($finalContent, "Target System File ($targetFile)", false)) {
                echo "✅ Success: Patched file compiles cleanly without errors.\n";
            } else {
                echo "❌ CRITICAL: The applied changes broke the compilation of '$targetFile'!\n";
                if ($fileExists) {
                    echo "🔄 Reverting from local session backup state...\n";
                    copy($backupFile, $targetFile);
                    echo "↩️ Reverted successfully. Target file restored to original safety.\n";
                }
            }
        }

    } catch (Throwable $e) {
        echo "❌ Critical Runtime Error during patch operation:\n";
        echo "   Message: " . $e->getMessage() . "\n";
        if ($fileExists && isset($backupFile) && file_exists($backupFile)) {
            echo "🔄 Exception triggered rollback. Restoring file from $backupFile...\n";
            copy($backupFile, $targetFile);
        }
    }
}

echo "\n🏁 Multi-Patch process completed.\n";

function lintPhpCode($code, $contextLabel, $isMetaPatchScript = false) {
    if (!$isMetaPatchScript && preg_match('/^\s*<!DOCTYPE/i', $code)) {
        return true;
    }

    // If it's patch utility code (not raw code) and missing opening tag, force it for the isolated linter process
    $needsTag = $isMetaPatchScript && !preg_match('/^<\?/i', trim($code)) && !preg_match('/^\s*<!DOCTYPE/i', trim($code));
    
    $descriptors = [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]];
    $process = proc_open('php -l', $descriptors, $pipes);
    
    if (is_resource($process)) {
        if ($needsTag) {
            $code = "<?php\n" . $code;
        }
        fwrite($pipes[0], $code);
        fclose($pipes[0]);
        
        $stdout = trim(stream_get_contents($pipes[1]));
        $stderr = trim(stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        
        return proc_close($process) === 0;
    }
    return false;
}

