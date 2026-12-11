# 9. Podešavanja, branding i klijentski portal

> Verzija 2. Sadržaj je zadržan; terminologija usklađena sa `Consultation`. Dodata napomena o faznom rasporedu i o obimu portal autentifikacije.

## Fazni raspored

Ovaj dokument je detaljno specificiran, ali ta detaljnost **ne sme povlačiti razvojni redosled**.

| Deo | Faza |
|---|---|
| Settings: My Profile, Regional, Security | Faza 1 |
| Branding: logo i boje | Faza 6 |
| Notifications | Faza 7 |
| Team & Access | P2, posle validacije |
| Billing | Faza 9 |
| **Klijentski portal u celini** | **Faza 9** |

> Izmena 9. 10. 2026 (korisnik): portal se radi pre bete, po dokumentu 12 — **9a** pristup i pregled, **9b** zakazivanje, **9c** PWA za klijente. Portal je na posebnom origin-u `portal.astrolabepractice.com`, prijava je linkom ili kodom na mejl (Google kasnije). Branding iz Faze 6 nije bio urađen; u 9a se radi samo ono što portal treba — prikazno ime prakse, logo i jedna glavna boja sa proverom kontrasta — a ostatak ovog odeljka (varijante loga, do pet boja, izvezena karta, mejlovi) ostaje za kasnije.

> **Faza 9a — urađeno 9. 10. 2026:** Settings → Branding (ime koje klijenti vide, jedna boja sa proverom kontrasta, logo PNG / WebP / SVG uz čišćenje SVG-a, pregled u obe teme) i klijentski portal — pristup i pregled (dokument 12, „Stanje posle 9a“; dokument 02, „Klijentski portal“). Boja: dugmad sa belim tekstom kada ga boja ili nijansa najviše četvrtinu tamnija nosi na WCAG AA, inače tamni tekst na boji prakse (svetle boje), a tek ako ni to ne prolazi — tamnija nijansa; linkovi se posebno usklađuju sa podlogom noćne i dnevne teme. Statusne boje ostaju sistemske. Varijante loga, do pet boja, izvezena karta i brendirani mejlovi i dalje dolaze kasnije.

> **Faza 9b — urađeno 15. 10. 2026:** zakazivanje u klijentskom portalu (dokument 12, „Stanje posle 9b“; dokument 02, „Klijentski portal — zakazivanje“). Nove sekcije Settings: **Availability** (svako svoje radno vreme, odsustva i dodatno vreme) i **Booking** (pravila zakazivanja prakse — vlasnik menja, članovi čitaju); u **Notifications** kategorija „New portal booking“ (podrazumevano uključena, uz tihe sate); usluga dobija „Bookable in the client portal“. Klijent u portalu zakazuje, pomera i otkazuje u okviru pravila, vidi cenu usluge samo informativno, a u Profile isključuje podsetnik dan pre termina. Rezervacije idu vlasniku prakse dok ne dođu timovi.

> **Faza 9c — urađeno 15. 10. 2026:** PWA za klijente (dokument 12, „Stanje posle 9c“; dokument 02, „Klijentski portal — PWA“). Instalabilna aplikacija je **AstroLabe** (ime i ikonica SaaS-a, kako ovaj dokument predviđa; white-label ikonica po praksi i dalje nije u ovoj verziji) — ime, logo i boja prakse se vide u njoj posle prijave. Service worker čuva samo statične fajlove i stranu „offline“ (kriterijum 8 ispod). Portal → Profile dobija karticu **Notifications** (web push po uređaju, kanal mejl / push / oba, podsetnik dan ranije) i **App** (instalacija, uputstvo za iOS). Strana astrologa se ne menja, osim teksta u kalendaru: „Let the client know …“ umesto „Email the client …“ (klijent saznaje kanalom koji je izabrao). Settings → Notifications astrologa ostaje samo email.

### Napomena o portal autentifikaciji

Google OIDC + email magic link/OTP nije „samo login". To je **drugi, nezavisan auth sistem** sa sopstvenom sesijom, sopstvenim rate limitingom i sopstvenom napadnom površinom, koji koegzistira sa Sanctum sesijom astrologa u istoj aplikaciji.

Realan obim: 3–5 nedelja, ne nekoliko dana. Ispravno je stavljen u P2, ali ga ne treba potcenjivati pri planiranju Faze 9.

## Cilj

Workspace može da predstavlja samostalnog astrologa ili firmu/studio, bez obaveze da korisnik ima registrovanu firmu. Podešavanja razdvajaju lični identitet, poslovne podatke, izgled aplikacije, regionalne opcije, notifikacije, bezbednost i billing.

Klijentski portal je zaštićen, invite-only prostor. Ne pretvara svaki klijentski zapis automatski u korisnički nalog i ne menja pravilo da se privatni podaci uvek učitavaju sa SaaS-a.

## Struktura Settings ekrana

| Sekcija | Sadržaj |
|---|---|
| My Profile | Ime, fotografija, profesionalni naziv, bio i lični kontakt |
| Business | Opcioni podaci firme/prakse, adresa, registracioni i javni kontakt podaci |
| Branding | Logo, boje i pregled klijentskih površina; sa naplatom deo paketa Professional (dokument 07) |
| Regional | Jezik, vremenska zona, format datuma/vremena i valuta |
| Notifications | Email/push kanali, kategorije, podsetnici, quiet hours i uređaji |
| Availability | Lično radno vreme po danima (više delova u danu, zona), odsustva i dodatno vreme sa privatnom beleškom — Faza 9b; sa naplatom deo paketa Professional |
| Booking | Zakazivanje u klijentskom portalu: uključeno, ručna potvrda, najranije i najkasnije zakazivanje, korak početaka, slobodno vreme pre i posle termina, rokovi za klijentovo pomeranje i otkazivanje, napomena za klijente, pregled stanja; vlasnik menja, članovi čitaju — Faza 9b; sa naplatom deo paketa Professional |
| Team & Access | Članovi, uloge i pozivnice kada timski rad bude dostupan |
| Billing (u aplikaciji „Plan & billing“, `/settings/plan`; B1 i B2 urađeni 2. 12. 2026 — Freemius checkout, uplate, Customer Portal) | paket i status pretplate, brojači triala, uplate sa računima, izbor paketa kroz Freemius checkout, preuzimanje kupovine sa sajta i link na Freemius Customer Portal; samo vlasnik (odluka 2. 12. 2026, dokument 07 — „Settings → Billing“) |
| Security & Data | Lozinka, aktivne sesije (prijave na drugim uređajima), izvoz, retencija i brisanje — implementirano kao dve sekcije: **Security** (lozinka, sesije, 2FA; Faza 8a) i **Your data** (izvoz prakse, koliko se šta čuva, brisanje prakse i naloga; Faza 8b) |

Poslovna polja su opciona. Svako polje namenjeno klijentu ima eksplicitnu vidljivost, na primer `internal`, `client_visible` ili `public_booking_visible`.

> **Na laptopu (11. 12. 2026):** meni sekcija levo ostaje ispod gornje trake dok se duga sekcija (Notifications, Chart & methods, Availability, Booking) skroluje. Svaka forma podešavanja završava se trakom sa Save uz desnu ivicu kartice. Kod duge forme traka ostaje na dnu prozora dok se ne vidi kraj forme; ranije je Save na Notifications bio na 1860 px, a prozor laptopa je visok 650 px. Kod orbisa je u istoj traci „Restore defaults“ levo, a Save desno. Tabele velikih i malih aspekata staju jedna pored druge i na 1280 px, bez vodoravnog pomeranja.

> Notifications — implementirano u Fazi 7c (25. 9. 2026): lično podešavanje svakog korisnika (ne workspace-a), samo email kanal. Podsetnici pred termine (uključeni / isključeni, uobičajeno vreme — podrazumevano dan ranije), jutarnji mejl o zadacima dospelim tog dana (uključen / isključen, vreme — podrazumevano 08:00), tihi sati (podrazumevano 22:00–08:00) i dugme „Send a test email“. Vremena su po zoni korisnika iz Regional. Kategorija iz prototipa „New portal booking“ urađena je u Fazi 9b (mejl kada klijent u portalu rezerviše, pomeri ili otkaže termin ili traži potvrdu; podrazumevano **uključena** — odluka korisnika 15. 10. 2026, u prototipu je bila isključena; tihi sati važe). „Payment recorded“ i „Weekly summary“, push kanal i uređaji (PWA) dolaze kasnije. Detalji u dokumentu 02, „Obaveštenja“.

> **Od 18. 11. 2026 (odluka korisnika: „svako i praksa i klijent moraju da imaju opciju otkazivanja notifikacija … za praksu izlistati notifikacije i omogućiti odabir kanala po svakoj“):** kanali su **Email** i **In the app** (zvonce u zaglavlju); svako obaveštenje ima svoj red i bira kanale, bez oba je isključeno. Obavezna, uvek mejlom, samo nalog i bezbednost (potvrda adrese, nova lozinka, pozivnica, obaveštenja o nalogu) — u listi kao zaključana. Brisanje prakse i izvoz se mogu isključiti; „Practice deleted“ ide samo mejlom. Push za astrologa nije uveden (moguće kasnije). Klijent u portalu dolazi sledeći korak. Opis u dokumentu 02, model u dokumentu 05.

> **Tekstovi obaveštenja (19. 11. 2026, korisnik: „potrebna nam je i administracija za izgled i sadržaj poruka“):** u adminu operatera nova celina **Notifications** — zaglavlje i podnožje mejla i reči svakog mejla i push poruke (dokument 02, „Admin (operater)“). Odluke korisnika: zaglavlje mejla klijentu je ime / logo prakse, a kada ga nema — AstroLabe; tekstovi u zvoncetu aplikacije se sada ne diraju; praksa nema pravo izmene sadržaja poruka.

## Branding

Astrolog može da postavi:

- glavni logo;
- opcionu svetlu i tamnu varijantu;
- kvadratni znak/mark za avatar i male površine;
- od jedne do pet brend boja;
- ulogu boje: `primary`, `secondary`, `accent` ili pomoćna.

Sistem iz unetih boja deterministički izvodi ograničenu skalu svetlijih i tamnijih nijansi. Generisani design tokeni koriste se za dugmad, linkove, fokus, pozadine, granice i akcente. Kontrast se proverava pre čuvanja, a sistem bira bezbednu boju teksta ili fallback kada korisnička kombinacija nije čitljiva.

Semantičke boje za `error`, `warning`, `success`, `cancelled` i slične statuse ostaju pod kontrolom sistema. Brending ne sme promeniti značenje statusa niti koristiti boju kao jedini signal.

Generisani tokeni koriste se i za **SVG prikaz natalne karte**. Karta je površina koju astrolog najčešće pokazuje ili izvozi klijentu, pa je prirodno mesto za brend. Uslov je da čitljivost i razlikovanje elemenata ostanu očuvani: znaci, kuspide, planete i linije aspekata moraju ostati jasno razdvojeni bez obzira na izabranu paletu, a tipovi aspekata ne smeju se razlikovati isključivo bojom.

Puna primena brenda:

- klijentski portal;
- izvezena i deljena natalna karta;
- booking stranice;
- deljeni dokumenti i email šabloni;
- zaglavlja klijentskih prikaza.

U internoj aplikaciji brend je suptilniji kako bi složeni dashboard, tabele i statusi ostali pregledni. Glavna instalabilna PWA ikonica ostaje ikonica SaaS-a. Pravi white-label sa posebnom ikonicom i domenom po workspace-u nije deo početne verzije.

## Klijentski portal

### Aktivacija

1. Astrolog bira postojeći klijentski zapis.
2. Proverava email i šalje portal pozivnicu.
3. Klijent prihvata poziv i prijavljuje se Google nalogom ili email magic linkom/OTP kodom.
4. Sistem aktivira vezu tačno sa pozvanim klijentskim zapisom i workspace-om.
5. Astrolog može kasnije opozvati pristup bez brisanja poslovne istorije klijenta.

### Načini prijave

- Google OIDC/OAuth, vezan preko stabilnog `sub` identifikatora;
- email magic link;
- email jednokratni kod kao alternativa linku.

Klasična lozinka nije potrebna u prvoj verziji. Apple i Microsoft mogu se dodati kasnije ako podaci o korisnicima opravdaju dodatnu složenost.

Ista email adresa nije dovoljan dokaz da dva klijentska zapisa pripadaju istoj osobi. Automatsko spajanje po emailu nije dozvoljeno. Jedan portal nalog ipak može imati više eksplicitno odobrenih veza sa različitim workspace-ovima.

### Dozvoljene funkcije

Klijent može da:

- vidi sopstvene prošle i buduće konsultacije;
- zakaže novi termin iz dozvoljene dostupnosti — urađeno u Fazi 9b;
- pomeri ili otkaže termin kada booking politika to dozvoljava — urađeno u Fazi 9b;
- vidi sadržaj označen kao `shared_with_client`;
- preuzme eksplicitno deljeni dokument;
- ažurira ograničene kontakt i regionalne podatke;
- upravlja svojim načinima prijave i aktivnim sesijama.

Klijent ne može da vidi:

- interne beleške i zadatke;
- dokumente sa `private` ili `team` vidljivošću;
- interne napomene termina;
- druge klijente;
- interne finansije ili SaaS billing workspace-a;
- bilo koji resurs bez aktivne portal veze i eksplicitne dozvole.

## Acceptance kriterijumi

1. Samostalni astrolog može završiti Settings bez poslovnih podataka firme.
2. Workspace može sačuvati logo i najviše pet validiranih boja.
3. Sistem generiše čitljive tokene i bezbedan fallback za loš kontrast.
4. Klijent ne može sam da otkrije ili preuzme portal pristup bez pozivnice.
5. Google prijava koristi provider `sub`, a email magic link/OTP je jednokratan i vremenski ograničen.
6. Portal korisnik vidi samo svoje termine i eksplicitno deljeni sadržaj.
7. Opoziv pristupa odmah blokira naredni zaštićeni zahtev.
8. Privatni portal podaci se ne čuvaju u offline cache-u ili trajnom browser storage-u.
