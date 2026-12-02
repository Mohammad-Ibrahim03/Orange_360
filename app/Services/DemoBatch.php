<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DemoBatch
{
    public function enabled(): bool
    {
        return app()->environment('local') && DB::connection()->getDatabaseName() === 'orange360_demo';
    }

    public function reset(Evaluation $evaluation): void
    {
        abort_unless($this->enabled(), 403);
        DB::transaction(function () use ($evaluation) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            $evaluation->require($round->status === 'closed' && DB::table('student_reports')->count() === 50
                && ! DB::table('feedback_private')->whereNull('feedback_id')->exists(), 'الجولة التجريبية بحاجة إلى 50 طالبًا وتقييمات مكتملة.');
            $evaluation->require(! DB::table('student_reports')->whereIn('status', ['queued', 'running'])->exists(),
                'انتظر انتهاء الدفعة الحالية قبل تصفير التقارير.');

            $this->expandSampleComments();
            DB::table('student_reports')->update([
                'status' => 'collecting', 'attempts' => 0, 'lease' => null, 'available_at' => null,
                'started_at' => null, 'generated_at' => null, 'analysis_finished_at' => null,
                'failure' => null, 'analysis' => null, 'statistics' => null,
            ]);
            DB::table('class_reports')->update(['statistics' => '{}', 'generated_at' => null]);
            DB::table('evaluation_rounds')->where('id', 1)->update(['demo_batch_started_at' => null, 'release_at' => null]);
        }, 3);
    }

    public function start(Evaluation $evaluation): int
    {
        abort_unless($this->enabled(), 403);

        return DB::transaction(function () use ($evaluation) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            $evaluation->require($round->status === 'closed' && ! $round->demo_batch_started_at, 'الدفعة انطلقت بالفعل أو الجولة لسه مفتوحة.');
            $reports = DB::table('student_reports')->where('status', 'collecting')->whereColumn('received_count', 'expected_count');
            $students = (clone $reports)->pluck('user_id');
            $evaluation->require($students->count() === 50, 'ما في دفعة جاهزة من 50 طالبًا.');
            $reports->update(['status' => 'queued', 'available_at' => now()]);
            DB::table('evaluation_rounds')->where('id', 1)->update([
                'demo_batch_started_at' => now(),
                'release_at' => now()->addMinutes($round->wait_minutes),
            ]);
            foreach ($students as $student) {
                $evaluation->dispatch($student);
            }

            return $students->count();
        }, 3);
    }

    public function progress(object $round, int $ready, int $total, int $processed): array
    {
        $start = $round->demo_batch_started_at ? Carbon::parse($round->demo_batch_started_at) : null;
        $complete = $start && $processed === $total;
        $lastReport = $complete ? DB::table('student_reports')->max('analysis_finished_at') : null;
        $rate = (int) config('orange360.ai_requests_per_minute');

        return [
            'startedAt' => $start?->timestamp,
            'complete' => (bool) $complete,
            'elapsed' => $start ? max(0, ($lastReport ? Carbon::parse($lastReport)->timestamp : now()->timestamp) - $start->timestamp) : 0,
            'estimatedMinutes' => $rate > 0 ? (int) ceil($total / $rate) : null,
            'canStart' => $round->status === 'closed' && $total === 50 && ! $start && ! $ready
                && DB::table('student_reports')->where('status', 'collecting')->whereColumn('received_count', 'expected_count')->count() === $total,
        ];
    }

    private function expandSampleComments(): void
    {
        $last = DB::table('feedback')->max('id');
        $extensions = [
            'خلال التجربة الأخيرة أضاف حالة اختبار لمدخلات ناقصة وطابق النتيجة مع المتطلبات. في التسليم القادم، من المفيد مشاركة خطوات إعادة إنتاج المشكلة حتى يتمكن زميل آخر من التحقق منها.',
            'في اجتماع المتابعة وثّق المهمة العالقة وحدد من يحتاج مساعدة، فصار سبب التأخير واضحًا للجميع. خطوة مفيدة لاحقًا هي تسجيل قرار الاجتماع وموعد مراجعته في لوحة الفريق.',
            'قبل العرض جرّب المسار كاملًا من البداية للنهاية، وأبلغ الفريق عن نقطة أربكت المستخدم. ممكن يقترح معيار قبول واضحًا لهذه الخطوة ويسجّل ما تغيّر بعد الاختبار.',
            'أثناء مراجعة التغييرات أعطى مثالًا محددًا عن أثر التعديل وشارك شاشة لشرح الحل. للتطوير، يفيد تقديم اقتراح بديل وذكر سبب اختياره قبل دمج التغيير.',
        ];
        DB::table('feedback')->where('id', '<', $last)->select('id', 'comment')->chunkById(150, function ($rows) use ($extensions) {
            foreach ($rows as $row) {
                if (mb_strlen($row->comment) < 200) {
                    DB::table('feedback')->where('id', $row->id)->update([
                        'comment' => $row->comment.' '.$extensions[$row->id % count($extensions)],
                    ]);
                }
            }
        });
    }
}

