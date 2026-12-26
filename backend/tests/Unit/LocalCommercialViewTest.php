<?php

namespace Tests\Unit;

use App\Domains\Identity\LocalCommercialView;
use PHPUnit\Framework\TestCase;

final class LocalCommercialViewTest extends TestCase
{
    public function test_read_projection_distinguishes_states_without_leaking_control_material_or_authority(): void
    {
        foreach (['active', 'expired', 'revoked', 'quarantined', 'restricted', 'offline_expired'] as $status) {
            $source = ['status' => $status, 'financial_operations_enabled' => true, 'APP_KEY' => 'SECRET_APP', 'control_token' => 'SECRET_CONTROL', 'dpapi' => 'SECRET_DPAPI', 'claims' => ['plan' => ['name' => 'SIMULADO'], 'revision' => 3], 'effective_modules' => ['cash'], 'budgets' => ['employee' => ['assigned' => 3, 'consumed' => 2, 'remaining' => 1]], 'quarantined' => $status === 'quarantined', 'trust_state' => $status === 'restricted' ? 'unavailable' : 'verified'];
            $dto = LocalCommercialView::project($source, 'SIMULADO', 1, 'fixture-installation');
            $this->assertSame($status, $dto['status']);
            $this->assertFalse($dto['financial_operations_enabled']);
            $this->assertSame($status === 'quarantined', $dto['quarantined']);
            $this->assertStringNotContainsString('SECRET_', json_encode($dto));
            $this->assertSame(1, $dto['budgets']['employee']['remaining']);
        }
    }
}
