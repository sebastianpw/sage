<?php
// src/Service/Tools/ToolProviderInterface.php
namespace App\Service\Tools;

interface ToolProviderInterface
{
    /**
     * Return tool definition arrays for this module.
     *
     * Each item may contain:
     *   - name (string, required)
     *   - category (string, default 'general')
     *   - autoload ('always'|'on_demand', default 'on_demand')
     *   - tool_type ('builtin'|'php_service'|'shell_template'|'sql_query'|'http_webhook'|'generator_config')
     *   - description (string, required)
     *   - is_enabled (bool, default true)
     *   - is_builtin (bool, default false)
     *   - config (array, mapped to handler_config_json)
     *   - parameters (array, JSON Schema mapped to parameters_json)
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDefinitions(): array;
}
