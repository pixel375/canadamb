<?php

namespace Tests\Feature;

use App\Support\ListingPhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class ListingPhotoFailureTest extends TestCase
{
    public function test_failed_thumbnail_write_removes_full_photo_and_returns_field_validation(): void
    {
        $disk = Storage::fake('local');
        $id = '12345678-1234-4123-8123-123456789abc';
        $full = 'business-media/'.$id.'.webp';
        $preview = 'business-media/'.$id.'-preview.webp';
        $disk->makeDirectory($preview);
        Str::createUuidsUsing(fn () => Uuid::fromString($id));
        try {
            app(ListingPhotos::class)->store([UploadedFile::fake()->image('fixture.png')], 'business-media', 'local');
            $this->fail('Expected photo storage validation failure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photo', $exception->errors());
            $disk->assertMissing($full);
            $this->assertDirectoryExists($disk->path($preview));
        } finally {
            Str::createUuidsNormally();
        }
    }
}
