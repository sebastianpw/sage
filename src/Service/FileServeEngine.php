<?php
// src/Service/FileServeEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// Global File Download & On-The-Fly Delivery Service for Chatty.
// Never writes extra files to disk and never deletes persisted module files.
// Uses SpwBase::getContentDirs() / getContentDirRels() so tenant/project
// folders (e.g. public/frames_<project>, public/media_<project>) and Termux
// symlinks resolve dynamically instead of relying on hardcoded directory names.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class FileServeEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private string $publicRoot;

    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'sh', 'py', 'env', 'sql', 'key', 'pem', 'htaccess', 'htpasswd',
    ];

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();

        $rawProj = $spw->getProjectPath() ?: dirname(__DIR__, 2);
        $this->projectRoot = realpath($rawProj) ?: rtrim($rawProj, '/');

        $rawPub = (string)($spw->getPublicPath() ?: ($this->projectRoot . '/public'));
        $this->publicRoot = realpath($rawPub) ?: realpath($this->projectRoot . '/public') ?: rtrim($rawPub, '/');
    }

    private function guessMimeByExt(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return match ($ext) {
            'pdf'  => 'application/pdf',
            'zip'  => 'application/zip',
            'mp4'  => 'video/mp4',
            'webm' => 'video/webm',
            'mov'  => 'video/quicktime',
            'wav'  => 'audio/wav',
            'mp3'  => 'audio/mpeg',
            'ogg'  => 'audio/ogg',
            'jpg', 'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'md', 'markdown' => 'text/markdown; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'csv'  => 'text/csv; charset=utf-8',
            'txt', 'log' => 'text/plain; charset=utf-8',
            default => 'application/octet-stream',
        };
    }

    /**
     * Resolve and validate a persisted file across configured content roots
     * (from SpwBase) and safe export directories.
     */
    public function resolvePersistedFile(string $rawPath): array
    {
        $rawPath = trim($rawPath);
        if ($rawPath === '') {
            throw new Exception('File path is required.');
        }

        $pathOnly = parse_url($rawPath, PHP_URL_PATH) ?? $rawPath;
        $clean = ltrim(str_replace(["\0", "\\"], ['', '/'], trim($pathOnly)), '/');

        if (preg_match('#(^|/)\.\.(/|$)#', $clean)) {
            throw new Exception("Path traversal ('..') is not allowed.");
        }

        $noPublic = preg_replace('#^public/#', '', $clean);

        $contentDirs    = method_exists($this->spw, 'getContentDirs') ? $this->spw->getContentDirs() : [];
        $contentDirRels = method_exists($this->spw, 'getContentDirRels') ? $this->spw->getContentDirRels() : [];

        // Ensure frames root is always represented even if getContentDirs() is unavailable
        if (empty($contentDirs['frames']) && method_exists($this->spw, 'getFramesDir')) {
            $fDir = $this->spw->getFramesDir();
            if ($fDir) {
                $contentDirs['frames'] = $fDir;
                $contentDirRels['frames'] = method_exists($this->spw, 'getFramesDirRel')
                    ? $this->spw->getFramesDirRel()
                    : 'frames';
            }
        }

        $candidates = [
            $rawPath,
            $this->projectRoot . '/' . $clean,
            $this->projectRoot . '/' . $noPublic,
            $this->projectRoot . '/public/' . $clean,
            $this->projectRoot . '/public/' . $noPublic,
            $this->publicRoot . '/' . $clean,
            $this->publicRoot . '/' . $noPublic,
            $this->publicRoot . '/media/' . $noPublic,
            $this->publicRoot . '/frames/' . $noPublic,
            $this->publicRoot . '/audios/' . $noPublic,
            $this->publicRoot . '/videos/' . $noPublic,
        ];

        // Configured content roots from SpwBase (e.g. frames_<project>, media_<project>, ...)
        foreach ($contentDirs as $key => $absDir) {
            $absTrim = rtrim((string)$absDir, '/');
            if ($absTrim === '') continue;
            $relDir = trim((string)($contentDirRels[$key] ?? $key), '/');

            $candidates[] = $absTrim . '/' . $noPublic;
            if ($relDir !== '' && preg_match('#(?:^|/)' . preg_quote($relDir, '#') . '/(.+)#', $clean, $m)) {
                $candidates[] = $absTrim . '/' . $m[1];
            }
            if ($key !== '' && preg_match('#(?:^|/)' . preg_quote((string)$key, '#') . '/(.+)#', $clean, $m)) {
                $candidates[] = $absTrim . '/' . $m[1];
            }
        }

        // Self-healing matchers for subpath fragments (including legacy sliced paths)
        if (preg_match('#(?:^|/)magazines/(.+)#', $clean, $m)) {
            if (!empty($contentDirs['media'])) {
                $candidates[] = rtrim($contentDirs['media'], '/') . '/magazines/' . $m[1];
            }
            $candidates[] = $this->publicRoot . '/media/magazines/' . $m[1];
            $candidates[] = $this->projectRoot . '/public/media/magazines/' . $m[1];
        }
        if (preg_match('#(?:^|/)media/(.+)#', $clean, $m)) {
            $candidates[] = $this->publicRoot . '/media/' . $m[1];
            $candidates[] = $this->projectRoot . '/public/media/' . $m[1];
        }
        if (preg_match('#(?:^|/)frames/(.+)#', $clean, $m)) {
            $candidates[] = $this->publicRoot . '/frames/' . $m[1];
            $candidates[] = $this->projectRoot . '/public/frames/' . $m[1];
        }
        if (preg_match('#(?:^|/)audios/(.+)#', $clean, $m)) {
            $candidates[] = $this->publicRoot . '/audios/' . $m[1];
            $candidates[] = $this->projectRoot . '/public/audios/' . $m[1];
        }
        if (preg_match('#(?:^|/)videos/(.+)#', $clean, $m)) {
            $candidates[] = $this->publicRoot . '/videos/' . $m[1];
            $candidates[] = $this->projectRoot . '/public/videos/' . $m[1];
        }
        if (preg_match('#(?:^|/)temp/(.+)#', $clean, $m)) {
            $candidates[] = $this->projectRoot . '/temp/' . $m[1];
        }
        if (preg_match('#(?:^|/)content_hub/(.+)#', $clean, $m)) {
            $candidates[] = $this->publicRoot . '/content_hub/' . $m[1];
            $candidates[] = $this->projectRoot . '/public/content_hub/' . $m[1];
        }

        $real = false;
        foreach (array_unique($candidates) as $cand) {
            if ($cand === '' || !is_string($cand)) continue;
            $r = realpath($cand);
            if ($r !== false && is_file($r) && is_readable($r)) {
                $real = $r;
                break;
            }
        }

        if ($real === false) {
            throw new Exception("File not found on storage: {$rawPath}");
        }

        $realProj = realpath($this->projectRoot) ?: $this->projectRoot;
        $realPub  = realpath($this->publicRoot) ?: $this->publicRoot;

        // Canonical mount map: configured SpwBase roots first, then standard fallbacks
        $allowedMounts = [];
        foreach ($contentDirs as $key => $absDir) {
            $relKey = trim((string)($contentDirRels[$key] ?? $key), '/');
            $resolvedAbs = realpath(rtrim((string)$absDir, '/'));
            if ($relKey !== '' && $resolvedAbs) {
                $allowedMounts[$relKey] = $resolvedAbs;
            }
        }

        $defaultMounts = [
            'media'             => realpath($realPub . '/media'),
            'frames'            => realpath($realPub . '/frames'),
            'audios'            => realpath($realPub . '/audios'),
            'videos'            => realpath($realPub . '/videos'),
            'content_hub/posts' => realpath($realPub . '/content_hub/posts'),
            'temp'              => realpath($realProj . '/temp'),
            'services_data'     => realpath($realProj . '/services_data'),
        ];
        foreach ($defaultMounts as $k => $v) {
            if ($v && !isset($allowedMounts[$k])) {
                $allowedMounts[$k] = $v;
            }
        }

        $relPath = null;
        foreach ($allowedMounts as $mountName => $prefix) {
            if (!$prefix) continue;
            if ($real === $prefix) {
                $relPath = $mountName;
                break;
            }
            if (str_starts_with($real, $prefix . '/')) {
                $sub = ltrim(substr($real, strlen($prefix)), '/');
                $relPath = $mountName . '/' . $sub;
                break;
            }
        }

        if ($relPath === null) {
            throw new Exception("Access denied: '{$rawPath}' is outside allowed downloadable media/export directories.");
        }

        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        if (in_array($ext, self::BLOCKED_EXTENSIONS, true) || str_starts_with(basename($real), '.')) {
            throw new Exception("File type '.{$ext}' cannot be served via download tool.");
        }

        $filename = basename($real);

        return [
            'abs_path' => $real,
            'rel_path' => $relPath,
            'filename' => $filename,
            'mime' => $this->guessMimeByExt($filename),
            'size_bytes' => (int)filesize($real),
        ];
    }

    public function prepareDownload(
        string $sourceType = 'auto',
        ?string $path = null,
        ?int $docId = null,
        ?int $frameId = null,
        ?int $videoId = null,
        ?string $markdownText = null,
        ?string $content = null,
        ?string $filename = null,
        ?string $title = null,
        string $pageSize = 'A4',
        string $orientation = 'portrait',
        string $fontFamily = 'Helvetica',
        int $fontSize = 12,
        ?string $label = null
    ): array {
        $type = strtolower(trim($sourceType));
        if ($type === '' || $type === 'auto') {
            if ($path !== null && trim($path) !== '') {
                $type = 'file_path';
            } elseif ($frameId !== null && $frameId > 0) {
                $type = 'frame';
            } elseif ($videoId !== null && $videoId > 0) {
                $type = 'video';
            } elseif ($docId !== null && $docId > 0) {
                $type = 'md_pdf';
            } elseif ($markdownText !== null && trim($markdownText) !== '') {
                $type = 'raw_pdf';
            } elseif ($content !== null && $content !== '') {
                $type = 'raw_text';
            } else {
                throw new Exception('Provide path, doc_id, frame_id, video_id, markdown_text, or content.');
            }
        }

        if ($type === 'file_path') {
            $info = $this->resolvePersistedFile((string)$path);
            $url = '/chatty_download.php?' . http_build_query([
                'mode' => 'file',
                'path' => $info['rel_path'],
            ]);
            return [
                'ok' => true,
                'message' => "Download ready for {$info['filename']}",
                'download_item' => [
                    'label' => $label ?: $info['filename'],
                    'filename' => $info['filename'],
                    'mime' => $info['mime'],
                    'size_bytes' => $info['size_bytes'],
                    'persisted' => true,
                    'url' => $url,
                ],
            ];
        }

        if ($type === 'frame') {
            if (!$frameId) throw new Exception('frame_id is required.');
            $stmt = $this->pdo->prepare("SELECT id, name, filename FROM frames WHERE id = ?");
            $stmt->execute([$frameId]);
            $fr = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$fr || empty($fr['filename'])) {
                throw new Exception("Frame #{$frameId} not found.");
            }
            $info = $this->resolvePersistedFile((string)$fr['filename']);
            $url = '/chatty_download.php?' . http_build_query([
                'mode' => 'file',
                'path' => $info['rel_path'],
            ]);
            return [
                'ok' => true,
                'message' => "Frame #{$frameId} download ready: {$info['filename']}",
                'download_item' => [
                    'label' => $label ?: ($fr['name'] ?: "Frame #{$frameId}"),
                    'filename' => $info['filename'],
                    'mime' => $info['mime'],
                    'size_bytes' => $info['size_bytes'],
                    'persisted' => true,
                    'url' => $url,
                ],
            ];
        }

        if ($type === 'video') {
            if (!$videoId) throw new Exception('video_id is required.');
            $stmt = $this->pdo->prepare("SELECT id, name, url FROM videos WHERE id = ?");
            $stmt->execute([$videoId]);
            $vid = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$vid || empty($vid['url'])) {
                throw new Exception("Video #{$videoId} not found.");
            }
            $info = $this->resolvePersistedFile((string)$vid['url']);
            $url = '/chatty_download.php?' . http_build_query([
                'mode' => 'file',
                'path' => $info['rel_path'],
            ]);
            return [
                'ok' => true,
                'message' => "Video #{$videoId} download ready: {$info['filename']}",
                'download_item' => [
                    'label' => $label ?: ($vid['name'] ?: "Video #{$videoId}"),
                    'filename' => $info['filename'],
                    'mime' => $info['mime'],
                    'size_bytes' => $info['size_bytes'],
                    'persisted' => true,
                    'url' => $url,
                ],
            ];
        }

        if ($type === 'doc_audio') {
            if (!$docId) throw new Exception('doc_id is required for doc_audio.');
            $stmt = $this->pdo->prepare("
                SELECT a.id, a.filename
                FROM audios a
                JOIN audios_2_documentations m ON a.id = m.from_id
                WHERE m.to_id = ?
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT 1
            ");
            $stmt->execute([$docId]);
            $aud = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$aud || empty($aud['filename'])) {
                throw new Exception("No generated audio found for Markdown doc #{$docId}.");
            }
            $info = $this->resolvePersistedFile((string)$aud['filename']);
            $url = '/chatty_download.php?' . http_build_query([
                'mode' => 'file',
                'path' => $info['rel_path'],
            ]);
            return [
                'ok' => true,
                'message' => "Audio download ready for doc #{$docId}: {$info['filename']}",
                'download_item' => [
                    'label' => $label ?: $info['filename'],
                    'filename' => $info['filename'],
                    'mime' => $info['mime'],
                    'size_bytes' => $info['size_bytes'],
                    'persisted' => true,
                    'url' => $url,
                ],
            ];
        }

        if ($type === 'md_pdf') {
            if (!$docId) throw new Exception('doc_id is required for md_pdf.');
            $stmt = $this->pdo->prepare("SELECT id, name FROM documentations WHERE id = ? AND is_active = 1");
            $stmt->execute([$docId]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$doc) {
                throw new Exception("Markdown document #{$docId} not found.");
            }
            $docTitle = $title ?: (string)$doc['name'];
            $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', trim($docTitle)) ?: "doc_{$docId}";
            $outName = trim($safeBase, '_') . '.pdf';
            $url = '/chatty_download.php?' . http_build_query([
                'mode' => 'md_pdf',
                'doc_id' => $docId,
                'page_size' => $pageSize ?: 'A4',
                'orientation' => $orientation ?: 'portrait',
                'font_family' => $fontFamily ?: 'Helvetica',
                'font_size' => max(6, min(72, $fontSize)),
                'title' => $docTitle,
            ]);
            return [
                'ok' => true,
                'message' => "On-the-fly PDF download ready for '{$docTitle}' (not persisted to disk).",
                'download_item' => [
                    'label' => $label ?: "{$docTitle} (PDF)",
                    'filename' => $outName,
                    'mime' => 'application/pdf',
                    'size_bytes' => null,
                    'persisted' => false,
                    'url' => $url,
                ],
            ];
        }

        if ($type === 'md_raw') {
            if (!$docId) throw new Exception('doc_id is required for md_raw.');
            $stmt = $this->pdo->prepare("SELECT id, name FROM documentations WHERE id = ? AND is_active = 1");
            $stmt->execute([$docId]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$doc) {
                throw new Exception("Markdown document #{$docId} not found.");
            }
            $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', strtolower((string)$doc['name'])) ?: "doc_{$docId}";
            $outName = trim($safeBase, '_') . '.md';
            $url = '/chatty_download.php?' . http_build_query([
                'mode' => 'md_raw',
                'doc_id' => $docId,
            ]);
            return [
                'ok' => true,
                'message' => "On-the-fly Markdown download ready: {$outName}",
                'download_item' => [
                    'label' => $label ?: $doc['name'],
                    'filename' => $outName,
                    'mime' => 'text/markdown; charset=utf-8',
                    'size_bytes' => null,
                    'persisted' => false,
                    'url' => $url,
                ],
            ];
        }

        if ($type === 'raw_pdf') {
            if ($markdownText === null || trim($markdownText) === '') {
                throw new Exception('markdown_text is required for raw_pdf.');
            }
            $docTitle = trim((string)($title ?: 'Document'));
            $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $docTitle) ?: 'document';
            $outName = $filename ?: (trim($safeBase, '_') . '.pdf');
            return [
                'ok' => true,
                'message' => "On-the-fly PDF download ready: {$outName} (not persisted to disk).",
                'download_item' => [
                    'label' => $label ?: "{$docTitle} (PDF)",
                    'filename' => $outName,
                    'mime' => 'application/pdf',
                    'size_bytes' => null,
                    'persisted' => false,
                    'post_payload' => [
                        'mode' => 'md_pdf',
                        'markdown_text' => $markdownText,
                        'page_size' => $pageSize ?: 'A4',
                        'orientation' => $orientation ?: 'portrait',
                        'font_family' => $fontFamily ?: 'Helvetica',
                        'font_size' => max(6, min(72, $fontSize)),
                        'title' => $docTitle,
                    ],
                ],
            ];
        }

        if ($type === 'raw_text') {
            $bodyText = (string)($content ?? $markdownText ?? '');
            if ($bodyText === '') {
                throw new Exception('content is required for raw_text.');
            }
            $outName = basename(trim((string)($filename ?: 'output.txt')));
            if ($outName === '' || str_ends_with(strtolower($outName), '.php')) {
                $outName = 'output.txt';
            }
            return [
                'ok' => true,
                'message' => "On-the-fly file download ready: {$outName} (not persisted to disk).",
                'download_item' => [
                    'label' => $label ?: $outName,
                    'filename' => $outName,
                    'mime' => $this->guessMimeByExt($outName),
                    'size_bytes' => strlen($bodyText),
                    'persisted' => false,
                    'post_payload' => [
                        'mode' => 'raw_text',
                        'content' => $bodyText,
                        'filename' => $outName,
                    ],
                ],
            ];
        }

        throw new Exception("Unknown source_type '{$sourceType}'.");
    }
}
