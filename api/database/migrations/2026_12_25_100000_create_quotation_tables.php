<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Quotations (with revisions) and their lines. Soft-deleted: orders and the audit trail keep pointing at them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedSmallInteger('revision')->default(1);
            $table->boolean('is_current')->default(true);
            $table->foreignId('parent_id')->nullable()->constrained('quotations')->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->foreignId('buyer_factory_id')->nullable()->constrained('buyer_factories')->restrictOnDelete();
            $table->foreignId('principal_id')->nullable()->constrained('principals')->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->restrictOnDelete();
            $table->foreignId('sales_person_id')->nullable()->constrained('sales_persons')->restrictOnDelete();
            $table->date('quote_date');
            $table->date('valid_until');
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
            $table->string('status', 10)->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'valid_until']);
            $table->index('buyer_id');
        });
        DB::statement('CREATE UNIQUE INDEX quotations_code_revision_unique ON quotations (code, revision) WHERE deleted_at IS NULL');

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 500);
            $table->decimal('qty', 14, 3);
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->decimal('cost_price', 18, 4)->nullable();
            $table->foreignId('cost_currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
    }
};
