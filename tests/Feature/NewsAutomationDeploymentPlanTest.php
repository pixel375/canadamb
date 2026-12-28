<?php

namespace Tests\Feature;

use App\Support\NewsAutomationSchema;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NewsAutomationDeploymentPlanTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_exact_schema_promotion_requires_an_approved_private_preflight_and_complete_history(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);

        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_25_000013_create_news_candidate_reviews.php'])
            ->assertSuccessful();
        $original = database_path();
        $fixture = sys_get_temp_dir().'/canadamb-news-schema-'.Str::uuid();
        $names = array_keys(NewsAutomationSchema::MIGRATIONS);
        try {
            File::ensureDirectoryExists($fixture.'/migrations');
            File::ensureDirectoryExists($fixture.'/news-automation');
            foreach ($names as $name) {
                $path = $original.'/news-automation/'.$name.'.php';
                if (! is_file($path)) {
                    $path = $original.'/migrations/'.$name.'.php';
                }
                File::copy($path, $fixture.'/news-automation/'.$name.'.php');
            }
            if (NewsAutomationSchema::ready()) {
                foreach (array_reverse($names) as $name) {
                    (require $fixture.'/news-automation/'.$name.'.php')->down();
                }
                DB::table('migrations')->whereIn('migration', $names)->delete();
            }
            app()->useDatabasePath($fixture);
            $this->assertSame('optional', NewsAutomationSchema::inspect([], false)['state']);
            foreach ($names as $name) {
                File::move($fixture.'/news-automation/'.$name.'.php', $fixture.'/migrations/'.$name.'.php');
            }
            $this->assertSame('blocked', NewsAutomationSchema::inspect([], false)['state']);
            $this->assertSame('reviewed_pending', NewsAutomationSchema::inspect([], true)['state']);
            config(['news-automation.intake_approved' => true]);
            $this->assertSame('blocked', NewsAutomationSchema::inspect([], true)['state']);
            config(['news-automation.intake_approved' => false]);
            $this->artisan('network:staged-plan', ['--reviewed-news-schema' => true])->assertFailed();

            $file = $fixture.'/migrations/'.$names[0].'.php';
            $content = File::get($file);
            File::append($file, "\n");
            $this->assertSame('blocked', NewsAutomationSchema::inspect([], true)['state']);
            File::put($file, $content);
            (require $file)->up();
            $this->assertSame('blocked', NewsAutomationSchema::inspect([$names[0]], true)['state']);
            foreach (array_slice($names, 1) as $name) {
                (require $fixture.'/migrations/'.$name.'.php')->up();
            }
            $this->assertSame('blocked', NewsAutomationSchema::inspect([], false)['state']);
            $this->assertSame('recorded', NewsAutomationSchema::inspect($names, false)['state']);
        } finally {
            app()->useDatabasePath($original);
            File::deleteDirectory($fixture);
        }
    }
}
