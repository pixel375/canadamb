<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\ContentReports;
use App\Support\MessageAttachments;
use App\Support\MessageDocuments;
use App\Support\ModerationAccess;
use App\Support\ReportActions;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ContentReportReviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(ContentReports::enabled(), 404);
        BoundedPages::validate($request);
        $filters = array_filter($request->validate([
            'status' => 'nullable|in:pending,resolved',
            'type' => ['required_with:target_reference', 'nullable', Rule::in(array_keys(ContentReports::TYPES))],
            'reference' => 'nullable|integer|min:1',
            'target_reference' => 'nullable|integer|min:1',
            'reason' => ['nullable', Rule::in(array_keys(ContentReports::REASONS))],
            'sort' => 'nullable|in:priority,newest,oldest',
        ]), fn ($value) => $value !== null && $value !== '');
        $reviewer = $request->user()->id;
        $matching = $this->matchingQueue($reviewer, $filters);
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $matching->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->when(($filters['sort'] ?? 'priority') === 'priority', fn ($query) => $query->orderByRaw("CASE WHEN reason IN ('harassment', 'privacy') THEN 0 WHEN reason = 'spam' THEN 1 ELSE 2 END"))
            ->orderBy('id', in_array($filters['sort'] ?? 'priority', ['priority', 'oldest'], true) ? 'asc' : 'desc')
            ->paginate(20, total: $total)->appends($filters);
        // The queue must not fetch or display private message bodies. Evidence
        // is available only through an explicit, audited pending-report action.
        $targets = $items->getCollection()->mapWithKeys(fn ($item) => [$item->id => ContentReports::privateType($item->target_type)
            ? null : ContentReports::forReview($item->target_type, $item->target_id, $item)]);

        // Related report counts obey the same conflict exclusions as the
        // queue. Do not group private evidence or different property revisions.
        $keys = $items->getCollection()->reject(fn ($item) => ContentReports::privateType($item->target_type) || $item->target_type === 'property')
            ->unique(fn ($item) => $item->target_type.':'.$item->target_id);
        $relatedCounts = collect();
        if ($keys->isNotEmpty()) {
            $relatedCounts = ContentReports::reviewQueue($reviewer)->where('status', 'pending')
                ->where(function (Builder $query) use ($keys) {
                    foreach ($keys as $item) {
                        $query->orWhere(fn ($target) => $target->where('target_type', $item->target_type)->where('target_id', $item->target_id));
                    }
                })->selectRaw('target_type, target_id, COUNT(*) as total')->groupBy('target_type', 'target_id')->get()
                ->mapWithKeys(fn ($item) => [$item->target_type.':'.$item->target_id => (int) $item->total]);
        }

        return response()->view('admin.content-reports', compact('items', 'filters', 'targets', 'counts', 'relatedCounts'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    private function matchingQueue(int $reviewer, array $filters): Builder
    {
        return ContentReports::reviewQueue($reviewer)
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('target_type', $type))
            ->when($filters['reference'] ?? null, fn ($query, $reference) => $query->where('id', $reference))
            ->when($filters['target_reference'] ?? null, fn ($query, $reference) => $query->where('target_id', $reference))
            ->when($filters['reason'] ?? null, fn ($query, $reason) => $query->where('reason', $reason));
    }

    private function authorizeReviewer(int $reviewer): void
    {
        $actor = User::lockForUpdate()->findOrFail($reviewer);
        abort_unless($actor->hasVerifiedEmail() && $actor->can('manage-network') && ! AccountRestrictions::blocked($reviewer, lock: true), 403);
    }

    public function evidence(Request $request, int $report)
    {
        abort_unless(ContentReports::enabled(), 404);
        $reviewer = $request->user()->id;

        return DB::transaction(function () use ($report, $reviewer) {
            $this->authorizeReviewer($reviewer);
            $item = ContentReports::reviewQueue($reviewer)->where('id', $report)
                ->where('status', 'pending')->whereIn('target_type', ['message', 'message-document'])->lockForUpdate()->firstOrFail();
            $target = ContentReports::forReview($item->target_type, $item->target_id);
            abort_unless($target && ! ContentReports::conflicts($target, $reviewer), 404);
            if ($item->target_type === 'message-document') {
                abort_unless(MessageDocuments::enabled(), 404);
                $document = $target->document()->firstOrFail();
                abort_unless(strlen($document->content) === (int) $document->bytes && hash_equals($document->sha256, hash('sha256', $document->content)), 404);
                Audit::record('content.report-document-accessed', $reviewer, $item->site_id, ['report' => $report]);

                return response($document->content, 200, [
                    'Content-Type' => 'text/plain; charset=utf-8', 'Content-Disposition' => 'attachment; filename="reported-document.txt"',
                    'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow',
                    'Referrer-Policy' => 'no-referrer', 'Content-Security-Policy' => "default-src 'none'; sandbox",
                ]);
            }
            Audit::record('content.report-message-accessed', $reviewer, $item->site_id, ['report' => $report]);

            return response()->view('admin.reported-message-evidence', ['report' => $item->id, 'body' => $target->body])
                ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
        }, attempts: 3);
    }

    public function photo(Request $request, int $report)
    {
        abort_unless(ContentReports::enabled() && MessageAttachments::enabled(), 404);
        $reviewer = $request->user()->id;

        return DB::transaction(function () use ($report, $reviewer) {
            $this->authorizeReviewer($reviewer);
            $item = ContentReports::reviewQueue($reviewer)->where('id', $report)
                ->where('target_type', 'message-photo')->where('status', 'pending')->lockForUpdate()->firstOrFail();
            $target = ContentReports::forReview('message-photo', $item->target_id);
            abort_unless($target && ! ContentReports::conflicts($target, $reviewer), 404);
            $file = $target->attachment()->firstOrFail();
            abort_unless(MessageAttachments::readable($file->image_path), 404);
            $disk = Storage::disk(MessageAttachments::DISK);
            Audit::record('content.report-photo-accessed', $reviewer, $item->site_id, ['report' => $report]);

            return $disk->download($file->image_path, 'reported-photo.webp', [
                'Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow',
                'Referrer-Policy' => 'no-referrer', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]);
        }, attempts: 3);
    }

    public function resolve(Request $request, int $report)
    {
        abort_unless(ContentReports::enabled(), 404);
        $return = DB::transaction(function () use ($request, $report) {
            $this->authorizeReviewer($request->user()->id);
            $item = DB::table('content_reports')->where('id', $report)->lockForUpdate()->firstOrFail();
            abort_unless($item->status === 'pending', 409);
            abort_if($item->target_type === 'property' && ! ContentReports::reviewQueue($request->user()->id)->where('id', $report)->exists(), 403);
            $target = ContentReports::forReview($item->target_type, $item->target_id, $item);
            $conflict = (int) $item->reporter_id === $request->user()->id || ($target && ContentReports::conflicts($target, $request->user()->id));
            if (ContentReports::previewReviewable($item->target_type)) {
                ModerationAccess::authorizeConflict($request->user()->id, $conflict, 'content-report', $report);
            } else {
                abort_if($conflict, 403);
            }
            abort_if(ContentReports::privateType($item->target_type) && (! $target || ! ContentReports::reviewQueue($request->user()->id)->where('id', $report)->exists()), 404);
            $data = $request->validate([
                'moderation_action' => 'nullable|in:dismiss,remove,warn,suspended,banned',
                'note' => 'required_without:moderation_action|nullable|string|min:8|max:1000',
                'target_version' => 'required_if:moderation_action,remove|nullable|string|size:64',
                'return_filters' => 'sometimes|array:status,type,reference,target_reference,reason,sort,page',
                'return_filters.status' => 'nullable|in:pending,resolved',
                'return_filters.type' => ['required_with:return_filters.target_reference', 'nullable', Rule::in(array_keys(ContentReports::TYPES))],
                'return_filters.reference' => 'nullable|integer|min:1',
                'return_filters.target_reference' => 'nullable|integer|min:1',
                'return_filters.reason' => ['nullable', Rule::in(array_keys(ContentReports::REASONS))],
                'return_filters.sort' => 'nullable|in:priority,newest,oldest',
                'return_filters.page' => 'nullable|integer|min:1|max:9999999',
            ]);
            $action = $data['moderation_action'] ?? 'dismiss';
            $note = $data['note'] ?? match ($action) {
                'dismiss' => 'Dismissed without further action.',
                'remove' => 'Removed reported content: '.ContentReports::REASONS[$item->reason],
                'warn' => 'Warning issued to reported member.',
                'suspended' => 'Reported member suspended.',
                'banned' => 'Reported member banned.',
            };
            if ($action === 'remove') {
                abort_unless($target && ! ContentReports::privateType($item->target_type), 409);
                ReportActions::remove($request, $item->target_type, $target, $data['target_version'], $note);
            } elseif ($action !== 'dismiss') {
                ReportActions::moderateMember($request, $item->target_type, (int) $item->target_id, $action, $item->reason);
            }
            DB::table('content_reports')->where('id', $report)->update([
                'status' => 'resolved', 'review_note' => $note, 'reviewer_id' => $request->user()->id,
                'resolved_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record('content.report-resolved', $request->user()->id, $item->site_id, ['report' => $report, 'decision' => $action]);

            return array_filter($data['return_filters'] ?? [], fn ($value) => $value !== null && $value !== '');
        }, attempts: 3);

        if (($return['page'] ?? 1) > 1) {
            $remaining = $this->matchingQueue($request->user()->id, $return)
                ->when($return['status'] ?? null, fn ($query, $status) => $query->where('status', $status))->count();
            $return['page'] = min((int) $return['page'], max(1, (int) ceil($remaining / 20)));
            if ($return['page'] === 1) {
                unset($return['page']);
            }
        }

        return redirect($request->boolean('return_to_inbox') ? '/admin' : '/admin/content-reports'.($return ? '?'.http_build_query($return) : ''))->with('status', in_array($request->input('moderation_action'), ['remove', 'warn', 'suspended', 'banned'], true) ? 'Moderation action saved. Report resolved.' : 'Report review recorded. Content visibility has not been changed.');
    }
}
