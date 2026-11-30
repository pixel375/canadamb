<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\LocalModeration;
use App\Support\PublicationPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SectionJModerationTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('local_moderators')->delete();
            DB::table('account_restrictions')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_local_assignment_is_scoped_revocable_and_cannot_review_own_content(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $operator = User::factory()->create(['role' => 'network_admin']);
        $local = User::factory()->create();
        $author = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $other = Location::where('slug', 'elkhorn')->sole()->id;
        $make = fn ($user, $place, $title) => CommunityThread::create(['author_id' => $user->id, 'location_id' => $place, 'category' => 'general', 'title' => $title, 'body' => 'A sample community discussion.']);
        $allowed = $make($author, $brandon, 'Local review fixture');
        $foreign = $make($author, $other, 'Foreign review fixture');
        $own = $make($local, $brandon, 'Own review fixture');
        $staff = $make($operator, $brandon, 'Staff own fixture');
        $base = 'https://canadamb.ca/admin';
        $assign = $base.'/members/'.$local->id.'/local-moderator';
        $payload = ['location_id' => $brandon, 'version' => LocalModeration::version($local->id, null), 'current_password' => 'password', 'confirm_change' => '1'];
        $this->actingAs($admin)->post($assign, $payload)->assertNotFound();
        config(['network.local_moderation' => true]);
        $this->actingAs($operator)->post($assign, $payload)->assertForbidden();
        $this->post($base.'/community/threads/'.$staff->id, ['action' => 'approve', 'version' => $staff->fresh()->contentVersion()])->assertForbidden();
        $this->actingAs($admin)->post($assign, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($assign, $payload)->assertSessionHasErrors('version');
        $this->actingAs($local->fresh())->get($base.'/community')->assertOk()->assertSee('Local review fixture')->assertDontSee('Foreign review fixture')->assertDontSee('Own review fixture');
        $this->get($base.'/community?location='.$other)->assertForbidden();
        $this->get($base.'/members')->assertForbidden();
        $this->get($base.'/content-reports')->assertForbidden();
        $this->get('https://brandonmb.ca/admin/community')->assertNotFound();
        foreach ([$foreign, $own] as $thread) {
            $this->post($base.'/community/threads/'.$thread->id, [])->assertForbidden();
            $this->post($base.'/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $thread->fresh()->contentVersion()])->assertForbidden();
        }
        $this->post($base.'/community/threads/'.$allowed->id, ['action' => 'approve', 'version' => $allowed->fresh()->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $allowed->fresh()->status);
        $current = DB::table('local_moderators')->where('user_id', $local->id)->first();
        $this->actingAs($admin)->post($assign, array_replace($payload, ['location_id' => null, 'version' => LocalModeration::version($local->id, $current)]))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($local->fresh())->get($base.'/community')->assertForbidden();
    }

    public function test_warning_and_retention_inspection_are_audited_without_restricting_or_deleting(): void
    {
        config(['network.account_restrictions' => true, 'network.owner_notifications' => true]);
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $operator = User::factory()->create(['role' => 'network_admin']);
        $base = 'https://canadamb.ca/admin';
        $warn = $base.'/members/'.$member->id.'/warning';
        $payload = ['reason' => 'spam', 'version' => AccountRestrictions::warningVersion($member->id), 'current_password' => 'password', 'confirm_change' => '1'];
        $this->actingAs($operator)->post($warn, $payload)->assertForbidden();
        $this->post($base.'/retention-inventory', ['days' => 30])->assertForbidden();
        $this->actingAs($admin)->post($warn, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($warn, $payload)->assertSessionHasErrors('version');
        $this->assertDatabaseCount('owner_notifications', 1);
        $this->assertDatabaseHas('owner_notifications', ['user_id' => $member->id, 'kind' => 'account', 'decision' => 'warned']);
        $this->assertFalse(AccountRestrictions::blocked($member->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.warning-issued']);
        $this->post($base.'/retention-inventory', ['days' => 30])->assertOk()->assertSee('Age is not eligibility for deletion')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertDatabaseHas('audit_logs', ['action' => 'privacy.retention-inspected']);
        $this->assertDatabaseCount('owner_notifications', 1);
        $this->get($base.'/retention-inventory')->assertStatus(405);
        $this->actingAs($member->fresh())->get('https://canadamb.ca/account/notifications')->assertOk()->assertSee('A moderator issued a warning');
        DB::table('account_restrictions')->insert(['user_id' => $member->id, 'status' => 'suspended', 'reason' => 'spam', 'updated_by' => $admin->id, 'updated_at' => now()]);
        $this->assertFalse(PublicationPolicy::allows('discussions', $member->fresh(), null));
    }
}
