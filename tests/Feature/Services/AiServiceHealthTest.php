<?php

namespace Tests\Feature\Services;

use App\Dto\AiProviderConfigDto;
use App\Enums\AiProvider;
use App\Exceptions\AiProviderException;
use App\Services\Ai\AiProviderHealth;
use App\Services\AiService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * AiService is where a provider call is known to have succeeded or failed, so it is where
 * the circuit breaker is fed. Everything downstream only reads the resulting state.
 */
class AiServiceHealthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('price_buddy.ai_provider_breaker.failure_threshold', 1);
        config()->set('price_buddy.ai_provider_breaker.cooldown_seconds', 300);
    }

    public function test_a_failed_agent_run_feeds_the_circuit_breaker(): void
    {
        Http::fake(['*' => Http::response('upstream is unwell', 500)]);

        $provider = $this->provider();
        $health = AiProviderHealth::new();

        $this->assertFalse($health->isUnavailable($provider));

        try {
            AiService::new()->runAgent(
                'Do the thing.',
                fn (JsonSchema $schema): array => ['ok' => $schema->string()],
                'Go.',
                [],
                $provider,
            );
            $this->fail('The agent run should have failed against a 500.');
        } catch (AiProviderException) {
            // Expected: the run failed, which is what the breaker counts.
        }

        $this->assertTrue($health->isUnavailable($provider), 'A failed run did not open the breaker.');
    }

    public function test_a_reachability_check_does_not_open_the_circuit_breaker(): void
    {
        Http::fake(['*' => Http::response('upstream is unwell', 500)]);

        $provider = $this->provider();
        $health = AiProviderHealth::new();

        // The Ollama connection test lists models rather than generating, which proves the
        // HTTP front end is up but not that generation works — the exact state the breaker
        // exists for. It must therefore neither open nor close it.
        $result = AiService::new()->testProviderConfig($provider);

        $this->assertSame('Could not reach Ollama at http://ai.example:11434.', $result);

        $this->assertFalse(
            $health->isUnavailable($provider),
            'A reachability check must not open the breaker; only a real generation counts.'
        );
    }

    /**
     * A self-hosted server, such as llama.cpp, can ignore the JSON format request of the
     * OpenAI driver and answer in plain text. The test must fail and say why (issue #240).
     */
    public function test_a_plain_text_answer_gives_a_readable_test_result(): void
    {
        Http::fake(['*' => Http::response([
            'id' => 'resp_1',
            'model' => 'qwen',
            'status' => 'completed',
            'output' => [[
                'type' => 'message',
                'role' => 'assistant',
                'content' => [['type' => 'output_text', 'text' => '1', 'annotations' => []]],
            ]],
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ])]);

        $provider = new AiProviderConfigDto(
            id: 'p2',
            name: 'llama.cpp',
            type: AiProvider::OpenAI,
            model: 'qwen',
            apiKey: null,
            baseUrl: 'http://llama.example/v1',
            timeoutSeconds: 5,
        );

        $result = AiService::new()->testProviderConfig($provider);

        $this->assertIsString($result);
        $this->assertStringContainsString('did not return the expected JSON', $result);
        $this->assertStringNotContainsString('TypeError', $result);
    }

    /**
     * The OpenAI-compatible type uses /chat/completions with a JSON schema (issue #240).
     */
    public function test_an_openai_compatible_server_passes_the_test(): void
    {
        Http::fake(['llama.example/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-1',
            'model' => 'qwen',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => '{"ok": 1}'],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
        ])]);

        $provider = new AiProviderConfigDto(
            id: 'p3',
            name: 'llama.cpp',
            type: AiProvider::OpenAICompatible,
            model: 'qwen',
            baseUrl: 'http://llama.example/v1',
            timeoutSeconds: 5,
        );

        $this->assertTrue(AiService::new()->testProviderConfig($provider));

        Http::assertSent(fn ($request): bool => $request->url() === 'http://llama.example/v1/chat/completions'
            && data_get($request->data(), 'response_format.type') === 'json_schema'
            && ! $request->hasHeader('Authorization'));
    }

    private function provider(): AiProviderConfigDto
    {
        return new AiProviderConfigDto(
            id: 'p1',
            name: 'Local',
            type: AiProvider::Ollama,
            model: 'm',
            baseUrl: 'http://ai.example:11434',
            timeoutSeconds: 5,
        );
    }
}
