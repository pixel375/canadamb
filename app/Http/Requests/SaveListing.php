<?php

namespace App\Http\Requests;

use App\Models\Listing;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\PublicationCommunity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class SaveListing extends FormRequest
{
    public function authorize(): bool
    {
        $site = $this->attributes->get('site');
        abort_unless(app(Marketplace::class)->enabled($site), 404);
        if ($this->isMethod('PUT')) {
            $item = Listing::where('user_id', $this->user()->id)->where('status', '!=', 'removed')
                ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))
                ->findOrFail($this->route('listing'));
            abort_unless(in_array($item->status, ['pending', 'active', 'expired', 'rejected'], true), 409);
            $version = $this->input('version');
            if (is_string($version) && strlen($version) === 64) {
                abort_unless(hash_equals($item->reviewVersion(), $version), 409, 'Listing changed. Reload before editing.');
            }
        }

        return true;
    }

    public function rules(): array
    {
        $rules = [
            'submission_token' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', 'string', 'exists:listing_categories,slug'],
            'condition' => ['nullable', 'string', Rule::in(array_keys(Marketplace::CONDITIONS))],
            'price' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999.99'],
            'negotiable' => ['nullable', 'boolean'],
            'location_id' => PublicationCommunity::rules($this, $this->attributes->get('site')->isNetwork()),
            'details' => ['sometimes', 'array', 'max:10'],
            'photos' => ['sometimes', 'array', 'list', 'max:5'],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ];
        if ($this->isMethod('PUT')) {
            $rules['version'] = ['required', 'string', 'size:64'];
            $rules['manage_photos'] = ['sometimes', 'accepted'];
            $rules['photo_version'] = ['required_with:manage_photos', 'nullable', 'string', 'size:64'];
            $rules['keep_photos'] = ['sometimes', 'array', 'list', 'max:5'];
            $rules['keep_photos.*'] = ['required', 'integer', 'min:1', 'distinct'];
        }
        foreach (Marketplace::FIELDS as $fields) {
            foreach ($fields as $field => $label) {
                $rules["details.$field"] = match ($field) {
                    'year' => ['nullable', 'integer', 'between:1880,'.(now()->year + 2)],
                    'mileage', 'hours' => ['nullable', 'integer', 'min:0', 'max:9999999'],
                    'slides' => ['nullable', 'integer', 'between:0,30'],
                    'length' => ['nullable', 'numeric', 'between:1,200'],
                    default => ['nullable', 'string', 'max:240'],
                };
            }
        }

        // Extra visible groups have no impact on the chosen category.
        return $rules;
    }

    public function attributesForPersistence(): array
    {
        $data = $this->validated();
        $site = $this->attributes->get('site');
        $data['location_id'] = LocationScope::forPublication($site, PublicationCommunity::resolve($this, $data['location_id'] ?? null));
        $data['price_cents'] = (int) round((float) $data['price'] * 100);
        $data['negotiable'] = (bool) ($data['negotiable'] ?? false);
        // Keep the existing non-null column and use an empty value for unspecified condition.
        $data['condition'] = $data['category'] === 'food' ? '' : ($data['condition'] ?? '');
        $fields = Marketplace::FIELDS[$data['category']] ?? [];
        $data['attributes'] = array_filter(Arr::only($data['details'] ?? [], array_keys($fields)), fn ($value) => $value !== null);
        unset($data['submission_token'], $data['price'], $data['details'], $data['photos'], $data['manage_photos'], $data['photo_version'], $data['keep_photos'], $data['version']);

        return $data;
    }
}
