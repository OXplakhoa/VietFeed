<?php

namespace App\Support;

use Illuminate\Support\Str;

class ArticleSlug
{
    public static function base(string $title): string
    {
        $slug = Str::slug($title);

        return preg_match('/[a-z0-9]{3,}/', $slug) === 1 ? $slug : 'bai-viet';
    }
}
