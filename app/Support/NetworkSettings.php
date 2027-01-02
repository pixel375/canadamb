<?php

namespace App\Support;

use App\Models\Site;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class NetworkSettings
{
    public const MODULES = ['news' => 'News', 'businesses' => 'Businesses', 'marketplace' => 'Marketplace',
        'real-estate' => 'Real Estate', 'jobs' => 'Jobs', 'community' => 'Community', 'events' => 'Events'];

    public const OPERATIONAL_MODULES = ['news' => 'News', 'marketplace' => 'Marketplace', 'businesses' => 'Business directory',
        'community' => 'Community forums', 'events' => 'Events', 'jobs' => 'Jobs', 'real-estate' => 'Real Estate'];

    public static function defaults(): array
    {
        return [
            'preset' => 'blue',
            'pwa_install_enabled' => true,
            'palette' => Themes::preset('blue'),
            'modules' => array_fill_keys(array_keys(self::OPERATIONAL_MODULES), true),
            'permitted_module_overrides' => array_keys(self::OPERATIONAL_MODULES),
        ];
    }

    public function published(): array
    {
        $attributes = request()->attributes;
        if ($attributes->has('site')) {
            if (! $attributes->has('published_network_settings')) {
                $attributes->set('published_network_settings', $this->revision($this->state()->published_id));
            }

            return $attributes->get('published_network_settings');
        }

        return $this->revision($this->state()->published_id);
    }

    public function privateRegistrationEnabled(): bool
    {
        $hash = config('network.prelaunch_password_hash');

        return config('network.private_member_registration') && config('network.prelaunch')
            && ! config('network.staging') && ! config('network.public_registration_enabled')
            && ! config('network.public_indexing_enabled') && is_string($hash)
            && password_get_info($hash)['algoName'] === 'bcrypt'
            && config('network.private_mail_all_members') && PrivateMail::ready('identity');
    }

    public function registrationAllowed(): bool
    {
        if (! config('network.prelaunch')) {
            return (bool) config('network.public_registration_enabled') && IdentityMail::publicUsable();
        }

        return config('network.private_member_registration')
            ? $this->privateRegistrationEnabled()
            : ($this->published()['prelaunch_test_registration_enabled'] ?? false) === true;
    }

    public function forSite(Site $site): array
    {
        $settings = $this->published();
        foreach ($settings['permitted_module_overrides'] as $module) {
            if (isset($site->overrides['modules'][$module])) {
                // Site overrides can disable a globally available module.
                $settings['modules'][$module] = ($settings['modules'][$module] ?? false) && $site->overrides['modules'][$module];
            }
        }

        if (! $site->isNetwork()) {
            $experience = $site->overrides['experience'] ?? [];
            $preset = $experience['preset'] ?? 'inherit';
            if (isset(Themes::LABELS[$preset]) && $preset !== 'custom') {
                $settings['preset'] = $preset;
                $settings['palette'] = Themes::preset($preset);
            }
            if (($experience['clock'] ?? 'inherit') === 'hide') {
                $settings['local_clock_enabled'] = false;
            }
            if (in_array($experience['clock_format'] ?? null, ['12', '24'], true)) {
                $settings['clock_format'] = $experience['clock_format'];
            }
            if (($experience['weather'] ?? 'inherit') === 'hide') {
                $settings['weather_enabled'] = false;
            }
        }

        return $settings;
    }

    public function state(): stdClass
    {
        return DB::table('network_configuration')->where('id', 1)->firstOrFail();
    }

    public function revision(int $id): array
    {
        $settings = Cache::remember("network-settings:v1:revision:$id", now()->addHour(), function () use ($id) {
            $revision = DB::table('configuration_revisions')->where('id', $id)->firstOrFail();

            return json_decode($revision->settings, true, flags: JSON_THROW_ON_ERROR);
        });
        if (! array_key_exists('real-estate', $settings['modules'])) {
            $settings['modules']['real-estate'] = true;
            $settings['permitted_module_overrides'][] = 'real-estate';
        }

        return $settings;
    }

    public static function stateVersion(stdClass $state): string
    {
        return hash('sha256', json_encode([$state->published_id, $state->draft_id, $state->previous_id, $state->version], JSON_THROW_ON_ERROR));
    }

    private function checkState(stdClass $state, ?string $expected): void
    {
        if ($expected !== null && ! hash_equals(self::stateVersion($state), $expected)) {
            throw ValidationException::withMessages(['configuration_version' => 'Network configuration changed. Reload and review the current settings before continuing.']);
        }
    }

    public function savePublished(int $actor, Closure $change, ?string $expected = null): void
    {
        DB::transaction(function () use ($actor, $change, $expected) {
            $state = $this->lockedState();
            $this->checkState($state, $expected);
            $settings = $change($this->revision($state->published_id));
            $id = DB::table('configuration_revisions')->insertGetId([
                'actor_id' => $actor,
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('network_configuration')->where('id', 1)->update([
                'published_id' => $id,
                'previous_id' => $state->published_id,
                'draft_id' => null,
                'version' => $state->version + 1,
            ]);
            Audit::record('configuration.publish', $actor, context: [
                'before' => $state->published_id, 'after' => $id, 'version' => $state->version + 1,
            ]);
        }, attempts: 3);
        request()->attributes->remove('published_network_settings');
    }

    public function saveDraft(int $actor, Closure $change, ?string $expected = null): void
    {
        DB::transaction(function () use ($actor, $change, $expected) {
            $state = $this->lockedState();
            $this->checkState($state, $expected);
            $revision = DB::table('configuration_revisions')->where('id', $state->draft_id ?? $state->published_id)->firstOrFail();
            $settings = $change(json_decode($revision->settings, true, flags: JSON_THROW_ON_ERROR));
            $id = DB::table('configuration_revisions')->insertGetId([
                'actor_id' => $actor,
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('network_configuration')->where('id', 1)->update(['draft_id' => $id]);
            Audit::record('configuration.draft', $actor, context: ['revision' => $id]);
        }, attempts: 3);
    }

    public function publish(int $actor, bool $rollback = false, ?string $expected = null): void
    {
        DB::transaction(function () use ($actor, $rollback, $expected) {
            $state = $this->lockedState();
            $this->checkState($state, $expected);
            $target = $rollback ? $state->previous_id : $state->draft_id;
            if ($target === null) {
                throw ValidationException::withMessages(['theme' => 'No revision is available for that action.']);
            }

            DB::table('network_configuration')->where('id', 1)->update([
                'published_id' => $target,
                'previous_id' => $state->published_id,
                'draft_id' => $rollback ? $state->draft_id : null,
                'version' => $state->version + 1,
            ]);
            Audit::record($rollback ? 'configuration.rollback' : 'configuration.publish', $actor, context: [
                'before' => $state->published_id, 'after' => $target, 'version' => $state->version + 1,
            ]);
        }, attempts: 3);
    }

    public function discardDraft(int $actor, string $expected): void
    {
        DB::transaction(function () use ($actor, $expected) {
            $state = $this->lockedState();
            $this->checkState($state, $expected);
            if ($state->draft_id === null) {
                throw ValidationException::withMessages(['configuration_version' => 'No pending configuration draft is available.']);
            }

            DB::table('network_configuration')->where('id', 1)->update(['draft_id' => null]);
            Audit::record('configuration.discard', $actor, context: ['revision' => $state->draft_id]);
        }, attempts: 3);
    }

    public function updateSiteAnnouncements(int $actor, string $expected, Closure $change): void
    {
        $this->updateIndependentContent($actor, $expected, 'site_announcements', 'site-announcements.updated', function (array $current) use ($change) {
            $announcements = $change($current);

            return [$announcements, ['active_count' => count($announcements)]];
        });
    }

    public function updateTurnstile(int $actor, string $expected, array $state): void
    {
        $this->updateIndependentContent($actor, $expected, 'turnstile', 'turnstile.settings-updated',
            fn () => [$state, ['enabled' => $state['enabled']]]);
    }

    public function updateNewcomerPage(int $actor, string $expected, string $section, array $copy): void
    {
        $this->updateIndependentContent($actor, $expected, 'newcomer_pages', 'newcomer-guide.updated',
            fn (array $current) => [[$section => $copy] + $current, ['page' => $section]]);
    }

    public function updateNewsComingSoon(int $actor, string $expected, bool $enabled): void
    {
        $this->updateIndependentContent($actor, $expected, 'news_coming_soon', 'news.visibility-updated',
            fn () => [$enabled, ['coming_soon' => $enabled]]);
    }

    public function updateNewsAutomation(int $actor, string $expected, Closure $change): void
    {
        $this->updateIndependentContent($actor, $expected, NewsAutomationSettings::KEY, 'news-automation.settings-updated',
            fn () => [$change(), []]);
    }

    private function updateIndependentContent(int $actor, string $expected, string $key, string $action, Closure $change): void
    {
        DB::transaction(function () use ($actor, $expected, $key, $action, $change) {
            $state = $this->lockedState();
            $this->checkState($state, $expected);
            $published = $this->revision($state->published_id);
            [$content, $audit] = $change($published[$key] ?? []);
            // Keep immediately saved content in pending and rollback configurations.
            $pointers = [];
            $replacements = [];
            foreach (['published_id', 'draft_id', 'previous_id'] as $pointer) {
                $id = $state->$pointer;
                if ($id === null) {
                    continue;
                }
                if (! isset($replacements[$id])) {
                    $settings = $this->revision($id);
                    $settings[$key] = $content;
                    $replacements[$id] = DB::table('configuration_revisions')->insertGetId([
                        'actor_id' => $actor,
                        'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $pointers[$pointer] = $replacements[$id];
            }
            DB::table('network_configuration')->where('id', 1)->update($pointers + ['version' => $state->version + 1]);
            Audit::record($action, $actor, context: $audit);
        }, attempts: 3);
        request()->attributes->remove('published_network_settings');
    }

    private function lockedState(): stdClass
    {
        return DB::table('network_configuration')->where('id', 1)->lockForUpdate()->firstOrFail();
    }
}
