<?php

namespace App\Support;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Location;

final class BusinessImportMatches
{
    private array $candidates = [];

    private array $keys = [];

    public function __construct()
    {
        foreach (BusinessMatches::directoryRows()->lazyById(500, 'branch.id', 'id') as $row) {
            $this->add(BusinessMatches::candidate($row));
        }
    }

    public function remember(Business $business, BusinessLocation $branch, Location $location): void
    {
        $this->add(BusinessMatches::candidate((object) [
            'id' => $branch->id, 'business_id' => $business->id, 'location_id' => $location->id, 'community' => $location->name,
            'name' => $business->name, 'address' => $branch->address, 'status' => $business->status,
            'location_status' => $branch->location_status, 'phone' => $business->phone, 'website' => $business->website,
            'branch_phone' => $branch->phone, 'branch_website' => $branch->website,
        ]));
    }

    public function sameSourceBranch(BusinessLocation $branch, array $row, Location $location): bool
    {
        $prior = $this->candidates[$branch->id] ?? null;
        $input = BusinessMatches::input($row, $location);

        return $prior && $input['street'] !== '' && $input['location'] === $prior['location']
            && $input['street'] === $prior['street'] && $input['unit'] === $prior['unit'] && $input['name'] === $prior['name'];
    }

    public function find(array $row, Location $location, ?string $group, array $knownGroups): array
    {
        $input = BusinessMatches::input($row, $location);
        $ids = [];
        foreach ($this->keys($input, [$input['phone']], [$input['website']]) as $key) {
            $ids += $this->keys[$key] ?? [];
        }
        $shared = [];
        foreach ($this->bigrams($input) as $key) {
            foreach ($this->keys[$key] ?? [] as $id => $_) {
                $shared[$id] = ($shared[$id] ?? 0) + 1;
            }
        }
        $length = strlen($input['name']);
        foreach ($shared as $id => $common) {
            $limit = max(1, intdiv(max($length, strlen($this->candidates[$id]['name'])), 5));
            // Each admissible edit can remove at most two input bigrams.
            if ($common >= $length - 1 - 2 * $limit) {
                $ids[$id] = true;
            }
        }
        $matches = [];
        foreach ($ids as $id => $_) {
            $match = BusinessMatches::match($input, $this->candidates[$id]);
            // Explicit source groups were reviewed separately. Exact duplicates
            // still require review, including within an explicit group.
            if ($match && ($match['duplicate'] || $group === null || ! isset($knownGroups[$match['business']]))) {
                $matches[] = $match;
            }
        }
        usort($matches, fn ($a, $b) => ($b['score'] <=> $a['score']) ?: ($a['branch'] <=> $b['branch']));

        return array_slice($matches, 0, 4);
    }

    private function add(array $candidate): void
    {
        $id = $candidate['branch'];
        $this->candidates[$id] = $candidate;
        foreach ([...$this->keys($candidate, $candidate['phones'], $candidate['websites']), ...$this->bigrams($candidate)] as $key) {
            $this->keys[$key][$id] = true;
        }
    }

    private function keys(array $identity, array $phones, array $websites): iterable
    {
        $location = $identity['location'];
        if ($identity['street'] !== '') {
            yield "$location:street:".$identity['street'];
        }
        $name = $identity['name'];
        if ($name !== '') {
            yield "$location:name:$name";
        }
        foreach (array_filter($phones) as $phone) {
            yield 'phone:'.$phone;
        }
        foreach (array_filter($websites) as $website) {
            yield 'website:'.BusinessMatches::websiteHost($website);
        }
    }

    private function bigrams(array $identity): iterable
    {
        $name = $identity['name'];
        if (strlen($name) >= 5) {
            for ($offset = 0; $offset < strlen($name) - 1; $offset++) {
                yield $identity['location'].':gram:'.substr($name, $offset, 2);
            }
        }
    }
}
