<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Buyers, principals, sales persons, their contacts and files. Parties are soft-deleted: documents keep pointing at them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('CREATE UNIQUE INDEX buyer_categories_code_unique ON buyer_categories (code) WHERE deleted_at IS NULL');

        Schema::create('sales_persons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('CREATE UNIQUE INDEX sales_persons_code_unique ON sales_persons (code) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sales_persons_user_unique ON sales_persons (user_id) WHERE deleted_at IS NULL AND user_id IS NOT NULL');

        Schema::create('buyers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 160);
            $table->foreignId('buyer_category_id')->nullable()->constrained('buyer_categories')->restrictOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->text('address')->nullable();
            $table->string('status', 12)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });
        DB::statement('CREATE UNIQUE INDEX buyers_code_unique ON buyers (code) WHERE deleted_at IS NULL');
        DB::statement("ALTER TABLE buyers ADD CONSTRAINT buyers_status_check CHECK (status IN ('prospect', 'active', 'inactive'))");

        Schema::create('buyer_factories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->text('address')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('principals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 160);
            $table->foreignId('country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->text('address')->nullable();
            $table->unsignedSmallInteger('rating')->nullable();
            $table->string('status', 12)->default('active');
            $table->boolean('pi_required')->default(true);
            $table->string('default_pi_format', 20)->default('standard');
            $table->string('pi_header_image')->nullable(); // private path on the uploads disk, served through an authorised download
            $table->string('pi_signature_image')->nullable();
            $table->string('bb_permission_number', 60)->nullable();
            $table->date('bb_permission_expires_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });
        DB::statement('CREATE UNIQUE INDEX principals_code_unique ON principals (code) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE principals ADD CONSTRAINT principals_rating_check CHECK (rating IS NULL OR rating BETWEEN 1 AND 5)');
        DB::statement("ALTER TABLE principals ADD CONSTRAINT principals_status_check CHECK (status IN ('active', 'inactive'))");

        Schema::create('contact_persons', function (Blueprint $table) {
            $table->id();
            $table->morphs('contactable'); // a buyer or a principal
            $table->string('name', 120);
            $table->string('designation', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('CREATE UNIQUE INDEX contact_persons_primary_unique ON contact_persons (contactable_type, contactable_id) WHERE is_primary AND deleted_at IS NULL');

        Schema::create('buyer_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_person_id')->constrained('sales_persons')->restrictOnDelete();
            $table->date('assigned_on');
            $table->date('ended_on')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['sales_person_id', 'ended_on']);
        });
        // A buyer has at most one open assignment; history rows are never deleted.
        DB::statement('CREATE UNIQUE INDEX buyer_assignments_open_unique ON buyer_assignments (buyer_id) WHERE ended_on IS NULL');
        DB::statement('ALTER TABLE buyer_assignments ADD CONSTRAINT buyer_assignments_dates_check CHECK (ended_on IS NULL OR ended_on >= assigned_on)');

        Schema::table('attachments', function (Blueprint $table) {
            $table->string('type', 40)->nullable()->after('name');
            $table->date('expires_on')->nullable()->after('type');
            $table->index('expires_on');
        });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['expires_on']);
            $table->dropColumn(['type', 'expires_on']);
        });

        foreach (['buyer_assignments', 'contact_persons', 'principals', 'buyer_factories', 'buyers', 'sales_persons', 'buyer_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
