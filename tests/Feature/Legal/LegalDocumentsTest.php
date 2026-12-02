<?php

namespace Tests\Feature\Legal;

use App\Enums\AuditEvent;
use App\Models\AuditLog;
use App\Models\LegalAcceptance;
use App\Models\RegistrationInvitation;
use App\Models\User;
use App\Support\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Terms of Service, Data Processing Agreement and Privacy Policy (Phase 8c; one text each
 * since 2 Dec 2026): public documents with the date of their last change, read on the
 * website, accepted at registration. A change asks for nothing again.
 */
class LegalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private ?string $path = null;

    protected function tearDown(): void
    {
        if ($this->path !== null) {
            File::deleteDirectory($this->path);
        }
        LegalDocuments::flush();

        parent::tearDown();
    }

    /**
     * The repository's documents in a scratch folder, with the given files
     * (`terms.md` => contents) put in their place.
     *
     * @param  array<string, string>  $files
     */
    private function publish(array $files): void
    {
        $this->path ??= sys_get_temp_dir().DIRECTORY_SEPARATOR.'astrolabe-legal-'.uniqid();
        if (! File::isDirectory($this->path)) {
            File::copyDirectory(resource_path('legal'), $this->path);
        }

        foreach ($files as $name => $contents) {
            File::put($this->path.'/'.$name, $contents);
        }

        config(['astrolabe.legal.path' => $this->path]);
        LegalDocuments::flush();
    }

    private function changedTerms(string $date = '2099-12-01'): void
    {
        $this->publish(['terms.md' => "---\ntitle: Terms of Service\nupdated: {$date}\n---\n\n## 1. Changed\n\nNew text.\n"]);
    }

    private function registrationForm(array $overrides = []): array
    {
        [, $token] = RegistrationInvitation::issue('nova@example.com', 14);

        return $overrides + [
            'name' => 'Nova Astrologer',
            'email' => 'nova@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'invitation' => $token,
            'accept_terms' => true,
            'legal' => LegalDocuments::currentVersions(),
        ];
    }

    public function test_the_documents_are_public(): void
    {
        $this->getJson('/api/v1/legal')
            ->assertOk()
            ->assertJsonPath('data.*.slug', ['terms', 'dpa', 'privacy'])
            ->assertJsonPath('data.0.requires_acceptance', true)
            ->assertJsonPath('data.2.requires_acceptance', false)
            ->assertJsonPath('data.0.updated_on', LegalDocuments::current('terms')->version);

        $terms = $this->getJson('/api/v1/legal/terms')->assertOk();
        $this->assertSame('Terms of Service', $terms->json('data.title'));
        $this->assertContains('1. Who provides AstroLabe', array_column($terms->json('data.sections'), 'title'));
        $this->assertStringContainsString('<h2 id="1-who-provides-astrolabe">', $terms->json('data.html'));
        $this->assertStringContainsString('Davor Kikindjanin', $terms->json('data.html'));
        $this->assertArrayNotHasKey('versions', $terms->json('data'));

        $this->getJson('/api/v1/legal/cookies')->assertNotFound();
    }

    public function test_the_texts_never_mention_the_ephemeris_authors(): void
    {
        foreach (File::allFiles(resource_path('legal')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/astrodienst|treindl|dieter koch|aloistr/i', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_raw_html_and_unsafe_links_are_stripped(): void
    {
        $this->publish(['privacy.md' => "---\ntitle: Privacy Policy\nupdated: 2099-12-01\n---\n\n<script>alert(1)</script>\n\n[click](javascript:alert(1)) and [ok](/legal/terms)\n"]);

        $html = $this->getJson('/api/v1/legal/privacy')->assertOk()->json('data.html');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('href="/legal/terms"', $html);
    }

    public function test_registration_records_what_was_accepted(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationForm(), ['REMOTE_ADDR' => '203.0.113.9'])->assertCreated();

        $user = User::query()->where('email', 'nova@example.com')->firstOrFail();
        $rows = LegalAcceptance::query()->where('user_id', $user->id)->orderBy('document')->get();

        $this->assertSame(['dpa', 'privacy', 'terms'], $rows->pluck('document')->all());
        $this->assertEquals(LegalDocuments::currentVersions(), $rows->pluck('version', 'document')->all());
        $this->assertSame('203.0.113.9', $rows->first()->ip_address);

        $audit = AuditLog::query()->where('event', AuditEvent::LegalAccepted)->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame(LegalDocuments::currentVersions(), $audit->properties['documents']);

        $this->getJson('/api/v1/me')
            ->assertJsonPath('data.user.legal.accepted.terms.version', LegalDocuments::currentVersions()['terms'])
            ->assertJsonMissingPath('data.user.legal.pending');
    }

    public function test_registration_needs_the_terms_accepted_as_shown(): void
    {
        $form = $this->registrationForm();
        unset($form['accept_terms']);

        $this->postJson('/api/v1/auth/register', $form)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['accept_terms' => 'accept the Terms']);

        // The Terms changed while the form was open: nothing is accepted unread.
        $this->changedTerms();
        $this->postJson('/api/v1/auth/register', $form + ['accept_terms' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['accept_terms' => 'just been updated']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('legal_acceptances', 0);
        $this->assertNull(RegistrationInvitation::query()->sole()->accepted_at);
    }

    public function test_a_changed_text_asks_for_nothing_again(): void
    {
        $user = User::factory()->withWorkspace()->create();
        $this->actingAs($user);

        $this->changedTerms();
        $this->publish(['privacy.md' => "---\ntitle: Privacy Policy\nupdated: 2099-12-01\n---\n\nNew.\n"]);

        // The practice stays open, and only the date on the page changed.
        $this->getJson('/api/v1/clients')->assertOk();
        $this->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('data.user.legal.pending');
        $this->getJson('/api/v1/legal/terms')->assertJsonPath('data.updated_on', '2099-12-01');

        // Nothing to accept here any more.
        $this->postJson('/api/v1/legal/acceptances', ['documents' => ['terms' => '2099-12-01'], 'accept' => true])
            ->assertNotFound();
    }

    public function test_the_admin_accepts_nothing(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertDatabaseMissing('legal_acceptances', ['user_id' => $admin->id]);
        $this->actingAs($admin)->getJson('/api/v1/me')->assertJsonPath('data.user.legal', null);
    }

    public function test_acceptances_go_with_the_account(): void
    {
        $user = User::factory()->create();
        $this->assertSame(3, LegalAcceptance::query()->where('user_id', $user->id)->count());

        $user->delete();

        $this->assertDatabaseCount('legal_acceptances', 0);
    }

    public function test_the_documents_are_read_on_the_website(): void
    {
        config(['astrolabe.site_url' => 'https://astrolabepractice.com']);

        $this->assertSame('https://astrolabepractice.com/legal/terms/', LegalDocuments::url('terms'));

        // The app's own old addresses (links in earlier emails) go there.
        $this->get('/legal/privacy')->assertRedirect('https://astrolabepractice.com/legal/privacy/');
        $this->get('/legal/terms?version=2026-10-09')->assertRedirect('https://astrolabepractice.com/legal/terms/');

        // The SPA tells its links where the website is.
        $this->get('/login')->assertSee('<meta name="astrolabe-site" content="https://astrolabepractice.com">', false);

        // The website reads the text from the public API.
        $this->getJson('/api/v1/legal/terms')->assertOk()->assertJsonStructure(['data' => ['title', 'updated_on', 'html', 'sections']]);
    }
}
