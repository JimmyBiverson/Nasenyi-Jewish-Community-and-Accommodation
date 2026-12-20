<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\ContactMessage;
use App\Models\ContentEntry;
use App\Models\Donation;
use App\Models\DonationCause;
use App\Models\GalleryImage;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_sign_in_and_sign_out(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Admin sign in');
        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $dashboard = $this->get(route('admin.dashboard'))->assertOk()->assertSee('Verified donations');
        foreach ([
            route('admin.analytics', ['period' => 30]),
            route('admin.content.index', ['type' => 'post', 'state' => 'published']),
            route('admin.content.index', ['type' => 'page', 'state' => 'published']),
            route('admin.collections.index', 'events'),
            route('admin.collections.index', 'gallery'),
            route('admin.donations.index', ['status' => 'completed']),
        ] as $destination) {
            $dashboard->assertSee('class="dashboard-metric"  href="'.e($destination).'"', false);
        }
        $this->post(route('admin.logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_member_cannot_sign_in_and_editor_cannot_access_private_administration(): void
    {
        $member = User::factory()->create();

        $this->from(route('login'))
            ->post(route('admin.login.store'), ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($member)->get(route('admin.dashboard'))->assertForbidden();

        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Verified donations');
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.donations.index'))->assertForbidden();
        $this->get(route('admin.inbox.index'))->assertForbidden();
        $this->patch(route('admin.settings.update'))->assertForbidden();
    }

    public function test_editor_can_manage_and_publish_a_post(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $data = [
            'type' => 'post',
            'title' => 'Community update',
            'slug' => 'community-update',
            'body' => '<p><strong>Shabbat</strong> in Nasenyi.</p>',
            'status' => 'draft',
            'tags' => 'traditions, community, traditions',
        ];

        $this->actingAs($editor)->get(route('admin.content.create', ['type' => 'post']))->assertOk();
        $this->post(route('admin.content.store'), $data)->assertSessionHasNoErrors();
        $entry = ContentEntry::query()->firstOrFail();
        $this->assertNull($entry->published_at);
        $this->assertSame(['traditions', 'community'], $entry->tags);
        $this->get(route('admin.content.edit', $entry))->assertOk()->assertSee('Publishing status');

        $this->patch(route('admin.content.update', $entry), [...$data, 'status' => 'published'])
            ->assertRedirect(route('admin.content.edit', $entry));
        $this->assertNotNull($entry->refresh()->published_at);
        $this->assertSame($data['body'], $entry->body);
        $this->delete(route('admin.content.destroy', $entry))->assertRedirect();
        $this->assertSoftDeleted($entry);
    }

    public function test_only_admins_can_save_accommodation_smtp_credentials_and_the_password_stays_private(): void
    {
        $endpoint = route('admin.settings.accommodation-mail');
        $settings = [
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'smtp_username' => 'sender@example.test', 'smtp_from' => 'sender@example.test',
            'smtp_password' => 'example-app-password', 'current_password' => 'password',
        ];

        $this->actingAs(User::factory()->create(['role' => 'editor']))->post($endpoint, $settings)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post($endpoint, array_replace($settings, ['current_password' => 'incorrect']))
            ->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.smtp_password');
        $this->post($endpoint, $settings)->assertRedirect(route('admin.settings.edit'))->assertSessionHasNoErrors();

        $encrypted = SiteSetting::query()->where('key', 'integration.accommodation.smtp')->value('value');
        self::assertStringNotContainsString($settings['smtp_password'], $encrypted);
        self::assertSame($settings['smtp_password'], json_decode(Crypt::decryptString($encrypted), true)['smtp_password']);
        $this->get(route('admin.settings.edit'))->assertOk()->assertSee('An app password is saved.')
            ->assertDontSee($settings['smtp_password']);
        $this->post($endpoint, array_replace($settings, ['smtp_host' => 'new.example.test', 'smtp_password' => '']))
            ->assertSessionHasErrors('smtp_password');
    }

    public function test_notification_polls_do_not_block_saving_and_testing_accommodation_email(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $endpoint = route('admin.settings.accommodation-mail');
        $settings = [
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'smtp_username' => 'sender@example.test', 'smtp_from' => 'sender@example.test',
            'smtp_password' => 'example-app-password', 'current_password' => 'password',
        ];
        $testMailer = Mail::mailer('array');
        Mail::shouldReceive('build')->once()->withArgs(fn (array $config): bool => $config['transport'] === 'smtp'
            && $config['require_tls'] && $config['host'] === $settings['smtp_host']
            && $config['port'] === $settings['smtp_port'] && $config['password'] === $settings['smtp_password'])
            ->andReturn($testMailer);

        $this->get($endpoint)->assertRedirect(route('admin.settings.edit').'#accommodation-email');
        for ($poll = 0; $poll < 7; $poll++) {
            $this->getJson(route('admin.notifications.pulse'))->assertOk();
        }

        $this->post($endpoint, $settings + ['smtp_test' => '1'])->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('status', 'Settings saved. The SMTP server accepted the test email. Check the sender inbox or spam folder.');
        $messages = $testMailer->getSymfonyTransport()->messages();
        self::assertCount(1, $messages);
        self::assertSame($settings['smtp_from'], $messages->first()->getOriginalMessage()->getTo()[0]->getAddress());

        for ($submission = 0; $submission < 5; $submission++) {
            $this->post($endpoint, $settings)->assertRedirect(route('admin.settings.edit'))->assertSessionHasNoErrors();
        }
        $this->post($endpoint, $settings + ['smtp_test' => '1'])->assertStatus(303)->assertHeader('Retry-After')
            ->assertRedirect(route('admin.settings.edit'))->assertSessionHasErrors('smtp')
            ->assertSessionMissing('_old_input.smtp_password');
    }

    public function test_editor_can_update_home_slides_and_home_cannot_be_deleted(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $home = ContentEntry::factory()->create(['type' => 'page', 'slug' => '', 'status' => 'published']);
        $slide = ['title' => 'Welcome to Nasenyi', 'image' => '/media/welcome.jpg', 'label' => 'Our story', 'href' => '/about-us/'];

        $this->actingAs($editor)->get(route('admin.content.edit', $home))->assertOk()->assertSee('Homepage welcome slides');
        $this->patch(route('admin.content.update', $home), [
            'type' => 'page',
            'title' => $home->title,
            'status' => 'published',
            'body' => '<p>Welcome.</p>',
            'hero_slides' => [$slide, ['title' => '']],
        ])->assertRedirect(route('admin.content.edit', $home));
        $this->assertSame([$slide + ['description' => '']], $home->refresh()->hero_slides);
        $this->delete(route('admin.content.destroy', $home))->assertForbidden();
    }

    public function test_editor_can_upload_gallery_images_schedule_events_and_archive_causes(): void
    {
        Storage::fake('public');
        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor);

        $this->get(route('admin.collections.create', 'gallery'))->assertOk();
        $this->post(route('admin.collections.store', 'gallery'), [
            'title' => 'Synagogue',
            'alt_text' => 'The entrance to Nasenyi Synagogue.',
            'sort_order' => 1,
            'is_published' => '1',
            'image_upload' => UploadedFile::fake()->image('synagogue.jpg'),
        ])->assertSessionHasNoErrors();
        $image = GalleryImage::query()->firstOrFail();
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $image->path));
        $this->assertTrue($image->is_published);

        $this->post(route('admin.collections.store', 'events'), [
            'title' => 'Community gathering',
            'slug' => 'community-gathering',
            'description' => 'An opportunity to gather.',
            'starts_at' => '2027-01-01T16:00',
            'ends_at' => '2027-01-01T18:00',
            'is_published' => '1',
        ])->assertSessionHasNoErrors();
        $event = CommunityEvent::query()->firstOrFail();
        $this->assertSame('13:00', $event->starts_at->format('H:i'));
        $this->get(route('admin.collections.edit', ['collection' => 'events', 'record' => $event->id]))
            ->assertOk()->assertSee('2027-01-01T16:00');

        $cause = DonationCause::factory()->create(['is_active' => true]);
        $this->delete(route('admin.collections.destroy', ['collection' => 'causes', 'record' => $cause->id]))
            ->assertRedirect(route('admin.collections.index', 'causes'));
        $this->assertFalse($cause->refresh()->is_active);
    }

    public function test_administrator_manages_inbox_and_reads_verified_donations(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $contact = ContactMessage::factory()->create(['read_at' => null]);
        $donation = Donation::factory()->create(['currency' => 'UGX', 'amount_minor' => 5300, 'status' => 'completed']);
        $this->actingAs($admin);

        $this->get(route('admin.inbox.index'))->assertOk()->assertSee($contact->name)->assertSee('Unread');
        $this->get(route('admin.inbox.show', $contact))->assertOk()->assertSee($contact->message);
        $this->patch(route('admin.inbox.update', $contact))->assertRedirect(route('admin.inbox.show', $contact));
        $this->assertNotNull($contact->refresh()->read_at);
        $this->get(route('admin.donations.index'))->assertOk()->assertSee('UGX 5300');
        $this->get(route('admin.donations.show', $donation))->assertOk()->assertSee($donation->reference);
        $this->patch(route('admin.donations.show', $donation), ['status' => 'failed'])->assertMethodNotAllowed();
        $this->assertSame('completed', $donation->refresh()->status);
    }

    public function test_administrator_manages_settings_and_other_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.settings.edit'))->assertOk();
        $this->patch(route('admin.settings.update'), [
            'site_name' => 'Nasenyi Abayudaya Community',
            'contact_email' => 'contact@example.org',
            'phone' => null,
            'location' => null,
            'facebook_url' => null,
            'youtube_url' => null,
            'instagram_url' => null,
            'logo' => '/media/logo.jpg',
            'social_image' => null,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('site_settings', ['key' => 'contact_email', 'value' => 'contact@example.org']);

        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.users.create'))->assertOk();
        $this->post(route('admin.users.store'), [
            'name' => 'Community editor',
            'email' => 'editor@example.org',
            'role' => 'editor',
            'password' => 'an editor password',
            'password_confirmation' => 'an editor password',
        ])->assertSessionHasNoErrors();
        $editor = User::query()->where('email', 'editor@example.org')->firstOrFail();
        $this->assertSame('editor', $editor->role);
        $this->assertTrue(Hash::check('an editor password', $editor->password));
        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();
    }

    public function test_branding_updates_the_website_and_admin_and_preserves_featured_images(): void
    {
        $this->withoutVite();
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('site.home'))->assertOk()->assertSee('<link rel="icon" href="/media/brand/icon-32.png" type="image/png">', false);
        $this->get(route('admin.settings.edit'))->assertOk()->assertSeeInOrder(['Site logo', 'Site favicon', 'Default site image']);

        $preferences = array_fill_keys([
            'site_name', 'contact_email', 'phone', 'location', 'facebook_url', 'youtube_url', 'instagram_url',
        ], null);
        $this->patch(route('admin.settings.update'), $preferences + [
            'logo_upload' => UploadedFile::fake()->image('nasenyi-logo.png'),
            'favicon_upload' => UploadedFile::fake()->image('website-tab.png', 32, 32),
            'social_image_upload' => UploadedFile::fake()->image('nasenyi-social.jpg', 120, 63),
        ])->assertRedirect(route('admin.settings.edit'))->assertSessionHasNoErrors();

        $images = SiteSetting::whereIn('key', ['logo', 'favicon', 'social_image'])->pluck('value', 'key');
        foreach ($images as $path) {
            Storage::disk('public')->assertExists(str_replace('/storage/', '', $path));
        }

        $this->get(route('site.home'))->assertOk()
            ->assertSee('<link rel="icon" href="'.$images['favicon'].'" type="image/png">', false)
            ->assertSee('<img src="'.$images['logo'].'"', false)
            ->assertSee('<meta property="og:image" content="'.url($images['social_image']).'">', false);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('<link rel="icon" href="'.$images['logo'].'" type="image/png">', false);

        $post = ContentEntry::factory()->create(['type' => 'post', 'image' => '/media/article-featured.jpg']);
        ContentEntry::factory()->create(['type' => 'post', 'image' => null]);
        $this->get(url($post->slug))->assertOk()
            ->assertSee('<meta property="og:image" content="'.url('/media/article-featured.jpg').'">', false);
        $this->get(route('site.updates'))->assertOk()
            ->assertSee('<img src="'.$images['social_image'].'"', false);

        $html = UploadedFile::fake()->createWithContent('page.html', '<!doctype html><html>Not an icon</html>');
        $this->from(route('admin.settings.edit'))->patch(route('admin.settings.update'), $preferences + [
            'favicon_upload' => new UploadedFile($html->getPathname(), 'fake.ico', 'image/vnd.microsoft.icon', test: true),
            'logo' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['favicon_upload']);
        $this->from(route('admin.settings.edit'))->patch(route('admin.settings.update'), $preferences + [
            'logo' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('logo');
        $this->assertDatabaseHas('site_settings', ['key' => 'logo', 'value' => $images['logo']]);

        $this->patch(route('admin.settings.update'), $preferences + [
            'favicon' => 'https://cdn.example.org/nasenyi.ico',
        ])->assertRedirect(route('admin.settings.edit'))->assertSessionHasNoErrors();
        $this->get(route('site.home'))->assertOk()
            ->assertSee('<link rel="icon" href="https://cdn.example.org/nasenyi.ico" type="image/x-icon">', false);

        $this->post(route('admin.logout'));
        $this->get(route('login'))->assertOk()
            ->assertSee('<link rel="icon" href="'.$images['logo'].'" type="image/png">', false);
    }
}
