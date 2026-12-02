<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluation_rounds', fn (Blueprint $table) => $table->timestamp('demo_batch_started_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('evaluation_rounds', fn (Blueprint $table) => $table->dropColumn('demo_batch_started_at'));
    }
};

