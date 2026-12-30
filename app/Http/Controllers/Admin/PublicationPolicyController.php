<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BoundedPages;
use App\Support\NetworkSettings;
use App\Support\ProfilePublicationReviews;
use App\Support\PublicationPolicy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PublicationPolicyController extends Controller
{
    public function edit(Request $request, NetworkSettings $settings)
    {
        BoundedPages::validate($request);
        $state = $settings->state();
        $draft = $settings->revision($state->published_id);
        $reference = $request->validate(['reference' => 'nullable|integer|min:1'])['reference'] ?? null;
        $profileReviews = ProfilePublicationReviews::reviewableBy($request->user()->id)->when($reference, fn ($query) => $query->where('id', $reference))
            ->latest('id')->paginate(12)->withQueryString()->fragment('profile-reviews');

        return view('admin.publication-policy', compact('state', 'draft', 'profileReviews'));
    }

    public function reviewProfile(Request $request, int $review)
    {
        $data = $request->validate(['decision' => 'required|in:approved,rejected']);
        ProfilePublicationReviews::decide($review, $request->user(), $data['decision']);

        return redirect('/admin/publication-policy#profile-reviews')->with('status', 'Profile decision saved.');
    }

    public function profilePhoto(Request $request, int $review)
    {
        return ProfilePublicationReviews::photo($review, $request->user()->id);
    }

    public function save(Request $request, NetworkSettings $settings)
    {
        $rules = ['configuration_version' => 'required|string|size:64', 'confirm_policy' => 'accepted'];
        $rules['policy'] = ['required', 'array:'.implode(',', array_keys(PublicationPolicy::fields()))];
        foreach (PublicationPolicy::fields() as $key => $label) {
            $options = array_keys(PublicationPolicy::MODES);
            if (! array_key_exists($key, PublicationPolicy::TYPES)) {
                $options[] = 'inherit';
            }
            $rules['policy.'.$key] = [in_array($key, ['listings', 'discussions', 'replies'], true) ? 'required' : 'sometimes', Rule::in($options)];
        }
        $data = $request->validate($rules);
        $settings->savePublished($request->user()->id, function (array $current) use ($data) {
            $current['publication_policy'] = array_replace($current['publication_policy'] ?? [], $data['policy']);

            return $current;
        }, $data['configuration_version']);

        return redirect('/admin/publication-policy')->with('status', 'Moderation policy saved across the network.');
    }
}
