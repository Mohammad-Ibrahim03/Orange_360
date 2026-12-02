<?php

namespace App\Services;

use App\Jobs\AnalyzeStudent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Evaluation
{
    public const PROJECT_ROLES = [
        'scrum_master' => 'Scrum Master',
        'product_owner' => 'Product Owner',
        'developer' => 'Developer',
    ];

    public const CRITERIA = [
        'communication' => 'التواصل',
        'teamwork' => 'العمل الجماعي',
        'technical_contribution' => 'المساهمة التقنية',
        'ownership' => 'المسؤولية والالتزام',
        'problem_solving' => 'حل المشكلات',
        'adaptability' => 'التكيّف',
    ];

    public function setup(callable $operation): mixed
    {
        return DB::transaction(function () use ($operation) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            $this->require($round->status === 'setup', 'إعدادات الفرق ثابتة بعد فتح الجولة.');

            return $operation();
        }, 3);
    }

    public function open(): void
    {
        $this->setup(function () {
            $projectIds = DB::table('projects')->orderBy('id')->pluck('id');
            $projects = $projectIds->count();
            $students = DB::table('users')->where('role', 'student')->where('status', '!=', 'suspended')->pluck('id');
            $this->require($projects > 0 && $students->isNotEmpty(), 'أضف المشاريع والطلاب أولًا.');

            $groups = DB::table('team_members')->whereIn('user_id', $students)->get()->groupBy('team_id');
            $counts = array_fill_keys($students->all(), 0);
            $projectsPerStudent = $groups->flatten(1)->countBy('user_id');
            foreach ($students as $student) {
                $this->require($projectsPerStudent->get($student) === $projects, 'كل طالب بحاجة إلى فريق في كل مشروع.');
            }

            foreach ($groups as $members) {
                $this->require($members->count() > 1, 'كل فريق بحاجة إلى طالبين مشاركين على الأقل.');
                $assignments = [];
                foreach ($members as $recipient) {
                    foreach ($members as $author) {
                        if ($author->user_id === $recipient->user_id) {
                            continue;
                        }
                        $assignments[] = [
                            'team_id' => $recipient->team_id,
                            'reviewer_id' => $author->user_id,
                            'reviewee_id' => $recipient->user_id,
                        ];
                        $counts[$recipient->user_id]++;
                    }
                }
                foreach (array_chunk($assignments, 250) as $chunk) {
                    DB::table('feedback_private')->insert($chunk);
                }
            }

            foreach ($counts as $student => $expected) {
                DB::table('student_reports')->insert(['user_id' => $student, 'expected_count' => $expected]);
            }
            foreach ($projectIds as $project) {
                foreach (['A', 'B'] as $class) {
                    DB::table('class_reports')->insert([
                        'project_id' => $project, 'class_name' => $class, 'statistics' => '{}',
                    ]);
                }
            }
            DB::table('evaluation_rounds')->where('id', 1)->update(['status' => 'open', 'opened_at' => now()]);
        });
    }

    public function submit(int $assignmentId, int $reviewer, string $comment, array $scores): void
    {
        DB::transaction(function () use ($assignmentId, $reviewer, $comment, $scores) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            $this->require($round->status === 'open', 'جولة التقييم مغلقة.');
            $assignment = DB::table('feedback_private')->where('reviewer_id', $reviewer)->find($assignmentId);
            abort_unless($assignment, 404);
            $this->require($assignment->feedback_id === null, 'تم إرسال هذا التقييم مسبقًا.');

            $feedback = DB::table('feedback')->insertGetId([
                'team_id' => $assignment->team_id,
                'reviewee_id' => $assignment->reviewee_id,
                'comment' => $comment,
                'created_at' => now(),
            ]);
            $rows = [];
            foreach (self::CRITERIA as $key => $label) {
                $rows[] = ['feedback_id' => $feedback, 'criterion' => $key, 'score' => $scores[$key]];
            }
            DB::table('feedback_scores')->insert($rows);
            DB::table('feedback_private')->where('id', $assignmentId)->update(['feedback_id' => $feedback]);

            $reports = DB::table('student_reports')->where('user_id', $assignment->reviewee_id);
            $reports->increment('received_count');
            if ($reports->whereColumn('received_count', 'expected_count')->update([
                'status' => 'queued', 'available_at' => now(),
            ])) {
                $this->dispatch($assignment->reviewee_id);
            }

            if (! DB::table('feedback_private')->whereNull('feedback_id')->exists()) {
                DB::table('evaluation_rounds')->where('id', 1)->update([
                    'status' => 'closed', 'closed_at' => now(), 'release_at' => now()->addMinutes($round->wait_minutes),
                ]);
            }
        }, 3);
    }

    public function timer(int $minutes): void
    {
        DB::transaction(function () use ($minutes) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            if ($round->release_at) {
                $this->require(now()->lt($round->release_at), 'انتهى العداد بالفعل.');
            }
            DB::table('evaluation_rounds')->where('id', 1)->update([
                'wait_minutes' => $minutes,
                'release_at' => $round->release_at ? now()->addMinutes($minutes) : null,
            ]);
        }, 3);
    }

    public function dispatch(int $student): void
    {
        DB::afterCommit(function () use ($student) {
            try {
                AnalyzeStudent::dispatch($student)->onQueue('analysis');
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }

    public function releaseEarly(): void
    {
        DB::transaction(function () {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            $this->require($round->status === 'closed' && $round->release_at && now()->lt($round->release_at),
                'خيار النشر المبكر متاح أثناء العدّاد فقط.');
            $this->require(DB::table('student_reports')->exists() && ! DB::table('student_reports')->where('status', '!=', 'ready')->exists(),
                'النشر المبكر متاح بعد جاهزية جميع التقارير.');
            DB::table('evaluation_rounds')->where('id', 1)->update(['release_at' => now()]);
        }, 3);
    }

    public function progress(User $viewer, ?object $round = null): array
    {
        $round ??= DB::table('evaluation_rounds')->find(1);
        $end = $round->release_at ? Carbon::parse($round->release_at) : null;
        $released = $end && $end->lte(now());
        $admin = Access::leads($viewer);
        $counts = collect();
        if ($admin || ($viewer->role === 'student' && $released)) {
            $counts = DB::table('student_reports')
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        }

        $result = [
            'round' => $round->status,
            'releaseAt' => $end?->getTimestamp(),
            'serverTime' => now()->getTimestamp(),
            'waitSeconds' => $round->wait_minutes * 60,
            'released' => $released,
            'ready' => (int) $counts->get('ready', 0),
            'total' => (int) $counts->sum(),
            'failed' => $admin ? (int) $counts->get('failed', 0) : 0,
            'needsReview' => $admin ? (int) $counts->get('needs_review', 0) : 0,
            'ownReady' => $released && $viewer->role === 'student' &&
                DB::table('student_reports')->where('user_id', $viewer->id)->where('status', 'ready')->exists(),
        ];
        $demo = app(DemoBatch::class);
        if ($admin && $demo->enabled()) {
            $result['batch'] = $demo->progress($round, $result['ready'], $result['total'],
                $result['ready'] + $result['needsReview'] + $result['failed']);
        }

        return $result;
    }

    public function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['operation' => $message]);
        }
    }
}

