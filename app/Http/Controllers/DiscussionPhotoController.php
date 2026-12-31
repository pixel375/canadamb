<?php

namespace App\Http\Controllers;

use App\Models\CommunityThreadPhoto;
use App\Support\Community;
use App\Support\DiscussionPhotos;
use App\Support\LocalModeration;
use App\Support\ModerationAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class DiscussionPhotoController extends Controller
{
    public function __construct(private readonly Community $community, private readonly DiscussionPhotos $photos) {}

    public function view(Request $request, int $thread, int $photo, string $size): Response
    {
        $image = $this->onPortal($request, $thread)
            ->whereHas('thread', fn (Builder $query) => $query->where('status', 'approved')->whereNotNull('author_id'))
            ->findOrFail($photo);

        return $this->photos->response($image, $size === 'thumbnail');
    }

    public function editPreview(Request $request, int $thread, int $photo): Response
    {
        $image = $this->onPortal($request, $thread)
            ->whereHas('thread', fn (Builder $query) => $query->where('author_id', $request->user()->id)
                ->where('locked', false)->whereIn('status', ['pending', 'approved', 'rejected']))
            ->findOrFail($photo);

        return $this->photos->response($image, true);
    }

    public function review(Request $request, int $thread, int $photo, string $size): Response
    {
        $reviewer = $request->user();
        $scope = LocalModeration::scope($reviewer);
        $image = CommunityThreadPhoto::where('thread_id', $thread)->whereHas('thread', fn (Builder $query) => $query
            ->whereIn('status', ['pending', 'approved'])
            ->when($scope !== null, fn (Builder $query) => $query->where('location_id', $scope))
            ->unless(ModerationAccess::ownSubmissions($reviewer), fn (Builder $query) => $query
                ->where(fn (Builder $authors) => $authors->whereNull('author_id')->orWhere('author_id', '!=', $reviewer->id))))
            ->findOrFail($photo);

        return $this->photos->response($image, $size === 'thumbnail');
    }

    private function onPortal(Request $request, int $thread): Builder
    {
        $site = $request->attributes->get('site');
        abort_unless($this->community->enabled($site, 'community'), 404);

        return CommunityThreadPhoto::where('thread_id', $thread)
            ->when($site->location_id, fn (Builder $photos, int $location) => $photos
                ->whereHas('thread', fn (Builder $query) => $query->where('location_id', $location)));
    }
}
