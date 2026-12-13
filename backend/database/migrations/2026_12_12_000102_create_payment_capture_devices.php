<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payment_capture_devices', 'payment_capture_pairings'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
                $table->unique(['tenant_id', 'id']);
                $table->uuid('public_id')->unique();
                foreach (['branch_id' => 'branches', 'cash_session_id' => 'cash_sessions', 'created_by' => 'users'] as $column => $target) {
                    $table->unsignedBigInteger($column);
                    $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
                }
                $table->char('currency', 3);
                $table->unsignedInteger('actor_mfa_version');
                $table->string('session_fingerprint', 64)->nullable();
                $table->char('secret_hash', 64);
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                if ($name === 'payment_capture_devices') {
                    $table->string('name', 60);
                } else {
                    $table->text('secret'); // Encrypted pairing QR secret.
                    $table->unsignedInteger('lease_minutes');
                    $table->json('commercial_context');
                    $table->uuid('pair_key')->nullable();
                    $table->string('device_name', 60)->nullable();
                    $table->unsignedBigInteger('device_id')->nullable();
                    $table->text('device_secret')->nullable(); // Encrypted; exact lost-response recovery only.
                    $table->timestamp('consumed_at')->nullable();
                }
                $table->timestamps();
                $table->index(['tenant_id', 'cash_session_id']);
            });
        }
        Schema::table('payment_capture_pairings', fn (Blueprint $table) => $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('payment_capture_devices')->restrictOnDelete());
        Schema::table('payment_captures', function (Blueprint $table) {
            $table->unsignedBigInteger('capture_device_id')->nullable();
            $table->foreign(['tenant_id', 'capture_device_id'])->references(['tenant_id', 'id'])->on('payment_capture_devices')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar trazabilidad de telefonos y capturas.');
    }
};
