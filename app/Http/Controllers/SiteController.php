<?php

namespace App\Http\Controllers;

use App\Models\CommunityEvent;
use App\Models\ContentEntry;
use App\Models\GalleryImage;
use App\Services\AccommodationBooking;
use App\Services\HospitalityPresentation;
use App\Support\BlogDisplay;
use App\Support\SiteSeo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

class SiteController extends Controller
{
    public function home(): View
    {
        $postsBlock = BlogDisplay::block('home');
        $posts = BlogDisplay::posts($postsBlock);
        $latestPosts = $postsBlock['pagination'] || ($postsBlock['load_more'] ?? false)
            ? $posts->paginate($postsBlock['count'], pageName: 'updates_page')->withQueryString()
            : $posts->limit($postsBlock['count'])->get();

        return view('site.home', [
            'postsBlock' => $postsBlock,
            'entry' => ContentEntry::published()->where('type', 'page')->where('slug', '')->first(),
            'latestPosts' => $latestPosts,
        ]);
    }

    public function page(string $slug): View
    {
        $entry = ContentEntry::published()->where('slug', $slug)->firstOrFail();

        return view('site.entry', compact('entry'));
    }

    public function updates(Request $request): View
    {
        $category = $this->queryText($request, 'category', 255);
        $tag = $this->queryText($request, 'tag', 100);
        $postsBlock = BlogDisplay::block('updates');
        $query = BlogDisplay::posts($postsBlock)
            ->when($category !== '', fn ($query) => BlogDisplay::category($query, $category))
            ->when($tag !== '', fn ($query) => $query->whereJsonContains('tags', $tag));
        $posts = $postsBlock['pagination'] || ($postsBlock['load_more'] ?? false)
            ? $query->paginate($postsBlock['count'])->withQueryString()
            : $query->limit($postsBlock['count'])->get();

        return view('site.updates', [
            'entry' => $this->pageEntry('updates'),
            'posts' => $posts,
            'postsBlock' => $postsBlock,
            'category' => $category,
            'categories' => BlogDisplay::categoryNavigationVisible($postsBlock)
                ? BlogDisplay::categories(ContentEntry::published()->where('type', 'post')
                    ->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'))
                : collect(),
            'filtered' => $category !== '' || $tag !== '',
        ]);
    }

    public function gallery(): View
    {
        return view('site.gallery', [
            'entry' => $this->pageEntry('donation-history'),
            'images' => GalleryImage::where('is_published', true)->orderBy('sort_order')->orderBy('id')->paginate(24),
        ]);
    }

    public function events(): View
    {
        return view('site.events', [
            'events' => CommunityEvent::where('is_published', true)->orderBy('starts_at')->paginate(12),
        ]);
    }

    public function event(string $slug): View
    {
        return view('site.event', [
            'event' => CommunityEvent::where('is_published', true)->where('slug', $slug)->firstOrFail(),
        ]);
    }

    public function search(Request $request): View
    {
        $term = $this->queryText($request, 'q', 120);
        $matches = null;

        if ($term !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $matches = ContentEntry::published()
                ->select(['id', 'slug', 'type', 'title', 'summary', 'image', 'image_position_x', 'image_position_y', 'category', 'published_at', 'updated_at', 'tags', 'display_options', 'author_ids', 'body'])
                ->where(function ($query) use ($pattern): void {
                    $query->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("summary LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("category LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("slug LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("body LIKE ? ESCAPE '!'", [$pattern]);
                })
                ->orderByRaw("CASE WHEN title LIKE ? ESCAPE '!' THEN 0 WHEN summary LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$pattern, $pattern])
                ->orderByDesc('published_at')->orderBy('title')->orderBy('id')->paginate(12)->withQueryString();
        }

        return view('site.search', compact('term', 'matches'));
    }

    public function oldDirectory(string $slug): RedirectResponse
    {
        if (in_array($slug, ['contact-us', 'donation-history', 'updates', 'donation'], true)
            || ContentEntry::published()->where('slug', $slug)->exists()) {
            return redirect()->route('site.page', $slug, 301);
        }

        abort(404);
    }

    public function robots(): Response
    {
        $rules = SiteSeo::canIndex()
            ? "User-agent: *\nDisallow: /admin/\nSitemap: ".route('site.sitemap')."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($rules, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $urls = collect([
            route('site.home'), route('site.contact'), route('site.updates'), route('site.gallery'), route('site.events'), route('donations.show'),
        ]);
        $entries = ContentEntry::published()->where('slug', '!=', '')->pluck('slug');
        $eventUrls = CommunityEvent::where('is_published', true)->pluck('slug')
            ->map(fn (string $slug): string => route('site.event', $slug));

        $urls = $urls->concat($entries->map(fn (string $slug): string => route('site.page', $slug)))
            ->concat($eventUrls)->unique()->values();

        $accommodation = collect([route('accommodation.home'), route('accommodation.rooms'), route('accommodation.contact'), route('accommodation.privacy')])
            ->concat(collect(['airport-transfers', 'kosher-meals', 'packages', 'gallery', 'policies', 'faqs'])->map(fn ($page) => route('accommodation.page', $page)));
        if (Schema::hasTable('accommodation_room_types')) {
            $booking = app(AccommodationBooking::class);
            $accommodation = $accommodation->concat($booking->rooms()->pluck('slug')->filter(HospitalityPresentation::indexableRoom(...))
                ->map(fn ($slug) => route('accommodation.room', $slug)))
                ->concat($booking->catalog('package')->pluck('slug')->map(fn ($slug) => route('accommodation.package', $slug)))
                ->concat(collect(array_keys(HospitalityPresentation::journeys()))->map(fn ($slug) => route('accommodation.journey', $slug)));
        }
        $urls = $urls->concat($accommodation)->unique()->values();

        return response()->view('site.sitemap', compact('urls'), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function pageEntry(string $slug): ?ContentEntry
    {
        return ContentEntry::published()->where('type', 'page')->where('slug', $slug)->first();
    }

    private function queryText(Request $request, string $key, int $length): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, $length) : '';
    }
}
