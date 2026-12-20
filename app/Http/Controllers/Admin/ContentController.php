<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Models\User;
use App\Services\VisitorMetrics;
use App\Support\BlogDisplay;
use App\Support\ContentHtml;
use App\Support\ImageUpload;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContentController extends Controller
{
    private const REVISION_FIELDS = ['title', 'body', 'summary', 'image', 'category', 'tags',
        'seo_title', 'seo_description', 'social_image', 'display_options', 'author_ids', 'is_featured', 'is_sticky'];

    public function index(Request $request): View
    {
        $type = $request->query('type') === 'post' ? 'post' : 'page';
        $search = trim($request->string('q')->limit(120)->toString());

        $state = $request->string('state')->toString();

        return view('admin.content.index', [
            'state' => $state,
            'type' => $type,
            'search' => $search,
            'entries' => ContentEntry::query()
                ->where('type', $type)
                ->when($state === 'trash', fn ($query) => $query->onlyTrashed())
                ->when($state === 'draft', fn ($query) => $query->where('status', 'draft'))
                ->when($state === 'published', fn ($query) => $query->published())
                ->when($state === 'scheduled', fn ($query) => $query->where('status', 'published')->where('published_at', '>', now()))
                ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
                ->orderBy('title')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.content.form', [
            'entry' => new ContentEntry(['type' => $request->query('type') === 'post' ? 'post' : 'page', 'status' => 'draft']),
            'editorHtml' => class_exists(HTMLDocument::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $entry = new ContentEntry;
        $this->save($request, $entry);

        return to_route('admin.content.edit', $entry)->with('status', 'Content created.');
    }

    public function edit(ContentEntry $content): View
    {
        return view('admin.content.form', [
            'entry' => $content, 'editorHtml' => class_exists(HTMLDocument::class),
            'revisions' => $content->type === 'post'
                ? DB::table('post_revisions')->where('content_entry_id', $content->id)->latest('id')->limit(20)->get(['id', 'created_at'])
                : collect(),
        ]);
    }

    public function update(Request $request, ContentEntry $content): RedirectResponse
    {
        $this->save($request, $content);

        return to_route('admin.content.edit', $content)->with('status', 'Changes saved.');
    }

    public function destroy(ContentEntry $content): RedirectResponse
    {
        abort_if($content->slug === '', 403);
        $type = $content->type;
        $content->delete();

        return to_route('admin.content.index', ['type' => $type])->with('status', 'Content deleted.');
    }

    public function preview(ContentEntry $content): Response
    {
        return response()->view('site.entry', ['entry' => $content, 'preview' => true])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'private, no-store');
    }

    public function duplicate(ContentEntry $content): RedirectResponse
    {
        abort_unless($content->type === 'post', 404);
        $copy = $content->replicate(['source_id', 'published_at']);
        $copy->slug = substr($content->slug, 0, 176).'-'.Str::lower(Str::random(10));
        $copy->status = 'draft';
        $copy->is_sticky = false;
        $copy->save();

        return to_route('admin.content.edit', $copy)->with('status', 'Draft copy created.');
    }

    public function restore(int $id): RedirectResponse
    {
        $entry = ContentEntry::onlyTrashed()->findOrFail($id);
        $entry->restore();

        return to_route('admin.content.edit', $entry)->with('status', 'Content restored.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:draft,publish,trash,restore'],
            'ids' => ['required', 'array', 'max:25'],
            'ids.*' => ['integer', 'distinct'],
        ]);
        DB::transaction(function () use ($data): void {
            $entries = ContentEntry::withTrashed()->where('type', 'post')->whereKey($data['ids'])->lockForUpdate()->get();
            foreach ($entries as $entry) {
                match ($data['action']) {
                    'trash' => $entry->trashed() ? null : $entry->delete(),
                    'restore' => $entry->trashed() ? $entry->restore() : null,
                    'draft' => $entry->trashed() ? null : $entry->update(['status' => 'draft']),
                    'publish' => $entry->trashed() ? null : $entry->update(['status' => 'published',
                        'published_at' => $entry->published_at?->isPast() ? $entry->published_at : now()]),
                };
            }
        });

        return back()->with('status', 'Selected posts updated.');
    }

    public function restoreRevision(Request $request, ContentEntry $content, int $revision): RedirectResponse
    {
        $record = DB::table('post_revisions')->where('content_entry_id', $content->id)->find($revision);
        abort_unless($record && $content->type === 'post', 404);
        DB::transaction(function () use ($request, $content, $record): void {
            $this->revision($request, $content);
            $content->update(Arr::only(json_decode($record->snapshot, true, flags: JSON_THROW_ON_ERROR), self::REVISION_FIELDS));
        });

        return back()->with('status', 'Revision restored.');
    }

    private function revision(Request $request, ContentEntry $entry): void
    {
        DB::table('post_revisions')->insert([
            'content_entry_id' => $entry->id, 'staff_id' => $request->user()->getKey(),
            'snapshot' => json_encode(Arr::only($entry->attributesToArray(), self::REVISION_FIELDS), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'created_at' => now(),
        ]);
    }

    private function save(Request $request, ContentEntry $entry): void
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['page', 'post'])],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'body' => ['nullable', 'string', 'max:700000'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'string', 'max:2048'],
            'image_upload' => ImageUpload::rules('image_upload'),
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:600'],
            'social_image' => ['nullable', 'string', 'max:2048'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'category' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:2000'],
            'publication_time' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'display_options' => ['sometimes', 'array:'.implode(',', array_keys(BlogDisplay::FIELDS))],
            'display_options.*' => ['required', 'in:inherit,show,hide'],
            'author_ids' => ['sometimes', 'array', 'max:12'],
            'author_ids.*' => ['integer', 'distinct', Rule::exists(User::class, 'id')->whereIn('role', ['admin', 'editor'])],
            'is_featured' => ['sometimes', 'boolean'],
            'is_sticky' => ['sometimes', 'boolean'],
        ]);

        $slug = $data['slug'] ?? '';
        $reserved = ['admin', 'storage', 'up', 'search', 'gallery', 'events', 'donation', 'site', 'product', 'visitor-analytics', 'sitemap.xml', 'robots.txt'];
        $pageSlugs = ['', 'updates', 'contact-us', 'donation-history'];

        if (in_array($slug, $reserved, true) || ($data['type'] !== 'page' && in_array($slug, $pageSlugs, true))) {
            throw ValidationException::withMessages(['slug' => 'This address is reserved for the website.']);
        }

        if ($entry->exists && $entry->slug === '' && ($slug !== '' || $data['status'] !== 'published')) {
            throw ValidationException::withMessages(['slug' => 'The homepage must stay published at the root address.']);
        }

        if ($slug === '' && $data['status'] !== 'published') {
            throw ValidationException::withMessages(['slug' => 'Add an address for this draft.']);
        }

        if (ContentEntry::withTrashed()->where('slug', $slug)->when($entry->exists, fn ($query) => $query->whereKeyNot($entry->id))->exists()) {
            throw ValidationException::withMessages(['slug' => 'This address is already in use.']);
        }

        $data['slug'] = $slug;
        if (array_key_exists('body', $data) && (string) $data['body'] !== (string) $entry->body) {
            if (! class_exists(HTMLDocument::class)) {
                throw ValidationException::withMessages(['body' => 'Content changes need the PHP DOM extension. Other fields can be saved separately.']);
            }
            $data['body'] = ContentHtml::sanitize((string) $data['body']);
        } else {
            unset($data['body']);
        }
        $data['tags'] = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['tags'] ?? '')))));
        $data['published_at'] = $entry->published_at ?? ($data['status'] === 'published' ? now() : null);
        if ($data['type'] === 'post') {
            if (filled($data['publication_time'] ?? null)) {
                $time = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['publication_time'], VisitorMetrics::ZONE)->setTimezone(config('app.timezone'));
                if (! $entry->published_at?->isSameMinute($time)) {
                    $data['published_at'] = $time;
                }
            }
            $data['author_ids'] = $data['author_ids'] ?? ($entry->exists ? [] : [$request->user()->getKey()]);
            $data['is_featured'] = $request->boolean('is_featured');
            $data['is_sticky'] = $request->boolean('is_sticky');
        }
        unset($data['publication_time']);

        foreach (['image', 'social_image'] as $attribute) {
            $value = $data[$attribute] ?? null;
            if (filled($value) && (! ContentHtml::safeUrl($value) || (str_starts_with($value, '/') && ImageUpload::extension($value) === null))) {
                throw ValidationException::withMessages([$attribute => 'Use a website path to an image or an HTTP(S) image address.']);
            }
        }

        if ($slug === '' && $request->has('hero_slides')) {
            $slides = $request->validate(['hero_slides' => ['array', 'max:8']])['hero_slides'];
            $data['hero_slides'] = [];
            foreach ($slides as $index => $slide) {
                if (is_array($slide) && count(array_filter($slide, 'filled')) === 0) {
                    continue;
                }

                $slideKey = 'hero_slides.'.$index;
                $validator = Validator::make(['hero_slides' => [$index => $slide]], [
                    $slideKey => ['required', 'array:title,description,image,label,href'],
                    $slideKey.'.title' => ['required', 'string', 'max:255'],
                    $slideKey.'.description' => ['nullable', 'string', 'max:1000'],
                    $slideKey.'.image' => ['required', 'string', 'max:2048'],
                    $slideKey.'.label' => ['required_with:'.$slideKey.'.href', 'nullable', 'string', 'max:150'],
                    $slideKey.'.href' => ['required_with:'.$slideKey.'.label', 'nullable', 'string', 'max:2048', 'regex:~^(?:https?://[^\s]+|/(?!/)[^\s]*|#[\w-]+)$~i'],
                ]);
                $validatedSlide = $validator->validate()['hero_slides'][$index];
                if (! ContentHtml::safeUrl($validatedSlide['image'])) {
                    throw ValidationException::withMessages([$slideKey.'.image' => 'Use a website path or an HTTP(S) image address.']);
                }
                if (filled($validatedSlide['href'] ?? null) && ! ContentHtml::safeUrl($validatedSlide['href'], link: true)) {
                    throw ValidationException::withMessages([$slideKey.'.href' => 'Use a website path, an HTTP(S) address, or a page anchor.']);
                }
                $original = $entry->hero_slides[$index] ?? [];
                $crop = $validatedSlide['image'] === ($original['image'] ?? null)
                    ? array_intersect_key($original, array_flip(['position_x', 'position_y', 'fit']))
                    : [];

                $data['hero_slides'][] = $validatedSlide + $crop + ['description' => '', 'label' => '', 'href' => ''];
            }
        }

        $previousImage = $entry->image;

        if ($request->hasFile('image_upload')) {
            $path = ImageUpload::store($request->file('image_upload'), 'content');
            if ($path === false) {
                throw ValidationException::withMessages(['image_upload' => 'The image could not be saved.']);
            }
            $data['image'] = '/storage/'.$path;
        }

        unset($data['image_upload']);
        DB::transaction(function () use ($request, $entry, $data): void {
            if ($entry->exists && $entry->type === 'post') {
                $this->revision($request, ContentEntry::lockForUpdate()->findOrFail($entry->id));
            }
            $entry->fill($data)->save();
        });

        if ($entry->type !== 'post' && $previousImage && $previousImage !== $entry->image) {
            ImageUpload::delete($previousImage);
        }
    }
}
