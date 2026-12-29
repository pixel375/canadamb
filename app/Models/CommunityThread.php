<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['author_id', 'location_id', 'title', 'body', 'category'])]
class CommunityThread extends Model
{
    protected $attributes = ['status' => 'pending', 'pinned' => false, 'locked' => false];

    protected function casts(): array
    {
        return ['pinned' => 'boolean', 'locked' => 'boolean', 'last_activity_at' => 'datetime'];
    }

    public function scopeNotAuthoredBy(Builder $query, int $member): Builder
    {
        return $query->where(fn (Builder $threads) => $threads->where('community_threads.author_id', '!=', $member)
            ->orWhereNull('community_threads.author_id'));
    }

    public function scopeManuallyFollowedBy(Builder $query, int $member): Builder
    {
        return $query->notAuthoredBy($member)
            ->whereExists(DB::table('community_thread_follows')->selectRaw('1')
                ->whereColumn('thread_id', 'community_threads.id')->where('user_id', $member));
    }

    public function contentVersion(): string
    {
        $content = [$this->title, $this->body, $this->category, $this->status, $this->pinned, $this->locked, $this->updated_at?->toIso8601String()];
        $photos = $this->photos->modelKeys();
        if ($photos !== []) {
            $content[] = $photos;
        }

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CommunityThreadPhoto::class, 'thread_id')->orderBy('position');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(CommunityReply::class, 'thread_id');
    }
}
