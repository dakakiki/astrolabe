<?php

namespace Tests\Feature\Astrology;

use App\Astrology\Contracts\EphemerisEngine;
use App\Astrology\Engines\FakeEngine;
use App\Astrology\Exceptions\EphemerisException;
use App\Astrology\ValueObjects\ChartRequest;
use App\Astrology\ValueObjects\ChartResult;
use App\Enums\CelestialBody;
use App\Models\Client;
use App\Models\RelatedPerson;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Portal\PracticeLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * "Download PDF" beside the natal chart, transits, synastry and the composite
 * (docs/spec/11, "Izvoz karte u PDF"), with the fake engine: the same chart
 * the page shows, the practice's name, logo and colour, and the plain answers
 * when there is no chart. Which plans have it is in PlanFeaturesTest.
 */
class ChartPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FakeEngine $engine;

    /** @var list<array<string, mixed>> what each PDF was made of (the template's data) */
    private array $documents = [];

    private bool $rendering = false;

    private const BIRTH = [
        'birth_date' => '1985-07-15',
        'birth_time' => '14:30',
        'time_accuracy' => 'exact',
        'birth_place' => 'Novi Sad',
        'birth_country_code' => 'RS',
        'latitude' => 45.25167,
        'longitude' => 19.83694,
        'birth_timezone' => 'Europe/Belgrade',
    ];

    private const OTHER_BIRTH = [
        'birth_date' => '1983-02-01',
        'birth_time' => '08:00',
        'time_accuracy' => 'exact',
        'birth_place' => 'Beograd',
        'birth_country_code' => 'RS',
        'latitude' => 44.8,
        'longitude' => 20.47,
        'birth_timezone' => 'Europe/Belgrade',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->withWorkspace()->create(['timezone' => 'Europe/Belgrade']);
        $this->engine = app(EphemerisEngine::class);

        // Venus trine Mars, half a degree from exact, in every chart.
        $this->engine->fix(CelestialBody::Venus, 100.0, 1.2);
        $this->engine->fix(CelestialBody::Mars, 220.5, 0.6);

        View::composer('pdf.chart', function ($view) {
            if (! $this->rendering) {
                $this->documents[] = $view->getData();
            }
        });
    }

    private function practice(): Workspace
    {
        return $this->user->currentWorkspace;
    }

    /**
     * @param  array<string, mixed>|null  $birth
     */
    private function client(string $first = 'Ana', ?array $birth = self::BIRTH): int
    {
        return $this->actingAs($this->user)->postJson('/api/v1/clients', array_filter([
            'first_name' => $first,
            'last_name' => 'Petrović',
            'birth' => $birth,
        ]))->assertCreated()->json('data.id');
    }

    private function person(int $client): int
    {
        return $this->actingAs($this->user)->postJson('/api/v1/related-people', [
            'client_id' => $client,
            'relationship_type' => 'partner',
            'first_name' => 'Marko',
            'last_name' => 'Marić',
            'birth' => self::OTHER_BIRTH,
        ])->assertCreated()->json('data.id');
    }

    private function pdf(string $uri, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->get('/api/v1/'.$uri, ['Accept' => 'application/json']);
    }

    private function assertPdf(TestResponse $response, string $fileName): void
    {
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$fileName.'"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    /** The HTML of the last PDF, as dompdf received it. */
    private function html(): string
    {
        $this->rendering = true;

        try {
            return view('pdf.chart', end($this->documents))->render();
        } finally {
            $this->rendering = false;
        }
    }

    /** The wheel of the last PDF, as drawn. */
    private function wheel(): \SimpleXMLElement
    {
        $uri = end($this->documents)['wheel'];
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);

        $svg = simplexml_load_string(base64_decode(substr($uri, strlen('data:image/svg+xml;base64,'))));
        $this->assertNotFalse($svg);

        return $svg;
    }

    public function test_the_natal_chart_downloads_as_the_page_shows_it(): void
    {
        $this->practice()->forceFill(['display_name' => 'Vega Astrology', 'brand_color' => '#AA3300'])->save();
        $client = $this->client();

        // The page has the chart already: the PDF is drawn from it, with no calculation of its own.
        $this->actingAs($this->user)->getJson("/api/v1/clients/{$client}/chart")->assertOk();
        $calls = $this->engine->calls;

        $this->assertPdf($this->pdf("clients/{$client}/chart/pdf"), 'ana-petrovic-natal-chart.pdf');
        $this->assertSame($calls, $this->engine->calls);

        $html = $this->html();
        foreach (['Natal chart', 'Ana Petrović', 'Vega Astrology', 'Born 15 July 1985, 14:30', 'Novi Sad', 'Tropical zodiac', 'Placidus houses', 'Venus', 'Mars', 'Trine', '0°30′', '#aa3300', 'Prepared by Vega Astrology'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        // The wheel: the bodies' glyphs, the Ascendant's label and the trine's line.
        $wheel = $this->wheel();
        $this->assertSame('640', (string) $wheel['width']);
        $text = implode(' ', array_map('strval', $wheel->xpath('//*[local-name()="text"]')));
        foreach (['♀', '♂', '☉', 'ASC', 'MC'] as $glyph) {
            $this->assertStringContainsString($glyph, $text);
        }
        $this->assertNotEmpty($wheel->xpath('//*[local-name()="line"][@stroke="#2f5fa8"]'), 'the trine in its colour');
    }

    public function test_another_house_system_is_drawn_as_chosen_on_the_page(): void
    {
        $client = $this->client();

        $this->assertPdf($this->pdf("clients/{$client}/chart/pdf?house_system=whole_sign"), 'ana-petrovic-natal-chart.pdf');
        $this->assertStringContainsString('Whole Sign houses', $this->html());

        $this->pdf("clients/{$client}/chart/pdf?house_system=nope")->assertUnprocessable()->assertJsonValidationErrors('house_system');
    }

    public function test_transits_download_for_the_moment_on_the_page(): void
    {
        $client = $this->client();

        $this->assertPdf(
            $this->pdf("clients/{$client}/transits/pdf?at=2026-12-04T12:00&timezone=Europe/Belgrade"),
            'ana-petrovic-transits-2026-12-04.pdf',
        );

        $html = $this->html();
        $this->assertStringContainsString('Transits to the chart of Ana Petrović on 4 December 2026, 12:00 (Europe/Belgrade)', $html);
        $this->assertStringContainsString('Planets at this moment', $html);

        // The transiting planets around the natal chart: the larger canvas.
        $this->assertSame('800', (string) $this->wheel()['width']);

        $this->pdf("clients/{$client}/transits/pdf?at=yesterday")->assertUnprocessable()->assertJsonValidationErrors('at');
    }

    public function test_a_related_persons_chart_and_transits_download_too(): void
    {
        $person = $this->person($this->client());

        $this->assertPdf($this->pdf("related-people/{$person}/chart/pdf"), 'marko-maric-natal-chart.pdf');
        $this->assertStringContainsString('Marko Marić', $this->html());

        $this->assertPdf(
            $this->pdf("related-people/{$person}/transits/pdf?at=2026-12-04T12:00&timezone=UTC"),
            'marko-maric-transits-2026-12-04.pdf',
        );
    }

    public function test_synastry_and_the_composite_download_as_the_chosen_view(): void
    {
        $client = $this->client();
        $person = $this->person($client);

        $this->assertPdf($this->pdf("clients/{$client}/synastry/pdf?with_person={$person}"), 'ana-petrovic-marko-maric-synastry.pdf');
        $html = $this->html();
        $this->assertStringContainsString('Marko Marić compared with Ana Petrović', $html);
        $this->assertStringContainsString('Marko Marić in the houses of Ana Petrović', $html);
        $this->assertSame('800', (string) $this->wheel()['width']);

        $this->assertPdf(
            $this->pdf("clients/{$client}/synastry/pdf?with_person={$person}&view=composite"),
            'ana-petrovic-marko-maric-composite.pdf',
        );
        $this->assertStringContainsString('Composite chart of Ana Petrović and Marko Marić', $this->html());
        $this->assertSame('640', (string) $this->wheel()['width']);

        // Another client works as on the page; the client with themself does not.
        $other = $this->client('Iva', self::OTHER_BIRTH);
        $this->assertPdf($this->pdf("clients/{$client}/synastry/pdf?with_client={$other}"), 'ana-petrovic-iva-petrovic-synastry.pdf');

        $this->pdf("clients/{$client}/synastry/pdf?with_person={$person}&view=both")->assertUnprocessable()->assertJsonValidationErrors('view');
        $this->pdf("clients/{$client}/synastry/pdf?with_client={$client}")->assertUnprocessable()->assertJsonValidationErrors('with_client');
    }

    public function test_without_complete_birth_data_there_is_no_pdf(): void
    {
        $client = $this->client('Ana', null);
        $complete = $this->client('Iva');

        $this->pdf("clients/{$client}/chart/pdf")
            ->assertUnprocessable()
            ->assertJsonPath('message', __('pdf.incomplete'));
        $this->pdf("clients/{$client}/transits/pdf")->assertUnprocessable();
        $this->pdf("clients/{$complete}/synastry/pdf?with_client={$client}")->assertUnprocessable();
    }

    public function test_an_engine_failure_is_a_503_without_its_details(): void
    {
        $client = $this->client();

        $this->app->instance(EphemerisEngine::class, new class extends FakeEngine
        {
            public function calculate(ChartRequest $request): ChartResult
            {
                throw new EphemerisException('swetest: ephemeris file sepl_18.se1 not found');
            }
        });

        $response = $this->pdf("clients/{$client}/chart/pdf")->assertServiceUnavailable();
        $this->assertStringNotContainsString('swetest', $response->getContent());
    }

    public function test_nobody_from_another_workspace_gets_a_pdf(): void
    {
        $client = $this->client();
        $person = $this->person($client);

        $stranger = User::factory()->withWorkspace()->create();
        $strangersClient = Client::factory()->inWorkspace($stranger->current_workspace_id)->create();
        $strangersPerson = RelatedPerson::factory()->relatedTo($strangersClient)->create();

        $this->pdf("clients/{$client}/chart/pdf", $stranger)->assertNotFound();
        $this->pdf("clients/{$client}/transits/pdf", $stranger)->assertNotFound();
        $this->pdf("related-people/{$person}/chart/pdf", $stranger)->assertNotFound();
        $this->pdf("related-people/{$person}/transits/pdf", $stranger)->assertNotFound();
        $this->pdf("clients/{$client}/synastry/pdf?with_person={$strangersPerson->id}")->assertNotFound();
        $this->pdf("clients/{$strangersClient->id}/synastry/pdf?with_client={$client}", $stranger)->assertNotFound();
        $this->assertEmpty($this->documents);
    }

    public function test_the_practice_logo_goes_into_the_pdf_where_dompdf_can_draw_it(): void
    {
        Storage::fake(config('astrolabe.attachments.disk'));
        $disk = Storage::disk(config('astrolabe.attachments.disk'));
        $practice = $this->practice();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 100"><rect width="300" height="100" fill="#123456"/></svg>';

        // None: the practice's name stands in.
        $this->assertNull(PracticeLogo::dataUri($practice));

        $practice->forceFill(['logo_path' => $practice->id.'/branding/logo-a.svg'])->save();
        $disk->put($practice->logo_path, $svg);
        $this->assertSame('data:image/svg+xml;base64,'.base64_encode($svg), PracticeLogo::dataUri($practice));

        $client = $this->client();
        $this->pdf("clients/{$client}/chart/pdf")->assertOk();
        $this->assertSame(PracticeLogo::dataUri($practice), end($this->documents)['logo']);

        // A PNG or WebP needs GD (dompdf reads both with it); without GD the name stands in.
        $practice->forceFill(['logo_path' => $practice->id.'/branding/logo-b.png'])->save();
        $disk->put($practice->logo_path, 'png bytes');
        $this->assertSame('data:image/png;base64,'.base64_encode('png bytes'), PracticeLogo::dataUri($practice, withGd: true));
        $this->assertNull(PracticeLogo::dataUri($practice, withGd: false));

        $practice->forceFill(['logo_path' => $practice->id.'/branding/logo-c.webp'])->save();
        $disk->put($practice->logo_path, 'webp bytes');
        $this->assertSame('data:image/webp;base64,'.base64_encode('webp bytes'), PracticeLogo::dataUri($practice, withGd: true));
        $this->assertNull(PracticeLogo::dataUri($practice, withGd: false));

        // A logo whose file went missing.
        $practice->forceFill(['logo_path' => $practice->id.'/branding/logo-d.svg'])->save();
        $this->assertNull(PracticeLogo::dataUri($practice));
    }
}
