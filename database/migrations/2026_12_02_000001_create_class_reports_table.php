<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback', fn (Blueprint $table) => $table->index('reviewee_id'));
        Schema::create('class_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->enum('class_name', ['A', 'B']);
            $table->json('statistics');
            $table->timestamp('generated_at')->nullable();
            $table->unique(['project_id', 'class_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_reports');
        Schema::table('feedback', fn (Blueprint $table) => $table->dropIndex(['reviewee_id']));
    }
};

