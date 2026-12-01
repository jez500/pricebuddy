<?php

namespace Tests\Unit\Services\Insights;

use App\Dto\Insights\ListingHistory;
use App\Services\Insights\DailyBestSeriesBuilder;
use Tests\TestCase;

class DailyBestSeriesBuilderTest extends TestCase
{
    public function test_it_takes_the_lowest_price_per_day_across_listings(): void
    {
        $listings = collect([
            new ListingHistory('A', collect(['2026-01-01' => 50.0, '2026-01-02' => 45.0])),
            new ListingHistory('B', collect(['2026-01-01' => 48.0, '2026-01-02' => 49.0])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame([48.0, 45.0], $series->values()->all());
        $this->assertSame(['2026-01-01', '2026-01-02'], $series->keys()->all());
    }

    public function test_it_ignores_zero_prices_and_sorts_by_date(): void
    {
        $listings = collect([
            new ListingHistory('A', collect(['2026-02-02' => 0.0, '2026-01-01' => 30.0])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame(['2026-01-01'], $series->keys()->all());
    }

    public function test_a_bad_low_scrape_falls_back_to_the_next_best_store(): void
    {
        // Store A read $1 on 2 Jan: a bad scrape, far below every other price.
        $listings = collect([
            new ListingHistory('A', collect(['2026-01-01' => 430.0, '2026-01-02' => 1.0, '2026-01-03' => 425.0])),
            new ListingHistory('B', collect(['2026-01-01' => 440.0, '2026-01-02' => 435.0, '2026-01-03' => 445.0])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame([430.0, 435.0, 425.0], $series->values()->all());
    }

    public function test_a_bad_high_scrape_is_left_out(): void
    {
        $listings = collect([
            new ListingHistory('A', collect(['2026-01-01' => 55.0, '2026-01-02' => 5448.0, '2026-01-03' => 50.0, '2026-01-04' => 52.0])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame(['2026-01-01', '2026-01-03', '2026-01-04'], $series->keys()->all());
    }

    public function test_a_big_real_discount_is_kept(): void
    {
        // 75% off is a real sale, not a bad scrape.
        $listings = collect([
            new ListingHistory('A', collect(['2026-01-01' => 100.0, '2026-01-02' => 100.0, '2026-01-03' => 25.0])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame([100.0, 100.0, 25.0], $series->values()->all());
    }

    public function test_the_newest_price_is_kept_so_the_series_agrees_with_the_cards(): void
    {
        // $1 today looks like a bad scrape, but the card shows it, so the series must too.
        $listings = collect([
            new ListingHistory('A', collect([
                now()->subDays(2)->toDateString() => 100.0,
                now()->subDay()->toDateString() => 110.0,
                now()->toDateString() => 1.0,
            ])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame(1.0, $series->last());
    }

    public function test_an_old_newest_price_is_filtered(): void
    {
        // The listing's checks failed after a bad $1 a month ago, so $1 is still its
        // newest price. It is not today's price, so it must not stay the 12-month low.
        $listings = collect([
            new ListingHistory('A', collect([
                now()->subDays(32)->toDateString() => 100.0,
                now()->subDays(31)->toDateString() => 110.0,
                now()->subDays(30)->toDateString() => 1.0,
            ])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings);

        $this->assertSame([100.0, 110.0], $series->values()->all());
    }

    public function test_the_filter_can_be_turned_off_for_pack_prices(): void
    {
        // A single item and a 100-pack: the pack prices are not comparable.
        $listings = collect([
            new ListingHistory('Single', collect(['2026-01-01' => 20.0, '2026-01-02' => 20.0, '2026-01-03' => 20.0])),
            new ListingHistory('Pack', collect(['2026-01-01' => 1800.0, '2026-01-02' => 1800.0, '2026-01-03' => 1800.0])),
        ]);

        $series = (new DailyBestSeriesBuilder)->fromListings($listings, dropOutliers: false);

        $this->assertSame([20.0, 20.0, 20.0], $series->values()->all());
    }
}
