# 0. Pregled izmena — verzija 2

Ovaj dokument sumira šta je promenjeno u odnosu na prvu verziju specifikacije i zašto.

## Tri suštinske promene

### 1. Astrološki proračun ulazi u opseg proizvoda

Verzija 1 je isključivala sve proračune i ostavljala proizvod kao generički CRM koji konkuriše Practice Better-u, SimplePractice-u, Acuity-ju i besplatnoj kombinaciji Notion + Google Calendar. Astrolog bi i dalje morao da otvori drugi program da vidi kartu.

Dodat je minimalni proračunski modul: pozicije, natalna karta, tranziti. Detalji u novom dokumentu 11.

### 2. Redosled faza je promenjen

Astrološka vrednost se sada pojavljuje **rano**, a složene P2 funkcionalnosti (portal, booking, billing) pomerene su iza tržišne validacije.

| | Verzija 1 | Verzija 2 |
|---|---|---|
| Faza 3 | Seanse i sadržaj | **Planetarne pozicije** |
| Faza 4 | Organizacija prakse | Konsultacije i sadržaj |
| Faza 5 | Finansije | **Puna natalna karta** |
| Faza 6 | Zatvorena beta | Organizacija prakse |
| Faza 7 | Javno lansiranje | **Tranziti** i finansije |
| Faza 8 | — | Zatvorena beta |
| Faza 9 | — | Komercijalizacija i lansiranje |

Faza 0 je dobila tri **blokirajuće** stavke: odluku o licenci, izbor provajdera geokodiranja i razgovore sa najmanje pet astrologa.

### 3. `sessions` → `consultations`

Laravel sa `SESSION_DRIVER=database` koristi sopstvenu `sessions` tabelu. Sudar bi se otkrio pri prvoj migraciji. Preimenovanje usput rešava i pojmovnu zbrku između seanse, termina i auth sesije.

## Izmene po dokumentima

| Dokument | Obim izmena | Šta je promenjeno |
|---|---|---|
| 01 — Kontekst proizvoda | srednji | Proračun u viziji i granicama MVP-a; terminologija; sekcija o tržišnom riziku |
| 02 — Funkcionalni zahtevi | srednji | Nova sekcija „Karte i proračun"; geokodiranje obavezno; `time_accuracy` postaje funkcionalno |
| 03 — Tehnička arhitektura | srednji | `Astrology` domen i `EphemerisEngine`; SVG umesto biblioteke; tzdata zahtevi; provera verzije Laravela; (2.1) MariaDB umesto MySQL 8 |
| 04 — Faze i prioriteti | **veliki** | Kompletno prerađen redosled, procene trajanja, nova tabela obrazloženja |
| 05 — Model podataka | srednji | `chart_calculations`; preimenovanje; `activity_events` kao verovatna potreba |
| 06 — Nefunkcionalni zahtevi | srednji | Sekcije o tačnosti proračuna i licencnoj usaglašenosti; prošireni testovi |
| 07 — Prodaja i billing (Paddle, od 25. 9. 2026 Freemius) | mali | Pomeren na Fazu 9; predlog razdvajanja paketa; rizik Studio paketa |
| 09 — Settings i portal | mali | Fazni raspored; realan obim portal autentifikacije; brend na karti |
| 10 — Kalendar | mali | Fazni raspored; terminologija; veza sa kartom iz termina |
| **11 — Proračunski modul** | **nov** | Licenca, arhitektura, ulaz, skladištenje, aspekti, prikaz, testovi |

## Verzija 2.1 — baza

Baza je **MariaDB** umesto MySQL 8. Produkcija ide na Hetzner, koji koristi MariaDB, pa se razvoj radi na istoj bazi da prenos ne bi pravio probleme. JSON kolone ostaju (u MariaDB-u su `LONGTEXT` sa proverom validnosti), Laravel koristi `mariadb` driver. Izmenjeni dokumenti 03 i 04. Ciljna verzija: **MariaDB 11.8** (LTS, podrška do juna 2028); CI je prebačen na istu granu. Otvoreno: produkcioni server još nije određen; lokalni server uskladiti na 11.8.

Iz Faze 0: ime baze ne sme sadržati tačku (Laravel ga deli po tački), pa je baza `astrolabe_online__10_2026`; InnoDB se zadaje u konfiguraciji aplikacije jer lokalni WAMP server podrazumeva MyISAM; testovi idu nad MariaDB-om, ne SQLite-om. Laravel je fiksiran na 13, CSS sistem je Tailwind 4 nad design tokenima iz prototipa.

## Verzija 2.1 — licenca efemerida

Doneta blokirajuća odluka iz dokumenta 11: **Swiss Ephemeris**, besplatna AGPL verzija tokom razvoja, Professional License (CHF 700, jednokratno) pre zatvorene bete. GitHub repo je javan tokom razvoja i zatvara se na dan završetka. Detalji i obaveze iz ugovora u dokumentu 11.

## Faza 1 — implementirano

Autentifikacija (Laravel Fortify: registracija, prijava, reset lozinke, email verifikacija), workspace sa ulogama, astrološke metode, podrazumevana podešavanja karte, lokalizacija i vremenske zone, izolacija podataka između workspace-ova i osnovni layout po prototipu. Izmene u dokumentima:

- 05: `users.current_workspace_id`; `astrology_methods.workspace_id` umesto `is_system` + `created_by_workspace_id`; `logo_path` i `aspect_orbs` odloženi.
- 09: u sekciji Security & Data „konsultacije“ je bila greška pri preimenovanju `Session` → `Consultation`; misli se na aktivne sesije (prijave).

## Faza 2 — implementirano

Klijenti (CRUD, statusi, pretraga, filteri, paginacija, arhiviranje), podaci rođenja, oznake i metode klijenta, i lokalna GeoNames baza mesta. Izmene u dokumentima:

- 02: odluka o geokodiranju — lokalna kopija GeoNames, pun skup naseljenih mesta, opis pretrage.
- 05: `client_birth_details` dobija `workspace_id` i `place_id`, a gubi `geocode_confidence`; nove tabele `places` i `place_names`.
- 11: otvoreno pitanje o provajderu geokodiranja zatvoreno.

Primećeno usput: uz podatke rođenja sada se vidi istorijski UTC offset (npr. letnje računanje vremena 1985. u Jugoslaviji), a vreme koje pada na promenu sata (preskočeno ili dvostruko) dobija upozorenje — to je ulaz za Fazu 3.

## Faza 3 — implementirano

Planetarne pozicije (Sunce–Pluton, pravi i srednji Mesečev čvor) preko Swiss Ephemeris-a, keš u `chart_calculations`, pravila za `time_accuracy` (nepoznato vreme: 12:00 UT i Mesec kao opseg) i tabela pozicija na profilu klijenta. Uz to: tabela `countries` iz GeoNames-a sa pozivnim brojevima. Izmene u dokumentima:

- 05: `chart_calculations.time_accuracy`; `input_hash` obuhvata i `time_accuracy` i otisak engine-a; tabela `countries`.
- 11: stanje referentnih testova (NASA JPL Horizons) i napomene o pozivu `swetest`.

## Faza 4 — implementirano

Konsultacije (CRUD, statusi, metode, teme, interne beleške / sažetak za klijenta / zaključci kao odvojena polja formatiranog teksta, snimak karte), beleške sa vidljivošću, fajlovi i linkovi u privatnom storage-u sa autorizovanim download-om, vremenska linija klijenta i profil klijenta sa tabovima. Izmene u dokumentima:

- 02: šta je implementirano kod konsultacija, vremenske linije, beležaka i fajlova (lista dozvoljenih tipova, ograničenje veličine, linkovi, pravila vidljivosti); odloženo: oznake, prilozi i istorija izmena na beleškama.
- 03: kako je rešen storage fajlova (disk, potpisani URL-ovi na bucket-u, zaglavlja pri download-u) i sanitizacija formatiranog teksta.
- 04: status Faze 4; mehanizam snimka karte je u Fazi 4, a Faza 5 ga dopunjuje uglovima, kućama i točkom.
- 05: `consultations.title`, `timezone`, `created_by`; `attachments.client_id`, `kind`, `url`; `activity_events` uvedena sa kolonom `visibility`, dve vrste događaja (projekcija reda i zapis promene) i komandom `activity:rebuild`.

Odluke donete usput: `activity_events` je uvedena odmah (ne UNION izvedenih tabela), jer bi svaka sledeća faza inače dodala još jedan krak upita; formatiran tekst je HTML sa listom dozvoljenih elemenata na serveru, a ne JSON editora, jer se isti sadržaj kasnije izvozi u PDF i prikazuje u portalu.

## Faza 5 — implementirano

Puna natalna karta: uglovi i kuće (deset sistema, izbor na ekranu karte), Porphyry kao zamena za Placidus i Koch iznad polarnog kruga, aspekti sa orbima po workspace-u, SVG točak, tabele kuspida i aspekata i snimak sa svim tim na konsultaciji. Izmene u dokumentima:

- 02: stanje P1 natalne karte; pravilo o zamenskom sistemu kuća; sadržaj snimka na konsultaciji.
- 04: status Faze 5.
- 05: `workspaces.aspect_orbs` (oblik, podrazumevane vrednosti); `chart_calculations.payload` verzija 2 i njeno mesto u `input_hash`; `house_system` je traženi sistem.
- 11: „Stanje posle Faze 5“; kod nepoznatog vremena aspekti bez Meseca; otvorena pitanja 3 i 4 dobila privremene odgovore.

Odluke donete usput: aspekti uključuju ASC i MC (bez smera kretanja), a srednji čvor ne; kod nepoznatog vremena Mesec se izostavlja iz aspekata; svaki izabrani sistem kuća je zaseban proračun, pa i zasebna stavka na vremenskoj liniji; posebna klasa `HouseSystemResolver` nije potrebna, jer zamenu sistema radi sam engine, a adapter je samo prepoznaje.

## Faza 6a — implementirano

Korisnik je 24. 9. 2026. odlučio da se Faza 6 gradi pre validacionih razgovora (kao predlog), da preklapanje termina bude upozorenje uz mogućnost čuvanja (dokument 10 se u tom delu menja u 6b) i da prevlačenje termina mišem dođe kasnije. Faza je podeljena na 6a (usluge i povezane osobe), 6b (termini i kalendar) i 6c (zadaci i dashboard).

Usluge sa cenom, bojom, načinom održavanja, avansom i metodama; usluga na konsultaciji; povezane osobe sa podacima rođenja i kartom; veze između klijenata; pretvaranje povezane osobe u klijenta. Izmene u dokumentima:

- 02: „Implementirano u Fazi 6a“ kod usluga i povezanih osoba; konsultacija dobija uslugu.
- 04: odluka o Fazi 6 i status dela 6a.
- 05: `services` (vrednosti `location_type` i `color`, konvencija za novac), nova tabela `service_astrology_method`, `consultations.service_id`, `related_people` (konkretne kolone, `converted_client_id`, soft delete), nova tabela `related_person_birth_details`, pravila za `client_relationships`.

Odluke donete usput: podaci rođenja povezane osobe su u zasebnoj tabeli iste strukture kao kod klijenta, a ne kolone u `related_people`, pa ista logika (zamrzavanje mesta, šta nedostaje za kartu, karta) važi za oba i pretvaranje u klijenta je kopija reda; veza dva klijenta je jedan red koji se sa druge strane čita obrnuto; vrsti veze dodat je brat/sestra; boja usluge je imenovana boja iz tokena, ne hex; usluga u upotrebi se deaktivira, ne briše; uklanjanje poslednje veze uklanja i povezanu osobu.

## Faza 6b — implementirano

Kalendar i termini: prikazi dan, nedelja, mesec i agenda, termini sa zonom unosa, statusi, pomeranje i otkazivanje uz razlog, provera preklapanja na serveru, idempotentno kreiranje i konsultacija zabeležena iz termina. Izmene u dokumentima:

- 02: „Implementirano u Fazi 6b“ kod kalendara i termina.
- 04: status dela 6b.
- 05: `appointments` (`created_by`, `cancellation_reason`, `cancelled_at`, vrednosti statusa i mesta), `consultations.appointment_id`, nove vrste događaja vremenske linije (`appointment`, `appointment_rescheduled`, `appointment_cancelled`).
- 10: odluka o preklapanju za kalendar astrologa (upozorenje uz svesno čuvanje; za portal booking pravilo ostaje strogo), status Faze 6 i dopuna kriterijuma 4.

Odluke donete usput: provera preklapanja zaključava red članstva astrologa u `workspace_user`, pa se paralelni zahtevi za istog astrologa redom proveravaju; 409 vraća termine koji smetaju, a `allow_overlap: true` čuva; `Idempotency-Key` pamti samo uspešne odgovore (dan dana), pa se odbijeno preklapanje sme potvrditi istim ključem; termin se ne briše, a otkazan može ponovo da se zakaže; kada je iz termina zabeležena konsultacija, termin nema svoju stavku na vremenskoj liniji; zapisi pomeranja i otkazivanja nose vremena i razlog, jer su to podaci o rasporedu, a ne izmene profila; kalendar je u zoni astrologa, nedelja počinje ponedeljkom.

## Faza 6c — implementirano

Zadaci i follow-up, dashboard. Time je Faza 6 završena. Izmene u dokumentima:

- 02: „Implementirano u Fazi 6c“ kod zadataka i dashboarda; filteri vremenske linije (`appointments` iz 6b, `tasks`).
- 04: status dela 6c i Faze 6.
- 05: `tasks` — rok kako je unet (`due_date`, `due_time`, `timezone`) i `due_at` kao UTC rok, `completed_by`, vrednosti prioriteta i statusa, indeksi; vrste događaja `task` i `task_completed`.

Odluke donete usput: rok je dan sa opcionim vremenom u zoni unosa, a bez vremena važi do kraja dana; „zakasneo“ i „za danas“ računaju se po kalendaru onoga ko gleda; zadatak klijenta ima dve projekcije na vremenskoj liniji (dodavanje i završetak), obe obnovljive iz reda zadatka, pa ponovno otvaranje uklanja stavku završetka; klijent zadatka sme da se promeni, a follow-up uzima klijenta iz konsultacije; odgovorni je onaj ko dodaje (izbor drugog člana samo u API-ju do timova); opis je običan tekst; dashboard prikazuje lične termine i zadatke, a klijente i fajlove cele prakse; „Needs attention“ (klijenti bez potpunih podataka za kartu) preuzet iz prototipa.

## Faza 7a — implementirano

Tranziti. Izmene u dokumentima:

- 02: „Implementirano u Fazi 7a“ kod tranzita (P1) i dashboarda; iz detalja termina se otvaraju i tranziti za njegovo vreme.
- 04: podela Faze 7 na 7a / 7b / 7c i status dela 7a.
- 05: `workspaces.transit_orbs`; tranziti se ne upisuju u `chart_calculations` (vrednost `chart_type = transit` ostaje nekorišćena); Hiron u pozicijama natalne karte.
- 11: `EphemerisEngine::series()`, orbi za tranzite, „Stanje posle Faze 7a“ (proračun, dan tačnosti, Hiron, prikaz, merenje, testovi), dopuna otvorenog pitanja 4.

Odluke donete usput: pretraga datuma tačnosti obuhvata godinu pre i posle trenutka u jednom pozivu engine-a (±180 dana je propuštalo spore kontakte Plutona); tranziti se ne čuvaju ni u `chart_calculations` ni u Laravel kešu — isti niz se deli samo unutar jednog zahteva; orbi za tranzite su zaseban skup po workspace-u (2° / 1,5°, bez dodatka za svetla), jer su natalni orbi (6–8°) za tranzite preširoki; kontakti prema ASC i MC postoje samo uz poznato vreme rođenja; trenutak tranzita se bira i prikazuje na satu astrologa, a linkovi iz termina i konsultacije preračunavaju njihovo vreme na taj sat; kartica na dashboardu računa za tekući sat, a dugme vodi na vreme termina; povezana osoba dobija tabove „karta / tranziti“ na svojoj strani.

## Faza 7b — implementirano

Uplate i pokazatelji. **Izmena modela** (odluka korisnika pri planiranju Faze 7, 25. 9. 2026): u verziji 2 uplata je imala status (`pending`, `partially_paid`, `paid`, `refunded`, `cancelled`). Sada konsultacija ima cenu, uplata je samo primljen novac (ili povraćaj), a status i dugovanje se izvode iz cene i uplata. Razlog: „čeka se uplata“ nije novac nego dug, a jedna konsultacija može imati više uplata (avans pa ostatak), što model sa statusom po uplati ne opisuje. Izmene u dokumentima:

- 02: „Implementirano u Fazi 7b“ kod plaćanja (model, avans, valute, strana Payments, Billing, profil) i dashboarda; filter `payments` na vremenskoj liniji.
- 04: status dela 7b.
- 05: `consultations.fee_amount` / `fee_currency`; `payments` bez statusa, sa `kind`, `paid_on`, `method`, `reference`, `created_by`, soft deletes i pravilima; vrsta događaja `payment`.

Odluke donete usput: duguju se samo održane konsultacije i nedolasci (zakazane, nacrti i otkazane imaju status naplate, ali ne ulaze u dugovanja); „bez naplate“ je cena 0, a nepostavljena cena je `null`; nova konsultacija preuzima cenu usluge, a postojeće konsultacije iz ranijih faza ostaju bez cene; povraćaj ne može biti veći od primljenog za istu konsultaciju ili termin; dan uplate ne sme biti u budućnosti po kalendaru astrologa; uplate jedne konsultacije su u jednoj valuti i ništa se ne preračunava; svi članovi prakse vide i beleže uplate (do timova); uplata na vremenskoj liniji stoji na svom danu, bez vremena; CSV ima potpisane decimalne iznose, BOM za UTF-8 i neutralisane formule; `Idempotency-Key` i na beleženju uplate.

## Faza 7c — implementirano

Obaveštenja i podsetnici. Odgovori korisnika pri planiranju (25. 9. 2026): mail ide preko lokalnog SMTP-a na produkcionom serveru, bez spoljnog provajdera (lokalno u log); podsetnik pred termin je podrazumevano 24 sata ranije, a astrolog pri zakazivanju može da izabere drugo vreme ili da ga nema. Izmene u dokumentima:

- 02: „Implementirano u Fazi 7c“ kod kalendara (podsetnik) i zadataka („Remind me“, jutarnji mejl) i nova sekcija „Obaveštenja“ (Settings → Notifications, tihi sati, probni mejl).
- 04: status dela 7c; Faza 7 završena.
- 05: `users.notification_preferences` i `next_digest_at`; `appointments.reminder_minutes`, `remind_at`, `reminder_sent_at`; `tasks.remind`.
- 06: kako se sprečava dvostruko slanje i šta produkcija treba (cron, queue worker, SMTP, SPF/DKIM/DMARC).
- 09: šta je od sekcije Notifications urađeno.
- 10: podsetnik pred termin urađen; ostala obaveštenja kalendara i Notification Center kasnije.

Odluke donete usput: podešavanja obaveštenja su lična (po korisniku), ne po workspace-u; vreme podsetnika se čuva na terminu (promena uobičajenog vremena ne menja već zakazane), a isključeni podsetnici važe i za već zakazane; tihi sati pomeraju podsetnik na svoj kraj, a ako termin počinje pre toga — na minut pre svog početka; podsetnik čije je vreme prošlo u trenutku zakazivanja se ne šalje; jutarnji mejl ne može biti u tihim satima, šalje se samo kada nešto dospeva tog dana i broji i zakasnele; mejlovi nemaju ime klijenta ni naslove zadataka; „Remind me“ je podrazumevano uključen i za postojeće zadatke; nema Notification Center-a, push-a ni kategorija „Payment recorded“ i „Weekly summary“ iz prototipa; dodat probni mejl za proveru slanja na serveru.

## Faza 7d — implementirano

Kalendar neba. Korisnik je 25. 9. 2026 primetio da strana „Sky calendar“ iz prototipa (`sky.html`) nije ušla u specifikaciju i odlučio da se uradi pre zatvorene bete, sa obimom: prototip (aspekti između planeta sa tačnim minutom, retrogradni prolazi, pozicije) + stanice, ulasci u znak i mlad / pun Mesec. Izmene u dokumentima:

- 02: nova sekcija „P1 — nebo (Sky calendar)“ sa „Implementirano u Fazi 7d“.
- 04: kalendar neba u Fazi 7 i status dela 7d; Faza 7 završena posle 7d.
- 06: kalendar neba se računa po zahtevu.
- 11: „Stanje posle Faze 7d“ (dva poziva engine-a, `series()` sa jednim redom po trenutku, pretraga tačnog minuta, pravilo za retrogradni luk, merenja, testovi).

Odluke donete usput: vremena su na satu astrologa, ne u UTC-u kao u prototipu; periodi 7, 30, 90 i 365 dana (ograničenje prototipa od 90 dana bilo je samo zbog približnih pozicija); Mesec samo u menama, jer bi njegovih aspekata bilo ~130 mesečno; Hiron uključen kao u tranzitima, pravi čvor ne; aspekti kao u prototipu (pet glavnih + kvinkunks); znakovi i ulasci u zodijaku prakse; retrogradni luk traži i isto mesto na nebu (obe planete unutar 30° od prvog prolaza), jer sama razdaljina spaja sve susrete Sunca i Merkura; prolazi se traže godinu dana pre i posle perioda; bez keša; pomračenja kasnije.

## Faza 7e — implementirano

Sinastrija i kompozit. Prototip je imao tab „Synastry“ (bez kompozita) označen kao „nije u prvom izdanju“, a specifikacija ih je držala u „Kasnije“ (02, 11) i P2 (04). Korisnik je 25. 9. 2026 odlučio da se sinastrija uradi pre zatvorene bete, uz kompozit, sa natalnim orbima prakse. Izmene u dokumentima:

- 01: sinastrija i kompozit izlaze sa liste onoga što MVP ne uključuje.
- 02: nova sekcija „P1 — sinastrija i kompozit“ sa „Implementirano u Fazi 7e“; napomena kod povezanih osoba.
- 04: sinastrija izlazi iz P2, dodata u Fazu 7, status dela 7e; Faza 7 završena posle 7e.
- 05: `chart_type` `synastry` se ne koristi — poređenje se ne čuva.
- 06: sinastrija i kompozit se računaju po zahtevu.
- 11: „Stanje posle Faze 7e“ (kontakti, kuće, pravila kompozita, merenje, testovi).

Odluke donete usput: tačka druge osobe je prva u kontaktu (kao u prototipu); dva ugla dve karte jesu kontakt; bez približavanja i razilaženja; kuće u oba smera (prototip nije imao); lični kontakti prikazani svi, ne do šest; u listi svih kontakata prvih 20, ostali na klik; izbor je povezana osoba ili povezani klijent, a svaki drugi klijent preko pretrage (prototip je nudio sve klijente u jednoj listi); kompozit po sredinama kraćeg luka, kuće kao sredine kuspida merene od prve kuće (pa ostaju u redu), Whole Sign od kompozitnog ascendenta, Porphyry iz kompozitnih uglova kada se sistemi dve karte razlikuju, MC iznad kompozitnog horizonta; bez PDF-a, snimka na konsultaciji i stavke na vremenskoj liniji.

## Performanse — verzija engine-a u kešu (25. 9. 2026)

Primećeno pri merenju sinastrije: svaki zahtev koji samo čita keširanu kartu pokretao je `swetest -h` da sazna verziju engine-a za `input_hash` (~218 ms lokalno, od ~290 ms zahteva). Verzija i kontrolni zbirovi fajlova efemerida sada se pamte u kešu aplikacije po veličini i vremenu izmene fajlova; `/chart` je ~90 ms. Izmena u dokumentu 11 („Performanse“, „Stanje posle Faze 7e“).

## Freemius umesto Paddle-a (25. 9. 2026)

Odluka korisnika: SaaS pretplata se naplaćuje preko Freemius-a, koji radnja već koristi za drugi proizvod — nalog i isplate su na jednom mestu, a integracija (checkout, webhook-i, projekcija pretplate) preuzima se iz tog projekta. Postavka ostaje ista (Merchant of Record, lokalna projekcija pretplate potvrđena događajima, Faza 9). Poređenje troškova (Freemius 4,7% + ~3,5% obrada; Paddle 5% + 0,50 USD — pri ovim cenama nešto jeftiniji) je u dokumentu 07. Izmene:

- 07: preimenovan u `07-sales-and-billing.md`, Freemius kao jedini provajder, sekcije „Troškovi“ i „Otvorene provere“ (SaaS proizvod u postojećem nalogu, trial bez kartice, provera webhook-a), koraci pre lansiranja.
- 02, 04, 09: Paddle zamenjen Freemius-om.

## Hosting (6. 10. 2026)

Odluka korisnika: aplikacija na Hetzner Cloud CX33, prezentacioni WordPress sajt i mejl domena na Hetzner Webhosting-u, odvojeno — WordPress ne deli server sa podacima klijenata. Webhosting L/XL za samu aplikaciju je razmatran i odbačen (pokretanje `swetest`-a iz PHP-a, stalni worker, MariaDB 11.8 i baza od ~1,84 GB nisu potvrđeni). Mejl aplikacije ide preko sandučića na Webhosting-u, port 587, umesto lokalnog SMTP-a iz Faze 7c (Hetzner Cloud prvih mesec dana blokira portove 25 i 465). Plan podizanja je u `docs/deployment.md` u repou. Izmene:

- 03: produkcioni server i izvor MariaDB 11.8.
- 04: podizanje produkcije kao prva stavka Faze 8.
- 06: mejl na produkciji preko porta 587.

## Faza 8a — bezbednost i audit (8. 10. 2026)

Odluka korisnika: Faza 8 počinje lokalnim delovima (8a bezbednost i audit, 8b životni ciklus podataka, 8c alati za betu), pa produkcija (8d) i beta (8e); interfejs za betu ostaje na engleskom. Usvojene predložene podrazumevane vrednosti: registracija samo uz poziv, 2FA po izboru, bez spoljnog servisa za greške, bez cookie banera. Izmene:

- 02: „Zatvorena beta i bezbednost naloga“ (pozivi, 2FA, nedavna bezbednosna aktivnost); two-factor više nije „posle MVP-a“; metapodaci sa slika i beleženje preuzimanja kod fajlova.
- 04: izvođenje Faze 8 (8a–8e) i status 8a.
- 05: `users.two_factor_*`, nove tabele `registration_invitations` i `audit_logs`.
- 06: sigurnosna provera 8a (ograničenja, zaglavlja, CORS, audit, fajlovi, paketi); health check i mejl operateru umesto spoljnog error reporting-a.

Odluke donete usput: poziv šalje operater komandom (bez administratorskog ekrana); jedan link, jedna adresa, 14 dana, nov poziv poništava stari, u bazi samo hash; 2FA po izboru, uključuje se tek posle potvrđenog koda, svaka promena traži lozinku; audit log je zaseban od vremenske linije, bez vrednosti i sadržaja, osoba vidi samo svoje događaje naloga; blokada prijave se beleži jednom po minutu; ograničenje 300 zahteva u minuti za API i 40 za rute engine-a; CSP sa nonce-om, stilovi inline dozvoljeni; uokvirivanje dozvoljeno samo istom domenu (provera na širini telefona radi kroz iframe); CORS isključen; metapodaci se uklanjaju bez ponovnog kodiranja slike, a orijentacija ostaje; mejl operateru o grešci bez teksta poruke; `/api/v1/health` javno vraća samo da/ne po delu.

## Admin za operatera (8. 10. 2026)

Predlog korisnika posle 8a: admin nalog sa pregledom astrologa i njihovog audit log-a, a astrolozima pregled bezbednosne aktivnosti ne treba. Prihvaćen predlog: poseban nalog (komanda, obavezan 2FA, bez prakse), samo metapodaci — nikada sadržaj klijenata, svaki pogled i akcija admina u audit log-u, bez prijave „kao astrolog“; deo `/admin` u istoj Vue aplikaciji. Redosled: 8b, pa admin kao deo 8c. Izmene:

- 02: napomena da „Nedavna bezbednosna aktivnost“ prelazi u admin; nova sekcija „Admin (operater) — Faza 8c, planirano“.
- 04: 8c je „admin i alati za betu“.

## Faza 8b — životni ciklus podataka (8. 10. 2026)

Odluke korisnika na početku 8b (sve preporuke iz predloga): obrisano se trajno briše posle 30 dana (fajlovi i sa diska), audit log se čuva 12 meseci, brisanje prakse ima 30 dana za otkazivanje, link za izvoz važi 24 h a izvoz se briše posle 7 dana, uplate trajno obrisanog klijenta ostaju anonimne, backup se šifruje libsodium-om i lokalno se čuva 14 kopija, pravo brisanje klijenta je odmah (uz upisano ime; za ostavljanje po strani je arhiva). Izmene:

- 02: „Brisanje klijenta“ kod klijenata; „Podaci prakse: izvoz i brisanje“ (Settings → Your data); obrisani fajlovi se uklanjaju sa diska posle 30 dana.
- 04: status 8b.
- 05: `payments.client_id` nullable, kolone zakazanog brisanja na `workspaces`, tabela `workspace_exports`, novi događaji audit log-a, rok čuvanja audit log-a, pravilo za soft delete.
- 06: backup i restore (libsodium, 14 kopija, probni restore, provera u health check-u); pravila čuvanja, izvoz i brisanje u „Pravnoj pripremi“.
- 09: Settings → Your data umesto „Security & Data“ za izvoz, retenciju i brisanje.

Odluke donete usput: izvoz sadrži i privatne beleške i fajlove drugih članova (izvoz je praksin, pravi ga vlasnik); jedan izvoz u isto vreme; link iz mejla traži i prijavu vlasnika, a gost posle prijave dolazi nazad na link; trajno brisanje klijenta briše i ranije izvoze prakse (sadrže ga); anonimna uplata se ne menja, samo uklanja, i na strani Payments je „Deleted client“; dok praksa čeka brisanje zatvorena je (403 sa kodom, osim prijave, izvoza i otkazivanja), podsetnici i jutarnji mejl se ne šalju; nalog se briše sa praksom samo ako ne pripada drugoj praksi; audit zapisi obrisane prakse i naloga ostaju do svog roka bez veze sa njima; pravila čuvanja rade pre backup-a (01:30, backup 02:00); backup nosi `sessions` i keš samo kao strukturu (restore nikoga ne prijavljuje); istekli unosi keša se brišu svake noći (mogu sadržati odgovor sa imenom klijenta).

## Faza 8c1 — admin operatera i Feedback (8. 10. 2026)

Odluke korisnika na početku 8c (sve preporuke): 8c u dva dela (8c1 admin + Feedback, 8c2 pravne strane, performanse, Linux `swetest` u CI-ju); admin je red u `users` sa oznakom, bez prakse, ista prijava, 2FA i reset lozinke; admin sesija 30 minuta bez aktivnosti, pomoć nalogu traži ponovnu lozinku; Feedback = kategorija, tekst, ekran, pregledač i verzija, bez snimka ekrana, mejl operateru bez teksta. Izmene:

- 02: „Admin (operater) — Faza 8c1, implementirano“; „Nedavna bezbednosna aktivnost“ skinuta sa strane astrologa.
- 04: status 8c1.
- 05: `users.is_admin`, `suspended_at`, `suspension_reason`; tabela `feedback`; događaji admina u audit log-u.
- 06: admin operatera u bezbednosti; audit log čita samo admin.

Odluke donete usput: admin u istoj Vue aplikaciji i istom okviru, sa svojim menijem, oznakom „Operator“ i trakom u boji upozorenja; `/me` jedina ruta koja propušta nalog bez prakse; admin nalog se pravi samo komandom koja šalje link za lozinku (lozinka nikad kroz terminal); posle prijave bez 2FA otvara se samo admin → Security; razlog akcije operatera je jedini slobodan tekst u audit log-u (i ide astrologu mejlom); audit log naloga prikazuje i ono što je operater uradio tom nalogu; suspendovan nalog se odbija tek posle ispravne lozinke (bez otkrivanja naloga bez lozinke) i beleži kao neuspela prijava; neuspeli poslovi samo po vrsti i klasi izuzetka; pozivi iz admina prikazuju link jednom; ekran u povratnoj informaciji je obrazac bez id-jeva; povratna informacija odlazi sa nalogom autora; operater ne menja druge admin naloge iz admina; pregledi admina se beleže i kada samo lista (ekran i nazivi filtera).

## Faza 8c2 — pravni dokumenti, performanse, Linux `swetest` (9. 10. 2026)

Odluke korisnika na početku 8c2 (sve preporuke): nacrte Terms, DPA i Privacy Policy piše razvoj na engleskom, pregleda ih pravnik; prihvatanje pri registraciji sa verzijom, nova verzija uslova se ponovo prihvata; performanse se mere na praksi od 2.000 klijenata; Linux `swetest` iz zvaničnog izvornog repozitorijuma na fiksiranom commit-u, preuzima ga CI; novi ugovor o licenci pročitati i uporediti. Izmene:

- 02: „Pravni dokumenti i prihvatanje — Faza 8c2, implementirano“.
- 04: status 8c2.
- 05: tabela `legal_acceptances`, događaj `legal_accepted`, sesija baze u UTC-u.
- 06: licencna usaglašenost (izmenjen ugovor), sesija baze u UTC-u u „Vremenskim zonama“, prolaz performansi sa merenjima, pravni dokumenti u „Pravnoj pripremi“.
- 11: uslovi licence iz izdanja septembar 2026 (6 godina, tačka 3, tačka 9 imenom), izvori bez adrese repozitorijuma, „Stanje posle Faze 8c2“ (Linux build i merenje).

Odluke donete usput: verzija dokumenta je datum u nazivu fajla, tekstovi su u repou (ne u bazi), važeća je najnovija; HTML iz Markdown-a sa uklonjenim sirovim HTML-om; praksu zatvara isti skup ruta kao zakazano brisanje (test to čuva); privacy se „vidi“, ne prihvata; operater ne prihvata ništa; zapis o prihvatanju se briše sa nalogom (pitanje za pravnika); adresa izvornog repozitorijuma biblioteke je GitHub secret `SWISSEPH_SOURCE` jer sadrži ime autora (tačka 9), a link je skinut i iz README-a; preuzimaju se samo potrebni fajlovi (~3,8 MB), commit proverava git, efemeride SHA-256 iz lokalnih kopija; `preventLazyLoading` u produkciji samo piše u log; sesija baze u UTC-u (nađeno pri seed-u: upis u satu prelaska na letnje vreme padao je na lokalnom serveru); dodatni indeksi nisu uvedeni jer nisu doneli merljivu razliku.

## Klijentski portal pre bete (9. 10. 2026)

Odluka korisnika: beta (8d, 8e) za sada čeka; prvo klijentski portal, pa PWA za klijente. Na pitanja iz pripreme izabrane su sve preporuke: portal na `portal.astrolabe.online` (poseban origin, svoj kolačić i tabela sesija), prijava linkom i šestocifrenim kodom na mejl (Google kasnije), zakazivanje pre PWA, brend prakse u portalu = prikazno ime, logo i jedna boja. Izmene:

- 12: nov dokument — plan portala i PWA (9a, 9b, 9c), model podataka, tokovi, bezbednost, šta priprema korisnik, kriterijumi prihvatanja.
- 04: Faza 8 prekinuta posle 8c2; u Fazi 9 portal i PWA idu prvi.
- 05: pokazivač na model portala u dokumentu 12.
- 09: portal po dokumentu 12; od brendinga u 9a samo ime, logo i jedna boja.
- 10: portal booking u 9b.

Odluke u planu (bez posebnog pitanja): portal na engleskom; poziv važi 7 dana, link i kod 15 minuta, 5 pokušaja koda; prihvatanje poziva i prijava preko linka traže dugme (POST), da mejl skeneri ne troše linkove; sesija portala 30 dana bez aktivnosti; arhiviran klijent ne može u portal te prakse dok se ne vrati; jedan nalog portala sa više praksi uz izbor prakse; service worker bez paketa i bez keširanja API-ja i HTML-a; push samo opštim tekstom i samo uz uključivanje.

## Faza 9a — klijentski portal: pristup i pregled (9. 10. 2026)

Korisnik: „Kreni sa Fazom 9a“ — sve odluke iz plana (dokument 12) važe; beta i dalje čeka. Izmene:

- 02: „`shared_with_client`“ — vidi i klijent u portalu; nova sekcija „Klijentski portal — Faza 9a, implementirano“ (strana astrologa i portal).
- 04: status 9a; sledi 9b.
- 05: „Klijentski portal (Faza 9a, implementirano)“ — `portal_users`, `portal_access`, `portal_invitations`, `portal_login_tokens`, `portal_sessions`, izmene `workspaces`, `audit_logs`, `activity_events`, izvoz.
- 06: portal u „Bezbednosti i privatnosti“ (poseban host, sesija, tokeni, ograničenja, izolacija, logo) i u „Pravnoj pripremi“ (pitanja za pravnika, čuvanje).
- 09: Branding iz 9a urađen (ime, logo, jedna boja sa proverom kontrasta).
- 12: status i „Stanje posle 9a“ (kako je napravljeno, 13 odluka donetih usput, šta je provereno).

Odluke donete usput (detalji u dokumentu 12): tokeni posle `#` i POST na dugme; kod kao HMAC, nov zahtev poništava stari, ista poruka i vreme za svaku adresu; mejl za prijavu samo adresi sa praksom koja se otvara; dodati `portal_invitations.revoked_at`, `portal_access.last_seen_at` i `shared_seen_at`, događaj `portal_profile_updated`; telefon iz portala ide na zapis klijenta uz stavku na vremenskoj liniji; ponovni poziv posle opoziva = nova veza; svetle boje zadržavaju boju uz tamni tekst na dugmetu; logo kroz potpisan link; portal ima svoj fajl prevoda; admin vidi samo broj naloga portala.

## Faza 9b — klijentski portal: zakazivanje (15. 10. 2026)

Korisnik: „Kreni sa Fazom 9b — zakazivanje u klijentskom portalu.“ — podrazumevane vrednosti iz dokumenta 12 važe; odgovori: (1) podsetnik klijentu mejlom 24 h pre termina — da, podrazumevano uključen, klijent ga isključuje u Profile; (2) astrolog dobija mejl o svakoj rezervaciji, pomeranju i otkazivanju iz portala — da, nova kategorija u Settings → Notifications, uključena, uz tihe sate; (3) klijent pri zakazivanju vidi cenu usluge — da, samo informativno, bez plaćanja; beta i dalje čeka. Izmene:

- 02: „Usluge“ — „Bookable in the client portal“; „Kalendar“ — upućivanje na 9b, „Posle MVP-a“: radno vreme, sprečavanje duplih termina (za portal) i klijentsko pomeranje i otkazivanje urađeni; „Obaveštenja“ — mejlovi klijentima i „New portal booking“; nova sekcija „Klijentski portal — zakazivanje (Faza 9b), implementirano“ (strana astrologa, portal, obaveštenja).
- 04: status 9b; sledi 9c.
- 05: „Klijentski portal — zakazivanje (Faza 9b, implementirano)“ — `availability_rules`, `availability_exceptions`, `booking_policies` (sa podrazumevanim vrednostima), izmene `services`, `appointments` (status `requested`, nove kolone), `portal_users`, `users.notification_preferences`, `audit_logs`, `activity_events`, izvoz.
- 06: zakazivanje u „Bezbednosti i privatnosti“ (bez preklapanja, zaključavanje i ponovna provera, 409 sa novim vremenima, `Idempotency-Key`, ograničenja, izolacija, opšti mejlovi), DST testovi u „Vremenskim zonama“, podsetnik klijentu u „Pouzdanosti“, pitanja za pravnika i čuvanje u „Pravnoj pripremi“.
- 09: Faza 9b urađena; Settings dobija Availability i Booking; „New portal booking“ urađen (uključen); zakazivanje, pomeranje i otkazivanje u „Dozvoljenim funkcijama“ urađeni.
- 10: status 9b (izbor astrologa ostaje za kasnije); strogo pravilo za portal u „Konfliktima“ urađeno; „Notifikacije“ — mejlovi obema stranama i podsetnik klijentu; P2 lista urađena.
- 12: status, „Odluke za 9b“ i „Stanje posle 9b“ (kako je napravljeno; 27 odluka donetih usput, od toga 10 iz pregleda koda; šta je provereno; šta ostaje).

Odluke donete usput (detalji u dokumentu 12): rezervacije idu vlasniku prakse; radno vreme kao vreme na satu u zoni unosa („24:00“ za ponoć), odsustva u UTC-u; mreža početaka od početka svakog dela radnog vremena; buffer kao „posle“ + „pre“ i oko termina koje je upisao astrolog; dodatno vreme važi i preko odsustva; zahtev zauzima vreme i samo se potvrđuje ili odbija (ni konsultacija iz njega); pomeranje zadržava status, trajanje i zonu, isto vreme ne radi ništa; „Not in the portal“ isključuje izmene klijenta; termin iz portala čuva zonu klijenta; podsetnik klijentu i za termine koje je upisao astrolog, komanda „uzima“ i redove bez primaoca; mejl klijentu o izmeni prakse samo uz „Email the client“, bez internog razloga; mejl astrologu čeka kraj tihih sati; `Idempotency-Key` na sve tri POST rute portala, 10 izmena na 10 minuta i najviše 10 otvorenih termina po klijentu; suspendovan vlasnik zatvara zakazivanje; mejlovi astrologu bez imena i poruke klijenta; izmene pravila u audit-u kao `booking.*`, radno vreme ne; izvoz `availability.json`; otkazivanje i pomeranje iz kalendara zaključavaju red termina.

## Faza 9c — PWA za klijente (15. 10. 2026)

Korisnik: „Kreni sa Fazom 9c — PWA za klijente.“ — podrazumevane vrednosti iz dokumenta 12 važe; odobreno preuzimanje paketa `minishlink/web-push` (MIT); beta i dalje čeka. Izmene:

- 02: „Obaveštenja“ — klijentima i web push po izboru; „Profile“ u sekciji 9b — podsetnik u kartici Notifications; nova sekcija „Klijentski portal — PWA (Faza 9c), implementirano“ (instalacija, offline, nova verzija, obaveštenja, tekst u kalendaru astrologa).
- 04: status 9c; plan dokumenta 12 završen.
- 05: „PWA za klijente — web push (Faza 9c, implementirano)“ — `portal_push_subscriptions`, `portal_users.notification_channel`, audit događaji.
- 06: PWA i push u „Bezbednosti i privatnosti“ (keš samo statičnih fajlova, push po izboru vezan za sesiju, opšti tekst, šifrovanje, lista push servisa protiv SSRF-a, adresa pretplate van logova), push u „Pouzdanosti“, pitanja za pravnika i čuvanje u „Pravnoj pripremi“.
- 09: Faza 9c urađena (instalabilna ikonica SaaS-a, Profile → Notifications i App, tekst u kalendaru).
- 10: „Mobilni i PWA prikaz“ — PWA za klijente urađena (kriterijum 9), push klijentu, „Let the client know …“.
- 12: status, „Šta korisnik priprema“ (odobrenje dato, VAPID na produkciji), „Stanje posle 9c“ (kako je napravljeno; 18 odluka donetih usput; pregled koda; šta je provereno; šta ostaje).

Odluke donete usput (detalji u dokumentu 12): push po uređaju posle prijave, vezan za sesiju portala; kanal mejl / push / oba, prvi uređaj menja mejl u oba, push bez uređaja ili bez isporuke ide mejlom, kanali po stanju u trenutku slanja u red; push za sve događaje iz 9b, opšti naslovi, „Today“ / „Tomorrow“ samo dok ne može da zastari, bez imena prakse; `renotify` za isti termin; samo HTTPS adrese poznatih push servisa; 404 / 410 briše pretplatu, 5 s po zahtevu i 40 s po obaveštenju; najviše 10 uređaja, ponovna prijava zadržava push, druga osoba ga gasi; opoziv gasi push samo bez druge aktivne veze; pretplata nepoznata portalu ili sa starim ključem se ukida u pregledaču; service worker samo u produkciji na bezbednom origin-u; AstroLabe kao instalabilna aplikacija; „Let the client know …“ u kalendaru; `portal:push-keys`; lokalno `OPENSSL_CONF` na Windows-u.

## Plan 8d — produkcija, odluke o hostingu (4. 11. 2026)

Hosting i produkcija se od 4. 11. 2026 vode u posebnoj sesiji, odvojeno od funkcionalnosti. Korisnik je izabrao sve preporuke: korake na serveru radi Claude preko SSH-a (poseban ed25519 ključ, tajne nikad u chatu, na kraju bez prijave kao `root`, Claudov ključ samo na korisniku `deploy` bez `sudo`-a); Hetzner Storage Box BX11 odmah za kopiju šifrovanih backup-a (`rsync`, istih 14 noći); UptimeRobot Free kao spoljni monitor na `/api/v1/health`; skripte i konfiguracija u repou (`deploy/`) sa proverom u CI-ju pre nego što server postoji. Server, DNS i adrese (pošiljalac, operater, admin nalog, Let's Encrypt) još nisu spremni — korisnik javlja. Izmene:

- 06: „Pouzdanost“ — worker kao systemd jedinica (umesto „systemd ili Supervisor“); u 8b delu kopija van servera na Storage Box (ogledalo 14 noći, zaštita od praznog ogledala, stavka `backup_offsite` u `/api/v1/health`) i probni restore pre bete; „Posmatranje sistema“ — UptimeRobot kao spoljni monitor.

Van specifikacije: `docs/deployment.md` (odluke, šta korisnik priprema, koraci `deploy/provision.sh`, `.env`, redosled, backup), `docs/STATUS.md` („Plan 8d“), `deploy/` (nov folder), CI posao „Deploy scripts“.

## Bez zatvorene bete — otvorena registracija i trial (13. 11. 2026)

Korisnik je odustao od zatvorene bete: pozivi i beta se uklanjaju, aplikacija se pušta odmah. Odluke (sve preporuke prihvaćene): **nema besplatnog paketa**; trial od **14 dana bez kartice**, ograničen — najviše **5 klijenata**, **30 proračuna dnevno** (samo pokretanje engine-a), bez snimka karte na konsultaciji i bez poziva klijenata u portal, sve ostalo radi; posle triala bez paketa praksa je **samo za čitanje** (pregled, izvoz, brisanje), podaci se ne brišu. Pozivi ostaju kao lični poziv iz admina, ali nisu uslov. Izmene:

- 07: nova sekcija „Trial“; „Kada se ovo implementira“ — naplata sa trialom pre puštanja (ranije posle bete); prodajni model bez kartice; status `trialing` sa ograničenjima; otvorena provera o kartici zatvorena.
- 04: Faza 8 — 8e (testeri) otpada; Faza 9 — naplata sa trialom pre puštanja.
- 02: „Registracija i bezbednost naloga“ — otvorena registracija podrazumevana, 5 naloga na sat po IP adresi, poziv opcion; režim samo uz poziv ostaje za server koji još nije otvoren.
- 05: `registration_invitations` obavezan samo u režimu `invite`.
- 06: registracija otvorena uz ograničenje po IP adresi; „pre bete“ → „pre puštanja“.

Van specifikacije: aplikacija (podrazumevano `REGISTRATION_MODE=open`, tekstovi bez „closed beta“, nova verzija Terms i Privacy Policy — nacrti), `docs/deployment.md` (sekcija „Puštanje“, `invite` na serveru do puštanja), `docs/legal-review.md` (pitanja o trialu), prezentacioni sajt (umesto prijave za betu — trial).

## Ikonice na dugmadima (18. 11. 2026)

Korisnik: „za sve buttone dodaj odgovarajuće ikonice“; izabrao Lucide i obuhvat „sva dugmad + levi meni“ (preporuke). Prototip nije imao ikonice na dugmadima, a levi meni je koristio Unicode znake (◈ ◉ ☉ ▦).

- 03: Frontend — ikonice Lucide (`@lucide/vue`, ISC), jedan spisak značenja u `resources/js/lib/icons.js`.

Van specifikacije: sva dugmad u aplikaciji, adminu i portalu (oko 250) dobijaju ikonicu ispred teksta („+ “ ispred naziva otpada); dugmad samo sa znakom (✕, ‹ ›, ☰, ☾/☀) i traka alatki editora prelaze na ikonice uz postojeći `aria-label`; levi meni, meni naloga, podmeni podešavanja i navigacija portala imaju ikonice — na telefonu je navigacija portala pet jednakih kartica sa ikonicom iznad naziva. Bez ikonice ostaju izbori koji nisu radnja: segmentni prekidači (Day / Week / Month, filteri vremenske linije), tabovi, tekstualni linkovi, termini u kalendaru, ponuđena vremena za zakazivanje i izbor prakse u portalu. Vitest proverava da svako dugme sa klasom `.btn` ima ikonicu i da sva imena postoje u spisku.

## Profil klijenta i tooltip na dugmadima (18. 11. 2026)

Korisnik: u liniji sa naslovom profila klijenta samo dva dugmeta, bez „New“ u natpisu, a izmena, arhiviranje i brisanje na kraj desne kolone (bez običnog linka uz dugmad); zatim tooltip za dugmad („Consultation“ → „Add new consultation“) — izabrao sopstveni tooltip u stilu aplikacije, a obuhvat „važi za sve buttone“.

- 03: Frontend — tooltip na svakom dugmetu, direktiva `v-tip`, tekstovi pod `tips.*`.

Van specifikacije: zaglavlje profila klijenta — „Appointment“ i „Consultation“; kartica „Manage client“ na kraju desne kolone taba Overview (Edit profile, Archive / Restore, odvojeno Delete permanently). Tooltip ima oko 250 dugmadi u aplikaciji, adminu i portalu (i dugmad samo sa ikonicom, traka editora, meni naloga, kartice usluga u portalu); bez tooltip-a ostaju ponuđena vremena u portalu i izbori koji nisu radnja (segmentni prekidači, tabovi, linkovi). Vitest proverava da svako dugme ima tooltip i da tekst postoji.

Isti dan, korisnik: „cancel button uvek ide skroz levo a ostali buttoni desno … važi za sve forme“. U svim formama i potvrdama dugme koje odustaje (Cancel, „Keep it“, „Keep the request“) stoji prvo i skroz levo, ostala dugmad desno sa glavnom radnjom poslednjom (npr. usluga: Cancel … Delete service, Save service); dvostepeno uključivanje 2FA dobija polje iznad i dugmad ispod. „Cancel appointment“ i „Cancel the deletion“ su radnje i ne menjaju mesto. Bez izmene specifikacije.

Isti dan, strana konsultacije (korisnik: desna kolona predugačka, „elementi kao da vise“; izabrao predlog „karta + naplata + tabovi“): desno ostaju „Attached chart“ i „Billing“, a ispod su tabovi **Notes · Files & links · Follow-ups** sa brojem (otvoreni follow-up-i), jedna lista u isto vreme, izbor u adresi (`?panel=`); link ka fajlu na konsultaciji otvara tab „Files & links“; promena samo taba više ne vraća stranu na vrh i ne pita za nesačuvane izmene. Dugme „New consultation“ → „Consultation“ (na tabu profila klijenta i na strani Consultations); dugme u zaglavlju kartice više ne dobija sivu boju linka (izgledalo je ugašeno dok se ne pređe mišem). Bez izmene specifikacije.

Isti dan, odmah zatim (korisnik: beleške, fajlovi i follow-up su i dalje nisko; predložio tabove kao na profilu klijenta; karta desno — preporuka prihvaćena): strana konsultacije ima tabove preko cele širine **Details · Notes · Files & links · Follow-ups · Billing** (`?tab=`), sadržaj izabranog taba levo, a desno samo priložena karta. Details je cela forma sa „Save changes“ u zaglavlju; nesačuvane izmene pale tačkicu na tabu Details; Billing pokazuje stanje naplate; pre prvog čuvanja otvara se samo Details. Prethodni `?panel=` linkovi i dalje rade. Na priloženoj karti aspekti i kuspide su harmonika koja klizi; znak i naziv aspekta se ne lome. Iznad naslova konsultacije putanja **Clients › klijent › Consultations** (poslednji deo otvara tab Consultations tog klijenta), da se sa konsultacije jednim klikom vrati na listu konsultacija klijenta. Bez izmene specifikacije.

Isti dan, korisnik: „delete button mora da se skloni … svako brisanje mora da bude označeno crvenom“. „Delete consultation“ je iz zaglavlja premešten desno, ispod karte, crven, sa redom objašnjenja, a „Save changes“ je samo ispod forme (korisnik, odmah posle); sva dugmad koja brišu ili uklanjaju sačuvane podatke su crvena — okvir za zapis koji se gleda (konsultacija, povezana osoba, usluga, klijent, praksa), crven tekst za stavku u listi (beleška, zadatak, fajl, uplata, izuzetak u rasporedu, „Remove snapshot“, uklanjanje povezane osobe). Bez izmene specifikacije.

Isti dan, usluge (korisnik: „Add i edit moraju da imaju svoje stranice … ako je na laptopu i klikne edit dole na listi neće videti šta se iznad dogodilo“): dodavanje i izmena usluge su na svojim stranicama (`/services/new`, `/services/{id}/edit`); lista je samo lista, a klik na red ili „Edit“ otvara stranicu usluge; posle čuvanja ili brisanja povratak na listu; brisanje je posebna kartica ispod forme (crveno, sa objašnjenjem), a za uslugu u upotrebi umesto njega stoji napomena. Povezana osoba: „Edit profile“, „Make a client“ i „Delete person“ u kartici „Manage person“ na kraju desne kolone. Bez izmene specifikacije.

Isti dan, portal (korisnik: „za install app mora da stoji posebno ikonica za android i iOS sa objašnjenjem za iOS … na više mesta na klijentskom delu“): instalacija portala je ista traka svuda gde se nudi (Home, Profile → App, obaveštenje o push-u na iPhone-u) — „Install app“ (prozor pregledača ako postoji, inače uputstvo za ovaj uređaj), pa dugmad Android i iOS koja otvaraju korake (Android: Chrome meni → Install app; iOS: Safari → Share → Add to Home Screen → Add, uz napomenu o obaveštenjima); Home nudi instalaciju i na Android telefonu. Odmah zatim (korisnik: „nema zbog čega da instalira app na računar“): instalacija se nudi samo na telefonu — na računaru nema „Install app“ ni kartice na Home, a Profile → App samo kaže da se portal instalira na telefonu i nudi korake za Android i iOS. Bez izmene specifikacije.

## Zakazivanje u portalu — pomeranje kao zahtev (18. 11. 2026)

Korisnik: „uradio sam reschedule ali je odmah prikazao confirmed, ne čeka se da astrolog odobri?“ — po odluci 6 iz 9b klijentovo pomeranje je zadržavalo status. Izabrao „Pomeranje kao zahtev“ (preporuka): stari termin važi dok astrolog ne prihvati novi, novo vreme je zadržano i označeno „Move requested“ (kalendar, kartica na dashboardu, mejl); Confirm premešta termin, Decline ga ostavlja i klijent dobija poruku; bez ručne potvrde pomeranje je odmah, kao i ranije.

- 12: Pravila 9b — „Pomeranje kao zahtev“; odluka 6 izmenjena; mejlovi, audit, push naslovi; opis izvedbe na kraju dela 9b.
- 02: Kalendar, Dashboard, vremenska linija, portal (Upcoming) i obaveštenja — zahtev za pomeranje.
- 05: `appointments.proposed_starts_at`, `proposed_ends_at`, `proposed_at`.

Odmah zatim (korisnik: „dodaj isprekidan blok za traženo vreme“): u danu, nedelji i mesecu traženo vreme je isprekidan blok „Asked for“, a termin ostaje pun na svom mestu (ranije je i sam bio isprekidan). Izmenjeni 02 i 12.

Isti dan, detalj termina u kalendaru (korisnik: dugmad „sa različitim funkcijama … izmešana“, „grupiši buttone“; predlog prihvaćen): dugmad su u grupama sa malim naslovom — **Consultation** (Record / Open the consultation), **Appointment** (Edit, Record deposit), **Client's chart** (Show chart, Transits for this date), **Status** (Mark as held, Mark as no-show, odnosno Schedule again) — a „Cancel appointment“ je poslednji, ispod linije. Forma za avans, karta i forma za otkazivanje otvaraju se ispod svoje grupe. Bez izmene specifikacije.

Isti dan, portal Home (korisnik: „Shared with you 0“ na Home, a u Shared ima stavki — broj je bio samo novo od prethodne posete): kartica „Shared with you“ pokazuje ukupan broj deljenih stavki, a „N new since your last visit“ samo kada ima novih; bez ičega podeljenog kaže to rečima.

- 02: Portal → Home — ukupan broj deljenih i oznaka novih.

Van specifikacije, isti dan (portal, korisnik): ispod datuma „15 free slots“ umesto „15 times“; dani kao slajder sa strelicama gore desno (umesto „Change time zone“); koraci zakazivanja su klikabilni (link „Change service“ otpada); red „Practice's time“ na potvrdi kada se sat klijenta i prakse razlikuju; zelena oznaka „Confirmed“ za potvrđen termin koji predstoji; „Reschedule“ i „Cancel“ desno na kartici termina.

## Obaveštenja: kanal po obaveštenju i zvonce (18. 11. 2026)

Korisnik: „svako i praksa i klijent moraju da imaju opciju otkazivanja notifikacija … Za praksu treba izlistati notifikacije i omogućiti odabir kanala komunikacije po svakoj notifikaciji. Za registraciju, poziv i sl. gde mora mail … nema opciju da ih isključi. Hajde prvo od prakse.“ Izabrao kanale „mejl + u aplikaciji“ (preporuka) i obavezna obaveštenja „nalog i bezbednost“.

- 02: Settings → Notifications kao tabela kanala po obaveštenju; zvonce u zaglavlju.
- 05: `users.notification_preferences.channels`; nova tabela `app_notifications`.
- 09: odluka o kanalima i obaveznim obaveštenjima.

Odmah zatim, klijent (korisnik: „može, kreni tako“ — i potvrde sopstvenih koraka mogu da se isključe): Portal → Profile → Notifications ima isti oblik — Email i Notification (push) po obaveštenju, u grupama *What you did*, *From the practice*, *Reminders*, i zaključano *Always by email* (poziv, kodovi za prijavu). Push bez uređaja i dalje stiže mejlom.

- 02, 12: Portal → Profile → Notifications po obaveštenju.
- 05: `portal_users.notification_preferences`.

## Portal: plutajuća traka za instalaciju (18. 11. 2026)

Korisnik (uz sliku): „Profile \ App treba da se skloni i da dodaš floating bar kao na primeru. Android ikonica će odmah instalirati PWA, a klik na iOS prikazuje uputstvo … floating je vidljiv na celoj app na tel za klijenta.“

- 02, 12: Instalacija — plutajuća traka na svakoj strani portala na telefonu; Profile → App i ponuda na Home uklonjeni.

## Admin: tekstovi i izgled obaveštenja (19. 11. 2026)

Korisnik: „vezano za notifikacije mislim da nam je potrebna i administracija za izgled i sadržaj poruka … za mail notifikacije, opciju za kreiranje headera i footera poruke i redom sve poruke sa sadržajem … za push poruke, isto“. Odluke: zaglavlje mejla klijentu = praksa, rezervno AstroLabe; zvonce ne dirati sada; praksa nema pravo izmene.

- 02: Admin (operater) → Notifications; izgled mejlova (zaglavlje prakse, link ka podešavanjima obaveštenja).
- 05: tabela `message_texts`.
- 09: odluka i odluke korisnika.

## Naplata — paketi, trial i pretplata (2. 12. 2026)

U posebnoj sesiji „Payment“ korisnik je odabrao da se rešava naplata pretplate AstroLabe-a od astrologa; plaćanje klijenata praksama (online avans, plaćanje u portalu) ostaje za kasnije. Pitanja su išla u četiri runde, a korisnik je prihvatio sve preporuke osim mesta kupovine.

- **Paketi:** razdvaja ih klijentski portal. Solo ima svu astrologiju (karta, svi sistemi kuća, orbi, tranziti, kalendar neba, sinastrija) i celu praksu, bez ograničenja broja klijenata. Professional dodaje portal (pozivi, deljenje, zakazivanje, PWA i push), brendiranje, a kasnije i PDF karte i javnu booking stranu. **Studio se ne prodaje** dok ne postoje timovi. Raniji predlog (tranziti, orbi i sistemi kuća samo u Professional paketu) je napušten.
- **Trial:** arhivirani klijenti se broje u 5; kartica tranzita na dashboardu ne troši 30 proračuna; dan je kalendarski dan astrologa. Praksa bez paketa je samo za čitanje 90 dana, zatim brisanje kao u 8b (30 dana). Mejlovi idu 3 dana pre kraja triala, na dan isteka i 14 i 3 dana pre zakazivanja brisanja („Always by email“). U praksi samo za čitanje staje sve osim mejlova o nalogu: portal je zatvoren, a pristup klijenata pauziran. Operater produžava trial za 7 ili 14 dana.
- **Pretplata:** obnova je automatska. Posle neuspele naplate ostaje 14 dana punog pristupa. Otkazana pretplata radi do kraja perioda, pa sledi isto što i posle triala. Garancije povraćaja nema, a pun refund znači samo čitanje. Professional → Solo pauzira portal; zakazani termini ostaju.
- **Kupovina** (korisnik: „paketi se predstave na sajtu astrolabe.online i da se odande vrši plaćanje … billing deo u setting i da tu prati svoje uplate i da ima opciju da plati što otvara Freemius … prozor za odabrani paket“): na sajtu, uz vezu sa praksom po potvrđenoj adresi vlasnika, a kada adresa nije ista, vlasnik preuzima kupovinu (provera preko Freemius API-ja). U aplikaciji je to Settings → Billing: paket i status, brojači triala, uplate sa računima, izbor paketa kroz Freemius checkout i Customer Portal. Cene su u EUR bez PDV-a; Freemius dodaje PDV.

Izmene:

- 07: izmena 2. 12. 2026 u zaglavlju; prodajni model (obnova, dva paketa, PDV, bez garancije); Trial — odgovori na otvorena pitanja; paketi sa kolonom „Prodaje se“; nova tabela „Raspored funkcija po paketima“ umesto ranijeg predloga; Studio; „Tok kupovine“ (sajt i aplikacija, preuzimanje kupovine); nova sekcija „Settings → Billing“; statusi i pravila (refund, veći i manji paket); otvorene provere 4–6; koraci pre lansiranja (planovi, sajt).
- 02: nova sekcija „Pretplata i trial“; admin — produženje triala; portal se zatvara u praksi bez paketa Professional.
- 04: Faza 9 — izmena 2. 12. 2026.
- 06: čuvanje prakse bez paketa (90 + 30 dana).
- 09: Billing; Branding, Availability i Booking su deo paketa Professional.
- 12: portal je deo paketa Professional.

Isti dan, dopuna (korisnik: „kupovina paketa ide sa sajta. Međutim ako se astrolog već registrovao i koristi trial, trebalo bi negde na vidnom mestu postaviti uvek dostupan button … koji ga vodi na billing sekciju … Sa sajta je samo opcija ako želi odmah da kupi“). Izabrao je sve preporuke: dugme **„Upgrade“** desno u gornjoj traci, u trialu sa preostalim danima („Upgrade · 9 days left“). Vlasnik ga vidi dok ima šta da kupi (trial, samo za čitanje, neuspela naplata, Solo), a u paketu Professional ga nema. Izmenjeni 07 (zaglavlje, „Tok kupovine“, „Settings → Billing“) i 02 („Pretplata i trial“).

Isti dan, Freemius (korisnik: „da li možeš da mi pomogneš oko kreiranja paketa na Freemius?“): u nalogu korisnika napravljeni su nova prodavnica AstroLabe, proizvod tipa SaaS i planovi Solo i Professional u EUR, bez triala i sa „No refunds“. Uočene su dve razlike u odnosu na ovaj dokument: isplate idu na PayPal, mesečno, a Freemius prikazuje proviziju od 7%. Izmenjen je 07 (nova sekcija „Stanje u Freemius-u“, koraci 1, 3 i 4 pre lansiranja). Zatim (korisnik: „isplate ostaju na PayPal, proveri proviziju kod Freemius-a“): isplate su na PayPal-u, pa su usklađene sekcije o isplatama u 07. Provizija za AstroLabe je 4,7%: strana Earnings je, kad je nalog dobio SaaS proizvod, prikazala „4.7% for SaaS and Apps, 7.0% for all others“. Novi javni cenovnik (3,8% + 0,50 USD) zapisan je radi poređenja.

Van specifikacije: `docs/legal-review.md` (pitanje 25 sa odlukom, nova pitanja 28 i 29), STATUS. Dokument 05 (projekcija pretplate, kupovine koje čekaju preuzimanje, brojač proračuna) menja se pri implementaciji. Prezentacioni sajt (dugmad za kupovinu, bez Studio paketa, „+ VAT where applicable“) menja se sa implementacijom.

## B1 — trial i paketi u aplikaciji (2. 12. 2026)

Korisnik: „kreni sa implementacijom naplate“. Izabrao je redosled B1 → B2 → B3 i novu Freemius integraciju (preporuke). Ekrane je video pre commita („ok, commituj“). U aplikaciji su napravljeni:

- trial sa ograničenjima;
- paketi i zatvaranje portala bez paketa Professional;
- praksa samo za čitanje;
- dugme „Upgrade“, baneri i Settings → Plan & billing bez plaćanja;
- mejlovi i zakazivanje brisanja posle 90 dana;
- „Extend trial“ u adminu.

Odluke razvoja su u dokumentu 07, „Stanje posle B1“.

- 07: nova sekcija „Stanje posle B1“.
- 02: „Pretplata i trial“ — šta je implementirano.
- 05: kolone pretplate na `workspaces`, tabela `workspace_calculation_days`.
- 06: samo za čitanje i rok čuvanja brojača.
- 09: Billing je „Plan & billing“.

## B2 — Freemius u aplikaciji (2. 12. 2026)

Korisnik je ključeve proizvoda upisao u `.env` sam („upisano u ENV“) i pitao da li su to sandbox ključevi, jer u podešavanjima ne vidi sandbox opciju. Provereno je u Freemius nalogu i dokumentaciji: posebnih sandbox ključeva nema, a probni režim je token u checkout-u.

Integracija je napisana nova, bez Freemius paketa. Pre commita korisnik je odobrio:
- probnu kupovinu u sandbox-u („Da, uradi probnu kupovinu“), uz privremeno isključeno Avast HTTPS skeniranje;
- ekrane („ok, commituj“).

Šta je urađeno i odluke razvoja: dokument 07, „Stanje posle B2“.

- 07: nova sekcija „Stanje posle B2“ (pravila iz licence, webhook, kupovina sa sajta, podešavanja u Freemius-u pre puštanja).
- 02: „Pretplata i trial“ — šta je implementirano u B2.
- 05: Freemius kolone na `workspaces`, tabele `freemius_purchases`, `freemius_events`, `subscription_payments`.
- 06: webhook, ključevi, bezbednosna zaglavlja.
- 09: Billing (B2).

## B3 — sajt: kupovina na sajtu (2. 12. 2026)

Korisnik: „ok, kreni sa B3“. Ekrane je video pre commita („ok, commituj“). Na sajtu su sada:
- samo Solo i Professional, sa dugmadima za Freemius hostovani checkout;
- Studio u nacrtu;
- „+ VAT where applicable“, automatska obnova i otkazivanje;
- novi FAQ o kraju triala i o portalu.

Repo `astrolabe-website`, commit `28e2a68`.

- 07: nova sekcija „Stanje posle B3“.

## Domen: astrolabepractice.com (2. 12. 2026)

Domen `astrolabe.online` nije bio slobodan po razumnoj ceni (oko 1.400 USD). Korisnik je kupio **`astrolabepractice.com`** kod Namecheap-a, na sebe kao fizičko lice, sa uključenim Domain Privacy i automatskom obnovom.

Nove adrese:
- `astrolabepractice.com` — sajt;
- `app.astrolabepractice.com` — aplikacija;
- `portal.astrolabepractice.com` — klijentski portal;
- adrese mejlova `@astrolabepractice.com`.

Lokalne razvojne adrese (`dev.lcl.astrolabe.online` i portal) i imena foldera ostaju ista. Raniji zapisi u ovom changelog-u zadržavaju adresu sa kojom su pisani.

- 02, 07, 09, 12: produkcione adrese.
- Van specifikacije: `docs/deployment.md`, `deploy/` (podrazumevani hostovi, šablon `.env`), `.env.example`, `config/portal.php`, CORS komentar, STATUS, `docs/legal-review.md`, CLAUDE.md, tekst na strani za preuzimanje kupovine, testovi.
- Sajt: podrazumevana adresa aplikacije i kontakt mejl, Theme URI, README-ovi i prototip.
- U Freemius-u: URL prodavnice.

## Pružalac je fizičko lice; pravni tekstovi na sajtu (2. 12. 2026)

Korisnik: „aplikacija će biti vezana za mene kao fizičko lice“ — Terms, DPA i Privacy Policy su napisani iznova (verzije `2026-12-02`, nacrti): pružalac je **Davor Kikindjanin, fizičko lice u Srbiji** („the Provider“, uz rečenicu da AstroLabe ne vodi firma), kontakt `hello@astrolabepractice.com`, adresa ostaje za popunu. Tekstovi pokrivaju i ono što je nastalo posle oktobra: naplatu preko Freemius-a kao prodavca (paketi, obnova, otkazivanje, promena paketa, neuspela naplata, povraćaj bez garancije, najava promene cene), praksu samo za čitanje i 90 + 30 dana, klijentski portal i push (DPA Prilog 1 i 3), sajt i Bunny Fonts (Privacy). Zatim (korisnik: „postavi na site a linkove iz aplikacije uputi na stranice na sajtu“): tekstovi se čitaju na **sajtu** (`/legal/terms|dpa|privacy/`), koji ih prikazuje iz API-ja aplikacije — izvor i verzije ostaju u aplikaciji; svi linkovi u aplikaciji vode na sajt. U Freemius-u su upisani link na Terms i preusmeravanje posle kupovine. Na sajtu u footeru „AstroLabe Practice“.

- 07: „Potvrđena poslovna postavka“ — fizičko lice; Freemius podešavanja upisana.
- 11: licenca na ime pružaoca usluge (fizičko lice).
- 06: pravni tekstovi na sajtu.
- Van specifikacije: `resources/legal/*/2026-12-02.md`, `SITE_URL`, `LegalDocuments::url()`, ruta `legal.website`, `lib/legal.js` (`legalUrl`), linkovi u aplikaciji, uklonjena strana dokumenta u aplikaciji; sajt (`inc/legal.php`, `legal.php`, footer, bez emoji skripte); `docs/legal-review.md` (pitanja 30–36), STATUS, CLAUDE.md, `docs/deployment.md`.

Isti dan, posle toga (korisnik): „nema advokata … sve ide kako si napisao“, adresa **Ive Lole Ribara 15, Melenci**, licenca Swiss Ephemeris na lično ime, **bez predstavnika u EU**, PayPal se nigde ne pominje — tekstovi su konačni (bez oznake nacrta; sud u Zrenjaninu, rokovi kao u predlogu). Zatim: „skloni notifikacije za promene u terms i ostalim legal stranicama — kada radimo izmenu samo ćeš ažurirati datum“: jedan tekst po dokumentu (`resources/legal/<dokument>.md`, zaglavlje `updated`), bez ranijih verzija, bez ekrana „Please review the updated terms“, bez zatvaranja prakse (`legal.accepted`) i bez obaveštenja o novoj Privacy Policy; tekstovi kažu da datum na vrhu pokazuje poslednju izmenu. Prihvatanje pri registraciji ostaje.

- 02: pravni dokumenti — izmena bez obaveštenja i ponovnog prihvatanja; Settings → Your data bez linka na verziju.
- 05: `legal_acceptances.version` = datum teksta; jedan fajl po dokumentu.
- 06: pravni dokumenti — konačni, bez pravnika i predstavnika u EU.

## Licenca Swiss Ephemeris — dopuna ugovora od 30. 11. 2026 (3. 12. 2026)

Korisnik: „imam utisak da su nešto menjali“. Ugovor je sada „Edition September 2026 update 30 Nov 2026“ (17 tačaka). Cena (CHF 700, neograničen broj projekata), trajanje od 6 godina i postupak kupovine su isti. Nova je tačka 16 (obnova ne košta više od prvobitne cene, uz švajcarsku inflaciju; verovatno godišnja pretplata od 2030) i tačka 13 (binding-i za druge jezike — ne tiče se `swetest` CLI-ja). Prenos i sud su prenumerisani (15 i 17, sud u Meilenu).

- 11: „Detalji odluke“ — dopuna ugovora, licenca pre puštanja umesto pre zatvorene bete, link na aktuelno izdanje preko stranice sa cenom.
- Van specifikacije: STATUS (stavka 23, „Stanje 3. 12. 2026“), `docs/deployment.md` (lista pre puštanja).

## Health check: bez duplog mejla, provere isključene namerno (4. 12. 2026)

Korisnik: „celu noć su stizali mejlovi — Health check failing i Server error: Exception“. Engine na serveru ne prolazi dok se ne kupi licenca, pa je `health:check` svakog sata slao upozorenje, a scheduler je neuspeh komande prijavio još jednom kao serversku grešku. Sada `health:check --scheduled` iz scheduler-a završava bez greške (ručno pokretanje i dalje vraća 1), a `HEALTH_SKIP` (lista, npr. `engine`) isključuje proveru: ne radi se, nije u `/api/v1/health` i ne šalje mejl. Korak `swetest` briše `engine` iz liste, a `provision.sh check` upozorava dok lista nije prazna.

- 06: prijava grešaka — `--scheduled` i `HEALTH_SKIP`.
- Van specifikacije: `CheckHealth`, `HealthCheck`, `config/astrolabe.php`, `routes/console.php`, `HealthTest`, `.env.example`, `deploy/` (`unskip_health`, koraci `swetest` i `check`, `env.template`, CI provera), `docs/deployment.md`, STATUS.

## Izvoz karte u PDF (4. 12. 2026)

Korisnik je, dok se čeka licenca, izabrao odložene funkcije koje ne zavise od nje, i prvo „PDF karte“, i to „pravi PDF na serveru“ (dompdf; preuzimanje odobreno). Dugme „PDF“ je u zaglavlju natalne karte (klijent i povezana osoba), tranzita i sinastrije / kompozita; PDF ima točak, tabele, napomene, ime, logo i boju prakse. Samo Professional paket, kao što je tabela paketa već predviđala.

- 02: status P0 natalne karte i sinastrije — izvoz u PDF postoji.
- 07: tabela paketa (PDF više nije „kasnije“), trial bez PDF-a, zaključano dugme u interfejsu.
- 11: „Izvoz karte u PDF“ — rute, izgled, tehnika, logo, šta nije u obimu.
- Van specifikacije: `App\Support\ChartPdf` (dompdf, SVG točak u PHP-u, paleta i imena kopirani iz SPA-a), `MakesChartPdf` i nove akcije kontrolera, `PlanFeature::ChartPdf`, `PracticeLogo::dataUri`, `resources/views/pdf/`, `lang/en/pdf.php`, `ChartPdfButton`, `lib/download.js` (i fakture i CSV uplata idu kroz njega), `lib/http` čita JSON odbijanja iz Blob-a; testovi `ChartPdfTest`, `ChartPdfSupportTest`, `PlanFeaturesTest`, `download.test.js`, `subscription.test.js`; CLAUDE.md („Chart PDF“), STATUS.
- Dopuna istog dana: WebP logo ulazi u PDF kao i PNG — oba samo ako PHP na serveru ima GD (dompdf ih čita preko njega); bez GD-a stoji ime prakse. 11 („Logo“), CLAUDE.md, STATUS.

## Admin: obaveštenja i pregled brisanja i izvoza (4. 12. 2026)

Korisnik je iz odloženih funkcija izabrao „admin baner i pregled brisanja i izvoza“; baner vide samo astrolozi (preporuka prihvaćena).

- 02: „Admin“ — Announcements (tekst, izgled, period, zatvaranje po osobi, audit bez teksta) i Deletions & exports (zakazana brisanja, prakse samo za čitanje, izvozi; samo metapodaci); red „Kasnije“ više ne navodi ove dve stavke.
- 05: nove tabele `announcements` i `announcement_dismissals`, novi događaji audit log-a.
- Van specifikacije: `AdminAnnouncementController`, `AnnouncementController`, `AdminDataRequestController`, `Announcement`, `AnnouncementTone`, `AnnouncementBanners.vue`, `AdminAnnouncementsPage.vue`, `AdminDataRequestsPage.vue`, `lib/announcements.js`; testovi `AdminAnnouncementsTest`, `AdminDataRequestsTest`, `announcements.test.js`, `RouteProtectionTest`; CLAUDE.md, STATUS.

## Javna stranica za zakazivanje (4. 12. 2026)

Korisnik je iz odloženih funkcija izabrao javnu stranicu za zakazivanje. Odluke (sve preporuke): nova osoba posle potvrde mejla postaje klijent u portalu, zakazivanje sa strane je uvek zahtev koji astrolog potvrđuje, osoba upisuje ime, mejl i poruku.

- 12: nov odeljak „Javna stranica za zakazivanje“; „Kasnije“ je više ne navodi.
- 05: `booking_policies.public_page`, tabela `public_booking_requests`, `booking_source = public`, klijent `lead` i novi događaji audit log-a.
- 07: red u tabeli paketa (Professional i Studio, više ne „Kasnije“).
- 02: „Posle MVP-a“ i nov odeljak na kraju dokumenta.
- Van specifikacije: `PublicBookingController`, `PublicBooking`, `ConfirmPublicBooking`, `PublicBookingRequest`, `PublicBookingConfirmation`, `BookAppointment` (izvor rezervacije), `PublicBookPage.vue`, `BookingRequestPage.vue`, Settings → Booking; `DeletePractice` i `Retention`; testovi `PublicBookingTest` i dopune; CLAUDE.md, STATUS.
- Pravni tekstovi (`2026-12-04`, korisnik: „updejtuj“): Privacy Policy (pasus o javnoj stranici u uvodu) i DPA (uvod, tačke 2, 3 i 10, Prilozi 1 i 2) navode podatke osobe pre nego što postane klijent i rok od jednog dana; `docs/legal-review.md`, pitanja 37–38.

## Točak karte: oblačić i istaknute linije na hover (11. 12. 2026)

Korisnik: „na mapi (natal chart) … tooltips sa obeleženim linijama na hover znaka, kao što si napravio za website“, „koristi GSAP za animacije“ (paket odobren; GSAP samo za hover, bez crtanja karte pri otvaranju), „promeni izgled kursora u strelicu“ i „Chart wheel of … skloni“.

- 11: „Prikaz“ — pokazivanje na planetu ili ugao: oblačić, istaknute linije i tačke na njihovom drugom kraju, ostalo prigušeno; i spoljni prsten tranzita i sinastrije; dodir na telefonu.
- 03: Frontend — GSAP (`gsap` 3.15, „Standard no-charge“ licenca); oblačić dugmadi služi i tačkama karte.
- Van specifikacije: `ChartWheel.vue` (tačke `data-ring` / `data-key`, prozirni krug oko glifa, GSAP animira CSS promenljive `--dim` / `--lit` i uvećanje glifa, `aria-label` umesto `<title>`), `wheelFocus()` u `lib/chart.js` (šta ostaje istaknuto — čista funkcija), `showTooltip` / `hideTooltip` u `lib/tooltip.js`, stilovi točka u `components.css` (debljina i prozirnost linija preko promenljivih; vrednosti iste kao ranije, pa PDF ostaje isti); Vitest `chart.test.js`; CLAUDE.md, STATUS. Kopije dokumenata 00 i 06 u repou bile su novije od originala (dopune od 4. 12. 2026) — preneti u original pre ove izmene.

## Tabele pored točka povezane sa točkom (11. 12. 2026)

Korisnik: „uradi isto i za tabelu pozicija“ i „imaš i mapu na synastry“.

- 11: „Prikaz“ — red tabele pozicija ističe svoju tačku na točku (bez oblačića), red kontakta sinastrije samo tu liniju i njene dve tačke; tačka pokazana na točku obeležava svoje redove; samo mišem.
- 03: Frontend — oblačić aplikacije i za ℞ i „H“ u tabeli pozicija (umesto `title` pregledača).
- Van specifikacije: `ChartWheel.vue` (prop `focus` — tačka ili linija spolja — i događaj `point`), `PositionsTable.vue` (`ring`, `pointed`, događaj `point`, red `is-pointed`), `SynastryContactsTable.vue` (isto, red javlja svoju liniju), roditelji `NatalChart`, `TransitsPanel` i `SynastryPanel` (zajednički `pointed`), `wheelFocus()` prima i jednu liniju, stil `tr.is-pointed` u `components.css`; spoljni prsten sinastrije je `computed` (poziv funkcije u šablonu davao je nov niz pri svakom iscrtavanju, pa je točak odmah gasio pokazanu tačku); Vitest `chart.test.js`; CLAUDE.md, STATUS. Nisu povezane: tabela tranzita („Transits to the natal chart“) i tabela aspekata natalne karte.

## Tabela tranzita i tabele aspekata povezane sa točkom (11. 12. 2026)

Korisnik: „uradi isto i za tabelu tranzita i aspekata“.

- 11: „Prikaz“ — red tabele aspekata (natalna karta, konsultacija, kompozit) i tabele tranzita ističe samo tu liniju i njene dve tačke, i njihove redove u tabelama pozicija; tačka pokazana na točku obeležava svoje redove i u tim tabelama.
- 03: Frontend — oblačić aplikacije i za ℞ u tabeli tranzita i par tačaka u tabeli aspekata (umesto `title` pregledača).
- Van specifikacije: `AspectsTable.vue` (`pointed`, događaj `point` sa linijom `{ line: { a, b }, within: true }` — aspekt unutar karte), tabela tranzita u `TransitsPanel.vue`, `pointShown()` i `lineShown()` u `lib/chart.js` (koji red pripada onome što točak prikazuje — zajedničko za sve tabele, čiste funkcije); Vitest `chart.test.js`; CLAUDE.md, STATUS.

## Tabela kuspida povezana sa kućama na točku (11. 12. 2026)

Korisnik: „uradi isto i za tabelu kuspida“.

- 11: „Prikaz“ — kuća iz tabele kuspida osvetljava svoj isečak na točku, tačke u njoj (oba prstena) ostaju vidljive i obeležene u tabelama pozicija; broj kuće na točku se pokazuje kao tačka, sa oblačićem.
- Van specifikacije: `ChartWheel.vue` (isečak kuće `.house-sector`, polje broja kuće `data-ring="house"`, fokus `{ ring: 'house', key, from, to }`), `HouseCuspsTable.vue` (`pointed`, događaj `point`, ćelije `is-pointed`, tabela `by-cell` bez isticanja celog reda), `bandPath()`, `inHouse()` i `houseFocus()` u `lib/chart.js`, `pointShown()` prima i dužinu (kuća se poredi po stepenu, ne po koloni kuće, koja u sinastriji znači kuće druge osobe); Vitest `chart.test.js`; CLAUDE.md, STATUS. Usput: `AdminAstrologersTest` zamrzava sekundu (nasumičan pad na CI-ju, 2fdc66e).

## Kolona kuća u sinastriji povezana sa kućama na točku (11. 12. 2026)

Korisnik: „uradi isto i za tabelu kuća u sinastriji“; od ponuđenog izabrao kolonu H u tabeli druge osobe (bez nove tabele kuspida).

- 11: „Prikaz“ — broj kuće u koloni H tabele druge osobe (u klijentovim kućama) osvetljava tu kuću na točku; kuća pokazana na točku obeležava te brojeve; u klijentovoj tabeli (kuće druge osobe) ne.
- Van specifikacije: `PositionsTable.vue` (`wheelHouses` — kolona kuća su kuće točka; broj kuće javlja kuću umesto tačke reda, povratak u red opet tačku), `SynastryPanel.vue` (`wheel-houses` samo za tabelu spoljnog prstena); STATUS.

## Kolona kuća i na natalnoj karti, u tranzitima i kompozitu (11. 12. 2026)

Korisnik: „uključi kolonu H i za natalnu kartu, tranzite i kompozit“.

- 11: „Prikaz“ — broj kuće u koloni H tabele pozicija pokazuje kuću na točku svuda gde su to kuće koje točak crta (natalna karta i konsultacija, tranziti, kompozit, tabela druge osobe u sinastriji).
- Van specifikacije: `wheel-houses` na tabelama pozicija u `NatalChart.vue`, `TransitsPanel.vue` i kompozitu u `SynastryPanel.vue`; STATUS. Usput: `PracticeDeletionTest` zamrzava sekundu (nasumičan pad na CI-ju, bcc5ffa).

## Točak neba na strani Sky calendar (11. 12. 2026)

Korisnik: „uradi isto i za tabelu na sky calendar“; strana nije imala točak, pa je od ponuđenog izabrao točak sa aspektima.

- 02: „P1 — nebo“ — iznad tabele pozicija mali točak neba za isti trenutak, sa linijama aspekata po orbisima prakse, bez kuća i uglova; red i planeta povezani kao kod karte.
- 11: „Stanje posle Faze 7d“ — `GET /sky` uz pozicije šalje i `aspects` (natalni orbisi prakse); test u `SkyCalendarTest`; „Prikaz“ — povezivanje važi i za točak neba.
- Van specifikacije: `SkyCalendar.php`, `SkyCalendarPage.vue` (`ChartWheel` + `PositionsTable` sa `pointed`), prevod `sky.wheelTitle`; STATUS.

## Točak tranzita na dashboardu (11. 12. 2026)

Korisnik: „uradi isto i za tabelu na dashboard-u“; od ponuđenog izabrao jedan točak za klijenta čiji je red pod mišem.

- 02: „Dashboard“ — pored liste „Before your next consultations“ mali dvostruki točak jednog klijenta (prvi, pa onaj čiji je red poslednji pokazan), sa linijama njegovih kontakata; red i tačka povezani kao kod tranzita.
- 11: „Prikaz“ (tranziti) — `GET /dashboard` šalje i natalnu kartu za točak i tranzitne pozicije; povezivanje tabele i točka važi i za dashboard.
- Van specifikacije: `DashboardController` (`natal`, `positions` po klijentu), `DashboardPage.vue` (`ChartWheel`, `contactLines`, `lineShown`); test u `DashboardTest`; STATUS, CLAUDE.md.

## Točak na konsultaciji ostaje na ekranu (11. 12. 2026)

Korisnik: „uradi isto i za tabelu na konsultaciji“. Tabele karte na konsultaciji su već bile povezane sa točkom, ali je u jednoj koloni točak izlazio sa ekrana kad se pokaže na aspekte ili kuspide; od ponuđenog korisnik je izabrao da točak ostane na ekranu.

- 11: „Prikaz“ — na konsultaciji (i u detalju termina) točak na širokom ekranu ostaje ispod gornje trake dok se skroluje kroz tabele, do kraja karte.
- Van specifikacije: `NatalChart.vue` (kompaktni prikaz: omotači točka bez sopstvene kutije, `is-stuck`), `components.css` (`.wheel-wrap.is-stuck`, od 64rem); STATUS, CLAUDE.md.

## Točak u detalju termina ponovo se pomera sa stranom (11. 12. 2026)

Korisnik: „ovo na kalendaru nije upotrebljivo. vrati na "staro"“ — za zalepljen točak u detalju termina.

- 11: „Prikaz“ — točak ostaje na ekranu samo na konsultaciji; u detalju termina u kalendaru se pomera sa stranom, kao pre.
- Van specifikacije: `NatalChart.vue` (`sticky`, uz `compact`), `ConsultationPage.vue` (`sticky`); STATUS, CLAUDE.md.

## Interfejs prema laptopu, prvo dashboard (11. 12. 2026)

Korisnik: „pošto očekujem da će app najviše koristiti sa laptop računara, ređe sa desktop. Želim da se interfejs prilagodi laptop rezolucijama. Može da se krene od dashboarda?“ Referenca je oko 1366 × 650 px vidljivo u pregledaču; na njoj su pozdrav i šest pokazatelja u dva reda zauzimali 428 px, pa se od „Next up“ videlo samo zaglavlje.

- 06: „Pristupačnost i mobilna upotreba“ — laptop je najčešći ekran, desktop ređi; referentna veličina i opseg provere; prilagođavanje stranu po stranu.
- 02: „Dashboard“ — nov odeljak „Raspored na laptopu“: pokazatelji u jednoj traci od 1024 px, uža desna kolona (300 px, od 1536 px 340 px); „Next up“ počinje na 283 px umesto 428.
- Van specifikacije: `components.css` (`.stat-strip`), `DashboardPage.vue`; test `tests/js/dashboard.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: lista klijenata (11. 12. 2026)

Korisnik: „sada može analiza modula clients sa pripadajućim ekranima, jedan po jedan. prvo predlog pa onda kreiramo“. Prvi ekran je lista klijenata: na 1366 × 650 videlo se 5 od 25 redova, jer su metode, oznake i „datum · mesto“ prelazili u dva reda (redovi od 60 do 73 px), a na 1280 px tabela je bila 28 px šira od prostora.

- 02: „Klijenti“ — nov odeljak „Lista klijenata na laptopu“: mesto rođenja ispod datuma, podrazumevana metoda i prva oznaka uz „+N“ (tooltip i čitač ekrana navode sve), skraćivanje dugog imena i emaila; redovi 52 px, 7 vidljivih umesto 5.
- Van specifikacije: `ClientsPage.vue`; test `tests/js/clients-list.test.js`; STATUS, CLAUDE.md.

## Veći font na većim ekranima, sadržaj do 1800 px (11. 12. 2026)

Korisnik: „da li možeš da povećaš font na većim rezolucijama. Da ne izgleda tako sitno na većoj rez. Ostavio bih da prostor za content ima max širinu 1800 pix“. Veličine slova bile su zadate u pikselima, pa su na monitoru od 1920 px ili širem ostajale kao na laptopu; sadržaj je bio širok najviše 1320 px.

- 06: „Pristupačnost i mobilna upotreba“ — slova rastu sa širinom prozora (od 1600, 1920 i 2400 px), laptop ostaje isti; bočni meni raste sa njima; sadržaj najviše 1800 px.
- Van specifikacije: `app.css` (koraci osnovnog fonta), `components.css` (sve veličine slova u rem, bočni meni 14,5 rem, `.content` 1800 px), Vue strane sa `text-[…px]` prešle na rem (portal za klijente nije menjan); test `tests/js/type-scale.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: forma klijenta (11. 12. 2026)

Drugi ekran modula Clients (korisnik: „idemo dalje, forma klijenta“). Na 1366 × 650 forma je bila visoka 1531 px (oko 2,4 ekrana), Save se videlo tek na dnu, a forma je bila široka najviše 896 px, pa je desno ostajalo oko 220 px praznog prostora.

- 02: „Klijenti“ — nov odeljak „Forma klijenta na laptopu“: „Practice“ kao bočna kolona od 320 px, forma do 1200 px, isti redosled za Tab, Cancel i Save u traci na dnu prozora; strana 1114 px umesto 1531.
- Van specifikacije: `ClientFormPage.vue`, `components.css` (`.form-actions-sticky`, za sada samo na ovoj formi); test `tests/js/client-form.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: pregled profila klijenta (11. 12. 2026)

Treći ekran modula Clients (korisnik: „idemo dalje, profil klijenta“). Na 1366 × 650 kartica „Summary“ (novac, poslednja aktivnost) bila je četvrta u desnoj koloni, ispod prvog ekrana. Predlog je odobren uz dopunu korisnika: „klijent neće znati da su to aktivni buttoni koji vode na određeni sadržaj. Da li možeš nekako da označiš kako bi znali da je klikabilno?“

- 02: „Klijenti“ — nov odeljak „Pregled profila klijenta na laptopu“: traka od četiri pokazatelja ispod tabova, bez kartice „Summary“, nov redosled desne kolone; strana 1335 px umesto 1485.
- 02: „Dashboard“ — pokazatelj sa vezom ima strelicu, tooltip i promenu pod mišem (i na dashboardu i na profilu).
- 02: „Plaćanja“ — gde su „Received“ i „Outstanding“ na profilu i kuda vode.
- Van specifikacije: `ClientPage.vue`, `DashboardPage.vue`, `components.css` (`.stat-strip-4`, `.stat-go`, hover samo na pokazatelju sa vezom), `en.json` (novi tekstovi pokazatelja i tooltipova, uklonjeni tekstovi kartice „Summary“); test `tests/js/client-profile.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: tab karte i uvećan točak (11. 12. 2026)

Četvrti ekran modula Clients. Na 1366 × 650 točak je počinjao na 633 px, ispod podataka rođenja, a tabele su bile ispod točka, pa se pri pokazivanju reda nije videlo šta se na točku istaklo. Korisnik je predložio uvećan prikaz točka, a zatim i tabelu pozicija u njemu.

- 02: „Klijenti“ — nov odeljak „Tab ‚Birth data & chart‘ na laptopu“: točak levo, ispod gornje trake, a desno podaci rođenja, napomene, tabele i čime je karta izračunata; veličina točka prati visinu prozora. Uvećan točak u prozoru preko strane, sa legendom, tabelom pozicija i „Full screen“.
- 11: „Prikaz“ natalne karte — raspored na profilu i dugme za uvećan prikaz.
- Van specifikacije: `NatalChart.vue` (`split`, slot `lead`, dugme za uvećanje), nova komponenta `ChartZoomDialog.vue`, `ClientPage.vue`, `lib/tooltip.js` (oblačić u otvorenom prozoru i u celom ekranu), `lib/icons.js` (`enlarge`, `fullScreen`, `exitFullScreen`), `components.css`, `en.json`; test `tests/js/natal-chart-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: tab Transits i sve tabele u uvećanom točku (11. 12. 2026)

Peti ekran modula Clients. Na 1366 × 650 točak tranzita bio je 720 px, a kontakti i planete ispod njega. Korisnik je predložio da uvećan prikaz ima sve tabele, jednu ispod druge, i da se skroluju samo one.

- 02: „Klijenti“ — nov odeljak „Tab ‚Transits‘ na laptopu“: točak levo, ispod gornje trake, a kontakti i planete desno; „applying / separating“ ispod orba; uvećan prikaz tranzita sa trenutkom ispod naslova. U odeljku o tabu karte uvećan prikaz sada ima sve tabele, jednu ispod druge.
- 11: „Prikaz“ natalne karte i tranzita — raspored na profilu i uvećan prikaz.
- Van specifikacije: nova komponenta `TransitContactsTable.vue`, `TransitsPanel.vue` (`split`, dugme za uvećanje), `NatalChart.vue` (tabele u uvećanom prikazu), `ChartZoomDialog.vue` (`subtitle`, odeljci tabela), `ClientPage.vue`, `components.css`, `en.json`; testovi `tests/js/transits-laptop.test.js` i `tests/js/natal-chart-laptop.test.js`; STATUS, CLAUDE.md.

## „Calculating…“ preko točka (11. 12. 2026)

Korisnik je primetio da se posle klika na „Now“ u tranzitima naslov kartice prelama, jer se „Calculating…“ pojavljivalo u zaglavlju. Isto se dešavalo pri promeni sistema kuća na natalnoj karti.

- 11: „Prikaz“ — dok se točak ponovo računa, „Calculating…“ stoji preko zatamnjenog točka, a ne u zaglavlju kartice.
- Van specifikacije: nova komponenta `WheelBusy.vue`, `NatalChart.vue`, `TransitsPanel.vue`, `components.css` (`.wheel-busy`, `.spinner`); test `tests/js/wheel-busy.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: sinastrija i povezana osoba (11. 12. 2026)

Šesti ekran modula Clients, pa strana povezane osobe. Točak sinastrije je bio iznad tabela, a strana povezane osobe imala je svoj raspored, sa kartom u jednoj koloni.

- 02: „Klijenti“ — nov odeljak „Tab ‚Synastry‘ na laptopu“: od 1280 px točak levo, tabele desno, uvećan prikaz sa parom ispod naslova. Tab „Transits“ dobija kolonu tabela tek od 1280 px (između 1024 i 1280 px točak bi bio premali), i kod povezane osobe. U odeljku o tabu karte isti raspored ima i povezana osoba. „Povezane osobe“ — nov odeljak „Strana povezane osobe na laptopu“: tabovi Overview, Birth data & chart, Transits; forma nove osobe sa bočnom karticom „Relationship“ i trakom Cancel / Save na dnu prozora.
- 11: „Prikaz“ natalne karte, tranzita i sinastrije — raspored kod povezane osobe, tranziti od 1280 px, uvećan točak sinastrije.
- Van specifikacije: `SynastryPanel.vue`, `TransitsPanel.vue` (`xl`), `ChartZoomDialog.vue` (drugi red naslova običnim slovima), `RelatedPersonPage.vue`, `RelatedPersonFormPage.vue`, `components.css` (`.wheel-column`, `.wheel-stick` umesto klasa samo za tranzite), `en.json`; testovi `tests/js/synastry-laptop.test.js`, `tests/js/related-person-laptop.test.js`, `tests/js/transits-laptop.test.js`, `tests/js/natal-chart-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: konsultacije (11. 12. 2026)

Modul Consultations. Na 1280 px lista konsultacija se pomerala u stranu. Konsultacija sa priloženom kartom imala je kartu u koloni pored forme, sa tabelama jednu ispod druge; korisnik je predložio da karta ima svoj tab, a forme imaju svoju najveću širinu i nikad ne zauzimaju celu širinu.

- 02: „Konsultacije“ — nov odeljak „Konsultacije na laptopu“: lista u dva reda sa „+N“ za metode; tabovi Details, Chart, Notes, Files & links, Follow-ups, Billing; Details do 896 px sa brisanjem ispod i trakom Cancel / Save na dnu prozora; Notes i Follow-ups kao kod klijenta. U odeljku o tabu karte isti raspored ima i tab „Chart“ konsultacije.
- 11: „Prikaz“ natalne karte — tab „Chart“ na konsultaciji umesto karte u jednoj koloni.
- Van specifikacije: `ConsultationsTable.vue`, `ConsultationPage.vue`, nova komponenta `ConsultationChartCard.vue`, `NotesPanel.vue` (bez `compact`), `TasksPanel.vue`, `AttachmentsPanel.vue`, `components.css`, `en.json`; testovi `tests/js/consultations-laptop.test.js`, `tests/js/natal-chart-laptop.test.js`, `tests/js/subscription.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: kalendar (11. 12. 2026)

Modul Calendar. Na 1366 × 650 mreža nedelje bila je visoka 633 px i cela strana se skrolovala; sa otvorenim terminom nedelja je bila odsečena, mesec visok 660 px, a „Show chart“ je ubacivao kartu u panel od 380 px, koji je rastao na 1859 px.

- 10: „Prikazi astrologa“ — nov pododeljak „Na laptopu“: kalendar visok koliko ostane ispod trake; sati se skroluju unutar kalendara, otvara se na pravom satu; dani dele širinu; mesec deli visinu, „+N more“ pored broja dana; panel visok kao kalendar; karta iz detalja termina uvećana, preko kalendara; niža traka sa alatkama.
- 02: „Kalendar i termini“ — kratak odeljak „Kalendar na laptopu“ sa uputom na dokument 10; karta iz detalja termina otvara se uvećana; u odeljku o uvećanom točku „Show chart“ u detalju termina.
- 11: „Prikaz“ natalne karte — detalj termina otvara uvećan prikaz umesto karte u jednoj koloni.
- Van specifikacije: `CalendarPage.vue`, `CalendarGrid.vue`, `CalendarMonth.vue`, `AppointmentDetail.vue`, `lib/calendar.js` (`monthShown`), nova komponenta `NatalChartZoom.vue` (uvećana natalna karta, i za dugme za uvećanje), `NatalChart.vue` bez prikaza u jednoj koloni (`compact`, `sticky`), `AspectsTable.vue` i `HouseCuspsTable.vue` bez `compact`, `components.css`, `en.json`; testovi `tests/js/calendar-laptop.test.js`, `tests/js/natal-chart-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: nebo (11. 12. 2026)

Modul Sky calendar. Tabela pozicija bila je ispod malog točka neba, pa se na laptopu nije videlo šta je na točku istaknuto; korisnik je tražio drugi predlog.

- 02: „P1 — nebo (Sky calendar)“ — nov odeljak „Nebo na laptopu“: tabovi Events i Positions; retrogradni prolazi u koloni od 340 px pored liste; točak levo i tabela desno, sa uvećanim prikazom; period i filteri u jednom niskom redu. U opisu implementiranog „uz tabelu“ umesto „iznad tabele“.
- Van specifikacije: `SkyCalendarPage.vue`, `components.css` (`.sky-side`), `en.json`; test `tests/js/sky-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: usluge (11. 12. 2026)

Modul Services. Lista je stala; Save forme usluge bio je na kraju duge kartice.

- 02: „Usluge“ — nov odeljak „Usluge na laptopu“: Cancel i Save ispod kartice forme, u traci na dnu prozora.
- Van specifikacije: `ServiceFormPage.vue`; test `tests/js/services-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: plaćanja (11. 12. 2026)

Modul Payments. Forma za uplatu otvarala se pored liste i sužavala tabelu na 675 px: tabela se pomerala u stranu, tekst se lomio u četiri reda, a Save je bio ispod ekrana. Korisnik je tražio i da pokazatelji budu jedna traka, kao na dashboardu.

- 02: „Plaćanja“ — nov odeljak „Plaćanja na laptopu“: traka pokazatelja, filteri u jednom redu, beleženje i izmena uplate na svojoj strani.
- Van specifikacije: `routes.js` (`payments.create`, `payments.edit`), nova strana `PaymentFormPage.vue`, `PaymentsPage.vue`, `PaymentForm.vue` (`page`), `en.json`; test `tests/js/payments-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: zadaci (11. 12. 2026)

Modul Tasks. Na 1366 × 650 „Add task“ bio je ispod ekrana, a zalepljena forma odlazila je ispod gornje trake.

- 02: „Zadaci i follow-up“ — nov odeljak „Zadaci na laptopu“: Cancel i Save u traci na dnu forme, forma ispod gornje trake; isto i za follow-up i za zadatke klijenta.
- Van specifikacije: `TaskForm.vue`, `TasksPanel.vue`, `components.css` (traka na dnu kartice); test `tests/js/tasks-laptop.test.js`; STATUS, CLAUDE.md.

## Interfejs prema laptopu: podešavanja (11. 12. 2026)

Modul Settings, poslednji u meniju. Duge sekcije (Notifications 2099 px, Chart & methods 2397 px, Availability i Booking oko 1590 px) imale su Save daleko ispod ekrana, a meni sekcija je odlazio sa skrolovanjem. Tabela malih aspekata pomerala se u stranu.

- 09: „Struktura Settings ekrana“ — napomena „Na laptopu“: meni sekcija ispod gornje trake, Save u traci na kraju svake forme, „Restore defaults“ levo kod orbisa, tabele aspekata bez pomeranja u stranu.
- Van specifikacije: `SettingsPage.vue`, devet strana u `pages/settings`, `OrbSettingsCard.vue`, `components.css`; test `tests/js/settings-laptop.test.js`; STATUS, CLAUDE.md.

## Nedostaje dokument 08

U poslatom materijalu nema dokumenta između 07 i 09. Ako postoji, treba ga uskladiti sa ovim izmenama — posebno ako se tiče notifikacija ili izveštaja.

## Šta uraditi sledeće

1. Odgovoriti na otvorena pitanja sa kraja dokumenta 11.
2. Obaviti pet validacionih razgovora pre Faze 2.
3. Doneti i upisati odluku o licenci u dokument 11.
4. Fiksirati verziju Laravela u dokumentu 03.
5. Tek onda početi Fazu 0.

Redosled faza od Faze 6 nadalje treba tretirati kao predlog koji se menja prema onome što astrolozi stvarno kažu.
