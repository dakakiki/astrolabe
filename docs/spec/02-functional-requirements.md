# 2. Funkcionalni zahtevi

> Verzija 2. Izmene: obavezno geokodiranje mesta rođenja; nova sekcija „Karte i proračun"; `Session` preimenovan u `Consultation`; `time_accuracy` postaje funkcionalno polje.

## Korisnički nalozi i workspace

### MVP

- registracija, prijava i odjava;
- potvrda email adrese;
- reset lozinke;
- profil korisnika;
- jezik i vremenska zona;
- kreiranje workspace-a;
- naziv, logo i osnovni podaci prakse;
- izbor jedne ili više astroloških metoda;
- podrazumevani parametri karte za workspace.

### Posle MVP-a

- Google prijava;
- ~~two-factor authentication~~ — urađeno u Fazi 8a (vidi ispod);
- pozivanje članova tima;
- detaljne uloge i dozvole;
- članstvo korisnika u više workspace-ova.

### Registracija i bezbednost naloga (Faza 8a, implementirano)

- **Otvorena registracija** (`REGISTRATION_MODE=open`, podrazumevano od 13. 11. 2026, kada je korisnik odustao od zatvorene bete): svako može da napravi nalog; jedna IP adresa najviše 5 naloga na sat (`REGISTRATION_PER_IP_HOUR`, odbijena forma se ne broji). Lični poziv i dalje radi: popunjava adresu i beleži se kao iskorišćen; poziv koji ne važi se tada samo zanemaruje. Trial od 14 dana sa ograničenjima dolazi sa naplatom (dokument 07, „Trial“).
- **Registracija samo uz poziv** (`REGISTRATION_MODE=invite` — za server koji još nije otvoren za javnost; do 13. 11. 2026 podrazumevano, za zatvorenu betu): operater šalje poziv komandom `php artisan invitations:send <email>` (pregled `invitations:list`, opoziv `invitations:revoke`). Link važi jednom i 14 dana (`INVITATION_DAYS`), samo za adresu na koju je poslat; nov poziv za istu adresu poništava stari. U bazi je samo hash tokena. Strana za prijavu tada ne nudi „Create one“, a strana za registraciju bez važećeg linka objašnjava zašto (nema poziva, neispravan, istekao, iskorišćen, opozvan).
- **Prijava u dva koraka (TOTP), po izboru astrologa**: Settings → Security; uključivanje traži lozinku i jedan kod iz aplikacije (QR kod ili ključ za ručni unos), posle čega se prikazuje 8 rezervnih kodova (svaki važi jednom); rezervni kodovi se mogu prikazati ili zameniti novima, a 2FA isključiti — sve uz potvrdu lozinke. Prijava tada posle lozinke traži kod ili rezervni kod; pokušaji koda su ograničeni (5 u minuti).
- **Nedavna bezbednosna aktivnost** (Settings → Security): sopstvene prijave, neuspeli pokušaji, blokada posle previše pokušaja, odjave, promena lozinke i mejla, odjava drugih sesija, promene 2FA — sa vremenom, pregledačem i IP adresom; sumnjivi događaji su naglašeni. Član ne vidi tuđe događaje. *Odluka korisnika 8. 10. 2026: astrolozima ovaj pregled ne treba — u Fazi 8c je prešao u admin deo (pregled astrologa i njihovog audit log-a za operatera) i skinut je iz Settings → Security.*

### Podaci prakse: izvoz i brisanje (Faza 8b, implementirano)

Settings → **Your data** (rokovi su odluka korisnika 8. 10. 2026, svi podesivi):

- **Izvoz prakse** (vlasnik): dugme „Prepare an export“ pravi ZIP u pozadini — JSON po vrsti podataka (klijenti sa podacima rođenja, povezane osobe i veze, konsultacije, beleške, termini, zadaci, uplate, usluge, fajlovi, izračunate karte), CSV za klijente, konsultacije i uplate, svi fajlovi pod originalnim imenima u folderu svakog klijenta i README sa objašnjenjem formata. Vlasnik dobija mejl sa linkom koji važi 24 h i radi samo dok je prijavljen; izvoz se može preuzeti u aplikaciji 7 dana, zatim se briše. Jedan izvoz u isto vreme.
- **Koliko se čuva**: obrisano se može vratiti 30 dana, pa se briše trajno (i fajlovi sa diska); bezbednosni zapis 12 meseci; izvoz 7 dana; šifrovani backup-i 14 dana.
- **Brisanje prakse i naloga** (vlasnik, uz lozinku): praksa se odmah zatvara i 30 dana se može otkazati, pa se briše sve, sa nalozima koji ne pripadaju drugoj praksi. Dok čeka, svaka strana vodi na ekran sa datumom brisanja, otkazivanjem i izvozom (članovi vide samo datum i odjavu); podsetnici i jutarnji mejl se ne šalju. Svi članovi dobijaju mejl kada je brisanje zakazano, otkazano i izvršeno.

### Pretplata i trial (Faza 9 — B1 i B2 implementirani 2. 12. 2026; sajt u B3)

Pravila su u dokumentu 07 („Stanje posle B1“ opisuje šta je napravljeno); ukratko:

- **Trial:** 14 dana od registracije prakse, bez kartice. Najviše 5 klijenata, i arhivirani; 30 proračuna dnevno po kalendaru astrologa (kartica tranzita na dashboardu se ne broji); bez snimka karte na konsultaciji i bez poziva u portal. Baner pokazuje preostale dane.
- **Paketi:** Solo ima svu astrologiju i celu praksu, bez ograničenja broja klijenata; Professional ima i klijentski portal sa brendiranjem. Studio dolazi kada se naprave timovi.
- **Kupovina:** registrovan astrolog (trial) prelazi na pretplatu u aplikaciji. Dugme **„Upgrade“** u gornjoj traci (u trialu sa preostalim danima, npr. „Upgrade · 9 days left“; vlasnik ga vidi u trialu, u praksi samo za čitanje, dok naplata nije uspela i u paketu Solo) vodi u **Settings → Billing**: paket i status, brojači triala, uplate sa računima, izbor paketa kroz Freemius checkout i Freemius Customer Portal. Na sajtu astrolabepractice.com kupuje samo onaj ko želi odmah da plati; praksa se tada nalazi po potvrđenoj adresi vlasnika, a kada adresa nije ista, vlasnik preuzima kupovinu. Plaća samo vlasnik.
- **Samo za čitanje:** posle isteka triala, posle 14 dana neuspele naplate, na kraju otkazane pretplate i posle punog refunda. Ostaju pregled, izvoz, izbor paketa i brisanje; nema podsetnika ni mejlova klijentima, a portal je zatvoren. Posle 90 dana brisanje se zakazuje kao u 8b (30 dana), uz mejlove pre toga.
- **Professional → Solo:** portal se pauzira, a zakazani termini ostaju; povratak na Professional vraća pristup.
- **Implementirano u B1 (2. 12. 2026):**
  - dugme „Upgrade“ i baneri;
  - Settings → Plan & billing: status, brojači triala, paketi i cene, a dugmad za izbor su isključena do B2;
  - odbijanja sa porukom i dugmetom „Plan & billing“;
  - zaključani poziv u portal, snimak karte i Branding;
  - praksa samo za čitanje, u kojoj i dalje rade trajno brisanje klijenta, lična podešavanja obaveštenja, Feedback i zvonce;
  - mejlovi o trialu i brisanju, koje operater menja u Admin → Notifications;
  - „Extend trial“ u adminu.
- **Implementirano u B2 (2. 12. 2026):**
  - Freemius checkout u Plan & billing, sa oznakom „Test mode“ u probnom režimu; posle plaćanja paket se aktivira odmah, jer aplikacija proverava licencu kod Freemius-a;
  - na plaćenom paketu „Manage billing“, „Change plan“, „Update your card“ i „Refresh“;
  - lista uplata sa računom;
  - preuzimanje kupovine sa sajta (`/billing/claim`); kupovina pre registracije pripada nalogu kada potvrdi adresu;
  - izbor paketa otkazuje brisanje koje je zakazao sistem;
  - mejl „Payment failed“.

### Admin (operater) — Faza 8c1, implementirano

Poseban nalog operatera (pravi se samo komandom `admin:create`, nije član nijedne prakse i ne može postati, obavezan 2FA) u zasebnom delu aplikacije `/admin` — isti okvir kao aplikacija, svoj meni, oznaka „Operator“ i traka u boji upozorenja. Odluke korisnika 8. 10. 2026: nalog u `users` sa oznakom (ista prijava, 2FA i reset lozinke), sesija se gasi posle **30 minuta** bez admin zahteva, Feedback bez snimka ekrana.

- **Prvi put:** komanda šalje (i ispisuje) link za postavljanje lozinke; posle prijave otvara se samo Security dok se ne uključi 2FA.
- **Astrolozi:** lista sa praksom, stanjem (aktivan, mejl nepotvrđen, suspendovan, praksa se zatvara, bez 2FA), brojem klijenata, konsultacija i termina, zauzećem diska i poslednjom prijavom; pretraga i filter. Detalj: nalog, brojke prakse, poziv kojim je došao (sa napomenom), prakse u kojima je, i audit log tog naloga — njegovi događaji i ono što je operater uradio njemu.
- **Pomoć nalogu:** isključivanje 2FA (izgubljen telefon i rezervni kodovi), ponovno slanje potvrde mejla, suspenzija i vraćanje naloga. Svaka akcija traži ponovnu lozinku operatera (ako je prošlo više od 15 minuta) i razlog, beleži se u audit log sa razlogom i šalje mejl astrologu. Suspenzija odmah prekida sve sesije i „zapamti me“; prijava sa ispravnom lozinkom tada kaže da je nalog suspendovan i beleži se kao neuspela. Admin nalozi se ne menjaju iz admina.
- **Audit log:** svi događaji svih ljudi i praksi, najnoviji prvi, filteri (osoba po mejlu, događaj, period po kalendaru operatera, samo neuspeli pokušaji i blokade); neuspeli pokušaji naglašeni; uređaj i IP adresa; svojstva zapisa (nazivi, brojevi, razlozi operatera).
- **Pozivi:** slanje (link se prikaže jednom, za slučaj da mejl ne stigne), lista sa stanjem i nalogom koji je poziv iskoristio, opoziv — isto što i komande `invitations:*`, koje ostaju.
- **Sistem:** provere zdravlja, verzije (aplikacija, engine, baza, PHP, Laravel), veličina baze (GeoNames posebno), fajlovi klijenata i izvozi, slobodan disk, backup-i, queue i poslednji rad scheduler-a; neuspeli poslovi samo sa vrstom posla i klasom izuzetka (bez poruke i podataka), uz „Run again“ i „Drop“.
- **Feedback:** dugme u gornjoj traci aplikacije astrologa — kategorija (ne radi / ideja / pitanje / drugo) i tekst, uz napomenu da ne upisuju podatke klijenata; čuva se i ekran kao obrazac bez id-jeva i parametara, pregledač i verzija aplikacije; bez snimka ekrana. U adminu sanduče (otvoreno / rešeno / sve), a operater dobija mejl da je stiglo — bez teksta. Brisanjem naloga autora briše se i njegova povratna informacija.
- Admin nikada ne vidi podatke rođenja, imena klijenata, beleške, fajlove ni iznose; sve što pogleda ili uradi beleži se u audit log. Prijava „kao astrolog“ se ne pravi. **Nedavna bezbednosna aktivnost** je skinuta iz Settings → Security astrologa.
- **Notifications (od 19. 11. 2026, korisnik):** reči svakog obaveštenja koje AstroLabe šalje — tab *Emails* (astrolozima, klijentima, operateru), *Push messages* (klijentima) i *Layout* (zaglavlje kada nema logoa, pozdrav kada ga mejl nema, potpis, red ispod dugmeta, link ka podešavanjima obaveštenja, podnožje i podnožje mejla klijentu). Stranica poruke: svi njeni tekstovi redom, svaki sa ulogom (Subject, Text, Button, …), oznakama koje poruka ima (klik ubacuje na kursor), brojem drugih poruka koje dele isti tekst i dugmetom „Default“; desno pregled uživo sa probnim podacima (mejl, odnosno push na zaključanom ekranu sa brojem znakova), čuva se tek na Save. Prazan red se izostavlja iz mejla. Linkovi, kodovi i adrese dugmadi se ne menjaju; `:code` u mejlu za prijavu se ne može izbaciti, oznaka koju poruka nema se odbija; vreme („10:30“) nije oznaka. Svaka izmena je u audit log-u (`admin_notification_texts_changed`: poruka i ključevi, bez tekstova). Tekstovi se čuvaju po jeziku (sada engleski). Praksa nema pravo izmene (korisnik); tekstovi u zvoncetu aplikacije za sada nisu u adminu.
- **Izgled mejlova (od 19. 11. 2026):** mejl klijentu nosi zaglavlje prakse (logo ako nije SVG, inače ime) i potpis prakse, a u podnožju red „… uses AstroLabe …“; bez prakse — AstroLabe. Mejlovi astrologu i mejlovi o terminima klijentu imaju u podnožju link „Choose which notifications you get“ (Settings → Notifications, odnosno portal → Profile); poziv u portal i kod za prijavu nemaju.
- **Announcements (od 4. 12. 2026, korisnik: samo astrolozi):** operater piše kratko obaveštenje (do 500 znakova, običan tekst; adresa `https://…` postaje link), bira izgled (novost — plavo, upozorenje — žuto) i period prikaza (početak, bez njega od sada; kraj, bez njega dok se ne ukloni), na svom satu. Astrolozi ga vide kao baner iznad svakog ekrana aplikacije (najviše tri odjednom, najnovije prvo; aplikacija proverava na 5 minuta i kad se tab vrati); svako ga zatvara za sebe, na svim uređajima, i zatvoreno ostaje zatvoreno i posle izmene — za novu vest pravi se novo obaveštenje. Radi i kada je praksa samo za čitanje ili se zatvara. Admin vidi stanje (zakazano, prikazuje se, završeno) i koliko ga je ljudi zatvorilo; menja ga i uklanja. Audit log beleži objavu, izmenu i uklanjanje (id, izgled, datumi), bez teksta. Klijenti u portalu ga ne vide.
- **Deletions & exports (od 4. 12. 2026):** prakse zakazane za brisanje (ko je tražio — vlasnik ili sistem posle 90 dana samo za čitanje — kada i kog dana se brišu), prakse samo za čitanje i dan kada će brisanje biti zakazano, i izvozi koji još postoje (praksa, ko je tražio, stanje, veličina, do kada se čuva). Samo nazivi, datumi, stanja i veličine; ranije stvari su u audit log-u. Pregled se beleži kao `admin_viewed` (`data_requests`).
- Kasnije (Faza 9): pretplate i produženje triala (odlučeno 2. 12. 2026: „Extend trial“ za 7 ili 14 dana, uz razlog i ponovnu lozinku — dokument 07, „Trial“), funkcije po praksi, zbirna statistika. Obaveštenja korisnicima i pregled zakazanih brisanja i izvoza urađeni su 4. 12. 2026 (iznad).

### Pravni dokumenti i prihvatanje — Faza 8c2, implementirano

Odluke korisnika 9. 10. 2026: nacrte piše razvoj (na engleskom), pregleda ih pravnik; verzija je datum; nova verzija uslova ponovo se prihvata. **Izmena 2. 12. 2026 (korisnik):** pravnika nema, tekstovi su konačni (pružalac je fizičko lice — Davor Kikindjanin, Ive Lole Ribara 15, Melenci; bez predstavnika u EU); svaki dokument je jedan tekst sa datumom poslednje izmene, a izmena se **ne najavljuje i ne prihvata ponovo** — menja se tekst i datum. Otvorena pitanja: `docs/legal-review.md`.

- **Tri dokumenta:** Terms of Service, Data Processing Agreement (astrolog je rukovalac podacima svojih klijenata, AstroLabe obrađivač, Hetzner podobrađivač; čl. 28 GDPR i čl. 45 ZZPL) i Privacy Policy (podaci samog astrologa). Čitaju se na sajtu, `astrolabepractice.com/legal/terms|dpa|privacy/` (od 2. 12. 2026), sa sadržajem i datumom poslednje izmene („Last updated …“); sajt tekst uzima iz aplikacije. Linkovi su ispod formulara za prijavu i registraciju i na dnu levog menija i vode na sajt.
- **Registracija:** obavezno štikliranje „I accept the Terms of Service and the Data Processing Agreement, and I have read the Privacy Policy“. Čuvaju se datumi tekstova koje je strana prikazala, vreme, IP adresa i pregledač. Ako se dokument promenio dok je formular bio otvoren, registracija se odbija uz poruku.
- **Izmena dokumenta (od 2. 12. 2026):** bez obaveštenja, bez zatvaranja prakse i bez ponovnog prihvatanja (ranije: ekran „Please review the updated terms“ i obaveštenje o novoj Privacy Policy — uklonjeni). Na strani se menja datum „Last updated“. Najava promene cene (30 dana, Terms 9) i novog podobrađivača (30 dana, DPA 6) ostaje — mejlom, ručno.
- **Settings → Your data:** „Terms and privacy“ — kada je koji dokument prihvaćen (ili viđen) pri registraciji, sa linkom na dokument.
- Operater (admin) ne prihvata uslove. Svako prihvatanje je i u audit log-u (`legal_accepted`, nazivi dokumenata i datumi tekstova).

## Klijenti

Profil klijenta sadrži:

- ime i prezime;
- email i telefon;
- državu i vremensku zonu;
- preferirani jezik;
- status: `lead`, `active`, `inactive`, `archived`;
- privatne napomene;
- oznake;
- astrološke metode;
- odgovornog astrologa;
- datum kreiranja i poslednje aktivnosti.

Potrebne operacije:

- lista, kreiranje, pregled i izmena;
- arhiviranje i vraćanje iz arhive;
- pretraga, filtriranje i paginacija;
- filtriranje po statusu, metodi, oznaci i poslednjoj aktivnosti.

### Lista klijenata na laptopu (11. 12. 2026)

Svaki red liste je jedan nizak red i svi su iste visine (oko 52 px), pa se na laptopu (oko 1366 × 650) vidi sedam klijenata umesto pet. Kolona „Born“ ima datum, a ispod njega sitnije mesto rođenja. Kolona „Methods“ prikazuje podrazumevanu metodu i „+N“ za ostale, a „Tags“ prvu oznaku i „+N“; tooltip na „+N“ navodi ostale, a čitač ekrana čuje sve. Predugo ime ili email završava se sa „…“, pa ni na 1280 px tabela nema vodoravno pomeranje.

### Forma klijenta na laptopu (11. 12. 2026)

Od 1024 px širine kartica „Practice“ (metode, oznake, privatne beleške) je bočna kolona od 320 px pored kartica „Person“ i „Birth data“, a metode su u njoj jedna ispod druge; forma je široka najviše 1200 px. Redosled polja za Tab ostaje Person, Birth data, Practice. Cancel i Save su u traci na dnu prozora dok se ne vidi kraj forme, pa su uvek na dohvat. Na laptopu (oko 1366 × 650) strana je visoka 1114 px umesto 1531, a na prvom ekranu su Person i cela kartica Practice. Telefon i tablet imaju jednu kolonu kao do sada, sa istom trakom na dnu.

### Pregled profila klijenta na laptopu (11. 12. 2026)

Na vrhu taba „Overview“, odmah ispod tabova, je traka od četiri pokazatelja, kao na dashboardu: „Consultations“ (ukupno i koliko je završeno), „Received“ (uplate minus povraćaji), „Outstanding“ (iznos i za koliko konsultacija) i „Last activity“ (relativno, sa datumom). Prva tri vode na tab Consultations, odnosno na uplate klijenta; „Last activity“ ne vodi nigde. Broj beleški i fajlova ostaje na tabovima, pa nekadašnja kartica „Summary“ više ne postoji. Desna kolona počinje onim što treba pred konsultaciju: privatne beleške, otvoreni zadaci, kontakt, klijentski portal i upravljanje klijentom. Na laptopu (oko 1366 × 650) novac i poslednja aktivnost su na prvom ekranu, a strana je visoka 1335 px umesto 1485. Na telefonu su pokazatelji dva po dva, od tableta u jednom redu.

### Tab „Birth data & chart“ na laptopu (11. 12. 2026)

Od 1024 px karta je u dve kolone. Levo je kartica sa točkom („Natal chart“, izbor sistema kuća, PDF). Desno su podaci rođenja, napomene (npr. za Whole Sign), tabele Positions, House cusps i Aspects, a ispod njih čime je karta izračunata (zodijak, sistem kuća, Swiss Ephemeris i fajlovi efemerida, tzdata, julijanski dan). Točak ostaje ispod gornje trake dok se desna kolona skroluje, pa se uz svaki red tabele vidi šta se na točku istaklo. Veličina mu prati visinu prozora, najviše 600 px i najmanje 340 px, da cela kartica stane na ekran: 440 px na 1366 × 650, 390 px na 1280 × 600 i 600 px na 1920 × 1080. Točak sada počinje na 240 px umesto na 633. Na tabletu i telefonu je jedna kolona: podaci rođenja, točak, tabele. Isti raspored imaju i tab karte povezane osobe (vidi „Strana povezane osobe na laptopu“) i tab „Chart“ konsultacije (vidi „Konsultacije na laptopu“). Dok karte nema (nepotpuni podaci, računanje u toku ili neuspelo), podaci rođenja stoje sami, kao ranije.

**Uvećan točak.** Dugme sa ikonicom u gornjem desnom uglu točka otvara isti točak u prozoru preko strane: na laptopu oko 610 px umesto 440, a na 1920 × 1080 oko 880 px. Na širokom ekranu točak zauzima celu visinu prozora, a naslov i legenda aspekata su u uglovima koje okrugli točak ostavlja slobodne. Desno, ispod dugmadi, su sve tabele karte, jedna ispod druge: Positions, House cusps i Aspects (na predlog korisnika). Redovi su gušći nego na strani, pa tabela pozicija cela staje na 1366 × 650 i 1280 × 600. Skroluju se samo tabele, a naslov tabele ostaje na vrhu dok se kroz nju skroluje. Pokazivanje između tabela i točka radi kao na strani. Na uskom ili visokom ekranu tabele su ispod točka i skroluje se ceo prozor. „Full screen“ daje točku ceo ekran, bez traka pregledača. Prozor se zatvara na „Close“ ili Esc (u celom ekranu prvi Esc vraća u prozor), a fokus se vraća na dugme. Dugme ima svaki natalni točak: na profilu klijenta, kod povezane osobe i na konsultaciji; u detalju termina isti prikaz otvara „Show chart“. Imaju ga i točak tranzita i točak sinastrije (odeljci ispod).

### Tab „Transits“ na laptopu (11. 12. 2026)

Na 1366 × 650 točak tranzita bio je 720 px, pa se ni ceo nije video na ekranu, a kontakti i planete bili su ispod njega. Od 1280 px, na profilu klijenta i kod povezane osobe, točak je levo, a desno su kontakti sa natalnom kartom, planete u izabranom trenutku i, na dnu, čime je proračun napravljen. Desna kolona je široka do 36rem (576 px na laptopu), a točak dobija ostatak širine. Zaglavlje kartice sa izborom trenutka, „Now“ i PDF-om ostaje na vrhu kartice i odlazi sa skrolovanjem. Točak i legenda zatim ostaju ispod gornje trake dok se desna kolona skroluje, pa se uz svaki kontakt vidi njegova linija. Veličina točka prati visinu prozora: 446 px na 1366 × 650, 359 px na 1280 × 600 i 720 px na 1920 × 1080. Napomena o prstenovima je iznad točka. Strana je visoka 1548 px umesto 1937. Između 1024 i 1280 px desna kolona od 36rem ostavila bi točku premalo mesta, pa je točak iznad tabela, kao na tabletu i telefonu (izmena istog dana, uz sinastriju).

Tabela kontakata ima pet kolona: tranzit, aspekt, natalna tačka, orb, a ispod orba sitnije „applying“ ili „separating“, pa datumi tačnosti. Ranije je „applying / separating“ imalo svoju kolonu, a bez nje tabela staje uz točak. Na profilu i u uvećanom prikazu redovi su gušći.

Dugme za uvećanje u uglu točka otvara tranzite preko strane. Naslov je „{ime} · transits“, a ispod njega trenutak tranzita. Desno su kontakti, pa planete u tom trenutku, jedna tabela ispod druge, kao kod natalne karte.

Povezana osoba ima isti raspored (vidi „Strana povezane osobe na laptopu“).

### Tab „Synastry“ na laptopu (11. 12. 2026)

Točak sinastrije je bio iznad tabela, pa se uz kontakt nije videla njegova linija. Od 1280 px točak sinastrije (ili kompozita) je levo, a desno, u koloni do 32rem, tabele otvorenog prikaza i čime su karte izračunate: kod sinastrije lični kontakti, svi kontakti i svaka osoba u kućama druge, kod kompozita pozicije, kuspide i aspekti. Kad se zaglavlje kartice odskroluje, točak i legenda ostaju ispod gornje trake, kao kod tranzita. Ispod 1280 px točak je iznad tabela, kao ranije. U zaglavlju kartice izbor osobe se sužava (najviše 16rem, ime se skraćuje), pa „Synastry / Composite“ i PDF uvek staju u isti red. Dok se računa poređenje sa drugom osobom ili drugi prikaz, preko točka stoji „Comparing…“.

Dugme za uvećanje u uglu točka otvara točak preko strane. Naslov je otvoreni prikaz („Synastry“ ili „Composite“), ispod njega par („Ana Marković and Marko Marković“), a desno sve tabele tog prikaza, jedna ispod druge. Drugi red naslova (i trenutak tranzita) piše se običnim slovima, ne slovima za brojeve.

### Brisanje klijenta (Faza 8b, implementirano)

Kada klijent zatraži brisanje svojih podataka, vlasnik prakse na profilu bira „Delete permanently“ i upisuje puno ime klijenta (veličina slova i razmaci nisu bitni). Brisanje je odmah i nepovratno — za ostavljanje po strani postoji arhiva. Briše se: klijent, podaci rođenja, konsultacije, beleške, fajlovi (i sa diska), karte, termini, zadaci, stavke vremenske linije, veze sa drugim klijentima, povezane osobe koje postoje samo kroz njega (i zapis osobe koja je postala ovaj klijent) i raniji izvozi prakse (sadrže klijenta). **Uplate ostaju** kao iznos, valuta, dan i način, bez klijenta, svrhe, reference i napomene; na strani Payments su „Deleted client“, ulaze u zbirove i izvoz i mogu se samo ukloniti, ne i menjati. Audit log beleži brojeve, nikad ime. Član prakse koji nije vlasnik ne vidi ovu opciju (403).

## Podaci rođenja

- datum rođenja;
- lokalno vreme rođenja;
- mesto i država rođenja;
- vremenska zona mesta rođenja (IANA);
- geografske koordinate;
- preciznost vremena: `exact`, `approximate`, `unknown`, `rectified`;
- izvor podatka;
- dodatna napomena.

### Geokodiranje je obavezno

U verziji 1 koordinate su bile opcione. Za proračun karte to više nije održivo.

Zahtevi:

- unos mesta rođenja koristi autocomplete koji razrešava naziv mesta, državu, `latitude`, `longitude` **i** IANA vremensku zonu;
- razrešene vrednosti se **zamrzavaju** u zapisu klijenta; zona se nikada ne razrešava ponovo u trenutku proračuna, jer bi to dalo različite karte za isti unos;
- ručna korekcija koordinata i zone mora biti moguća, jer istorijske granice i nazivi mesta nisu uvek tačni;
- ako geokoder ne uspe, klijent se može sačuvati bez koordinata, ali se karta ne računa i prikazuje se jasna poruka šta nedostaje;
- provajder geokodiranja se poziva kroz apstrakciju, da bi mogao biti zamenjen.

**Odluka (24. 9. 2026):** lokalna kopija GeoNames baze (CC BY 4.0) u sopstvenoj MariaDB tabeli, sa sopstvenim autocomplete-om. Nijedan unos ne odlazi trećoj strani, rezultati se smeju trajno čuvati, a svaki zapis već sadrži IANA zonu. Mesta u zemlji prakse rangiraju se više; pretraga pronalazi i druga pisma (ćirilica) i istorijske nazive (Titograd → Podgorica). Za ručno unete koordinate zona se predlaže prema najbližem mestu. Geoapify ostaje rezervni izvor iza istog interfejsa, ako se pokaže da mesta nedostaju. U aplikaciji se navodi „Place data © GeoNames“.

**Obim (izmereno u Fazi 2):** koristi se skup svih naseljenih mesta (5,2 miliona). Izvod `cities500` ima samo 492 mesta u Srbiji, 66 u Crnoj Gori i 313 u BiH, dok svih naseljenih mesta ima 9.514, 4.041 i 21.984, a klijenti su često rođeni u selima. Pun skup zauzima oko 1 GB, a lokalni uvoz traje oko 13 minuta; nove tabele se prave pored postojećih i atomski zamenjuju, pa pretraga radi i tokom mesečnog osvežavanja.

**Pretraga:** tačan naziv uvek pronalazi i najmanje mesto; početak od 3–4 slova pretražuje veća mesta (preko 1.000 stanovnika ili administrativna sedišta); od 5 slova i sela. Rangiranje kombinuje: poklapanje sopstvenog imena (jače od alternativnog), zemlju prakse i broj stanovnika. Uz naziv se prikazuje okrug (admin2), da se razlikuju istoimena sela. Izmereno lokalno na punom skupu: najsporiji upit oko 80 ms.

### `time_accuracy` određuje šta se prikazuje

Polje nije više samo informativno. Ono direktno kontroliše obim proračuna:

| Vrednost | Šta se računa i prikazuje |
|---|---|
| `exact` | Pun set: planete, uglovi, kuće, aspekti |
| `rectified` | Pun set, uz oznaku da je vreme rektifikovano |
| `approximate` | Pun set, uz vidljivo upozorenje da su uglovi i kuće nepouzdani |
| `unknown` | Samo planetarne pozicije za 12:00 UT; bez uglova i kuća; Mesec se prikazuje kao opseg stepeni |

Kod nepoznatog vremena Mesec pređe oko 13° dnevno i može promeniti znak, pa se prikazuje opseg umesto tačne pozicije.

Za datume rođenja pre 1970. prikazuje se diskretna napomena da istorijski podaci o vremenskim zonama mogu biti nepouzdani u pojedinim regionima.

## Karte i proračun

Detaljna specifikacija: `11-astrology-calculation-module.md`.

### P0 — planetarne pozicije

- tabela pozicija planeta po znaku, stepenu i minutu;
- oznaka retrogradnog kretanja;
- prikaz na profilu klijenta;
- poštovanje pravila iz `time_accuracy`.

### P1 — puna natalna karta

- Ascendent, Medium Coeli i ostali uglovi;
- kuspide kuća prema izabranom sistemu;
- aspekti sa orbima podesivim po workspace-u;
- SVG prikaz točka karte;
- izbor zodijaka: `tropical` ili `sidereal` sa ayanamsom;
- izbor sistema kuća;
- karta se može priložiti konsultaciji kao snimak stanja;
- izvoz karte u PDF.

> Status posle Faze 5 (24. 9. 2026): uglovi (ASC, MC, DSC, IC; Vertex u podacima), 12 kuspida u deset sistema kuća, aspekti sa orbima po workspace-u, SVG točak, tabele pozicija sa kućama, kuspida i aspekata, i snimak sa svim tim na konsultaciji. Podrazumevani sistem kuća je sa workspace-a; na ekranu karte može se izabrati drugi, samo za taj prikaz (svaki sistem je zaseban keširan proračun). Izvoz u PDF ostaje za Fazu 9.

> Izvoz u PDF (4. 12. 2026): dugme „PDF“ u zaglavlju natalne karte (klijent i povezana osoba), tranzita i sinastrije preuzima ono što je na ekranu — točak, tabele, napomene, ime, logo i boju prakse, i čime je karta izračunata. Karta je u izabranom sistemu kuća, tranziti za prikazani trenutak, sinastrija ili kompozit za izabranu osobu. Samo u Professional paketu (dokument 07); u Solo paketu i trialu dugme ima katanac i vodi na Plan & billing. Detalji su u dokumentu 11, „Izvoz karte u PDF“.

### P1 — tranziti

- trenutne planetarne pozicije u odnosu na natalnu kartu;
- aspekti tranzita prema natalnim telima;
- izbor proizvoljnog datuma;
- prikaz na profilu klijenta i pre konsultacije.

> Implementirano u Fazi 7a (25. 9. 2026): tab „Transits“ na profilu klijenta i na strani povezane osobe — trenutak se bira na satu astrologa („Now“ vraća na sada) i ostaje u adresi strane; dvostruki točak (natalna karta unutra, tranzitne planete na spoljnom prstenu, linije kontakata po tipu aspekta); tabela kontakata tranzit → natal po orbu, sa aplikujućim/separirajućim i datumima kada je spora planeta (Jupiter–Pluton, Hiron) tačna u godini pre i posle izabranog trenutka; tranzitne pozicije sa natalnom kućom. Tranziti se mere prema natalnim telima i, uz poznato vreme rođenja, prema ASC i MC; kod nepoznatog vremena bez natalnog Meseca, kuća i uglova. Orbi za tranzite su zaseban, uži skup po workspace-u (Settings → Chart & methods). „Pre konsultacije“: iz detalja termina „Transits for this date“, sa konsultacije „Transits on this date“ (tab se otvara u vreme termina ili konsultacije), i kartica „Before your next consultations“ na dashboardu. Hiron je od 7a i u natalnoj karti. Tranziti se računaju po zahtevu i ne keširaju se.

### P1 — nebo (Sky calendar)

Dodato 25. 9. 2026: strana je postojala u prototipu (`sky.html`, levi meni *Practice* → „Sky calendar“), ali nije bila u specifikaciji. Odgovara na drugo pitanje od tranzita: šta radi samo nebo, bez ičije karte.

- aspekti između dve planete na nebu (npr. Mars kvadrat Saturn) sa tačnim minutom kada se ostvaruju;
- stanice: planeta staje i kreće retrogradno ili direktno;
- ulazak planete u znak (i povratak u prethodni dok je retrogradna);
- mlad i pun Mesec;
- retrogradni prolazi: isti aspekt koji se zbog retrogradnosti ostvari dva ili tri puta nad približno istim stepenom, prikazan kao jedan luk;
- trenutne pozicije planeta sa brzinom i oznakom ℞;
- izbor perioda i filteri po planeti, vrsti događaja i aspektu.

> Implementirano u Fazi 7d (25. 9. 2026), obim po odluci korisnika: prototip + stanice, ulasci u znak i mlad / pun Mesec.
>
> - Tela: Sunce–Pluton i Hiron. Mesec samo u mladom i punom Mesecu — njegovih aspekata bilo bi oko 130 mesečno. Aspekti: konjunkcija, sekstil, kvadrat, trigon, kvinkunks, opozicija. Pomračenja nisu uključena (traže posebne proračune; kasnije).
> - Period počinje izabranim danom (podrazumevano danas) i traje 7, 30, 90 dana ili godinu dana; ograničenje prototipa od 90 dana otpada, jer je prototip imao samo približne pozicije. Prethodni / sledeći period i „Today“.
> - Vremena su na satu astrologa, sa nazivom zone (prototip je bio u UTC-u, aplikacija svuda koristi sat astrologa); događaji su grupisani po danima tog sata.
> - Znakovi i ulasci su u zodijaku prakse (kod sideričnog zodijaka strana to kaže); aspekti, stanice i mene su isti u oba zodijaka.
> - Aspekt se ispisuje sa bržom planetom prvom („Mars kvadrat Saturn“), uz stepen i znak obe planete i ℞; tvrdi aspekti (kvadrat, opozicija) su upozoravajuće boje, ostali informativne — kao u prototipu.
> - Retrogradni prolazi se traže godinu dana pre i posle perioda; prolazi van perioda su prikazani bleđe.
> - Pozicije: „sada“ kada je današnji trenutak u periodu, inače na početku perioda.
> - Uz tabelu pozicija je mali točak neba za isti trenutak (od 11. 12. 2026; raspored u odeljku „Nebo na laptopu“): planete i linije aspekata između njih po orbisima prakse, kao na natalnoj karti; bez kuća i uglova, jer nebo nije ničija karta, pa je 0° Ovna levo. Red tabele i planeta na točku su povezani kao kod karte (dokument 11, „Prikaz“).
> - Period i filteri su u adresi strane (`/sky?days=90&body=mars&type=aspect`).
> - Proračun je na serveru, po zahtevu, bez keša (kao tranziti); tačan minut je proveren nezavisnim proračunom u tom trenutku (dokument 11, „Stanje posle Faze 7d“).

### Nebo na laptopu (11. 12. 2026)

Strana ima dva taba, „Events“ i „Positions“; tab je u adresi strane (`?tab=positions`). Ispod tabova su izbor perioda i filteri u jednom niskom redu, bez natpisa iznad polja (nazivi ostaju za čitače ekrana). Filteri planete, vrste i aspekta postoje samo na tabu „Events“.

- **Events:** lista događaja, a od 1024 px pored nje kolona od 340 px sa retrogradnim prolazima. Kolona ostaje ispod gornje trake dok se lista skroluje. Kada filter vrste nije „aspekti“, kolone nema i lista zauzima celu širinu.
- **Positions:** raspored kao karta klijenta, točak neba levo, ispod gornje trake, a tabela pozicija desno. Ranije je tabela bila ispod točka, pa se nije videlo šta je na točku istaknuto (korisnik). Ispod naslova točka piše trenutak. Red tabele i planeta na točku su povezani. Dugme za uvećanje otvara točak u prozoru preko strane, uz tabelu pozicija. Na 1366 × 650 i 1280 × 600 cela tabela staje pored točka, bez vodoravnog pomeranja.

### P1 — sinastrija i kompozit

Dodato 25. 9. 2026: prototip je imao tab „Synastry“ na profilu klijenta i „Compare charts“ kod povezane osobe, označene kao „nije u prvom izdanju“; korisnik je odlučio da se sinastrija uradi pre zatvorene bete, a uz nju i kompozit (prototip ga nije imao).

- poređenje natalne karte klijenta sa kartom povezane osobe ili drugog klijenta;
- dvostruki točak: klijent unutra, druga osoba na spoljnom prstenu, linije kontakata;
- kontakti između dve karte po orbu, sa izdvojenim kontaktima ličnih planeta (Sunce, Mesec, Venera, Mars);
- planete i uglovi svake osobe u kućama druge;
- kompozitna karta para (središnje tačke) sa kućama i aspektima.

> Implementirano u Fazi 7e (25. 9. 2026):
>
> - Tab „Synastry“ na profilu klijenta, posle „Transits“. Bira se povezana osoba ili povezani klijent sa kartom (prvi takav je podrazumevan), ili bilo koji drugi klijent preko pretrage („Another client…“). Ko se poredi i koji je prikaz otvoren stoji u adresi (`?tab=synastry&with=person-5&view=composite`). „Compare charts“ u tabu „Related people“ i „Compare with …“ na strani povezane osobe otvaraju isti tab.
> - Kontakti: svaka tačka druge osobe prema svakoj tački klijenta — tela bez srednjeg čvora i, uz poznato vreme rođenja te osobe, ASC i MC; dva ugla (npr. ASC na ASC) jesu kontakt. Tačka druge osobe je prva („Markova Venera trigon Anin Mars“), kao u prototipu. Obe karte miruju, pa nema približavanja i razilaženja. Orbi su natalni orbi prakse (odluka korisnika; poseban skup se dodaje ako ga validacioni razgovori traže). Lični kontakti (Sunce, Mesec, Venera, Mars međusobno) su izdvojeni i prikazani svi; u listi svih kontakata prvih 20, ostali na klik.
> - Kuće: planete i uglovi druge osobe u kućama klijenta i obrnuto (prototip je imao samo pozicije druge osobe).
> - Kompozit: svaka tačka na sredini kraćeg luka između iste tačke u dve karte. Kuće su sredine odgovarajućih kuspida (mere se od prve kuće svake karte, pa ostaju u redu), kod Whole Sign-a znakovi od kompozitnog ascendenta, a kada su karte nacrtane u različitim sistemima (jedna iznad polarnog kruga) — Porphyry iz kompozitnih uglova. MC je na strani koja ostaje iznad kompozitnog horizonta. Aspekti unutar kompozita po natalnim orbima.
> - Nepoznato vreme jedne osobe: bez njenih uglova i kuća, njen Mesec je izostavljen iz kontakata i nacrtan kao opseg; kompozit tada nema uglove ni kuće, a Mesec mu je opseg (pola zbira oba opsega).
> - Računa se na serveru pri svakom zahtevu iz dve keširane natalne karte, bez sopstvenog poziva engine-a, i ne čuva se; nema stavke na vremenskoj liniji. Prilaganje poređenja konsultaciji je kasnije (Faza 9); izvoz u PDF postoji od 4. 12. 2026 (vidi P0 — natalna karta).

### Kasnije

- solarni povratak;
- sekundarne progresije;
- fiksne zvezde i asteroidi;
- automatska tumačenja.

### Pravila

- proračun se uvek izvodi na serveru;
- rezultat je keširan, ali podaci rođenja ostaju jedini izvor istine;
- promena bilo kog ulaznog podatka poništava keš i vodi ponovnom proračunu;
- prethodne verzije proračuna se čuvaju, što je korisno pri rektifikaciji vremena;
- karta se nikada ne prikazuje bez podataka o engine-u i verziji koja ju je proizvela;
- ako traženi sistem kuća ne može da se nacrta na geografskoj širini rođenja (Placidus i Koch iznad polarnog kruga), karta prikazuje zamenski sistem (Porphyry) i to jasno kaže, uz širinu; nikada greška ni tiha zamena.

## Povezane osobe

Klijent može imati partnera, dete, roditelja, prijatelja, poslovnog partnera ili drugu povezanu osobu.

Povezana osoba može imati sopstvene lične i podatke rođenja, bez posebnog korisničkog naloga. Ako ima kompletne podatke rođenja, i za nju se može izračunati karta. Kasnije se može pretvoriti u samostalnog klijenta bez ponovnog unosa.

### Implementirano u Fazi 6a

- Vrste veze: partner (i bračni), dete, roditelj, brat/sestra, prijatelj, poslovni partner, drugo. Vrsta kaže šta je druga strana klijentu („dete“ na Aninom profilu znači Anino dete). Brat/sestra je dodat uz spisak iz specifikacije, jer porodične karte to traže.
- Klijent se povezuje sa novom povezanom osobom (ime, kontakt, podaci rođenja) ili sa drugim klijentom. Ista osoba može pripadati uz više klijenata (dete dva roditelja).
- Veza između dva klijenta je jedna i vidi se na oba profila, sa druge strane obrnuto (Anino „dete“ je na Markovom profilu „roditelj“); menja se i briše sa bilo koje strane.
- Podaci rođenja povezane osobe imaju istu strukturu i ista pravila kao kod klijenta (izbor mesta iz liste se zamrzava, ručne koordinate, `time_accuracy`, upozorenja o promeni sata), a karta se računa i kešira isto, sa izborom sistema kuća. Karta povezane osobe ne ide na vremensku liniju klijenta.
- Povezane osobe nemaju sopstvenu listu: dolaze preko taba „Povezane osobe“ na profilu klijenta. Uklanjanje poslednje veze uklanja i osobu (soft delete).
- „Napravi klijenta“: lični podaci i podaci rođenja se kopiraju kakvi jesu (mesto se ne traži ponovo, pa karta ostaje ista), sve veze prelaze na novog klijenta, a povezana osoba se uklanja uz zapis u kog klijenta je prešla.
- Sinastrija („Uporedi karte“ u prototipu) nije bila deo Faze 6; urađena je u Fazi 7e (vidi „P1 — sinastrija i kompozit“).

### Strana povezane osobe na laptopu (11. 12. 2026)

Strana povezane osobe ima tri taba, kao profil klijenta: „Overview“, „Birth data & chart“ i „Transits“. Overview su podaci rođenja i kome je osoba šta, a od 1024 px pored njih, u koloni od 340 px, kontakt i „Manage person“ (izmena, „Make a client“ i crveno brisanje, nikad u zaglavlju strane). Karta i tranziti imaju raspored kao na profilu klijenta: točak levo, a podaci rođenja i tabele desno (dokument 02, „Tab ‚Birth data & chart‘ na laptopu“ i „Tab ‚Transits‘ na laptopu“).

Forma za novu povezanu osobu je kao forma klijenta: od 1024 px kartica „Relationship“ (šta je osoba klijentu i beleška) je bočna kolona od 320 px pored kartica „Person“ i „Birth data“, forma je široka do 1200 px, a Cancel i Save su u traci na dnu prozora dok se ne vidi kraj forme. Izmena postojeće osobe nema tu karticu (veze se menjaju na profilu klijenta) i ostaje u jednoj koloni, sa istom trakom.

## Astrološke metode

Metode postoje na tri nivoa:

- metode koje koristi workspace;
- metode povezane sa klijentom;
- metode korišćene na konkretnoj konsultaciji.

Služe za organizaciju, filtriranje, statistiku i **predlaganje podrazumevanih parametara karte**. Predlog je uvek promenljiv ručno.

## Konsultacije

> Ranije nazvano „Seanse". Entitet je preimenovan u `Consultation`.

Konsultacija sadrži:

- klijenta;
- vrstu usluge;
- datum, vreme i trajanje;
- status: `draft`, `scheduled`, `completed`, `cancelled`, `no_show`;
- korišćene astrološke metode;
- teme i pitanja;
- interne beleške;
- sažetak namenjen klijentu;
- zaključke i naredne korake;
- status naplate;
- priloge;
- opciono priloženu kartu kao snimak stanja u trenutku konsultacije.

`internal_notes` i `client_summary` moraju biti odvojeni podaci.

### Implementirano u Fazi 4

- Dok usluge ne postoje (Faza 6), vrstu konsultacije opisuje slobodan **naslov** (npr. „Natalno čitanje“); `service_id` i `appointment_id` dolaze sa uslugama i terminima, a status naplate sa uplatama (Faza 7). Od Faze 6a konsultacija ima i uslugu (vidi „Usluge“); naslov ostaje opcion.
- Datum i vreme se unose kao lokalno vreme u izabranoj IANA zoni (podrazumevano zona astrologa) i čuvaju u UTC-u zajedno sa zonom. Promena samo zone zadržava uneto vreme („15:00, ali u Lisabonu“).
- Svaki status osim `draft` traži datum; nacrt može biti bez njega.
- Klijent konsultacije se bira jednom, pri kreiranju, i više se ne menja — beleške, fajlovi i snimak karte pripadaju tom klijentu.
- Interne beleške, sažetak za klijenta i zaključci su tri odvojena polja sa formatiranim tekstom (vidi „Beleške“); liste konsultacija ih ne vraćaju, samo pojedinačna konsultacija.
- **Snimak karte:** konsultaciji se prilaže trenutna natalna karta klijenta (`chart_calculation_id`). Proračuni se nikada ne prepisuju, pa kasnija ispravka podataka rođenja pravi novu kartu, a priložena ostaje kakva je bila. Od Faze 5 snimak sadrži i uglove, kuće, aspekte i točak; snimci napravljeni ranije ostaju samo sa pozicijama i to je na njima naznačeno.
- Brisanje konsultacije je soft delete i briše i njene priloge; beleške povezane sa njom ostaju kod klijenta.

### Konsultacije na laptopu (11. 12. 2026)

**Lista.** Svaka konsultacija je u dva kratka reda: naslov (sa tačkom boje usluge), a ispod njega sitnije trajanje, usluga (kad postoji i naslov) i teme, razdvojeni sa „·“. Predugo ime klijenta ili tekst završava se sa „…“. Kolona metoda prikazuje prvu metodu i „+N“ za ostale; tooltip na „+N“ navodi ostale, a čitač ekrana čuje sve. Na 1280 px tabela više nema vodoravno pomeranje, a redovi su visoki 54–62 px. Isto važi i za tab „Consultations“ na profilu klijenta.

**Konsultacija.** Konsultacija sa priloženom kartom imala je u „Details“ formu, a pored nje kartu sa tabelama jednu ispod druge; korisniku to nije odgovaralo, pa karta ima svoj tab. Tabovi su „Details“, „Chart“, „Notes“, „Files & links“, „Follow-ups“ i „Billing“.

- „Details“ je forma široka kao ostale forme (najviše 896 px; forme nikad ne zauzimaju celu širinu), a ispod nje crveno brisanje. Cancel i Save su u traci na dnu prozora dok se ne vidi kraj forme, kao u formi klijenta. Cancel vodi nazad bez čuvanja: na tab „Consultations“ klijenta, a nova konsultacija bez klijenta na listu konsultacija.
- „Chart“: priložena karta ima raspored kao na profilu klijenta — točak levo, a desno kartica snimka (zamena, uklanjanje, „Transits on this date“) i tabele. Bez priložene karte tab nudi da se priloži.
- „Notes“ i „Follow-ups“ imaju raspored kao kod klijenta: lista, a od 1024 px pored nje forma od 380 px.
- „Billing“ i forma za dodavanje linka u „Files & links“ široki su najviše 896 px. Napomena o honoraru kaže da se on unosi na tabu „Details“.

## Vremenska linija klijenta

Centralni ekran prikazuje hronološki:

- kreiranje i promene profila;
- termine;
- završene konsultacije;
- beleške;
- postavljene fajlove;
- uplate;
- zadatke i follow-up aktivnosti;
- izmene podataka rođenja koje su promenile kartu.

Filteri: `all`, `consultations`, `notes`, `files`, `payments`, `tasks`, `charts`.

### Implementirano u Fazi 4

Vremenska linija se čita iz projekcione tabele `activity_events` (dokument 05), jednim indeksiranim i paginiranim upitom, najnovije prvo. Sadrži: dodavanje klijenta, izmene profila (samo nazivi promenjenih polja, nikad vrednosti), arhiviranje i vraćanje, izmene podataka rođenja, svaki novi proračun karte (prvi ili ponovni, sa zodijakom i engine-om), konsultacije (na datumu konsultacije, pa buduće stoje na vrhu kao „predstojeće“), beleške i fajlove. Privatne beleške i fajlovi se na vremenskoj liniji vide samo autoru.

Filteri u interfejsu: `all`, `consultations`, `notes`, `files`, `charts`; API prima i `profile`. `payments` i `tasks` se dodaju sa svojim fazama.

Od Faze 6b postoji i filter `appointments` (termini, pomeranja i otkazivanja), a od Faze 6c `tasks`: zadatak klijenta ima stavku u trenutku dodavanja (naslov, rok, prioritet, a kad je gotov i oznaka „završen“) i, dok je završen, drugu stavku u trenutku završetka. Ponovo otvoren zadatak gubi stavku završetka; obrisan zadatak nestaje sa vremenske linije. Od Faze 7b postoji i filter `payments`: uplata, avans ili povraćaj na dan kada je novac stigao (samo datum, bez vremena), sa iznosom i referencom; vodi na konsultaciju ili termin za koji je plaćeno. Obrisana uplata nestaje sa vremenske linije.

## Beleške

- rich-text sadržaj;
- povezivanje sa klijentom ili konsultacijom;
- privatna ili deljiva vidljivost;
- oznake;
- prilozi;
- soft delete i istorija osnovnih promena.

### Implementirano u Fazi 4

- Formatiran tekst se čuva kao HTML koji je prošao listu dozvoljenih elemenata: pasusi, naslovi, liste, citati, podebljano, kurziv, podvučeno, precrtano, kod, horizontalna linija i linkovi (`http`, `https`, `mailto`, uvek sa `rel="noopener noreferrer nofollow"`). Skripte, slike, stilovi, iframe-ovi, forme i event atributi se uklanjaju na serveru (`App\Support\RichText`, Symfony HtmlSanitizer), pa frontend čuvani HTML samo prikazuje. Običan tekst bez oznaka postaje pasusi. Isto važi za interne beleške, sažetak i zaključke konsultacije.
- Editor je TipTap (MIT), sa trakom samo za ono što server propušta.
- Nova beleška je privatna dok se drugačije ne označi. Privatnu belešku vidi i menja samo autor — za sve ostale ona ne postoji (404, ne 403). Timske i deljive beleške čitaju svi članovi; menjaju ih autor i vlasnik workspace-a.
- Beleška pripada jednom klijentu i može biti vezana za jednu njegovu konsultaciju.
- Odloženo: oznake na beleškama, prilozi na beleškama i istorija izmena (za sada samo `updated_at`).

## Fajlovi i dokumenti

Podržani tipovi sadržaja:

- JPG, PNG i WebP slike;
- PDF i DOCX dokumenti;
- audio i video u dozvoljenim formatima;
- tekstualni sadržaj;
- eksterni linkovi;
- drugi eksplicitno dozvoljeni fajlovi.

Fajl može biti povezan sa klijentom, konsultacijom, beleškom ili zadatkom.

Vidljivost:

- `private` — vidi astrolog;
- `team` — vide ovlašćeni saradnici;
- `shared_with_client` — vidi i klijent u klijentskom portalu (Faza 9a; u aplikaciji oznaka „Visible in the client portal“).

### Implementirano u Fazi 4

| Vrsta | Ekstenzije |
|---|---|
| Slike | `jpg`, `jpeg`, `png`, `webp` |
| Dokumenti | `pdf`, `docx`, `txt`, `md` |
| Audio | `mp3`, `m4a`, `wav`, `ogg` |
| Video | `mp4`, `mov`, `webm` |

- Fajl se prihvata samo ako je ekstenzija na listi **i** ako sadržaj (fileinfo) odgovara toj ekstenziji; DOCX se prepoznaje po sadržaju ZIP arhive. Skripta preimenovana u `.pdf`, SVG i HTML se odbijaju. Sačuvani MIME tip je naš, ne onaj koji je poslao browser.
- Ograničenje veličine: `ATTACHMENTS_MAX_MB` (podrazumevano 100 MB), ali ne više od PHP limita `upload_max_filesize` i `post_max_size`; interfejs prikazuje manju vrednost.
- **Eksterni linkovi** (npr. snimak sesije na Zoom-u ili dokument na Drive-u) čuvaju se kao prilog vrste `link`, samo `http`/`https`.
- Fajl ili link može biti na klijentu ili na njegovoj konsultaciji; prilozi na beleškama i zadacima dolaze kasnije. Lista fajlova klijenta obuhvata i one sa njegovih konsultacija.
- Vidljivost važi i za download: tuđ privatni fajl je 404. Novi fajlovi su privatni dok se drugačije ne izabere; vidljivost i naziv se mogu promeniti, sam fajl ne.
- Obrisan fajl je soft delete i ostaje na disku 30 dana (može se vratiti), zatim ga pravila čuvanja podataka brišu iz baze i sa diska (Faza 8b, `data:prune`).
- Slike (JPEG, PNG, WebP) se pre čuvanja čiste od metapodataka — GPS položaj, fotoaparat, autor, komentari, dodatne slike iz telefona — bez ponovnog kodiranja piksela; orijentacija JPEG fotografije se zadržava (Faza 8a). Veličina i kontrolni zbir opisuju sačuvan fajl. PDF i Word dokumenti se ne menjaju.
- Preuzimanje fajla se beleži u audit log (ko, koji fajl, kada).

## Usluge

- naziv i opis;
- trajanje;
- cena i valuta;
- boja u kalendaru;
- online ili uživo;
- aktivna/neaktivna;
- potreban avans;
- dozvoljene astrološke metode.

### Implementirano u Fazi 6a

- Cena se čuva kao ceo broj u najmanjoj jedinici valute (4900 = 49,00 EUR), u jednoj od valuta koje workspace sme da izabere; bez cene je dozvoljeno („zavisi“). Valute bez decimala (JPY, ISK, CLP) su izuzetak, a SPA broj decimala dobija sa servera.
- Boja je jedna od osam imenovanih boja vezanih za dizajn tokene (indigo, nebo, tirkiz, zelena, ćilibar, koral, ruža, ljubičasta), ne proizvoljan hex, da bi bila čitljiva u noćnoj i dnevnoj temi.
- „Online ili uživo“ ima i treću vrednost, „online ili uživo“ — tada termin (6b) bira jedno od dva.
- Naziv je jedinstven u workspace-u. Usluge vide svi članovi, a menja ih vlasnik workspace-a (kao sopstvene metode).
- Usluga koju koristi bar jedna konsultacija (i obrisana) ne može da se obriše, samo deaktivira; neaktivna usluga ostaje na starim konsultacijama, ali se ne bira za nove.
- „Potreban avans“ je za sada samo oznaka; uplate dolaze u Fazi 7. „Dozvoljene metode“ su predlog: nova konsultacija sa uslugom dobija te metode ako nijedna nije izabrana, ali ih astrolog može promeniti.
- Konsultacija ima opcionu uslugu; nova konsultacija preuzima trajanje usluge ako trajanje nije uneto. Bez naslova, konsultacija se na listi, u zaglavlju i na vremenskoj liniji zove po usluzi, a preimenovanje usluge osvežava vremensku liniju.

### Implementirano u Fazi 9b

- **„Bookable in the client portal“** (podrazumevano isključeno): klijent u portalu može da zakaže samo aktivnu uslugu sa ovom oznakom. U listi usluga takva usluga nosi oznaku „Portal“. Menja je vlasnik, kao i ostala polja usluge. Klijent vidi naziv, opis, trajanje, način održavanja, cenu (samo informativno, „· paid to the practice“) i napomenu da usluga traži avans — vidi „Klijentski portal — zakazivanje“.

### Usluge na laptopu (11. 12. 2026)

Forma usluge je kartica široka najviše 896 px. Cancel i Save su ispod kartice, u traci na dnu prozora dok se ne vidi kraj forme, kao u formi klijenta. Brisanje ostaje posebna kartica ispod forme. Lista usluga je stala i na 1366 i na 1280 px, pa nije menjana.

## Kalendar i termini

### MVP

- kalendarski i list pregled;
- ručno kreiranje termina;
- povezivanje sa klijentom i uslugom;
- vremenska zona;
- pomeranje i otkazivanje;
- status termina;
- interna beleška;
- podsetnik astrologu.

### Implementirano u Fazi 6b

- Kalendar sa prikazima dan, nedelja, mesec i agenda (agenda je podrazumevana na telefonu), u zoni astrologa; svaki termin čuva zonu u kojoj je unet i u detaljima pokazuje i to vreme. Filteri: usluga, status, online/uživo (filter po astrologu dolazi sa timovima).
- Novi termin iz praznog polja (pola sata) ili dugmetom; sa profila klijenta „New appointment“. Trajanje i mesto održavanja dolaze iz usluge ako nisu uneti.
- Statusi: zakazan, održan, otkazan, klijent nije došao. Otkazivanje traži razlog i ne briše termin; otkazan termin može ponovo da se zakaže. Brisanje termina ne postoji.
- Pomeranje menja isti termin, a vremenska linija klijenta beleži „pomeren sa X na Y“; otkazivanje beleži vreme i razlog.
- Preklapanje (odluka korisnika, 24. 9. 2026): server u transakciji pronalazi termine istog astrologa u isto vreme i vraća ih; astrolog vidi šta se preklapa i može svesno da sačuva. U kalendaru je preklapanje označeno sa ⚠ i tekstom. Otkazani termini ne zauzimaju vreme.
- Iz detalja termina: „Zabeleži konsultaciju“ otvara formu konsultacije popunjenu klijentom, uslugom i vremenom; konsultacija se vezuje za termin (najviše jedna po terminu), a termin postaje održan. Na vremenskoj liniji tada konsultacija zamenjuje termin. Iz detalja se otvara i klijent i njegova natalna karta, bez napuštanja kalendara (od 11. 12. 2026 uvećana, preko kalendara), a od Faze 7a i tranziti za vreme termina („Transits for this date“).
- Podsetnici astrologu dolaze u Fazi 7 (sa email notifikacijama); prevlačenje termina mišem kasnije.

### Implementirano u Fazi 7c

- **Podsetnik astrologu** (odluka korisnika, 25. 9. 2026): email pre termina, podrazumevano 24 sata ranije. U formi termina polje „Reminder“ nudi drugo vreme (15 i 30 minuta, 1, 2, 3, 6 i 12 sati, 1 i 2 dana) ili „No reminder“; novi termin počinje od uobičajenog vremena iz Settings → Notifications.
- Pomeranje termina pomera i podsetnik (pomeren termin dobija nov podsetnik i kada je stari već poslat); otkazan termin ne šalje podsetnik, a ponovo zakazan ga opet dobija. Kada je vreme podsetnika već prošlo u trenutku zakazivanja (npr. termin za danas po podne uz podsetnik dan ranije), podsetnik se ne šalje.
- Podsetnik ide astrologu koji vodi termin, na njegovom satu i sa nazivom zone. Mejl je opšti: dan, vreme od–do i zona, i dugme ka terminu u kalendaru — bez imena klijenta i bilo kakvog podatka o njemu (dokument 10: privatni detalji se učitavaju tek posle prijave).
- Detalj termina kaže šta je sa podsetnikom: kada ide („1 day before · email Sep 29, 2:00 PM“), da je pomeren iz tihih sati, da je poslat, da ga nema, da su podsetnici isključeni ili da je njegovo vreme već prošlo.

### Kalendar na laptopu (11. 12. 2026)

Od 1024 px kalendar staje u prozor: sati dana i nedelje se skroluju unutar kalendara ispod naziva dana, mesec deli visinu na šest nedelja, a panel termina je visok kao kalendar i skroluje se iznutra. Karta klijenta iz detalja termina otvara se uvećana, preko kalendara. Detalji su u dokumentu 10, „Prikazi astrologa — Na laptopu“.

### Implementirano u Fazi 9b

Termini iz klijentskog portala u kalendaru (oznaka ◇ i „Booked in the portal“), status „Awaiting confirmation“ za zahtev koji čeka potvrdu (filter, isprekidan termin), „Confirm“ / „Decline“ u detalju termina i na dashboardu, i „Email the client …“ pri otkazivanju i pomeranju — vidi „Klijentski portal — zakazivanje (Faza 9b)“ na kraju dokumenta.

### Posle MVP-a

- ~~javna booking stranica~~ — urađeno 4. 12. 2026 (vidi „Javna stranica za zakazivanje“ na kraju dokumenta);
- ~~radno vreme i dostupnost~~ — urađeno u Fazi 9b (Settings → Availability, vidi ispod);
- ~~sprečavanje duplih termina~~ — urađeno u Fazi 9b za zakazivanje u portalu (strogo, bez preklapanja); u kalendaru astrologa preklapanje ostaje upozorenje uz svesno čuvanje (Faza 6b);
- ~~klijentsko pomeranje i otkazivanje~~ — urađeno u Fazi 9b, u rokovima iz pravila zakazivanja (vidi ispod);
- Google Calendar integracija;
- lista čekanja.

## Plaćanja

Početna verzija evidentira, ali ne mora sama procesirati plaćanje.

- klijent;
- konsultacija ili usluga;
- iznos i valuta;
- datum;
- način plaćanja;
- status: `pending`, `partially_paid`, `paid`, `refunded`, `cancelled`;
- referenca i napomena.

### Implementirano u Fazi 7b

Model je promenjen (odluka korisnika, 25. 9. 2026): status se ne vodi na uplati, nego se izvodi za konsultaciju.

- **Cena konsultacije** („Fee“): nova konsultacija preuzima cenu usluge; menja se na samoj konsultaciji; „No charge“ je cena 0; bez usluge i bez unosa cena nije postavljena.
- **Uplata** je primljen novac: klijent, iznos i valuta, dan prijema (ne u budućnosti, po kalendaru astrologa), način (bankovni transfer, kartica, gotovina, PayPal, drugo), referenca, napomena. **Povraćaj** je ista stavka sa oznakom „Refund“ i ne sme biti veći od onoga što je primljeno za istu konsultaciju ili termin. Uplata može biti za konsultaciju, za termin (avans) ili samo od klijenta.
- **Status** konsultacije se izvodi iz cene i uplata: bez naplate, neplaćeno, delimično plaćeno, plaćeno, vraćeno (sve primljeno je vraćeno). Dugovanje = cena − (uplaćeno − vraćeno).
- **Duguje se** samo za održanu konsultaciju ili kada klijent nije došao (`completed`, `no_show`); zakazana, nacrt i otkazana imaju status, ali se ne računaju u dugovanja.
- **Avans:** uplata za termin pre konsultacije; kada se iz termina zabeleži konsultacija, avans prelazi na nju. Uplata za termin koji već ima konsultaciju odmah pripada toj konsultaciji. Usluga sa oznakom „potreban avans“ u detalju termina to kaže dok avans nije zabeležen.
- **Valute se ne mešaju ni ne preračunavaju:** uplate jedne konsultacije su u valuti njene cene (bez cene — u valuti prve uplate); cena ne može preći u drugu valutu ako uplate postoje; zbirovi se vode po valuti, valuta prakse prva.
- **Strana Payments** (Business → Payments): primljeno ovog meseca, prošlog meseca i ove godine (uplate minus povraćaji) i ukupno dugovanje; tab „Received“ sa filterima (period, način, vrsta, pretraga po klijentu, referenci i napomeni), zbirom po valuti i izvozom u CSV (povraćaji kao negativni iznosi; tekst koji bi tabela protumačila kao formulu se neutrališe); tab „Waiting on payment“ — konsultacije koje duguju, najstarije prve; beleženje, izmena i uklanjanje uplate.
- **Konsultacija:** polje cene u detaljima i kartica „Billing“ (cena, primljeno, vraćeno, preostalo, uplate sa izmenom i uklanjanjem, beleženje nove uplate sa predloženim preostalim iznosom). Lista konsultacija ima kolonu statusa naplate.
- **Profil klijenta:** u traci pokazatelja na vrhu pregleda „Received“ (ukupno, vodi na njegove uplate) i „Outstanding“ (sa brojem konsultacija, vodi na tab Consultations).
- Svi članovi prakse vide i beleže uplate (kao konsultacije); finije dozvole dolaze sa timovima. Klijent ih ne vidi (dokument 09).

Posle MVP-a: avansi, računi, paketi konsultacija i automatske potvrde. Naplata SaaS pretplate ide preko Freemius-a (do 25. 9. 2026 Paddle) i opisana je u dokumentu 07; ovde je reč isključivo o evidenciji naplate koju astrolog vodi prema svojim klijentima.

### Plaćanja na laptopu (11. 12. 2026)

Četiri pokazatelja (ovaj mesec, prošli mesec, ova godina, dugovanje) su jedna traka, kao na dashboardu (korisnik). „Outstanding“ ima strelicu i tooltip i otvara tab „Waiting on payment“. Filteri taba „Received“ su jedan red bez natpisa iznad polja, kao na listi klijenata; nazivi ostaju za čitače ekrana.

Beleženje i izmena uplate imaju svoju stranu (`/payments/new`, `/payments/{id}/edit`), po pravilu da forme za dodavanje i izmenu stoje na svojim stranama. Ranije je forma stajala pored liste. Na 1366 × 650 sužavala je tabelu na 675 px, pa se tabela pomerala u stranu, a Save je bio ispod ekrana.

- „Record payment“ u zaglavlju otvara novu uplatu. Kada je lista filtrirana na jednog klijenta, on je unapred izabran.
- „Record payment“ u redu taba „Waiting on payment“ otvara uplatu za tu konsultaciju, sa predloženim preostalim iznosom.
- „Edit“ u redu otvara postojeću uplatu.
- Ispod naslova strane piše za koga je uplata: klijent, a za konsultaciju i njen naslov i datum.
- Forma je široka najviše 672 px, a Cancel i Save su u traci na dnu prozora. Oba vraćaju na listu, na tab sa kog je forma otvorena; filteri se pritom vraćaju na podrazumevane.

Kartica „Billing“ na konsultaciji i avans u detalju termina zadržavaju formu na svom mestu.

## Zadaci i follow-up

- zadatak povezan sa klijentom;
- opis, rok i prioritet;
- status;
- odgovorni korisnik;
- podsetnik;
- prikaz na dashboardu i vremenskoj liniji.

### Implementirano u Fazi 6c

- Zadatak ima naslov, opis (običan tekst), prioritet (visok, normalan, nizak; podrazumevano normalan) i status (otvoren ili završen). Klijent je opcion; zadatak bez klijenta je lična obaveza astrologa i nema stavku na vremenskoj liniji. Klijent zadatka može da se promeni.
- **Follow-up** je zadatak vezan za konsultaciju: na strani konsultacije dugme „Add follow-up“ otvara formu sa naslovom „Follow up with {klijent}“ i rokom za nedelju dana; klijent je klijent konsultacije i ne bira se posebno. Konsultacija i klijent zadatka moraju se slagati.
- Rok je dan, opciono sa vremenom, u zoni u kojoj je unet (podrazumevano zona astrologa). Bez vremena rok važi do kraja tog dana. Zadatak je **zakasneo** kada je rok prošao, a **za danas** kada ističe pre kraja današnjeg dana — oba se računaju po kalendaru onoga ko gleda. Vreme uneto u drugoj zoni prikazuje se na satu astrologa, a pri izmeni ostaje u svojoj zoni uz napomenu.
- Završavanje je štikliranje (u listi, na profilu klijenta, na konsultaciji i na dashboardu); pamti se kada i ko ga je završio, a zadatak može ponovo da se otvori. Brisanje je soft delete.
- Odgovorni je onaj ko je zadatak dodao; API prima i drugog aktivnog člana (`assigned_user_id`), a interfejs to dobija sa timovima. Svi članovi workspace-a vide i menjaju zadatke prakse; zadaci su interni i nikad ne idu klijentu.
- Strana „Tasks“ (levi meni, Business) sa tabovima Open, Overdue, Today i Done i brojem zadataka na njima; tab „Tasks“ i kartica „Open tasks“ na profilu klijenta; „Follow-ups“ na strani konsultacije.
- Dvostruki klik ne pravi dva zadatka (`Idempotency-Key`, kao kod termina).
- Podsetnik za zadatak dolazi sa notifikacijama (Faza 7).

### Implementirano u Fazi 7c

- **„Remind me“** na zadatku (prototip: „Email on the morning it is due“), podrazumevano uključen; prikazuje se u formi kada zadatak ima rok.
- **Jutarnji mejl o zadacima:** jednom dnevno, u vreme koje astrolog izabere (podrazumevano 08:00, po njegovom satu), koliko je njegovih otvorenih zadataka sa „Remind me“ (i nedodeljenih) dospelo tog dana i koliko ih je zakasnelo od ranije. Šalje se samo kada nešto dospeva tog dana; jedan mejl po praksi. Bez naslova zadataka — naslov često nosi ime klijenta („Follow up with …“) — samo brojevi i dugme ka tabu „Today“.

### Zadaci na laptopu (11. 12. 2026)

Raspored ostaje isti: lista, a od 1024 px pored nje forma od 380 px. Forma je visoka oko 576 px, pa je na 1366 × 650 „Add task“ bio ispod ekrana. Sada su Cancel i Save u traci na dnu forme, koja ostaje na dnu prozora dok se ne vidi kraj forme. Forma pored liste ostaje ispod gornje trake, a ne iza nje. Isto važi za „Follow-ups“ na konsultaciji i za tab „Tasks“ na profilu klijenta.

## Obaveštenja (Faza 7c)

- Obaveštenja idu emailom. Astrologu od Faze 7c; **klijentima od Faze 9b**, samo dok imaju aktivan pristup portalu — mejlovi o rezervaciji, potvrdi, odbijanju, pomeranju i otkazivanju termina i podsetnik dan pre termina (vidi „Klijentski portal — zakazivanje“). Klijent bez portala ne dobija mejlove od AstroLabe-a. Od Faze 9c klijent može ista obaveštenja dobijati i kao **web push** na uređajima na kojima ih uključi (mejl, push ili oba — vidi „Klijentski portal — PWA“). Notification Center (zvonce u aplikaciji) i push astrologu dolaze kasnije.
- **Settings → Notifications** (lično podešavanje, ne workspace): podsetnici pred termine uključeni / isključeni i uobičajeno vreme podsetnika; jutarnji mejl o zadacima i njegovo vreme; od Faze 9b **„New portal booking“** — mejl kada klijent u portalu rezerviše, pomeri ili otkaže termin ili traži potvrdu (podrazumevano uključeno, odluka korisnika 15. 10. 2026); tihi sati (podrazumevano 22:00–08:00, važe i za mejlove o rezervacijama iz portala). Vremena su po zoni iz Regional.
- **Od 18. 11. 2026 (odluka korisnika): kanal po obaveštenju.** Settings → Notifications je tabela: svako obaveštenje koje se može isključiti ima red sa kolonama **Email** i **In the app**; bez oba je isključeno. Grupe: *Calendar and tasks* (podsetnik za termin — ispod njega uobičajeno vreme; zadaci za danas — ispod njega vreme), *Client portal* (nova rezervacija, zahtev za potvrdu, klijent pomerio, zahtev za pomeranje, klijent otkazao — svako posebno umesto jednog „New portal booking“), *Your practice* (izvoz spreman, brisanje zakazano, brisanje otkazano, praksa obrisana — samo mejl). Grupa *Always by email* (potvrda adrese, nova lozinka, pozivnica, obaveštenja o nalogu od operatera) stoji u listi sa oznakom „Always“ i ne isključuje se. Tihi sati zadržavaju samo mejl. Ranija tri prekidača su preneta na oba kanala svojih obaveštenja.
- **Zvonce u zaglavlju (od 18. 11. 2026):** obaveštenja u aplikaciji za praksu koja je otvorena i ona o nalogu, najnovija prva, sa brojem nepročitanih; svako navodi šta se desilo (u aplikaciji sa imenom klijenta, za razliku od mejla) i vreme na satu korisnika; klik otvara ono na šta se odnosi (termin u kalendaru, zadatke za danas, Your data) i označava ga pročitanim; „Mark all as read“; link „Notification settings“. Osvežava se svakog minuta i pri promeni stranice. Čuvaju se 90 dana.
- **Tihi sati:** u tom periodu ne ide nijedan mejl. Podsetnik koji bi pao u tihe sate ide kada se oni završe, a ako termin počinje pre toga — minut pre nego što počnu (npr. podsetnik sat vremena pre termina u 07:30 ide u 21:59 prethodne večeri). Jutarnji mejl ne može biti postavljen u tihe sate.
- Isključeni podsetnici važe odmah i za već zakazane termine; ponovo uključeni planiraju se iznova. Promena zone ili tihih sati ponovo računa sve neposlate buduće podsetnike.
- **„Send a test email“** šalje probni mejl istim putem kao podsetnici (queue, worker, mail server) — za proveru slanja na produkcionom serveru; najviše 3 u 10 minuta.
- Mejl je na jeziku korisnika (`users.locale`); ništa se ne šalje dvaput, i kada scheduler ili worker rade dvaput (vidi dokument 06).

## Dashboard

- današnji i naredni termini;
- nedavno aktivni klijenti;
- neplaćene konsultacije;
- otvoreni zadaci;
- follow-up obaveze;
- novi dokumenti;
- osnovni mesečni prihod;
- opciono: značajni tranziti za klijente sa terminom u narednim danima.

### Implementirano u Fazi 6c

Dashboard je dan astrologa i nedelja pred njim, u njegovoj zoni, jednim zahtevom (`GET /dashboard`):

- pozdrav prema dobu dana i kratak zbir (termini danas, zakasneli zadaci, zadaci za danas);
- četiri pokazatelja: termini danas, termini u narednih 7 dana, otvoreni zadaci (od toga zakasneli i za danas) i aktivni klijenti (od toga novi ovog meseca);
- „Next up“: današnji termini (bez otkazanih) i zakazani termini narednih 7 dana, sa klijentom, uslugom i mestom; za održan termin bez konsultacije dugme „Record consultation“, za zabeležen veza na konsultaciju;
- zadaci: zakasneli, za danas i u narednih 7 dana, sa štikliranjem na licu mesta; follow-up je označen vezom na svoju konsultaciju;
- nedavno aktivni klijenti i novi fajlovi (tuđi privatni se ne vide);
- „Needs attention“: klijenti čija natalna karta ne može da se izračuna (nema datuma, mesta ili zone, ili vremena kada ono nije označeno kao nepoznato), sa vezom na dopunu podataka;
- nov workspace (bez klijenata) i dalje vidi korake podešavanja.

Termini i zadaci na dashboardu su lični (dodeljeni onome ko gleda; zadaci i nedodeljeni), a klijenti i fajlovi su cele prakse. Neplaćene konsultacije i prihod dolaze sa uplatama (Faza 7b, ispod).

### Implementirano u Fazi 7a

„Before your next consultations“: klijenti sa zakazanim terminom u narednih 7 dana (najviše šest, redom termina) i najviše tri najbliža spora tranzita za svakog — Jupiter do Pluton u konjunkciji, kvadratu, trigonu ili opoziciji prema Suncu, Mesecu, Merkuru, Veneri, Marsu, ASC ili MC, sa orbom do 1°, izračunato za tekući sat. Uz tranzit stoji orb i najbliži dan kada je tačan, a dugme „Transits“ otvara tab tranzita klijenta u vreme termina. Pored liste je mali dvostruki točak (od 11. 12. 2026): natalna karta jednog klijenta unutra, tranziti tog sata spolja i linije samo za njegove kontakte iz liste; prikazuje prvog klijenta, a zatim onog do čijih redova je pokazivač stigao poslednji (na ekranu na dodir — dodir reda), uz ime ispod točka. Red kontakta ističe svoju liniju, a tačka pokazana na točku obeležava svoje redove, kao kod točka tranzita (dokument 11, „Prikaz“). Klijenti bez potpunih podataka rođenja se preskaču; ako engine nije dostupan, kartica to kaže, a ostatak dashboarda radi. Sve je deo istog zahteva `GET /dashboard`, jednim pozivom engine-a za sve klijente.

### Implementirano u Fazi 7b

Dva nova pokazatelja — „Received in {mesec}“ (uplate minus povraćaji od početka meseca, po valuti) i „Outstanding“ (dugovanje i broj konsultacija) — i kartica „Waiting on payment“: do šest konsultacija koje duguju, najstarije prve, sa klijentom, statusom naplate i preostalim iznosom. Novac je cele prakse, kao klijenti i fajlovi.

### Raspored na laptopu (11. 12. 2026)

Dashboard je podešen za laptop (dokument 06, „Pristupačnost i mobilna upotreba“). Šest pokazatelja je na telefonu i tabletu u pločicama (dve, pa tri u redu), a od 1024 px u jednoj niskoj traci sa tankim razdelnicima; kolone trake su široke koliko im treba tekst, pa i „Received in September“ staje u jedan red na 1280 px. Desna kolona (zadaci, nedavno aktivni klijenti) je 300 px, od 1536 px 340 px. Na laptopu (oko 1366 × 650 vidljivo) cela lista „Next up“ staje na prvi ekran.

Pokazatelj koji vodi na sadržaj to i pokazuje: strelica desno od broja, tooltip koji kaže kuda vodi i, pod mišem ili u fokusu tastature, obojena pozadina, naziv i strelica. Pokazatelj bez veze nema ni strelicu ni promenu pod mišem. Isto važi za traku na profilu klijenta.

## Klijentski portal — Faza 9a, implementirano

Plan i odluke: dokument 12. Portal je ista aplikacija na posebnoj adresi (`portal.astrolabepractice.com`), sa sopstvenom prijavom i sesijom; klijent nikad ne dolazi u aplikaciju astrologa, a astrolog ne u portal.

**Strana astrologa**

- Kartica **Client portal** na profilu klijenta (Overview): stanje — nije pozvan, pozvan (do kada važi poziv), aktivan (adresa kojom se prijavljuje, poslednja poseta), pauziran (klijent je arhiviran), opozvan — i dugmad „Invite to portal“, „Resend invitation“, „Withdraw invitation“ / „Revoke access“. Poziv ide na e-mail sa profila klijenta; bez adrese ili za arhiviranog klijenta poziv nije moguć. Nov poziv poništava raniji link. Ako se adresa klijenta posle prihvatanja promeni, pristup ostaje na nalogu kojim se prijavljuje (kartica to kaže; prelazak = opoziv + nov poziv). Poziv šalje i opoziva svaki član koji radi sa klijentom.
- **Settings → Branding** (vlasnik): ime koje klijenti vide (inače naziv prakse), glavna boja i logo (PNG, WebP ili SVG do 1 MB, kvadratan ili širok; SVG se čisti), uz pregled portala u noćnoj i dnevnoj temi. Boja na kojoj se beli tekst ne čita: dugmad zadržavaju boju uz tamni tekst (svetle boje), ili koriste malo tamniju nijansu — šta je sistem uradio piše ispod polja. Linkovi dobijaju nijansu koja se čita na podlozi svake teme.
- Beleške i fajlovi sa vidljivošću `shared_with_client` nose oznaku „Visible in the client portal“. Promena telefona koju klijent napravi u portalu vidi se na vremenskoj liniji kao „Updated by the client in the portal“.

**Portal (klijent)**

- **Poziv:** link iz mejla otvara stranu sa imenom, logom i bojom prakse i dugmetom „Accept and continue“; prihvatanje pravi (ili nalazi) nalog portala za pozvanu adresu, aktivira vezu sa tačno tim zapisom klijenta i prijavljuje. Poziv važi 7 dana i jednom.
- **Prijava bez lozinke:** e-mail → mejl sa linkom i šestocifrenim kodom (važe 15 minuta, jednom; upotreba jednog troši oba; 5 pogrešnih kodova gasi zahtev; nov zahtev poništava raniji). Odgovor je uvek isti, bez obzira da li adresa ima nalog. Link otvara stranu sa dugmetom „Sign in“; kod se kuca na strani prijave (za drugi uređaj).
- **Više praksi:** jedan nalog može imati veze sa više praksi (samo kroz zasebne pozive); posle prijave bira se praksa, izbor važi za sesiju i menja se iz zaglavlja („Switch practice“).
- **Home:** sledeći termin (dan, vreme u zoni klijenta uz naziv zone, usluga, online / uživo, link ili mesto), broj ostalih predstojećih, broj deljenih stavki, uz oznaku koliko je od njih novo ili izmenjeno od poslednje posete kada ih ima (od 18. 11. 2026; ranije samo broj novih); dok klijent ne izabere zonu, ponuda da vremena prikazuje u zoni uređaja.
- **Appointments:** Upcoming (najbliži prvi) i Past (održani, otkazani, propušteni — najnoviji prvi); bez internih napomena, razloga otkazivanja i naplate.
- **Shared:** beleške (očišćen HTML), fajlovi (preuzimanje kroz portal, u audit log-u) i linkovi sa vidljivošću `shared_with_client`, najnovije prvo, uz konsultaciju (samo datum i usluga) i oznaku „New“.
- **Profile:** ime za pozdrav, telefon (menja broj na zapisu klijenta u otvorenoj praksi), vremenska zona, jezik; e-mail samo za čitanje.
- **Security:** gde je klijent prijavljen (pregledač i sistem, poslednja aktivnost, „This device“) i „Sign out everywhere“ (i ovaj uređaj).
- Zaglavlje sa logom (ili inicijalima na boji prakse) i imenom prakse, pet sekcija u jednom redu i na telefonu, „Powered by AstroLabe“ u dnu; noćna i dnevna tema; 390 px bez bočnog pomeranja.
- Opoziv, arhiviranje klijenta i zatvaranje prakse zatvaraju portal te prakse od sledećeg zahteva („Your portal is not open at the moment“). Sa naplatom (odlučeno 2. 12. 2026, dokument 07) portal je deo paketa Professional: u praksi bez njega (Solo, trial, samo za čitanje) portal je zatvoren, a pristup klijenata pauziran. Pristup se vraća sa paketom, bez novih poziva.

## Klijentski portal — zakazivanje (Faza 9b), implementirano

Plan, odluke i provera: dokument 12 („Zakazivanje (9b)“, „Odluke za 9b“, „Stanje posle 9b“). Klijent sa aktivnim pristupom portalu sam zakazuje, pomera i otkazuje termine u okviru pravila prakse, a astrolog to vidi u kalendaru i kontroliše. Rezervacije idu vlasniku prakse (jedan astrolog dok ne dođu timovi); u portalu se ništa ne plaća.

**Strana astrologa**

- **Settings → Availability** (svako za sebe): vremenska zona i radno vreme po danima u nedelji — dan uključen ili „Not working“, jedan ili više delova (npr. 09:00–13:00 i 15:00–19:00; delovi se ne preklapaju, najviše 10 u danu, ponoć kao kraj znači kraj dana), „Add hours“ i „Copy Monday to Tuesday–Friday“ (prepisuje utorak–petak; ništa se ne čuva do „Save“). Radno vreme prati sat izabrane zone i kada se sat pomera. Ispod je **„Time off and extra time“**: odsustvo ili dodatno vreme kao celi dani (prvi i poslednji dan) ili od–do, u izabranoj zoni, sa beleškom koju vidi samo ta osoba (najviše 366 dana odjednom; ono što je već prošlo se ne dodaje), i lista planiranih sa uklanjanjem. Dodatno vreme važi i kada se poklapa sa odsustvom. Član vidi napomenu da klijenti za sada zakazuju kod vlasnika — njegovo radno vreme važi kada klijenti budu birali astrologa.
- **Settings → Booking** (vlasnik menja, članovi čitaju): „Clients can book in the client portal“; „Confirm each booking myself“ (rezervacija stiže kao zahtev i zauzima vreme dok je astrolog ne potvrdi ili odbije); „Earliest booking“ (podrazumevano dan unapred), „How far ahead“ (60 dana), „Start times every“ (30 min, računato od početka svakog dela radnog vremena), slobodno vreme pre (0) i posle (15 min) svakog termina; do kada klijent sme da pomeri i otkaže termin (podrazumevano dan pre; „Until it starts“; „Not in the portal“ — tada ga portal upućuje na praksu); „Note for clients“ (običan tekst, npr. uslovi avansa i otkazivanja — klijent ga vidi pri zakazivanju). Iznad forme je pregled „Booking at a glance“: da li klijenti sada mogu da zakazuju, a ako ne — šta nedostaje (niko ne prima rezervacije, nijedna usluga za portal, nema radnog vremena), kome idu rezervacije, broj usluga za portal, radno vreme i adresa portala. Dok je nalog vlasnika suspendovan (Faza 8c1), zakazivanje u portalu je zatvoreno.
- **Usluge:** „Bookable in the client portal“ i oznaka „Portal“ (vidi „Usluge“).
- **Kalendar:** termin iz portala nosi oznaku ◇ i „Booked in the portal“. Zahtev ima status **„Awaiting confirmation“** (filter po statusu, isprekidan termin u danu, nedelji i mesecu) i zauzima vreme. Detalj termina pokazuje ko je rezervisao („By the client, in the portal“, sa vremenom rezervacije) i poruku klijenta kao običan tekst. Zahtev se samo **potvrđuje** („Confirm“) ili **odbija** („Decline“, uz opcionu poruku koja ide klijentu) — ne može ručno da dobije drugi status ni da se otkaže, a ni konsultacija se iz njega ne beleži dok ne bude potvrđen; odbijen zahtev oslobađa vreme i nema „Schedule again“. Otkazan termin kaže kako je završio: odbijen zahtev (sa porukom poslatom klijentu), otkazao klijent u portalu (sa onim što je napisao) ili otkazala praksa. Pri otkazivanju i pri promeni vremena nudi se **„Email the client about the cancellation“** / **„Email the client about the new time“** (podrazumevano štiklirano) — samo kada mejl zaista ide: klijent ima portal, a termin je otvoren i još pred njim; interni razlog otkazivanja nikad ne ide klijentu. Izmena beleški ili mesta ne dira vreme termina, pa ne poništava pomeranje koje je klijent u međuvremenu napravio. **Zahtev za pomeranje** (od 18. 11. 2026, uz „Confirm each booking myself“): potvrđen termin koji klijent želi da pomeri nosi oznaku „Move requested“ i ostaje u svom vremenu, a traženo vreme je u danu, nedelji i mesecu isprekidan blok „Asked for“ koji otvara taj termin; detalj kaže na koje vreme klijent želi da ga pomeri, uz „Confirm move“ (ako astrolog u međuvremenu ima nešto u to vreme, prvo vidi šta i bira „Move it anyway“) i „Decline move“ (opciona poruka ide klijentu, termin ostaje gde je).
- **Dashboard:** kartica **„Booking requests“** pre „Next up“ — zahtevi astrologa koji tek predstoje, najbliži prvi (klijent, vreme u zoni astrologa, usluga), sa „Confirm“, „Decline“ (opciona poruka) i „Open“; od 18. 11. 2026 i zahtevi za pomeranje („Move requested“, staro → novo vreme, „Confirm“ / „Decline“ pomeranja); broj zahteva je u zaglavlju kartice i u pozdravu („N booking requests waiting“), a „and N more in the calendar“ vodi na agendu filtriranu na zahteve.
- **Vremenska linija klijenta:** „Booked in the client portal“, „Booking request“, „Booking request confirmed“, „Request declined“ (sa porukom poslatom klijentu), „Moved by the client in the portal“, „Cancelled by the client in the portal“ (sa porukom klijenta); od 18. 11. 2026 „The client asked in the portal to move it“, „Move confirmed, as the client asked“ i „Move request declined“.

**Portal (klijent)**

- **„Book an appointment“** na Home i Appointments, kada praksa prima rezervacije i ima bar jednu uslugu za portal.
- **Zakazivanje u tri koraka** (svaki korak je u adresi, pa dugme „nazad“ na telefonu vraća korak): (1) usluga — naziv, trajanje, online / uživo, opis, cena „· paid to the practice“ (samo informativno: „Nothing is paid here“), napomena da praksa traži avans, i napomena prakse; (2) vreme — dani sa slobodnim vremenima i vremena izabranog dana, u zoni klijenta uz naziv zone (tačno i preko promene sata) i link za promenu zone; (3) potvrda — pregled, izbor „Online“ / „In person“ za uslugu koja može oba, opciona poruka praksi („Only the practice sees it“, do 1.000 znakova), pravila izmena i dugme „Book“ ili, uz ručnu potvrdu, „Send request“. Ako je vreme u međuvremenu zauzeto, portal to kaže i prikazuje nova slobodna vremena (isti ili sledeći dan), bez razloga. U noći vraćanja sata dva ista vremena nose oznaku zone. Uspeh: „You're booked.“ ili „Request sent — the practice will confirm it by email.“ Ako se odgovor izgubi pa ponovljen zahtev ne prođe, portal kaže „This booking may already have gone through“. Klijent može imati najviše 10 otvorenih termina (zakazanih ili zahteva) unapred.
- **Appointments → Upcoming:** zahtev sa oznakom „Awaiting confirmation“; „Reschedule“ (posebna strana sa istim izborom vremena, bez trenutnog vremena termina; usluga, trajanje i mesto ostaju) i „Cancel“ / „Cancel request“ (potvrda na licu mesta, opciona poruka praksi do 500 znakova), uz rečenicu „You can reschedule or cancel here until …“; posle roka ili kada praksa to ne dozvoljava — „To change this appointment, please contact the practice.“ Mesto ili link za online termin vide se tek za potvrđen termin. Uz ručnu potvrdu prakse, pomeranje potvrđenog termina je zahtev (od 18. 11. 2026): na potvrdi piše da praksa prvo potvrđuje novo vreme, dugme je „Request the move“, termin do odgovora ostaje u starom vremenu sa oznakom „Move requested“ i redom „You asked to move it to …“, a novo vreme je zadržano za klijenta.
- **Appointments → Past:** odbijen zahtev je „Not confirmed“ uz „Message from the practice: …“; termin koji je klijent otkazao je „Cancelled by you“.
- **Profile:** „Email me a reminder a day before each appointment“ (podrazumevano uključeno); mejlovi o rezervaciji, pomeranju i otkazivanju stižu i bez toga. Od Faze 9c: „Remind me a day before each appointment“ u kartici Notifications, istim kanalom kao ostala obaveštenja (vidi „Klijentski portal — PWA“).

**Obaveštenja**

- **Klijentu** (samo dok ima aktivan pristup portalu, na adresu naloga portala): rezervisano ili „request received“, potvrđeno, odbijeno (sa porukom prakse ako je napisana), pomereno (kada pomeri praksa — samo uz štikliranu opciju), zahtev za pomeranje primljen / potvrđen / odbijen (sa porukom prakse; od 18. 11. 2026), otkazano (kada otkaže klijent — potvrda; kada otkaže praksa — samo uz štikliranu opciju i bez internog razloga) i podsetnik 24 h pre zakazanog termina, i za termine koje je upisao astrolog. Mejl navodi praksu, uslugu, online / uživo, dan i vreme u zoni klijenta sa nazivom zone i, dok važi, rok do kada klijent može da pomeri ili otkaže termin u portalu; link vodi na Appointments u portalu. Tihi sati se na klijenta ne primenjuju.
- **Astrologu** („New portal booking“, podrazumevano uključeno): nova rezervacija, zahtev za potvrdu (dugme „Confirm or decline“ vodi na termin u kalendaru), pomeranje (staro i novo vreme), zahtev za pomeranje (od 18. 11. 2026; „Confirm or decline“) i otkazivanje od strane klijenta. Mejl je opšti — dan, vreme i zona, usluga — bez imena klijenta i njegove poruke; čeka kraj tihih sati (najkasnije do početka termina; kod pomeranja do ranijeg od starog i novog početka), a zahtev koji je u međuvremenu potvrđen ili odbijen se više ne javlja. Ono što astrolog sam uradi ne javlja mu se mejlom.

## Klijentski portal — PWA (Faza 9c), implementirano

Plan, odluke i provera: dokument 12 („PWA za klijente (9c)“, „Stanje posle 9c“). Portal se instalira kao aplikacija, radi bez mreže samo toliko da kaže da je veza potrebna, i po izboru klijenta šalje obaveštenja (web push).

**Instalacija i rad kao aplikacija**

- Instalabilna aplikacija je **AstroLabe** (ime i ikonica SaaS-a, dokument 09); ime, logo i boja prakse vide se u njoj posle prijave. Otvara se samostalno (bez trake pregledača), od početne strane portala.
- **Profile → App:** „Install app“ kada pregledač to nudi (Chrome i Edge na Android-u i računaru); na iPhone-u i iPad-u kratko uputstvo „Tap Share, then Add to Home Screen“ uz napomenu da obaveštenja na iOS-u rade samo u instaliranoj aplikaciji (iOS 16.4+); u instaliranoj aplikaciji „You're using the installed app“; inače napomena da se portal može dodati iz menija pregledača.
- **Home:** ista ponuda jednom, diskretno, dok aplikacija nije instalirana — „Not now“ je sklanja na tom uređaju.
- **Od 18. 11. 2026 (korisnik): plutajuća traka za instalaciju** dole desno na svakoj strani portala, samo na telefonu (iPhone, iPad, Android) i dok portal nije instaliran ili otvoren kao aplikacija; sklanja se dok čeka nova verzija. Traka: „Install app“ (radi ono što ovaj telefon može), dugme **Android** (odmah otvara instalaciju pregledača kada je nudi, inače korake za Android) i dugme **iOS** (iznad trake uputstvo „Add the app to your Home Screen“: Share → „Add to Home Screen“ → „Add“). Kartica Profile → App i ponuda na Home („Not now“) su uklonjene.
- **Bez mreže:** strana „You're offline“ (bez podataka) sa „Try again“; portal nikad ne prikazuje sačuvane termine ili deljene stavke.
- **Nova verzija:** traka „A new version is available.“ sa „Reload“; nova verzija se preuzima posle osvežavanja. Ista traka se pojavljuje i kada deo portala ne može da se učita zbog nove verzije na serveru.

**Obaveštenja (web push)**

- **Profile → Notifications:** stanje ovog uređaja i „Turn on for this device“ / „Turn off for this device“ (pregledač tek tada traži dozvolu), „Send a test notification“, na kojim još uređajima su obaveštenja uključena; izbor **„How notices reach you“** — Email, „Notifications on my devices“ ili Both — kada bar jedan uređaj ima uključena obaveštenja (inače obaveštenja idu mejlom); „Remind me a day before each appointment“; objašnjenja kada pregledač ne podržava obaveštenja, kada su blokirana (kako ih dozvoliti) i na iPhone-u / iPad-u pre instalacije.
- Isti događaji kao mejlovi iz 9b: rezervisano ili zahtev poslat, potvrđeno, odbijeno, pomereno, otkazano (bilo koja strana) i podsetnik dan pre termina. Obaveštenje je **opšte**: šta se desilo i kada, po satu klijenta („Booking confirmed — Tomorrow at 2:00 PM“) — bez imena prakse, usluge, beleški i poruka; dodir otvara Appointments u portalu.
- Prvi uređaj sa uključenim obaveštenjima menja kanal „Email“ u „Both“; klijent ga može promeniti. Ako nijedan uređaj ne može da primi obaveštenje (isključen, istekla sesija, pregledač odbacio pretplatu), stiže mejl — obaveštenje o terminu se nikad ne gubi.
- **Od 18. 11. 2026 (odluka korisnika): izbor po obaveštenju.** Ispod uređaja je tabela sa kolonama **Email** i **Notification** (push): *What you did* (zakazao, poslao zahtev, pomerio, tražio pomeranje, otkazao), *From the practice* (potvrđen zahtev, odbijen zahtev, pomeranje potvrđeno, pomeranje odbijeno, praksa pomerila, praksa otkazala), *Reminders* (podsetnik dan ranije); bez oba je obaveštenje isključeno — i potvrde onoga što je klijent sam uradio. *Always by email*: poziv u portal i kodovi za prijavu, zaključano. Svaki izbor se čuva odmah. Obaveštenje izabrano samo kao push stiže mejlom dok nijedan uređaj nema uključena obaveštenja; prvi uređaj dodaje push svakom obaveštenju koje stiže mejlom (isključena ostaju isključena). Ranije izabran kanal („How notices reach you“) i prekidač podsetnika su polazna vrednost svakog obaveštenja.
- Obaveštenja na uređaju prestaju odjavom sa tog uređaja, „Sign out everywhere“ (na svim uređajima), istekom sesije (30 dana bez aktivnosti), opozivom pristupa (kada klijent nema drugu praksu) i brisanjem naloga.
- **Strana astrologa:** u kalendaru „Let the client know about the cancellation“ / „… about the new time“ (ranije „Email the client …“) — klijent saznaje mejlom ili obaveštenjem, kako je izabrao.

## Javna stranica za zakazivanje (4. 12. 2026), implementirano

Plan, odluke i provera: dokument 12 („Javna stranica za zakazivanje“). Professional paket.

- **Settings → Booking (vlasnik):** „Public booking page for new clients“; pregled na vrhu kaže da li je strana otvorena i daje njenu adresu (`portal.astrolabepractice.com/book/…`) za sajt ili društvene mreže, a uz zaključan paket napomenu o Professional paketu.
- **Strana:** ime, logo i boja prakse; usluga → slobodno vreme (na satu uređaja) → ime, prezime (nije obavezno), mejl, poruka i online / uživo → „Send and confirm by email“. Napomena za klijente iz Settings → Booking stoji na prvom i poslednjem koraku. Nalog nije potreban.
- **Potvrda mejla:** link („Confirm my request“ na strani iz mejla) ili šestocifren kod na istoj strani, 30 minuta. Tek tada osoba postaje klijent prakse (Lead) sa pristupom portalu, prijavljena je u portal, a termin je zahtev („Awaiting confirmation“) koji astrolog potvrđuje ili odbija kao svaki zahtev iz portala — uvek, bez obzira na ručnu potvrdu u pravilima.
- **Vreme zauzeto u međuvremenu:** strana nudi nova slobodna vremena, a isti link ili kod potvrđuje drugo vreme.
- **Kod astrologa:** zahtev u kalendaru i na dashboardu kao iz portala, u detalju „On your public booking page“; nov klijent sa statusom Lead i aktivnim pristupom portalu; mejl „New portal booking“.
