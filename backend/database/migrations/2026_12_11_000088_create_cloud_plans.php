<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_plans', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->unsignedInteger('revision');
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('cloud_plan_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cloud_plan_id')->constrained('cloud_plans')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->unsignedInteger('schema_version');
            $t->json('conditions');
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->string('reason', 500);
            $t->timestamp('created_at');
            $t->unique(['cloud_plan_id', 'revision']);
            $t->unique(['cloud_plan_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_plan_versions');
        Schema::dropIfExists('cloud_plans');
    }
};
