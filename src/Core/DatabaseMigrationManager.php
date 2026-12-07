<?php
namespace App\Core;

use PDO;
use Exception;

/**
 * DatabaseMigrationManager - Automated Schema Migration & Rollout Baseline Service
 *
 * Handles:
 * 1. Syncing parallel instances
 * 2. Version-to-version updates
 * 3. GitHub rollout SQL generation (init_main_structure.sql + seed_update.sql)
 * 4. Seed table configuration & idempotent seed application
 */
class DatabaseMigrationManager
{
    private PDO $pdo;
    private ?FileLogger $logger;
    private array $migrationLog = [];

    public const TYPE_PARALLEL_SYNC = 'parallel_sync';
    public const TYPE_VERSION_UPDATE = 'version_update';

    public function __construct(PDO $pdo, ?FileLogger $logger = null)
    {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }

    /**
     * Resolve the canonical structure file path in rollout/.
     * Prefers rollout/init_main_structure.sql, falling back to rollout/schema_canonical.sql if present.
     */
    public static function resolveCanonicalStructurePath(): string
    {
        $projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $primary = $projectRoot . '/rollout/init_main_structure.sql';
        if (file_exists($primary)) {
            return $primary;
        }
        $legacy = $projectRoot . '/rollout/schema_canonical.sql';
        if (file_exists($legacy)) {
            return $legacy;
        }
        return $primary;
    }

    /**
     * Compare two databases (same server/PDO or cross-PDO) and generate migration plan
     */
    public function compareSchemas(string $sourceDb, string $targetDb, ?PDO $targetPdo = null): array
    {
        $targetPdo = $targetPdo ?: $this->pdo;

        $this->log('info', 'Starting schema comparison', [
            'source' => $sourceDb,
            'target' => $targetDb
        ]);

        $differences = [
            'missing_tables' => [],
            'missing_columns' => [],
            'column_changes' => [],
            'missing_indexes' => [],
            'missing_constraints' => [],
            'missing_views' => [],
            'altered_views' => [],
            'extra_tables' => [],
            'extra_views' => [],
            'stats' => [
                'source_table_count' => 0,
                'target_table_count' => 0,
                'migration_needed' => false
            ]
        ];

        $sourceTables = $this->getTables($sourceDb, $this->pdo);
        $targetTables = $this->getTables($targetDb, $targetPdo);

        $differences['stats']['source_table_count'] = count($sourceTables);
        $differences['stats']['target_table_count'] = count($targetTables);

        foreach ($sourceTables as $table) {
            if (!in_array($table, $targetTables, true)) {
                $differences['missing_tables'][] = $table;
                $differences['stats']['migration_needed'] = true;
            }
        }

        foreach ($targetTables as $table) {
            if (!in_array($table, $sourceTables, true)) {
                $differences['extra_tables'][] = $table;
            }
        }

        $sourceColsByTable = $this->getAllColumnsByTable($sourceDb, $this->pdo);
        $targetColsByTable = $this->getAllColumnsByTable($targetDb, $targetPdo);
        $sourceFksByTable  = $this->getAllForeignKeysByTable($sourceDb, $this->pdo);
        $targetFksByTable  = $this->getAllForeignKeysByTable($targetDb, $targetPdo);

        $commonTables = array_intersect($sourceTables, $targetTables);
        foreach ($commonTables as $table) {
            $sourceColumns = $sourceColsByTable[$table] ?? [];
            $targetColumns = $targetColsByTable[$table] ?? [];

            foreach ($sourceColumns as $column) {
                $found = false;
                foreach ($targetColumns as $targetCol) {
                    if ($targetCol['COLUMN_NAME'] === $column['COLUMN_NAME']) {
                        $found = true;
                        if ($this->columnsAreDifferent($column, $targetCol)) {
                            $differences['column_changes'][] = [
                                'table' => $table,
                                'column' => $column['COLUMN_NAME'],
                                'source' => $column,
                                'target' => $targetCol
                            ];
                            $differences['stats']['migration_needed'] = true;
                        }
                        break;
                    }
                }

                if (!$found) {
                    $differences['missing_columns'][] = [
                        'table' => $table,
                        'column' => $column
                    ];
                    $differences['stats']['migration_needed'] = true;
                }
            }

            $sourceIndexes = $this->getIndexes($sourceDb, $table, $this->pdo);
            $targetIndexes = $this->getIndexes($targetDb, $table, $targetPdo);

            $sourceIndexGroups = $this->groupIndexesByName($sourceIndexes);
            $targetIndexGroups = $this->groupIndexesByName($targetIndexes);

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

            foreach ($sourceFKs as $fk) {
                if (!$this->foreignKeyExists($fk, $targetFKs)) {
                    $differences['missing_constraints'][] = [
                        'table' => $table,
                        'constraint' => $fk
                    ];
                    $differences['stats']['migration_needed'] = true;
                }
            }
        }

        $sourceViews = $this->getViews($sourceDb, $this->pdo);
        $targetViews = $this->getViews($targetDb, $targetPdo);

        foreach ($sourceViews as $view) {
            if (!in_array($view, $targetViews, true)) {
                $differences['missing_views'][] = $view;
                $differences['stats']['migration_needed'] = true;
            }
        }

        foreach ($targetViews as $view) {
            if (!in_array($view, $sourceViews, true)) {
                $differences['extra_views'][] = $view;
            }
        }

        $commonViews = array_intersect($sourceViews, $targetViews);
        foreach ($commonViews as $view) {
            $sourceDef = $this->getCreateViewStatement($sourceDb, $view, $this->pdo);
            $targetDef = $this->getCreateViewStatement($targetDb, $view, $targetPdo);

            if ($this->viewDefinitionsAreDifferent($sourceDef, $targetDef, $sourceDb, $targetDb)) {
                $differences['altered_views'][] = [
                    'view' => $view,
                    'source_definition' => $sourceDef,
                    'target_definition' => $targetDef,
                ];
                $differences['stats']['migration_needed'] = true;
            }
        }

        $this->log('info', 'Schema comparison complete', [
            'differences_found' => $differences['stats']['migration_needed'],
            'missing_tables' => count($differences['missing_tables']),
            'missing_columns' => count($differences['missing_columns']),
            'column_changes' => count($differences['column_changes']),
            'missing_views' => count($differences['missing_views']),
            'altered_views' => count($differences['altered_views']),
        ]);

        return $differences;
    }

    /**
     * Generate migration SQL statements from comparison results.
     * Set $omitTargetDbPrefix = true to emit portable SQL without `` `db`. `` qualifiers.
     */
    public function generateMigrationSQL(string $sourceDb, string $targetDb, array $differences, bool $omitTargetDbPrefix = false): array
    {
        $statements = [];
        $sqlTargetDb = $omitTargetDbPrefix ? '' : $targetDb;
        $dbPrefix = $sqlTargetDb !== '' ? "`{$sqlTargetDb}`." : '';

        foreach ($differences['missing_tables'] as $table) {
            $createSQL = $this->getCreateTableStatement($sourceDb, $table);
            if ($createSQL) {
                $parsedSQL = $this->splitForeignKeysFromCreateTable($createSQL, $sqlTargetDb, $table);
                if ($omitTargetDbPrefix) {
                    $parsedSQL['create_table'] = preg_replace('/^CREATE\s+TABLE\s+`/', 'CREATE TABLE IF NOT EXISTS `', $parsedSQL['create_table']);
                    $parsedSQL['create_table'] = preg_replace('/\s+AUTO_INCREMENT=\d+\b/i', '', $parsedSQL['create_table']);
                }

                $statements[] = [
                    'type' => 'CREATE_TABLE',
                    'table' => $table,
                    'sql' => rtrim($parsedSQL['create_table'], ';') . ';',
                    'safe' => true,
                    'reversible' => true,
                    'rollback' => "DROP TABLE IF EXISTS {$dbPrefix}`{$table}`;",
                    'priority' => 1
                ];

                foreach ($parsedSQL['foreign_keys'] as $fk) {
                    $statements[] = [
                        'type' => 'ADD_FOREIGN_KEY',
                        'table' => $table,
                        'constraint' => $fk['name'],
                        'sql' => "ALTER TABLE {$dbPrefix}`{$table}` ADD " . $fk['definition'] . ";",
                        'safe' => true,
                        'reversible' => true,
                        'rollback' => "ALTER TABLE {$dbPrefix}`{$table}` DROP FOREIGN KEY `{$fk['name']}`;",
                        'priority' => 5,
                        'referenced_table' => $fk['referenced_table']
                    ];
                }
            }
        }

        foreach ($differences['missing_columns'] as $missing) {
            $col = $missing['column'];
            $sql = $this->generateAddColumnSQL($sqlTargetDb, $missing['table'], $col);
            $statements[] = [
                'type' => 'ADD_COLUMN',
                'table' => $missing['table'],
                'column' => $col['COLUMN_NAME'],
                'sql' => $sql,
                'safe' => true,
                'reversible' => true,
                'rollback' => "ALTER TABLE {$dbPrefix}`{$missing['table']}` DROP COLUMN `{$col['COLUMN_NAME']}`;",
                'priority' => 2
            ];
        }

        foreach ($differences['column_changes'] as $change) {
            $sql = $this->generateModifyColumnSQL($sqlTargetDb, $change['table'], $change['source']);
            $statements[] = [
                'type' => 'MODIFY_COLUMN',
                'table' => $change['table'],
                'column' => $change['column'],
                'sql' => $sql,
                'safe' => false,
                'reversible' => true,
                'rollback' => $this->generateModifyColumnSQL($sqlTargetDb, $change['table'], $change['target']),
                'warning' => 'Column modification may affect existing data',
                'priority' => 3
            ];
        }

        foreach ($differences['missing_indexes'] as $missing) {
            $allColumns = $missing['all_columns'] ?? [$missing['index']];
            $sql = $this->generateAddIndexSQL($sqlTargetDb, $missing['table'], $missing['index'], $allColumns);

            $statements[] = [
                'type' => 'ADD_INDEX',
                'table' => $missing['table'],
                'index' => $missing['index']['Key_name'],
                'sql' => $sql,
                'safe' => true,
                'reversible' => true,
                'rollback' => "ALTER TABLE {$dbPrefix}`{$missing['table']}` DROP INDEX `{$missing['index']['Key_name']}`;",
                'priority' => 4
            ];
        }

        foreach ($differences['missing_constraints'] as $missing) {
            $sql = $this->generateAddForeignKeySQL($sqlTargetDb, $missing['table'], $missing['constraint']);
            $statements[] = [
                'type' => 'ADD_FOREIGN_KEY',
                'table' => $missing['table'],
                'constraint' => $missing['constraint']['CONSTRAINT_NAME'],
                'sql' => $sql,
                'safe' => true,
                'reversible' => true,
                'rollback' => "ALTER TABLE {$dbPrefix}`{$missing['table']}` DROP FOREIGN KEY `{$missing['constraint']['CONSTRAINT_NAME']}`;",
                'priority' => 5,
                'referenced_table' => $missing['constraint']['REFERENCED_TABLE_NAME']
            ];
        }

        foreach ($differences['missing_views'] as $view) {
            $createSQL = $this->getCreateViewStatement($sourceDb, $view);
            if ($createSQL) {
                $sql = $this->rebuildCreateViewSQL($createSQL, $sourceDb, $sqlTargetDb, $view, $omitTargetDbPrefix);
                $statements[] = [
                    'type' => 'CREATE_VIEW',
                    'table' => $view,
                    'sql' => $sql,
                    'safe' => true,
                    'reversible' => true,
                    'rollback' => "DROP VIEW IF EXISTS {$dbPrefix}`{$view}`;",
                    'priority' => 6
                ];
            }
        }

        foreach ($differences['altered_views'] as $change) {
            $view = $change['view'];
            $createSQL = $change['source_definition'];
            if ($createSQL) {
                $sql = $this->rebuildCreateViewSQL($createSQL, $sourceDb, $sqlTargetDb, $view, true);
                $oldCreateSQL = $this->rebuildCreateViewSQL($change['target_definition'], $targetDb, $sqlTargetDb, $view, true);

                $statements[] = [
                    'type' => 'REPLACE_VIEW',
                    'table' => $view,
                    'sql' => $sql,
                    'safe' => true,
                    'reversible' => true,
                    'rollback' => $oldCreateSQL,
                    'priority' => 6
                ];
            }
        }

        usort($statements, fn($a, $b) => ($a['priority'] ?? 99) <=> ($b['priority'] ?? 99));

        return $statements;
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

            if (preg_match('/CONSTRAINT\s+`([^`]+)`\s+FOREIGN KEY\s*\(([^)]+)\)\s+REFERENCES\s+`([^`]+)`\s*\(([^)]+)\)(.*?)(?:,?\s*)$/i',
                          $trimmed, $matches)) {

                $constraintName = $matches[1];
                $columns = $matches[2];
                $refTable = $matches[3];
                $refColumns = $matches[4];
                $extra = $matches[5];

                $foreignKeys[] = [
                    'name' => $constraintName,
                    'column' => trim($columns, '` '),
                    'referenced_table' => $refTable,
                    'referenced_column' => trim($refColumns, '` '),
                    'definition' => "CONSTRAINT `{$constraintName}` FOREIGN KEY ({$columns}) REFERENCES `{$refTable}` ({$refColumns})" . $extra
                ];
                continue;
            }

            $filteredLines[] = $line;
        }

        $cleanSQL = implode("\n", $filteredLines);
        $cleanSQL = preg_replace('/,(\s*)\)(\s*ENGINE)/i', '$1)$2', $cleanSQL);

        return [
            'create_table' => $cleanSQL,
            'foreign_keys' => $foreignKeys
        ];
    }

    /**
     * Execute migration statements.
     * MySQL/MariaDB DDL triggers implicit commits, so we do NOT wrap DDL in PDO transactions.
     */
    public function executeMigration(string $targetDb, array $statements, bool $dryRun = false, bool $continueOnError = false): array
    {
        $results = [
            'success' => true,
            'executed' => [],
            'failed' => [],
            'skipped' => [],
            'warnings' => []
        ];

        if ($dryRun) {
            $this->log('info', 'Dry run mode - no changes will be made');
            foreach ($statements as $idx => $statement) {
                $results['executed'][] = [
                    'index' => $idx,
                    'statement' => $statement,
                    'status' => 'dry_run'
                ];
            }
            return $results;
        }

        $fkValidation = $this->validateForeignKeyConstraints($targetDb, $statements);
        if (!empty($fkValidation)) {
            $results['warnings'] = array_merge($results['warnings'], $fkValidation);
        }

        try {
            $this->pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        } catch (Exception $e) {
            // ignore
        }

        foreach ($statements as $idx => $statement) {
            try {
                $this->log('info', 'Executing migration', [
                    'type' => $statement['type'] ?? 'SQL',
                    'table' => $statement['table'] ?? null
                ]);

                $this->pdo->exec($statement['sql']);

                $results['executed'][] = [
                    'index' => $idx,
                    'statement' => $statement,
                    'status' => 'success'
                ];

                $this->migrationLog[] = [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'type' => $statement['type'] ?? 'SQL',
                    'sql' => $statement['sql'],
                    'status' => 'executed'
                ];
            } catch (Exception $e) {
                $errorMsg = $e->getMessage();

                if (strpos($errorMsg, 'errno: 150') !== false || stripos($errorMsg, 'foreign key constraint') !== false) {
                    $fkDetails = $this->analyzeForeignKeyError($targetDb, $statement);
                    $errorMsg .= "\n\nDiagnostics:\n" . implode("\n", $fkDetails);
                }

                $this->log('error', 'Migration statement failed', [
                    'statement' => $statement,
                    'error' => $errorMsg
                ]);

                $results['failed'][] = [
                    'index' => $idx,
                    'statement' => $statement,
                    'error' => $errorMsg
                ];

                $this->migrationLog[] = [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'type' => $statement['type'] ?? 'SQL',
                    'sql' => $statement['sql'],
                    'status' => 'failed',
                    'error' => $errorMsg
                ];

                $results['success'] = false;

                if (!$continueOnError) {
                    break;
                }
            }
        }

        try {
            $this->pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        } catch (Exception $e) {
            // ignore
        }

        return $results;
    }

    private function validateForeignKeyConstraints(string $targetDb, array $statements): array
    {
        $warnings = [];
        try {
            $valPdo = SpwBase::getInstance()->getPDOForDatabase($targetDb);
        } catch (Exception $e) {
            $valPdo = $this->pdo;
        }

        foreach ($statements as $stmt) {
            if (($stmt['type'] ?? '') === 'ADD_FOREIGN_KEY' || stripos($stmt['sql'] ?? '', 'FOREIGN KEY') !== false) {
                if (preg_match('/REFERENCES\s+`?(\w+)`?\s*\(`?(\w+)`?\)/i', $stmt['sql'], $matches)) {
                    $refTable = $matches[1];
                    $refColumn = $matches[2];

                    try {
                        $checkTable = $valPdo->query("
                            SELECT COUNT(*) as cnt
                            FROM information_schema.TABLES
                            WHERE TABLE_SCHEMA = " . $valPdo->quote($targetDb) . "
                            AND TABLE_NAME = " . $valPdo->quote($refTable)
                        )->fetch(PDO::FETCH_ASSOC);

                        if ((int)($checkTable['cnt'] ?? 0) === 0) {
                            $warnings[] = [
                                'type' => 'missing_referenced_table',
                                'table' => $stmt['table'] ?? 'unknown',
                                'referenced_table' => $refTable,
                                'message' => "Referenced table '{$refTable}' does not yet exist in target database (may be created in an earlier step)."
                            ];
                        } else {
                            $checkColumn = $valPdo->query("
                                SELECT COUNT(*) as cnt
                                FROM information_schema.COLUMNS
                                WHERE TABLE_SCHEMA = " . $valPdo->quote($targetDb) . "
                                AND TABLE_NAME = " . $valPdo->quote($refTable) . "
                                AND COLUMN_NAME = " . $valPdo->quote($refColumn)
                            )->fetch(PDO::FETCH_ASSOC);

                            if ((int)($checkColumn['cnt'] ?? 0) === 0) {
                                $warnings[] = [
                                    'type' => 'missing_referenced_column',
                                    'table' => $stmt['table'] ?? 'unknown',
                                    'referenced_table' => $refTable,
                                    'referenced_column' => $refColumn,
                                    'message' => "Referenced column '{$refTable}.{$refColumn}' does not exist"
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        $warnings[] = [
                            'type' => 'validation_error',
                            'message' => 'Could not validate FK: ' . $e->getMessage()
                        ];
                    }
                }
            }
        }

        return $warnings;
    }

    private function analyzeForeignKeyError(string $targetDb, array $statement): array
    {
        $diagnostics = [];
        try {
            $diagPdo = SpwBase::getInstance()->getPDOForDatabase($targetDb);
        } catch (Exception $e) {
            $diagPdo = $this->pdo;
        }

        if (preg_match('/(?:TABLE|INTO)\s+(?:`?\w+`?\.)?`?(\w+)`?/i', $statement['sql'], $matches)) {
            $diagnostics[] = "Table: {$matches[1]}";
        }

        if (preg_match('/FOREIGN KEY\s*\(`?(\w+)`?\)\s*REFERENCES\s+`?(\w+)`?\s*\(`?(\w+)`?\)/i',
                       $statement['sql'], $matches)) {
            $fkColumn = $matches[1];
            $refTable = $matches[2];
            $refColumn = $matches[3];
            $diagnostics[] = "FK Column: {$fkColumn} -> {$refTable}.{$refColumn}";

            try {
                $result = $diagPdo->query("
                    SELECT COUNT(*) as cnt
                    FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = " . $diagPdo->quote($targetDb) . "
                    AND TABLE_NAME = " . $diagPdo->quote($refTable)
                )->fetch(PDO::FETCH_ASSOC);

                if ((int)($result['cnt'] ?? 0) === 0) {
                    $diagnostics[] = "❌ Referenced table '{$refTable}' does NOT exist";
                } else {
                    $diagnostics[] = "✓ Referenced table '{$refTable}' exists";
                    $colResult = $diagPdo->query("
                        SELECT COLUMN_TYPE, COLUMN_KEY
                        FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = " . $diagPdo->quote($targetDb) . "
                        AND TABLE_NAME = " . $diagPdo->quote($refTable) . "
                        AND COLUMN_NAME = " . $diagPdo->quote($refColumn)
                    )->fetch(PDO::FETCH_ASSOC);

                    if (!$colResult) {
                        $diagnostics[] = "❌ Referenced column '{$refColumn}' does NOT exist in '{$refTable}'";
                    } else {
                        $diagnostics[] = "✓ Referenced column exists: {$refColumn} ({$colResult['COLUMN_TYPE']})";
                        if (strpos((string)$colResult['COLUMN_KEY'], 'PRI') === false &&
                            strpos((string)$colResult['COLUMN_KEY'], 'UNI') === false) {
                            $diagnostics[] = "❌ Referenced column is NOT indexed (PRIMARY or UNIQUE key required)";
                        }
                    }
                }
            } catch (Exception $e) {
                $diagnostics[] = "Error during diagnostics: " . $e->getMessage();
            }
        }

        return $diagnostics;
    }

    // ============================================================================
    // GITHUB ROLLOUT BASELINE & SEED PUBLISHING (rollout/init_main_structure.sql + seed_update.sql)
    // ============================================================================

    public function generateFullRolloutSQL(string $dbName, bool $stripAutoIncrement = true): string
    {
        $lines = [];
        $lines[] = "-- ============================================================";
        $lines[] = "-- Full Structure Rollout SQL";
        $lines[] = "-- Database : {$dbName}";
        $lines[] = "-- Generated: " . gmdate('Y-m-d H:i:s') . " UTC";
        $lines[] = "-- ============================================================";
        $lines[] = "";
        $lines[] = "SET NAMES utf8mb4;";
        $lines[] = "SET FOREIGN_KEY_CHECKS = 0;";
        $lines[] = "";

        $tables = $this->getTables($dbName);
        $allForeignKeys = [];

        foreach ($tables as $table) {
            if ($table === '_sage_migration_packages') {
                continue;
            }
            $createSQL = $this->getCreateTableStatement($dbName, $table);
            if (!$createSQL) continue;

            $parsed = $this->splitForeignKeysFromCreateTable($createSQL, $dbName, $table);
            $tableSQL = preg_replace("/`{$dbName}`\./", '', $parsed['create_table']);
            if ($stripAutoIncrement) {
                $tableSQL = preg_replace('/\s+AUTO_INCREMENT=\d+\b/i', '', $tableSQL);
            }

            $lines[] = "-- Table: {$table}";
            $lines[] = "DROP TABLE IF EXISTS `{$table}`;";
            $lines[] = $tableSQL . ";";
            $lines[] = "";

            foreach ($parsed['foreign_keys'] as $fk) {
                $allForeignKeys[] = [
                    'table' => $table,
                    'fk'    => $fk,
                ];
            }
        }

        if (!empty($allForeignKeys)) {
            $lines[] = "-- ---- Foreign Key Constraints ----";
            foreach ($allForeignKeys as $entry) {
                $table = $entry['table'];
                $fk    = $entry['fk'];
                $lines[] = "ALTER TABLE `{$table}` ADD " . $fk['definition'] . ";";
            }
            $lines[] = "";
        }

        $views = $this->getViews($dbName);
        if (!empty($views)) {
            $lines[] = "-- ---- Views ----";
            foreach ($views as $view) {
                $createViewSQL = $this->getCreateViewStatement($dbName, $view);
                if (!$createViewSQL) continue;
                $rebuilt = $this->rebuildCreateViewSQL($createViewSQL, $dbName, '', $view, true);
                $rebuilt = preg_replace("/`{$dbName}`\./", '', $rebuilt);
                $lines[] = $rebuilt;
                $lines[] = "";
            }
        }

        $lines[] = "SET FOREIGN_KEY_CHECKS = 1;";
        $lines[] = "";

        return implode("\n", $lines);
    }

    public function generateFullSeedSQL(string $dbName, array $tables, array $docIds = []): string
    {
        $cleanTables = [];
        foreach ($tables as $t) {
            $t = trim((string)$t);
            if ($t !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $t) && !in_array($t, $cleanTables, true)) {
                $cleanTables[] = $t;
            }
        }

        $body = !empty($cleanTables) ? $this->exportTablesSeedSQL($dbName, $cleanTables) : '';
        if (!empty($docIds)) {
            $docSql = $this->exportDocsSeedSQL($dbName, $docIds);
            if ($docSql !== '') {
                $body = (trim($body) !== '' ? rtrim($body) . "\n\n" : '') . $docSql;
            }
        }

        $singletonSql = $this->exportSingletonCounterInitializersSQL($dbName);
        if ($singletonSql !== '') {
            $body = (trim($body) !== '' ? rtrim($body) . "\n\n" : '') . $singletonSql;
        }

        $lines = [];
        $lines[] = "-- ============================================================";
        $lines[] = "-- Full Seed Data Rollout SQL";
        $lines[] = "-- Database : {$dbName}";
        $lines[] = "-- Tables   : " . (!empty($cleanTables) ? implode(', ', $cleanTables) : '(none)');
        $lines[] = "-- Docs     : " . (!empty($docIds) ? count($docIds) . " selected" : '(none)');
        $lines[] = "-- Generated: " . gmdate('Y-m-d H:i:s') . " UTC";
        $lines[] = "-- ============================================================";
        $lines[] = "";
        $lines[] = "SET NAMES utf8mb4;";
        $lines[] = "SET FOREIGN_KEY_CHECKS = 0;";
        $lines[] = "";
        if (trim($body) !== '') {
            $lines[] = rtrim($body);
            $lines[] = "";
        } else {
            $lines[] = "-- (No rows found in selected seed tables or documentation articles)";
            $lines[] = "";
        }
        $lines[] = "SET FOREIGN_KEY_CHECKS = 1;";
        $lines[] = "";

        return implode("\n", $lines);
    }

    public function parseRolloutSQL(string $sql): array
    {
        $result = ['tables' => [], 'views' => [], 'foreign_keys' => []];

        foreach (self::splitSqlStatements($sql) as $stmt) {
            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/is', $stmt, $m)) {
                $result['tables'][$m[1]] = $stmt . ';';
            } elseif (preg_match('/^ALTER\s+TABLE\s+`([^`]+)`\s+ADD\s+(CONSTRAINT\s+`([^`]+)`\s+FOREIGN\s+KEY.+)$/is', $stmt, $m)) {
                $result['foreign_keys'][$m[1]][] = [
                    'name' => $m[3],
                    'sql'  => $stmt . ';',
                ];
            } elseif (preg_match('/^CREATE\s+(?:OR\s+REPLACE\s+)?(?:ALGORITHM\s*=\s*\w+\s+)?(?:DEFINER\s*=\s*[^\s]+\s+)?(?:SQL\s+SECURITY\s+\w+\s+)?VIEW\s+`([^`]+)`\s+AS\s+SELECT/is', $stmt, $m)) {
                $result['views'][$m[1]] = $stmt . ';';
            }
        }

        return $result;
    }

    public function generateUpdateRolloutSQL(string $baselineSQL, string $liveDb): array
    {
        $baseline = $this->parseRolloutSQL($baselineSQL);
        $baselineTables = array_keys($baseline['tables']);
        $baselineViews  = array_keys($baseline['views']);

        $liveTables = $this->getTables($liveDb);
        $liveViews  = $this->getViews($liveDb);

        $statements = [];

        foreach ($liveTables as $table) {
            if ($table === '_sage_migration_packages') {
                continue;
            }
            if (!in_array($table, $baselineTables, true)) {
                $createSQL = $this->getCreateTableStatement($liveDb, $table);
                if (!$createSQL) continue;
                $parsed = $this->splitForeignKeysFromCreateTable($createSQL, '', $table);
                $tableSQL = preg_replace("/`{$liveDb}`\./", '', $parsed['create_table']);
                $tableSQL = preg_replace('/\s+AUTO_INCREMENT=\d+\b/i', '', $tableSQL);
                $tableSQL = preg_replace('/^CREATE\s+TABLE\s+`/', 'CREATE TABLE IF NOT EXISTS `', $tableSQL);

                $statements[] = [
                    'type'       => 'CREATE_TABLE',
                    'table'      => $table,
                    'sql'        => $tableSQL . ";",
                    'safe'       => true,
                    'reversible' => true,
                    'priority'   => 1,
                ];

                foreach ($parsed['foreign_keys'] as $fk) {
                    $statements[] = [
                        'type'             => 'ADD_FOREIGN_KEY',
                        'table'            => $table,
                        'constraint'       => $fk['name'],
                        'sql'              => "ALTER TABLE `{$table}` ADD " . $fk['definition'] . ";",
                        'safe'             => true,
                        'reversible'       => true,
                        'priority'         => 5,
                        'referenced_table' => $fk['referenced_table'],
                    ];
                }
            }
        }

        foreach ($baselineTables as $table) {
            if (!in_array($table, $liveTables, true)) {
                $statements[] = [
                    'type'       => 'DROP_TABLE',
                    'table'      => $table,
                    'sql'        => "DROP TABLE IF EXISTS `{$table}`;",
                    'safe'       => false,
                    'reversible' => false,
                    'warning'    => 'Table exists in baseline but not in live DB',
                    'priority'   => 9,
                ];
            }
        }

        foreach ($liveTables as $table) {
            if (!in_array($table, $baselineTables, true)) continue;

            $baselineCreate = $baseline['tables'][$table] ?? '';
            $liveColumns    = $this->getColumns($liveDb, $table);
            $baselineColNames = $this->parseColumnNamesFromCreateSQL($baselineCreate);

            foreach ($liveColumns as $col) {
                if (!in_array($col['COLUMN_NAME'], $baselineColNames, true)) {
                    $statements[] = [
                        'type'       => 'ADD_COLUMN',
                        'table'      => $table,
                        'column'     => $col['COLUMN_NAME'],
                        'sql'        => $this->generateAddColumnSQLNoDb($table, $col),
                        'safe'       => true,
                        'reversible' => false,
                        'priority'   => 2,
                    ];
                }
            }

            $liveColNames = array_column($liveColumns, 'COLUMN_NAME');
            foreach ($baselineColNames as $bcName) {
                if (!in_array($bcName, $liveColNames, true)) {
                    $statements[] = [
                        'type'       => 'DROP_COLUMN',
                        'table'      => $table,
                        'column'     => $bcName,
                        'sql'        => "ALTER TABLE `{$table}` DROP COLUMN IF EXISTS `{$bcName}`;",
                        'safe'       => false,
                        'reversible' => false,
                        'warning'    => 'Column exists in baseline but not in live DB',
                        'priority'   => 2,
                    ];
                }
            }
        }

        foreach ($liveViews as $view) {
            $createViewSQL = $this->getCreateViewStatement($liveDb, $view);
            if (!$createViewSQL) continue;
            $rebuilt = $this->rebuildCreateViewSQL($createViewSQL, $liveDb, '', $view, true);
            $rebuilt = preg_replace("/`{$liveDb}`\./", '', $rebuilt);

            if (!in_array($view, $baselineViews, true)) {
                $statements[] = [
                    'type'       => 'CREATE_VIEW',
                    'table'      => $view,
                    'sql'        => $rebuilt,
                    'safe'       => true,
                    'reversible' => false,
                    'priority'   => 6,
                ];
            } else {
                $baselineDef = $baseline['views'][$view] ?? '';
                $norm1 = preg_replace('/\s+/', ' ', trim(preg_replace('/CREATE\s+(OR\s+REPLACE\s+)?VIEW\s+`[^`]+`\s+AS\s+/i', '', $rebuilt)));
                $norm2 = preg_replace('/\s+/', ' ', trim(preg_replace('/CREATE\s+(OR\s+REPLACE\s+)?VIEW\s+`[^`]+`\s+AS\s+/i', '', $baselineDef)));
                if (strcasecmp($norm1, $norm2) !== 0) {
                    $statements[] = [
                        'type'       => 'REPLACE_VIEW',
                        'table'      => $view,
                        'sql'        => $rebuilt,
                        'safe'       => true,
                        'reversible' => false,
                        'priority'   => 6,
                    ];
                }
            }
        }

        foreach ($baselineViews as $view) {
            if (!in_array($view, $liveViews, true)) {
                $statements[] = [
                    'type'       => 'DROP_VIEW',
                    'table'      => $view,
                    'sql'        => "DROP VIEW IF EXISTS `{$view}`;",
                    'safe'       => true,
                    'reversible' => false,
                    'priority'   => 6,
                ];
            }
        }

        usort($statements, fn($a, $b) => ($a['priority'] ?? 99) <=> ($b['priority'] ?? 99));
        return $statements;
    }

    /**
     * Preview or publish the GitHub rollout baseline:
     * - Compares source_db against rollout/init_main_structure.sql (via ShadowDB with parser fallback)
     * - Produces rollout/init_main_structure.sql (canonical structure)
     * - Produces rollout/init_main_data.sql (idempotent seed rows, docs + optional custom SQL)
     */
    public function publishRolloutBaseline(array $options): array
    {
        $projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $sourceDb    = trim((string)($options['source_db'] ?? ''));
        if ($sourceDb === '') {
            throw new Exception('source_db is required');
        }

        $seedTables      = is_array($options['seed_tables'] ?? null) ? $options['seed_tables'] : [];
        $seedDocIds      = is_array($options['seed_doc_ids'] ?? null) ? array_values(array_filter(array_map('intval', $options['seed_doc_ids']), fn($id) => $id > 0)) : [];
        $customSeedSql   = trim((string)($options['custom_seed_sql'] ?? ''));
        $overrideStructSql = $options['override_structure_sql'] ?? null;
        $overrideSeedSql   = $options['override_seed_sql'] ?? null;
        $includeModify     = (bool)($options['include_modify_column'] ?? false);
        $writeToRepo       = (bool)($options['write_to_repo'] ?? false);
        $writeStructure    = array_key_exists('write_structure', $options) ? (bool)$options['write_structure'] : $writeToRepo;
        $writeSeed         = array_key_exists('write_seed', $options) ? (bool)$options['write_seed'] : $writeToRepo;

        $structureTargetPath = $projectRoot . '/rollout/init_main_structure.sql';
        $baselineReadPath    = self::resolveCanonicalStructurePath();
        $baselineSql         = file_exists($baselineReadPath) ? (string)file_get_contents($baselineReadPath) : '';

        $diffEngine  = 'initial_full';
        $differences = [];
        $statements  = [];

        if (trim($baselineSql) === '') {
            $tables = $this->getTables($sourceDb);
            $views  = $this->getViews($sourceDb);
            $differences = [
                'missing_tables'      => array_values(array_filter($tables, fn($t) => $t !== '_sage_migration_packages')),
                'missing_columns'     => [],
                'column_changes'      => [],
                'missing_indexes'     => [],
                'missing_constraints' => [],
                'missing_views'       => $views,
                'altered_views'       => [],
            ];
            $statements = $this->generateMigrationSQL($sourceDb, '', $differences, true);
        } else {
            $shadowResult = $this->diffAgainstSqlViaShadowDb($sourceDb, $baselineSql, $includeModify);
            if ($shadowResult !== null) {
                $diffEngine  = 'shadow_db';
                $differences = $shadowResult['differences'];
                $statements  = $shadowResult['statements'];
            } else {
                $diffEngine = 'sql_parser_fallback';
                $statements = $this->generateUpdateRolloutSQL($baselineSql, $sourceDb);
                if (!$includeModify) {
                    $statements = array_values(array_filter($statements, fn($s) => ($s['type'] ?? '') !== 'MODIFY_COLUMN'));
                }
                $statements = array_values(array_filter($statements, fn($s) => !in_array($s['type'] ?? '', ['DROP_TABLE', 'DROP_COLUMN'], true)));
            }
        }

        $structureSql = (is_string($overrideStructSql) && trim($overrideStructSql) !== '')
            ? (rtrim($overrideStructSql) . "\n")
            : $this->generateFullRolloutSQL($sourceDb, true);

        if (is_string($overrideSeedSql) && trim($overrideSeedSql) !== '') {
            $seedUpdateSql = rtrim($overrideSeedSql) . "\n";
        } else {
            $seedBody = '';
            if (!empty($seedTables)) {
                $seedBody .= $this->exportTablesSeedSQL($sourceDb, $seedTables);
            }
            if (!empty($seedDocIds)) {
                $docSql = $this->exportDocsSeedSQL($sourceDb, $seedDocIds);
                if ($docSql !== '') {
                    $seedBody .= ($seedBody !== '' ? "\n" : '') . $docSql;
                }
            }
            $singletonSql = $this->exportSingletonCounterInitializersSQL($sourceDb);
            if ($singletonSql !== '') {
                $seedBody .= ($seedBody !== '' ? "\n" : '') . $singletonSql;
            }
            if ($customSeedSql !== '') {
                $seedBody .= "\n-- ---- Custom Seed SQL ----\n"
                          . rtrim($customSeedSql) . (substr(rtrim($customSeedSql), -1) === ';' ? '' : ';') . "\n";
            }

            if (trim($seedBody) !== '') {
                $seedUpdateSql = "-- ============================================================\n"
                               . "-- SAGE Idempotent Seed Update SQL\n"
                               . "-- Source DB : {$sourceDb}\n"
                               . "-- Generated : " . gmdate('Y-m-d H:i:s') . " UTC\n"
                               . "-- ============================================================\n\n"
                               . "SET FOREIGN_KEY_CHECKS = 0;\n\n"
                               . $seedBody . "\n"
                               . "SET FOREIGN_KEY_CHECKS = 1;\n";
            } else {
                $seedUpdateSql = "-- ============================================================\n"
                               . "-- SAGE Idempotent Seed Update SQL (none configured)\n"
                               . "-- Generated : " . gmdate('Y-m-d H:i:s') . " UTC\n"
                               . "-- ============================================================\n";
            }
        }

        $stats = [
            'schema_diff_statements' => count($statements),
            'missing_tables'         => count($differences['missing_tables'] ?? []),
            'missing_columns'        => count($differences['missing_columns'] ?? []),
            'column_changes'         => count($differences['column_changes'] ?? []),
            'missing_indexes'        => count($differences['missing_indexes'] ?? []),
            'missing_constraints'    => count($differences['missing_constraints'] ?? []),
            'missing_views'          => count($differences['missing_views'] ?? []),
            'altered_views'          => count($differences['altered_views'] ?? []),
            'seed_tables'            => array_values($seedTables),
            'seed_docs'              => count($seedDocIds),
        ];

        $writtenFiles = [];
        if ($writeToRepo || $writeStructure || $writeSeed) {
            $rolloutDir = $projectRoot . '/rollout';
            if (!is_dir($rolloutDir) && !mkdir($rolloutDir, 0775, true)) {
                throw new Exception("Failed to create rollout directory");
            }
            if ($writeToRepo || $writeStructure) {
                file_put_contents($structureTargetPath, $structureSql);
                @chmod($structureTargetPath, 0664);
                $writtenFiles[] = 'rollout/init_main_structure.sql';
            }
            if ($writeToRepo || $writeSeed) {
                $seedTargetPath = $rolloutDir . '/init_main_data.sql';
                file_put_contents($seedTargetPath, $seedUpdateSql);
                @chmod($seedTargetPath, 0664);
                $writtenFiles[] = 'rollout/init_main_data.sql';
            }
        }

        return [
            'source_db'       => $sourceDb,
            'baseline_file'   => str_replace($projectRoot . '/', '', $baselineReadPath),
            'diff_engine'     => $diffEngine,
            'stats'           => $stats,
            'diff_statements' => $statements,
            'structure_sql'   => $structureSql,
            'seed_update_sql' => $seedUpdateSql,
            'written'         => $writeToRepo,
            'written_files'   => $writtenFiles,
        ];
    }

    /**
     * Apply rollout/init_main_data.sql to $targetDb.
     */
    public function applySeedUpdateFile(string $targetDb, bool $dryRun = false): array
    {
        $projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $seedPath = $projectRoot . '/rollout/init_main_data.sql';
        if (!is_file($seedPath)) {
            return [
                'found'   => false,
                'dry_run' => $dryRun,
                'results' => ['success' => true, 'executed' => [], 'failed' => [], 'skipped' => [], 'warnings' => []],
            ];
        }

        $raw = (string)file_get_contents($seedPath);
        $rawStatements = self::splitSqlStatements($raw);
        $statements = [];
        foreach ($rawStatements as $sql) {
            $trimmed = trim($sql);
            if ($trimmed === '') continue;
            if (preg_match('/^(SET\s+FOREIGN_KEY_CHECKS|START\s+TRANSACTION|COMMIT|USE\s+)/i', $trimmed)) {
                continue;
            }
            $type = self::classifySqlStatement($trimmed);
            if (in_array($type, ['DROP_TABLE', 'DROP_COLUMN'], true)) {
                continue;
            }
            $table = null;
            if (preg_match('/(?:TABLE|VIEW|INTO|UPDATE)\s+(?:IF\s+(?:NOT\s+)?EXISTS\s+)?(?:`?\w+`?\.)?`?(\w+)`?/i', $trimmed, $m)) {
                $table = $m[1];
            }
            $statements[] = [
                'type'  => $type,
                'table' => $table,
                'sql'   => $trimmed . ';',
                'safe'  => true,
            ];
        }

        $targetPdo = SpwBase::getInstance()->getPDOForDatabase($targetDb);
        $mgr = new self($targetPdo, $this->logger);
        $results = $mgr->executeMigration($targetDb, $statements, $dryRun, false);

        return [
            'found'   => true,
            'dry_run' => $dryRun,
            'results' => $results,
        ];
    }

    private function diffAgainstSqlViaShadowDb(string $sourceDb, string $baselineSql, bool $includeModify): ?array
    {
        $projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $importScript = $projectRoot . '/bash/shadow_db_import.sh';
        if (!file_exists($importScript)) {
            return null;
        }

        $tmpSql = tempnam(sys_get_temp_dir(), 'sage_base_');
        if ($tmpSql === false) {
            return null;
        }
        file_put_contents($tmpSql, $baselineSql);

        $shadowDb = '_sage_pkg_base_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 8);
        $cmdCreate = 'sh ' . escapeshellarg($importScript) . ' create_and_source ' . escapeshellarg($shadowDb) . ' ' . escapeshellarg($tmpSql);
        exec($cmdCreate . ' 2>&1', $out, $ret);
        @unlink($tmpSql);

        if ($ret !== 0) {
            exec('sh ' . escapeshellarg($importScript) . ' drop ' . escapeshellarg($shadowDb) . ' 2>&1');
            return null;
        }

        try {
            $spw = SpwBase::getInstance();
            $shadowPdo = $spw->getRootPDO();
            if (!$shadowPdo) {
                try {
                    $shadowPdo = $spw->getPDOForDatabase($shadowDb, true);
                } catch (Exception $e) {
                    $shadowPdo = $spw->getPDOForDatabase($shadowDb, false);
                }
            }

            $differences = $this->compareSchemas($sourceDb, $shadowDb, $shadowPdo);
            if (!$includeModify) {
                $differences['column_changes'] = [];
            }
            $statements = $this->generateMigrationSQL($sourceDb, $shadowDb, $differences, true);
            return [
                'differences' => $differences,
                'statements'  => $statements,
            ];
        } catch (Exception $e) {
            return null;
        } finally {
            exec('sh ' . escapeshellarg($importScript) . ' drop ' . escapeshellarg($shadowDb) . ' 2>&1');
        }
    }

    public function listDatabaseTables(string $dbName): array
    {
        $stmt = $this->pdo->prepare("
            SELECT TABLE_NAME as name,
                   COALESCE(TABLE_ROWS, 0) as row_count,
                   COALESCE(DATA_LENGTH, 0) as data_length,
                   ENGINE as engine
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = ?
              AND TABLE_TYPE = 'BASE TABLE'
              AND TABLE_NAME <> '_sage_migration_packages'
            ORDER BY TABLE_NAME ASC
        ");
        $stmt->execute([$dbName]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSeedTableConfig(): array
    {
        $projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $configPath = $projectRoot . '/rollout/seed_tables.json';
        $defaults = [
            'sources' => ['sage_settings', 'sage_task_wrappers', 'scheduled_tasks', 'agent_tools', 'agent_recipes'],
            'checked' => [],
            'doc_ids' => [],
        ];

        if (!is_file($configPath)) {
            return $defaults;
        }

        $decoded = json_decode((string)file_get_contents($configPath), true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $sanitize = function($arr) {
            if (!is_array($arr)) return [];
            $out = [];
            foreach ($arr as $t) {
                $t = trim((string)$t);
                if ($t !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $t) && !in_array($t, $out, true)) {
                    $out[] = $t;
                }
            }
            return $out;
        };

        $sources = $sanitize($decoded['sources'] ?? $defaults['sources']);
        $checked = $sanitize($decoded['checked'] ?? []);
        foreach ($checked as $ct) {
            if (!in_array($ct, $sources, true)) {
                $sources[] = $ct;
            }
        }

        $docIds = [];
        if (isset($decoded['doc_ids']) && is_array($decoded['doc_ids'])) {
            foreach ($decoded['doc_ids'] as $id) {
                $id = (int)$id;
                if ($id > 0 && !in_array($id, $docIds, true)) {
                    $docIds[] = $id;
                }
            }
        }

        $docTitles = [];
        if (!empty($docIds)) {
            try {
                $placeholders = implode(',', array_fill(0, count($docIds), '?'));
                $stmt = $this->pdo->prepare("SELECT id, name FROM documentations WHERE id IN ({$placeholders})");
                $stmt->execute($docIds);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $docTitles[(int)$row['id']] = $row['name'];
                }
            } catch (\Throwable $e) {}
        }

        return [
            'sources'    => $sources,
            'checked'    => $checked,
            'doc_ids'    => $docIds,
            'doc_titles' => $docTitles,
            'updated_at' => $decoded['updated_at'] ?? null,
        ];
    }

    public function saveSeedTableConfig(array $sources, array $checked, array $docIds = []): array
    {
        $projectRoot = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $rolloutDir = $projectRoot . '/rollout';
        if (!is_dir($rolloutDir) && !mkdir($rolloutDir, 0775, true)) {
            throw new Exception("Failed to create rollout directory");
        }

        $sanitize = function(array $arr): array {
            $out = [];
            foreach ($arr as $t) {
                $t = trim((string)$t);
                if ($t !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $t) && !in_array($t, $out, true)) {
                    $out[] = $t;
                }
            }
            return $out;
        };

        $cleanSources = $sanitize($sources);
        $cleanChecked = $sanitize($checked);
        foreach ($cleanChecked as $ct) {
            if (!in_array($ct, $cleanSources, true)) {
                $cleanSources[] = $ct;
            }
        }

        $cleanDocIds = [];
        foreach ($docIds as $id) {
            $id = (int)$id;
            if ($id > 0 && !in_array($id, $cleanDocIds, true)) {
                $cleanDocIds[] = $id;
            }
        }
        sort($cleanDocIds);

        $payload = [
            'sources'    => $cleanSources,
            'checked'    => $cleanChecked,
            'doc_ids'    => $cleanDocIds,
            'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        $configPath = $rolloutDir . '/seed_tables.json';
        if (file_put_contents($configPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false) {
            throw new Exception("Failed to write rollout/seed_tables.json");
        }
        @chmod($configPath, 0664);

        $docTitles = [];
        if (!empty($cleanDocIds)) {
            try {
                $placeholders = implode(',', array_fill(0, count($cleanDocIds), '?'));
                $stmt = $this->pdo->prepare("SELECT id, name FROM documentations WHERE id IN ({$placeholders})");
                $stmt->execute($cleanDocIds);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $docTitles[(int)$row['id']] = $row['name'];
                }
            } catch (\Throwable $e) {}
        }
        $payload['doc_titles'] = $docTitles;

        return $payload;
    }

    public function getRolloutPathRewrites(): array
    {
        $rewrites = [];
        $rolloutRoot = trim((string)($_ENV['SAGE_ROLLOUT_PROJECT_ROOT'] ?? getenv('SAGE_ROLLOUT_PROJECT_ROOT') ?: ''));
        $rolloutRoot = rtrim($rolloutRoot, '/');

        if ($rolloutRoot !== '') {
            $devRaw = trim((string)($_ENV['SAGE_DEV_PROJECT_ROOT'] ?? getenv('SAGE_DEV_PROJECT_ROOT') ?: ''));
            $candidates = [];
            if ($devRaw !== '') {
                foreach (explode(',', $devRaw) as $p) {
                    $p = rtrim(trim($p), '/');
                    if ($p !== '') $candidates[] = $p;
                }
            } else {
                $projRoot = defined('PROJECT_ROOT') ? rtrim((string)PROJECT_ROOT, '/') : rtrim(dirname(__DIR__, 2), '/');
                if ($projRoot !== '') $candidates[] = $projRoot;
                $realRoot = @realpath($projRoot);
                if ($realRoot && rtrim($realRoot, '/') !== $projRoot) {
                    $candidates[] = rtrim($realRoot, '/');
                }
            }

            foreach (array_unique($candidates) as $from) {
                if ($from !== '' && $from !== $rolloutRoot) {
                    $rewrites[$from] = $rolloutRoot;
                }
            }
        }

        $extraMap = trim((string)($_ENV['SAGE_ROLLOUT_PATH_MAP'] ?? getenv('SAGE_ROLLOUT_PATH_MAP') ?: ''));
        if ($extraMap !== '') {
            foreach (preg_split('/[;\n]+/', $extraMap) as $pair) {
                $pair = trim($pair);
                if ($pair === '' || strpos($pair, '=>') === false) continue;
                [$from, $to] = array_map('trim', explode('=>', $pair, 2));
                $from = rtrim($from, '/');
                $to = rtrim($to, '/');
                if ($from !== '' && $to !== '' && $from !== $to) {
                    $rewrites[$from] = $to;
                }
            }
        }

        // Longest source paths first to avoid partial prefix replacements
        uksort($rewrites, fn($a, $b) => strlen($b) <=> strlen($a));

        $list = [];
        foreach ($rewrites as $from => $to) {
            $list[] = ['from' => $from, 'to' => $to];
        }
        return $list;
    }

    private function rewriteSeedPathValue(string $value, array $rewrites): string
    {
        foreach ($rewrites as $rw) {
            $from = $rw['from'];
            $to   = $rw['to'];
            if (strpos($value, $from) !== false) {
                $value = str_replace($from, $to, $value);
            }
            $fromEsc = str_replace('/', '\\/', $from);
            $toEsc   = str_replace('/', '\\/', $to);
            if ($fromEsc !== $from && strpos($value, $fromEsc) !== false) {
                $value = str_replace($fromEsc, $toEsc, $value);
            }
        }
        return $value;
    }

    private function exportSingletonCounterInitializersSQL(string $dbName): string
    {
        $allowedTables = $this->getTables($dbName);
        $colsByTable = $this->getAllColumnsByTable($dbName, $this->pdo);

        $singletons = [
            'audio_counter' => ['id' => 1, 'next_audio' => 1],
            'frame_counter' => ['id' => 1, 'next_frame' => 1],
            'video_counter' => ['id' => 1, 'next_video' => 1],
        ];

        $lines = [];
        foreach ($singletons as $table => $defaults) {
            if (!in_array($table, $allowedTables, true)) {
                continue;
            }
            $cols = [];
            $vals = [];
            foreach (($colsByTable[$table] ?? []) as $colMeta) {
                if (stripos((string)($colMeta['EXTRA'] ?? ''), 'GENERATED') !== false) {
                    continue;
                }
                $cName = $colMeta['COLUMN_NAME'];
                if (array_key_exists($cName, $defaults)) {
                    $cols[] = "`{$cName}`";
                    $vals[] = (string)$defaults[$cName];
                } elseif ($colMeta['IS_NULLABLE'] === 'NO' && $colMeta['COLUMN_DEFAULT'] === null) {
                    $cols[] = "`{$cName}`";
                    $vals[] = '1';
                }
            }
            if (empty($cols)) {
                continue;
            }
            if (empty($lines)) {
                $lines[] = "-- Singleton counter initializers (idempotent: initializes to 1 only if empty)";
            }
            $colList = implode(', ', $cols);
            $valList = implode(', ', $vals);
            $lines[] = "INSERT INTO `{$table}` ({$colList}) SELECT {$valList} FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `{$table}`);";
        }

        if (!empty($lines)) {
            $lines[] = "";
        }
        return implode("\n", $lines);
    }

    public function exportDocsSeedSQL(string $dbName, array $docIds): string
    {
        $cleanDocIds = array_values(array_filter(array_map('intval', $docIds), fn($id) => $id > 0));
        if (empty($cleanDocIds)) {
            return '';
        }

        try {
            $pdo = SpwBase::getInstance()->getPDOForDatabase($dbName);
        } catch (\Throwable $e) {
            $pdo = $this->pdo;
        }

        $tables = $this->getTables($dbName, $pdo);
        if (!in_array('documentations', $tables, true)) {
            return '';
        }

        $colsByTable = $this->getAllColumnsByTable($dbName, $pdo);
        $docColsMeta = $colsByTable['documentations'] ?? [];
        $cols = [];
        foreach ($docColsMeta as $colMeta) {
            if (stripos((string)($colMeta['EXTRA'] ?? ''), 'GENERATED') !== false) {
                continue;
            }
            $cols[] = $colMeta['COLUMN_NAME'];
        }
        if (empty($cols)) {
            return '';
        }

        $placeholders = implode(',', array_fill(0, count($cleanDocIds), '?'));
        $selectCols = implode(', ', array_map(fn($c) => "`{$c}`", $cols));
        $stmt = $pdo->prepare("SELECT {$selectCols} FROM `{$dbName}`.`documentations` WHERE id IN ({$placeholders}) ORDER BY id ASC");
        $stmt->execute($cleanDocIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return '';
        }

        $lines = [];

        // Check and export referenced documentation_categories first to ensure integrity
        if (in_array('documentation_categories', $tables, true)) {
            $catIds = [];
            foreach ($rows as $r) {
                if (!empty($r['category_id']) && (int)$r['category_id'] > 0) {
                    $catIds[(int)$r['category_id']] = true;
                }
            }
            $catIds = array_keys($catIds);
            if (!empty($catIds)) {
                $catPlaceholders = implode(',', array_fill(0, count($catIds), '?'));
                $catColsMeta = $colsByTable['documentation_categories'] ?? [];
                $catCols = [];
                foreach ($catColsMeta as $cm) {
                    if (stripos((string)($cm['EXTRA'] ?? ''), 'GENERATED') !== false) {
                        continue;
                    }
                    $catCols[] = $cm['COLUMN_NAME'];
                }
                if (!empty($catCols)) {
                    $catSelect = implode(', ', array_map(fn($c) => "`{$c}`", $catCols));
                    $catStmt = $pdo->prepare("SELECT {$catSelect} FROM `{$dbName}`.`documentation_categories` WHERE id IN ({$catPlaceholders}) ORDER BY id ASC");
                    $catStmt->execute($catIds);
                    $catRows = $catStmt->fetchAll(PDO::FETCH_ASSOC);
                    if (!empty($catRows)) {
                        $lines[] = "-- Categories for seed documentations (" . count($catRows) . " categories)";
                        $catUpdateCols = array_filter($catCols, fn($c) => $c !== 'id');
                        $catUpdateClause = implode(', ', array_map(fn($c) => "`{$c}` = VALUES(`{$c}`)", $catUpdateCols));
                        foreach ($catRows as $crow) {
                            $cvals = array_map(function($v) use ($pdo) {
                                if ($v === null) return 'NULL';
                                return $pdo->quote((string)$v);
                            }, array_values($crow));
                            $cvalList = implode(', ', $cvals);
                            if ($catUpdateClause !== '') {
                                $lines[] = "INSERT INTO `documentation_categories` ({$catSelect}) VALUES ({$cvalList}) ON DUPLICATE KEY UPDATE {$catUpdateClause};";
                            } else {
                                $lines[] = "INSERT IGNORE INTO `documentation_categories` ({$catSelect}) VALUES ({$cvalList});";
                            }
                        }
                        $lines[] = "";
                    }
                }
            }
        }

        $lines[] = "-- Seed documentation articles (" . count($rows) . " docs)";
        $colList = $selectCols;
        $updateCols = array_filter($cols, fn($c) => $c !== 'id');
        $updateClause = implode(', ', array_map(fn($c) => "`{$c}` = VALUES(`{$c}`)", $updateCols));
        $rewrites = $this->getRolloutPathRewrites();

        foreach ($rows as $row) {
            $vals = array_map(function($v) use ($rewrites, $pdo) {
                if ($v === null) {
                    return 'NULL';
                }
                $str = !empty($rewrites) ? $this->rewriteSeedPathValue((string)$v, $rewrites) : (string)$v;
                return $pdo->quote($str);
            }, array_values($row));
            $valList = implode(', ', $vals);
            if ($updateClause !== '') {
                $lines[] = "INSERT INTO `documentations` ({$colList}) VALUES ({$valList}) ON DUPLICATE KEY UPDATE {$updateClause};";
            } else {
                $lines[] = "INSERT IGNORE INTO `documentations` ({$colList}) VALUES ({$valList});";
            }
        }
        $lines[] = "";

        return implode("\n", $lines);
    }

    private function exportTablesSeedSQL(string $dbName, array $tables): string
    {
        $allowedTables = $this->getTables($dbName);
        $colsByTable = $this->getAllColumnsByTable($dbName, $this->pdo);
        $lines = [];
        $singletonCounters = ['audio_counter', 'frame_counter', 'video_counter'];
        foreach ($tables as $table) {
            if (!in_array($table, $allowedTables, true) || in_array($table, $singletonCounters, true)) {
                continue;
            }

            $cols = [];
            foreach (($colsByTable[$table] ?? []) as $colMeta) {
                if (stripos((string)($colMeta['EXTRA'] ?? ''), 'GENERATED') !== false) {
                    continue;
                }
                $cols[] = $colMeta['COLUMN_NAME'];
            }
            if (empty($cols)) {
                continue;
            }

            $selectCols = implode(', ', array_map(fn($c) => "`{$c}`", $cols));
            $rows = $this->pdo->query("SELECT {$selectCols} FROM `{$dbName}`.`{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) {
                continue;
            }

            $lines[] = "-- Seed rows for `{$table}` (" . count($rows) . " rows)";
            $colList = $selectCols;
            $updateCols = array_filter($cols, fn($c) => $c !== 'id');
            $updateClause = implode(', ', array_map(fn($c) => "`{$c}` = VALUES(`{$c}`)", $updateCols));

            $rewrites = $this->getRolloutPathRewrites();
            foreach ($rows as $row) {
                $vals = array_map(function($v) use ($rewrites) {
                    if ($v === null) {
                        return 'NULL';
                    }
                    $str = !empty($rewrites) ? $this->rewriteSeedPathValue((string)$v, $rewrites) : (string)$v;
                    return $this->pdo->quote($str);
                }, array_values($row));
                $valList = implode(', ', $vals);
                if ($updateClause !== '') {
                    $lines[] = "INSERT INTO `{$table}` ({$colList}) VALUES ({$valList}) ON DUPLICATE KEY UPDATE {$updateClause};";
                } else {
                    $lines[] = "INSERT IGNORE INTO `{$table}` ({$colList}) VALUES ({$valList});";
                }
            }
            $lines[] = "";
        }
        return implode("\n", $lines);
    }

    public static function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }
            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($ch === '#') {
                    $inLineComment = true;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    if ($i + 2 < $len && $sql[$i + 2] === '!') {
                        $current .= $ch;
                        continue;
                    }
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
                if ($ch === ';') {
                    if (trim($current) !== '') {
                        $statements[] = trim($current);
                    }
                    $current = '';
                    continue;
                }
            }

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                $numBs = 0;
                $k = $i - 1;
                while ($k >= 0 && $sql[$k] === '\\') {
                    $numBs++;
                    $k--;
                }
                if ($numBs % 2 === 0) {
                    $inSingle = !$inSingle;
                }
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                $numBs = 0;
                $k = $i - 1;
                while ($k >= 0 && $sql[$k] === '\\') {
                    $numBs++;
                    $k--;
                }
                if ($numBs % 2 === 0) {
                    $inDouble = !$inDouble;
                }
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            }

            $current .= $ch;
        }

        if (trim($current) !== '') {
            $statements[] = trim($current);
        }

        return $statements;
    }

    private static function classifySqlStatement(string $sql): string
    {
        if (preg_match('/^CREATE\s+TABLE/i', $sql)) return 'CREATE_TABLE';
        if (preg_match('/^CREATE\s+(?:OR\s+REPLACE\s+)?VIEW/i', $sql)) return 'CREATE_VIEW';
        if (preg_match('/^ALTER\s+TABLE.*ADD\s+COLUMN/i', $sql)) return 'ADD_COLUMN';
        if (preg_match('/^ALTER\s+TABLE.*MODIFY\s+COLUMN/i', $sql)) return 'MODIFY_COLUMN';
        if (preg_match('/^ALTER\s+TABLE.*DROP\s+COLUMN/i', $sql)) return 'DROP_COLUMN';
        if (preg_match('/^ALTER\s+TABLE.*ADD\s+(?:UNIQUE\s+|FULLTEXT\s+|SPATIAL\s+)?(?:INDEX|KEY|PRIMARY\s+KEY)/i', $sql)) return 'ADD_INDEX';
        if (preg_match('/^ALTER\s+TABLE.*ADD\s+CONSTRAINT/i', $sql)) return 'ADD_FOREIGN_KEY';
        if (preg_match('/^ALTER\s+TABLE/i', $sql)) return 'ALTER_TABLE';
        if (preg_match('/^DROP\s+TABLE/i', $sql)) return 'DROP_TABLE';
        if (preg_match('/^DROP\s+VIEW/i', $sql)) return 'DROP_VIEW';
        if (preg_match('/^INSERT\s+/i', $sql)) return 'INSERT_DATA';
        if (preg_match('/^UPDATE\s+/i', $sql)) return 'UPDATE_DATA';
        return 'SQL';
    }

    private function parseColumnNamesFromCreateSQL(string $createSQL): array
    {
        $names = [];
        preg_match_all('/^\s*`([^`]+)`\s+\w/m', $createSQL, $matches);
        foreach ($matches[1] as $name) {
            $names[] = $name;
        }
        return $names;
    }

    private function generateAddColumnSQLNoDb(string $tableName, array $column): string
    {
        return $this->generateAddColumnSQL('', $tableName, $column);
    }

    public function renderUpdateRolloutSQL(array $statements, string $liveDb): string
    {
        $lines = [];
        $lines[] = "-- ============================================================";
        $lines[] = "-- Incremental Update Rollout SQL";
        $lines[] = "-- Source DB : {$liveDb}";
        $lines[] = "-- Generated : " . gmdate('Y-m-d H:i:s') . " UTC";
        $lines[] = "-- ============================================================";
        $lines[] = "";
        $lines[] = "SET NAMES utf8mb4;";
        $lines[] = "SET FOREIGN_KEY_CHECKS = 0;";
        $lines[] = "";

        foreach ($statements as $stmt) {
            $lines[] = "-- [{$stmt['type']}] table/view: " . ($stmt['table'] ?? '?');
            if (!empty($stmt['warning'])) {
                $lines[] = "-- WARNING: {$stmt['warning']}";
            }
            $lines[] = $stmt['sql'];
            $lines[] = "";
        }

        $lines[] = "SET FOREIGN_KEY_CHECKS = 1;";
        $lines[] = "";

        return implode("\n", $lines);
    }

    // ============================================================================
    // SCHEMA INTROSPECTION METHODS
    // ============================================================================

    private function getTables(string $dbName, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->prepare("
            SELECT TABLE_NAME
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = ?
            AND TABLE_TYPE = 'BASE TABLE'
            ORDER BY TABLE_NAME
        ");
        $stmt->execute([$dbName]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function getViews(string $dbName, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->prepare("
            SELECT TABLE_NAME
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = ?
            AND TABLE_TYPE = 'VIEW'
            ORDER BY TABLE_NAME
        ");
        $stmt->execute([$dbName]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function getAllColumnsByTable(string $dbName, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->prepare("
            SELECT *
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ?
            ORDER BY TABLE_NAME, ORDINAL_POSITION
        ");
        $stmt->execute([$dbName]);
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grouped[$row['TABLE_NAME']][] = $row;
        }
        return $grouped;
    }

    private function getAllForeignKeysByTable(string $dbName, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->prepare("
            SELECT *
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

    private function getColumns(string $dbName, string $tableName, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->prepare("
            SELECT *
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
            ORDER BY ORDINAL_POSITION
        ");
        $stmt->execute([$dbName, $tableName]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getIndexes(string $dbName, string $tableName, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->prepare("SHOW INDEX FROM `{$dbName}`.`{$tableName}`");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getCreateTableStatement(string $dbName, string $tableName, ?PDO $pdo = null): ?string
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->query("SHOW CREATE TABLE `{$dbName}`.`{$tableName}`");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['Create Table'] ?? null;
    }

    private function getCreateViewStatement(string $dbName, string $viewName, ?PDO $pdo = null): ?string
    {
        $pdo = $pdo ?: $this->pdo;
        $stmt = $pdo->query("SHOW CREATE VIEW `{$dbName}`.`{$viewName}`");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['Create View'] ?? null;
    }

    // ============================================================================
    // SQL GENERATION HELPERS
    // ============================================================================

    private function generateAddColumnSQL(string $dbName, string $tableName, array $column): string
    {
        $prefix = $dbName !== '' ? "`{$dbName}`." : '';
        $sql = "ALTER TABLE {$prefix}`{$tableName}` ADD COLUMN `{$column['COLUMN_NAME']}` {$column['COLUMN_TYPE']}";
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

    private function generateModifyColumnSQL(string $dbName, string $tableName, array $column): string
    {
        $prefix = $dbName !== '' ? "`{$dbName}`." : '';
        $sql = "ALTER TABLE {$prefix}`{$tableName}` MODIFY COLUMN `{$column['COLUMN_NAME']}` {$column['COLUMN_TYPE']}";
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

        if (stripos($trimmed, 'current_timestamp') !== false ||
            stripos($trimmed, 'now()') !== false) {
            return ' DEFAULT ' . $trimmed;
        }

        $unquoted = $trimmed;
        if (strlen($trimmed) >= 2 && $trimmed[0] === "'" && $trimmed[strlen($trimmed) - 1] === "'") {
            $unquoted = str_replace(["\\'", "''"], "'", substr($trimmed, 1, -1));
        }

        if (preg_match('/^(int|integer|tinyint|smallint|mediumint|bigint|decimal|numeric|float|double|real|bit)/i', $columnType)) {
            if (is_numeric($unquoted)) {
                return ' DEFAULT ' . $unquoted;
            }
        }

        return ' DEFAULT ' . $this->pdo->quote($unquoted);
    }

    private function generateAddIndexSQL(string $dbName, string $tableName, array $index, ?array $allColumns = null): string
    {
        $prefix = $dbName !== '' ? "`{$dbName}`." : '';
        $indexName = $index['Key_name'];

        if ($allColumns && count($allColumns) > 0) {
            usort($allColumns, fn($a, $b) => ((int)($a['Seq_in_index'] ?? 0)) <=> ((int)($b['Seq_in_index'] ?? 0)));
            $columnNames = array_map(function($col) {
                $part = !empty($col['Sub_part']) ? "({$col['Sub_part']})" : '';
                return "`{$col['Column_name']}`{$part}";
            }, $allColumns);
            $columnList = implode(', ', $columnNames);
        } else {
            $part = !empty($index['Sub_part']) ? "({$index['Sub_part']})" : '';
            $columnList = "`{$index['Column_name']}`{$part}";
        }

        if ($indexName === 'PRIMARY') {
            return "ALTER TABLE {$prefix}`{$tableName}` ADD PRIMARY KEY ({$columnList});";
        }
        $indexType = strtoupper((string)($index['Index_type'] ?? ''));
        if ($indexType === 'FULLTEXT') {
            return "ALTER TABLE {$prefix}`{$tableName}` ADD FULLTEXT INDEX `{$indexName}` ({$columnList});";
        }
        if ($indexType === 'SPATIAL') {
            return "ALTER TABLE {$prefix}`{$tableName}` ADD SPATIAL INDEX `{$indexName}` ({$columnList});";
        }
        if ((int)$index['Non_unique'] === 0) {
            return "ALTER TABLE {$prefix}`{$tableName}` ADD UNIQUE INDEX `{$indexName}` ({$columnList});";
        }
        return "ALTER TABLE {$prefix}`{$tableName}` ADD INDEX `{$indexName}` ({$columnList});";
    }

    private function generateAddForeignKeySQL(string $dbName, string $tableName, array $fk): string
    {
        $prefix = $dbName !== '' ? "`{$dbName}`." : '';
        $onDelete = (!empty($fk['DELETE_RULE']) && $fk['DELETE_RULE'] !== 'RESTRICT') ? ' ON DELETE ' . $fk['DELETE_RULE'] : '';
        $onUpdate = (!empty($fk['UPDATE_RULE']) && $fk['UPDATE_RULE'] !== 'RESTRICT') ? ' ON UPDATE ' . $fk['UPDATE_RULE'] : '';
        return sprintf(
            "ALTER TABLE %s`%s` ADD CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`%s`)%s%s;",
            $prefix,
            $tableName,
            $fk['CONSTRAINT_NAME'],
            $fk['COLUMN_NAME'],
            $fk['REFERENCED_TABLE_NAME'],
            $fk['REFERENCED_COLUMN_NAME'],
            $onDelete,
            $onUpdate
        );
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

        $replaceStr = $orReplace ? 'CREATE OR REPLACE' : 'CREATE';
        $dbPrefix = $targetDb !== '' ? "`{$targetDb}`." : '';
        $statement = preg_replace(
            '/^CREATE(.*?)VIEW `[^`]+`\.`[^`]+`/i',
            "{$replaceStr} VIEW {$dbPrefix}`{$viewName}`",
            $createViewStatement
        );

        if ($sourceDb !== '') {
            $statement = preg_replace("/`{$sourceDb}`\./i", '', $statement);
        }

        return rtrim($statement, ' ;') . ';';
    }

    // ============================================================================
    // COMPARISON HELPERS
    // ============================================================================

    private function columnsAreDifferent(array $col1, array $col2): bool
    {
        $default1 = $this->normalizeDefault($col1['COLUMN_DEFAULT'] ?? null);
        $default2 = $this->normalizeDefault($col2['COLUMN_DEFAULT'] ?? null);

        if (strcasecmp($col1['COLUMN_TYPE'], $col2['COLUMN_TYPE']) !== 0) {
            return true;
        }
        if ($col1['IS_NULLABLE'] !== $col2['IS_NULLABLE']) {
            return true;
        }
        if ($default1 !== $default2) {
            return true;
        }

        $extra1 = strtolower(trim(preg_replace('/\bDEFAULT_GENERATED\b/i', '', (string)($col1['EXTRA'] ?? ''))));
        $extra2 = strtolower(trim(preg_replace('/\bDEFAULT_GENERATED\b/i', '', (string)($col2['EXTRA'] ?? ''))));
        if ($extra1 !== $extra2) {
            return true;
        }

        return false;
    }

    private function viewDefinitionsAreDifferent(?string $def1, ?string $def2, string $db1, string $db2): bool
    {
        if ($def1 === null || $def2 === null) {
            return $def1 !== $def2;
        }

        $select1 = preg_match('/AS\s+(SELECT.*)/is', $def1, $matches) ? $matches[1] : '';
        $select2 = preg_match('/AS\s+(SELECT.*)/is', $def2, $matches) ? $matches[1] : '';

        $normalized1 = preg_replace('/\s+/', ' ', trim(preg_replace("/`{$db1}`\./i", '', $select1)));
        $normalized2 = preg_replace('/\s+/', ' ', trim(preg_replace("/`{$db2}`\./i", '', $select2)));

        return strcasecmp($normalized1, $normalized2) !== 0;
    }

    private function normalizeDefault($default): ?string
    {
        if ($default === null) {
            return null;
        }

        $normalized = trim((string)$default);
        if (strlen($normalized) >= 2 && $normalized[0] === "'" && $normalized[strlen($normalized) - 1] === "'") {
            $normalized = str_replace(["\\'", "''"], "'", substr($normalized, 1, -1));
        }

        if (strtoupper($normalized) === 'NULL') {
            return null;
        }

        if (stripos($normalized, 'current_timestamp') !== false) {
            return 'CURRENT_TIMESTAMP';
        }

        return $normalized;
    }

    private function groupIndexesByName(array $indexes): array
    {
        $grouped = [];
        foreach ($indexes as $idx) {
            $grouped[$idx['Key_name']][] = $idx;
        }
        return $grouped;
    }

    private function foreignKeyExists(array $needle, array $haystack): bool
    {
        foreach ($haystack as $fk) {
            if ($fk['CONSTRAINT_NAME'] === $needle['CONSTRAINT_NAME']) {
                return true;
            }
        }
        return false;
    }

    private function log(string $level, string $message, array $context = []): void
    {
        if ($this->logger) {
            $method = strtolower($level);
            if (method_exists($this->logger, $method)) {
                $this->logger->$method([$message => $context]);
            }
        }
    }
}