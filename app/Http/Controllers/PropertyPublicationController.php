<?php

namespace App\Http\Controllers;

use App\Support\AgentPortfolios;
use App\Support\LocationScope;
use App\Support\PropertyPublishing;
use Illuminate\Http\Request;

final class PropertyPublicationController extends Controller
{
    public function submit(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64',
            'authorization_capacity' => 'required|in:owner,authorized-agent',
            'advertising_consent' => 'accepted', 'public_copy_confirmed' => 'accepted', 'advertiser_eligibility' => 'accepted']);
        $published = PropertyPublishing::submit($request->attributes->get('site'), $request->user(), $property, $data);

        return redirect(LocationScope::detailUrl('/account/properties/'.$property))->with('status', $published ? 'Advertisement published.' : 'Advertisement submitted for manual approval.');
    }

    public function renew(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64',
            'authorization_capacity' => 'required|in:owner,authorized-agent',
            'advertising_consent' => 'accepted', 'public_copy_confirmed' => 'accepted', 'advertiser_eligibility' => 'accepted']);
        $published = PropertyPublishing::renew($request->attributes->get('site'), $request->user(), $property, $data);

        return redirect(LocationScope::detailUrl('/account/properties/'.$property))->with('status', $published ? 'Advertisement renewed.' : 'Renewal submitted for manual approval.');
    }

    public function reopen(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64', 'confirm_reopen' => 'accepted']);
        PropertyPublishing::reopen($request->attributes->get('site'), $request->user(), $property, $data['version']);

        return redirect(LocationScope::detailUrl('/account/properties/'.$property.'/edit'))->with('status', 'Advertisement removed from public view for editing.');
    }

    public function approve(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64', 'owner_authority_checked' => 'accepted',
            'seller_role_checked' => 'accepted', 'property_details_checked' => 'accepted', 'media_checked' => 'accepted']);
        PropertyPublishing::approve($request->attributes->get('site'), $request->user(), $property, $data['version']);

        return redirect('/admin/properties')->with('status', 'Advertisement approved and published.');
    }

    public function withdraw(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64', 'confirm_withdraw' => 'accepted']);
        PropertyPublishing::withdraw($request->attributes->get('site'), $request->user(), $property, $data['version'], false);

        return redirect(LocationScope::detailUrl('/account/properties/'.$property))->with('status', 'Advertisement deleted.');
    }

    public function complete(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64']);
        $status = PropertyPublishing::complete($request->attributes->get('site'), $request->user(), $property, $data['version']);

        return redirect(LocationScope::detailUrl('/account/properties/'.$property))->with('status', 'Property marked '.$status.'.');
    }

    public function soldVisibility(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64', 'show_sold' => 'required|boolean']);
        if ((bool) $data['show_sold']) {
            $request->validate(['authority_confirmed' => 'required|accepted']);
        }
        AgentPortfolios::updateSoldVisibility($request->attributes->get('site'), $request->user(), $property, $data['version'], (bool) $data['show_sold']);

        return redirect(LocationScope::detailUrl('/account/properties/'.$property))->with('status', 'Sold property visibility updated.');
    }

    public function revoke(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64', 'confirm_withdraw' => 'accepted']);
        PropertyPublishing::withdraw($request->attributes->get('site'), $request->user(), $property, $data['version'], true);

        return redirect('/admin/properties')->with('status', 'Advertisement removed.');
    }
}
