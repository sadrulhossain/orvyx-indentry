<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Item templates (spec sheets), items and price lists. Soft-deleted: quotations and orders keep pointing at them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 160);
            $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $table->foreignId('default_unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->foreignId('default_hazard_class_id')->nullable()->constrained('hazard_classes')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('CREATE UNIQUE INDEX item_templates_code_unique ON item_templates (code) WHERE deleted_at IS NULL');

        Schema::create('item_template_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_template_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('label', 120);
            $table->string('type', 10);
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['item_template_id', 'key']);
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 200);
            $table->foreignId('item_template_id')->nullable()->constrained('item_templates')->restrictOnDelete();
            $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $table->foreignId('principal_id')->nullable()->constrained('principals')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->foreignId('hazard_class_id')->nullable()->constrained('hazard_classes')->restrictOnDelete();
            $table->foreignId('packing_type_id')->nullable()->constrained('packing_types')->restrictOnDelete();
            $table->foreignId('warranty_period_id')->nullable()->constrained('warranty_periods')->restrictOnDelete();
            $table->string('hs_code', 20)->nullable();
            $table->text('description')->nullable();
            $table->json('specs')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });
        DB::statement('CREATE UNIQUE INDEX items_code_unique ON items (code) WHERE deleted_at IS NULL');

        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 160);
            $table->string('type', 10);
            $table->foreignId('principal_id')->nullable()->constrained('principals')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->string('status', 10)->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['type', 'status']);
        });
        DB::statement('CREATE UNIQUE INDEX price_lists_code_unique ON price_lists (code) WHERE deleted_at IS NULL');

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('min_qty', 14, 3)->default(1);
            $table->decimal('unit_price', 18, 4);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['price_list_id', 'item_id', 'min_qty']);
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
        Schema::dropIfExists('items');
        Schema::dropIfExists('item_template_attributes');
        Schema::dropIfExists('item_templates');
    }
};
