<?php

namespace Database\Seeders;

use App\Models\ContentEntry;
use App\Models\GalleryImage;
use App\Services\AccommodationBooking;
use App\Support\ContentHtml;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MayimChayimReleaseSeeder extends Seeder
{
    public const SLUG = 'mayim-chayim-symposium-nasenyi';

    private const PHOTO_BASE = '/media/community/mayim-chayim-';

    public function run(): void
    {
        DB::transaction(function (): void {
            $cover = self::PHOTO_BASE.'symposium.webp';
            ContentEntry::withTrashed()->firstOrCreate(['slug' => self::SLUG], [
                'type' => 'post',
                'title' => 'Nasenyi Hosts Mayim Chayim Symposium on Science, Torah and Community Wellbeing',
                'summary' => 'Mayim Chayim brought 288 people together in Nasenyi, Uganda, to explore living water, public health, sustainable agriculture and Jewish teaching.',
                'body' => ContentHtml::sanitize($this->body()),
                'image' => $cover,
                'header_image' => $cover,
                'social_image' => $cover,
                'seo_title' => 'Mayim Chayim Symposium in Nasenyi, Uganda',
                'seo_description' => 'At Nasenyi’s Mayim Chayim symposium in Budaka, Uganda, 288 participants explored water safety, public health, sustainable agriculture and Torah.',
                'category' => 'Community updates',
                'tags' => ['Mayim Chayim', 'Water safety', 'Science and Torah', 'Nasenyi'],
                'published_at' => now(),
                'status' => 'published',
            ]);

            $photos = [
                'symposium' => ['The Mayim Chayim symposium', 'Participants seated under tents at the symposium in Nasenyi'],
                'presentation' => ['Science and Torah presentations', 'A speaker addresses the symposium audience from the front of a tent'],
                'audience' => ['Learning together in Nasenyi', 'Attendees listen to a symposium presentation outdoors'],
                'registration' => ['Welcoming symposium participants', 'Attendees gather at a registration table under a tree'],
                'community' => ['Mayim Chayim community gathering', 'Participants gather beside a symposium banner outside in Nasenyi'],
            ];
            foreach ($photos as $slug => [$title, $alt]) {
                $path = self::PHOTO_BASE.$slug.'.webp';
                GalleryImage::firstOrCreate(['path' => $path], [
                    'title' => $title, 'alt_text' => $alt, 'caption' => $title,
                    'sort_order' => 0, 'is_published' => true,
                ]);
            }

            foreach (['symposium' => 'Community Projects', 'registration' => 'People & Culture'] as $slug => $category) {
                [$title, $alt] = $photos[$slug];
                DB::table('accommodation_catalog')->insertOrIgnore([
                    'kind' => 'gallery', 'slug' => 'mayim-chayim-'.$slug, 'name' => $title,
                    'description' => 'Mayim Chayim symposium in Nasenyi, Budaka District, Uganda.',
                    'image' => self::PHOTO_BASE.$slug.'.webp', 'published' => true,
                    'data' => json_encode(['category' => $category, 'photo_alt' => $alt], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $journeys = DB::table('accommodation_catalog')->where('kind', 'journey')
                ->where('slug', 'community-impact')->where('image', '/media/community/farming-976ddf0.webp');
            if ($journey = $journeys->first()) {
                $options = AccommodationBooking::decode($journey->data);
                $options['photo_alt'] = $photos['audience'][1];
                unset($options['photo_credit']);
                $journeys->update([
                    'image' => self::PHOTO_BASE.'audience.webp',
                    'data' => json_encode($options, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function body(): string
    {
        return <<<'HTML'
<p>On 18 October 2026, Nasenyi Jewish Community welcomed 288 participants to the <em>Mayim Chayim: The Science and Torah of Living Water</em> symposium in Nasenyi Village, Budaka District, Uganda. Supported through the Scientists in Synagogues programme, the event explored how scientific knowledge and Jewish teachings can inform everyday decisions about water, health, agriculture and the environment.</p>

<h2>Four perspectives on living water</h2>
<p>The gathering featured four speakers, each offering a distinct perspective:</p>
<ul>
    <li><strong>Dr. Wamani Samson</strong> addressed water safety, waterborne diseases and public health, explaining the relationship between contaminated food or water and illness.</li>
    <li><strong>Rabbi Enosh Keki Mainah</strong> explored the significance of water in the Torah, focusing on life, purity and human responsibility.</li>
    <li><strong>Mr. Idi Mukasa Bate</strong> examined the connections between healthy soil, sustainable agriculture, food security and nutrition.</li>
    <li><strong>Rabbi Moshe Yashiirah Madoi</strong> discussed Jewish teachings on farming, food, environmental stewardship and caring for creation.</li>
</ul>

<figure>
    <img src="/media/community/mayim-chayim-presentation.webp" alt="A speaker addresses participants under a tent during the Mayim Chayim symposium" width="1560" height="1040">
    <figcaption>A presentation at the Mayim Chayim symposium.</figcaption>
</figure>

<h2>Learning Through Community Dialogue</h2>
<p>Audience contributions brought the presentations into direct conversation with local experience. Water scarcity emerged as a central concern, with participants questioning how households could put safe water guidance into practice when reliable supplies remain difficult to obtain.</p>
<p>One mother of two explained that she had hoped to leave with a practical skill for securing water for her family. Her contribution highlighted an important lesson for future programmes: educational discussions must acknowledge the immediate challenges people face and clearly explain which practical skills a session will provide.</p>
<p>Attendance exceeded the original target of 250, requiring the gathering to move from the Beit Midrash to an outdoor setting. English and local languages were used throughout the programme, with interpretation supporting understanding and participation. Community chairperson Jonathan Mwosuko assisted with translation.</p>

<h2>Watch the Mayim Chayim symposium</h2>
<p>The recording has been shortened for easier sharing. Some English-to-local-language interpretation segments were removed, and subtitles have been embedded to help viewers follow the presentations.</p>
<div class="story-video">
    <iframe src="https://drive.google.com/file/d/1kyDUq7vr3fKhmPGvec1IiPRTAGtfdNUn/preview" title="Mayim Chayim symposium recording with subtitles" width="960" height="540"></iframe>
</div>
<p><a href="https://drive.google.com/file/d/1kyDUq7vr3fKhmPGvec1IiPRTAGtfdNUn/view?usp=drivesdk">Watch the recording on Google Drive</a></p>

<h2>Continuing the Conversation</h2>
<p>The symposium provided a forum for shared learning while identifying questions that deserve further attention. Its discussions will help inform consideration of future educational activities and practical water initiatives. Any infrastructure work will require separate assessment, planning and funding.</p>
<p>Nasenyi Jewish Community thanks the speakers, participants, organising team and Scientists in Synagogues for supporting this exchange of knowledge and experience.</p>
HTML;
    }
}
