<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commission rules (what a principal pays on what) and the accruals earned when a shipment sails. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('principal_id')->nullable()->constrained('principals')->restrictOnDelete();
            $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $table->decimal('rate_percent', 7, 4);
            $table->decimal('sales_share_percent', 5, 2)->default(0);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['active', 'principal_id']);
        });

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipment_line_id')->constrained('shipment_lines')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('principal_id')->constrained('principals')->restrictOnDelete();
            $table->foreignId('sales_person_id')->nullable()->constrained('sales_persons')->restrictOnDelete();
            $table->foreignId('commission_rule_id')->nullable()->constrained('commission_rules')->nullOnDelete();
            $table->string('rule_name', 120);
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('base_amount', 16, 2);
            $table->decimal('rate_percent', 7, 4);
            $table->decimal('amount', 16, 2);
            $table->decimal('sales_share_percent', 5, 2)->default(0);
            $table->decimal('sales_amount', 16, 2)->default(0);
            $table->date('accrued_on');
            $table->string('status', 10)->default('accrued');
            $table->timestamps();
            $table->unique('shipment_line_id');
            $table->index(['principal_id', 'status']);
            $table->index(['sales_person_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('commission_rules');
    }
};
