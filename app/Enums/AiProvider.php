<?php

namespace App\Enums;

use Laravel\Ai\Enums\Lab;

enum AiProvider: string
{
    case OpenAI = 'openai';
    case Anthropic = 'anthropic';
    case Ollama = 'ollama';
    case Gemini = 'gemini';
    case OpenAICompatible = 'openai-compatible';

    /**
     * Map this provider to the Laravel AI SDK provider enum.
     */
    public function toLab(): Lab
    {
        return match ($this) {
            self::OpenAI => Lab::OpenAI,
            self::Anthropic => Lab::Anthropic,
            self::Ollama => Lab::Ollama,
            self::Gemini => Lab::Gemini,
            self::OpenAICompatible => Lab::OpenAICompatible,
        };
    }

    /**
     * The config key for this provider under `config('ai.providers.*')`.
     */
    public function driver(): string
    {
        return $this->value;
    }

    /**
     * The name shown in the provider settings.
     */
    public function label(): string
    {
        return match ($this) {
            self::OpenAI => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Ollama => 'Ollama',
            self::Gemini => 'Gemini',
            self::OpenAICompatible => __('OpenAI-compatible (llama.cpp, vLLM, LiteLLM)'),
        };
    }

    /**
     * A local server has no default address, so it needs a base URL.
     */
    public function requiresBaseUrl(): bool
    {
        return in_array($this, [self::Ollama, self::OpenAICompatible], true);
    }
}
