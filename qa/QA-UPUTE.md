# Brendy:CMS v2.0.2 — konsolidacijski ispravci i QA

Ovo nije novo izdanje CMS-a niti produkcijska nadogradnja. Polazni paket je točno `Brendy-CMS-2.0.2-rc3-hr.zip`. U paketu su 15 kumulativnih zamjenskih implementacijskih datoteka (uključujući manifest) i 2 dokumenta, s polaznim i završnim SHA-256 vrijednostima. Službeni RC3 nije mijenjan. Licenca i izvorna autorska prava ostaju sačuvani. Brendigo je autor novih prilagodbi, ne izvorne jezgre.

## Izrada zasebne radne kopije

Raspakirajte ovaj QA ZIP izvan javnog web-korijena. Potreban je Python 3. U njegovoj mapi pokrenite:

```sh
python3 prepare_review.py /put/do/Brendy-CMS-2.0.2-rc3-hr.zip /put/do/nove-testne-mape
python3 verify.py /put/do/nove-testne-mape
python3 run-qa.py /put/do/nove-testne-mape --full-lint --browser
```

Odredište ne smije postojati. Priprema provjerava točan SHA-256 cijelog osnovnog ZIP-a, sve putanje, prije/poslije hash svake zamjene i svih 3.686 konačnih datoteka. Ne dira postojeću instalaciju, konfiguraciju, bazu ni medije. Manifest je lokalni, nije službeno digitalno potpisan. Nemojte ručno prepisivati produkciju zamjenskim datotekama. Za QA potreban je PHP CLI s OpenSSL, Python 3, Node, a za browser Playwright, Pillow i Chromium.

## Stvarna baza i autentikacija

```sh
python3 run-real.py /put/do/Brendy-CMS-2.0.2-rc3-hr.zip
```

Pokretač sada automatski izrađuje konsolidiranu testnu kopiju i pokreće postojeći izolirani Docker Compose scenarij, ne neizmijenjeni RC3. Zahtijeva Docker, Compose, dostupne slike i repozitorije, Chromium i Playwright. Staging je namijenjen samo lokalnom testu s privremenom bazom, nasumičnim vjerodajnicama i lokalnim hvatanjem e-pošte. Scenarij provjerava instalaciju, autentikaciju, stvarnu obnovu lozinke, sadržaj, ZIP teme/dodatke i javni HTTP identitet. Docker nije dostupan u aktualnom okruženju; ovaj scenarij nije izvršen.

Za stvarni zasebni hosting: `python3 http-check.py https://staging.example.test/` (bez prijave i izmjene podataka). Ne koristiti za potvrdu autentikacije ili potpunog audita. Novi validator uključuje REST Link zaglavlja i batch rutu; ne ispisuje vrijednosti kolačića.

## Promjene i ograničenja

- Zadani pošiljatelj Brendy:CMS by Brendigo (`brendy@domena`); prilagođeni From i SMTP ostaju. Potrebno provjeriti da hosting dopušta adresu i da SPF/DKIM/DMARC odnosno SMTP isporuka rade.
- Hrvatska sigurnosna e-poruka oporavka i brendirani naslov, potpis Powered by Brendigo; zadržana stvarna verzija kompatibilne jezgre u privatnoj dijagnostici.
- Poruka pogreške slanja uputa za reset bez poveznice na izvornu dokumentaciju.
- Neutralni CSS handle za slike na čistoj početnoj temi; isti CSS i redoslijed; kompatibilni handle ostaje pri uporabi dodataka i drugih tema.
- Uklonjena REST discovery Link relacija i JSONP na čistom starteru, anonimni batch endpoint ograničen; API integracije s aktivnim dodacima, drugom temom ili multisiteom zadržavaju zadano ponašanje. Prijavljeni zahtjevi nisu blokirani batch pravilom.
- Brendirani naslov XML pogreške kad nedostaje SimpleXML. Proširen popis dopuštenih točno određenih jezgrenih datoteka potpisanog overlay mehanizma (i dalje zahtijeva valjani potpis i polazni hash).

Potpuna neprepoznatljivost porijekla nije ostvarena; kompatibilni resursi, autentificirani i napredni zasloni, korisnički sadržaj i dodaci mogu otkriti porijeklo. Ne uklanjajte licencne obavijesti i ne isključujte sigurnosne nadogradnje.

## Verifikacija prethodnog konsolidacijskog ciklusa

- 1.462/1.462 PHP lint, 2/2 JS sintaksa.
- 26/26 nove izolirane provjere, 24/24 HTTP validator, 50/50 Chromium (bez stvarne mrežne autentikacije), 13/13 vlastiti resursi i generirani HTML.
- 2/2 stvarni lokalno uhvaćeni PHPMailer pošiljatelji (bez mrežne isporuke).
- 3.686/3.686 datoteka prema manifestu, 0 uklonjenih; postojeće odredište odbijeno.
- Prethodni lokalni regresijski testovi prošli; nova stvarna instalacija nije provedena. Puni sigurnosni, backdoor, dead-code i semantic-clone auditi, univerzalni builder, potpuna lokalizacija i zamjena svih administracijskih zaslona ostaju otvoreni.

Zapisnici prethodnog ciklusa su `results/consolidation-*.txt`. Ova radna konsolidacija nije stabilno izdanje.

## Aktualna konsolidacija — izvorni administracijski ulazi i instalacija

- Kritična PHP pogreška ima hrvatske poruke i Brendy identitet i prije učitavanja dodataka. HTTP 500, način oporavka i postojeći filtri ostaju sačuvani. Javni tekst ne prikazuje detalje iz PHP error polja.
- Na čistoj Brendy:Starter instalaciji obični zahtjevi za novu objavu/stranicu i kataloge tema/dodataka idu u vlastiti radni prostor. Eksplicitni upload adapteri ostaju dostupni; napredni parametri izrade sadržaja i prilagođeni tipovi sadržaja nisu preusmjereni. Prilagođene teme/dodaci i multisite nisu prisilno preusmjereni novim pravilom.
- U navigaciji se uklanjaju lokalne sistemske poveznice prijave i registracije, ali ne vanjske poveznice ni proizvoljni poddirektoriji drugih servisa. Ništa se ne briše iz baze.
- Instalacijski kontroleri odbijaju neispravne tipove i korake, a mutacije zahtijevaju POST. Lozinka baze čuva razmake i escape znakove. Ranije unesena administratorska lozinka ne vraća se u HTML pri ponovnom prikazu obrasca. Upozorenje više ne savjetuje brisanje postojeće konfiguracije. Dodana no-referrer politika. Zadržani su sigurnosni kontroleri i izvorni API-ji; osnovni instalacijski prikazi i dalje ovise o kompatibilnim CSS/JS resursima.
- Popis točno dopuštenih jezgrenih datoteka za potpisani overlay uključuje fatal handler i instalacijski kontroler. Ovaj QA ZIP nije potpisana nadogradnja i nije za izravno prepisivanje produkcije.

### Stvarno izvršene provjere

- PHP lint: 1.462/1.462; JS sintaksa vlastitih modula: 2/2.
- 38/38 novih izoliranih provjera administracijskih putanja, lokalnih navigacijskih poveznica i stvarnog PHP fatal handlera sa stubovima; 31/31 instalacijskih testova (12 novih).
- Ponovljeni lokalni QA u cijelosti prošao, uključujući 50 Chromium testova bez stvarne mrežne autentikacije, 24 HTTP validator testa, 13 uzoraka brendiranja, prethodne PHP regresije, 12 testova analize e-pošte i 2 lokalna PHPMailer testa.
- 3.686/3.686 datoteka prema kumulativnom vanjskom manifestu; 3.679 zapisa u internom manifestu, koji izostavlja sam manifest, generirana pravila, dokumentaciju i ostale ranije isključene datoteke. Nema uklonjenih distribucijskih datoteka.
- Aktualni zapisnici: `results/current/`. Stvarni Docker scenarij proširen je provjerama ulaza u radni prostor, ali njegovo pokretanje vraća status 2 (Docker nije dostupan). Apache i stvarni instalacijski HTTP testovi nisu ponovno provedeni u ovom ciklusu. Puna produkcijska verifikacija, sigurnosni i arhitektonski auditi, potpuno uklanjanje javnih identifikatora, univerzalni builder i lektura ostaju otvoreni.

Zadržana verzija v2.0.2 RC3. Službeni FULL paket nije izmijenjen. Ne instalirati preko postojeće produkcije.

## Aktualni ciklus — vlastiti instalacijski prikazi

Kumulativni broj zamjena i dalje je 17 (15 implementacijskih datoteka i 2 dokumenta). U ovom ciklusu konkretno su promijenjena tri postojeća PHP predloška/kontrolera: `wp-admin/install.php`, `wp-admin/setup-config.php` i `wp-admin/includes/brendy-install.php`. Ponovno je generiran interni manifest i ažurirana su dva dokumenta. Nisu dodane ni uklonjene distribucijske datoteke. Osnovni RC3 ZIP ostaje neizmijenjen. 

- Oba redovna instalacijska obrasca imaju zajednički Brendy HTML/CSS s vlastitim logotipom, hrvatskim naslovima i potpisom Powered by Brendigo. U tim obrascima nisu potrebni izvorni CSS/JS, jQuery ni vanjski resursi. 
- Očuvani su nazivi POST polja, postojeća provjera veze s bazom, ekskluzivni zapis konfiguracije i sigurnosni kontroleri. Hrvatski paket prema zadanim postavkama koristi već instalirani hrvatski katalog. Izričito odabran drugi locale ostaje podržan u postojećem mehanizmu; vlastiti instalacijski tekstovi su hrvatski.
- Dva prazna polja administratorske lozinke zadržavaju postojeći poslužiteljski generator. Nova ručno unesena lozinka zahtijeva barem 12 Unicode znakova i potvrdu; prethodna unesena lozinka nije vraćena u HTML. To se ne odnosi na promjenu postojećih računa. Uklonjena je stara JS funkcija automatskog popunjavanja/ocjene lozinke; sigurnosni minimum sada se provjerava na poslužitelju. 
- Za redovne prikaze zahtjeva platforme koriste se hrvatske poruke bez nepotrebnog prikaza verzije kompatibilne jezgre. Ručni prikaz konfiguracije namjerno zadržava tehničke nazive, licencne obavijesti i stvarne konfiguracijske podatke; ne smije se javno objavljivati. Pojedine rane pogreške iz bootstrap sloja, napredni zasloni i kompatibilni resursi još nisu potpuno zamijenjeni.

### Stvarno izvršene provjere u aktualnom ciklusu

- 1.462/1.462 PHP sintaksa; 2/2 JS sintaksa; 17/17 novih izoliranih instalacijskih testova; 31/31 prethodnih instalacijskih testova. 
- 24/24 nove Chromium provjere stvarnih generiranih predložaka (320, 390 i 1280 px; prazne lozinke; POST ugovor; bez starih CSS/JS). Prethodni browser testovi: 22 + 10 + 18 = 50/50. Svi su izvršeni lokalno bez stvarne mrežne autentikacije.
- Cjeloviti QA pokretač dosegnuo je Chromium provjeru prijave i prekinut je vremenskim ograničenjem. Preostali browser testovi i provjera uzoraka brendiranja naknadno su pokrenuti zasebno i prošli; ne tvrdi se da je jedinstveni pokretač vratio status 0. Zapisnici su u `results/native-install/`.
- 15/15 provjerenih HTML/CSS/JS/SVG uzoraka bez traženih oznaka; 3.686/3.686 datoteka vanjskog i 3.679/3.679 zapisa internog manifesta. Ponovna priprema iz izvornog RC3 paketa i verifikacija prošle.
- Stvarni Docker scenarij proširen je provjerama novih obrazaca, ali njegovo pokretanje vratilo je status 2 jer Docker nije dostupan. Nisu ponovno provedeni stvarna web-instalacija, Apache testovi ni autentikacija s bazom. Puni sigurnosni, backdoor, dead-code i semantic-clone auditi ostaju nezavršeni.

Ovo je kumulativni QA/ispravak paket za čistu testnu kopiju, ne stabilno izdanje i ne potpisana produkcijska nadogradnja. Verzija ostaje v2.0.2 RC3. Za pripremu i pokretanje testova slijedite naredbe na početku dokumenta.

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

Vlastiti hrvatski radni prostor Trajne poveznice zamjenjuje redovni GET ulaz standardnih postavki na čistoj Brendy:Starter instalaciji. Podržava pet unaprijed definiranih struktura i opciju zadržavanja postojeće, uključujući prilagođene strukture. Izričita potvrda potrebna je za svaku stvarnu promjenu. Provjeravaju se POST, administratorske ovlasti, nonce, zaključavanje, aktualna revizija i zapis opcije. Osvježavanje pravila traži samo soft flush; ne prepisuje .htaccess. Prefiksi kategorija, oznaka i osnovne adrese ostaju. Ne stvara automatska preusmjeravanja; promjena može prekinuti stare URL-ove i utjecati na SEO. Prije promjene napraviti backup i testirati javne URL-ove. Kompatibilni napredni prikaz ostaje za druge teme/dodatke, mrežne instalacije i prilagođene strukture. Ne jamči atomsku transakciju niti zaštitu od vanjskih pisaca. Izvorni RC3 ostaje neizmijenjen.

33/33 novih izoliranih PHP provjera prošlo. Staging scenarij uključuje promjenu strukture, provjeru dostupnosti objavljene stranice i vraćanje prethodne postavke; zahtijeva Docker i stvarnu bazu. Ovo nije stabilna produkcijska distribucija.

Aktualni izvršeni lokalni QA (`--full-lint --browser`) završio je statusom 0, uključujući 1.462 PHP sintaktičke provjere, dvije JS provjere, 33 nova izolirana testa, 74 ranija Chromium testa i 15 provjerenih white-label uzoraka. Ponovna priprema iz RC3 i SHA-256 verifikacija 3.686 datoteka prošle bez razlika. Stvarni staging pokretač vratio je status 2 (Docker nije dostupan). Apache nije ponovno pokrenut. Nije izvršena stvarna promjena URL-ova na hostingu niti kompletan sigurnosni audit. Izmijenjene su dvije funkcionalne datoteke (native-admin.php, workspace.php), manifest i dokumentacija; ukupno 21 kumulativna zamjena. Izvorni RC3 ostaje neizmijenjen.

## Razvojna konsolidacija — native settings

FULL razvojna distribucija uključuje sve prethodne ispravke. Raspakirajte je u novu mapu izvan produkcije; `python3 verify.py /put/do/raspakirane-mape` provjerava 3686 datoteka. `python3 run-qa.py /put/do/raspakirane-mape --full-lint --browser` uključuje nove testove. `prepare_review.py` i dalje može izraditi identičnu mapu iz originalnog RC3 ZIP-a. `run-real.py` zahtijeva originalni RC3 (hash se provjerava u prepare), Docker i Compose. Nije izvršen u ovom okruženju. Dodatne postavke medija i datuma sada su uključene u stvarni staging scenarij, koji nije potvrđen.

Aktualni rezultati: `results/native-settings/`. Lokalni QA status 0 prije dodavanja novog browser testa u pokretač; novi browser test zasebno 20/20; novi PHP 39/39. Cjelovita produkcijska verifikacija nije potvrđena. Ne koristiti kao produkcijski update.

Aktualni ciklus development-backup-encryption zahtijeva PHP CLI sa Sodium ekstenzijom za testove šifriranja. `BRENDY_ROOT=/apsolutna/putanja/do/site php tests/backup_encryption.php` izvršava stvarne filesystem/kriptografske provjere i CLI operacije, bez stvarne baze. `run-qa.py` uključuje taj test. `run-real.py` uključuje šifriranu rundu stvarnog izvoza baze samo kada je dostupan izolirani Docker staging; povrat aktivne baze nije testiran.

Ciklus development-direct-encryption: `BRENDY_ROOT=/apsolutna/putanja/do/site php tests/backup_direct.php` provjerava izravno šifriranje, zasebne ključeve, stvarne datoteke, CLI i kontrolne JSONL zapise. `run-qa.py` uključuje test; `run-real.py` proširen je za stvarni mysqli izvoz uz izravno šifriranje. Staging zahtijeva Docker/Compose. Aktivni DB povrat nije implementiran. Aktualni rezultati su u `results/direct-encryption/`; stariji rezultati služe kao povijest, ne kao potvrda novog ciklusa.

Ciklus development-white-label-extensions: `tests/extensions.php` provjerava šest dodataka, stvarni parser kratkih kodova, model i kompatibilnost; `tests/extensions_browser.py` provjerava stvarne generirane uzorke i klijentski zahtjev s testnim transportom. Pokreću se kroz `run-qa.py` (browser dio uz `--browser`). Stvarni DB, aktivacija i autentikacija zahtijevaju staging.

### Vizualna konfiguracija v2.0.2
`tests/public_markup.php` koristi isporučeni HTML parser, izolirane CMS API-je. `tests/extensions_browser.py` provjerava šest vizualnih konfiguracija, undo/redo, odbijanje nevaljanog limita i očuvanje napredne sintakse; koristi testni transport, ne potvrđuje spremanje u bazu. `tests/native_entry.php` provjerava standardne i kompatibilne putanje taksonomija. Izvršite ih pomoću `run-qa.py`, s `--browser` za browser scenarije. Stvarna baza zahtijeva `run-real.py` i zaseban Docker staging.

## Dodatna verifikacija deep-branding
Ponovno izvršite `tests/public_markup.php`, `tests/native_entry.php`, `tests/http_gate.py` i `tests/extensions_browser.py` s postojećim QA pokretačem. Browser scenarij uključuje izravno spremanje, strukturne radnje, nevaljane unose i konflikt između naprednog i vizualnog unosa.

## Razvojni ciklus compatibility-recovery (2.0.2)
Dodana eksplicitna kompatibilna administracija za vanjske teme i dodatke, očuvanje njihovih izbornika, originalnih uređivača i javnih hookova. Dodan opt-in lokalni oporavak vizualnog sadržaja i neprimijenjenih postavki, zaštita revizije i druge kartice. `tests/recovery_browser.py` koristi injektiranu pohranu i simulirani transport, ne potvrđuje stvarnu obnovu nakon pada preglednika. 44/44 Chromium provjere, 73/73 ruta, 31/31 branding provjera. `run-qa.py --browser` uključuje oporavak; stvarni staging zahtijeva Docker, mysqli i MariaDB. Ne proglašavati stabilnim.

### Brendy:Shop
`BRENDY_ROOT=/putanja/do/raspakirane-distribucije php tests/shop.php` provjerava 30 izoliranih ugovora. Za stvarno prihvaćanje na odvojenoj testnoj instalaciji učitajte provjerenu verziju WooCommerce ZIP-a, aktivirajte kroz Brendy:Shop, konfigurirajte gostujuću kupnju, izradite testni proizvod, naručite ga putem testnog načina plaćanja, provjerite promjenu zalihe, iznos, e-poštu i zapis narudžbe. Izradite kopiju te deaktivirajte i ponovno aktivirajte paket; usporedite proizvode, narudžbe i postavke. Ponovite s Brendy:Starter i kompatibilnom klasičnom/blokovskom temom. Ovaj stvarni scenarij nije automatiziran ni izvršen u ovom ciklusu. Ne koristite stvarne kartice ili osobne podatke.

Dodatna stvarna provjera usmjeravanja, bez baze: `python3 tests/apache_alias.py /put/do/raspakirane/distribucije`. Zahtijeva Debian-style Apache 2.4 s mod_rewrite, mod_php i slobodan lokalni TCP port. Pokreće zaseban privremeni poslužitelj na loopback adresi; izlaz 2 znači blokirano okruženje. Ne predstavlja stvarnu CMS ili commerce verifikaciju.

## v2.0.2 — kompatibilni adapteri teme i pregled trgovine (razvojno)

- Brendy:Starter zadržava neutralan prikaz na čistoj instalaciji. Kada su prisutni vanjski dodaci, MU dodaci ili prepoznati drop-in moduli, omogućava standardne klase tijela dokumenta, identifikatore navigacije i kompletan lanac filtara sadržaja.
- Brendy:Shop nudi ograničen pregled proizvoda i zaliha (20 po stranici), uz provjeru ovlasti i kodiranje izlaza. Ne mijenja zalihe ni narudžbe. Za uređivanje koristi kompatibilni zaslon trgovine.
- Dodani izolirani testovi adaptera i ugovora trgovine. WooCommerce nije uključen, stvarna baza i integracije nisu potvrđene. Kompatibilni način može izložiti identifikatore jezgre; licencne obavijesti i podaci ostaju sačuvani.

### Standardni predlošci / child teme

`BRENDY_ROOT=/putanja/do/raspakiranog-cms php tests/starter_templates.php` pokreće 18 provjera izvornog učitavača predložaka i izoliranih CSS ugovora. `run-qa.py` uključuje ovaj test. `staging/acceptance.py` dodatno sadrži uvoz i aktivaciju child i blokovske testne teme, provjeru naslijeđenog prikaza i učitanih stilova te povrat na Brendy:Starter. Staging scenariji nisu izvršeni u ovom ciklusu zbog nedostupnog Dockera.
`tests/starter_render.php` dodatno izvršava devet provjera stvarnih PHP predložaka uz izolirane CMS hookove; `run-qa.py` skenira i tako generirani čisti HTML uzorak.

## CI bez privatne ovisnosti o temi Sibeling

Obvezni Unified CI koristi standardne lokalne classic/child/block testne teme, originalne javno dostupne dodatke i provjereni WooCommerce paket. Ne zahtijeva dodatne pristupne tokene ni Actions secrets za Sibeling. Brendy:Starter ostaje zadana tema; Sibeling nije dio distribucije. Dodatno lokalno testiranje izvornog Sibeling paketa moguće je postojećim argumentom `--sibeling-zip /put/do/Sibeling-WordPress-1.0.68.zip` pri pozivu `run-real.py` s odgovarajućim izvorom ili kandidatom. Provjera izvornog ZIP-a ostaje obvezna ako se taj argument koristi; bez njega nema tvrdnje o prihvatljivosti originalnog Sibeling izdanja. Svi ostali funkcionalni i sigurnosni kriteriji ostaju obvezni.
