<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email', 254)->unique();
            $t->string('password');
            $t->string('role', 30);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('auth_version')->default(1);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('cloud_sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->constrained('cloud_users')->restrictOnDelete();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
            $t->index('user_id');
        });
        Schema::create('cloud_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cloud_user_id')->nullable()->constrained('cloud_users')->restrictOnDelete();
            $t->string('action', 80);
            $t->json('context');
            $t->timestamp('created_at');
            $t->index(['cloud_user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_audit_logs');
        Schema::dropIfExists('cloud_sessions');
        Schema::dropIfExists('cloud_users');
    }
};
