<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessActors;
use App\Support\BusinessDirectory;
use App\Support\BusinessMedia;
use App\Support\ListingPhotos;
use App\Support\LocationScope;
use App\Support\ModerationAccess;
use App\Support\PublicationPolicy;
use App\Support\ReturnFilters;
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
        BoundedPages::validate($request);
        $filters = $request->validate($this->ownerFilters());
        $items = DB::table('business_profile_media')->where('business_id', $business)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->when($filters['reference'] ?? null, fn ($query, $reference) => $query->where('id', $reference))
            ->latest('id')->paginate(20)->appends($filters + LocationScope::detailParams());

        return response()->view('business.media', compact('item', 'items', 'filters'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, int $business, ListingPhotos $photos)
    {
        $this->managed($request, $business);
        $data = $request->validate(['kind' => 'required|in:logo,cover,gallery', 'photo' => 'required|file|mimes:jpeg,png,webp|max:8192', 'rights' => 'accepted']);
        $paths = $photos->store([$request->file('photo')], 'business-media', 'local');
        try {
            $published = DB::transaction(function () use ($request, $business, $data, $paths) {
                $item = Business::lockForUpdate()->findOrFail($business);
                $this->managed($request, $business);
                $id = $request->user()->id;
                abort_unless(BusinessActors::eligible($id), 403);
                $rows = DB::table('business_profile_media')->where('business_id', $business);
                $replacing = $data['kind'] !== 'gallery' && (clone $rows)->where('kind', $data['kind'])->where('status', 'approved')->exists();
                $publish = $item->status === 'active' && PublicationPolicy::allowsForLocations('business_media', $request->user(),
                    $item->openLocations()->pluck('location_id')->all(), $replacing ? 'edit' : 'create');
                if ((clone $rows)->count() >= 30 || (! $publish && (clone $rows)->where('status', 'pending')->count() >= 6)) {
                    throw ValidationException::withMessages(['photo' => 'Media limit reached. Contact support for retained-media review.']);
                }
                $path = $paths[0];
                $media = DB::table('business_profile_media')->insertGetId([
                    'business_id' => $business, 'author_id' => $id, 'kind' => $data['kind'], 'status' => 'pending',
                    'created_at' => now(), 'updated_at' => now(),
                ] + BusinessMedia::fileAttributes($path));
                Audit::record('business.media-submitted', $id, context: ['business' => $business, 'media' => $media, 'rights_declaration_version' => 1]);
                if ($publish) {
                    $this->prepareApproval($item, DB::table('business_profile_media')->where('id', $media)->firstOrFail());
                    DB::table('business_profile_media')->where('id', $media)->update([
                        'status' => 'approved', 'review_note' => BusinessMedia::AUTOMATIC_APPROVAL, 'updated_at' => now(),
                    ]);
                    Audit::record('business.media-auto-approved', $id, context: ['business' => $business, 'media' => $media]);
                }

                return $publish;
            }, attempts: 3);
        } catch (Throwable $e) {
            $photos->delete($paths, 'local', 'business-media');
            throw $e;
        }

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business.'/media'))->with('status', $published ? 'Business photo published.' : 'Photo submitted for review.');
    }

    public function withdraw(Request $request, int $business, int $media)
    {
        $filters = ReturnFilters::validated($request, $this->ownerFilters());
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

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business.'/media', $filters, $filters ? '#media-history' : ''))->with('status', 'Photo deleted.');
    }

    public function queue(Request $request)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        BoundedPages::validate($request);
        $filters = $request->validate($this->reviewFilters());
        $status = $filters['status'] ?? 'pending';
        BusinessActors::reviewer($request->user()->id);
        $batch = $filters['logo_batch'] ?? null;
        $items = BusinessMedia::reviewQueue()->join('businesses', 'businesses.id', '=', 'business_profile_media.business_id')
            ->where('business_profile_media.status', $status)
            ->when($batch !== null, fn ($query) => BusinessMedia::logoBatch($query, $batch))
            ->select('business_profile_media.*', 'businesses.name')->orderBy('business_profile_media.id')
            ->paginate($batch ? 100 : 20)->appends($filters);
        $provenance = BusinessMedia::logoProvenance($batch)
            ->whereIn('context->media', $items->pluck('id')->all())->pluck('context')
            ->map(fn ($context) => json_decode($context, true, flags: JSON_THROW_ON_ERROR))->keyBy('media');

        return response()->view('admin.business-media', compact('items', 'status', 'filters', 'batch', 'provenance'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function approveLogos(Request $request, string $batch)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        $data = $request->validate([
            'logos' => 'required|array|min:1|max:100',
            'logos.*' => 'required|string|size:64',
        ]);
        $versions = $data['logos'];
        foreach (array_keys($versions) as $id) {
            abort_unless(is_int($id) && $id > 0, 422);
        }

        [$approved, $skipped] = DB::transaction(function () use ($request, $batch, $versions) {
            $rows = BusinessMedia::logoBatch(BusinessMedia::reviewQueue(), $batch)
                ->whereIn('business_profile_media.id', array_keys($versions))->orderBy('business_id')->get();
            abort_unless($rows->count() === count($versions), 404);
            $approved = 0;
            foreach ($rows as $initial) {
                $business = Business::lockForUpdate()->findOrFail($initial->business_id);
                BusinessActors::reviewer($request->user()->id);
                $row = BusinessMedia::reviewQueue()->where('id', $initial->id)->lockForUpdate()->firstOrFail();
                if ($row->status !== 'pending' || ! hash_equals(BusinessMedia::version($row), $versions[$row->id])
                    || ! BusinessMedia::logoCandidates((int) $row->id)->whereKey($business->id)->exists()) {
                    continue;
                }
                $this->approveStagedLogo($row, $request->user()->id, $batch);
                $approved++;
            }

            return [$approved, count($versions) - $approved];
        }, attempts: 3);

        return redirect('/admin/business-media?logo_batch='.$batch)->with('status',
            "Published $approved logos. Skipped $skipped unavailable or changed selections.");
    }

    private function approveStagedLogo(object $row, int $reviewer, string $batch): void
    {
        $this->bytes($row, true);
        $this->bytes($row, false);
        ModerationAccess::authorizeSubmissionReview($reviewer, (int) $row->author_id === $reviewer, 'business-media', $row->id);
        BusinessMedia::reviewQueue()->where('id', $row->id)->update([
            'status' => 'approved', 'reviewer_id' => $reviewer, 'updated_at' => now(),
        ]);
        Audit::record('business.media-approved', $reviewer, context: ['business' => $row->business_id, 'media' => $row->id, 'batch' => $batch]);
    }

    public function review(Request $request, int $media)
    {
        abort_unless(BusinessMedia::enabled(), 404);
        $filters = ReturnFilters::validated($request, $this->reviewFilters());
        $data = $request->validate(['decision' => 'required|in:approved,rejected,withdrawn', 'version' => 'required|string|size:64', 'note' => 'required|string|min:10|max:1000', 'confirm' => 'accepted']);
        DB::transaction(function () use ($request, $media, $data) {
            $initial = DB::table('business_profile_media')->where('id', $media)->firstOrFail();
            $business = Business::lockForUpdate()->findOrFail($initial->business_id);
            $row = DB::table('business_profile_media')->where('id', $media)->lockForUpdate()->firstOrFail();
            $reviewer = $request->user()->id;
            BusinessActors::reviewer($reviewer);
            $expected = $data['decision'] === 'withdrawn' ? 'approved' : 'pending';
            abort_unless($row->status === $expected && hash_equals(BusinessMedia::version($row), $data['version']), 409);
            if ($data['decision'] === 'approved') {
                $origin = BusinessMedia::logoProvenance()->where('context->media', $media)->value('context');
                if ($origin !== null) {
                    abort_unless(BusinessMedia::logoCandidates($media)->whereKey($business->id)->exists(), 409);
                    $this->approveStagedLogo($row, $reviewer, json_decode($origin, true, flags: JSON_THROW_ON_ERROR)['batch']);

                    return;
                }
                abort_unless($business->status === 'active' && $row->author_id && BusinessActors::eligible((int) $row->author_id)
                    && $business->members()->whereKey($row->author_id)->wherePivotIn('role', ['owner', 'manager'])->exists(), 409);
                $this->prepareApproval($business, $row);
            }
            ModerationAccess::authorizeSubmissionReview($reviewer, (int) $row->author_id === $reviewer || $business->members()->whereKey($reviewer)->exists(), 'business-media', $media);
            DB::table('business_profile_media')->where('id', $media)->update(['status' => $data['decision'], 'reviewer_id' => $reviewer, 'review_note' => $data['note'], 'updated_at' => now()]);
            Audit::record('business.media-'.$data['decision'], $reviewer, context: ['business' => $business->id, 'media' => $media]);
        }, attempts: 3);

        return redirect(ReturnFilters::url('/admin/business-media', $filters))->with('status', 'Media decision recorded.');
    }

    private function prepareApproval(Business $business, object $row): void
    {
        $this->bytes($row, true);
        $this->bytes($row, false);
        $approved = DB::table('business_profile_media')->where('business_id', $business->id)->where('kind', $row->kind)->where('status', 'approved');
        if ($row->kind === 'gallery') {
            abort_if($approved->count() >= 6, 409, 'Delete an existing gallery photo first.');
        } else {
            $approved->update(['status' => 'withdrawn', 'updated_at' => now()]);
        }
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
        BusinessActors::reviewer($request->user()->id);

        return $this->image($row, $request->query('size') === 'full');
    }

    public function publicMedia(Request $request, string $slug, int $media)
    {
        $site = $request->attributes->get('site');
        $directory = app(BusinessDirectory::class);
        abort_unless($directory->enabled($site), 404);
        $business = $directory->visible($site)->where('slug', $slug)->firstOrFail();
        $row = BusinessMedia::approvedPhoto($business->id, $media);
        abort_unless($row, 404);

        return $this->image($row, $request->query('size') === 'full');
    }

    private function managed(Request $request, int $business): Business
    {
        abort_unless(BusinessMedia::enabled(), 404);

        return Business::managedBy($request->user()->id, ['owner', 'manager'])->findOrFail($business);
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

    private function ownerFilters(): array
    {
        return ['status' => 'nullable|in:pending,approved,rejected,withdrawn', 'kind' => 'nullable|in:logo,cover,gallery', 'reference' => 'nullable|integer|min:1'];
    }

    private function reviewFilters(): array
    {
        return ['status' => 'nullable|in:pending,approved', 'logo_batch' => 'nullable|uuid'];
    }
}
