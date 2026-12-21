<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Shipments against orders: what goes in each consignment, how it travels, and the papers it needs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->restrictOnDelete();
            $table->string('mode', 10)->default('sea');
            $table->string('carrier', 120)->nullable();
            $table->string('vessel_or_flight', 120)->nullable();
            $table->string('bl_awb_number', 60)->nullable();
            $table->string('container_numbers', 255)->nullable();
            $table->string('tracking_ref', 120)->nullable();
            $table->foreignId('port_of_loading_id')->nullable()->constrained('ports')->restrictOnDelete();
            $table->foreignId('port_of_discharge_id')->nullable()->constrained('ports')->restrictOnDelete();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->date('shipped_on')->nullable();
            $table->date('arrived_on')->nullable();
            $table->date('delivered_on')->nullable();
            $table->boolean('transhipment')->default(false);
            $table->decimal('gross_weight', 14, 3)->nullable();
            $table->decimal('net_weight', 14, 3)->nullable();
            $table->decimal('volume', 14, 3)->nullable();
            $table->unsignedInteger('packages_total')->nullable();
            $table->string('status', 10)->default('planned');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'eta']);
            $table->index('order_id');
        });
        DB::statement('CREATE UNIQUE INDEX shipments_code_unique ON shipments (code) WHERE deleted_at IS NULL');

        Schema::create('shipment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->constrained('order_lines')->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->unsignedInteger('packages')->nullable();
            $table->string('batch_no', 60)->nullable();
            $table->string('remark', 255)->nullable();
            $table->timestamps();
            $table->unique(['shipment_id', 'order_line_id']);
        });

        Schema::create('shipment_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('reference', 120)->nullable();
            $table->date('issued_on')->nullable();
            $table->boolean('required')->default(true);
            $table->boolean('received')->default(false);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_documents');
        Schema::dropIfExists('shipment_lines');
        Schema::dropIfExists('shipments');
    }
};
