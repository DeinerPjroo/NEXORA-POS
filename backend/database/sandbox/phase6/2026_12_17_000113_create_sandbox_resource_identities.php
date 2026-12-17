<?php

use App\Domains\Development\IdentitySandbox\SandboxGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        SandboxGuard::check();
        Schema::create('identity_installations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->char('uuid', 36)->charset('ascii')->collation('ascii_bin')->unique();
            $t->char('dataset_uuid', 36)->charset('ascii')->collation('ascii_bin');
            $t->string('kind', 20);
            $t->string('state', 20)->default('sandbox_only');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'id']);
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });
        Schema::create('identity_resources', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('resource_type', 40)->charset('ascii')->collation('ascii_bin');
            $t->char('uuid', 36)->charset('ascii')->collation('ascii_bin')->unique();
            $t->unsignedBigInteger('origin_installation_id');
            $t->string('authority', 20);
            $t->unsignedBigInteger('observed_revision')->nullable();
            $t->boolean('reused_uuid');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'resource_type', 'uuid'], 'identity_resource_context');
            $t->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'origin_installation_id'])->references(['tenant_id', 'id'])->on('identity_installations')->restrictOnDelete();
        });
        Schema::create('identity_origins', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('installation_id');
            $t->string('resource_type', 40)->charset('ascii')->collation('ascii_bin');
            $t->unsignedBigInteger('local_id');
            $t->char('resource_uuid', 36)->charset('ascii')->collation('ascii_bin');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'installation_id', 'resource_type', 'local_id'], 'identity_origin_local');
            $t->unique(['tenant_id', 'installation_id', 'resource_type', 'resource_uuid'], 'identity_origin_global');
            $t->foreign(['tenant_id', 'installation_id'])->references(['tenant_id', 'id'])->on('identity_installations')->restrictOnDelete();
            $t->foreign(['tenant_id', 'resource_type', 'resource_uuid'])->references(['tenant_id', 'resource_type', 'uuid'])->on('identity_resources')->restrictOnDelete();
        });
        Schema::create('identity_assignment_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('installation_id');
            $t->unsignedBigInteger('actor_id');
            $t->char('event_uuid', 36)->charset('ascii')->collation('ascii_bin')->unique();
            $t->char('batch_uuid', 36)->charset('ascii')->collation('ascii_bin');
            $t->string('resource_type', 40);
            $t->unsignedBigInteger('local_id');
            $t->char('resource_uuid', 36)->charset('ascii')->collation('ascii_bin');
            $t->string('action', 24);
            $t->timestamp('created_at');
            $t->foreign(['tenant_id', 'installation_id'])->references(['tenant_id', 'id'])->on('identity_installations')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->index(['tenant_id', 'batch_uuid', 'id'], 'identity_assignment_batch');
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar mapas y evidencia; rollback destructivo no autorizado.');
    }
};
