<?php
// src/Service/MagazineEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// MAGAZINE — Magazine Series, Seasons, PDF & MP4 Compilation Engine
// Reusable service facade wrapping App\CinemagicHub\CinemagicHubManager for
// agent tool calling (excluding GitHub rollout).
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\CinemagicHub\CinemagicHubManager;

class MagazineEngine
{
    private PDO $pdo;
    private $spw;
    private CinemagicHubManager $hub;
    private string $publicPathAbs;
    private string $defaultPyapiUrl;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();

        $root = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        require_once $root . '/src/CinemagicHub/CinemagicHubManager.php';

        $this->hub = new CinemagicHubManager($this->pdo);
        $this->publicPathAbs = rtrim((string)($spw->getPublicPath() ?: ($root . '/public')), '/');
        $this->defaultPyapiUrl = rtrim((string)($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009'), '/');
    }

    private function resolveFrameUrlById(int $frameId): string
    {
        $stmt = $this->pdo->prepare("SELECT filename FROM frames WHERE id = ?");
        $stmt->execute([$frameId]);
        $fn = $stmt->fetchColumn();
        if (!$fn) {
            throw new Exception("Frame #{$frameId} not found.");
        }
        return str_starts_with((string)$fn, '/') ? (string)$fn : ('/' . ltrim((string)$fn, '/'));
    }

    private function assertSeriesExists(int $seriesId): array
    {
        $details = $this->hub->getSeriesDetails($seriesId);
        if (empty($details['success']) || empty($details['series'])) {
            throw new Exception("Magazine Series #{$seriesId} not found.");
        }
        return $details;
    }

    // ── Discovery & Inspection ───────────────────────────────────────────────

    public function listSeries(
        string $search = '',
        ?string $status = null,
        int $page = 1,
        int $perPage = 30
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $search = trim($search);

        $where = ["1=1"];
        $params = [];

        if ($search !== '') {
            $where[] = "(s.title LIKE ? OR s.description LIKE ? OR s.id = ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = (int)$search;
        }
        if ($status !== null && trim($status) !== '') {
            $st = strtolower(trim($status));
            if (!in_array($st, ['draft', 'published', 'archived'], true)) {
                throw new Exception("Invalid status '{$status}'. Permitted: draft, published, archived.");
            }
            $where[] = "s.status = ?";
            $params[] = $st;
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM cinemagic_series s WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare("
            SELECT s.id, s.title, s.status, s.sort_order, s.template, s.supported_languages,
                   s.has_seasons, s.pdf_layout, s.pdf_page_size, s.is_adult_18_plus,
                   s.created_at, s.updated_at,
                   COUNT(DISTINCT sc.cinemagic_id) AS cinemagic_count,
                   COUNT(DISTINCT cs.sequence_id) AS episode_count
            FROM cinemagic_series s
            LEFT JOIN cinemagic_series_2_cinemagics sc ON sc.series_id = s.id
            LEFT JOIN cinemagics_2_sequences cs ON cs.cinemagic_id = sc.cinemagic_id
            WHERE $whereSql
            GROUP BY s.id
            ORDER BY s.sort_order DESC, s.id DESC
            LIMIT $perPage OFFSET $offset
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['sort_order'] = (int)$r['sort_order'];
            $r['has_seasons'] = (bool)$r['has_seasons'];
            $r['is_adult_18_plus'] = (bool)$r['is_adult_18_plus'];
            $r['cinemagic_count'] = (int)$r['cinemagic_count'];
            $r['episode_count'] = (int)$r['episode_count'];
        }
        unset($r);

        return [
            'ok' => true,
            'data' => $rows,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }

    public function getSeriesDetails(int $seriesId, bool $includeJobs = true, bool $includePdfs = true): array
    {
        if (!$seriesId) {
            throw new Exception('series_id is required.');
        }

        $details = $this->assertSeriesExists($seriesId);

        // Also fetch attached episodes summary for convenience
        $epStmt = $this->pdo->prepare("
            SELECT ns.id AS sequence_id, ns.name AS sequence_name,
                   c.id AS cinemagic_id, c.name AS cinemagic_name,
                   sc.season_id, sc.sort_order AS cinemagic_sort,
                   cs.sort_order AS episode_sort, cs.chapter_label
            FROM cinemagic_series_2_cinemagics sc
            JOIN cinemagics c ON c.id = sc.cinemagic_id
            JOIN cinemagics_2_sequences cs ON cs.cinemagic_id = sc.cinemagic_id
            JOIN narrative_sequences ns ON ns.id = cs.sequence_id
            WHERE sc.series_id = ?
            ORDER BY sc.sort_order ASC, cs.sort_order ASC, ns.id ASC
        ");
        $epStmt->execute([$seriesId]);
        $episodes = $epStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $out = [
            'ok' => true,
            'series' => $details['series'],
            'seasons' => $details['seasons'] ?? [],
            'series_seasons' => $details['series_seasons'] ?? [],
            'episodes' => $episodes,
        ];

        if ($includePdfs) {
            $pdfsRes = $this->hub->getCinemagicPdfsForSeries($seriesId);
            $out['generated_pdfs'] = $pdfsRes['pdfs'] ?? [];
        }

        if ($includeJobs) {
            $pdfStmt = $this->pdo->prepare("
                SELECT id, sequence_id, languages, status, result_zip, error_message, pyapi_job_id, created_at, updated_at
                FROM magazine_pdf_jobs
                WHERE series_id = ?
                ORDER BY id DESC
                LIMIT 10
            ");
            $pdfStmt->execute([$seriesId]);
            $out['recent_pdf_jobs'] = $pdfStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            try {
                $mp4Stmt = $this->pdo->prepare("
                    SELECT id, sequence_id, status, result_mp4, error_message, pyapi_job_id, created_at, updated_at
                    FROM magazine_mp4_jobs
                    WHERE series_id = ?
                    ORDER BY id DESC
                    LIMIT 10
                ");
                $mp4Stmt->execute([$seriesId]);
                $out['recent_mp4_jobs'] = $mp4Stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                $out['recent_mp4_jobs'] = [];
            }
        }

        return $out;
    }

    // ── Series & Season Management ───────────────────────────────────────────

    public function manageSeries(
        string $operation,
        ?int $seriesId = null,
        ?string $title = null,
        ?string $description = null,
        ?string $status = null,
        ?int $sortOrder = null,
        ?string $coverImageUrl = null,
        ?int $coverFrameId = null,
        ?string $template = null,
        mixed $supportedLanguages = null,
        ?string $assetUrlPrefix = null,
        ?string $landingPageScript = null,
        ?string $seoKeywords = null,
        ?string $seoDescription = null,
        ?bool $hasSeasons = null,
        ?bool $pdfFullUpright = null,
        ?bool $pdfFullLandscape = null,
        ?bool $pdfDisableTexts = null,
        ?bool $pdfDisableFuki = null,
        ?string $pdfLayout = null,
        ?string $pdfPageSize = null,
        ?bool $webDisableTexts = null,
        ?bool $webDisableFuki = null,
        ?bool $isAdult18Plus = null,
        ?int $seasonId = null,
        ?string $seasonTitle = null,
        ?int $cinemagicId = null,
        ?array $cinemagicIds = null
    ): array {
        $op = strtolower(trim($operation));

        $langsCsv = null;
        if ($supportedLanguages !== null) {
            if (is_array($supportedLanguages)) {
                $langsCsv = implode(',', array_filter(array_map(fn($l) => strtolower(trim((string)$l)), $supportedLanguages)));
            } else {
                $langsCsv = strtolower(trim((string)$supportedLanguages));
            }
        }

        $resolvedCover = $coverImageUrl;
        if ($coverFrameId !== null && $coverFrameId > 0) {
            $resolvedCover = $this->resolveFrameUrlById($coverFrameId);
        }

        switch ($op) {
            case 'create':
                $t = trim((string)$title);
                if ($t === '') {
                    throw new Exception('title is required to create a magazine series.');
                }
                $payload = [
                    'title' => $t,
                    'description' => $description ?? '',
                    'status' => $status ?? 'draft',
                    'sort_order' => $sortOrder ?? 0,
                    'cover_image_url' => $resolvedCover ?? '',
                    'template' => $template ?? 'default',
                    'supported_languages' => $langsCsv ?: 'en',
                    'asset_url_prefix' => $assetUrlPrefix ?? '',
                    'landing_page_script' => $landingPageScript ?? '',
                    'seo_keywords' => $seoKeywords ?? '',
                    'seo_description' => $seoDescription ?? '',
                    'has_seasons' => $hasSeasons ? 1 : 0,
                    'pdf_full_upright' => $pdfFullUpright ? 1 : 0,
                    'pdf_full_landscape' => $pdfFullLandscape ? 1 : 0,
                    'pdf_disable_texts' => $pdfDisableTexts ? 1 : 0,
                    'pdf_disable_fuki' => $pdfDisableFuki ? 1 : 0,
                    'pdf_layout' => $pdfLayout ?? 'sgtac',
                    'pdf_page_size' => $pdfPageSize ?? 'A4',
                    'web_disable_texts' => $webDisableTexts ? 1 : 0,
                    'web_disable_fuki' => $webDisableFuki ? 1 : 0,
                    'is_adult_18_plus' => $isAdult18Plus ? 1 : 0,
                ];
                $res = $this->hub->saveSeries($payload);
                $newSeriesId = (int)($res['id'] ?? 0);

                if ($newSeriesId > 0 && ($cinemagicId || !empty($cinemagicIds))) {
                    $toAttach = is_array($cinemagicIds) ? $cinemagicIds : [$cinemagicId];
                    foreach ($toAttach as $cid) {
                        if ((int)$cid > 0) {
                            $this->hub->assignSeason($newSeriesId, (int)$cid);
                        }
                    }
                }
                return ['ok' => true, 'operation' => 'create', 'series_id' => $newSeriesId];

            case 'edit':
                if (!$seriesId) {
                    throw new Exception('series_id is required for edit.');
                }
                $existing = $this->assertSeriesExists($seriesId)['series'];

                $merged = [
                    'id' => $seriesId,
                    'title' => $title !== null ? trim($title) : $existing['title'],
                    'description' => $description !== null ? $description : ($existing['description'] ?? ''),
                    'status' => $status !== null ? $status : ($existing['status'] ?? 'draft'),
                    'sort_order' => $sortOrder !== null ? $sortOrder : (int)($existing['sort_order'] ?? 0),
                    'cover_image_url' => $resolvedCover !== null ? $resolvedCover : ($existing['cover_image_url'] ?? ''),
                    'template' => $template !== null ? $template : ($existing['template'] ?? 'default'),
                    'supported_languages' => $langsCsv !== null ? $langsCsv : ($existing['supported_languages'] ?? 'en'),
                    'asset_url_prefix' => $assetUrlPrefix !== null ? $assetUrlPrefix : ($existing['asset_url_prefix'] ?? ''),
                    'landing_page_script' => $landingPageScript !== null ? $landingPageScript : ($existing['landing_page_script'] ?? ''),
                    'seo_keywords' => $seoKeywords !== null ? $seoKeywords : ($existing['seo_keywords'] ?? ''),
                    'seo_description' => $seoDescription !== null ? $seoDescription : ($existing['seo_description'] ?? ''),
                    'has_seasons' => $hasSeasons !== null ? ($hasSeasons ? 1 : 0) : (int)($existing['has_seasons'] ?? 0),
                    'pdf_full_upright' => $pdfFullUpright !== null ? ($pdfFullUpright ? 1 : 0) : (int)($existing['pdf_full_upright'] ?? 0),
                    'pdf_full_landscape' => $pdfFullLandscape !== null ? ($pdfFullLandscape ? 1 : 0) : (int)($existing['pdf_full_landscape'] ?? 0),
                    'pdf_disable_texts' => $pdfDisableTexts !== null ? ($pdfDisableTexts ? 1 : 0) : (int)($existing['pdf_disable_texts'] ?? 0),
                    'pdf_disable_fuki' => $pdfDisableFuki !== null ? ($pdfDisableFuki ? 1 : 0) : (int)($existing['pdf_disable_fuki'] ?? 0),
                    'pdf_layout' => $pdfLayout !== null ? $pdfLayout : ($existing['pdf_layout'] ?? 'sgtac'),
                    'pdf_page_size' => $pdfPageSize !== null ? $pdfPageSize : ($existing['pdf_page_size'] ?? 'A4'),
                    'web_disable_texts' => $webDisableTexts !== null ? ($webDisableTexts ? 1 : 0) : (int)($existing['web_disable_texts'] ?? 0),
                    'web_disable_fuki' => $webDisableFuki !== null ? ($webDisableFuki ? 1 : 0) : (int)($existing['web_disable_fuki'] ?? 0),
                    'is_adult_18_plus' => $isAdult18Plus !== null ? ($isAdult18Plus ? 1 : 0) : (int)($existing['is_adult_18_plus'] ?? 0),
                ];

                if (trim((string)$merged['title']) === '') {
                    throw new Exception('Series title cannot be empty.');
                }

                $this->hub->saveSeries($merged);
                return ['ok' => true, 'operation' => 'edit', 'series_id' => $seriesId];

            case 'delete':
                if (!$seriesId) {
                    throw new Exception('series_id is required for delete.');
                }
                $this->assertSeriesExists($seriesId);
                $this->hub->deleteSeries($seriesId);
                return ['ok' => true, 'operation' => 'delete', 'deleted_series_id' => $seriesId];

            case 'add_season':
                if (!$seriesId) throw new Exception('series_id is required.');
                $this->assertSeriesExists($seriesId);
                $sTitle = trim((string)($seasonTitle ?: $title ?: 'New Season'));
                $res = $this->hub->saveSeriesSeason($seriesId, ['title' => $sTitle]);
                return ['ok' => true, 'operation' => 'add_season', 'series_id' => $seriesId, 'season_id' => (int)($res['id'] ?? 0), 'title' => $sTitle];

            case 'rename_season':
                if (!$seriesId || !$seasonId) throw new Exception('series_id and season_id are required.');
                $sTitle = trim((string)($seasonTitle ?: $title));
                if ($sTitle === '') throw new Exception('season_title is required.');
                $this->hub->saveSeriesSeason($seriesId, ['id' => $seasonId, 'title' => $sTitle]);
                return ['ok' => true, 'operation' => 'rename_season', 'season_id' => $seasonId, 'title' => $sTitle];

            case 'delete_season':
                if (!$seriesId || !$seasonId) throw new Exception('series_id and season_id are required.');
                $this->hub->deleteSeriesSeason($seriesId, $seasonId);
                return ['ok' => true, 'operation' => 'delete_season', 'deleted_season_id' => $seasonId];

            case 'assign_cinemagic':
                if (!$seriesId) throw new Exception('series_id is required.');
                $this->assertSeriesExists($seriesId);
                $targets = [];
                if ($cinemagicId !== null && $cinemagicId > 0) $targets[] = $cinemagicId;
                if (is_array($cinemagicIds)) {
                    foreach ($cinemagicIds as $cid) {
                        if ((int)$cid > 0) $targets[] = (int)$cid;
                    }
                }
                $targets = array_values(array_unique($targets));
                if (empty($targets)) {
                    throw new Exception('cinemagic_id or cinemagic_ids is required.');
                }

                foreach ($targets as $cid) {
                    $chk = $this->pdo->prepare("SELECT id FROM cinemagics WHERE id = ?");
                    $chk->execute([$cid]);
                    if (!$chk->fetchColumn()) {
                        throw new Exception("Cinemagic #{$cid} not found.");
                    }
                    if ($seasonId !== null && $seasonId > 0) {
                        $this->hub->assignCinemagicToSeriesSeason($seriesId, $cid, $seasonId);
                    } else {
                        $this->hub->assignSeason($seriesId, $cid);
                    }
                }
                return ['ok' => true, 'operation' => 'assign_cinemagic', 'series_id' => $seriesId, 'assigned_cinemagic_ids' => $targets];

            case 'remove_cinemagic':
                if (!$seriesId || !$cinemagicId) throw new Exception('series_id and cinemagic_id are required.');
                $this->hub->removeSeason($seriesId, $cinemagicId);
                return ['ok' => true, 'operation' => 'remove_cinemagic', 'series_id' => $seriesId, 'removed_cinemagic_id' => $cinemagicId];

            case 'set_cinemagic_cover':
                if (!$seriesId || !$cinemagicId) throw new Exception('series_id and cinemagic_id are required.');
                if ($resolvedCover === null || trim($resolvedCover) === '') {
                    throw new Exception('cover_image_url or cover_frame_id is required.');
                }
                $this->hub->saveCinemagicCover($seriesId, $cinemagicId, trim($resolvedCover));
                return ['ok' => true, 'operation' => 'set_cinemagic_cover', 'series_id' => $seriesId, 'cinemagic_id' => $cinemagicId, 'cover_image_url' => trim($resolvedCover)];

            default:
                throw new Exception("Unknown manageSeries operation '{$operation}'.");
        }
    }

    // ── PDF / MP4 Compilation & Offline ZIP Export ───────────────────────────

    private function pollPyapiJobInternal(string $endpointPath, string $pyapiUrl): array
    {
        $url = rtrim($pyapiUrl, '/') . $endpointPath;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($httpCode >= 400 || !$response) {
            throw new Exception("PyAPI returned HTTP {$httpCode}: {$err}");
        }
        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new Exception('Invalid JSON returned by PyAPI.');
        }
        return $data;
    }

    public function pollPdfJob(int $jobDbId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM magazine_pdf_jobs WHERE id = ?");
        $stmt->execute([$jobDbId]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$job) {
            throw new Exception("PDF job #{$jobDbId} not found.");
        }

        if ($job['status'] === 'done' && !empty($job['result_zip'])) {
            return [
                'ok' => true,
                'job_db_id' => (int)$job['id'],
                'series_id' => (int)$job['series_id'],
                'sequence_id' => (int)$job['sequence_id'],
                'status' => 'done',
                'result_zip' => $job['result_zip'],
            ];
        }

        $pyJobId = (string)($job['pyapi_job_id'] ?? '');
        $pyapiUrl = (string)($job['pyapi_url'] ?: $this->defaultPyapiUrl);
        if ($pyJobId === '') {
            return [
                'ok' => true,
                'job_db_id' => (int)$job['id'],
                'status' => $job['status'],
                'error_message' => $job['error_message'],
            ];
        }

        $data = $this->pollPyapiJobInternal("/magazine-pdf/status/{$pyJobId}", $pyapiUrl);
        $status = $data['status'] ?? 'pending';
        $errMsg = $data['error_message'] ?? null;

        $this->pdo->prepare("UPDATE magazine_pdf_jobs SET status = ?, error_message = ? WHERE id = ?")
            ->execute([$status, $errMsg, $jobDbId]);

        if ($status === 'done') {
            $this->hub->fetchAndStorePdfJob($jobDbId, $pyJobId, $pyapiUrl, $this->publicPathAbs);
        }

        $stmt->execute([$jobDbId]);
        $fresh = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'ok' => ($fresh['status'] ?? $status) !== 'error',
            'job_db_id' => $jobDbId,
            'series_id' => (int)$fresh['series_id'],
            'sequence_id' => (int)$fresh['sequence_id'],
            'languages' => $fresh['languages'],
            'status' => $fresh['status'],
            'result_zip' => $fresh['result_zip'] ?? null,
            'error_message' => $fresh['error_message'] ?? $errMsg,
        ];
    }

    public function pollMp4Job(int $jobDbId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM magazine_mp4_jobs WHERE id = ?");
        $stmt->execute([$jobDbId]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$job) {
            throw new Exception("MP4 job #{$jobDbId} not found.");
        }

        if ($job['status'] === 'done' && !empty($job['result_mp4'])) {
            return [
                'ok' => true,
                'job_db_id' => (int)$job['id'],
                'series_id' => (int)$job['series_id'],
                'sequence_id' => (int)$job['sequence_id'],
                'status' => 'done',
                'result_mp4' => $job['result_mp4'],
            ];
        }

        $pyJobId = (string)($job['pyapi_job_id'] ?? '');
        $pyapiUrl = (string)($job['pyapi_url'] ?: $this->defaultPyapiUrl);
        if ($pyJobId === '') {
            return [
                'ok' => true,
                'job_db_id' => (int)$job['id'],
                'status' => $job['status'],
                'error_message' => $job['error_message'],
            ];
        }

        $data = $this->pollPyapiJobInternal("/magazine-mp4/status/{$pyJobId}", $pyapiUrl);
        $status = $data['status'] ?? 'pending';
        $errMsg = $data['error_message'] ?? null;

        $this->pdo->prepare("UPDATE magazine_mp4_jobs SET status = ?, error_message = ? WHERE id = ?")
            ->execute([$status, $errMsg, $jobDbId]);

        if ($status === 'done') {
            $this->hub->fetchAndStoreMp4Job($jobDbId, $pyJobId, $pyapiUrl, $this->publicPathAbs);
        }

        $stmt->execute([$jobDbId]);
        $fresh = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'ok' => ($fresh['status'] ?? $status) !== 'error',
            'job_db_id' => $jobDbId,
            'series_id' => (int)$fresh['series_id'],
            'sequence_id' => (int)$fresh['sequence_id'],
            'status' => $fresh['status'],
            'result_mp4' => $fresh['result_mp4'] ?? null,
            'error_message' => $fresh['error_message'] ?? $errMsg,
        ];
    }

    public function compile(
        string $operation,
        int $seriesId,
        ?int $sequenceId = null,
        mixed $languages = null,
        ?int $jobDbId = null,
        int $waitSeconds = 0,
        bool $excludeAssets = false,
        ?string $pyapiUrl = null
    ): array {
        if (!$seriesId) {
            throw new Exception('series_id is required.');
        }
        $seriesDetails = $this->assertSeriesExists($seriesId);
        $series = $seriesDetails['series'];
        $pyUrl = rtrim((string)($pyapiUrl ?: $this->defaultPyapiUrl), '/');
        $waitSeconds = max(0, min(60, $waitSeconds));
        $op = strtolower(trim($operation));

        switch ($op) {
            case 'submit_pdf':
                if (!$sequenceId) {
                    throw new Exception('sequence_id is required for submit_pdf.');
                }
                if ($languages === null || $languages === '' || $languages === []) {
                    $langsRaw = $series['supported_languages'] ?? 'en';
                    $langsArr = array_values(array_filter(array_map('trim', explode(',', (string)$langsRaw))));
                } elseif (is_array($languages)) {
                    $langsArr = array_values(array_filter(array_map(fn($l) => strtolower(trim((string)$l)), $languages)));
                } else {
                    $langsArr = array_values(array_filter(array_map(fn($l) => strtolower(trim($l)), explode(',', (string)$languages))));
                }
                if (empty($langsArr)) $langsArr = ['en'];

                $res = $this->hub->submitPdfJobToPyAPI($seriesId, $sequenceId, $langsArr, $pyUrl, $this->publicPathAbs);
                if (empty($res['success'])) {
                    throw new Exception($res['error'] ?? 'Failed to submit PDF job.');
                }

                $newJobId = (int)$res['job_db_id'];
                if ($waitSeconds > 0) {
                    $deadline = microtime(true) + $waitSeconds;
                    while (microtime(true) < $deadline) {
                        sleep(2);
                        $poll = $this->pollPdfJob($newJobId);
                        if (in_array($poll['status'], ['done', 'error'], true)) {
                            $poll['images_sent'] = $res['images_sent'] ?? 0;
                            return $poll;
                        }
                    }
                }
                return [
                    'ok' => true,
                    'status' => 'pending',
                    'job_db_id' => $newJobId,
                    'pyapi_job_id' => $res['pyapi_job_id'],
                    'images_sent' => $res['images_sent'] ?? 0,
                    'languages' => $langsArr,
                ];

            case 'poll_pdf':
                if (!$jobDbId) throw new Exception('job_db_id is required for poll_pdf.');
                return $this->pollPdfJob($jobDbId);

            case 'list_pdfs':
                $res = $this->hub->getCinemagicPdfsForSeries($seriesId);
                return ['ok' => true, 'series_id' => $seriesId, 'pdfs' => $res['pdfs'] ?? []];

            case 'submit_mp4':
                if (!$sequenceId) {
                    throw new Exception('sequence_id is required for submit_mp4.');
                }
                $res = $this->hub->submitMp4JobToPyAPI($seriesId, $sequenceId, $pyUrl, $this->publicPathAbs);
                if (empty($res['success'])) {
                    throw new Exception($res['error'] ?? 'Failed to submit MP4 job.');
                }

                $newJobId = (int)$res['job_db_id'];
                if ($waitSeconds > 0) {
                    $deadline = microtime(true) + $waitSeconds;
                    while (microtime(true) < $deadline) {
                        sleep(3);
                        $poll = $this->pollMp4Job($newJobId);
                        if (in_array($poll['status'], ['done', 'error'], true)) {
                            $poll['images_sent'] = $res['images_sent'] ?? 0;
                            return $poll;
                        }
                    }
                }
                return [
                    'ok' => true,
                    'status' => 'pending',
                    'job_db_id' => $newJobId,
                    'pyapi_job_id' => $res['pyapi_job_id'],
                    'images_sent' => $res['images_sent'] ?? 0,
                ];

            case 'poll_mp4':
                if (!$jobDbId) throw new Exception('job_db_id is required for poll_mp4.');
                return $this->pollMp4Job($jobDbId);

            case 'list_mp4_jobs':
                $stmt = $this->pdo->prepare("
                    SELECT id, series_id, sequence_id, status, result_mp4, error_message, pyapi_job_id, created_at, updated_at
                    FROM magazine_mp4_jobs
                    WHERE series_id = ?
                    ORDER BY id DESC
                    LIMIT 20
                ");
                $stmt->execute([$seriesId]);
                return ['ok' => true, 'series_id' => $seriesId, 'jobs' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []];

            case 'delete_mp4':
                if (!$jobDbId) throw new Exception('job_db_id is required for delete_mp4.');
                $res = $this->hub->deleteMp4File($jobDbId);
                if (empty($res['success'])) {
                    throw new Exception($res['error'] ?? 'Failed to delete MP4 file.');
                }
                return ['ok' => true, 'deleted_job_db_id' => $jobDbId];

            case 'export_zip':
                $tmpZip = $this->hub->exportSeriesZip($seriesId, $this->publicPathAbs, $excludeAssets);
                if (!$tmpZip || !file_exists($tmpZip)) {
                    throw new Exception('Failed to generate standalone series ZIP. Ensure sequences exist in attached Cinemagics.');
                }
                $targetDir = $this->publicPathAbs . "/media/magazines/series_{$seriesId}";
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0777, true);
                }
                $suffix = $excludeAssets ? '_light' : '_standalone';
                $destRel = "media/magazines/series_{$seriesId}/magazine_series_{$seriesId}{$suffix}.zip";
                $destAbs = $this->publicPathAbs . '/' . $destRel;
                if (!@rename($tmpZip, $destAbs)) {
                    @copy($tmpZip, $destAbs);
                    @unlink($tmpZip);
                }
                return [
                    'ok' => true,
                    'series_id' => $seriesId,
                    'exclude_assets' => $excludeAssets,
                    'rel_path' => $destRel,
                    'size_bytes' => file_exists($destAbs) ? filesize($destAbs) : 0,
                ];

            default:
                throw new Exception("Unknown compile operation '{$operation}'. Permitted: submit_pdf, poll_pdf, list_pdfs, submit_mp4, poll_mp4, list_mp4_jobs, delete_mp4, export_zip.");
        }
    }
}
