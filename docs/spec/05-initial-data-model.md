# 5. Početni model podataka

Ovo je konceptualni model, ne konačna lista migracija. Nazivi i kolone se potvrđuju pre implementacije svake faze.

> Verzija 2. Izmene: `sessions` → `consultations`; nova tabela `chart_calculations`; koordinate i vremenska zona rođenja više nisu opcione kada se očekuje karta; dodata podrazumevana podešavanja karte na workspace-u.
>
> Faza 1 (implementirano): `users.current_workspace_id`; `astrology_methods.workspace_id` umesto para `is_system` + `created_by_workspace_id`; `logo_path` i `aspect_orbs` odloženi do faza u kojima se koriste.
>
> Faza 4 (implementirano): `consultations` dobija `title`, `timezone` i `created_by`, a `service_id` i `appointment_id` čekaju usluge i termine; `attachments` dobija `client_id`, `kind` i `url`; `activity_events` je uvedena i dobila `visibility`.
>
> Faza 5 (implementirano): `workspaces.aspect_orbs` uveden; `chart_calculations.payload` dobija verziju formata (2) sa uglovima, kućama i aspektima, a verzija je deo `input_hash`; `chart_calculations.house_system` je traženi sistem.
>
> Faza 6a (implementirano): `services` sa pivot tabelom `service_astrology_method`; `consultations.service_id`; `related_people` bez podataka rođenja u sebi — oni su u zasebnoj tabeli `related_person_birth_details` iste strukture kao `client_birth_details`; `related_people.converted_client_id`; `client_relationships` sa jedinstvenim parovima; `chart_calculations.subject_type` dobija vrednost `related_person`.
>
> Faza 6b (implementirano): `appointments` sa `created_by`, `cancellation_reason`, `cancelled_at`; `consultations.appointment_id`; nove vrste događaja u `activity_events`.
>
> Faza 6c (implementirano): `tasks` dobija rok kako je unet (`due_date`, `due_time`, `timezone`) uz `due_at` kao UTC rok, i `completed_by`; nove vrste događaja `task` i `task_completed` u `activity_events`.
>
> Faza 7a (implementirano): `workspaces.transit_orbs`; tranziti se računaju po zahtevu i ne upisuju se u `chart_calculations` (`chart_type = transit` ostaje nekorišćen); Hiron je u `payload.positions` natalnih karata.
>
> Faza 7b (implementirano): `consultations.fee_amount` i `fee_currency`; `payments` bez `status` — status i dugovanje se izvode za konsultaciju; `kind` (`payment` / `refund`), `paid_on` umesto `paid_at`, `method` i `reference` umesto `payment_method` i `external_reference`, `created_by`, soft deletes; nova vrsta događaja `payment` u `activity_events`.
>
> Faza 7c (implementirano): `users.notification_preferences` i `users.next_digest_at`; `appointments.reminder_minutes`, `remind_at` i `reminder_sent_at`; `tasks.remind`. Tabela `notifications` (Laravel database kanal, Notification Center) nije uvedena — obaveštenja su za sada samo email. Od 18. 11. 2026 obaveštenja u aplikaciji su u sopstvenoj tabeli `app_notifications` (vidi ispod).
>
> Faza 8a (implementirano): `users.two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at` (Fortify, šifrovano ključem aplikacije); nove tabele `registration_invitations` (zatvorena beta) i `audit_logs` (bezbednost i kritične operacije) — obe van tenant scope-a.
>
> Faza 8b (implementirano): `payments.client_id` je nullable sa `nullOnDelete` (uplata ostaje anonimna kada se klijent trajno obriše); `workspaces.deletion_requested_at`, `deletion_requested_by`, `deletes_at` (zakazano brisanje prakse); nova tabela `workspace_exports`; novi događaji audit log-a. Rokovi čuvanja su u `config/astrolabe.php` („retention“) i primenjuje ih `php artisan data:prune`.
>
> Faza 8c1 (implementirano): `users.is_admin`, `suspended_at`, `suspension_reason`; nova tabela `feedback`; događaji admina u audit log-u. Audit log čita samo admin operatera.
>
> Faza 8c2 (implementirano): nova tabela `legal_acceptances` (prihvaćene verzije Terms i DPA, viđena Privacy Policy) i događaj `legal_accepted`. Sesija baze radi u UTC-u (`DB_TIMEZONE`, podrazumevano `+00:00`), pa TIMESTAMP kolone ne zavise od zone servera.

## Nalozi i workspace

### `users`

- `id`
- `name`
- `email`
- `password`
- `locale` — podrazumevano `en`
- `timezone` — IANA, podrazumevano iz browsera pri registraciji
- `current_workspace_id`, nullable — poslednji korišćeni workspace; samo nagoveštaj, članstvo se uvek ponovo proverava
- `email_verified_at`
- `notification_preferences`, JSON, nullable — Settings → Notifications (Faza 7c): `appointment_reminders`, `reminder_minutes`, `task_digest`, `digest_time`, od Faze 9b `portal_bookings` („New portal booking“), `quiet_hours` (`{start, end}` ili `null`); od 18. 11. 2026 `channels` — `{vrsta: {mail: bool, app: bool}}` za vrste `appointment_reminder`, `task_digest`, `portal_booked`, `portal_requested`, `portal_moved`, `portal_move_requested`, `portal_cancelled`, `export_ready`, `practice_deletion_scheduled`, `practice_deletion_cancelled`, `practice_deleted` (samo `mail`); stari prekidači se čitaju dok `channels` ne postoji i vraćaju se kao „bar jedan kanal uključen“; sačuvane vrednosti se slažu preko podrazumevanih (podsetnik 24 h ranije, jutarnji mejl u 08:00, mejlovi o rezervacijama iz portala uključeni, tihi sati 22:00–08:00), pa `null` znači podrazumevano
- `next_digest_at`, nullable — sledeći jutarnji mejl o zadacima, UTC; računa se iz `digest_time` i `timezone` pri svakoj njihovoj promeni i posle slanja; `null` kada je mejl isključen
- `two_factor_secret`, `two_factor_recovery_codes`, nullable, šifrovani — prijava u dva koraka (Faza 8a); `two_factor_confirmed_at`, nullable — uključena je tek kada je prvi kod potvrđen. Nikada se ne šalju u API odgovorima (`hidden`); API vraća samo `two_factor_enabled`
- `is_admin`, boolean, podrazumevano `false` — admin nalog operatera (Faza 8c): pravi ga samo `admin:create`, nema praksu, nikad se ne postavlja iz zahteva
- `suspended_at`, nullable; `suspension_reason`, nullable, do 500 znakova — nalog koji je operater suspendovao (Faza 8c): prijava i svaki zahtev se odbijaju dok se ne vrati
- timestamps

### `registration_invitations` (nije tenant)

Poziv za registraciju (Faza 8a); pravi ga operater komandom `invitations:send` ili iz admina. Obavezan samo dok je `REGISTRATION_MODE=invite`; sa otvorenom registracijom (od 13. 11. 2026) popunjava adresu i beleži se kao iskorišćen.

- `id`
- `email` — mala slova; registracija mora biti na tu adresu
- `token_hash` — SHA-256 tokena iz linka, jedinstven; sam token postoji samo u mejlu
- `note`, nullable — operaterova beleška (npr. ko je preporučio)
- `expires_at`
- `accepted_at`, nullable; `user_id`, nullable — nalog napravljen pozivom
- `revoked_at`, nullable — opozvan ili zamenjen novim pozivom za istu adresu
- timestamps

Status (`valid`, `expired`, `used`, `revoked`) se izvodi. Poziv se pri registraciji zaključava (`lockForUpdate`), pa jedan link pravi tačno jedan nalog.

### `audit_logs` (nije tenant)

Ko je, šta, kada i odakle uradio — za bezbednost i kritične operacije (dokument 06). Redovi se samo dodaju; ništa ih ne menja niti obnavlja. Nije vremenska linija klijenta (`activity_events`).

- `id`
- `workspace_id`, nullable — praksa u kojoj se desilo; prijave i događaji naloga je nemaju
- `user_id`, nullable — ko (ili čiji nalog, kod neuspele prijave); `null` za pokušaj na nepostojeću adresu i za komande
- `event` — zatvorena lista (`App\Enums\AuditEvent`): `login`, `login_failed`, `lockout`, `logout`, `registered`, `email_verified`, `email_changed`, `password_changed`, `password_reset`, `other_sessions_signed_out`, `two_factor_enabled`, `two_factor_disabled`, `two_factor_failed`, `recovery_codes_regenerated`, `recovery_code_used`, `invitation_sent`, `invitation_revoked`, `invitation_accepted`, `payments_exported`, `file_downloaded`, `record_deleted`, `practice_settings_changed`; od Faze 8b i `client_erased` (brojevi po vrsti, nikad ime), `practice_export_requested`, `practice_export_downloaded`, `practice_deletion_requested`, `practice_deletion_cancelled`, `practice_erased`, `retention_applied` i `backup_restored` (poslednja tri bez osobe — raspored ili komanda operatera); od Faze 8c `admin_created`, `admin_viewed` (ekran i nazivi filtera; predmet je astrolog kada se gleda njegov nalog), `admin_two_factor_reset`, `admin_verification_resent`, `account_suspended`, `account_restored` (sa razlogom koji je upisao operater — jedini slobodan tekst u audit log-u, nikad podaci klijenata), `admin_job_retried`, `admin_job_deleted`, `feedback_sent`; od Faze 8c2 `legal_accepted` (nazivi i verzije dokumenata); neuspela prijava suspendovanog naloga nosi `suspended`
- `subject_type`, `subject_id`, nullable — kratko ime (`consultation`, `attachment`, `client_relationship` …) i id
- `properties`, JSON, nullable — samo nazivi i brojevi (izmenjena polja, filteri izvoza, `permanently`, `remembered`), nikada vrednosti: bez imena klijenata, podataka rođenja, mejl adresa i unetih lozinki
- `ip_address`, `user_agent` (skraćen na 255)
- `created_at`

Indeksi: `(user_id, created_at)`, `(workspace_id, created_at)`, `(event, created_at)`. Čuva se 12 meseci (`RETENTION_AUDIT_LOG_MONTHS`, Faza 8b); kada se praksa ili nalog obrišu, njihovi zapisi ostaju do tog roka sa praznim `workspace_id` / `user_id`.

### `workspaces`

- `id`
- `name`
- `slug`
- `default_locale`
- `timezone`
- `default_currency`
- `logo_path` — Faza 6 (branding)
- `default_house_system` — npr. `placidus`
- `default_zodiac_mode` — `tropical` ili `sidereal`
- `default_ayanamsa`, nullable — npr. `lahiri`; obavezno samo za `sidereal`
- `aspect_orbs`, JSON, nullable — koji aspekti se prikazuju i sa kojim orbom (Faza 5): `{"aspects": {"conjunction": {"enabled": true, "orb": 8}, …}, "luminary_bonus": 1.5}`; `null` znači podrazumevane vrednosti iz dokumenta 11. Čuva se ceo i normalizovan, pa kasnija promena podrazumevanih vrednosti ne pomera već sačuvana podešavanja
- `transit_orbs`, JSON, nullable — isti oblik kao `aspect_orbs`, zaseban skup za tranzite (Faza 7a); `null` znači podrazumevane vrednosti za tranzite iz dokumenta 11 (uži orbi, bez dodatka za Sunce i Mesec). Ne ulazi u `input_hash` natalne karte, jer se tranziti ne keširaju
- `deletion_requested_at`, nullable; `deletion_requested_by`, nullable (`nullOnDelete`); `deletes_at`, nullable, indeks — Faza 8b: vlasnik je zakazao brisanje prakse; dok je `deletes_at` postavljen praksa je zatvorena, a na taj dan je `data:prune` briše sa svim podacima i nalozima koji ne pripadaju drugoj praksi
- timestamps

`slug` je jedinstven, generisan jednom pri kreiranju i ne menja se sa nazivom, jer će se koristiti u javnim booking URL-ovima.

### `feedback` (Faza 8c, nije tenant)

- `id`, `user_id`, nullable (`cascadeOnDelete` — tekst odlazi sa nalogom autora), `workspace_id`, nullable (`nullOnDelete`)
- `category` — `bug`, `idea`, `question`, `other`
- `message` — tekst astrologa, do 5000 znakova
- `page`, nullable — ekran kao obrazac (`/clients/:id/edit`), bez id-jeva i parametara
- `user_agent`, nullable; `app_version`, nullable (Git commit ili `APP_VERSION`)
- `handled_at`, nullable — operater je označio kao rešeno
- timestamps

Indeks: `(handled_at, created_at)`. Čita je samo admin operatera.

### `legal_acceptances` (Faza 8c2, nije tenant)

- `id`, `user_id` (`cascadeOnDelete` — zapis traje koliko i nalog)
- `document` — `terms`, `dpa`, `privacy`
- `version` — datum teksta koji je prihvaćen (`2026-12-02`, zaglavlje `updated`); tekstovi su u repou, od 2. 12. 2026 jedan fajl po dokumentu `resources/legal/<dokument>.md` (ranije `resources/legal/<dokument>/<verzija>.md`)
- `accepted_at`; `ip_address`, nullable; `user_agent`, nullable
- jedinstven `(user_id, document, version)`

Prihvatanje Terms i DPA i „viđeno“ za Privacy Policy, pri registraciji. Od 2. 12. 2026 izmena teksta ne traži novo prihvatanje (nema `legal.accepted` ni ekrana nove verzije). Dokumenti se ne čuvaju u bazi.

### Pretplata prakse (B1, 2. 12. 2026)

Kolone na `workspaces` (dokument 07, „Stanje posle B1“), nisu fillable i postavljaju se kroz `forceFill`:

- `plan` — `solo` | `professional` (Freemius „unique name“), nullable dok traje trial ili kada istekne bez paketa;
- `subscription_status` — `trialing` (podrazumevano) | `active` | `past_due` | `cancelled` | `expired`, sa indeksom;
- `trial_ends_at`, `current_period_ends_at`, `grace_ends_at` — kraj triala, plaćenog perioda i 14 dana posle neuspele naplate;
- `expired_at` — od kada je praksa samo za čitanje (od nje se računa 90 dana);
- `subscription_notices` (JSON) — koji mejlovi o trialu i brisanju su već poslati (`trial_ending`, `read_only`, `deletion_14`, `deletion_3`).

Važeći status se čita kroz datume (`Subscription::status()`, a u SQL-u `Workspace::scopeNotReadOnly()`). Portal je otvoren samo za `Workspace::scopePortalOpen()`: praksa nije zakazana za brisanje, nije samo za čitanje i ima paket Professional.

### Freemius (B2, 2. 12. 2026)

- Na `workspaces`:
  - `freemius_user_id`;
  - `freemius_license_id` (jedinstven);
  - `billing_cycle` (`monthly` | `annual`);
  - `subscription_synced_at`.
- `freemius_purchases`: jedan red po Freemius licenci.
  - Kolone: `license_id` (jedinstven), `freemius_user_id`, `email`, `plan`, `workspace_id` (nullable, null = još nije preuzeta), `claimed_at`, `environment`.
  - Briše se sa praksom; nepreuzeta posle 90 dana.
- `freemius_events`: `event_id` (jedinstven), `type`, `license_id`, `received_at`, `processed_at`.
  - Služi da se isti webhook ne obradi dvaput.
  - Telo događaja se ne čuva; red se briše posle 90 dana.
- `subscription_payments`: uplate i povraćaji pretplate.
  - Kolone: `workspace_id`, `freemius_payment_id` (jedinstven), `type` (`payment` | `refund`), `gross`, `vat`, `currency`, `plan`, `billing_cycle`, `is_renewal`, `paid_at`.
  - Briše se sa praksom; ne ulazi u izvoz prakse.

### `workspace_calculation_days` (B1)

- `workspace_id` (FK, briše se sa praksom), `day` (kalendarski dan astrologa), `calculations` — broj zahteva sa pokretanjem engine-a tog dana, samo u trialu;
- jedinstven `(workspace_id, day)`; `data:prune` briše redove starije od 7 dana.

### `workspace_exports` (Faza 8b)

- `id`, `workspace_id` (`cascadeOnDelete`), `requested_by`, nullable (`nullOnDelete`)
- `status` — `pending`, `ready`, `failed`
- `disk`, `path`, nullable — ZIP na privatnom disku `exports` (`<workspace_id>/<uuid>.zip`)
- `file_size`, nullable; `counts`, JSON — koliko je čega ušlo (klijenti, konsultacije …)
- `completed_at`, `expires_at`, nullable — preuzimanje dok `expires_at` nije prošao (7 dana), zatim `data:prune` briše fajl i red
- timestamps

Indeksi: `(workspace_id, created_at)`, `expires_at`. Trajno brisanje klijenta briše sve izvoze prakse (sadrže ga).

### `workspace_user`

- `workspace_id`
- `user_id`
- `role` — `owner`, `member`
- `status` — `active`, `invited`, `suspended`; samo `active` daje pristup
- timestamps

## Astrološke metode

### `astrology_methods`

- `id`
- `name`
- `slug` — jedinstven unutar workspace-a
- `workspace_id`, nullable — `null` za ugrađene metode koje vide svi; inače metoda koju je workspace sam dodao
- `suggested_house_system`, nullable
- `suggested_zodiac_mode`, nullable
- `suggested_ayanamsa`, nullable
- timestamps

Predloženi parametri služe samo kao podrazumevana vrednost pri kreiranju karte. Astrolog ih uvek može promeniti.

Ugrađene metode su referentni podaci i unose se u samoj migraciji, ne preko seedera. Nazivi ugrađenih metoda prevode se na frontendu po `slug`-u. `is_system` nije kolona nego izvedena vrednost (`workspace_id` je `null`), da dve kolone ne bi mogle da se raziđu.

### `workspace_astrology_method`

- `workspace_id`
- `astrology_method_id`
- `is_default`

### `client_astrology_method`

- `client_id`
- `astrology_method_id`
- `is_default`
- `notes`, nullable

## Klijenti

### `clients`

- `id`
- `workspace_id`
- `assigned_user_id`, nullable
- `first_name`
- `last_name`
- `email`, nullable
- `phone`, nullable
- `country_code`, nullable
- `timezone`, nullable
- `preferred_locale`, nullable
- `status`
- `internal_notes`, nullable
- `last_activity_at`, nullable
- timestamps
- soft deletes

### `client_birth_details`

- `id`
- `workspace_id` — kao i svaki tenant entitet
- `client_id`, jedinstven
- `birth_date`, nullable
- `birth_time`, nullable
- `birth_timezone` — IANA identifikator, nullable samo dok datum nije unet
- `birth_place`, nullable
- `birth_country_code`, nullable
- `latitude`, decimal(9,6), nullable
- `longitude`, decimal(9,6), nullable
- `place_id`, nullable — GeoNames id izabranog mesta; samo trag porekla, vrednosti su već kopirane
- `geocode_source`, nullable — `geonames` ili `manual`
- `time_accuracy` — `exact`, `approximate`, `unknown`, `rectified`
- `data_source`, nullable
- `notes`, nullable
- timestamps

Originalni lokalni datum, vreme i vremenska zona čuvaju se odvojeno. Podatak rođenja se ne svodi samo na UTC vrednost.

**Pravila:**

- `latitude`, `longitude` i `birth_timezone` su tehnički nullable, ali su **obavezni da bi se karta izračunala**; validacija to proverava na nivou akcije, ne kolone;
- razrešene vrednosti se zamrzavaju pri unosu i ne razrešavaju se ponovo pri proračunu;
- ručna izmena koordinata i zone mora biti dozvoljena i beleži se preko `geocode_source = manual`;
- promena bilo kog polja u ovoj tabeli poništava keš izračunatih karata za tog klijenta;
- ponovno slanje istog `place_id` ne kopira mesto iznova, pa ni kasniji uvoz GeoNames podataka ne menja sačuvane koordinate i zonu.

`geocode_confidence` je izostavljen: kod lokalne baze astrolog sam bira mesto sa liste, pa nema procene pouzdanosti.

### `countries` (referentni podaci, nisu tenant)

Iz GeoNames `countryInfo.txt`; dolazi uz šemu (fajl je u `database/data/geonames`), a `countries:import` ga mesečno osvežava.

- `code` — ISO 3166-1 alpha-2, primarni ključ
- `iso3`, `name` (engleski, samo kao rezerva — prikazani naziv daje browser na jeziku korisnika), `capital`, `continent`
- `currency_code`, `phone_code` (npr. `381`, `1-684`), `languages`, `population`, `geoname_id`

Telefon klijenta se i dalje čuva kao jedan tekst sa međunarodnim prefiksom (`+381 60 1234567`); forma samo nudi izbor pozivnog broja.

### `places` i `place_names` (referentni podaci, nisu tenant)

Lokalna kopija GeoNames baze, puni je `php artisan places:import`, a osvežava se mesečno.

- `places`: `id` (GeoNames id), `name`, `ascii_name`, `country_code`, `admin1_code`, `admin1_name`, `admin2_code`, `admin2_name`, `latitude`, `longitude`, `timezone` (IANA), `population`, `feature_code`, `modified_on`
- `place_names`: `place_id`, `search_name`, `major` — svi nazivi mesta (drugi jezici i pisma, istorijski nazivi) normalizovani u mala ASCII slova, za pretragu po prefiksu; `major` označava mesta sa 1.000+ stanovnika i administrativna sedišta (za kratke upite)

### `client_relationships`

- `id`
- `workspace_id`
- `client_id`
- `related_client_id`, nullable
- `related_person_id`, nullable
- `relationship_type` — `partner`, `child`, `parent`, `sibling`, `friend`, `business_partner`, `other`; šta je druga strana klijentu
- `notes`, nullable — do 500 znakova
- timestamps

Tačno jedno od `related_client_id` i `related_person_id` je postavljeno (proverava aplikacija). Jedinstveni parovi `(client_id, related_client_id)` i `(client_id, related_person_id)`; veza dva klijenta se ne unosi dvaput ni u suprotnom smeru. Sa profila `related_client_id` vrsta se čita obrnuto (`child` ↔ `parent`, ostale su simetrične).

### `related_people`

- `id`
- `workspace_id`
- `first_name`, `last_name` (nullable), `email` (nullable), `phone` (nullable)
- `converted_client_id`, nullable — klijent u kog je osoba pretvorena
- timestamps
- soft deletes

### `related_person_birth_details`

Iste kolone i ista pravila kao `client_birth_details`, sa `related_person_id` (jedinstven) umesto `client_id`. Zasebna tabela iste strukture (a ne kolone u `related_people`) znači da ista logika važi za oba — zamrzavanje mesta, provera šta nedostaje za kartu — i da se pri pretvaranju u klijenta podaci kopiraju red u red.

Povezana osoba sa kompletnim podacima rođenja može imati sopstvenu izračunatu kartu (`chart_calculations.subject_type = related_person`).

## Oznake

### `tags`

- `id`
- `workspace_id`
- `name`
- `color`, nullable
- timestamps

### `client_tag`

- `client_id`
- `tag_id`

## Astrološki proračun

### `chart_calculations`

- `id`
- `workspace_id`
- `subject_type` — polimorfno: `client` ili `related_person`
- `subject_id`
- `chart_type` — `natal`; kasnije `solar_return`. Vrednosti `transit` i `synastry` su predviđene, ali se ne koriste: tranziti (Faza 7a) i sinastrija sa kompozitom (Faza 7e) se računaju po zahtevu i ne čuvaju (vidi ispod)
- `input_hash` — sha256 normalizovanog ulaza
- `julian_day_ut` — decimal, visoke preciznosti
- `house_system` — traženi sistem; `null` kada nema vremena rođenja. Stvarno upotrebljeni sistem je u `payload.houses.system` (razlikuju se iznad polarnog kruga)
- `zodiac_mode`
- `ayanamsa`, nullable
- `payload` — JSON. Verzija 2 (Faza 5): `version`, `location` (širina i dužina), `positions` (telo, dužina, brzina, retrogradno, `house`), `houses` (`system`, `requested_system`, `cusps` — 12 dužina), `angles` (`asc`, `mc`, `dsc`, `ic`, `vertex`, `armc`), `aspects` (`a`, `b`, `type`, `orb`, `applying`), `aspect_settings` (orbi sa kojima je računato) i `moon_range` kod nepoznatog vremena. Verzija 1 (Faza 3) ima samo `positions` i `moon_range`; takvi redovi ostaju kakvi jesu
- `engine_name`
- `engine_version`
- `ephemeris_version`, nullable
- `tzdata_version`, nullable
- `time_accuracy` — kopija iz podataka rođenja u trenutku proračuna (Faza 3)
- `calculated_at`
- timestamps

Indeksi:

```text
UNIQUE (subject_type, subject_id, chart_type, input_hash)
INDEX  (workspace_id, subject_type, subject_id)
```

`input_hash` obuhvata i verziju formata `payload`-a i orbe workspace-a: promena formata ili orba vodi novom proračunu, a postojeći redovi — i snimci na konsultacijama — ostaju.

**Ova tabela je keš i istorijski zapis, nikada izvor istine.** Izvor istine ostaje `client_birth_details`. Ako se tabela obriše, sve karte se mogu ponovo izračunati iz podataka rođenja.

`input_hash` obuhvata sve što ulazi u proračun: julijanski dan, koordinate, sistem kuća, zodijak, ayanamsu i listu tela, a od Faze 3 i `time_accuracy` i „otisak“ engine-a (naziv, verzija i kontrolne sume fajlova efemerida), tako da nova verzija engine-a ili novi fajlovi daju novi proračun umesto tihe zamene. Kada se bilo šta od toga promeni, hash se ne poklapa i pokreće se novi proračun. Stari zapis ostaje, što je korisno pri rektifikaciji vremena kada astrolog upoređuje varijante.

`engine_version`, `ephemeris_version` i `tzdata_version` se čuvaju jer promena bilo koje od njih može promeniti rezultat. Bez tog podatka nije moguće objasniti zašto se stara i nova karta razlikuju.

**Tranziti (Faza 7a) se ne upisuju ovde.** Nebo u jednom trenutku je isto za sve klijente, a pogled na drugi datum je jeftin (jedan poziv engine-a za godinu dana pre i posle trenutka), pa bi keš po klijentu i trenutku rastao bez koristi. Kešira se samo natalna karta ispod tranzita. Hiron (od Faze 7a) je deo liste tela, pa se svaka natalna karta jednom ponovo izračunala i dobila novi red; stari redovi i snimci na konsultacijama ostaju bez Hirona.

## Konsultacije i beleške

### `consultations`

> Ranije `sessions`. Preimenovano zbog sudara sa Laravel `sessions` tabelom pri `SESSION_DRIVER=database` i zbog pojmovne zbrke sa terminom i auth sesijom.

- `id`
- `workspace_id`
- `client_id` — postavlja se pri kreiranju i ne menja
- `created_by`, nullable
- `service_id`, nullable — Faza 6a; strani ključ bez brisanja (usluga u upotrebi se ne briše)
- `appointment_id`, nullable — Faza 6b; termin iz kog je konsultacija zabeležena (postavlja se pri kreiranju i ne menja)
- `chart_calculation_id`, nullable — snimak karte u trenutku konsultacije
- `title`, nullable — vrsta konsultacije slobodnim tekstom; od Faze 6a opcion i uz uslugu (bez naslova konsultacija se zove po usluzi)
- `starts_at`, nullable — UTC; obavezan za svaki status osim `draft`
- `timezone`, nullable — IANA zona u kojoj je vreme uneto (dokument 06, „Vremenske zone“)
- `duration_minutes`, nullable
- `fee_amount`, nullable — Faza 7b; cena u najmanjoj jedinici valute; 0 je „bez naplate“, `null` znači da cena nije postavljena
- `fee_currency`, nullable — ISO 4217
- `status` — `draft`, `scheduled`, `completed`, `cancelled`, `no_show`
- `topics`, nullable — običan tekst
- `internal_notes`, nullable — formatiran tekst (sanitizovan HTML)
- `client_summary`, nullable — formatiran tekst
- `next_steps`, nullable — formatiran tekst
- timestamps
- soft deletes

Indeksi: `(workspace_id, starts_at)`, `(workspace_id, client_id, starts_at)`, `(workspace_id, status)`.

`chart_calculation_id` pokazuje na red u `chart_calculations`. Proračuni se ne prepisuju — promena ulaza daje novi red — pa snimak ostaje tačno ono što je astrolog gledao. Zato se red na koji pokazuje konsultacija ne sme brisati pri eventualnom čišćenju keša; strani ključ ima `nullOnDelete` kao poslednju zaštitu.

### `consultation_astrology_method`

- `consultation_id`
- `astrology_method_id`

### `notes`

- `id`
- `workspace_id`
- `client_id` — postavlja se pri kreiranju i ne menja
- `consultation_id`, nullable — samo konsultacija istog klijenta
- `created_by`
- `title`, nullable
- `content` — formatiran tekst (sanitizovan HTML)
- `visibility` — `private` (podrazumevano), `team`, `shared_with_client`
- timestamps
- soft deletes

## Fajlovi

### `attachments`

- `id`
- `workspace_id`
- `client_id`, nullable — klijent kome prilog pripada, i kada je na konsultaciji (Faza 4)
- `uploaded_by`
- `attachable_type` — `client`, `consultation` (kasnije `note`, `task`)
- `attachable_id`
- `kind` — `file` ili `link` (Faza 4)
- `original_name` — naziv fajla kakav je poslat, ili naslov linka; samo metapodatak
- `url`, nullable — samo za `link`, `http`/`https`
- `storage_disk`, nullable — za `file`
- `storage_path`, nullable — interno ime: `{workspace}/{godina}/{mesec}/{uuid}.{ekstenzija}`
- `mime_type`, nullable — tip potvrđen iz sadržaja, ne onaj koji je poslao browser
- `file_size`, nullable
- `visibility`
- `checksum`, nullable — sha256
- timestamps
- soft deletes

Indeksi: `(attachable_type, attachable_id)`, `(workspace_id, client_id, created_at)`.

Polimorfna veza omogućava priloge na klijentu, konsultaciji, belešci ili zadatku. `client_id` je denormalizovan (klijent konsultacije se ne menja), da bi svi fajlovi jednog klijenta bili jedan indeksirani upit.

## Usluge i termini

### `services`

- `id`
- `workspace_id`
- `name`
- `description`, nullable
- `duration_minutes`
- `price_amount`, nullable
- `currency`
- `location_type` — `online`, `in_person`, `either`
- `color`, nullable — `indigo`, `sky`, `teal`, `green`, `amber`, `coral`, `rose`, `violet` (tokeni `--svc-*`)
- `requires_deposit`
- `is_active`
- timestamps

Novac se čuva kao celobrojna vrednost najmanje valutne jedinice ili kao precizan decimalni tip prema dogovorenoj konvenciji; ne koristi se floating-point.

> Faza 6a: dogovorena konvencija je ceo broj u najmanjoj jedinici (ISO 4217; `config('astrolabe.currency_decimals')` navodi valute bez decimala). Bez cene valuta ostaje (podrazumevana valuta workspace-a). `(workspace_id, name)` je jedinstven.

### `service_astrology_method`

- `service_id`
- `astrology_method_id`

Metode za koje je usluga namenjena; bez njih — bilo koja.

### `appointments`

- `id`
- `workspace_id`
- `client_id`
- `service_id`, nullable
- `assigned_user_id`
- `starts_at`
- `ends_at`
- `timezone`
- `status`
- `location_type`
- `location_details`, nullable
- `booking_source` — `manual`, `portal`, `public`, `import`
- `notes`, nullable
- timestamps
- soft deletes

> Faza 6b (implementirano): `created_by` (nullable), `cancellation_reason` i `cancelled_at` (nullable). `starts_at` / `ends_at` su UTC (`datetime`), `timezone` je IANA zona unosa. `status` — `scheduled`, `completed`, `cancelled`, `no_show` (od Faze 9b i `requested` — zahtev iz portala koji čeka potvrdu i zauzima vreme kao zakazan; vidi „Klijentski portal — zakazivanje“); otkazan termin ne zauzima vreme. `location_type` — `online` ili `in_person` (usluga sa `either` prepušta izbor terminu). `service_id` ima strani ključ bez brisanja (usluga u upotrebi se ne briše). Indeksi: `(workspace_id, starts_at)`, `(workspace_id, assigned_user_id, starts_at)`, `(workspace_id, client_id, starts_at)`. Termini se ne brišu kroz aplikaciju (soft delete kolona postoji za pravila čuvanja podataka). Veza sa konsultacijom je `consultations.appointment_id` (najviše jedna konsultacija po terminu, proverava aplikacija pod zaključavanjem reda termina).
>
> Faza 7c (implementirano): podsetnik astrologu — `reminder_minutes` (nullable, koliko minuta pre početka; `null` = bez podsetnika; novi termin dobija uobičajeno vreme astrologa), `remind_at` (nullable, UTC trenutak slanja: početak minus `reminder_minutes`, pomeren iz tihih sati astrologa; `null` kada termin nije zakazan, kada astrolog ima isključene podsetnike ili kada je trenutak već prošao) i `reminder_sent_at` (nullable). Pomeranje, promena vremena podsetnika, statusa ili astrologa ponovo računa `remind_at`; novi trenutak znači nov, neposlat podsetnik. Indeks `(reminder_sent_at, remind_at)` bez `workspace_id`, jer scheduler traži dospele podsetnike u svim workspace-ima.

## Plaćanja

### `payments`

> Faza 7b: uplata je primljen novac (ili povraćaj), bez statusa. Status naplate i dugovanje se izvode za konsultaciju iz njene cene i uplata — ništa od toga se ne čuva.

- `id`
- `workspace_id`
- `client_id` — kod uplate za konsultaciju ili termin, njihov klijent; od Faze 8b nullable (`nullOnDelete`): kada se klijent trajno obriše, uplata ostaje bez klijenta, konsultacije, termina, reference i napomene (anonimna, samo zapis — ne menja se, može se ukloniti)
- `consultation_id`, nullable — `nullOnDelete`
- `appointment_id`, nullable — termin za koji je plaćen avans; `nullOnDelete`
- `created_by`, nullable
- `kind` — `payment` ili `refund`
- `amount` — uvek pozitivan, u najmanjoj jedinici valute
- `currency` — ISO 4217
- `paid_on` — dan prijema kako je unet (datum, bez vremena)
- `method`, nullable — `bank_transfer`, `card`, `cash`, `paypal`, `other`
- `reference`, nullable — npr. broj računa ili poziv na broj
- `notes`, nullable — običan tekst
- timestamps
- soft deletes

Indeksi: `(workspace_id, paid_on)`, `(workspace_id, client_id)`, `(workspace_id, consultation_id)`, `(workspace_id, appointment_id)`.

Pravila: primljeno za konsultaciju = zbir uplata − zbir povraćaja; uplate jedne konsultacije su u jednoj valuti (valuti cene, a bez cene — prve uplate); avans (uplata sa `appointment_id` bez `consultation_id`) dobija `consultation_id` kada se iz termina zabeleži konsultacija. Iznosi se nikada ne preračunavaju između valuta.

## Zadaci

### `tasks`

- `id`
- `workspace_id`
- `client_id`, nullable
- `consultation_id`, nullable
- `assigned_user_id`, nullable
- `created_by`
- `title`
- `description`, nullable
- `priority`
- `status`
- `due_at`, nullable
- `completed_at`, nullable
- timestamps
- soft deletes

> Faza 6c (implementirano): rok se čuva kako je unet — `due_date` (dan), `due_time` (nullable, lokalno vreme) i `timezone` (IANA zona unosa) — a `due_at` je izveden UTC rok: uneto vreme, ili početak sledećeg dana kada vremena nema, pa je „zakasneo“ jedno poređenje (`due_at <= now`). Dodat `completed_by` (nullable). `priority` — `low`, `normal`, `high`; `status` — `open`, `done`. `created_by` i `assigned_user_id` su nullable sa `nullOnDelete`; `client_id` briše zadatak sa klijentom, `consultation_id` se prazni. Indeksi: `(workspace_id, status, due_at)`, `(workspace_id, client_id, status)`, `(workspace_id, consultation_id)`. Na vremenskoj liniji zadatak klijenta ima projekcije `task` (u trenutku dodavanja) i `task_completed` (u trenutku završetka, dok je završen); obe se grade iz reda zadatka.
>
> Faza 7c (implementirano): `remind` (boolean, podrazumevano `true`) — „Remind me“: otvoren zadatak sa rokom tog dana ulazi u jutarnji mejl o zadacima.

## Vremenska linija

Za početak vremenska linija može biti izvedena iz konsultacija, beležaka, priloga, termina, uplata i zadataka.

**Napomena o realnoj složenosti:** izvedena vremenska linija znači paginirano sortiranje preko UNION-a šest različitih entiteta sa različitim kolonama i različitim pravilima autorizacije. To brzo postaje neprijatno za održavanje i sporo pri većem broju zapisa.

Zato se projekciona tabela `activity_events` planira kao **verovatna, a ne hipotetička** potreba, i uvodi se čim se pojavi prvi problem sa performansama ili složenošću upita — realno tokom Faze 4.

> Uvedeno u Fazi 4, odmah, umesto UNION-a: vremenska linija je od početka jedan indeksiran upit, a svaka sledeća faza (termini, uplate, zadaci) dodaje samo nove vrste događaja.

### `activity_events`

- `id`
- `workspace_id`
- `client_id`
- `subject_type`, `subject_id`
- `event_type`
- `occurred_at`
- `created_by`, nullable
- `visibility`, nullable — kopija vidljivosti beleške ili fajla, da vremenska linija ne prikaže tuđe privatne stavke (Faza 4)
- `summary`, nullable
- `metadata`, JSON, nullable
- timestamps

Indeksi: `(workspace_id, client_id, occurred_at)` za vremensku liniju i `(subject_type, subject_id, event_type)` za održavanje projekcije.

Tabela je projekcija i ne sme biti jedini izvor poslovnih podataka. Mora se moći ponovo izgraditi iz osnovnih tabela.

Dve vrste događaja:

| Vrsta | `event_type` | Kako nastaje |
|---|---|---|
| Projekcija reda | `client_created`, `consultation`, `note`, `file`, `chart_calculated`, `appointment` | Jedan događaj po redu u osnovnoj tabeli, održava ga model pri svakom čuvanju i brisanju (`ProjectsActivity`, `ActivityProjector`). Konsultacija i termin stoje na svom datumu, ne na datumu unosa; termin iz kog je zabeležena konsultacija nema svoju stavku (konsultacija ga zamenjuje). |
| Zapis promene | `client_updated`, `client_archived`, `client_restored`, `birth_details_updated`, `appointment_rescheduled`, `appointment_cancelled` | Beleži se u trenutku promene (`ActivityLog`). Izmene profila i podataka rođenja nose nazive promenjenih polja, nikad vrednosti; pomeranje termina nosi staro i novo vreme, a otkazivanje vreme termina i razlog (`subject` je tada termin). |

`php artisan activity:rebuild [--workspace=]` briše i ponovo pravi sve projekcije iz osnovnih tabela; zapisi promena ne postoje nigde drugde i ostaju netaknuti.

## Klijentski portal (Faza 9a, implementirano)

Plan i tokovi: dokument 12. Nalog portala nije u workspace-u; praksu vidi samo kroz prihvaćen poziv.

### `portal_users` (nisu tenant)

| Polje | Napomena |
|---|---|
| `email` | jedinstven, malim slovima; ista adresa nikad sama ne spaja zapise klijenata |
| `name` | nullable — pozdrav u portalu |
| `locale`, `timezone` | nullable; dok klijent ne izabere zonu, vremena su u zoni prakse |
| `email_verified_at` | prvo prihvatanje poziva ili prijava (mejl je stigao) |
| `last_signed_in_at` | |

Briše se zajedno sa sesijama i tokenima kada klijent ili praksa budu trajno obrisani i nijedna druga veza ne ostane, a preko `data:prune` kada nema aktivnu vezu 30 dana posle poslednjeg opoziva.

### `portal_access` (tenant)

`workspace_id`, `client_id`, `portal_user_id` (nullable dok poziv nije prihvaćen; `nullOnDelete`), `email` (adresa poziva), `status` — `invited`, `active`, `revoked`; `invited_by`, `invited_at`, `accepted_at`, `revoked_at`, `revoked_by`, `last_seen_at` (poslednja poseta te prakse, upisuje se najviše jednom u 5 minuta), `shared_seen_at` (kada je klijent poslednji put otvorio Shared — „novo od poslednje posete“). Najviše jedna veza `invited` ili `active` po klijentu (proverava se pod zaključanim redom klijenta); ponovni poziv posle opoziva pravi novu vezu, stara ostaje kao istorija. Portal čita veze naloga kroz `acrossPractices()` — uvek uz nalog.

### `portal_invitations`

`portal_access_id`, `token_hash` (SHA-256; sam token samo u mejlu, posle `#` u linku), `expires_at` (7 dana), `sent_at`, `used_at`, `revoked_at` (nov poziv istom klijentu ili opoziv). Završeni pozivi se brišu posle 30 dana.

### `portal_login_tokens`

`portal_user_id`, `token_hash` (link, SHA-256), `code_hash` (šestocifreni kod kao HMAC sa ključem aplikacije), `expires_at` (15 minuta), `used_at`, `attempts` (najviše 5 pogrešnih), `ip_address`, `user_agent`, `created_at`. Nov zahtev poništava raniji otvoren; iskorišćeni i istekli se brišu posle jednog dana.

### `portal_sessions`

Isti oblik kao Laravel `sessions`; `user_id` je id iz `portal_users` (piše ga `PortalSessionHandler`). Kolačić `astrolabe_portal_session` samo za portal host, 30 dana bez aktivnosti. Nikad se ne meša sa sesijama astrologa.

### Izmene postojećih tabela

- `workspaces`: `display_name` (nullable, ime za klijente), `logo_path` (nullable, na disku `attachments` pod `{workspace_id}/branding/`, novo ime pri svakoj promeni), `brand_color` (nullable, `#rrggbb`, malim slovima).
- `audit_logs`: `portal_user_id` (nullable, `nullOnDelete`) — izvršilac kada radnju radi klijent; tada je `user_id` prazan. Događaji: `portal_invitation_sent`, `portal_invitation_revoked`, `portal_access_accepted`, `portal_access_revoked`, `portal_signed_in`, `portal_sign_in_failed`, `portal_signed_out`, `portal_sessions_revoked`, `portal_file_downloaded`, `portal_profile_updated` (nazivi polja). Admin vidi samo broj naloga portala, nikad adresu.
- `activity_events`: `client_updated` sa `metadata.source = portal` kada klijent promeni telefon u portalu (`created_by` prazan).
- Izvoz prakse dobija `portal_access.json` (klijent, adresa, stanje, datumi; bez tokena i sesija).

## Klijentski portal — zakazivanje (Faza 9b, implementirano)

Plan i pravila: dokument 12, „Zakazivanje (9b)“ i „Stanje posle 9b“. Rezervacije iz portala idu vlasniku prakse (jedan astrolog dok ne dođu timovi); radno vreme ipak ima svaka osoba.

### `availability_rules` (tenant)

Nedeljno radno vreme osobe (Settings → Availability), jedan red po delu dana — dan može imati više delova.

| Polje | Napomena |
|---|---|
| `user_id` | čije je radno vreme (`cascadeOnDelete`); svako unosi samo svoje |
| `weekday` | 1–7, ISO (1 = ponedeljak) |
| `start_time`, `end_time` | vreme na satu (`TIME`, „HH:MM“) u zoni `timezone`; kraj „24:00“ = ponoć na kraju dana. Kraj posle početka, delovi istog dana se ne preklapaju (dodir je dozvoljen), najviše 10 u danu |
| `timezone` | IANA zona u kojoj je nedelja uneta; „9–17“ ostaje 9–17 i posle promene sata |

Indeks `(workspace_id, user_id, weekday)`. Čuvanje menja celu nedelju osobe odjednom, u transakciji pod zaključanim redom `workspace_user` (isti red zaključava rezervacija), pa provera pred upis nikad ne vidi pola nedelje.

### `availability_exceptions` (tenant)

Odsustvo ili dodatno vreme osobe, preko redovne nedelje.

| Polje | Napomena |
|---|---|
| `user_id` | čije je (`cascadeOnDelete`) |
| `kind` | `unavailable` (odsustvo) ili `available` (dodatno vreme) |
| `starts_at`, `ends_at` | UTC; ceo dan = od ponoći prvog do ponoći posle poslednjeg dana u zoni unosa; najviše 366 dana; ono što je već prošlo se ne prima |
| `timezone` | IANA zona unosa |
| `all_day` | čita se nazad kao dani (poslednji dan uključen) |
| `note` | nullable, do 500 znakova — interno, klijent je nikad ne vidi |

Indeks `(workspace_id, user_id, ends_at)`. Slobodno vreme = (radno vreme − odsustva) + dodatno vreme − termini, pa dodatno vreme važi i kada se poklapa sa odsustvom. Prošla odsustva se za sada ne brišu (ulaze u izvoz).

### `booking_policies` (tenant, jedan red po praksi)

Pravila zakazivanja u portalu (Settings → Booking, menja vlasnik). Red nastaje pri prvom čuvanju; do tada važe podrazumevane vrednosti (`BookingPolicy::DEFAULTS`). `workspace_id` je jedinstven.

| Polje | Podrazumevano | Napomena |
|---|---|---|
| `enabled` | `false` | klijenti mogu da zakazuju u portalu |
| `min_notice_minutes` | 1.440 | najranije zakazivanje od sada; 0–20.160 |
| `max_days_ahead` | 60 | najkasnije zakazivanje, u danima; 1–365 |
| `buffer_before_minutes`, `buffer_after_minutes` | 0, 15 | slobodno vreme oko svakog termina; 0–240 |
| `slot_step_minutes` | 30 | korak početaka od početka svakog dela radnog vremena; 5, 10, 15, 20, 30, 45, 60, 90 ili 120 |
| `requires_confirmation` | `false` | rezervacija čeka kao `requested` |
| `client_reschedule_until_hours`, `client_cancel_until_hours` | 24, 24 | nullable, 0–336; `null` = klijent to ne radi u portalu, 0 = do početka termina |
| `client_note` | `null` | običan tekst do 2.000 znakova, klijent ga vidi pri zakazivanju |

### Izmene postojećih tabela (9b)

- `services`: `bookable_in_portal` (boolean, podrazumevano `false`) — klijent može da zakaže samo aktivnu uslugu sa ovom oznakom.
- `appointments`:
  - status `requested` — zahtev iz portala koji čeka potvrdu astrologa; zauzima vreme kao `scheduled` (u kalendaru i za slobodna vremena portala); prelazi u `scheduled` (potvrda) ili `cancelled` (odbijanje), nikad ručnom izmenom statusa, i iz njega se ne beleži konsultacija;
  - `booking_source = portal` za termine iz portala; termin čuva zonu klijenta (njegovu zonu ili zonu prakse);
  - `portal_user_id` (nullable, `nullOnDelete`) — nalog portala koji je rezervisao;
  - `client_note` (nullable) — poruka klijenta astrologu uz rezervaciju (do 1.000 znakova); vidi je samo astrolog, portal je nikad ne vraća;
  - `proposed_starts_at`, `proposed_ends_at`, `proposed_at` (nullable, UTC; od 18. 11. 2026) — zahtev klijenta da se potvrđen termin pomeri, dok praksa potvrđuje rezervacije ručno: termin ostaje u svom vremenu, traženo vreme zauzima vreme za slobodna vremena portala dok astrolog ne potvrdi ili odbije; briše se pri svakoj promeni vremena ili statusa. Indeks `(workspace_id, assigned_user_id, proposed_starts_at)`. Audit `portal_appointment_move_requested`;
  - `cancelled_by` (nullable) — `practice` ili `client`; `declined_at` (nullable) — odbijen zahtev: tada je `cancellation_reason` poruka za klijenta (može biti prazna). Vraćanje otkazanog termina u drugi status (kalendar) briše oba;
  - `client_remind_at` (nullable) — UTC trenutak podsetnika klijentu, 24 h pre početka; samo za `scheduled`, ponovo se planira pri pomeranju i promeni statusa, `null` kada je trenutak već prošao; migracija ga je isplanirala i za zakazane termine od pre 9b koji počinju više od 24 h kasnije. `client_reminder_sent_at` (nullable) znači „obrađeno“ — upisuje se i kada mejl nije otišao (klijent nema upotrebljiv pristup portalu ili je isključio podsetnike); nov trenutak ga briše. Indeks `(client_reminder_sent_at, client_remind_at)` bez `workspace_id`, jer `notifications:send-client-reminders` traži dospele u svim praksama.
- `portal_users`: `appointment_reminders` (boolean, podrazumevano `true`) — Portal → Profile.
- `users.notification_preferences`: ključ `portal_bookings` (podrazumevano `true`).

### `message_texts` (19. 11. 2026)

Reči operatera za tekstove obaveštenja (Admin → Notifications): `locale`, `key` (prevodni ključ iz kataloga obaveštenja — `notifications.*`, `portal.mail.*`, `portal.push.*`, `mail_layout.*`, `operations.*`, `admin.feedback.*` i Laravel-ovi tekstovi mejlova za potvrdu adrese i novu lozinku), `value` (tekst sa istim oznakama `:name`), `updated_by` (FK na users, `nullOnDelete`), `created_at`, `updated_at`; jedinstveno `(locale, key)`. Prevodilac aplikacije (`OverridableTranslator`) daje ove reči ispred tekstova iz koda; queue worker ih čita ponovo pre svakog posla. Bez reda — tekst iz koda.

### `app_notifications` (18. 11. 2026)

Obaveštenja u aplikaciji (zvonce u zaglavlju), jedan red po obaveštenju jednoj osobi: `user_id` (FK, briše se sa nalogom), `workspace_id` (nullable, FK, briše se sa praksom; `null` = o nalogu), `kind` (vrsta iz `notification_preferences.channels`), `data` (JSON: samo id-jevi, UTC vremena i brojevi — bez imena i poruka; ime klijenta se čita pri prikazu liste, u praksi), `read_at`, `created_at`. Indeksi `(user_id, workspace_id, read_at)`, `(user_id, created_at)`, `created_at`. Retencija: `astrolabe.retention.app_notifications_days` (90, `RETENTION_APP_NOTIFICATIONS_DAYS`); brisanje prakse ih uklanja (`DeletePractice`). Nisu deo izvoza prakse (lično stanje, ne podaci prakse).
- `audit_logs`: `portal_appointment_booked` (sa statusom `scheduled` / `requested`), `portal_appointment_rescheduled`, `portal_appointment_cancelled` — izvršilac je `portal_user_id`. Izmene pravila zakazivanja su `practice_settings_changed` sa nazivima polja `booking.*` (samo promenjena). Radno vreme i odsustva se ne beleže (lično podešavanje, kao obaveštenja).
- `activity_events`: nova vrsta zapisa promene `appointment_confirmed` (vreme termina i zona); `appointment_rescheduled` i `appointment_cancelled` nose `metadata.source = portal` kada je to uradio klijent, a odbijen zahtev je `appointment_cancelled` sa `declined: true`; projekcija termina nosi `booking_source`.
- Izvoz prakse: nov `availability.json` (po osobi koja ima pravila ili izuzetke: ime, adresa, zona, pravila, izuzeci sa beleškom, i prošli), `booking_policy` u `practice.json` (sačuvana pravila ili podrazumevana), nove kolone termina (`portal_user_id`, `client_note`, `cancelled_by`, `declined_at`) i `bookable_in_portal` na uslugama. Brisanje prakse briše `availability_exceptions`, `availability_rules` i `booking_policies` pre naloga.

## PWA za klijente — web push (Faza 9c, implementirano)

Plan i pravila: dokument 12, „PWA za klijente (9c)“ i „Stanje posle 9c“. Service worker i manifest nemaju tabele: service worker čuva samo statične fajlove build-a i stranu „offline“ u Cache Storage pregledača, ništa o klijentu.

### `portal_push_subscriptions` (nisu tenant)

Jedan pregledač u kome je klijent posle prijave uključio obaveštenja (Portal → Profile → Notifications). Pripada nalogu portala, ne praksi — ne ulazi u izvoz prakse.

- `portal_user_id` (FK, `cascadeOnDelete` — odlazi sa nalogom portala), `portal_session_id` (nullable, indeks) — sesija portala u kojoj je pretplata napravljena: push ide samo dok ta sesija postoji i nije starija od roka sesije (`PortalPushSubscription::live()`).
- `endpoint` (text) — adresa push servisa pregledača; radi kao ključ, nikad se ne vraća SPA-u i ne upisuje u log ni audit; `endpoint_hash` (SHA-256, jedinstven) — po njemu se red traži i uređaj prepoznaje u SPA-u.
- `public_key` (p256dh), `auth_token`, `content_encoding` (`aes128gcm` ili `aesgcm`) — ključevi pregledača za šifrovanje poruke.
- `user_agent` (nullable) — opis uređaja u Profile; `last_used_at` (nullable) — poslednji push koji je servis prihvatio; timestamps.
- Briše se: odjava (pretplate te sesije), „Sign out everywhere“ (sve naloga), opoziv pristupa kada nalog nema drugu aktivnu vezu, istek sesije (`data:prune`, ključ `portal_push_subscriptions`), odgovor 404 / 410 push servisa, brisanje naloga (sa klijentom ili praksom). Najviše 10 uređaja po nalogu (najstariji odlazi).

### Izmene postojećih tabela (9c)

- `portal_users`: `notification_channel` (string, podrazumevano `email`) — `email`, `push` ili `both`; push bez živog uređaja ide mejlom. Prvi uređaj sa uključenim obaveštenjima menja `email` u `both`.
- `portal_users.notification_preferences` (JSON, nullable; 18. 11. 2026) — `{vrsta: {mail: bool, push: bool}}` za `booked`, `requested`, `moved_by_you`, `move_requested`, `cancelled_by_you`, `confirmed`, `declined`, `move_confirmed`, `move_declined`, `moved`, `cancelled`, `reminder`; vrsta koje nema sledi `notification_channel` i (za podsetnik) `appointment_reminders`. Slanje `notification_channel` kroz API vraća sve na taj kanal; prvi uređaj, ako nijedno obaveštenje nije bilo push, dodaje push uz mejl.
- `audit_logs`: `portal_push_enabled`, `portal_push_disabled` (izvršilac `portal_user_id`, bez adrese pretplate).

## Obaveštenja operatera (4. 12. 2026, implementirano)

### `announcements` (nisu tenant)

Baner koji operater piše u Admin → Announcements, za sve astrologe: `message` (text, do 500 znakova, običan tekst), `tone` (`info` ili `warning`), `starts_at` (UTC, indeks), `ends_at` (UTC, nullable — bez njega dok se ne ukloni; indeks), `created_by` (FK na users, `nullOnDelete`), timestamps. Uklanjanje briše red. Nije deo izvoza prakse.

### `announcement_dismissals`

Ko je zatvorio koje obaveštenje: `announcement_id` (FK, `cascadeOnDelete`), `user_id` (FK, `cascadeOnDelete`), `created_at`; primarni ključ `(announcement_id, user_id)`, indeks `user_id`. Odlazi sa obaveštenjem ili sa nalogom.

- `audit_logs`: `admin_announcement_saved` (`announcement`, `action` — `published` / `changed`, `tone`, `starts_at`, `ends_at`) i `admin_announcement_removed` (`announcement`); tekst se ne beleži. Pregled Admin → Deletions & exports je `admin_viewed` sa `screen = data_requests` (bez novih tabela).

## Javna stranica za zakazivanje (4. 12. 2026, implementirano)

- `booking_policies.public_page` (bool, podrazumevano `false`, posle `enabled`): vlasnik uključuje javnu stranicu (Settings → Booking).

### `public_booking_requests` (nisu tenant)

Zahtev sa javne stranice dok adresa nije potvrđena (dokument 12, „Javna stranica za zakazivanje“):

- veze i zahtev: `workspace_id` (FK, cascade), `service_id` (FK, cascade), `email` (malim slovima), `first_name` (100), `last_name` (100, nullable), `client_note` (text, nullable — poruka osobe);
- termin: `starts_at` (UTC), `timezone` (zona uređaja), `location_type` (nullable);
- potvrda: `token_hash` (char 64, jedinstven — SHA-256 linka), `code_hash` (char 64 — HMAC koda), `attempts`, `expires_at` (indeks), `used_at`;
- ishod i zahtev: `appointment_id` (FK, `nullOnDelete` — zahtev za termin koji je nastao), `ip_address`, `user_agent`, timestamps; indeks `(email, created_at)`.

Nalazi se po tokenu, ili po adresi i kodu, pre nego što je otvorena ijedna praksa, pa nije tenant model. Briše se dan posle nastanka (`data:prune`) i sa praksom; nije deo izvoza.

- `appointments.booking_source`: `public` — termin sa javne stranice (uvek nastaje kao `requested`).
- `clients`: klijent sa javne stranice nastaje sa statusom `lead`, astrologom za zakazivanje i zonom sa uređaja; `portal_access` bez `invited_by`, prihvaćen odmah.
- `audit_logs`: `public_booking_requested`, `public_booking_confirmed`; `portal_appointment_booked` dobija `source = public`.

## Obavezna pravila

- Svaki tenant entitet sadrži `workspace_id`.
- Jedinstveni indeksi uključuju workspace kada je vrednost jedinstvena samo unutar workspace-a.
- Foreign keys se definišu eksplicitno.
- Osetljivi zapisi koriste soft delete gde je opravdano; soft-deleted redovi se trajno brišu posle 30 dana (`data:prune`, Faza 8b), fajlovi i sa diska. Klijent nema soft delete u upotrebi: arhiva je status, a brisanje klijenta je odmah trajno.
- Svi statusi imaju jasno definisane dozvoljene vrednosti.
- API nikada ne prihvata `workspace_id` klijenta kao dokaz autorizacije.
- Izračunate karte su keš; brisanje keša ne sme prouzrokovati gubitak poslovnog podatka.
- Nijedna tabela se ne zove `sessions`; to ime pripada Laravelu.
