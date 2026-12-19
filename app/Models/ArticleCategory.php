<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArticleCategory extends Model
{
    protected $fillable = [
        'slug',
        'name_en',
        'name_bn',
        'description_en',
        'description_bn',
    ];

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $value = $this->getAttribute($field.'_'.$locale);

        return filled($value) ? $value : $this->getAttribute($field.'_en');
    }
}
