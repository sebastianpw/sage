<?php
// src/Service/MediaServeEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// Media Presentation Service for Chatty.
// Formats and serves interactive media galleries (e.g. Map Run frame chains)
// as lazy-loading UI delivery payloads without bloating Chatty's JS footprint.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class MediaServeEngine
{
    private PDO $pdo;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
    }

    /**
     * Prepare an interactive horizontal Map Run gallery card for Chatty.
     * Defaults to the most recent map_run (optionally filtered by entity_type)
     * when map_run_id is omitted.
     */
    public function serveMapRunGallery(
        ?int $mapRunId = null,
        ?string $entityType = null,
        ?string $label = null
    ): array {
        if ($mapRunId !== null && $mapRunId > 0) {
            $stmt = $this->pdo->prepare("SELECT id, entity_type, note, created_at FROM map_runs WHERE id = ? LIMIT 1");
            $stmt->execute([$mapRunId]);
        } elseif ($entityType !== null && trim($entityType) !== '') {
            $stmt = $this->pdo->prepare("SELECT id, entity_type, note, created_at FROM map_runs WHERE entity_type = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([trim($entityType)]);
        } else {
            $stmt = $this->pdo->query("SELECT id, entity_type, note, created_at FROM map_runs ORDER BY id DESC LIMIT 1");
        }

        $mr = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$mr) {
            throw new Exception($mapRunId ? "Map Run #{$mapRunId} not found." : "No matching map runs found.");
        }

        $id = (int)$mr['id'];
        $ent = (string)($mr['entity_type'] ?: 'sketches');

        $cntStmt = $this->pdo->prepare("SELECT COUNT(*) FROM frames WHERE map_run_id = ?");
        $cntStmt->execute([$id]);
        $frameCount = (int)$cntStmt->fetchColumn();

        $embedUrl = '/view_map_runs.php?' . http_build_query([
            'map_run_id' => $id,
            'entity' => $ent,
            'embed' => 1,
        ]);
        $fullUrl = '/view_map_runs.php?' . http_build_query([
            'map_run_id' => $id,
            'entity' => $ent,
        ]);

        return [
            'ok' => true,
            'message' => "Map Run #{$id} gallery card ready ({$frameCount} frame(s), entity={$ent}).",
            'gallery_item' => [
                'map_run_id' => $id,
                'entity_type' => $ent,
                'frame_count' => $frameCount,
                'note' => (string)($mr['note'] ?? ''),
                'created_at' => (string)($mr['created_at'] ?? ''),
                'label' => $label ?: ("Map Run #{$id} (" . ucwords(str_replace('_', ' ', $ent)) . ")"),
                'url' => $embedUrl,
                'full_url' => $fullUrl,
            ],
        ];
    }
}
