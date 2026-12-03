<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeStudent;
use App\Jobs\SendAccountInvitation;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Services\DemoBatch;
use App\Services\Evaluation;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Orange360Test extends TestCase
{
    use DatabaseMigrations;

    public function test_a_full_cohort_queues_by_recipient_and_releases_by_server_clock(): void
    {
        $this->withoutVite();
        $this->freezeSecond();
        Queue::fake();
        $admin = $this->account('super_admin');
        $coachA = $this->account('coach', 'A');
        $coachB = $this->account('coach', 'B');
        $students = collect();
        foreach (['A', 'B'] as $class) {
            $students[$class] = User::factory()->count(25)->create(['status' => 'active', 'role' => 'student', 'class_name' => $class]);
        }
        foreach (range(1, 3) as $number) {
            $project = DB::table('projects')->insertGetId(['name' => "Project $number"]);
            foreach ($students as $class => $group) {
                foreach ($group->chunk(5) as $index => $members) {
                    $team = DB::table('teams')->insertGetId(['project_id' => $project, 'class_name' => $class, 'name' => "Team $index"]);
                    DB::table('team_members')->insert($members->map(fn (User $user) => [
                        'project_id' => $project, 'team_id' => $team, 'user_id' => $user->id, 'project_role' => 'developer',
                    ])->values()->all());
                }
            }
        }
        $this->actingAs($admin)->post(route('admin.open'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('feedback_private', 600);
        $this->assertDatabaseCount('student_reports', 50);
        $recipient = $students['A']->first();
        $assignments = DB::table('feedback_private')->where('reviewee_id', $recipient->id)->orderBy('id')->get();
        $first = $assignments->first();
        $author = User::findOrFail($first->reviewer_id);
        $scores = array_fill_keys(array_keys(Evaluation::CRITERIA), 4);
        $comment = 'Supported the team during technical reviews. Contact test@example.test';
        $data = compact('scores', 'comment');

        $this->actingAs($recipient)->post(route('feedback.submit', $first->id), $data)->assertNotFound();
        $this->actingAs($author)->post(route('feedback.submit', $first->id), $data)->assertSessionHasNoErrors();
        $this->post(route('feedback.submit', $first->id), $data)->assertSessionHasErrors('operation');
        $evaluation = app(Evaluation::class);
        foreach ($assignments->slice(1, -1) as $assignment) {
            $evaluation->submit($assignment->id, $assignment->reviewer_id, $comment, $scores);
        }
        Queue::assertNothingPushed();
        $last = $assignments->last();
        $evaluation->submit($last->id, $last->reviewer_id, $comment, $scores);
        Queue::assertPushed(AnalyzeStudent::class, fn ($job) => $job->student === $recipient->id);
        $this->assertDatabaseHas('evaluation_rounds', ['status' => 'open', 'release_at' => null]);
        $this->configureProvider();
        Http::fake(fn (ClientRequest $request) => $this->analysisResponse($request, 12));
        (new AnalyzeStudent($recipient->id))->handle();
        (new AnalyzeStudent($recipient->id))->handle();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('student_reports', ['user_id' => $recipient->id, 'status' => 'ready', 'received_count' => 12]);

        $this->actingAs($admin)->getJson(route('progress'))->assertJson(['ready' => 1, 'total' => 50, 'released' => false]);
        $this->get(route('admin'))->assertOk();
        $this->get(route('reports.show', $recipient))->assertOk()->assertSee('Supported the team')->assertDontSee('test@example.test');
        $this->actingAs($coachB)->get(route('reports.show', $recipient))->assertForbidden();
        $this->actingAs($recipient)->get(route('reports.show', $recipient))->assertRedirect(route('dashboard'));

        foreach (DB::table('feedback_private')->whereNull('feedback_id')->get() as $assignment) {
            $evaluation->submit($assignment->id, $assignment->reviewer_id, $comment, $scores);
        }
        Queue::assertPushed(AnalyzeStudent::class, 50);
        $this->assertDatabaseCount('feedback', 600);
        $this->assertDatabaseCount('feedback_scores', 3600);
        $this->assertDatabaseHas('evaluation_rounds', ['status' => 'closed', 'release_at' => now()->addMinutes(20)->toDateTimeString()]);
        $this->get(route('dashboard'))->assertOk()->assertSee('خلصت جولة التقييم');
        $this->getJson(route('progress'))->assertJson(['ready' => 0, 'released' => false]);
        $this->get(route('appreciation'))->assertOk()->assertSee('data-thanks-disclosure', false);
        $this->post(route('appreciation.send'), [
            'recipient_id' => $coachA->id, 'message' => 'Thank you for the support throughout the projects.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appreciation_messages', ['sender_id' => $recipient->id, 'recipient_id' => $coachA->id]);
        $this->get(route('reports.show', $recipient))->assertRedirect(route('dashboard'));
        $this->travel(2)->minutes();
        $this->actingAs($admin)->post(route('admin.timer'), ['minutes' => 4])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_rounds', ['release_at' => now()->addMinutes(4)->toDateTimeString()]);
        $this->travel(4)->minutes();
        $this->actingAs($recipient);
        $this->getJson(route('progress'))->assertJson(['ready' => 1, 'total' => 50, 'released' => true, 'ownReady' => true]);
        $this->get(route('reports.show', $recipient))->assertOk()->assertSee('4.00')->assertDontSee($author->name);
        $this->get(route('reports.show', $recipient))->assertSee('<svg data-radar=', false)->assertSee('<polygon', false);
        $this->get(route('appreciation'))->assertOk();
        $this->get(route('reports.show', $author))->assertForbidden();
        $this->actingAs($coachA)->get(route('reports'))->assertOk()->assertSee('rel="next"', false)->assertDontSee($students['B']->first()->name);
    }

    public function test_appreciation_only_reaches_its_named_recipient(): void
    {
        $this->withoutVite();
        $student = $this->account('student', 'A');
        $technical = $this->account('technical_officer');
        $coach = $this->account('coach', 'A');
        $admin = $this->account('super_admin');
        $message = 'Thank you for the equipment support.';

        $this->actingAs($student)->get(route('appreciation'))->assertOk()
            ->assertSee('data-thanks-disclosure', false)->assertSee('اسمك رح يظهر مع رسالة الشكر');
        $this->actingAs($student)->post(route('appreciation.send'), ['recipient_id' => $admin->id, 'message' => $message])->assertSessionHasErrors('recipient_id');
        $this->post(route('appreciation.send'), ['recipient_id' => $technical->id, 'message' => $message])->assertSessionHasNoErrors();
        $this->actingAs($technical)->get(route('appreciation'))->assertOk()->assertSee($message)->assertSee($student->name)
            ->assertDontSee('data-thanks-disclosure', false);
        $this->get(route('reports'))->assertForbidden();
        $this->get(route('admin'))->assertForbidden();
        $this->getJson(route('progress'))->assertForbidden();
        $this->actingAs($coach)->get(route('appreciation'))->assertOk()->assertDontSee($message);
        $this->actingAs($admin)->get(route('appreciation'))->assertOk()->assertDontSee($message);
    }

    public function test_import_preview_and_email_activation_use_the_imported_role(): void
    {
        $this->withoutVite();
        Notification::fake();
        $admin = $this->account('super_admin');
        $file = UploadedFile::fake()->createWithContent('users.csv', "name,email,role,class_name\nNew Student,student@example.test,student,A\nDuplicate,student@example.test,student,A\nWrong,wrong@example.test,super_admin,\n");
        $this->actingAs($admin)->post(route('admin.import.preview'), ['file' => $file])->assertOk()->assertSee('New Student')->assertSee('بريد مكرر');
        $this->assertDatabaseMissing('users', ['email' => 'student@example.test']);
        $this->post(route('admin.import.commit'), ['token' => session('import.id')])->assertRedirect(route('admin'));
        $this->assertDatabaseHas('user_import_batches', ['imported_rows' => 1, 'skipped_rows' => 1, 'failed_rows' => 1]);
        $this->post(route('logout'))->assertRedirect(route('home'));
        $user = User::where('email', 'student@example.test')->firstOrFail();
        $this->post(route('password.email'), ['email' => 'STUDENT@example.test'])->assertSessionHasNoErrors();
        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $this->post(route('password.update'), [
            'token' => $notification->token, 'email' => $user->email, 'password' => 'Example-only-2026',
            'password_confirmation' => 'Example-only-2026', 'role' => 'super_admin',
        ])->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'active', 'role' => 'student']);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'Example-only-2026'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_provider_failure_leaves_feedback_intact_and_moderation_can_retry(): void
    {
        $this->withoutVite();
        Queue::fake();
        $this->configureProvider();
        $limited = true;
        Http::fake(function (ClientRequest $request) use (&$limited) {
            if ($limited) {
                $limited = false;

                return Http::response([], 429, ['Retry-After' => '120']);
            }

            return $this->analysisResponse($request, 1, 'needs_review');
        });
        $admin = $this->account('super_admin');
        $author = $this->account('student', 'A');
        $recipient = $this->account('student', 'A');
        $project = DB::table('projects')->insertGetId(['name' => 'Test project']);
        $team = DB::table('teams')->insertGetId(['project_id' => $project, 'name' => 'Test team', 'class_name' => 'A']);
        foreach ([$author, $recipient] as $member) {
            DB::table('team_members')->insert(['project_id' => $project, 'team_id' => $team, 'user_id' => $member->id, 'project_role' => 'developer']);
        }
        $evaluation = app(Evaluation::class);
        $evaluation->open();
        $assignment = DB::table('feedback_private')->where('reviewer_id', $author->id)->first();
        $evaluation->submit($assignment->id, $author->id, 'Supported the team during reviews.', array_fill_keys(array_keys(Evaluation::CRITERIA), 3));
        (new AnalyzeStudent($recipient->id))->handle();
        $this->assertDatabaseCount('feedback', 1);
        $this->assertDatabaseHas('student_reports', ['user_id' => $recipient->id, 'status' => 'queued', 'attempts' => 1]);
        $this->travel(2)->minutes();
        (new AnalyzeStudent($recipient->id))->handle();
        $this->assertDatabaseHas('student_reports', ['user_id' => $recipient->id, 'status' => 'needs_review']);
        $feedback = DB::table('feedback')->value('id');
        $this->actingAs($admin)->post(route('admin.reviewer', $feedback), ['reason' => 'Investigating flagged content'])->assertOk()->assertSee($author->name);
        $this->assertDatabaseCount('reviewer_access_logs', 1);
        $this->post(route('admin.review', $feedback), ['decision' => 'rejected', 'reason' => 'Remove flagged comment'])->assertSessionHasNoErrors();
        (new AnalyzeStudent($recipient->id))->handle();
        $this->assertDatabaseHas('student_reports', ['user_id' => $recipient->id, 'status' => 'ready']);
        $this->assertDatabaseHas('feedback_moderations', ['status' => 'rejected', 'reviewed_by' => $admin->id]);
    }

    public function test_excel_import_reads_the_first_worksheet_and_creates_a_technical_account(): void
    {
        $this->withoutVite();
        $admin = $this->account('super_admin');
        $path = tempnam(sys_get_temp_dir(), 'orange-xlsx-');
        $book = new Spreadsheet;
        try {
            $book->getActiveSheet()->fromArray([
                ['name', 'email', 'role', 'class_name'],
                ['Technical support', 'technical@example.test', 'technical_officer', null],
            ]);
            $book->createSheet()->fromArray([['This sheet is ignored']]);
            (new Xlsx($book))->save($path);
            $file = new UploadedFile($path, 'accounts.xlsx', null, null, true);
            $this->actingAs($admin)->post(route('admin.import.preview'), ['file' => $file])
                ->assertOk()->assertSee('Technical support')->assertDontSee('This sheet is ignored');
            $this->post(route('admin.import.commit'), ['token' => session('import.id')])->assertRedirect(route('admin'));
            $this->assertDatabaseHas('users', [
                'email' => 'technical@example.test', 'role' => 'technical_officer', 'class_name' => null, 'status' => 'invited',
            ]);
        } finally {
            $book->disconnectWorksheets();
            unlink($path);
        }
    }

    public function test_only_the_super_admin_can_publish_the_thanks_text_without_exposing_portraits(): void
    {
        $this->withoutVite();
        $director = $this->account('director');
        $admin = $this->account('super_admin');
        $this->actingAs($director)->post(route('admin.content'), ['thanks' => 'Some other text'])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.content'), [
            'thanks' => "شكرًا على المساندة والعمل معنا.\nأنتم أثرتم في الفريق.",
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->get(route('thanks'))->assertOk()->assertSee('شكرًا على المساندة والعمل معنا.')->assertSee('أنتم أثرتم في الفريق.');
        $this->get('/thanks/photo/left')->assertNotFound();
        $this->get('/thanks/photo/right')->assertNotFound();
    }

    public function test_demo_batch_waits_for_an_admin_click_and_queues_the_cohort_once(): void
    {
        $this->withoutVite();
        Queue::fake();
        $this->partialMock(DemoBatch::class, fn ($mock) => $mock->shouldReceive('enabled')->andReturn(true));
        $admin = $this->account('super_admin');
        $director = $this->account('director');
        $students = User::factory()->count(50)->create(['role' => 'student', 'status' => 'active', 'class_name' => 'A']);
        DB::table('student_reports')->insert($students->map(fn (User $student) => [
            'user_id' => $student->id, 'expected_count' => 12, 'received_count' => 12,
        ])->all());
        DB::table('evaluation_rounds')->where('id', 1)->update(['status' => 'closed', 'release_at' => now()]);

        $this->actingAs($admin)->get(route('admin'))->assertOk()->assertSee('طلب التقارير');
        $this->get(route('admin', ['section' => 'accounts']))->assertOk()->assertSee('rel="next"', false);
        $this->get(route('admin', ['section' => 'accounts', 'role' => 'student']))
            ->assertOk()->assertSee('الصفحة 3')->assertDontSee('الصفحة 4')->assertSee('role=student', false);
        $this->getJson(route('progress'))->assertJson(['ready' => 0, 'total' => 50, 'batch' => ['canStart' => true]]);
        Queue::assertNothingPushed();
        $this->actingAs($director)->post(route('admin.demo.reports'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.demo.reports'))->assertSessionHasNoErrors();
        $this->assertTrue(now()->lt(DB::table('evaluation_rounds')->value('release_at')));
        $this->post(route('admin.demo.reports'))->assertSessionHasErrors('operation');
        $this->assertSame(50, DB::table('student_reports')->where('status', 'queued')->count());
        Queue::assertPushed(AnalyzeStudent::class, 50);
    }

    public function test_admin_can_end_countdown_only_when_all_reports_are_ready(): void
    {
        $this->withoutVite();
        $admin = $this->account('super_admin');
        $student = $this->account('student', 'A');
        DB::table('evaluation_rounds')->where('id', 1)->update(['status' => 'closed', 'release_at' => now()->addMinutes(20)]);
        DB::table('student_reports')->insert(['user_id' => $student->id, 'status' => 'queued', 'expected_count' => 1]);
        $this->actingAs($student)->post(route('admin.release'))->assertForbidden();
        $this->get(route('appreciation'))->assertOk();
        $this->actingAs($admin)->post(route('admin.release'))->assertSessionHasErrors('operation');
        DB::table('student_reports')->where('user_id', $student->id)->update(['status' => 'ready']);
        $this->post(route('admin.release'))->assertSessionHasNoErrors();
        $this->actingAs($student)->getJson(route('progress'))->assertJson(['released' => true, 'ownReady' => true]);
        $this->get(route('appreciation'))->assertOk();
    }

    public function test_coach_can_create_and_delete_teams_only_in_their_own_class(): void
    {
        $this->withoutVite();
        $admin = $this->account('super_admin');
        $coach = $this->account('coach', 'B');
        $student = $this->account('student', 'B');
        $outside = $this->account('student', 'A');
        $project = DB::table('projects')->insertGetId(['name' => 'Project']);
        $otherTeam = DB::table('teams')->insertGetId(['project_id' => $project, 'name' => 'Class A team', 'class_name' => 'A']);
        $data = ['project_id' => $project, 'name' => 'Class B team', 'class_name' => 'A'];

        $this->actingAs($admin)->get(route('admin', ['section' => 'projects']))->assertOk()
            ->assertSeeInOrder(['إضافة مشروع', 'إضافة فريق', 'ربط عضو بفريق', 'استعراض المشاريع والفرق']);
        $this->actingAs($coach)->get(route('teams.setup'))->assertOk()->assertSee($student->name)->assertDontSee($outside->name);
        $this->post(route('teams.setup.store'), $data + ['students' => [$outside->id]])->assertSessionHasErrors('operation');
        $this->post(route('teams.setup.store'), $data + ['students' => [$student->id], 'scrum_master' => $student->id])
            ->assertSessionHasNoErrors();
        $team = DB::table('teams')->where('class_name', 'B')->value('id');
        $this->assertDatabaseHas('team_members', ['team_id' => $team, 'user_id' => $student->id, 'project_role' => 'scrum_master']);
        $this->delete(route('teams.setup.destroy', $otherTeam))->assertForbidden();
        DB::table('evaluation_rounds')->where('id', 1)->update(['status' => 'open']);
        $this->delete(route('teams.setup.destroy', $team))->assertSessionHasErrors('operation');
        DB::table('evaluation_rounds')->where('id', 1)->update(['status' => 'setup']);
        $this->delete(route('teams.setup.destroy', $team))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('teams', ['id' => $team]);
        $this->assertDatabaseHas('users', ['id' => $student->id]);
    }

    public function test_invitation_batch_queues_invited_accounts_and_records_delivery_once(): void
    {
        $this->withoutVite();
        Queue::fake();
        Notification::fake();
        config(['app.url' => 'http://localhost']);
        $admin = $this->account('super_admin');
        $coach = $this->account('coach', 'B');
        $invited = User::factory()->create(['status' => 'invited', 'role' => 'student', 'class_name' => 'B']);
        $this->actingAs($coach)->post(route('admin.accounts.invite'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.accounts.invite'))->assertSessionHasErrors('operation');
        Queue::assertNothingPushed();

        $this->travel(1)->minutes();
        config(['app.url' => 'https://training.example.test/feedback']);
        $this->post(route('admin.accounts.invite'))->assertSessionHasNoErrors();
        Queue::assertPushed(SendAccountInvitation::class, 1);
        $job = Queue::pushed(SendAccountInvitation::class)->sole();
        $this->assertSame($invited->id, $job->accountId);
        $job->handle();
        $job->handle();
        $notification = Notification::sent($invited, AccountInvitation::class)->sole();
        $this->assertStringStartsWith('https://training.example.test/feedback/account/reset/', $notification->toMail($invited)->actionUrl);
        $this->assertNotNull($invited->refresh()->invitation_sent_at);
        Notification::assertNothingSentTo($coach);
    }

    public function test_coach_import_and_named_advice_stay_in_their_class(): void
    {
        $this->withoutVite();
        $coach = $this->account('coach', 'B');
        $student = $this->account('student', 'B');
        $other = $this->account('student', 'A');
        $file = UploadedFile::fake()->createWithContent('students.csv', "name,email\nNew Student,new@example.test\n");

        $this->actingAs($coach)->post(route('admin.import.preview'), ['file' => $file])->assertOk()->assertSee('New Student');
        $this->post(route('admin.import.commit'), ['token' => session('import.id')])->assertRedirect(route('coach.workspace'));
        $this->assertDatabaseHas('users', ['email' => 'new@example.test', 'role' => 'student', 'class_name' => 'B']);
        $this->post(route('coach.projects'), ['name' => 'Section project'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['name' => 'Section project', 'class_name' => 'B']);
        $this->get(route('coach.workspace'))->assertOk()->assertDontSee($other->email);
        $message = 'Try explaining the design decision with a specific example.';
        $this->post(route('coach.advise', $other), compact('message'))->assertForbidden();
        $this->post(route('coach.advise', $student), compact('message'))->assertSessionHasNoErrors();
        $this->actingAs($student)->get(route('coach.advice'))->assertOk()->assertSee($coach->name)->assertSee($message);
        $this->actingAs($other)->get(route('coach.advice'))->assertOk()->assertDontSee($message);
    }

    public function test_a_class_project_with_seven_students_creates_forty_two_assignments(): void
    {
        $project = DB::table('projects')->insertGetId(['name' => 'Irbid project', 'class_name' => 'B']);
        $team = DB::table('teams')->insertGetId(['project_id' => $project, 'name' => 'Irbid team', 'class_name' => 'B']);
        foreach (User::factory()->count(7)->create(['role' => 'student', 'status' => 'active', 'class_name' => 'B']) as $student) {
            DB::table('team_members')->insert(['project_id' => $project, 'team_id' => $team, 'user_id' => $student->id, 'project_role' => 'developer']);
        }
        app(Evaluation::class)->open();
        $this->assertDatabaseCount('feedback_private', 42);
        $this->assertSame(7, DB::table('student_reports')->where('expected_count', 6)->count());
        $this->assertDatabaseCount('class_reports', 1);
    }

    private function account(string $role, ?string $class = null): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'class_name' => $class]);
    }

    private function configureProvider(): void
    {
        Http::preventStrayRequests();
        config([
            'orange360.ai_url' => 'https://model.example.test/chat/completions',
            'orange360.ai_model' => 'mock-model',
            'orange360.ai_requests_per_minute' => 0,
        ]);
    }

    private function analysisResponse(ClientRequest $request, int $count, string $decision = 'approved')
    {
        $entries = json_decode($request['messages'][1]['content'], true, 30, JSON_THROW_ON_ERROR);
        $this->assertCount($count, $entries);
        $this->assertArrayNotHasKey('reviewer_id', $entries[0]);
        $this->assertArrayNotHasKey('student_id', $entries[0]);
        $this->assertStringNotContainsString('test@example.test', $entries[0]['comment']);

        return Http::response(['choices' => [['message' => ['content' => json_encode([
            'moderation' => array_map(fn ($entry) => ['reference' => $entry['reference'], 'decision' => $decision, 'reason' => 'Reviewed'], $entries),
            'summary' => 'Constructive feedback.', 'strengths' => ['Teamwork'], 'improvements' => ['Planning'], 'evidence' => [1],
        ], JSON_THROW_ON_ERROR)]]]]);
    }
}

