<?php
// public/chatty_download.php
// Authenticated file & on-the-fly document download streamer for Chatty.
// Never writes extra files to disk and never deletes persisted module files.

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/FileServeEngine.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unauthorized';
    exit;
}

global $spw;
$pdo = $spw->getPDO();
$serveEngine = new \App\Service\FileServeEngine();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$rawInput = null;
if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    if ($rawBody) {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            $rawInput = $decoded;
        }
    }
}

$in = $rawInput ?: $_REQUEST;
$mode = strtolower(trim((string)($in['mode'] ?? 'file')));

function sendDownloadHeaders(string $mime, string $filename, ?int $contentLength = null): void
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $safeAscii = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'download';
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $safeAscii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    if ($contentLength !== null && $contentLength >= 0) {
        header('Content-Length: ' . $contentLength);
    }
}

try {
    if ($mode === 'file') {
        $path = (string)($in['path'] ?? '');
        $resolved = $serveEngine->resolvePersistedFile($path);
        $size = filesize($resolved['abs_path']);
        sendDownloadHeaders($resolved['mime'], $resolved['filename'], $size !== false ? (int)$size : null);
        readfile($resolved['abs_path']);
        exit;
    }

    if ($mode === 'md_raw') {
        $docId = (int)($in['doc_id'] ?? 0);
        if ($docId <= 0) {
            throw new Exception('doc_id is required.');
        }
        $stmt = $pdo->prepare("SELECT name, content FROM documentations WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$docId]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) {
            throw new Exception("Markdown document #{$docId} not found.");
        }
        $base = preg_replace('/[^a-zA-Z0-9_-]+/', '_', strtolower((string)$doc['name'])) ?: "doc_{$docId}";
        $filename = trim($base, '_') . '.md';
        $content = (string)($doc['content'] ?? '');
        sendDownloadHeaders('text/markdown; charset=utf-8', $filename, strlen($content));
        echo $content;
        exit;
    }

    if ($mode === 'md_pdf') {
        $docId = (int)($in['doc_id'] ?? 0);
        $markdownText = (string)($in['markdown_text'] ?? '');
        $title = trim((string)($in['title'] ?? ''));

        if ($docId > 0) {
            $stmt = $pdo->prepare("SELECT name, content FROM documentations WHERE id = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$docId]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$doc) {
                throw new Exception("Markdown document #{$docId} not found.");
            }
            $markdownText = (string)($doc['content'] ?? '');
            if ($title === '') {
                $title = (string)$doc['name'];
            }
        } elseif ($markdownText === '') {
            throw new Exception('Provide either doc_id or markdown_text for md_pdf.');
        }

        if ($title === '') {
            $title = 'Document';
        }

        $pageSize    = trim((string)($in['page_size'] ?? 'A4')) ?: 'A4';
        $orientation = trim((string)($in['orientation'] ?? 'portrait')) ?: 'portrait';
        $fontFamily  = trim((string)($in['font_family'] ?? 'Helvetica')) ?: 'Helvetica';
        $fontSize    = max(6, min(72, (int)($in['font_size'] ?? 12)));

        $pyapiUrl = rtrim((string)(getenv('WORDNET_PYAPI_URL') ?: ($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009')), '/');

        $ch = curl_init($pyapiUrl . '/md-pdf/export');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'markdown_text' => $markdownText,
            'page_size'     => $pageSize,
            'orientation'   => $orientation,
            'font_family'   => $fontFamily,
            'font_size'     => (string)$fontSize,
            'title'         => $title,
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);

        $pdfBytes = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($pdfBytes === false || $httpCode >= 400 || strlen($pdfBytes) === 0) {
            throw new Exception('PDF generation failed: ' . ($err ?: "PyAPI returned HTTP {$httpCode}"));
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', trim($title)) ?: 'document';
        $filename = trim($safeBase, '_') . '.pdf';
        sendDownloadHeaders('application/pdf', $filename, strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    if ($mode === 'raw_text') {
        $content = (string)($in['content'] ?? '');
        $filename = basename(trim((string)($in['filename'] ?? 'output.txt')));
        if ($filename === '' || str_ends_with(strtolower($filename), '.php')) {
            $filename = 'output.txt';
        }
        $mime = str_ends_with(strtolower($filename), '.md')
            ? 'text/markdown; charset=utf-8'
            : (str_ends_with(strtolower($filename), '.json') ? 'application/json; charset=utf-8' : 'text/plain; charset=utf-8');
        sendDownloadHeaders($mime, $filename, strlen($content));
        echo $content;
        exit;
    }

    throw new Exception("Unsupported download mode '{$mode}'.");
} catch (\Throwable $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Download error: ' . $e->getMessage();
    exit;
}
