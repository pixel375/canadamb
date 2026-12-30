<?php

namespace App\Support;

use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;

final class ActivePortals
{
    /** @return Collection<int, Site> */
    public static function sites(): Collection
    {
        return Site::query()->with('domain')->where('status', 'active')->whereHas('domain')
            ->orderByRaw("CASE WHEN code = 'network' THEN 0 ELSE 1 END")->orderBy('name')->orderBy('id')->get();
    }
}
