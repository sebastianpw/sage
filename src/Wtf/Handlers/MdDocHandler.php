<?php
// src/Wtf/Handlers/MdDocHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'md_doc'. Dedicated module for reading Markdown documents from the
// `documentations` database table into WTF run context (and optionally
// saving/appending WTF context back to `documentations`).
//
// Config shape (step.config):
//   {
//     "mode": "load",                         // "load" (default) | "save" | "append"
//     "doc_id": 1595,                         // documentations.id
//     "doc_ids": "1593,1594",                 // optional CSV or array of IDs (load mode)
//     "doc_id_context_key": "",               // optional dynamic doc_id(s) key in context
//     "doc_name": "",                         // required when mode="save" & doc_id=0 (supports {{key}})
//     "category_id": 0,                       // optional category_id when creating new doc
//     "include_header": false,                // prepend "# {name} (doc #{id})\n\n" on load
//     "source_text_context_key": "",          // context key read in save/append mode
//     "writeback_context_key": "md_doc_content" // context key written in load mode (optional in save/append)
//   }
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use PDO;

class MdDocHandler implements StepHandlerInterface
{
    private PDO $pdo;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
    }

    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $mode = strtolower(trim((string)($config['mode'] ?? 'load')));
        if (!in_array($mode, ['load', 'save', 'append'], true)) {
            return ['success' => false, 'error' => "md_doc invalid mode '{$mode}' (expected load|save|append)."];
        }

        if ($mode === 'load') {
            return $this->executeLoad($config, $context);
        }

        return $this->executeWrite($mode, $config, $context);
    }

    private function executeLoad(array $config, array $context): array
    {
        $ids = $this->resolveLoadIds($config, $context);
        if (empty($ids)) {
            return ['success' => false, 'error' => "md_doc load mode requires 'doc_id', 'doc_ids', or a populated 'doc_id_context_key'."];
        }

        $includeHeader = !empty($config['include_header']);
        $writebackKey = trim((string)($config['writeback_context_key'] ?? ''));
        if ($writebackKey === '') {
            $writebackKey = 'md_doc_content';
        }

        $stmt = $this->pdo->prepare("
            SELECT d.id, d.name, d.content, d.category_id, c.name AS category_name
            FROM documentations d
            LEFT JOIN documentation_categories c ON c.id = d.category_id
            WHERE d.id = ? AND d.is_active = 1
            LIMIT 1
        ");

        $chunks = [];
        $meta = [];
        foreach ($ids as $id) {
            $stmt->execute([$id]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$doc) {
                return ['success' => false, 'error' => "MD Document #{$id} not found or inactive."];
            }

            $body = (string)($doc['content'] ?? '');
            if ($includeHeader) {
                $catPart = !empty($doc['category_name']) ? " [{$doc['category_name']}]" : '';
                $chunks[] = "# {$doc['name']} (doc #{$doc['id']}{$catPart})\n\n" . $body;
            } else {
                $chunks[] = $body;
            }

            $meta[] = [
                'id' => (int)$doc['id'],
                'name' => $doc['name'],
                'category_id' => $doc['category_id'] !== null ? (int)$doc['category_id'] : null,
                'category_name' => $doc['category_name'] ?? null,
                'bytes' => strlen($body),
            ];
        }

        $combined = count($chunks) === 1 ? $chunks[0] : implode("\n\n---\n\n", $chunks);
        $totalBytes = strlen($combined);

        if (count($meta) === 1) {
            $summary = "Loaded MD doc #{$meta[0]['id']} '{$meta[0]['name']}' ({$totalBytes} bytes) → context['{$writebackKey}'].";
        } else {
            $summary = "Loaded " . count($meta) . " MD docs (" . implode(', ', array_map(fn($m) => '#' . $m['id'], $meta)) . ", {$totalBytes} bytes) → context['{$writebackKey}'].";
        }

        return [
            'success' => true,
            'summary' => $summary,
            'data' => [
                'mode' => 'load',
                'doc_ids' => $ids,
                'docs' => $meta,
                'writeback_context_key' => $writebackKey,
                'bytes' => $totalBytes,
            ],
            'context_patch' => [
                $writebackKey => $combined,
            ],
        ];
    }

    private function executeWrite(string $mode, array $config, array $context): array
    {
        $sourceKey = trim((string)($config['source_text_context_key'] ?? ''));
        $keys = [];
        foreach (explode(',', $sourceKey) as $k) {
            $k = trim($k);
            if ($k !== '') $keys[] = $k;
        }
        if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
            foreach ($config['extra_source_keys'] as $ek) {
                $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                if ($k !== '') $keys[] = $k;
            }
        }
        $keys = array_values(array_unique($keys));
        $parts = [];
        foreach ($keys as $k) {
            $rawVal = $context[$k] ?? null;
            if ($rawVal === null && $k === 'source_text' && isset($context['prompt'])) $rawVal = $context['prompt'];
            if ($rawVal === null) continue;
            $str = is_string($rawVal) ? $rawVal : json_encode($rawVal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($str !== false && $str !== '') $parts[] = ['key' => $k, 'text' => (string)$str];
        }
        if (empty($parts)) {
            return ['success' => false, 'error' => "md_doc {$mode} mode requires a valid 'source_text_context_key' present in context."];
        }
        $sourceText = count($parts) === 1
            ? $parts[0]['text']
            : implode("\n\n---\n\n", array_map(fn($p) => "## {$p['key']}\n\n" . $p['text'], $parts));

        $ids = $this->resolveLoadIds($config, $context);
        $docId = !empty($ids) ? (int)$ids[0] : 0;
        $docName = trim((string)($config['doc_name'] ?? ''));
        if ($docName !== '') {
            $docName = $this->interpolate($docName, $context);
        }
        $categoryId = (int)($config['category_id'] ?? 0);
        $writebackKey = trim((string)($config['writeback_context_key'] ?? ''));

        if ($mode === 'append') {
            if ($docId <= 0) {
                return ['success' => false, 'error' => "md_doc append mode requires 'doc_id' or a populated 'doc_id_context_key'."];
            }
            $stmt = $this->pdo->prepare("SELECT id, name, content FROM documentations WHERE id = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$docId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                return ['success' => false, 'error' => "MD Document #{$docId} not found or inactive."];
            }

            $oldContent = (string)($existing['content'] ?? '');
            $newContent = trim($oldContent) === '' ? $sourceText : ($oldContent . "\n\n" . $sourceText);
            $upd = $this->pdo->prepare("UPDATE documentations SET content = ? WHERE id = ?");
            $upd->execute([$newContent, $docId]);

            $patch = [];
            if ($writebackKey !== '') {
                $patch[$writebackKey] = $newContent;
            }

            return [
                'success' => true,
                'summary' => "Appended " . strlen($sourceText) . " bytes to MD doc #{$docId} '{$existing['name']}'.",
                'data' => [
                    'mode' => 'append',
                    'doc_id' => $docId,
                    'name' => $existing['name'],
                    'bytes' => strlen($newContent),
                ],
                'context_patch' => $patch,
            ];
        }

        // mode === 'save'
        if ($docId > 0) {
            $stmt = $this->pdo->prepare("SELECT id, name FROM documentations WHERE id = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$docId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                return ['success' => false, 'error' => "MD Document #{$docId} not found or inactive."];
            }

            $finalName = $docName !== '' ? $docName : (string)$existing['name'];
            if ($categoryId > 0) {
                $upd = $this->pdo->prepare("UPDATE documentations SET name = ?, content = ?, category_id = ? WHERE id = ?");
                $upd->execute([$finalName, $sourceText, $categoryId, $docId]);
            } else {
                $upd = $this->pdo->prepare("UPDATE documentations SET name = ?, content = ? WHERE id = ?");
                $upd->execute([$finalName, $sourceText, $docId]);
            }

            $patch = [];
            if ($writebackKey !== '') {
                $patch[$writebackKey] = $sourceText;
            }

            return [
                'success' => true,
                'summary' => "Updated MD doc #{$docId} '{$finalName}' (" . strlen($sourceText) . " bytes).",
                'data' => [
                    'mode' => 'save',
                    'doc_id' => $docId,
                    'name' => $finalName,
                    'bytes' => strlen($sourceText),
                ],
                'context_patch' => $patch,
            ];
        }

        if ($docName === '') {
            return ['success' => false, 'error' => "md_doc save mode requires 'doc_id' (update) or 'doc_name' (create new)."];
        }

        $ins = $this->pdo->prepare("
            INSERT INTO documentations (name, content, type, category_id, is_active)
            VALUES (?, ?, 'md', ?, 1)
        ");
        $ins->execute([$docName, $sourceText, $categoryId > 0 ? $categoryId : null]);
        $newId = (int)$this->pdo->lastInsertId();

        $patch = [];
        if ($writebackKey !== '') {
            $patch[$writebackKey] = $sourceText;
        }

        return [
            'success' => true,
            'summary' => "Created MD doc #{$newId} '{$docName}' (" . strlen($sourceText) . " bytes).",
            'data' => [
                'mode' => 'save',
                'doc_id' => $newId,
                'name' => $docName,
                'bytes' => strlen($sourceText),
            ],
            'context_patch' => $patch,
        ];
    }

    private function resolveLoadIds(array $config, array $context): array
    {
        $ids = [];
        $dynKey = trim((string)($config['doc_id_context_key'] ?? ''));
        if ($dynKey !== '' && isset($context[$dynKey]) && $context[$dynKey] !== '') {
            $ids = array_merge($ids, $this->parseIdList($context[$dynKey]));
        }

        if (empty($ids)) {
            $single = (int)($config['doc_id'] ?? 0);
            if ($single > 0) {
                $ids[] = $single;
            }
            if (!empty($config['doc_ids'])) {
                $ids = array_merge($ids, $this->parseIdList($config['doc_ids']));
            }
        }

        $out = [];
        foreach ($ids as $id) {
            if ($id > 0 && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }
        return $out;
    }

    private function parseIdList($raw): array
    {
        if (is_int($raw) || is_float($raw)) {
            return [(int)$raw];
        }
        if (is_array($raw)) {
            return array_map('intval', $raw);
        }
        $parts = preg_split('/[\s,]+/', trim((string)$raw), -1, PREG_SPLIT_NO_EMPTY);
        return array_map('intval', $parts ?: []);
    }

    private function interpolate(string $text, array $context): string
    {
        return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($matches) use ($context) {
            $keys = explode('.', trim($matches[1]));
            $val = $context;
            foreach ($keys as $k) {
                if (is_array($val) && array_key_exists($k, $val)) {
                    $val = $val[$k];
                } else {
                    return '';
                }
            }
            return is_array($val) ? implode(',', $val) : (string)$val;
        }, $text);
    }
}
