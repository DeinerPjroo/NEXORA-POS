<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_subscription_graces', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('cloud_subscription_id');
            $t->foreign(['tenant_id', 'cloud_subscription_id'], 'cloud_sub_grace_root_fk')->references(['tenant_id', 'id'])->on('cloud_subscriptions')->restrictOnDelete();
            $t->unsignedBigInteger('source_event_id');
            $t->foreign(['tenant_id', 'source_event_id'], 'cloud_sub_grace_period_fk')->references(['tenant_id', 'id'])->on('cloud_subscription_events')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->unsignedInteger('schema_version');
            $t->unsignedInteger('granted_days');
            $t->string('timezone', 64);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('reason', 500);
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->unique(['cloud_subscription_id', 'revision'], 'cloud_sub_grace_revision_unique');
            $t->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_subscription_graces');
    }
};
