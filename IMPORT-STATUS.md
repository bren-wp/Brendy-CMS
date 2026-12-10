# Brendy:CMS v2.0.2 — migracija izvornog koda

**Kompletna migracija potvrđena.** Razvojni PR #1 ostaje draft dok se ne potvrde CI i produkcijski kriteriji.

- Izvorni prijenosni ZIP: mport-24MB.zip (21.255.270 bajtova), sadržavao je GitHub-import.tar.xz.
- SHA-256 ZIP-a: adaa38a6348cb36559de7696939a652183b16b27d79ae8e5ef42451e7c3242dd.
- Izvorni provjereni CMS i QA: 3699 + 228 = 3927 datoteka. Oba SHA-256 stabla točno odgovaraju prethodno verificiranom paketu.
- CMS manifest: 0 nedostajućih, 0 različitih, 0 dodatnih datoteka.
- Uvozni commit: f4b6fa3aecfc785bed7c0051aeb6c4caef79f8bf.
- GitHub Actions migracija: https://github.com/bren-wp/Brendy-CMS/actions/runs/48625500501
- GitHub rekurzivna stabla nakon prijenosa: cms/ 3699 blobova, qa/ 228 blobova, oba bez skraćivanja.
- Transportni ZIP uklonjen s grane main nakon verifikacije (commit f0a8861353c86e1218ab11ab04d5cb209f2a1e68). Povijest nije prepisivana.
- Privremeni workflow s dozvolom pisanja uklanja se nakon završene migracije.

## Struktura

`cms/` — instalacijska distribucija, uključujući izvorne kompatibilne direktorije i Brendy module; samo sadržaj te mape ide na hosting.  
`qa/` — manifesti, testovi, stvarni Apache/PHP/MariaDB staging i pregled kumulativnih izmjena.  
`.github/workflows/` — Unified CI, provjera integriteta i funkcionalni acceptance.  
`tools/` — migracijski i razvojni alati, izvan web-korijena.

## Sljedeći prioritet

Dubinsko originalno Brendy brendiranje uz punu kompatibilnost standardnih WordPress tema/dodataka. Svi kriteriji u AGENTS.md ostaju obvezni. Posljednji prethodni lokalni QA bez browser opcije prolazi, ali novi GitHub CI, stvarni staging i stabilno izdanje još nisu potvrđeni.
