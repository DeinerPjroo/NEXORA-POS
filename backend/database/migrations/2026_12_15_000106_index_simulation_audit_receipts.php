<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $expression = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? "json_unquote(json_extract(metadata, '$.step_key'))" : "json_extract(metadata, '$.step_key')";
        Schema::table('audit_logs', function (Blueprint $table) use ($expression) {
            $table->string('simulation_step_key', 36)->nullable()->virtualAs($expression);
            $table->unique(['tenant_id', 'simulation_step_key'], 'audit_simulation_receipt_unique');
            $table->index(['tenant_id', 'action'], 'audit_tenant_action_index');
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar proyeccion e indice de recibos; revertir codigo sin eliminar trazabilidad.');
    }
};
