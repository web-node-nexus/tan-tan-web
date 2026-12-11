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
        $fromGoogle = $this->reverseGoogle($lat, $lng);

        return $fromGoogle ?? $this->nearestArea($lat, $lng);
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
            'result_type' => 'street_address|route|premise|subpremise|neighborhood|sublocality|sublocality_level_1|locality',
        ]);
        $results = is_array($body['results'] ?? null) ? $body['results'] : [];
        // Empty when result_type filtered everything — retry without the filter.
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

        // Keep the caller's GPS pin — Google's geometry is the area centroid and feels "wrong".
        return $this->storeResult($result, $lat, $lng, keepPin: true);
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
            'sublocality_level_1' => 6,
            'sublocality' => 7,
            'locality' => 8,
            'administrative_area_level_2' => 9,
            'administrative_area_level_1' => 10,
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
                'fields' => 'place_id,name,geometry,address_components',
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
        $neighbourhood = $this->component($components, ['neighborhood', 'sublocality_level_1', 'sublocality', 'route', 'premise']);
        $cityName = $this->component($components, ['locality', 'administrative_area_level_2']);
        $name = $neighbourhood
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

        // Reverse-GPS: pin stays on the user. Suggest/autocomplete: pin is the place itself.
        $lat = $keepPin ? $fallbackLat : $placeLat;
        $lng = $keepPin ? $fallbackLng : $placeLng;

        $city = $cityName
            ? City::query()->where('is_active', true)->whereRaw('lower(name) = ?', [Str::lower($cityName)])->first()
            : null;

        $placeId = is_string($result['place_id'] ?? null) ? $result['place_id'] : null;
        $area = null;
        if ($neighbourhood || $placeId) {
            $area = $placeId
                ? Area::query()->updateOrCreate(
                    ['google_place_id' => $placeId],
                    [
                        'city_id' => $city?->id,
                        'name' => $name,
                        'latitude' => $placeLat,
                        'longitude' => $placeLng,
                    ],
                )
                : Area::query()->updateOrCreate(
                    ['city_id' => $city?->id, 'name' => $name],
                    ['latitude' => $placeLat, 'longitude' => $placeLng],
                );
        }

        return $this->payload($name, $lat, $lng, $city, $area);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function localMatches(string $query): array
    {
        return Area::query()
            ->with('city:id,name')
            ->where('name', 'like', $query.'%')
            ->orderBy('name')
            ->limit(8)
            ->get()
            ->map(fn (Area $area): array => $this->payload($area->name, (float) $area->latitude, (float) $area->longitude, $area->city, $area))
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function nearestArea(float $lat, float $lng): ?array
    {
        // ~8 km box — previously ±0.45° (~50 km) snapped people to the wrong city area.
        $area = Area::query()
            ->with('city:id,name')
            ->whereBetween('latitude', [$lat - 0.08, $lat + 0.08])
            ->whereBetween('longitude', [$lng - 0.08, $lng + 0.08])
            ->get()
            ->sortBy(fn (Area $row): float => (($row->latitude - $lat) ** 2) + (($row->longitude - $lng) ** 2))
            ->first();

        if (! $area) {
            $city = City::query()
                ->where('is_active', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get()
                ->sortBy(fn (City $row): float => (((float) $row->latitude - $lat) ** 2) + (((float) $row->longitude - $lng) ** 2))
                ->first();
            if (! $city || $this->km($lat, $lng, (float) $city->latitude, (float) $city->longitude) > 25) {
                return null;
            }

            return $this->payload($city->name, $lat, $lng, $city, null);
        }

        $km = $this->km($lat, $lng, (float) $area->latitude, (float) $area->longitude);
        if ($km > 8) {
            return null;
        }

        // Keep the user's pin; only borrow the area/city label.
        return $this->payload($area->name, $lat, $lng, $area->city, $area);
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
     * @return array<string, mixed>
     */
    private function payload(string $name, float $lat, float $lng, ?City $city, ?Area $area): array
    {
        $cityName = $city?->name;
        $label = $cityName && ! Str::contains(Str::lower($name), Str::lower($cityName))
            ? $name.', '.$cityName
            : $name;

        return [
            'area_id' => $area?->id,
            'name' => $name,
            'city_id' => $city?->id,
            'city_name' => $cityName,
            'latitude' => $lat,
            'longitude' => $lng,
            'label' => $label,
        ];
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
