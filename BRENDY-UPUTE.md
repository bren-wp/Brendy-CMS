# Brendy:CMS by Brendigo 2.0.0 — razvojna distribucija

## Aktualni kandidat v2.0.4 — razvojno izdanje

Koristiti FULL ZIP `Brendy-CMS-2.0.4-development-hr.zip` isključivo nakon verificirane objave i provjere SHA-256, u zasebnom testnom web-korijenu s praznom bazom. Ne prepisivati postojeću instalaciju: potpisani UPDATE paket nije potvrđen. Stariji odjeljci ispod povijesni su zapisi i ne predstavljaju upute za nadogradnju na v2.0.4.

Službena stranica: https://brendigo.com. Autor vlastitog dizajna, teme i izmjena: Brendigo.

## Nova instalacija

1. Izradite praznu MySQL/MariaDB bazu i zasebnog korisnika s pravima na toj bazi.
2. Raspakirajte puni ZIP u korijen domene, uključujući `.htaccess`. PHP i baza moraju zadovoljavati zahtjeve priložene jezgre. Potreban je Apache 2.4 s mod_rewrite, AllowOverride FileInfo, Options i AuthConfig (ili AllowOverride All); Nginx zahtijeva zasebna pravila koja ovaj paket ne uključuje.
3. Otvorite `/admin/setup-config.php`. Dovršite postavljanje baze, odaberite hrvatski i kreirajte administratorski račun. Otvorite `/login` za prijavu. `/admin/` otvara novi Brendy radni prostor. Nova samostalna instalacija dobiva početnu statičku stranicu i temu Brendy:Starter.
4. Upravljajte stranicama i izgledom preko Vizualnog studija. Dodaci i teme učitavaju se kao vlastiti ZIP paketi; javni katalozi nisu dostupni. Ne učitavajte nepouzdane pakete.
5. Prije produkcije provjerite prijavu/odjavu, oporavak lozinke, javnu stranicu, spremanje i prikaz sadržaja, medije, ZIP učitavanje, sigurnosne nadogradnje i izradu/povrat kopije baze.

## Nadogradnja postojeće verzije 1.6.0

Ne prepisujte instalaciju punim ZIP-om bez kopije baze i datoteka. Zasebni `Brendy-CMS-1.8.0-update-from-1.7.0.zip` sadrži samo datoteke izmijenjene/dodane između izdanja. U testnoj kopiji usporedite lokalne prilagodbe, napravite sigurnosnu kopiju cijelog sustava, uključite održavanje, prenesite sadržaj ZIP-a u korijen postojeće instalacije i provjerite sve funkcije. Ne brišite konfiguraciju, bazu, postojeće teme/dodatke ili učitane medije. Ovaj prijelazni ZIP je ručna, nepotpisana nadogradnja; nije paket za potpisani sustav. Usporedite i ručno spojite `.htaccess` s lokalnim pravilima; ne prepišite prilagođenu konfiguraciju. Primijenite najprije na testnoj instalaciji. Za stariju verziju najprije primijenite prethodne nadogradnje.

## Brendy vizualni studio

- Vlastiti radni prostor: Pregled, Vizualni studio, Stranice, Objave, Medijska zbirka, Teme, Dodaci, Postavke i Nadogradnje. Dodana je kontekstualna Povijest sadržaja. Učitavanje novih ZIP paketa, aktivacija i deaktivacija dostupni su iz vlastitih zaslona; brisanje, napredno uređivanje i FTP/SSH pristup i dalje koriste kompatibilne zaslone.
- Podržano je vizualno uređivanje postojećih stranica s jednostavnim HTML sadržajem; složeni blokovi, shortcodeovi, zaštićeni sadržaj, posebni atributi i HTML izvan dopuštenog podskupa otvaraju se u naprednom uređivaču. Provjerava se stanje izmjene i postojeći lock prije spremanja; to nije atomska suradnička obrada.
- Za aktivnu temu Brendy:Starter: naslov zaglavlja, tekst podnožja, četiri boje, tri tipografska sustava, tri veličine teksta, tri širine sadržaja, vidljivost navigacije te odvojeni razdvojeni, centrirani ili okomiti rasporedi zaglavlja i podnožja s pregledom uživo. Nije univerzalni full-site builder za sve teme. Pregled je prikaz rasporeda i boja, a ne potpuna simulacija javne stranice.

### Inline uređivanje

Otvorite Novi sadržaj → Stranica, izradite skicu i uređujte je u Vizualnom studiju. Nakon izričite potvrde objave možete otvoriti izravno uređivanje. Možete odabrati i postojeću objavljenu praznu stranicu ili stranicu s Brendy modelom. Iz Vizualnog studija dostupna je poveznica **Uredi izravno na stranici**. Podržan je i točan tvornički sadržaj početne stranice. Uređivanje je dostupno samo administratoru i aktivnoj Brendy:Starter temi na jednoj web-stranici. Dodajte odjeljke, tekst, naslove, citate, kod, popise (jedna stavka po retku) i slike iz vlastite medijske zbirke. Za svaki odjeljak možete odabrati jedan, dva ili tri stupca i veličinu razmaka. Na zaslonu do 720 px stupci se slažu okomito. Za slike možete urediti alternativni tekst i natpis te zamijeniti datoteku bez promjene identiteta elementa. Premještajte ih povlačenjem ili tipkovničkim kontrolama, duplicirajte elemente i odjeljke uz nove identifikatore; odaberite Spremi stranicu. Trajni identifikatori spremljeni su u dokumentu; čuvaju se pri premještanju i ponovnom otvaranju. Ne uređujte strojni model u drugom editoru jer neusklađeni dokument više neće biti prepoznat. Stari složeni sadržaj se ne pretvara automatski.

Zaglavlje i podnožje uređuju se odvojeno kroz dijalog u inline prikazu; spremaju se kao postavke cijele teme. Zaštitite uređivačke zahtjeve od cachea/CDN-a: nikada ne cacheirati prijavljene korisnike ili URL s `brendy_edit=1`. Prije korištenja provjerite stvarne AJAX zahtjeve, ponovno otvaranje i povrat prethodne revizije.

### Medijska zbirka

Otvorite Medijska zbirka → Učitaj sliku. Novi zaslon prihvaća JPEG, PNG, GIF, WebP i AVIF do 20 MiB (ovisno o PHP/hosting ograničenjima), najviše 40 milijuna piksela. Provjerava se stvarni MIME i podudarnost ekstenzije, a pohrana ide kroz postojeći medijski API. Možete pretraživati zbirku, pregledati javne slike i urediti naziv i alternativni tekst. U inline uređivaču odaberite + Slika, pretražite medijsku zbirku i kliknite željenu sliku. Model trajno čuva ID datoteke, ne njezin URL. Izvor se pri prikazu razrješava iz medijske zbirke; nova slika mora biti lokalna i dostupna, bez privatnog ili lozinkom zaštićenog roditeljskog sadržaja. Vanjski CDN i proizvoljni URL-ovi nisu podržani u novom elementu. Ako se datoteka ukloni, model ostaje čitljiv i prikazuje obavijest. Ova provjera nije sustav privatne pohrane: na uobičajenom hostingu učitane datoteke mogu biti dostupne putem izravnog URL-a. Ne učitavajte povjerljive datoteke u javnu zbirku.

Brisanje medija i učitavanje drugih vrsta datoteka ostaju dostupni kroz napredno upravljanje; ništa se ne briše automatski. Obavezno sačuvajte medijske datoteke i bazu zajedno. Stare revizije modela ostaju kompatibilne u 1.5.0; starije izdanje ne može čitati proširene modele sa slikama/stupcima, zato se ne vraćajte na stariji kod bez odgovarajuće kopije baze.

### Povijest sadržaja

Iz popisa stranica ili inline uređivača otvorite Povijest. Prikazuje se do 50 revizija iz trajne baze koje su kompatibilne s uređivačem. Povrat zahtijeva potvrdu, provjeru ovlasti, revizije i zaključavanja te potvrdu postojanja sigurnosne revizije aktualnog sadržaja. Prije izmijenjenog inline spremanja, kada su revizije omogućene, mora biti potvrđena točna prethodna revizija. Od v1.5.0 promijenjeno spremanje u vlastitom uređivaču zahtijeva potvrđenu sigurnosnu reviziju; revizije moraju biti omogućene. Ograničenja broja revizija na hostingu i zasebne sigurnosne kopije i dalje određuju trajanje oporavka. Provjerite ovaj postupak na testnoj instalaciji.

### Upravljanje vlastitim ZIP paketima

Na vlastitim zaslonima Teme i Dodaci možete instalirati ZIP do 20 MiB (potrebni PHP ZIP, dopuštenje izmjene datoteka i izravni filesystem pristup). Provjeravaju se putanje, broj i veličina datoteka, duplikati, simboličke poveznice i šifrirani sadržaj prema ZIP metapodacima. Postojeći paketi ne prepisuju se automatski. Uključite `upload_max_filesize` najmanje 20M i `post_max_size` dovoljno velik za multipart zahtjev (npr. 24M). Samo pouzdani paketi: instalacija PHP koda nije sandbox niti dokaz sigurnosti koda. Aktivacija i deaktivacija koriste provjere kompatibilnosti i ovisnosti jezgre; multisite, brisanje i napredni načini pristupa datotekama ostaju u kompatibilnim zaslonima. Stvarna ZIP instalacija nije potvrđena u ovom okruženju.

## Potpisane nadogradnje vlastitog sloja (od 1.1.0)

Administrator hostinga postavlja pouzdani javni RSA ključ (najmanje 2048 bita) izvan javnog korijena i u konfiguraciji sustava definira `BRENDY_RELEASE_PUBLIC_KEY_FILE` kao apsolutnu putanju do PEM datoteke. Privatni ključ čuva izdavač, nikad se ne isporučuje u distribuciji. Produkcijski ključ i poslužitelj za distribuciju nisu konfigurirani ovim paketom.

JSON omotnica sadrži `payload` i `signature` kao Base64 vrijednosti. Payload je UTF-8 JSON objekt s `product` (`Brendy:CMS`), `from`, `version` i `files` (popis objekata s `path`, `sha256` i Base64 `content`). Potpis je RSA/SHA-256 nad izvornim bajtovima payloada. Uvijek mora sadržavati novu verziju datoteke `wp-content/mu-plugins/brendy-cms/workspace.php`. Paket smije mijenjati samo vlastite datoteke Brendy modula i zadane teme, bez brisanja drugih datoteka, maksimalno 100 datoteka, 8 MiB dekodiranog sadržaja.

U administraciji Nadogradnje moguće je provjeriti potpis i integritet paketa. Stvarna primjena je moguća u CLI-ju ili iz administracije kada vlasnik hostinga izričito konfigurira `BRENDY_RELEASE_ALLOW_WEB_INSTALL` na `true` i `BRENDY_RELEASE_STATE_DIR` na postojeću privatnu mapu dozvola 0700 izvan korijena. Potrebni su HTTPS, jedna web-stranica i ovlast nadogradnje jezgre. Isti ključ i istu mapu koristite za CLI i web. Prije omogućavanja instalacije obvezno zaustavite javni promet na razini hostinga, dopustite pristup samo ovlaštenom administratoru, izradite sigurnosnu kopiju i provjerite testnu instalaciju. Web instalacija nije automatska; potvrda održavanja sama ne zaustavlja promet. Centar oporavka sada prikazuje postoji li nedovršena nadogradnja i omogućuje njezin povrat uz potvrđeno održavanje i konfigurirani web pristup. Privatna mapa mora biti i izvan stvarnog dokumentnog korijena web-poslužitelja. Ako administracija postane nedostupna, CLI povrat ostaje nužan. Uz sigurnosnu kopiju cijele baze i datoteka, održavanje na hostingu i zasebnu privatnu mapu dozvola 0700 (izvan korijena i ne javno dostupnu), pokrenite:

```sh
php brendy-update.php verify /privatno/paket.json /privatno/public.pem
php brendy-update.php apply /privatno/paket.json /privatno/public.pem /privatno/brendy-state
php brendy-update.php rollback /privatno/brendy-state
```

Rollback vraća nedovršenu transakciju iz `pending.json`; sigurnosne kopije dovršenih transakcija čuvaju se u privatnoj mapi. Potrebna je zasebna provjera stvarnog rada i ručni postupak povrata nakon uspješno dovršene ali neispravne nadogradnje. Nemojte koristiti više različitih mapa stanja za istu instalaciju; postupak je zaključan unutar odabrane mape. Ne primjenjujte nadogradnju dok aplikacija poslužuje promet. Mehanizam ne nadograđuje bazu, jezgru ili proizvoljne dodatke; za sigurnosne nadogradnje jezgre treba integrirati i testirati cijelu novu Brendy distribuciju. Izravne nadogradnje jezgre mogu prepisati izmijenjene datoteke. Provjere sigurnosnih nadogradnji jezgre nisu isključene.

## Identitet, kompatibilnost i licenca

Paket je izveden iz priložene hrvatske WordPress 7.2 arhive. Autor izmjena i teme: Brendigo; izvorna jezgra, biblioteke, autorska prava i GPL licenca ostaju sačuvani. Brendigo nije autor izvorne jezgre. Nazivi internih API-ja, datoteka, REST namespace, blokovi i tehnički identifikatori mogu i dalje otkriti porijeklo jezgre. Javni HTML i poznate putanje resursa su dodatno prilagođeni; Apache privremeno preusmjerava izravne stare GET/HEAD URL-ove statičkih resursa na neutralne aliase, ali potpuna neprepoznatljivost putem fingerprintinga i proizvoljnih dodataka nije zajamčena. Ne provodi se destruktivno globalno preimenovanje internih API-ja.

Javni komentari, registracija i pristup običnih korisnika ostaju isključeni; postojeći računi i komentari se ne brišu. Uvoz/izvoz osobnih podataka uklonjeni su iz uobičajenog sučelja. Vlasnik mora osigurati alternativan postupak za ispunjenje prava ispitanika prema primjenjivim propisima. Instalirana jezgra sadrži hrvatske prijevode; potpuna lektura svih kompatibilnih zaslona i dodataka nije potvrđena.

Pogledajte `BRENDY-VERIFIKACIJA.md` za rezultate i preostale produkcijske kriterije.


## Novosti v1.5.0

- Navigacija: u vlastitom radnom prostoru uključite opciju „Koristi vlastiti izbornik”, označite javne stranice, uredite redoslijed strelicama i spremite. Početna poveznica ostaje prva; isključivanje vraća prethodni izbornik. Ova funkcija vrijedi za Brendy:Starter, ne za sve teme. Ograničenje: 100 odabranih stranica; prikaz do 500 javnih stranica.
- Medijska zbirka: uz slike možete učitati MP4/WebM video te MP3/OGG/WAV/M4A audio do 20 MiB (ili manje prema limitu poslužitelja). Server provjerava MIME i ekstenziju; nepodržani ili dvojbeni tipovi mogu biti odbijeni. Nema transkodiranja. Reprodukcija ovisi o pregledniku i kodeku. Slike JPEG/PNG/WebP možete lokalno zakrenuti, zrcaliti ili izrezati u kvadrat prije učitavanja. Rezultat je nova PNG datoteka, bez prepisivanja izvornika; postojeće slike u zbirci nisu izravno uređivane. Animacije i metapodaci nisu sačuvani u PNG izvedbi.
- Inline studio: novi video i audio elementi odabiru se iz lokalne zbirke prema tipu. Zasebni stupci za tablet (721–1024 px; 1–3) i mobitel (do 720 px; 1–2), uz prethodni desktop raspored. Za postojeće dokumente bez tih postavki zadržano je dosadašnje ponašanje. Novi model nije čitljiv u v1.4.0, pa pri povratu koda treba vratiti odgovarajuću kopiju baze.
- Sigurnosni checkpoint: promijenjeni inline sadržaj ne sprema se ako prethodna točna revizija nije dostupna. Revizije trebaju biti omogućene. Ovo nije atomsko zaključavanje svih pisaca u bazi; istodobno uređivanje kroz druge dodatke nije potpuno transakcijski pokriveno.
- SEO centar: vlastiti opis početne stranice i prikaz konfiguracije indeksiranja. Automatski ispis opisa samo za Brendy:Starter bez aktivnih običnih dodataka, radi izbjegavanja čestih duplikata; nije puni SEO paket.
- Sigurnosni centar: informativni prikaz HTTPS-a, registracije, zabrane editiranja koda, dostupnosti OpenSSL/ZIP i dijagnostike. Nije skener ranjivosti i ne dokazuje da je hosting siguran.
- `.htaccess` uključuje neutralne javne putanje audio/video datoteka. Spojite lokalne rewrite prilagodbe ručno. GPL licenca i izvorna autorska prava ostaju obvezni. Potpuna neprepoznatljivost jezgre nije ostvarena.

## Novosti v1.6.0

- Oporavak sadržaja: iz popisa Stranice otvorite „Oporavak”. Prije promjene vlastiti uređivači i povrat revizije zahtijevaju točnu prethodnu reviziju i upisuju trajni dnevnik s prethodnim naslovom/sadržajem i hashom ciljnog stanja. Dnevnik je opcija baze bez autoloadanja. Uspješno verificirano spremanje zatvara dnevnik. Nakon prekida provjerite stanje; odaberite zadržavanje sadržaja ili povrat samo ako je aktualno stanje jednako poznatom stanju. Kod sukoba ništa se automatski ne prepisuje; sačuvajte bazu i ručno pregledajte zapis `brendy_pending_page_<ID>` u tablici opcija. Nikada ne brišite dnevnik prije pregleda. Za oporavak je potrebna ovlast uređivanja i administratorska potvrda. Ugrađene revizije moraju biti omogućene.
- Zaključavanje: MySQL/MariaDB `GET_LOCK` mora biti dostupan. Zaključavanje vrijedi za vlastite Brendy pisce stranica i izgleda te navigacije; nije globalna transakcija i ne koordinira vanjske dodatke ni sve kompatibilne uređivače. Ako se zaključavanje ne može steći, radnja se odbija. Potrebna je provjera s pravom bazom i eventualnim database drop-inovima.
- SEO: uz javnu stranicu ili objavu kliknite „SEO”. Možete postaviti zaseban naslov i opis. Tema Brendy:Starter bez običnih aktivnih dodataka generira prilagođeni naslov, meta description, osnovni Open Graph i JSON-LD `WebPage` ili `Article`. Nema jamstva indeksiranja, rangiranja ni citiranja AI tražilica. Zaštićeni dokumenti i uređivački prikazi su isključeni iz ovog dodatnog ispisa. Ako koristite drugi SEO dodatak, vlastiti metapodaci ostaju pohranjeni, ali se ne ispisuju.
- Navigacija: dodan je vizualni pregled odabranih stavki i povlačenje ručice mišem, uz postojeće strelice i checkboxove. Pregled predstavlja vlastiti izbor, ne nužno aktivan izbornik dok ga ne uključite. Model iz v1.5.0 ostaje nepromijenjen.
- Mediji: u zbirci uz podržani javni JPEG/PNG/WebP kliknite „Uredi kao novu kopiju”. Preglednik preuzima samo isti origin bez preusmjeravanja, do 20 MiB, i priprema datoteku za postojeći lokalni uređivač. Obrađeni PNG učitava se kao zaseban medij. Izvornik na poslužitelju se ne mijenja. Stvarni HTTP dohvat/učitavanje u CMS još nije potvrđeno.
- Javni API: u čistoj početnoj temi bez običnih aktivnih dodataka anonimni GET/HEAD katalog i određeni namespace indeksi vraćaju 404. Autentificirano otkrivanje i pojedinačne API rute ostaju dostupni prema postojećim ovlastima. Ovo nije sigurnosna barijera niti potpuna neprepoznatljivost izvornog sustava. Integracije koje ovise o anonimnom otkrivanju zahtijevaju provjeru.
- Prije ručne nadogradnje v1.5.0 → v1.6.0 napravite sigurnosnu kopiju cijelog sustava, uključujući bazu; primijenite samo delta ZIP na točnu polaznu verziju uz održavanje. Delta ZIP nije digitalno potpisani paket. Nema izmjena jezgre ni .htaccess u ovoj verziji. Stabilna produkcija još nije potvrđena.


## Novosti v1.7.0 (aktualne upute imaju prednost nad povijesnim opisima iznad)

- **Stranice i Objave → Novi sadržaj:** unesite naslov i izradite skicu. Skica se ne objavljuje automatski. Klasični Brendy vizualni studio sada prihvaća i jednostavne objave. Prvo spremite izmjene, zatim zasebno potvrdite javnu objavu spremljene skice. Provjeravaju se ovlasti, nonce, revizijski token, postojeći lock i nedovršeni dnevnik. Složeni blokovi, shortcodeovi i zaštićeni dokumenti i dalje koriste napredni kompatibilni uređivač. Inline model je i dalje ograničen na podržane objavljene stranice teme Brendy:Starter. Ranija zasebna radnja Nova vizualna stranica izričito objavljuje praznu stranicu nakon potvrde.
- **Navigacija:** odaberite do 100 javnih stranica, odredite redoslijed i nadređenu stranicu (do tri razine). Postojeći ravni modeli ostaju čitljivi; nova struktura sprema se tek na zahtjev. Model s ciklusom, nedostajućim roditeljem, duplikatom ili četvrtom razinom se odbija. Izbor prikazuje do 400 rezultata plus ranije odabrane javne stranice izvan tog popisa. Na javnoj Brendy:Starter stranici podizbornici se otvaraju nativnim HTML details/summary kontrolama. Ako nadređena stranica prestane biti javna, cijela se grana izostavlja iz prikaza. Ovo nije mega-menu s proizvoljnim blokovima, vanjskim URL-ovima ili dizajnerom svih tema. Stari kod ne čita novi hijerarhijski model; pri povratu koda vratite odgovarajuću kopiju baze.
- **Medijska zbirka:** dodano okomito zrcaljenje i proporcionalno smanjivanje na 50 % uz zaokruživanje na cijeli piksel. Svaka obrada priprema novu PNG datoteku; izvor ostaje neizmijenjen. Uređivanje metapodataka dobilo je zaključavanje među vlastitim Brendy radnjama. Ne postoji univerzalno spremanje povijesti transformacija, proizvoljni crop ni jamstvo očuvanja metapodataka.
- **Globalni izgled:** klasični pregled sada prikazuje i tipografiju, veličinu teksta, boju teksta, pozadinu i relativnu širinu sadržaja. To je pregled dizajna, ne potpun WYSIWYG prikaz stvarne web-stranice.
- **SEO i javni API:** WebSite JSON-LD za javnu, indeksabilnu početnu stranicu Brendy:Starter bez običnih aktivnih dodataka, te og:site_name u postojećem SEO dokumentu. Na čistoj instalaciji ograničen je anonimni OPTIONS kataloga i anonimni API pristup standardnoj zbirci korisnika; korisnički sitemap nije registriran. Pojedinačne druge API rute, autentificirani zahtjevi i integracije s običnim aktivnim dodacima ostaju kompatibilni. To nije potpuna neprepoznatljivost jezgre, skrivanje svih autora ni jamstvo rangiranja ili indeksiranja.
- **Sigurnosni centar → Provjeri integritet sada:** lokalni, samo-čitajući SHA-256 pregled isporučenih datoteka prema manifestu 1.7.0. Ne obuhvaća korisničke dodatke i teme, konfiguraciju, bazu, medije, dokumentaciju, generirane .htaccess direktive ni sam manifest. Prikazuje nedostajuće/izmijenjene/nečitljive datoteke i nedopuštene putanje. Provjera ima vremensko ograničenje i prikazuje stvarni broj pregledanih datoteka. Ne briše datoteke, ne skenira nepoznate dodatne datoteke, ne dokazuje odsutnost backdoora i nije neovisni potpisni trust anchor. Legitimne nadogradnje jezgre/lokalizacija mogu proizvesti razlike.
- **Paketi:** vlastite radnje učitavanja i aktivacije/deaktivacije serijalizirane su kooperativnim DB zaključavanjem; ZIP provjera dodatno odbija konflikte između datoteke i podmape. Stvarna ekstrakcija, aktivacija i kompatibilnost nisu testirane jer nedostaje PHP ZipArchive i baza. Koristite samo pouzdane pakete; napredno upravljanje i brisanje ostaju kompatibilni.
- **Nadogradnja 1.6.0 → 1.7.0:** ručni, nepotpisani delta ZIP. Izradite sigurnosnu kopiju cijelog sustava, testirajte na klonu i zaustavite promet. Ovaj ciklus ne mijenja .htaccess ni jezgru; ne prepisujte korisničku konfiguraciju. Za povrat starog koda nakon korištenja nove navigacije vratite i odgovarajuću sigurnosnu kopiju baze. Nije stabilno produkcijsko izdanje.

## Aktualne upute v1.8.0

- U ovoj verziji izmijenjene su i tri datoteke kompatibilne jezgre (`wp-load.php`, `wp-includes/load.php`, `wp-includes/functions.php`) radi brendiranih poruka prije učitavanja dodataka. Službene nadogradnje jezgre mogu prepisati te izmjene; sigurnosne nadogradnje ne isključivati. Potrebna je provjera i ponovno primjenjivanje odgovarajućeg white-label sloja nakon nadogradnji.
- Na čistoj temi Brendy:Starter s lijepim poveznicama generirana karta weba koristi `/sitemap.xml` i `/sitemap-posts-page-1.xml` umjesto starih naziva. Stari URL-ovi i interni API-ji ostaju kompatibilni. Provjereni su izolirani hookovi, ne stvarna baza i sitemap odgovor.
- Ažurirana `.htaccess` pravila štite PHP module i PATH_INFO te preusmjeravaju stare statičke i administracijske putanje bez izlaganja fizičkog puta na testiranim Apache konfiguracijama. Ručno spojite prilagođena pravila.
- Medijska zbirka: poništavanje i ponavljanje lokalnih izmjena slike (do 8 stanja / 40 MiB datoteka u povijesti, bez trajnog dnevnika nakon zatvaranja stranice). Izvornik ostaje nepromijenjen.
- Postavke: zaključavanje suradničkih Brendy operacija, provjera revizije i potvrda obje spremljene vrijednosti; nije jedna atomarna DB transakcija.
- Nadogradnja 1.7.0 → 1.8.0: ručni nepotpisani UPDATE ZIP. Obvezna kopija baze i datoteka, rad na testnom klonu, održavanje, provjera lokalnih izmjena i spajanje `.htaccess`. Potpisani Brendy mehanizam nije namijenjen ovoj ručnoj nadogradnji jezgre.
- Zasebni integrity ZIP sadrži alat za provjeru SHA-256 paketa i čiste raspakirane mape izvan CMS-a. Nema neovisnog službenog potpisa ili sigurnosnog certifikata.
- Stvarna instalacija, prijava, ZIP upravljanje i oporavak baze nisu verificirani u ovom okruženju. Izdanje je razvojno. Izvorna GPL licenca i autorska prava ostaju sačuvani.

## v1.9.0 — brendiranje, API i sigurna obnova jezgrenih datoteka

- Čista instalacija s Brendy:Starter, bez aktivnih običnih dodataka i bez multisitea, sada anonimnim zahtjevima ne izlaže standardne jezgrene REST namespaceove i indeks. Autentificirani zahtjevi, vlastiti namespaceovi i instalacije s aktivnim običnim dodacima ili drugim temama zadržavaju prethodnu kompatibilnost. Ako vlastita integracija na čistoj instalaciji treba anoniman jezgreni API, administrator može u vlastitom pouzdanom dodatku selektivno koristiti filter `brendy_allow_anonymous_core_api` (prima zadanu vrijednost `false` i objekt zahtjeva); nemojte omogućiti nepotrebne rute. Ova mjera ne zamjenjuje autorizaciju REST endpointa.
- Na Apacheu izvorni `.po`, `.mo` i `.l10n.php` katalozi u sistemskoj mapi jezika nisu javno dostupni; JSON prijevodi ostaju dostupni. Brendy oznaka zamjenjuje rezervnu ikonu jezgre; postojeća korisnička ikona ima prednost.
- Potpisani overlay protokol nakon ugradnje 1.9.0 dopušta isključivo tri dodatne jezgrene putanje: `wp-load.php`, `wp-includes/load.php`, `wp-includes/functions.php`. Svaki takav potpisani zapis obavezno ima `base_sha256` (64 mala heksadecimalna znaka) koji odgovara stvarnoj polaznoj datoteci. Nepodudarnost zaustavlja paket prije bilo kakvog upisa. To nije potpuni mehanizam nadogradnje jezgre. Ne isključujte službene sigurnosne nadogradnje; nakon njih ponovite provjeru kompatibilnosti i brendiranja na testnoj instalaciji.
- Dnevnik nadogradnje bilježi i očekivani hash nove datoteke. Povrat odbija prepisivanje datoteka čiji sadržaj nije ni prethodno ni očekivano novo stanje. Ne dirajte privatni dnevnik dok je konflikt nerazriješen. Dnevnik iz starije verzije bez `next_sha256` mora se ručno provjeriti i oporaviti iz sigurnosnih kopija prije prelaska na 1.9.0. Tijekom instalacije i povrata promet i ostale pisce datoteka obavezno zaustaviti na hostingu.
- Ručni UPDATE ZIP nije digitalno potpisani JSON paket. Za prijelaz s 1.8.0 napravite potpunu kopiju baze i datoteka, riješite sve dnevnike oporavka, testirajte na stagingu i tek onda ručno primijenite UPDATE. Produkcijski potpisni ključ i distribucijski kanal nisu konfigurirani.
- Zasebni QA paket sadržava regresijske provjere za PHP CLI i alat koji na lokalno spremljenim javnim odgovorima HTML/CSS/JS/JSON traži tipične oznake porijekla. Nalazi zahtijevaju pregled: npr. sadržaj autora može legitimno spominjati izvorni projekt. Odsutnost uzoraka nije dokaz potpune neprepoznatljivosti. GPL i autorska prava ostaju sačuvani.

## v2.0.0 — konsolidacija i regresijska verifikacija

- Legacy obrazac izrade vizualne stranice preusmjerava na novi postupak izrade skice, bez automatskog pisanja ili objave. Novi sadržaj dostupan je i u glavnom izborniku.
- Na čistoj početnoj temi zabrana anonimnog jezgrenog REST pristupa primjenjuje se bez obzira na velika/mala slova. Svi formati generatora obuhvaćeni su filtrima. Autentificirani API i kompatibilni namespaceovi ostaju.
- Brendirana poruka o problemu s kolačićima i tekst potvrde administratorske e-adrese. Prijava uz neutralnu putanju administracije zadržava postojeću HTTPS zaštitu.
- Apache blokira i javno serviranje rezervnih konfiguracijskih datoteka poput `wp-config.php.bak` i `wp-config.php~`, kao i rotiranih zapisnika `debug.log`. Ne čuvajte tajne ni sigurnosne kopije unutar javnog korijena.
- Potpisani JSON format 2 zahtijeva `format: 2` i `base_sha256` u svakom zapisu: prethodni SHA-256 za postojeće datoteke ili JSON `null` za datoteku koja ne smije postojati. Za četiri izričito dopuštene jezgrene datoteke, sada uključujući `wp-login.php`, obavezan je stvarni hash. Sve se provjerava prije upisa i ponovno prije potvrde dnevnika. Format 1 ostaje kompatibilan, ali bez obveznog polaznog hasha za sve nejezgrene datoteke. Format 2 koristite samo s provjerenim 2.0.0 ili novijim engineom. Produkcijski potpisni ključ nije isporučen.
- FULL i UPDATE ZIP nisu potpisani JSON overlay paketi. UPDATE je namijenjen samo ručnoj nadogradnji 1.9.0 na testnoj instalaciji nakon sigurnosne kopije i razrješenja dnevnika. `.htaccess` je izmijenjen; sačuvajte i uskladite vlastita pravila hostinga.
- Vanjski QA paket sadrži `run-qa.py`, koji ponavlja PHP scenarije, JS provjere, provjeru integriteta i provjeru tipičnih oznaka vlastitih javnih resursa. Opcije `--browser`, `--full-lint` i `--captures` dodaju provjere. Paket ne izvodi stvarnu instalaciju ni sigurnosni audit.
- Izvorna GPL licenca i autorska prava ostaju. Izvorni kompatibilni API i napredni zasloni mogu otkriti porijeklo; potpuna neprepoznatljivost nije potvrđena.

## Brendy:CMS 2.0.1 — konsolidacijski ciklus

- FULL je čista instalacija, UPDATE je **ručni nepotpisani ZIP isključivo za 2.0.0**. Prije nadogradnje napravite kopiju baze i svih datoteka, riješite otvorene dnevnike oporavka, testirajte na stagingu i provjerite lokalne izmjene. Ne prepisujte korisničke konfiguracije. Ovaj paket mijenja i jezgrene datoteke; prethodni potpisani instalacijski mehanizam ne prihvaća dvije novodopuštene jezgrene putanje.
- Zadani autentikacijski, testni, reset i recovery kolačići imaju Brendy nazive. Postojeće sesije i započeti reset lozinke zahtijevaju ponovnu prijavu odnosno novi zahtjev. Korisnički računi, lozinke i sadržaj ne migriraju se i ne brišu. Izričite konfiguracijske konstante zadržavaju prednost (osim internog reset kolačića). Dodatke koji izravno ovise o starim nazivima ili putanji plugin kolačića obvezno provjerite; kompatibilnost nije dokazana.
- HTTPS provjera u administraciji pokriva neutralnu putanju, a administratorski pristup provjerava se i kod izravne validacije kolačića. Na single-site instalaciji kriterij je `manage_options`, dok mrežni superadministrator ostaje dopušten.
- QA paket raspakirajte izvan web-korijena. Lokalno: `python3 run-qa.py /put/do/Brendy-CMS --full-lint --browser`. Za stvarnu čistu staging instalaciju: `python3 http-check.py https://staging.example.test/` ili dodajte `--staging-url` pokretaču QA. HTTP provjera ne šalje vjerodajnice, ne mijenja sadržaj i ne prihvaća HTTP 500 kao uspjeh. Potrebna je dodatna stvarna provjera prijave, odjave, reseta, promjene ovlasti, sadržaja, oporavka, ZIP paketa i sigurnosnih nadogradnji.
- Uvjeti hostinga za stvarnu verifikaciju: podržani PHP s mysqli, ZIP, XML/SimpleXML, OpenSSL, odgovarajuća MySQL/MariaDB baza te HTTPS i Apache rewrite (ili provjereni ekvivalent). Ova verzija nije stabilno produkcijsko izdanje.
- GPL i autorska prava izvorne jezgre ostaju sačuvani. Brendigo je autor Brendy distribucijskih prilagodbi. Ne uklanjajte sigurnosne nadogradnje radi brendiranja.


## Brendy:CMS 2.0.2 — instalacijska sanacija

- FULL je čista instalacija. UPDATE je ručni, nepotpisani ZIP isključivo za 2.0.1. Prvo kopirajte cijelu bazu i datoteke, razriješite dnevnike oporavka, testirajte na klonu i uskladite `.htaccess`. Ne prepisujte korisnički `wp-config.php`. Ova verzija ne mijenja postojeće ključeve, lozinke, sesije, bazu ni sadržaj.
- Pri novoj instalaciji osam sigurnosnih ključeva generira se lokalno s `random_bytes(32)` po ključu (256 bita entropije), bez vanjskog servisa. Zapis nove konfiguracije koristi ekskluzivno kreiranje i privatan način pristupa 0600. Na hostingu provjerite da PHP proces ima pravo čitanja datoteke; ne dodajte javne dozvole. Ako zapis ne uspije, postojeća konfiguracija neće se prepisati. Nestanak procesa tijekom samog stvaranja datoteke nije potpuna transakcijska garancija; provjerite konfiguraciju prije ponavljanja instalacije.
- Početna probna objava novih single-site instalacija koristi obični HTML bez blokovskih oznaka. Prijašnji sadržaj nije migriran. Zadana e-poruka o instalaciji nosi Brendy:CMS / Powered by Brendigo i ne sadrži lozinku. Zabilježite odabranu ili prikazanu administratorsku lozinku tijekom instalacije.
- Provjera lijepih URL-ova na novoj instalaciji više ne traži uklonjeno X-Pingback zaglavlje, nego HTTP 200 s odgovarajućim naslovom stvarne objave u Brendy:Starter predlošku. Ako loopback nije dostupan, sustav zadržava sigurnu postojeću fallback logiku; provjerite trajne poveznice na hostingu.
- Ujednačen naslov prijave i neutralna povratna adresa zahtjeva za reset lozinke. Preostali kompatibilni CSS/JS i napredni zasloni mogu izložiti identifikatore jezgre. Ne uklanjajte sigurnosne nadogradnje radi brendiranja.
- Apache blokira određene rezervne PHP kopije i .log/.sql datoteke unutar administracijskih i sistemskih/content putanja, uključujući neutralne aliase. Ako se neka takva datoteka namjerno distribuira, koristite sigurni autorizirani download izvan navedenih putanja. Ne držite tajne u javnom korijenu.
- Potpisani overlay engine dopušta dodatne ciljane instalacijske datoteke uz polazni hash (nova pomoćna datoteka zahtijeva eksplicitno polazno stanje). To nije potpuni mehanizam jezgrenih nadogradnji. UPDATE ZIP nije potpisan niti se smije učitati kao potpisani paket.
- QA paket: `python3 run-qa.py /put/do/Brendy-CMS --full-lint --browser`. Stroga javna provjera: `python3 http-check.py https://staging.example.test/` (stvarni status, oblik HTML/JSON/XML i MIME resursa). Zasebni Docker staging: `python3 run-real.py /put/do/Brendy-CMS-2.0.2-hr.zip`. Pokreće se samo na odvojenom računalu s Docker Compose, Playwrightom i Chromiumom; izrađuje privremenu novu bazu i testne podatke, briše vlastiti testni volumen na kraju. Nikad ne pokrećite funkcionalni scenarij na produkciji. Docker scenarij nije izvršen u aktualnom okruženju; može zahtijevati prilagodbu stvarne instalacije.
- Izvorna GPL licenca i autorska prava ostaju. Izdanje je razvojno: nema potvrđene stvarne baze, autentikacije, punog lifecyclea, potpune hrvatske lekture, potpune neprepoznatljivosti niti cjelovitog sigurnosnog audita.

## Konsolidacijska revizija 2.0.2 RC2 (nije nova verzija)

- FULL `Brendy-CMS-2.0.2-rc2-hr.zip` je kandidat za čistu testnu instalaciju. `Brendy-CMS-2.0.2-rc2-update-from-2.0.2.zip` je ručna nepotpisana nadogradnja isključivo prethodnog originalnog paketa 2.0.2, ne 2.0.1. Napravite potpunu kopiju baze i datoteka, riješite otvorene dnevnike oporavka i testirajte na klonu. Ne prepisujte lokalno izmijenjene datoteke bez usporedbe. Ne učitavajte ovaj ZIP u centar potpisanih nadogradnji. Broj verzije u aplikaciji ostaje 2.0.2.
- Vlastiti hrvatski prikaz standardne administratorske prijave na čistoj Brendy:Starter instalaciji koristi isključivo lokalni Brendy CSS i SVG. POST obrazac zadržava postojeći kontroler autentikacije, testni kolačić, opciju pamćenja prijave, provjeru ovlasti i povratnu adresu. Nije promijenjen način provjere lozinki niti spremanje sesija.
- Kompatibilni prikaz ostaje za obnovu lozinke, posebne/privremene prijave, aktivne dodatke, druge teme i multisite. Integracije koje ovise o postojećim login hookovima mogu isključiti novi prikaz filtrom `brendy_use_native_login` (false). Pri odjavi sačuvano je prethodno čišćenje privremenih lokalnih skica; taj kompatibilni JS sadrži stari ključ pohrane. Ne postoji potvrda potpune neprepoznatljivosti jezgre.
- QA: raspakirajte zaseban RC2 QA paket izvan javnog korijena. `python3 run-qa.py /put/do/Brendy-CMS --full-lint --browser` i `python3 run-real.py /put/do/Brendy-CMS-2.0.2-rc2-hr.zip`. Drugi scenarij zahtijeva Docker/Compose i stvarnu MariaDB, te koristi samo vlastitu privremenu instalaciju. `python3 http-check.py https://staging.example.test/` provjerava javne odgovore na zasebnoj testnoj instalaciji. Ne pokrećite destruktivne scenarije na produkciji. Nijedan od stvarnih DB scenarija nije izvršen u ovom okruženju.

## v2.0.2 RC3 — konsolidacija

FULL je nova instalacija, UPDATE je ručni nepotpisani overlay isključivo preko RC2. Prije nadogradnje izradite sigurnosnu kopiju cijelog web-korijena i baze, riješite nedovršene transakcije oporavka i provjerite da se polazne distribucijske datoteke podudaraju. Ne prepisujte korisničke lokalne izmjene bez pregleda. Broj verzije ostaje 2.0.2; naziv RC3 označava kandidata, ne stabilnu objavu. Za čistu početnu temu nova sučelja obnove lozinke koriste /login; postojeći sigurnosni kontroler ostaje. Provjerite stvarnu isporuku poruke, valjan i nevaljan reset ključ te uspješnu prijavu na odvojenoj testnoj instalaciji prije produkcije. QA: `python3 run-real.py /put/do/Brendy-CMS-2.0.2-rc3-hr.zip`. Docker/MariaDB nije izvršen u razvojnom okruženju. Ne instalirajte na produkciju kao provjereno stabilno izdanje.

## Radna konsolidacija v2.0.2 RC3
Ova radna kopija nastaje iz točne FULL RC3 arhive primjenom provjerenih zamjena iz konsolidacijskog QA paketa. Nije novo izdanje i nije namijenjena izravnom prepisivanju produkcije. Zadani pošiljatelj je Brendy:CMS by Brendigo (`brendy@domena`); postojeće izričite From i SMTP postavke ostaju na snazi. Prije produkcije provjerite dopuštenu adresu pošiljatelja i isporuku poruka. Na čistoj početnoj temi javni REST katalog više ne oglašava standardnu Link relaciju; JSONP i anonimna jezgrena batch ruta su ograničeni. Integracije s aktivnim dodacima ili drugom temom zadržavaju kompatibilne postavke. Sigurnosne nadogradnje i licencne obveze ostaju.

## Dodatna radna konsolidacija v2.0.2
Prije stvarne verifikacije primijenite kumulativne ispravke pomoću `prepare_review.py` iz novog konsolidacijskog QA paketa na točan, neizmijenjeni FULL RC3 ZIP, u novu testnu mapu. Nije namijenjeno izravnom prepisivanju produkcije. Instalacija sada provjerava oblik zahtjeva, zadržava točnu lozinku baze i upozorava na očuvanje postojeće konfiguracije. Na čistoj početnoj temi obični administracijski ulazi za izradu sadržaja i javne kataloge preusmjereni su u Brendy radni prostor. Eksplicitni upload adapteri ostaju dostupni.

### Konsolidacija instalacijskih prikaza (v2.0.2)
Oba redovna instalacijska obrasca imaju zajednički Brendy HTML/CSS bez vanjskih skripti i stilova. Hrvatski paket koristi lokalno dostupni prijevod. Odabranu administratorsku lozinku (najmanje 12 znakova) unesite dvaput; oba prazna polja zadržavaju postojeći generator lozinke. Ručni prikaz konfiguracije, ako hosting ne dopušta zapis, i dalje sadržava stvarnu tehničku konfiguraciju; taj sadržaj je povjerljiv. Ne objavljujte ga i ne šaljite njegove snimke. Stvarni instalacijski rad još zahtijeva zaseban test s MySQL/MariaDB i PHP ekstenzijama.

Radna konsolidacija: vlastite postavke naslovnice i izravno uređivanje podržanog sadržaja/medija. Za nepodržane slučajeve zadržan je napredni prikaz. Koristite zasebnu testnu kopiju; stvarna baza i produkcijska prihvatljivost nisu potvrđene.

Postavke prikaza, indeksiranja i RSS-a dostupne su u Brendy radnom prostoru Prikaz naslovnice. Kod upravljanja paketima nakon promjene stanja ponovno učitajte obrazac. Natpis i opis medija uređuju se u Medijskoj zbirci. Ova konsolidacija nije potvrđena na produkcijskom hostingu.

## Konsolidacija trajnih poveznica — v2.0.2
Vlastiti hrvatski radni prostor Trajne poveznice ima pet unaprijed definiranih struktura, zadržavanje postojeće strukture, izričitu potvrdu promjene, provjeru ovlasti, nonce, zaključavanje, reviziju i potvrdu zapisa. Osvježava pravila u bazi, ne prepisuje .htaccess. Ne mijenja kategorije, oznake i osnovne adrese niti automatski stvara preusmjeravanja. Promjena može promijeniti postojeće javne URL-ove; obavezna sigurnosna kopija i staging provjera. Napredni kompatibilni prikaz ostaje. 33/33 novih izoliranih provjera prošlo. Stvarna baza i javni URL-ovi nisu verificirani. Ovo nije stabilno izdanje.

## Razvojna konsolidacija 2.0.2 — opće i medijske postavke

Ovaj FULL ZIP uključuje svih 21 verificiranih kumulativnih zamjena iz priloženog QA paketa te novi razvojni ciklus. Ne instalirajte ga preko postojeće produkcije. Raspakirajte u novu testnu mapu; za instalaciju su potrebni PHP s mysqli i odgovarajućim ekstenzijama te MySQL/MariaDB. Zadržite postojeću konfiguraciju i sigurnosne kopije.

U radnom prostoru **Postavke** nalaze se novi obrasci za datum, vrijeme, prvi dan tjedna, imenovanu vremensku zonu te veličine i obrezivanje minijatura, srednjih i velikih slika i organizaciju novih datoteka. Na čistom Brendy:Starteru standardna ruta postavki medija vodi na taj radni prostor. Aktivni dodaci, alternativne teme i multisite zadržavaju napredne kompatibilne prikaze. Novi fiksni UTC pomak zadaje se u naprednim postavkama; postojeći se zadržava ako se zona izričito ne promijeni. Nove dimenzije ograničene su na 0–4096 px; prethodne prilagođene vrijednosti mogu ostati neizmijenjene. Ne regeneriraju se ni premještaju postojeći mediji. Spremanje nije jedna atomska DB transakcija; u slučaju neuspjeha provjerite trenutačno stanje. Nema automatskih migracija ili promjena URL-ova.

Verzija je 2.0.2, razvojna distribucija, ne stabilno izdanje i ne potpisana nadogradnja. QA, testni scenariji i manifesti isporučuju se izvan web-korijena u zasebnom paketu.

## Razvojni ciklus — kategorije, oznake i administratori

U izborniku Brendy:CMS otvorite **Kategorije**, **Oznake** ili **Administratori**. Kategorije i oznake možete pretraživati, stvarati i uređivati. Postojeće oznake poveznica (slugovi) ne mijenjaju se namjerno; promjena nadređene kategorije može promijeniti javne URL-ove i zahtijeva potvrdu. Brisanje, promjena slugova i nestandardne taksonomije ostaju u naprednom kompatibilnom prikazu.

U pojedinačnoj instalaciji ovlašteni administrator može stvoriti administratorski račun s nasumičnom lozinkom koja se ne prikazuje. Vlasnik novog računa mora zatražiti postavljanje lozinke na zaslonu prijave i imati pristup unesenoj e-adresi. Provjerite isporuku sistemske e-pošte na stagingu prije korištenja. Dodjela i ukidanje administratorskog pristupa podržani su za standardne pojedinačne uloge administrator i pretplatnik bez dodatnih pojedinačnih ovlasti. Potrebna je potvrda; postojeće sesije se opozivaju. Nije dopušteno ukidanje vlastitih ovlasti, promjena prilagođenih računa ili dodjela pristupa računu s postojećim aplikacijskim lozinkama. Računi i sadržaj ne brišu se. Napredni kompatibilni prikaz ostaje za ostale operacije.

Ovo je razvojna distribucija, ne produkcijski paket nadogradnje. Izvedite sigurnosnu kopiju i stvarnu staging provjeru prije bilo kakve primjene na postojećoj stranici.

## Razvojni ciklus upravljanja sesijama i oporavka (2.0.2)
- U radnom prostoru Administratori ovlašteni administrator može odjaviti zatečene sesije drugog računa. Ne mijenja se uloga, lozinka ni aplikacijska lozinka. Nova prijava i dalje je moguća ako račun ima ovlasti.
- U kategorijama i oznakama postojeća oznaka poveznice ostaje sačuvana osim uz potvrđenu izmjenu. Nova oznaka mora biti mala ASCII slova/brojke s crticama. Stare javne adrese ne preusmjeravaju se automatski; provjerite poveznice i SEO prije izmjene.
- Centar nadogradnji sada provjerava privatni dnevnik nedovršene nadogradnje i prikazuje broj zapisa i broj datoteka za povrat. Kod sukoba ne prikazuje mogućnost povrata. Provjera se ponavlja pri izvršenju. To nije kopija baze, medija ili kompletne instalacije.
- Brisanje računa/taksonomija i napredno upravljanje ostaju u kompatibilnim prikazima. Ne instalirajte razvojnu distribuciju preko produkcije.

## Privatne snimke baze i medija — razvojna funkcionalnost v2.0.2

Ne zamjenjuju potpunu hosting kopiju ni dokaz uspješnog povrata. Najprije zaustavite javni promet, cron, redove poslova, integracije i sve procese koji mijenjaju bazu ili medije. Izradite neovisnu sigurnosnu kopiju cijelog hostinga. Od administratora hostinga zatražite zasebnu mapu **izvan svih javno dostupnih korijena i aliasa**, s dozvolama 0700, u vlasništvu računa koji izvršava PHP. Ne koristite mapu nadogradnje niti mapu medija. Naredbe pokrećite s istim korisnikom kao PHP, ne kao root. JAVNI_KORIJEN je stvarni korijen domene, čak i za instalaciju u poddirektoriju. Primjeri (zamijenite putanje svojim stvarnim vrijednostima):

```sh
php brendy-update.php backup-create /home/USER/private-backups /home/USER/public_html --maintenance
php brendy-update.php backup-verify /home/USER/private-backups /home/USER/public_html ID
php brendy-update.php backup-stage-media /home/USER/private-backups /home/USER/public_html ID
```

ID je točna oznaka dobivena pri izradi. PHP naredbe provjeravaju privatnost mape i odbijaju simboličke poveznice u medijima. Izrada zahtijeva postojeću pojedinačnu instalaciju, dostupnu stvarnu lokalnu medijsku mapu i mysqli vezu. Obuhvaća najviše 10.000 datoteka medija (2 GiB) te do 1.000 InnoDB tablica s konfiguriranim prefiksom (2 GiB JSONL zapisa; pojedinačni JSON redak najviše 16 MiB). Ostali mehanizmi pohrane i pogledi s tim prefiksom nisu podržani. Izvoz zapisuje CREATE TABLE i redove kao base64 ili null, uz zabilježeni charset veze, ne SQL skriptu za povrat. Ne obuhvaća rutine, događaje, okidače, druge baze/tablice, vanjske medije, konfiguraciju, teme ili dodatke. Očuvanje svih tipova podataka u stvarnoj bazi nije verificirano. Prazne podmape medija se ne kopiraju. Za cijelu snimku potrebna je dodatna slobodna pohrana; provjerite kvote hostinga. Nema automatskog brisanja starih ili nedovršenih snimki; `.pending-*` označava nedovršenu privatnu operaciju, ne valjanu snimku. Ne brišite je prije provjere i izrade neovisne kopije.

U Nadogradnje → Sigurnosne kopije baze i medija, ovlašteni administrator može provjeriti integritet postojeće snimke ako je `BRENDY_BACKUP_DIR` definiran u privatnoj konfiguraciji i instalacija koristi HTTPS. Ako provjera velikih kopija prekoračuje HTTP vrijeme, koristite CLI. SHA-256 i struktura zapisa dokazuju podudarnost s lokalnim manifestom, ne autentičnost ili mogućnost povrata. Snimke sadrže povjerljive podatke, osobne podatke, hashove lozinki i potencijalno tajne dodataka: čuvajte ih šifrirano na neovisnom sigurnom mediju, uz odgovarajuću politiku zadržavanja.

`backup-stage-media` izdvaja verificirane datoteke u **novu privatnu mapu** `restore-...`. Ne prepisuje aktivnu medijsku zbirku i ne izvršava SQL. Povrat baze, atomska zamjena aktivnog sustava, oporavak nakon pada cijelog hostinga i provjera stvarne MariaDB instalacije ostaju otvoreni. Nemojte koristiti ovu razvojnu funkciju kao jedinu sigurnosnu kopiju.

## Šifrirane snimke — v2.0.2 (razvojno)

Potreban je PHP CLI sa Sodium ekstenzijom. U zasebnoj privatnoj mapi izvan svih javnih korijena, aliasa i mape kopija stvorite jedinstveni 32-bajtni binarni ključ (ne prepisujte postojeći ključ). Primjer za POSIX hosting:

```sh
umask 077
php -r '$f=fopen($argv[1], "xb"); if (!$f || fwrite($f, random_bytes(32)) !== 32) exit(1); fclose($f);' /home/USER/private-keys/backup.key
php brendy-update.php backup-seal /home/USER/private-backups /home/USER/public_html ID /home/USER/private-keys/backup.key
php brendy-update.php backup-verify-sealed /home/USER/private-backups /home/USER/public_html ID /home/USER/private-keys/backup.key
php brendy-update.php backup-unseal /home/USER/private-backups /home/USER/public_html ID /home/USER/private-keys/backup.key
```

Mapa ključeva mora prethodno postojati s dozvolama 0700, ključ s 0600. Čuvajte neovisnu sigurnosnu kopiju ključa odvojeno od šifrirane snimke: gubitak ključa znači gubitak mogućnosti dešifriranja. Ne unosite ključ u preglednik, konfiguraciju javne stranice, zapisnike ili distribuciju. Za novi ključ koristite novu datoteku; automatska rotacija nije implementirana.

`backup-seal` stvara novu `sealed-ID.bcs` datoteku pomoću Sodium secretstream XChaCha20-Poly1305, s autentikacijom identiteta snimke i provjerom SHA-256 sadržaja prije objave. Izvorna nešifrirana snimka ostaje sačuvana: ova operacija sama ne uklanja plaintext iz pohrane. `backup-verify-sealed` autentificira tok i hashove bez zapisivanja dešifriranog sadržaja na disk. `backup-unseal` objavljuje isključivo novu privatnu mapu `unsealed-...`, nakon pune provjere manifesta i strukture zapisa baze. Aktivna baza i mediji nisu izmijenjeni. Oštećeni tok, pogrešan ključ, višak ili nedostatak bajtova i nepodržane putanje odbijaju se. Privremene mape ne predstavljaju potvrđenu kopiju; pad procesa ili diska može ostaviti privatni `.pending-*` sadržaj. Brisanje privremenih datoteka nije kriptografsko sigurno brisanje. Izdvojene snimke ponovno sadrže plaintext; zaštitite ih kao izvornu bazu. Format ne obuhvaća automatsku rotaciju, obnovu ključa, atomski povrat aktivne baze ili medija, potpunu instalaciju ili dokaz oporavka hostinga. Ne upotrebljavajte razvojnu funkciju kao jedinu kopiju.

## Izravna šifrirana snimka — v2.0.2 (razvojno)

Za nove kopije preporučuje se `backup-create-sealed` umjesto izrade obične snimke i njezina naknadnog šifriranja. Zaustavite javni promet, raspoređene zadatke i druge pisce baze/medija na hostingu; oznaka `--maintenance` samo potvrđuje taj preduvjet i sama ne zaustavlja procese. Pripremite zasebnu privatnu mapu kopija i mapu ključeva (0700), obje izvan javnog korijena. Potrebni su PHP CLI, Sodium, mysqli, InnoDB i datotečni sustav koji podržava tvrde poveznice. Primjeri (zamijenite putanje svojim apsolutnim putanjama):

```sh
php brendy-update.php backup-key-create /private/backups /web/root /private/keys/key-2026
php brendy-update.php backup-create-sealed /private/backups /web/root --maintenance /private/keys/key-2026
php brendy-update.php backup-verify-sealed /private/backups /web/root ID /private/keys/key-2026
php brendy-update.php backup-unseal /private/backups /web/root ID /private/keys/key-2026
```

Nova operacija ne piše običnu snimku na disk. Logički zapis baze privremeno se šifrira zasebnim nasumičnim ključem u memoriji, zatim se ponovno autentificira i zapisuje u kompatibilan BCMS-SEAL1 format s medijima. Potreban je dodatni diskovni prostor za šifrirani privremeni zapis i završnu kopiju. Mediji se čitaju više puta radi provjere izmjena; to nije atomska snimka baze i medija, pa je održavanje obvezno. Nakon prekida procesa mogu ostati privatne nedovršene šifrirane datoteke `.pending-db-*` i `.pending-seal-*`; nisu dovršene kopije. Prethodne obične kopije ostaju nepromijenjene.

Za novi ključ odaberite novi naziv; postojeći se nikada ne prepisuje. Sačuvajte neovisnu sigurnu kopiju svakog ključa i zabilježite kojim je ključem nastala pojedina kopija. Nema automatske rotacije ili ponovnog šifriranja starih kopija, ni oporavka izgubljenog ključa. `backup-unseal` i dalje stvara novu **nešifriranu** privatnu izdvojenu snimku; ne upisuje aktivnu bazu niti zamjenjuje medije. Ne smatrajte ovo potvrdom produkcijskog oporavka.

## v2.0.2 — Brendy dodaci i javni identitet

Brendy:Starter ostaje jedina zadana tema. U izborniku Dodaci aktivirajte željene isporučene module: Brendy:FAQ, Brendy:Kontakt, Brendy:Radno vrijeme, Brendy:Obavijesti, Brendy:Vrijeme čitanja i Brendy:Karta stranice. Nisu automatski aktivirani; ne stvaraju račune, ne šalju podatke vanjskim servisima i ne mijenjaju postojeći sadržaj. Katalog prikazuje primjere uporabe. U vizualnom studiju podržane objavljene stranice nude izbor aktivnih dodataka, uređivanje kratkog koda te spremanje kroz postojeći model dokumenta. Prikaz dodatka nastaje na javnoj stranici nakon spremanja; u uređivaču se prikazuje polje konfiguracije. Deaktiviranjem dodatka spremljeni element ostaje u modelu, ali se ne prikazuje njegov sadržaj dok se dodatak ponovno ne aktivira.

Isporučeni moduli ne isključuju native način rada, SEO ili neutralnu kartu weba. Neovisni dodaci, blokovski sadržaj i napredni kompatibilni zasloni mogu i dalje zahtijevati resurse i identifikatore jezgre. Brendy:Starter koristi vlastiti obrazac za zaštićeni sadržaj i neutralni identifikator dodatnog CSS-a. GPL i autorske obavijesti ostaju sačuvane. Ova distribucija nije produkcijski update niti potvrda potpune tehničke neprepoznatljivosti.

## v2.0.2 — vizualna konfiguracija dodataka
U vizualnom studiju izaberite aktivirani Brendy dodatak, popunite hrvatska polja i kliknite **Primijeni postavke**, zatim **Spremi stranicu**. Poništi/Ponovi djeluju na primijenjene postavke. Vrijeme čitanja nema ručne postavke. Napredno uređivanje kratkog koda ostaje dostupno; postojeća sintaksa izvan podržanog vizualnog formata ne prepisuje se automatski. Napredne vrijednosti koje sadrže uglate zagrade, obje vrste navodnika ili posebne kontrolne znakove nisu podržane u vizualnim poljima. Nemojte napustiti polja prije primjene. Uređivanje standardnih kategorija i oznaka preko uobičajenih poveznica otvara Brendy radni prostor na čistoj Brendy:Starter instalaciji; napredni i prilagođeni tipovi zadržavaju kompatibilni put.

## Spremanje postavki dodataka
Valjane vizualne izmjene Brendy dodataka uključuju se u spremanje stranice bez zasebnog klika na Primijeni postavke. Ako unos nije valjan, spremanje je zaustavljeno i unos ostaje vidljiv. Ako ste mijenjali i kratki kod i vizualna polja, odaberite koji skup izmjena želite odbaciti. Napredni kod podliježe serverskoj validaciji.

## Uvezene teme i dodaci te lokalni oporavak
U izborniku Teme ili Dodaci učitajte pouzdan ZIP. Kada je aktivna druga tema ili dodatak izvan šest uključenih Brendy dodataka, pojavljuje se poveznica **Kompatibilni radni prostor**. Tamo su izvorni izbornici, stupci, uređivači i postavke integracija; za sadržaj se koristi kompatibilni uređivač. Brendy radni prostori ostaju dostupni. Nemojte koristiti nepouzdane pakete; kompatibilnost proizvoljnog paketa nije zajamčena. Pravila bez javne registracije, obične prijave i komentara ostaju aktivna. Kompatibilni prikaz i resursi mogu sadržavati identifikatore izvorne jezgre. Na čistoj Brendy:Starter instalaciji ostaje izvorni Brendy način rada.
U vizualnom uređivaču možete izričito uključiti Lokalni oporavak samo na pouzdanom osobnom uređaju. Kopija sadržaja (do 2 MiB) nije šifrirana i ostaje u pohrani preglednika dok je ne uklonite ili uspješno spremite odgovarajući sadržaj. Revizija i opseg stranice provjeravaju se prije povrata. Kopiju druge revizije možete izvesti, ali ne automatski vratiti. Oporavak ne obuhvaća sve globalne postavke ni datoteke medija. Nije zamjena za serversku sigurnosnu kopiju.

## Brendy:Shop i kompatibilni paketi

Brendy:Shop je opcionalni radni prostor za službeni WooCommerce paket, koji nije uključen u ovu razvojnu distribuciju. U radnom prostoru **Dodaci** učitajte provjereni ZIP kompatibilne verzije. Ako paket premašuje ograničenja ZIP obrasca ili hostinga, koristite podržano napredno učitavanje uz ovlaštenje hostinga. Otvorite **Brendy:Shop**, potvrdite radnju i uključite mehanizam trgovine. Dovršite njegovu konfiguraciju proizvoda, košarice, naplate, poreza, dostave i pravnih dokumenata na testnoj instalaciji prije objave. Brendy:Starter uključuje deklaraciju podrške i predložak proizvoda/trgovine s vlastitim zaglavljem i podnožjem; kompatibilnost nije potvrđena na stvarnom WooCommerce paketu.

Dosadašnje pravilo prijave isključivo administratorima ostaje na snazi. Za sada konfigurirajte kupnju bez računa, bez prijave pri naplati i bez stvaranja računa tijekom ili nakon naplate. Neadministratorski upravitelji trgovine i računi kupaca nisu podržani u ovom načinu rada. Obrazac ne mijenja automatski postavke trgovine. Ugrađena provjera osnovnih postavki nije potvrda uspješne naplate. Prije isključivanja dovršite narudžbe, provjerite platne integracije i izradite kopiju. Isključivanje deaktivira paket, ne pokreće njegovu deinstalaciju. Očuvanje svih podataka nakon stvarne deaktivacije/reaktivacije mora se potvrditi na testnoj instalaciji.

Za vanjske klasične ili blokovske teme i dodatke koristite učitavanje ZIP-a i kompatibilni radni prostor koji čuva njihove izbornike, postavke i API-je. Uvoz nije dokaz kompatibilnosti. Ne mijenjajte originalne interne identifikatore, autorska prava i potrebne resurse proizvođača. Njihovi javni resursi mogu sadržavati prepoznatljive oznake izvorne jezgre. Lokalni oporavak vizualnog sadržaja uključuje se samo na pouzdanom uređaju; pohrana u pregledniku nije šifrirana i može biti uklonjena brisanjem podataka web-mjesta. Nakon rada na dijeljenom uređaju uklonite lokalnu kopiju.

## Uvezene teme, dodaci i Brendy:Shop — kompatibilnost

Vlastiti ZIP instalirajte u radnom prostoru Teme ili Dodaci. Aktivni vanjski paket, uključujući dodatak koji se obvezno učitava (MU), koristi kompatibilni radni prostor s Brendy zaglavljem, bojama i povratkom u izvorni radni prostor. Standardni popisi instaliranih paketa zadržavaju konfiguracijske i druge poveznice koje dodaci sami registriraju. Javni API koristi `/api/`; stariji klijenti mogu i dalje koristiti `/wp-json/` bez HTTP preusmjeravanja ili promjene metode. Oba ulaza koriste iste provjere dozvola. Ne mijenjaju se tekstualne domene vanjskih paketa, njihove klase, API protokoli ili obvezne licencne obavijesti. Stoga vanjski paket može prikazati svoj izvorni naziv ili identifikator jezgre.

U radnom prostoru Brendy:Shop, nakon instalacije i aktivacije kompatibilnog WooCommerce paketa, provjerite jesu li katalog, košarica i naplata povezani s različitim objavljenim nezaštićenim stranicama. Ta provjera nije test narudžbe ili plaćanja. Kupnja bez računa ostaje obvezna prema postojećoj politici prijave samo administratorima; javni komentari/recenzije, registracija običnih korisnika, javni katalozi paketa i XML-RPC ostaju ograničeni. Ne očekujte potpunu funkcionalnost paketa koji zahtijevaju te mogućnosti bez zasebne odobrene promjene politike. Ne aktivirajte proizvoljan nepouzdan PHP paket.

## v2.0.2 — kompatibilni adapteri teme i pregled trgovine (razvojno)

- Brendy:Starter zadržava neutralan prikaz na čistoj instalaciji. Kada su prisutni vanjski dodaci, MU dodaci ili prepoznati drop-in moduli, omogućava standardne klase tijela dokumenta, identifikatore navigacije i kompletan lanac filtara sadržaja.
- Brendy:Shop nudi ograničen pregled proizvoda i zaliha (20 po stranici), uz provjeru ovlasti i kodiranje izlaza. Ne mijenja zalihe ni narudžbe. Za uređivanje koristi kompatibilni zaslon trgovine.
- Dodani izolirani testovi adaptera i ugovora trgovine. WooCommerce nije uključen, stvarna baza i integracije nisu potvrđene. Kompatibilni način može izložiti identifikatore jezgre; licencne obavijesti i podaci ostaju sačuvani.

### Brendy:Starter — standardni predlošci i child teme (v2.0.2, razvojno)

Brendy:Starter koristi standardne `get_header()` i `get_footer()` mehanizme, s vlastitim `header.php` i `footer.php`. Child tema s `Template: brendy-starter` može naslijediti ili zamijeniti te predloške. U prikazu trgovine podržani su i `header-shop.php` i `footer-shop.php`. Roditeljski CSS učitava se prije CSS-a child teme. Službeni API-ji jezgre i hookovi `wp_head`, `wp_body_open`, `wp_footer` ostaju dostupni. Nije potrebno mijenjati postojeće podatke ili URL-ove. Vanjska tema može imati vlastite identifikatore; ne uklanjaju se neselektivno.

## Povrat zapisa baze u zasebno odredište — v2.0.2 (razvojno)

Naredba `backup-restore-db` vraća retke obične snimke (`snapshot-...`) transakcijski u zasebnu, unaprijed pripremljenu praznu bazu na istom poslužitelju. Koristi postojeće konfiguracijske podatke za povezivanje, ali zasebnu mysqli vezu; ne upisujte lozinke u argumente naredbe. Pripremite identičnu InnoDB shemu (uključujući AUTO_INCREMENT metapodatke), isti prefiks i kodiranje, te odredišnom korisniku omogućite potpunu vidljivost sheme, okidača i potrebne dozvole. Ne smije biti drugih pisaca ni DDL operacija. Aktivna baza, neprazne ili neodgovarajuće tablice, okidači, strani ključevi i generirani stupci nisu podržani kao odredište.

```sh
php brendy-update.php backup-restore-db /private/backups /web/root ID odvojena_baza brendy_ --maintenance
```

Oznaka održavanja samo potvrđuje da ste sami zaustavili druge procese; ne uključuje automatsko održavanje. Naredba ne izvršava SQL shemu iz kopije, ne briše postojeće podatke, ne mijenja konfiguraciju instalacije niti automatski prebacuje promet na odredište. Izdvojite medije zasebno i neovisno provjerite oporavljenu instalaciju prije promjene konfiguracije. Izravan uvoz šifriranih snimki i potpuno automatsko prebacivanje instalacije nisu obuhvaćeni.
