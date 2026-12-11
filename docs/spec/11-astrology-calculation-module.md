# 11. Modul astrološkog proračuna

> Novi dokument. Definiše minimalni proračunski modul koji zatvara krug između podataka rođenja i vidljivog astrološkog rezultata.

## Cilj

Astrolog unosi podatke rođenja i odmah vidi kartu, bez otvaranja drugog programa.

Modul **nije** pokušaj da se zameni Solar Fire, Astro Gold ili astro.com. Cilj je pokriti ono što astrolog pogleda u 90% slučajeva pre i tokom konsultacije: pozicije, uglove, kuće, aspekte i trenutne tranzite.

## Blokirajuća odluka: licenca

Ovo se mora rešiti pre pisanja koda.

| Opcija | Licenca | Pokriva | Ne pokriva |
|---|---|---|---|
| Swiss Ephemeris | AGPL-3.0 **ili** komercijalna | Sve: planete, kuće, sideralni zodijak sa ayanamsama, fiksne zvezde, asteroidi | — |
| Astronomy Engine | MIT | Planetarne pozicije, tačnost reda jedne lučne minute | **Kuće, uglovi, ayanamse** |

### Zašto AGPL nije opcija

Swiss Ephemeris je dvojno licenciran. AGPL-3.0 aktivira obavezu objavljivanja izvornog koda i pri mrežnom korišćenju, što obuhvata SaaS. Za zatvoreni komercijalni proizvod to znači da bi ceo Laravel kod morao biti javan.

### Preporuka

**Plati komercijalnu licencu Swiss Ephemeris-a.** To je jednokratni trošak koji kupuje sve sisteme kuća, siderealni zodijak sa ayanamsama (neophodno za Vedic personu iz dokumenta 01), fiksne zvezde i asteroide — dakle mesece rada koji bi inače bili potrebni.

Aktuelnu cenu i uslove proveriti direktno kod Astrodienst-a; menjali su ih i ne treba se oslanjati na podatke iz druge ruke.

### Ako se ide MIT putem

Astronomy Engine daje pozicije, ali ne i kuće. To znači da sam moraš:

- Ascendent i Medium Coeli — trigonometrija, oko pola strane koda, izvodljivo;
- Whole Sign i Equal — trivijalno kada imaš ASC;
- Porphyry — jednostavna podela;
- **Placidus** — iterativno rešavanje, ovde počinje pravi posao;
- Koch, Regiomontanus, Campanus — svaki svoja implementacija.

Placidus je podrazumevani sistem većine zapadnih astrologa. Ako ga nemaš, proizvod deluje nedovršeno.

**Odluka:** Swiss Ephemeris — AGPL (Free Edition) tokom razvoja, Swiss Ephemeris Professional License pre zatvorene bete  **Datum:** 24. 9. 2026.

### Detalji odluke

- **Razvoj:** koristi se besplatna AGPL verzija. Aplikaciju lokalno koristi samo developer, pa obaveza objavljivanja koda nije aktivirana; GitHub repo je ionako javan tokom razvoja.
- **Pre Faze 8 (zatvorena beta)** kupuje se Professional License, najkasnije pre nego što iko osim developera pristupi aplikaciji.
- **Zatvorene bete nema (13. 11. 2026):** licenca se kupuje pre puštanja, a `swetest` se na produkcijski server instalira tek posle kupovine. Do tada server nema Swiss Ephemeris (health `engine: false`), pa ga nalozi za proveru (admin, prvi astrolog) i ne koriste.
- **Uslovi (ugovor, izdanje septembar 2026 — `secont_e_2609.pdf`, izmenjen 29. 9. 2026; pročitan i upoređen 9. 10. 2026; dopuna 30. 11. 2026 pročitana 3. 12. 2026 — vidi ispod):**
  - cena CHF 700 za neograničen broj projekata licenciranog; iznos se pri plaćanju preračunava u EUR;
  - **važi 6 godina**, zatim se obnavlja ili se korišćenje u web servisima i distribuiranom softveru prekida (tačka 4; izdanje iz juna 2026 je navodilo 99 godina) — obnova pada oko 2032;
  - izričito pokriva softver na serveru kome krajnji korisnici pristupaju iz browsera, što je naš SaaS slučaj (tačka 2);
  - **nova tačka 3:** ako licencirani nudi API usluge trećima (firmi koja nije njegova), ta firma mora kupiti sopstvenu licencu pre korišćenja, to se jasno navodi u dokumentaciji API-ja, a licencirani javlja identitet i kontakt svakog korisnika API-ja. AstroLabe API služi samo sopstvenom interfejsu (i budućem portalu klijenata u browseru), pa ovo ne važi; javni API za druge firme ili integracije bi ga aktivirali;
  - licenca se može preneti trećem uz obaveštenje mejlom (tačka 15; ranije 14); sud za sporove je u Meilenu, kanton Cirih (tačka 17; ranije 15);
  - **dopuna 30. 11. 2026** („Edition September 2026 update 30 Nov 2026“, 17 tačaka; cena, trajanje i postupak isti):
    - **nova tačka 16 — obnova:** posle 6 godina cena obnove nije veća od prvobitne, uz moguće usklađivanje sa inflacijom u Švajcarskoj; davalac licence verovatno od 2030. ili ranije uvodi godišnju pretplatu po sličnoj ceni;
    - **nova tačka 13 — jezički binding-i i portovi** (PHP, Python, Java, Node) moraju poštovati dvojno licenciranje, bez dodatnih naknada. AstroLabe poziva `swetest` CLI, pa ga ovo ne pogađa;
    - tačka 2 dodaje da se i distribuirana aplikacija koja proračun traži od servera smatra aplikacijom sa Swiss Ephemeris-om; tačka 4 — softver instaliran kod krajnjeg korisnika sme i posle isteka da se koristi lokalno (nas se ne tiče);
    - tačka 14 — licenca važi tek posle pune uplate i kontrapotpisa;
    - stranica o licenciranju: izbor licence mora biti napravljen **pre nego što se aktivira javni servis** sa tim softverom.
  - licenca se ugovara na pružaoca usluge iz dokumenta 07 — od 2. 12. 2026 fizičko lice (Davor Kikindjanin), ranije preduzetnička radnja; ime na licenci treba da bude isto kao u Terms.
- **Postupak:** popuniti i potpisati ugovor (link na aktuelno izdanje je na [stranici sa cenom](https://www.astro.com/swisseph/swephprice_e.htm)) → poslati na `order@astro.com` → platiti u [shopu](https://www.astro.com/swisseph/swephprice_e.htm) → Astrodienst kontrapotpisuje. Licenca važi tek posle uplate. Kontrapotpisan ugovor čuva se uz projektnu dokumentaciju.
- **Obaveze iz ugovora koje utiču na proizvod:**
  - tačka 9: u aplikaciji, dokumentaciji i promociji **ne pominju se** firma nosilac prava ni autori biblioteke (izdanje iz septembra 2026 ih navodi imenom), izuzeci samo uz pismenu dozvolu; oznake „Swiss Ephemeris“ i „Swiss Ephemeris Inside“ su dozvoljene (tačka 6), pa prikaz engine-a i verzije ispod karte ostaje. Zato adresa izvornog repozitorijuma (sadrži korisničko ime autora) nije u kodu ni u README-u: CI je čita iz GitHub Actions secret-a `SWISSEPH_SOURCE`, a server iz promenljive okruženja pri build-u (Faza 8c2);
  - tačka 10: copyright napomene u izvornom kodu, bibliotekama i fajlovima efemerida ne smeju se uklanjati ni menjati;
  - tačka 8: Astrodienst ne garantuje tačnost proračuna, pa referentni testovi tačnosti iz ovog dokumenta ostaju obavezni.
- **Izvori:** izvorni kod, `swetest` i fajlovi efemerida iz zvaničnog repozitorijuma koji navodi ugovor (tačka 1). Na Windows razvoju koristi se gotov `swetest64.exe`; na Linux-u (CI i Hetzner server) `scripts/build-swetest.sh` kompajlira `swetest` iz izvornog koda na fiksiranom commit-u (`aacf962`, 1. 10. 2026), preuzima samo potrebne fajlove (~1,8 MB izvora i ~2 MB efemerida, ne ceo repozitorijum od 831 MB), proverava commit i SHA-256 fajlova efemerida i kopira ih uz program zajedno sa licencom (tačka 10).
- **Repozitorijum:** javan tokom razvoja, prebacuje se u private na dan završetka razvoja. Sve što je do tada commit-ovano treba smatrati trajno javnim, jer su klonovi i forkovi van naše kontrole.

## Arhitektura

Modul je domen unutar monolita, ne servis. Swiss Ephemeris se isporučuje kao `swetest` CLI binarni fajl, pa se poziva preko `Symfony\Component\Process`.

```text
Astrology/
├── Contracts/
│   ├── EphemerisEngine.php
│   └── Geocoder.php
├── Engines/
│   ├── SwissEphemerisEngine.php
│   └── FakeEngine.php
├── Services/
│   ├── ChartService.php
│   ├── AspectCalculator.php
│   └── HouseSystemResolver.php
├── ValueObjects/
│   ├── ChartRequest.php
│   ├── ChartResult.php
│   └── PlanetPosition.php
└── Support/
    └── JulianDay.php
```

### Interfejs

Namerno uzak, da engine ostane zamenljiv:

```php
interface EphemerisEngine
{
    public function calculate(ChartRequest $request): ChartResult;

    public function version(): string;
}
```

`ChartRequest` je nepromenljiv objekat:

- `julianDayUt` — decimal
- `latitude`, `longitude`
- `houseSystem`
- `zodiacMode` — `tropical` / `sidereal`
- `ayanamsa` — nullable
- `bodies` — lista tela koja se računaju
- `includeHouses` — bool, izvedeno iz `time_accuracy`

`ChartResult` sadrži pozicije, uglove, kuspide i metapodatke o engine-u, efemeridama i tzdata verziji.

Od Faze 7a interfejs ima i `series(ChartRequest $request, int $days): array` — pozicije za `$days` uzastopnih dana od `julianDayUt`, jednim pozivom (`swetest -n<N> -s1`). Tranziti ga koriste da bi iz jednog pokretanja dobili i trenutak i datume tačnosti.

**Pravilo:** nijedan kontroler, model ni Vue komponenta ne sme direktno pozvati ephemeris biblioteku. Sav pristup ide kroz `EphemerisEngine`.

`FakeEngine` vraća unapred definisane vrednosti i koristi se u CI-ju, tako da testovi ne zavise od binarnog fajla ni od licence.

### Bezbednost poziva procesa

- argumenti se grade iz validiranih vrednosti, nikada iz sirovog korisničkog unosa;
- proces ima `timeout` i ograničenje memorije;
- `stderr` se loguje interno, korisniku se prikazuje generička poruka;
- putanja do binarnog fajla i direktorijuma efemerida su konfiguracija, ne hardkodovane vrednosti.

## Ulaz: od podataka rođenja do julijanskog dana

Ovde pažnja oko vremenskih zona iz dokumenta 06 dobija konkretnu svrhu.

```php
$local = CarbonImmutable::parse(
    "{$birth->birth_date} {$birth->birth_time}",
    $birth->birth_timezone
);

$utc = $local->utc();
$jd  = JulianDay::fromUtc($utc);
```

PHP-ov `DateTimeZone` koristi tzdata i korektno primenjuje **istorijske** offsete — uključujući ratna letnja računanja vremena i lokalna pravila iz pedesetih godina. To je tačno ono što treba.

### Dve zamke

1. **tzdata mora biti ažuran u produkciji.** Preporučuje se PECL ekstenzija `timezonedb` da verzija ne zavisi od OS paketa. Verzija se beleži uz svaku kartu.
2. **Podaci pre 1970. su u nekim regionima nepouzdani.** Za klijente rođene ranije prikazuje se diskretna napomena, ne greška.

### Geokodiranje

Bez koordinata nema karte. Zahtevi:

- autocomplete pri unosu mesta rođenja razrešava naziv, državu, `latitude`, `longitude` i IANA zonu;
- razrešene vrednosti se **zamrzavaju** u `client_birth_details`;
- zona se **nikada** ne razrešava ponovo u trenutku proračuna — to bi dalo različite karte za isti unos;
- ručna korekcija je dozvoljena, jer istorijske granice i nazivi mesta nisu uvek tačni;
- provajder se poziva kroz `Geocoder` interfejs, da bi mogao biti zamenjen.

Izabrana je lokalna kopija GeoNames baze (vidi dokument 02). Implementacija: `App\Astrology\Contracts\Geocoder`, `App\Astrology\Geocoding\LocalGeoNamesGeocoder`.

## `time_accuracy` određuje obim proračuna

Polje koje već postoji u specifikaciji postaje funkcionalno:

| Vrednost | Šta se računa |
|---|---|
| `exact` | Planete, uglovi, kuće, aspekti |
| `rectified` | Isto, uz oznaku da je vreme rektifikovano |
| `approximate` | Isto, uz vidljivo upozorenje da su uglovi i kuće nepouzdani |
| `unknown` | Samo planetarne pozicije za 12:00 UT; **bez uglova i kuća**; Mesec kao opseg stepeni; aspekti bez Meseca |

Mesec pređe oko 13° dnevno i kod nepoznatog vremena može promeniti znak. Prikazuje se opseg, ne tačka. Astrolozi to odmah prepoznaju kao znak da neko razume zanat.

## Skladištenje

Tabela `chart_calculations` definisana je u dokumentu 05.

Ključno pravilo: **ovo je keš i istorijski zapis, nikada izvor istine.** Ako se tabela obriše, sve karte se ponovo izračunaju iz `client_birth_details`.

`input_hash` je sha256 normalizovanog ulaza i obuhvata julijanski dan, koordinate, sistem kuća, zodijak, ayanamsu i listu tela. Promena bilo čega poništava poklapanje i pokreće novi proračun. **Stari zapis ostaje** — to je direktno korisno pri rektifikaciji vremena, kada astrolog upoređuje varijante.

Uz kartu se čuvaju `engine_version`, `ephemeris_version` i `tzdata_version`. Bez toga nije moguće objasniti zašto se stara i nova karta razlikuju.

## Aspekti

Računaju se serverski, iz pozicija.

- podrazumevani skup: konjunkcija, sekstil, kvadrat, trigon, opozicija;
- opciono: kvinkunks, polusekstil, poluvadrat, seskvikvadrat;
- **orbi su podesivi po workspace-u** (`workspaces.aspect_orbs`);
- orb može zavisiti od tela — Sunce i Mesec obično dobijaju širi orb;
- aplikujući i separirajući aspekt se razlikuju;
- tranziti imaju sopstveni, uži skup orba (`workspaces.transit_orbs`, od Faze 7a).

Astrolozi se oko orba spore. Ovo je jeftina personalizacija koja mnogo znači i signalizira da proizvod razume struku.

## Prikaz

Backend vraća **isključivo JSON**. Točak karte crta Vue komponenta kao inline SVG.

Prednosti SVG pristupa:

- skalira se bez gubitka kvaliteta;
- štampa se i izvozi u PDF (od 4. 12. 2026 — vidi „Izvoz karte u PDF“);
- preuzima brend boje iz design tokena iz dokumenta 09;
- bez zavisnosti od spoljne biblioteke i njenih licenci.

Elementi prikaza:

- spoljni prsten sa znacima;
- kuspide kuća sa brojevima;
- simboli planeta sa stepenom i minutom;
- oznaka retrogradnog kretanja;
- linije aspekata sa bojom po tipu;
- ASC/MC istaknuti;
- tabela pozicija kao ravnopravna, čitljiva alternativa — i za mobilni i za čitače ekrana.

### Izvoz karte u PDF

Odluka korisnika, 4. 12. 2026: „Download PDF“ za natalnu kartu, tranzite i sinastriju / kompozit — točak i tabele, ime i logo prakse; samo Professional paket (dokument 07). PDF pravi server (ne štampa iz pregledača), da izgleda isto na svakom uređaju i da se šalje klijentu kao fajl.

- **Rute:** `GET /api/v1/clients/{id}/chart/pdf` i `/related-people/{id}/chart/pdf` (`house_system`), `/clients/{id}/transits/pdf` i `/related-people/{id}/transits/pdf` (`at`, `timezone`), `/clients/{id}/synastry/pdf` (`with_person` ili `with_client`, `view=synastry|composite`). Parametri su isti kao za prikaz, a PDF se pravi iz istih podataka: keširana natalna karta se ne računa ponovo, tranziti i sinastrija kao za ekran. Pod `throttle:engine`; paket se proverava pre engine-a (403 `plan_feature_unavailable`); nepotpuni podaci rođenja 422, greška engine-a 503 bez detalja.
- **Izgled:** A4. Prva strana: naslov, osoba (ili dve), podaci rođenja, zodijak i sistem kuća, točak (kod tranzita i sinastrije dvostruki), legenda aspekata i napomene kao na ekranu (nepoznato, približno ili rektifikovano vreme, zamena sistema kuća iznad polarnog kruga, Whole Sign). Sledeće strane: pozicije i kuspide, pa aspekti po orbu; kod tranzita kontakti sa datumima tačnosti i planete u tom trenutku; kod sinastrije kontakti i obe osobe u kućama one druge. U podnožju „Prepared by … on …“, čime je karta izračunata i „Page x of y“. Boje su dnevna tema aplikacije, a akcenat je boja prakse.
- **Tehnika:** dompdf 3.1 (LGPL-2.1; uz njega php-font-lib LGPL-2.1+, php-svg-lib LGPL-3.0+ i php-css-parser MIT — biblioteke se koriste nepromenjene, pa LGPL za uslugu na serveru ne traži ništa više) na jednom Blade šablonu; zatvoren — bez spoljnih fajlova, PHP-a i JavaScript-a u dokumentu. Točak je PHP prevod komponente `ChartWheel.vue` (isti raspored i razmicanje glifova), nacrtan kao SVG. Font je DejaVu Sans iz dompdf-a: ima sve znake, planete, Hiron, čvor i ℞, ali ne i glifove sporednih aspekata, pa PDF piše imena aspekata. Lokalno se PDF pravi za oko pola sekunde.
- **Logo:** SVG uvek; PNG i WebP samo ako PHP na serveru ima GD (dompdf ih čita preko GD-a; providnost ostaje). Bez loga, ili bez GD-a za PNG / WebP, stoji ime prakse.
- **Nije u obimu:** srpski i drugi jezici (PDF je na engleskom kao i aplikacija; tekstovi su u `lang/en/pdf.php`), slanje PDF-a klijentu iz aplikacije ili kroz portal, izbor sadržaja i izgleda.

## Faziranje

Modul se ne uvodi kao zaseban blok, već kao tanke vertikalne kriške u postojeće faze iz dokumenta 04.

### Faza 3 — planetarne pozicije (1–2 nedelje)

Pozicije u znacima, stepenima i minutima. Bez kuća. Tabela na profilu klijenta.

Najjeftinija stavka koja odmah menja utisak o proizvodu — iz „CRM koji slučajno pamti datum rođenja" u „alat za astrologe".

### Faza 5 — puna natalna karta (2–3 nedelje)

Uglovi, kuće, aspekti, SVG točak. Karta se prilaže konsultaciji kao snimak stanja.

### Faza 7 — tranziti (1–2 nedelje)

Trenutne pozicije prema natalnoj karti, sa izborom proizvoljnog datuma. Implementirano u Fazi 7a — vidi „Stanje posle Faze 7a“.

Ovo je najveća operativna vrednost modula: pred konsultaciju astrolog na jednom ekranu vidi istoriju klijenta **i** šta se trenutno dešava na njegovoj karti. Nijedan generički CRM to ne može.

Uz tranzite, u Fazi 7d: **kalendar neba** — aspekti između planeta na nebu sa tačnim minutom, stanice, ulasci u znak, mlad i pun Mesec. Vidi „Stanje posle Faze 7d“.

U Fazi 7e, pre zatvorene bete: **sinastrija i kompozit** — dve natalne karte poređene jedna sa drugom i kompozitna karta para. Vidi „Stanje posle Faze 7e“.

### Kasnije

Solarni povratak i sekundarne progresije koriste isti engine i isti `ChartRequest`. Nisu deo MVP-a.

## Performanse

Proračun traje jedinice do desetine milisekundi. **Ne ide kroz queue** — to bi dodalo složenost bez koristi.

- natalna karta se kešira po `input_hash`;
- verzija engine-a i kontrolni zbirovi fajlova efemerida (deo `input_hash`) pamte se u kešu aplikacije, po veličini i vremenu izmene fajlova, pa čitanje keširane karte ne pokreće `swetest`; zamenjen program ili fajl efemerida dobija nov ključ sam od sebe (od 25. 9. 2026 — ranije je svaki zahtev pokretao `swetest -h`, ~218 ms lokalno);
- tranziti se računaju po zahtevu, bez keša, jednim višednevnim pozivom engine-a (merenje u „Stanje posle Faze 7a“);
- kalendar neba se računa po zahtevu, bez keša, sa dva poziva engine-a (merenje u „Stanje posle Faze 7d“);
- sinastrija i kompozit se računaju po zahtevu iz dve keširane natalne karte, bez sopstvenog poziva engine-a (merenje u „Stanje posle Faze 7e“);
- SVG se renderuje na klijentu, ne generiše se na serveru.

## Testovi tačnosti

Ovo je kritičan deo. Pogrešna karta je gora od odsustva karte, jer astrolog gubi poverenje u ceo proizvod.

Obavezno:

- **5–10 referentnih karata** sa nezavisno proverenim vrednostima, tolerancija **jedna lučna minuta**;
- rođenje u trenutku prelaska na letnje računanje vremena i nazad;
- rođenje u regionu sa istorijskim offsetom koji više ne postoji;
- **južna hemisfera** — kuće se ponašaju drugačije;
- **geografska širina iznad približno 66°** — Placidus tu matematički otkazuje; mora postojati definisan fallback (obično Porphyry ili Whole Sign) umesto greške ili tihe pogrešne vrednosti;
- `time_accuracy = unknown` ne sme proizvesti uglove ni kuće;
- ponovni proračun sa istim ulazom daje identičan `input_hash` i ne kreira novi zapis;
- `FakeEngine` u CI-ju.

Referentne karte treba pribaviti iz nezavisnog izvora i zapisati očekivane vrednosti u fixture fajl. Kada se promeni verzija engine-a, efemerida ili tzdata, ovi testovi se pokreću ponovo pre deploya.

### Stanje posle Faze 3

- Nezavisni izvor: **NASA JPL Horizons** (geocentrična prividna ekliptička dužina, UT), 9 trenutaka od 1850. do 2040. za Sunce, Mesec i planete do Plutona — `tests/fixtures/ephemeris/jpl-horizons-reference.json`. Swiss Ephemeris 2.10.03 se sa njima poklapa na nivou delova lučne sekunde; granica testa je jedna lučna minuta.
- `SwissEphemerisReferenceTest` se izvršava tamo gde postoje `swetest` i fajlovi efemerida; u CI-ju se preskače, a ostali testovi koriste `FakeEngine`.
- Kada fajlovi efemerida nedostaju, `swetest` tiho prelazi na manje precizne Moshier formule i završava bez greške; adapter to prepoznaje i prijavljuje kao grešku.
- Mesečevi čvorovi (pravi i srednji) računaju se, ali nisu u JPL skupu; Hiron zahteva dodatni fajl `seas_18.se1` i uvodi se naknadno.
- Poziv: `swetest -bj<JD> -ut -p<tela> -fpls -g| -head -eswe -edir<putanja> [-sid<n>]`, uvek kao niz argumenata, bez shell-a.

### Stanje posle Faze 5

- **Uglovi i kuće** dolaze iz istog `swetest` poziva kao planete: `-house<dužina>,<širina>,<kod>` i format `-fPpls` (naziv, broj, dužina, brzina — linije kuća su numerisane 1–20, pa se razlikuju od planeta po nazivu). Rezultat: 12 kuspida, ASC, MC, ARMC i Vertex; DSC i IC su izvedeni. Deset sistema (`App\Enums\HouseSystem`). Podrazumevani je sa workspace-a; na ekranu karte može se izabrati drugi, samo za taj prikaz — svaki sistem je zaseban keširan proračun.
- **Visoke širine:** unutar polarnih krugova (|φ| ≥ 90° − ε, oko 66,56°) Placidus i Koch nisu definisani, jer neki stepeni ekliptike tu nikad ne izlaze ni ne zalaze. `swetest` tada sam računa Porphyry i javlja to porukom `House method Placidus failed, Porphyry calculated instead`; adapter prepoznaje samo tu poruku (svaka druga greška i dalje obara proračun) i karta čuva i traženi i upotrebljeni sistem. Ekran kaže npr. „Placidus houses cannot be drawn at 69°39′N … Porphyry is shown instead“. Izmereno: Regiomontanus, Campanus, Alcabitius, Topocentric, Equal, Whole Sign i Morinus rade i na 69,6°N bez zamene. Poseban `HouseSystemResolver` iz skice arhitekture nije bio potreban.
- **`time_accuracy`:** `unknown` — bez uglova i kuća; točak ima 0° Ovna levo, Mesec je luk dnevnog opsega, a iz aspekata je izostavljen jer se tokom dana pomeri oko 13°, više od svakog orba. `approximate` — puna karta uz upozorenje; `rectified` — puna karta uz napomenu.
- **Aspekti** (`AspectCalculator`, na serveru): tela Sunce–Pluton i pravi čvor, plus ASC i MC. Srednji čvor se izostavlja jer bi ponavljao aspekte pravog, a par ASC–MC jer je uvek u istom odnosu. Svaki par dobija najviše jedan aspekt, najbliži u okviru orba. Aplikujući ili separirajući iz dnevnih brzina; za aspekte prema uglovima se ne navodi.
- **Orbi** (`workspaces.aspect_orbs`, Settings → Chart & methods): konjunkcija 8°, opozicija 7°, kvadrat i trigon 6°, sekstil 4°; manji aspekti isključeni dok se ne uključe (kvinkunks 3°, polusekstil, polukvadrat i seskvikvadrat 2°); +1,5° kada učestvuje Sunce ili Mesec (jednom, i kada učestvuju oba). Orbi su deo `input_hash`: promena vodi novom proračunu pri sledećem otvaranju karte, stari ostaju.
- **Format payload-a** ima verziju (dokument 05), koja je deo `input_hash`: keš iz Faze 3 (samo pozicije) se ne koristi za novu kartu, a stari snimci na konsultacijama ostaju kakvi su i prikazuju se sa napomenom.
- **Prikaz:** SVG točak kao Vue komponenta, bez biblioteke, sa bojama iz design tokena (i dnevna tema i budući brend); bliske planete se razmiču uz liniju do pravog stepena; linije aspekata po tipu i jačini; ASC i MC istaknuti; tekstualni opis za čitače ekrana. Pokazivanje na planetu ili ugao (miš; na ekranu na dodir dodir, koji drugi dodir skida) prikazuje oblačić sa stepenom i znakom, kućom i ℞, ističe njene linije (pune i malo deblje) i tačke na njihovom drugom kraju i prigušuje ostalo; isto važi za spoljni prsten tranzita i sinastrije, a animira ga GSAP (od 11. 12. 2026, po uzoru na sajt; kursor ostaje strelica, a točak nema `<title>` koji bi pregledač prikazao kao oblačić). Uz točak: tabela pozicija sa kućama i uglovima, tabela kuspida i tabela aspekata od najužeg orba. Tabele pored točka su povezane sa njim (od 11. 12. 2026, samo mišem): red tabele pozicija ističe svoju tačku na točku kao pokazivanje na nju, bez oblačića; red tabele aspekata, tabele tranzita ili kontakta sinastrije ističe samo tu liniju i njene dve tačke (i njihove redove u tabelama pozicija); red tabele kuspida (samo ćelija te kuće — dve kuće dele red) osvetljava isečak kuće na točku, a tačke u njoj, na oba prstena, ostaju vidljive i obeležene u tabelama pozicija; broj kuće na točku se pokazuje kao tačka, sa oblačićem „House 10 · 0°00′ Cancer“; broj kuće u koloni H tabele pozicija osvetljava tu kuću na točku, a kuća pokazana na točku obeležava te brojeve — na natalnoj karti, u tranzitima, kompozitu i u sinastriji u tabeli druge osobe (njene tačke u klijentovim kućama, koje točak crta); u klijentovoj tabeli sinastrije kolona H su kuće druge osobe, koje točak ne crta, pa tamo ne; a tačka pokazana na točku obeležava svoje redove u tabelama — u tranzitima tabela trenutnih pozicija ide na spoljni prsten, u sinastriji tabela druge osobe na spoljni, a klijentova na unutrašnji. Na profilu klijenta i kod povezane osobe je od 1024 px točak levo, ispod gornje trake, a podaci rođenja i tabele desno (od 11. 12. 2026; dokument 02, „Tab ‚Birth data & chart‘ na laptopu“). Svaki natalni točak ima dugme za uvećan prikaz: isti točak u prozoru preko strane, sa legendom i svim tabelama, i po želji preko celog ekrana (od 11. 12. 2026; dokument 02). Dok se točak ponovo računa (drugi sistem kuća, drugi trenutak tranzita), točak je zatamnjen, a na njegovoj sredini stoji „Calculating…“ sa kružićem koji se okreće (bez okretanja kad korisnik traži manje pokreta). Zaglavlje kartice se pritom ne menja i ne prelama; ranije je ista poruka stajala u njemu (korisnik, 11. 12. 2026). Na konsultaciji karta ima svoj tab „Chart“, sa rasporedom kao na profilu klijenta (od 11. 12. 2026; dokument 02, „Konsultacije na laptopu“). U detalju termina u kalendaru „Show chart“ otvara uvećan prikaz preko kalendara, jer panel pored kalendara nema mesta za kartu (od 11. 12. 2026; ranije je karta u jednoj koloni rasla u panelu, a zalepljen točak tamo nije bio upotrebljiv). Isto važi i za mali točak neba na strani Sky calendar (tabela pozicija i aspekti između planeta; dokument 02) i za mali točak tranzita na dashboardu (lista „Before your next consultations“: red kontakta i klijent čiji je red; dokument 02).
- **Testovi tačnosti** (`HouseAccuracyTest`, tamo gde postoji `swetest`): ASC, MC i ARMC prema zvezdanom vremenu, nagibu ekliptike i nutaciji iz formula J. Meeus-a (*Astronomical Algorithms*, gl. 12 i 22); Equal, Whole Sign i Porphyry iz uglova; Placidus po definiciji — kuspide 11, 12, 2 i 3 dele polulukove na trećine, rešeno iteracijom. Sedam trenutaka od 1900. do 2039, obe hemisfere, od ekvatora do 64°N; izmereno odstupanje oko 0,3″, granica 1′. Iznad polarnog kruga (Tromsø, Longyearbyen, McMurdo i 66,6°N) Placidus i Koch uvek daju Porphyry, nikad grešku. Sideralni uglovi su pomereni za istu ayanamsu kao planete. Dan promene sata i dvosmisleno vreme pri vraćanju sata pokriveni su testovima kroz API, sa `FakeEngine`-om.

### Stanje posle Faze 7a

- **Tranziti** (`TransitService`): pozicije u izabranom trenutku (podrazumevano sada; iz termina i konsultacije njihovo vreme), geocentrično, u zodijaku workspace-a; svaka tranzitna planeta dobija natalnu kuću. API: `GET /clients/{id}/transits` i `GET /related-people/{id}/transits` sa `at` (lokalno vreme, npr. `2026-10-05T15:00`) i `timezone`; bez `at` — sada. Rezultat se ne upisuje u `chart_calculations`; kešira se samo natalna karta ispod.
- **Jedan poziv engine-a:** `series()` daje dnevni niz od 365 dana pre do 365 dana posle trenutka (731 dan), a srednji dan je sam trenutak. Nebo je isto za sve klijente, pa dashboard jednim nizom pokriva sve klijente nedelje. Prozor od ±180 dana propuštao je kontakte sporog Plutona, zato je ±365.
- **Kontakti:** tranzitna tela (Sunce–Pluton, Hiron, pravi čvor) prema natalnim telima i, uz poznato vreme, ASC i MC; bez srednjeg čvora, a kod nepoznatog vremena bez natalnog Meseca. Natalne tačke miruju, pa aplikujući ili separirajući zavisi samo od kretanja tranzita (i prema uglovima).
- **Dan tačnosti** za spore planete (Jupiter, Saturn, Uran, Neptun, Pluton, Hiron): gde potpisana razdaljina tranzita od natalne tačke prelazi ugao aspekta (sa obe strane, osim kod konjunkcije i opozicije), linearno između dnevnih uzoraka. Retrogradna petlja daje do tri datuma; ekran naglašava prvi sledeći, a ako ga nema, poslednji protekli.
- **Orbi za tranzite** (`workspaces.transit_orbs`, Settings → Chart & methods, menja vlasnik): 2° za konjunkciju, opoziciju, kvadrat i trigon, 1,5° za sekstil, manji aspekti isključeni (1° kad se uključe), bez dodatka za Sunce i Mesec. Privremene vrednosti, do validacionih razgovora.
- **Hiron** (fajl `seas_18.se1`, 0,2 MB) je u natalnoj karti i u tranzitima. Referentne vrednosti iz JPL Horizons dodate su u isti fixture, za istih devet trenutaka; odstupanje oko 1″. Natalne karte su se zbog nove liste tela jednom ponovo izračunale.
- **Prikaz:** tab „Transits“ na profilu klijenta i na strani povezane osobe — izbor trenutka i „Now“, trenutak u adresi strane (`?tab=transits&at=`); dvostruki točak (natalna karta unutra, tranziti na spoljnom prstenu, linije kontakata po tipu); tabela kontakata po orbu sa datumima tačnosti; tranzitne pozicije sa natalnom kućom. Iz detalja termina i sa konsultacije isti tab se otvara u njihovo vreme. Na profilu klijenta i kod povezane osobe od 1280 px točak je levo, a kontakti i planete desno; uz kontakt je u istoj ćeliji i da li se aspekt primiče ili odmiče. Točak ima dugme za uvećan prikaz sa kontaktima i planetama tog trenutka (od 11. 12. 2026; dokument 02, „Tab ‚Transits‘ na laptopu“). Dashboard: „Before your next consultations“ (dokument 02), od 11. 12. 2026 sa malim dvostrukim točkom za jednog klijenta — `GET /dashboard` uz kontakte svakog klijenta šalje i ono što točak crta od natalne karte (pozicije, Mesečev raspon, kuće, uglovi; bez aspekata, linije su kontakti) i tranzitne pozicije tog sata sa natalnom kućom.
- **Merenje (25. 9. 2026, lokalni Windows):** sam `swetest` za jedan trenutak traje ~17 ms, a 90 dana za 10 tela u jednom pozivu isto toliko; kroz Symfony Process jedan poziv traje ~210 ms (pokretanje procesa, ne proračun). Zahtev za tranzite jednog klijenta sa nizom od 731 dan: ~450 ms; drugi klijent u istom zahtevu ~6 ms. Linux nije meren.
- **Testovi:** `TransitsTest` (API sa `FakeEngine`-om), `TransitSearchTest` (datumi tačnosti, retrogradna petlja, prelaz preko 0° Ovna), Hiron u `SwissEphemerisReferenceTest`; na frontendu `lib/transits.js` u Vitest-u.

### Stanje posle Faze 7d

- **Kalendar neba** (`SkyCalendar`): za period od izabranog dana (7, 30, 90 ili 365 dana, celi dani na satu astrologa) — aspekti između dve planete (Sunce–Pluton, Hiron; konjunkcija, sekstil, kvadrat, trigon, kvinkunks, opozicija), stanice, ulasci u znak, mlad i pun Mesec, i retrogradni lukovi. API: `GET /sky` sa `from` (`YYYY-MM-DD`), `days` i `timezone`. Ne upisuje se nigde. Uz pozicije u trenutku „sada“ (ili na početku perioda) odgovor od 11. 12. 2026 nosi i aspekte između njih (`aspects`, `AspectCalculator::between` sa natalnim orbisima prakse i bonusom za svetla), za linije točka neba iznad tabele pozicija; Mesec je tu kao i u tabeli.
- **Dva poziva engine-a:** pozicije **po satu** kroz ceo period (godina = 8.761 trenutak) i **po danu** od godinu dana pre do godinu dana posle perioda (za retrogradne lukove). `series()` od 7d piše jedan red po trenutku (`swetest -hor`), jer `swetest` ne ispisuje više od 36.525 redova, a godina po satu u redu po telu bila bi ~96.000; korak kraći od dana zadaje se u minutima (`-s60m`), pa se niz ne pomera (godina po satu se u poslednjem trenutku slaže sa pojedinačnim proračunom na 10⁻⁶°).
- **Tačan trenutak:** oba tela se kreću, pa je aspekt trenutak koji se traži, ne stanje koje se proverava. Prati se *potpisana* razdaljina (lonA − lonB) umanjena za ugao aspekta — apsolutna razdaljina kod konjunkcije samo dodirne nulu i odbije se. Dani se pregledaju na promenu znaka, a u satu u kome se desila trenutak se interpolira linearno. Isto važi za stanice (brzina prelazi nulu), ulaske (dužina prelazi 30·k°) i mene (Mesec − Sunce prelazi 0° ili 180°). Skok razdaljine sa +180° na −180° nije prolaz. Dvostruki prolaz unutar jednog dana (planeta stane tačno na aspektu) se ne vidi; to je i dalje stanica na listi.
- **Provera tačnosti:** interpolacija po satu daje isti trenutak kao pretraga minut po minut (razlika ispod 0,01 min na pet aspekata). `SkyCalendarAccuracyTest` za mesec sa retrogradnim Merkurom i Venerom u trenutku svakog nađenog događaja ponovo računa pozicije i traži ugao aspekta, stanicu (|brzina| < 0,001°/dan), ulazak i menu unutar jedne lučne minute.
- **Retrogradni luk:** prolazi istog aspekta istog para pripadaju jednom luku kada su obe planete ostale unutar 30° od mesta prvog prolaza (retrogradna petlja je najviše ~20°) i razdaljina se vratila na aspekt, a ne obišla pun krug. Samo razdaljina nije dovoljna: Merkur se nikad ne udalji od Sunca, pa bi svi njihovi susreti bili „jedan luk“ (izmereno — 19 prolaza), a prvobitno pravilo prototipa (120 dana, 8°) propušta duge lukove sporih planeta (Uran–Pluton trigon 2026–2028 ima pet prolaza). Prolazi u periodu nose tačan minut, ostali dan iz dnevnog niza.
- **Mesec** je samo u menama; njegovih aspekata bilo bi ~130 mesečno (izmereno). Pravi čvor nije u kalendaru.
- **Merenje (25. 9. 2026, lokalni Windows, PHP sa Xdebug-om):** godina po satu iz `swetest`-a ~260 ms; ceo zahtev za 30 dana ~0,9 s, za godinu ~1,2 s iz komandne linije i ~2,5 s kroz lokalni Apache; od toga sama pretraga ~125 ms, ostalo su dva pokretanja `swetest`-a i čitanje izlaza. Memorija za godinu ~60 MB (pozicije kao liste brojeva po telu). Godina od 18. 10. 2026: 275 aspekata, 51 ulazak, 21 stanica, 25 mena, 26 lukova.
- **Testovi:** `SkyCalendarSearchTest` (izmišljeno nebo: aspekt između dve pokretne planete, konjunkcija, stanice, ulasci preko 0° Ovna, mene, samo period, luk naspram običnog ponovnog susreta), `SkyCalendarTest` (API sa `FakeEngine`-om: sat astrologa, podrazumevano danas, periodi, zodijak prakse, 503), `SkyCalendarAccuracyTest` i godina po satu u `SwissEphemerisReferenceTest` (samo gde postoji `swetest`); na frontendu `lib/sky.js` u Vitest-u. Aspekti uz pozicije: `SkyCalendarTest` meri orb iz poslatih pozicija, proverava granicu orbisa prakse i da isključen aspekt izostane.

### Stanje posle Faze 7e

- **Sinastrija** (`SynastryService`): natalna karta klijenta i karta povezane osobe ili drugog klijenta, obe iz `ChartService::natal` (keš `chart_calculations`, sistem kuća prakse). API: `GET /clients/{id}/synastry` sa `with_person` ili `with_client`. Poređenje se ne upisuje nigde.
- **Kontakti** (`AspectCalculator::betweenCharts`): svaka tačka druge osobe prema svakoj tački klijenta, tačka druge osobe prva. Tačke su iste kao za tranzite (`AspectCalculator::storedPoints`): tela bez srednjeg čvora, bez Meseca kod nepoznatog vremena, i ASC i MC uz poznato vreme. Za razliku od aspekata unutar jedne karte, par ASC–MC dve karte jeste kontakt. Obe karte miruju, pa `applying` ne postoji. Orbi su natalni orbi prakse (`aspect_orbs`), sa dodatkom za Sunce i Mesec (odluka korisnika, 25. 9. 2026).
- **Kuće:** planete i uglovi svake osobe u kućama druge (`Houses::numberFor` nad kuspidima druge karte); bez kuća druge karte kod nepoznatog vremena; Mesec osobe bez vremena nema kuću.
- **Kompozit** (`CompositeChart`, čist kod nad dve sačuvane karte):
  - tačka = sredina kraćeg luka (`midpoint`); tačno suprotne tačke imaju dve sredine, uzima se ona 90° posle prve;
  - ASC = sredina ascendenata; MC = ASC + polovina zbira udaljenosti MC-a od ASC-a u svakoj karti — tako MC ostaje iznad kompozitnog horizonta i kada bi sama sredina MC-ova pala 180° dalje (izmišljen primer u testu: ASC 0° / 170°, MC 270° / 100° → ASC 85°, MC 5°, a ne 185°);
  - kuće: kuspida *i* = sredina prvih kuspida + polovina zbira udaljenosti kuspide *i* od prve kuspide u svakoj karti, pa su kuće uvek u redu; kod kvadrantnih sistema to je sredina odgovarajućih kuspida, osim kada bi ona pala na suprotnu stranu. Whole Sign: znakovi od znaka kompozitnog ASC-a (sredina dve granice znaka nije granica). Različiti sistemi u dve karte (Porphyry iznad polarnog kruga): Porphyry iz kompozitnih uglova (`Houses::porphyry`, sada zajednički sa `FakeEngine`-om);
  - nepoznato vreme bilo koje osobe: bez uglova i kuća; Mesec je opseg — sredina je sredina dva Meseca (sredina opsega kod nepoznatog vremena), širina pola zbira oba opsega — i ne ulazi u aspekte;
  - tačnost vremena kompozita je manje sigurna od dve (`unknown`, pa `approximate`); tačke nemaju brzinu ni retrogradnost;
  - aspekti unutar kompozita: `AspectCalculator::between` po natalnim orbima, bez `applying`.
- **Merenje (25. 9. 2026, lokalni Windows, Apache sa Xdebug-om):** Ana i Marko (obe karte u kešu) — 57 kontakata po natalnim orbima, 18 aspekata u kompozitu; zahtev ~340 ms, od čega čitanje keširane karte ~290 ms (isto kao `GET /clients/{id}/chart`), samo poređenje ~50 ms. Od tih ~290 ms, ~218 ms bio je `swetest -h` za verziju engine-a u `fingerprint()` (deo `input_hash`), na svakom zahtevu. Popravljeno istog dana: verzija i kontrolni zbirovi se pamte u kešu aplikacije, pa je `/chart` sada ~90 ms, a sinastrija ~110 ms (lokalno, sa Xdebug-om).
- **Prikaz:** tab „Synastry“ (`SynastryPanel`): izbor osobe, „Synastry / Composite“, dvostruki točak (`ChartWheel` sa `outer` — isti prsten kao za tranzite, sada i sa ASC/MC druge osobe i Mesecom kao opsegom), lični kontakti, svi kontakti (prvih 20), pozicije svake osobe u kućama druge; od 1280 px točak levo, a tabele desno, i dugme za uvećan prikaz sa parom ispod naslova i svim tabelama otvorenog prikaza (od 11. 12. 2026; dokument 02, „Tab ‚Synastry‘ na laptopu“); kompozit sa točkom, pozicijama, kuspidima i aspektima i napomenom kako su kuće dobijene.
- **Testovi:** `CompositeChartTest` (izmišljene karte: sredina preko 0° Ovna i kod suprotnih tačaka, MC iznad horizonta i kuće u redu, Whole Sign, različiti sistemi, nepoznato vreme, tačke za aspekte), `SynastryTest` (API sa `FakeEngine`-om: osoba i drugi klijent, redosled i orbi, nepoznato vreme, nepotpuni podaci sa strane, natalni orbi odlučuju, bez poziva engine-a za keširane karte, 503, izolacija workspace-a), `betweenCharts` u `AspectCalculatorTest`; na frontendu `lib/synastry.js` u Vitest-u.

### Stanje posle Faze 8c2

- **Linux build:** `scripts/build-swetest.sh <direktorijum>` uz `SWISSEPH_SOURCE` (adresa zvaničnog repozitorijuma iz ugovora — nije u kodu, tačka 9) pravi delimičan git checkout na commit-u `aacf962` (1. 10. 2026): samo `*.c`, `*.h`, `Makefile`, `LICENSE` i tri fajla efemerida (~1,8 MB izvora + ~2 MB efemerida, a ne ceo repozitorijum od 831 MB). Git proverava sadržaj prema commit-u, fajlovi efemerida se proveravaju i SHA-256 vrednostima lokalnih kopija sa kojima su testovi rađeni (isti git hash kao u repozitorijumu), pa `make swetest`. U direktorijumu su `swetest`, `ephe/` i `LICENSE` (tačka 10). Program prijavljuje verziju 2.10.03, kao i Windows exe, koji je iz 2023; izvor ima ispravke iz 2023–2026.
- **CI:** GitHub Actions gradi `swetest` (keš po skripti) i pokreće ceo skup testova sa `SWETEST_PATH` i `EPHEMERIS_PATH`, pa `SwissEphemerisReferenceTest` (JPL Horizons, i Hiron), `HouseAccuracyTest` (Meeus) i `SkyCalendarAccuracyTest` sada rade i na Linux-u — prvi put 9. 10. 2026, svi zeleni. Bez secret-a (npr. fork) koraci se preskaču, a testovi rade sa `FakeEngine`-om kao ranije.
- **Merenje** (`php artisan ephemeris:benchmark`, medijana; isto se pokreće na serveru posle deploy-a novog engine-a):

| | Windows, lokalno (PHP sa Xdebug-om) | Linux, CI (PHP 8.3 bez Xdebug-a) |
|---|---|---|
| Natalna karta sa kućama | 216 ms | 1 ms |
| Niz za tranzite, 731 dan | 219 ms | 109 ms |
| Kalendar neba, 30 dana | 450 ms | 188 ms |
| Kalendar neba, 365 dana | 954 ms | 1.343 ms |

  Na Windows-u je skoro sve pokretanje procesa (~210 ms); na Linux-u ono skoro ne košta, pa je karta trenutna, a tranziti i kalendar zavise od količine izlaza i PHP pretrage (godina kalendara je na CI mašini sporija nego lokalno — slabiji procesor, isti kod). Na pravom serveru (CX33) meri se ponovo u 8d.

## Rezime obima

| Stavka | Procena |
|---|---|
| Faza 3 — pozicije | 1–2 nedelje |
| Faza 5 — puna karta | 2–3 nedelje |
| Faza 7 — tranziti | 1–2 nedelje |
| **Ukupno** | **4–7 nedelja + licenca** |

Za taj trošak proizvod prestaje da bude još jedan CRM.

## Otvorena pitanja

1. ~~Koja je aktuelna cena i uslovi komercijalne licence Swiss Ephemeris-a?~~ Rešeno 24. 9. 2026 — vidi „Detalji odluke“.
2. ~~Koji provajder geokodiranja daje i koordinate i IANA zonu po prihvatljivoj ceni?~~ Rešeno 24. 9. 2026 — lokalna kopija GeoNames.
3. Koji sistem kuća je podrazumevan po metodi, i da li astrolozi iz validacione grupe to potvrđuju? — *Privremeno, od Faze 5:* podrazumevani sistem je sa workspace-a, metode ga predlažu (zapadna Placidus, vedska i helenistička Whole Sign), a na ekranu karte može se izabrati drugi. Potvrđuje se u razgovorima.
4. Da li astrolozi žele mogućnost da menjaju orbe, ili je to nepotrebna složenost u prvoj verziji? — *Privremeno, od Faze 5:* orbi su podesivi od početka, sa podrazumevanim vrednostima iz „Stanja posle Faze 5“; od Faze 7a tranziti imaju svoj, uži skup („Stanje posle Faze 7a“). Razgovori mogu promeniti podrazumevane vrednosti, ne mehanizam.
5. Koliko je izvoz karte u PDF važan u odnosu na prikaz u aplikaciji?

Pitanja 3, 4 i 5 idu u validacione razgovore iz Faze 0.
