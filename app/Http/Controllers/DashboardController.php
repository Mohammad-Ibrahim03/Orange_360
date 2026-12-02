<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\Evaluation;
use App\Services\FeedbackText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request, Evaluation $evaluation)
    {
        $user = $request->user();
        $round = DB::table('evaluation_rounds')->find(1);
        $tasks = collect();
        $taskFilters = [];
        if ($user->role === 'student') {
            $tasks = DB::table('feedback_private as assignment')
                ->join('users', 'users.id', '=', 'assignment.reviewee_id')
                ->join('teams', 'teams.id', '=', 'assignment.team_id')
                ->join('projects', 'projects.id', '=', 'teams.project_id')
                ->where('assignment.reviewer_id', $user->id)
                ->orderBy('projects.id')->orderBy('users.name')
                ->get(['assignment.id', 'assignment.feedback_id', 'users.name', 'projects.id as project_id', 'projects.name as project', 'teams.name as team']);
            $taskFilters = $request->validate(['project' => 'nullable|integer|min:1', 'status' => 'nullable|in:pending,sent', 'q' => 'nullable|string|max:120']);
        }
        $visibleTasks = $tasks->filter(fn ($task) =>
            (empty($taskFilters['project']) || $task->project_id === (int) $taskFilters['project'])
            && (empty($taskFilters['status']) || ($taskFilters['status'] === 'sent') === ($task->feedback_id !== null))
            && (empty($taskFilters['q']) || mb_stripos($task->name, $taskFilters['q']) !== false));

        return view('dashboard', [
            'round' => $round, 'tasks' => $tasks, 'status' => $evaluation->progress($user, $round),
            'visibleTasks' => $visibleTasks, 'taskFilters' => $taskFilters,
            'thanks' => DB::table('site_content')->where('id', 1)->value('thanks'),
            'inboxCount' => $user->role !== 'student' && $user->role !== 'super_admin'
                ? DB::table('appreciation_messages')->where('recipient_id', $user->id)->count() : null,
            'classCount' => $user->role === 'coach'
                ? User::where('role', 'student')->where('class_name', $user->class_name)->count() : null,
        ]);
    }

    public function status(Request $request, Evaluation $evaluation)
    {
        abort_unless($request->user()->role === 'student' || Access::leads($request->user()), 403);

        return response()->json($evaluation->progress($request->user()));
    }

    public function feedback(Request $request, int $assignment, Evaluation $evaluation)
    {
        abort_unless($request->user()->role === 'student', 403);
        $rules = ['comment' => 'required|string|min:10|max:2000'];
        foreach (Evaluation::CRITERIA as $criterion => $label) {
            $rules["scores.$criterion"] = 'required|integer|between:1,5';
        }
        try {
            $data = $request->validate($rules);
            $evaluation->submit($assignment, $request->user()->id, $data['comment'], $data['scores']);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $request->session()->flash('failedAssignment', $assignment);
            throw $exception;
        }

        return redirect()->route('dashboard')->with('notice', 'تم حفظ تقييمك.');
    }

    public function appreciation(Request $request)
    {
        $user = $request->user();
        $filters = $request->validate(['q' => 'nullable|string|max:120']);
        $inbox = DB::table('appreciation_messages as message')->join('users', 'users.id', '=', 'message.sender_id')
            ->where('message.recipient_id', $user->id)
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(fn ($fields) => $fields
                ->whereLike('users.name', '%'.$search.'%')->orWhereLike('message.message', '%'.$search.'%')))
            ->latest('message.id')->paginate(9, ['users.name', 'message.message', 'message.created_at'])->withQueryString();

        return view('appreciation', [
            'inbox' => $inbox,
            'filters' => $filters,
            'recipients' => $user->role === 'student'
                ? User::whereIn('role', Access::THANKS_RECIPIENTS)->where('status', '!=', 'suspended')->orderBy('name')->get(['id', 'name', 'role'])
                : collect(),
        ]);
    }

    public function sendAppreciation(Request $request)
    {
        abort_unless($request->user()->role === 'student', 403);
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', Rule::exists('users', 'id')->whereIn('role', Access::THANKS_RECIPIENTS)->whereNot('status', 'suspended')],
            'message' => 'required|string|min:5|max:2000',
        ]);
        DB::table('appreciation_messages')->insert($data + ['sender_id' => $request->user()->id, 'created_at' => now()]);

        return back()->with('notice', 'وصلت رسالتك إلى صندوق المستلم.');
    }

    public function reports(Request $request)
    {
        $user = $request->user();
        abort_unless(Access::leads($user) || $user->role === 'coach', 403);
        abort_if($user->role === 'coach' && $user->class_name === null, 403);
        $canRead = Access::leads($user) || $this->released();
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'class' => 'nullable|in:A,B',
            'project' => 'nullable|integer|exists:projects,id',
            'status' => 'nullable|in:ready,collecting,queued,running,needs_review,failed',
        ]);
        $students = User::where('role', 'student')
            ->when($user->role === 'coach', fn ($query) => $query->where('class_name', $user->class_name))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereLike('name', '%'.$search.'%'))
            ->when($filters['class'] ?? null, fn ($query, $class) => $query->where('class_name', $class))
            ->when($filters['project'] ?? null, fn ($query, $project) => $query->whereIn('id', DB::table('team_members')->select('user_id')->where('project_id', $project)))
            ->when($canRead && !empty($filters['status']), fn ($query) => $query->whereIn('id', DB::table('student_reports')->select('user_id')->where('status', $filters['status'])))
            ->orderBy('class_name')->orderBy('name')->orderBy('id')->paginate(12, ['id', 'name', 'class_name'])->withQueryString();

        $reports = $canRead
            ? DB::table('student_reports')->whereIn('user_id', $students->pluck('id'))->get(['user_id', 'status'])->keyBy('user_id')
            : collect();

        $classes = [];
        if ($canRead) {
            $summaries = DB::table('class_reports')->whereNotNull('generated_at')
                ->when($user->role === 'coach', fn ($query) => $query->where('class_name', $user->class_name))
                ->when($filters['class'] ?? null, fn ($query, $class) => $query->where('class_name', $class))
                ->when($filters['project'] ?? null, fn ($query, $project) => $query->where('project_id', $project))
                ->orderBy('class_name')->orderBy('project_id')->get();
            foreach ($summaries as $summary) {
                $classes[$summary->class_name][$summary->project_id] = json_decode($summary->statistics, true);
            }
        }

        return view('reports', compact('students', 'reports', 'classes', 'canRead', 'filters') + [
            'projects' => DB::table('projects')->pluck('name', 'id'),
        ]);
    }

    public function report(Request $request, User $student)
    {
        $viewer = $request->user();
        abort_unless(Access::report($viewer, $student), 403);
        if (! Access::leads($viewer) && ! $this->released()) {
            return redirect()->route('dashboard');
        }

        $report = DB::table('student_reports')->where('user_id', $student->id)->first();
        $analysis = $report?->status === 'ready' ? json_decode($report->analysis, true) : null;
        $comments = null;
        $pointFilters = $request->validate(['project' => 'nullable|integer|exists:projects,id', 'cited' => 'nullable|in:1']);
        if ($analysis) {
            $text = new FeedbackText;
            $comments = DB::table('feedback')
                ->join('feedback_moderations as moderation', 'moderation.feedback_id', '=', 'feedback.id')
                ->join('teams', 'teams.id', '=', 'feedback.team_id')
                ->join('projects', 'projects.id', '=', 'teams.project_id')
                ->where('feedback.reviewee_id', $student->id)->where('moderation.status', 'approved')
                ->when($pointFilters['project'] ?? null, fn ($query, $project) => $query->where('projects.id', $project))
                ->when(!empty($pointFilters['cited']), fn ($query) => $query->whereIn('feedback.id', $analysis['evidence']))
                ->orderBy('projects.name')->orderBy('feedback.comment')->orderBy('feedback.id')
                ->paginate(6, ['feedback.id', 'feedback.comment', 'projects.name as project'], 'notes_page')->withQueryString()
                ->through(function ($entry) use ($text, $analysis) {
                    $entry->comment = $text->redact($entry->comment);
                    $entry->cited = in_array($entry->id, $analysis['evidence'], true);

                    return $entry;
                });
        }

        return view('report', compact('student', 'report', 'analysis', 'comments', 'pointFilters') + [
            'statistics' => $analysis ? json_decode($report->statistics, true) : [],
            'projects' => DB::table('projects')->pluck('name', 'id'),
        ]);
    }

    private function released(): bool
    {
        $release = DB::table('evaluation_rounds')->where('id', 1)->value('release_at');

        return $release && now()->gte($release);
    }

}

