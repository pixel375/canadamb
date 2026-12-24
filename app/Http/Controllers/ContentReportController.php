<?php

namespace App\Http\Controllers;

use App\Models\PropertyListing;
use App\Support\Audit;
use App\Support\ContentReports;
use App\Support\LocationScope;
use App\Support\ReportNotices;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContentReportController extends Controller
{
    public function index(Request $request)
    {
        return redirect(LocationScope::detailUrl('/account/settings'));
    }

    public function create(Request $request, string $type, int $target)
    {
        [$item, $reported, $generation] = DB::transaction(function () use ($request, $type, $target) {
            if ($type === 'property') {
                abort_unless(ContentReports::propertyReportingEnabled(), 404);
                PropertyListing::lockForUpdate()->findOrFail($target);
            }
            $item = ContentReports::visible($request->attributes->get('site'), $type, $target, $request->user()->id);
            $generation = $type === 'property' ? ContentReports::propertyEvidence($target)['target_generation'] : null;
            $reported = DB::table('content_reports')->where(['reporter_id' => $request->user()->id, 'target_type' => $type, 'target_id' => $target])
                ->when($generation !== null, fn ($query) => $query->where('target_generation', $generation))->exists();

            return [$item, $reported, $generation];
        });

        $publicPath = $this->returnPath($type, $item);

        return response()->view('account.report-content', compact('item', 'type', 'target', 'reported', 'generation', 'publicPath'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $type, int $target)
    {
        $site = $request->attributes->get('site');
        $item = ContentReports::visible($site, $type, $target, $request->user()->id);
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(ContentReports::REASONS))], 'explanation' => 'nullable|string|min:10|max:1000']);
        $generation = $type === 'property' ? $request->validate(['generation' => 'required|string|size:64'])['generation'] : null;
        DB::transaction(function () use ($request, $site, $type, $target, $data, $generation) {
            if ($type === 'property') {
                // Serialize report creation with withdrawal, renewal and editing.
                PropertyListing::lockForUpdate()->findOrFail($target);
            }
            ContentReports::visible($site, $type, $target, $request->user()->id);
            $evidence = $type === 'property' ? ContentReports::propertyEvidence($target) : [];
            abort_if($type === 'property' && ! hash_equals($evidence['target_generation'], $generation), 409, 'The advertisement changed. Reload before reporting.');
            $created = DB::table('content_reports')->insertOrIgnore(array_replace($data, ['explanation' => $data['explanation'] ?? '']) + $evidence + [
                'reporter_id' => $request->user()->id, 'site_id' => $site->id, 'target_type' => $type,
                'target_id' => $target, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($created) {
                $reportId = DB::table('content_reports')->where(['reporter_id' => $request->user()->id, 'target_type' => $type, 'target_id' => $target])
                    ->when($generation !== null, fn ($query) => $query->where('target_generation', $generation))->value('id');
                ReportNotices::send('admin-report', (int) $reportId);
                Audit::record('content.report-submitted', $request->user()->id, $site->id, ['type' => $type, 'target' => $target]);
            }

            return $created;
        });

        return redirect(LocationScope::detailUrl($this->returnPath($type, $item)))->with('status', 'Thank you for reporting. Moderators will review it shortly.');
    }

    private function returnPath(string $type, Model $item): string
    {
        return match ($type) {
            'profile' => '/users/'.$item->id,
            'property' => '/real-estate/'.$item->id,
            'message', 'message-photo', 'message-document' => '/account/messages/'.$item->conversation_id,
            'business-update' => '/businesses/'.$item->branch->business->slug,
            default => ContentReports::publicPath($type, $item) ?? '/account/settings',
        };
    }
}
