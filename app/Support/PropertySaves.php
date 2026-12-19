<?php

namespace App\Support;

use App\Models\Site;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PropertySaves
{
    public static function enabled(Site $site): bool
    {
        return self::manageable() && PublicProperties::enabled($site);
    }

    public static function searchesEnabled(Site $site): bool
    {
        return (bool) config('network.property_searches') && self::enabled($site);
    }

    public static function manageable(): bool
    {
        return (config('network.property_saves') || PublicProperties::privatePreviewEnabled()) && self::schemaReady();
    }

    public static function schemaReady(): bool
    {
        return Schema::hasColumns('property_saved_items', ['id', 'user_id', 'site_id', 'kind', 'item_key', 'property_listing_id', 'name', 'filters', 'created_at']);
    }

    public static function owned(Request $request): Builder
    {
        $site = $request->attributes->get('site');
        abort_unless(self::manageable(), 404);

        return DB::table('property_saved_items')->where('user_id', $request->user()->id)->where('site_id', $site->id);
    }
}
