<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_captures', fn (Blueprint $table) => $table->string('channel', 20)->default('operator'));
        Schema::create('payment_capture_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->uuid('public_id')->unique();
            foreach (['capture_id' => 'payment_captures', 'branch_id' => 'branches'] as $key => $target) {
                $table->unsignedBigInteger($key);
                $table->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
            }
            $table->char('secret_hash', 64);
            $table->text('secret'); // Encrypted; permits exact replay of the authorized QR issuance.
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->uuid('upload_key')->nullable();
            $table->char('file_sha256', 64)->nullable();
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->foreign(['tenant_id', 'evidence_id'])->references(['tenant_id', 'id'])->on('payment_evidence')->restrictOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'capture_id']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar autorizaciones y trazabilidad de Capture.');
    }
};
