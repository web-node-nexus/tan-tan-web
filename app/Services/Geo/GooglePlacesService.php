<?php

namespace App\Services\Geo;

use App\Models\Area;
use App\Models\City;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class GooglePlacesService
{
    /**
     * @return array<string, mixed>|null
     */
    public function reverse(float $lat, float $lng): ?array
    {
        return $this->reverseGoogle($lat, $lng)
            ?? $this->reverseOsm($lat, $lng)
            ?? $this->nearestArea($lat, $lng);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function suggest(string $query, ?float $lat, ?float $lng): array
    {
        $seen = [];
        $out = [];
        foreach ([...$this->autocomplete($query, $lat, $lng), ...$this->localMatches($query)] as $row) {
            $key = Str::lower($row['name'].'|'.($row['city_name'] ?? ''));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }

        return array_slice($out, 0, 12);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reverseGoogle(float $lat, float $lng): ?array
    {
        $key = $this->key();
        if ($key === null) {
            return null;
        }

        $body = $this->get('https://maps.googleapis.com/maps/api/geocode/json', [
            'latlng' => $lat.','.$lng,
            'key' => $key,
            'language' => 'en',
            'result_type' => 'street_address|route|premise|subpremise|neighborhood|sublocality|sublocality_level_1|sublocality_level_2|postal_code|locality',
        ]);
        $results = is_array($body['results'] ?? null) ? $body['results'] : [];
        if ($results === []) {
            $body = $this->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'latlng' => $lat.','.$lng,
                'key' => $key,
                'language' => 'en',
            ]);
            $results = is_array($body['results'] ?? null) ? $body['results'] : [];
        }
        $result = $this->pickBestResult($results);
        if (! is_array($result)) {
            return null;
        }

        // Enrich neighbourhood / pin from any result — best hit is often city/postal only.
        $result = $this->enrichFromResults($result, $results);

        return $this->storeResult($result, $lat, $lng, keepPin: true);
    }

    /**
     * OpenStreetMap Nominatim — local area / postcode when Google is down or city-only.
     *
     * @return array<string, mixed>|null
     */
    private function reverseOsm(float $lat, float $lng): ?array
    {
        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'ApunMarketplace/1.0 (location reverse)',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'lat' => $lat,
                    'lon' => $lng,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'zoom' => 18,
                ]);
        } catch (Throwable) {
            return null;
        }

        if (! $response->ok()) {
            return null;
        }

        $body = $response->json();
        if (! is_array($body)) {
            return null;
        }

        $address = is_array($body['address'] ?? null) ? $body['address'] : [];
        $areaName = $this->firstString($address, [
            'neighbourhood', 'neighborhood', 'suburb', 'quarter', 'residential',
            'city_district', 'borough', 'hamlet', 'village', 'road',
        ]);
        $cityName = $this->firstString($address, ['city', 'town', 'municipality', 'county']);
        $state = $this->firstString($address, ['state']);
        $postal = $this->firstString($address, ['postcode']);
        $formatted = is_string($body['display_name'] ?? null) ? $body['display_name'] : null;

        $name = $areaName ?: $cityName;
        if ($name === null || $name === '') {
            return null;
        }

        $city = $cityName
            ? City::query()->with('state')->where('is_active', true)->whereRaw('lower(name) = ?', [Str::lower($cityName)])->first()
            : null;

        $area = null;
        if ($areaName && $city) {
            $area = Area::query()->updateOrCreate(
                ['city_id' => $city->id, 'name' => $areaName],
                ['latitude' => $lat, 'longitude' => $lng],
            );
        }

        return $this->payload(
            name: $name,
            lat: $lat,
            lng: $lng,
            city: $city,
            area: $area,
            areaName: $areaName,
            state: $state,
            postalCode: $postal,
            formattedAddress: $formatted,
        );
    }

    /**
     * Prefer a street / neighbourhood hit over a city or state polygon.
     *
     * @param  list<mixed>  $results
     * @return array<string, mixed>|null
     */
    private function pickBestResult(array $results): ?array
    {
        $rank = [
            'street_address' => 1,
            'premise' => 2,
            'subpremise' => 3,
            'route' => 4,
            'neighborhood' => 5,
            'sublocality_level_2' => 6,
            'sublocality_level_1' => 7,
            'sublocality' => 8,
            'postal_code' => 15,
            'locality' => 20,
            'administrative_area_level_2' => 25,
            'administrative_area_level_1' => 30,
        ];
        $best = null;
        $bestScore = PHP_INT_MAX;
        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }
            $types = is_array($result['types'] ?? null) ? $result['types'] : [];
            $score = 50;
            foreach ($types as $type) {
                if (is_string($type) && isset($rank[$type])) {
                    $score = min($score, $rank[$type]);
                }
            }
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $result;
            }
        }

        return $best;
    }

    /**
     * Copy missing neighbourhood / locality / postal fields from sibling geocode hits.
     *
     * @param  array<string, mixed>  $primary
     * @param  list<mixed>  $results
     * @return array<string, mixed>
     */
    private function enrichFromResults(array $primary, array $results): array
    {
        $components = is_array($primary['address_components'] ?? null) ? $primary['address_components'] : [];
        $needArea = $this->component($components, [
            'neighborhood', 'sublocality_level_2', 'sublocality_level_1', 'sublocality', 'premise', 'route',
        ]) === null;

        if (! $needArea) {
            return $primary;
        }

        foreach ($results as $result) {
            if (! is_array($result) || $result === $primary) {
                continue;
            }
            $extra = is_array($result['address_components'] ?? null) ? $result['address_components'] : [];
            $area = $this->component($extra, [
                'neighborhood', 'sublocality_level_2', 'sublocality_level_1', 'sublocality',
            ]);
            if ($area === null) {
                continue;
            }
            $primary['address_components'] = array_values([...$extra, ...$components]);
            if (! is_string($primary['formatted_address'] ?? null) && is_string($result['formatted_address'] ?? null)) {
                $primary['formatted_address'] = $result['formatted_address'];
            }

            return $primary;
        }

        return $primary;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function autocomplete(string $query, ?float $lat, ?float $lng): array
    {
        $key = $this->key();
        if ($key === null || mb_strlen($query) < 2) {
            return [];
        }

        $params = [
            'input' => $query,
            'key' => $key,
            'components' => 'country:in',
            'types' => '(regions)',
            'language' => 'en',
        ];
        if ($lat !== null && $lng !== null) {
            $params['location'] = $lat.','.$lng;
            $params['radius'] = 40000;
        }

        $body = $this->get('https://maps.googleapis.com/maps/api/place/autocomplete/json', $params);
        $predictions = array_slice($body['predictions'] ?? [], 0, 4);
        $rows = [];
        foreach ($predictions as $prediction) {
            $placeId = $prediction['place_id'] ?? null;
            if (! is_string($placeId) || $placeId === '') {
                continue;
            }
            $details = $this->get('https://maps.googleapis.com/maps/api/place/details/json', [
                'place_id' => $placeId,
                'fields' => 'place_id,name,geometry,address_components,formatted_address',
                'key' => $key,
                'language' => 'en',
            ]);
            $result = $details['result'] ?? null;
            if (! is_array($result)) {
                continue;
            }
            $stored = $this->storeResult($result, $lat ?? 0, $lng ?? 0, keepPin: false);
            if ($stored) {
                $rows[] = $stored;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>|null
     */
    private function storeResult(array $result, float $fallbackLat, float $fallbackLng, bool $keepPin = false): ?array
    {
        $components = is_array($result['address_components'] ?? null) ? $result['address_components'] : [];
        [$areaName, $cityName] = $this->mapIndiaAreaAndCity($components);
        $state = $this->component($components, ['administrative_area_level_1']);
        $postal = $this->component($components, ['postal_code']);
        $formatted = is_string($result['formatted_address'] ?? null) ? $result['formatted_address'] : null;

        $name = $areaName
            ?: (is_string($result['name'] ?? null) ? $result['name'] : null)
            ?: $this->component($components, ['political'])
            ?: $cityName;
        if ($name === null || $name === '') {
            return null;
        }

        $placeLat = (float) ($result['geometry']['location']['lat'] ?? $fallbackLat);
        $placeLng = (float) ($result['geometry']['location']['lng'] ?? $fallbackLng);
        if ($placeLat === 0.0 && $placeLng === 0.0) {
            return null;
        }

        $lat = $keepPin ? $fallbackLat : $placeLat;
        $lng = $keepPin ? $fallbackLng : $placeLng;

        $city = $cityName
            ? City::query()->with('state')->where('is_active', true)->whereRaw('lower(name) = ?', [Str::lower($cityName)])->first()
            : null;

        $placeId = is_string($result['place_id'] ?? null) ? $result['place_id'] : null;
        $area = null;
        if ($areaName || $placeId) {
            $area = $placeId
                ? Area::query()->updateOrCreate(
                    ['google_place_id' => $placeId],
                    [
                        'city_id' => $city?->id,
                        'name' => $areaName ?: $name,
                        'latitude' => $placeLat,
                        'longitude' => $placeLng,
                    ],
                )
                : Area::query()->updateOrCreate(
                    ['city_id' => $city?->id, 'name' => $areaName ?: $name],
                    ['latitude' => $placeLat, 'longitude' => $placeLng],
                );
        }

        return $this->payload(
            name: $name,
            lat: $lat,
            lng: $lng,
            city: $city,
            area: $area,
            areaName: $areaName ?: $name,
            state: $state,
            postalCode: $postal,
            formattedAddress: $formatted,
        );
    }

    /**
     * Local area = Google locality (Mandhana). City = district hub (Kanpur Nagar → Kanpur).
     *
     * @param  list<array<string, mixed>>  $components
     * @return array{0: ?string, 1: ?string}
     */
    private function mapIndiaAreaAndCity(array $components): array
    {
        $locality = $this->component($components, ['locality']);
        $district = $this->component($components, ['administrative_area_level_3', 'administrative_area_level_2']);
        $colony = $this->component($components, [
            'neighborhood', 'sublocality_level_1', 'sublocality', 'sublocality_level_2',
        ]);
        $districtCity = $this->normalizeCityCandidate($district);

        if ($districtCity && $locality && Str::lower($locality) !== Str::lower($districtCity)) {
            return [$locality, $districtCity];
        }
        if ($locality) {
            $area = ($colony && Str::lower($colony) !== Str::lower($locality)) ? $colony : null;

            return [$area, $locality];
        }

        return [$colony, $districtCity];
    }

    private function normalizeCityCandidate(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        $cleaned = trim((string) preg_replace(
            '/\s+(Nagar|District|Division|Tehsil|Mandal|Municipal Corporation|Metro)$/i',
            '',
            $name,
        ));

        return $cleaned !== '' ? $cleaned : trim($name);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function localMatches(string $query): array
    {
        return Area::query()
            ->with(['city:id,name,state_id', 'city.state:id,name'])
            ->where('name', 'like', $query.'%')
            ->orderBy('name')
            ->limit(8)
            ->get()
            ->map(fn (Area $area): array => $this->payload(
                name: $area->name,
                lat: (float) $area->latitude,
                lng: (float) $area->longitude,
                city: $area->city,
                area: $area,
                areaName: $area->name,
            ))
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function nearestArea(float $lat, float $lng): ?array
    {
        $area = Area::query()
            ->with(['city:id,name,state_id', 'city.state:id,name'])
            ->whereBetween('latitude', [$lat - 0.08, $lat + 0.08])
            ->whereBetween('longitude', [$lng - 0.08, $lng + 0.08])
            ->get()
            ->sortBy(fn (Area $row): float => (($row->latitude - $lat) ** 2) + (($row->longitude - $lng) ** 2))
            ->first();

        if (! $area) {
            $city = City::query()
                ->with('state')
                ->where('is_active', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get()
                ->sortBy(fn (City $row): float => (((float) $row->latitude - $lat) ** 2) + (((float) $row->longitude - $lng) ** 2))
                ->first();
            if (! $city || $this->km($lat, $lng, (float) $city->latitude, (float) $city->longitude) > 25) {
                return null;
            }

            return $this->payload(
                name: $city->name,
                lat: $lat,
                lng: $lng,
                city: $city,
                area: null,
                areaName: null,
            );
        }

        $km = $this->km($lat, $lng, (float) $area->latitude, (float) $area->longitude);
        if ($km > 8) {
            return null;
        }

        return $this->payload(
            name: $area->name,
            lat: $lat,
            lng: $lng,
            city: $area->city,
            area: $area,
            areaName: $area->name,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @param  list<string>  $types
     */
    private function component(array $components, array $types): ?string
    {
        foreach ($components as $component) {
            $componentTypes = $component['types'] ?? [];
            if (! is_array($componentTypes)) {
                continue;
            }
            foreach ($types as $type) {
                if (in_array($type, $componentTypes, true) && is_string($component['long_name'] ?? null)) {
                    return $component['long_name'];
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  list<string>  $keys
     */
    private function firstString(array $address, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $address[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(
        string $name,
        float $lat,
        float $lng,
        ?City $city,
        ?Area $area,
        ?string $areaName = null,
        ?string $state = null,
        ?string $postalCode = null,
        ?string $formattedAddress = null,
    ): array {
        $city?->loadMissing('state');
        $cityName = $city?->name;
        $stateName = $state ?: $city?->state?->name;
        $local = $areaName;
        if ($local === null || $local === '') {
            $local = $area?->name;
        }
        if ($local !== null && $cityName !== null && Str::lower($local) === Str::lower($cityName)) {
            $local = null;
        }

        $label = $this->buildLabel($local ?: $name, $cityName, $stateName, $postalCode, $formattedAddress);

        return [
            'area_id' => $area?->id,
            'name' => $local ?: $name,
            'area_name' => $local,
            'city_id' => $city?->id,
            'city_name' => $cityName,
            'state' => $stateName,
            'postal_code' => $postalCode,
            'formatted_address' => $formattedAddress,
            'latitude' => $lat,
            'longitude' => $lng,
            'label' => $label,
        ];
    }

    private function buildLabel(
        ?string $area,
        ?string $city,
        ?string $state,
        ?string $postal,
        ?string $formatted,
    ): string {
        $parts = [];
        foreach ([$area, $city, $state] as $part) {
            if (! is_string($part) || trim($part) === '') {
                continue;
            }
            $part = trim($part);
            $exists = false;
            foreach ($parts as $existing) {
                if (Str::lower($existing) === Str::lower($part)) {
                    $exists = true;
                    break;
                }
            }
            if (! $exists) {
                $parts[] = $part;
            }
        }
        $label = implode(', ', $parts);
        if (is_string($postal) && trim($postal) !== '') {
            $label = $label !== '' ? $label.' '.trim($postal) : trim($postal);
        }
        if ($label !== '') {
            return $label;
        }
        if (is_string($formatted) && trim($formatted) !== '') {
            return trim($formatted);
        }

        return $area ?: ($city ?: 'Location');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $url, array $query): array
    {
        try {
            $response = Http::timeout(8)->acceptJson()->get($url, $query);
        } catch (Throwable) {
            return [];
        }

        if (! $response->ok()) {
            return [];
        }

        $body = $response->json();
        if (! is_array($body)) {
            return [];
        }

        $status = $body['status'] ?? 'OK';
        if (! in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
            return [];
        }

        return $body;
    }

    private function key(): ?string
    {
        $key = trim((string) config('services.google.maps_key'));

        return $key !== '' ? $key : null;
    }

    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earth * (2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
