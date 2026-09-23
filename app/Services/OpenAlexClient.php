<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenAlexClient
{
    /**
     * @return array{works: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function search(string $query): array
    {
        $query = trim($query);
        if ($query === '' || ! config('services.openalex.enabled')) {
            return $this->unavailable('Academic search is disabled or no technical search query was available.');
        }

        $cacheHours = max(0, (int) config('services.openalex.cache_hours', 24));
        $cacheKey = 'assessment-openalex:'.hash('sha256', $query);
        if ($cacheHours > 0 && Cache::has($cacheKey)) {
            $result = Cache::get($cacheKey);

            if (is_array($result)) {
                $result['metadata']['cache_used'] = true;

                return $result;
            }
        }

        $result = $this->request($query);
        if ($cacheHours > 0 && $result['metadata']['provider_status'] === 'available') {
            Cache::put($cacheKey, $result, now()->addHours($cacheHours));
        }

        return $result;
    }

    /**
     * @return array{works: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    private function request(string $query): array
    {
        $baseUrl = rtrim((string) config('services.openalex.base_url'), '/');
        if (! str_starts_with($baseUrl, 'https://')) {
            return $this->unavailable('Academic search is unavailable because its provider URL is not an approved HTTPS endpoint.');
        }

        $parameters = [
            'search' => $query,
            // Four queries at 25 results each provide at most 100 candidates
            // for one assessment, well within OpenAlex's 100-result page limit.
            'per_page' => min(25, max(1, (int) config('services.openalex.max_results', 25))),
            'select' => 'id,title,authorships,publication_year,primary_location,doi,abstract_inverted_index,type,is_retracted',
        ];
        $apiKey = config('services.openalex.api_key');
        if (is_string($apiKey) && $apiKey !== '') {
            $parameters['api_key'] = $apiKey;
        }

        try {
            $response = Http::acceptJson()
                ->timeout(max(1, (int) config('services.openalex.timeout', 8)))
                ->retry(2, fn (int $attempt): int => 100 * (2 ** ($attempt - 1)), throw: false)
                ->get($baseUrl.'/works', $parameters);
        } catch (ConnectionException) {
            return $this->unavailable('Academic search could not be reached; the assessment will use available local evidence.');
        } catch (Throwable) {
            return $this->unavailable('Academic search could not be completed; the assessment will use available local evidence.');
        }

        if (! $response->successful()) {
            return $this->unavailable($response->status() === 429
                ? 'Academic search is temporarily rate-limited; the assessment will use available local evidence.'
                : 'Academic search could not be completed; the assessment will use available local evidence.');
        }

        $payload = $response->json();
        $works = is_array($payload['results'] ?? null) ? $payload['results'] : [];

        return [
            'works' => $works,
            'metadata' => [
                'provider' => 'openalex',
                'provider_status' => 'available',
                'query' => $query,
                'retrieved_at' => now()->toIso8601String(),
                'candidate_count' => count($works),
                'cache_used' => false,
                'warnings' => [],
            ],
        ];
    }

    /**
     * @return array{works: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    private function unavailable(string $warning): array
    {
        return [
            'works' => [],
            'metadata' => [
                'provider' => 'openalex',
                'provider_status' => 'unavailable',
                'candidate_count' => 0,
                'cache_used' => false,
                'warnings' => [$warning],
            ],
        ];
    }
}
