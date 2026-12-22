<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commission invoices to principals, the money received against them, and payouts of the sales persons' shares. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('principal_id')->constrained('principals')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->decimal('total', 16, 2)->default(0);
            $table->decimal('paid_amount', 16, 2)->default(0);
            $table->json('bank')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['principal_id', 'status']);
        });

        Schema::table('commissions', function (Blueprint $table) {
            $table->foreignId('commission_invoice_id')->nullable()->after('currency_id')->constrained('commission_invoices')->restrictOnDelete();
        });

        Schema::create('money_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('commission_invoice_id')->constrained('commission_invoices')->restrictOnDelete();
            $table->date('received_on');
            $table->decimal('amount', 16, 2);
            $table->string('method', 20)->default('bank_transfer');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('recorded');
            $table->timestamps();
            $table->index(['commission_invoice_id', 'status']);
        });

        Schema::create('payment_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('sales_person_id')->constrained('sales_persons')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 16, 2);
            $table->string('method', 20)->default('bank_transfer');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('recorded');
            $table->timestamps();
            $table->index(['sales_person_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_vouchers');
        Schema::dropIfExists('money_receipts');
        Schema::table('commissions', fn (Blueprint $table) => $table->dropConstrainedForeignId('commission_invoice_id'));
        Schema::dropIfExists('commission_invoices');
    }
};
