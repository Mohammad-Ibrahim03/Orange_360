<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class IrbidDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || DB::connection()->getDatabaseName() !== 'orange360_demo_irbid') {
            throw new RuntimeException('Irbid examples may only be added to the dedicated demo database.');
        }
        $password = Str::random(20);
        DB::transaction(function () use ($password) {
            if (DB::table('users')->exists() || DB::table('projects')->exists()) {
                throw new RuntimeException('Irbid demo already contains data.');
            }
            $hash = Hash::make($password);
            $staff = [
                'admin' => ['سارة الحياري', 'super_admin', null],
                'director' => ['سامر البطاينة', 'director', null],
                'manager' => ['هلا أبو زيد', 'manager', null],
                'tech' => ['يزن الزعبي', 'technical_officer', null],
                'coach-a' => ['آلاء الشطناوي', 'coach', 'A'],
                'coach-b' => ['علاء المومني', 'coach', 'B'],
            ];
            $staffIds = [];
            foreach ($staff as $alias => [$name, $role, $class]) {
                $staffIds[$alias] = $this->addAccount($hash, $alias, $name, $role, $class);
            }
            $first = ['لمى', 'حازم', 'جود', 'ليث', 'ريم', 'بدر', 'هديل', 'مالك', 'سلمى', 'نادر', 'ملك', 'قيس', 'آية', 'رامي', 'تالا', 'عمر', 'رغد', 'فادي', 'فرح', 'يوسف', 'لين', 'بشار', 'ربى', 'آدم', 'سارة', 'أنس', 'مريم', 'زيد', 'يارا', 'إياد', 'دانا', 'سيف', 'نادية', 'مازن', 'بتول'];
            $last = ['العبابنة', 'البطانية', 'الزعبي', 'أبو غنيمة', 'الطوالبة', 'الشرايري', 'الخصاونة'];
            $students = ['A' => [], 'B' => []];
            foreach ($first as $index => $name) {
                $class = $index < 21 ? 'A' : 'B';
                $position = count($students[$class]) + 1;
                $alias = 'student-'.strtolower($class).'-'.str_pad((string) $position, 2, '0', STR_PAD_LEFT);
                $students[$class][] = $this->addAccount($hash, $alias, $name.' '.$last[$index % count($last)], 'student', $class);
            }

            $projects = [
                ['دليل إربد', 'دليل رقمي للخدمات والأماكن المجتمعية في المدينة.', null],
                ['مكتبة الحي', 'نظام يقترح الكتب وينظّم استعارتها لطلاب الشعبة.', 'A'],
                ['فرص تطوع الشمال', 'منصة تجمع وتنسّق الفرص التطوعية القريبة.', 'B'],
            ];
            foreach ($projects as $index => [$name, $description, $class]) {
                $project = DB::table('projects')->insertGetId([
                    'name' => $name, 'description' => $description, 'class_name' => $class,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($students as $group => $ids) {
                    if ($class !== null && $group !== $class) {
                        continue;
                    }
                    $ordered = $index ? array_merge(array_slice($ids, 2), array_slice($ids, 0, 2)) : $ids;
                    foreach (array_chunk($ordered, 7) as $i => $members) {
                        $team = DB::table('teams')->insertGetId(['project_id' => $project, 'class_name' => $group, 'name' => ['اليرموك', 'الحوار', 'المجتمع'][$i]]);
                        foreach ($members as $position => $student) {
                            DB::table('team_members')->insert([
                                'project_id' => $project, 'team_id' => $team, 'user_id' => $student,
                                'project_role' => match ($position) {
                                    0 => 'scrum_master', 1 => 'product_owner', default => 'developer',
                                },
                            ]);
                        }
                    }
                }
            }

            foreach ($students as $class => $ids) {
                $coach = $staffIds['coach-'.strtolower($class)];
                foreach (array_slice($ids, 0, 4) as $index => $student) {
                    DB::table('coach_advice')->insert([
                        'coach_id' => $coach, 'student_id' => $student, 'created_at' => now()->subDays($index),
                        'message' => 'شرحك لتقسيم الشغل كان واضح. بالعرض القادم جرّب تحكي مثالًا قصيرًا عن مشكلة واجهت الفريق وكيف قررتوا تحلوها، حتى يصير أثر شغلك أوضح.',
                    ]);
                }
                DB::table('appreciation_messages')->insert([
                    'sender_id' => $ids[0], 'recipient_id' => $coach,
                    'message' => 'شكرًا على وقتك في مراجعة أفكار الفريق ومساعدتنا في ترتيب الأولويات قبل العرض.',
                    'created_at' => now(),
                ]);
            }
        });
        $this->command->info('Irbid demo created. Shared password: '.$password);
    }

    private function addAccount(string $hash, string $alias, string $name, string $role, ?string $class): int
    {
        return DB::table('users')->insertGetId([
            'name' => $name, 'email' => $alias.'@irbid.orange360.test', 'password' => $hash,
            'role' => $role, 'class_name' => $class, 'status' => 'active',
            'account_activated_at' => now(), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
