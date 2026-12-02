<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['student', 'coach', 'technical_officer', 'director', 'manager', 'super_admin'])->default('student');
            $table->enum('class_name', ['A', 'B'])->nullable();
            $table->enum('status', ['invited', 'active', 'suspended'])->default('invited');
            $table->timestamp('account_activated_at')->nullable();
            $table->index(['role', 'class_name', 'status']);
        });

        Schema::create('evaluation_rounds', function (Blueprint $table) {
            $table->id();
            $table->enum('status', ['setup', 'open', 'closed'])->default('setup');
            $table->unsignedSmallInteger('wait_minutes')->default(20);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('release_at')->nullable();
        });
        DB::table('evaluation_rounds')->insert(['id' => 1]);

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->string('name', 150);
            $table->enum('class_name', ['A', 'B']);
            $table->unique(['project_id', 'class_name', 'name']);
            $table->unique(['project_id', 'id']);
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('team_id');
            $table->foreignId('user_id')->constrained();
            $table->enum('project_role', ['developer', 'scrum_master', 'product_owner']);
            $table->foreign(['project_id', 'team_id'])->references(['project_id', 'id'])->on('teams');
            $table->unique(['project_id', 'user_id']);
            $table->unique(['team_id', 'user_id']);
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id');
            $table->foreignId('reviewee_id');
            $table->text('comment');
            $table->timestamp('created_at');
            $table->foreign(['team_id', 'reviewee_id'])->references(['team_id', 'user_id'])->on('team_members');
            $table->unique(['id', 'team_id', 'reviewee_id']);
        });

        Schema::create('feedback_private', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id');
            $table->foreignId('reviewer_id');
            $table->foreignId('reviewee_id');
            $table->foreignId('feedback_id')->nullable()->unique();
            $table->foreign(['team_id', 'reviewer_id'])->references(['team_id', 'user_id'])->on('team_members');
            $table->foreign(['team_id', 'reviewee_id'])->references(['team_id', 'user_id'])->on('team_members');
            $table->foreign(['feedback_id', 'team_id', 'reviewee_id'])->references(['id', 'team_id', 'reviewee_id'])->on('feedback');
            $table->unique(['team_id', 'reviewer_id', 'reviewee_id'], 'peer_assignment_unique');
            $table->index(['reviewer_id', 'feedback_id']);
            $table->index(['reviewee_id', 'feedback_id']);
        });

        Schema::create('feedback_scores', function (Blueprint $table) {
            $table->foreignId('feedback_id')->constrained('feedback');
            $table->string('criterion', 40);
            $table->unsignedTinyInteger('score');
            $table->primary(['feedback_id', 'criterion']);
        });

        Schema::create('feedback_moderations', function (Blueprint $table) {
            $table->foreignId('feedback_id')->primary()->constrained('feedback');
            $table->enum('status', ['approved', 'needs_review', 'rejected'])->index();
            $table->text('reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
        });

        Schema::create('student_reports', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained();
            $table->unsignedInteger('expected_count');
            $table->unsignedInteger('received_count')->default(0);
            $table->enum('status', ['collecting', 'queued', 'running', 'needs_review', 'ready', 'failed'])->default('collecting')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->uuid('lease')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->text('failure')->nullable();
            $table->json('analysis')->nullable();
            $table->json('statistics')->nullable();
            $table->index(['status', 'available_at']);
        });

        Schema::create('appreciation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users');
            $table->foreignId('recipient_id')->constrained('users');
            $table->text('message');
            $table->timestamp('created_at');
            $table->index(['recipient_id', 'id']);
            $table->index(['sender_id', 'id']);
        });

        Schema::create('site_content', function (Blueprint $table) {
            $table->id();
            $table->text('thanks');
            $table->string('left_photo')->nullable();
            $table->string('right_photo')->nullable();
        });
        DB::table('site_content')->insert(['id' => 1, 'thanks' => 'شكرًا لكل طالب وطالبة على الجهد والمساندة والمشاركة خلال مشاريع الأكاديمية.']);

        Schema::create('user_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('filename');
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('imported_rows');
            $table->unsignedInteger('skipped_rows');
            $table->unsignedInteger('failed_rows');
            $table->timestamp('created_at');
        });

        Schema::create('reviewer_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accessed_by')->constrained('users');
            $table->foreignId('feedback_id')->constrained('feedback');
            $table->string('reason', 500);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach ([
            'reviewer_access_logs', 'user_import_batches', 'site_content',
            'appreciation_messages', 'student_reports', 'feedback_moderations',
            'feedback_scores', 'feedback_private', 'feedback', 'team_members',
            'teams', 'projects', 'evaluation_rounds',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'class_name', 'status']);
            $table->dropColumn(['role', 'class_name', 'status', 'account_activated_at']);
        });
    }
};

