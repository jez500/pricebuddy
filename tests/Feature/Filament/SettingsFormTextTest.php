<?php

namespace Tests\Feature\Filament;

use Filament\Schemas\Components\Section;
use App\Filament\Pages\AppSettingsPage;
use App\Models\User;
use Filament\Forms\Components\Field;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The settings form follows the writing rules of the design system: labels
 * are sentence case, and every section description is a full sentence.
 */
class SettingsFormTextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        App::setLocale('en');
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @return array<int, \Filament\Schemas\Components\Section>
     */
    private function sections(): array
    {
        $page = Livewire::test(AppSettingsPage::class)->instance();

        return array_values(array_filter(
            $page->form->getFlatComponents(withHidden: true),
            fn ($component): bool => $component instanceof Section,
        ));
    }

    public function test_every_section_description_ends_with_a_full_stop(): void
    {
        $missing = [];

        foreach ($this->sections() as $section) {
            $description = trim(strip_tags((string) $section->getDescription()));

            // A description may end with a link after a colon ("See the docs: https://…"),
            // because a full stop after a URL is copied into the URL.
            $endsWithLink = preg_match('/:\s+https?:\/\/\S+$/', $description) === 1;

            if ($description !== '' && ! str_ends_with($description, '.') && ! $endsWithLink) {
                $missing[] = $section->getHeading().': '.$description;
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_smtp_labels_are_sentence_case(): void
    {
        $page = Livewire::test(AppSettingsPage::class)->instance();

        $labels = collect($page->form->getFlatComponents(withHidden: true))
            ->filter(fn ($component): bool => $component instanceof Field)
            ->map(fn (Field $field): string => (string) $field->getLabel())
            ->filter(fn (string $label): bool => str_starts_with($label, 'SMTP'))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(
            ['SMTP host', 'SMTP port', 'SMTP username', 'SMTP password'],
            $labels,
        );
    }
}
