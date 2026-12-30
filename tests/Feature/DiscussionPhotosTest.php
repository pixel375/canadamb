<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\DiscussionPhotos;
use App\Support\NetworkSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DiscussionPhotosTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const NETWORK = 'https://canadamb.ca';

    private const BRANDON = 'https://brandonmb.ca';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DiscussionPhotos::DISK);
    }

    public function test_original_photos_are_optional_and_only_approved_photos_are_public_on_both_portals(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);

        foreach ([self::NETWORK, self::BRANDON] as $index => $host) {
            $plain = $this->create($host, $author, 'Text only '.$index);
            $this->assertCount(0, $plain->photos);
            $this->review($plain, $reviewer);

            $thread = $this->create($host, $author, 'Discussion photos '.$index, [
                UploadedFile::fake()->image('portrait.jpg', 100, 200),
                UploadedFile::fake()->image('landscape.png', 240, 120),
            ]);
            $this->assertSame('pending', $thread->status);
            $first = $thread->photos->first();
            $url = $this->publicPath($thread, $first->id);
            $draft = '/account/discussions/'.$thread->id.'/photos/'.$first->id.'/thumbnail';
            $this->get($host.$draft)->assertOk()->assertHeader('Content-Type', 'image/webp');
            $this->get($host.$url)->assertNotFound();
            $this->actingAs(User::factory()->create())->get($host.$draft)->assertNotFound();
            $this->get(self::NETWORK.'/admin/community/threads/'.$thread->id.'/photos/'.$first->id.'/full')->assertForbidden();
            $this->actingAs($reviewer)->get(self::NETWORK.'/admin/community?kind=threads&reference='.$thread->id)
                ->assertOk()->assertSee('/admin/community/threads/'.$thread->id.'/photos/'.$first->id.'/thumbnail', false);
            $this->get(self::NETWORK.'/admin/community/threads/'.$thread->id.'/photos/'.$first->id.'/full')
                ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->review($thread, $reviewer);
            $this->assertDatabaseMissing('community_thread_photos', ['thread_id' => $plain->id]);

            foreach ([self::NETWORK, self::BRANDON] as $origin) {
                $image = $this->get($origin.$url)->assertOk()->assertHeader('Content-Type', 'image/webp');
                $this->assertStringContainsString('no-store', $image->headers->get('Cache-Control'));
                $this->assertSame([100, 200], array_slice(getimagesizefromstring($image->getContent()), 0, 2));
                $this->get($origin.'/community/'.$thread->id)->assertOk()->assertSeeInOrder([
                    'An original discussion for this fixture.', 'aria-label="Discussion photos"', 'class="discussion-original-footer"', 'id="discussion-replies"',
                ], false);
                $this->get($origin.'/community/'.$plain->id)->assertOk()->assertDontSee('aria-label="Discussion photos"', false);
                $this->get($origin.'/community')->assertOk()->assertDontSee($url, false);
            }
        }
    }

    public function test_image_edits_require_ownership_are_versioned_and_remove_old_media_after_commit(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);

        foreach ([self::NETWORK, self::BRANDON] as $index => $host) {
            $thread = $this->create($host, $author, 'Photo editor '.$index, [
                UploadedFile::fake()->image('old.jpg'),
                UploadedFile::fake()->image('kept.png'),
            ]);
            [$removed, $retained] = $thread->photos->all();
            $this->review($thread, $reviewer);
            $path = '/account/discussions/'.$thread->id;
            $version = $thread->fresh()->contentVersion();
            $fields = ['title' => $thread->title, 'body' => $thread->body, 'category' => $thread->category, 'version' => $version];
            $selection = ['manage_photos' => '1', 'keep_photos' => [$retained->id]];

            $this->actingAs($other)->put($host.$path, $fields + $selection)->assertNotFound();
            $this->actingAs($author)->get($host.$path.'/edit')->assertOk()->assertSee('name="keep_photos[]"', false);
            $this->put($host.$path, $fields + ['manage_photos' => '1', 'keep_photos' => [$retained->id + 100000], 'photos' => [UploadedFile::fake()->image('rollback.jpg')]])
                ->assertSessionHasErrors('photos')->assertSessionHasInput('body', $thread->body);
            $this->assertCount(2, $thread->fresh()->photos);
            $this->assertEqualsCanonicalizing([
                $removed->image_path, $removed->thumbnail_path, $retained->image_path, $retained->thumbnail_path,
            ], Storage::disk('local')->allFiles(DiscussionPhotos::DIRECTORY));

            $this->put($host.$path, $fields + $selection + ['photos' => [UploadedFile::fake()->image('new.jpg')]])
                ->assertSessionHasNoErrors()->assertRedirect();
            $fresh = $thread->fresh();
            $this->assertSame('pending', $fresh->status);
            $this->assertSame([0, 1], $fresh->photos->pluck('position')->all());
            $this->assertSame($retained->id, $fresh->photos->first()->id);
            $new = $fresh->photos->last();
            Storage::disk('local')->assertMissing([$removed->image_path, $removed->thumbnail_path]);
            Storage::disk('local')->assertExists([$new->image_path, $new->thumbnail_path]);

            $this->put($host.$path, $fields + $selection)->assertSessionHasErrors('version');
            foreach ([self::NETWORK, self::BRANDON] as $origin) {
                $this->get($origin.$this->publicPath($thread, $new->id))->assertNotFound();
            }
            $this->review($thread, $reviewer);
            foreach ([self::NETWORK, self::BRANDON] as $origin) {
                $this->get($origin.$this->publicPath($thread, $removed->id))->assertNotFound();
                $this->get($origin.$this->publicPath($thread, $new->id))->assertOk();
            }

            $this->actingAs($author)->put($host.$path, array_replace($fields, [
                'version' => $thread->fresh()->contentVersion(), 'manage_photos' => '1',
            ]))->assertSessionHasNoErrors()->assertRedirect();
            $this->assertCount(0, $thread->fresh()->photos);
            Storage::disk('local')->assertMissing([$new->image_path, $new->thumbnail_path, $retained->image_path, $retained->thumbnail_path]);
        }
    }

    public function test_independent_discussion_edit_policy_publishes_changed_images_but_never_releases_pending_posts(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $settings = app(NetworkSettings::class);
        $settings->savePublished($reviewer->id, function (array $values) {
            $values['publication_policy']['discussions'] = 'manual';
            $values['publication_policy']['discussions_edit'] = 'verified';

            return $values;
        });

        foreach ([self::NETWORK, self::BRANDON] as $index => $host) {
            $thread = $this->create($host, $author, 'Independent photo policy '.$index, [UploadedFile::fake()->image('old.jpg')]);
            $update = fn () => ['title' => $thread->title, 'body' => 'Updated body for the attachment policy fixture.',
                'category' => $thread->category, 'version' => $thread->fresh()->contentVersion(),
                'manage_photos' => '1', 'photos' => [UploadedFile::fake()->image('replacement.jpg')]];
            $path = $host.'/account/discussions/'.$thread->id;
            $this->actingAs($author)->put($path, $update())->assertSessionHas('status', 'Discussion submitted for review.');
            $this->assertSame('pending', $thread->fresh()->status);
            $this->review($thread, $reviewer);
            $previous = $thread->photos()->sole();
            $this->actingAs($author)->put($path, $update())->assertSessionHas('status', 'Discussion updated.');
            $this->assertSame('approved', $thread->fresh()->status);
            $changed = $thread->photos()->sole();
            $this->get($host.$this->publicPath($thread, $changed->id))->assertOk();
            $this->get($host.$this->publicPath($thread, $previous->id))->assertNotFound();
        }
    }

    public function test_invalid_uploads_preserve_text_and_leave_no_media_on_both_portals(): void
    {
        $body = 'This draft must still be available after a failed upload.';
        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $author = User::factory()->withLaunchTerms()->create();
            $fields = ['title' => 'Draft after invalid photo', 'body' => $body, 'category' => 'help'];
            $this->actingAs($author)->from($host.'/community/new')->post($host.'/community', $fields + [
                'photos' => [UploadedFile::fake()->create('blocked.svg', 4, 'image/svg+xml')],
            ])->assertRedirect($host.'/community/new')->assertSessionHasErrors('photos.0')->assertSessionHasInput('body', $body);
            $this->post($host.'/community', $fields + [
                'photos' => [UploadedFile::fake()->image('over-size.jpg')->size(4097)],
            ])->assertSessionHasErrors('photos.0')->assertSessionHasInput('body', $body);
            $this->post($host.'/community', $fields + [
                'photos' => [UploadedFile::fake()->image('valid.jpg'), UploadedFile::fake()->image('over-dimensions.png', 4001, 4000)],
            ])->assertSessionHasErrors('photos')->assertSessionHasInput('body', $body);
            $this->post($host.'/community', $fields + [
                'photos' => array_map(fn ($i) => UploadedFile::fake()->image('photo-'.$i.'.jpg'), range(1, 6)),
            ])->assertSessionHasErrors('photos')->assertSessionHasInput('body', $body);
        }

        $this->assertDatabaseCount('community_threads', 0);
        $this->assertDatabaseCount('community_thread_photos', 0);
        $this->assertSame([], Storage::disk('local')->allFiles(DiscussionPhotos::DIRECTORY));
    }

    public function test_media_scope_tracks_withdrawal_moderation_and_account_anonymization(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $thread = $this->create(self::NETWORK, $author, 'Wrong portal fixture', [UploadedFile::fake()->image('outside.jpg')], 'winnipeg');
        $this->review($thread, $reviewer);
        $url = $this->publicPath($thread, $thread->photos->first()->id);
        $this->get(self::NETWORK.$url)->assertOk();
        $this->get(self::BRANDON.$url)->assertNotFound();
        $this->actingAs($author)->post(self::NETWORK.'/account/discussions/'.$thread->id.'/withdraw', [
            'version' => $thread->fresh()->contentVersion(),
        ])->assertRedirect();
        $this->get(self::NETWORK.$url)->assertNotFound();

        $removed = $this->create(self::BRANDON, $author, 'Moderation fixture', [UploadedFile::fake()->image('moderated.jpg')]);
        $this->review($removed, $reviewer);
        $url = $this->publicPath($removed, $removed->photos->first()->id);
        $this->review($removed, $reviewer, 'reject');
        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $this->get($host.$url)->assertNotFound();
        }

        $anonymized = $this->create(self::BRANDON, $author, 'Retained discussion', [UploadedFile::fake()->image('anonymized.jpg')]);
        $this->review($anonymized, $reviewer);
        $url = $this->publicPath($anonymized, $anonymized->photos->first()->id);
        $author->delete();
        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $this->get($host.$url)->assertNotFound();
            $this->get($host.'/community/'.$anonymized->id)->assertOk()->assertSee('Former member')
                ->assertDontSee('aria-label="Discussion photos"', false);
        }
    }

    private function create(string $host, User $author, string $title, array $files = [], string $place = 'brandon'): CommunityThread
    {
        $fields = ['title' => $title, 'body' => 'An original discussion for this fixture.', 'category' => 'help'];
        if ($host === self::NETWORK) {
            $fields['location_id'] = Location::where('slug', $place)->sole()->id;
        }
        if ($files !== []) {
            $fields['photos'] = $files;
        }
        $this->actingAs($author)->post($host.'/community', $fields)->assertSessionHasNoErrors()->assertRedirect();

        return CommunityThread::where('title', $title)->sole();
    }

    private function review(CommunityThread $thread, User $reviewer, string $action = 'approve'): void
    {
        $this->actingAs($reviewer)->post(self::NETWORK.'/admin/community/threads/'.$thread->id, [
            'action' => $action, 'version' => $thread->fresh()->contentVersion(), 'reason' => 'Photo moderation fixture.',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function publicPath(CommunityThread $thread, int $photo): string
    {
        return '/community/'.$thread->id.'/photos/'.$photo.'/full';
    }
}
