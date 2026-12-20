<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master data lists. Soft delete only (documents keep pointing at them); a code is unique among the
 * rows that are not deleted, through a partial unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        $unique = fn (string $table, string $column) => DB::statement(
            "CREATE UNIQUE INDEX {$table}_{$column}_unique ON {$table} ({$column}) WHERE deleted_at IS NULL",
        );

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 2);
            $table->string('name', 100);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('countries', 'code');

        Schema::create('item_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('item_categories', 'code');

        Schema::create('packing_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('packing_types', 'code');

        Schema::create('hazard_classes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('hazard_classes', 'code');

        Schema::create('warranty_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedSmallInteger('months');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('warranty_periods', 'name');

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 60);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('units', 'code');

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3);
            $table->string('name', 60);
            $table->string('symbol', 10)->nullable();
            $table->unsignedSmallInteger('decimals')->default(2);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('currencies', 'code');

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->date('rate_date');
            $table->foreignId('from_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('to_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('rate', 20, 8);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['from_currency_id', 'to_currency_id', 'rate_date']);
        });
        DB::statement('CREATE UNIQUE INDEX exchange_rates_day_pair_unique ON exchange_rates (rate_date, from_currency_id, to_currency_id) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_rate_check CHECK (rate > 0)');
        DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_pair_check CHECK (from_currency_id <> to_currency_id)');

        Schema::create('ports', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10);
            $table->string('name', 120);
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('mode', 10)->default('sea');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('ports', 'code');
        DB::statement("ALTER TABLE ports ADD CONSTRAINT ports_mode_check CHECK (mode IN ('sea', 'air', 'land'))");

        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->unsignedSmallInteger('days')->nullable();
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('payment_terms', 'code');

        Schema::create('shipping_terms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('shipping_terms', 'code');

        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('swift', 20)->nullable();
            $table->foreignId('country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('banks', 'code');

        Schema::create('hs_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 15);
            $table->string('description', 255);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        $unique('hs_codes', 'code');
    }

    public function down(): void
    {
        foreach (['hs_codes', 'banks', 'shipping_terms', 'payment_terms', 'ports', 'exchange_rates', 'currencies', 'units', 'warranty_periods', 'hazard_classes', 'packing_types', 'item_categories', 'countries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
