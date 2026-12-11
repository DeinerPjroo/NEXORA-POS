<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_company_profiles', function (Blueprint $t) {
            $t->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            foreach (['legal_name' => 190, 'tax_id_type' => 30, 'tax_identifier' => 50, 'contact_name' => 100, 'contact_email' => 190, 'contact_phone' => 30, 'address' => 255, 'city' => 100] as $field => $length) {
                $t->string($field, $length)->nullable();
            }
            $t->unsignedBigInteger('primary_admin_id')->nullable();
            $t->foreign(['tenant_id', 'primary_admin_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->foreignId('cloud_user_id')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_company_profiles');
    }
};
