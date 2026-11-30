<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

final class NewsReview
{
    public static function enabled(): bool
    {
        return (bool) config('network.news_candidate_review') && self::schemaAvailable();
    }

    public static function schemaAvailable(): bool
    {
        return Schema::hasColumns('news_candidate_reviews', ['candidate_id', 'dismissed']);
    }
}
