<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'url', 'coverage_location_id', 'reuse', 'reuse_notes', 'enabled', 'feed_url'])]
class NewsSource extends Model
{
    public function configurationVersion(): string
    {
        $revision = DB::table('audit_logs')->whereIn('action', ['news.source-created', 'news.source-status', 'news.source-rights-updated', 'news.source-feed-updated'])->where('context->source', $this->id)->max('id');

        return hash('sha256', json_encode([$this->id, $this->name, $this->url, $this->coverage_location_id,
            $this->reuse, $this->reuse_notes, $this->enabled, $this->feed_url, $revision], JSON_THROW_ON_ERROR));
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'next_poll_at' => 'datetime', 'poll_failures' => 'integer'];
    }
}
