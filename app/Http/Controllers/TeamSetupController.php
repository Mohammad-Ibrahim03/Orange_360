<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\Evaluation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamSetupController extends Controller
{
    public function index(Request $request)
    {
        $coach = $this->authorizeManager($request);
        $filters = $request->validate(['project' => 'nullable|integer|exists:projects,id', 'class' => 'nullable|in:A,B', 'q' => 'nullable|string|max:120']);
        $class = $coach ? $request->user()->class_name : ($filters['class'] ?? null);
        $teams = DB::table('teams')->join('projects', 'projects.id', '=', 'teams.project_id')
            ->when($class, fn ($query) => $query->where('teams.class_name', $class))
            ->when($filters['project'] ?? null, fn ($query, $project) => $query->where('teams.project_id', $project))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereLike('teams.name', '%'.$search.'%'))
            ->orderBy('projects.name')->orderBy('teams.name')->orderBy('teams.id')
            ->paginate(9, ['teams.*', 'projects.name as project'])->withQueryString();

        return view('team-setup', [
            'round' => DB::table('evaluation_rounds')->find(1), 'teams' => $teams, 'coach' => $coach,
            'class' => $class, 'filters' => $filters,
            'projects' => DB::table('projects')->when($coach, fn ($query) => $query->where(fn ($project) => $project
                ->whereNull('class_name')->orWhere('class_name', $class)))->orderBy('name')->pluck('name', 'id'),
            'students' => User::where('role', 'student')->where('status', '!=', 'suspended')
                ->when($coach, fn ($query) => $query->where('class_name', $class))
                ->orderBy('name')->get(['id', 'name', 'class_name']),
            'members' => DB::table('team_members')->join('users', 'users.id', '=', 'team_members.user_id')
                ->whereIn('team_id', $teams->pluck('id'))->orderBy('users.name')
                ->get(['team_members.*', 'users.name'])->groupBy('team_id'),
        ]);
    }

    public function store(Request $request, Evaluation $evaluation)
    {
        $coach = $this->authorizeManager($request);
        $data = $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'name' => 'required|string|max:150',
            'class_name' => [$coach ? 'nullable' : 'required', Rule::in(['A', 'B'])],
            'students' => 'nullable|array|max:50',
            'students.*' => 'required|integer|distinct',
            'scrum_master' => 'nullable|integer',
            'product_owner' => 'nullable|integer|different:scrum_master',
        ]);
        $class = $coach ? $request->user()->class_name : $data['class_name'];
        $evaluation->setup(function () use ($data, $class, $evaluation) {
            $project = (int) $data['project_id'];
            $projectClass = DB::table('projects')->where('id', $project)->value('class_name');
            $evaluation->require(! $projectClass || $projectClass === $class, 'هذا المشروع تابع لشعبة ثانية.');
            $students = array_map('intval', $data['students'] ?? []);
            $scrum = (int) ($data['scrum_master'] ?? 0);
            $owner = (int) ($data['product_owner'] ?? 0);
            $evaluation->require((! $scrum || in_array($scrum, $students, true)) &&
                (! $owner || in_array($owner, $students, true)), 'اختَر مسؤولَي الأدوار من قائمة الأعضاء المحددين.');
            $evaluation->require(User::whereIn('id', $students)->where('role', 'student')->where('class_name', $class)
                ->where('status', '!=', 'suspended')->count() === count($students), 'اختَر طلابًا من الشعبة المحددة فقط.');
            $evaluation->require(! DB::table('team_members')->where('project_id', $project)->whereIn('user_id', $students)->exists(),
                'أحد الطلاب المحددين موجود بفريق في هذا المشروع. راجع العضويات قبل الحفظ.');

            $fields = ['project_id' => $project, 'name' => $data['name'], 'class_name' => $class];
            $evaluation->require(! DB::table('teams')->where($fields)->exists(), 'يوجد فريق بهذا الاسم في المشروع والشعبة.');
            $team = DB::table('teams')->insertGetId($fields);
            if ($students) {
                DB::table('team_members')->insert(array_map(fn (int $student) => [
                    'team_id' => $team, 'project_id' => $project, 'user_id' => $student,
                    'project_role' => match ($student) {
                        $scrum => 'scrum_master',
                        $owner => 'product_owner',
                        default => 'developer',
                    },
                ], $students));
            }
        });

        return redirect()->route('teams.setup')->with('notice', 'تم إنشاء الفريق.');
    }

    public function destroy(Request $request, int $team, Evaluation $evaluation)
    {
        $coach = $this->authorizeManager($request);
        $evaluation->setup(function () use ($request, $coach, $team) {
            $record = DB::table('teams')->find($team);
            abort_unless($record, 404);
            abort_if($coach && $record->class_name !== $request->user()->class_name, 403);
            DB::table('team_members')->where('team_id', $team)->delete();
            DB::table('teams')->where('id', $team)->delete();
        });

        return back()->with('notice', 'تم حذف الفريق وعضوياته من المشروع.');
    }

    private function authorizeManager(Request $request): bool
    {
        $user = $request->user();
        $coach = $user->role === 'coach' && in_array($user->class_name, ['A', 'B'], true);
        abort_unless($coach || Access::leads($user), 403);

        return $coach;
    }
}

