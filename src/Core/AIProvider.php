<?php

namespace App\Core;

/**
 * AIProvider - Centralized AI Communication Module
 * 
 * Provides unified interface for communicating with various AI providers:
 * - Cerebras API (New)
 * - Cohere API
 * - Mistral API
 * - Groq API
 * - OpenRouter API (New)
 * - Pollinations API
 * - Google Gemini (Generative Language API) — minimal integration
 * 
 * Handles authentication, error handling, and response parsing for all providers.
 *
 * NOTE: Local Ollama integration (LOCAL_MODELS) added non-invasively.
 */
class AIProvider
{
    // Add this after the other model constants
    public const DEFAULT_MODEL = 'openai';
    public const TTS_DEFAULT_MODEL = 'hexgrad/kokoro-82m';
public const POLLINATIONS_DEFAULT_MAX_TOKENS = 65536;
    public const POLLINATIONS_CLAUDE_MAX_TOKENS = 64000;
    public const POLLINATIONS_128K_MAX_TOKENS = 128000;
    public const POLLINATIONS_MAX_TOKENS_OVERRIDE = null; // set int to override globally

    // Models verified to support 128,000 output/completion tokens on Pollinations
    public const POLLINATIONS_128K_MODELS = [
        'deepseek/deepseek-v4.1-flash-1017',
        'deepseek/deepseek-v4.1-flash',
        'deepseek',
    ];

    public static function getPollinationsMaxTokensForModel(string $model): int
    {
        if (self::POLLINATIONS_MAX_TOKENS_OVERRIDE !== null) {
            return (int)self::POLLINATIONS_MAX_TOKENS_OVERRIDE;
        }
        $lower = strtolower(trim($model));
        foreach (self::POLLINATIONS_128K_MODELS as $w) {
            $wl = strtolower(trim($w));
            if ($lower === $wl || str_starts_with($lower, $wl . '-') || str_starts_with($lower, $wl . ':')) {
                return self::POLLINATIONS_128K_MAX_TOKENS;
            }
        }
        if (str_contains($lower, 'claude')) {
            return self::POLLINATIONS_CLAUDE_MAX_TOKENS;
        }
        return self::POLLINATIONS_DEFAULT_MAX_TOKENS;
    }

    public static function isContentFilterError(string $message): bool
    {
        $msg = strtolower($message);
        return str_contains($msg, 'http 422')
            || str_contains($msg, 'data_inspection_failed')
            || str_contains($msg, 'inappropriate content')
            || str_contains($msg, 'unprocessable_entity')
            || str_contains($msg, 'content_filter')
            || str_contains($msg, 'content management policy')
            || str_contains($msg, 'considered high risk')
            || str_contains($msg, 'safety filter');
    }

    public static function isTransientError(string $message): bool
    {
        $msg = strtolower($message);
        return str_contains($msg, '504')
            || str_contains($msg, '502')
            || str_contains($msg, '503')
            || str_contains($msg, '500')
            || str_contains($msg, '429')
            || str_contains($msg, '408')
            || str_contains($msg, 'timeout')
            || str_contains($msg, 'timed out')
            || str_contains($msg, 'gateway')
            || str_contains($msg, 'curl')
            || str_contains($msg, 'empty reply')
            || str_contains($msg, 'connection reset');
    }

    // Local Ollama-backed models (default suggestions / known local names)
    // You can extend this list or manage models dynamically via getLocalModels().
    private const LOCAL_MODELS = [
        'deepseek-r1:1.5b',
        'qwen2.5:0.5b',
        'qwen3:0.6b'
        // add more local model IDs you expect to run under Ollama here
    ];

    // Known Groq model identifiers
    // Restored Groq variants to run in parallel with Cerebras
    private const GROQ_MODELS = [
        'llama-3.3-70b-versatile',
        'openai/gpt-oss-120b',
        'allam-2-7b',
        'moonshotai/kimi-k2-instruct-0905',
        'qwen/qwen3-32b',
        'llama-3.1-8b-instant',
        'groq/compound',
        'moonshotai/kimi-k2-instruct',
        'meta-llama/llama-4-scout-17b-16e-instruct',
        'groq/compound-mini',
        'openai/gpt-oss-20b',
        'meta-llama/llama-4-maverick-17b-128e-instruct',
    ];

    private const OPENROUTER_MODELS = [
        'openrouter/free',
        'tencent/hy3:free',
        'nvidia/nemotron-3-ultra-550b-a55b:free',
        'poolside/laguna-m.1:free',
        'nvidia/nemotron-3-super-120b-a12b:free',
        'cohere/north-mini-code:free',
        'poolside/laguna-xs-2.1:free',
        'nvidia/nemotron-3-nano-30b-a3b:free',
        'google/gemma-4-31b-it:free',
        'openai/gpt-oss-120b:free',
        'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free',
        'openai/gpt-oss-20b:free',
        'nvidia/nemotron-nano-9b-v2:free',
        'nvidia/nemotron-nano-12b-v2-vl:free',
        'nvidia/llama-nemotron-embed-vl-1b-v2:free',
        'google/gemma-4-26b-a4b-it:free',
    ];

    // New: Cerebras model identifiers
    // These keys differ slightly from Groq (no 'versatile' suffix or 'openai/' prefix)
    private const CEREBRAS_MODELS = [
        'qwen-3-235b-a22b-instruct-2507',
        'zai-glm-4.7',
        'gpt-oss-120b',
    ];

    private const QWEN_MODELS = [
        'qwen/qwen2-7b-instruct-awq',
        'qwen/Qwen2.5-7B-Instruct-AWQ',
        'qwen/Qwen2.5-14B-Instruct-AWQ',
        'qwen/Qwen2.5-32B-Instruct-AWQ',
        'qwen/Qwen2.5-Coder-14B-Instruct-AWQ',
        'internlm/internlm2-chat-7b-4bits',
        'internlm/internlm2-chat-20b-4bits',
        'internlm/internlm2_5-20b-chat-4bit-awq',
    ];

    // We dynamically fetch Pollinations models instead of hardcoding them
    private static ?array $pollinationsModelsCache = null;
    private static ?array $pollinationsFreeModelsCache = ['openai', 'openai-fast'];

    private static function getPollinationsModels(): array
    {
        if (self::$pollinationsModelsCache !== null) {
            return self::$pollinationsModelsCache;
        }

        self::$pollinationsModelsCache = [];
        
        try {
            // Updated to the current unified API endpoint for text models
            $ch = curl_init('https://gen.pollinations.ai/text/models');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
                $data = json_decode($response, true);
                if (is_array($data)) {
                    // Support standard array or OpenAI-compatible { "data": [...] }
                    $items = isset($data['data']) ? $data['data'] : $data;
                    foreach ($items as $item) {
                        if (is_array($item)) {
                            // The new catalog uses 'id' (e.g., publisher/model), fallback to 'name'
                            if (isset($item['id'])) {
                                self::$pollinationsModelsCache[] = $item['id'];
                            } elseif (isset($item['name'])) {
                                self::$pollinationsModelsCache[] = $item['name'];
                            }
                        } elseif (is_string($item)) {
                            self::$pollinationsModelsCache[] = $item;
                        }
                    }
                }
            }
        } catch (\Throwable $t) {
            // Fail silently and use fallback
        }

        if (empty(self::$pollinationsModelsCache)) {
            // Fallback to preserve existing functionality if API is unreachable
            self::$pollinationsModelsCache = [
                'nova-fast', 'claude-fable-5', 'claude-large', 'claude-opus-4.7', 'gemini-large',
                'gpt-5.5', 'gpt-5.4-mini', 'openai-large', 'openai-reasoning', 'minimax',
                'gemini', 'gemini-search', 'grok', 'qwen-coder', 'qwen-large', 'claude-fast',
                'claude', 'glm', 'deepseek'
            ];
        }

        // Deduplicate and remove explicitly free models from the dynamic list
        self::$pollinationsModelsCache = array_values(array_diff(
            array_unique(self::$pollinationsModelsCache), 
            self::$pollinationsFreeModelsCache
        ));

        return self::$pollinationsModelsCache;
    }

    private static function getPollinationsFreeModels(): array
    {
        return self::$pollinationsFreeModelsCache;
    }

    private const GEMINI_MODELS = [
        'gemini-2.5-flash-lite',
        'gemini-2.0-flash-lite',
    ];

    private const ANTHROPIC_MODELS = [
        'claude-haiku-4-5-20251001',
        'claude-sonnet-4-5-20250929',
        'claude-opus-4-1-20250805',
        'claude-opus-4-20250514',
        'claude-sonnet-4-20250514',
        'claude-3-7-sonnet-20250219',
        'claude-3-5-haiku-20241022',
        'claude-3-haiku-20240307',
    ];

    private const MISTRAL_MODELS = [
        'codestral-2508',
        'mistral-large-2411',
        'mistral-medium-2508',
        'mistral-small-2506',
        'magistral-medium-2509',
        'ministral-8b-2410',
    ];

    private const COHERE_MODELS = [
        'command-a-03-2025',
        'command-r7b-12-2024',
        'command-r-plus-08-2024',
        'command-a-reasoning-08-2025',
    ];

    private ?FileLogger $logger = null;

    /**
     * Get the default model for general use
     */
    public static function getDefaultModel(): string
    {
        return self::DEFAULT_MODEL;
    }

    public static function getAllModels(): array
    {
        $allConstants = array_merge(
            self::getPollinationsFreeModels(),
            self::getPollinationsModels(),
            self::CEREBRAS_MODELS,
            self::GEMINI_MODELS,
            self::MISTRAL_MODELS,
            self::GROQ_MODELS,
            self::COHERE_MODELS,
            self::OPENROUTER_MODELS,
            self::QWEN_MODELS,
            self::LOCAL_MODELS // include local models
        );

        return $allConstants;
    }
    
    public function __construct(?FileLogger $logger = null)
    {
        $this->logger = $logger;
    }

    /**
     * Return the canonical model catalog used by the UI and CLI.
     */
    public static function getModelCatalog(): array
    {
        // Humanize short name helper
        $humanize = function (string $id): string {
            $base = preg_replace('#^.*/#', '', $id);
            $base = str_replace(['-', '_'], ' ', $base);
            $prefix = strstr($id, '/', true);
            $label = trim(($prefix ? ucfirst($prefix) . ' ' : '') . $base);
            $label = preg_replace('/\s+/', ' ', $label);
            return mb_convert_case($label, MB_CASE_TITLE);
        };
        
        $cerebras = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::CEREBRAS_MODELS);
        $cohere = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::COHERE_MODELS);
        $mistral = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::MISTRAL_MODELS);
        $anthropic = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::ANTHROPIC_MODELS);
        $groq = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::GROQ_MODELS);
        $openrouter = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::OPENROUTER_MODELS);
        $qwen_local = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::QWEN_MODELS);
        $pollinations_seed = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::getPollinationsModels());
        $pollinations_free = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::getPollinationsFreeModels());
        $gemini_text = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::GEMINI_MODELS);
        $local = array_map(fn($m) => ['id' => $m, 'name' => $humanize($m)], self::LOCAL_MODELS);

        return [
            'Pollinations API - Free' => $pollinations_free,
            'Pollinations API - Seed' => $pollinations_seed,
            'Cerebras API' => $cerebras,
            'Gemini Text / Coding Models' => $gemini_text,
            'Mistral API' => $mistral,
            'Groq API' => $groq,
            'OpenRouter Free Models' => $openrouter,
            'Cohere API' => $cohere,
            'Qwen / InternLM (Local via zrok)' => $qwen_local,
            'Local (Ollama)' => $local
        ];
    }
    
    /**
     * Main entry point: Send a message to an AI model and get a response
     */
    public function sendMessage(string $model, array $messages, array $options = []): string
    {
        $this->log('info', 'AI request', [
            'model' => $model,
            'message_count' => count($messages),
            'options' => $options
        ]);

        if ($this->isOpenRouterModel($model)) {
            return $this->sendToOpenRouterApi($model, $messages, $options);
        }

        if ($this->isPollinationsModel($model)) {
            return $this->sendToPollinationsApi($model, $messages, $options);
        }

        if ($this->isCerebrasModel($model)) {
            return $this->sendToCerebrasApi($model, $messages, $options);
        } elseif ($this->isCohereModel($model)) {
            return $this->sendToCohereApi($model, $messages, $options);
        } elseif ($this->isMistralModel($model)) {
            return $this->sendToMistralApi($model, $messages, $options);
        } elseif ($this->isGroqModel($model)) {
            return $this->sendToGroqApi($model, $messages, $options);
        } elseif ($this->isAnthropicModel($model)) {
            return $this->sendToAnthropicApi($model, $messages, $options);
        } elseif ($this->isGoogleModel($model)) {
            return $this->sendToGoogleApi($model, $messages, $options);
        } elseif ($this->isLocalOllamaModel($model)) {
            return $this->sendToLocalOllama($model, $messages, $options);
        } elseif ($this->isQwenLocalModel($model)) {
            return $this->sendToQwenLocal($model, $messages, $options);
        } else {
            return $this->sendToPollinationsApi($model, $messages, $options);
        }
    }
        
    public function sendPrompt(string $model, string $prompt, ?string $systemPrompt = null, array $options = []): string
    {
        $messages = [];
        if ($systemPrompt !== null) {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];
        return $this->sendMessage($model, $messages, $options);
    }
    
    // ============================================================================
    // PROVIDER DETECTION
    // ============================================================================

    private function isOpenRouterModel(string $model): bool
    {
        $lower = strtolower(trim($model));
        if ($lower === 'openrouter/free') return true;
        if (strpos($lower, 'openrouter/') === 0) return true;
        if (substr($lower, -5) === ':free') return true;
        foreach (self::OPENROUTER_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        return false;
    }

    private function isPollinationsModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        $lower = strtolower($model);
        $pollAll = array_merge(self::getPollinationsModels(), self::getPollinationsFreeModels());
        $lowerPoll = array_map('strtolower', $pollAll);
        return in_array($lower, $lowerPoll, true);
    }

    private function isCerebrasModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        foreach (self::CEREBRAS_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        return false;
    }
    
    private function isGroqModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        if (stripos($model, 'groq') !== false) return true;
        foreach (self::GROQ_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        return false;
    }

    private function isGoogleModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        if ($this->isPollinationsModel($model)) return false;
        $m = strtolower($model);
        if (strpos($m, 'gemini') !== false || strpos($m, 'google') !== false) return true;
        return in_array($m, ['google', 'gemini'], true);
    }

    private function isAnthropicModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        if ($this->isPollinationsModel($model)) return false;
        foreach (self::ANTHROPIC_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        $lower = strtolower($model);
        return (strpos($lower, 'claude') !== false || strpos($lower, 'anthropic') !== false);
    }

    private function isQwenLocalModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        $m = strtolower($model);
        if ((strpos($m, 'qwen') !== false && strpos($m, 'awq') !== false) || strpos($m, 'internlm') !== false) return true;
        foreach (self::QWEN_MODELS as $qm) {
            if (strcasecmp($qm, $model) === 0) return true;
        }
        return false;
    }

    private function isMistralModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        foreach (self::MISTRAL_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        $lowerModel = strtolower($model);
        return (strpos($lowerModel, 'mistral-') === 0 || strpos($lowerModel, 'codestral-') === 0);
    }

    private function isCohereModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        foreach (self::COHERE_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        return (stripos($model, 'command') !== false);
    }

    private function isPollinationsFreeModel(string $model): bool
    {
        return in_array(strtolower($model), array_map('strtolower', self::getPollinationsFreeModels()), true);
    }

    private function isLocalOllamaModel(string $model): bool
    {
        if ($this->isOpenRouterModel($model)) return false;
        foreach (self::LOCAL_MODELS as $m) {
            if (strcasecmp($m, $model) === 0) return true;
        }
        $lower = strtolower($model);
        // Only route to local ollama if it literally contains 'ollama' or explicitly matches the local models array.
        // We do NOT blindly match 'deepseek' anymore, since Pollinations provides deepseek models!
        return (strpos($lower, 'ollama') !== false);
    }

    // ============================================================================
    // API PROVIDERS
    // ============================================================================

    private function sendToOpenRouterApi(string $model, array $messages, array $options): string
    {
        $endpoint = getenv('OPENROUTER_ENDPOINT') ?: 'https://openrouter.ai/api/v1/chat/completions';
        $apiKey = $this->getOpenRouterApiKey();
        if (empty($apiKey)) throw new \RuntimeException('OPENROUTER_API_KEY not found.');

        $payload = ['model' => $model, 'messages' => $messages];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : /*409600*/ /*128000*/ 65536;

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
            'X-OpenRouter-Title: ' . (getenv('OPENROUTER_APP_TITLE') ?: 'SPWBase')
        ];

        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'OpenRouter', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
        throw new \RuntimeException('No usable reply from OpenRouter API.');
    }

    private function getOpenRouterApiKey(): ?string { return getenv('OPENROUTER_API_KEY') ?: $this->readTokenFromHome(['.openrouter_token', '.openrouter_api_key']); }

    private function sendToCerebrasApi(string $model, array $messages, array $options): string
    {
        $endpoint = getenv('CEREBRAS_ENDPOINT') ?: 'https://api.cerebras.ai/v1/chat/completions';
        $apiKey = $this->getCerebrasApiKey();
        if (empty($apiKey)) throw new \RuntimeException('CEREBRAS_API_KEY not found.');

        $payload = ['model' => $model, 'messages' => $messages];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : /*409600*/ /*128000*/ 65536;

        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'Cerebras', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
        throw new \RuntimeException('No usable reply from Cerebras API.');
    }

    private function getCerebrasApiKey(): ?string { return getenv('CEREBRAS_API_KEY') ?: $this->readTokenFromHome(['.cerebras_api_key']); }
    
    private function sendToCohereApi(string $model, array $messages, array $options): string
    {
        $endpoint = getenv('COHERE_ENDPOINT') ?: 'https://api.cohere.ai/compatibility/v1/chat/completions';
        $apiKey = $this->getCohereApiKey();
        if (empty($apiKey)) throw new \RuntimeException('COHERE_API_KEY not found.');

        $payload = ['model' => $model, 'messages' => $messages];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;

        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'Cohere', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
        throw new \RuntimeException('No usable reply from Cohere API.');
    }

    private function getCohereApiKey(): ?string { return getenv('COHERE_API_KEY') ?: $this->readTokenFromHome(['.cohere_api_key', '.coheretoken']); }
    
    private function sendToMistralApi(string $model, array $messages, array $options): string
    {
        $endpoint = getenv('MISTRAL_ENDPOINT') ?: 'https://api.mistral.ai/v1/chat/completions';
        $apiKey = $this->getMistralApiKey();
        if (empty($apiKey)) throw new \RuntimeException('MISTRAL_API_KEY not found.');

        $payload = ['model' => $model, 'messages' => $messages];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;

        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'Mistral', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
        throw new \RuntimeException('No usable reply from Mistral API.');
    }

    private function getMistralApiKey(): ?string { return getenv('MISTRAL_API_KEY') ?: $this->readTokenFromHome(['.mistral_api_key', '.mistraltoken']); }

    private function sendToAnthropicApi(string $model, array $messages, array $options): string
    {
        $endpoint = getenv('ANTHROPIC_ENDPOINT') ?: 'https://api.anthropic.com/v1/complete';
        $apiKey = $this->getAnthropicApiKey();
        if (empty($apiKey)) throw new \RuntimeException('ANTHROPIC_API_KEY not found.');

        $promptParts = [];
        foreach ($messages as $m) {
            $role = ucfirst($m['role'] ?? 'user');
            $promptParts[] = "{$role}: {$m['content']}";
        }
        $prompt = trim(implode("\n\n", $promptParts)) . "\n\nAssistant:";

        $payload = ['model' => $model, 'prompt' => $prompt];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens_to_sample'] = isset($options['max_tokens']) ? min((int)$options['max_tokens'], 8192) : 8192;

        $headers = ['Content-Type: application/json', 'x-api-key: ' . $apiKey, 'anthropic-version: 2023-06-01'];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'Anthropic', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['completion']) && is_string($data['completion'])) return $data['completion'];
        throw new \RuntimeException('No usable reply from Anthropic.');
    }

    private function getAnthropicApiKey(): ?string { return getenv('ANTHROPIC_API_KEY') ?: $this->readTokenFromHome(['.claude_api_key', '.anthropic_api_key']); }
    
    private function sendToGroqApi(string $model, array $messages, array $options): string
    {
        $endpoint = getenv('GROQ_ENDPOINT') ?: 'https://api.groq.com/openai/v1/chat/completions';
        $apiKey = $this->getGroqApiKey();
        if (empty($apiKey)) throw new \RuntimeException('GROQ_API_KEY not found.');
        
        $payload = ['model' => $model, 'messages' => $messages];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;
        
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'Groq', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
        throw new \RuntimeException('No usable reply from Groq API.');
    }
    
    private function getGroqApiKey(): ?string { return getenv('GROQ_API_KEY') ?: $this->readTokenFromHome(['.groq_api_key', '.groqtoken']); }
    
   private function sendToPollinationsApi(string $model, array $messages, array $options): string
    {
        $isFreeModel = $this->isPollinationsFreeModel($model);
        $endpoint = 'https://gen.pollinations.ai/v1/chat/completions';
        $apiKey = $this->getPollinationsApiKey();
    
        if (empty($apiKey) && !$isFreeModel) {
            throw new \RuntimeException('No Pollinations API key found for seed model.');
        }
        
        $payload = ['model' => $model, 'messages' => $messages];
        
        if (isset($options['temperature'])) {
            $payload['temperature'] = (float)$options['temperature'];
        }

        // ==========================================
        // MASSIVE TOKEN CONTEXT (50x larger limits)
        // ==========================================
        if (isset($options['max_tokens'])) {
            $payload['max_tokens'] = (int)$options['max_tokens'];
        } else {
            // Anthropic models strictly fail if this exceeds their cap (typically 8192).
            // DeepSeek, Llama, and others will now get an incredible ~400,000 output token cap.
            $payload['max_tokens'] = self::getPollinationsMaxTokensForModel($model);
        }
        
        $headers = ['Content-Type: application/json'];
        if (!empty($apiKey)) {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }
        
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $curlMeta = [];
        try {
            $response = $this->executeCurlRequest($endpoint, $jsonPayload, $headers, 'Pollinations', (int)($options['timeout'] ?? 330), $curlMeta);
        } catch (\Throwable $ex) {
            $this->recordTelemetryCall('Pollinations', $endpoint, $model, $jsonPayload, null, $curlMeta, 'error', $ex->getMessage());
            throw $ex;
        }
        $data = json_decode($response, true);

        if (isset($data['error'])) {
            $errMsg = is_array($data['error']) ? ($data['error']['message'] ?? json_encode($data['error'])) : $data['error'];
            $this->recordTelemetryCall('Pollinations', $endpoint, $model, $jsonPayload, $response, $curlMeta, 'error', "Pollinations API Error: " . $errMsg);
            throw new \RuntimeException("Pollinations API Error: " . $errMsg);
        }

        if (isset($data['choices'][0]['message']['content'])) {
            $this->recordTelemetryCall('Pollinations', $endpoint, $model, $jsonPayload, $response, $curlMeta, 'ok');
            return $data['choices'][0]['message']['content'];
        }

        $this->recordTelemetryCall('Pollinations', $endpoint, $model, $jsonPayload, $response, $curlMeta, 'error', 'Pollinations returned no usable content.');
        throw new \RuntimeException('Pollinations returned no usable content.');
    }
    
    private function getPollinationsApiKey(): ?string { return getenv('POLLINATIONS_API_KEY') ?: $this->readTokenFromHome(['.pollinationsaitoken']); }

    private function getZrokTunnelUrl(): string
    {
        $scriptPath = \App\Core\SpwBase::getInstance()->getProjectPath() . '/bash/zrok_echo.sh';
        return trim(shell_exec('sh ' . escapeshellarg($scriptPath) . ' 2>&1'));
    }

    private function sendToQwenLocal(string $model, array $messages, array $options): string
    {
        $endpoint = $this->getZrokTunnelUrl() . '/v1/chat/completions';
        $apiKey = $this->getQwenApiKey();
        if (empty($apiKey)) throw new \RuntimeException('No Qwen API key found.');

        $payload = ['model' => $model, 'messages' => $messages];
        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;

        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'Qwen', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
        throw new \RuntimeException('Qwen FastAPI endpoint returned no usable content.');
    }

    private function getQwenApiKey(): ?string { return getenv('QWEN_API_KEY') ?: $this->readTokenFromHome(['.qwentoken']); }
    
    private function sendToGoogleApi(string $model, array $messages, array $options): string
    {
        $lower = strtolower($model);
        if ($lower === 'google' || $lower === 'gemini') {
            $model = 'gemini-2.5-flash';
        }

        $endpointBase = getenv('GEMINI_ENDPOINT') ?: 'https://generativelanguage.googleapis.com/v1beta/models';
        $endpoint = rtrim($endpointBase, '/') . '/' . $model . ':generateContent';

        $apiKey = getenv('GEMINI_API_KEY') ?: $this->readTokenFromHome(['.gemini_api_key']);
        if (empty($apiKey)) throw new \RuntimeException('GEMINI_API_KEY not found.');

        $contents = [];
        foreach ($messages as $m) {
            $role = ($m['role'] === 'assistant') ? 'model' : 'user';
            $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
        }

        $payload = ['contents' => $contents];
        $generationConfig = [];
        if (isset($options['temperature'])) $generationConfig['temperature'] = (float)$options['temperature'];
        $generationConfig['maxOutputTokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;
        
        if (!empty($generationConfig)) $payload['generationConfig'] = $generationConfig;

        $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $headers, 'GoogleGemini', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);
        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) return $data['candidates'][0]['content']['parts'][0]['text'];
        throw new \RuntimeException('No usable reply from Google Gemini.');
    }

    private function recordTelemetryCall(
        string $providerName,
        string $endpoint,
        string $requestedModel,
        string $payload,
        ?string $rawResponse,
        array $curlMeta,
        string $status,
        ?string $errorText = null
    ): void {
        try {
            $telPath = dirname(__DIR__) . '/Service/PolliTelemetry.php';
            if (!class_exists('\App\Service\PolliTelemetry', false) && is_file($telPath)) {
                require_once $telPath;
            }
            if (!class_exists('\App\Service\PolliTelemetry', false)) {
                return;
            }
            $data = is_string($rawResponse) ? json_decode($rawResponse, true) : null;
            if (!is_array($data) && !empty($curlMeta['response_body'])) {
                $data = json_decode((string)$curlMeta['response_body'], true);
            }
            $usage = is_array($data['usage'] ?? null) ? $data['usage'] : (is_array($data['usageMetadata'] ?? null) ? $data['usageMetadata'] : []);
            $resolvedModel = isset($data['model']) && is_string($data['model']) ? $data['model'] : null;
            $providerReqId = isset($data['id']) && is_string($data['id']) ? $data['id'] : null;

            \App\Service\PolliTelemetry::getInstance()->recordRequest([
                'provider' => $providerName,
                'media_type' => 'text',
                'endpoint' => $endpoint,
                'requested_model' => $requestedModel,
                'resolved_model' => $resolvedModel,
                'http_code' => $curlMeta['http_code'] ?? null,
                'status' => $status,
                'error_text' => $errorText,
                'req_bytes' => $curlMeta['req_bytes'] ?? strlen($payload),
                'resp_bytes' => $curlMeta['resp_bytes'] ?? (is_string($rawResponse) ? strlen($rawResponse) : 0),
                'usage' => $usage,
                'headers' => $curlMeta['headers'] ?? [],
                'provider_request_id' => $providerReqId,
                'started_at_ms' => $curlMeta['started_at_ms'] ?? (int)round(microtime(true) * 1000),
                'finished_at_ms' => $curlMeta['finished_at_ms'] ?? (int)round(microtime(true) * 1000),
                'duration_ms' => $curlMeta['duration_ms'] ?? 0,
            ]);
        } catch (\Throwable $ignore) {}
    }

    private function executeCurlRequest(string $endpoint, string $payload, array $headers, string $providerName, int $timeout = 330, ?array &$metaOut = null): string
    {
        $this->log('info', "{$providerName} API request", [
            'endpoint' => $endpoint,
            'payload_preview' => mb_substr($payload, 0, 1000)
        ]);
        
        $maxTimeout = max(5, $timeout);
        $wallStart = microtime(true);
        $startMs = (int)round($wallStart * 1000);
        $wallTimedOut = false;
        $respHeaders = [];

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($curl, $headerLine) use (&$respHeaders): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $k = strtolower(trim($parts[0]));
                $v = trim($parts[1]);
                if ($k !== '') {
                    $respHeaders[$k] = $v;
                }
            }
            return $len;
        });
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
        curl_setopt($ch, CURLOPT_TIMEOUT, $maxTimeout);
        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        if (defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        if (defined('CURLOPT_TCP_KEEPALIVE')) {
            curl_setopt($ch, CURLOPT_TCP_KEEPALIVE, 1);
            if (defined('CURLOPT_TCP_KEEPIDLE')) {
                curl_setopt($ch, CURLOPT_TCP_KEEPIDLE, 30);
            }
            if (defined('CURLOPT_TCP_KEEPINTVL')) {
                curl_setopt($ch, CURLOPT_TCP_KEEPINTVL, 15);
            }
        }
        curl_setopt($ch, CURLOPT_NOPROGRESS, false);
        curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, static function ($resource, $dlTotal, $dlNow, $ulTotal, $ulNow) use ($wallStart, $maxTimeout, &$wallTimedOut): int {
            if ((microtime(true) - $wallStart) >= $maxTimeout) {
                $wallTimedOut = true;
                return 1;
            }
            return 0;
        });

        $leaseFile = null;
        if (PHP_SAPI === 'cli') {
            $tmpDir = defined('PROJECT_ROOT') ? (rtrim(PROJECT_ROOT, '/') . '/temp') : dirname(__DIR__, 2) . '/temp';
            if (!is_dir($tmpDir)) @mkdir($tmpDir, 0777, true);
            $pid = getmypid();
            if ($pid > 0) {
                $leaseFile = $tmpDir . '/inflight_api_' . $pid . '.json';
                $nowTs = time();
                @file_put_contents($leaseFile, json_encode([
                    'pid' => $pid,
                    'provider' => $providerName,
                    'endpoint' => $endpoint,
                    'argv' => $_SERVER['argv'] ?? [],
                    'started_at' => $nowTs,
                    'timeout_sec' => $maxTimeout,
                    'deadline_at' => $nowTs + $maxTimeout + 30,
                ], JSON_UNESCAPED_UNICODE));
            }
        }

        $response = false;
        $curlErr = '';
        $httpCode = 0;
        try {
            $response = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } finally {
            if ($leaseFile !== null && is_file($leaseFile)) {
                @unlink($leaseFile);
            }
            $endMs = (int)round(microtime(true) * 1000);
            $metaOut = [
                'http_code' => (int)$httpCode,
                'headers' => $respHeaders,
                'req_bytes' => strlen($payload),
                'resp_bytes' => is_string($response) ? strlen($response) : 0,
                'response_body' => is_string($response) && strlen($response) <= 16384 ? $response : (is_string($response) ? substr($response, 0, 16384) : null),
                'started_at_ms' => $startMs,
                'finished_at_ms' => $endMs,
                'duration_ms' => max(0, $endMs - $startMs),
            ];
        }

        $this->log('info', "{$providerName} API response", [
            'http_code' => $httpCode,
            'curl_error' => $curlErr ?: null,
            'wall_timed_out' => $wallTimedOut,
            'elapsed_sec' => round(microtime(true) - $wallStart, 2),
            'response_length' => is_string($response) ? strlen($response) : 0
        ]);

        if ($response === false) {
            if ($wallTimedOut) {
                throw new \RuntimeException("Curl timeout calling {$providerName}: exceeded wall-clock limit of {$maxTimeout}s");
            }
            throw new \RuntimeException("Curl error calling {$providerName}: {$curlErr}");
        }
        
        if ($httpCode < 200 || $httpCode >= 300) {
            $snippet = mb_substr($response, 0, 2000);
            throw new \RuntimeException("{$providerName} returned HTTP {$httpCode}: {$snippet}");
        }
        
        return $response;
    }
    
    private function readTokenFromHome(array $candidateFilenames): ?string
    {
		$home = defined('PROJECT_ROOT') ? PROJECT_ROOT . '/token' : null;
        if (!$home) {
            $home = realpath(__DIR__ . '/../../token');
        }

        if (!$home) return null;
        
        foreach ($candidateFilenames as $fname) {
            $path = $home . '/' . $fname;
            if (is_readable($path)) {
                $content = trim(file_get_contents($path));
                if ($content !== '') return $content;
            }
        }
        
        return null;
    }

    private function log(string $level, string $message, array $context = []): void
    {
        if ($this->logger === null) return;
        $method = strtolower($level);
        if (method_exists($this->logger, $method)) {
            $this->logger->$method([$message => $context]);
        }
    }

    private function getLocalOllamaBaseUrl(): string
    {
        $env = getenv('LOCAL_OLLAMA_API_URL');
        if ($env) return rtrim($env, '/');
        
        $spw = \App\Core\SpwBase::getInstance();
        $script = $spw->getProjectPath() . '/bash/pyapi_echo.sh';
        $apiUrl = trim(shell_exec('sh ' . escapeshellarg($script)));
    
        return $apiUrl !== '' ? trim($apiUrl . '/local_ollama') : 'http://127.0.0.1:8009/local_ollama';
    }

    private function getLocalOllamaHeaders(): array
    {
        $headers = ['Content-Type: application/json'];
        $apiKey = getenv('LOCAL_LM_API_KEY') ?: $this->readTokenFromHome(['.local_lm_key', '.ollama_key']);
        if (!empty($apiKey)) {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }
        return $headers;
    }

    public function getLocalModels(): array
    {
        $base = $this->getLocalOllamaBaseUrl();
        $endpoint = $base . '/v1/models';
        try {
            $resp = $this->executeCurlRequest($endpoint, '', $this->getLocalOllamaHeaders(), 'LocalOllama', (int)($options['timeout'] ?? 330));
            $json = json_decode($resp, true);
            return $json['data'] ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function sendToLocalOllama(string $model, array $messages, array $options = []): string
    {
        $base = $this->getLocalOllamaBaseUrl();
        $endpoint = $base . '/v1/chat/completions';
        $payload = ['model' => $model, 'messages' => $messages];

        if (isset($options['temperature'])) $payload['temperature'] = (float)$options['temperature'];
        $payload['max_tokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;

        try {
            $response = $this->executeCurlRequest($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE), $this->getLocalOllamaHeaders(), 'LocalOllama', (int)($options['timeout'] ?? 330));
            $data = json_decode($response, true);
            if (isset($data['choices'][0]['message']['content'])) return $data['choices'][0]['message']['content'];
            if (isset($data['response']) && is_string($data['response'])) return $data['response'];
            throw new \RuntimeException('Local Ollama returned no usable content.');
        } catch (\Exception $e) {
            throw new \RuntimeException('Local Ollama request failed: ' . $e->getMessage());
        }
    }

    public function pullLocalModel(string $model): array
    {
        $base = $this->getLocalOllamaBaseUrl();
        $endpoint = $base . '/v1/models/pull';
        try {
            $resp = $this->executeCurlRequest($endpoint, json_encode(['model' => $model], JSON_UNESCAPED_UNICODE), $this->getLocalOllamaHeaders(), 'LocalOllamaPull');
            return json_decode($resp, true);
        } catch (\Exception $e) {
            throw new \RuntimeException("Local model pull failed: " . $e->getMessage());
        }
    }

    public function getLocalEmbeddings(string $model, array $inputs): array
    {
        $base = $this->getLocalOllamaBaseUrl();
        $endpoint = $base . '/v1/embeddings';
        try {
            $resp = $this->executeCurlRequest($endpoint, json_encode(['model' => $model, 'input' => $inputs], JSON_UNESCAPED_UNICODE), $this->getLocalOllamaHeaders(), 'LocalOllamaEmb');
            $json = json_decode($resp, true);
            $out = [];
            foreach ($json['data'] ?? [] as $item) $out[] = $item['embedding'] ?? [];
            return $out;
        } catch (\Exception $e) {
            throw new \RuntimeException("Local embeddings failed: " . $e->getMessage());
        }
    }

    // ============================================================================
    // TOOL CALLING SUPPORT (Non-breaking extension for AgentLoopEngine)
    // ============================================================================

    /**
     * Send a chat turn with optional OpenAI-compatible tool schemas and return
     * structured content + tool_calls + finish_reason + usage.
     *
     * @return array{content:string,tool_calls:array,finish_reason:?string,usage:array}
     */
    public function sendMessageWithTools(string $model, array $messages, array $tools = [], array $options = []): array
    {
        $this->log('info', 'AI tool-capable request', [
            'model' => $model,
            'message_count' => count($messages),
            'tool_count' => count($tools),
            'options' => $options
        ]);

        if ($this->isOpenRouterModel($model)) {
            $endpoint = getenv('OPENROUTER_ENDPOINT') ?: 'https://openrouter.ai/api/v1/chat/completions';
            $apiKey = $this->getOpenRouterApiKey();
            if (empty($apiKey)) throw new \RuntimeException('OPENROUTER_API_KEY not found.');
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
                'X-OpenRouter-Title: ' . (getenv('OPENROUTER_APP_TITLE') ?: 'SPWBase')
            ];
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'OpenRouter', $model, $messages, $tools, $options, /*128000*/ 65536);
        }

        if ($this->isPollinationsModel($model)) {
            $isFreeModel = $this->isPollinationsFreeModel($model);
            $endpoint = 'https://gen.pollinations.ai/v1/chat/completions';
            $apiKey = $this->getPollinationsApiKey();
            if (empty($apiKey) && !$isFreeModel) {
                throw new \RuntimeException('No Pollinations API key found for seed model.');
            }
            $headers = ['Content-Type: application/json'];
            if (!empty($apiKey)) {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            }
            $defMax = self::getPollinationsMaxTokensForModel($model);
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Pollinations', $model, $messages, $tools, $options, $defMax);
        }

        if ($this->isCerebrasModel($model)) {
            $endpoint = getenv('CEREBRAS_ENDPOINT') ?: 'https://api.cerebras.ai/v1/chat/completions';
            $apiKey = $this->getCerebrasApiKey();
            if (empty($apiKey)) throw new \RuntimeException('CEREBRAS_API_KEY not found.');
            $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Cerebras', $model, $messages, $tools, $options, /*128000*/ 65536);
        }

        if ($this->isCohereModel($model)) {
            $endpoint = getenv('COHERE_ENDPOINT') ?: 'https://api.cohere.ai/compatibility/v1/chat/completions';
            $apiKey = $this->getCohereApiKey();
            if (empty($apiKey)) throw new \RuntimeException('COHERE_API_KEY not found.');
            $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Cohere', $model, $messages, $tools, $options, 131072);
        }

        if ($this->isMistralModel($model)) {
            $endpoint = getenv('MISTRAL_ENDPOINT') ?: 'https://api.mistral.ai/v1/chat/completions';
            $apiKey = $this->getMistralApiKey();
            if (empty($apiKey)) throw new \RuntimeException('MISTRAL_API_KEY not found.');
            $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Mistral', $model, $messages, $tools, $options, 131072);
        }

        if ($this->isGroqModel($model)) {
            $endpoint = getenv('GROQ_ENDPOINT') ?: 'https://api.groq.com/openai/v1/chat/completions';
            $apiKey = $this->getGroqApiKey();
            if (empty($apiKey)) throw new \RuntimeException('GROQ_API_KEY not found.');
            $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Groq', $model, $messages, $tools, $options, 131072);
        }

        if ($this->isAnthropicModel($model)) {
            $text = $this->sendToAnthropicApi($model, $messages, $options);
            return [
                'content' => $text,
                'tool_calls' => [],
                'finish_reason' => 'stop',
                'usage' => []
            ];
        }

        if ($this->isGoogleModel($model)) {
            return $this->sendToGoogleApiWithTools($model, $messages, $tools, $options);
        }

        if ($this->isLocalOllamaModel($model)) {
            $endpoint = $this->getLocalOllamaBaseUrl() . '/v1/chat/completions';
            return $this->sendOpenAICompatibleWithTools($endpoint, $this->getLocalOllamaHeaders(), 'LocalOllama', $model, $messages, $tools, $options, 131072);
        }

        if ($this->isQwenLocalModel($model)) {
            $endpoint = $this->getZrokTunnelUrl() . '/v1/chat/completions';
            $apiKey = $this->getQwenApiKey();
            if (empty($apiKey)) throw new \RuntimeException('No Qwen API key found.');
            $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey];
            return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Qwen', $model, $messages, $tools, $options, 131072);
        }

        // Default fallback: Pollinations
        $isFreeModel = $this->isPollinationsFreeModel($model);
        $endpoint = 'https://gen.pollinations.ai/v1/chat/completions';
        $apiKey = $this->getPollinationsApiKey();
        if (empty($apiKey) && !$isFreeModel) {
            throw new \RuntimeException('No Pollinations API key found for seed model.');
        }
        $headers = ['Content-Type: application/json'];
        if (!empty($apiKey)) {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }
        $defMax = self::getPollinationsMaxTokensForModel($model);
        return $this->sendOpenAICompatibleWithTools($endpoint, $headers, 'Pollinations', $model, $messages, $tools, $options, $defMax);
    }

    private function sendOpenAICompatibleWithTools(
        string $endpoint,
        array $headers,
        string $providerName,
        string $model,
        array $messages,
        array $tools,
        array $options,
        int $defaultMaxTokens
    ): array {
        $payload = [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => isset($options['max_tokens']) ? (int)$options['max_tokens'] : $defaultMaxTokens,
        ];
        if (isset($options['temperature'])) {
            $payload['temperature'] = (float)$options['temperature'];
        }
        if (!empty($tools)) {
            $payload['tools'] = array_values($tools);
            $payload['tool_choice'] = $options['tool_choice'] ?? 'auto';
        }

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($jsonPayload === false) {
            throw new \RuntimeException("Failed to JSON-encode {$providerName} payload: " . json_last_error_msg());
        }

        $curlMeta = [];
        try {
            $response = $this->executeCurlRequest($endpoint, $jsonPayload, $headers, $providerName, (int)($options['timeout'] ?? 330), $curlMeta);
        } catch (\Throwable $ex) {
            $this->recordTelemetryCall($providerName, $endpoint, $model, $jsonPayload, null, $curlMeta, 'error', $ex->getMessage());
            throw $ex;
        }
        $data = json_decode($response, true);

        if (isset($data['error'])) {
            $errMsg = is_array($data['error']) ? ($data['error']['message'] ?? json_encode($data['error'])) : $data['error'];
            $this->recordTelemetryCall($providerName, $endpoint, $model, $jsonPayload, $response, $curlMeta, 'error', "{$providerName} API Error: " . $errMsg);
            throw new \RuntimeException("{$providerName} API Error: " . $errMsg);
        }

        if (!isset($data['choices'][0]['message'])) {
            $this->recordTelemetryCall($providerName, $endpoint, $model, $jsonPayload, $response, $curlMeta, 'error', "{$providerName} returned no usable message.");
            throw new \RuntimeException("{$providerName} returned no usable message.");
        }
        $this->recordTelemetryCall($providerName, $endpoint, $model, $jsonPayload, $response, $curlMeta, 'ok');

        $choice = $data['choices'][0];
        $msg = $choice['message'];

        $rawContent = $msg['content'] ?? '';
        if (is_array($rawContent)) {
            $parts = [];
            foreach ($rawContent as $block) {
                if (is_array($block) && isset($block['text'])) {
                    $parts[] = $block['text'];
                } elseif (is_string($block)) {
                    $parts[] = $block;
                }
            }
            $content = implode("\n", $parts);
        } else {
            $content = (string)($rawContent ?? '');
        }

        $normalizedToolCalls = [];
        if (!empty($msg['tool_calls']) && is_array($msg['tool_calls'])) {
            foreach ($msg['tool_calls'] as $idx => $tc) {
                if (!is_array($tc)) continue;
                $fn = $tc['function'] ?? [];
                $fnName = (string)($fn['name'] ?? '');
                if ($fnName === '') continue;
                $argsRaw = $fn['arguments'] ?? '{}';
                if (is_array($argsRaw)) {
                    $argsRaw = json_encode($argsRaw, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                }

                // Preserve provider-specific metadata on each tool_call item
                // (e.g. Gemini / Vertex AI extra_content.google.thought_signature or thought_signature)
                $tcNormalized = $tc;
                $tcNormalized['id'] = !empty($tc['id']) ? (string)$tc['id'] : ('call_' . uniqid() . '_' . $idx);
                $tcNormalized['type'] = 'function';
                if (!isset($tcNormalized['function']) || !is_array($tcNormalized['function'])) {
                    $tcNormalized['function'] = [];
                }
                $tcNormalized['function']['name'] = $fnName;
                $tcNormalized['function']['arguments'] = (string)$argsRaw;

                $normalizedToolCalls[] = $tcNormalized;
            }
        }

        return [
            'content' => $content,
            'tool_calls' => $normalizedToolCalls,
            'finish_reason' => $choice['finish_reason'] ?? null,
            'usage' => is_array($data['usage'] ?? null) ? $data['usage'] : [],
        ];
    }

    private function sendToGoogleApiWithTools(string $model, array $messages, array $tools, array $options): array
    {
        $lower = strtolower($model);
        if ($lower === 'google' || $lower === 'gemini') {
            $model = 'gemini-2.5-flash';
        }

        $endpointBase = getenv('GEMINI_ENDPOINT') ?: 'https://generativelanguage.googleapis.com/v1beta/models';
        $endpoint = rtrim($endpointBase, '/') . '/' . $model . ':generateContent';

        $apiKey = getenv('GEMINI_API_KEY') ?: $this->readTokenFromHome(['.gemini_api_key']);
        if (empty($apiKey)) throw new \RuntimeException('GEMINI_API_KEY not found.');

        $systemParts = [];
        $contents = [];
        foreach ($messages as $m) {
            $role = $m['role'] ?? 'user';
            $textContent = $m['content'] ?? '';
            if (is_array($textContent)) {
                $buf = [];
                foreach ($textContent as $b) {
                    if (is_array($b) && isset($b['text'])) $buf[] = $b['text'];
                }
                $textContent = implode("\n", $buf);
            }

            if ($role === 'system') {
                if ((string)$textContent !== '') {
                    $systemParts[] = ['text' => (string)$textContent];
                }
                continue;
            }

            if ($role === 'tool') {
                $fnName = $m['name'] ?? 'tool';
                $decodedResp = json_decode((string)$textContent, true);
                if (!is_array($decodedResp)) {
                    $decodedResp = ['output' => (string)$textContent];
                }
                $contents[] = [
                    'role' => 'user',
                    'parts' => [[
                        'functionResponse' => [
                            'name' => $fnName,
                            'response' => $decodedResp,
                        ]
                    ]]
                ];
                continue;
            }

            if ($role === 'assistant') {
                $parts = [];
                if ((string)$textContent !== '') {
                    $parts[] = ['text' => (string)$textContent];
                }
                if (!empty($m['tool_calls']) && is_array($m['tool_calls'])) {
                    foreach ($m['tool_calls'] as $tc) {
                        $fn = $tc['function'] ?? [];
                        $args = json_decode((string)($fn['arguments'] ?? '{}'), true);
                        if (!is_array($args)) $args = new \stdClass();
                        $part = [
                            'functionCall' => [
                                'name' => (string)($fn['name'] ?? ''),
                                'args' => $args,
                            ]
                        ];
                        $sig = $tc['extra_content']['google']['thought_signature']
                            ?? $tc['thought_signature']
                            ?? $tc['function']['thought_signature']
                            ?? null;
                        if (!empty($sig)) {
                            $part['thoughtSignature'] = $sig;
                        }
                        $parts[] = $part;
                    }
                }
                if (!empty($parts)) {
                    $contents[] = ['role' => 'model', 'parts' => $parts];
                }
                continue;
            }

            $contents[] = ['role' => 'user', 'parts' => [['text' => (string)$textContent]]];
        }

        $payload = ['contents' => $contents];
        if (!empty($systemParts)) {
            $payload['systemInstruction'] = ['parts' => $systemParts];
        }

        $generationConfig = [];
        if (isset($options['temperature'])) $generationConfig['temperature'] = (float)$options['temperature'];
        $generationConfig['maxOutputTokens'] = isset($options['max_tokens']) ? (int)$options['max_tokens'] : 131072;
        if (!empty($generationConfig)) $payload['generationConfig'] = $generationConfig;

        if (!empty($tools)) {
            $decls = [];
            foreach ($tools as $t) {
                $fn = $t['function'] ?? $t;
                $decls[] = [
                    'name' => $fn['name'],
                    'description' => $fn['description'] ?? '',
                    'parameters' => $fn['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
                ];
            }
            $payload['tools'] = [['functionDeclarations' => $decls]];
        }

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($jsonPayload === false) {
            throw new \RuntimeException("Failed to JSON-encode GoogleGemini payload: " . json_last_error_msg());
        }

        $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey];
        $response = $this->executeCurlRequest($endpoint, $jsonPayload, $headers, 'GoogleGemini', (int)($options['timeout'] ?? 330));
        $data = json_decode($response, true);

        $parts = $data['candidates'][0]['content']['parts'] ?? null;
        if (!is_array($parts)) {
            throw new \RuntimeException('No usable reply from Google Gemini.');
        }

        $textOut = [];
        $toolCalls = [];
        foreach ($parts as $idx => $p) {
            if (isset($p['text'])) {
                $textOut[] = $p['text'];
            }
            if (isset($p['functionCall']) && is_array($p['functionCall'])) {
                $fc = $p['functionCall'];
                $tc = [
                    'id' => 'gemini_call_' . uniqid() . '_' . $idx,
                    'type' => 'function',
                    'function' => [
                        'name' => (string)($fc['name'] ?? ''),
                        'arguments' => json_encode($fc['args'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    ],
                ];
                $sig = $p['thoughtSignature'] ?? $p['thought_signature'] ?? null;
                if (!empty($sig)) {
                    $tc['extra_content'] = ['google' => ['thought_signature' => $sig]];
                }
                $toolCalls[] = $tc;
            }
        }

        return [
            'content' => implode("\n", $textOut),
            'tool_calls' => $toolCalls,
            'finish_reason' => $data['candidates'][0]['finishReason'] ?? null,
            'usage' => is_array($data['usageMetadata'] ?? null) ? $data['usageMetadata'] : [],
        ];
    }

    // ============================================================================
    // TEXT-TO-SPEECH SUPPORT (Pollinations Audio API, default: hexgrad/kokoro-82m)
    // ============================================================================

    public function getPollinationsAudioCatalog(): array
    {
        $root = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $cacheFile = rtrim($root, '/') . '/temp/pollinations_audio_models_cache.json';
        $catalog = null;

        if (is_readable($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 3600) {
            $catalog = json_decode((string)@file_get_contents($cacheFile), true);
        }

        if (!is_array($catalog)) {
            try {
                $ch = curl_init('https://gen.pollinations.ai/audio/models');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 6,
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                ]);
                $resp = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($resp !== false && $code >= 200 && $code < 300) {
                    $dec = json_decode($resp, true);
                    if (is_array($dec)) {
                        $catalog = isset($dec['data']) && is_array($dec['data']) ? $dec['data'] : $dec;
                        if (!is_dir(dirname($cacheFile))) @mkdir(dirname($cacheFile), 0775, true);
                        @file_put_contents($cacheFile, json_encode($catalog));
                    }
                }
            } catch (\Throwable $e) {}
        }

        return is_array($catalog) ? $catalog : [];
    }

    public function hasPollinationsAudioModel(string $model): bool
    {
        $target = strtolower(trim($model));
        foreach ($this->getPollinationsAudioCatalog() as $item) {
            if (!is_array($item)) continue;
            $names = [];
            if (!empty($item['id'])) $names[] = strtolower((string)$item['id']);
            if (!empty($item['name'])) $names[] = strtolower((string)$item['name']);
            if (!empty($item['aliases']) && is_array($item['aliases'])) {
                foreach ($item['aliases'] as $al) $names[] = strtolower((string)$al);
            }
            if (in_array($target, $names, true)) return true;
        }
        return false;
    }

    public function getPollinationsAudioVoices(string $model = self::TTS_DEFAULT_MODEL): array
    {
        $target = strtolower(trim($model));
        foreach ($this->getPollinationsAudioCatalog() as $item) {
            if (!is_array($item)) continue;
            $names = [];
            if (!empty($item['id'])) $names[] = strtolower((string)$item['id']);
            if (!empty($item['name'])) $names[] = strtolower((string)$item['name']);
            if (!empty($item['aliases']) && is_array($item['aliases'])) {
                foreach ($item['aliases'] as $al) $names[] = strtolower((string)$al);
            }
            if (in_array($target, $names, true)) {
                $voices = $item['voices'] ?? [];
                return is_array($voices) ? array_values(array_filter(array_map('strval', $voices))) : [];
            }
        }
        return [];
    }

    public function resolveTtsVoiceForModel(string $model, string $reqVoice = 'auto', string $lang = 'en'): string
    {
        $supportedVoices = $this->getPollinationsAudioVoices($model);
        $voice = strtolower(trim($reqVoice));
        $lang = strtolower(substr(trim($lang), 0, 2)) ?: 'en';

        if ($voice !== '' && $voice !== 'auto') {
            if (!empty($supportedVoices)) {
                foreach ($supportedVoices as $sv) {
                    if (strcasecmp($sv, $voice) === 0) return $sv;
                }
            } else {
                return $voice;
            }
        }

        if (str_contains(strtolower($model), 'kokoro')) {
            $preferred = match ($lang) {
                'pt' => ['pf_dora', 'pm_alex', 'pm_santa', 'af_heart'],
                'es' => ['ef_dora', 'em_alex', 'af_heart'],
                'fr' => ['ff_siwis', 'af_heart'],
                'it' => ['if_sara', 'im_nicola', 'af_heart'],
                'ja' => ['jf_alpha', 'jm_kumo', 'af_heart'],
                default => ['af_heart', 'af_bella', 'af_nova', 'nova', 'alloy'],
            };
        } else {
            $preferred = ['sarah', 'charlotte', 'nova', 'alloy', 'shimmer', 'george', 'daniel', 'kore', 'aoede'];
        }

        if (!empty($supportedVoices)) {
            if (!str_contains(strtolower($model), 'kokoro') && $lang !== 'en') {
                foreach ($supportedVoices as $sv) {
                    $svL = strtolower($sv);
                    if (str_starts_with($svL, $lang . '-') || str_starts_with($svL, $lang . '_')) {
                        return $sv;
                    }
                }
            }
            foreach ($preferred as $cand) {
                foreach ($supportedVoices as $sv) {
                    if (strcasecmp($sv, $cand) === 0) return $sv;
                }
            }
            return $supportedVoices[0];
        }

        return $preferred[0];
    }

    /**
     * Generate MP3 speech bytes via Pollinations /v1/audio/speech.
     * Supports language-aware model/voice selection (Kokoro for EN/PT, native multilingual for DE).
     *
     * @return array{audio_bytes:string,content_type:string,model:string,voice:string,endpoint:string,http_code:int,headers:array,req_bytes:int,started_at_ms:int,finished_at_ms:int}
     */
    public function generateSpeech(string $text, array $options = []): array
    {
        $lang = strtolower(substr(trim((string)($options['lang'] ?? 'en')), 0, 2)) ?: 'en';
        $reqModel = trim((string)($options['model'] ?? 'auto'));
        $reqVoice = strtolower(trim((string)($options['voice'] ?? 'auto')));
        $format = strtolower(trim((string)($options['response_format'] ?? 'mp3'))) ?: 'mp3';
        $timeout = max(10, min(90, (int)($options['timeout'] ?? 40)));

        $apiKey = $this->getPollinationsApiKey();
        if (empty($apiKey)) {
            throw new \RuntimeException('No Pollinations API key found.');
        }

        // Build candidate model list: Kokoro handles EN & PT natively; German uses native multilingual models
        $candidates = [];
        if ($reqModel !== '' && $reqModel !== 'auto' && !($lang === 'de' && str_contains(strtolower($reqModel), 'kokoro'))) {
            $candidates[] = $reqModel;
        }
        if ($lang === 'de') {
            $deOrder = ['microsoft/mai-voice-2.1-flash', 'google/gemini-3.8-flash-lite-tts', 'qwen/qwen3-tts-flash', 'openai/tts-1'];
            $catalog = $this->getPollinationsAudioCatalog();
            foreach ($deOrder as $dm) {
                if (empty($catalog) || $this->hasPollinationsAudioModel($dm)) {
                    $candidates[] = $dm;
                }
            }
            if (empty($candidates)) $candidates = ['microsoft/mai-voice-2.1-flash', 'google/gemini-3.8-flash-lite-tts', 'openai/tts-1'];
        } else {
            if (empty($candidates)) $candidates[] = self::TTS_DEFAULT_MODEL;
            $candidates[] = 'microsoft/mai-voice-2.1-flash';
            $candidates[] = 'openai/tts-1';
        }
        $candidates = array_values(array_unique($candidates));

        $endpoint = 'https://gen.pollinations.ai/v1/audio/speech';
        $lastRes = null;
        $usedModel = $candidates[0];
        $usedVoice = 'nova';

        foreach ($candidates as $candModel) {
            $voice = $this->resolveTtsVoiceForModel($candModel, $reqVoice, $lang);
            $this->log('info', 'Pollinations TTS request', [
                'model' => $candModel,
                'voice' => $voice,
                'lang' => $lang,
                'chars' => mb_strlen($text, 'UTF-8'),
            ]);

            $res = $this->performPollinationsTtsPost($endpoint, $apiKey, $candModel, $text, $voice, $format, $timeout);
            if (!$res['ok'] && in_array($res['http_code'], [400, 422], true)) {
                $altVoice = ($voice !== 'alloy') ? 'alloy' : 'nova';
                $resAlt = $this->performPollinationsTtsPost($endpoint, $apiKey, $candModel, $text, $altVoice, $format, $timeout);
                if ($resAlt['ok']) {
                    $voice = $altVoice;
                    $res = $resAlt;
                }
            }

            $lastRes = $res;
            $usedModel = $candModel;
            $usedVoice = $voice;
            if ($res['ok']) {
                break;
            }
        }

        if (!$lastRes || !$lastRes['ok']) {
            if ($lastRes && $lastRes['http_code'] === 404) {
                $getUrl = 'https://gen.pollinations.ai/audio/' . rawurlencode($text)
                    . '?' . http_build_query(['model' => $usedModel, 'voice' => $usedVoice]);
                $lastRes = $this->performPollinationsTtsGet($getUrl, $apiKey, $timeout);
                $endpoint = 'https://gen.pollinations.ai/audio/{text}';
            }
        }

        if (!$lastRes || !$lastRes['ok']) {
            throw new \RuntimeException(($lastRes['error'] ?? '') ?: ('Pollinations TTS error (HTTP ' . ($lastRes['http_code'] ?? 0) . ')'));
        }

        return [
            'audio_bytes' => $lastRes['body'],
            'content_type' => $lastRes['content_type'],
            'model' => $usedModel,
            'voice' => $usedVoice,
            'endpoint' => $endpoint,
            'http_code' => $lastRes['http_code'],
            'headers' => $lastRes['headers'],
            'req_bytes' => $lastRes['req_bytes'],
            'started_at_ms' => $lastRes['started_at_ms'],
            'finished_at_ms' => $lastRes['finished_at_ms'],
        ];
    }

    private function performPollinationsTtsPost(
        string $endpoint,
        string $apiKey,
        string $model,
        string $input,
        string $voice,
        string $format,
        int $timeout
    ): array {
        $payload = json_encode([
            'model' => $model,
            'input' => $input,
            'voice' => $voice,
            'response_format' => $format,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $startMs = (int)round(microtime(true) * 1000);
        $respHeaders = [];
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HEADERFUNCTION => static function ($c, $line) use (&$respHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $k = strtolower(trim($parts[0]));
                    if ($k !== '') $respHeaders[$k] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ct = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        $curlErr = curl_error($ch);
        curl_close($ch);
        $endMs = (int)round(microtime(true) * 1000);

        return $this->parseTtsCurlOutcome($body, $httpCode, $ct, $curlErr, $respHeaders, strlen((string)$payload), $startMs, $endMs);
    }

    private function performPollinationsTtsGet(string $url, string $apiKey, int $timeout): array
    {
        $startMs = (int)round(microtime(true) * 1000);
        $respHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HEADERFUNCTION => static function ($c, $line) use (&$respHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $k = strtolower(trim($parts[0]));
                    if ($k !== '') $respHeaders[$k] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ct = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        $curlErr = curl_error($ch);
        curl_close($ch);
        $endMs = (int)round(microtime(true) * 1000);

        return $this->parseTtsCurlOutcome($body, $httpCode, $ct, $curlErr, $respHeaders, strlen($url), $startMs, $endMs);
    }

    private function parseTtsCurlOutcome($body, int $httpCode, string $ct, string $curlErr, array $respHeaders, int $reqBytes, int $startMs, int $endMs): array
    {
        if ($body === false) {
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error' => 'Curl error calling Pollinations TTS: ' . $curlErr,
                'headers' => $respHeaders,
                'req_bytes' => $reqBytes,
                'started_at_ms' => $startMs,
                'finished_at_ms' => $endMs,
            ];
        }
        $isJson = str_contains($ct, 'json') || str_starts_with(ltrim((string)$body), '{');
        if ($httpCode < 200 || $httpCode >= 300 || $isJson || strlen((string)$body) < 256) {
            $msg = "HTTP {$httpCode}";
            if ($isJson) {
                $j = json_decode((string)$body, true);
                $errDetail = $j['error']['message'] ?? $j['error'] ?? $j['message'] ?? null;
                if (is_string($errDetail) && $errDetail !== '') $msg = $errDetail;
            }
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error' => 'Pollinations TTS failed: ' . $msg,
                'headers' => $respHeaders,
                'req_bytes' => $reqBytes,
                'started_at_ms' => $startMs,
                'finished_at_ms' => $endMs,
            ];
        }
        return [
            'ok' => true,
            'http_code' => $httpCode,
            'content_type' => $ct ?: 'audio/mpeg',
            'body' => (string)$body,
            'headers' => $respHeaders,
            'req_bytes' => $reqBytes,
            'started_at_ms' => $startMs,
            'finished_at_ms' => $endMs,
        ];
    }
}
