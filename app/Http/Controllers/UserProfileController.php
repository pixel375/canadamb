<?php

namespace App\Http\Controllers;

use App\Models\ListingCategory;
use App\Models\Location;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\AgentPortfolios;
use App\Support\AgentProfiles;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessDirectory;
use App\Support\Community;
use App\Support\HomepagePreferences;
use App\Support\Identity;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\MemberAvatars;
use App\Support\MemberEmailPreferences;
use App\Support\MemberProfiles;
use App\Support\ProfilePublicationReviews;
use App\Support\SignupLocations;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserProfileController extends Controller
{
    public function show(Request $request, User $user, Marketplace $marketplace): View
    {
        $site = $request->attributes->get('site');
        $enhanced = MemberProfiles::enabled();
        $profile = MemberProfiles::preferences($user->id);
        $marketEnabled = $marketplace->enabled($site) && MemberProfiles::shows($profile, 'marketplace');
        if ($enhanced || $marketEnabled) {
            BoundedPages::validate($request, 'listing_page');
        }
        if ($enhanced) {
            BoundedPages::validate($request, 'discussion_page', 'business_page', 'active_property_page', 'sold_property_page');
        }
        $discussions = null;
        $businesses = null;
        $agentCard = null;
        $activeProperties = null;
        $soldProperties = null;
        $publicIdentity = $enhanced && $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($user->id);
        if ($publicIdentity) {
            $community = app(Community::class);
            if ($community->enabled($site, 'community') && MemberProfiles::shows($profile, 'discussions')) {
                $discussions = $community->threads($site->location_id)->where('author_id', $user->id)
                    ->where('category', '!=', Community::NEWCOMER_CATEGORY)
                    ->whereHas('location', fn ($query) => $query->where('province', 'MB'))
                    ->latest('created_at')->latest('id')->paginate(12, pageName: 'discussion_page')
                    ->appends(LocationScope::detailParams());
            }
            $directory = app(BusinessDirectory::class);
            if ($directory->enabled($site) && MemberProfiles::shows($profile, 'businesses')) {
                $businesses = MemberProfiles::businesses($directory, $site, $user->id);
            }
            $agentCard = AgentProfiles::approvedCard($user->id);
            if ($agentCard && AgentPortfolios::enabled()) {
                if (MemberProfiles::shows($profile, 'active_properties')) {
                    $activeProperties = AgentPortfolios::active($site, $user->id);
                }
                if (MemberProfiles::shows($profile, 'sold_properties')) {
                    $soldProperties = AgentPortfolios::sold($site, $user->id);
                }
            }
        }
        $priceRules = ['bail', 'nullable', 'numeric', 'decimal:0,2', 'between:0,9999999.99'];
        $rules = [
            'q' => 'nullable|string|max:100',
            'category' => 'bail|nullable|string|max:64|exists:listing_categories,slug',
            'condition' => ['nullable', 'string', Rule::in(array_keys(Marketplace::CONDITIONS))],
            'min_price' => $priceRules,
            'max_price' => [...$priceRules, Rule::when($request->filled('min_price'), 'gte:min_price')],
            'sort' => 'nullable|in:recent,price-low,price-high',
        ];
        // Inventory filters are independent from the visitor's browsing preference.
        if ($site->isNetwork()) {
            $rules['inventory_location'] = ['bail', 'nullable', 'string', 'max:100',
                Rule::exists(Location::class, 'slug')->where('province', 'MB')->where('selectable', true)];
        }
        $filters = array_filter($request->validate($rules), fn ($value) => $value !== null && $value !== '');
        if (($filters['sort'] ?? null) === 'recent') {
            unset($filters['sort']);
        }
        $listings = null;
        $categories = collect();
        $inventoryLocations = collect();
        $listingCount = 0;
        if ($marketEnabled) {
            $inventory = $marketplace->visible($site)->where('user_id', $user->id);
            $listingCount = (clone $inventory)->count();
            $categoryIds = (clone $inventory)->reorder()->select('category')->distinct();
            $categories = ListingCategory::whereIn('slug', $categoryIds)->orderBy('name')->pluck('name', 'slug');
            if ($site->isNetwork()) {
                $locationIds = (clone $inventory)->reorder()->select('location_id')->distinct();
                $inventoryLocations = Location::selectable()->whereIn('id', $locationIds)->orderBy('name')->pluck('name', 'slug');
            }
            $matching = $inventory->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']))
                ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
                ->when($filters['inventory_location'] ?? null, fn ($query, $slug) => $query->whereHas('location', fn ($location) => $location->selectable()->where('slug', $slug)))
                ->when($filters['condition'] ?? null, fn ($query, $condition) => $query->where('condition', $condition))
                ->when(isset($filters['min_price']), fn ($query) => $query->where('price_cents', '>=', (int) round((float) $filters['min_price'] * 100)))
                ->when(isset($filters['max_price']), fn ($query) => $query->where('price_cents', '<=', (int) round((float) $filters['max_price'] * 100)));
            match ($filters['sort'] ?? 'recent') {
                'price-low' => $matching->orderBy('price_cents'),
                'price-high' => $matching->orderByDesc('price_cents'),
                default => null,
            };
            // Sorting does not change the matching total. Reuse the public
            // inventory count unless filters actually narrow the result set.
            $matchingTotal = array_diff_key($filters, ['sort' => true]) === [] ? $listingCount : null;
            $listings = $matching->latest('published_at')->latest('id')->paginate(12, pageName: 'listing_page', total: $matchingTotal)->appends($filters + LocationScope::detailParams());
        }

        $filterLabels = [
            'q' => isset($filters['q']) ? 'Search: '.$filters['q'] : null,
            'category' => isset($filters['category']) ? 'Category: '.($categories->get($filters['category']) ?? 'Selected category') : null,
            'inventory_location' => $site->isNetwork() && isset($filters['inventory_location']) ? 'Community: '.($inventoryLocations->get($filters['inventory_location']) ?? 'Selected community') : null,
            'condition' => isset($filters['condition']) ? 'Condition: '.Marketplace::CONDITIONS[$filters['condition']] : null,
            'min_price' => isset($filters['min_price']) ? 'Minimum price: $'.$filters['min_price'] : null,
            'max_price' => isset($filters['max_price']) ? 'Maximum price: $'.$filters['max_price'] : null,
        ];

        return view('account.profile', [
            'member' => $user,
            'signupLocation' => SignupLocations::publicName($user->id),
            'enhancedProfile' => $enhanced, 'biography' => $publicIdentity ? $profile['biography'] : null,
            'hasAvatar' => MemberAvatars::visible($user) !== null,
            'discussions' => $discussions, 'businesses' => $businesses, 'agentCard' => $agentCard,
            'activeProperties' => $activeProperties, 'soldProperties' => $soldProperties,
            'isOwn' => $request->user()?->is($user) ?? false,
            'listings' => $listings, 'categories' => $categories, 'inventoryLocations' => $inventoryLocations, 'filters' => $filters, 'filterLabels' => $filterLabels, 'listingCount' => $listingCount, 'marketEnabled' => $marketEnabled, 'networkInventory' => $site->isNetwork(),
        ]);
    }

    public function mine(Request $request, Marketplace $marketplace): View
    {
        return $this->show($request, $request->user(), $marketplace);
    }

    public function settings(Request $request): View
    {
        return view('account.settings', ['member' => $request->user(), 'pendingCommunity' => SignupLocations::pending($request->user()->id),
            'emailPreferences' => MemberEmailPreferences::available() ? MemberEmailPreferences::forMember($request->user()->id) : null,
            'profilePreferences' => MemberProfiles::enabled() ? MemberProfiles::preferences($request->user()->id) : null,
            'avatarEnabled' => MemberAvatars::enabled(), 'avatar' => MemberAvatars::stored($request->user()->id),
            'avatarPending' => ProfilePublicationReviews::pending('avatar', $request->user()->id)->exists()]);
    }

    public function updateHomepagePreferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sections' => 'sometimes|array:'.implode(',', array_keys(HomepagePreferences::SECTIONS)),
            'sections.*' => 'accepted',
            'reset_homepage' => 'sometimes|accepted',
        ]);
        $hidden = isset($data['reset_homepage']) ? [] : array_diff(array_keys(HomepagePreferences::SECTIONS), array_keys($data['sections'] ?? []));
        $request->user()->forceFill(['homepage_hidden_sections' => $hidden === [] ? null : array_values($hidden)])->save();

        return redirect(LocationScope::detailUrl('/account/settings').'#homepage-preferences')->with('status', 'Homepage preferences saved.');
    }

    public function updateEmailPreferences(Request $request): RedirectResponse
    {
        abort_unless(MemberEmailPreferences::available(), 404);
        $data = $request->validate(['messages' => 'required|boolean', 'notifications' => 'required|boolean', 'email_version' => 'required|string|size:64']);
        DB::transaction(function () use ($request, $data) {
            $member = $request->user()->id;
            User::lockForUpdate()->findOrFail($member);
            $current = MemberEmailPreferences::forMember($member);
            if (! hash_equals(MemberEmailPreferences::version($current), $data['email_version'])) {
                throw ValidationException::withMessages(['email_version' => 'Your email preferences changed. Reload before saving.']);
            }
            DB::table('member_email_preferences')->updateOrInsert(['user_id' => $member], [
                'messages' => (bool) $data['messages'], 'notifications' => (bool) $data['notifications'],
            ]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/settings'))->with('status', 'Email preferences saved across the network.');
    }

    public function avatar(User $user)
    {
        return MemberAvatars::response($user);
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        $published = MemberAvatars::replace($request->user(), $request);

        return redirect(LocationScope::detailUrl('/account/settings'))->with('status', $published ? 'Profile picture updated.' : 'Profile picture submitted for review.');
    }

    public function removeAvatar(Request $request): RedirectResponse
    {
        MemberAvatars::remove($request->user(), $request);

        return redirect(LocationScope::detailUrl('/account/settings'))->with('status', 'Profile picture removed.');
    }

    public function updatePublicProfile(Request $request): RedirectResponse
    {
        $queued = MemberProfiles::update($request->user(), $request);

        return redirect(LocationScope::detailUrl('/account/settings'))->with('status', $queued ? 'Biography submitted for review.' : 'Public profile preferences saved.');
    }

    public function confirmSignupCommunity(Request $request): RedirectResponse
    {
        abort_unless($request->attributes->get('site')->isNetwork() && SignupLocations::otherRuralEnabled(), 404);
        $custom = $request->input('location_id') === 'other-rural';
        $data = $request->validate(['location_id' => $custom ? 'required|in:other-rural' : 'required|integer|min:1',
            'custom_community' => 'required_if:location_id,other-rural|nullable|string|max:150', 'location_public' => 'accepted']);
        SignupLocations::confirmPending($request->user(), $custom ? 0 : (int) $data['location_id'], $custom ? $data['custom_community'] : null);

        return redirect(LocationScope::detailUrl('/account/settings'))->with('status', 'Signup community confirmed.');
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:72',
            'password' => Identity::passwordRules(),
        ]);

        DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (strlen($data['current_password']) > 72 || ! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            $user->forceFill(['password' => $data['password']])->save();
            Identity::revoke($user);
            Audit::record('user.password-changed', $user->id);
        });

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('status', 'Password changed. Sign in again with your new password.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => Identity::displayNameRules(), 'version' => 'required|string|size:64']);
        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (! hash_equals($user->profileVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'Your display name changed. Reload settings before saving.']);
            }
            if ($user->name !== $data['name']) {
                $user->update(['name' => $data['name']]);
                Audit::record('user.profile-updated', $user->id);
            }
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/settings'))->with('status', 'Profile settings saved.');
    }
}
