<?php

namespace Tests\Unit\Models;

use App\Models\Store;
use App\Services\Ai\StoreHints;
use Tests\TestCase;

/**
 * Store hints are short plain text for the AI prompts (issue #283).
 */
class StoreAiHintsTest extends TestCase
{
    public function test_hints_are_plain_trimmed_text(): void
    {
        $store = new Store(['settings' => ['ai_hints' => "  <b>Two prices</b>: the first is current.\n "]]);

        $this->assertSame('Two prices: the first is current.', $store->ai_hints);
    }

    public function test_blank_hints_are_null(): void
    {
        $this->assertNull((new Store(['settings' => ['ai_hints' => "  \n"]]))->ai_hints);
        $this->assertNull((new Store(['settings' => []]))->ai_hints);
    }

    public function test_long_hints_are_cut_to_the_limit(): void
    {
        $store = new Store(['settings' => ['ai_hints' => str_repeat('a', StoreHints::MAX_LENGTH + 50)]]);

        $this->assertSame(StoreHints::MAX_LENGTH, mb_strlen((string) $store->ai_hints));
    }

    /**
     * The limit counts characters, as the validation does, not display width.
     */
    public function test_the_limit_counts_characters_not_width(): void
    {
        $store = new Store(['settings' => ['ai_hints' => str_repeat('漢', StoreHints::MAX_LENGTH + 50)]]);

        $this->assertSame(StoreHints::MAX_LENGTH, mb_strlen((string) $store->ai_hints));
    }

    public function test_the_prompt_section_is_empty_without_hints(): void
    {
        $this->assertSame('', StoreHints::forPrompt(null));
        $this->assertStringContainsString('Check stock', StoreHints::forPrompt('Check stock'));
    }
}
