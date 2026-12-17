<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->date('due_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('bills')->whereNull('due_date')->exists()) {
            throw new RuntimeException('Set a due date for every bill before reversing this migration.');
        }

        Schema::table('bills', function (Blueprint $table) {
            $table->date('due_date')->nullable(false)->change();
        });
    }
};
