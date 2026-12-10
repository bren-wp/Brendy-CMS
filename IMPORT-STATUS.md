# Početni uvoz v2.0.2

Status: djelomičan uvoz — razvojna distribucija, nije instalacijsko ni stabilno izdanje.

## Verificirani izvor

Migracijski paket: Brendy-CMS-2.0.2-GitHub-import.zip
SHA-256: `64709e1146e62ebf154c7114c328831e7d45617ec80c757323096c5ed2c9543f`.

Izvorni FULL ZIP: Brendy-CMS-2.0.2-development-child-theme-compatibility-hr.zip.
SHA-256: `7430b60937583205c67cb553d993cb3b6c04b212924729cdef3294f63949da86`.

Lokalno potvrđeno 3699/3699 CMS datoteka, ZIP CRC i SHA-256 bez odstupanja. Ponovno izvršeni lokalni QA bez browser opcije i PHP lint 1475/1475: uspješno. Stvarni staging: exit 2, Docker nije dostupan.

## GitHub

Preneseno 14/3699 CMS datoteka: svih 8 datoteka teme Brendy:Starter i svih 6 datoteka originalnih Brendy dodataka. Svi Git blob SHA-ovi odgovaraju izvorniku. Preostaje 3685 CMS datoteka i QA paket. Dodani su .gitattributes, .gitignore, Unified CI s obveznim source-integrity poslom i provjereni alat tools/import-baseline.py.

GitHub CI konfiguracija postoji, ali uspješno izvršavanje aktualnog head-a nije potvrđeno. Nepotpuna distribucija mora biti odbijena na provjeri integriteta. Nikada ne spajati ili distribuirati ovaj djelomični uvoz kao stabilan proizvod.

## Nastavak uvoza

U čistoj lokalnoj radnoj kopiji razvojne grane, s Python 3.11+ i preuzetim originalnim migracijskim ZIP-om:

```sh
python tools/import-baseline.py ../Brendy-CMS-2.0.2-GitHub-import.zip
python tools/import-baseline.py ../Brendy-CMS-2.0.2-GitHub-import.zip --apply
python qa/verify.py cms
python qa/run-qa.py cms --full-lint
git add -- cms qa
git commit -m "Import remaining verified Brendy CMS v2.0.2 baseline"
git push origin development/v2.0.2
```

Alat provjerava SHA-256 ZIP-a, CRC, cijeli CMS manifest i postojeće datoteke. Ne prepisuje ni različite ni identične postojeće datoteke. Uvozi isključivo cms/ i qa/, zadržavajući aktualnu CI konfiguraciju. Lokalno testiran uspješan uvoz, ponovljena probna provjera i odbijanje sukoba.

Izravni git push iz lokalnog ChatGPT okruženja blokiran je DNS pristupom; oba povezana računala offline. Na shared hosting distribuira se samo sadržaj cms/, tek nakon prihvata. Zadržati sve obvezne kriterije u AGENTS.md, kompatibilnost izvornog ekosustava i jedan PR #1. Ne objavljivati stabilno izdanje bez potvrđenih kriterija.
