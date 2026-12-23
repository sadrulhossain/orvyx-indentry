<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A photo per user, and menu entries that may share a permission (one report permission, two report pages). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('image')->nullable());
        Schema::table('menus', fn (Blueprint $table) => $table->dropUnique(['permission_name']));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('image'));
        Schema::table('menus', fn (Blueprint $table) => $table->unique('permission_name'));
    }
};
