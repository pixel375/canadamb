<?php

namespace App\Http\Controllers;

use App\Support\News;
use App\Support\NewsAutomation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class NewsAutomationController extends Controller
{
    public function configuration(NewsAutomation $automation): JsonResponse
    {
        return response()->json($automation->configuration());
    }

    public function locations(Request $request, NewsAutomation $automation): JsonResponse
    {
        $data = $this->input($request, [
            'names' => 'required|array|list|min:1|max:8',
            'names.*' => 'required|string|max:100|distinct:strict',
        ]);

        return response()->json(['items' => $automation->locations($data['names'])]);
    }

    public function claim(Request $request, NewsAutomation $automation): JsonResponse
    {
        $data = $this->input($request, ['request_id' => 'required|uuid']);
        [$receipt, $status] = $automation->claim(strtolower($data['request_id']));

        return response()->json($receipt, $status);
    }

    public function duplicates(Request $request, string $run, NewsAutomation $automation): JsonResponse
    {
        $data = $this->input($request, [
            'items' => 'required|array|list|min:1|max:25',
            'items.*' => 'required|array:source_id,external_key,source_url',
            'items.*.source_id' => 'required|integer|min:1',
            'items.*.external_key' => 'required|string|max:100',
            'items.*.source_url' => 'required|url:https|max:1024',
        ]);

        return response()->json(['items' => $automation->duplicates(strtolower($run), $data['items'])]);
    }

    public function submit(Request $request, string $run, NewsAutomation $automation, News $news): JsonResponse
    {
        $newsRules = $news->rules();
        $articleKeys = array_filter(array_keys($newsRules), fn (string $field) => ! str_contains($field, '.'));
        $rules = [
            'request_id' => 'required|uuid',
            'article' => 'required|array:'.implode(',', $articleKeys),
            'evidence' => 'required|array:reading_method,source_published_at,confidence,verification,corroboration_url',
            'evidence.reading_method' => 'required|in:feed,article_page',
            'evidence.source_published_at' => ['nullable', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z'],
            'evidence.confidence' => 'nullable|in:confirmed,uncertain',
            'evidence.verification' => 'nullable|string|min:20|max:3000',
            'evidence.corroboration_url' => 'nullable|url:https|max:1024',
        ];
        foreach ($newsRules as $key => $rule) {
            $rules['article.'.$key] = $rule;
        }
        $data = $this->input($request, $rules);
        [$receipt, $status] = $automation->submit(strtolower($run), strtolower($data['request_id']), $data['article'], $data['evidence'] ?? []);

        return response()->json($receipt, $status);
    }

    public function finish(Request $request, string $run, NewsAutomation $automation): JsonResponse
    {
        $data = $this->input($request, ['request_id' => 'required|uuid', 'status' => 'required|in:completed,failed']);

        return response()->json($automation->finish(strtolower($run), strtolower($data['request_id']), $data['status']));
    }

    private function input(Request $request, array $rules): array
    {
        $allowed = array_filter(array_keys($rules), fn (string $field) => ! str_contains($field, '.'));
        if (array_diff(array_keys($request->json()->all()), $allowed) !== []) {
            throw ValidationException::withMessages(['request' => 'The request contains unsupported fields.']);
        }

        return $request->validate($rules);
    }
}
