# Dnevnik promjena — Brendy:CMS by Brendigo

## Neobjavljeno — cilj v2.0.4

- CI #188 uspješan: potvrđeno točno slanje i pohrana administratorske e-adrese u postavkama web-stranice i računu. Navigacija centra nadogradnji i studija prošla stvarne regresije. Prošireno snimanje na 32 prikaza, uključujući izvornu geometriju 1600 × 1000; neovisna usporedba šest odgovarajućih prikaza bez skaliranja uz eksplicitnu evidenciju svih nepokrivenih referenci. Novi commit tek treba proći CI. README povezuje aktualni stvarni artefakt, trajno umetanje još nije dovršeno.

- CI #187 uspješan na HEAD-u 5b04d706: stvarna instalacija, prikaz administratorske e-adrese, tamni radni prostor i bočna navigacija. Dodana navigacija postojećih odjeljaka centra nadogradnji i vizualnog studija, pojednostavljene korisničke poruke, provjera prazne e-adrese, točnog slanja i pohrane e-adrese na računu i web-stranici. Za snimke se koristi hrvatski browser i neutralni naziv testne stranice. README povezuje aktualne stvarne snimke; neovisna usporedba svih 60 referenci i novi CI tek slijede.

- Tamna paleta izvornog Brendy radnog prostora, instalacije i prijave; brendirani okvir kompatibilne administracije bez prebojivanja vanjskog sadržaja. Spriječeno skupljanje bočne navigacije i preklapanje podnožja. Jasna obvezna e-adresa administratora i dodatne stvarne regresije. Tehničke upute za kopije grupirane u napredni prikaz. Korisnički README pojednostavljen uz poveznicu na stvarne snimke CI #184. Nema izmjena jezgre ni funkcionalnih ugovora. Potrebna je nova staging i neovisna vizualna verifikacija.

- Unified CI #183 za `107c817842c3544b11a0e6c750a3e6b213bb07d9` uspješan: integritet izvora i službene jezgre, lokalni QA, stvarni Apache/MariaDB staging i identičan distribucijski kandidat. Provjerena 24 stvarna PNG prikaza; usporedba s 60 izvornih referenci ostaje otvorena. Kandidat je tada još nosio verziju 2.0.3.
- Usklađene oznake distribucije, MU dodatka, šest Brendy dodataka, Brendy:Starter teme, predmemorije stilova i oba manifesta na v2.0.4. Novi commit zahtijeva novi CI; objava i svih 27 produkcijskih kriterija nisu potvrđeni. Nema izmjena službene jezgre ni podataka.

- Svih 60 originalnih dizajnerskih PNG referenci premješteno u qa/references/brendy-cms (16 modula), uz izvorni manifest i README. Korijenski ZIP uklonjen nakon CRC provjere svih stavki; reference ostaju izvan distribucije. Neovisna provjera izvornog SHA-256 manifesta, neovisna vizualna usporedba još nije izvršena.
- Saniran instalacijski prikaz prema dostavljenim stvarnim snimkama: ograničena veličina Caps Lock SVG ikone, samostalne responzivne kontrole i gumbi, hrvatska stranica odbijenog zahtjeva s lokalnim povratkom na obrazac bez reflektiranja lozinke. Izvorni instalacijski kontroler, validacija i skripte ostaju očuvani. Dodane regresije bez izvornog CSS-a i stvarne staging provjere; CI tek treba verificirati izmjene.

- Dodana neovisna provjera vizualnog inventara: točno 24 očekivane PNG snimke, stvarne dimenzije i dekodiranje, SHA-256, zabrana simboličkih poveznica i dupliciranih JSON ključeva, povezivanje s aktualnim CI commitom i staging dokazom distribucije. Devet zasebnih regresijskih testova; potvrda usporedbe s izvornim referencama nije dopuštena bez stvarne usporedbe. CI tek treba verificirati nove izmjene.

- Dodana opcionalna lokalna i obvezna CI snimka stvarne izolirane instalacije: osam postojećih hrvatskih radnih prostora na tri širine (24 PNG), s provjerom dimenzija i SHA-256 manifestom. Snimke nisu neovisna vizualna usporedba s 60 originalnih referenci. Prijenos CI artefakta ovisi o dostupnoj kvoti; funkcionalni gate ostaje obvezan. README povezuje verificirano v2.0.3 predizdanje.

## v2.0.3-rc.167 — objavljeno 12.12.2026.

- Post-merge CI #167 uspješan; objavljeno razvojno predizdanje s devet verificiranih priloga, 9152 datoteke u FULL ZIP-u, bez potpisanog UPDATE paketa. SHA-256 FULL ZIP: `1955ea1e9fd53424249dee3edcb4eefb9ba6cd278d8f97f044577836add27e04`.

- Usklađena distribucijska verzija 2.0.3, verzije šest izvornih dodataka, Brendy:Starter, MU dodatka, oznake predmemorije stilova i oba manifesta integriteta. Dodana regresija stvarnih verzija komponenti. Ovo nije objavljeno izdanje: potreban je uspješan CI aktualnog commita i post-merge CI. Službena jezgra WordPressa i izvorni WooCommerce ostaju neizmijenjeni.

- Vraćen izravan pristup izvornim administracijskim informacijama o licenci, autorskim zaslugama, privatnosti i izdanju, uz postojeću Brendy navigaciju bez promotivnih stavki. Izvorne izjave na tim zaslonima zadržavaju naziv WordPress. Dodane hrvatske poveznice u podnožju radnog prostora, regresije i stvarne staging provjere. README prikazuje originalni logotip i poveznice na objavljeno razvojno predizdanje v2.0.2-rc.150. Novi CI tek treba potvrditi izmjene.

- Brendy:Shop stanje opcionalnog mehanizma prikazuje eksplicitnu hrvatsku oznaku i originalne dizajnerske tokene. Ispravljen opis nedostajućeg paketa: odnosi se na aktualnu instalaciju, ne na sadržaj svih distribucija. Brendy:Starter poboljšava prikaz dugih naziva proizvoda, obrazaca i vidljivog tipkovničkog fokusa u trgovini, bez promjena WooCommerce koda, akcija ili podataka. Dodane stvarne staging provjere stanja, kompatibilnosti obrazaca i browser regresije na četiri širine. Novi CI tek treba potvrditi izmjene.

- Neovisna distribucijska provjera sada uspoređuje shemu manifesta, stvarni broj i jedinstvenost članova ZIP-a te SHA-256 svakog člana s manifestom. Dodane negativne regresije za netočne metapodatke s ponovno izračunatim kontrolnim sumama. Dodatno se odbijaju duplicirani JSON ključevi, neispravne putanje, simboličke poveznice, kolizije naziva i sukobi datoteka/direktorija; dodane zasebne negativne regresije. Bez izmjena jezgre, vanjskih paketa ili podataka. Verifikacija novog CI-ja tek slijedi.

- Poboljšani kontrast tipkovničkog fokusa u Brendy radnom prostoru, izvorna geometrija checkbox/radio kontrola, mobilne dodirne površine akcija i alatne trake te podrška za prisilne boje. Zadržani izvorni obrasci, akcije i WordPress jezgra. Dodane browser regresije na četiri širine; verifikacija novog CI-ja tek slijedi.

- Dodan zaseban release posao samo nakon uspješnog post-merge CI-ja na aktualnom main HEAD-u: ponovno gradi identičnu distribuciju, priprema hrvatske release notes, instalacijske i nadogradbene upute, CHANGELOG i kontrolne sume svih priloga. Kreira jedinstveni razvojni SemVer tag bez prepisivanja, učitava draft release, ponovno preuzima i bajtno uspoređuje sve priloge prije objave predizdanja. UPDATE i stabilno izdanje nisu omogućeni bez potpune verifikacije. Izvršavanje stvarne objave još nije potvrđeno.

- CI #146: stvarni staging scenariji i Local QA prošli su; GitHub Actions kvota za artefakte blokirala je prijenos. Staging i neovisni finalni build sada razmjenjuju SHA-256 dokaz kompletnog skupa četiriju distribucijskih datoteka, uključujući ZIP, oba kontrolna zapisa i manifest. Staging provjerava isti dokaz prije i nakon testiranja; finalni posao obvezno uspoređuje dokaz, bez dvostrukog pohranjivanja artefakata. Dodane negativne regresije. GitHub Release ostaje zaseban obvezni korak, a novi CI tek treba potvrditi izmjene.

- Kandidat FULL dobiva deterministički distribucijski manifest s verzijom, veličinom, SHA-256 i popisom kontrolnih suma svih članova ZIP-a te standardni `SHA256SUMS.txt` za ZIP i manifest. Postojeći izlazi ne prepisuju se. Dodane regresijske provjere; novi CI tek treba potvrditi promjenu. To nije objava izdanja.

- Uspostavljena neovisna provjera jezgre prema službenom hrvatskom WordPress ZIP-u iste verzije. Interni manifest ostaje zasebna provjera distribucijskog integriteta.
- Vraćeni službeni WordPress 7.2 aktivacijski i registracijski endpointi te uklonjena njihova bezuvjetna Apache blokada.
- Usklađeni QA i ugrađeni manifesti integriteta.
- Dodano generiranje kandidata instalacijskog ZIP-a s verifikacijom sadržaja, CRC-a i SHA-256, uvjetovano svim Unified CI poslovima.
- Proširena trajna pravila na 27 kriterija, uključujući obvezno verificirano GitHub izdanje nakon svakog dovršenog razvojnog ciklusa.

- Premještene instalacijske datoteke u korijen repozitorija uz očuvane Git objekte službene jezgre. Dodana verifikacija izdvojenog instalacijskog sadržaja i zaštita razvojnih mapa.
- Uklonjene redundantne polazne arhive WordPressa i WooCommercea iz aktualnog stabla nakon migracije na neovisno provjerenu službenu jezgru i pinirani WooCommerce ZIP; Git povijest ostaje netaknuta.

- Dodana neovisna usporedba sadržaja zadržanih ZIP paketa Classic Editor, Contact Form 7 i LiteSpeed Cache s verzioniranim službenim distribucijama te stvarna provjera izvornog instalacijskog i aktivacijskog toka (LiteSpeed samo instalacija). CI #132 potvrdio je podudarnost 547 datoteka, stvarni životni ciklus Classic Editora i Contact Form 7 te instalaciju neaktivnog LiteSpeed Cachea.

- Preostale tri polazne ZIP arhive uklonjene su iz aktualnog stabla. CI preuzima službene verzionirane pakete i zahtijeva točan SHA-256 prethodno verificiranih arhiva; promjena bajtova zaustavlja test. Povijest i korisničke instalacije nisu mijenjane.

- CI #134 potvrdio je uklanjanje svih redundantnih korijenskih arhiva, fiksne SHA-256 vrijednosti i instalaciju sva tri službena dodatka.
- Dodana provjera originalnog Sibeling ZIP-a 1.0.68 i neaktivne instalacije kroz nativno upravljanje temama, uz usporedbu instaliranih datoteka, sadržaja baze, usmjeravanja i stanja importera. Automatska aktivacija i uvoz nisu dopušteni u ovom testu; tema još nije dio instalacijskog kandidata.

- CI #137 potvrdio je standardne native classic/child/block teme, originalne opcionalne dodatke i instalacijski kandidat bez privatne Sibeling ovisnosti.
- Dodani stvarni HPOS i djelomični ručni refund testovi s neovisnim čitanjem redaka narudžbe i povrata, iznosa, količine i očuvanih zaliha nakon ponovne aktivacije trgovine. Novi testovi čekaju CI verifikaciju; nema stvarne naplate ni povrata preko vanjskog gatewaya.

- CI #138 potvrdio je HPOS i očuvanje djelomičnog povrata nakon ponovne aktivacije trgovine.
- Poboljšana pristupačnost mobilne Brendy navigacije: fokus aktivne stavke, povrat fokusa tipkom Escape, skrivanje zatvorenog izbornika iz slijeda tipkovnice i reset pri promjeni širine. Zadržani izvorni linkovi, ovlasti i desktop navigacija; dodani stvarni browser regresijski testovi.

- CI #139 potvrdio je mobilnu administracijsku navigaciju, tipkovnički fokus, Escape i prilagodbu širini.
- Poboljšan Brendy:Starter prikaz dugih naziva stranica i ugniježđene navigacije, kontrast fokusa i vidljivost poveznice za preskakanje na sadržaj. Dodane provjere generiranog izbornika na pet širina, bez promjene WordPress hookova ili korisničkih postavki.

- CI #142 potvrdio je responsive Brendy:Starter provjere na svih pet širina i 43 browser provjere.
- Ojačana nativna ZIP validacija: neportabilni znakovi, podaci u direktorijskom zapisu i neusklađen Unix tip zapisa odbijaju se prije instalacije. Dodani stvarni ZIP regresijski testovi i negativna browser provjera; Unicode nazivi i standardni direktoriji ostaju podržani. Novi CI tek treba potvrditi izmjene.

Ovo nije objava izdanja. Potpuna verifikacija službene jezgre, stvarna kompatibilnost tema/dodataka, sigurnosni audit, multisite i oporavak ostaju otvoreni. Kandidat nije produkcijsko izdanje.

## 2.0.2 — postojeća razvojna distribucija

Polazna konsolidirana distribucija projekta; puna produkcijska verifikacija i prvo GitHub izdanje nisu potvrđeni.
