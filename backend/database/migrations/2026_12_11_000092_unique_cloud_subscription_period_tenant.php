<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // id is already globally unique; this explicit pair also supports SQLite FKs.
        Schema::table('cloud_subscription_events', function (Blueprint $t) {
            $t->unique(['tenant_id', 'id'], 'cloud_sub_period_tenant_unique');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('cloud_subscription_graces')) {
            throw new LogicException('No se puede retirar el indice que protege la FK de gracias.');
        }
        Schema::table('cloud_subscription_events', function (Blueprint $t) {
            $t->dropUnique('cloud_sub_period_tenant_unique');
        });
    }
};
