<?php

namespace Tests\Feature;

use Tests\TestCase;

class BackendDevelopmentIdentityTest extends TestCase
{
    public function test_local_identity_contains_only_project_fingerprint_and_no_credentials(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $response = $this->getJson('/__nexora_backend')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['application', 'kind', 'workspace'], array_keys($response->json()));
        $response->assertJsonPath('application', 'nexora-pos')->assertJsonPath('kind', 'laravel-development');
        $this->assertSame(hash('sha256', strtolower(str_replace('\\', '/', realpath(base_path())))), $response->json('workspace'));
    }

    public function test_identity_is_unavailable_outside_local_development(): void
    {
        foreach (['testing', 'production'] as $environment) {
            $this->app->detectEnvironment(fn () => $environment);
            $this->getJson('/__nexora_backend')->assertNotFound();
        }
    }
}
