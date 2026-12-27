<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\NetworkSettings;
use App\Support\NewsAutomation;
use App\Support\NewsAutomationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class NewsAutomationController extends Controller
{
    public function edit(NetworkSettings $network, NewsAutomation $automation): Response
    {
        $state = $network->state();
        $published = $network->revision($state->published_id);

        return response()->view('admin.news-automation', [
            'state' => $state,
            'settings' => NewsAutomationSettings::from($published),
            'sources' => NewsAutomationSettings::eligibleSources()->orderBy('name')->get(['id', 'name']),
            'schemaAvailable' => NewsAutomationSettings::schemaAvailable(),
            'intakeApproved' => NewsAutomationSettings::intakeApproved(),
            'publicationApproved' => NewsAutomationSettings::publicationApproved(),
            'credentialConfigured' => NewsAutomationSettings::token() !== null,
            'moduleEnabled' => ($published['modules']['news'] ?? false) === true,
            'receipts' => $automation->recentReceipts(),
        ]);
    }

    public function save(Request $request, NetworkSettings $network): RedirectResponse
    {
        try {
            $data = $request->validate(NewsAutomationSettings::rules());
            $settings = [
                'enabled' => (bool) $data['enabled'],
                'breadth' => $data['breadth'],
                'mode' => $data['mode'],
                'source_ids' => array_map('intval', $data['source_ids'] ?? []),
            ];
            foreach (array_keys(NewsAutomationSettings::BOUNDS) as $field) {
                $settings[$field] = (int) $data[$field];
            }
            sort($settings['source_ids'], SORT_NUMERIC);
            $network->updateNewsAutomation($request->user()->id, $data['configuration_version'], function () use ($settings) {
                $eligible = NewsAutomationSettings::eligibleSources()->whereIn('id', $settings['source_ids'])
                    ->orderBy('id')->lockForUpdate()->pluck('id');
                if ($eligible->count() !== count($settings['source_ids'])) {
                    throw ValidationException::withMessages(['source_ids' => 'Choose only enabled sources approved for summary reuse.']);
                }

                return $settings;
            });
        } catch (ValidationException $error) {
            throw $error->redirectTo('/admin/news/automation');
        }

        return redirect('/admin/news/automation')->with('status', 'News automation settings saved across the network.');
    }
}
