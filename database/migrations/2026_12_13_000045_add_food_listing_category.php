<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('listing_categories')->insertOrIgnore([
            'slug' => 'food',
            'name' => 'Food',
        ]);

        if (DB::table('listing_categories')->where('slug', 'food')->value('name') !== 'Food') {
            throw new RuntimeException('Conflicting food category; review before deploying.');
        }
    }

    public function down(): void
    {
        // Never remove a category used by any existing listing.
        if (DB::table('listings')->where('category', 'food')->exists()) {
            throw new RuntimeException('Cannot remove a category with existing listings.');
        }

        DB::table('listing_categories')->where('slug', 'food')->where('name', 'Food')->delete();
    }
};
