<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_v1_health_endpoint_returns_ok_with_utc_timezone(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.timezone', 'UTC')
            ->assertJsonStructure([
                'success',
                'data' => ['status', 'checks' => ['database', 'storage'], 'version', 'timezone', 'timestamp_utc'],
                'meta' => ['request_id'],
            ]);
    }
}
