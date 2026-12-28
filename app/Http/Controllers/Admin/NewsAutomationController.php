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
        $settings = NewsAutomationSettings::from($published);
        $sources = NewsAutomationSettings::eligibleSources()->orderBy('name')->get(['id', 'name', 'url', 'feed_url']);

        return response()->view('admin.news-automation', [
            'state' => $state,
            'settings' => $settings,
            'sources' => $sources,
            'hasActiveSource' => $sources->contains(fn ($source) => in_array($source->id, $settings['source_ids'], true)
                && (NewsAutomationSettings::discoveryFeed($source) !== null || in_array($source->id, $settings['article_page_source_ids'], true))),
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
                'reading_depth' => $data['reading_depth'],
                'article_page_source_ids' => array_map('intval', $data['article_page_source_ids'] ?? []),
                'mode' => $data['mode'],
                'source_ids' => array_map('intval', $data['source_ids'] ?? []),
            ];
            foreach (array_keys(NewsAutomationSettings::BOUNDS) as $field) {
                $settings[$field] = (int) $data[$field];
            }
            $settings['article_page_source_ids'] = array_values(array_intersect($settings['article_page_source_ids'], $settings['source_ids']));
            sort($settings['source_ids'], SORT_NUMERIC);
            sort($settings['article_page_source_ids'], SORT_NUMERIC);
            $network->updateNewsAutomation($request->user()->id, $data['configuration_version'], function () use ($settings) {
                $eligible = NewsAutomationSettings::eligibleSources()->whereIn('id', $settings['source_ids'])
                    ->orderBy('id')->lockForUpdate()->get(['id', 'url', 'feed_url']);
                if ($eligible->count() !== count($settings['source_ids'])) {
                    throw ValidationException::withMessages(['source_ids' => 'Choose only enabled sources approved for summary reuse.']);
                }

                if ($eligible->contains(fn ($source) => NewsAutomationSettings::discoveryFeed($source) === null
                    && ! in_array($source->id, $settings['article_page_source_ids'], true))) {
                    throw ValidationException::withMessages(['source_ids' => 'Active sources need an approved feed or permission to read publisher pages.']);
                }

                return $settings;
            });
        } catch (ValidationException $error) {
            throw $error->redirectTo('/admin/news/automation');
        }

        return redirect('/admin/news/automation')->with('status', 'News automation settings saved across the network.');
    }
}
