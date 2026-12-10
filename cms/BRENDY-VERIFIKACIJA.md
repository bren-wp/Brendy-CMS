# Brendy:CMS 2.0.2 — verifikacija

Polazna distribucija: Brendy-CMS-2.0.1-hr.zip. Lokalne izmjene, ne produkcijski hosting.

## Sanacije
- Lokalni CSPRNG, privatan ekskluzivan zapis konfiguracije, brendirana instalacijska e-poruka bez lozinke, obični početni HTML i provjera lijepih URL-ova bez X-Pingback zaglavlja.
- Neutralna povratna adresa zahtjeva za reset i konzistentan naslov prijave. Preostali kompatibilni resursi i dalje mogu otkriti porijeklo.
- Zabrana određenih javnih rezervnih kopija PHP datoteka i zapisnika/SQL datoteka. Ograničeni potpisani overlay za dodatne instalacijske putanje.
- Uklonjena ovisnost Chromium testa o starim lokalnim datotekama. HTTP gate provjerava stvarni oblik odgovora i MIME, ne samo status i odsutnost markera. Pripremljen odvojeni Docker staging sa stvarnom bazom i funkcionalnim scenarijem.

## Izvršene provjere

| Provjera | Rezultat | Granica |
|---|---:|---|
| PHP sintaksa | 1461/1461 | PHP CLI 8.4 |
| JavaScript sintaksa | 2/2 | Node |
| Potpisani overlay i oporavak | 28/28 | RSA i privremene datoteke; testni ključ |
| Oporavak, SEO, API | 51/51 | PHP stubovi |
| Brendiranje i postavke | 26/26 | PHP stubovi |
| Navigacija, integritet i ZIP putanje | 30/30 | PHP stubovi i stvarne datoteke |
| Skice i objava | 16/16 | PHP stubovi |
| Autorizacija, TLS, kolačići, ZIP putanje | 18/18 | PHP stubovi; ne stvarna autentikacija |
| Instalacijski helperi | 19/19 | CSPRNG, stvarno kreiranje privremenih datoteka, integracija izvornog koda |
| Stroži HTTP gate | 15/15 | Kontrolni ulazi, ne stvarna instalacija |
| Chromium | 32/32 | Izolirani navigacijski i medijski scenariji; stvarni pikseli i aktualni predlošci |
| Apache | 32/32 | Root i Alias, statički resursi, zabrane; config-sample ispravno vraća 403, ne prvotno očekivanih 404 |
| Javni HTTP kriterij stvarne instalacije | NIJE PROŠAO | 5/5 dinamičkih zahtjeva vraća 500 bez baze |
| Docker/MariaDB staging | BLOKIRANO | Docker nije dostupan; scenarij nije izvršen |
| Vlastiti javni resursi | 6/6 | Samo pregledani CSS/JS/SVG, ne svi kompatibilni resursi |

## Status
Razvojno izdanje, nije stabilno produkcijsko izdanje. Nedostaju MariaDB/MySQL, mysqli, ZIP, SimpleXML i Docker u ovom okruženju. Stvarna baza, autentikacija, lifecycle ZIP paketa i shared hosting nisu potvrđeni. Potpuna white-label neprepoznatljivost, univerzalni builder, potpuna lokalizacija i cjeloviti sigurnosni/backdoor/dead-code/semantic-clone audit ostaju nezavršeni. GPL i autorska prava ostaju.

## Konsolidacijska revizija 2.0.2 RC2

Ovaj odjeljak je aktualan; prethodni odjeljak dokumentira prethodni build 2.0.2. Polazna arhiva: Brendy-CMS-2.0.2-hr.zip. Verzija se ne povećava. Nova implementacija zamjenjuje prikaz standardne prijave čiste instalacije, ne autentikacijski kontroler. Kompatibilni posebni prikazi i dalje postoje. Nema novih korisničkih modula.

| Aktualna provjera | Rezultat | Granica |
|---|---:|---|
| PHP sintaksa | 1462/1462 | sve PHP datoteke |
| JS sintaksa | 2/2 | postojeći JS moduli |
| Potpisane nadogradnje | 28/28 | izolirano, testni ključ |
| Oporavak, SEO i API | 51/51 | PHP stubovi |
| Brendiranje i postavke | 26/26 | PHP stubovi |
| Navigacija, integritet i ZIP putanje | 30/30 | PHP stubovi, datoteke |
| Skice i objava | 16/16 | izolirano |
| Autorizacija | 18/18 | PHP stubovi, nije DB prijava |
| Instalacijski helperi | 19/19 | izolirano |
| Novi prikaz prijave | 20/20 | stvarni generirani PHP HTML sa stubovima |
| HTTP validator | 15/15 | kontrolni ulazi |
| Chromium | 42/42 | 32 regresije + 10 novih testova prikaza, pristupačnosti i FormData (bez mreže) |
| Brendiranje resursa i generiranog HTML-a | 9/9 | 7 vlastitih resursa + 2 HTML uzorka, ne cijeli javni CMS |
| Apache — novi resursi | 8/8 | stvarni HTTP, root i poddirektorij |
| Dinamički HTTP gate | NIJE PROŠAO | 5/5 HTTP 500, nedostaje baza |
| Docker/MariaDB | BLOKIRANO | Docker i mysqli nisu dostupni |

Novi standardni prikaz ne ispisuje provjeravane oznake jezgre u običnom i neuspješnom obrascu. Posebni i kompatibilni zasloni, ključevi čišćenja starih lokalnih skica i proizvoljni dodaci još mogu otkriti porijeklo. Nova prijava nije verificirana sa stvarnom bazom, a pokušaji Chromium mrežne navigacije blokirani su pravilima okruženja. Ne tvrdi se da je PHP autentikacija prošla end-to-end. Potpuna zamjena administracije, builder i lifecycle, puna lektura, sigurnosni/backdoor/dead-code/semantic-clone audit i shared hosting acceptance ostaju otvoreni. GPL i autorska prava zadržani.

## Konsolidacijska revizija 2.0.2 RC3

Polazni paket: Brendy-CMS-2.0.2-rc2-hr.zip. Verzija ostaje 2.0.2. Novi hrvatski prikazi zahtjeva za obnovu lozinke, unosa nove lozinke, potvrde zahtjeva i uspješne promjene koriste vlastiti HTML/CSS na čistoj Brendy:Starter instalaciji. Postojeći kontroler provjerava ključ, dopuštenje računa i mijenja lozinku; dodatno provjerava tipove ulaza prije uspoređivanja ključa i obrade lozinki. Neispravni parametri URL-a se odbijaju. Neadmin račun ne može koristiti ni ranije izdani ključ. Prikazi oporavka koriste no-cache i no-referrer; izvorni kompatibilni prikazi ostaju za vanjske dodatke. Nova sučelja ne predstavljaju potvrdu stvarne autentikacije ili isporuke e-pošte.

| Aktualna provjera | Rezultat | Granica |
|---|---:|---|
| PHP sintaksa | 1462/1462 | sve PHP datoteke |
| JavaScript sintaksa | 2/2 | vlastiti JS moduli |
| Potpisane nadogradnje | 28/28 | izolirano, testni ključ |
| Oporavak sadržaja, SEO i API | 51/51 | PHP stubovi |
| Brendiranje i postavke | 26/26 | PHP stubovi |
| Navigacija, integritet i ZIP putanje | 30/30 | stubovi i stvarne datoteke |
| Skice i objava | 16/16 | izolirano |
| Autorizacija | 18/18 | PHP stubovi |
| Instalacijski helperi | 19/19 | izolirano |
| Prikazi prijave i obnove | 34/34 | generirani PHP HTML; 2 izvorne provjere kontrolera uključene |
| HTTP validator | 20/20 | kontrolni ulazi |
| Chromium | 50/50 | 22 + 10 + 18 izoliranih provjera; obrasci bez mreže |
| White-label provjera | 13/13 | 7 vlastitih resursa i 6 generiranih HTML uzoraka |
| Apache | 8/8 | resursi i zaštita predloška; root i poddirektorij |
| Dinamički HTTP gate | NIJE PROŠAO | 8/8 HTTP 500, nedostaje baza |
| Docker/MariaDB | BLOKIRANO | Docker i mysqli nisu dostupni |

Nakon ispravka nejednoznačnog selektora u browser testu ponovljeni lokalni QA u cijelosti prolazi. QA paket uključuje dodatna tri dinamička scenarija za javne recovery prikaze. Stvarna promjena lozinke, autentikacija, SMTP, baza, svi moduli i shared hosting nisu potvrđeni. Potpuna neprepoznatljivost nije ostvarena; kompatibilni posebni zasloni, resursi, kolačići, e-pošta i interni identifikatori mogu otkriti porijeklo. Potpuna lokalizacija i sigurnosni/backdoor/dead-code/semantic-clone audit ostaju otvoreni. GPL i autorska prava zadržani. Ovo je razvojni kandidat, ne stabilno izdanje.

## Radna konsolidacija v2.0.2 (bez novog izdanja)
Nadograđeni su zadani pošiljatelj e-pošte, hrvatske obavijesti kritičnog oporavka, poruka neuspjelog slanja uputa za obnovu lozinke, javni REST discovery Link i JSONP na čistom starteru, batch ograničenje, identitet CSS ručke za slike bez izmjene CSS pravila te naslov XML pogreške. Izvorni dijagnostički podaci ostaju dostupni administratorima. Rezultati ovog ciklusa nalaze se u pripadajućem konsolidacijskom QA paketu. Stvarna baza, isporuka e-pošte, shared hosting i puni audit nisu verificirani; ovo nije stabilno izdanje.

## Aktualni konsolidacijski ciklus v2.0.2 (bez novog izdanja)
Dodatno sanirani kritični PHP prikazi pogreške, administracijski ulazi, lokalna navigacija i tipovi instalacijskih parametara. Izvršeno: 1462/1462 PHP lint, 2/2 vlastita JS modula, 38/38 novih izoliranih provjera, 31/31 instalacijskih testova, 50/50 Chromium testova bez stvarne mrežne autentikacije, 13/13 provjerenih white-label uzoraka, 24/24 HTTP validator testa i prethodne lokalne regresije. Vanjski manifest obuhvaća svih 3686 datoteka. Docker/MariaDB i stvarna instalacija nisu potvrđeni, Apache nije ponovno pokrenut. Nije završeno potpuno uklanjanje javnih identifikatora ni puna zamjena administracije, lokalizacija, univerzalni builder i sigurnosni audit. Ovo nije stabilno produkcijsko izdanje.

### Konsolidacija instalacijskih prikaza
Zamijenjena su dva redovna instalacijska prikaza zajedničkim Brendy predloškom s responzivnim inline CSS-om, potpisom Powered by Brendigo i izvornim nazivima POST polja. Nema jezgrenih CSS/JS zahtjeva u tim prikazima. Izostavljen je stari JS generator prikazane lozinke; ostaje postojeće automatsko generiranje na poslužitelju ako su oba polja prazna. Ručno zadana nova lozinka mora imati najmanje 12 Unicode znakova. Ostaju provjera podudaranja, zaštita konfiguracije, kompatibilni kontroleri i tehnički ručni konfiguracijski prikaz. Nisu potvrđeni svi alternativni instalacijski i administracijski putovi. Testiranje izoliranih predložaka ne predstavlja stvarnu instalaciju niti potpuni sigurnosni audit.

## Konsolidacija izvorne administracije — v2.0.2

- Vlastiti hrvatski radni prostor za prikaz naslovnice (najnovije objave ili javno objavljena statična stranica), odabir stranice objava. Odbija skice, zaštićene stranice, neispravne identifikatore i isti odabir za obje stranice. U načinu najnovijih objava zadržava prethodne ID-jeve. Prikazuje do 100 objavljenih stranica i trenutačne odabire; napredni prikaz ostaje dostupan.
- Spremanje zahtijeva POST, administratorsku ovlast, nonce, zaključavanje i aktualnu reviziju. Provjerava pojedinačne zapise i konačno stanje; pri neuspjehu zaustavlja daljnje pisanje i ne potvrđuje uspjeh. Nije atomska transakcija preko svih opcija, ne zaključava vanjske dodatke. Bez promjene multisite postavki kroz ovaj obrazac.
- Kanonski GET zahtjevi za uređivanje podržanog sadržaja na čistom Brendy:Starteru idu u vizualni studio ili inline uređivač; pojedinačni medij ide u filtriranu zbirku uz provjeru ovlasti. Napredni parametri, složeni sadržaj, prilagođene integracije i izričito napredno uređivanje ostaju kompatibilni. Poveznice pregleda i popisa koriste isti odabir uređivača. Nema automatske migracije sadržaja, brisanja ili promjene baze pri pripremi paketa.
- Izmijenjene su četiri postojeće implementacijske datoteke: native-admin.php, workspace.php, studio.php i media.php; ponovno generiran manifest. U kumulativnom paketu 18 implementacijskih zamjena uključujući manifest i dva dokumenta. Nema novih ni uklonjenih distribucijskih putanja. Izvorni RC3 ostaje neizmijenjen.
- Izvršeno: 45/45 novih izoliranih PHP provjera (validacija, preusmjeravanje, simulirani spremi, generirani obrazac), 1462/1462 PHP lint, 2/2 JS sintaksa, prethodni PHP i HTTP validator testovi, 74 Chromium provjere (22+10+18+24), 15/15 prethodnih white-label uzoraka. Jedinstveni QA proces prekinut je pri browser ciklusu; preostali browser i brand testovi pokrenuti zasebno. Zapisnici: results/native-admin/.
- Staging scenarij proširen provjerom stvarnog odabira naslovnice i vraćanja početne postavke; nije izvršen (Docker, MariaDB i mysqli nisu dostupni). Apache nije ponovno pokrenut. Nije završena zamjena svih administracijskih zaslona, univerzalni builder, potpuna lektura ni sigurnosni/backdoor/dead-code/semantic-clone audit. Potpuna neprepoznatljivost nije potvrđena. Ovo nije stabilna produkcijska distribucija.

## Konsolidacija naprednih postavki i upravljanja paketima/medijima — v2.0.2

- U vlastitom radnom prostoru Prikaz naslovnice dodan je zaseban hrvatski obrazac za broj objava po stranici, broj stavki RSS-a, puni tekst ili sažetak te zahtjev tražilicama za indeksiranje. Ograničenje broja je 1–100. Ne mijenja URL-ove. Indeksiranje nije kontrola pristupa. Provjeravaju se POST, ovlasti, nonce, zaključavanje, aktualna revizija i pojedinačno/konačno spremljeno stanje; višestruki zapisi nisu atomska DB transakcija. Multisite i napredni kompatibilni prikazi ostaju dostupni.
- Aktivacija/deaktivacija vlastitih ZIP paketa sada zahtijeva reviziju identiteta, verzije i aktivnosti odabranog paketa. Stari obrasci moraju se ponovno učitati. Prije provjere osvježavaju se relevantni cacheovi. Ovo nije hash svih datoteka niti zaštita od nekooperativnih vanjskih pisaca. Dodana zaštita od dvostrukih separatora ZIP putanje i neispravnog tipa upload strukture. Nema automatskog brisanja, prepisivanja, deinstalacije ili isključivanja sigurnosnih nadogradnji.
- Medijska zbirka dobila je natpis i opis u vlastitom obrascu, uz postojeći naziv i alternativni tekst. U reviziju uključen natpis; provjera kanonskog ID-a i stanja privitka. Izostavljene ili neizmijenjene vrijednosti zadržavaju se, uključujući normalizaciju novih redaka u pregledniku; promijenjeni HTML prolazi postojeću CMS sanitizaciju. Spremanje se provjerava nakon zapisivanja. Vanjski filtri mogu izmijeniti podatke, a zapis metapodataka nije atomski; originalna medijska datoteka ne prepisuje se.
- Izmijenjene tri postojeće funkcionalne datoteke: native-admin.php, packages.php i media.php; obnovljen manifest i dokumentacija. Puni RC3 paket nije prepisan. Kumulativni paket sadrži 19 implementacijskih zamjena uključujući manifest i dva dokumenta.
- Izvršeno: 38/38 novih izoliranih provjera (uključujući simulirani zapis postavki, validaciju revizije paketa, ZIP putanja i medijskih polja), PHP lint 1462/1462, cjeloviti lokalni QA s Chromiumom status 0 (74 prethodna browser testa, 15 provjerenih white-label uzoraka). Testovi ne izvršavaju stvarno učitavanje ZIP paketa ni spremanje medija u bazu. Staging scenarij proširen provjerom postavki prikaza i njihovog povrata. Docker/MariaDB/mysqli/PHP ZIP nedostupni; stvarni staging nije izveden. Apache nije ponovno pokrenut.
- Potpuna zamjena naprednih zaslona, potpuna neprepoznatljivost, univerzalni builder, lektura, kompletan sigurnosni/backdoor/dead-code/semantic-clone audit i stabilno produkcijsko izdanje ostaju otvoreni.

## Konsolidacija trajnih poveznica — v2.0.2
Vlastiti hrvatski radni prostor Trajne poveznice ima pet unaprijed definiranih struktura, zadržavanje postojeće strukture, izričitu potvrdu promjene, provjeru ovlasti, nonce, zaključavanje, reviziju i potvrdu zapisa. Osvježava pravila u bazi, ne prepisuje .htaccess. Ne mijenja kategorije, oznake i osnovne adrese niti automatski stvara preusmjeravanja. Promjena može promijeniti postojeće javne URL-ove; obavezna sigurnosna kopija i staging provjera. Napredni kompatibilni prikaz ostaje. 33/33 novih izoliranih provjera prošlo. Stvarna baza i javni URL-ovi nisu verificirani. Ovo nije stabilno izdanje.

Lokalni QA s Chromiumom status 0; ponovna priprema 3686/3686 bez razlika. Stvarni Docker scenarij status 2, nije izvršen; Apache nije ponovno testiran.

## Razvojni ciklus 2.0.2 — native opće i medijske postavke

Polazište: priložena RC3 distribucija i 21 kumulativna zamjena. Oba ulazna ZIP-a prošla CRC provjeru; ulazna konsolidirana mapa 3686/3686 bez odstupanja. Konkretna implementacija: `wp-content/mu-plugins/brendy-cms/native-admin.php`; obnova `integrity-manifest.php` i ova dva dokumenta. Nisu uklonjene distribucijske datoteke. Nisu mijenjani logotip, licenca, jezgreni API-ji, baza ili podaci korisnika. Novi obrasci koriste postojeći Brendy Design System.

| Provjera | Aktualni rezultat |
|---|---|
| Cjeloviti lokalni QA s Chromiumom (postojeći pokretač proširen novim PHP testom) | status 0 |
| PHP lint | 1462/1462 |
| Vlastiti JS moduli | 2/2 |
| Nove izolirane PHP provjere | 39/39 |
| Prethodne Chromium provjere | 74/74 |
| Dodatne Chromium provjere generiranih PHP obrazaca (320/390/768/1280 px) | 20/20, zasebno |
| Prethodna provjera white-label uzoraka | 15/15 |
| Novi generirani PHP HTML uzorak | 1/1 |
| Docker stvarni staging | status 2; nije izvršen |

Novi izolirani testovi provjeravaju rutu, kompatibilnost, vrstu i raspon vrijednosti, ovlasti, POST, nonce, zaključavanje, zastarjelu reviziju uključujući fiksni UTC pomak, nepotvrđeni zapis, očuvanje URL-a i upload putanje te generirani HTML. Browser provjere koriste generirani PHP HTML i stvarni CSS, ne prijavljenu mrežnu aplikaciju. QA pokretač sada uključuje i novi browser test; taj je test izvršen zasebno nakon uspješnog prethodnog pokretanja. Staging scenarij proširen provjerama spremanja i povrata postavki, ali nije izvršen. PHP 8.4.24, Apache, Node i Chromium dostupni; nedostaju Docker, MariaDB/MySQL, mysqli i PHP ZIP. Nije izvršena stvarna instalacija, prijava, e-mail isporuka, HTTP acceptance na novom Apache stagingu, stvarna instalacija paketa, produkcijsko mjerenje performansi ili puni sigurnosni audit.

Otvoreni kriteriji: potpuni white-label i javni identitet, svi izvorni administracijski moduli (uključujući administratore, kategorije, oznake i backup), univerzalni builder, lifecycle, cjelovita lokalizacija, puna vizualna usporedba, SEO/AI, puni security/backdoor/dead-code/semantic-clone/supply-chain audit, mjerljive optimizacije, stvarni potpisani update i recovery, stvarna DB/autentikacija, shared hosting, zero user data loss acceptance i stabilna objava. Nije potvrđen nijedan kriterij u punom opsegu samo na temelju ovog lokalnog ciklusa. GPL i autorska prava ostaju. Ne koristiti kao produkcijsku nadogradnju.

## Razvojni ciklus 2.0.2 — native kategorije, oznake i administratori

Polazište: prethodni FULL i QA paket; njihove SHA-256 vrijednosti potvrđene. Implementacija u native-admin.php i workspace.php. Novi hrvatski radni prostori koriste stvarne CMS API-je. Izolirane provjere: 55/55; Chromium nad generiranim PHP obrascima: 24/24 (320, 390, 768, 1280 px). Staging scenariji prošireni stvarnim stvaranjem i uređivanjem taksonomija, stvaranjem računa, dodjelom i ukidanjem pristupa; nisu izvršeni jer nedostaje Docker, MariaDB/MySQL, mysqli i PHP ZIP. Testovi nisu potvrda stvarne DB/autentikacijske verifikacije.

Provjeravaju se POST, ovlasti, nonce, zaključavanje, zastarjele revizije, valjanost ID-a, hijerarhijski ciklusi, potvrda promjene hijerarhije, očuvanje sluga i očitavanje spremljenog rezultata. Administratorske operacije ograničene su na standardne pojedinačne uloge, bez samostalnog ukidanja vlastitog pristupa; postojeće aplikacijske lozinke blokiraju promociju. Nasumična početna lozinka se ne prikazuje, vlasnik računa koristi obnovu lozinke. Ne provodi se brisanje. Zaključavanje vrijedi samo za kooperativne Brendy pisce; WordPress API pozivi nisu atomske transakcije i vanjski hookovi mogu izmijeniti rezultat. Ne tvrdi se da su opoziv sesija, dostava e-pošte i stvarna autentikacija potvrđeni. Napredni kompatibilni prikazi zadržani su za nestandardne uloge, multisite, uređivanje slugova i brisanje. Svih 24 trajnih produkcijskih kriterija ostaje obvezno; potpuni white-label, univerzalni builder, sigurnosni audit, stvarna baza, hosting i stabilno izdanje nisu verificirani.

Aktualni ponovljeni QA: 3686/3686 distribucijskih datoteka bez odstupanja; 1462/1462 PHP lint; 2/2 JS provjera; svi izolirani testovi u pokretaču prošli. Cjeloviti poziv s browser testovima prekinut zbog vremenskog ograničenja nakon 50 uspješnih browser provjera; preostali instalacijski (24), prethodni settings (20) i novi management (24) testovi prošli zasebno. Ukupno 118 browser provjera u više izvršavanja, ne jedan uspješan proces. White-label provjera 17 uzoraka odvojeno; potpuni javni HTTP identitet nije potvrđen. RC3 rekonstrukcija: 3686 datoteka i 21 kumulativna zamjena. Stvarni staging blokiran (Docker nedostupan).

## Razvojni ciklus 2.0.2 — lifecycle/recovery
Polazni FULL i QA paket native-management verificirani prema SHA256SUMS. Na zasebnoj kopiji dodani potvrđena promjena sluga, opoziv zatečenih interaktivnih sesija drugog računa, ograničeno čitanje dnevnika i zajednički preflight povrata.

| Provjera | Rezultat | Granica |
|---|---:|---|
| Upravljanje | 72/72 | PHP stubovi; 17 novih |
| Nadogradnje i oporavak | 34/34 | stvarne privremene datoteke i RSA testni ključ; 6 novih |
| Chromium upravljanje | 36/36 | generirani obrasci, četiri širine; 12 novih |

Stvarna baza, autentikacija, produkcijska pošta, potpuni backup baze/medija, brisanje i prilagođene ovlasti, univerzalni builder, potpuni white-label, sigurnosni/backdoor/dead-code/semantic-clone audit i shared hosting ostaju nepotvrđeni. Nema stabilne objave ni potpisanog produkcijskog paketa. Zaključavanje obuhvaća suradničke Brendy kontrolere, ne proizvoljne vanjske dodatke. Opoziv nije trajna zabrana ponovne prijave.

Cjeloviti lokalni QA bez opcije --browser završio je kodom 0: PHP lint 1462/1462, dvije JavaScript sintakse, 3686/3686 datoteka prema manifestu, 15/15 uzoraka brendiranja. Novi browser scenarij izvršen je zasebno (36/36); ostali browser scenariji nisu ponovno izvršeni u ovom ciklusu. run-real.py završio je kodom 2: Docker nije dostupan. Lokalni rezultati nisu produkcijska potvrda.

## Privatne snimke baze i medija — razvojni ciklus v2.0.2
Polazni FULL i QA paketi lifecycle-recovery imaju odgovarajuće SHA-256 vrijednosti. Dodana je datoteka backup-engine.php, prošireni brendy-update.php i updates.php; integritet i kumulativni manifest obnovljeni. Nova snimka objavljuje se preimenovanjem privatne privremene mape tek nakon provjera. Oporavak medija izdvaja u novu privatnu mapu, bez promjene aktivnih datoteka. Dnevnik nadogradnje ostaje odvojen. Izvoz InnoDB tablica koristi mysqli konzistentnu read-only transakciju i strujne rezultate, ali stvarna baza nije dostupna u ovom okruženju. 34 nove lokalne provjere uključuju stvarne privremene medijske datoteke, kontrolni JSONL zapis (ne stvarna baza), integritet, negativne scenarije, zaključavanje, privatnost i izolirani prikaz s nonce/ovlastima. Nedostaje potpuni povrat baze i stvarni produkcijski test. Novi staging scenarij pripremljen je, nije izvršen. Potpuna white-label, full site builder, sigurnosni i ostali produkcijski kriteriji nisu zatvoreni. Ovo nije stabilna verzija. Rezultati cjelovitog lokalnog QA nalaze se u pripadajućem QA paketu.

Aktualni lokalni rezultati: 1463/1463 PHP lint, 2/2 vlastita JS modula, 34/34 nove PHP provjere, 34/34 potpisani overlay i oporavak, 72/72 prethodne upravljačke provjere, 15/15 provjerenih white-label uzoraka. Lokalni QA bez opcije --browser završio je kodom 0. Zasebno je izvršeno 12/12 Chromium provjera novog panela pri 320, 390, 768 i 1280 px; to je generirani PHP predložak sa stubovima, bez stvarne prijave. Pokušaj ponovljenog zajedničkog browser ciklusa prekinut je vremenskim ograničenjem; prethodni browser scenariji nisu ponovno potvrđeni. Rekonstrukcija iz RC3 i 25 kumulativnih izmjena (uključujući jednu novu datoteku) daje 3687/3687 datoteka bez razlika. Staging kod 2: Docker nije dostupan. Nema dokaza stvarnog izvoza baze ni povrata aktivne instalacije.

## Razvojni ciklus 2.0.2 — šifrirane snimke

Polazni FULL/QA backup-snapshot odgovaraju prethodnim SHA-256 vrijednostima. Novi modul backup-encryption.php koristi PHP Sodium secretstream XChaCha20-Poly1305, tok podataka s ograničenim blokovima, autentikaciju identiteta snimke, provjeru sadržaja prema manifestu i završni autentificirani zapis. Novi CLI: backup-seal, backup-verify-sealed, backup-unseal. Objavljuje se nova šifrirana datoteka ili nova privatna izdvojena snimka, bez izmjene aktivnih podataka i bez brisanja izvornika. Odbijaju se pogrešan ključ, nedovršen ili proširen tok, manipulacije, neprivatni ključ i sukobi. Brisanje neuspjelog privremenog oporavka u redovnom izvršavanju ne jamči sigurno brisanje na fizičkom mediju ni uklanjanje ostataka nakon pada procesa.

37/37 novih testova na stvarnim privremenim datotekama i Sodiumu, uključujući višeblokovne binarne podatke i kontrolni JSONL zapis (ne stvarnu bazu); 16/16 Chromium provjera generiranog panela, četiri širine. Izmjena identity.php uklanja identifikacijska zaglavlja neovisno o registru slova uz očuvanje sigurnosnih zaglavlja; brand.php 28/28 izoliranih provjera. Staging scenarij proširen šifriranjem stvarne DB snimke, nije izvršen bez Dockera. Nema automatskog povrata aktivne baze, atomskog povrata baze i medija, potpune šifrirane pohrane svih kopija (izvornik ostaje plaintext), rotacije ključa, stvarne DB/auth verifikacije ili potpunog white-label audita. Svih 24 trajnih produkcijskih kriterija ostaje obvezno. Razvojno izdanje, nije potpisana produkcijska nadogradnja. Aktualni zapisi provjera nalaze se u QA paketu.

## v2.0.2 — development-direct-encryption

Polazni FULL i QA backup-encryption odgovaraju prethodnim SHA-256 vrijednostima. Prošireni `backup-engine.php`, `backup-encryption.php`, `brendy-update.php` i `updates.php`. Novi CLI `backup-key-create` i `backup-create-sealed` stvaraju zaseban privatni ključ i izravnu šifriranu snimku u kompatibilnom BCMS-SEAL1 formatu. Privremeni zapis baze koristi zaseban nasumični ključ u memoriji; konačna kopija provjerava autentikaciju, SHA-256 i logičku JSONL strukturu prije objave. Provjera postojećih šifriranih kopija sada provjerava i strukturu baze bez izdvajanja plaintext datoteke. Ključ i kopija objavljuju se bez prepisivanja postojeće datoteke. Lokalno izvršeno 36 novih filesystem/Sodium/CLI provjera, 34 prethodne backup i 37 prethodnih encryption provjera, te 20 Chromium provjera izoliranog panela. Testni DB zapisi nisu stvarna baza. Rezultati se nalaze u QA paketu `results/direct-encryption/`.

Nije izvršen stvarni mysqli izvoz/povrat, aktivna transakcijska zamjena baze i medija, persistent recovery journal za aktivni povrat, automatska rotacija ključa, potpuna zamjena administracije, potpuni white-label, full site builder, potpuna lokalizacija, puni security/backdoor/dead-code/semantic-clone audit ili shared hosting verifikacija. Izvorne kopije i ključevi nisu uklonjeni. Nema produkcijske objave ili potpisanog produkcijskog updatea. Nove CLI operacije ne zamjenjuju obvezu održavanja. Ostatci šifriranih privremenih datoteka nakon prisilnog pada procesa zahtijevaju pregled; nije potvrđena otpornost na nestanak struje i puni životni ciklus ključeva.

## v2.0.2 — development-white-label-extensions

55 izoliranih PHP provjera (stvarni parser kratkih kodova, testni CMS API), 28 Chromium provjera na širinama 320/390/768/1280 px (PHP uzorci i klijentski zahtjev s testnim transportom). Stvarno spremanje u bazu, aktivacija na hostingu i autentikacija nisu potvrđeni. Napredni kompatibilni zasloni, identifikatori blokovskog sadržaja i resursi trećih strana ostaju mogući. Nema potvrde svih 24 produkcijskih kriterija. Rezultati: QA paket `results/white-label-extensions/`.

## v2.0.2 — development-visual-configuration
Uvedena su vizualna hrvatska polja za šest isporučenih dodataka (vrijeme čitanja automatsko), s eksplicitnom primjenom, undo/redo i naprednim kodom kao kompatibilnim načinom. PHP model i serverski parser ostaju nepromijenjeni. 76/76 Chromium provjera na četiri širine s testnim transportom, 55/55 izoliranih provjera dodataka, 45/45 izoliranih provjera ruta i 8/8 novih testova javnog HTML-a sa stvarnim isporučenim parserom oznaka i izoliranim CMS API-jem. Lokalni URL-ovi unutar izlaza logotipa, slika i upravljanih elemenata koriste neutralne putanje; vanjski URL-ovi i korisnički tekst ostaju sačuvani. Stvarna aktivacija, autentikacija, spremanje i javni HTTP staging nisu potvrđeni: Docker/mysqli nedostaju. Nema stabilne objave, potpune zamjene svih kompatibilnih zaslona niti jamstva tehničke neprepoznatljivosti. Svih 24 trajnih kriterija ostaje obvezno. Stari browser scenariji nisu ponovno izvršeni. Zapisnici ovog ciklusa: QA paket results/visual-configuration/.

## v2.0.2 — development-deep-branding
- U vizualnom studiju valjane neprimijenjene postavke Brendy dodataka automatski se uključuju u spremanje i strukturne radnje. Nevaljane vrijednosti blokiraju radnju bez brisanja unosa. Istodobna izmjena naprednog koda i vizualnih polja traži izričito odbacivanje jednog skupa izmjena. Serverska validacija modela ostaje obvezna; napredni kod i dalje može biti odbijen na poslužitelju. Nespremljeni unos nije trajno pohranjen nakon pada preglednika.
- Pretraga i paginacija stranica, objava, kategorija, oznaka i računa na čistoj instalaciji vode u originalne radne prostore. Nepodržani filtri, mutacije i eksplicitni kompatibilni načini ostaju netaknuti. Tekst pretrage URL-kodiran je radi sprječavanja umetanja dodatnih parametara.
- Lokalni URL-ovi unutar data-lazy-src, data-original, data-srcset i data-lazy-srcset te HTML-entiteta normaliziraju se pri prikazu. Korisnički tekst i vanjski URL-ovi ostaju sačuvani. HTTP QA sada prepoznaje identifikacijska zaglavlja i po nazivu.
- Lokalno: 96 Chromium provjera, 57 izoliranih provjera ruta i 14 provjera HTML-a (stvarni isporučeni parser i izolirani CMS API), 26 provjera HTTP QA logike. Browser koristi testni transport, ne stvarnu bazu. Stvarni staging blokiran zbog nedostupnog Dockera; mysqli također nije dostupan. Nije stabilno izdanje, nisu potvrđene sve 24 produkcijske točke niti tehnička neprepoznatljivost. Rezultati: QA paket results/deep-branding/.

## Razvojni ciklus kompatibilnosti i lokalnog oporavka
73/73 izoliranih provjera administracijskih ruta, 31/31 izolirana provjera identiteta, 44/44 Chromium provjere oporavka s testnom pohranom i transportom, četiri širine. Testovi ne potvrđuju stvarni pad preglednika, stvarnu bazu ili kompatibilnost proizvoljnih tema/dodataka. Zadržani izvorni kompatibilni zasloni i discovery/runtime hookovi u prisutnosti vanjskih paketa. Staging scenarij proširen provjerom ZIP-a, vlastitog izbornika, stupca, REST rute i prikaza klasične teme; ne predstavlja dokaz dok se ne izvrši. Potpuni native profil, blokovski renderer, javna neprepoznatljivost i svi produkcijski kriteriji nisu zatvoreni.

## Brendy:Shop — razvojna integracija (2.0.2)

Novi izvorni administratorski radni prostor detektira stanje zasebnog WooCommerce paketa, koristi postojeću nonce/ovlasti/revizija/zaključavanje/dependency provjeru životnog ciklusa te izričitu potvrdu. Ne pokreće deinstalaciju, ne preuzima pakete i ne mijenja postavke naplate. Poveznice proizvoda, kategorija, narudžbi (HPOS ili tradicionalna pohrana) i postavki vode u kompatibilne radne prostore. Brendy:Starter deklarira podršku i isporučuje predložak koji poziva stvarni mehanizam prikaza trgovine. 30/30 izoliranih provjera ugovora stanja, usmjeravanja, osnovnih postavki gostujuće kupnje, pravila registracije i prisutnosti integracije predloška; ne potvrđuju rad stvarnog paketa, naplate ili baze. Standardni WooCommerce API registracije dobiva pogrešku za neadministratorske zahtjeve; proizvoljni vanjski paketi i druge putanje registracije nisu ovim dokazano pokriveni. Računi kupaca i neadministratorski upravitelji nisu podržani. Nema samostalnog commerce enginea, potpunog native brendiranja njegovih zaslona niti uključenog WooCommerce ZIP-a. Nema potvrde očuvanja narudžbi pri stvarnom ciklusu deaktivacije/reaktivacije. Dokumentacija o postavkama: https://woocommerce.com/document/configuring-woocommerce-settings/accounts-and-privacy/ .

## v2.0.2 — development-compatibility-hardening

Polazne arhive compatibility-shop odgovaraju prethodnom SHA-256 manifestu. Izmjene: isti Apache/PHP dispatcher za `/api/` i `/wp-json/` (GET/POST, korijen i poddirektorij); preostali discovery hookovi ograničeni na čistu Brendy instalaciju, otkrivanje vanjskih MU dodataka, očuvanje prijevodnih domena vanjskih paketa i izvornih popisa dodataka/tema u kompatibilnom načinu. Brendy:Shop provjerava zapise kataloga, košarice i naplate bez automatskih promjena podataka. 45 izoliranih provjera identiteta, 73 ruta, 38 trgovine. 16 stvarnih Apache/mod_php provjera usmjeravanja na zasebnom PHP testnom predlošku, bez CMS baze. Staging scenarij proširen provjerom stvarne REST POST rute i konfiguracijske poveznice dodatka, nije izvršen bez Dockera. Potpuna kompatibilnost proizvoljnih tema/dodataka, potpuna white-label neprepoznatljivost, stvarna baza, autentikacija, naplata i svi ostali produkcijski kriteriji nisu potvrđeni. Pravila administrator-only, bez javnih komentara/registracije i sigurnosna ograničenja nisu ukinuta. Ovo je razvojna distribucija, ne stabilno izdanje. Rezultati: QA paket `results/compatibility-hardening/`.

## v2.0.2 — kompatibilni adapteri teme i pregled trgovine (razvojno)

- Brendy:Starter zadržava neutralan prikaz na čistoj instalaciji. Kada su prisutni vanjski dodaci, MU dodaci ili prepoznati drop-in moduli, omogućava standardne klase tijela dokumenta, identifikatore navigacije i kompletan lanac filtara sadržaja.
- Brendy:Shop nudi ograničen pregled proizvoda i zaliha (20 po stranici), uz provjeru ovlasti i kodiranje izlaza. Ne mijenja zalihe ni narudžbe. Za uređivanje koristi kompatibilni zaslon trgovine.
- Dodani izolirani testovi adaptera i ugovora trgovine. WooCommerce nije uključen, stvarna baza i integracije nisu potvrđene. Kompatibilni način može izložiti identifikatore jezgre; licencne obavijesti i podaci ostaju sačuvani.

### Razvojni ciklus: standardni predlošci i child teme

18 novih lokalnih provjera uključuje izvorni učitavač predložaka jezgre (stvarne funkcije `locate_template`, `get_header` i `get_footer`, privremeni testni predlošci i izolirani API ugovori). Potvrđeno nasljeđivanje, zamjena predložaka, imenovani predlošci trgovine i redoslijed CSS-a. Prethodnih 21 provjera kompatibilnosti teme također prolazi. Nije provedena stvarna aktivacija child/blokovske teme, niti produkcijska browser verifikacija; nedostaju Docker i mysqli/MariaDB. Dodani staging scenariji još nisu izvršeni. Potpuno white-label brendiranje, kompatibilnost svih vanjskih paketa, cjeloviti audit i stabilno izdanje nisu potvrđeni.
Dodatnih devet provjera izvršava stvarne PHP predloške uz izolirane CMS hookove, provjerava redoslijed hookova, Brendy brending te iscrtavanje sadržaja i trgovine. Ukupno 27 novih lokalnih provjera; generirani čisti HTML uzorak uključen je u white-label skeniranje. Nije riječ o stvarnom HTTP odgovoru instaliranog CMS-a.
