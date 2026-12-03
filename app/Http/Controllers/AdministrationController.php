<?php

namespace App\Http\Controllers;

use App\Jobs\SendAccountInvitation;
use App\Models\User;
use App\Services\Access;
use App\Services\DemoBatch;
use App\Services\Evaluation;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdministrationController extends Controller
{
    public function index(Request $request, Evaluation $evaluation)
    {
        $super = $request->user()->role === 'super_admin';
        $round = DB::table('evaluation_rounds')->find(1);
        $sections = ['round' => 'الدفعة والعداد', 'moderation' => 'المراجعة', 'projects' => 'المشاريع والفرق', 'accounts' => 'الحسابات'];
        if ($super) {
            $sections['thanks'] = 'صفحة الشكر';
        }
        $section = $request->query('section', 'round');
        abort_unless(is_string($section) && isset($sections[$section]), 404);
        $filters = match ($section) {
            'projects' => $request->validate([
                'project' => 'nullable|integer|exists:projects,id',
                'class' => 'nullable|in:A,B',
                'role' => ['nullable', Rule::in(array_keys(Evaluation::PROJECT_ROLES))],
                'q' => 'nullable|string|max:120',
            ]),
            'accounts' => $request->validate([
                'q' => 'nullable|string|max:120', 'class' => 'nullable|in:A,B',
                'role' => ['nullable', Rule::in(array_keys(Access::ROLES))], 'status' => 'nullable|in:active,invited,suspended',
            ]),
            'moderation' => $request->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|in:flagged,failed']),
            default => [],
        };
        $search = $filters['q'] ?? null;
        $teams = $section === 'projects' ? DB::table('teams')->join('projects', 'projects.id', '=', 'teams.project_id')
            ->orderBy('projects.name')->orderBy('teams.class_name')->orderBy('teams.name')
            ->get(['teams.*', 'projects.name as project', 'projects.description as project_description']) : collect();
        $members = $section === 'projects' ? DB::table('team_members')->join('users', 'users.id', '=', 'team_members.user_id')
            ->orderBy('users.name')->get(['team_members.*', 'users.name'])->groupBy('team_id') : collect();
        $matchingTeams = $teams->filter(function ($team) use ($filters, $members) {
            $roster = $members->get($team->id, collect());
            return (empty($filters['project']) || $team->project_id === (int) $filters['project'])
                && (empty($filters['class']) || $team->class_name === $filters['class'])
                && (empty($filters['role']) || $roster->contains('project_role', $filters['role']))
                && (empty($filters['q']) || mb_stripos($team->name, $filters['q']) !== false
                    || $roster->contains(fn ($member) => mb_stripos($member->name, $filters['q']) !== false
                        && (empty($filters['role']) || $member->project_role === $filters['role'])));
        });
        $teamPage = LengthAwarePaginator::resolveCurrentPage();
        $paginatedTeams = new LengthAwarePaginator($matchingTeams->forPage($teamPage, 9)->values(), $matchingTeams->count(), 9, $teamPage, [
            'path' => route('admin'), 'query' => ['section' => 'projects'] + $filters,
        ]);

        return view('admin', [
            'super' => $super,
            'section' => $section,
            'sections' => $sections,
            'status' => $evaluation->progress($request->user(), $round),
            'round' => $round,
            'branchMetrics' => $section === 'round' ? [
                'طلاب الفرع' => User::where('role', 'student')->count(),
                'كوتشات الفرع' => User::where('role', 'coach')->count(),
                'المشاريع' => DB::table('projects')->count(),
                'الفرق' => DB::table('teams')->count(),
                'التقييمات المستلمة' => DB::table('feedback_private')->whereNotNull('feedback_id')->count().' / '.DB::table('feedback_private')->count(),
            ] : [],
            'projects' => $section === 'projects' ? DB::table('projects')->orderBy('name')->get() : collect(),
            'teams' => $teams,
            'visibleTeams' => $paginatedTeams->getCollection()->groupBy('project_id'),
            'paginatedTeams' => $paginatedTeams,
            'filters' => $filters,
            'users' => $section === 'accounts' ? User::query()
                ->when($search, fn ($query) => $query->where(fn ($fields) => $fields->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')))
                ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
                ->when($filters['class'] ?? null, fn ($query, $class) => $query->where('class_name', $class))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->orderBy('role')->orderBy('name')->orderBy('id')
                ->paginate(12, ['id', 'name', 'email', 'class_name', 'role', 'status'])->withQueryString() : null,
            'students' => $section === 'projects' && $round->status === 'setup'
                ? User::where('role', 'student')->orderBy('name')->get(['id', 'name', 'class_name']) : collect(),
            'unsentInvites' => $super && $section === 'accounts'
                ? User::where('status', 'invited')->whereNull('invitation_sent_at')->count() : 0,
            'invitationBaseUrl' => $this->invitationBaseUrl(),
            'members' => $members,
            'failed' => $section === 'moderation' && ($filters['status'] ?? null) !== 'flagged'
                ? DB::table('student_reports')->join('users', 'users.id', '=', 'student_reports.user_id')
                ->where('student_reports.status', 'failed')->when($search, fn ($query) => $query->whereLike('users.name', '%'.$search.'%'))
                ->orderBy('users.name')->orderBy('users.id')->paginate(8, ['users.name', 'student_reports.user_id', 'failure'], 'failed_page')->withQueryString() : null,
            'flags' => $section === 'moderation' && ($filters['status'] ?? null) !== 'failed'
                ? DB::table('feedback_moderations as moderation')->join('feedback', 'feedback.id', '=', 'moderation.feedback_id')
                ->join('users', 'users.id', '=', 'feedback.reviewee_id')->where('moderation.status', 'needs_review')
                ->when($search, fn ($query) => $query->whereLike('users.name', '%'.$search.'%'))
                ->orderBy('moderation.feedback_id')->paginate(8, ['moderation.feedback_id', 'moderation.reason', 'feedback.comment', 'users.name'], 'review_page')->withQueryString() : null,
            'content' => $super ? DB::table('site_content')->find(1) : null,
            'batches' => $super ? DB::table('user_import_batches')->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function open(Evaluation $evaluation)
    {
        $evaluation->open();

        return back()->with('notice', 'فُتحت جولة التقييم.');
    }

    public function inviteAccounts(Evaluation $evaluation)
    {
        $baseUrl = $this->invitationBaseUrl();
        $evaluation->require($baseUrl !== null, 'اضبط APP_URL على عنوان الموقع الذي يستطيع الطلاب فتحه من أجهزتهم.');
        $count = 0;
        User::where('status', 'invited')->whereNull('invitation_sent_at')
            ->select('id')->chunkById(100, function ($accounts) use ($baseUrl, &$count) {
                foreach ($accounts as $account) {
                    SendAccountInvitation::dispatch($account->id, $baseUrl, config('orange360.branch'))->delay(now()->addSeconds($count * 2));
                    $count++;
                }
            });

        return back()->with('notice', $count ? 'تمت جدولة '.$count.' دعوة للإرسال بالبريد.' : 'لا توجد حسابات مدعوة بانتظار الإرسال.');
    }

    private function invitationBaseUrl(): ?string
    {
        $url = rtrim((string) config('app.url'), '/');
        $parsed = parse_url($url);
        $host = strtolower($parsed['host'] ?? '');
        if (! in_array($parsed['scheme'] ?? '', ['http', 'https'], true) ||
            $host === '' || $host === 'localhost' || str_starts_with($host, '127.') ||
            in_array($host, ['0.0.0.0', '[::1]', '[::]'], true) ||
            isset($parsed['query']) || isset($parsed['fragment']) || isset($parsed['user'])) {
            return null;
        }

        return $url;
    }

    public function requestDemoReports(DemoBatch $batch, Evaluation $evaluation)
    {
        $count = $batch->start($evaluation);

        return back()->with('notice', 'بدأ طلب '.$count.' تقريرًا. وقت المعالجة ظاهر في لوحة الجولة.');
    }

    public function timer(Request $request, Evaluation $evaluation)
    {
        $data = $request->validate(['minutes' => 'required|integer|min:1|max:120']);
        $evaluation->timer($data['minutes']);

        return back()->with('notice', 'تم تحديث مدة الانتظار.');
    }

    public function releaseEarly(Evaluation $evaluation)
    {
        $evaluation->releaseEarly();

        return back()->with('notice', 'انتهى العدّاد وفُتحت النتائج للطلاب.');
    }

    public function project(Request $request, Evaluation $evaluation)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150|unique:projects,name', 'description' => 'nullable|string|max:3000',
        ]);
        $evaluation->setup(fn () => DB::table('projects')->insert($data + ['created_at' => now(), 'updated_at' => now()]));

        return back()->with('notice', 'أضيف المشروع.');
    }

    public function team(Request $request, Evaluation $evaluation)
    {
        $data = $request->validate([
            'project_id' => 'required|integer|exists:projects,id', 'name' => 'required|string|max:150',
            'class_name' => 'required|in:A,B',
        ]);
        $evaluation->setup(function () use ($data, $evaluation) {
            $projectClass = DB::table('projects')->where('id', $data['project_id'])->value('class_name');
            $evaluation->require(! $projectClass || $projectClass === $data['class_name'], 'هذا المشروع تابع لشعبة ثانية.');
            $evaluation->require(! DB::table('teams')->where($data)->exists(), 'الفريق موجود مسبقًا.');
            DB::table('teams')->insert($data);
        });

        return back()->with('notice', 'أضيف الفريق.');
    }

    public function member(Request $request, Evaluation $evaluation)
    {
        $data = $request->validate([
            'team_id' => 'required|integer|exists:teams,id', 'user_id' => 'required|integer|exists:users,id',
            'project_role' => ['required', Rule::in(array_keys(Evaluation::PROJECT_ROLES))],
        ]);
        $evaluation->setup(function () use ($data, $evaluation) {
            $team = DB::table('teams')->find($data['team_id']);
            $student = User::findOrFail($data['user_id']);
            $evaluation->require($team && $student->role === 'student' && $student->class_name === $team->class_name, 'اختر طالبًا من شعبة الفريق.');

            DB::table('team_members')->updateOrInsert(['project_id' => $team->project_id, 'user_id' => $student->id], [
                'team_id' => $team->id, 'project_role' => $data['project_role'],
            ]);
        });

        return back()->with('notice', 'تم تعيين الطالب للفريق.');
    }

    public function removeMember(int $member, Evaluation $evaluation)
    {
        $evaluation->setup(fn () => DB::table('team_members')->where('id', $member)->delete());

        return back()->with('notice', 'تمت إزالة العضوية.');
    }

    public function account(Request $request, Evaluation $evaluation)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'email' => 'required|email|max:255',
            'role' => ['required', Rule::in(array_diff(array_keys(Access::ROLES), ['super_admin']))],
            'class_name' => 'nullable|required_if:role,student,coach|in:A,B',
        ]);
        $data['email'] = Str::lower($data['email']);
        $data['class_name'] = in_array($data['role'], ['student', 'coach'], true) ? ($data['class_name'] ?? null) : null;
        $evaluation->setup(function () use ($data, $evaluation) {
            $evaluation->require(! User::where('email', $data['email'])->exists(), 'البريد مستخدم مسبقًا.');
            DB::table('users')->insert($data + [
                'password' => Hash::make(Str::random(40)), 'status' => 'invited', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return back()->with('notice', 'أضيف الحساب بانتظار التفعيل.');
    }

    public function accountStatus(Request $request, User $account, Evaluation $evaluation)
    {
        abort_if($account->role === 'super_admin', 403);
        $data = $request->validate(['action' => 'required|in:suspend,restore']);
        DB::transaction(function () use ($data, $account, $evaluation) {
            $round = DB::table('evaluation_rounds')->lockForUpdate()->find(1);
            if ($account->role === 'student' && $round->status === 'open' && $data['action'] === 'suspend') {
                $evaluation->require(! DB::table('feedback_private')->where('reviewer_id', $account->id)->whereNull('feedback_id')->exists(),
                    'أكمل تقييمات الطالب المطلوبة قبل تعليق حسابه.');
            }
            $account->refresh()->forceFill([
                'status' => $data['action'] === 'suspend' ? 'suspended' : ($account->account_activated_at ? 'active' : 'invited'),
                'remember_token' => null,
            ])->save();
        }, 3);

        return back()->with('notice', 'تم تحديث حالة الحساب.');
    }

    public function review(Request $request, int $feedback, Evaluation $evaluation)
    {
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'reason' => 'required|string|max:500']);
        DB::transaction(function () use ($request, $feedback, $data, $evaluation) {
            $student = DB::table('feedback')->where('id', $feedback)->value('reviewee_id');
            abort_unless($student, 404);
            $report = DB::table('student_reports')->where('user_id', $student);
            abort_unless((clone $report)->lockForUpdate()->first()?->status === 'needs_review', 409);
            abort_unless(DB::table('feedback_moderations')->where('feedback_id', $feedback)->where('status', 'needs_review')->update([
                'status' => $data['decision'], 'reason' => $data['reason'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            ]), 409);
            $pending = DB::table('feedback_moderations as moderation')->join('feedback', 'feedback.id', '=', 'moderation.feedback_id')
                ->where('feedback.reviewee_id', $student)->where('moderation.status', 'needs_review')->exists();
            if (! $pending) {
                $report->update(['status' => 'queued', 'attempts' => 0, 'available_at' => now()]);
                $evaluation->dispatch($student);
            }
        }, 3);

        return back()->with('notice', 'تم حفظ قرار المراجعة.');
    }

    public function retry(int $student, Evaluation $evaluation)
    {
        abort_unless(DB::table('student_reports')->where('user_id', $student)->where('status', 'failed')->update([
            'status' => 'queued', 'attempts' => 0, 'available_at' => now(), 'failure' => null,
        ]), 409);
        $evaluation->dispatch($student);

        return back()->with('notice', 'أعيد التقرير إلى طابور التحليل.');
    }

    public function reviewer(Request $request, int $feedback)
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:500']);
        $identity = DB::transaction(function () use ($request, $feedback, $data) {
            $identity = DB::table('feedback_private as assignment')->join('users', 'users.id', '=', 'assignment.reviewer_id')
                ->where('assignment.feedback_id', $feedback)->value('users.name');
            abort_unless($identity, 404);
            DB::table('reviewer_access_logs')->insert([
                'accessed_by' => $request->user()->id, 'feedback_id' => $feedback, 'reason' => $data['reason'], 'created_at' => now(),
            ]);

            return $identity;
        });

        return view('reviewer', ['identity' => $identity, 'feedback' => $feedback]);
    }

    public function content(Request $request)
    {
        $data = $request->validate(['thanks' => 'required|string|max:4000']);
        DB::table('site_content')->where('id', 1)->update($data);

        return back()->with('notice', 'تم تحديث صفحة الشكر.');
    }
}

