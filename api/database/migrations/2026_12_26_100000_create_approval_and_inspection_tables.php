<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Approval rules and requests (a second look before a risky quotation goes out), and inspections of the goods. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('document_type', 20)->default('quotation');
            $table->string('trigger', 30);
            $table->decimal('threshold', 18, 2);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 20);
            $table->unsignedBigInteger('approvable_id');
            $table->string('status', 10)->default('pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->json('reasons');
            $table->string('fingerprint', 64);
            $table->text('request_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['approvable_type', 'approvable_id']);
            $table->index('status');
        });
        DB::statement("CREATE UNIQUE INDEX approvals_one_pending ON approvals (approvable_type, approvable_id) WHERE status = 'pending'");

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('type', 20);
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->foreignId('principal_id')->nullable()->constrained('principals')->restrictOnDelete();
            $table->foreignId('buyer_factory_id')->nullable()->constrained('buyer_factories')->restrictOnDelete();
            $table->string('inspector_name', 120)->nullable();
            $table->date('scheduled_on');
            $table->string('location', 255)->nullable();
            $table->string('status', 10)->default('planned');
            $table->string('result', 12)->nullable();
            $table->date('completed_on')->nullable();
            $table->text('findings')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'scheduled_on']);
        });
        DB::statement('CREATE UNIQUE INDEX inspections_code_unique ON inspections (code) WHERE deleted_at IS NULL');

        Schema::create('inspection_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('qty_inspected', 14, 3)->nullable();
            $table->decimal('qty_accepted', 14, 3)->nullable();
            $table->decimal('qty_rejected', 14, 3)->nullable();
            $table->string('remark', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_lines');
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('approval_rules');
    }
};
