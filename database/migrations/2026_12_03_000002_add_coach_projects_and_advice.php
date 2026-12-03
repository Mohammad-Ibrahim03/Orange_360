<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->enum('class_name', ['A', 'B'])->nullable()->index());
        Schema::create('coach_advice', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained('users');
            $table->foreignId('student_id')->constrained('users');
            $table->text('message');
            $table->timestamp('created_at');
            $table->index(['student_id', 'id']);
            $table->index(['coach_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_advice');
        Schema::table('projects', fn (Blueprint $table) => $table->dropIndex(['class_name']));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('class_name'));
    }
};
