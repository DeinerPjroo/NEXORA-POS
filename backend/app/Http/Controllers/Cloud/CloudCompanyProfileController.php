<?php

namespace App\Http\Controllers\Cloud;

use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class CloudCompanyProfileController extends Controller
{
    public const FIELDS = ['legal_name', 'tax_id_type', 'tax_identifier', 'contact_name', 'contact_email', 'contact_phone', 'address', 'city', 'primary_admin_id'];

    public static function profile(int $tenant): array
    {
        $row = DB::table('cloud_company_profiles')->where('tenant_id', $tenant)->first();

        return [...array_fill_keys(self::FIELDS, null), ...($row ? array_intersect_key((array) $row, array_flip(self::FIELDS)) : []), 'revision' => $row?->revision ?? 0];
    }

    public function update(Request $request, string $company)
    {
        $rules = ['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'primary_admin_id' => ['present', 'nullable', 'integer', 'min:1']];
        foreach (['legal_name' => 190, 'tax_id_type' => 30, 'tax_identifier' => 50, 'contact_name' => 100, 'contact_email' => 190, 'contact_phone' => 30, 'address' => 255, 'city' => 100] as $field => $length) {
            $rules[$field] = ['present', 'nullable', 'string', 'max:'.$length];
        }
        $rules['contact_email'][] = 'email';
        $data = $request->validate($rules);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.companies.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.company.profile')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'La operacion ya existe con otros datos.');

                return ['data' => ['id' => $tenant->id]];
            }
            $before = self::profile($tenant->id);
            abort_unless($before['revision'] === (int) $data['revision'], 409, 'El perfil cambio. Actualiza el detalle antes de editar.');
            if ($data['primary_admin_id'] !== null) {
                $admin = User::where('tenant_id', $tenant->id)->whereKey($data['primary_admin_id'])->where('is_active', true)->whereHas('role', fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('is_owner', true))->first();
                abort_unless($admin, 422, 'Selecciona un propietario activo de esta empresa. No se modificaron sus accesos.');
            }
            $after = [...array_intersect_key($data, array_flip(self::FIELDS)), 'revision' => $before['revision'] + 1];
            DB::table('cloud_company_profiles')->updateOrInsert(['tenant_id' => $tenant->id], [...$after, 'cloud_user_id' => $actor->id, 'updated_at' => now()]);
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.profile', 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'reason' => $data['reason'], 'before' => $before, 'after' => $after], 'created_at' => now()]);

            return ['data' => ['id' => $tenant->id]];
        });
    }
}
