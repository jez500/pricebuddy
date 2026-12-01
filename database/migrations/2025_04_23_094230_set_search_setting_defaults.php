<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * This migration used to save the SearXNG defaults for prune_days and max_pages.
     *
     * It now does nothing. On a new install it ran before later settings migrations,
     * so the save always failed and wrote an error to the log. Installs that ran it
     * before keep their saved values. Without saved values, SearchService and
     * UrlResearch use the same defaults (SearchService::DEFAULT_MAX_PAGES and
     * UrlResearch::DEFAULT_PRUNE_DAYS).
     */
    public function up(): void {}
};
