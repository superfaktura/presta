# SuperFaktura pre PrestaShop

Rozpracovana verzia modulu prepaja vytvorenie faktury, zapis uhrady a dobropis so SuperFakturou. Volitelne odosiela vytvorene riadne faktury cez Peppol a zobrazuje ich stav pri objednavke.

## PHP a PrestaShop

Zdrojovy kod pouziva syntax kompatibilnu s PHP 7.4. Rovnaka implementacia sa testuje na PHP 7.4 a 8.0 az 8.5. Zakaznik nepotrebuje Composer ani samostatny legacy balicek.

Cielove kombinacie pre integracne testovanie:

| PrestaShop | PHP |
|---|---|
| 1.7.8.x | 7.4 |
| 8.x | 8.1 |
| 9.x | Podla kompatibility konkretneho vydania PrestaShopu |

Uspesne PHP testy nepotvrdzuju kompatibilitu s konkretnym PrestaShopom. Pred vydanim treba overit instalaciu, upgrade, objednavkove hooky, opravnenia, admin routing a cron na skutocnom shope. Starsie verzie PrestaShopu zatial nie su sucastou tohto ciela.

## Instalacia a upgrade

1. Nakopiruj **cely adresar `superfaktura/`**, vratane `src/`, `views/`, `controllers/`, `upgrade/`, `bin/` a `autoload.php`, do `modules/` testovacieho shopu.
2. Modul nainstaluj alebo aktualizuj cez spravcu modulov PrestaShopu. Pri upgrade zachovaj existujuce nastavenia; pre aktualizaciu modul neodinstalovavaj.
3. Nastav SuperFaktura API email, API kluc, Company ID a pozadovane spravanie pri objednavke. Pre prve overenie pouzi sandbox.
4. Odosielanie cez Peppol zapni samostatnym nastavenim. Automaticky sa odosielaju iba riadne faktury.

Povodne verejne pomocne metody `getSfUrl()` a `isCodPayment()` ostavaju v hlavnej triede ako kompatibilne vstupy. Vytvaranie faktur, platby a dobropisy uz vyuzivaju spolocnu tovaren sluzieb.

## Kontrola stavu Peppol

Po pokuse o odoslanie sa uklada sledovanie stavu. Automaticke kontroly pouzivaju iba GET; vytvorenie ani odoslanie faktury sa automaticky neopakuje. Interval medzi kontrolami je 120 sekund a limit je 10 pokusov. Vycerpanie kontrol nie je stav dorucenia faktury.

Cron spustaj rovnakou verziou PHP ako shop, pod uctom s pristupom k jeho konfiguracii. Priklad po nahradeni ciest:

```cron
* * * * * /usr/bin/php /var/www/prestashop/modules/superfaktura/bin/poll-peppol.php 25
```

Worker vyberie iba zaznamy, ktore uz maju byt skontrolovane. Subor prijima volitelnu velkost davky 1 az 100; predvolena hodnota je 25. Manualna obnova je dostupna v detaile objednavky podla opravneni prihlaseneho zamestnanca.

## Lokalne testy

Potrebne su PHP CLI s rozsirenim cURL, DOM a PDO SQLite. Testy nepotrebuju shop ani API pristupove udaje a neposielaju ziadne skutocne poziadavky.

Z korena repozitara spusti:

```sh
php tests/integration/autoload-smoke.php
php tests/integration/compatibility.php
php tests/integration/check.php
php tests/integration/real-client-wiring.php
```

- `autoload-smoke.php`: parsovanie produkcnych PHP suborov, autoload deklaracii a pritomnost sablon.
- `compatibility.php`: nemennost DTO a value objectov, identity stavov, validacia a rozdiely v datumoch medzi PHP verziami.
- `check.php`: 260 kontrol vytvarania faktur, izolacie shopov, zlyhani, pollingu, subehov, admin opravneni, tokenov a manualnej obnovy. PrestaShop a dve tovarne API klientov su simulovane; repozitare pouzivaju SQLite po preklade MySQL syntaxe a simulovane named locks.
- `real-client-wiring.php`: 23 kontrol skutocnych API tovarni, autorizacie, klienta a mapperov; simulovana je cURL I/O hranica a PrestaShop.

GitHub Actions opakuje rovnake testy v matici PHP verzii. Skutocny MySQL, cron a PrestaShop sa overuju samostatne na testovacom shope.

## Staticka analyza a balik pre testovaci shop

Composer sa pouziva iba na vyvojove kontroly. Do instalacie shopu sa `vendor/` nekopiruje.

```sh
composer install --no-interaction --prefer-dist --no-scripts --no-plugins
composer analyse
composer test
composer build
```

PHPStan 2.3.7 je zamknuty v `composer.lock`; kontroluje produkcny modul aj build skript na urovni 9 pre PHP 7.4 az 8.5. Deklaracie pouziteho PrestaShop API su v `tools/phpstan/prestashop.stub` a vychadzaju z oficialneho jadra 1.7.8.11. Nevykonavaju sa pri behu modulu a nenahradzaju integracny test. Konfiguracia nema baseline ani ignorovane chyby. Defenzivne kontroly PHPDoc union typov zostavaju zapnute za behu, preto analyza nepovazuje samotny PHPDoc za zaruku spravneho vstupu.

`composer build` vytvori `dist/superfaktura-1.7.8.zip` so spravnym korenovym adresarom `superfaktura/`, vsetkymi subormi modulu a README. Build vyzaduje PHP rozsirenia zip a SimpleXML. Vygenerovanie balika este nepotvrdzuje jeho instalaciu na skutocnom shope.

Rozsah review a otvorene kroky pred vydanim su v `docs/review/PR3-READINESS.md`; navrh popisu PR je v `docs/review/PR3-DESCRIPTION.md`.
