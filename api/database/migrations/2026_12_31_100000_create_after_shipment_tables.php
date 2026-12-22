<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** After-shipment records: serial numbers (with installation and warranty), batches and spares supplied against a unit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_line_id')->constrained('shipment_lines')->restrictOnDelete();
            $table->string('serial_number', 80);
            $table->string('installation_status', 20)->default('pending');
            $table->date('installed_on')->nullable();
            $table->string('installed_by', 120)->nullable();
            $table->string('site', 200)->nullable();
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['shipment_line_id', 'installation_status']);
            $table->index('serial_number');
        });

        Schema::create('shipment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_line_id')->constrained('shipment_lines')->restrictOnDelete();
            $table->string('batch_no', 60);
            $table->decimal('qty', 14, 3);
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['shipment_line_id', 'batch_no']);
            $table->index('expiry_date');
        });

        Schema::create('spare_supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serial_record_id')->constrained('serial_records')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->date('supplied_on');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_supplies');
        Schema::dropIfExists('shipment_batches');
        Schema::dropIfExists('serial_records');
    }
};
