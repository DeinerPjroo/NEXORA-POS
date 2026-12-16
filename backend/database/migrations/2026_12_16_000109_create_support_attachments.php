<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_events', fn (Blueprint $t) => $t->unique(['tenant_id', 'ticket_id', 'id'], 'support_event_attachment_scope'));
        Schema::create('support_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('ticket_id');
            $t->unsignedBigInteger('event_id')->unique();
            $t->foreign(['tenant_id', 'ticket_id', 'event_id'], 'support_attachment_event_fk')->references(['tenant_id', 'ticket_id', 'id'])->on('support_events')->restrictOnDelete();
            $t->string('stored_path')->unique();
            $t->string('mime', 30);
            $t->unsignedInteger('byte_size');
            $t->string('sha256', 64);
            $t->timestamp('created_at');
            $t->index(['tenant_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar adjuntos privados y sus referencias.');
    }
};
