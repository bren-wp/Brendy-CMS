# Brendy:CMS — trajna razvojna pravila

Trenutna verzija 2.0.2 je razvojna. Svaki završeni i verificirani ciklus zahtijeva novu SemVer verziju i stvarno GitHub izdanje. Nastaviti iz posljednje konsolidirane distribucije, bez prepisivanja korisničkih podataka. Primarni jezik je hrvatski. Izvorni Brendy:CMS by Brendigo identitet 1:1, Powered by Brendigo, https://brendigo.com.

## OBVEZNO PRAVILO — isključivo prezentacijski white-label razvoj

**Ovo je najviši trajni kriterij opsega razvoja. Primjenjuje se na svaki commit, pull request, automatiziranog agenta i izdanje. U slučaju sukoba s ranijim zahtjevom za native zamjenom ili novom funkcionalnošću, ovo pravilo ima prednost.**

Brendy:CMS je originalno brendirano korisničko sučelje nad kompatibilnom WordPress jezgrom, a ne neovisna zamjena njezinih funkcionalnih mehanizama.

### Dopuštene izmjene

- Originalni Brendy:CMS by Brendigo brending: logotip, favicon, naziv, ikone, tipografija, paleta boja, Powered by Brendigo i službena poveznica https://brendigo.com.
- Poboljšanje dizajna, čitljivosti, pristupačnosti i mobilnog prikaza svih postojećih administracijskih zaslona, stranica, podstranica, izbornika, kartica, tablica, obrazaca, dijaloga i obavijesti.
- Bolji raspored, grupiranje, hijerarhija i navigacija postojećih opcija; preimenovanje prezentacijskih oznaka, hrvatska lokalizacija korisničkog sučelja i vizualno usklađivanje postojećih postupaka.
- Originalni dizajn isporučene zadane teme Brendy:Starter, uključujući izgled zaglavlja, podnožja, predložaka, stranica i podstranica. Očuvati standardne ugovore teme, template hierarchy, hookove i podršku za blokove. Ne mijenjati korisnikovu aktivnu vanjsku temu niti njezine datoteke.
- Uklanjanje nepotrebnih **vizualnih** elemenata, stock promotivnih poveznica, vijesti, događanja i javnog kataloga iz standardne navigacije. Funkcionalne, sigurnosne, pravne i kompatibilne opcije ostaju dostupne; po potrebi ih grupirati u napredni prikaz. Ne uklanjati tehničke API-je kataloga, nadogradnji ili ovisnosti koje koriste integracije.
- Isključivo potrebne prezentacijske prilagodbe PHP predložaka, CSS-a, JavaScripta i lokalizacije, uz očuvanje izvornog izvršavanja funkcionalnih radnji. Dopušteni su testovi, dokumentacija i ažuriranje manifesta integriteta koji prate dopuštene izmjene.

### Zabranjene izmjene bez izričitog novog odobrenja vlasnika

- Zamjena, prepisivanje ili fork funkcionalnih mehanizama jezgre radi brendiranja; uvođenje novih alternativnih instalacijskih, autentikacijskih, podatkovnih, uređivačkih, paketnih, sinkronizacijskih, update ili rollback mehanizama. Postojeće funkcionalne mehanizme ne uklanjati.
- Mijenjanje javnih ili internih WordPress ugovora, naziva funkcija, klasa, hookova, REST ruta, XML-RPC metoda, AJAX akcija, nonceova, ovlasti, identifikatora, tablica baze, formata pohrane, strukture datoteka ili selektora potrebnih integracijama.
- Mijenjanje poslovne logike, sigurnosnih ograničenja, registracije, autentikacije, dozvola, obrade podataka, ažuriranja i standardnih postupaka tema/dodataka samo radi drugačijeg izgleda.
- Izmjena izvornog koda vanjskih tema i dodataka, njihovih postavki, vlastitih zaslona ili korisničkih podataka. Prezentacijski okvir administracije smije se vizualno uskladiti, ali ne smije narušiti njihov sadržaj, kontrole ili izvršavanje.
- Uklanjanje funkcionalne opcije samo zato što je nepotrebna u čistoj instalaciji. Prije skrivanja provjeriti ovisnosti, ovlasti, pristupačnost i mogućnost korištenja s vanjskim temama/dodacima. Kod nejasne namjene opciju zadržati.
- Skrivanje licencnih napomena, autorskih prava, sigurnosnih upozorenja, grešaka, oporavka ili tehnički potrebne atribucije. Ne tvrditi da tehničko podrijetlo sustava nije moguće detektirati.

### Obvezna kontrola prije svakog commita i spajanja

1. Provjeriti da svaka izmijenjena datoteka i svaka promjena pripada dopuštenom opsegu. Posebno provjeriti da prezentacijska izmjena ne mijenja izvršavanje postojećih radnji.
2. Usporediti ponašanje prije i poslije izmjene: ovlasti, nonce, podaci, standardni obrasci, akcije, hookovi, REST/API i učitavanje resursa.
3. Testirati čistu instalaciju te originalne ZIP pakete klasičnih, blokovskih i child tema, dodatke s vlastitim administracijskim zaslonima i WooCommerce. Ostale kompatibilnosti navoditi samo uz stvarnu provjeru.
4. Testirati raspored svih izmijenjenih zaslona na desktopu, tabletu i mobitelu te tipkovnicu, fokus i pristupačnost.
5. U opisu PR-a navesti promjene dizajna, skrivene elemente, očuvane funkcionalnosti, dokaze testiranja i preostala ograničenja. Ne spajati promjenu koja izlazi iz ovog opsega; ranije nezavršene funkcionalne izmjene u otvorenom PR-u zasebno pregledati prije spajanja.
6. CI mora uspješno završiti na aktualnom head commitu. Svih 27 trajna produkcijska kriterija ostaju obvezne provjere, ali nisu dopuštenje za funkcionalni redizajn jezgre. Kriteriji s nazivom Native ili Complete ostvaruju se očuvanjem standardnih mehanizama i njihovim prezentacijskim usklađivanjem. Ako kriterij zahtijeva funkcionalnu izmjenu izvan dopuštenog opsega, evidentirati blokadu i ne implementirati bez posebnog odobrenja.

## Arhitektura i kompatibilnost

Zadržati izvornu WordPress jezgru i njezine javne PHP API-je, hookove, REST ugovore, shemu baze, predloške, učitavanje resursa, sigurnosne nadogradnje i GPL/autorske obavijesti. Brendy:Starter mora biti stvarna kompatibilna tema; šest Brendy dodataka moraju biti stvarni kompatibilni dodaci. Uvoz klasičnih, blokovskih i child tema te vlastitih i vanjskih ZIP dodataka bez prepravljanja izvornog koda. Brendy:Shop je opcionalna integracija WooCommerce mehanizma; deaktivacija ne smije brisati podatke. Očuvati sigurnosne kontrole, a sukobe s kompatibilnošću jasno dokumentirati. Ne jamčiti univerzalnu kompatibilnost niti tehničku neprepoznatljivost bez dokaza. Ne skrivati obvezne licencne obavijesti.

## Apsolutni aktivni razvojni prioritet — funkcionalna kompatibilnost i originalni Brendy dizajn

Funkcionalna kompatibilnost s WordPress temama i dodacima ima prednost nad uklanjanjem svakog vizualnog ili tehničkog traga WordPressa. Zadržati originalni Brendy identitet i poboljšavati dizajn svih zaslona bez uklanjanja standardnih funkcija, kontekstualne pomoći, opcija, ovisnosti ili radnih tokova samo radi brendiranja. Dopušteni su prepoznatljivi standardni elementi i izvorni nazivi gdje olakšavaju kompatibilnost, razumijevanje ili održavanje. Ne zamjenjivati jezgru vlastitom imitacijom niti uvoditi nestandardne zahtjeve za razvoj tema/dodataka.

- Originalni Brendy:CMS by Brendigo dizajn na instalaciji, prijavi, oporavku lozinke, svim administracijskim zaslonima, navigaciji, izbornicima, kategorijama, postavkama, dijalozima, obavijestima, alatima, sistemskoj e-pošti i javnoj zadanoj temi.
- Uklanjati samo nepotrebne vizualne identifikatore platforme iz korisničkog sučelja, bez novih izmjena tehničkih URL-ova, HTTP zaglavlja, discovery mehanizama i API-ja radi brendiranja. Ne mijenjati korisnički sadržaj, API ugovore, CSS/JS selektore o kojima ovise integracije, sigurnosne kontrole, licencne obavijesti ili autorska prava.
- Izvorni WP hookovi, predlošci, REST rute, autentikacija, standardi razvoja, struktura direktorija i baza ostaju dostupni gdje su tehnički potrebni. Uvezene klasične, blokovske i child teme te dodaci instaliraju se iz originalnog ZIP-a, bez prerade. Njihovi vlastiti izbornici, postavke, ovisnosti i ažuriranja moraju biti funkcionalni.
- Brendy:Starter i šest Brendy dodataka moraju biti standardna kompatibilna tema i dodaci. Brendy:Shop ostaje opcionalna kompatibilna integracija, ne zamjena jezgre trgovine.
- Za svaku izmjenu brendiranja testirati čistu instalaciju i instalaciju s vanjskom temom/dodatkom. Testirati javni izvor, stvarno učitavanje resursa, autorizaciju i funkcionalne tokove. Kada se brendiranje i kompatibilnost sukobe, očuvati sigurnost, podatke i funkcionalnost te dokumentirati preostali identifikator. Ne proglašavati nemogućnost tehničke detekcije ili univerzalnu kompatibilnost bez dokaza.
- Svih 27 trajna kriterija ostaje obvezno; razvojna izdanja označiti kao pre-release dok cijeli skup nije verificiran. Ne otvarati paralelni razvojni PR; nakon zatvaranja prethodnog otvoriti jedan novi PR iz aktualne grane main.

## Brendy administracija bez izvornog kataloga i promotivnih obavijesti

- Ne vraćati javni WordPress katalog/trgovinu tema i dodataka, vijesti, događanja ni promotivne obavijesti. Korisničko upravljanje paketima ostaje Brendy, s instalacijom originalnih kompatibilnih ZIP paketa.
- Brendy obavijesti i centar nadogradnji moraju razlikovati stvarnu dostupnost izvorne nadogradnje od potpisanog izdanja Brendy:CMS. Ne skrivati kritična sigurnosna upozorenja, greške, oporavak ni obavijesti vanjskih dodataka potrebne za rad.
- Zadržati provjeru nadogradnji, kompatibilnosti i ovisnosti dodataka i tema te obvezne licencne obavijesti. Ne onemogućavati tehničke API-je samo radi skrivanja identiteta.

## Standardna funkcionalna kompatibilnost

Brendy:CMS mora raditi nakon instalacije bez posebnih razvojnih adaptera za standardne WordPress teme i dodatke. White-label identitet ne smije ograničavati standardne korisničke uloge, autentifikaciju, provjere ovlasti ni javne razvojne API-je. Administratorske funkcije i dalje zahtijevaju odgovarajuće ovlasti. Postojeće račune i podatke ne mijenjati pri usklađivanju. Preostala funkcionalna ograničenja registracije, komentara, XML-RPC i trgovine dokumentirati i testirati. Ispravke izvan prezentacijskog opsega zahtijevaju posebno odobrenje vlasnika.

## 27 trajnih produkcijskih kriterija

1. Complete Original Brendy:CMS by Brendigo Branding
2. Compatibility-First White-Label Branding (originalni Brendy identitet; dopušteni potrebni WordPress elementi i atribucija)
3. Complete Public Identity Remediation
4. Complete Native Installation Architecture
5. Complete Native Authentication Architecture
6. Complete Native Administration Replacement
7. Complete Universal Visual Full Site Builder
8. Complete Native Theme Lifecycle
9. Complete Native Plugin Lifecycle
10. Complete Native Media Lifecycle
11. Complete Native General & Advanced Settings
12. Complete Croatian Localization
13. Complete Responsive UI/UX Acceptance
14. Complete SEO & AI Search Optimization
15. Full Security & Backdoor Remediation
16. Full Dead Code Remediation
17. Full Semantic Clone Remediation
18. Full Dependency & Supply Chain Acceptance
19. Complete Performance Optimization
20. Complete Secure Update & Recovery Engine
21. Zero User Data Loss
22. Real Database & Authentication Acceptance
23. Verified Shared Hosting Acceptance
24. Verified Stable Production Release
25. Verified Official WordPress Core Integrity
26. Mandatory Verified GitHub Release After Every Development Cycle
27. Permanent Compatibility Regression Prevention

## Verifikacija

Obvezno stvarno testirati novu instalaciju, autentikaciju, MariaDB/MySQL, Apache, PHP, uvoz i aktivaciju tema i dodataka, Brendy:Shop, vizualni editor, backup/restore, sigurnost, javni HTML/CSS/JS/API i distribucijski integritet. Trajno sačuvati kompatibilne operacije i standardne funkcionalne mehanizme; native označava originalni izgled i raspored, ne zamjenu izvršavanja. Ne uklanjati sigurnosne kontrole, ne simulirati prolaz testova, ne objavljivati stabilno izdanje uz otvorene kriterije. Razvoj kroz jedan aktivni razvojni PR nakon početnog uvoza; CI mora potvrditi aktualni head. Ne uvoditi automatske dependency PR-ove. README za korisnike mora sadržavati samo stvarne funkcionalnosti i stvarne snimke zaslona na hrvatskom.

## Obvezni integritet službene jezgre i izdavanje

Odobrenje vlasnika: vratiti svaku funkcionalnu i prezentacijsku izmjenu izvorne WordPress jezgre na službene bajtove iste verzije i lokalizacije; Brendy identitet premjestiti u standardni MU-plugin, hookove, filtere, CSS/JS i lokalizaciju. Ovo pravilo ima prednost nad ranijim dopuštenjem uređivanja PHP predložaka jezgre. Ne mijenjati WordPress verziju radi brendiranja. Ne mijenjati podatke, sigurnosne kontrole, licencne obavijesti ni standardne ugovore. Provjeriti stvarne multisite, signup, aktivacijske i update tokove, uključujući serverska pravila. Interni manifest nije dokaz službenog integriteta; CI mora usporediti izvornu jezgru s neovisno pribavljenom službenom distribucijom iste verzije i lokalizacije, bez iznimki za Brendy izmjene jezgre. Brendy overlay ne smije proizvoljno prepisivati jezgru.

Nakon uspješnog latest-head CI i ponovne provjere main, svaki završeni razvojni ciklus mora objaviti novo stvarno GitHub izdanje (pre-release dok svih 27 kriterija nije dokazano; stabilno samo nakon potpune verifikacije). Uskladiti Brendy SemVer oznake, CHANGELOG, release notes, instalacijski ZIP bez razvojnih/QA/testnih datoteka, SHA-256, CRC i sadržaj paketa; verificirati dostupnost priloga i ne prepisivati postojeće tagove ili izdanja. Ograničiti contents: write na release job. Sigurnosni, distribucijski ili funkcionalni pad blokira objavu. Prvo razmotriti verificirano v2.0.2 razvojno izdanje, a sljedeći ciklus cilja v2.0.3. Za svaki ciklus zabilježiti commit SHA, PR, CI, integritet jezgre, stvarnu kompatibilnost tema/dodataka, status svih 27 kriterija i stvarne poveznice izdanja; ne tvrditi da je neprovjereno dovršeno.


## Najviši trajni zahtjev vlasnika — originalni Brendy dizajn, neizmijenjeni funkcionalni mehanizmi

Ovaj odjeljak dopunjuje i razrješava ranija ograničenja opsega. Svih 27 kriterija ostaje obvezno. Primarni razvoj je isključivo originalni prezentacijski redizajn i kompatibilna distribucijska integracija, ne funkcionalna račva WordPressa.

- Zadržati službenu jezgru, fizičke nazive wp-admin/wp-includes/wp-content, standardne API-je, hookove, selektore, podatkovne formate, sigurnost, nadogradnje i ugovore tema/dodataka. Ne preimenovati interne wp_* identifikatore. Brendirane javne URL alias-e (/admin/, /login/, /cms-assets/) održavati samo ako rade i izvorni endpointi, poddirektoriji, multisite, POST, AJAX, REST, webhookovi i povratni URL-ovi bez regresije. U slučaju sukoba kompatibilnost ima prednost.
- Brendy:CMS by Brendigo, Powered by Brendigo, https://brendigo.com i hrvatski kao primarni jezik. Centralizirani design system mora obuhvatiti svaku stranicu, ekran, opciju, gumb, obrazac, dijalog, navigaciju, tablicu, obavijest, instalaciju, autentikaciju, editor i Brendy:Starter. Ne skrivati funkcionalne kontrole, sigurnosne obavijesti ili licencne/autorske napomene. Vizualni WordPress branding, nepotrebne promotivne poveznice i nepotrebne identifikatore u javnom HTML-u ukloniti samo gdje ne narušavaju rad; ne jamčiti tehničku neprepoznatljivost niti mijenjati izvorni kod vanjskih komponenti radi skrivanja identiteta.
- Brendy:Starter ostaje jedina zadana tema. Prema novoj uputi vlasnika, Sibeling nije dio obvezne distribucije ni CI ovisnost: ne preuzimati privatni repozitorij, ne zahtijevati PAT ili dodatne GitHub Actions secrets. Zadržati standardnu ručnu ZIP instalaciju tema, uključujući Sibeling ako korisnik posjeduje paket. Izvorni Sibeling test ostaje zasebna lokalna opcija s verificiranim ZIP-om, nije uvjet za Brendy izdanje. Obvezno testirati neaktivnu instalaciju, aktivaciju, deaktivaciju, child/block/classic teme, prebacivanje, postojeće podatke i nadogradnje. Ne brisati instalirane korisničke teme ili podatke.
- Brendy:Shop mora biti opcionalna korisnički integrirana značajka s provjerenom najnovijom kompatibilnom stabilnom verzijom izvornog WooCommercea, koji tehnički ostaje standardni plugin sa standardnim slugom, hookovima i životnim ciklusom. Korisnički se može prikazati kao modul trgovine s ovlaštenim uključivanjem/isključivanjem i vođenim postavljanjem; ne prepisivati mehanizam, ne aktivirati bez pristanka, ne brisati narudžbe, postavke ili sadržaj pri deaktivaciji. Testirati HPOS, košaricu, checkout, poreze, zalihe, narudžbe, povrate, kupce i stvarne integracije u testnom okruženju. Dopušteno je brendirati Brendy okvir i vlastite predloške, ne prepravljati distribuirani WooCommerce kod.
- Pregledati postojeće WooCommerce, Classic Editor, LiteSpeed Cache i Contact Form 7 ZIP-ove te dostupnost Gutenberg paketa. Core block editor ostaje zadani; ostali paketi samo ako imaju dokazan smisao i kompatibilnost. Ne aktivirati neobvezne dodatke unaprijed. Osigurati pouzdano podrijetlo, verzije, SHA-256, licence, standardno ažuriranje i stvarne testove. Ukloniti nepotrebne binarne arhive iz aktualnog izvornog stabla tek nakon migracije svih potrebnih ovisnosti; ne prepisivati Git povijest niti brisati korisničke podatke ili postojeća izdanja.
- Dopuštena je migracija instalacijskih datoteka iz cms/ u korijen repozitorija uz očuvanje izvornog rasporeda i ažuriranje svih CI, QA, staging, build, manifest i dokumentacijskih putanja. Instalacijski ZIP mora biti spreman za raspakiravanje u web root i sadržavati samo potrebnu distribuciju; razvojne datoteke i tajne ne smiju biti javno dostupne. Jednostavna hrvatska instalacija koristi izvorne WordPress mehanizme, bez paralelnog instalacijskog enginea.
- Marketinški README s originalnim logotipom, ikonama i stvarnim aktualnim hrvatskim screenshotovima (ne mockupovima), jasnim uputama, preuzimanjem i licencama; ažurirati svu tehničku i korisničku dokumentaciju. Testirati stvarne originalne pakete tema/dodataka, ne samo fixture ili sintaksu; dokumentirati točne verzije, pokrivene tokove i stvarna ograničenja. Zadržati neovisnu provjeru službene jezgre i sve sigurnosne/QA provjere, bez lažnih zelenih rezultata.
- Svaki završeni verificirani ciklus zahtijeva novo GitHub izdanje s verificiranim instalacijskim ZIP-om, SHA-256, release notes i changelogom; stabilno samo kada je svih 27 kriterija dokazano. Prvo razriješiti aktualnu verziju i neobjavljeni kandidat, zatim povećati SemVer. Jedan aktivni razvojni PR, latest-head CI i post-merge CI. Bez Dependabota/Renovatea.
