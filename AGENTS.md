# Brendy:CMS — trajna razvojna pravila

Verzija ostaje 2.0.2 do stvarne produkcijske verifikacije. Nastaviti iz posljednje konsolidirane distribucije, bez prepisivanja korisničkih podataka. Primarni jezik je hrvatski. Izvorni Brendy:CMS by Brendigo identitet 1:1, Powered by Brendigo, https://brendigo.com.

## Arhitektura i kompatibilnost

Zadržati izvornu WordPress jezgru i njezine javne PHP API-je, hookove, REST ugovore, shemu baze, predloške, učitavanje resursa, sigurnosne nadogradnje i GPL/autorske obavijesti. Brendy:Starter mora biti stvarna kompatibilna tema; šest Brendy dodataka moraju biti stvarni kompatibilni dodaci. Uvoz klasičnih, blokovskih i child tema te vlastitih i vanjskih ZIP dodataka bez prepravljanja izvornog koda. Brendy:Shop je opcionalna integracija WooCommerce mehanizma; deaktivacija ne smije brisati podatke. Očuvati sigurnosne kontrole, a sukobe s kompatibilnošću jasno dokumentirati. Ne jamčiti univerzalnu kompatibilnost niti tehničku neprepoznatljivost bez dokaza. Ne skrivati obvezne licencne obavijesti.

## Apsolutni aktivni razvojni prioritet — funkcionalna kompatibilnost i originalni Brendy dizajn

Funkcionalna kompatibilnost s WordPress temama i dodacima ima prednost nad uklanjanjem svakog vizualnog ili tehničkog traga WordPressa. Zadržati originalni Brendy identitet i poboljšavati dizajn svih zaslona bez uklanjanja standardnih funkcija, kontekstualne pomoći, opcija, ovisnosti ili radnih tokova samo radi brendiranja. Dopušteni su prepoznatljivi standardni elementi i izvorni nazivi gdje olakšavaju kompatibilnost, razumijevanje ili održavanje. Ne zamjenjivati jezgru vlastitom imitacijom niti uvoditi nestandardne zahtjeve za razvoj tema/dodataka.

- Originalni Brendy:CMS by Brendigo dizajn na instalaciji, prijavi, oporavku lozinke, svim administracijskim zaslonima, navigaciji, izbornicima, kategorijama, postavkama, dijalozima, obavijestima, alatima, sistemskoj e-pošti i javnoj zadanoj temi.
- Uklanjati nepotrebne identifikatore platforme iz javnog HTML-a, CSS-a, JavaScripta, URL-ova, HTTP zaglavlja i discovery metapodataka pomoću usko ograničenih, reverzibilnih kompatibilnih adaptera. Ne mijenjati korisnički sadržaj, API ugovore, CSS/JS selektore o kojima ovise integracije, sigurnosne kontrole, licencne obavijesti ili autorska prava.
- Izvorni WP hookovi, predlošci, REST rute, autentikacija, standardi razvoja, struktura direktorija i baza ostaju dostupni gdje su tehnički potrebni. Uvezene klasične, blokovske i child teme te dodaci instaliraju se iz originalnog ZIP-a, bez prerade. Njihovi vlastiti izbornici, postavke, ovisnosti i ažuriranja moraju biti funkcionalni.
- Brendy:Starter i šest Brendy dodataka moraju biti standardna kompatibilna tema i dodaci. Brendy:Shop ostaje opcionalna kompatibilna integracija, ne zamjena jezgre trgovine.
- Za svaku izmjenu brendiranja testirati čistu instalaciju i instalaciju s vanjskom temom/dodatkom. Testirati javni izvor, stvarno učitavanje resursa, autorizaciju i funkcionalne tokove. Kada se brendiranje i kompatibilnost sukobe, očuvati sigurnost, podatke i funkcionalnost te dokumentirati preostali identifikator. Ne proglašavati nemogućnost tehničke detekcije ili univerzalnu kompatibilnost bez dokaza.
- Svih 24 trajna kriterija ostaje obvezno; v2.0.2 ostaje razvojna dok cijeli skup nije verificiran. Ne otvarati paralelni razvojni PR; nakon zatvaranja prethodnog otvoriti jedan novi PR iz aktualne grane main.

## Brendy administracija bez izvornog kataloga i promotivnih obavijesti

- Ne vraćati javni WordPress katalog/trgovinu tema i dodataka, vijesti, događanja ni promotivne obavijesti. Korisničko upravljanje paketima ostaje Brendy, s instalacijom originalnih kompatibilnih ZIP paketa.
- Brendy obavijesti i centar nadogradnji moraju razlikovati stvarnu dostupnost izvorne nadogradnje od potpisanog izdanja Brendy:CMS. Ne skrivati kritična sigurnosna upozorenja, greške, oporavak ni obavijesti vanjskih dodataka potrebne za rad.
- Zadržati provjeru nadogradnji, kompatibilnosti i ovisnosti dodataka i tema te obvezne licencne obavijesti. Ne onemogućavati tehničke API-je samo radi skrivanja identiteta.

## Standardna funkcionalna kompatibilnost

Brendy:CMS mora raditi nakon instalacije bez posebnih razvojnih adaptera za standardne WordPress teme i dodatke. White-label identitet ne smije ograničavati standardne korisničke uloge, autentifikaciju, provjere ovlasti ni javne razvojne API-je. Administratorske funkcije i dalje zahtijevaju odgovarajuće ovlasti. Postojeće račune i podatke ne mijenjati pri usklađivanju. Preostala ograničenja registracije, komentara, XML-RPC i trgovine dokumentirati i uklanjati kroz stvarne kompatibilne testove, bez zaobilaženja sigurnosnih provjera.

## 24 trajna produkcijska kriterija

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

## Verifikacija

Obvezno stvarno testirati novu instalaciju, autentikaciju, MariaDB/MySQL, Apache, PHP, uvoz i aktivaciju tema i dodataka, Brendy:Shop, vizualni editor, backup/restore, sigurnost, javni HTML/CSS/JS/API i distribucijski integritet. Sačuvati kompatibilne operacije dok native zamjena nije funkcionalna. Ne uklanjati sigurnosne kontrole, ne simulirati prolaz testova, ne objavljivati stabilno izdanje uz otvorene kriterije. Razvoj kroz jedan aktivni razvojni PR nakon početnog uvoza; CI mora potvrditi aktualni head. Ne uvoditi automatske dependency PR-ove. README za korisnike mora sadržavati samo stvarne funkcionalnosti i stvarne snimke zaslona na hrvatskom.
