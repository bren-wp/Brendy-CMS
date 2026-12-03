# Brendy CMS — razvojni inventar i release gate (PR #5)

Polazište: 2.42.28. Ovo nije potvrda potpune funkcionalnosti ili produkcijske spremnosti.
Dokaz: CI 47195877547 za d19ced91f7e7fb428412fa6dc50a6195bad89937 uspješan.
Noviji CI 47196475799 prijavio je pad kombiniranog PHP/JS/runtime koraka; log trenutno nedostupan.
Statusi ispod predstavljaju stanje pregledanih dijelova, a ne kompletan audit svih datoteka.

| Područje | Status | Izvor / preostala provjera |
|---|---|---|
| 01 Repository & functional audit | PARTIAL | tests/source-inventory.py; potreban per-route/per-option inventar |
| 02 Unified CI | BROKEN | 47196475799; razdvojene sintaksne i runtime provjere |
| 03 Security & supply chain | PARTIAL | tests/dependency-audit.py; neovisni sigurnosni pregled i licencijski dokaz nedostaju |
| 04 Modularization | PARTIAL | jezgra/pomocnici/admin-content-search.class.php; ostali veliki moduli |
| 05 Flat-file content storage | PARTIAL | jezgra/pages.class.php; skaliranje sadržaja zasebno od ledgera |
| 06 Admin UI/UX | PARTIAL | brendy-admin; vizualni acceptance svih zaslona |
| 07 Content manager | PARTIAL | pretraživanje i filtri svih statusa; drag/drop, bulk, trash i workflow nisu potvrđeni |
| 08 Page Builder (40 blokova) | NOT TESTED | nije potvrđen potpuni block engine |
| 09 Live editor | NOT TESTED | potpuni kanonski live editor nije potvrđen |
| 10 Media manager | PARTIAL | jezgra/ajax i postojeće medijsko sučelje; potpuni acceptance nedostaje |
| 11 Five themes | PARTIAL | Alternativa, Blog, Fokus, Novosti, Okus prisutne; individualni E2E nedostaje |
| 12 Theme customizer | NOT TESTED | potpuni workflow nije potvrđen |
| 13 Menu builder | PARTIAL | dodaci/navigation; napredni workflow nije potvrđen |
| 14 Forms & SMTP | NOT TESTED | potpuni workflow nije potvrđen |
| 15 Multilingual website | NOT TESTED | potpuni javni jezični modeli nisu potvrđeni |
| 16 SEO | PARTIAL | postojeći SEO i sitemap testovi; potpuni SEO Center nije potvrđen |
| 17 AI discovery & accessibility | NOT TESTED | WCAG i semantički audit svih ruta nedostaju |
| 18 Search/index | PARTIAL | dodaci/search; admin pretraživanje zasebno, scale acceptance nedostaje |
| 19 Cache/performance | NOT TESTED | CWV i benchmark sadržaja nedostaju |
| 20 Revisions/publishing | PARTIAL | postojeće revizije i raspoređivanje; potpuni workflow nije potvrđen |
| 21 Users/roles | PARTIAL | postojeći auth testovi i author filter; granularne dozvole nisu potpuno potvrđene |
| 22 REST API | PARTIAL | dodaci/api; kompletan OpenAPI i scope acceptance nedostaju |
| 23 Extensions | PARTIAL | svih devet dodataka prisutno; pojedinačni E2E nedostaje |
| 24 Backup/recovery | PARTIAL | recovery/ZIP/AES testovi; stvarni hosting i upgrade acceptance nedostaju |
| 25 Updates/migrations | NOT TESTED | potpisani native update i rollback nisu potpuno potvrđeni |
| 26 Localization | PARTIAL | jezici/hr_HR.json; engleski fallback nije potpuna engleska lokalizacija |
| 27 Shared hosting | PARTIAL | installer i HTTP testovi; hosting matrica nedostaje |
| 28 Full QA | PARTIAL | postojeći CI; potpuna funkcionalna i vizualna matrica nedostaje |
| 29 Branding/README | PARTIAL | devet stvarnih PNG-ova vraćeno; nova verzija i novi zasloni nisu snimljeni |
| 30 Stable release | BLOCKED | nema izdanja; CI, licence, upgrade i deset artefakata moraju biti potvrđeni |

## Licencijski blokator

- `jezgra/urednik/tinymce/license.md`: lokalno priložena licenca navodi GPL-2.0-or-later.
- `THIRD-PARTY-NOTICES.md`: zahtijeva potvrdu primjenjive komercijalne licence ili ispunjenje GPL obveza.
- `LICENSE` i `EULA.md`: izuzimaju third-party komponente i prethodno dodijeljena prava.
- Trenutni repozitorij ne potvrđuje zaseban ugovor koji dopušta planiranu komercijalnu redistribuciju TinyMCE-a.
- Prije javnog stabilnog paketa potrebno je potvrditi prava za konkretan način distribucije, sačuvati obavijesti i provjeriti obveze izvornog koda. Ne spremati ključeve ili povjerljive ugovore u javni repozitorij.
- Sigurnosni CI nije dokaz licencijske usklađenosti. Nema odobrenja za stabilnu objavu na temelju ovog dokumenta.

## Dodatne izmjene (PR #5)

- CI 47198308070: uspješan; sljedeći ciklusi s modularizacijom i bulk operacijama zasebno se verificiraju.
- Jezgra functions.php: 16 fiksno učitanih modula; zadržane javne funkcije.
- Masovna promjena statusa: pojedinačna autorizacija, eksplicitna selekcija podstabla i jedan atomski zapis DB_PAGES; pomoćni indeksi obnavljaju se nakon commita.
- Uređivanje redoslijeda statičnih stranica: admin/editor, jedna skupina istog roditelja (najviše 100), native HTML drag/drop i dostupne tipke, zaštita od zastarjelog stanja. Ne mijenja roditelja, URL ni identitet stranice. Potpuni browser/HTTP acceptance još nije potvrđen.
- Inventar odbija neevidentirane izvršne datoteke unutar runtime direktorija, praćene simboličke poveznice i submodule. Postojeći izvorni scan je inventar indikatora, ne jamstvo odsutnosti backdoora.

- CI 47198965391 (modularna jezgra) i 47199447758 (bulk status): uspješno. Browser posao 47200434411 potvrdio je komponentni test redoslijeda na osam širina; cjelokupan runtime još se verificira.
- Dodatna autorizacija editPageUnlocked: autor ne može uređivati mješovito podstablo; provjera prije revizije, site konfiguracije i spremanja. Pages::edit provjerava ciljne ključeve potomaka prije premještanja. Promjena statusa podstabla odbija zakazane i automatske nacrte.
- Pages: query, field i scheduler metode izdvojene u tri guarded trait modula; zadržana klasa Pages i vidljivost metoda. Konačan CI nove strukture nije potvrđen.

- Filesystem: bounded reads/digests, ZIP/AES archive operations and content snapshot validation extracted into guarded traits. RecoveryLedger: retirement/GC, derived lookup and checkpoints extracted into guarded traits. Source bodies unchanged, private/public method visibility preserved; no format/key migration. New CI verification pending.

- Isolated HTTP fixtures now include the six extracted Filesystem/RecoveryLedger modules. Native cross-parent browser test covers source selection, invalid destination options, explicit confirmation and submitted payload at all eight widths. Added installed-content CI job using real Apache/PHP installation, login, page creation, rejected CSRF/origin/stale/replayed requests and persisted subtree/UUID/content checks. Results pending; no crash-safe cross-database move journal claim.

## Page Builder and distribution candidate

- Forty block types now have insertion/rendering implementations; contact delivery is opt-in via separate administrator recipient setting and depends on PHP mail transport. The contact installed test uses a local capture transport and does not send actual email.
- Browser regression for the structured layout panel was corrected; latest full CI and actual TinyMCE saved-layout roundtrip still require acceptance.
- Candidate packaging creates and verifies seven ZIP groups, a manifest and SHA-256 checksums in an ephemeral CI directory from tracked Git blobs. This is not a published release. The product version remains 2.42.28 until release metadata and upgrade acceptance are reconciled. License approval, standard SBOM and a trusted release signature remain required; no release or signature is fabricated.

- Candidate SBOM now uses CycloneDX 1.6 with declared dependencies, exact bundled file hashes and explicitly incomplete transitive coverage. Ed25519 signing/verification utility requires an independently trusted public key; CI exercises a temporary key, tampered manifest and wrong-key rejection. No permanent signature or license approval is asserted. Full and documentation archives retain README branding assets.

- Installed-content acceptance now also requires real TinyMCE layout creation, a normal UI save, reload from flat-file storage, stable block IDs and public theme rendering. No claim until CI succeeds.
- PHP source audit now fails on direct eval, halt-compiler, shell backticks and listed command-execution/dynamic-code calls. Existing dynamic calls, file operations and network candidates remain subject to separate review; this is not a proof of no backdoors.

- Theme facade modularization: shared design/article presentation and SEO/head generation extracted into two guarded traits without changing method bodies or public signatures. Existing themes retain the same API. CI acceptance pending.
