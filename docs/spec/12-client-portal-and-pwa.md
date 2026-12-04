# 12. Klijentski portal i PWA za klijente

> Nov dokument, 9. 10. 2026. Korisnik je odlučio da se zatvorena beta za sada ostavi po strani i da se **prvo uradi klijentski portal, a posle njega PWA za klijente**. Ovaj dokument je plan izvođenja: preuzima zahteve iz dokumenata 09 („Klijentski portal“) i 10 („Dostupnost i booking pravila“, „Klijentski prikaz“), dopunjuje ih modelom podataka, tokovima, bezbednošću i PWA delom, i deli posao na tri dela sa tačkom za pauzu posle svakog. Kada se deo uradi, detalji prelaze u dokumente 02, 05, 06, 09 i 10, kao u ranijim fazama.

> **9a — urađeno 9. 10. 2026** (commit `c123349`), **9b — urađeno 15. 10. 2026** (commit `a61bcda`), **9c — urađeno 15. 10. 2026** (commit `7761c55`); vidi „Stanje posle 9a“, „Stanje posle 9b“ i „Stanje posle 9c“ na kraju. Plan iz ovog dokumenta je završen.

> **Izmena 2. 12. 2026 (korisnik, dokument 07):** sa naplatom je portal deo paketa **Professional**. U praksi sa paketom Solo, u trialu (gde nema poziva) i u praksi samo za čitanje portal je zatvoren („Your portal is not open at the moment“), a pristup klijenata je pauziran, kao kod arhiviranog klijenta: nema prijave, rezervacija ni mejlova i push-a. Već zakazani termini ostaju u kalendaru astrologa. Paket Professional vraća pristup bez novih poziva. Nije implementirano.

## Odluke (korisnik, 9. 10. 2026 — sve preporuke)

| Pitanje | Odluka |
|---|---|
| Redosled | Beta (8d produkcija, 8e testeri) čeka; prvo portal, zatim PWA za klijente |
| Adresa portala | **`portal.astrolabepractice.com`** — poseban origin: svoj kolačić sesije, potpuno odvojen od prijave astrologa, sopstvena PWA. Lokalno nov WAMP vhost (predlog: `dev.lcl.portal.astrolabe.online`) |
| Prijava klijenta | **link na mejl + šestocifreni kod** kao zamena; bez lozinke. Google prijava je kasniji mali dodatak (Google Cloud OAuth klijent + paket `laravel/socialite` uz odobrenje) |
| Zakazivanje | Da, **pre PWA** — redosled 9a pregled → 9b zakazivanje → 9c PWA |
| Brend prakse u portalu | **Prikazno ime, logo i jedna glavna boja** (uz proveru kontrasta); „Powered by AstroLabe“ u futeru. Pun brending iz dokumenta 09 (do 5 boja, svetla/tamna varijanta, izvezena karta, mejlovi) — kasnije |

Podrazumevano (bez posebnog pitanja, mogu se promeniti): portal je na engleskom kao i aplikacija, sa i18n spremnim za prevod; jedan nalog portala može biti povezan sa više praksi; online plaćanje, javna booking stranica, poruke između klijenta i astrologa i deljena karta / PDF nisu u ovom obimu.

### Odluke za 9b (korisnik, 15. 10. 2026)

Korisnik: „Kreni sa Fazom 9b — zakazivanje u klijentskom portalu.“ Podrazumevane vrednosti iz ovog dokumenta važe (najranije 24 h unapred, najviše 60 dana, buffer 0 pre i 15 min posle, korak 30 min, bez ručne potvrde, pomeranje i otkazivanje do 24 h pre početka, usluga nije u portalu dok je astrolog ne uključi); beta i dalje čeka. Odgovori na tri pitanja:

| Pitanje | Odluka |
|---|---|
| Podsetnik klijentu | mejlom **24 h pre termina**, podrazumevano uključen; klijent ga isključuje u Profile |
| Mejl astrologu | o **svakoj rezervaciji, pomeranju i otkazivanju iz portala** (i o zahtevu za potvrdu) — nova kategorija „New portal booking“ u Settings → Notifications, **uključena**, uz tihe sate |
| Cena usluge u portalu | klijent je vidi pri zakazivanju — **samo informativno, bez plaćanja** |

## Podela posla

| Deo | Sadržaj | Kraj dela |
|---|---|---|
| **9a — pristup i pregled** | portal origin i zaseban SPA, nalozi portala, pozivnica sa profila klijenta, prijava linkom ili kodom, sesije, opoziv; ekrani Home, Appointments (Upcoming / Past, samo pregled), Shared (beleške i fajlovi `shared_with_client`), Profile, Security; Settings → Branding (ime, logo, boja); mejlovi pozivnice i prijave; audit; testovi izolacije | klijent pozvan sa profila prihvata poziv, prijavljuje se i vidi samo svoje termine i ono što mu je astrolog podelio |
| **9b — zakazivanje** | radno vreme i odsustva astrologa, pravila zakazivanja prakse, usluge za portal, slobodni termini, rezervacija bez preklapanja, ručna potvrda po izboru, pomeranje i otkazivanje u rokovima, mejlovi obema stranama, termini iz portala u kalendaru astrologa | klijent sam zakazuje, pomera i otkazuje u okviru pravila, a astrolog to vidi i kontroliše |
| **9c — PWA za klijente** | manifest i ikonice na portal origin-u, service worker koji ne čuva privatne podatke, strana „bez mreže“, instalacija (Android, desktop, uputstvo za iOS), obaveštenje o novoj verziji, web push po izboru klijenta (opšte poruke) | portal se instalira na telefon, radi kao aplikacija, a podsetnik može stići kao push |

Svaki deo: kod + migracije + testovi (PHP i Vitest) + dokumentacija, provera u browseru, commit i push na `main`, zelen CI, tačka za pauzu.

## Arhitektura

### Poseban origin

- Portal je na `portal.astrolabepractice.com` (produkcija) i `dev.lcl.portal.astrolabe.online` (lokalno). Ista Laravel aplikacija, rute vezane za domen (`Route::domain(config('portal.domain'))`), isti server.
- **Zaseban kolačić sesije** (`astrolabe_portal_session`, domen samo portal host) i **zasebna tabela sesija** (`portal_sessions`). Razlog za tabelu: postojeća `sessions` se čita po `user_id` (Settings → Security, „odjavi druge uređaje“, suspenzija u 8c1), pa bi sesija klijenta sa istim brojem bila pomešana sa sesijom astrologa.
- **Poseban guard** `portal` sa provajderom `portal_users`. Middleware portala pre `StartSession` prebacuje ime kolačića i tabelu; rute astrologa i admina ne prihvataju portal sesiju, a rute portala ne prihvataju sesiju astrologa (testovi u oba smera).
- API portala: `/api/portal/v1/*` samo na portal hostu. Sanctum stateful domeni uključuju portal host; CSRF isti kao u aplikaciji; CORS ostaje isključen.
- Ista sigurnosna zaglavlja (CSP sa nonce-om iz 8a); za 9c dodatno `worker-src 'self'` i `manifest-src 'self'`.

### Zaseban SPA

- Nov ulaz za Vite (`resources/js/portal/main.js`) sa sopstvenim ruterom, rasporedom, i18n prostorom `portal.*` i malim skupom komponenti. Kod aplikacije astrologa se ne učitava u portalu (manji paket, ništa iz internih ekrana ne curi klijentu).
- Deli tokene boja (`tokens.css`), fontove i znak (`BrandMark.vue`) sa aplikacijom. Boja prakse se ubacuje kroz `--brand*` tokene, kako je dokument 09 predvideo.
- Noć / dan kao u aplikaciji, telefon na prvom mestu (390 px bez bočnog pomeranja).

### Lokalno

- Korisnik pravi WAMP vhost `dev.lcl.portal.astrolabe.online` na isti `public/` folder i unos u `hosts` (kao za `dev.lcl.astrolabe.online`, `Require local`). Do tada se portal može proveravati preko `php artisan serve` na `localhost`.
- Mejlovi pozivnice i prijave idu u `storage/logs/laravel.log` (`MAIL_MAILER=log`), queue kao i do sada.

## Model podataka (9a)

### `portal_users` — osoba koja se prijavljuje u portal

- `id`, `email` (jedinstven, malim slovima), `name` (nullable), `locale`, `timezone` (nullable — dok je ne izabere, koristi se zona prakse), `email_verified_at` (prva uspešna prijava), `last_signed_in_at`, timestamps.
- Nije u workspace-u. Ista adresa ne spaja zapise klijenata automatski (dokument 09): veza nastaje **samo** prihvatanjem pozivnice.
- Briše se kada više nema nijednu vezu (brisanje klijenta, opoziv svih veza + rok iz `data:prune`).

### `portal_access` — veza naloga portala sa jednim klijentom jedne prakse

- `id`, `workspace_id`, `client_id`, `portal_user_id` (nullable dok poziv nije prihvaćen), `email` (adresa na koju je poslat poziv), `status` — `invited`, `active`, `revoked`; `invited_by`, `invited_at`, `accepted_at`, `revoked_at`, `revoked_by`, timestamps.
- Najviše jedna veza u statusu `invited` ili `active` po klijentu.
- Jedan nalog portala može imati više aktivnih veza (više praksi, eventualno i dva klijentska zapisa u istoj praksi — samo ako je astrolog oba izričito pozvao).

### `portal_invitations` — poslati pozivi

- `id`, `portal_access_id`, `token_hash` (SHA-256; sam token samo u mejlu), `expires_at` (**7 dana**), `sent_at`, `used_at`.
- Nov poziv istom klijentu poništava stari. Istekli i iskorišćeni se brišu u `data:prune`.

### `portal_login_tokens` — jednokratni link i kod za prijavu

- `id`, `portal_user_id`, `token_hash` (link), `code_hash` (6 cifara), `expires_at` (**15 minuta**), `used_at`, `attempts` (pogrešni kodovi), `ip_address`, `user_agent`, `created_at`.
- Jedan zahtev daje i link i kod; upotreba jednog poništava oba. Najviše 5 pogrešnih kodova, posle toga se token poništava.

### `portal_sessions`

- Iste kolone kao Laravel `sessions` (`id`, `user_id` = id iz `portal_users`, `ip_address`, `user_agent`, `payload`, `last_activity`).
- Trajanje: **30 dana bez aktivnosti** (klijent se retko vraća; prijava je samo link iz mejla). „Sign out everywhere“ briše sve sesije naloga.

### Ostale izmene

- `workspaces`: `display_name` (nullable — ime prakse za klijente; inače `name`), `logo_path` (nullable), `brand_color` (nullable, `#rrggbb`).
- `audit_logs`: `portal_user_id` (nullable) kao izvršilac kada radnju radi klijent. Novi događaji: `portal_invitation_sent`, `portal_invitation_revoked`, `portal_access_accepted`, `portal_access_revoked`, `portal_signed_in`, `portal_sign_in_failed`, `portal_signed_out`, `portal_sessions_revoked`, `portal_file_downloaded`; u 9b `portal_appointment_booked`, `portal_appointment_rescheduled`, `portal_appointment_cancelled`; od 18. 11. 2026 `portal_appointment_move_requested`. Bez sadržaja, kao i do sada.
- Izvoz prakse (8b) dobija listu veza portala (adresa, status, datumi), bez sesija i tokena.

## Tokovi (9a)

### Pozivnica

1. Na profilu klijenta nova kartica **Client portal**: stanje (nije pozvan / pozvan — ističe … / aktivan — poslednja prijava … / opozvan), dugmad „Invite to portal“, „Resend invitation“, „Revoke access“.
2. Poziv traži e-mail na klijentu; adresa se ne menja u portalu (menja je astrolog na profilu). Poziv mogu slati vlasnik i članovi koji vide klijenta.
3. Mejl klijentu (opšti): ime prakse, ko poziva, dugme „Open your portal“, rok od 7 dana. Bez sadržaja konsultacija.
4. Link vodi na stranu prihvatanja sa imenom i logom prakse i dugmetom **„Accept and continue“** (POST — mejl skeneri koji otvaraju linkove ne troše poziv). Prihvatanje pravi ili pronalazi `portal_users` po adresi poziva, aktivira vezu i prijavljuje klijenta.
5. Arhiviran klijent: postojeća veza miruje (prijava u tu praksu se odbija), vraćanje iz arhive je vraća. Trajno brisanje klijenta (8b) briše vezu, a nalog portala ako nema drugih veza.

### Prijava

1. `portal.astrolabepractice.com/sign-in`: unos e-maila → uvek ista poruka „If this address has access, we sent a sign-in link and code“ (bez otkrivanja da li nalog postoji).
2. Mejl sadrži link (važi 15 minuta, jednom) i šestocifreni kod za slučaj da se mejl otvara na drugom uređaju.
3. Link otvara stranu sa dugmetom „Sign in“ (POST, isti razlog kao gore); kod se unosi na strani prijave.
4. Posle prijave: ako nalog ima jednu aktivnu vezu — pravo u tu praksu; ako više — izbor prakse (ime i logo), izbor se pamti u sesiji i menja iz menija.
5. Svaki zahtev ponovo proverava da je veza `active`, klijent nije arhiviran ni obrisan i praksa nije zatvorena (8b) — **opoziv važi od sledećeg zahteva** (dokument 09, kriterijum 7).

### Ograničenja

- Zahtev za prijavu: 3 na 15 minuta po adresi, 10 na sat po IP-u; kod: 5 pokušaja po tokenu, 10 na 15 minuta po IP-u; prihvatanje poziva: 10 na sat po IP-u. Ceo portal API: 120 u minuti po sesiji.
- Tokeni se čuvaju samo kao hash, porede u konstantnom vremenu, jednokratni su i kratkog roka.

## Šta klijent vidi (9a)

| Ekran | Sadržaj |
|---|---|
| **Home** | sledeći termin (dan, vreme u zoni klijenta, usluga, online / uživo, link ili mesto), broj novih deljenih stavki, ime i logo prakse |
| **Appointments** | `Upcoming` i `Past` (održani, otkazani, propušteni): datum, vreme u zoni klijenta uz oznaku zone, trajanje, usluga, način održavanja; za predstojeće link / mesto. **Nikad:** interne beleške termina, razlog otkazivanja koji je upisao astrolog, naplata i dugovanja |
| **Shared** | beleške i fajlovi sa vidljivošću `shared_with_client`, po datumu, sa vezom ka konsultaciji (samo datum i usluga): beleška kao očišćen HTML (isti allowlist kao u aplikaciji), fajl kao preuzimanje preko autorizovane rute (audit `portal_file_downloaded`) |
| **Profile** | ime, telefon (isti `PhoneInput`), vremenska zona i jezik prikaza; e-mail samo za čitanje uz napomenu da ga menja praksa |
| **Security** | aktivne sesije (uređaj, poslednja aktivnost), „Sign out everywhere“, odjava |

Klijent nikad ne vidi: interne i timske beleške i fajlove, zadatke, karte i snimke karata (deljena karta je kasnije), druge klijente i povezane osobe, uplate, podatke drugih praksi u kojima ima nalog (samo izbor prakse).

## Na strani astrologa (9a)

- Kartica **Client portal** na profilu klijenta (vidi „Pozivnica“) i oznaka „Visible in the client portal“ kod beleški i fajlova čija je vidljivost `shared_with_client` (izbor vidljivosti postoji od Faze 4).
- **Settings → Branding** (vlasnik): prikazno ime prakse, logo (PNG / SVG / WebP, do 1 MB, kvadratan ili širok; SVG se čisti), glavna boja sa proverom kontrasta (WCAG AA za tekst na dugmetu; ako ne prolazi, sistem bira sigurnu nijansu i to prikazuje), pregled portala u noćnoj i dnevnoj temi.
- Mejlovi astrologu u 9a: nijedan (prihvatanje poziva se vidi na kartici).

## Zakazivanje (9b)

### Model

- `availability_rules`: `workspace_id`, `user_id` (astrolog), `weekday` (1–7), `starts_at`, `ends_at` (lokalno vreme), `timezone` (zona astrologa u trenutku unosa).
- `availability_exceptions`: `workspace_id`, `user_id`, `starts_at`, `ends_at` (UTC), `kind` — `unavailable` (odmor, slobodan dan) ili `available` (dodatno vreme), `note` (interno).
- `booking_policies` (jedan red po praksi): `enabled`, `min_notice_minutes` (podrazumevano 1.440), `max_days_ahead` (60), `buffer_before_minutes` (0), `buffer_after_minutes` (15), `slot_step_minutes` (30), `requires_confirmation` (ne), `client_reschedule_until_hours` (24), `client_cancel_until_hours` (24), `client_note` (tekst pravila koji klijent vidi).
- `services`: `bookable_in_portal` (podrazumevano ne).
- `appointments`: nov status `requested` (čeka potvrdu astrologa), `booking_source = portal`, `client_note` (poruka klijenta uz rezervaciju, vidi je samo astrolog), `portal_user_id` (ko je rezervisao).

### Pravila

- Slobodan termin = radno vreme astrologa − odsustva + dodatna dostupnost − postojeći termini (osim otkazanih) sa buffer-ima, u okviru `min_notice` i `max_days_ahead`, u koraku `slot_step`, za trajanje usluge.
- Klijent bira uslugu (samo `bookable_in_portal` i aktivne), vidi slobodne termine **u svojoj zoni** (oznaka zone uz svaki dan), bira jedan i potvrđuje uz opcionu poruku.
- Upis je u transakciji sa zaključanim redom članstva astrologa (kao u 6b), uz ponovni proračun; **za portal preklapanje nije dozvoljeno** (dokument 10). Ako je slot u međuvremenu zauzet: 409 i nova lista slobodnih termina. `Idempotency-Key` na rezervaciji.
- `requires_confirmation`: termin je `requested` dok ga astrolog ne potvrdi ili odbije (u kalendaru i na dashboardu); `requested` zauzima vreme.
- **Pomeranje kao zahtev.** Uz ručnu potvrdu, klijentovo pomeranje **potvrđenog** termina je **zahtev za pomeranje** (korisnik, 18. 11. 2026): termin ostaje u svom vremenu dok astrolog ne odgovori, a traženo vreme je zauzeto (ne nudi se drugima); oznaka „Move requested“ u kalendaru, na kartici „Booking requests“ i u portalu. „Confirm move“ premešta termin, „Decline move“ ga ostavlja u starom vremenu (opciona poruka ide klijentu). Novo traženje zamenjuje prethodno; pomeranje od strane prakse, otkazivanje ili druga promena statusa završava zahtev. Zahtev koji još čeka potvrdu i dalje se pomera odmah (ostaje zahtev), a bez ručne potvrde pomeranje je odmah, kao i ranije.
- Klijent pomera i otkazuje samo do `client_*_until_hours` pre početka; posle toga vidi napomenu da kontaktira praksu.
- Avans i online plaćanje nisu deo 9b (termin sa uslugom koja traži avans prikazuje napomenu iz `client_note`).
- Testovi: DST granice (proleće i jesen, zona astrologa i klijenta različite), istovremene rezervacije istog slota (samo jedna uspeva), granice rokova, izolacija praksi.

### Na strani astrologa (9b)

- **Settings → Booking**: uključivanje portal zakazivanja, pravila, tekst za klijente.
- **Settings → Availability**: nedeljno radno vreme po danima (više intervala u danu), odsustva i dodatno vreme.
- Usluga dobija „Bookable in the client portal“.
- Kalendar: termini iz portala sa oznakom izvora, `requested` sa dugmadima „Confirm“ / „Decline“ (razlog odbijanja ide klijentu); zahtev za pomeranje sa „Confirm move“ / „Decline move“ (od 18. 11. 2026).

### Mejlovi (9b)

- Klijentu: potvrda rezervacije (ili „request received“ uz ručnu potvrdu), potvrđeno / odbijeno, pomereno, otkazano (bilo koja strana), podsetnik pred termin (24 h; klijent ga može isključiti u Profile); od 18. 11. 2026 i zahtev za pomeranje primljen, pomeranje potvrđeno, pomeranje odbijeno (sa porukom prakse).
- Astrologu (nova kategorija u Settings → Notifications, „New portal booking“ iz prototipa): nova rezervacija, zahtev za potvrdu, pomeranje, zahtev za pomeranje (od 18. 11. 2026) i otkazivanje od strane klijenta. Tihi sati važe kao u 7c.
- Svi mejlovi su opšti (dan, vreme, zona, usluga, link u portal); bez beleški.

## PWA za klijente (9c)

### Manifest i ikonice

- `manifest.webmanifest` na portal origin-u: `name` „AstroLabe“ (dokument 09: instalabilna ikonica je ikonica SaaS-a; white-label ikonica po praksi nije u ovoj verziji), `short_name` „AstroLabe“, `start_url` `/`, `scope` `/`, `display` `standalone`, boje iz tokena (noć), ikonice 192 / 512 (već postoje iz logotipa A) + maskable varijanta.
- Ime i logo prakse se vide u samoj aplikaciji posle prijave.

### Service worker

- Ručno napisan, mali (bez dodatnog paketa): **keš samo statičkih fajlova build-a** (heširana imena) i strane „You're offline“; **API i HTML portala uvek sa mreže**, bez keširanja odgovora — dokument 09, kriterijum 8, i dokument 10, kriterijum 9. Ni `localStorage` ni IndexedDB ne čuvaju podatke klijenta.
- Nova verzija: obaveštenje „A new version is available — Reload“; stari keš se briše.
- Odjava i opoziv: service worker ostaje (nema privatnih podataka), push pretplate tog uređaja se brišu.

### Instalacija

- Android i desktop Chrome / Edge: dugme „Install app“ (iz `beforeinstallprompt`) u Profile i jednom diskretno na Home.
- iOS / iPadOS Safari: kratko uputstvo „Share → Add to Home Screen“ (iOS ne nudi dugme).
- **Od 18. 11. 2026 (korisnik): plutajuća traka za instalaciju** dole desno na svakoj strani portala, samo na telefonu (iPhone, iPad, Android) i dok portal nije instaliran ili otvoren kao aplikacija; sklanja se dok čeka nova verzija. Traka: „Install app“ (radi ono što ovaj telefon može), dugme **Android** (odmah otvara instalaciju pregledača kada je nudi, inače korake za Android) i dugme **iOS** (iznad trake uputstvo „Add the app to your Home Screen“: Share → „Add to Home Screen“ → „Add“). Kartica Profile → App i ponuda na Home („Not now“) su uklonjene. Komponenta `InstallBar.vue` u `PortalLayout` (`pwa.showInstall`, `showInstallBar` u `lib/pwa.js`).

### Web push (po izboru klijenta)

- Uključuje se u Profile → Notifications posle prijave, po uređaju. Tabela `portal_push_subscriptions` (`portal_user_id`, `endpoint` jedinstven, `p256dh`, `auth`, `user_agent`, `created_at`, `last_used_at`); VAPID ključevi u `.env`.
- Poruke su **opšte**: „Reminder: appointment tomorrow at 14:00“, „Your booking is confirmed“, „Your appointment was moved“ — bez imena prakse u tekstu, ako tako odluči pravnik; dodir otvara portal i tek tada učitava detalje.
- Isti događaji kao mejlovi iz 9b; klijent bira kanal (mejl, push ili oba). Istekla pretplata (410) se briše. **Od 18. 11. 2026 (odluka korisnika): izbor po obaveštenju.** Ispod uređaja je tabela sa kolonama **Email** i **Notification** (push): *What you did* (zakazao, poslao zahtev, pomerio, tražio pomeranje, otkazao), *From the practice* (potvrđen zahtev, odbijen zahtev, pomeranje potvrđeno, pomeranje odbijeno, praksa pomerila, praksa otkazala), *Reminders* (podsetnik dan ranije); bez oba je obaveštenje isključeno — i potvrde onoga što je klijent sam uradio. *Always by email*: poziv u portal i kodovi za prijavu, zaključano. Svaki izbor se čuva odmah. Obaveštenje izabrano samo kao push stiže mejlom dok nijedan uređaj nema uključena obaveštenja; prvi uređaj dodaje push svakom obaveštenju koje stiže mejlom (isključena ostaju isključena). Ranije izabran kanal („How notices reach you“) i prekidač podsetnika su polazna vrednost svakog obaveštenja. Model: `ClientNotificationPreferences` (`portal_users.notification_preferences`), `ClientChannels::for($user, $kind)`, vrsta obaveštenja = naziv njegovog push-a (`ClientAppointmentEmail::preference()`).
- iOS prima push samo za instaliranu PWA (iOS 16.4+) — uputstvo to kaže.
- Paket za slanje (`minishlink/web-push`, MIT) se preuzima uz odobrenje na početku 9c.

## Bezbednost i privatnost (sva tri dela)

- Izolacija: svaki upit portala ide kroz aktivnu vezu (`portal_access` → `client_id`, `workspace_id`); nijedan id iz zahteva ne otvara tuđi zapis (testovi za svaki ekran: drugi klijent iste prakse, drugi klijent druge prakse, opozvana veza, arhiviran klijent, zatvorena praksa).
- Odvojene sesije, kolačići i tabele (vidi „Arhitektura“); testovi da sesija astrologa ne otvara portal API i obrnuto.
- Bez nabrajanja naloga (ista poruka pri prijavi), jednokratni tokeni kratkog roka, POST potvrda posle linka, ograničenja zahteva.
- Audit za sve radnje klijenta i za pozive / opozive astrologa; admin (8c1) vidi i portal događaje, nikad sadržaj.
- `data:prune`: istekli tokeni i pozivi, sesije starije od roka, nalozi portala bez veza posle 30 dana.
- Fajlovi: samo `shared_with_client`, preuzimanje preko iste autorizovane rute kao u aplikaciji (CSP i `Content-Disposition` iz Faze 4).
- **Pravno (pitanja za pravnika, dopuna `docs/legal-review.md`):** klijent je lice čije podatke obrađuje astrolog (rukovalac), mi smo obrađivač — portal je deo usluge iz DPA; da li DPA Prilog 1 treba da navede nalog portala (adresa, sesije, IP); kratko obaveštenje o privatnosti za korisnike portala (ko je rukovalac — praksa; samo neophodni kolačići; push po izboru); da li poruke podsetnika smeju da sadrže ime prakse i vreme termina.

## Šta korisnik priprema

| Kada | Šta |
|---|---|
| Pre ili tokom 9a | WAMP vhost `dev.lcl.portal.astrolabe.online` (isti `public/`, `Require local`) i unos u `hosts` — još nije napravljen; 9a je proveren preko `php artisan serve` na `localhost:8100` sa `PORTAL_DOMAIN=localhost` |
| 9c | odobrenje paketa `minishlink/web-push` — dato 15. 10. 2026 |
| Produkcija (posle) | DNS zapis `portal.astrolabepractice.com` → isti server, TLS sertifikat i za portal host; VAPID ključevi (`php artisan portal:push-keys` na serveru, u `.env`) i odlazni HTTPS ka push servisima pregledača (`docs/deployment.md`) |
| Google prijava (posle) | Google Cloud projekat, OAuth klijent (redirect na portal host), odobrenje paketa `laravel/socialite` |

## Kriterijumi prihvatanja

**9a**

1. Klijent bez poziva ne može da dobije pristup; poziv važi 7 dana, jednom, i nov poziv poništava stari.
2. Link za prijavu i kod su jednokratni, važe 15 minuta; posle 5 pogrešnih kodova kod prestaje da važi; prijava ne otkriva da li adresa ima nalog.
3. Klijent vidi samo svoje termine i ono što je izričito podeljeno sa njim; ne vidi interne beleške, fajlove, zadatke, karte, uplate ni druge klijente.
4. Opoziv, arhiviranje klijenta i zatvaranje prakse blokiraju sledeći zahtev portala.
5. Sesija astrologa ne otvara portal, sesija klijenta ne otvara aplikaciju; sesije su u odvojenim tabelama i kolačićima.
6. Jedan nalog portala sa dve prakse vidi ih odvojeno, uz izbor prakse.
7. Portal prikazuje ime, logo i boju prakse; boja koja ne prolazi kontrast se zamenjuje sigurnom.
8. Ekrani portala rade na 390 px bez bočnog pomeranja, u noćnoj i dnevnoj temi.

**9b**

1. Portal nudi samo stvarno slobodne termine iz radnog vremena, odsustava, postojećih termina, buffer-a i pravila, i ponovo ih proverava pre upisa (dokument 10, kriterijum 6).
2. Dve istovremene rezervacije istog slota: uspeva tačno jedna; druga dobija novu listu.
3. Termini su tačni preko DST granice i kada su zone astrologa i klijenta različite.
4. Pomeranje i otkazivanje rade samo u rokovima iz pravila; posle roka klijent vidi napomenu.
5. Uz ručnu potvrdu termin čeka astrologa i zauzima vreme; potvrda i odbijanje stižu klijentu.
6. Astrolog dobija mejl o rezervaciji iz portala prema svojim podešavanjima i tihim satima.

**9c**

1. Portal prolazi proveru instalabilnosti u Chrome-u (manifest, ikonice, service worker) i otvara se kao samostalna aplikacija.
2. Bez mreže se prikazuje samo strana „offline“; nijedan odgovor API-ja ni HTML sa podacima nije u kešu (provera u DevTools → Application).
3. Nova verzija se najavljuje i preuzima posle osvežavanja.
4. Push stiže samo uz izričito uključivanje, sa opštim tekstom; odjava ili opoziv brišu pretplate uređaja.

## Stanje posle 9a (9. 10. 2026)

**Urađeno:** sve iz reda „9a“ u tabeli „Podela posla“ i kriterijumi 1–8 iz „Kriterijumi prihvatanja — 9a“ (testovi u `tests/Feature/Portal`, `RouteProtectionTest`, Vitest `brand` i `portal`; provera u pregledaču). Opis za korisnike je u dokumentu 02, model u dokumentu 05, bezbednost i čuvanje u dokumentu 06.

**Kako je napravljeno:**

- Rute portala (`routes/portal.php`) registruje `PortalServiceProvider`, vezane za `PORTAL_DOMAIN`, pre ruta aplikacije — inače bi SPA rute aplikacije odgovarale i na portal hostu. Rute aplikacije, Fortify-a i Sanctum-a na portal hostu daju 404 (`RejectOnPortalHost` u grupama `web` i `api`).
- Sanctum se za portal ne koristi: grupa `portal` pokreće sopstveni menadžer sesija (`PortalSessionManager`: kolačić, tabela, trajanje, kolačić samo za host) i CSRF kolačić portala. Guard `portal` ne šalje auth događaje (inače bi ih audit astrologa zabeležio kao astrologove). Zaštita ruta je `portal.auth` (ne `auth:portal`, koji bi portal učinio podrazumevanim guard-om pa bi `auth()->id()` u kolonama `created_by` vratio nalog portala) i `portal.access`, koji bira praksu i postavlja tenant scope.
- Portal SPA je poseban ulaz za Vite (`resources/js/portal`) sa svojim ruterom, prevodima i stanjem; deli tokene, CSS komponente, znak i nekoliko komponenti (polja forme, telefon, tema, obaveštenja). Paket portala: ~15 kB JS (plus zajednički Vue / i18n delovi), CSS 39 kB (aplikacija 78 kB); kod ekrana astrologa se ne učitava.

**Odluke donete usput (moje, za proveru):**

1. Tokeni iz mejlova idu posle `#` (ne stižu u logove servera); strana ih odmah briše iz adresne trake i šalje POST-om. I pregled poziva je POST (token u telu, nikad u URL-u).
2. Kod za prijavu se čuva kao HMAC sa ključem aplikacije (milion mogućnosti — SHA-256 bi se pogodio iz kopije baze); nov zahtev za prijavu poništava raniji; pogrešan kod i nepoznata adresa daju istu poruku; zahtev za prijavu traje najmanje 0,4 s (`Timebox`), a mejl ide kroz queue — da se po vremenu ne vidi da li nalog postoji.
3. Mejl za prijavu se šalje samo adresi koja ima praksu koja se sada otvara (aktivna veza, klijent nije arhiviran, praksa se ne zatvara).
4. Dodato u model, kog nije bilo u planu: `portal_invitations.revoked_at` (nov poziv ili opoziv), `portal_access.last_seen_at` (astrolog vidi poslednju posetu), `portal_access.shared_seen_at` („novo od poslednje posete“ — nove ili izmenjene stavke), audit događaj `portal_profile_updated`.
5. Telefon u Profile menja broj na zapisu klijenta u otvorenoj praksi (astrolog ga vidi, stavka na vremenskoj liniji „Updated by the client in the portal“); ime, zona i jezik pripadaju nalogu portala.
6. Ponovni poziv posle opoziva pravi novu vezu (opozvana ostaje kao istorija); aktivnog klijenta nije moguće ponovo pozvati (409). Arhiviran klijent se ne može pozvati; njegova aktivna veza je „Paused“.
7. Ako astrolog promeni adresu klijenta posle prihvatanja, veza ostaje na nalogu kojim se klijent prijavljuje; kartica to kaže, a prelazak na novu adresu je opoziv + nov poziv.
8. Logo na privatnom disku `attachments` pod `{praksa}/branding/`; u portalu kroz potpisan link koji važi 7 dana i isti je ceo dan (keš pregledača), kod astrologa kroz API. Odnos širine i visine 0,9–8. SVG kroz allowlist elemenata i atributa.
9. Boja: beli tekst na dugmetu ako ga boja (ili nijansa najviše 25% tamnija) nosi na AA; inače tamni tekst (`#10182b`) na boji prakse; tek ako ni to ne prolazi — tamnija nijansa. Linkovi i akcenti se računaju posebno za noćnu i dnevnu podlogu. Šta je urađeno piše ispod polja za boju. Strana poziva već nosi boju prakse.
10. Lista sesija u Security bez id-jeva (oni su ključ sesije); „Sign out everywhere“ odjavljuje i ovaj uređaj.
11. Portal ima svoj fajl prevoda (`resources/js/portal/locales/en.json`) — tekst aplikacije astrologa se ne učitava.
12. Admin vidi portal događaje u audit log-u sa brojem naloga portala, nikad adresom (to je podatak klijenta).
13. Čuvanje: tokeni za prijavu jedan dan, završeni pozivi 30 dana, sesije 30 dana bez aktivnosti, nalozi bez aktivne veze 30 dana posle poslednjeg opoziva; trajno brisanje klijenta ili prakse odmah briše veze i naloge kojima ne ostane druga veza.

**Provereno u pregledaču (ugrađeni pregledač; aplikacija na `127.0.0.1:8099` sa probnim astrologom, portal na `localhost:8100`):** Settings → Branding (ime, žuta boja → tamni tekst na dugmetu i obaveštenje, SVG logo sa `<script>` i `onclick` — sačuvan bez njih, pregled u obe teme); kartica Client portal → poziv → mejl u `laravel.log` → strana poziva sa logom, imenom i bojom prakse, token uklonjen iz adrese → prihvatanje → Home; Appointments (Upcoming / Past, bez internih napomena i razloga otkazivanja), Shared (tri deljene stavke, bez timskih i privatnih; fajl 200, `application/pdf`, sandbox CSP), Profile (zona Europe/London — vremena se pomeraju; telefon se vidi kod astrologa uz stavku na vremenskoj liniji), Security, odjava, prijava kodom (pogrešan kod → opšta poruka) i linkom (strana sa dugmetom); opoziv iz aplikacije → sledeći klik u portalu vodi na „Your portal is not open at the moment“; ponovni poziv i prihvatanje. Širina 390 px bez bočnog pomeranja na svim ekranima portala u noćnoj i dnevnoj temi (svih pet sekcija staje u red); kolačić sesije portala je httpOnly i samo za portal host.

**Ostaje za 9b i kasnije:** zakazivanje (9b), PWA i push (9c); Google prijava; deljena karta i PDF; vhost `dev.lcl.portal.astrolabe.online` i DNS / TLS za `portal.astrolabepractice.com` (korisnik); pravnik — pitanja o portalu u `docs/legal-review.md`.

## Stanje posle 9b (15. 10. 2026)

**Urađeno:** sve iz reda „9b“ u tabeli „Podela posla“ i kriterijumi 1–6 iz „Kriterijumi prihvatanja — 9b“, uz odluke korisnika iz „Odluke za 9b“:

- **Strana astrologa:** Settings → **Availability** (svako svoje radno vreme po danima, više delova u danu, zona, „Copy Monday to Tuesday–Friday“; odsustva i dodatno vreme kao celi dani ili od–do, sa privatnom beleškom); Settings → **Booking** (vlasnik menja, članovi čitaju: uključeno, „Confirm each booking myself“, najranije zakazivanje, koliko unapred, korak početaka, slobodno vreme pre i posle termina, rokovi za pomeranje i otkazivanje (i „Not in the portal“), napomena za klijente; pregled stanja: kome idu rezervacije, usluge za portal, radno vreme, adresa portala); usluga „Bookable in the client portal“ i oznaka „Portal“ u listi; „New portal booking“ u Settings → Notifications (uključeno). Kalendar: status „Awaiting confirmation“ (filter, isprekidan termin), oznaka ◇ za termine iz portala, u detalju ko je rezervisao i poruka klijenta, „Confirm“ / „Decline“ (opciona poruka ide klijentu), polje „Email the client …“ pri otkazivanju i pomeranju (samo kada klijent ima portal, podrazumevano štiklirano); kartica „Booking requests“ na dashboardu (Confirm / Decline / Open) i broj zahteva u pozdravu; nove stavke na vremenskoj liniji (rezervisano u portalu, zahtev, zahtev potvrđen, zahtev odbijen uz poruku, pomerio / otkazao klijent u portalu).
- **Portal:** „Book an appointment“ na Home i Appointments; `/book` u tri koraka koji ostaju u adresi (usluga sa cenom „· paid to the practice“, napomenom o avansu i napomenom prakse → vreme: traka dana i vremena u zoni klijenta, uz oznaku zone i link za promenu zone → potvrda: pregled, izbor online / uživo za uslugu „either“, opciona poruka praksi, pravila izmena, „Book“ / „Send request“); zauzeto vreme vraća na nova slobodna vremena; ekran uspeha; `/appointments/:id/reschedule`; otkazivanje u listi uz opcionu poruku; oznake „Awaiting confirmation“, „Not confirmed“ (uz poruku prakse) i „Cancelled by you“; „You can reschedule or cancel here until …“; u Profile „Email me a reminder a day before each appointment“.
- **Mejlovi:** klijentu — rezervisano ili zahtev primljen, potvrđeno, odbijeno, pomereno, otkazano i podsetnik dan ranije; astrologu („New portal booking“) — nova rezervacija, zahtev za potvrdu, pomeranje i otkazivanje od strane klijenta.

Testovi: `tests/Unit/Booking/SlotSearchTest.php`; `tests/Feature/Booking/*` (radno vreme, pravila zakazivanja, potvrda i odbijanje); `tests/Feature/Portal/PortalBooking*.php` i `PortalIsolationTest` (slobodna vremena, dve rezervacije istog vremena, DST sa astrologom i klijentom u različitim zonama, rokovi, `Idempotency-Key`, ograničenja, izolacija); `tests/Feature/Notifications/{PortalBookingEmailsTest,ClientRemindersTest}.php`; `tests/Feature/Portal/PortalProfileRemindersTest.php`; dopune `QueryCountTest`, `PortalOverviewTest`, testova usluga, dashboarda, izvoza i brisanja prakse; Vitest `availability` i `portal-booking` i dopune `calendar`, `timeline`, `notifications`, `portal`; provera u pregledaču. Opis za korisnike je u dokumentu 02, model u dokumentu 05, bezbednost, zone i pouzdanost u dokumentu 06, podešavanja u dokumentu 09, kalendar u dokumentu 10, API u `docs/api-conventions.md`.

**Kako je napravljeno:**

- **Slobodna vremena** računa `App\Support\Booking`: `Intervals`, `WeeklyHours` (radna nedelja → UTC intervali u zoni pravila, i preko promene sata) i `SlotSearch` (slobodno = (radno vreme − odsustva) + dodatno vreme − termini; mreža početaka od početka svakog dela radnog vremena; ceo termin unutar slobodnog vremena; postojeći termini blokiraju uz razmak „posle“ + „pre“; prozor od najranijeg do najkasnijeg početka) su čist kod bez baze, testiran na izmišljenim nedeljama; `BookingAvailability` iz baze čita pravila, izuzetke i termine astrologa i pita `SlotSearch`.
- **Upis** ide kroz akcije `App\Actions\Booking` (`BookAppointment`, `RescheduleAppointment`, `CancelPortalAppointment`, `ConfirmAppointment`, `DeclineAppointment`): transakcija, zaključan red `workspace_user` astrologa (isti red zaključavaju kalendar iz 6b i čuvanje radnog vremena), ponovna provera slobodnog vremena. Nedozvoljen korak je `BookingConflict` sa kodom: 409 `slot_taken` (uz novu listu `slots`), `too_many_open`, `change_too_late`, `not_changeable`, `not_requested`; 403 `booking_disabled`. Otkazivanje i pomeranje iz kalendara takođe zaključavaju red termina i ponovo proveravaju status, jer klijent i astrolog mogu da menjaju isti termin u isto vreme.
- **Događaji** `App\Events\Appointments\*` (`AppointmentBooked`, `AppointmentConfirmed`, `AppointmentDeclined`, `AppointmentRescheduled`, `AppointmentCancelled`) idu tek posle commit-a. Slušaju ih `NotifyClientOfAppointmentChange` (mejlovi klijentu, klase `Client*`) i `NotifyAstrologerOfPortalBooking` (`PortalBookingNotice`). Kalendar astrologa (`SaveAppointment`, `CancelAppointment`) šalje iste događaje sa izvršiocem „praksa“ i izborom `notify_client`.
- **Portal API:** `App\Support\Portal\PortalBooking` čita pravila i astrologa jednom po zahtevu (lista termina ne pita za svaki termin), `PortalAppointmentResource` iz njih računa `can_reschedule`, `can_cancel` i rokove; `idempotent` middleware na portal hostu pamti ključeve po nalogu portala, odvojeno od ključeva astrologa; limiter `portal-booking`.
- **Podsetnik klijentu:** `client_remind_at` planira model termina (24 h pre zakazanog termina, ponovo pri pomeranju i promeni statusa); `notifications:send-client-reminders` svakog minuta „uzima“ dospele redove uslovnim upitom (kao u 7c), a mejl ide samo nalogu upotrebljive veze portala (`ClientRecipient`) sa uključenim podsetnicima, uz ponovnu proveru u `shouldSend`.
- **SPA:** portal ima `/book` (koraci u adresi `?service=…&at=…`, pa dugme „nazad“ na telefonu vraća korak), `SlotPicker` (dani i vremena u zoni klijenta, oznaka zone za izabrani dan) i `/appointments/:id/reschedule`; čista logika u `resources/js/portal/lib/booking.js`. Kod astrologa `AvailabilitySettings.vue` i `BookingSettings.vue` sa logikom u `resources/js/lib/availability.js`, a kalendar u `lib/calendar.js` (`APPOINTMENT_STATUSES`, `isOpen`, `bookedInPortal`, `movesAppointment`) i `lib/timeline.js`.

**Odluke donete usput (moje, za proveru):**

1. Rezervacije idu vlasniku prakse (jedan astrolog dok ne dođu timovi); članovi mogu da unesu svoje radno vreme, ali ga portal još ne koristi.
2. Radno vreme se čuva kao vreme na satu u zoni unosa (`start_time` / `end_time`, „24:00“ za ponoć; u planu je pisalo `starts_at` / `ends_at`), pa „9–17“ ostaje 9–17 i preko promene sata; odsustva i dodatno vreme su u UTC-u, sa zonom i oznakom „ceo dan“.
3. Mreža početaka se računa od početka svakog dela radnog vremena (pravila ili dodatnog vremena); odsustvo usred dana ne pomera mrežu. Ceo termin mora stati u radno vreme; buffer ne mora.
4. Buffer: između dva termina astrologa najmanje „posle“ + „pre“ (završetak prvog i priprema drugog); važi i za termine koje je astrolog sam upisao (svi osim otkazanih, uključujući zahteve).
5. Zahtev (`requested`) zauzima vreme; astrolog ga ne može ručno prebaciti u drugi status ni otkazati — samo potvrditi ili odbiti (inače 422). Odbijen zahtev = otkazan sa `declined_at`; razlog ide klijentu; „Schedule again“ se ne nudi za odbijen zahtev.
6. Klijentovo pomeranje zadržava status (zahtev ostaje zahtev, bez ponovne potvrde), trajanje i zonu; pomeranje na isto vreme ne radi ništa (ni stavka, ni mejl). **Izmenjeno 18. 11. 2026 (korisnik: „uradio sam reschedule ali je odmah prikazao confirmed, ne čeka se da astrolog odobri?“; izabrao „Pomeranje kao zahtev“):** uz ručnu potvrdu, pomeranje potvrđenog termina čeka astrologa — vidi „Pravila“ i „Pomeranje kao zahtev (18. 11. 2026)“ na kraju dela 9b.
7. Klijent pomera i otkazuje samo dok je zakazivanje uključeno; „Not in the portal“ (`null`) to isključuje; termin drugog astrologa klijent ne može da pomeri (portal zna samo slobodna vremena vlasnika), ali može da otkaže.
8. Termin iz portala čuva zonu klijenta (njegovu zonu ili zonu prakse).
9. Podsetnik klijentu (24 h ranije) ide za svaki zakazan termin klijenta koji ima aktivan pristup portalu i nije isključio podsetnike — i za termine koje je upisao astrolog (korisnik potvrdio 15. 10. 2026: „ostaje“); tihi sati važe samo za astrologa; komanda „preuzima“ i redove bez primaoca (`client_reminder_sent_at` = obrađeno), da skup dospelih ostane mali.
10. Mejl klijentu o pomeranju ili otkazivanju od strane prakse ide samo uz štikliranu opciju „Email the client“ (podrazumevano uključena, nudi se samo kada klijent ima portal) i samo za termin koji je još pred njima; interni razlog otkazivanja prakse nikad ne ide klijentu.
11. Mejl astrologu čeka kraj tihih sati (rok = početak termina); mejl o zahtevu koji je u međuvremenu potvrđen ili odbijen se ne šalje.
12. `Idempotency-Key` na sve tri POST rute portala, ključevi portala odvojeni od ključeva astrologa; ograničenje 10 izmena na 10 minuta po nalogu portala; `starts_at` mora biti ISO 8601 sa zonom.
13. Odgovori: 409 `slot_taken` (sa novom listom `slots`), `change_too_late`, `not_changeable`, `not_requested` (i `too_many_open`, odluka 19); 403 `booking_disabled`. Klijent nikad ne saznaje zašto vreme nije slobodno.
14. Mejlovi klijentu imenuju praksu i uslugu, vreme u zoni klijenta sa ispisanom zonom i rok za izmene; mejlovi astrologu nikad ne imenuju klijenta niti prenose njegovu poruku.
15. Izmene pravila zakazivanja se beleže u audit kao polja `booking.*`; radno vreme je lično i ne beleži se u audit.
16. Izvoz prakse: `availability.json`, pravila zakazivanja u `practice.json`, nove kolone termina.
17. Usput popravljeno: povremeno pucanje testa broja upita portala (9a) — uzrok je bila „lutrija“ čišćenja sesija (2% zahteva), ne „last seen“; tačka „sada“ u kalendaru (`.cal-now::before` je od 6b imao neispravan `content`); mejl klijentu je imao readonly svojstvo u roditeljskoj klasi koje queue ne može da vrati (uhvaćeno pre commita).
18. Dodatno vreme važi i kada se poklapa sa odsustvom — po formuli iz ovog dokumenta: slobodno = (radno vreme − odsustva) + dodatno vreme − termini (pregled je našao da je kod odsustva oduzimao i od dodatnog vremena).
19. Jedan klijent može imati najviše 10 otvorenih termina (zakazanih ili zahteva) unapred; za više rezervacija je 409 `too_many_open` (`config('portal.booking.max_open_per_client')`, `PORTAL_BOOKING_MAX_OPEN`). Ne važi za pomeranje.
20. Suspendovan vlasnik (8c1) znači da je zakazivanje u portalu zatvoreno (`GET /booking` → `enabled: false`, izmene → 403 `booking_disabled`) dok ga operater ne vrati.
21. Migracija je podsetnik klijentu (`client_remind_at`) isplanirala i za zakazane termine koji su postojali pre 9b, a počinju više od 24 h kasnije.
22. Mejl astrologu o pomeranju čeka kraj tihih sati najkasnije do ranijeg od starog i novog početka termina.
23. Otkazivanje i pomeranje od strane prakse zaključavaju red termina i ponovo proveravaju status (klijent i astrolog mogu da menjaju isti termin u isto vreme); kalendar pri izmeni beleški ili mesta više ne šalje vreme termina, pa ne može da poništi klijentovo pomeranje.
24. Konsultacija se ne može zabeležiti iz zahteva koji čeka potvrdu — prvo potvrda ili odbijanje.
25. Odsustvo ili dodatno vreme koje je već prošlo se odbija; lista slobodnih vremena za pomeranje ne nudi trenutno vreme termina.
26. Poruka odbijanja i otkazivanja u kalendaru se briše pri prelasku na drugi termin (mogla je da ostane i ode drugom klijentu); „Email the client“ se nudi samo kada mejl zaista ide (otvoren termin koji je još pred klijentom).
27. Portal: u noći vraćanja sata dva ista vremena dobijaju oznaku zone; neispravan datum u linku `/book` se ignoriše; 422 bez polja posle izgubljenog odgovora daje „This booking may already have gone through“.

**Pregled koda pre commita:** 5 pregledača po oblastima i 5 skeptičnih proveravača; 17 potvrđenih nalaza (2 srednja, 15 niskih), 4 odbačena; sve potvrđene su ispravljene pre commita (odluke 18–27).

**Provereno u pregledaču (ugrađeni pregledač Claude aplikacije; aplikacija na `127.0.0.1:8099` sa probnim astrologom `portal.astro@example.com`, praksa „Vega Astrology (Faza 9a)“ id 9; portal na `localhost:8100`, klijentkinja „Ana Portal“, zona Europe/London):** Settings → Availability (pon–pet 09–17 po Beogradu, „Copy Monday“, odsustvo ceo dan 21. 10. sa beleškom) → Settings → Booking (uključeno, napomena za klijente; pregled stanja kaže da nijedna usluga nije za portal) → Services („Bookable in the client portal“, oznaka „Portal“) → prijava u portal kodom → Home „Book an appointment“ → usluga (€90 · paid to the practice, napomena prakse) → vremena po Londonu (petak tek posle 24 h, od 12:30; ponedeljak bez vremena koja bi zahvatila postojeći termin i 15 min posle njega; sreda 21. izostavljena; od 26. 10., posle promene sata, ista vremena po Beogradu) → potvrda sa porukom → „You're booked“; mejlovi u `laravel.log` — astrologu bez imena i poruke klijenta, klijentu u njenoj zoni sa rokom za izmene; termin u kalendaru sa izvorom i porukom. Ručna potvrda uključena → „Send request“ → kartica „Booking requests“ na dashboardu → Confirm; drugi zahtev → Decline sa porukom u kalendaru (bez „Schedule again“) → u portalu „Not confirmed“ i poruka; pomeranje iz portala (sopstveno vreme termina ne smeta novom vremenu) i otkazivanje sa porukom („Cancelled by you“); mejlovi za potvrdu, odbijanje, pomeranje (obema stranama) i otkazivanje; vremenska linija klijenta (svih šest novih stavki); podsetnik klijentu kroz `notifications:send-client-reminders` (jednom, drugi prolaz 0); prekidač podsetnika u Profile. Širina 390 px bez bočnog pomeranja na svim novim i izmenjenim ekranima portala i aplikacije, u noćnoj i dnevnoj temi; bez grešaka u konzoli.

**Pomeranje kao zahtev (18. 11. 2026, korisnik):** Uz ručnu potvrdu, klijentovo pomeranje **potvrđenog** termina je **zahtev za pomeranje** (korisnik, 18. 11. 2026): termin ostaje u svom vremenu dok astrolog ne odgovori, a traženo vreme je zauzeto (ne nudi se drugima); oznaka „Move requested“ u kalendaru, na kartici „Booking requests“ i u portalu. „Confirm move“ premešta termin, „Decline move“ ga ostavlja u starom vremenu (opciona poruka ide klijentu). Novo traženje zamenjuje prethodno; pomeranje od strane prakse, otkazivanje ili druga promena statusa završava zahtev. Zahtev koji još čeka potvrdu i dalje se pomera odmah (ostaje zahtev), a bez ručne potvrde pomeranje je odmah, kao i ranije.

- **Model:** `appointments.proposed_starts_at`, `proposed_ends_at`, `proposed_at` (nullable, UTC; indeks `(workspace_id, assigned_user_id, proposed_starts_at)`). Model termina briše zahtev čim se promeni vreme ili termin prestane da bude `scheduled`.
- **Upis:** `RescheduleAppointment` (pod istim zaključavanjem astrologa i proverom slobodnog vremena) upisuje zahtev umesto pomeranja; `ConfirmMove` (proverava preklapanje sa terminima astrologa kao kalendar — 409 sa `conflicts`, pa `allow_overlap`; traženo vreme koje je prošlo → 409 `move_passed`) i `DeclineMove` (opciona poruka do 500 znakova); bez zahteva → 409 `no_move_request`. Rute `POST /api/v1/appointments/{id}/move/confirm` i `/move/decline`.
- **Slobodna vremena:** traženo vreme zauzima vreme za sve ostale (i za druge termine istog klijenta); termin koji se pomera ne zauzima ni svoje vreme ni svoje traženo vreme.
- **Portal:** `GET /booking/slots?appointment_id=` vraća `move_needs_confirmation`; strana pomeranja tada kaže da praksa prvo potvrđuje i ima dugme „Request the move“; posle slanja „Your request to move it was sent.“; termin nosi oznaku „Move requested“ i red „You asked to move it to …“ (`move_requested` u odgovoru).
- **Astrolog:** oznaka „Move requested“ uz termin u danu, nedelji, mesecu i agendi, a traženo vreme je u danu, nedelji i mesecu isprekidan blok bez pozadine („Asked for“; korisnik, isti dan) — klik otvara termin, a oba bloka su tada označena; kalendar to dobija kao `move_requests` uz listu termina (termini čije traženo vreme pada u prikazani period, ma gde bili); u detalju termina „The client asks to move it to …“ sa „Confirm move“ / „Decline move“; kartica „Booking requests“ na dashboardu ima i zahteve za pomeranje (staro → novo vreme) i broji ih u zaglavlju i pozdravu.
- **Obaveštenja:** astrologu „Move request: …“ (staro i novo vreme, „Confirm or decline“, link na dan termina; ne šalje se ako je zahtev u međuvremenu odgovoren ili zamenjen); klijentu mejl i push „Move request sent“, „Move confirmed“, „Move not confirmed“ (push bez poruke prakse). Potvrđeno pomeranje se klijentu ne javlja još jednom kao „moved by the practice“.
- **Vremenska linija:** „The client asked in the portal to move it“ (sa starim i novim vremenom), „Move confirmed, as the client asked“, „Move request declined“ (sa traženim vremenom, vremenom koje ostaje i porukom poslatom klijentu).

**Ostaje za 9c i kasnije:** PWA i push (9c; na početku 9c odobrenje paketa `minishlink/web-push`); izbor astrologa u timu, ponavljajući termini, lista čekanja, online avans i plaćanje, javna booking stranica, kontakt podaci prakse u mejlovima klijentu, čuvanje starih odsustava (sada se ne brišu), Notification Center, Markdown u poruci odbijanja (sada se prikazuje kao Markdown, HTML je izbačen); prezentacioni sajt (repo `astrolabe-website`, `theme/astrolabe/inc/defaults.php` ~L127 i `website/prototype/index.html` ~L581) i dalje kaže da klijenti ne mogu da se prijave i da je booking „planned after the beta“ — menja se u tom repou kada korisnik odluči; za validacione razgovore: da li astrolozi žele ručnu potvrdu, koji su im uobičajeni buffer i rok otkazivanja, da li podsetnik klijentu treba i za termine koje upisuje astrolog; Google prijava; deljena karta i PDF; vhost `dev.lcl.portal.astrolabe.online` i DNS / TLS za `portal.astrolabepractice.com` (korisnik); pravnik — pitanja 16–19 u `docs/legal-review.md`.

## Stanje posle 9c (15. 10. 2026)

Korisnik: „Kreni sa Fazom 9c — PWA za klijente.“ Podrazumevane vrednosti iz ovog dokumenta važe; odobreno preuzimanje paketa `minishlink/web-push` (MIT, v11; doneo je i `php-http/discovery`, `php-http/httplug`, `php-http/promise`, `web-token/jwt-library`, `spomky-labs/*`, `brick/math`); beta i dalje čeka.

**Urađeno:** sve iz reda „9c“ u tabeli „Podela posla“ i kriterijumi 1–4 iz „Kriterijumi prihvatanja — 9c“:

- **Manifest i ikonice:** `/manifest.webmanifest` na portal hostu — AstroLabe (ime i ikonica SaaS-a), `start_url` i `scope` `/`, `display: standalone`, boje noćne teme; ikonice 192 i 512 (logo A iz repoa sajta), nova maskable 512 (isti znak u bezbednoj zoni, pun kvadrat) i jednobojni badge 96 za statusnu traku Android-a — obe napravljene iz SVG-a znaka. Strana portala linkuje manifest i ima Apple meta oznake (puna traka `black`, pa strana počinje ispod sata bez dodatnih margina).
- **Service worker:** ručno napisan (`resources/js/portal/service-worker.js`, bez paketa); portal ga služi kao `/sw.js` sa verzijom build-a. Čuva samo fajlove build-a (`/build/*`, prvo iz keša) i stranu „You're offline“; stranice portala uvek idu na mrežu (strana „offline“ samo kada mreže nema), a API ne presreće — nijedan odgovor sa podacima nije u kešu. Stari keš se briše pri aktiviranju nove verzije.
- **Nova verzija:** nova verzija čeka; portal prikazuje „A new version is available.“ sa „Reload“, koje je aktivira i jednom osvežava stranu. Ista traka se pojavljuje kada deo portala ne može da se učita jer je na serveru nova verzija.
- **Instalacija:** „Install app“ (Android, Chrome / Edge na računaru) u Profile → App i jednom, diskretno, na Home („Not now“ je sklanja na tom uređaju); iOS / iPadOS: „Tap Share, then Add to Home Screen“ uz napomenu da obaveštenja na iPhone-u i iPad-u rade samo u instaliranoj aplikaciji (iOS 16.4+); u instaliranoj aplikaciji „You're using the installed app“.
- **Web push:** Profile → Notifications — „Turn on for this device“ / „Turn off for this device“, „Send a test notification“, na kojim još uređajima je uključeno, izbor „How notices reach you“ (Email / Notifications on my devices / Both) kada bar jedan uređaj ima push, „Remind me a day before each appointment“ (premešteno ovde iz forme profila), objašnjenja za blokirana obaveštenja, nepodržan pregledač, iPhone pre instalacije i portal bez HTTPS-a. Isti događaji kao mejlovi iz 9b; opšti tekst; dodir otvara Appointments.

Testovi: `tests/Feature/Notifications/ClientPushTest.php` (kanali, svi događaji, vreme po satu klijenta, privatnost teksta, podsetnik, 404 / 410, rezervni mejl, rok za slanje), `tests/Feature/Portal/PortalPushTest.php` (API, izolacija, ograničenja, veza sa sesijom, odjava, „Sign out everywhere“, ponovna prijava, opoziv, brisanje klijenta, `data:prune`, kanal u Profile, izvoz prakse bez pretplata), `tests/Feature/Portal/PortalPwaTest.php` (`/sw.js`, manifest, offline strana, bez sesije i kolačića, CSP, komanda za ključeve), `tests/Unit/Portal/PushTest.php` (lista push servisa, pravo šifrovanje i VAPID kroz `minishlink/web-push` sa lažnim HTTP klijentom, odgovori servisa, log bez adrese); dopune `RouteProtectionTest` i `RetentionTest`; Vitest `portal-sw` (service worker u lažnom okruženju: keš, mreža, offline, nova verzija, push, klik), `portal-pwa` (prepoznavanje platforme, podrška za push, ključevi, instalacija) i `portal-pwa-glue` (registracija, „Reload“, uključivanje i isključivanje push-a). Opis za korisnike je u dokumentu 02, model u dokumentu 05, bezbednost i čuvanje u dokumentu 06, API u `docs/api-conventions.md`, server u `docs/deployment.md`.

**Kako je napravljeno:**

- **PWA fajlovi** (`routes/portal-pwa.php`, `PwaController`) su na portal hostu van grupe `portal`: ne otvaraju sesiju i ne postavljaju kolačić. Verzija service worker-a = heš Vite manifesta i izvora worker-a, pa svaki build daje novu verziju; lista za unapred čuvanje je strana „offline“ i CSS portala iz tog build-a. CSP dobija `worker-src 'self'` i `manifest-src 'self'`.
- **Pretplate** su u `portal_push_subscriptions` (dokument 05), vezane za nalog portala i sesiju u kojoj su napravljene (`PortalPushSubscription::live()`): odjava briše pretplate te sesije, „Sign out everywhere“ sve, opoziv kada nalog nema drugu aktivnu vezu sve, `data:prune` one čija je sesija istekla; brisanje naloga ih briše sa njim.
- **Slanje:** `ClientAppointmentEmail::via()` → `ClientChannels` bira kanale po izboru klijenta (push samo uz živ uređaj, inače mejl); `toPortalPush()` pravi opšti tekst; `PortalPushChannel` šalje preko `PortalPush` i ugovora `PushSender` (`WebPushSender` sa `minishlink/web-push`, aes128gcm + VAPID; u testovima `FakePushSender`).
- **SPA:** `resources/js/portal/pwa/` (registracija i nova verzija, instalacija, push), čista logika u `resources/js/portal/lib/pwa.js`, `stores/pwa.js`, komponente `UpdateBanner`, `InstallApp`, `PushSettings`.

**Odluke donete usput (moje, za proveru):**

1. Push se uključuje po uređaju, tek posle prijave, dugmetom u Profile → Notifications (pregledač tek tada traži dozvolu); pretplata traje koliko i sesija portala u kojoj je napravljena.
2. Kanal: `email` (podrazumevano), `push` ili `both`; **prvi** uređaj sa push-om menja `email` u `both` (izričito uključivanje), kasniji ne menjaju izbor. Push bez živog uređaja ide mejlom; ako nijedan uređaj ne primi push (pregledač odbacio pretplatu, servis odbio, isteklo vreme) a mejl nije poslat uz njega — ide mejl. Kanali se biraju kada obaveštenje ode u red; ako je klijent u međuvremenu isključio push, push se ne šalje, a mejl ide ako već nije.
3. Push ide za **sve** događaje iz 9b, i za klijentove sopstvene (rezervacija, pomeranje, otkazivanje u portalu) — kao potvrda, isto kao mejl. Naslovi: „Appointment booked“, „Booking request sent“, „Booking confirmed“, „Booking not confirmed“, „Appointment moved“ / „You moved your appointment“, „Appointment cancelled“ / „You cancelled your appointment“, „Appointment reminder“ (od 18. 11. 2026 i „Move request sent“, „Move confirmed“, „Move not confirmed“); red: vreme po satu klijenta (njegova zona ili zona prakse). „Today at“ / „Tomorrow at“ samo dok push (koji push servis čuva do 12 h) ne može stići posle ponoći klijenta — inače datum („Sat, Oct 3, 2026 at 9:00 AM“). Bez imena prakse (pitanje 20 za pravnika), usluge, beleški i poruka.
4. Novo obaveštenje o istom terminu zamenjuje staro na uređaju (oznaka po terminu), ali se ponovo oglašava (`renotify`), da se odbijanje ili podsetnik ne izgube tiho.
5. Server šalje samo na HTTPS adrese poznatih push servisa (Google FCM, Mozilla, Apple, Microsoft — `config/portal.php`), sa čistim DNS imenom, bez porta i korisnika (zaštita od SSRF-a); VAPID `subject` je `mailto:` + `OPERATOR_EMAIL` (prazno se računa kao da nije postavljeno); push servis čuva poruku do 12 h; `Topic` je heš oznake termina.
6. Odgovor 404 / 410 briše pretplatu; druge greške se beleže bez adrese pretplate (samo broj reda i status). Zahtev ka push servisu ima 5 s (povezivanje 3 s), a jedno obaveštenje svim uređajima najviše 40 s — prvo uređaj kome je push poslednji put stigao — da posao u redu uvek stigne do rezervnog mejla pre roka worker-a.
7. Najviše 10 uređaja po nalogu (najstariji odlazi). Isti pregledač prijavljen na drugi nalog prelazi na njega; ponovna prijava iste osobe u istom pregledaču (link iz mejla, prihvatanje poziva druge prakse) zadržava push; prijava druge osobe u tom pregledaču gasi push prethodnog naloga.
8. Opoziv pristupa gasi push samo kada nalog nema drugu aktivnu vezu; arhiviran klijent ili praksa koja se zatvara ne dobijaju ništa preko iste provere kao mejlovi (`ClientRecipient`).
9. Probno obaveštenje („Notifications are on“) ide samo tom uređaju; uključivanje i proba zajedno 10 na 10 minuta po nalogu.
10. U SPA: pretplata pregledača koju portal ne zna (npr. posle „Sign out everywhere“ na drugom uređaju) se ukida i uređaj se prikazuje kao isključen — push se nikad ne vraća bez novog „Turn on“; pretplata napravljena sa drugim VAPID ključem (posle promene ključeva) se briše, pa „Turn on“ pravi novu. Odjava i „Sign out everywhere“ ukidaju pretplatu i u samom pregledaču (najviše 1,5 s, ne koče odjavu).
11. Service worker se registruje samo u produkcionom build-u na bezbednom origin-u (`https`, lokalno `localhost`); provera nove verzije kada strana postane vidljiva, najviše jednom na sat; čekanje na worker pri uključivanju push-a ima rok od 10 s (bez beskonačnog čekanja kada prva instalacija nije uspela).
12. Strana „offline“ je Blade bez podataka i bez skripte aplikacije (samo tema), „Try again“ ponovo otvara traženu adresu.
13. Instalabilna aplikacija je AstroLabe (dokument 09); boje manifesta su noćne. Na Home se ponuda instalacije prikazuje dok aplikacija nije instalirana i dok je osoba ne skloni („Not now“ — oznaka u `localStorage`, jedini novi ključ pored teme).
14. Kalendar astrologa: „Email the client …“ → „Let the client know …“ (klijent saznaje mejlom ili obaveštenjem, kako je izabrao); Settings → Notifications astrologa ostaje samo email.
15. Audit: `portal_push_enabled` / `portal_push_disabled` bez adrese pretplate (oznake u adminu). Pretplate nisu podaci prakse i ne ulaze u izvoz.
16. `php artisan portal:push-keys` štampa VAPID par (ne upisuje ga nigde); bez oba ključa portal ne nudi push. `phpunit.xml` prazni ključeve, pa ih lokalni `.env` ne uključuje u testovima.
17. Lokalno (Windows WAMP PHP) pravljenje EC ključeva traži `OPENSSL_CONF=C:/wamp64/bin/php/php8.3.29/extras/ssl/openssl.cnf` (komanda za ključeve i stvarno slanje; tri testa se bez toga preskaču, u CI-ju na Linux-u rade); `launch.json` za portal ga postavlja.
18. Usput popravljeno pre commita (agenti i pregled): zaobilaženje provere putanje u kliku na obaveštenje preko tab / novog reda u adresi; greška pri upisu u keš više ne obara učitavanje fajla; skraćivanje teksta obaveštenja po znaku (emoji); stroža provera adrese push servisa (`evil.test;.notify.windows.com`); biblioteka više ne pretvara upozorenja (bez GMP / BCMath) u greške — idu u log.

**Pregled koda pre commita:** 3 pregledača po oblastima (bezbednost i privatnost, server, PWA i frontend) i skeptični proveravač za svaki nalaz; 12 potvrđenih (4 srednja, 8 niskih), 2 odbačena; svi potvrđeni su ispravljeni pre commita (odluke 2–4, 6, 7, 10, 11 i Apple traka; testovi za SPA „lepak“).

**Provereno u pregledaču (ugrađeni pregledač Claude aplikacije; portal na `localhost:8100` posle `npm run build`, klijentkinja „Ana Portal“):** service worker registrovan i aktivan za ceo portal; posle osvežavanja u kešu samo `/build/*` fajlovi i `/offline` (28 stavki), nijedan API odgovor ni strana sa podacima; `localStorage` samo tema, IndexedDB prazan; manifest (AstroLabe, standalone, tri ikonice); bez servera — `/appointments` prikazuje stilizovanu „You're offline“ sa „Try again“ na traženu adresu; nova verzija posle novog build-a → traka „A new version is available.“ → „Reload“ → nova verzija aktivna, stari keš obrisan; Profile → Notifications u ugrađenom pregledaču (obaveštenja su tamo blokirana) pokazuje objašnjenje kako da se dozvole i da obaveštenja stižu mejlom, App kartica napomenu; pretplata kroz API (pravi P-256 ključ pregledača, FCM adresa) → 201, kanal `email` → `both`, uređaj samo po hešu; nepoznat push servis → 422; probno obaveštenje kroz pravi `WebPushSender` stiglo do FCM-a (šifrovanje i VAPID prošli), FCM je izmišljeni token odbio kao nepostojeći → pretplata obrisana; 390 px bez bočnog pomeranja na Profile i Home u noćnoj i dnevnoj temi. Pravi push na telefon nije proveren (ugrađeni pregledač nema push servis) — vidi „Ostaje“.

**Ostaje za kasnije:** provera pravog push-a na telefonu (Android Chrome na produkciji ili Chrome na računaru preko `localhost:8100`; iPhone tek sa HTTPS-om i instaliranom aplikacijom); pravnik — pitanja 20–22 u `docs/legal-review.md` (tekst na zaključanom ekranu, push servisi kao primaoci, podaci o uređaju); PWA i push za astrologa (aplikacija), Notification Center; white-label ikonica po praksi; `pushsubscriptionchange` (pregledač sam zameni pretplatu — sada se stara briše pri sledećem slanju, a klijent ponovo uključuje); zajedničko slanje na više uređaja odjednom (sada redom, do 40 s); kontakt podaci prakse i ime prakse u obaveštenjima (posle pravnika).

## Javna stranica za zakazivanje (4. 12. 2026)

**Odluke korisnika (4. 12. 2026, sve preporuke):** nova osoba posle potvrde mejla **postaje klijent u portalu** (status `lead`, aktivan pristup portalu); zakazivanje sa javne stranice je **uvek zahtev koji astrolog potvrđuje**, bez obzira na „Confirm each booking myself“; osoba upisuje **ime, mejl i poruku** (prezime nije obavezno).

- **Gde:** `portal.astrolabepractice.com/book/<slug prakse>`. Vlasnik je uključuje u Settings → Booking („Public booking page for new clients“) i tu vidi adresu. Strana radi samo dok je portal prakse otvoren (Professional, van triala, nije samo za čitanje, brisanje nije zakazano), zakazivanje uključeno, strana uključena i postoji astrolog (vlasnik nije suspendovan). Inače je 404, bez razloga.
- **Koraci:** usluga (iste kao u portalu: aktivne i „Bookable in the client portal“) → slobodno vreme (ista pravila i ista vremena kao u portalu, na satu uređaja, uz sat prakse kada se razlikuje) → ime, prezime (nije obavezno), mejl, poruka i način (online / uživo, za uslugu „either“) → „Send and confirm by email“.
- **Pre potvrde mejla ništa se ne upisuje** osim zahteva u `public_booking_requests`: link i kod kao hash, važe jednom i 30 minuta (`PORTAL_PUBLIC_BOOKING_MINUTES`). Vreme se ne drži. Nov zahtev iste adrese za istu praksu poništava prethodni. Pet pogrešnih kodova gasi zahtev.
- **Mejl** ima link (`/booking-request#token`) i šestocifren kod. Sadrži samo reči prakse: ime prakse, uslugu i vreme na satu koji je osoba izabrala. Ime i poruku koje je osoba upisala ne sadrži nikad, jer bilo ko može da upiše tuđu adresu. U Admin → Notifications je pod imenom „Confirm a request from the booking page“.
- **Potvrda** ide linkom ili kodom. Link otvara stranu `/booking-request` sa dugmetom „Confirm my request“; otvaranje linka ništa ne troši. Kod se upisuje na istoj javnoj strani. U jednoj transakciji:
  - nalog portala za adresu: postojeći ili nov, adresa potvrđena;
  - postojeći aktivan pristup ovoj praksi, ili **nov klijent** (`lead`, astrolog za zakazivanje, zona sa uređaja) sa aktivnim pristupom (`invited_by` prazno);
  - rezervacija kao u portalu (`BookAppointment`, ponovna provera pod zaključavanjem), sa `booking_source = public` i statusom `requested`.

  Osoba je zatim prijavljena u portal sa tom praksom i vidi zahtev u Appointments. Astrolog dobija uobičajeni mejl „New portal booking“, a klijent „Request received“.
- **Vreme zauzeto u međuvremenu:** 409 sa novim slobodnim vremenima. Ništa nije upisano, a link i kod i dalje važe: osoba bira drugo vreme i potvrđuje istim linkom ili kodom.
- **Postojeći klijent:** ko već ima aktivan pristup portalu ove prakse dobija zahtev na svoj zapis. Klijent prakse sa istom adresom, ali bez pristupa portalu, **se ne preuzima**: praksa odlučuje ko vidi zapis (poziv), pa nastaje nov zapis koji astrolog može arhivirati.
- **Ograničenja:** po adresi 3, po IP adresi 6 i po praksi 30 zahteva na sat (`portal.public_booking`). Potvrda ima limiter `portal-code`, pregled linka 30 na sat.
- **Kod astrologa:** u kalendaru ista oznaka kao za portal, a u detalju termina „On your public booking page“. Na vremenskoj liniji stoji kao zakazivanje iz portala. Nov klijent je u listi sa statusom Lead.
- **Audit:** `public_booking_requested` (praksa i usluga, bez adrese), `public_booking_confirmed` (`new_client`) i `portal_appointment_booked` sa `source = public`. Pogrešan kod ili link beleži se kao `portal_sign_in_failed` sa `method = public_booking_code` ili `public_booking_token`.
- **Čuvanje:** `data:prune` briše zahteve starije od jednog dana, potvrđene ili ne. Brisanje prakse ih briše prve. Nisu deo izvoza prakse, jer osoba još nije klijent.
- **Kod:** `PublicBookingController`, `App\Support\Booking\PublicBooking`, `ConfirmPublicBooking`, `PublicBookingRequest`, `PublicBookingConfirmation`; portal `PublicBookPage.vue` i `BookingRequestPage.vue` (širi raspored `layout: 'public'`). Testovi: `tests/Feature/Portal/PublicBookingTest.php`, Vitest `portal`, `portal-booking`, `calendar` i `availability`.
- **Provereno u pregledaču** (lokalno, portal na `localhost:8100`): Settings → Booking prikazuje adresu strane, ceo tok od izbora usluge do potvrde linkom, zahtev u portalu („Awaiting confirmation“), nov Lead klijent sa aktivnim pristupom i „On your public booking page“ u kalendaru. Mejl u logu nema ime ni poruku osobe.
- **Za pravnika:** podaci osobe koja još nije klijent (ime, mejl, poruka; IP i pregledač u zahtevu najviše jedan dan) i to što osoba postaje klijent prakse — dopuniti Privacy Policy i DPA (praksa je kontrolor).

## Kasnije (van ovog plana)

Google prijava (pa Apple / Microsoft ako zatreba), deljena natalna karta i PDF u portalu, online avans i plaćanje, ~~javna booking stranica~~ (urađeno 4. 12. 2026, vidi gore), izbor astrologa u timu, lista čekanja, poruke klijent ↔ astrolog, srpski prevod portala, white-label ikonica i domen po praksi, Notification Center u aplikaciji astrologa.
