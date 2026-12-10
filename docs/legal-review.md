# Pravni tekstovi — stanje i otvorena pitanja

Stanje **2. 12. 2026**. Ranije: 9. 10. 2026 (Faza 8c2, nacrti za pravnika), dopune 13. 11. 2026 (otvorena registracija i trial, pitanja 23–27) i 2. 12. 2026 (naplata, pitanja 28–29; pružalac je fizičko lice, tekstovi na sajtu, pitanja 30–36).

**Odluka korisnika 2. 12. 2026: pravnika nema** („nema advokata jer ne mogu da priuštim … sve ide kako si napisao“). Tekstovi su **konačni**, bez oznake nacrta. Pitanja ispod ostaju kao zapis rizika: šta bi pravnik proverio, i gde je tekst napisan po najboljem razumevanju razvoja.

## Šta postoji

| Dokument | Fajl | Na sajtu |
|---|---|---|
| Terms of Service | `resources/legal/terms.md` | `astrolabepractice.com/legal/terms/` |
| Data Processing Agreement (ugovor o obradi, čl. 28 GDPR / čl. 45 ZZPL) | `resources/legal/dpa.md` | `astrolabepractice.com/legal/dpa/` |
| Privacy Policy | `resources/legal/privacy.md` | `astrolabepractice.com/legal/privacy/` |

Dokumenti se čitaju na **sajtu**: strana prikazuje tekst koji aplikacija daje kroz javni API (`GET /api/v1/legal/{dokument}`), sa datumom poslednje izmene („Last updated …“). Svi linkovi u aplikaciji vode na sajt, stara adresa u aplikaciji (`app…/legal/terms`) preusmerava tamo, a isti link na Terms je u Freemius-u (prodavnica → Terms & Conditions). Ranije verzije (9. 10. i 13. 11. 2026) su samo u istoriji Git-a.

**Pružalac: fizičko lice — Davor Kikindjanin, Ive Lole Ribara 15, Melenci, Serbia**, `hello@astrolabepractice.com` („the Provider“, uz rečenicu da AstroLabe ne vodi firma). Licenca Swiss Ephemeris glasi na isto ime. Predstavnika u EU nema (odluka korisnika). Kako se isplate primaju (PayPal) se u tekstovima ne pominje — kupcu je bitno samo da naplatu vodi Freemius.

**Uloge:** astrolog je **rukovalac** podacima svojih klijenata, a pružalac je njegov **obrađivač**. Za podatke samog astrologa (nalog, prijave, audit log, pretplata) pružalac je rukovalac. Hetzner Online GmbH je podobrađivač (server, baza, backup i kopija backup-a, sajt, sandučić za slanje mejlova). Freemius, Inc. prodaje pretplatu kao merchant of record i za podatke o kupovini je zaseban rukovalac. Sajt svoje fontove služi sam (od 10. 12. 2026), pa IP adresu posetioca sajta ne dobija niko treći.

## Kako radi prihvatanje i izmena

- Pri registraciji astrolog štiklira: „I accept the Terms of Service and the Data Processing Agreement, and I have read the Privacy Policy.“ Bez toga nalog ne nastaje.
- Čuva se tabela `legal_acceptances`: dokument, datum teksta, vreme, IP adresa i pregledač, dok nalog postoji. Audit log beleži isti događaj (12 meseci).
- Ako se tekst promenio dok je formular bio otvoren, registracija se odbija i traži ponovno čitanje.
- **Izmena (odluka korisnika 2. 12. 2026):** menja se tekst u fajlu i datum `updated` u zaglavlju — **bez obaveštenja i bez ponovnog prihvatanja**. Terms (tačka 14) i Privacy (tačka 11) kažu da datum na vrhu pokazuje poslednju izmenu. Ostaje samo ono što tekstovi posebno obećavaju: najava promene cene 30 dana (Terms 9) i novog podobrađivača 30 dana mejlom (DPA 6, čl. 28 GDPR) — ručno.

## Upisane vrednosti (2. 12. 2026, bez pravnika)

- adresa pružaoca (Terms 1 i 16, DPA uvod, Privacy 1); bez predstavnika u EU;
- sud u **Zrenjaninu** (Terms 15), uz zaštitu prava i suda zemlje korisnika gde je propisana;
- ograničenje odgovornosti: veće od plaćenog za uslugu u poslednjih 12 meseci i **50 EUR** (Terms 13);
- rokovi: prekid usluge 30 dana, promena cene 30 dana, nov podobrađivač 30 dana, najava revizije 30 dana, izvoz posle smrti ili nesposobnosti pružaoca 30 dana;
- osoba za slučaj da pružalac umre ili trajno ne može da radi: „imenovana pismeno unapred“ (Terms 12, DPA 10) — **korisnik treba zaista da je imenuje** (pismo sa uputstvom i načinom pristupa, kod nje ili kod beležnika); ime se ne objavljuje;
- standardne ugovorne klauzule EK, modul 2, deo DPA-a po referenci, za pristup iz Srbije (DPA 9); Privacy 6 kaže da pružalac radi iz Srbije, a podaci ostaju u Nemačkoj;
- server logovi sajta najviše 14 dana (Privacy 4) — **podesiti na Webhosting-u pri podizanju sajta**;
- pravo potrošača na odustanak: samo opšta rečenica da obavezna prava ostaju (Terms 9);
- push servisi pregledača: opisani u DPA Prilogu 3, bez odluke da li su podobrađivači.

## Pitanja (zapis rizika — pravnika nema)

1. **Prenos podataka iz EU u Srbiju.** Podaci su na serverima u Nemačkoj, ali pružalac je u Srbiji, a Srbija nema odluku Evropske komisije o adekvatnosti. Pristup operatera iz Srbije (održavanje servera, baza) verovatno je prenos u treću zemlju za astrologe iz EU. U nacrtu DPA-a (tačka 9) predloženo je da Standardne ugovorne klauzule EK, modul 2 (rukovalac → obrađivač), budu deo DPA-a. Da li je to dovoljno, i šta još treba (procena uticaja prenosa)?
2. **Predstavnik u EU (čl. 27 GDPR).** Da li pružalac iz Srbije koji nudi uslugu astrolozima u EU mora da imenuje predstavnika u EU? Ako mora, ko i gde se navodi?
3. **Posebne vrste podataka.** Astrolozi u beleške mogu upisati podatke o zdravlju, uverenjima ili seksualnom životu klijenata. Nacrt odgovornost za pravni osnov i pristanak klijenata stavlja na astrologa (Terms 5, DPA 3). Da li je to dovoljno i da li je potrebna dodatna mera (npr. upozorenje u aplikaciji)?
4. **Obaveštenje klijentima astrologa (čl. 13/14).** Da li AstroLabe treba astrolozima da ponudi šablon obaveštenja za njihove klijente?
5. **Rokovi čuvanja** (odluke iz 8b): obrisano 30 dana, audit log 12 meseci, brisanje prakse posle 30 dana, izvoz 7 dana, backup 14 dana, logovi grešaka 14 dana. Zapis o prihvatanju se čuva dok nalog postoji, a brisanjem naloga nestaje. Treba li ga čuvati duže (zastarelost potraživanja)?
6. **B2B.** Terms polaze od toga da su astrolozi profesionalci koji uslugu koriste u poslu, a ne potrošači. Važi li to i za astrologe koji rade bez registrovane delatnosti? Šta onda važi od zaštite potrošača?
7. **Ograničenje odgovornosti** u skladu sa Zakonom o obligacionim odnosima (namera i krupna nepažnja se ne mogu isključiti — tako je i napisano).
8. **Kolačići.** Aplikacija koristi samo neophodne kolačiće (sesija, XSRF, „Keep me signed in“) i lokalno pamti temu, bez analitike i bez sadržaja sa drugih domena. Zato nema banera za saglasnost. Da li je to u redu po ZEK-u i ePrivacy pravilima?
9. **Rok za obaveštenje o povredi podataka** prema astrologu: u nacrtu 48 sati (astrolog onda ima 72 sata prema nadzornom organu).
10. **Revizije** (DPA 11): jednom godišnje, uz najavu, o trošku astrologa, a pisana dokumentacija može zameniti reviziju na licu mesta.

### Klijentski portal (Faza 9a, 9. 10. 2026)

Klijenti astrologa mogu, uz poziv astrologa, da se prijave u portal prakse (adresa e-pošte, link ili kod na mejl, bez lozinke) i vide svoje termine i ono što im je astrolog izričito podelio. Astrolog ostaje rukovalac, AstroLabe obrađivač — portal je deo usluge iz DPA-a. Pitanja:

11. **DPA Prilog 1:** treba li navesti i podatke naloga portala (adresa e-pošte klijenta, ime za pozdrav, vremenska zona, sesije sa IP adresom i pregledačem, vreme poslednje posete koje astrolog vidi)?
12. **Obaveštenje za korisnike portala:** treba li kratko obaveštenje o privatnosti na strani prijave i poziva (rukovalac je praksa, AstroLabe obrađivač, samo neophodni kolačići — sesija i XSRF, bez analitike)? Ko ga piše — mi ili astrolog (šablon)?
13. **Mejlovi klijentu:** poziv navodi ime prakse i ime astrologa koji poziva; mejl za prijavu ne navodi praksu. Da li je sadržaj u redu (posebno ime prakse — za neke klijente i sama veza sa astrologom može biti osetljiva)? Isto pitanje važi za buduće podsetnike i push poruke (9b, 9c).
14. **Rokovi čuvanja portala:** tokeni za prijavu 1 dan, završeni pozivi 30 dana, sesije 30 dana bez aktivnosti, nalog portala bez aktivne veze 30 dana posle poslednjeg opoziva; trajno brisanje klijenta odmah briše i njegov nalog portala ako nema drugih veza. Audit log zadržava radnje klijenta (bez sadržaja) 12 meseci, uz broj naloga, bez adrese.
15. **Jedan nalog, više praksi:** ista adresa može imati pristup kod više astrologa (svaki je posebno pozvao). Praksa ne vidi da klijent ima pristup kod druge. Da li je ovo „zajednički“ podatak dve prakse (dva rukovaoca) ili naš (obrađivač za obe)?

### Zakazivanje u portalu (Faza 9b, 15. 10. 2026)

Klijent sa pristupom portalu sam zakazuje, pomera i otkazuje termine u okviru pravila prakse; astrolog dobija mejl o tome (bez imena klijenta), a klijent mejlove o svojim terminima i podsetnik dan ranije. Ništa se ne plaća u portalu — cena usluge je samo informacija. Pitanja:

16. **Mejlovi klijentu o terminima:** rezervacija ili „zahtev primljen“, potvrda, odbijanje (sa porukom prakse), pomeranje, otkazivanje i podsetnik dan ranije navode **ime prakse**, uslugu, online / uživo, dan i vreme u zoni klijenta i rok za izmene u portalu; idu samo dok klijent ima aktivan pristup portalu. Da li je sadržaj u redu (nastavak pitanja 13 — veza sa astrologom može biti osetljiva)? Treba li mejl da navede i kontakt podatke prakse (sada ih nema)?
17. **Poruka klijenta astrologu** (`client_note`, do 1.000 znakova uz rezervaciju) i poruka uz otkazivanje (do 500): slobodan tekst koji klijent sam piše i u koji može upisati zdravstvene ili druge osetljive podatke. Vidi ih samo astrolog (portal ih ne prikazuje ponovo, mejl astrologu ih ne prenosi); čuvaju se uz termin, ulaze u izvoz prakse i brišu se sa klijentom. Da li je ovo podatak o klijentu kao i beleške astrologa (rukovalac astrolog, DPA Prilog 1), i treba li upozorenje uz polje (kao pitanje 3)?
18. **Podsetnik za termine koje unosi astrolog:** klijent sa pristupom portalu dobija podsetnik 24 h pre i za termine koje je astrolog sam upisao (ne samo za one iz portala); isključuje ga sam u Profile, a astrolog to ne bira. Da li je to u redu kao obrada u ime astrologa (rukovaoca), ili astrolog treba da može da isključi podsetnike za svoju praksu?
19. **Radno vreme i odsustva članova:** svaka osoba u praksi unosi svoje radno vreme i odsustva sa privatnom beleškom (npr. razlog odsustva). Vidi ih samo ta osoba, ali ulaze u izvoz prakse (sa imenom i adresom osobe) koji preuzima vlasnik, a prošla odsustva se za sada ne brišu. Da li je to u redu za članove tima (podaci o radu druge osobe) i koliki rok čuvanja treba za prošla odsustva?

### PWA za klijente i web push (Faza 9c, 15. 10. 2026)

Portal se može instalirati kao aplikacija; ništa o klijentu se ne čuva na uređaju (service worker čuva samo statične fajlove i stranu „offline“). Klijent na svakom uređaju posebno može uključiti obaveštenja (web push) za iste događaje kao mejlovi iz 9b i bira kanal: mejl, push ili oba. Pitanja:

20. **Tekst obaveštenja na zaključanom ekranu:** push je opšti — naslov kao „Appointment reminder“ ili „Booking confirmed“ i vreme („Tomorrow at 2:00 PM“), **bez imena prakse**, usluge i poruka; dodir otvara portal. Da li je to dovoljno diskretno, ili i vreme treba izostaviti? Da li se sme dodati ime prakse (dokument 12 je to ostavio pravniku)?
21. **Push servisi pregledača kao primaoci:** poruka ide preko servisa proizvođača pregledača (Google FCM za Chrome / Android, Apple za Safari, Mozilla, Microsoft za Edge). Sadržaj je šifrovan za uređaj (servis ga ne može pročitati), ali servis vidi adresu pretplate, vreme i veličinu poruke. Da li su ti servisi podobrađivači koje treba navesti u DPA (Prilog 2) i u obaveštenju za korisnike portala, ili je to prenos koji klijent sam bira uključivanjem obaveštenja u svom pregledaču?
22. **Podaci o uređaju:** za svaki uređaj sa uključenim obaveštenjima čuvamo adresu pretplate i ključeve pregledača, opis pregledača (user agent) i vreme poslednjeg slanja; brišu se odjavom, „Sign out everywhere“, istekom sesije (30 dana), opozivom pristupa bez druge prakse i brisanjem naloga. Ne ulaze u izvoz prakse. Da li ih treba navesti u DPA Prilogu 1 (uz podatke naloga portala, pitanje 11)?

### Otvorena registracija i trial (13. 11. 2026)

Zatvorene bete nema: svako može da napravi nalog i dobija trial od 14 dana bez kartice, sa ograničenjima (5 klijenata, 30 proračuna dnevno, bez snimka karte na konsultaciji i bez poziva klijenata u portal); posle triala bez paketa praksa je samo za čitanje (pregled, izvoz, brisanje). Naplata ide preko Freemius-a kao prodavca (merchant of record) — pravila naplate se upisuju u Terms kada naplata bude napravljena. Nova verzija Terms (`2026-11-13`, tačke 2, 6, 7 i 8) to opisuje.

23. **Potrošač ili privrednik:** Terms kažu da astrolog koristi AstroLabe u svom poslu, ne kao potrošač. Sa otvorenom registracijom može se registrovati i potrošač (npr. astrolog-hobista). Da li je izjava dovoljna, treba li polje „koristim u poslovne svrhe“, i šta važi za pravo na odustanak od ugovora na daljinu (14 dana u EU) ako se registruje potrošač?
24. **Trial bez kartice i prelazak na plaćanje:** trial se završava bez naplate i bez automatskog produženja; plaćeni paket bira astrolog sam kroz checkout prodavca. Šta Terms moraju da kažu o trialu, ceni, obnovi, otkazivanju i povraćaju, i kako to podeliti sa uslovima prodavca (Freemius kao merchant of record prema kupcu)?
25. **Čuvanje prakse posle triala:** praksa bez paketa ostaje samo za čitanje. Koliko dugo smemo da je čuvamo pre brisanja? Odluka korisnika od 2. 12. 2026: 90 dana samo za čitanje, zatim 30 dana zatvorena pa trajno brisanje, isto i posle kraja plaćene pretplate; mejlovi idu na dan isteka i 14 i 3 dana pre zakazivanja brisanja. Da li je rok u redu i da li to treba da piše u Terms, DPA i Privacy Policy? U njoj su podaci klijenata astrologa.
26. **Ograničenje registracija po IP adresi:** IP adresa se čuva sat vremena u kešu da bi jedna adresa napravila najviše 5 naloga na sat. Da li je postojeći red o bezbednosnim zapisima u Privacy Policy dovoljan?
27. **Više naloga za duži trial:** Terms (tačka 6) zabranjuju otvaranje više naloga radi dužeg triala. Da li je to u redu formulisano i šta smemo da uradimo kada to primetimo (suspenzija, brisanje)?

### Naplata (2. 12. 2026)

Pravila naplate su dogovorena (dokument 07) i napravljena (B1, B2, B3). Paketi se kupuju na sajtu astrolabepractice.com ili u aplikaciji (Settings → Plan & billing), preko Freemius-a kao prodavca (merchant of record). Pretplata se obnavlja automatski, a otkazivanje važi od kraja plaćenog perioda. Posle 14 dana neuspele naplate, na kraju otkazane pretplate i posle punog refunda praksa je samo za čitanje, kao posle triala. Sve to je od 2. 12. 2026 u Terms (`2026-12-02`, tačke 8–10) i Privacy Policy (tačke 2, 5 i 7).

28. **Povraćaj novca bez garancije:** ne obećavamo garanciju povraćaja, jer je proba trial bez kartice. Refund odobravamo ručno kroz Freemius, a pun refund odmah stavlja praksu u samo čitanje. Kako to napisati u Terms uz Freemius-ova pravila, i kako se slaže sa pravom potrošača na odustanak (pitanje 23)?
29. **Kupovina na sajtu i veza po adresi:** Freemius nam šalje adresu kupca i podatke o kupovini. Praksu tražimo po potvrđenoj adresi vlasnika, a kada adresa nije ista, vlasnik preuzima kupovinu u aplikaciji; kupovina koju niko ne preuzme čeka. Šta Privacy Policy treba da kaže o Freemius-u kao izvoru i primaocu podataka (kupac, računi, PDV broj)? Koliko smemo da čuvamo kupovinu koju niko nije preuzeo? Da li kupovina pre registracije traži nešto posebno, s obzirom na to da se Terms prihvataju tek pri registraciji?

### Pružalac je fizičko lice (2. 12. 2026)

Korisnik je odlučio da AstroLabe bude vezan za njega kao fizičko lice, a ne za preduzetničku radnju. Terms, DPA i Privacy Policy (`2026-12-02`) navode Davora Kikindjanina kao pružaoca, rukovaoca (podaci astrologa) i obrađivača (podaci klijenata astrologa). Pitanja:

30. **Sme li fizičko lice da pruža plaćenu uslugu:** pretplatu prodaje Freemius, Inc. kao prodavac (merchant of record), a pružalac dobija isplate preko PayPal-a. Zakon o elektronskoj trgovini (čl. 3) pružaoca definiše kao „pravno ili fizičko lice“; u istraživanju je jedno čitanje pomenulo da pružalac koji to radi kao delatnost treba da bude registrovan — proveriti. Freemius sam kaže da se može prodavati kao pojedinac, bez firme i PDV registracije. Da li je ipak potrebna registrovana delatnost u Srbiji (preduzetnik, paušalno oporezivanje), i kako se isplate oporezuju (za knjigovođu)? Na čije ime treba da glase Freemius nalog, PayPal i licenca Swiss Ephemeris, da bi se slagali sa Terms?
31. **Adresa u tekstovima:** Zakon o elektronskoj trgovini (čl. 6) traži ime i prezime, **sedište**, kontakt (i e-poštu), upis u registar i PIB ako postoje — trajno i direktno dostupno; GDPR (čl. 13) traži identitet i kontakt. U EU se za istu obavezu (npr. nemački § 5 DDG) traži adresa na kojoj se mogu primiti sudska pismena — poštanski pregradak nije dovoljan, a c/o adresa samo ako se tamo zaista može uručiti. Mora li to biti kućna adresa, ili može adresa za prijem pošte (npr. kancelarija advokata ili coworking sa ovlašćenim primaocem)? JMBG se nigde ne navodi. Domen je registrovan sa skrivenim podacima (Domain Privacy) — korisnik ne želi nepotrebno izlaganje.
32. **Lična odgovornost:** fizičko lice odgovara celom imovinom. Terms 13 sada ima stepenovano ograničenje (bez ograničenja za namernu i krupnu nepažnju i povredu života i zdravlja; za laku nepažnju samo bitne obaveze i predvidiva šteta; inače najviše veće od plaćenog u 12 meseci i [50 EUR]). Da li je to dovoljno i da li važi prema astrolozima iz EU, i da li preporučujete osiguranje (profesionalna odgovornost, sajber)?
33. **Kontinuitet:** šta se dešava sa podacima praksi ako pružalac umre ili trajno ne može da radi? Nacrt (Terms 12, DPA 10) predviđa osobu koju pružalac unapred pismeno imenuje: obaveštava astrologe, drži izvoz otvoren bar [30] dana, zaustavlja naplatu i zatim briše podatke, uz obavezu poverljivosti i pristup samo za te korake (uzor: terapeuti koji rade kao fizička lica i imaju „kliničkog izvršioca“). Da li je to izvodljivo i dovoljno, kako se ta osoba ovlašćuje (pristup serveru, backup ključ) i da li je treba navesti po imenu u DPA?
34. **Freemius kao prodavac:** Terms 9 sada razdvaja ugovor o usluzi (sa pružaocem) od kupovine (sa Freemius-om, po njegovim uslovima prodaje), uz napomenu da prava prema pružaocu ostaju. Freemius kupcu daje svoj EULA i „Terms of Sale“ za proizvod, u koje ulazi naš link na Terms (sa uslovima njujorškog prava i arbitraže za kupovinu). Treba pregledati Terms of Sale koje Freemius generiše baš za AstroLabe (proizvod 47233) i uskladiti Terms 9 (obnova, otkazivanje, povraćaj, promena cene), kao i Freemius-ov standardni tekst o povraćaju. Privacy navodi Freemius kao zasebnog rukovaoca sa obradom van EU — da li je to dovoljno?
35. **Predstavnik u EU (čl. 27 GDPR)** — pitanje 2, sada za fizičko lice iz Srbije koje nudi uslugu astrolozima u EU i obrađuje i posebne vrste podataka (beleške).
36. **Tekst na sajtu, izvor u aplikaciji:** sajt (WordPress) prikazuje tekst koji daje aplikacija, sa kešom od 10 minuta; prihvatanje se beleži u aplikaciji sa verzijom. Da li je to dovoljan dokaz šta je prihvaćeno? Privacy (tačka 4) sada pokriva i posetioce sajta (bez kolačića, fontovi sa samog sajta, server logovi [14] dana) — da li sajtu treba poseban tekst?

**Uporedni primeri (istraživanje 2. 12. 2026).** Male online usluge koje vodi jedna osoba, sa prodavcem (merchant of record):

- **UltraWideo** (uw.wtf) — fizičko lice iz Srbije: samo ime i e-pošta, bez adrese; Lemon Squeezy; srpsko pravo uz zaštitu potrošača iz njihove zemlje; ograničenje veće od plaćenog u 12 meseci ili 50 EUR.
- **Planim Time** (time.planim.app) — preduzetnik (PR) iz Beograda; Paddle; navodi Poverenika i nadzorni organ u EU.
- **Convertessa** (convertessa.app) — preduzetnik iz Gruzije: puna kućna adresa; Paddle („online reseller“); predstavnik u EU „u postupku imenovanja“.
- **CADFaber** (cadfaber.com) — fizičko lice iz Nemačke: Impressum sa c/o adresom servisa (pravno sivo); stepenovano ograničenje odgovornosti; Lemon Squeezy.
- **Novumdraft** (novumdraft.app) — nemački preduzetnik: ugovor o usluzi sa njim, kupovina sa Paddle-om; izvoz 30 dana posle kraja ugovora, pa brisanje.
- **Infinicons** (thomasmirnig.com) — austrijski preduzetnik: puna adresa; Lemon Squeezy kao zaseban rukovalac.
- PopClip, Marked, GoatCounter — primeri bez adrese u tekstu (u EU nije u skladu sa obavezom identifikacije).

U nacrte je odatle uneto: odvojen ugovor o usluzi i kupovina kod Freemius-a (Terms 9), zaštita potrošača iz zemlje korisnika (Terms 15), stepenovano ograničenje odgovornosti sa donjim pragom (Terms 13), „nije arhiva — čuvajte svoj izvoz“ (Terms 11), osoba za kontinuitet (Terms 12, DPA 10), najava nove verzije Terms [14] dana (Terms 14) i mesto za predstavnika u EU (Privacy 1). Kontinuitet niko od primera nema; uzor su terapeuti (npr. craigleetherapy.co.uk, „continuity arrangements“). Najavu nove verzije i mesto za predstavnika u EU je korisnik posle ukinuo (vidi ispod).

**Odgovori korisnika (2. 12. 2026):** pravnika nema i tekstovi idu kako su napisani; adresa Ive Lole Ribara 15, Melenci (31); licenca Swiss Ephemeris na lično ime, a PayPal se nigde ne pominje (30); predstavnika u EU nema (2 i 35); izmena tekstova bez obaveštenja i ponovnog prihvatanja (samo novi datum). Osoba za kontinuitet (33) se imenuje privatno, van tekstova. Pitanja 1, 3–29, 30 (registracija delatnosti i porez), 32, 34 i 36 ostaju otvorena kao rizik.

### Javna stranica za zakazivanje (4. 12. 2026)

Astrolog (Professional, portal otvoren, zakazivanje uključeno) može da uključi javnu stranicu `portal.astrolabepractice.com/book/<slug>`. Osoba koja još nije klijent bira uslugu, vreme, online / uživo i zonu, upisuje ime (prezime nije obavezno), mejl i poruku (nije obavezna); zahtev beleži IP adresu i pregledač. Ništa ne ide praksi dok osoba ne potvrdi adresu linkom ili kodom iz mejla (30 minuta; mejl navodi praksu, uslugu i vreme, bez imena i poruke). Zahtev se briše **dan** posle nastanka, potvrđen ili ne; IP se sat vremena drži u brojaču zahteva (ograničenja po adresi, IP-u i praksi); audit log beleži zahtev i potvrdu (vreme, IP, pregledač, usluga — bez imena, mejla i poruke) 12 meseci. Posle potvrde osoba je klijent prakse (Lead) sa pristupom portalu, a zahtev termin koji astrolog ručno potvrđuje.

Upisano u tekstove (`2026-12-04`, korisnik: „updejtuj“): **Privacy** — pasus „A practice's public booking page“ u uvodu (podaci, rokovi, rukovalac je praksa); **DPA** — uvod, tačke 2 (uputstvo: uključivanje stranice), 3 (obaveštavanje i tih osoba), 10 (rok od dana), Prilog 1 (osobe, podaci, posebne vrste u poruci, svrha) i Prilog 2 (potvrda adrese, ograničenja, audit, mejl bez imena i poruke, rok). Pitanja:

37. **Ko je rukovalac pre potvrde:** tekstovi kažu da je i za nepotvrđen zahtev rukovalac praksa, a pružalac obrađivač. Osoba u tom trenutku nema nikakav odnos sa praksom, a praksa nepotvrđen zahtev ne vidi. Da li je to u redu, ili je pružalac za taj dan (i za audit zapis od 12 meseci) sam rukovalac?
38. **Obaveštenje na samoj stranici (čl. 13):** stranica ima jednu rečenicu (ime, mejl i poruka idu praksi, osoba postaje njen klijent sa pristupom portalu), ali ne i link na obaveštenje o privatnosti; potpuno obaveštenje je obaveza prakse (DPA 3). Treba li link (na tekst prakse ili na Privacy Policy pružaoca)?

## Šta tekst ne sme da sadrži

Ugovor o licenci za Swiss Ephemeris (tačka 9) zabranjuje da se u vezi sa softverom pominju firma nosilac prava i autori biblioteke. Pravni tekstovi zato ne navode biblioteku za proračun. Test `LegalDocumentsTest` proverava da se ta imena ne pojave.
