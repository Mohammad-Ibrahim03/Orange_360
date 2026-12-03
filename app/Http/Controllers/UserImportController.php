<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\Evaluation;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use ZipArchive;

class UserImportController extends Controller
{
    public function preview(Request $request)
    {
        $coachClass = $this->coachClass($request);
        $file = $request->validate(['file' => 'required|file|extensions:xlsx,csv|max:1024'])['file'];
        $type = strtolower($file->getClientOriginalExtension());
        $reader = IOFactory::createReader($type === 'xlsx' ? 'Xlsx' : 'Csv');
        $sheet = null;
        try {
            if ($type === 'xlsx') {
                $this->checkArchive($file->getPathname());
            }
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return in_array($columnAddress, ['A', 'B', 'C', 'D'], true) && $row <= 202;
                }
            });
            $info = $reader->listWorksheetInfo($file->getPathname())[0];
            if ($type === 'xlsx') {
                $reader->setLoadSheetsOnly($info['worksheetName']);
            }
            if ($info['totalRows'] > 201) {
                throw ValidationException::withMessages(['file' => 'الحد الأقصى 200 صف بيانات.']);
            }
            $sheet = $reader->load($file->getPathname());
            $rows = $sheet->getSheet(0)->rangeToArray('A1:D'.$sheet->getSheet(0)->getHighestDataRow(), null, false, false);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'تعذّرت قراءة الملف. استخدم ملف XLSX أو CSV صالحًا بحجم مناسب.']);
        } finally {
            $sheet?->disconnectWorksheets();
        }

        $header = array_map(fn ($value) => strtolower(trim((string) $value, "\xEF\xBB\xBF \t\r\n")), array_shift($rows) ?? []);
        $roles = array_diff(array_keys(Access::ROLES), ['super_admin']);
        abort_unless(count($header) === 4, 422);
        $compact = $coachClass && $header === ['name', 'email', '', ''];
        if ((! $compact && $header !== ['name', 'email', 'role', 'class_name']) || count($rows) > 200) {
            throw ValidationException::withMessages(['file' => 'الأعمدة المطلوبة بالترتيب name, email, role, class_name والحد الأقصى 200 صف.']);
        }

        $preview = [];
        $existing = User::pluck('email')->map(fn ($email) => Str::lower($email))->flip();
        $seen = [];
        foreach ($rows as $index => $row) {
            $values = array_map(fn ($value) => trim((string) $value), $row);
            if (! implode('', $values)) {
                continue;
            }
            [$name, $email, $role, $class] = $values;
            $email = Str::lower($email);
            $role = Str::lower($role);
            if ($compact) {
                $role = 'student';
                $class = $coachClass;
            }
            $class = in_array($role, ['student', 'coach'], true) ? Str::upper($class) : null;
            $data = ['name' => $name, 'email' => $email, 'role' => $role, 'class_name' => $class];
            $validation = Validator::make($data, [
                'name' => 'required|string|max:150', 'email' => 'required|email|max:255',
                'role' => ['required', Rule::in($coachClass ? ['student'] : $roles)],
                'class_name' => ['nullable', 'required_if:role,student,coach', Rule::in($coachClass ? [$coachClass] : ['A', 'B'])],
            ]);
            $state = $validation->fails() ? 'invalid' : (($existing->has($email) || isset($seen[$email])) ? 'duplicate' : 'new');
            if ($state === 'new') {
                $seen[$email] = true;
            }
            $preview[] = ['line' => $index + 2, 'state' => $state, 'data' => $data];
        }

        $id = Str::random(32);
        $request->session()->put('import', [
            'id' => $id, 'name' => Str::limit($file->getClientOriginalName(), 240, ''), 'rows' => $preview,
            'account' => $request->user()->id, 'class' => $coachClass,
        ]);

        return $this->showPreview($request);
    }

    public function showPreview(Request $request)
    {
        $coachClass = $this->coachClass($request);
        $preview = $request->session()->get('import');
        abort_unless($preview && ($preview['account'] ?? null) === $request->user()->id && $preview['class'] === $coachClass, 404);
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'state' => 'nullable|in:new,duplicate,invalid']);
        $rows = collect($preview['rows'])->filter(fn ($row) =>
            (empty($filters['state']) || $row['state'] === $filters['state'])
            && (empty($filters['q']) || mb_stripos($row['data']['name'].' '.$row['data']['email'], $filters['q']) !== false));
        $page = LengthAwarePaginator::resolveCurrentPage();
        $pagination = new LengthAwarePaginator($rows->forPage($page, 12)->values(), $rows->count(), 12, $page, [
            'path' => route('admin.import.show'), 'query' => $filters,
        ]);

        return view('import', ['rows' => $pagination, 'token' => $preview['id'], 'filters' => $filters, 'total' => count($preview['rows']), 'coachImport' => $coachClass !== null]);
    }

    public function commit(Request $request, Evaluation $evaluation)
    {
        $coachClass = $this->coachClass($request);
        $preview = $request->session()->get('import');
        abort_unless($preview && ($preview['account'] ?? null) === $request->user()->id && $preview['class'] === $coachClass
            && hash_equals($preview['id'], (string) $request->input('token')), 419);
        // Invited accounts can authenticate only after the activation link replaces this credential.
        $placeholder = Hash::make(Str::random(64));
        $evaluation->setup(function () use ($request, $preview, $placeholder) {
            $imported = $skipped = $failed = 0;
            $existing = User::pluck('email')->map(fn ($email) => Str::lower($email))->flip();
            $rows = [];
            foreach ($preview['rows'] as $row) {
                $data = $row['data'];
                if ($row['state'] === 'invalid') {
                    $failed++;
                } elseif ($row['state'] === 'duplicate' || $existing->has($data['email'])) {
                    $skipped++;
                } else {
                    $rows[] = $data + [
                        'status' => 'invited', 'password' => $placeholder,
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                    $existing->put($data['email'], true);
                    $imported++;
                }
            }
            if ($rows) {
                DB::table('users')->insert($rows);
            }
            DB::table('user_import_batches')->insert([
                'uploaded_by' => $request->user()->id, 'filename' => $preview['name'], 'total_rows' => count($preview['rows']),
                'imported_rows' => $imported, 'skipped_rows' => $skipped, 'failed_rows' => $failed, 'created_at' => now(),
            ]);
        });
        $request->session()->forget('import');

        return redirect()->route($coachClass ? 'coach.workspace' : 'admin')->with('notice', 'تم حفظ نتيجة الاستيراد.');
    }

    private function coachClass(Request $request): ?string
    {
        $user = $request->user();
        if ($user->role === 'super_admin') {
            return null;
        }
        abort_unless($user->role === 'coach' && $user->class_name, 403);

        return $user->class_name;
    }

    private function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Invalid workbook.');
        }
        try {
            $size = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $size += $zip->statIndex($index)['size'];
                if ($size > 10 * 1024 * 1024 || $zip->numFiles > 120) {
                    throw new \RuntimeException('Workbook exceeds processing limits.');
                }
            }
        } finally {
            $zip->close();
        }
    }
}

