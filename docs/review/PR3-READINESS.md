# PR #3 – priprava na review

Datum: 2026-11-30. Overeny implementacny head: `fa0437289782e75412ab6298d1771be77cb3b414`, vetva `SP-650-eInvoice-refactor`, ciel `master`. Priprava povodne vychadzala z `e60b9d7ac2fe576994fbff85cbd26909249c2742`; aktualny head obsahuje cely overeny doplnok.

PR je stale draft. Jeho sucasny popis je iba „added eInvoice support and refactor“; navrh nahrady je v `PR3-DESCRIPTION.md`. Odporucany nazov: **SP-650: Peppol v PrestaShope, refaktor a podpora PHP 7.4**.

## Pokrytie dohodnuteho rozsahu

| Poziadavka | Stav kodu | Doklad / hranica overenia |
|---|---|---|
| Vytiahnutie logiky zo `superfaktura.php` | Pokryte | Config/formular, payload/klient, API, uhrady, stav a tovaren su samostatne triedy; hlavna trieda zostava vstupom PrestaShop hookov. |
| Zachovanie vytvarania faktur, uhrad, emailu a dobropisov | Pokryte | Regresne scenare a porovnanie s publikovanym kodom `master`; realny API smoke test zostava otvoreny. |
| Volitelne Peppol odoslanie po vytvoreni faktury | Pokryte | Iba `regular`, predvolene vypnute; najskor ulozena vazba a recovery zaznam, potom odoslanie. |
| Kontrola v 2-minutovych intervaloch | Pokryte | 120 s, najviac 10 pokusov, ulozene do DB; cron este treba nasadit na testovaci shop. |
| Manualna kontrola stavu | Pokryte | Admin panel a POST controller; samotna komunikacia so SF API je GET. |
| Rozlisenie stavu dorucenia a vycerpania kontrol | Pokryte | UI ma oddeleny send/provider stav a monitoring outcome. |
| Oddelenie shopov, SF firmy a sandboxu | Pokryte | Vazba ma plnu identitu; resolver cita konfiguraciu shopu objednavky; pri zmene prostredia odmietne nespravny gateway. |
| Opravnenia, token a ochrana pred cudzou fakturou | Pokryte v kode | Kontrola zamestnanca/shopu/rol a celej identity faktury; native PrestaShop routing a prihlasenie treba overit v browseri. |
| Jedna codebase pre PHP 7.4 a novsie PHP | Pokryte | Syntax, gettery, nahrady enumov, runtime validacia union typov a datumov; testy na PHP 7.4 a 8.x. |
| Kompletna instalacia a upgrade callbacks | Pripravene | Dve tabulky, hidden tab, hook a upgrade 1.7.6/1.7.7/1.7.8. Skutocny upgrade z publikovanej 1.7.5 treba prejst na shope. |
| CZ variant / presun do GitLabu | Mimo tohto PR | Analyzovany je SK repozitar `superfaktura/presta`. `presta_cz` ani presun hostingu tento diff nerobi. |

Podpora historickych faktur sa automaticky nedoplna: panel pracuje s ulozenymi vazbami vytvorenymi novym modulom. Manualne opakovane odoslanie nie je sucastou rozsahu; manualna obnova cita stav.

## Zapracovana priprava na review

- PHPStan 2.3.7, level 9, analyza celeho produkcneho modulu vratane sablon/controlleru a build skriptu.
- Rozsah analyzy PHP 7.4–8.5. `treatPhpDocTypesAsCertain: false` ponechava zmysel defenzivnej validacie PHPDoc union typov na PHP 7.4. Nie je pouzity baseline ani `ignoreErrors`.
- Analysis-only deklaracie pouzivanych PrestaShop API v `tools/phpstan/prestashop.stub`, porovnane s oficialnym jadrom 1.7.8.11 (`0a0b7c83f3ae4fbbc1aca0ac94332ec3184101f7`). Subor sa iba skenuje; nie je runtime autoloader ani testovaci shop.
- Doplnenie typov vstupov/navratov v hlavnej triede a upgrade funkciach, odstranenie nepouzitej privatnej metody finality.
- Validacia vysledkov DB pred hydrataciou; zachovanie rozlisenia prazdneho vysledku a chyby.
- Konfiguracny formular cita jazyk cez `Context`, bez stareho globalneho `$cookie`.
- Sablona pracuje s lokalne ulozenym nullable failure code; payload builder vyzaduje nacitanu objednavku.
- Composer manifest a lock, samostatny PHPStan CI job, build nastroj a ZIP so spravnou strukturou modulu.

## Overenie

Na aktualnom heade bol cez GitHub API potvrdeny uspech vsetkych siedmich PHP jobov 7.4 a 8.0–8.5 aj noveho `static-analysis` jobu, ktory spusta Composer install, PHPStan a build modulu: [PR CI run](https://github.com/superfaktura/presta/actions/runs/46395598288). Uspesne skoncilo vsetkych osem jobov; zelena je aj samostatna push pipeline. Vsetkych 113 sledovanych suborov aktualneho headu sa zhoduje s predtym overenym vysledkom pripravy.

Priprava bola overena samostatne lokalnym PHP CLI vo WebAssembly. PHPStan 2.3.7 na urovni 9 skoncil s **0 chybami** v 76 produkcnych PHP suboroch a build skripte. Vsetkych **489 kontrol** preslo na kazdej z verzii PHP **7.4.33, 8.0.30, 8.1.34, 8.2.35, 8.3.36, 8.4.27 a 8.5.12**. Samostatny syntax/autoload test na kazdej verzii overil 76 suborov a 67 deklaracii bez zlyhania.

PrestaShop core a HTTP su simulovane; SQL bezi nad SQLite po preklade MySQL syntaxe, named locks su simulovane. Pri povodnom lokalnom overeni bol PHPStan z `composer.lock` spusteny priamo cez jeho CLI s `--debug`, aby nepotreboval worker procesy. Aktualny GitHub CI uz overil standardny `composer analyse` na native PHP. Autor nasledne potvrdil uspesny `composer test` so vsetkymi 489 kontrolami a syntax/autoload na native PHP 8.3.6.

```sh
composer install --no-interaction --prefer-dist --no-scripts --no-plugins
composer analyse
composer test
composer build
```

`composer.json` a lock su platne. Composer iba upozornuje, ze povodny repozitar nema deklarovanu licenciu; priprava nevybera licenciu za vlastnika projektu.

## Pred vydanim na skutocnom shope

| Scenar | Ocakavany vysledok |
|---|---|
| Fresh install | Obe tabulky s prefixom shopu, hidden tab a hook existuju; konfiguracia sa otvori. |
| Upgrade publikovanej 1.7.5 bez odinstalovania | Nastavenia zostanu, vsetky tri upgrade callbacks prebehnu; opakovanie je idempotentne. |
| Vytvorenie bez Peppol flagu | Faktura a volitelny email zostanu funkcne; Peppol POST sa neposle. |
| Riadna faktura s Peppol flagom | Jedno vytvorenie, ulozenie vazby, jeden pokus o Peppol odoslanie, ulozenie operation ID. |
| Zaloha/objednavka s Peppol flagom | Modul ich neposle cez Peppol. |
| Timeout alebo nejasny vysledok POST | Zostane recovery zaznam; nasledujuce pokusy robia iba GET. |
| Pending a konecne provider stavy | GET sa opakuje po 120 s; konecny stav zastavi polling; vycerpanie 10 pokusov nie je vydavane za zlyhanie dorucenia. |
| Manualna obnova | Iba povoleny zamestnanec, spravny token, vlastny shop/faktura; cudzia identita nepride k API. |
| Multishop a zmena sandboxu | Udaje ani prostredie sa neprenesu medzi shopmi; resolver pri nesuhlase odmietne volanie. |
| Skutocny MySQL a dva cron procesy | Cache je vypnuta, named lock blokuje druhy worker a uvolni sa aj pri chybe. |
| Uhrada/dobropis | Povodne nastavenia a trigger stavy ostanu funkcne v spravnom shope. |
| ZIP z `composer build` | Da sa nainstalovat cez spravcu modulov; obsahuje `src`, `views`, `controllers`, `upgrade`, `bin`, `autoload.php` a konfiguracie. |

Ako prve kombinacie otestovat PrestaShop 1.7.8.x/PHP 7.4 a PrestaShop 8.x/PHP 8.1. Pri zahrnuti PrestaShopu 9 doplnit konkretnu kombinaciu jadra/PHP. Aplikacne `ps_versions_compliancy` hranice treba pred vydanim nastavit podla skutocne overeneho rozsahu; sucasna hlavna trieda ich explicitne neobmedzuje.

Nezavislou UX otazkou zostava zobrazenie trvaleho odmietnutia Peppol submission requestu: aktualny spolocny catch zachova recovery/polling aj pre API zamietnutia. Nevytvara opakovany POST, ale napr. pri validacnom 4xx moze panel dlhsi cas ukazovat neznamy stav. Toto spravanie treba pri API smoke teste potvrdit a rozhodnut, ci ma dostat samostatnu hlasku; nie je to dokaz o odoslani faktury.

## Odporucanie pre review

Technicke podmienky na zacatie code review su splnene: priprava je zapracovana a aktualny CI je zeleny. Vlozit aktualny popis z `PR3-DESCRIPTION.md`, upravit nazov PR a prepnut ho z draftu na ready for review. Povolenie vydania zostava podmienene realnou instalaciou a integracnym smoke testom. V ramci overenia neboli vykonane produkcne API volania ani zmeny metadat PR.
