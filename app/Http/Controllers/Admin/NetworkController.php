<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RestrictPrelaunch;
use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\JobPosting;
use App\Models\Listing;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\AgentProfiles;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessAccess;
use App\Support\BusinessChanges;
use App\Support\BusinessDisputes;
use App\Support\BusinessMedia;
use App\Support\BusinessVerification;
use App\Support\CommercialRecords;
use App\Support\CommunitySuggestions;
use App\Support\ContentReports;
use App\Support\KeywordSearch;
use App\Support\LaunchAssessment;
use App\Support\LaunchGovernance;
use App\Support\LocalModeration;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\MessageFileInventory;
use App\Support\ModerationAccess;
use App\Support\NetworkSettings;
use App\Support\NetworkUrl;
use App\Support\OperationalObservations;
use App\Support\OwnerNotifications;
use App\Support\PreviewAccounts;
use App\Support\PreviewContentReview;
use App\Support\PrivacyRequests;
use App\Support\PrivateOperationalMonitor;
use App\Support\ProfessionalProfileReadiness;
use App\Support\PropertyMediaInventory;
use App\Support\PublicOpeningReadiness;
use App\Support\QueueInventory;
use App\Support\RetentionInventory;
use App\Support\ReturnFilters;
use App\Support\SignupLocations;
use App\Support\StagedFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NetworkController extends Controller
{
    public function index(Request $request, NetworkSettings $settings)
    {
        $filters = $request->validate(['queue' => 'nullable|in:all,attention']);
        $reviewer = auth()->id();
        $previewOwner = ModerationAccess::previewOwner($request->user());
        $listingQuery = Listing::where('status', 'pending')->when(! $previewOwner, fn ($query) => $query->where('user_id', '!=', $reviewer));
        $queues = [
            ['label' => 'Marketplace listings', 'query' => $listingQuery, 'url' => '/admin/moderation?status=pending', 'icon' => 'marketplace'],
            ['label' => 'Open listing reports', 'query' => DB::table('listing_reports')->join('listings', 'listings.id', '=', 'listing_reports.listing_id')->whereNull('listing_reports.resolved_at')->when(! $previewOwner, fn ($query) => $query->where('listing_reports.reporter_id', '!=', $reviewer))->when(! $previewOwner, fn ($query) => $query->where('listings.user_id', '!=', $reviewer)), 'url' => '/admin/moderation#reports', 'icon' => 'shield'],
            ['label' => 'Discussions', 'query' => DB::table('community_threads')->where('status', 'pending')->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer))), 'url' => '/admin/community?status=pending#threads', 'icon' => 'discussions'],
            ['label' => 'Replies', 'query' => DB::table('community_replies')->where('status', 'pending')->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer)))->whereExists(fn ($query) => $query->selectRaw('1')->from('community_threads')->whereColumn('community_threads.id', 'community_replies.thread_id')->where('community_threads.status', 'approved')), 'url' => '/admin/community?status=pending#replies', 'icon' => 'messages'],
            ['label' => 'Events', 'query' => DB::table('community_events')->where('status', 'pending')->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer))), 'url' => '/admin/community?status=pending#events', 'icon' => 'calendar'],
            ['label' => 'Job postings', 'query' => JobPosting::where('status', 'pending')->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer)))->when(! $previewOwner, fn ($query) => $query->whereHas('branch.business', fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->whereKey($reviewer)))), 'url' => '/admin/jobs?status=pending', 'icon' => 'briefcase'],
            ['label' => 'Business profiles', 'query' => Business::where('status', 'pending')->when(! $previewOwner, fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->whereKey($reviewer))), 'url' => '/admin/business-review#profiles', 'icon' => 'building'],
            ['label' => 'Ownership claims', 'query' => DB::table('business_claims')->where('status', 'pending')->where('user_id', '!=', $reviewer)->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_memberships')->whereColumn('business_memberships.business_id', 'business_claims.business_id')->where('user_id', $reviewer)), 'url' => '/admin/business-review#claims', 'icon' => 'person'],
            ['label' => 'Business updates', 'query' => BusinessUpdate::where('status', 'pending')->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer)))->when(! $previewOwner, fn ($query) => $query->whereHas('branch.business', fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->whereKey($reviewer)))), 'url' => '/admin/business-review#updates', 'icon' => 'news'],
        ];
        $listingCount = (clone $listingQuery)->count();
        if (config('network.property_drafts')) {
            $queues[] = ['label' => 'Private property reviews', 'count' => PropertyListing::where('status', 'submitted')->where('owner_id', '!=', $reviewer)->count(), 'url' => '/admin/properties', 'icon' => 'house'];
        }
        if (ContentReports::enabled()) {
            $queues[] = ['label' => 'Content reports', 'query' => ContentReports::reviewQueue($reviewer)->where('status', 'pending'), 'url' => '/admin/content-reports?status=pending', 'icon' => 'shield'];
        }
        foreach ([
            [BusinessChanges::enabled(), 'business_change_requests', 'requester_id', ['pending'], 'Branch and contact changes', '/admin/business-changes', 'building'],
            [BusinessDisputes::enabled(), 'business_disputes', 'claimant_id', ['pending', 'escalated'], 'Ownership disputes', '/admin/business-disputes', 'person'],
            [BusinessAccess::enabled(), 'business_access_requests', 'requester_id', ['accepted'], 'Ownership transfers', '/admin/business-transfers', 'person'],
        ] as [$enabled, $table, $actor, $statuses, $label, $url, $icon]) {
            if (empty($enabled)) {
                continue;
            }
            $query = DB::table($table)->whereIn('status', $statuses)->where($actor, '!=', $reviewer)
                ->whereNotExists(fn ($members) => $members->selectRaw('1')->from('business_memberships')
                    ->whereColumn('business_memberships.business_id', $table.'.business_id')->where('user_id', $reviewer));
            if ($table === 'business_access_requests') {
                $query->where('kind', 'transfer')->where('recipient_id', '!=', $reviewer)->where('expires_at', '>', now());
            }
            $queues[] = ['label' => $label, 'count' => $query->count(), 'url' => $url, 'icon' => $icon];
        }
        if (BusinessMedia::enabled()) {
            $queues[] = ['label' => 'Business media', 'count' => BusinessMedia::reviewableBy($reviewer)->where('business_profile_media.status', 'pending')->count(),
                'url' => '/admin/business-media', 'icon' => 'photo'];
        }
        if (auth()->user()->can('manage-theme')) {
            if (PrivacyRequests::enabled()) {
                $queues[] = ['label' => 'Privacy requests', 'count' => DB::table('account_privacy_requests')->whereIn('status', ['pending', 'in-review'])->where('user_id', '!=', $reviewer)->count(), 'url' => '/admin/privacy-requests', 'icon' => 'shield'];
            }
            if (CommercialRecords::enabled()) {
                $queues[] = ['label' => 'Advertising reviews', 'count' => DB::table('advertising_campaigns')->where('status', 'pending')
                    ->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $reviewer))
                    ->whereNotExists(fn ($members) => $members->selectRaw('1')->from('business_memberships')
                        ->whereColumn('business_memberships.business_id', 'advertising_campaigns.business_id')->where('user_id', $reviewer))->count(),
                    'url' => '/admin/advertising?status=pending', 'icon' => 'news'];
            }
        }
        if (auth()->user()->can('manage-news')) {
            $queues[] = ['label' => 'News drafts', 'count' => DB::table('news_articles')->where('status', 'draft')->count(), 'url' => '/admin/news#editorial-queue', 'icon' => 'news'];
        }

        if (AgentProfiles::enabled()) {
            $queues[] = ['label' => 'Real estate agent profiles', 'count' => DB::table('real_estate_agent_profiles')->where('status', 'pending')->where('user_id', '!=', $reviewer)->count(), 'url' => '/admin/agent-profiles?status=pending', 'icon' => 'house'];
        }
        if (BusinessVerification::renewalEnabled()) {
            $renewals = DB::table('business_verifications')->where('application_key', 'like', 'renewal:%')->whereNull('confirmed_at')->whereNull('invalidated_at');
            $eligible = (clone $renewals)->where('user_id', '!=', $reviewer)->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_memberships')
                ->whereColumn('business_memberships.business_id', 'business_verifications.business_id')->where('user_id', $reviewer));
            $queues[] = ['label' => 'Business verification renewals', 'count' => $eligible->count(), 'total' => $renewals->count(), 'url' => '/admin/business-verifications', 'icon' => 'building'];
        }
        if (CommunitySuggestions::enabled()) {
            $queues[] = ['label' => 'Community suggestions', 'count' => DB::table('community_suggestions')->where('status', 'pending')->count(), 'url' => '/admin/community-suggestions', 'icon' => 'map'];
        }
        if (config('network.prelaunch') && auth()->user()->can('manage-theme')) {
            $queues[] = ['label' => 'Test account verification', 'count' => PreviewAccounts::legacy()->whereNull('email_verified_at')->count(), 'url' => '/admin/test-accounts?status=pending', 'icon' => 'person'];
        }

        // Report aggregate outstanding work even when this particular reviewer
        // cannot act on it; never expose conflicted content or private evidence.
        $totalQueries = [
            'Marketplace listings' => Listing::where('status', 'pending'),
            'Open listing reports' => DB::table('listing_reports')->whereNull('resolved_at'),
            'Discussions' => DB::table('community_threads')->where('status', 'pending'),
            'Replies' => DB::table('community_replies')->where('status', 'pending'),
            'Events' => DB::table('community_events')->where('status', 'pending'),
            'Job postings' => JobPosting::where('status', 'pending'),
            'Business profiles' => Business::where('status', 'pending'),
            'Ownership claims' => DB::table('business_claims')->where('status', 'pending'),
            'Business updates' => BusinessUpdate::where('status', 'pending'),
        ];
        foreach ([
            'Private property reviews' => ['property_listings', ['submitted']],
            'Content reports' => ['content_reports', ['pending']],
            'Branch and contact changes' => ['business_change_requests', ['pending']],
            'Ownership disputes' => ['business_disputes', ['pending', 'escalated']],
            'Business media' => ['business_profile_media', ['pending']],
            'Privacy requests' => ['account_privacy_requests', ['pending', 'in-review']],
            'Advertising reviews' => ['advertising_campaigns', ['pending']],
            'Real estate agent profiles' => ['real_estate_agent_profiles', ['pending']],
        ] as $label => [$table, $statuses]) {
            if (in_array($label, array_column($queues, 'label'), true)) {
                $totalQueries[$label] = DB::table($table)->whereIn('status', $statuses);
            }
        }
        if (BusinessAccess::enabled()) {
            $totalQueries['Ownership transfers'] = DB::table('business_access_requests')->where('kind', 'transfer')->where('status', 'accepted')->where('expires_at', '>', now());
        }
        $reviewLinks = [
            'Marketplace listings' => ['id', 'title', '/admin/moderation?status=pending&listing_reference=%d#listing-review-results'],
            'Open listing reports' => ['listing_reports.id', 'listings.title', '/admin/moderation?reference=%d#reports'],
            'Discussions' => ['id', 'title', '/admin/community?status=pending&kind=threads&reference=%d#threads'],
            'Replies' => ['id', null, '/admin/community?status=pending&kind=replies&reference=%d#replies'],
            'Events' => ['id', 'title', '/admin/community?status=pending&kind=events&reference=%d#events'],
            'Job postings' => ['id', 'title', '/admin/jobs?status=pending&reference=%d'],
            'Business profiles' => ['id', 'name', '/admin/business-review?kind=profiles&reference=%d#profiles'],
            'Ownership claims' => ['id', null, '/admin/business-review?kind=claims&reference=%d#claims'],
            'Business updates' => ['id', 'title', '/admin/business-review?kind=updates&reference=%d#updates'],
            'Content reports' => ['id', null, '/admin/content-reports?status=pending&reference=%d'],
        ];
        foreach ($queues as &$queue) {
            if (isset($queue['query'])) {
                $query = $queue['query'];
                $queue['count'] = (clone $query)->count();
                [$id, $title, $url] = $reviewLinks[$queue['label']];
                $columns = [$id.' as review_id'];
                if ($title !== null) {
                    $columns[] = $title.' as review_title';
                }
                $queue['reviews'] = (clone $query)->oldest($id)->limit(3)->get($columns)->map(fn ($row) => [
                    'title' => $row->review_title ?? ('#'.$row->review_id),
                    'url' => sprintf($url, $row->review_id),
                ])->all();
                unset($queue['query']);
            }
            $queue['total'] = $queue['total'] ?? (isset($totalQueries[$queue['label']]) ? $totalQueries[$queue['label']]->count() : $queue['count']);
            $queue['restricted'] = max(0, $queue['total'] - $queue['count']);
        }
        unset($queue);

        $queueTotal = array_sum(array_column($queues, 'total'));
        $attentionCount = count(array_filter($queues, fn ($queue) => $queue['total'] > 0));
        $attentionOnly = ($filters['queue'] ?? null) === 'attention';
        $visibleQueues = collect($queues)->when($attentionOnly, fn ($items) => $items->filter(fn ($queue) => $queue['total'] > 0))
            ->sortByDesc('total')->values()->all();

        return view('admin.index', [
            'queues' => $visibleQueues, 'queueTotal' => $queueTotal, 'attentionCount' => $attentionCount, 'attentionOnly' => $attentionOnly,
            'prelaunch' => (bool) config('network.prelaunch'),
            'recentAudit' => DB::table('audit_logs')->select('audit_logs.action', 'audit_logs.created_at', 'users.name')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')->latest('audit_logs.id')->limit(6)->get(),
            'sites' => Site::count(), 'active' => Site::where('status', 'active')->count(),
            'locations' => Location::selectable()->count(), 'accounts' => User::count(),
            'pending' => $listingCount, 'version' => $settings->state()->version,
        ]);
    }

    public function mediaInventory(Request $request, PropertyMediaInventory $media, MessageFileInventory $messages)
    {
        $filters = $request->validate(['limit' => 'nullable|integer|in:50,100,250']);
        $limit = (int) ($filters['limit'] ?? 50);
        $results = $media->inspect($limit) + ['private_messages' => $messages->inspect($limit)];

        return response()->view('admin.media-inventory', compact('results', 'limit'))->header('Cache-Control', 'private, no-store');
    }

    public function retention(Request $request)
    {
        $data = $request->validate(['days' => 'required|integer|in:30,90,180,365']);
        $days = (int) $data['days'];
        $counts = DB::transaction(function () use ($request, $days) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'super_admin' && $actor->hasVerifiedEmail() && AccountRestrictions::blocked($actor->id, lock: true) === false, 403);
            $counts = RetentionInventory::inspect($days);
            Audit::record('privacy.retention-inspected', $actor->id, context: ['days' => $days]);

            return $counts;
        }, attempts: 3);

        return response()->view('admin.retention', compact('counts', 'days'))->header('Cache-Control', 'private, no-store');
    }

    public function readiness(NetworkSettings $settings)
    {
        $prelaunch = (bool) config('network.prelaunch');
        $checks = [
            ['label' => 'Prelaunch access configuration', 'value' => $prelaunch ? 'Enabled' : 'Disabled', 'note' => 'Configuration only; use external HTTP checks to verify enforcement.'],
            ['label' => 'Prelaunch password gate', 'value' => RestrictPrelaunch::validHash(config('network.prelaunch_password_hash')) ? 'Configured' : 'Not configured', 'note' => 'Password remains separate from member and administrator sign-in.'],
            ['label' => 'Registration', 'value' => $settings->registrationAllowed() ? ($prelaunch ? 'Protected testing only' : 'Publicly available') : 'Disabled', 'note' => 'Public registration has a separate deployment switch.'],
            ['label' => 'Community sign-in', 'value' => config('network.sso_enabled') ? 'Enabled' : 'Disabled', 'note' => 'Verify a real HTTPS round trip on participating domains.'],
            ['label' => 'Scheduled queue draining', 'value' => config('network.cron_queue_drain') ? 'Configured' : 'Disabled', 'note' => 'Does not establish that the host scheduler is running.'],
            ['label' => 'News polling', 'value' => $prelaunch ? 'Suppressed during prelaunch' : (config('network.news_polling') ? 'Configured' : 'Disabled'), 'note' => 'Verify real publisher feed access before enabling scheduled ingestion.'],
            ['label' => 'Private property drafts', 'value' => config('network.property_drafts') ? 'Enabled' : 'Disabled', 'note' => 'Private review is not publication permission.'],
            ['label' => 'Public property advertisements', 'value' => config('network.real_estate_public_listings') ? 'Enabled' : 'Disabled', 'note' => 'Keep disabled until ownership and publication requirements are approved.'],
            ['label' => 'Central contact address', 'value' => NetworkUrl::main()->contact_email ? 'Configured' : 'Missing', 'note' => 'Configuration does not verify mailbox delivery or monitoring.'],
            ['label' => 'Application mail', 'value' => $prelaunch ? 'Suppressed during prelaunch' : 'Delivery requires verification', 'note' => 'Test verification and password reset delivery before public launch.'],
        ];
        $unverified = User::whereNull('email_verified_at')->count();

        $staged = StagedFeatures::inspect();

        $queue = app(QueueInventory::class)->inspect();

        $assessment = app(LaunchAssessment::class);
        $launch = $assessment->configuration();
        $propertyPreview = $assessment->privatePropertyPreview();
        $delivery = $assessment->deliveryConfiguration();

        $operations = app(OperationalObservations::class)->inspect($queue);

        $professional = ProfessionalProfileReadiness::inspect();
        $monitoring = auth()->user()->can('manage-theme') ? app(PrivateOperationalMonitor::class)->read() : [];

        return response()->view('admin.readiness', compact('monitoring', 'checks', 'unverified', 'staged', 'queue', 'launch', 'operations', 'professional', 'propertyPreview', 'delivery'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function publicOpening(Request $request, PublicOpeningReadiness $opening)
    {
        $data = $request->validate([
            'phase' => ['nullable', Rule::in(array_keys(PublicOpeningReadiness::PHASES))],
            'property' => ['nullable', 'boolean'],
            'activity_email' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
        ]);
        $report = $opening->inspect($data['phase'] ?? 'browse', (bool) ($data['property'] ?? false), (bool) ($data['activity_email'] ?? false), (bool) ($data['active'] ?? false));

        return response()->view('admin.public-opening', ['report' => $report, 'phases' => PublicOpeningReadiness::PHASES,
            'governance' => app(LaunchGovernance::class)->inspect()])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function previewContent(Request $request, PreviewContentReview $review)
    {
        BoundedPages::validate($request);
        $filters = $request->validate([
            'portal' => ['nullable', Rule::in(PreviewContentReview::HOSTS)],
            'type' => ['nullable', Rule::in(array_keys(PreviewContentReview::TYPES))],
            'q' => 'nullable|string|max:100', 'reference' => 'nullable|integer|min:1',
        ]);
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '') + ['portal' => 'canadamb.ca', 'type' => 'marketplace'];
        $site = Site::with('domain')->where('status', 'active')->whereHas('domain', fn ($domain) => $domain->where('host', $filters['portal']))->firstOrFail();
        $items = $review->records($site, $filters['type'], $filters);
        $legacy = PreviewAccounts::legacy()->count();
        $manual = PreviewAccounts::manualVerificationOutstanding()->count();

        return response()->view('admin.preview-content', ['items' => $items, 'filters' => $filters, 'types' => PreviewContentReview::TYPES,
            'hosts' => PreviewContentReview::HOSTS, 'legacy' => $legacy, 'manual' => $manual])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function members(Request $request)
    {
        BoundedPages::validate($request);
        $roles = ['member' => 'Member', 'news_editor' => 'News editor', 'network_admin' => 'Network administrator', 'super_admin' => 'Super administrator'];
        $signupLocationsEnabled = SignupLocations::enabled();
        $rules = ['q' => 'nullable|string|max:100', 'reference' => 'nullable|integer|min:1',
            'role' => ['nullable', Rule::in(array_keys($roles))], 'verification' => 'nullable|in:verified,unverified', 'sort' => 'nullable|in:newest,oldest,name'];
        if ($signupLocationsEnabled) {
            $rules['signup_location'] = ['bail', 'nullable', 'integer', 'min:1',
                LocationScope::filterRule('id')];
        }
        $filters = array_filter($request->validate($rules), fn ($value) => $value !== null && $value !== '');
        $members = User::query()->select(['id', 'name', 'role', 'email_verified_at', 'created_at', 'session_version'])
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name']))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when(($filters['verification'] ?? null) === 'verified', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->when(($filters['verification'] ?? null) === 'unverified', fn ($query) => $query->whereNull('email_verified_at'))
            ->when($filters['signup_location'] ?? null, fn ($query, $id) => $query->whereExists(fn ($locations) => $locations->selectRaw('1')
                ->from('user_signup_locations')->whereColumn('user_signup_locations.user_id', 'users.id')->where('location_id', $id)));
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $members->oldest('id'),
            'name' => $members->orderBy('name')->orderBy('id'),
            default => $members->latest('id'),
        };
        $members = $members->paginate(25)->appends($filters);
        $reportsEnabled = ContentReports::enabled();
        $signupChoices = $signupLocationsEnabled ? SignupLocations::choices() : collect();
        // Only query public signup-community labels for the current page.
        $signupNames = $signupLocationsEnabled ? DB::table('user_signup_locations')
            ->join('locations', 'locations.id', '=', 'user_signup_locations.location_id')
            ->whereIn('user_signup_locations.user_id', $members->getCollection()->modelKeys())
            ->whereIn('locations.id', Location::usable()->select('id'))
            ->pluck('locations.name', 'user_signup_locations.user_id') : collect();

        $restrictionsEnabled = AccountRestrictions::enabled() && $request->user()->role === 'super_admin';
        $restrictions = $restrictionsEnabled ? DB::table('account_restrictions')->whereIn('user_id', $members->getCollection()->modelKeys())->get()->keyBy('user_id') : collect();

        $localModerationEnabled = LocalModeration::enabled() && $request->user()->role === 'super_admin';
        $localAssignments = $localModerationEnabled ? DB::table('local_moderators')->whereIn('user_id', $members->getCollection()->modelKeys())->get()->keyBy('user_id') : collect();
        $localChoices = $localModerationEnabled ? Location::selectable()->orderBy('name')->get(['id', 'name']) : collect();
        $warningsEnabled = $restrictionsEnabled && OwnerNotifications::enabled();

        return response()->view('admin.members', compact('warningsEnabled', 'localModerationEnabled', 'localAssignments', 'localChoices', 'members', 'filters', 'roles', 'reportsEnabled', 'signupLocationsEnabled', 'signupChoices', 'signupNames', 'restrictionsEnabled', 'restrictions'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function audit(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'period' => 'nullable|in:7,30,90',
            'site' => ['nullable', Rule::in(array_merge(['network'], Site::pluck('id')->map(fn ($id) => (string) $id)->all()))],
            'actor' => 'nullable|in:system,member', 'actor_id' => 'nullable|integer|min:1|prohibits:actor', 'member_id' => 'nullable|integer|min:1', 'reference' => 'nullable|integer|min:1']);
        abort_if(isset($filters['member_id']) && $request->user()->can('manage-theme') === false, 403);
        BoundedPages::validate($request);
        $sites = Site::orderBy('name')->get(['id', 'name']);
        $entries = DB::table('audit_logs')->select('audit_logs.id', 'audit_logs.action', 'audit_logs.site_id', 'audit_logs.actor_id', 'audit_logs.created_at', 'users.name', 'sites.name as site_name')
            ->leftJoin('sites', 'sites.id', '=', 'audit_logs.site_id')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters) {
                foreach (KeywordSearch::patterns($filters['q']) as $pattern) {
                    $query->where(fn ($match) => $match->whereRaw("LOWER(audit_logs.action) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(users.name) LIKE ? ESCAPE '!'", [$pattern]));
                }
            })
            ->when(($filters['site'] ?? null) === 'network', fn ($query) => $query->whereNull('audit_logs.site_id'))
            ->when(isset($filters['site']) && $filters['site'] !== 'network', fn ($query) => $query->where('audit_logs.site_id', (int) $filters['site']))
            ->when(($filters['actor'] ?? null) === 'system', fn ($query) => $query->whereNull('audit_logs.actor_id'))
            ->when(($filters['actor'] ?? null) === 'member', fn ($query) => $query->whereNotNull('audit_logs.actor_id'))
            ->when($filters['actor_id'] ?? null, fn ($query, $id) => $query->where('audit_logs.actor_id', $id))
            ->when($filters['member_id'] ?? null, fn ($query, $id) => $query->whereIn('audit_logs.action', ['user.warning-issued', 'user.access-changed', 'user.local-moderator-changed'])->where('audit_logs.context->member', (int) $id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('audit_logs.id', $id))
            ->when($filters['period'] ?? null, fn ($query, $days) => $query->where('audit_logs.created_at', '>=', now()->subDays((int) $days)))
            ->latest('audit_logs.id')->paginate(25)->appends($filters);

        return response()->view('admin.audit', compact('entries', 'filters', 'sites'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function moderation(Request $request)
    {
        BoundedPages::validate($request, 'page', 'reports_page');
        $filters = $request->validate($this->moderationFilters());
        $previewOwner = ModerationAccess::previewOwner($request->user());
        $matching = Listing::whereIn('status', ['pending', 'active', 'rejected', 'expired', 'sold', 'removed'])->when(! $previewOwner, fn ($query) => $query->where('user_id', '!=', $request->user()->id))
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filters['listing_reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']));
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();

        return view('admin.moderation', ['filters' => $filters, 'counts' => $counts, 'places' => Location::selectable()->orderBy('name')->get(['id', 'name']), 'items' => $matching->with(['location', 'seller', 'categoryRecord', 'media'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END")
            ->latest('updated_at')->latest('id')->paginate(25, total: $total)->withQueryString(), 'reports' => DB::table('listing_reports')
            ->join('listings', 'listings.id', '=', 'listing_reports.listing_id')
            ->when(($filters['report_status'] ?? 'pending') === 'resolved', fn ($query) => $query->whereNotNull('listing_reports.resolved_at'), fn ($query) => $query->whereNull('listing_reports.resolved_at'))
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->where('listings.location_id', $id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('listing_reports.id', $id))
            ->when(! $previewOwner, fn ($query) => $query->where('listings.user_id', '!=', $request->user()->id))
            ->when(! $previewOwner, fn ($query) => $query->where('listing_reports.reporter_id', '!=', $request->user()->id))->latest('listing_reports.id')
            ->paginate(15, ['listing_reports.id', 'listing_reports.reason', 'listing_reports.resolved_at', 'listing_reports.created_at', 'listings.title'], 'reports_page')->withQueryString()]);
    }

    public function resolveReport(Request $request, int $report)
    {
        $return = $this->moderationReturn($request, 'reports');
        $data = $request->validate(['note' => 'required|string|max:240']);
        DB::transaction(function () use ($request, $report, $data) {
            $initial = DB::table('listing_reports')->where('id', $report)->firstOrFail();
            $listing = Listing::lockForUpdate()->findOrFail($initial->listing_id);
            $row = DB::table('listing_reports')->where('id', $report)->lockForUpdate()->firstOrFail();
            ModerationAccess::authorizeConflict($request->user()->id, $listing->user_id === $request->user()->id || (int) $row->reporter_id === $request->user()->id, 'listing-report', $report);
            abort_unless($row->resolved_at === null, 409);
            DB::table('listing_reports')->where('id', $report)->update(['resolved_at' => now(), 'updated_at' => now()]);
            Audit::record('listing.report-resolved', $request->user()->id, context: [
                'report' => $report, 'note' => $data['note'],
            ]);
        });

        return redirect($return)->with('status', 'Listing report resolved.');
    }

    public function moderateSelected(Request $request, Marketplace $marketplace)
    {
        $return = $this->moderationReturn($request, 'listing-review-results');
        $data = $request->validate([
            'status' => 'required|in:active,rejected,removed',
            'reason' => 'required_unless:status,active|nullable|string|max:240',
            'listings' => 'required|array|list|min:1|max:10',
            'listings.*' => 'required|integer|distinct|min:1',
            'versions' => 'required|array|max:25', 'versions.*' => 'required|string|size:64',
            'confirm_review' => 'accepted',
        ]);
        $reviewer = $request->user()->id;
        DB::transaction(function () use ($data, $marketplace, $reviewer) {
            $items = Listing::whereIn('id', $data['listings'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['listings']), 404);
            foreach ($items as $item) {
                ModerationAccess::authorizeConflict($reviewer, $item->user_id === $reviewer, 'listing', $item->id);
                $requiredStatus = $data['status'] === 'removed' ? 'active' : 'pending';
                if ($item->status !== $requiredStatus || ! isset($data['versions'][$item->id])
                    || ! hash_equals($item->reviewVersion(), $data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['listings' => 'A selected listing changed or is ineligible. No moderation actions were saved.']);
                }
            }
            foreach ($items as $item) {
                $marketplace->changeStatus($item, $data['status'], $reviewer, $data['reason'] ?? null);
                Audit::record('listing.'.$data['status'], $reviewer, context: ['listing' => $item->id, 'batch' => true]);
            }
        }, attempts: 3);

        return redirect($return)->with('status', count($data['listings']).' selected listings moderated.');
    }

    public function moderate(Request $request, int $listing, Marketplace $marketplace)
    {
        $return = $this->moderationReturn($request, 'listing-review-results');
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'rejected', 'removed'])],
            'reason' => ['required_unless:status,active', 'nullable', 'string', 'max:240'],
            'version' => 'required|string|size:64',
        ]);

        DB::transaction(function () use ($request, $listing, $data, $marketplace) {
            $item = Listing::lockForUpdate()->findOrFail($listing);
            ModerationAccess::authorizeConflict($request->user()->id, $item->user_id === $request->user()->id, 'listing', $listing);
            abort_unless(hash_equals($item->reviewVersion(), $data['version']), 409, 'Listing changed. Reload before reviewing.');
            abort_unless(in_array($item->status, ['pending', 'active'], true), 409);
            abort_if(in_array($data['status'], ['active', 'rejected'], true) && $item->status !== 'pending', 409);
            $marketplace->changeStatus($item, $data['status'], $request->user()->id, $data['reason'] ?? null);
            Audit::record('listing.'.$data['status'], $request->user()->id, context: ['listing' => $listing]);
        });

        return redirect($return)->with('status', 'Moderation action saved.');
    }

    private function moderationFilters(): array
    {
        return ['status' => 'nullable|in:pending,active,rejected,expired,sold,removed', 'q' => 'nullable|string|max:100',
            'location' => 'nullable|integer|exists:locations,id', 'report_status' => 'nullable|in:pending,resolved', 'reference' => 'nullable|integer|min:1', 'listing_reference' => 'nullable|integer|min:1'];
    }

    private function moderationReturn(Request $request, string $section): string
    {
        $rules = $this->moderationFilters() + ['page' => 'nullable|integer|min:1|max:9999999', 'reports_page' => 'nullable|integer|min:1|max:9999999'];
        $filters = ReturnFilters::validated($request, $rules);
        unset($filters[$section === 'reports' ? 'reports_page' : 'page']);

        return '/admin/moderation'.($filters ? '?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986) : '').($request->has('return_filters') ? '#'.$section : '');
    }
}
