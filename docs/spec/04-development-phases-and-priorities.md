# 4. Faze razvoja i prioriteti

> Verzija 2. Ovo je dokument sa najvećim izmenama. Redosled faza je promenjen tako da se astrološka vrednost pojavljuje rano, a P2 funkcionalnosti (portal, booking, billing) pomeraju se iza tržišne validacije.

## Šta se promenilo i zašto

| Promena | Razlog |
|---|---|
| Astrološki proračun ušao u P0/P1 umesto u P3 | Bez karte proizvod je generički CRM koji konkuriše zrelim alatima; astrološka specifičnost je jedina odbrana |
| Nova Faza 3 — planetarne pozicije, odmah posle klijenata | Najjeftinija funkcionalnost koja menja percepciju proizvoda; koristi podatke koji već postoje |
| Tranziti pomereni ispred finansija | Najveća operativna vrednost pred konsultaciju; nijedan generički CRM to ne može |
| Faza 0 dobila licencu i tržišnu validaciju kao blokirajuće stavke | Licenca ephemeris biblioteke određuje da li je proizvod uopšte moguć u zatvorenom obliku |
| Billing (Paddle, od 25. 9. 2026 Freemius) pomeren na sam kraj | Naplata je besmislena pre nego što se potvrdi da neko želi da plati |
| Klijentski portal i booking ostaju P2 | Dokumenti 09 i 10 su detaljno specificirani, ali ta detaljnost trenutno ne sme povlačiti razvojni redosled |
| `Sessions` → `Consultations` | Sudar sa Laravel `sessions` tabelom i pojmovna zbrka |

**Osnovno pravilo redosleda:** ništa iza Faze 5 se ne gradi po ovom dokumentu bez potvrde iz razgovora sa stvarnim astrolozima.

## Prioriteti

### P0 — prvi upotrebljivi proizvod

- registracija i workspace;
- multi-tenant izolacija;
- višejezičnost;
- klijenti i podaci rođenja sa obaveznim geokodiranjem;
- astrološke metode;
- **planetarne pozicije klijenta**;
- konsultacije;
- interne beleške i sažetak za klijenta;
- upload i bezbedan download fajlova;
- vremenska linija klijenta;
- pretraga i autorizacija.

### P1 — kompletan MVP

- **puna natalna karta: uglovi, kuće, aspekti, SVG točak**;
- **tranziti u odnosu na natalnu kartu**;
- povezane osobe;
- usluge;
- kalendar i termini;
- evidencija plaćanja;
- zadaci i follow-up;
- dashboard;
- osnovni email podsetnici.

### P2 — nakon validacije

- izvoz karte u PDF i deljenje sa klijentom;
- javna booking stranica;
- klijentski portal;
- **Freemius subscription billing** (do 25. 9. 2026 Paddle);
- timski workspace;
- Google Calendar integracija;
- napredniji izveštaji;
- solarni povratak (sinastrija i kompozit su urađeni pre zatvorene bete, u 7e).

### P3 — budućnost

- progresije, direkcije i napredne tehnike;
- fiksne zvezde i asteroidi;
- automatska tumačenja;
- AI pomoć;
- marketplace;
- native mobilne aplikacije;
- specijalizovani Vedic i Chinese moduli.

## Faza 0 — definicija, osnova i validacija

Rezultati:

- potvrđena specifikacija;
- radni naziv i struktura repozitorijuma;
- Laravel + Vue 3 inicijalizacija sa fiksiranom verzijom Laravela;
- `.env.example`;
- MariaDB razvojna baza, iste glavne verzije kao na Hetzner produkciji;
- osnovni CI i coding standardi;
- početna API konvencija;
- odluka o CSS sistemu.

### Blokirajuće odluke koje moraju biti rešene pre koda

1. **Licenca ephemeris biblioteke.** Swiss Ephemeris je dvojno licenciran: AGPL-3.0 ili plaćena komercijalna licenca. AGPL nije primenljiv na zatvoreni SaaS jer mrežno korišćenje aktivira obavezu objavljivanja izvornog koda. Alternativa bez tog troška je Astronomy Engine pod MIT licencom, ali on ne računa kuće. Odluka mora biti doneta i dokumentovana pre Faze 3. Detalji: `11-astrology-calculation-module.md`.
2. **Izbor provajdera geokodiranja** sa razrešavanjem IANA vremenske zone, uključujući cenu i uslove korišćenja. — *Rešeno 24. 9. 2026: lokalna kopija GeoNames (dokument 02).*
3. **Tržišna validacija.** Razgovori sa najmanje pet astrologa koji naplaćuju konsultacije, prema pitanjima iz dokumenta 01. Rezultat može promeniti redosled faza od Faze 6 nadalje.

Kriterijum završetka: projekat se može klonirati i pokrenuti iz dokumentovanih koraka, licenca je izabrana, a validacioni razgovori su obavljeni i zapisani.

## Faza 1 — SaaS temelj

- autentifikacija;
- email verifikacija;
- workspace;
- profil astrologa;
- locale i timezone;
- astrološke metode;
- osnovni aplikacioni layout;
- tenant middleware, scopes i policies.

Kriterijum završetka: dva korisnika ne mogu pristupiti podacima jedan drugog.

> Status: završeno 24. 9. 2026. Kriterijum pokrivaju automatski testovi izolacije (`tests/Feature/Workspaces/TenantIsolationTest.php`).

## Faza 2 — klijenti i podaci rođenja

- CRUD klijenata;
- statusi;
- paginacija, pretraga i filteri;
- podaci rođenja;
- **geokodiranje mesta rođenja sa razrešavanjem koordinata i IANA zone**;
- `time_accuracy` sa definisanim posledicama;
- metode i oznake;
- profil klijenta;
- arhiviranje.

Kriterijum završetka: astrolog može kompletno voditi bazu klijenata, a svaki klijent sa poznatim vremenom rođenja ima razrešene koordinate i vremensku zonu.

> Status: završeno 24. 9. 2026. Mesto rođenja se bira iz lokalne GeoNames baze (5,2 miliona mesta) ili unosi ručno; uz podatke rođenja prikazuje se istorijski UTC offset, upozorenje za vreme koje pada na promenu sata i spisak onoga što nedostaje za kartu.

## Faza 3 — planetarne pozicije

> Nova faza. Prva tačka u kojoj proizvod radi nešto astrološko.

- `Astrology` domen i `EphemerisEngine` interfejs;
- integracija izabranog engine-a;
- konverzija lokalnog vremena rođenja u julijanski dan preko istorijskih offseta;
- tabela `chart_calculations` sa keširanjem po `input_hash`;
- planetarne pozicije po znaku, stepenu i minutu;
- oznaka retrogradnog kretanja;
- poštovanje pravila iz `time_accuracy`, uključujući opseg Meseca kod nepoznatog vremena;
- prikaz tabele pozicija na profilu klijenta;
- `FakeEngine` i referentni testovi tačnosti.

Procena: 1–2 nedelje.

Kriterijum završetka: astrolog unese klijenta i odmah vidi tačne planetarne pozicije, bez otvaranja drugog programa. Referentne karte se poklapaju sa poznatim vrednostima u toleranciji od jedne lučne minute.

> Status: završeno 24. 9. 2026. Pozicije se računaju Swiss Ephemeris-om (2.10.03), keširaju u `chart_calculations` i prikazuju na profilu klijenta; referentni testovi prema NASA JPL Horizons prolaze sa odstupanjem ispod lučne sekunde.

## Faza 4 — konsultacije i sadržaj

- CRUD konsultacija;
- interne beleške;
- sažetak za klijenta;
- upload fajlova;
- vidljivost sadržaja;
- vremenska linija klijenta;
- autorizovan download.

Kriterijum završetka: astrolog može pratiti punu istoriju rada sa klijentom. **Ovo je prvi proizvod pogodan za interno testiranje i za pokazivanje astrolozima iz validacione grupe.**

> Status: završeno 24. 9. 2026. Konsultacije sa internim beleškama, sažetkom za klijenta i zaključcima kao odvojenim poljima formatiranog teksta; beleške sa vidljivošću; fajlovi i linkovi u privatnom storage-u sa proverom stvarnog tipa i autorizovanim download-om; vremenska linija klijenta iz projekcione tabele `activity_events`; profil klijenta sa tabovima. Uz to je već sada moguće priložiti trenutnu kartu konsultaciji kao snimak stanja (pozicije planeta) — u Fazi 5 snimak dobija uglove, kuće i točak.

## Faza 5 — puna natalna karta

- Ascendent, MC i ostali uglovi;
- kuspide kuća sa podrškom za više sistema;
- fallback sistem kuća za ekstremne geografske širine;
- aspekti sa orbima podesivim po workspace-u;
- tropski i siderealni zodijak sa ayanamsom;
- SVG komponenta točka karte;
- karta kao snimak stanja priložen konsultaciji (mehanizam postoji od Faze 4; ovde snimak dobija uglove, kuće, aspekte i točak);
- testovi za južnu hemisferu, DST granice i visoke geografske širine.

Procena: 2–3 nedelje.

Kriterijum završetka: astrolog vidi kompletnu natalnu kartu u aplikaciji i može je priložiti konsultaciji.

> Status: završeno 24. 9. 2026. Uglovi i 12 kuspida u deset sistema kuća, sa izborom sistema na ekranu karte; iznad polarnog kruga Porphyry umesto Placidusa i Koch-a, a karta čuva i prikazuje i traženi i upotrebljeni sistem; aspekti sa orbima podesivim po workspace-u; SVG točak; tabele pozicija sa kućama, kuspida i aspekata; snimak na konsultaciji sa svim tim. Uglovi i kuće su provereni formulama nezavisnim od engine-a (odstupanje ispod lučne sekunde); testovi pokrivaju južnu hemisferu, dan promene sata i širine iznad 66°.

## Faza 6 — organizacija prakse

- usluge;
- kalendar: day, week, month i agenda;
- termini sa vremenskim zonama i serverskom validacijom konflikata;
- povezane osobe;
- zadaci i follow-up;
- dashboard.

Kriterijum završetka: dnevni rad astrologa može se organizovati unutar aplikacije.

> Odluka 24. 9. 2026: Faza 6 se gradi pre validacionih razgovora, kao predlog koji razgovori mogu promeniti. Izvodi se u tri dela: 6a usluge i povezane osobe, 6b termini i kalendar, 6c zadaci i dashboard. Preklapanje termina: upozorenje uz mogućnost da se termin ipak sačuva; prevlačenje termina mišem kasnije.
>
> Status 6a: završeno 24. 9. 2026. Usluge (cena u najmanjoj jedinici valute, boja iz tokena, online/uživo, avans kao oznaka, metode), usluga na konsultaciji; povezane osobe sa sopstvenim podacima rođenja i kartom, veze između klijenata vidljive sa obe strane, pretvaranje povezane osobe u klijenta bez ponovnog unosa.
>
> Status 6b: završeno 24. 9. 2026. Kalendar (dan, nedelja, mesec, agenda; agenda na telefonu), termini u UTC sa zonom unosa i proverom preko promene sata, kreiranje iz praznog polja, izmena, pomeranje (zapis „pomeren sa X na Y“), statusi i otkazivanje uz razlog bez brisanja, serverska provera preklapanja u transakciji kao upozorenje uz svesno čuvanje, `Idempotency-Key` za kreiranje, konsultacija iz termina (najviše jedna po terminu) i karta klijenta iz detalja termina.
>
> Status 6c: završeno 25. 9. 2026. Zadaci (klijent opcion, prioritet, rok kao dan ili dan i vreme u zoni unosa, završavanje štikliranjem uz zapis ko i kada, ponovno otvaranje, soft delete), strana „Tasks“ sa tabovima otvoreni / zakasneli / danas / završeni, tab na profilu klijenta, follow-up sa strane konsultacije, zadaci na vremenskoj liniji (dodavanje i završetak); dashboard sa terminima danas i narednih 7 dana, zakasnelim, današnjim i narednim zadacima, nedavno aktivnim klijentima, novim fajlovima i klijentima bez potpunih podataka rođenja. Time je Faza 6 završena; uplate, prihod, podsetnici i tranziti na dashboardu idu u Fazu 7.

## Faza 7 — tranziti i finansije

- tranziti u odnosu na natalnu kartu;
- izbor proizvoljnog datuma;
- prikaz tranzita pred konsultaciju i na dashboardu;
- kalendar neba (Sky calendar iz prototipa; dodato 25. 9. 2026);
- sinastrija i kompozit (tab „Synastry“ iz prototipa; dodato 25. 9. 2026);
- evidencija uplata;
- dugovanja i statusi;
- email notifikacije;
- podsetnici;
- osnovni poslovni pokazatelji.

Procena za tranzitni deo: 1–2 nedelje.

Kriterijum završetka: zatvoren je tok od klijenta i termina do završene i evidentirane konsultacije, a astrolog pred svaku konsultaciju na jednom ekranu vidi istoriju klijenta i trenutne tranzite.

Izvođenje (dogovoreno 25. 9. 2026): tri dela sa commit-om, zelenim CI-jem i tačkom za pauzu posle svakog — **7a** tranziti, **7b** uplate i pokazatelji, **7c** obaveštenja i podsetnici. Pre zatvorene bete dodat je **7d** kalendar neba: strana je bila u prototipu, a nedostajala je u specifikaciji (korisnik, 25. 9. 2026). Posle njega, takođe pre bete, **7e** sinastrija i kompozit (korisnik, 25. 9. 2026; bili su u P2).

> Status 7a: završeno 25. 9. 2026. Tranziti prema natalnoj karti klijenta i povezane osobe za izabrani trenutak (tab „Transits“, dvostruki točak, kontakti po orbu sa datumima tačnosti sporih planeta, tranzitne pozicije u natalnim kućama), zaseban skup orba za tranzite po workspace-u, Hiron u karti i tranzitima (proveren prema JPL Horizons), tranziti iz detalja termina i sa konsultacije, i kartica „Before your next consultations“ na dashboardu. Tranziti se računaju po zahtevu, jednim pozivom engine-a za godinu pre i posle trenutka, i ne keširaju se.

> Status 7b: završeno 25. 9. 2026. Cena na konsultaciji (iz usluge, izmenljiva, „bez naplate“), uplate i povraćaji kao primljen novac, avans za termin koji prelazi na konsultaciju zabeleženu iz njega, izveden status naplate i dugovanje (duguju održane konsultacije i nedolasci), strana Payments sa pokazateljima, filterima, zbirovima po valuti i CSV izvozom, kartica Billing na konsultaciji, uplate na vremenskoj liniji, na profilu klijenta i na dashboardu. Model iz dokumenta 05 (status po uplati) promenjen je uz zapis u changelog-u.

> Status 7c: završeno 25. 9. 2026. Email obaveštenja astrologu: podsetnik pred termin (podrazumevano 24 sata ranije, drugo vreme ili bez podsetnika po terminu; pomera se sa terminom, otkazan termin ga ne šalje), jutarnji mejl sa brojem zadataka dospelih tog dana („Remind me“ na zadatku), tihi sati, Settings → Notifications i probni mejl. Mejlovi su opšti (vreme i link, bez imena klijenta), idu kroz queue, a scheduler ih šalje jednom. Lokalno mail ide u log; pravo slanje (lokalni SMTP) proverava se na produkcionom serveru.

> Status 7d: završeno 25. 9. 2026. Kalendar neba (strana Sky calendar): aspekti između planeta sa tačnim minutom, stanice, ulasci u znak, mlad i pun Mesec, retrogradni prolazi kao lukovi i trenutne pozicije, za 7, 30, 90 ili 365 dana od izabranog dana, na satu astrologa i u zodijaku prakse. Dva poziva engine-a po zahtevu (pozicije po satu kroz period i po danu godinu pre i posle), bez keša.

> Status 7e: završeno 25. 9. 2026. Tab „Synastry“ na profilu klijenta: poređenje sa povezanom osobom ili drugim klijentom (dvostruki točak, kontakti po natalnim orbima sa izdvojenim ličnim planetama, planete i uglovi svake osobe u kućama druge) i kompozitna karta para (središnje tačke, kuće, aspekti); „Compare charts“ iz povezanih osoba. Računa se po zahtevu iz dve keširane natalne karte, bez sopstvenog poziva engine-a, i ne čuva se. Time je Faza 7 završena.

## Faza 8 — zatvorena beta

- podizanje produkcije prema `docs/deployment.md` (Hetzner Cloud CX33 za aplikaciju, Webhosting za prezentacioni WordPress sajt i mejl — odluka 6. 10. 2026);
- nekoliko testnih astrologa;
- prikupljanje strukturiranih povratnih informacija;
- ispravke kritičnih UX problema;
- sigurnosna provera;
- backup i restore procedura;
- audit log;
- optimizacija performansi;
- politika privatnosti i uslovi korišćenja.

Kriterijum završetka: proizvod je stabilan za ograničeni broj pravih korisnika i njihovih podataka.

> **Izmena 13. 11. 2026 (korisnik): zatvorene bete nema.** 8e (testeri po pozivu) otpada; registracija je otvorena, a posle 8d (produkcija), licence, konačnih pravnih tekstova i naplate sa trialom od 14 dana (Faza 9, dokument 07 „Trial“) aplikacija se pušta javno. Prvih nekoliko nedelja bez reklama ima ulogu bete: dugme Feedback, admin i ispravke po povratnim informacijama.

> Izmena 9. 10. 2026 (korisnik): posle 8c2 beta se za sada ostavlja po strani — 8d (podizanje produkcije) i 8e (testeri) čekaju. Prvo se radi klijentski portal iz Faze 9 (vidi ispod i dokument 12).

Izvođenje (korisnik, 8. 10. 2026): prvo lokalno, bez produkcionog servera — **8a** bezbednost i audit, **8b** životni ciklus podataka (izvoz prakse, pravo brisanje klijenta, brisanje naloga, pravila čuvanja, backup i restore), **8c** admin i alati za betu (admin deo za operatera — pregled astrologa, audit log, pozivi, pomoć nalogu, stanje sistema, povratne informacije; dogovoreno 8. 10. 2026 posle 8a — zatim pravne strane, performanse, Linux `swetest` u CI-ju); zatim **8d** podizanje produkcije i **8e** beta sa testerima. Interfejs za betu ostaje na engleskom. Licenca, Hetzner nalog, razgovori i pravnik se pokreću paralelno.

> Status 8a: završeno 8. 10. 2026. Registracija samo uz poziv operatera (komande `invitations:send`, `invitations:list`, `invitations:revoke`), prijava u dva koraka (TOTP) po izboru uz rezervne kodove, audit log prijava, izmena naloga i kritičnih operacija sa „Recent security activity“ u Settings → Security, ograničenja zahteva za ceo API i posebno za rute ephemeris engine-a, Content Security Policy sa nonce-om i ostala sigurnosna zaglavlja, CORS isključen, uklanjanje metapodataka sa slika, health check (`/api/v1/health` i `health:check` sa mejlom operateru), mejl operateru o serverskim greškama bez sadržaja poruke, provera paketa u CI-ju. Detalji u dokumentima 02, 05 i 06.

> Status 8b: završeno 8. 10. 2026. Izvoz cele prakse (ZIP sa JSON-om, CSV-om, kartama i fajlovima; queue, mejl sa linkom od 24 h, 7 dana u aplikaciji), pravo brisanje klijenta uz upisano ime (uplate ostaju anonimne), brisanje prakse i naloga sa 30 dana za otkazivanje (praksa je za to vreme zatvorena), pravila čuvanja (`data:prune` svake noći: obrisano posle 30 dana i sa diska, audit log 12 meseci, izvozi, pozivi, neuspeli poslovi, keš), šifrovan backup (`backup:run`, libsodium, 14 kopija) i restore sa probnim vraćanjem (`backup:restore --verify`), proveren lokalno i na aplikaciji nad vraćenom bazom. Settings → Your data. Detalji u dokumentima 02, 05 i 06.

> Status 8c1: završeno 8. 10. 2026 (korisnik: 8c u dva dela — 8c1 admin i Feedback, 8c2 pravne strane, performanse i Linux `swetest` u CI-ju). Admin operatera: poseban nalog (`admin:create`, bez prakse, obavezan 2FA, sesija 30 min bez aktivnosti), ekrani Astrolozi (metapodaci, nikad sadržaj klijenata), Audit log, Pozivi, Feedback, Sistem (provere, verzije, veličine, backup-i, neuspeli poslovi) i pomoć nalogu (isključi 2FA, ponovna potvrda mejla, suspenzija / vraćanje — uz ponovnu lozinku, razlog, zapis i mejl astrologu); svaki pogled i akcija admina u audit log-u; „Recent security activity“ skinut sa strane astrologa; dugme Feedback za astrologe. Detalji u dokumentima 02, 05 i 06.

> Status 8c2: završeno 9. 10. 2026 (korisnik: sve preporuke). Pravni dokumenti — nacrti Terms of Service, Data Processing Agreement i Privacy Policy na engleskom za pregled pravnika, javne strane `/legal/*` sa verzijama, prihvatanje pri registraciji sa verzijom, vremenom i IP adresom, ponovno prihvatanje nove verzije Terms i DPA (praksa zatvorena do tada, izvoz i brisanje otvoreni), obaveštenje o novoj Privacy Policy; prolaz performansi na praksi od 2.000 klijenata (`perf:seed`, `perf:measure`, `preventLazyLoading`, testovi broja upita, dugovanje sabrano u bazi, sesija baze u UTC-u); Linux `swetest` iz izvornog koda na fiksiranom commit-u u CI-ju sa referentnim testovima i merenjem (`scripts/build-swetest.sh`, `ephemeris:benchmark`). Ugovor o licenci je u međuvremenu izmenjen (6 godina, tačka 3 o API uslugama) — dokument 11. Detalji u dokumentima 02, 05, 06 i 11.

## Faza 9 — komercijalizacija i lansiranje

- Freemius subscription billing prema dokumentu 07, uz integraciju preuzetu iz drugog projekta korisnika;
- onboarding;
- izvoz karte u PDF;
- klijentski portal prema dokumentu 09;
- portal booking prema dokumentu 10;
- javna booking stranica;
- calendar integracije;
- produktna analitika;
- proširenje jezika.

Ova faza se planira detaljno tek nakon bete. Obim se određuje prema tome šta su korisnici stvarno tražili.

> Izmena 9. 10. 2026 (korisnik): klijentski portal i portal booking se rade **pre bete**, a posle njih PWA za klijente — plan, model podataka i kriterijumi su u dokumentu 12. Tri dela sa tačkom za pauzu: **9a** pristup i pregled (pozivnica, prijava linkom ili kodom, termini i deljeni sadržaj, brend prakse — ime, logo, jedna boja), **9b** zakazivanje (radno vreme, pravila, slobodni termini, rezervacija, pomeranje i otkazivanje), **9c** PWA za klijente (instalacija, service worker bez privatnih podataka, web push po izboru). Ostatak Faze 9 (Freemius, onboarding, PDF karte, javna booking stranica, integracije kalendara, analitika, jezici) planira se kasnije.

> Izmena 13. 11. 2026 (korisnik): bez zatvorene bete, pa **naplata sa trialom (Freemius) ide pre puštanja** — trial od 14 dana bez kartice, sa ograničenjima (5 klijenata, 30 proračuna dnevno, bez snimka karte na konsultaciji i bez poziva u portal), posle njega praksa samo za čitanje dok se ne izabere paket (dokument 07, „Trial“). Za početak treba putanja do projekta sa postojećom Freemius integracijom.

> Izmena 2. 12. 2026 (korisnik): pravila naplate su dogovorena i upisana u dokument 07. Portal razdvaja Solo i Professional, a Studio čeka timove. Kupuje se na sajtu i u Settings → Billing, uz automatsku obnovu. Upisani su i rokovi za neuspelu naplatu (14 dana) i čuvanje prakse bez paketa (90 + 30 dana). Implementacija počinje kada korisnik kaže; za nju treba putanja do projekta sa Freemius integracijom.

> **9a — urađeno 9. 10. 2026:** pozivnica sa profila klijenta, prijava linkom ili kodom, sesije portala odvojene od aplikacije, ekrani Home / Appointments / Shared / Profile / Security, izbor prakse, Settings → Branding (ime, logo, boja sa proverom kontrasta), audit, pravila čuvanja, izvoz. Detalji u dokumentu 12 („Stanje posle 9a“) i dokumentu 02. Sledi **9b — zakazivanje**.

> **9b — urađeno 15. 10. 2026:** zakazivanje u klijentskom portalu — radno vreme, odsustva i dodatno vreme po osobi (Settings → Availability), pravila zakazivanja prakse (Settings → Booking), usluge za portal, slobodna vremena u zoni klijenta, rezervacija bez preklapanja (ponovna provera pod zaključavanjem, 409 sa novim vremenima), ručna potvrda po izboru (`requested`, „Confirm“ / „Decline“ u kalendaru i na dashboardu), pomeranje i otkazivanje u rokovima, mejlovi klijentu (i podsetnik dan ranije) i astrologu („New portal booking“, tihi sati), cena usluge samo informativno. Rezervacije idu vlasniku prakse dok ne dođu timovi. Detalji u dokumentu 12 („Stanje posle 9b“) i dokumentu 02. Sledi **9c — PWA za klijente**.

> **9c — urađeno 15. 10. 2026:** PWA za klijente — manifest i ikonice (AstroLabe, i maskable), service worker koji čuva samo statične fajlove build-a i stranu „offline“ (nikad API ni HTML sa podacima), instalacija (dugme na Android-u i računaru, uputstvo za iOS), obaveštenje o novoj verziji uz „Reload“, web push po izboru klijenta po uređaju (opšti tekst, isti događaji kao mejlovi iz 9b, kanal mejl / push / oba, mejl kada nijedan uređaj ne može da primi push). Detalji u dokumentu 12 („Stanje posle 9c“) i dokumentu 02. Time je plan iz dokumenta 12 završen; beta (8d, 8e) i dalje čeka.

## Preporučeni redosled prvog backloga

1. Odluka o licenci i provajderu geokodiranja.
2. Validacioni razgovori sa astrolozima.
3. Kreiranje projekta i autentifikacija.
4. Workspace i tenant izolacija.
5. Locale, timezone i metode.
6. Klijenti i podaci rođenja sa geokodiranjem.
7. Profil klijenta.
8. **Planetarne pozicije.**
9. Konsultacije i beleške.
10. Fajlovi i autorizovan download.
11. Vremenska linija.
12. Testovi glavnog toka.
13. **Puna natalna karta i SVG točak.**
14. Usluge, termini i zadaci.
15. **Tranziti.**
16. Uplate i dashboard.

## Procena trajanja

Za jednog developera koji radi puno radno vreme:

| Blok | Procena |
|---|---|
| Faze 0–2 | 6–9 nedelja |
| Faza 3 | 1–2 nedelje |
| Faza 4 | 4–6 nedelja |
| Faza 5 | 2–3 nedelje |
| Faza 6 | 5–8 nedelja |
| Faza 7 | 4–6 nedelja |
| **Do kraja Faze 7** | **5–8 meseci** |

Faze 8 i 9 zavise od rezultata bete i ne procenjuju se unapred. Ako se radi sa nepunim radnim vremenom, procene treba pomnožiti realnim faktorom, a ne skratiti obim testova i bezbednosti.
