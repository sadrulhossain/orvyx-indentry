<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_series', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 40)->unique();
            $table->string('prefix', 20)->default('');
            $table->boolean('year_reset')->default(true);
            $table->unsignedSmallInteger('padding')->default(4);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedSmallInteger('period_year')->nullable(); // year of the last number issued, for the yearly reset
            $table->timestamps();
        });

        DB::statement('ALTER TABLE number_series ADD CONSTRAINT number_series_padding_check CHECK (padding BETWEEN 1 AND 10)');
        DB::statement('ALTER TABLE number_series ADD CONSTRAINT number_series_next_check CHECK (next_number >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('number_series');
    }
};
