<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Support\AccountRestrictions;
use App\Support\BoundedPages;
use App\Support\BusinessVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BusinessVerificationController extends Controller
{
    public function show(Request $request, int $business)
    {
        $item = Business::where('status', 'active')->managedBy($request->user()->id, ['owner'])->findOrFail($business);
        $pending = BusinessVerification::pendingRenewal($business, $request->user()->id);
        $current = BusinessVerification::current($business, $request->user()->id);
        abort_unless(BusinessVerification::renewalEnabled() || $pending, 404);

        return response()->view('business.verification', compact('item', 'pending', 'current'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function submit(Request $request, int $business)
    {
        abort_unless(BusinessVerification::renewalEnabled(), 404);
        $version = $request->validate(['profile_version' => 'required|string|size:64'])['profile_version'];
        BusinessVerification::renew($request->user(), $business, $version, BusinessVerification::validate($request, true));

        return redirect('/account/businesses/'.$business.'/verification')->with('status', 'Verification application submitted.');
    }

    public function withdraw(Request $request, int $business)
    {
        $version = $request->validate(['verification_version' => 'required|string|size:64'])['verification_version'];
        BusinessVerification::withdrawRenewal($request->user(), $business, $version);

        return redirect('/account/businesses/'.$business.'/verification')->with('status', 'Verification application withdrawn.');
    }

    public function queue(Request $request)
    {
        abort_unless(Schema::hasColumns('business_verifications', ['invalidated_at', 'profile_version']), 404);
        abort_unless($request->user()->hasVerifiedEmail() && $request->user()->can('manage-network'), 403);
        abort_if(AccountRestrictions::blocked($request->user()->id), 403);
        BoundedPages::validate($request);
        $items = DB::table('business_verifications as application')->join('businesses as business', 'business.id', '=', 'application.business_id')
            ->where('application.application_key', 'like', 'renewal:%')->whereNull('application.confirmed_at')->whereNull('application.invalidated_at')
            ->where('application.user_id', '!=', $request->user()->id)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_memberships')
                ->whereColumn('business_memberships.business_id', 'application.business_id')->where('user_id', $request->user()->id))
            ->latest('application.id')->paginate(15, ['application.*', 'business.name as business_name']);

        return response()->view('admin.business-verifications', compact('items'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $application)
    {
        $data = $request->validate(['verification_version' => 'required|string|size:64',
            'decision' => 'required|in:approved,rejected', 'note' => 'required|string|min:8|max:1200']);
        if ($data['decision'] === 'approved') {
            $request->validate(['business_email_confirmed' => 'required|accepted', 'business_authority_confirmed' => 'required|accepted']);
        }
        BusinessVerification::reviewRenewal($request->user(), $application, $data['verification_version'], $data['decision'] === 'approved', $data['note']);

        return redirect('/admin/business-verifications')->with('status', 'Verification decision recorded.');
    }
}
