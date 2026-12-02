<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class FeedbackText
{
    private array $patterns;

    public function __construct()
    {
        $names = DB::table('users')->pluck('name')->map(fn ($name) => preg_quote(trim($name), '~'))
            ->filter(fn ($name) => mb_strlen($name) >= 3)
            ->sortByDesc(fn ($name) => mb_strlen($name))->values();

        $this->patterns = [
            '~[\pL\pN._%+\-]+@[\pL\pN.\-]+\.[\pL]{2,}~ui',
            '~(?<![\pL\pN])\+?(?:\p{Nd}[\s().\-]*){7,}\p{Nd}(?![\pL\pN])~u',
        ];
        if ($names->isNotEmpty()) {
            $this->patterns[] = '~(?<![\pL\pN])(?:'.$names->implode('|').')(?![\pL\pN])~ui';
        }
    }

    public function redact(string $text): string
    {
        return preg_replace($this->patterns, '[محجوب]', $text) ?? '[محجوب]';
    }

    public function redactList(array $items): array
    {
        return array_map($this->redact(...), $items);
    }
}

