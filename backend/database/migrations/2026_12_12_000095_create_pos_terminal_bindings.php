<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_terminals', function (Blueprint $t) {
            $t->unique(['tenant_id', 'branch_id', 'id'], 'pos_terminal_branch_identity');
        });
        Schema::create('pos_terminal_bindings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('pos_terminal_id');
            $t->foreign(['tenant_id', 'branch_id', 'pos_terminal_id'], 'pos_binding_terminal_fk')->references(['tenant_id', 'branch_id', 'id'])->on('pos_terminals')->restrictOnDelete();
            $t->uuid('public_id')->unique();
            $t->unsignedInteger('revision');
            $t->string('kind', 12);
            $t->string('credential_hash', 64)->nullable();
            $t->dateTime('expires_at')->nullable();
            $t->string('reason', 300);
            $t->unsignedBigInteger('created_by');
            $t->foreign(['tenant_id', 'created_by'], 'pos_binding_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->unique(['pos_terminal_id', 'revision'], 'pos_binding_revision_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_terminal_bindings');
        Schema::table('pos_terminals', fn (Blueprint $t) => $t->dropUnique('pos_terminal_branch_identity'));
    }
};
