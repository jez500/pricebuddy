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

    public function test_verdict_colour_groups_the_verdicts_into_good_bad_and_flat(): void
    {
        $this->assertSame('good', ProductCardDto::verdictColour('great'));
        $this->assertSame('good', ProductCardDto::verdictColour('good'));
        $this->assertSame('flat', ProductCardDto::verdictColour('fair'));
        $this->assertSame('bad', ProductCardDto::verdictColour('pricey'));
        $this->assertSame('bad', ProductCardDto::verdictColour('wait'));
        $this->assertSame('flat', ProductCardDto::verdictColour('unknown'));
    }

    public function test_meter_range_leaves_out_an_isolated_bad_reading(): void
    {
        $days = array_merge(array_fill(0, 30, 800.0), [169.0]);

        $this->assertSame([800.0, 800.0, 1], ProductCardDto::meterRange($days, 169.0, 800.0, 800.0));
    }

    /**
     * A sustained run of low days moves the 5th percentile, so it is real
     * history and stays in the range.
     */
    public function test_meter_range_keeps_a_sustained_run_of_low_days(): void
    {
        $days = array_merge(array_fill(0, 10, 20.0), array_fill(0, 30, 95.0));

        $this->assertSame([20.0, 95.0, 0], ProductCardDto::meterRange($days, 20.0, 95.0, 95.0));
    }

    public function test_meter_range_needs_enough_days_to_leave_anything_out(): void
    {
        $days = [100.0, 100.0, 100.0, 1.0];

        $this->assertSame([1.0, 100.0, 0], ProductCardDto::meterRange($days, 1.0, 100.0, 100.0));
    }

    public function test_meter_range_always_contains_the_current_price(): void
    {
        $days = array_merge(array_fill(0, 30, 800.0), [169.0]);

        $this->assertSame([169.0, 800.0, 0], ProductCardDto::meterRange($days, 169.0, 800.0, 169.0));
    }

    /**
     * A sale that lasts several days is a real price, even when it is far
     * below the rest of the year. Only short runs of extreme days are left out.
     */
    public function test_meter_range_keeps_a_sale_that_lasts_several_days(): void
    {
        $days = array_merge(array_fill(0, 70, 480.0), array_fill(0, 5, 303.0), array_fill(0, 65, 559.0));

        $this->assertSame([303.0, 559.0, 0], ProductCardDto::meterRange($days, 303.0, 559.0, 559.0));
    }

    public function test_meter_range_leaves_out_a_two_day_spike(): void
    {
        $days = array_merge(array_fill(0, 30, 100.0), [10.0, 10.0], array_fill(0, 30, 100.0));

        $this->assertSame([100.0, 100.0, 2], ProductCardDto::meterRange($days, 10.0, 100.0, 100.0));
    }

    /**
     * The product's "Ignore if under" amount replaces the default low fence.
     * Prices at or above it are real, however far they are from the rest.
     */
    public function test_a_floor_replaces_the_default_low_fence(): void
    {
        $days = array_merge(array_fill(0, 60, 1000.0), [500.0, 500.0], array_fill(0, 30, 1000.0), [300.0]);

        $this->assertSame([1000.0, 1000.0, 3], ProductCardDto::meterRange($days, 300.0, 1000.0, 1000.0));
        $this->assertSame([500.0, 1000.0, 1], ProductCardDto::meterRange($days, 300.0, 1000.0, 1000.0, floor: 400.0));
    }

    /**
     * Every day under the floor is unusual, whatever the run length and however few days there are.
     */
    public function test_every_day_under_the_floor_is_unusual(): void
    {
        $days = array_merge(array_fill(0, 60, 1000.0), array_fill(0, 5, 300.0));

        $this->assertSame([1000.0, 1000.0, 5], ProductCardDto::meterRange($days, 300.0, 1000.0, 1000.0, floor: 400.0));
        $this->assertSame([100.0, 100.0, 1], ProductCardDto::meterRange([100.0, 100.0, 1.0], 1.0, 100.0, 100.0, floor: 50.0));
    }

    public function test_a_ceiling_replaces_the_default_high_fence(): void
    {
        $days = array_merge(array_fill(0, 60, 100.0), [400.0], array_fill(0, 30, 100.0), [900.0]);

        $this->assertSame([100.0, 100.0, 2], ProductCardDto::meterRange($days, 100.0, 900.0, 100.0));
        $this->assertSame([100.0, 400.0, 1], ProductCardDto::meterRange($days, 100.0, 900.0, 100.0, ceiling: 500.0));
    }

    /**
     * A floor on one side leaves the default fence on the other side.
     */
    public function test_a_floor_keeps_the_default_high_fence(): void
    {
        $days = array_merge(array_fill(0, 60, 100.0), [900.0], array_fill(0, 30, 100.0));

        $this->assertSame([100.0, 100.0, 1], ProductCardDto::meterRange($days, 100.0, 900.0, 100.0, floor: 50.0));
    }

    public function test_unusual_today_uses_the_floor(): void
    {
        $days = array_merge(array_fill(0, 60, 100.0), [20.0]);

        $this->assertNull(ProductCardDto::unusualToday($days, 20.0, floor: 10.0));
        $this->assertSame('low', ProductCardDto::unusualToday(array_merge(array_fill(0, 60, 100.0), array_fill(0, 5, 20.0)), 20.0, floor: 50.0));
    }

    public function test_unusual_today_flags_a_new_extreme_price(): void
    {
        $days = array_merge(array_fill(0, 30, 100.0), [20.0]);

        $this->assertSame('low', ProductCardDto::unusualToday($days, 20.0));
        $this->assertSame('high', ProductCardDto::unusualToday(array_merge(array_fill(0, 30, 100.0), [300.0]), 300.0));
    }

    public function test_unusual_today_accepts_a_price_that_has_held_for_days(): void
    {
        $days = array_merge(array_fill(0, 60, 100.0), array_fill(0, 5, 20.0));

        $this->assertNull(ProductCardDto::unusualToday($days, 20.0));
        $this->assertNull(ProductCardDto::unusualToday(array_fill(0, 30, 100.0), 98.0));
        $this->assertNull(ProductCardDto::unusualToday([100.0, 100.0, 20.0], 20.0));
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

    public function test_the_meter_holds_the_current_price_when_no_day_is_unusual(): void
    {
        $days = array_fill(0, 30, 100.0);

        $this->assertSame([1.0, 100.0, 0], ProductCardDto::meterRange($days, 100.0, 100.0, 1.0));
    }

    /**
     * When the price range leaves out every day, nothing is unusual. The meter keeps every day.
     */
    public function test_a_range_that_leaves_out_every_day_leaves_out_nothing(): void
    {
        $this->assertSame([20.0, 30.0, 0], ProductCardDto::meterRange([20.0, 30.0, 20.0], 20.0, 30.0, 20.0, floor: 50.0));
        $this->assertSame([200.0, 300.0, 0], ProductCardDto::meterRange([200.0, 300.0], 200.0, 300.0, 300.0, ceiling: 100.0));
    }
}
