<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PropertySubmission
{
    private const PREFIX = 'canadamb:property-submission:';

    public static function issue(int $owner, int $site): string
    {
        $value = now()->addDay()->timestamp.'.'.Str::random(40);

        return $value.'.'.self::sign($owner, $site, $value);
    }

    public static function receipt(int $owner, int $site, ?string $token): ?array
    {
        if ($token === null) {
            return null;
        }
        if (! preg_match('/^([0-9]{1,12})\.([a-zA-Z0-9]{40})\.([a-f0-9]{64})$/D', $token, $parts)
            || (int) $parts[1] <= now()->timestamp
            || ! hash_equals(self::sign($owner, $site, $parts[1].'.'.$parts[2]), $parts[3])) {
            throw ValidationException::withMessages(['submission' => 'This draft form has expired. Review the details before saving again.']);
        }

        return ['key' => self::PREFIX.$owner.':'.hash('sha256', $token), 'expiration' => (int) $parts[1]];
    }

    public static function fingerprint(array $data, array $files): string
    {
        ksort($data);
        $hashes = [];
        foreach ($files as $file) {
            $hash = hash_file('sha256', $file->getRealPath());
            if ($hash === false) {
                throw ValidationException::withMessages(['photos' => 'Select the photos again before saving.']);
            }
            $hashes[] = $hash;
        }

        return hash_hmac('sha256', serialize([$data, $hashes]), (string) config('app.key'));
    }

    // Both methods are called under the same owner row lock as draft creation.
    public static function existing(?array $receipt, string $fingerprint): ?int
    {
        if ($receipt === null) {
            return null;
        }
        $row = DB::table('cache')->where('key', $receipt['key'])->lockForUpdate()->first();
        if (! $row) {
            return null;
        }
        $value = explode(':', $row->value, 2);
        if (count($value) !== 2 || ! hash_equals($value[0], $fingerprint) || ! ctype_digit($value[1])) {
            throw ValidationException::withMessages(['submission' => 'This draft form was already used. Open a new draft to save different details.']);
        }

        return (int) $value[1];
    }

    public static function record(?array $receipt, string $fingerprint, int $owner, int $property): void
    {
        if ($receipt === null) {
            return;
        }
        DB::table('cache')->where('key', 'like', self::PREFIX.$owner.':%')
            ->where('expiration', '<=', now()->timestamp)->delete();
        DB::table('cache')->insert($receipt + ['value' => $fingerprint.':'.$property]);
    }

    private static function sign(int $owner, int $site, string $value): string
    {
        return hash_hmac('sha256', 'property-submission|'.$owner.'|'.$site.'|'.$value, (string) config('app.key'));
    }
}
