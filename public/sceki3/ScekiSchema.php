<?php
// public/sceki3/ScekiSchema.php
// Idempotent DDL for all sceki_* tables. Never touches existing production tables.
declare(strict_types=1);

class ScekiSchema
{
    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;

        // 1. Bidirectional Rosetta Stone: kg_nodes <-> continuity_entities
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sceki_kg_tag_map (
                id INT(11) NOT NULL AUTO_INCREMENT,
                tag_name VARCHAR(50) NOT NULL,
                kg_node_id INT(11) NOT NULL,
                continuity_entity_id INT(11) DEFAULT NULL,
                entity_role VARCHAR(50) NOT NULL DEFAULT 'character',
                frame_id INT(11) DEFAULT NULL,
                sync_mode ENUM('linked','kg_master','tag_master') NOT NULL DEFAULT 'linked',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sceki_tag_name (tag_name),
                KEY idx_sceki_kg_node (kg_node_id),
                KEY idx_sceki_cont_entity (continuity_entity_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        // 2. Unified configurable ingredient registry (ANV_* & MVC_* directives)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sceki_ingredients (
                id INT(11) NOT NULL AUTO_INCREMENT,
                source_table VARCHAR(64) NOT NULL,
                source_id INT(11) DEFAULT NULL,
                category_slug VARCHAR(64) NOT NULL DEFAULT 'custom',
                label VARCHAR(150) NOT NULL,
                prompt_directive TEXT NOT NULL,
                continuity_tag VARCHAR(50) DEFAULT NULL,
                icon VARCHAR(16) NOT NULL DEFAULT '🎬',
                sort_order INT(11) NOT NULL DEFAULT 0,
                is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_sceki_ing_src (source_table, source_id),
                KEY idx_sceki_ing_cat (category_slug, active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        // 3. Project-specific overrides for ANV_* & MVC_* vocabulary tags
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sceki_vocab_overrides (
                id INT(11) NOT NULL AUTO_INCREMENT,
                project_prefix VARCHAR(16) NOT NULL,
                continuity_tag VARCHAR(50) NOT NULL,
                override_mode ENUM('replace','append') NOT NULL DEFAULT 'replace',
                prompt_override TEXT NOT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sceki_proj_tag (project_prefix, continuity_tag),
                KEY idx_sceki_vo_tag (continuity_tag)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        // 4. Saved Scene Kitchen v3 recipes
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sceki_recipes (
                id INT(11) NOT NULL AUTO_INCREMENT,
                name VARCHAR(150) NOT NULL,
                project_category_id INT(11) DEFAULT NULL,
                recipe_json LONGTEXT NOT NULL,
                notes TEXT DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_sceki_rec_cat (project_category_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        // 5. Full cook provenance & Continuity JSON history
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sceki_cook_history (
                id INT(11) NOT NULL AUTO_INCREMENT,
                sketch_id INT(11) NOT NULL,
                sketch_name VARCHAR(100) NOT NULL,
                description_raw LONGTEXT NOT NULL,
                description_expanded LONGTEXT NOT NULL,
                continuity_payload_json LONGTEXT DEFAULT NULL,
                kg_node_ids_json TEXT DEFAULT NULL,
                used_tags_json TEXT DEFAULT NULL,
                linked_to_kg TINYINT(1) NOT NULL DEFAULT 0,
                batch_key VARCHAR(64) DEFAULT NULL,
                source_mode VARCHAR(32) NOT NULL DEFAULT 'studio',
                desc_gen_id INT(11) DEFAULT NULL,
                name_gen_id INT(11) DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_sceki_hist_sketch (sketch_id),
                KEY idx_sceki_hist_batch (batch_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        try {
            $cols = $pdo->query("SHOW COLUMNS FROM sceki_cook_history")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('batch_key', $cols, true)) {
                $pdo->exec("ALTER TABLE sceki_cook_history ADD COLUMN batch_key VARCHAR(64) DEFAULT NULL AFTER linked_to_kg, ADD KEY idx_sceki_hist_batch (batch_key)");
            }
            if (!in_array('source_mode', $cols, true)) {
                $pdo->exec("ALTER TABLE sceki_cook_history ADD COLUMN source_mode VARCHAR(32) NOT NULL DEFAULT 'studio' AFTER batch_key");
            }
        } catch (\Throwable $e) {}

        // Ensure sketch_frames exists (matches continuity_crud.php)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sketch_frames (
                sketch_id INT(11) NOT NULL,
                frame_id INT(11) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (sketch_id, frame_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        $done = true;
    }
}