<?php

namespace Tests\Unit;

use App\Dto\ProductCardDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductCardDtoTest extends TestCase
{
    public function test_meter_position_places_the_value_inside_the_range(): void
    {
        $this->assertSame(0.0, ProductCardDto::meterPosition(10, 10, 20));
        $this->assertSame(50.0, ProductCardDto::meterPosition(15, 10, 20));
        $this->assertSame(100.0, ProductCardDto::meterPosition(20, 10, 20));
    }

    public function test_meter_position_clamps_values_outside_the_range(): void
    {
        $this->assertSame(0.0, ProductCardDto::meterPosition(5, 10, 20));
        $this->assertSame(100.0, ProductCardDto::meterPosition(25, 10, 20));
    }

    public function test_meter_position_is_centred_when_the_range_is_empty(): void
    {
        $this->assertSame(50.0, ProductCardDto::meterPosition(10, 10, 10));
        $this->assertSame(50.0, ProductCardDto::meterPosition(10, 0, 0));
    }

    /**
     * @return array<string, array{0: ?string, 1: bool, 2: string}>
     */
    public static function verdictTones(): array
    {
        return [
            'great' => ['great', false, 'great'],
            'good' => ['good', false, 'good'],
            'average is fair' => ['average', false, 'fair'],
            'pricey' => ['pricey', false, 'pricey'],
            'wait' => ['wait', false, 'wait'],
            'unknown' => ['unknown', false, 'unknown'],
            'no verdict' => [null, false, 'unknown'],
            'low confidence is neutral' => ['great', true, 'unknown'],
        ];
    }

    #[DataProvider('verdictTones')]
    public function test_verdict_tone_maps_each_verdict_to_one_tone(?string $verdictKey, bool $lowConfidence, string $expected): void
    {
        $this->assertSame($expected, ProductCardDto::verdictTone($verdictKey, $lowConfidence));
    }

    public function test_price_tone_compares_the_price_with_the_average(): void
    {
        $this->assertSame('good', ProductCardDto::priceTone(90, 100));
        $this->assertSame('bad', ProductCardDto::priceTone(110, 100));
        $this->assertSame('flat', ProductCardDto::priceTone(100, 100));
        $this->assertSame('flat', ProductCardDto::priceTone(100, 0));
    }

    public function test_verdict_label_is_short_for_each_tone(): void
    {
        $this->assertSame('Great price', ProductCardDto::verdictLabel('great'));
        $this->assertSame('Good price', ProductCardDto::verdictLabel('good'));
        $this->assertSame('Fair price', ProductCardDto::verdictLabel('fair'));
        $this->assertSame('Pricey', ProductCardDto::verdictLabel('pricey'));
        $this->assertSame('Wait', ProductCardDto::verdictLabel('wait'));
        $this->assertSame('Too early', ProductCardDto::verdictLabel('unknown'));
    }

    public function test_meter_tone_follows_the_verdict(): void
    {
        $this->assertSame('good', ProductCardDto::meterTone('great', 'bad'));
        $this->assertSame('good', ProductCardDto::meterTone('good', 'flat'));
        $this->assertSame('flat', ProductCardDto::meterTone('fair', 'good'));
        $this->assertSame('bad', ProductCardDto::meterTone('pricey', 'good'));
        $this->assertSame('bad', ProductCardDto::meterTone('wait', 'flat'));
    }

    public function test_meter_tone_uses_the_price_tone_without_a_verdict(): void
    {
        $this->assertSame('good', ProductCardDto::meterTone('unknown', 'good'));
        $this->assertSame('bad', ProductCardDto::meterTone('unknown', 'bad'));
    }

    public function test_sparkline_path_scales_values_into_the_box(): void
    {
        // Highest value at the top (y=2), lowest at the bottom (y=26), in a 100x28 box.
        $this->assertSame('M0 2 L50 26 L100 14', ProductCardDto::sparklinePath([20, 10, 15]));
    }

    public function test_sparkline_path_draws_a_flat_line_for_one_price(): void
    {
        $this->assertSame('M0 14 L100 14', ProductCardDto::sparklinePath([10, 10]));
    }

    public function test_sparkline_path_needs_two_points(): void
    {
        $this->assertNull(ProductCardDto::sparklinePath([10]));
        $this->assertNull(ProductCardDto::sparklinePath([]));
    }
}
