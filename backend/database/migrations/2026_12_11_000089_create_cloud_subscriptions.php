<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'id']);
        });
        Schema::create('cloud_subscription_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('cloud_subscription_id');
            $t->foreign(['tenant_id', 'cloud_subscription_id'], 'cloud_sub_event_subscription_fk')->references(['tenant_id', 'id'])->on('cloud_subscriptions')->restrictOnDelete();
            $t->unsignedBigInteger('cloud_plan_id');
            $t->unsignedBigInteger('cloud_plan_version_id');
            $t->foreign(['cloud_plan_id', 'cloud_plan_version_id'], 'cloud_sub_event_plan_version_fk')->references(['cloud_plan_id', 'id'])->on('cloud_plan_versions')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->unsignedInteger('schema_version');
            $t->string('kind', 30);
            $t->string('cycle', 12);
            $t->string('company_name', 120);
            $t->string('currency', 3);
            $t->decimal('amount', 19, 2);
            $t->string('timezone', 64);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->json('conditions');
            $t->string('reason', 500);
            $t->text('observations')->nullable();
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->unique(['cloud_subscription_id', 'revision'], 'cloud_sub_event_revision_unique');
            $t->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_subscription_events');
        Schema::dropIfExists('cloud_subscriptions');
    }
};
