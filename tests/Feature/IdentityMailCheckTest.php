<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentityMailCheckTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_prelaunch_mail_diagnostic_never_requires_delivery_or_credentials(): void
    {
        config(['network.prelaunch' => true, 'mail.default' => 'array']);
        $this->artisan('network:identity-mail-check')->expectsOutput('Prelaunch mail is safely suppressed. Real delivery remains untested.')->assertSuccessful();
        config(['mail.default' => 'smtp']);
        $this->artisan('network:identity-mail-check')->assertFailed();
    }

    public function test_mail_diagnostic_rejects_unconfigured_production_mail_without_sending(): void
    {
        config(['network.prelaunch' => false, 'mail.default' => 'log']);
        $this->artisan('network:identity-mail-check')->expectsOutput('Authenticated SMTP mailer: needs review')->assertFailed();
    }
}
