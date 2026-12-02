<?php

namespace Database\Seeders;

use App\Jobs\AnalyzeStudent;
use App\Services\Evaluation;
use Illuminate\Database\Seeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

class OrangeDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Demo data is available only in the local environment.');
        }

        $password = Str::random(20);
        $fixture = DB::transaction(function () use ($password) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            if ($round?->status !== 'setup' || DB::table('users')->exists() || DB::table('projects')->exists()) {
                throw new RuntimeException('Use a fresh local database. Existing data was preserved.');
            }

            $hash = Hash::make($password);
            $staff = $this->staff($hash);
            $students = $this->students($hash);
            $this->projects($students);
            $this->appreciation($students, $staff);
            $evaluation = app(Evaluation::class);
            $evaluation->open();

            $pending = DB::table('feedback_private')
                ->where('reviewer_id', $students['A'][0])->where('reviewee_id', $students['A'][1])->orderBy('id')->first();
            $this->recordFeedback($evaluation, $pending->id);
            $this->prepareSampleReports($pending->reviewee_id);

            return [
                'assignment' => $pending->id,
                'recipient' => DB::table('users')->where('id', $pending->reviewee_id)->value('name'),
                'project' => DB::table('teams')->join('projects', 'projects.id', '=', 'teams.project_id')
                    ->where('teams.id', $pending->team_id)->value('projects.name'),
            ];
        });

        $this->command->info('Demo data loaded. Shared local password: '.$password);
        $this->command->line('Pending evaluation #'.$fixture['assignment'].' · '.$fixture['recipient'].' · '.$fixture['project']);
    }

    private function staff(string $hash): array
    {
        $records = [
            ['سارة الحياري', 'admin', 'super_admin', null],
            ['نور العواملة', 'director', 'director', null],
            ['خالد المومني', 'manager', 'manager', null],
            ['هبة القضاة', 'tech', 'technical_officer', null],
            ['ريم أبو زيد', 'coach-a', 'coach', 'A'],
            ['يزن الكيلاني', 'coach-a2', 'coach', 'A'],
            ['ليان الصالح', 'coach-b', 'coach', 'B'],
            ['محمود الحسن', 'coach-b2', 'coach', 'B'],
        ];

        return array_map(fn ($record) => $this->account($hash, ...$record), $records);
    }

    private function students(string $hash): array
    {
        $names = [
            'A' => ['آية الزعبي', 'عمر النجار', 'رنا الشوابكة', 'محمد البطاينة', 'لينا الخطيب', 'عبدالله العمري', 'ملك الرواشدة', 'حمزة العدوان', 'ربى الحراحشة', 'نور الدين الزبن', 'جنى أبو رمان', 'أحمد الطراونة', 'تالا بني سلامة', 'فارس القدومي', 'هيا السعدي', 'معاذ الفايز', 'مريم الشريدة', 'علاء الكساسبة', 'سلمى عبيدات', 'براء النابلسي', 'رؤى حداد', 'أنس الخوالدة', 'دانا الرفاعي', 'سيف الدعجة', 'فرح الحمود'],
            'B' => ['رهف الخالدي', 'يوسف العجارمة', 'غزل المصري', 'رامي الدباس', 'ديما مساعدة', 'طارق العياصرة', 'شهد المعايطة', 'بشار العبادي', 'ياسمين صوالحة', 'كرم المراشدة', 'جود المحارمة', 'صلاح العزام', 'أمل الداوود', 'إياد الحتاملة', 'شذى العليمات', 'لؤي الحسبان', 'زين العودات', 'ليث بني خالد', 'رغد المناصير', 'باسل القرعان', 'يارا السرحان', 'نادر المهيرات', 'ميساء العساف', 'هاشم الشرفات', 'بتول الكردي'],
        ];
        $students = [];
        foreach ($names as $class => $group) {
            foreach ($group as $index => $name) {
                $alias = 'student-'.strtolower($class).'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $students[$class][] = $this->account($hash, $name, $alias, 'student', $class);
            }
        }

        return $students;
    }

    private function account(string $hash, string $name, string $alias, string $role, ?string $class): int
    {
        return DB::table('users')->insertGetId([
            'name' => $name, 'email' => $alias.'@orange360.test', 'password' => $hash,
            'role' => $role, 'class_name' => $class, 'status' => 'active',
            'account_activated_at' => now(), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function projects(array $students): void
    {
        $projects = [
            ['مسار التعلّم', 'منصة لتنظيم المحتوى التدريبي ومتابعة تقدّم المتعلّمين.'],
            ['سوق الحي', 'واجهة تساعد المتاجر المحلية على عرض منتجاتها وإدارة الطلبات.'],
            ['متطوّع', 'أداة لحجز الفرص التطوعية ومتابعة مشاركة الفرق في المبادرات.'],
        ];
        $names = ['أثر', 'نواة', 'وصْل', 'مدار', 'خطوة'];
        foreach ($projects as $index => [$name, $description]) {
            $project = DB::table('projects')->insertGetId([
                'name' => $name, 'description' => $description, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($students as $class => $group) {
                $ordered = $index === 0 ? $group : collect($group)->sortBy(
                    fn (int $id, int $position) => ($position * [1, 7, 11][$index]) % count($group)
                )->values()->all();
                foreach (array_chunk($ordered, 5) as $number => $members) {
                    $team = DB::table('teams')->insertGetId([
                        'project_id' => $project, 'class_name' => $class, 'name' => $names[$number],
                    ]);
                    foreach ($members as $position => $student) {
                        $role = match (($position + $index) % 5) {
                            0 => 'product_owner',
                            1 => 'scrum_master',
                            default => 'developer',
                        };
                        DB::table('team_members')->insert([
                            'project_id' => $project, 'team_id' => $team, 'user_id' => $student, 'project_role' => $role,
                        ]);
                    }
                }
            }
        }
    }

    private function appreciation(array $students, array $staff): void
    {
        $messages = [
            1 => 'شكرًا لدعم مبادراتنا وإتاحة الفرصة لعرض المشاريع على مستوى الأكاديمية.',
            2 => 'تنظيم العروض وتنسيق الأوقات ساعدنا على التحضير بدون ضغط. شكرًا على المتابعة.',
            3 => 'شكرًا على سرعة المساعدة لما تعطل اللابتوب قبل العرض. قدرت أرجع أشتغل بنفس اليوم.',
            4 => 'شكرًا على ملاحظات مراجعة الكود. الأمثلة اللي استخدمتيها وضحت إلنا كيف نبسّط الحل.',
            5 => 'شكرًا على جلسة التصحيح قبل التسليم. طريقة تقسيم المشكلة ساعدتنا نلاقي سبب الخطأ.',
            6 => 'شكرًا على الملاحظات بخصوص تجربة المستخدم. حسّنت كيف اختبرنا خطوات التسجيل.',
            7 => 'شكرًا على توجيه الفريق خلال العرض التجريبي. ملاحظاتك خلت شرح المشروع أوضح.',
        ];
        foreach ($messages as $index => $message) {
            $group = $index >= 6 ? $students['B'] : $students['A'];
            foreach ([$message, 'كان لتوجيهك أثر واضح على الفريق. شكرًا على وقتك وعلى المتابعة بعد الجلسة.', 'قدّرنا أسلوبك في شرح الخيارات وترك مساحة إلنا نجرب الحل بأنفسنا.'] as $offset => $text) {
                DB::table('appreciation_messages')->insert([
                    'sender_id' => $group[$index + $offset], 'recipient_id' => $staff[$index],
                    'message' => $text, 'created_at' => now()->subDays(3 - $offset),
                ]);
            }
        }
    }

    private function recordFeedback(Evaluation $evaluation, int $pending): void
    {
        Queue::fake();
        $comments = [
            'شرح طريقة ربط الواجهة بقاعدة البيانات، وساعد الفريق في تتبّع الخطأ. الأفضل يوثّق خطوات الاختبار قبل الدمج.',
            'تابع توزيع المهام في الاجتماع اليومي ونبّه الفريق للتأخير. ممكن يشارك تقدير وقت التنفيذ بشكل أبكر.',
            'راجع القصة مع الفريق ووضّح متطلبات التسليم. إضافة أمثلة لحالات الاستخدام بتسهّل متابعة القرارات.',
            'سلّم الجزء المطلوب وساعد في مراجعة دمج التغييرات. حالات الاختبار الطرفية بحاجة تغطية أوسع.',
            'استمع لمقترحات مختلفة وعدّل الحل بعد التجربة. الأفضل يلخّص القرارات على لوحة الفريق.',
            'بسّط بنية الصفحة قبل العرض وشارك تقدّم التنفيذ. ممكن يطلب المراجعة قبل وقت التسليم بمدة أطول.',
        ];
        $assignments = DB::table('feedback_private as assignment')
            ->join('team_members as member', function ($join) {
                $join->on('member.team_id', '=', 'assignment.team_id')->on('member.user_id', '=', 'assignment.reviewee_id');
            })
            ->orderBy('assignment.id')->get(['assignment.*', 'member.project_role']);
        foreach ($assignments as $assignment) {
            if ($assignment->id === $pending) {
                continue;
            }
            $scores = [];
            foreach (array_keys(Evaluation::CRITERIA) as $index => $criterion) {
                $pattern = ($assignment->reviewer_id + $assignment->reviewee_id * 3 + $assignment->team_id + $index * 2) % 10;
                $scores[$criterion] = match (true) {
                    $pattern < 2 => 3,
                    $pattern < 7 => 4,
                    default => 5,
                };
            }
            $comment = match ($assignment->project_role) {
                'scrum_master' => $comments[1],
                'product_owner' => $comments[2],
                default => $comments[[0, 3, 4, 5][$assignment->reviewer_id % 4]],
            };
            $evaluation->submit($assignment->id, $assignment->reviewer_id, $comment, $scores);
        }
    }

    private function prepareSampleReports(int $pendingRecipient): void
    {
        config([
            'orange360.ai_url' => 'https://orange360.test/demo-provider',
            'orange360.ai_model' => 'demo-fixture',
            'orange360.ai_requests_per_minute' => 0,
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://orange360.test/demo-provider' => function (Request $request) {
            $entries = json_decode($request['messages'][1]['content'], true, 30, JSON_THROW_ON_ERROR);
            $moderation = array_map(fn ($entry) => [
                'reference' => $entry['reference'], 'decision' => 'approved', 'reason' => 'تعليق تجريبي بنّاء.',
            ], $entries);
            $useful = array_slice(array_values(array_unique(array_column($entries, 'comment'))), 0, 3);
            $notes = array_map(fn ($comment) => explode('. ', $comment, 2), $useful);
            $summary = 'تقرير تجريبي جاهز للمعاينة. تشير ملاحظات الزملاء إلى '.count($notes).' أنواع من المساهمات خلال المشاريع.';

            return Http::response(['choices' => [['message' => ['content' => json_encode([
                'moderation' => $moderation,
                'summary' => $summary,
                'strengths' => array_column($notes, 0),
                'improvements' => array_column($notes, 1),
                'evidence' => array_slice(array_column($entries, 'reference'), 0, 3),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]]]]);
        }]);

        foreach (DB::table('student_reports')->where('user_id', '!=', $pendingRecipient)->pluck('user_id') as $student) {
            (new AnalyzeStudent($student))->handle();
        }
        if (DB::table('student_reports')->where('status', 'ready')->count() !== 49) {
            throw new RuntimeException('The local demo reports could not all be prepared.');
        }
    }
}
