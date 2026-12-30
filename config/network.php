<?php

use App\Support\MemberProfileRelease;
use App\Support\OtherRuralRelease;
use App\Support\PrelaunchFeatureRelease;
use App\Support\PushSigningProfile;

$settings = [
    'staging' => env('CANADAMB_STAGING', false),
    // An omitted production variable must never remove the password gate.
    'prelaunch' => env('CANADAMB_PRELAUNCH', env('APP_ENV', 'production') === 'production'),
    // Independent public launch decisions. Production defaults closed even if the preview gate is removed.
    'public_registration_enabled' => env('CANADAMB_PUBLIC_REGISTRATION_ENABLED', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    'public_indexing_enabled' => env('CANADAMB_PUBLIC_INDEXING_ENABLED', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    // Password-only production preview; local/CI fixtures may still exercise the legacy IP gate.
    // A deployment operator can rotate the bcrypt hash through the private environment.
    'prelaunch_password_hash' => env('CANADAMB_PRELAUNCH_PASSWORD_HASH', env('APP_ENV') === 'production'
        ? '$2y$12$Wkou5ySPH5him5CEsCqCcu.FVA1PsyxnxDP0NF6.S4UybnsC3UJr.' : null),
    'prelaunch_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('CANADAMB_PRELAUNCH_IPS', ''))))),
    'development_hosts' => env('CANADAMB_DEVELOPMENT_HOSTS', false),
    'sso_enabled' => env('CANADAMB_SSO_ENABLED', true),
    'signup_locations' => env('CANADAMB_SIGNUP_LOCATIONS', false),
    'community_suggestions' => env('CANADAMB_COMMUNITY_SUGGESTIONS', false),
    'local_moderation' => env('CANADAMB_LOCAL_MODERATION', false),
    'account_restrictions' => env('CANADAMB_ACCOUNT_RESTRICTIONS', false),
    'news_ingest_token' => env('CANADAMB_NEWS_INGEST_TOKEN'),
    'news_candidate_review' => env('CANADAMB_NEWS_CANDIDATE_REVIEW', false),
    'news_polling' => env('CANADAMB_NEWS_POLLING', false),
    'notification_preferences' => env('CANADAMB_NOTIFICATION_PREFERENCES', false),
    'owner_notifications' => env('CANADAMB_OWNER_NOTIFICATIONS', false),
    'push_devices' => env('CANADAMB_PUSH_DEVICES', false),
    'broadcast_previews' => env('CANADAMB_BROADCAST_PREVIEWS', false),
    'announcement_delivery' => env('CANADAMB_ANNOUNCEMENT_DELIVERY', false),
    'direct_messaging' => env('CANADAMB_DIRECT_MESSAGING', false),
    'message_documents' => env('CANADAMB_MESSAGE_DOCUMENTS', false),
    'push_public_key' => env('CANADAMB_PUSH_PUBLIC_KEY'),
    'push_delivery' => env('CANADAMB_PUSH_DELIVERY', false),
    'private_push_test' => env('CANADAMB_PRIVATE_PUSH_TEST', false),
    'push_private_key' => env('CANADAMB_PUSH_PRIVATE_KEY'),
    'push_subject' => env('CANADAMB_PUSH_SUBJECT'),
    'event_date_only' => env('CANADAMB_EVENT_DATE_ONLY', false),
    'event_series_identity' => env('CANADAMB_EVENT_SERIES_IDENTITY', false),
    'recurring_events' => env('CANADAMB_RECURRING_EVENTS', false),
    'event_discussions' => env('CANADAMB_EVENT_DISCUSSIONS', false),
    'reply_links' => env('CANADAMB_REPLY_LINKS', false),
    'privacy_requests' => env('CANADAMB_PRIVACY_REQUESTS', false),
    'message_attachments' => env('CANADAMB_MESSAGE_ATTACHMENTS', false),
    'business_inquiry_controls' => env('CANADAMB_BUSINESS_INQUIRY_CONTROLS', false),
    'extended_messaging' => env('CANADAMB_EXTENDED_MESSAGING', false),
    'marketplace_searches' => env('CANADAMB_MARKETPLACE_SEARCHES', false),
    'marketplace_search_alerts' => env('CANADAMB_MARKETPLACE_SEARCH_ALERTS', false),
    'job_searches' => env('CANADAMB_JOB_SEARCHES', false),
    'business_profile_media' => env('CANADAMB_BUSINESS_PROFILE_MEDIA', false),
    'business_changes' => env('CANADAMB_BUSINESS_CHANGES', false),
    'business_verification' => env('CANADAMB_BUSINESS_VERIFICATION_ENABLED', false),
    'business_disputes' => env('CANADAMB_BUSINESS_DISPUTES', false),
    'business_access_requests' => env('CANADAMB_BUSINESS_ACCESS_REQUESTS', false),
    'content_reports' => env('CANADAMB_CONTENT_REPORTS', false),
    'commercial_test_checkout' => env('CANADAMB_COMMERCIAL_TEST_CHECKOUT', false),
    'commercial_trial_export' => env('CANADAMB_COMMERCIAL_TRIAL_EXPORT', false),
    'commercial_planning_records' => env('CANADAMB_COMMERCIAL_PLANNING_RECORDS', false),
    'property_drafts' => env('CANADAMB_PROPERTY_DRAFTS_ENABLED', false),
    'agent_profiles' => env('CANADAMB_AGENT_PROFILES_ENABLED', false),
    'agent_portfolios' => env('CANADAMB_AGENT_PORTFOLIOS_ENABLED', false),
    'private_member_registration' => env('CANADAMB_PRIVATE_MEMBER_REGISTRATION', false),
    'private_mail_all_members' => env('CANADAMB_PRIVATE_MAIL_ALL_MEMBERS', false),
    'private_identity_mail' => env('CANADAMB_PRIVATE_IDENTITY_MAIL', false),
    'private_activity_mail' => env('CANADAMB_PRIVATE_ACTIVITY_MAIL', false),
    'public_activity_mail' => env('CANADAMB_PUBLIC_ACTIVITY_MAIL', false),
    'private_mail_recipient_sha256' => env('CANADAMB_PRIVATE_MAIL_RECIPIENT_SHA256'),
    'member_profiles' => env('CANADAMB_MEMBER_PROFILES_ENABLED', false),
    'member_avatars' => env('CANADAMB_MEMBER_AVATARS_ENABLED', false),
    // Separate, fail-closed switch for any future verified public publication.
    'real_estate_public_listings' => env('CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS', false),
    'property_publication_lifecycle' => env('CANADAMB_PROPERTY_PUBLICATION_LIFECYCLE_ENABLED', false),
    'private_property_preview' => false,
    'property_saves' => env('CANADAMB_PROPERTY_SAVES', false),
    'property_searches' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    'media_disk' => env('CANADAMB_MEDIA_DISK', 'local'),
    'cron_queue_drain' => env('CANADAMB_CRON_QUEUE_DRAIN', false),
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('CANADAMB_TRUSTED_PROXIES', ''))))),
];

// Completed integrated features stay enabled across subsequent releases once the
// exact reviewed schema batch has been recorded. Tests/local retain independent flags.
if (env('APP_ENV') === 'production' && PrelaunchFeatureRelease::markerPresent()) {
    $settings = array_replace($settings, array_fill_keys(PrelaunchFeatureRelease::FLAGS, true), [
        'job_searches' => false,
        'marketplace_searches' => false,
        'marketplace_search_alerts' => false,
    ]);
}

if (env('APP_ENV') === 'production' && OtherRuralRelease::markerPresent()) {
    $settings['community_suggestions'] = true;
}

if (env('APP_ENV') === 'production' && MemberProfileRelease::markerPresent()) {
    $settings['member_profiles'] = true;
    $settings['member_avatars'] = true;
}

if (env('APP_ENV') === 'production' && MemberProfileRelease::markerPresent(MemberProfileRelease::VERIFICATION)) {
    $settings['agent_profiles'] = true;
    $settings['business_verification'] = true;
}

if (env('APP_ENV') === 'production' && MemberProfileRelease::markerPresent(MemberProfileRelease::PROPERTY_FOUNDATION)) {
    $settings['agent_portfolios'] = true;
    $settings['property_publication_lifecycle'] = true;
}

if (env('APP_ENV') === 'production' && MemberProfileRelease::markerPresent(MemberProfileRelease::PROPERTY_PREVIEW)) {
    $settings['private_property_preview'] = true;
}

if (env('APP_ENV') === 'production') {
    $settings = PushSigningProfile::apply($settings, PushSigningProfile::path());
}

if ($settings['staging']) {
    $settings = array_replace($settings, [
        'prelaunch' => true,
        'public_registration_enabled' => false,
        'public_indexing_enabled' => false,
        'prelaunch_password_hash' => env('CANADAMB_PRELAUNCH_PASSWORD_HASH'),
        'private_member_registration' => false,
        'news_ingest_token' => null,
        'news_polling' => false,
        'cron_queue_drain' => false,
        'push_delivery' => false,
        'private_push_test' => false,
        'private_identity_mail' => false,
        'private_activity_mail' => false,
        'public_activity_mail' => false,
        'commercial_test_checkout' => false,
    ]);
}

return $settings;
