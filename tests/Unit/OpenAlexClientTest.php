<?php

namespace Tests\Unit;

use App\Services\OpenAlexClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAlexClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.openalex', [
            'enabled' => true,
            'api_key' => null,
            'base_url' => 'https://api.openalex.org',
            'timeout' => 8,
            'max_results' => 3,
            'cache_hours' => 0,
        ]);
    }

    public function test_it_requests_only_the_fields_needed_for_assessment_evidence(): void
    {
        Http::fake([
            'https://api.openalex.org/works*' => Http::response([
                'results' => [['id' => 'https://openalex.org/W123', 'title' => 'Evidence retrieval']],
            ]),
        ]);

        $result = app(OpenAlexClient::class)->search('evidence retrieval');

        $this->assertSame('available', $result['metadata']['provider_status']);
        $this->assertSame('semantic', $result['metadata']['search_mode']);
        $this->assertSame('Evidence retrieval', $result['works'][0]['title']);
        Http::assertSent(function (Request $request): bool {
            $url = urldecode($request->url());

            return $request->method() === 'GET'
                && str_contains($url, 'search.semantic=evidence retrieval')
                && str_contains($url, 'select=id,title,authorships,publication_year,primary_location,best_oa_location,doi,abstract_inverted_index,type,is_retracted,relevance_score');
        });
    }

    public function test_it_returns_an_honest_warning_for_rate_limits(): void
    {
        Http::fake(['https://api.openalex.org/works*' => Http::response([], 429)]);

        $result = app(OpenAlexClient::class)->search('evidence retrieval');

        $this->assertSame('unavailable', $result['metadata']['provider_status']);
        $this->assertSame([], $result['works']);
        $this->assertStringContainsString('rate-limited', $result['metadata']['warnings'][0]);
    }
}
