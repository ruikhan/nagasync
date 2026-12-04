<?php

namespace Tests\Feature;

use App\Models\DocumentRequirement;
use App\Models\MarketPrice;
use App\Services\Analytics\MarketAnalytics;
use App\Services\RequestFormData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerformanceAndLoadBalancerTest extends TestCase
{
    public function test_health_endpoint_reports_database_and_cache_readiness(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'checks' => [
                    'database' => true,
                    'cache'    => true,
                ],
            ]);
    }

    public function test_market_analytics_fails_over_across_load_balanced_nodes(): void
    {
        MarketAnalytics::forget();
        config()->set('nagasync.analytics.urls', ['http://node1.test:8001', 'http://node2.test:8001']);
        config()->set('nagasync.analytics.key', 'test-key');

        MarketPrice::create([
            'commodity'   => 'Rice (Regular)',
            'unit'        => 'kg',
            'price'       => 4800,
            'srp'         => 5000,
            'recorded_on' => now()->toDateString(),
        ]);

        Http::fake([
            'http://node1.test:8001/*' => Http::response(['error' => 'overloaded'], 503),
            'http://node2.test:8001/*' => Http::response([
                'status' => 'success',
                'data'   => [['commodity' => 'Rice (Regular)', 'unit' => 'kg', 'status' => 'stable']],
            ], 200),
        ]);

        $result = app(MarketAnalytics::class)->trends();

        $this->assertTrue($result['available']);
        $this->assertCount(1, $result['data']);
        Http::assertSentCount(2);
    }

    public function test_document_requirements_cache_refreshes_on_model_update(): void
    {
        Cache::forget(DocumentRequirement::CACHE_KEY);
        $citizen = $this->userWithRole('citizen');
        $form = app(RequestFormData::class);

        $req = DocumentRequirement::create([
            'document_type' => 'Barangay Clearance',
            'name'          => 'Valid Government ID',
            'kind'          => DocumentRequirement::KIND_UPLOAD,
            'is_required'   => true,
            'is_active'     => true,
            'sort_order'    => 1,
        ]);

        $first = $form->for($citizen);
        $this->assertTrue(Cache::has(DocumentRequirement::CACHE_KEY));
        $this->assertCount(1, $first['requirements']['Barangay Clearance']);

        $req->update(['name' => 'Updated Government ID']);
        $this->assertFalse(Cache::has(DocumentRequirement::CACHE_KEY));

        $second = $form->for($citizen);
        $this->assertSame('Updated Government ID', $second['requirements']['Barangay Clearance'][0]['name']);
    }
}
