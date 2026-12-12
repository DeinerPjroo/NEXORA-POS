<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_license_exceptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('cloud_subscription_id');
            $t->foreign(['tenant_id', 'cloud_subscription_id'], 'cloud_exception_root_fk')->references(['tenant_id', 'id'])->on('cloud_subscriptions')->restrictOnDelete();
            $t->unsignedBigInteger('source_event_id');
            $t->foreign(['tenant_id', 'source_event_id'], 'cloud_exception_period_fk')->references(['tenant_id', 'id'])->on('cloud_subscription_events')->restrictOnDelete();
            $t->unsignedBigInteger('previous_id')->nullable();
            $t->unsignedInteger('revision');
            $t->unsignedInteger('schema_version');
            $t->string('action', 15);
            $t->string('resource', 80);
            $t->string('resource_label', 120);
            $t->json('value')->nullable();
            $t->string('timezone', 64);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('reason', 500);
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->unique(['cloud_subscription_id', 'revision'], 'cloud_exception_revision_unique');
            $t->unique(['tenant_id', 'cloud_subscription_id', 'id'], 'cloud_exception_identity_unique');
            $t->foreign(['tenant_id', 'cloud_subscription_id', 'previous_id'], 'cloud_exception_previous_fk')->references(['tenant_id', 'cloud_subscription_id', 'id'])->on('cloud_license_exceptions')->restrictOnDelete();
            $t->index(['tenant_id', 'source_event_id', 'resource'], 'cloud_exception_resource_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_license_exceptions');
    }
};
