<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_websites', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedInteger('revision')->default(0);
            $t->json('draft');
            $t->json('published')->nullable();
            $t->unsignedInteger('published_revision')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('cloud_leads', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->char('request_hash', 64);
            $t->char('fingerprint', 64)->unique();
            $t->char('challenge_hash', 64)->unique();
            $t->text('contact');
            $t->string('business_type', 40);
            $t->unsignedInteger('branches');
            $t->json('plan')->nullable();
            $t->char('policy_hash', 64);
            $t->string('status', 20)->default('new')->index();
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('converted_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $t->timestamp('consented_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar publicaciones, prospectos y consentimientos.');
    }
};
