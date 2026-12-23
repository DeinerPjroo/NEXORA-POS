<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cloud_users', function (Blueprint $t) {
            $t->text('mfa_secret')->nullable();
            $t->text('mfa_pending_secret')->nullable();
            $t->uuid('mfa_pending_id')->nullable();
            $t->timestamp('mfa_pending_expires_at')->nullable();
            $t->timestamp('mfa_enabled_at')->nullable();
            $t->text('mfa_recovery_hashes')->nullable();
            $t->unsignedBigInteger('mfa_last_step')->nullable();
            $t->unsignedInteger('mfa_revision')->default(1);
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve Cloud security credentials and audit; rollback code only.');
    }
};
