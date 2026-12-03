<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Evaluation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CoachWorkspaceController extends Controller
{
    public function index(Request $request)
    {
        $coach = $this->coach($request);
        $filters = $request->validate(['q' => 'nullable|string|max:120']);
        $students = User::where('role', 'student')->where('class_name', $coach->class_name);
        $active = (clone $students)->where('status', 'active')->count();
        $projects = DB::table('projects')->where(fn ($query) => $query->whereNull('class_name')->orWhere('class_name', $coach->class_name));
        $assignments = DB::table('feedback_private as f')->join('teams', 'teams.id', '=', 'f.team_id')->where('teams.class_name', $coach->class_name);

        return view('coach-workspace', [
            'metrics' => [
                'حسابات الطلاب المفعّلة' => $active.' / '.(clone $students)->count(),
                'المشاريع' => $projects->count(),
                'الفرق' => DB::table('teams')->where('class_name', $coach->class_name)->count(),
                'التقييمات المرسلة' => (clone $assignments)->whereNotNull('f.feedback_id')->count().' / '.$assignments->count(),
                'تقارير جاهزة' => DB::table('student_reports')->where('status', 'ready')->whereIn('user_id', (clone $students)->select('id'))->count(),
                'نصائح أرسلتها' => DB::table('coach_advice')->where('coach_id', $coach->id)->count(),
            ],
            'round' => DB::table('evaluation_rounds')->find(1),
            'students' => (clone $students)->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($fields) =>
                $fields->whereLike('name', '%'.$term.'%')->orWhereLike('email', '%'.$term.'%')))
                ->orderBy('name')->orderBy('id')->paginate(12, ['id', 'name', 'email', 'status'])->withQueryString(),
            'filters' => $filters,
            'coach' => $coach,
        ]);
    }

    public function addStudent(Request $request, Evaluation $evaluation)
    {
        $coach = $this->coach($request);
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:255']);
        $email = Str::lower($data['email']);
        $evaluation->setup(function () use ($coach, $data, $email, $evaluation) {
            $evaluation->require(! User::where('email', $email)->exists(), 'هذا البريد مسجّل في الفرع.');
            (new User)->forceFill([
                'name' => $data['name'], 'email' => $email, 'role' => 'student',
                'class_name' => $coach->class_name, 'status' => 'invited', 'password' => Str::random(40),
            ])->save();
        });

        return back()->with('notice', 'أضيف الطالب لشعبتك. بإمكانه طلب رابط التفعيل من صفحة الدخول.');
    }

    public function addProject(Request $request, Evaluation $evaluation)
    {
        $coach = $this->coach($request);
        $data = $request->validate(['name' => 'required|string|max:150', 'description' => 'nullable|string|max:3000']);
        $evaluation->setup(function () use ($coach, $data, $evaluation) {
            $evaluation->require(! DB::table('projects')->where('name', $data['name'])->exists(), 'اسم المشروع مستخدم في الفرع.');
            DB::table('projects')->insert($data + ['class_name' => $coach->class_name, 'created_at' => now(), 'updated_at' => now()]);
        });

        return back()->with('notice', 'أضيف المشروع لشعبتك.');
    }

    public function advise(Request $request, User $student)
    {
        $coach = $this->coach($request);
        abort_unless($student->role === 'student' && $student->class_name === $coach->class_name, 403);
        $data = $request->validate(['message' => 'required|string|min:10|max:3000']);
        DB::table('coach_advice')->insert([
            'coach_id' => $coach->id, 'student_id' => $student->id, 'message' => $data['message'], 'created_at' => now(),
        ]);

        return back()->with('notice', 'أُرسلت النصيحة للطالب باسمك.');
    }

    public function inbox(Request $request)
    {
        abort_unless($request->user()->role === 'student', 403);
        $notes = DB::table('coach_advice as advice')->join('users', 'users.id', '=', 'advice.coach_id')
            ->where('advice.student_id', $request->user()->id)->orderByDesc('advice.id')
            ->paginate(9, ['users.name', 'advice.message', 'advice.created_at']);

        return view('coach-advice', compact('notes'));
    }

    private function coach(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->role === 'coach' && $user->class_name, 403);

        return $user;
    }
}
