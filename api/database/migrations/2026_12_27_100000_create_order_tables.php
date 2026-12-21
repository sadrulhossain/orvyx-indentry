<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Orders and the documents around them: proforma invoices, purchase orders and letters of credit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->foreignId('buyer_factory_id')->nullable()->constrained('buyer_factories')->restrictOnDelete();
            $table->foreignId('principal_id')->nullable()->constrained('principals')->restrictOnDelete();
            $table->foreignId('sales_person_id')->nullable()->constrained('sales_persons')->restrictOnDelete();
            $table->date('order_date');
            $table->string('buyer_po_ref', 60)->nullable();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->foreignId('shipping_term_id')->nullable()->constrained('shipping_terms')->restrictOnDelete();
            $table->foreignId('port_id')->nullable()->constrained('ports')->restrictOnDelete();
            $table->string('delivery_note', 255)->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->string('status', 12)->default('draft');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'order_date']);
            $table->index('buyer_id');
        });
        DB::statement('CREATE UNIQUE INDEX orders_code_unique ON orders (code) WHERE deleted_at IS NULL');
        // One live order per quotation; a cancelled one frees it.
        DB::statement("CREATE UNIQUE INDEX orders_one_per_quotation ON orders (quotation_id) WHERE deleted_at IS NULL AND status <> 'cancelled' AND quotation_id IS NOT NULL");

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 500);
            $table->decimal('qty', 14, 3);
            $table->decimal('qty_shipped', 14, 3)->default(0);
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->decimal('cost_price', 18, 4)->nullable();
            $table->foreignId('cost_currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('proforma_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->date('pi_date');
            $table->date('valid_until');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->json('bank')->nullable();
            $table->text('terms')->nullable();
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->string('status', 10)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('CREATE UNIQUE INDEX proforma_invoices_code_unique ON proforma_invoices (code) WHERE deleted_at IS NULL');
        DB::statement("CREATE UNIQUE INDEX proforma_invoices_one_live ON proforma_invoices (order_id) WHERE deleted_at IS NULL AND status <> 'cancelled'");

        Schema::create('proforma_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proforma_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 500);
            $table->decimal('qty', 14, 3);
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('principal_id')->constrained('principals')->restrictOnDelete();
            $table->date('po_date');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->restrictOnDelete();
            $table->foreignId('shipping_term_id')->nullable()->constrained('shipping_terms')->restrictOnDelete();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total', 18, 2)->default(0);
            $table->string('status', 14)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['order_id', 'status']);
        });
        DB::statement('CREATE UNIQUE INDEX purchase_orders_code_unique ON purchase_orders (code) WHERE deleted_at IS NULL');

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained('order_lines')->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 500);
            $table->decimal('qty', 14, 3);
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->timestamps();
        });

        Schema::create('letters_of_credit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('lc_number', 60);
            $table->string('issuing_bank', 120);
            $table->string('advising_bank', 120)->nullable();
            $table->decimal('amount', 18, 2);
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('issue_date');
            $table->date('expiry_date');
            $table->date('latest_shipment_date')->nullable();
            $table->decimal('tolerance_percent', 5, 2)->default(0);
            $table->boolean('partial_shipment_allowed')->default(true);
            $table->boolean('transshipment_allowed')->default(true);
            $table->string('status', 20)->default('received');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'expiry_date']);
        });
        DB::statement('CREATE UNIQUE INDEX letters_of_credit_number_unique ON letters_of_credit (lc_number) WHERE deleted_at IS NULL');

        Schema::create('lc_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('letter_of_credit_id')->constrained('letters_of_credit')->cascadeOnDelete();
            $table->unsignedSmallInteger('amendment_no');
            $table->date('amended_on');
            $table->text('description');
            $table->decimal('new_amount', 18, 2)->nullable();
            $table->date('new_expiry_date')->nullable();
            $table->date('new_latest_shipment_date')->nullable();
            $table->timestamps();
            $table->unique(['letter_of_credit_id', 'amendment_no']);
        });
    }

    public function down(): void
    {
        foreach (['lc_amendments', 'letters_of_credit', 'purchase_order_lines', 'purchase_orders', 'proforma_invoice_lines', 'proforma_invoices', 'order_lines', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
