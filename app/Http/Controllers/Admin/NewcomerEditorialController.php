<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\NetworkSettings;
use App\Support\NewcomerGuide;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NewcomerEditorialController extends Controller
{
    public function index(Request $request, NetworkSettings $settings)
    {
        $pages = config('newcomer_guide');
        $filters = $request->validate(['page' => ['nullable', 'string', Rule::in(array_keys($pages))]]);
        $section = $filters['page'] ?? 'overview';
        $state = $settings->state();

        return response()->view('admin.newcomers', [
            'pages' => $pages,
            'section' => $section,
            'page' => NewcomerGuide::page($section, $settings->revision($state->published_id)),
            'version' => NetworkSettings::stateVersion($state),
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function update(Request $request, NetworkSettings $settings, string $section)
    {
        $topics = array_keys(config('newcomer_guide.'.$section.'.sections'));
        $plainText = function (string $attribute, string $value, Closure $fail): void {
            if (strip_tags($value) !== $value || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                $fail('Use plain text for '.$attribute.'.');
            }
        };
        $rules = [
            'configuration_version' => 'required|string|size:64',
            'intro' => ['bail', 'required', 'string', 'max:600', $plainText],
            'sections' => ['required', 'array:'.implode(',', $topics)],
        ];
        foreach ($topics as $topic) {
            $rules['sections.'.$topic] = ['bail', 'required', 'string', 'max:1500', $plainText];
        }
        $data = $request->validate($rules);
        $normalize = fn (string $text): string => trim(str_replace(["\r\n", "\r"], "\n", $text));
        $settings->updateNewcomerPage($request->user()->id, $data['configuration_version'], $section, [
            'intro' => $normalize($data['intro']),
            'sections' => array_map($normalize, $data['sections']),
        ]);

        return redirect('/admin/newcomers?page='.$section)->with('status', 'Guide saved.');
    }
}
