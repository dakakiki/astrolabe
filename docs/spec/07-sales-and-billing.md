# 7. Prodaja, paketi i Freemius billing

> Verzija 2. Izmene: billing je pomeren na Fazu 9, iza zatvorene bete; granice paketa vezane su za astrološke funkcije; dodata napomena o validaciji cena.
>
> **Izmena 25. 9. 2026 (odluka korisnika): Freemius umesto Paddle-a.** Freemius se već koristi za drugi proizvod iste radnje, pa su nalog i isplate na jednom mestu. Postavka se ne menja: provajder je Merchant of Record, aplikacija vodi sopstvenu projekciju pretplate potvrđenu događajima provajdera. Poređenje troškova je u sekciji „Troškovi“.
>
> **Izmena 13. 11. 2026 (odluka korisnika): bez zatvorene bete.** Pozivi i beta se uklanjaju; aplikacija se pušta odmah, sa otvorenom registracijom i ograničenim trialom od 14 dana bez kartice, posle kog je praksa samo za čitanje dok se ne izabere paket. Nema besplatnog paketa. Pravila su u sekciji „Trial“.
>
> **Izmena 2. 12. 2026 (odluke korisnika, sve preporuke osim mesta kupovine): pravila naplate.** Pakete razdvaja klijentski portal: Solo ima svu astrologiju i celu praksu, a Professional i portal sa brendiranjem. Studio se ne prodaje dok ne postoje timovi. Solo nema ograničenje broja klijenata. Paketi se predstavljaju na sajtu astrolabepractice.com, a tamo kupuje samo onaj ko želi odmah da plati. Astrolog koji je već registrovan (trial) prelazi na pretplatu u aplikaciji: dugme „Upgrade“ u gornjoj traci vodi u Settings → Billing, koji prikazuje pretplatu i uplate i otvara Freemius checkout za izabrani paket. Kupovina sa sajta se vezuje za praksu po adresi, a kada adresa nije ista, vlasnik je preuzima. Pretplata se obnavlja automatski; cene su u EUR bez PDV-a, bez garancije povraćaja. Rešena su i otvorena pitanja triala, statusi pretplate, čuvanje prakse bez paketa i prelazak na manji paket. Implementacija čeka korisnika. Pravila su u sekcijama „Trial“, „Raspored funkcija po paketima“, „Tok kupovine“, „Settings → Billing“ i „Subscription status i pristup“.

## Kada se ovo implementira

Integracija naplate je **P2 prioritet i pripada Fazi 9** prema izmenjenom dokumentu 04.

Prvobitni razlog pomeranja: naplata nema smisla pre nego što se potvrdi da neko želi da plati, pa je zatvorena beta (Faza 8) trebalo da radi bez naplate i bez kartice. **Od 13. 11. 2026 zatvorene bete nema**, pa trial i naplata moraju biti gotovi **pre puštanja** — bez njih trial istekne, a niko ne može da plati. Na pitanja koja je trebalo da reši beta sada odgovaraju prvi korisnici:

- da li su paketi ispravno postavljeni;
- koje funkcije stvarno razdvajaju Solo od Professional korisnika;
- da li je raspon cena realan za ovo tržište.

Koraci pre lansiranja sa kraja ovog dokumenta izvršavaju se u Fazi 9, pre puštanja. Rano se proverava da li postojeći Freemius nalog može da doda SaaS proizvod i da li trial može bez kartice (vidi „Otvorene provere“).

## Potvrđena poslovna postavka

> **Izmena 2. 12. 2026 (odluka korisnika): AstroLabe je vezan za korisnika kao fizičko lice** — Davor Kikindjanin, Srbija — a ne za preduzetničku radnju. Pružalac usluge u Terms, DPA i Privacy Policy je fizičko lice (verzije `2026-12-02`); kontakt `hello@astrolabepractice.com`, adresa se upisuje pred lansiranje. Na sajtu u footeru stoji „AstroLabe Practice“. Domen je već registrovan na korisnika lično (Namecheap). Da li fizičko lice sme da prodaje pretplatu bez registrovane delatnosti, kako se oporezuju Freemius isplate i na čije ime glase Freemius nalog, PayPal i licenca Swiss Ephemeris — pitanja za pravnika i knjigovođu (`docs/legal-review.md`, pitanja 30–36).

Prvobitna postavka (do 2. 12. 2026): komercijalna prodaja SaaS-a preko postojeće preduzetničke radnje u Srbiji, koja već ima devizni poslovni račun, bankovne instrukcije za međunarodni transfer i Freemius nalog za drugi proizvod, sa podešenim isplatama.

Freemius isplaćuje sredstva na **PayPal**, mesečno (odluka korisnika 2. 12. 2026: isplate ostaju na PayPal-u, kako su podešene u nalogu; ranije je ovde stajao devizni poslovni račun). Ne planiraju se nova pravna forma, strana firma ili novi račun samo zbog SaaS naplate.

## Jedini billing provider

Freemius je jedini planirani payment i subscription billing provider (do 25. 9. 2026 to je bio Paddle).

Ne planiraju se paralelne integracije sa:

- Paddle-om;
- Stripe-om;
- Lemon Squeezy-jem;
- PayPal-om kao direktnim merchant rešenjem;
- sopstvenom obradom kartica.

Freemius radi kao Merchant of Record i prema kupcu vodi checkout, naplatu (kartice i PayPal), PDV i porez na promet (EU, UK, SAD), billing dokumente, refund i chargeback procese. Pružalac usluge (od 2. 12. 2026 fizičko lice — vidi „Potvrđena poslovna postavka“) prima Freemius isplate i evidentira ih u Srbiji prema pravilima koja potvrde knjigovođa i pravnik.

## Prodajni model

Proizvod se prodaje kao periodična SaaS pretplata:

- mesečni billing;
- godišnji billing;
- godišnja cena odgovara približno deset mesečnih uplata;
- 14-dnevni besplatni trial, ograničen, **bez kartice** (odluka 13. 11. 2026; vidi „Trial“);
- nema trajnog free paketa — posle triala praksa je samo za čitanje dok se ne izabere paket;
- **automatska obnova** (odluka 2. 12. 2026): Freemius sam naplaćuje svaki mesec ili godinu, a otkazivanje važi od kraja plaćenog perioda;
- na početku **dva paketa**, Solo i Professional; Studio dolazi sa timovima (odluka 2. 12. 2026);
- cene su u **EUR bez PDV-a**: Freemius dodaje PDV kupcu iz EU i UK gde treba, a firma sa PDV brojem ga ne plaća (reverse charge); na sajtu piše „+ VAT where applicable“ (odluka 2. 12. 2026);
- **bez garancije povraćaja novca** — proba je trial bez kartice (odluka 2. 12. 2026; vidi „Subscription status i pristup“).

## Trial

Odluka korisnika, 13. 11. 2026 (sve preporuke prihvaćene):

- **Trajanje:** 14 dana od registracije prakse. Bez kartice i bez ikakvih podataka za plaćanje; kada trial istekne, ništa se ne naplaćuje.
- **Šta radi tokom triala:** sve funkcije, uz ograničenja:
  - najviše **5 klijenata** po praksi;
  - najviše **30 proračuna dnevno** — broji se samo pokretanje engine-a (nova ili izmenjena karta, drugi sistem kuća, tranziti, kalendar neba); otvaranje već izračunate karte se ne broji;
  - **bez snimanja:** nema snimka karte na konsultaciji ni izvoza karte u PDF;
  - **bez poziva klijenata u portal** (pa ni zakazivanja kroz portal) — mejlovi trećim licima idu tek sa plaćenim paketom.
- **Posle triala, bez plaćenog paketa:** praksa je **samo za čitanje** (status `expired`): prijava, pregled svega, izvoz svih podataka i brisanje prakse rade; dodavanje i izmene ne. Izbor paketa otvara praksu ponovo, sa svim podacima. Podaci se ne brišu zato što je trial istekao.
- **Brojanje (odluka 2. 12. 2026):** u 5 klijenata se broje i **arhivirani** (inače arhiva zaobilazi ograničenje); kartica tranzita na dashboardu **ne troši** dnevni broj proračuna; dan za brojanje je **kalendarski dan astrologa** (zona iz Settings → Regional).
- **Koliko se čuva praksa bez paketa (odluka 2. 12. 2026):** **90 dana** samo za čitanje, zatim se brisanje zakazuje kao u Fazi 8b — praksa je još 30 dana zatvorena, pa se trajno briše. Ukupno je to oko četiri meseca. Izbor paketa i tada vraća praksu sa svim podacima. Isto pravilo važi i posle završene plaćene pretplate (vidi „Subscription status i pristup“).
- **Mejlovi astrologu (odluka 2. 12. 2026):** 3 dana pre kraja triala; na dan isteka („praksa je sada samo za čitanje“); 14 i 3 dana pre nego što se zakaže brisanje; zatim mejlovi iz 8b (brisanje zakazano, praksa obrisana). Ovi mejlovi su u grupi „Always by email“ i ne isključuju se. Tokom triala aplikacija pokazuje baner sa brojem preostalih dana i vezom na izbor paketa.
- **Praksa samo za čitanje (odluka 2. 12. 2026):** sve staje osim mejlova o nalogu, trialu i pretplati. Nema podsetnika za termine i zadatke ni jutarnjeg mejla, a klijentima ne idu ni mejlovi ni push. Portal prakse je zatvoren („Your portal is not open at the moment“), a pristup klijenata je pauziran, ne opozvan — vraća se sa paketom, bez novih poziva. U isteklom trialu klijenata u portalu nema, jer trial ne dozvoljava pozive; pravilo je bitno za završenu plaćenu pretplatu.
- **Produženje triala (odluka 2. 12. 2026):** operater u adminu (Astrologists → „Extend trial“) produžava trial za **7 ili 14 dana**, uz razlog i ponovnu lozinku, kao kod ostalih akcija pomoći nalogu. Zapis ide u audit log, a astrolog dobija mejl. Poklon pretplate je kupon u Freemius-u, ne funkcija aplikacije.
- **Trial vodi aplikacija**, ne Freemius: počinje registracijom prakse i ne traži nikakve podatke za plaćanje. Ko kupi paket na sajtu pre registracije, preskače trial (vidi „Tok kupovine“).

Pozivi za registraciju ostaju (admin → Invitations, `invitations:send`), ali nisu uslov: popunjavaju adresu i beleže ko je pozvan. Registracija je otvorena (`REGISTRATION_MODE=open`); jedna IP adresa pravi najviše 5 naloga na sat.

## Početni paketi

| Paket | Mesečno | Godišnje | Namena | Prodaje se |
|---|---:|---:|---|---|
| Solo | 19 EUR | 190 EUR | Samostalni astrolog: sva astrologija i cela praksa | od lansiranja |
| Professional | 29 EUR | 290 EUR | Solo i klijentski portal sa brendiranjem | od lansiranja |
| Studio | 49 EUR | 490 EUR | Professional i više članova prakse | kada se naprave timovi |

Cene su u EUR bez PDV-a. Godišnja cena je deset mesečnih.

### Raspored funkcija po paketima

Odluka korisnika, 2. 12. 2026: **pakete razdvaja klijentski portal**. Sva astrologija i celo vođenje prakse su u Solo paketu, bez ograničenja broja klijenata. Naplaćuje se ono što astrolog nudi svojim klijentima.

| Funkcija | Trial (14 dana) | Solo | Professional | Studio (kasnije) |
|---|:-:|:-:|:-:|:-:|
| Klijenti | najviše 5, i arhivirani | neograničeno | neograničeno | neograničeno |
| Konsultacije, beleške, fajlovi, vremenska linija | da | da | da | da |
| Natalna karta, svi sistemi kuća, siderealni zodijak, podesivi orbi | da | da | da | da |
| Tranziti, kalendar neba, sinastrija i kompozit | da, uz 30 proračuna dnevno | da | da | da |
| Snimak karte na konsultaciji | — | da | da | da |
| Usluge, kalendar, termini, zadaci | da | da | da | da |
| Evidencija uplata klijenata | da | da | da | da |
| Podsetnici i obaveštenja astrologu | da | da | da | da |
| Izvoz i brisanje prakse | da | da | da | da |
| Klijentski portal: pozivi, deljenje, zakazivanje (Settings → Availability i Booking), PWA i push | — (bez poziva) | — | da | da |
| Brendiranje (ime, logo i boja koje klijenti vide) | da | — | da | da |
| Izvoz karte u PDF (natalna karta, tranziti, sinastrija, kompozit; od 4. 12. 2026) | — | — | da | da |
| Javna stranica za zakazivanje (od 4. 12. 2026) | — | — | da | da |
| Više članova prakse (timovi) | — | — | — | da |

Napušten je raniji predlog iz verzije 2: tranziti, podesivi orbi, puni izbor sistema kuća i PDF samo u Professional paketu, uz ograničen broj klijenata u Solo paketu. Astrolog bez tranzita ne može da pripremi konsultaciju, a ograničenje broja klijenata tera ga da briše podatke.

### Rizik cena i Studio paketa

Studio paket pretpostavlja postojanje astroloških studija sa više saradnika. **Odluka 2. 12. 2026: Studio se ne prodaje na početku**, jer timovi (članovi, uloge, dozvole, kalendar i rezervacije po astrologu) ne postoje. Na sajtu i u aplikaciji su samo Solo i Professional. Studio se dodaje kada se timovi naprave i kada razgovori ili prvi korisnici potvrde da studiji postoje.

Astrolozi su cenovno osetljiva grupa. Raspon 19–49 EUR treba proveriti u razgovorima pre nego što se fiksira.

## Troškovi

Stanje 25. 9. 2026, prema javnim cenovnicima:

- **Freemius:** 4,7% na cenu proizvoda (bez PDV-a) za SaaS (potvrđeno u nalogu 2. 12. 2026 — vidi „Stanje u Freemius-u“), plus troškovi obrade plaćanja, prosečno oko 3,5% na ceo iznos koji kupac plati; bez mesečne naknade. Procenat opada tek iznad 50.000 USD mesečno. Najmanja isplata 100 USD; isplate bankovnim transferom, Wise-om, Payoneer-om ili PayPal-om.
- **Paddle** (za poređenje): 5% + 0,50 USD po transakciji, sve uključeno.

Za kupca u EU sa 20% PDV-a: Solo mesečno (19 EUR) ~1,69 EUR kod Freemius-a naspram ~1,40–1,59 EUR kod Paddle-a; Solo godišnje (190 EUR) ~16,90 naspram ~10–12 EUR. Paddle je pri ovim cenama nešto jeftiniji; odlučila je prednost jednog naloga i već podešenih isplata. Stvarni troškovi obrade vide se u prodajama postojećeg Freemius naloga.

## Tok kupovine

Odluka korisnika, 2. 12. 2026: **paketi se predstavljaju na prezentacionom sajtu astrolabepractice.com, a kupovina na sajtu je samo za onog ko želi odmah da kupi.** Astrolog koji se već registrovao i koristi trial prelazi na pretplatu **u aplikaciji**: uvek dostupno dugme „Upgrade“ u gornjoj traci vodi ga u Settings → Billing, gde bira paket i plaća kroz isti Freemius checkout. Isto važi posle isteka i pri promeni paketa. Billing služi i za praćenje pretplate i uplata.

**Kupovina na sajtu (ko želi odmah da kupi):**

1. Posetilac u sekciji Pricing bira paket i period (mesečno ili godišnje); dugme otvara Freemius checkout za taj plan.
2. Kupac plaća u Freemius checkout-u (kartica ili PayPal). Freemius obračunava PDV i šalje račun.
3. Freemius šalje webhook događaj Laravel backendu. Backend proverava autentičnost i idempotentnost (način: „Otvorene provere“, tačka 3) i beleži kupovinu.
4. **Veza sa praksom — po adresi, uz preuzimanje:** kupovina se vezuje za praksu čiji vlasnik ima istu **potvrđenu** adresu kao kupac. Posle plaćanja Freemius vodi kupca u aplikaciju, na prijavu ili registraciju.
   - Ako adresa nije ista, prijavljeni vlasnik jednim klikom **preuzima kupovinu**. Aplikacija je pre toga proverava kod Freemius-a preko API-ja (link sam po sebi ne dokazuje ništa), a jedna kupovina pripada samo jednoj praksi.
   - Kupac bez naloga registruje se istom adresom, a paket je aktivan čim potvrdi adresu, bez triala.
   - Kupovina koju niko ne preuzme čeka u aplikaciji. Koliko dugo čeka i šta se tada dešava, odlučuje se pri implementaciji.

**Kupovina u aplikaciji (trial, posle isteka, promena paketa — samo vlasnik):**

5. Dugme **„Upgrade“** u gornjoj traci, ili baner, vodi u Settings → Billing. Tu vlasnik bira paket i period, a dugme otvara Freemius checkout za izabrani plan. Praksa i vlasnik su tada poznati unapred, pa nema vezivanja po adresi.

**Za oba puta:**

6. Iz potvrđenih Freemius događaja ažurira se lokalna projekcija pretplate prakse.
7. Pristup funkcijama zavisi samo od te projekcije.

Povratak korisnika na success URL nije dovoljan dokaz uspešne naplate.

Freemius integracija (checkout, prijem i provera događaja, projekcija pretplate) **preuzima se iz drugog projekta korisnika**, koji Freemius već koristi, i prilagođava modelu workspace-a i paketima iz ovog dokumenta — ne piše se od nule. Putanju do tog projekta korisnik daje na početku Faze 9.

## Customer Portal

Za billing self-service koristi se Freemius Customer Portal, gde korisnik može da:

- promeni način plaćanja;
- pregleda billing dokumente i istoriju porudžbina;
- promeni ili otkaže pretplatu;
- pregleda narednu naplatu;
- upravlja drugim funkcijama koje odobri Freemius konfiguracija.

Naša aplikacija prikazuje status i vodi korisnika do portala, ali ne prikuplja podatke kartice.

## Settings → Billing

Odluka korisnika, 2. 12. 2026. Sekcija je samo za vlasnika prakse; kada dođu timovi, članovi vide samo paket i status.

- **Paket i status:** trial sa brojem preostalih dana, aktivna pretplata, neuspela naplata, otkazana pretplata do datuma, ili praksa samo za čitanje do datuma brisanja. Uz to period i sledeća naplata.
- **U trialu:** brojači, npr. „Clients 3 / 5“ i „Calculations today 12 / 30“.
- **Uplate:** dan, paket i period, iznos sa PDV-om i link na račun kod Freemius-a.
- **Paketi:** Solo i Professional, mesečno ili godišnje, sa dugmetom koje otvara Freemius checkout za izabrani plan. Pri prelasku sa Professional na Solo aplikacija prvo kaže koliko klijenata ima pristup portalu (vidi „Subscription status i pristup“).
- **Preuzimanje kupovine** sa sajta kada adresa kupca nije adresa vlasnika (vidi „Tok kupovine“).
- **Link na Freemius Customer Portal:** kartica, računi i otkazivanje.

**Dugme „Upgrade“** (odluka korisnika 2. 12. 2026) je uvek dostupan ulaz u Billing:

- stoji desno u gornjoj traci, pored Feedback-a i zvonca, isticanom bojom, na svakoj strani i na telefonu, sa ikonicom i tooltip-om „Choose a plan and subscribe“;
- u trialu natpis nosi i preostale dane („Upgrade · 9 days left“), a u ostalim stanjima samo „Upgrade“;
- vidi ga **vlasnik** dok ima šta da kupi: u trialu, u praksi samo za čitanje, dok naplata nije uspela i u paketu Solo (prelazak na Professional). U paketu Professional dugmeta nema, jer Studio još ne postoji; Billing je tada u Settings.

Baneri u aplikaciji takođe vode u Billing: trial sa preostalim danima, naplata nije uspela, pretplata se završava, praksa samo za čitanje. Funkcija koje paket nema (npr. „Invite to portal“ u Solo paketu) vidi se sa oznakom paketa i vodi u Billing.

## Obavezni webhook slučajevi

Integracija mora najmanje obraditi:

- kreiranje pretplate;
- aktiviranje nakon potvrđene naplate;
- uspešnu obnovu;
- neuspelu naplatu;
- promenu paketa ili billing perioda;
- pauziranje;
- otkazivanje odmah ili na kraju perioda;
- istek triala;
- refund;
- promenu relevantnih customer podataka.

Konkretni Freemius event nazivi potvrđuju se prema aktuelnoj API dokumentaciji tokom implementacije.

## Subscription status i pristup

Statusi lokalne projekcije i njihov uticaj na praksu (odluke korisnika 2. 12. 2026):

- `trialing` — sve funkcije uz ograničenja triala, 14 dana; operater može da produži trial za 7 ili 14 dana (vidi „Trial“).
- `active` — pun pristup prema paketu; obnova je automatska.
- `past_due` — obnova nije naplaćena (npr. istekla kartica): pun pristup još **14 dana** dok Freemius ponavlja naplatu. Baner „Payment failed“ vodi na promenu kartice, a astrolog dobija mejl (Freemius šalje i svoje). Uspešna naplata odmah vraća `active`; posle 14 dana bez nje praksa prelazi u `expired`.
- `cancelled` — pretplata je otkazana: pun pristup do kraja plaćenog meseca ili godine, uz baner „Your subscription ends on …“, zatim `expired`. Ponovna kupovina vraća sve.
- `paused` — ako ga Freemius za SaaS ima, ponaša se kao `expired` dok se pretplata ne nastavi (pretpostavka razvoja; potvrđuje se pri implementaciji, vidi „Otvorene provere“).
- `expired` — praksa je **samo za čitanje** (pregled, izvoz, izbor paketa, brisanje prakse) i sve staje osim mejlova o nalogu, trialu i pretplati: nema podsetnika, mejlova ni push-a klijentima, a portal je zatvoren, uz pauziran pristup klijenata. Posle **90 dana** brisanje se zakazuje kao u Fazi 8b (30 dana zatvorena, pa trajno). Isto važi posle triala i posle plaćene pretplate. Mejlovi stižu na dan isteka i 14 i 3 dana pre nego što se zakaže brisanje.

Ostala pravila (odluke korisnika 2. 12. 2026):

- **Povraćaj novca:** nema obećane garancije povraćaja, jer je proba trial bez kartice. Refund odobrava operater ručno u Freemius-u kada ima smisla. **Pun refund** odmah prebacuje praksu u `expired`; delimičan (npr. pri promeni paketa) ne menja pristup. Pravo potrošača na odustanak (14 dana u EU) proverava pravnik (pitanje 23 u `docs/legal-review.md`).
- **Prelazak na veći paket** (Solo → Professional) važi odmah.
- **Prelazak na manji paket** (Professional → Solo) važi kada Freemius javi promenu. Portal prakse se tada **pauzira**, kao kod arhiviranog klijenta: nema prijave, rezervacija, mejlova ni push-a klijentima. Već zakazani termini ostaju u kalendaru astrologa. Pre prelaska aplikacija kaže koliko klijenata ima pristup portalu. Povratak na Professional vraća pristup bez novih poziva.

To su statusi lokalne projekcije; Freemius-ovi statusi i događaji se prevode na njih. Rok čuvanja i pravila povraćaja potvrđuje pravnik pre lansiranja (pitanja 23–25 i 28–29 u `docs/legal-review.md`).

## Payout i knjigovodstveni tok

- Freemius akumulira prodaju prema svom payout rasporedu (najmanja isplata 100 USD);
- isplata ide na PayPal, kao i za drugi proizvod na istom nalogu (podešavanje naloga; odluka korisnika 2. 12. 2026);
- payout izveštaji, obračuni ili druga raspoloživa dokumentacija čuvaju se za usaglašavanje, odvojeno po proizvodu;
- iznos primljen na PayPal usaglašava se sa Freemius payout izveštajem;
- domaće računovodstveno i poresko evidentiranje: kako za fizičko lice, potvrđuje knjigovođa (izmena 2. 12. 2026; ranije uz knjigovodstvo radnje).

## Otvorene provere

Pre Faze 9, u postojećem Freemius nalogu:

1. da li nalog može da doda proizvod tipa SaaS (ne WordPress dodatak) i sa kojim uslovima;
2. da li trial za SaaS može bez kartice (odlučeno 13. 11. 2026: trial je bez kartice);
3. kako se proverava autentičnost webhook događaja i koji su tačni nazivi događaja za pretplate — odgovor je verovatno već u integraciji drugog projekta;
4. (od 2. 12. 2026) da li checkout SaaS proizvoda na WordPress sajtu posle plaćanja može da vodi kupca u aplikaciju, i da li događaj nosi adresu kupca i broj kupovine koji aplikacija proverava preko API-ja (preuzimanje kupovine);
5. kako Freemius za SaaS menja paket (odmah uz srazmeran obračun ili od sledećeg perioda), da li postoji pauza pretplate (`paused`) i koliko dugo i koliko puta ponavlja neuspelu naplatu — sa tim se usklađuje rok od 14 dana za `past_due`;
6. da li Freemius dodaje PDV na neto cenu kao kod drugog proizvoda i da li se račun svake uplate može dobiti preko API-ja (lista uplata u Settings → Billing).

## Koraci pre lansiranja

1. U postojećem Freemius nalogu dodati SaaS proizvod za AstroLabe — **urađeno 2. 12. 2026** (vidi „Stanje u Freemius-u“).
2. Isplate: PayPal, mesečno, podešeno na nivou naloga i važi i za AstroLabe — **potvrđeno 2. 12. 2026**.
3. Kreirati planove i cene: Solo i Professional, mesečno i godišnje, u EUR bez PDV-a. Studio tek sa timovima. — **urađeno 2. 12. 2026**.
4. Podesiti pravila otkazivanja (do kraja plaćenog perioda) i povraćaja (bez garancije). Trial vodi aplikacija, ne Freemius. — Povraćaj („No refunds“) i plan bez triala **urađeni 2. 12. 2026**; otkazivanje se proverava na probnom checkout-u.
5. Preuzeti Freemius integraciju iz drugog projekta i integrisati checkout (sajt i Settings → Billing), preuzimanje kupovine i Customer Portal.
6. Na sajtu dodati dugmad za kupovinu u sekciji Pricing, ukloniti Studio paket i dodati napomenu „+ VAT where applicable“; „What happens when the trial ends?“ uskladiti sa rokom od 90 dana.
7. Implementirati proverene i idempotentne webhook-e.
8. Implementirati subscription autorizaciju po workspace-u (raspored funkcija, ograničenja triala, samo čitanje).
9. Testirati sve tokove u Freemius sandbox / test režimu.
10. Proveriti payout dokumente i usaglašavanje sa knjigovodstvom.
11. Prebaciti odvojenu production konfiguraciju i izvršiti kontrolisanu probnu kupovinu.

## Stanje u Freemius-u

Podešeno 2. 12. 2026 sa korisnikom, u njegovom Freemius nalogu (korisnik je potvrdio svako čuvanje; „No refunds“ je sačuvao sam).

- **Prodavnica AstroLabe** (store ID `23237`), adresa https://astrolabepractice.com. Odvojena je od prodavnice drugog proizvoda (CatalogOps), jer prodavnica nosi svoj naziv, link na Terms koji se vidi u checkout-u, Customer Portal i API ključeve. Logo je postavljen; link na Terms je upisan 2. 12. 2026: `https://astrolabepractice.com/legal/terms/` (strana sajta koja prikazuje tekst iz aplikacije).
- **Proizvod AstroLabe**, tip SaaS (product ID `47233`).
- **Planovi:** samo EUR, „No Trial“, bez obaveznog unosa kartice (trial vodi aplikacija). Professional ima „Include all Solo features“. Aplikacija prepoznaje paket po `unique name`-u ili ID-ju plana.

| Plan | Unique name | Plan ID | Pricing ID | Mesečno | Godišnje |
|---|---|---:|---:|---:|---:|
| Solo | `solo` | 83182 | 125992 | 19 EUR | 190 EUR |
| Professional | `professional` | 83183 | 125991 | 29 EUR | 290 EUR |

- **Povraćaj:** „No refunds“. Uz to Freemius kupcu prikazuje svoj standardni tekst, koji ulazi u njegove uslove prodaje: pun povraćaj u roku od 14 dana ako proizvod nije preuzet, posle toga po proceni. Tekst je pisan za proizvode koji se preuzimaju, pa ga treba pokazati pravniku (pitanja 23 i 28 u `docs/legal-review.md`).
- **Isplate** su podešene na nivou naloga, pa važe i za ovu prodavnicu: **PayPal, mesečno** — isplata 10. u mesecu, prag 100 USD, kupovina se potvrđuje dva meseca posle kupovine. Korisnik je 2. 12. 2026 odlučio da isplate ostaju na PayPal-u (sekcije „Potvrđena poslovna postavka“ i „Payout i knjigovodstveni tok“ su usklađene).
- **Provizija (provereno 2. 12. 2026):** posle dodavanja SaaS proizvoda strana Earnings naloga prikazuje „4.7% for SaaS and Apps, 7.0% for all others“. Za AstroLabe važi **4,7%**, kao u sekciji „Troškovi“; 7% je stopa za WordPress proizvod CatalogOps. Javni cenovnik Freemius-a (izmenjen 4. 10. 2026) navodi nov model: 3,8% + 0,50 USD po transakciji za sve vrste softvera, opada iznad 50.000 USD mesečno, a WordPress i šabloni plaćaju 2,3% više. Postojeći nalozi zadržavaju stari model („Keep your current plan“). Pri ovim cenama stari model je povoljniji za mesečne uplate (19 EUR: oko 0,89 naspram 1,17 EUR), a novi za godišnje (190 EUR: oko 8,93 naspram 7,67 EUR; 0,50 USD računato kao oko 0,45 EUR). Prelazak se za sada ne traži.
- **Logo i boje (2. 12. 2026, korisnik: „spremi i postavi logo na Freemius“, „ekran za plaćanje … sa bojama AstroLabe“):**
  - **Logo:** AstroLabe znak na tamnoplavoj podlozi, ceo kvadrat bez zaobljenih i providnih uglova (korisnik: zaobljena ikonica „ne leži dobro“), 300 × 300 px. Fajl je `brand/freemius/astrolabe-square-300.png` van repoa, isečen iz `public/icons/astrolabe-maskable-512.png`. Postavljen je kao ikonica proizvoda i logo prodavnice i vidi se uz paket u checkout-u.
  - **Boje:** u Plans → Customization → „Custom Checkout CSS file“ upisan je fajl `theme/astrolabe/assets/css/freemius-checkout.css` iz repoa sajta. Plava paleta checkout-a (`--fs-ds-blue-*`, dugmad i linkovi) zamenjena je AstroLabe indigo paletom iste svetline: dugme `#5a61e0`, hover `#4950c9`. Freemius traži HTTPS adresu, a sajt još nije na serveru, pa je adresa za sada jsDelivr, vezana za commit `2d0610a`. **Na lansiranju** se menja u `https://astrolabepractice.com/wp-content/themes/astrolabe/assets/css/freemius-checkout.css`.
- **Mejlovi kupcima (2. 12. 2026, korisnik: „uradi brendiranje mejlova logom i bojama“):** u Store → Emails → Styling postavljeni su:
  - logo sa natpisom: `theme/astrolabe/assets/logo/astrolabe-lockup-day-email.png` iz repoa sajta, PNG 505 × 115 jer mejl klijenti ne prikazuju SVG pouzdano, visina 48 px, alt „AstroLabe“;
  - boje svetle teme aplikacije: zaglavlje belo sa mesinganom linijom `#E5B25C` i naslovom `#10182B`; spoljna pozadina `#EEF0F5`; tekst `#3B475F`; linkovi `#3B46A8`; H2 traka `#F1F2FD`; primarno dugme `#5A61E0` kao u checkout-u; sekundarno `#E5E7FA` sa `#2F3A92`; upozorenje `#A83A52`.

  Logo za sada stiže preko jsDelivr-a (commit `861d226`); **na lansiranju** adresa se menja u `https://astrolabepractice.com/wp-content/themes/astrolabe/assets/logo/astrolabe-lockup-day-email.png`. Pošiljalac je i dalje `pay@freemius.com`, dok se ne podesi adresa domena sa DKIM-om.
- **Ostaje za implementaciju:** probni checkout (sandbox), webhook (traži adresu aplikacije), Customer Portal prodavnice i pravni tekstovi. API ključevi (Settings → API & Keys) idu samo u `.env` na serveru, nikad u repo.

## Stanje posle B1 (2. 12. 2026)

Korisnik je 2. 12. 2026 izabrao podelu na tri dela: **B1** (trial i paketi u aplikaciji), **B2** (Freemius) i **B3** (sajt). Freemius integracija se piše nova, po Freemius SaaS dokumentaciji, jer je drugi proizvod (CatalogOps) WordPress dodatak sa WordPress SDK-om koji se ne prenosi. B1 je urađen bez plaćanja; korisnik je pre commita video ekrane i odobrio ih.

**Šta radi:**

- **Pretplata prakse** su kolone na `workspaces` (dokument 05): `plan`, `subscription_status`, `trial_ends_at`, `current_period_ends_at`, `grace_ends_at`, `expired_at`, `subscription_notices`. Registracija pravi praksu u trialu od 14 dana. Status se čita kroz datume (`App\Support\Subscription\Subscription`), pa je trial koji je istekao pre minut odmah samo za čitanje, i pre nego što ga zabeleži komanda `subscriptions:sweep`.
- **Ograničenja triala:**
  - najviše 5 klijenata, uključujući arhivirane; isto važi za pretvaranje povezane osobe u klijenta;
  - najviše 30 proračuna dnevno po kalendaru astrologa. Zahtev se broji jednom, koliko god procesa engine-a pokrene. Ne broje se karta koja je već izračunata ni kartica tranzita na dashboardu;
  - bez snimka karte na konsultaciji i bez poziva u portal.

  Odbijanje je odgovor 403 sa kodom (`trial_client_limit`, `trial_calculation_limit`, `plan_feature_unavailable`). U aplikaciji se prikazuje kao poruka sa dugmetom „Plan & billing“.
- **Paketi:** Solo nema portal ni brendiranje; Professional ima sve. Brendiranje se odbija samo kada se menjaju ime za klijente, boja ili logo, pa ostala podešavanja prakse rade i na Solo paketu. U praksi bez paketa Professional (Solo, trial, samo za čitanje) portal je zatvoren: nema prijave, rezervacija, mejlova, push-a ni podsetnika klijentima. Pristup klijenata je pauziran, a ne opozvan, i vraća se sa paketom Professional.
- **Samo za čitanje** (`practice_read_only`): svaka izmena prakse se odbija, a čitanje, izvoz, brisanje prakse i prihvatanje uslova rade. I dalje rade i:
  - trajno brisanje klijenta na njegov zahtev (GDPR);
  - lična podešavanja obaveštenja i probni mejl;
  - Feedback;
  - zvonce (označavanje pročitanog).

  Podsetnici za termine, jutarnji mejl i mejl „New portal booking“ ne idu iz prakse koja je samo za čitanje.
- **`subscriptions:sweep`** (svakog sata, `hourlyAt(7)`): beleži istek, šalje mejlove, a posle 90 dana samo za čitanje zakazuje brisanje kao u 8b.
  - Mejlovi idu vlasniku čija je adresa potvrđena, samo mejlom, i svaki jednom (oznake u `subscription_notices`): 3 dana pre kraja triala; na dan isteka (posebno za trial, a posebno za paket); 14 i 3 dana pre zakazivanja brisanja.
  - Brisanje koje zakaže sistem ima svoj mejl, bez „možete otkazati“. Ne može se otkazati dugmetom „Cancel deletion“, već samo izborom paketa (B2).
  - Ako sweep kasni, šalje samo najbliže upozorenje.
  - Tekstove menja operater u Admin → Notifications.
- **Gornja traka:** dugme „Upgrade“ sa preostalim danima u trialu („Upgrade · 9 days left“; na užem ekranu samo „Upgrade“). Vlasnik ga vidi u trialu, u praksi samo za čitanje, posle neuspele naplate i na Solo paketu.
- **Baneri:** poslednja 3 dana triala, neuspela naplata, otkazana pretplata, praksa samo za čitanje (sa datumom zakazivanja brisanja).
- **Settings → Plan & billing** (`/settings/plan`, samo vlasnik):
  - status paketa;
  - u trialu brojači „Clients x / 5“ i „Calculations today x / 30“;
  - Solo i Professional, mesečno ili godišnje, sa „+ VAT where applicable“;
  - lista uplata, za sada prazna.

  Dugmad „Choose …“ su isključena („Payment opens soon“) dok ih B2 ne poveže sa Freemius-om. Podaci dolaze iz `GET /api/v1/subscription`.
- **Zaključane funkcije u interfejsu:**
  - kartica „Client portal“ na profilu klijenta prikazuje napomenu i dugme „Plan & billing“ umesto poziva;
  - snimak karte na konsultaciji je isključen, uz tooltip;
  - dugme „PDF“ na karti, tranzitima i sinastriji (od 4. 12. 2026) ostaje, sa katancem: klik pokazuje poruku sa dugmetom „Plan & billing“, bez zahteva serveru;
  - Branding na Solo paketu je zaključan, uz napomenu.
- **Admin:** na detalju astrologa se vidi paket i status, uz akciju „Extend trial“ za 7 ili 14 dana (razlog, ponovna lozinka, audit `trial_extended`, mejl astrologu bez razloga).
  - Trial koji traje produžava se od svog kraja.
  - Istekao trial (bez paketa) počinje ponovo od danas.
  - Praksa sa paketom ili praksa koja se zatvara dobija 409.
- **Audit:** `subscription_expired` (sistem) i `trial_extended`. Brojač proračuna (`workspace_calculation_days`) briše se posle 7 dana.

**Odluke razvoja (prijavljene korisniku 2. 12. 2026):**

1. Postojeće lokalne prakse dobile su trial od dana migracije. Na produkciji praksi još nema.
2. Trajno brisanje klijenta radi i u praksi samo za čitanje, jer zahtev klijenta za brisanje ne čeka paket.
3. Brisanje koje je zakazao sistem vraća samo izbor paketa.
4. Na Solo paketu i uklanjanje loga traži Professional; sačuvani logo ostaje i vraća se sa paketom Professional.
5. Mejl o produženju triala ne prenosi razlog operatera; razlog ostaje u audit log-u.
6. Baner o kraju triala pojavljuje se tek poslednja 3 dana; dugme „Upgrade“ dane pokazuje stalno.
7. Settings → Availability i Booking ostaju dostupni u trialu i na Solo paketu, a zaključani su samo pozivi i portal.

**Ostaje za B2:**

- Freemius checkout u Settings → Billing i na sajtu;
- provereni webhook-ovi koji pune pretplatu (`plan`, `current_period_ends_at`, `past_due` sa `grace_ends_at`, `cancelled`, refund);
- preuzimanje kupovine sa sajta;
- lista uplata;
- Customer Portal;
- izbor paketa otkazuje brisanje koje je zakazao sistem;
- kupovina pre registracije preskače trial.

Pre B2 korisnik upisuje sandbox ključeve u `.env` (nikad u chat).

## Stanje posle B2 (2. 12. 2026)

Freemius je povezan u aplikaciji. Integracija je napisana nova, bez paketa: Laravel `Http` klijent i Freemius-ov checkout skript sa CDN-a. Korisnik je pre commita video ekrane. Proveru je radio razvoj u lokalnoj aplikaciji, uz pravi Freemius sandbox: probna kupovina Solo mesečno sa test karticom 4242 na probnom nalogu u trialu.

**Šta radi:**

- **Ključevi:** u `.env` su `FREEMIUS_PRODUCT_ID`, `FREEMIUS_API_KEY` (Bearer token), `FREEMIUS_SECRET_KEY`, `FREEMIUS_PUBLIC_KEY` i `FREEMIUS_SANDBOX`. Posebnih sandbox ključeva nema. Probni režim je token u checkout-u, izračunat iz secret key-a, i postoji samo kada je `FREEMIUS_SANDBOX=true`; na produkciji je `false`. U testovima se pravi ključevi nikad ne čitaju.
- **Kupovina u aplikaciji** (Settings → Plan & billing; trial, samo za čitanje, istekla pretplata): „Choose Solo/Professional“ otvara Freemius checkout za izabrani paket i period. Adresa vlasnika je upisana i zaključana, a u probnom režimu stoji „Test mode — no real payment“. Posle plaćanja aplikacija proverava licencu preko Freemius API-ja: licenca mora postojati, a adresa kupca biti adresa vlasnika. Tek tada vezuje licencu za praksu i iz nje računa paket i status.
- **Pravila iz licence** (`FreemiusSync`, jedino mesto koje menja pretplatu):

| Licenca | Pretplata | Praksa |
|---|---|---|
| aktivna, ističe kasnije ili nema kraj | obnavlja se | `active` do isteka licence |
| aktivna | otkazana | `cancelled` do isteka licence |
| istekla | Freemius još pokušava naplatu | `past_due`: 14 dana punog pristupa od prve neuspele naplate, mejl „Payment failed“ jednom |
| istekla | ne obnavlja se | `expired` (samo za čitanje) od isteka |
| otkazana („Refund & Cancel“, kraj pokušaja naplate, ručno) ili obrisana | — | `past_due` dok traje grace, inače `expired` od sada |

- **Prelaz u paket:** izbor paketa iz triala ili iz prakse samo za čitanje briše oznake mejlova. Brisanje koje je zakazao sistem (posle 90 dana bez paketa) otkazuje se, uz mejl iz 8b.
- **Probni i pravi zapisi:** probne licence (`environment` = 1) važe samo u probnom režimu.
- **Nepoznat plan:** licenca za plan koji aplikacija ne zna ne menja ništa i beleži se u log.
- **Audit:** `subscription_changed` beleži samo stvarnu promenu.
- **Uplate:** posle svake provere uplate i povraćaji upisuju se u `subscription_payments`. Lista je u Plan & billing; „Invoice“ preuzima PDF računa preko aplikacije, pa token ne ide u pregledač.
- **Na plaćenom paketu:**
  - „Manage billing“ otvara Freemius Customer Portal (kartica, računi, otkazivanje) preko jednokratnog linka koji važi 5 minuta;
  - „Change plan“ vodi u portal na pretplate; Freemius odmah menja paket i računa razliku;
  - „Refresh“ ponovo čita licencu;
  - posle neuspele naplate dugme „Update your card“ vodi u portal.
- **Webhook-ovi** (`POST /api/v1/freemius/webhook`, na serveru):
  - proverava se potpis (`x-signature`, HMAC-SHA256 tela sa secret key-om);
  - događaj drugog proizvoda se zanemaruje;
  - isti događaj se obrađuje jednom (`freemius_events`);
  - obrada ide u pozadini: ponovo se čita licenca. `license.created` vezuje kupovinu sa sajta za praksu čiji vlasnik ima istu potvrđenu adresu, i to samo kada je takva praksa tačno jedna.
- **Kupovina sa sajta:** `/billing/claim` prima povratak posle kupovine sa Freemius potpisom. Prijavljeni vlasnik preuzima kupovinu za svoju praksu, a gost se prvo prijavi ili registruje i vrati na istu adresu. Ko kupi pre registracije, kupovinu dobija čim potvrdi adresu; trial tada odmah prelazi u paket.
- **Dostupno i bez plaćenog paketa:** sve rute za plaćanje rade i u praksi samo za čitanje i dok čeka brisanje. Ekran zatvorene prakse posle 90 dana bez paketa nudi „Choose a plan to keep your practice“.
- **Bezbednosna zaglavlja aplikacije** (portal ostaje strog):
  - CSP pušta `https://checkout.freemius.com` u `script-src` i `frame-src`;
  - `Cross-Origin-Opener-Policy: same-origin-allow-popups` (zbog PayPal prozora);
  - `Permissions-Policy` dozvoljava `payment` za checkout.
- **Podaci:** kupovine (`freemius_purchases`) i uplate (`subscription_payments`) brišu se sa praksom, a ne ulaze u izvoz prakse. Kupovine koje niko ne preuzme i zapisi webhook-ova brišu se posle 90 dana.

**Odluke razvoja (prijavljene korisniku 2. 12. 2026):**

1. Licenca bez datuma isteka je aktivna bez kraja.
2. Mejl „Payment failed“ ide ponovo pri svakoj novoj neuspeloj naplati, posle povratka u aktivan paket.
3. Ponovljena potvrda iste kupovine za istu praksu je uspeh, a ne greška; webhook ili potvrda adrese mogu stići prvi.
4. Pri prelasku sa Professional na Solo aplikacija prikazuje broj klijenata sa pristupom portalu.
5. Iznosi uplata su u evrima sa PDV-om (npr. 22,80).

**Pre puštanja, u Freemius-u (korisnik):**

- Webhooks → Listeners → „Add Webhook“ → `https://app.astrolabepractice.com/api/v1/freemius/webhook`, svi događaji;
- ~~Plans → Customization → „Redirect Checkout to a custom URL“ → `https://app.astrolabepractice.com/billing/claim`~~ — **upisano 2. 12. 2026** (korisnik: „možeš da dodaš … link za redirekciju posle kupovine“); važi samo za checkout otvoren kao strana (kupovina sa sajta), ne za prozor u aplikaciji;
- Store → adresa pošiljaoca mejlova kupcima: sada je navedena lična adresa korisnika, a predlog je adresa domena;
- ~~prodavnici dodati link na Terms i logo~~ — logo ranije, link na Terms **upisan 2. 12. 2026**: `https://astrolabepractice.com/legal/terms/` (Store → Settings → Terms & Conditions; ulazi u Freemius EULA i checkout);
- probne sandbox zapise (kupac `b1.trial.check@example.com`) korisnik može da obriše.

Lokalno PHP do Freemius API-ja stiže samo kada je Avast-ovo HTTPS skeniranje isključeno (greška sertifikata, `cURL error 60`); provera sertifikata u kodu ostaje uključena.

## Stanje posle B3 (2. 12. 2026)

Sajt (repo `astrolabe-website`, commit `28e2a68`) je urađen; korisnik je pre commita video ekrane.

- **Pricing:**
  - samo Solo i Professional;
  - svaki paket ima dugme „Buy Solo“ odnosno „Buy Professional“, koje otvara Freemius hostovani checkout (`https://checkout.freemius.com/product/47233/plan/{plan}/?billing_cycle=monthly&currency=eur`). Na sajtu nema ključeva ni sandbox tokena;
  - „Start your free trial“ ostaje glavni put;
  - napomena: „+ VAT where applicable“, godina košta kao deset meseci, automatska obnova, otkazivanje bilo kad;
  - Studio je u nacrtu, dok ne budu postojali timovi.
- **Opisi paketa:** urađeni po rasporedu iz ovog dokumenta.
- **FAQ:**
  - „What happens when the trial ends?“: samo za čitanje, izvoz, posle 90 dana zakazano brisanje uz još 30 dana;
  - „Can my clients sign in?“: portal je deo paketa Professional.
- **Podešavanja:** paketi imaju ACF polje „Freemius plan ID“, a Customizer ima „Freemius product ID“ (47233). Podrazumevani tekstovi u temi daju isto i novoj instalaciji.

Preusmeravanje „Redirect Checkout to a custom URL“ → `https://app.astrolabepractice.com/billing/claim` upisano je 2. 12. 2026; dok aplikacija nije na serveru, ta adresa ne odgovara, pa bi kupac sa sajta posle plaćanja video grešku (kupovinu ipak dobija kada se registruje istom adresom). Kupovinu ipak dobija kad se registruje istom adresom, jer je veže webhook ili potvrda adrese.

**Dopuna 3. 12. 2026** (korisnik: „ako posetilac odmah plati sa sajta … kako će da zna koji mu je nalog?“). Nalog je onaj sa adresom kojom je platio. Da bi kupac to znao pre i posle plaćanja, urađene su tri izmene (sve preporuke):

- **Sajt:** ispod dugmadi „Buy“ stoji „After a successful purchase, create your AstroLabe account with the same email address — your plan will be waiting for it.“ (ACF polje „Line under the Buy buttons“; prikazuje se samo kada paketi imaju dugme za kupovinu).
- **Aplikacija:** registracija posle strane `/billing/claim` unapred upisuje adresu kojom je kupac platio (polje `email` iz potpisanog Freemius povratka), uz napomenu ispod polja. Polje ostaje izmenljivo, jer preuzimanje kupovine proverava samo potpis.
- **Freemius:** mejl „New subscription“ ima odeljak „Your AstroLabe account“: „Sign in or create your account at app.astrolabepractice.com with this email address — your plan is waiting for it.“ Prijava u Freemius-ov Customer Portal ostaje isključena u mejlu posle kupovine, jer kartica, računi i otkazivanje idu iz aplikacije („Manage billing“).

Uočeno, nije menjano: ostala dugmad na sajtu nemaju ikonice. Ako pravilo „svako dugme ima ikonicu“ važi i za sajt, to je posebna izmena.
