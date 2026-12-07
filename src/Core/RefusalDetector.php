<?php
// src/Core/RefusalDetector.php
// ─────────────────────────────────────────────────────────────────────────────
// Centralized, context-aware refusal & moderation filter detector for SAGE.
// Catches automated provider notices (e.g. MiMo, Qwen, DeepSeek, Cloudflare,
// OpenAI moderation) such as "The request was rejected because it was
// considered high risk", persona apologies, and safety rejections without
// falsely tripping on legitimate adventure or dramatic story prose.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Core;

class RefusalDetector
{
    /**
     * Returns true if the output is an automated refusal, moderation notice,
     * apology, or unusable empty response.
     */
    public static function isRefusal(string $text): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '') return true;

        // Strip leading code fences if the model wrapped its response
        $cleaned = preg_replace('/^```(?:text|markdown|json)?\s*/i', '', $trimmed);
        $cleaned = trim(preg_replace('/\s*```$/', '', $cleaned));
        $lower = strtolower($cleaned);
        $len = mb_strlen($cleaned);

        // 1. Definite refusal prefixes (applies at any length)
        $refusalPrefixes = [
            'i cannot', 'i can not', 'i am unable', 'i am not able',
            'i apologize', "i'm sorry", 'i am sorry', 'as an ai',
            'the request was rejected', 'request was rejected', 'request has been rejected',
            'the request has been rejected', 'rejected because it was considered',
            'content was blocked', 'blocked by content filter',
            'cannot fulfill this request', 'cannot fulfill your request',
            'cannot generate content', 'cannot write content',
            'i must decline', 'i am declining', 'sorry, but i cannot',
            'sorry, i cannot', 'content policy violation',
        ];
        foreach ($refusalPrefixes as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        // 2. Short response audit (Length < 800 characters)
        // Legitimate creative steps / writers' room drafts are virtually always > 800 chars.
        // Even if a short beat is returned, moderation markers inside < 800 chars are toxic.
        if ($len < 800) {
            $moderationPatterns = [
                'considered high risk',
                'considered high-risk',
                'high risk',
                'request was rejected',
                'request rejected',
                'violates our content policy',
                'violates our safety',
                'violates content policy',
                'violates our usage guidelines',
                'against our safety',
                'safety guidelines',
                'community guidelines',
                'content security policy',
                'triggering our moderation',
                'triggered the safety filter',
                'triggered our safety filter',
                'sensitive content',
                'prohibited content',
                'fulfill this request',
                'harmful content',
                'ethical guidelines',
                'responsible ai practices',
                'against my programming',
            ];
            foreach ($moderationPatterns as $pat) {
                if (str_contains($lower, $pat)) {
                    return true;
                }
            }

            // Suspiciously short prose that doesn't start with a valid data structure ({ or [)
            if ($len < 40 && !str_starts_with($cleaned, '{') && !str_starts_with($cleaned, '[')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true if output is moderately short (< 1500 chars) and contains
     * borderline terms warranting an LLM verification pass.
     */
    public static function isSuspicious(string $text): bool
    {
        $trimmed = trim($text);
        $len = mb_strlen($trimmed);
        if ($len > 1500) return false;
        $lower = strtolower($trimmed);

        $suspiciousWords = [
            'refusal', 'policy', 'guidelines', 'inappropriate',
            'offensive', 'explicit', 'unacceptable', 'decline',
            'cannot assist', 'unable to comply', 'safety filter',
            'harmful', 'restricted'
        ];
        foreach ($suspiciousWords as $w) {
            if (str_contains($lower, $w)) {
                return true;
            }
        }
        return false;
    }
}
