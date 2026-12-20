<?php

namespace App\Models;

use Database\Factories\ContentEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'type', 'slug', 'title', 'body', 'summary', 'image', 'seo_title',
    'seo_description', 'social_image', 'hero_slides', 'status', 'published_at', 'source_id', 'category', 'tags',
    'header_image', 'image_position_x', 'image_position_y', 'body_image_overrides',
    'display_options', 'author_ids', 'is_featured', 'is_sticky',
])]
class ContentEntry extends Model
{
    /** @use HasFactory<ContentEntryFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'display_options' => 'array',
            'author_ids' => 'array',
            'is_featured' => 'boolean',
            'is_sticky' => 'boolean',
            'tags' => 'array',
            'hero_slides' => 'array',
            'body_image_overrides' => 'array',
            'image_position_x' => 'integer',
            'image_position_y' => 'integer',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(function (Builder $query): void {
                $query->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }
}
