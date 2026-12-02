<?php

use App\Models\User;
use App\Services\DemoBatch;
use App\Services\Evaluation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('orange:database', function () {
    $connection = DB::connection();
    $database = $connection->getDatabaseName();

    if ($connection->getDriverName() !== 'mysql' || ! preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $database)) {
        $this->error('Configure a valid MySQL database name in .env.');

        return 1;
    }

    config(['database.connections.orange_provision' => array_replace($connection->getConfig(), ['database' => '', 'url' => null])]);
    DB::connection('orange_provision')->statement('CREATE DATABASE IF NOT EXISTS `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $this->info('Database is available.');

    return 0;
})->purpose('Create the configured MySQL database if it is missing');

Artisan::command('orange:admin {email} {--name=Orange Administrator}', function () {
    $email = Str::lower($this->argument('email'));
    $password = $this->secret('Password (minimum 12 characters)');
    $validation = Validator::make(['email' => $email, 'password' => $password, 'name' => $this->option('name')], [
        'email' => 'required|email|max:255|unique:users,email',
        'password' => ['required', 'string', 'max:72', Password::min(12)],
        'name' => 'required|string|max:150',
    ]);
    if ($validation->fails()) {
        $this->error($validation->errors()->first());

        return 1;
    }
    (new User)->forceFill([
        'name' => $this->option('name'), 'email' => $email, 'password' => $password,
        'role' => 'super_admin', 'status' => 'active', 'account_activated_at' => now(), 'email_verified_at' => now(),
    ])->save();
    $this->info('Super admin created.');

    return 0;
})->purpose('Create the first active super admin without storing its password in source');

Artisan::command('orange:recover-analysis', function (Evaluation $evaluation) {
    $expired = DB::table('student_reports')->where('status', 'running')->where('started_at', '<=', now()->subMinutes(3));
    (clone $expired)->where('attempts', '>=', 6)->update([
        'status' => 'failed', 'lease' => null, 'failure' => 'توقّف عامل التحليل قبل حفظ التقرير.', 'analysis_finished_at' => now(),
    ]);
    (clone $expired)->where('attempts', '<', 6)->update([
        'status' => 'queued', 'lease' => null, 'available_at' => now(),
    ]);
    DB::table('student_reports')->where('status', 'queued')->where('available_at', '<=', now())
        ->select('user_id')->chunkById(50, function ($reports) use ($evaluation) {
            foreach ($reports as $report) {
                $evaluation->dispatch($report->user_id);
            }
        }, 'user_id');
})->purpose('Recover interrupted or missing analysis jobs');

Schedule::command('orange:recover-analysis')->everyMinute()->withoutOverlapping(3);

Artisan::command('orange:reset-demo-reports', function (DemoBatch $demo, Evaluation $evaluation) {
    $demo->reset($evaluation);
    $this->info('Demo reports reset. The batch will start only from the admin dashboard.');
})->purpose('Reset the 50 local demo reports without sending requests');

