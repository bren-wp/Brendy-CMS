# Brendy:CMS by Brendigo — v2.0.2 razvojna konsolidacija

- Integrirane sve 21 zamjene iz posljednjeg kumulativnog paketa.
- Dodane izvorne postavke medija, datuma, vremena, vremenske zone i prvog dana tjedna.
- Očuvani postojeći fiksni UTC pomaci, prilagođene dimenzije, URL-ovi i upload putanja.
- Dodane 39 izoliranih i 20 Chromium regresijskih provjera.
- Ažurirani kumulativni manifest, QA pokretač i budući stvarni staging scenarij.
- Bez povećanja verzije, bez stabilne objave, bez potpisanog update paketa.

## v2.0.2 — razvojni ciklus native upravljanja
- Vlastiti radni prostori Kategorije, Oznake i Administratori; pretraživanje, izrada i uređivanje taksonomija, zaštićena dodjela/ukidanje pristupa i izrada administratorskog računa.
- 55 izoliranih PHP i 24 Chromium provjere; stvarni staging scenariji prošireni, nisu izvršeni. Zadržani napredni kompatibilni prikazi. Nije stabilno izdanje.

## v2.0.2 — lifecycle/recovery
- Potvrđene izmjene oznake poveznice, bez automatskih preusmjeravanja.
- Opoziv zatečenih prijavnih sesija drugog računa, bez promjene uloge ili aplikacijskih lozinki.
- Preflight oporavka datoteka pod istim zaključavanjem kao povrat, ograničeno čitanje dnevnika i zabrana simboličkih poveznica.
- 17 novih izoliranih upravljačkih provjera, 6 novih testova oporavka i 12 novih Chromium provjera. Razvojno izdanje.

## v2.0.2 — development-backup-snapshot
- Novi privatni mehanizam snimke lokalnih medija i logičkog izvoza InnoDB podataka (mysqli; stvarna baza nije verificirana), SHA-256 i provjera strukture JSONL, nedestruktivno izdvajanje medija u novu mapu.
- CLI operacije backup-create, backup-verify, backup-stage-media; hrvatski administratorski panel za provjeru integriteta.
- 34 lokalne provjere, uključujući stvarni filesystem i kontrolni DB zapis. Staging scenarij stvarnog izvoza pripremljen; sužen Playwright selektor obrasca administratorskih uloga. Kumulativni pokretač podržava provjerene nove datoteke.
- Nema automatskog povrata aktivne baze ili medija, nema stabilnog izdanja.

## v2.0.2 — development-backup-encryption
- Sodium secretstream XChaCha20-Poly1305: privatna šifrirana datoteka, autentificirana provjera bez plaintext zapisa, nedestruktivno izdvajanje cijele snimke u novu mapu.
- Tri CLI operacije, hrvatske upute u postojećem administratorskom panelu, zaseban privatni ključ; izvornik se ne briše.
- Ispravljeno uklanjanje X-Generator/X-Pingback zaglavlja neovisno o registru slova; sigurnosna zaglavlja očuvana.
- 37 novih kriptografskih/filesystem provjere, 2 nove izolirane provjere zaglavlja i 4 dodatne browser provjere. Stvarni staging proširen, nije izvršen. Nema aktivnog DB povrata ni stabilnog izdanja.

## v2.0.2 — development-direct-encryption
- Izravna šifrirana snimka medija i logičkog DB zapisa; kompatibilan format BCMS-SEAL1, šifrirani privremeni zapis baze, bez obične snimke na disku.
- Stvaranje zasebnog privatnog ključa bez prepisivanja; postojeći ključevi ostaju sačuvani. Provjera logičke strukture šifriranog DB zapisa bez plaintext izdvajanja.
- 36 novih lokalnih provjera i proširen Chromium scenarij, stvarni staging scenarij pripremljen. Aktivni DB povrat i stabilno izdanje nisu potvrđeni.

## v2.0.2 — development-white-label-extensions
- Šest zasebnih Brendy dodataka, originalni katalog, integracija u model i vizualni studio.
- Native javni način rada i SEO očuvani pri aktivaciji isporučenih dodataka.
- Vlastiti obrazac za zaštićeni sadržaj, neutralni identifikator prilagođenog CSS-a, proširena identifikacija vidljivih naziva.
- 55 izoliranih PHP i 28 Chromium provjera. Nije stabilno produkcijsko izdanje.

## v2.0.2 — development-visual-configuration
- Vizualna polja za šest Brendy dodataka, potvrda primjene i očuvanje napredne sintakse; bez promjene modela pohrane.
- Standardne poveznice uređivanja kategorija/oznaka vode u originalni radni prostor na čistoj instalaciji.
- Neutralne javne putanje logotipa, slika i upravljanog sadržaja uz očuvanje vanjskih poveznica i korisničkog teksta.
- 76 Chromium provjera, 55 izoliranih provjera dodataka, 45 ruta i 8 novih provjera javnog HTML-a. Staging blokiran; razvojna distribucija.

## v2.0.2 — development-deep-branding
- U vizualnom studiju valjane neprimijenjene postavke Brendy dodataka automatski se uključuju u spremanje i strukturne radnje. Nevaljane vrijednosti blokiraju radnju bez brisanja unosa. Istodobna izmjena naprednog koda i vizualnih polja traži izričito odbacivanje jednog skupa izmjena. Serverska validacija modela ostaje obvezna; napredni kod i dalje može biti odbijen na poslužitelju. Nespremljeni unos nije trajno pohranjen nakon pada preglednika.
- Pretraga i paginacija stranica, objava, kategorija, oznaka i računa na čistoj instalaciji vode u originalne radne prostore. Nepodržani filtri, mutacije i eksplicitni kompatibilni načini ostaju netaknuti. Tekst pretrage URL-kodiran je radi sprječavanja umetanja dodatnih parametara.
- Lokalni URL-ovi unutar data-lazy-src, data-original, data-srcset i data-lazy-srcset te HTML-entiteta normaliziraju se pri prikazu. Korisnički tekst i vanjski URL-ovi ostaju sačuvani. HTTP QA sada prepoznaje identifikacijska zaglavlja i po nazivu.
- Lokalno: 96 Chromium provjera, 57 izoliranih provjera ruta i 14 provjera HTML-a (stvarni isporučeni parser i izolirani CMS API), 26 provjera HTTP QA logike. Browser koristi testni transport, ne stvarnu bazu. Stvarni staging blokiran zbog nedostupnog Dockera; mysqli također nije dostupan. Nije stabilno izdanje, nisu potvrđene sve 24 produkcijske točke niti tehnička neprepoznatljivost. Rezultati: QA paket results/deep-branding/.

## Razvojni ciklus compatibility-recovery (2.0.2)
Dodana eksplicitna kompatibilna administracija za vanjske teme i dodatke, očuvanje njihovih izbornika, originalnih uređivača i javnih hookova. Dodan opt-in lokalni oporavak vizualnog sadržaja i neprimijenjenih postavki, zaštita revizije i druge kartice. `tests/recovery_browser.py` koristi injektiranu pohranu i simulirani transport, ne potvrđuje stvarnu obnovu nakon pada preglednika. 44/44 Chromium provjere, 73/73 ruta, 31/31 branding provjera. `run-qa.py --browser` uključuje oporavak; stvarni staging zahtijeva Docker, mysqli i MariaDB. Ne proglašavati stabilnim.

## v2.0.2 — compatibility-recovery-shop
- Brendy:Shop: izvorni administratorski radni prostor za opcionalni uvezeni WooCommerce paket, s potvrđenom namjerom aktivacije/deaktivacije, osnovnom provjerom postavki gostujuće kupnje i pristupom stvarnim kompatibilnim funkcijama. Nema uključenog WooCommerce paketa ni samostalne naplate.
- Brendy:Starter: deklaracija podrške i predložak proizvoda/trgovine koji koristi izvorni mehanizam i Brendy ljusku.
- 30 izoliranih ugovornih provjera; stvarna trgovina, baza i naplata nisu potvrđene. Računi kupaca i neadministratorski upravitelji ostaju izvan postojećeg sigurnosnog modela.

## 2.0.2-development-compatibility-hardening
- Sačuvani discovery/runtime hookovi u prisutnosti vanjskih tema, dodataka i MU dodataka; prijevodi vanjskih domena ostaju netaknuti.
- Dva kompatibilna REST ulaza bez preusmjeravanja; standardni popisi paketa zadržavaju izvorne akcije u kompatibilnom načinu.
- Brendy:Shop provjera konfiguriranih javnih stranica, bez izmjene podataka.
- Dodani izolirani regresijski testovi, stvarni Apache routing fixture i neizvršeni dodatni staging scenariji.

## v2.0.2 — kompatibilni adapteri teme i pregled trgovine (razvojno)

- Brendy:Starter zadržava neutralan prikaz na čistoj instalaciji. Kada su prisutni vanjski dodaci, MU dodaci ili prepoznati drop-in moduli, omogućava standardne klase tijela dokumenta, identifikatore navigacije i kompletan lanac filtara sadržaja.
- Brendy:Shop nudi ograničen pregled proizvoda i zaliha (20 po stranici), uz provjeru ovlasti i kodiranje izlaza. Ne mijenja zalihe ni narudžbe. Za uređivanje koristi kompatibilni zaslon trgovine.
- Dodani izolirani testovi adaptera i ugovora trgovine. WooCommerce nije uključen, stvarna baza i integracije nisu potvrđene. Kompatibilni način može izložiti identifikatore jezgre; licencne obavijesti i podaci ostaju sačuvani.

### v2.0.2 — razvojni ciklus child-theme-compatibility

- Razdvojeni originalni predlošci zaglavlja i podnožja; standardni mehanizam učitavanja i hookovi jezgre.
- Podržani imenovani predlošci trgovine te roditeljski i child CSS pravilnim redoslijedom.
- 18 novih lokalnih testova izvornog učitavača predložaka i izoliranih API ugovora; 21 prethodni test kompatibilnosti teme.
- Dodani neizvršeni staging scenariji za uvezene child i blokovske teme. Nije stabilno produkcijsko izdanje.
- Dodatnih devet provjera iscrtavanja PHP predložaka i white-label skeniranje generiranog čistog HTML uzorka (ukupno 27 novih provjera).

## CI stabilizacija — uklanjanje privatne Sibeling ovisnosti
- Prema odluci vlasnika uklonjen je obvezni dohvat privatnog Sibeling ZIP-a i dodatni Actions secret iz Unified CI-ja. Sibeling nije uključen u instalacijski kandidat; standardna ručna instalacija tema ostaje dostupna.
- Zadržani su stvarni classic/child/block staging scenariji, originalni dodaci, WooCommerce, službena jezgra, backup/restore i identičnost testiranog i završnog ZIP-a. Proširen je test neaktivne instalacije, odbijanja ponovnog uploada i očuvanja objavljenog sadržaja.
- Izvorni Sibeling scenarij ostaje opcionalna lokalna provjera s točnim verificiranim ZIP-om. Ne tvrdi se da je originalna tema verificirana u novom CI ciklusu. Novo stabilno izdanje nije potvrđeno.
