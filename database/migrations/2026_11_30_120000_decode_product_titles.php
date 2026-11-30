<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Decode HTML entities in titles saved before the title setter decoded
     * them, such as "Salt &amp; Pepper". New titles are decoded once, when
     * they are saved, so the title getter does not decode them again.
     */
    public function up(): void
    {
        DB::table('products')
            ->select(['id', 'title'])
            ->where('title', 'like', '%&%;%')
            ->orderBy('id')
            ->chunkById(500, function ($products): void {
                foreach ($products as $product) {
                    $decoded = html_entity_decode((string) $product->title, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                    if ($decoded !== $product->title) {
                        DB::table('products')->where('id', $product->id)->update(['title' => $decoded]);
                    }
                }
            });
    }

    /**
     * The encoded titles are not kept, so there is nothing to restore.
     */
    public function down(): void {}
};
