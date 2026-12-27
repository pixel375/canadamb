<?php

namespace App\Support;

use App\Models\CommunityReply;
use App\Models\CommunityThread;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ReplyLinks
{
    public static function enabled(): bool
    {
        return (bool) config('network.reply_links') && Schema::hasTable('community_reply_links');
    }

    /** Caller holds the thread lock; immutable edge to an earlier approved reply. */
    public static function attach(CommunityReply $reply, CommunityReply $parent): void
    {
        abort_unless(self::enabled() && $reply->thread_id === $parent->thread_id
            && $parent->status === 'approved' && $parent->id < $reply->id, 409);
        DB::table('community_reply_links')->insert(['reply_id' => $reply->id, 'parent_reply_id' => $parent->id]);
    }

    /** Match the original destination even if comment linking is temporarily disabled. */
    public static function sameDestination($query, ?int $parentId): void
    {
        if (! Schema::hasTable('community_reply_links')) {
            return;
        }
        $link = fn ($links) => $links->selectRaw('1')->from('community_reply_links')
            ->whereColumn('community_reply_links.reply_id', 'community_replies.id')
            ->when($parentId !== null, fn ($links) => $links->where('parent_reply_id', $parentId));
        if ($parentId === null) {
            $query->whereNotExists($link);
        } else {
            $query->whereExists($link);
        }
    }

    private static function visibleLinks(bool $approvedOnly = true)
    {
        return DB::table('community_reply_links as links')
            ->join('community_replies as child', 'child.id', '=', 'links.reply_id')
            ->join('community_replies as parent', 'parent.id', '=', 'links.parent_reply_id')
            ->whereColumn('child.thread_id', 'parent.thread_id')
            ->whereColumn('parent.id', '<', 'child.id')
            ->when($approvedOnly, fn ($query) => $query->where('parent.status', 'approved'));
    }

    public static function displayReplies(CommunityThread $thread)
    {
        return $thread->replies()->where(function ($query) {
            $query->whereIn('status', CommunityReply::DISCUSSION_STATUSES);
            if (self::enabled()) {
                $query->orWhere(fn ($removed) => $removed->whereIn('status', ['withdrawn', 'rejected'])
                    ->whereExists(fn ($links) => $links->selectRaw('1')->from('community_reply_links as edges')
                        ->join('community_replies as child', 'child.id', '=', 'edges.reply_id')
                        ->whereColumn('edges.parent_reply_id', 'community_replies.id')
                        ->whereColumn('child.thread_id', 'community_replies.thread_id')
                        ->whereIn('child.status', [...CommunityReply::DISCUSSION_STATUSES, 'withdrawn', 'rejected'])));
            }
        });
    }

    public static function publicParents(CommunityThread $thread, array $ids): array
    {
        if (! self::enabled() || $ids === []) {
            return [];
        }

        return self::visibleLinks(false)->where('child.thread_id', $thread->id)->whereIn('child.status', CommunityReply::DISCUSSION_STATUSES)
            ->whereIn('child.id', $ids)->leftJoin('users as authors', 'authors.id', '=', 'parent.author_id')
            ->select(['child.id as child_id', 'parent.id', 'parent.status'])
            ->selectRaw("CASE WHEN parent.status = 'approved' THEN parent.body ELSE NULL END AS body")
            ->selectRaw("CASE WHEN parent.status IN ('approved', ?) THEN authors.name END AS author_name", [CommunityReply::STATUS_REMOVED])
            ->get()->keyBy('child_id')->all();
    }

    public static function approvedParentAuthor(CommunityThread $thread, CommunityReply $reply): ?int
    {
        if (! self::enabled()) {
            return null;
        }

        $author = self::visibleLinks()->where('child.thread_id', $thread->id)->where('child.id', $reply->id)->value('parent.author_id');

        return $author === null ? null : (int) $author;
    }

    public static function directNotificationIds(int $member, array $ids): array
    {
        if ($ids === [] || ! self::enabled()) {
            return [];
        }

        return self::visibleLinks()->where('child.status', 'approved')->where('parent.author_id', $member)
            ->whereIn('child.id', $ids)->pluck('child.id')->map(fn ($id) => (int) $id)->all();
    }
}
