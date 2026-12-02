<?php

namespace App\Services;

use App\Models\User;

class Access
{
    public const LEADERS = ['director', 'manager', 'super_admin'];
    public const THANKS_RECIPIENTS = ['coach', 'director', 'manager', 'technical_officer'];
    public const ROLES = [
        'student' => 'طالب', 'coach' => 'كوتش', 'technical_officer' => 'مسؤولة التقنية',
        'director' => 'مدير الأكاديمية', 'manager' => 'مسؤول الأكاديمية', 'super_admin' => 'سوبر أدمن',
    ];

    public static function leads(User $user): bool
    {
        return in_array($user->role, self::LEADERS, true);
    }

    public static function report(User $viewer, User $student): bool
    {
        return $student->role === 'student' && (
            $viewer->id === $student->id || self::leads($viewer) ||
            ($viewer->role === 'coach' && $viewer->class_name !== null && $student->class_name === $viewer->class_name)
        );
    }
}

