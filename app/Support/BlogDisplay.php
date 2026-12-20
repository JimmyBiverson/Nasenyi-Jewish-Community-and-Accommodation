<?php

namespace App\Support;

use App\Models\ContentEntry;
use App\Models\SiteSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BlogDisplay
{
    public const FIELDS = [
        'published' => 'Publication date', 'updated' => 'Last updated date', 'category' => 'Category',
        'tags' => 'Tags', 'author' => 'Authors', 'image' => 'Featured image', 'excerpt' => 'Excerpt',
        'reading' => 'Reading time', 'related' => 'Related posts', 'more' => 'Read story link',
    ];

    public const LAYOUTS = ['grid', 'list', 'masonry', 'carousel', 'featured'];

    public static function defaults(): array
    {
        return ['published' => true, 'updated' => false, 'category' => true, 'tags' => true,
            'author' => false, 'image' => true, 'excerpt' => true, 'reading' => false, 'related' => false, 'more' => true];
    }

    public static function settings(): array
    {
        return (array) json_decode((string) SiteSetting::where('key', 'blog_display')->value('value'), true);
    }

    public static function reusableBlocks(): array
    {
        return (array) json_decode((string) SiteSetting::where('key', 'blog_reusable_blocks')->value('value'), true);
    }

    public static function block(string $name): array
    {
        return (self::settings()[$name] ?? []) + ['layout' => 'grid', 'count' => $name === 'home' ? 3 : 12,
            'desktop' => 3, 'tablet' => 2, 'mobile' => 1, 'category' => '', 'tag' => '', 'order' => 'newest',
            'ids' => [], 'fit' => 'cover', 'ratio' => 'auto', 'pagination' => $name === 'updates', 'gap' => 24,
            'excerpt_length' => 140, 'custom' => false];
    }

    public static function visible(ContentEntry $post, string $field, array $settings, array $section = [], ?bool $default = null): bool
    {
        foreach ([$post->display_options[$field] ?? null, $section[$field] ?? null] as $override) {
            if ($override === 'show' || $override === 'hide') {
                return $override === 'show';
            }
        }

        return (bool) ($settings[$field] ?? $default ?? self::defaults()[$field]);
    }

    public static function categoryNavigationVisible(array $block): bool
    {
        $section = $block['metadata']['category'] ?? null;

        return match ($section) {
            'show' => true,
            'hide' => false,
            default => (bool) (self::settings()['global']['category'] ?? self::defaults()['category']),
        };
    }

    public static function category(Builder $query, string $category): Builder
    {
        $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $category).' › %';

        return $query->where(fn (Builder $group) => $group->where('category', $category)->orWhereRaw("category like ? escape '!'", [$prefix]));
    }

    public static function categories(iterable $paths): Collection
    {
        return collect($paths)->flatMap(function (string $path): array {
            $pieces = explode(' › ', $path);
            $parents = [];
            while ($pieces !== []) {
                $parents[] = implode(' › ', $pieces);
                array_pop($pieces);
            }

            return $parents;
        })->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public static function posts(array $block): Builder
    {
        $query = ContentEntry::published()->where('type', 'post')
            ->when($block['category'], fn (Builder $query, string $category) => self::category($query, $category))
            ->when($block['tag'], fn (Builder $query, string $tag) => $query->whereJsonContains('tags', $tag))
            ->orderByDesc('is_sticky');

        if ($block['ids'] !== []) {
            $ids = array_values(array_unique(array_map('intval', $block['ids'])));
            $cases = implode(' ', array_map(fn (int $id, int $position) => "when {$id} then {$position}", $ids, array_keys($ids)));

            return $query->reorder()->whereIn('id', $ids)->orderByRaw("case id {$cases} else ".count($ids).' end');
        }

        if ($block['layout'] === 'featured') {
            $query->orderByDesc('is_featured');
        }

        return $block['order'] === 'oldest'
            ? $query->orderBy('published_at')->orderBy('id')
            : $query->orderByDesc('published_at')->orderByDesc('id');
    }
}
