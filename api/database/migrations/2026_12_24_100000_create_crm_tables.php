<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Leads (sales enquiries), the items they ask for, and activities (calls, visits, tasks) on leads and buyers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('title', 200);
            $table->foreignId('buyer_id')->nullable()->constrained('buyers')->restrictOnDelete();
            $table->string('company_name', 160)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('source', 12)->default('other');
            $table->foreignId('sales_person_id')->nullable()->constrained('sales_persons')->restrictOnDelete();
            $table->string('stage', 12)->default('new');
            $table->decimal('expected_value', 18, 2)->nullable();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->date('expected_close_on')->nullable();
            $table->string('lost_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('stage');
            $table->index('expected_close_on');
        });
        DB::statement('CREATE UNIQUE INDEX leads_code_unique ON leads (code) WHERE deleted_at IS NULL');

        Schema::create('lead_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 14, 3)->nullable();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['lead_id', 'item_id']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            $table->string('subject', 200);
            $table->foreignId('lead_id')->nullable()->constrained('leads')->restrictOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('buyers')->restrictOnDelete();
            $table->foreignId('sales_person_id')->nullable()->constrained('sales_persons')->restrictOnDelete();
            $table->timestamp('due_at');
            $table->timestamp('done_at')->nullable();
            $table->text('outcome')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['due_at', 'done_at']);
            $table->index('lead_id');
            $table->index('buyer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
        Schema::dropIfExists('lead_items');
        Schema::dropIfExists('leads');
    }
};
