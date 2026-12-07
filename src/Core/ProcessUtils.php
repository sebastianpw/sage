<?php
namespace App\Core;

class ProcessUtils
{
    /**
     * Gracefully terminate a process (SIGTERM first, then SIGKILL if still alive).
     */
    public static function killPidGraceful(int $pid): bool
    {
        if ($pid <= 0) return false;
        if (!file_exists("/proc/{$pid}")) return false;

        // 1. Send SIGTERM (15)
        if (function_exists('posix_kill')) {
            @posix_kill($pid, 15);
        } else {
            @exec("kill -15 " . escapeshellarg($pid) . " 2>/dev/null");
        }

        // Wait up to 250ms for clean termination
        usleep(250000);

        // 2. If still alive in /proc, send SIGKILL (9)
        if (file_exists("/proc/{$pid}")) {
            if (function_exists('posix_kill')) {
                @posix_kill($pid, 9);
            } else {
                @exec("kill -9 " . escapeshellarg($pid) . " 2>/dev/null");
            }
        }
        return true;
    }

    /**
     * Kill process referenced by a PID file and delete the PID file.
     */
    public static function killPidFile(string $pidFilePath): bool
    {
        if (!is_file($pidFilePath)) return false;
        $pid = (int)trim((string)@file_get_contents($pidFilePath));
        @unlink($pidFilePath);
        return ($pid > 0) ? self::killPidGraceful($pid) : false;
    }
}