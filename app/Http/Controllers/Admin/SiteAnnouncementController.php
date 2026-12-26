<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Support\AccountRestrictions;
use App\Support\NetworkSettings;
use App\Support\SiteAnnouncements;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SiteAnnouncementController extends Controller
{
    public function index(Request $request, NetworkSettings $settings)
    {
        $this->authorizeCentral($request);
        $state = $settings->state();

        return response()->view('admin.site-announcements', [
            'announcements' => $settings->revision($state->published_id)['site_announcements'] ?? [],
            'sites' => Site::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'version' => NetworkSettings::stateVersion($state),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function publish(Request $request, NetworkSettings $settings)
    {
        $this->authorizeCentral($request);
        $data = $request->validate([
            'configuration_version' => 'required|string|size:64',
            'label' => 'required|string|max:24',
            'title' => 'nullable|string|max:100',
            'body' => 'required|string|max:500',
            'expires_on' => 'nullable|date_format:Y-m-d|after_or_equal:'.today('America/Winnipeg')->toDateString(),
            'audience' => 'required|in:all,selected',
            'site_ids' => 'required_if:audience,selected|nullable|array|max:100',
            'site_ids.*' => 'integer|distinct',
        ]);
        $ids = array_map('intval', $data['site_ids'] ?? []);
        if ($data['audience'] === 'selected' && ($ids === [] || Site::where('status', 'active')->whereIn('id', $ids)->count() !== count($ids))) {
            throw ValidationException::withMessages(['site_ids' => 'Select active websites.']);
        }
        $announcement = [
            'id' => (string) Str::uuid(),
            'label' => $data['label'],
            'title' => $data['title'] ?? '',
            'body' => $data['body'],
            'expires_on' => $data['expires_on'] ?? null,
            'all_sites' => $data['audience'] === 'all',
            'site_ids' => $data['audience'] === 'all' ? [] : $ids,
        ];
        $settings->updateSiteAnnouncements($request->user()->id, $data['configuration_version'], function (array $current) use ($announcement) {
            // Expired notices remain in existing revisions and no longer take an active slot.
            $current = array_values(array_filter($current, SiteAnnouncements::current(...)));
            if (count($current) >= SiteAnnouncements::MAX_ACTIVE) {
                throw ValidationException::withMessages(['body' => 'Remove an announcement before posting another.']);
            }
            array_unshift($current, $announcement);

            return $current;
        });

        return redirect('/admin/announcements')->with('status', 'Announcement published.');
    }

    public function remove(Request $request, NetworkSettings $settings, string $announcement)
    {
        $this->authorizeCentral($request);
        $data = $request->validate(['configuration_version' => 'required|string|size:64']);
        $settings->updateSiteAnnouncements($request->user()->id, $data['configuration_version'], function (array $current) use ($announcement) {
            $remaining = array_values(array_filter($current, fn ($item) => $item['id'] !== $announcement));
            abort_if(count($remaining) === count($current), 404);

            return $remaining;
        });

        return redirect('/admin/announcements')->with('status', 'Announcement removed.');
    }

    private function authorizeCentral(Request $request): void
    {
        abort_unless($request->attributes->get('site')?->isNetwork(), 404);
        abort_if(AccountRestrictions::blocked($request->user()->id), 403);
    }
}
