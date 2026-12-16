<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_reads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('ticket_id');
            $t->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('support_tickets')->restrictOnDelete();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->foreign(['tenant_id', 'user_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->foreignId('cloud_user_id')->nullable()->constrained('cloud_users')->restrictOnDelete();
            $t->unsignedBigInteger('last_event_id');
            $t->foreign(['tenant_id', 'ticket_id', 'last_event_id'], 'support_read_event_fk')->references(['tenant_id', 'ticket_id', 'id'])->on('support_events')->restrictOnDelete();
            $t->unique(['ticket_id', 'user_id']);
            $t->unique(['ticket_id', 'cloud_user_id']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar los marcadores de lectura de soporte.');
    }
};
