<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Support\FeatureAvailability;
use App\Support\StagedActivationPlan;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeatureAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_only_availability_distinguishes_effective_portal_settings_and_runtime_guards(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['network.prelaunch' => true, 'network.public_registration_enabled' => false,
            'network.announcement_delivery' => true, 'network.push_delivery' => true,
            'network.marketplace_searches' => true, 'network.reply_links' => false]);
        $site = Site::where('code', '!=', 'network')->where('status', 'active')->sole();
        $site->overrides = array_replace($site->overrides ?? [], ['modules' => ['news' => false]]);
        $site->save();
        $auditCount = DB::table('audit_logs')->count();
        $report = app(FeatureAvailability::class)->inspect(StagedActivationPlan::inspect());
        $this->assertCount(2, $report['sites']);
        $this->assertFalse(collect($report['sites'])->firstWhere('code', $site->code)['modules']['news']);
        $this->assertTrue(collect($report['sites'])->firstWhere('code', 'network')['modules']['news']);
        $this->assertTrue($report['flags']['announcement_delivery']['configured']);
        $this->assertFalse($report['runtime']['member_announcement_delivery']);
        $this->assertFalse($report['runtime']['push_sender_enabled']);
        $this->assertFalse($report['runtime']['public_registration_switch']);
        $this->assertContains('reply_links', $report['approved_profile_flags_off']);
        $this->assertContains('marketplace_searches', $report['retired_flags_on']);
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }
}
