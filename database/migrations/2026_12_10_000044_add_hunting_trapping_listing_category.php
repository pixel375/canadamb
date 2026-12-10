<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('listing_categories')->insertOrIgnore([
            'slug' => 'hunting-trapping',
            'name' => 'Hunting & Trapping',
        ]);

        if (DB::table('listing_categories')->where('slug', 'hunting-trapping')->value('name') !== 'Hunting & Trapping') {
            throw new RuntimeException('Conflicting hunting-trapping category; review before deploying.');
        }
    }

    public function down(): void
    {
        // Never remove a category used by any existing listing.
        if (DB::table('listings')->where('category', 'hunting-trapping')->exists()) {
            throw new RuntimeException('Cannot remove a category with existing listings.');
        }

        DB::table('listing_categories')->where('slug', 'hunting-trapping')->where('name', 'Hunting & Trapping')->delete();
    }
};
