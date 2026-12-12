<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PaymentInstrument extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['bank_qr_evidence_id' => 'integer', 'branch_ids' => 'array', 'details' => 'encrypted:array', 'is_active' => 'boolean', 'revision' => 'integer', 'settlement_receiver_id' => 'integer'];
    }

    public function permitsBranch(int $id): bool
    {
        return $this->branch_ids === null || in_array($id, $this->branch_ids, true);
    }

    public function summary(): array
    {
        $d = $this->details;

        return ['has_bank_qr' => $this->bank_qr_evidence_id !== null, ...$this->only('id', 'kind', 'code', 'name', 'currency', 'revision', 'is_active'), 'institution' => $d['institution'] ?? null, 'provider' => $d['provider'] ?? null, 'identifier_hint' => isset($d['identifier']) ? '***'.mb_substr($d['identifier'], -4) : null, 'device_identifier' => $d['device_identifier'] ?? null];
    }
}
