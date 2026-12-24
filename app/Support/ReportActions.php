<?php

namespace App\Support;

use App\Http\Controllers\Admin\AccountRestrictionController;
use App\Http\Controllers\Admin\BusinessReviewController;
use App\Http\Controllers\Admin\CommunityModerationController;
use App\Http\Controllers\Admin\JobReviewController;
use App\Http\Controllers\Admin\NetworkController;
use App\Models\Message;
use App\Models\PropertyListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportActions
{
    public static function member(string $type, int $id): ?User
    {
        if (! AccountRestrictions::enabled() || auth()->user()?->role !== 'super_admin') {
            return null;
        }
        $member = match ($type) {
            'profile' => $id,
            'message', 'message-photo', 'message-document' => Message::whereKey($id)->value('sender_id'),
            default => null,
        };

        return $member && (int) $member !== auth()->id() ? User::whereKey($member)->where('role', 'member')->first(['id', 'session_version', 'role']) : null;
    }

    public static function memberOptions(User $member, bool $restore = false): array
    {
        $status = DB::table('account_restrictions')->where('user_id', $member->id)->value('status') ?? 'active';
        $options = [];
        if ($status === 'active') {
            if (OwnerNotifications::enabled()) {
                $options['warn'] = 'Warn member';
            }
            $options['suspended'] = 'Suspend member';
        }
        if ($status !== 'banned') {
            $options['banned'] = 'Ban member';
        }
        if ($restore && $status !== 'active') {
            $options['active'] = 'Restore access';
        }

        return $options;
    }

    public static function accessVersion(User $member): string
    {
        return AccountRestrictions::version(DB::table('account_restrictions')->where('user_id', $member->id)->first(), (int) $member->session_version);
    }

    public static function removalVersion(string $type, ?Model $target): ?string
    {
        if (! $target) {
            return null;
        }

        return match ($type) {
            'listing' => $target->status === 'active' ? $target->reviewVersion() : null,
            'discussion', 'reply', 'event' => in_array($target->status, $type === 'event' ? ['approved', 'cancelled'] : ['approved'], true) ? $target->contentVersion() : null,
            'job', 'business-update' => $target->status === 'approved' ? $target->reviewVersion() : null,
            'business' => $target->status === 'active' ? $target->profileVersion() : null,
            'property' => in_array($target->status, ['published', 'sold'], true) ? PropertyListing::find($target->id)?->contentVersion() : null,
            default => null,
        };
    }

    // Reuse the ordinary moderation endpoints (including their version,
    // conflict, audit and notification checks) inside the report transaction.
    public static function remove(Request $request, string $type, Model $target, string $version, string $note): void
    {
        abort_unless(self::removalVersion($type, $target) !== null, 409);
        $action = clone $request;
        $action->replace(['version' => $version, 'reason' => mb_substr($note, 0, 240), 'notes' => $note,
            'status' => 'removed', 'action' => 'reject', 'decision' => 'rejected', 'return_to_inbox' => '1']);
        $id = (int) $target->id;
        if ($type === 'property') {
            PropertyPublishing::withdraw($request->attributes->get('site'), $request->user(), $id, $version, true);

            return;
        }
        match ($type) {
            'listing' => app(NetworkController::class)->moderate($action, $id, app(Marketplace::class)),
            'discussion' => app(CommunityModerationController::class)->threads($action, $id),
            'reply' => app(CommunityModerationController::class)->replies($action, $id),
            'event' => app(CommunityModerationController::class)->events($action, $id),
            'job' => app(JobReviewController::class)->update($action, $id, app(JobBoard::class)),
            'business' => app(BusinessReviewController::class)->profile($action, $id),
            'business-update' => app(BusinessReviewController::class)->update($action, $id),
            default => abort(422),
        };
    }

    public static function moderateMember(Request $request, string $type, int $id, string $action, string $reason): void
    {
        $member = self::member($type, $id);
        abort_unless($member && isset(self::memberOptions($member)[$action]), 403);
        $input = clone $request;
        $input->replace(['member_action' => $action, 'reason' => match ($reason) {
            'spam' => 'spam', 'harassment' => 'abuse', 'misleading' => 'fraud', default => 'review',
        }, 'current_password' => $request->input('current_password'), 'warning_version' => $request->input('warning_version'),
            'access_version' => $request->input('access_version')]);
        app(AccountRestrictionController::class)->moderate($input, $member->id);
    }
}
