# Dnevnik promjena — Brendy:CMS by Brendigo

## Neobjavljeno — cilj v2.0.3

- Uspostavljena neovisna provjera jezgre prema službenom hrvatskom WordPress ZIP-u iste verzije. Interni manifest ostaje zasebna provjera distribucijskog integriteta.
- Vraćeni službeni WordPress 7.2 aktivacijski i registracijski endpointi te uklonjena njihova bezuvjetna Apache blokada.
- Usklađeni QA i ugrađeni manifesti integriteta.
- Dodano generiranje kandidata instalacijskog ZIP-a s verifikacijom sadržaja, CRC-a i SHA-256, uvjetovano svim Unified CI poslovima.
- Proširena trajna pravila na 27 kriterija, uključujući obvezno verificirano GitHub izdanje nakon svakog dovršenog razvojnog ciklusa.

- Premještene instalacijske datoteke u korijen repozitorija uz očuvane Git objekte službene jezgre. Dodana verifikacija izdvojenog instalacijskog sadržaja i zaštita razvojnih mapa.
- Uklonjene redundantne polazne arhive WordPressa i WooCommercea iz aktualnog stabla nakon migracije na neovisno provjerenu službenu jezgru i pinirani WooCommerce ZIP; Git povijest ostaje netaknuta.

- Dodana neovisna usporedba sadržaja zadržanih ZIP paketa Classic Editor, Contact Form 7 i LiteSpeed Cache s verzioniranim službenim distribucijama te stvarna provjera izvornog instalacijskog i aktivacijskog toka (LiteSpeed samo instalacija). Rezultati novog CI-ja još nisu potvrđeni.

Ovo nije objava izdanja. Potpuna verifikacija službene jezgre, stvarna kompatibilnost tema/dodataka, sigurnosni audit, multisite i oporavak ostaju otvoreni. Kandidat nije produkcijsko izdanje.

## 2.0.2 — postojeća razvojna distribucija

Polazna konsolidirana distribucija projekta; puna produkcijska verifikacija i prvo GitHub izdanje nisu potvrđeni.
