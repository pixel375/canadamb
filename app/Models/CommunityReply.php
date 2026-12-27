<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['author_id', 'body'])]
class CommunityReply extends Model
{
    public const STATUS_REMOVED = 'removed';

    public const BODY_HIDDEN_STATUSES = [self::STATUS_REMOVED, 'withdrawn'];

    public const DISCUSSION_STATUSES = ['approved', self::STATUS_REMOVED];

    public const WORKSPACE_STATUSES = ['pending', 'approved', 'rejected', 'withdrawn', self::STATUS_REMOVED];

    protected $attributes = ['status' => 'pending'];

    public function scopeSelectMemberContent(Builder $query, bool $publishedOnly = false): void
    {
        $query->select(['id', 'thread_id', 'author_id', 'status', 'created_at', 'updated_at']);
        if ($publishedOnly) {
            $query->selectRaw("CASE WHEN status = 'approved' THEN body END AS body");

            return;
        }

        $query->selectRaw('CASE WHEN status NOT IN (?, ?) THEN body END AS body', self::BODY_HIDDEN_STATUSES);
    }

    public function contentVersion(): string
    {
        return hash('sha256', json_encode([$this->body, $this->status, $this->updated_at?->toIso8601String()], JSON_THROW_ON_ERROR));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(CommunityThread::class, 'thread_id');
    }
}
