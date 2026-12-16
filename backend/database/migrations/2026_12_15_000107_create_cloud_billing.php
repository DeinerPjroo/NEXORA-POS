<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_billing_documents', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->unsignedBigInteger('source_event_id');
            $t->foreign(['tenant_id', 'source_event_id'], 'cloud_bill_source_fk')->references(['tenant_id', 'id'])->on('cloud_subscription_events')->restrictOnDelete();
            $t->unique(['tenant_id', 'source_event_id'], 'cloud_bill_period_unique');
            $t->unique(['tenant_id', 'id']);
            $t->string('company_name', 120);
            $t->string('concept', 200);
            $t->string('currency', 3);
            $t->decimal('amount', 19, 2);
            $t->string('timezone', 64);
            $t->date('issued_on');
            $t->date('due_on');
            $t->dateTime('period_from');
            $t->dateTime('period_to');
            $t->json('contract_snapshot');
            $t->text('observations')->nullable();
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->index(['tenant_id', 'issued_on']);
        });
        Schema::create('cloud_billing_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('document_id');
            $t->foreign(['tenant_id', 'document_id'], 'cloud_bill_entry_document_fk')->references(['tenant_id', 'id'])->on('cloud_billing_documents')->restrictOnDelete();
            $t->unique(['tenant_id', 'document_id', 'id'], 'cloud_bill_entry_scope_unique');
            $t->unsignedBigInteger('target_entry_id')->nullable();
            $t->foreign(['tenant_id', 'document_id', 'target_entry_id'], 'cloud_bill_reversal_target_fk')->references(['tenant_id', 'document_id', 'id'])->on('cloud_billing_entries')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->unique(['document_id', 'revision']);
            $t->string('kind', 24);
            $t->decimal('amount', 19, 2);
            $t->string('method', 24)->nullable();
            $t->string('reference', 120)->nullable();
            $t->date('occurred_on');
            $t->string('reason', 500);
            $t->text('observations')->nullable();
            $t->foreignId('created_by')->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->index(['tenant_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Conserva los documentos e historiales financieros de Cloud.');
    }
};
