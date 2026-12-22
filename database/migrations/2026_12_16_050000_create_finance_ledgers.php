<?php

use App\Domain\Audit\Support\LedgerIntegrity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEDGERS = [
        'payment_entries', 'cash_declarations', 'cash_declaration_payments',
        'cash_settlements', 'expense_decisions', 'finance_period_locks',
    ];

    public function up(): void
    {
        Schema::create('finance_sequences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('period_key', 12);
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'kind', 'period_key']);
        });

        Schema::create('finance_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('reference_document_id')->nullable()->constrained('finance_documents')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('number', 40)->nullable();
            $table->string('status', 24);
            $table->char('currency', 3);
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->bigInteger('settled_minor')->default(0);
            $table->bigInteger('balance_minor')->default(0);
            $table->text('notes')->nullable();
            $table->text('reason')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestamps();
            $table->unique(['organization_id', 'kind', 'number']);
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'kind', 'status']);
            $table->index(['organization_id', 'client_id']);
        });

        Schema::create('finance_document_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('finance_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 500);
            $table->decimal('quantity', 14, 4);
            $table->string('unit_code', 16);
            $table->bigInteger('unit_price_minor');
            $table->unsignedSmallInteger('tax_rate_bp')->default(0);
            $table->bigInteger('line_subtotal_minor');
            $table->bigInteger('line_tax_minor');
            $table->bigInteger('line_total_minor');
            $table->string('source_type')->nullable();
            $table->string('source_id', 64)->nullable();
            $table->timestamps();
            $table->index(['finance_document_id', 'position']);
        });

        Schema::create('payment_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('finance_document_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('reverses_payment_id')->nullable()->constrained('payment_entries')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('receipt_number', 40);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('method', 24);
            $table->string('reference', 120)->nullable();
            $table->text('reason')->nullable();
            $table->timestampTz('received_at');
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->json('metadata')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['organization_id', 'receipt_number']);
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'received_at']);
            $table->index(['finance_document_id', 'received_at']);
        });

        Schema::create('cash_declarations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('declared_by')->constrained('users')->restrictOnDelete();
            $table->bigInteger('expected_minor');
            $table->bigInteger('declared_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('payment_count');
            $table->text('note')->nullable();
            $table->timestampTz('declared_at');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('created_at');
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'declared_at']);
        });

        Schema::create('cash_declaration_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('cash_declaration_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('payment_entry_id')->constrained()->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique('payment_entry_id');
        });

        Schema::create('cash_settlements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('cash_declaration_id')->constrained()->restrictOnDelete();
            $table->foreignId('settled_by')->constrained('users')->restrictOnDelete();
            $table->bigInteger('counted_minor');
            $table->bigInteger('variance_minor');
            $table->char('currency', 3);
            $table->text('note')->nullable();
            $table->timestampTz('settled_at');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('created_at');
            $table->unique('cash_declaration_id');
            $table->unique(['organization_id', 'idempotency_key']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->string('category', 32);
            $table->string('description', 500);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('incurred_on');
            $table->string('status', 16);
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'status', 'incurred_on']);
        });

        Schema::create('expense_decisions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('expense_id')->constrained()->restrictOnDelete();
            $table->string('decision', 16);
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestampTz('decided_at');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('created_at');
            $table->unique('expense_id');
            $table->unique(['organization_id', 'idempotency_key']);
        });

        Schema::create('finance_period_locks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->string('period_key', 7);
            $table->string('action', 16);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestampTz('occurred_at');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('created_at');
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'period_key', 'occurred_at'], 'finance_period_trace_idx');
        });

        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (LedgerIntegrity::supports($driver)) {
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, self::LEDGERS));
            LedgerIntegrity::apply($connection, LedgerIntegrity::createStatements($driver, self::LEDGERS));
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropFinanceProtectionStatements());
            LedgerIntegrity::apply($connection, LedgerIntegrity::financeProtectionStatements($driver));
        }
    }

    public function down(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (LedgerIntegrity::supports($driver)) {
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropFinanceProtectionStatements());
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, self::LEDGERS));
        }

        foreach (['finance_period_locks', 'expense_decisions', 'expenses', 'cash_settlements', 'cash_declaration_payments', 'cash_declarations', 'payment_entries', 'finance_document_lines', 'finance_documents', 'finance_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
