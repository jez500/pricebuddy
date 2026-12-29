<?php

use App\Dto\AiProviderConfigDto;
use App\Enums\AiProvider;

it('builds from an array, mapping the type to the enum', function (): void {
    $dto = AiProviderConfigDto::fromArray([
        'id' => 'p1',
        'name' => 'Claude',
        'type' => 'anthropic',
        'model' => 'claude-haiku-4-5-20251001',
        'base_url' => 'https://api.anthropic.com',
        'api_key' => 'cipher',
        'timeout_seconds' => 45,
        'max_tokens' => 1500,
        'temperature' => 0.3,
    ]);

    expect($dto)->toBeInstanceOf(AiProviderConfigDto::class)
        ->and($dto->id)->toBe('p1')
        ->and($dto->name)->toBe('Claude')
        ->and($dto->type)->toBe(AiProvider::Anthropic)
        ->and($dto->model)->toBe('claude-haiku-4-5-20251001')
        ->and($dto->baseUrl)->toBe('https://api.anthropic.com')
        ->and($dto->apiKey)->toBe('cipher')
        ->and($dto->timeoutSeconds)->toBe(45)
        ->and($dto->maxTokens)->toBe(1500)
        ->and($dto->temperature)->toBe(0.3);
});

it('applies defaults for missing generation params', function (): void {
    $dto = AiProviderConfigDto::fromArray(['id' => 'p1', 'type' => 'ollama']);

    expect($dto->timeoutSeconds)->toBe(60)
        ->and($dto->maxTokens)->toBe(2000)
        ->and($dto->temperature)->toBe(0.2)
        ->and($dto->name)->toBe('Ollama'); // falls back to the enum case name
});

it('falls back to defaults when generation params are out of range', function (): void {
    $dto = AiProviderConfigDto::fromArray([
        'id' => 'p1',
        'type' => 'ollama',
        'timeout_seconds' => 0,
        'max_tokens' => -5,
        'temperature' => 3.5,
    ]);

    expect($dto->timeoutSeconds)->toBe(60)
        ->and($dto->maxTokens)->toBe(2000)
        ->and($dto->temperature)->toBe(0.2);
});

it('keeps the temperature range boundaries', function (): void {
    $low = AiProviderConfigDto::fromArray(['id' => 'p1', 'type' => 'ollama', 'temperature' => 0.0]);
    $high = AiProviderConfigDto::fromArray(['id' => 'p1', 'type' => 'ollama', 'temperature' => 2.0]);

    expect($low->temperature)->toBe(0.0)
        ->and($high->temperature)->toBe(2.0);
});

it('returns null for an unknown or missing type', function (): void {
    expect(AiProviderConfigDto::fromArray(['id' => 'p1', 'type' => 'nope']))->toBeNull()
        ->and(AiProviderConfigDto::fromArray(['id' => 'p1']))->toBeNull();
});

it('returns null when the id is blank', function (): void {
    expect(AiProviderConfigDto::fromArray(['id' => '', 'type' => 'ollama']))->toBeNull();
});
