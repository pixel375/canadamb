<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Support\Audit;
use App\Support\BusinessActors;
use App\Support\BusinessDirectory;
use App\Support\BusinessMedia;
use App\Support\ListingPhotos;
use App\Support\LocationScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class BusinessMediaController extends Controller
{
    public function index(Request $request, int $business)
    {
        $item = $this->managed($request, $business);
        $items = DB::table('business_profile_media')->where('business_id', $business)->latest('id')->paginate(20)->appends(LocationScope::detailParams());

        return response()->view('business.media', compact('item', 'items'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, int $business, ListingPhotos $photos)
    {
        $this->managed($request, $business);
        $data = $request->validate(['kind' => 'required|in:logo,cover,gallery', 'photo' => 'required|file|mimes:jpeg,png,webp|max:8192', 'rights' => 'accepted']);
        $paths = $photos->store([$request->file('photo')], 'business-media', 'local');
        try {
            DB::transaction(function () use ($request, $business, $data, $paths) {
                Business::lockForUpdate()->findOrFail($business);
                $this->managed($request, $business);
                $id = $request->user()->id;
                abort_unless(BusinessActors::eligible($id), 403);
                $rows = DB::table('business_profile_media')->where('business_id', $business);
                if ((clone $rows)->count() >= 30 || (clone $rows)->where('status', 'pending')->count() >= 6) {
                    throw ValidationException::withMessages(['photo' => 'Media limit reached. Contact support for retained-media review.']);
                }
                $path = $paths[0];
                $media = DB::table('business_profile_media')->insertGetId([
                    'business_id' => $business, 'author_id' => $id, 'kind' => $data['kind'], 'status' => 'pending',
                    'image_path' => $path['image_path'], 'thumbnail_path' => $path['thumbnail_path'],
                    'image_sha256' => hash_file('sha256', Storage::disk('local')->path($path['image_path'])),
                    'thumbnail_sha256' => hash_file('sha256', Storage::disk('local')->path($path['thumbnail_path'])),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::record('business.media-submitted', $id, context: ['business' => $business, 'media' => $media, 'rights_declaration_version' => 1]);
            }, attempts: 3);
        } catch (Throwable $e) {
            $photos->delete($paths, 'local', 'business-media');
            throw $e;
        }

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business.'/media'))->with('status', 'Photo submitted for independent review.');
    }

    public function withdraw(Request $request, int $business, int $media)
    {
        DB::transaction(function () use ($request, $business, $media) {
            Business::lockForUpdate()->findOrFail($business);
            $this->managed($request, $business);
            $row = DB::table('business_profile_media')->where('business_id', $business)->where('id', $media)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($row->status, ['pending', 'approved'], true), 409);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals(BusinessMedia::version($row), $version), 409);
            DB::table('business_profile_media')->where('id', $media)->update(['status' => 'withdrawn', 'updated_at' => now()]);
            Audit::record('business.media-withdrawn', $request->user()->id, context: ['business' => $business, 'media' => $media]);
        });

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business.'/media'))->with('status', 'Photo withdrawn. Retained privately pending retention review.');
    }

    public function queue(Request $request)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        $filters = $request->validate(['status' => 'nullable|in:pending,approved']);
        $status = $filters['status'] ?? 'pending';
        $items = DB::table('business_profile_media')->join('businesses', 'businesses.id', '=', 'business_profile_media.business_id')
            ->where('business_profile_media.status', $status)->where('author_id', '!=', $request->user()->id)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_memberships')->whereColumn('business_memberships.business_id', 'business_profile_media.business_id')->where('user_id', $request->user()->id))
            ->select('business_profile_media.*', 'businesses.name')->orderBy('business_profile_media.id')->paginate(20)->appends($filters);

        return response()->view('admin.business-media', compact('items', 'status'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $media)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        $data = $request->validate(['decision' => 'required|in:approved,rejected,withdrawn', 'version' => 'required|string|size:64', 'note' => 'required|string|min:10|max:1000', 'confirm' => 'accepted']);
        DB::transaction(function () use ($request, $media, $data) {
            $initial = DB::table('business_profile_media')->where('id', $media)->firstOrFail();
            $business = Business::lockForUpdate()->findOrFail($initial->business_id);
            $row = DB::table('business_profile_media')->where('id', $media)->lockForUpdate()->firstOrFail();
            $reviewer = $request->user()->id;
            BusinessActors::reviewer($reviewer);
            $this->independent($business, $row, $reviewer);
            $expected = $data['decision'] === 'withdrawn' ? 'approved' : 'pending';
            abort_unless($row->status === $expected && hash_equals(BusinessMedia::version($row), $data['version']), 409);
            if ($data['decision'] === 'approved') {
                abort_unless($business->status === 'active' && $row->author_id && BusinessActors::eligible((int) $row->author_id)
                    && $business->members()->whereKey($row->author_id)->wherePivotIn('role', ['owner', 'manager'])->exists(), 409);
                $this->bytes($row, true);
                $this->bytes($row, false);
                $approved = DB::table('business_profile_media')->where('business_id', $business->id)->where('kind', $row->kind)->where('status', 'approved');
                if ($row->kind === 'gallery') {
                    abort_if($approved->count() >= 6, 409, 'Withdraw an existing gallery photo first.');
                } else {
                    $approved->update(['status' => 'withdrawn', 'updated_at' => now()]);
                }
            }
            DB::table('business_profile_media')->where('id', $media)->update(['status' => $data['decision'], 'reviewer_id' => $reviewer, 'review_note' => $data['note'], 'updated_at' => now()]);
            Audit::record('business.media-'.$data['decision'], $reviewer, context: ['business' => $business->id, 'media' => $media]);
        }, attempts: 3);

        return redirect('/admin/business-media')->with('status', 'Media decision recorded.');
    }

    public function privateMedia(Request $request, int $business, int $media)
    {
        $this->managed($request, $business);
        $row = DB::table('business_profile_media')->where('business_id', $business)->where('id', $media)->firstOrFail();

        return $this->image($row, $request->query('size') === 'full');
    }

    public function reviewMedia(Request $request, int $media)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        $row = DB::table('business_profile_media')->whereIn('status', ['pending', 'approved'])->where('id', $media)->firstOrFail();
        $this->independent(Business::findOrFail($row->business_id), $row, $request->user()->id);

        return $this->image($row, $request->query('size') === 'full');
    }

    public function publicMedia(Request $request, string $slug, int $media)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        $site = $request->attributes->get('site');
        $directory = app(BusinessDirectory::class);
        abort_unless($directory->enabled($site), 404);
        $business = $directory->visible($site)->where('slug', $slug)->firstOrFail();
        $row = BusinessMedia::approved($business->id)->firstWhere('id', $media);
        abort_unless($row, 404);

        return $this->image($row, $request->query('size') === 'full');
    }

    private function managed(Request $request, int $business): Business
    {
        abort_unless(BusinessMedia::enabled(), 404);

        return Business::managedBy($request->user()->id, ['owner', 'manager'])->findOrFail($business);
    }

    private function independent(Business $business, object $row, int $reviewer): void
    {
        abort_if((int) $row->author_id === $reviewer || $business->members()->whereKey($reviewer)->exists(), 403);
    }

    private function bytes(object $row, bool $full): string
    {
        $path = $full ? $row->image_path : $row->thumbnail_path;
        $expected = $full ? $row->image_sha256 : $row->thumbnail_sha256;
        abort_unless(ListingPhotos::readablePath('local', 'business-media', $path, ! $full), 404);
        $bytes = @file_get_contents(Storage::disk('local')->path($path), false, null, 0, 8 * 1024 * 1024 + 1);
        abort_unless(is_string($bytes) && strlen($bytes) <= 8 * 1024 * 1024 && hash_equals($expected, hash('sha256', $bytes)), 404);

        return $bytes;
    }

    private function image(object $row, bool $full)
    {
        return response($this->bytes($row, $full), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }
}
