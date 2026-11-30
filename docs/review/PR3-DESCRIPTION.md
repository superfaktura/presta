SP-650

Modul po vytvoreni riadnej faktury volitelne poziada SuperFakturu o odoslanie cez Peppol. Pri objednavke zobrazuje ulozeny stav a poskytuje manualnu obnovu. Automaticky worker kontroluje stav cez GET kazdych 120 sekund, najviac 10-krat; vytvorenie ani odoslanie faktury automaticky neopakuje.

Z hlavnej triedy su vytiahnute konfiguracia a formular, mapovanie faktury a klienta, API komunikacia, uhrady a Peppol spracovanie. Uklada sa vazba objednavky na skutocne ID faktury, firmu a prostredie. Peppol nastavenie je predvolene vypnute. Jedna implementacia zachovava podporu PHP 7.4 cez nemenne DTO/value objecty s gettermi a typovane nahrady enumov.

Overenie:

- PHPStan 2.3.7, uroven 9, rozsah PHP 7.4–8.5, bez baseline a ignorovanych chyb.
- 489 kontrol spracovania faktur, pollingu, obnovy, opravneni a kompatibility; samostatne syntax/autoload. Testy pouzivaju simulovane PrestaShop/HTTP rozhrania a SQLite s prekladom MySQL syntaxe.
- Samostatny test skutocnych API tovarni, klienta a mapperov so simulovanou cURL hranicou.
- Composer lock, PHPStan CI job a build instalacneho ZIP balika.

Pred vydanim zostava overenie instalacie/upgradu z publikovanej verzie, skutocneho MySQL, admin routingu/opravneni, cronu a API na testovacom shope. Podla vysledkov treba potvrdit deklarovany rozsah verzii PrestaShopu.
