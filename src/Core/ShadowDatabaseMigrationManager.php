<?php
namespace App\Core;

use PDO;
use Exception;

/**
 * ShadowDatabaseMigrationManager
 *
 * Automated declarative database migration engine.
 * Spawns a temporary scratch database via bash/shadow_db_import.sh,
 * introspects and compares schemas, applies safe additive migrations,
 * applies/tracks manufactured update packages, and cleans up the scratch database.
 */
class ShadowDatabaseMigrationManager
{
    private PDO $livePdo;
    private ?PDO $rootPdo;
    private string $liveDbName;
    private ?FileLogger $logger;
    private string $shadowDbName;
    private string $projectRoot;

    public function __construct(PDO $livePdo, ?PDO $rootPdo, string $liveDbName, ?FileLogger $logger = null)
    {
        $this->livePdo = $livePdo;
        $this->rootPdo = $rootPdo ?: $livePdo;
        $this->liveDbName = $liveDbName;
        $this->logger = $logger;
        $this->projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $this->shadowDbName = '_sage_shadow_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 8);
    }

    /**
     * Run the complete unattended shadow migration against a canonical schema SQL dump.
     */
    public function runAutoMigration(string $canonicalSqlPath, ?callable $logCallback = null): array
    {
        $log = function(string $msg) use ($logCallback) {
            if ($logCallback) {
                $logCallback($msg);
            }
            if ($this->logger) {
                $this->logger->info(['ShadowDB' => $msg]);
            }
        };

        if (!file_exists($canonicalSqlPath)) {
            $log("[-] Canonical schema file not found at: {$canonicalSqlPath}");
            return ['success' => false, 'error' => "Canonical schema not found: {$canonicalSqlPath}"];
        }

        // 1. Create and populate shadow DB via portable shell script
        $setupOk = $this->setupShadowDatabaseViaCli($this->shadowDbName, $canonicalSqlPath, $log);
        if (!$setupOk) {
            $this->tearDownShadowDatabaseViaCli($this->shadowDbName, $log);
            return ['success' => false, 'error' => "Failed to initialize shadow database via CLI."];
        }

        try {
            // 2. Connect to shadow DB using rootPdo (when available) or SpwBase root/default fallback
            $spw = SpwBase::getInstance();
            $shadowPdo = $this->resolveShadowPdo($spw);

            $log("[*] Comparing shadow schema against live database `{$this->liveDbName}`...");
            $differences = $this->compareSchemas($this->shadowDbName, $this->liveDbName, $shadowPdo, $this->livePdo);

            if (!$differences['stats']['migration_needed']) {
                $log("[✓] Target database schema is already in sync with canonical schema.");
                $this->tearDownShadowDatabaseViaCli($this->shadowDbName, $log);
                return ['success' => true, 'applied_count' => 0, 'failed_count' => 0, 'warnings' => []];
            }

            $log(sprintf(
                "[*] Detected differences: %d missing tables, %d missing columns, %d missing indexes, %d missing FKs, %d missing/altered views.",
                count($differences['missing_tables']),
                count($differences['missing_columns']),
                count($differences['missing_indexes']),
                count($differences['missing_constraints']),
                count($differences['missing_views']) + count($differences['altered_views'])
            ));

            // 3. Generate safe additive statements
            $statements = $this->generateMigrationSQL($this->shadowDbName, $this->liveDbName, $differences, $shadowPdo);

            // Guardrail: Never allow DROP TABLE or DROP COLUMN in automated runs
            $safeStatements = array_values(array_filter($statements, function($s) {
                return ($s['type'] !== 'DROP_TABLE' && $s['type'] !== 'DROP_COLUMN');
            }));

            $log("[*] Applying " . count($safeStatements) . " safe migration statement(s) to `{$this->liveDbName}`...");

            // 4. Execute on target database
            $results = $this->executeMigration($this->liveDbName, $safeStatements, $this->livePdo, $log);

            // 5. Clean up
            $this->tearDownShadowDatabaseViaCli($this->shadowDbName, $log);

            return [
                'success' => $results['success'],
                'applied_count' => count($results['executed']),
                'failed_count' => count($results['failed']),
                'executed' => $results['executed'],
                'failed' => $results['failed']
            ];

        } catch (Exception $e) {
            $this->tearDownShadowDatabaseViaCli($this->shadowDbName, $log);
            $log("[-] Error during migration: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resolve a PDO connection that has access to the temporary shadow database.
     */
    private function resolveShadowPdo(SpwBase $spw): PDO
    {
        if ($this->rootPdo && $this->rootPdo !== $this->livePdo) {
            return $this->rootPdo;
        }
        try {
            return $spw->getPDOForDatabase($this->shadowDbName, true);
        } catch (Exception $e) {
            return $spw->getPDOForDatabase($this->shadowDbName, false);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────────
    // SHELL CLI INVOCATIONS (Using bash/shadow_db_import.sh & bin_lookup.sh)
    // ─────────────────────────────────────────────────────────────────────────────

    private function setupShadowDatabaseViaCli(string $shadowDb, string $canonicalSql, callable $log): bool
    {
        $scriptPath = $this->projectRoot . '/bash/shadow_db_import.sh';
        if (!file_exists($scriptPath)) {
            $log("[-] Script not found: {$scriptPath}");
            return false;
        }

        $cmd = 'sh ' . escapeshellarg($scriptPath) . ' create_and_source '
               . escapeshellarg($shadowDb) . ' '
               . escapeshellarg($canonicalSql);

        exec($cmd . ' 2>&1', $output, $ret);
        foreach ($output as $line) {
            $log("  " . $line);
        }
        return ($ret === 0);
    }

    private function tearDownShadowDatabaseViaCli(string $shadowDb, callable $log): void
    {
        $scriptPath = $this->projectRoot . '/bash/shadow_db_import.sh';
        if (!file_exists($scriptPath)) {
            return;
        }

        $cmd = 'sh ' . escapeshellarg($scriptPath) . ' drop ' . escapeshellarg($shadowDb);
        exec($cmd . ' 2>&1', $output, $ret);
        foreach ($output as $line) {
            $log("  " . $line);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────────
    // SCHEMA COMPARISON & MIGRATION GENERATOR
    // ─────────────────────────────────────────────────────────────────────────────

    public function compareSchemas(string $sourceDb, string $targetDb, PDO $sourcePdo, PDO $targetPdo): array
    {
        $differences = [
            'missing_tables' => [],
            'missing_columns' => [],
            'missing_indexes' => [],
            'missing_constraints' => [],
            'missing_views' => [],
            'altered_views' => [],
            'stats' => ['migration_needed' => false]
        ];

        $sourceTables = $this->getTables($sourcePdo, $sourceDb);
        $targetTables = $this->getTables($targetPdo, $targetDb);

        // Missing tables
        foreach ($sourceTables as $table) {
            if (!in_array($table, $targetTables, true)) {
                $differences['missing_tables'][] = $table;
                $differences['stats']['migration_needed'] = true;
            }
        }

        // Columns, Indexes & Constraints for shared tables (bulk-loaded once per DB)
        $sourceColsByTable = $this->getAllColumnsByTable($sourcePdo, $sourceDb);
        $targetColsByTable = $this->getAllColumnsByTable($targetPdo, $targetDb);
        $sourceFksByTable  = $this->getAllForeignKeysByTable($sourcePdo, $sourceDb);
        $targetFksByTable  = $this->getAllForeignKeysByTable($targetPdo, $targetDb);

        $commonTables = array_intersect($sourceTables, $targetTables);
        foreach ($commonTables as $table) {
            $sourceColumns = $sourceColsByTable[$table] ?? [];
            $targetColumns = $targetColsByTable[$table] ?? [];
            $targetColNames = array_column($targetColumns, 'COLUMN_NAME');

            foreach ($sourceColumns as $column) {
                if (!in_array($column['COLUMN_NAME'], $targetColNames, true)) {
                    $differences['missing_columns'][] = ['table' => $table, 'column' => $column];
                    $differences['stats']['migration_needed'] = true;
                }
            }

            $sourceIndexGroups = $this->groupIndexesByName($this->getIndexes($sourcePdo, $sourceDb, $table));
            $targetIndexGroups = $this->groupIndexesByName($this->getIndexes($targetPdo, $targetDb, $table));

            foreach ($sourceIndexGroups as $indexName => $indexCols) {
                if (!isset($targetIndexGroups[$indexName])) {
                    $differences['missing_indexes'][] = [
                        'table' => $table,
                        'index' => $indexCols[0],
                        'all_columns' => $indexCols
                    ];
                    $differences['stats']['migration_needed'] = true;
                }
            }

            $sourceFKs = $sourceFksByTable[$table] ?? [];
            $targetFKs = $targetFksByTable[$table] ?? [];
            $targetFkNames = array_column($targetFKs, 'CONSTRAINT_NAME');

            foreach ($sourceFKs as $fk) {
                if (!in_array($fk['CONSTRAINT_NAME'], $targetFkNames, true)) {
                    $differences['missing_constraints'][] = [
                        'table' => $table,
                        'constraint' => $fk
                    ];
                    $differences['stats']['migration_needed'] = true;
                }
            }
        }

        // Views
        $sourceViews = $this->getViews($sourcePdo, $sourceDb);
        $targetViews = $this->getViews($targetPdo, $targetDb);

        foreach ($sourceViews as $view) {
            if (!in_array($view, $targetViews, true)) {
                $differences['missing_views'][] = $view;
                $differences['stats']['migration_needed'] = true;
            }
        }

        $commonViews = array_intersect($sourceViews, $targetViews);
        foreach ($commonViews as $view) {
            $sourceDef = $this->getCreateViewStatement($sourcePdo, $sourceDb, $view);
            $targetDef = $this->getCreateViewStatement($targetPdo, $targetDb, $view);

            if ($this->viewDefinitionsAreDifferent($sourceDef, $targetDef, $sourceDb, $targetDb)) {
                $differences['altered_views'][] = [
                    'view' => $view,
                    'source_definition' => $sourceDef,
                    'target_definition' => $targetDef,
                ];
                $differences['stats']['migration_needed'] = true;
            }
        }

        return $differences;
    }

    public function generateMigrationSQL(string $sourceDb, string $targetDb, array $differences, PDO $sourcePdo): array
    {
        $statements = [];

        // 1. Missing tables
        foreach ($differences['missing_tables'] as $table) {
            $createSQL = $this->getCreateTableStatement($sourcePdo, $sourceDb, $table);
            if ($createSQL) {
                $parsedSQL = $this->splitForeignKeysFromCreateTable($createSQL, $targetDb, $table);
                $statements[] = [
                    'type' => 'CREATE_TABLE',
                    'table' => $table,
                    'sql' => $parsedSQL['create_table'],
                    'priority' => 1
                ];
                foreach ($parsedSQL['foreign_keys'] as $fk) {
                    $statements[] = [
                        'type' => 'ADD_FOREIGN_KEY',
                        'table' => $table,
                        'sql' => "ALTER TABLE `{$targetDb}`.`{$table}` ADD " . $fk['definition'] . ";",
                        'priority' => 5
                    ];
                }
            }
        }

        // 2. Missing columns
        foreach ($differences['missing_columns'] as $missing) {
            $col = $missing['column'];
            $statements[] = [
                'type' => 'ADD_COLUMN',
                'table' => $missing['table'],
                'sql' => $this->generateAddColumnSQL($targetDb, $missing['table'], $col),
                'priority' => 2
            ];
        }

        // 3. Missing indexes
        foreach ($differences['missing_indexes'] as $missing) {
            $allColumns = $missing['all_columns'] ?? [$missing['index']];
            $statements[] = [
                'type' => 'ADD_INDEX',
                'table' => $missing['table'],
                'sql' => $this->generateAddIndexSQL($targetDb, $missing['table'], $missing['index'], $allColumns),
                'priority' => 4
            ];
        }

        // 4. Missing foreign keys on existing tables
        foreach ($differences['missing_constraints'] ?? [] as $missing) {
            $fk = $missing['constraint'];
            $statements[] = [
                'type' => 'ADD_FOREIGN_KEY',
                'table' => $missing['table'],
                'sql' => sprintf(
                    "ALTER TABLE `%s`.`%s` ADD CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`%s`)%s%s;",
                    $targetDb,
                    $missing['table'],
                    $fk['CONSTRAINT_NAME'],
                    $fk['COLUMN_NAME'],
                    $fk['REFERENCED_TABLE_NAME'],
                    $fk['REFERENCED_COLUMN_NAME'],
                    !empty($fk['DELETE_RULE']) && $fk['DELETE_RULE'] !== 'RESTRICT' ? ' ON DELETE ' . $fk['DELETE_RULE'] : '',
                    !empty($fk['UPDATE_RULE']) && $fk['UPDATE_RULE'] !== 'RESTRICT' ? ' ON UPDATE ' . $fk['UPDATE_RULE'] : ''
                ),
                'priority' => 5
            ];
        }

        // 5. Missing views
        foreach ($differences['missing_views'] as $view) {
            $createSQL = $this->getCreateViewStatement($sourcePdo, $sourceDb, $view);
            if ($createSQL) {
                $statements[] = [
                    'type' => 'CREATE_VIEW',
                    'table' => $view,
                    'sql' => $this->rebuildCreateViewSQL($createSQL, $sourceDb, $targetDb, $view, false),
                    'priority' => 6
                ];
            }
        }

        // 6. Altered views
        foreach ($differences['altered_views'] as $change) {
            $view = $change['view'];
            $createSQL = $change['source_definition'];
            if ($createSQL) {
                $statements[] = [
                    'type' => 'REPLACE_VIEW',
                    'table' => $view,
                    'sql' => $this->rebuildCreateViewSQL($createSQL, $sourceDb, $targetDb, $view, true),
                    'priority' => 6
                ];
            }
        }

        usort($statements, fn($a, $b) => ($a['priority'] ?? 99) <=> ($b['priority'] ?? 99));
        return $statements;
    }

    public function executeMigration(string $targetDb, array $statements, PDO $targetPdo, callable $log): array
    {
        $results = ['success' => true, 'executed' => [], 'failed' => []];

        $targetPdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        foreach ($statements as $stmt) {
            try {
                $targetPdo->exec($stmt['sql']);
                $log("  [+] [{$stmt['type']}] on `{$stmt['table']}` executed.");
                $results['executed'][] = $stmt;
            } catch (Exception $e) {
                $log("  [-] Error executing [{$stmt['type']}] on `{$stmt['table']}`: " . $e->getMessage());
                $results['failed'][] = ['statement' => $stmt, 'error' => $e->getMessage()];
            }
        }

        $targetPdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

        if (!empty($results['failed'])) {
            $results['success'] = false;
        }

        return $results;
    }

    // ─────────────────────────────────────────────────────────────────────────────
    // INTROSPECTION & SQL BUILDER HELPERS
    // ─────────────────────────────────────────────────────────────────────────────

    private function getTables(PDO $pdo, string $dbName): array
    {
        $stmt = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME");
        $stmt->execute([$dbName]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function getViews(PDO $pdo, string $dbName): array
    {
        $stmt = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'VIEW' ORDER BY TABLE_NAME");
        $stmt->execute([$dbName]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function getColumns(PDO $pdo, string $dbName, string $tableName): array
    {
        $stmt = $pdo->prepare("SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION");
        $stmt->execute([$dbName, $tableName]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getIndexes(PDO $pdo, string $dbName, string $tableName): array
    {
        $stmt = $pdo->prepare("SHOW INDEX FROM `{$dbName}`.`{$tableName}`");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getAllColumnsByTable(PDO $pdo, string $dbName): array
    {
        $stmt = $pdo->prepare("SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION");
        $stmt->execute([$dbName]);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grouped[$row['TABLE_NAME']][] = $row;
        }
        return $grouped;
    }

    private function getAllForeignKeysByTable(PDO $pdo, string $dbName): array
    {
        $stmt = $pdo->prepare("
            SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ?
              AND REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY TABLE_NAME, ORDINAL_POSITION
        ");
        $stmt->execute([$dbName]);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grouped[$row['TABLE_NAME']][] = $row;
        }
        return $grouped;
    }

    private function getForeignKeys(PDO $pdo, string $dbName, string $tableName): array
    {
        $stmt = $pdo->prepare("
            SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ?
              AND TABLE_NAME = ?
              AND REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY ORDINAL_POSITION
        ");
        $stmt->execute([$dbName, $tableName]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getCreateTableStatement(PDO $pdo, string $dbName, string $tableName): ?string
    {
        $stmt = $pdo->query("SHOW CREATE TABLE `{$dbName}`.`{$tableName}`");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['Create Table'] ?? null;
    }

    private function getCreateViewStatement(PDO $pdo, string $dbName, string $viewName): ?string
    {
        $stmt = $pdo->query("SHOW CREATE VIEW `{$dbName}`.`{$viewName}`");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['Create View'] ?? null;
    }

    private function groupIndexesByName(array $indexes): array
    {
        $grouped = [];
        foreach ($indexes as $idx) {
            $grouped[$idx['Key_name']][] = $idx;
        }
        return $grouped;
    }

    private function viewDefinitionsAreDifferent(?string $def1, ?string $def2, string $db1, string $db2): bool
    {
        if ($def1 === null || $def2 === null) return $def1 !== $def2;
        $select1 = preg_match('/AS\s+(SELECT.*)/is', $def1, $m) ? $m[1] : '';
        $select2 = preg_match('/AS\s+(SELECT.*)/is', $def2, $m) ? $m[1] : '';
        $norm1 = preg_replace('/\s+/', ' ', trim(preg_replace("/`{$db1}`\./i", '', $select1)));
        $norm2 = preg_replace('/\s+/', ' ', trim(preg_replace("/`{$db2}`\./i", '', $select2)));
        return strcasecmp($norm1, $norm2) !== 0;
    }

    private function splitForeignKeysFromCreateTable(string $createSQL, string $targetDb, string $table): array
    {
        $foreignKeys = [];
        if ($targetDb !== '') {
            $createSQL = str_replace("CREATE TABLE `{$table}`", "CREATE TABLE `{$targetDb}`.`{$table}`", $createSQL);
        }
        $lines = explode("\n", $createSQL);
        $filteredLines = [];
        $inTableDef = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (stripos($trimmed, 'CREATE TABLE') !== false) {
                $inTableDef = true;
                $filteredLines[] = $line;
                continue;
            }
            if (!$inTableDef) {
                $filteredLines[] = $line;
                continue;
            }
            if (preg_match('/CONSTRAINT\s+`([^`]+)`\s+FOREIGN KEY\s*\(([^)]+)\)\s+REFERENCES\s+`([^`]+)`\s*\(([^)]+)\)(.*?)(?:,?\s*)$/i', $trimmed, $matches)) {
                $foreignKeys[] = [
                    'name' => $matches[1],
                    'definition' => "CONSTRAINT `{$matches[1]}` FOREIGN KEY ({$matches[2]}) REFERENCES `{$matches[3]}` ({$matches[4]})" . $matches[5]
                ];
                continue;
            }
            $filteredLines[] = $line;
        }
        $cleanSQL = implode("\n", $filteredLines);
        $cleanSQL = preg_replace('/,(\s*)\)(\s*ENGINE)/i', '$1)$2', $cleanSQL);

        return ['create_table' => $cleanSQL, 'foreign_keys' => $foreignKeys];
    }

    private function generateAddColumnSQL(string $dbName, string $tableName, array $column): string
    {
        $sql = "ALTER TABLE `{$dbName}`.`{$tableName}` ADD COLUMN `{$column['COLUMN_NAME']}` {$column['COLUMN_TYPE']}";
        $sql .= ($column['IS_NULLABLE'] === 'NO') ? ' NOT NULL' : ' NULL';

        if ($column['COLUMN_DEFAULT'] !== null) {
            $sql .= $this->formatDefaultValue((string)$column['COLUMN_DEFAULT'], (string)$column['COLUMN_TYPE']);
        } elseif ($column['IS_NULLABLE'] === 'YES') {
            $sql .= ' DEFAULT NULL';
        }

        if (!empty($column['EXTRA'])) {
            $extra = trim(preg_replace('/\bDEFAULT_GENERATED\b/i', '', (string)$column['EXTRA']));
            if ($extra !== '') {
                $sql .= ' ' . $extra;
            }
        }

        return $sql . ';';
    }

    private function formatDefaultValue(string $default, string $columnType): string
    {
        $trimmed = trim($default);
        if (strtoupper($trimmed) === 'NULL') {
            return ' DEFAULT NULL';
        }
        if (stripos($trimmed, 'current_timestamp') !== false || stripos($trimmed, 'now()') !== false) {
            return ' DEFAULT ' . $trimmed;
        }

        // MariaDB 10.2+ returns string/enum defaults already wrapped in single quotes in information_schema
        $unquoted = $trimmed;
        if (strlen($trimmed) >= 2 && $trimmed[0] === "'" && $trimmed[strlen($trimmed) - 1] === "'") {
            $unquoted = str_replace(["\\'", "''"], "'", substr($trimmed, 1, -1));
        }

        if (preg_match('/^(int|integer|tinyint|smallint|mediumint|bigint|decimal|numeric|float|double|real|bit)/i', $columnType)) {
            if (is_numeric($unquoted)) {
                return ' DEFAULT ' . $unquoted;
            }
        }

        return ' DEFAULT ' . $this->livePdo->quote($unquoted);
    }

    private function generateAddIndexSQL(string $dbName, string $tableName, array $index, array $allColumns): string
    {
        $indexName = $index['Key_name'];
        usort($allColumns, fn($a, $b) => ((int)($a['Seq_in_index'] ?? 0)) <=> ((int)($b['Seq_in_index'] ?? 0)));

        $cols = array_map(function($col) {
            $part = !empty($col['Sub_part']) ? "({$col['Sub_part']})" : '';
            return "`{$col['Column_name']}`{$part}";
        }, $allColumns);
        $colList = implode(', ', $cols);

        if ($indexName === 'PRIMARY') {
            return "ALTER TABLE `{$dbName}`.`{$tableName}` ADD PRIMARY KEY ({$colList});";
        }
        $indexType = strtoupper((string)($index['Index_type'] ?? ''));
        if ($indexType === 'FULLTEXT') {
            return "ALTER TABLE `{$dbName}`.`{$tableName}` ADD FULLTEXT INDEX `{$indexName}` ({$colList});";
        }
        if ($indexType === 'SPATIAL') {
            return "ALTER TABLE `{$dbName}`.`{$tableName}` ADD SPATIAL INDEX `{$indexName}` ({$colList});";
        }
        if ((int)$index['Non_unique'] === 0) {
            return "ALTER TABLE `{$dbName}`.`{$tableName}` ADD UNIQUE INDEX `{$indexName}` ({$colList});";
        }
        return "ALTER TABLE `{$dbName}`.`{$tableName}` ADD INDEX `{$indexName}` ({$colList});";
    }

    private function rebuildCreateViewSQL(string $createViewStatement, string $sourceDb, string $targetDb, string $viewName, bool $orReplace = false): string
    {
        if (preg_match('/AS\s+(SELECT.*)/is', $createViewStatement, $matches)) {
            $selectStatement = rtrim(trim($matches[1]), ';');
            if ($sourceDb !== '') {
                $selectStatement = preg_replace("/`{$sourceDb}`\./i", '', $selectStatement);
            }
            $replace = $orReplace ? 'OR REPLACE ' : '';
            $dbPrefix = $targetDb !== '' ? "`{$targetDb}`." : '';
            return "CREATE {$replace}VIEW {$dbPrefix}`{$viewName}` AS {$selectStatement};";
        }
        return $createViewStatement;
    }
}