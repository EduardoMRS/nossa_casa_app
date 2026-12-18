<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AddressGeocoder
{
    /**
     * @param  array{country?: string|null, state?: string|null, city?: string|null, neighborhood?: string|null, street?: string|null, number?: string|null, complement?: string|null, zipcode?: string|null}  $address
     * @return array{latitude: float, longitude: float}|null
     */
    public function coordinates(array $address): ?array
    {
        $queries = $this->candidateQueries($address);

        if (! config('services.geocoding.enabled') || $queries === []) {
            return null;
        }

        foreach ($queries as $query) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => (string) config('services.geocoding.user_agent'),
                ])
                    ->timeout(5)
                    ->connectTimeout(3)
                    ->get((string) config('services.geocoding.url'), [
                        'q' => $query,
                        'format' => 'jsonv2',
                        'limit' => 1,
                        'addressdetails' => 0,
                    ]);

                if (! $response->successful()) {
                    continue;
                }

                $result = $response->json('0');
                $latitude = is_array($result) ? filter_var($result['lat'] ?? null, FILTER_VALIDATE_FLOAT) : false;
                $longitude = is_array($result) ? filter_var($result['lon'] ?? null, FILTER_VALIDATE_FLOAT) : false;

                if ($latitude !== false && $longitude !== false) {
                    return ['latitude' => (float) $latitude, 'longitude' => (float) $longitude];
                }
            } catch (\Throwable $exception) {
                Log::warning('Address geocoding failed.', ['exception' => $exception]);

                return null;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string|null>  $address
     * @return list<string>
     */
    private function candidateQueries(array $address): array
    {
        $candidates = [
            [
                $address['street'] ?? null,
                $address['number'] ?? null,
                $address['neighborhood'] ?? null,
                $address['city'] ?? null,
                $address['state'] ?? null,
                $address['zipcode'] ?? null,
                $address['country'] ?? null,
            ],
            [
                $address['street'] ?? null,
                $address['city'] ?? null,
                $address['state'] ?? null,
                $address['country'] ?? null,
            ],
            [
                $address['city'] ?? null,
                $address['state'] ?? null,
                $address['country'] ?? null,
            ],
        ];

        return collect($candidates)
            ->map(fn (array $parts): string => collect($parts)
                ->filter(fn (?string $value): bool => filled($value))
                ->implode(', '))
            ->filter(fn (string $query): bool => $query !== '')
            ->unique()
            ->values()
            ->all();
    }
}
