<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['business_location_id', 'author_id', 'title', 'description', 'employment_type', 'workplace', 'apply_url', 'application_email', 'application_messaging', 'closing_on', 'pay_unit', 'pay_min', 'pay_max'])]
class JobPosting extends Model
{
    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['closing_on' => 'date', 'published_at' => 'datetime', 'pay_min' => 'integer', 'pay_max' => 'integer', 'application_messaging' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(BusinessLocation::class, 'business_location_id');
    }

    public function payLabel(): ?string
    {
        if (! $this->pay_unit || $this->pay_min === null || $this->pay_max === null) {
            return null;
        }

        $money = static fn (int $cents): string => '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
        $amount = $money($this->pay_min);
        if ($this->pay_min !== $this->pay_max) {
            $amount .= '–'.$money($this->pay_max);
        }

        return $amount.'/'.$this->pay_unit;
    }

    public function reviewVersion(): string
    {
        $attributes = $this->getRawOriginal();
        ksort($attributes);

        return hash('sha256', json_encode($attributes, JSON_THROW_ON_ERROR));
    }
}
