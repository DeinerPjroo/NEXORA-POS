<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_company_access', function (Blueprint $t) {
            $t->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $t->string('state', 20);
            $t->unsignedInteger('revision');
            $t->foreignId('cloud_user_id')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_company_access');
    }
};
