# Brendy:CMS — trajna razvojna pravila

Verzija ostaje 2.0.2 do stvarne produkcijske verifikacije. Nastaviti iz posljednje konsolidirane distribucije, bez prepisivanja korisničkih podataka. Primarni jezik je hrvatski. Izvorni Brendy:CMS by Brendigo identitet 1:1, Powered by Brendigo, https://brendigo.com.

## Arhitektura i kompatibilnost

Zadržati izvornu WordPress jezgru i njezine javne PHP API-je, hookove, REST ugovore, shemu baze, predloške, učitavanje resursa, sigurnosne nadogradnje i GPL/autorske obavijesti. Brendy:Starter mora biti stvarna kompatibilna tema; šest Brendy dodataka moraju biti stvarni kompatibilni dodaci. Uvoz klasičnih, blokovskih i child tema te vlastitih i vanjskih ZIP dodataka bez prepravljanja izvornog koda. Brendy:Shop je opcionalna integracija WooCommerce mehanizma; deaktivacija ne smije brisati podatke. Očuvati sigurnosne kontrole, a sukobe s kompatibilnošću jasno dokumentirati. Ne jamčiti univerzalnu kompatibilnost niti tehničku neprepoznatljivost bez dokaza. Ne skrivati obvezne licencne obavijesti.

## 24 trajna produkcijska kriterija

1. Complete Original Brendy:CMS by Brendigo Branding
2. Zero Visible WordPress Branding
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
