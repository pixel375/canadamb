<?php

namespace Tests\Feature;

use App\Support\PrivateOperationalMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PrivateOperationalMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_record_deduplicates_and_retains_security_incidents(): void
    {
        $original = storage_path();
        $directory = sys_get_temp_dir().'/cmb-monitor-'.bin2hex(random_bytes(12));
        mkdir($directory.'/app/private', 0700, true);
        app()->useStoragePath($directory);
        $monitor = app(PrivateOperationalMonitor::class);
        try {
            $this->assertSame([], $monitor->read());
            Log::spy();
            $monitor->checkFreshness();
            $monitor->checkFreshness();
            Log::shouldHaveReceived('warning')->once()->with('External gate monitoring needs review.', [
                'observations' => ['canadamb.ca' => 'missing', 'brandonmb.ca' => 'missing'],
            ]);
            $monitor->recordGates(['canadamb.ca' => 'security_review', 'brandonmb.ca' => 'availability_review'], true);
            $state = $monitor->read();
            $this->assertSame('security_review', $state['gates']['canadamb.ca']['open']);
            $this->assertSame('defer_availability', $state['gates']['brandonmb.ca']['last']);
            $monitor->checkFreshness();
            $this->assertSame([], $monitor->read()['observation_gaps']);
            $monitor->recordGates(['canadamb.ca' => 'healthy', 'brandonmb.ca' => 'availability_review'], false);
            $state = $monitor->read();
            $this->assertSame('security_review', $state['gates']['canadamb.ca']['open']);
            $opened = $state['gates']['brandonmb.ca']['opened_at'];
            $this->travel(15)->minutes();
            $monitor->recordGates(['canadamb.ca' => 'healthy', 'brandonmb.ca' => 'availability_review'], false);
            $this->assertSame($opened, $monitor->read()['gates']['brandonmb.ca']['opened_at']);
            $monitor->recordGates(['canadamb.ca' => 'healthy', 'brandonmb.ca' => 'healthy'], false);
            $this->assertNull($monitor->read()['gates']['brandonmb.ca']['open']);
            $this->travel(46)->minutes();
            $monitor->checkFreshness();
            $monitor->checkFreshness();
            Log::shouldHaveReceived('warning')->once()->with('External gate monitoring needs review.', [
                'observations' => ['canadamb.ca' => 'stale', 'brandonmb.ca' => 'stale'],
            ]);
            $this->assertSame('security_review', $monitor->read()['gates']['canadamb.ca']['open']);
            $monitor->recordGates(['canadamb.ca' => 'healthy', 'brandonmb.ca' => 'healthy'], false);
            $monitor->checkFreshness();
            $this->assertSame([], $monitor->read()['observation_gaps']);
            $this->assertSame(0600, fileperms($directory.'/app/private/operations-monitor-v1.json') & 0777);
            $monitor->collectDaily();
            $this->assertArrayHasKey('failed_jobs', $monitor->read()['daily']);
            $this->assertArrayHasKey('push_retry_or_failed_states', $monitor->read()['daily']);
            $this->assertArrayHasKey('onesignal_owner_activity_enabled', $monitor->read()['daily']);
            $this->assertSame(PrivateOperationalMonitor::HOSTS, array_keys($monitor->read()['daily']['onesignal_portals']));
        } finally {
            app()->useStoragePath($original);
            foreach (glob($directory.'/app/private/*') as $file) {
                unlink($file);
            }
            rmdir($directory.'/app/private');
            rmdir($directory.'/app');
            rmdir($directory);
        }
    }
}
