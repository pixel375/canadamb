<?php

use App\Models\JobPosting;
use App\Models\Listing;
use App\Models\Site;
use App\Models\User;
use App\Support\Audit;
use App\Support\Identity;
use App\Support\JobBoard;
use App\Support\LaunchAssessment;
use App\Support\Marketplace;
use App\Support\MemberProfileRelease;
use App\Support\MessageDocuments;
use App\Support\MessageFileInventory;
use App\Support\OgImageRenderer;
use App\Support\OneSignalActivity;
use App\Support\OneSignalPilot;
use App\Support\OtherRuralRelease;
use App\Support\OwnerNotifications;
use App\Support\PrelaunchFeatureRelease;
use App\Support\PropertyMediaInventory;
use App\Support\PublicOpeningReadiness;
use App\Support\PushDelivery;
use App\Support\QueueInventory;
use App\Support\SearchAlertPreview;
use App\Support\StagedActivationPlan;
use App\Support\StagedFeatures;
use App\Support\TransactionalEmail;
use App\Support\VapidPush;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('network:sync-sso', function () {
    Site::whereNotNull('location_id')->where('status', 'active')->each(function (Site $site) {
        Identity::provision($site);
        $this->info('OAuth redirect registered for '.$site->domain->host);
    });
})->purpose('Register the exact OAuth callback for each active community domain');

Artisan::command('network:admin {email}', function (string $email) {
    $email = strtolower($email);
    $password = $this->secret('Password (at least 12 characters)');
    $repeat = $this->secret('Repeat password');
    $validator = Validator::make(['email' => $email, 'password' => $password, 'password_confirmation' => $repeat], [
        'email' => 'required|email|max:254|unique:users,email',
        'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(12)],
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    DB::transaction(function () use ($email, $password) {
        $user = User::create(['name' => 'Network administrator', 'email' => $email, 'password' => $password]);
        $user->forceFill(['email_verified_at' => now(), 'role' => 'super_admin'])->save();
        Audit::record('network.admin-created', $user->id);
    });
    $this->info('Administrator created.');
})->purpose('Create a network administrator interactively');

Artisan::command('marketplace:expire', function (Marketplace $marketplace) {
    Listing::where('status', 'active')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '<=', now()))->eachById(function (Listing $item) use ($marketplace) {
        DB::transaction(function () use ($item, $marketplace) {
            $listing = Listing::lockForUpdate()->find($item->id);
            if ($listing && $listing->status === 'active' && $listing->sellerStatus() === 'expired') {
                $marketplace->changeStatus($listing, 'expired', null, $listing->expires_at === null ? 'Missing publication deadline; listing was not public.' : null);
            }
        });
    });
})->purpose('Expire published listings and preserve status history');

Schedule::command('marketplace:expire')->hourly()->withoutOverlapping(5);
Artisan::command('job-postings:expire', function (JobBoard $board) {
    $due = JobPosting::whereIn('status', ['pending', 'approved'])->where('closing_on', '<', $board->closingToday());
    $ids = (clone $due)->oldest('id')->limit(200)->pluck('id');
    $count = DB::transaction(function () use ($ids, $board) {
        $items = JobPosting::whereIn('id', $ids)->whereIn('status', ['pending', 'approved'])
            ->where('closing_on', '<', $board->closingToday())->orderBy('id')->lockForUpdate()->get();
        foreach ($items as $item) {
            $item->forceFill(['status' => 'expired'])->save();
            OwnerNotifications::record($item->author_id, 'job', $item->id, 'expired');
        }

        return $items->count();
    }, attempts: 3);
    $this->info("Expired $count job posting(s).");
})->purpose('Expire a batch of job postings after their Manitoba closing date');
Schedule::command('job-postings:expire')->hourly()->withoutOverlapping(5);
Artisan::command('network:staged-features', function () {
    $features = StagedFeatures::inspect();
    $this->line(json_encode($features, JSON_THROW_ON_ERROR));

    return collect($features)->contains(fn ($feature) => $feature['drift'] || ($feature['configured'] && ! $feature['ready'])) ? 1 : 0;
})->purpose('Read-only inventory of proposed migrations, schema and activation switches');

Artisan::command('network:staged-plan {--reviewed-email-schema : Accept only the exact reviewed pending transactional email migration} {--reviewed-weather-schema : Accept only the exact reviewed pending weather preference migration} {--reviewed-category : Accept only the exact reviewed pending Marketplace category migration} {--reviewed-member-ip-schema : Accept only the exact reviewed pending member IP migration} {--reviewed-news-schema : Accept only the exact reviewed pending News automation migration batch} {--reviewed-discussion-photo-schema : Accept only the exact reviewed pending discussion photo migration} {--reviewed-job-application-schema : Accept only the exact reviewed pending job applications migration} {--reviewed-homepage-preference-schema : Accept only the exact reviewed pending homepage preferences migration} {--reviewed-profile-review-schema : Accept only the exact reviewed pending profile review migration} {--reviewed-business-location-schema : Accept only the exact reviewed pending business location migration}', function () {
    $reviewed = $this->option('reviewed-email-schema');
    $weather = $this->option('reviewed-weather-schema');
    $category = $this->option('reviewed-category');
    $ip = $this->option('reviewed-member-ip-schema');
    $news = $this->option('reviewed-news-schema');
    $discussionPhotos = $this->option('reviewed-discussion-photo-schema');
    $jobApplications = $this->option('reviewed-job-application-schema');
    $homepage = $this->option('reviewed-homepage-preference-schema');
    $profileReview = $this->option('reviewed-profile-review-schema');
    $businessLocation = $this->option('reviewed-business-location-schema');
    $approvedScopes = (int) $reviewed + (int) $weather + (int) $category + (int) $ip + (int) $news + (int) $discussionPhotos + (int) $jobApplications + (int) $homepage + (int) $profileReview + (int) $businessLocation;
    if ($approvedScopes > 0 && ($approvedScopes !== 1 || ! app()->isProduction() || getenv('CANADAMB_DEPLOYMENT_MODE') !== 'production-update'
        || getenv('CANADAMB_ACTIVATION_CONFIRMED') !== basename(base_path())
        || ! is_file(base_path('.preflight')))) {
        $this->error('Reviewed schema requires an exact guarded production preflight.');

        return 1;
    }

    $plan = StagedActivationPlan::inspect((bool) $reviewed, (bool) $weather, (bool) $category, (bool) $ip, (bool) $news, (bool) $discussionPhotos, (bool) $jobApplications, (bool) $homepage, (bool) $profileReview, (bool) $businessLocation);
    $this->line(json_encode($plan, JSON_THROW_ON_ERROR));

    return $plan['blockers'] === [] ? 0 : 1;
})->purpose('Read-only fixed core/commercial migration plan, file hashes and drift checks; never migrate or activate');

Artisan::command('network:reviewed-feature-release {phase : schema or enable} {manifest}', function (string $phase, string $manifest) {
    if (! app()->isProduction()) {
        $this->error('This command requires guarded private production maintenance.');

        return 1;
    }
    PrelaunchFeatureRelease::requireProductionMaintenance();
    if ($phase === 'schema') {
        PrelaunchFeatureRelease::migrateReviewed($manifest);
    } elseif ($phase === 'enable') {
        PrelaunchFeatureRelease::enableReviewed($manifest);
    } else {
        $this->error('Select schema or enable.');

        return 1;
    }
    $this->info('Reviewed feature release phase completed: '.$phase);

    return 0;
})->purpose('Exact owner-approved schema and feature activation inside guarded private deployment maintenance only');

Artisan::command('network:reviewed-other-rural-release {phase : schema or enable} {manifest}', function (string $phase, string $manifest) {
    PrelaunchFeatureRelease::requireProductionMaintenance();
    if ($phase === 'schema') {
        OtherRuralRelease::migrateReviewed($manifest);
    } elseif ($phase === 'enable') {
        OtherRuralRelease::enableReviewed($manifest);
    } else {
        $this->error('Select schema or enable.');

        return 1;
    }
    $this->info('Reviewed Other/Rural release phase completed: '.$phase);

    return 0;
})->purpose('Exact approved Other/Rural schema and activation during private production maintenance only');

Artisan::command('network:reviewed-member-profile-release', function () {
    PrelaunchFeatureRelease::requireProductionMaintenance();
    MemberProfileRelease::applyReviewed();
    MemberProfileRelease::enableReviewed();
    $this->info('Reviewed member profiles and avatars activated.');
    if (MemberProfileRelease::approved(MemberProfileRelease::VERIFICATION)) {
        MemberProfileRelease::applyReviewed(MemberProfileRelease::VERIFICATION);
        MemberProfileRelease::enableReviewed(MemberProfileRelease::VERIFICATION);
        $this->info('Reviewed business verification and agent applications activated.');
    }
    if (MemberProfileRelease::approved(MemberProfileRelease::PROPERTY_FOUNDATION)) {
        MemberProfileRelease::applyReviewed(MemberProfileRelease::PROPERTY_FOUNDATION);
        MemberProfileRelease::enableReviewed(MemberProfileRelease::PROPERTY_FOUNDATION);
        $this->info('Reviewed agent portfolios and property publication history activated.');
    }
    if (MemberProfileRelease::approved(MemberProfileRelease::PROPERTY_PREVIEW)) {
        MemberProfileRelease::applyReviewed(MemberProfileRelease::PROPERTY_PREVIEW);
        MemberProfileRelease::enableReviewed(MemberProfileRelease::PROPERTY_PREVIEW);
        $this->info('Reviewed property listings and bookmarks activated for password-protected preview only.');
    }

    return 0;
})->purpose('Exact approved member schema and feature activation during private maintenance only');

Artisan::command('messages:attachment-inventory {--limit=500}', function (MessageFileInventory $inventory) {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
    if ($limit === false) {
        $this->error('Choose a limit between 1 and 5000.');

        return 1;
    }
    $this->line(json_encode($inventory->inspect($limit), JSON_THROW_ON_ERROR));
})->purpose('Read-only bounded private attachment inventory; never delete or print file paths');

Artisan::command('media:inventory {--limit=500}', function (PropertyMediaInventory $inventory) {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
    if ($limit === false) {
        $this->error('Choose a limit between 1 and 5000.');

        return 1;
    }
    $this->line(json_encode($inventory->inspect($limit), JSON_THROW_ON_ERROR));
})->purpose('Read-only bounded Marketplace, property and business photo inventory');

Artisan::command('network:launch-assessment {--opening-projection : Include the conditional public signup scope}', function (LaunchAssessment $assessment) {
    $report = $assessment->inspect();
    if ($this->option('opening-projection') || (app()->isProduction() && config('network.prelaunch') && ! config('network.staging'))) {
        // The owner-approved planning scope is signup, real estate and ordinary
        // activity email, subject to separate actual launch authorization.
        $projection = app(PublicOpeningReadiness::class)->inspect('signup', true, true, includeInventory: false);
        $report['opening_projection'] = [
            'mode' => $projection['mode'],
            'phase' => $projection['phase'],
            'property_selected' => $projection['property_selected'],
            'activity_email_selected' => $projection['activity_email_selected'],
            'technical_checks_passed' => $projection['technical_checks_passed'],
            'checks' => $projection['checks'],
            'blockers' => $projection['blockers'],
            'activation_authorized' => false,
        ];
    }
    $this->line(json_encode($report, JSON_THROW_ON_ERROR));

    // An assessment never grants launch permission, even when all observations pass.
    return 0;
})->purpose('Read-only launch configuration, schema, queue and bounded media observations; no activation');

Artisan::command('network:queue-inventory', function (QueueInventory $inventory) {
    $this->line(json_encode($inventory->inspect(), JSON_THROW_ON_ERROR));
})->purpose('Read-only aggregate queue backlog observations without payloads');

Artisan::command('notifications:search-alert-preview {--limit=25}', function (SearchAlertPreview $preview) {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
    if ($limit === false) {
        $this->error('Choose a limit between 1 and 50.');

        return 1;
    }
    $this->line(json_encode($preview->inspect($limit), JSON_THROW_ON_ERROR));
})->purpose('Read-only bounded saved-search alert eligibility preview; no delivery or cursor changes');

Artisan::command('notifications:push-activity', function (PushDelivery $delivery, VapidPush $transport) {
    $this->line(json_encode($delivery->run($transport), JSON_THROW_ON_ERROR));
})->purpose('Deliver bounded, consented generic activity signals; no message payloads');

Artisan::command('notifications:onesignal-owner-activity', function (OneSignalActivity $activity, OneSignalPilot $transport) {
    $this->line(json_encode($activity->run($transport), JSON_THROW_ON_ERROR));
});
if (! config('network.staging') && (config('onesignal.member_delivery') || (config('onesignal.owner_activity') && config('network.prelaunch')
    && ! config('network.public_registration_enabled') && ! config('network.public_indexing_enabled')))) {
    Schedule::command('notifications:onesignal-owner-activity')->everyMinute()->withoutOverlapping(3);
}
if (config('network.push_delivery') && ! config('network.prelaunch')) {
    Schedule::command('notifications:push-activity')->everyMinute()->withoutOverlapping(3);
}

Artisan::command('messages:prune-orphan-documents', function () {
    $this->info('Removed '.MessageDocuments::pruneOrphans().' unreferenced documents.');
});
Schedule::command('messages:prune-orphan-documents')->daily()->withoutOverlapping(10);

Artisan::command('og-images:prune', function (OgImageRenderer $images) {
    $this->info($images->prune().' expired sharing image files removed.');
})->purpose('Prune a bounded shard of expired sharing image derivatives');

Schedule::command('og-images:prune')->hourly()->withoutOverlapping(10);
Schedule::command('passport:purge --hours=24')->daily()->withoutOverlapping(10);
if (app()->isProduction() && ! config('network.staging') && config('app.url') === 'https://canadamb.ca') {
    Schedule::command('network:record-monitoring freshness')->everyFiveMinutes()->withoutOverlapping(5);
}
if (config('network.news_polling') && ! config('network.prelaunch')) {
    Schedule::command('news:poll')->everyFiveMinutes()->withoutOverlapping(2);
}
if (config('network.cron_queue_drain')) {
    Schedule::command('queue:work database --stop-when-empty --max-jobs=25 --max-time=45 --timeout=30 --tries=3')
        ->everyMinute()->withoutOverlapping(3);
}

if (TransactionalEmail::queueReady()) {
    Schedule::command('queue:work database --queue=private-email --stop-when-empty --max-jobs=25 --max-time=45 --timeout=30 --tries=1')
        ->everyMinute()->withoutOverlapping(3);
}
