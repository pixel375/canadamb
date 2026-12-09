<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\PropertyListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PropertyInquiry
{
    public static function advertiser(int $property, User $sender, bool $lock = false): ?User
    {
        if (! $sender->hasVerifiedEmail() || ! DirectMessaging::enabled()) {
            return null;
        }

        $id = PropertyListing::whereKey($property)->value('owner_id');
        $recipient = $id ? User::find($id) : null;
        if (! $recipient || ! DirectMessaging::allows($sender, $recipient, 'member', $lock)) {
            return null;
        }

        $blocks = DB::table('user_blocks')->where(fn ($query) => $query
            ->where(['user_id' => $sender->id, 'blocked_id' => $recipient->id])
            ->orWhere(['user_id' => $recipient->id, 'blocked_id' => $sender->id]));
        $blocked = $lock ? $blocks->lockForUpdate()->first() !== null : $blocks->exists();

        return $blocked ? null : $recipient;
    }

    public static function key(int $property, int $buyer, int $advertiser): string
    {
        // This typed namespace fits the existing unique CHAR(64) inquiry key.
        // The ID allows same-portal snapshot lookup without another migration.
        return 'property:'.$property.':'.substr(hash('sha256', $buyer.':'.$advertiser), 0, 34);
    }

    public static function listingId(Conversation $thread): ?int
    {
        if ($thread->direct_kind !== 'property'
            || ! preg_match('/^property:([1-9][0-9]{0,18}):[a-f0-9]{34}$/D', (string) $thread->inquiry_key, $matches)) {
            return null;
        }

        $id = filter_var($matches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id !== false && hash_equals(self::key($id, $thread->buyer_id, $thread->seller_id), $thread->inquiry_key) ? $id : null;
    }

    public static function scope(int $property, int $advertiser, string $authority): string
    {
        // A displayed form does not authorize messaging a republished revision.
        return MessageSubmission::inquiryScope('/real-estate/'.$property.'/message:'.$authority, $advertiser);
    }
}
