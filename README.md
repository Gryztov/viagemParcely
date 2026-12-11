## 1. JAK SPUSTIT

Zpracovaná SQLite databáze data/parcely.sqlite je součástÍ repozitáře, takže není potřeba spouštět databázový server ani import dat
  1. Naklonujte repozitář
  2. Do terminálu v kořenové složce viagemParcely spusťte PHP server : php -S localhost:8000 -t public
  3. V prohlížeči otevřete: http://localhost:8000
  4. Pro otestování na mobilním telefonu ve stejné Wi-Fi síti spusťte server příkazem: php -S 0.0.0.0:8000 -t public 
  5. V telefonu otevřete: http://"IP-adresa-pocitace":8000.

Pokud chcete databázi znovu vygenerovat musíte udělat novou složku data/raw/ a do ní ROZBALIT soubor z:
* https://vdp.cuzk.gov.cz/vdp/ruian/vymennyformat zakliknu úplná kopie, Obec a podřazené, Kompletní, Originální hranice a Obec:
Jičín (okres Jičín) a vyhledat. Stáhnu nejnovější soubor.
* A spustím v terminálu php src/import.php 
+ a následně php src/build_ku.php
  

## 2. PŘEDPOKLADY
PHP 8.1 nebo novější (využívá striktní typy a funkce z PHP 8+)
Aktivní PHP rozšíření:
pdo_sqlite (práce s databází data/parcely.sqlite)
  * mbstring (normalizace českého textu a diakritiky při vyhledávání)
  * json (komunikace mezi frontendem a public/api.php)
  * xmlreader a dom (pouze při spouštění importního skriptu src/import.php)
  * Žádné externí PHP knihovny ani Composer – backend je napsaný v čistém PHP.
  * Moderní webový prohlížeč (Chrome, Firefox, Edge, Safari) s připojením k internetu pro načtení mapových podkladů (OpenStreetMap, Esri) a knihovny Leaflet.



## 3.ZÁPISNÍK
* Ze zkušenosti jsem od začátku věděl, že optimalizace bude velký problém, jelikož se na mapě budou vykreslovat a počítat klidně i tisíce parcel najednou. Proto jsem věděl, že získávání dat živě akorát tomuto problému přidá, a proto jsem se rozhodl data předem stáhnout do databáze. 
Jako úložiště jsem nejdřív přemýšlel nad CSV, ale to by u takového zadání takové velikosti nemělo smysl a mnohem jednodušší je použít SQLite, abych nemusel instalovat velkou databázi a aby to bylo kompatibilnější.
* Dále jsem si udělal základní stromovou strukturu projektu. Jako další jsem musel nějak získat ta data do databáze. Zvolit, který zdroj a formát z ČÚZK vybrat: RÚIAN nebo INSPIRE. Zvolil jsem RÚIAN hlavně proto, že obsahuje více informací o parcelách, a věděl jsem, že s nimi budu chtít v budoucnu pracovat a zobrazovat je, protože tyto informace, jako např. druh pozemku a způsob využití jsou přesně to, co by s výkupem pozemku mohlo pomoci. Jediný problém byl, že používá český souřadnicový systém a musí se přepočítat do evropského, ale jelikož to je v import.php, tak to běží pouze, když dávám data do SQLite, a tím pádem to nijak nezatěžuje chod aplikace jako takové. 
* Další rozhodnutí přišlo s výběrem, jak parcely vykreslovat na mapu. Díky mé předchozí zkušenosti jsem chtěl použít Leaflet, který jsem používal při vykreslování kanceláří na mapu budovy, ale háček je v tom, že kanceláří je na jednom patře maximálně 100, ale parcel jsou tisíce, a jelikož Leaflet každý jeden prvek(parcelu) vykresluje jako jeden HTML element, tak by aplikace nešla používat. Buď jsem mohl zvolit Leaflet+ funkci, kde se všechny parcely budou kreslit na jeden rastrový obraz díky HTML5 Canvas, nebo použít MapLibre GL JS. Zvolil jsem Leaflet s Canvas rendererem a načítáním podle zoomu a výřezu obrazovky, abych skloubil rychlost vývoje s plynulostí nad celým okresem. Jednoduše to načítá pouze ty parcely, které jsou na mé obrazovce, ale problém nastal při oddálení na vyšší úroveň. Přemýšlel jsem, jak to udělat, abych mohl načítat obrovské množství parcel najednou. Následně jsem si uvědomil, jak uživatel aplikaci bude používat. Uživatel nikdy nebude potřebovat vidět parcely z takové dálky, když ani nepozná, jaký tvar ta parcela má, natož, když ni nebude schopný ani kliknout. Proto jsem se rozhodl, že do určité úrovně přiblížení bude ukazovat pouze okresy podle katastrálních území a po přiblížení na úroveň, kdy má cenu renderovat parcely, se začnou renderovat ty, co v okně vidím. Na tuto verzi jsem vytvořil branch, protože jsem chtěl zkusit tak verzi bez katastrálních území tak i s nimi, protože původně jsem zamýšlel, že když rozkliknu katastrální území, tak se načtou všechny parcely v něm a potom, když se budu pohybovat v něm, tak se nebudou muset načítat další. V malých okreskách to fungovalo bez problémů, ale v momentě, kdy jsem měl načíst celý Jičín najednou, tak se to načítalo až moc dlouho a celá aplikace se sekala. Takže tuto myšlenku jsem opustil, zkombinoval jsem tyto dvě dohromady a vznikla finální verze renderování. Do určitého zoomu to ukazuje pouze katastrální území, ale po zoomu nad limit se začnou vykreslovat samotné parcely, a to jen ty, které právě vidím. 
* Optimalizací jsem doladil ještě tím, že jsem odstranil funkci, která po každém pohybu kamery znova načítala všechny parcely, a přepsal ji tak, aby parcely, které jsou již načtené, zůstaly načtené a pouze se donačetly ty, které ještě nejsou. 
* Dále jsem vyřešil výpis informací o parcele. Všechna data jsou připravena v databázi, a proto nemusím s importem nic dělat – ulevuje to systému. S tím přišel další problém: buď data poslat dopředu (eager loading), nebo je dotáhnout až na vyžádání při kliknutí (lazy loading). Jelikož většinu dat, kolem 80 procent, tvoří pouze souřadnice, tak krátké texty jako ulice nezabývají tolik místa. Další věc je, že druh pozemku a výměru potřebuji pro filtraci, tak se taky musí načítat hned. Ve finále s více časem a větší aplikací bych ty dva typy loadingu spojil. 
* Dále jsem přemýšlel, co by reálný uživatel potřeboval, a proto jsem přidal i funkci vyhledávání jak podle adresy, tak i podle katastrálního čísla. Pro rychlé a jednoduché hledání jsem v importu přidal adresa_norm, což je adresa bez diakritiky a velkých písmen, takže to databáze nemusí při každém dotazu uživatele za běhu předělávat. Další úspora výkonu je ve vyhledávání udělaná tak, že se neposílají požadavky na vyhledávání po stisku každé klávesy, ale až 120 ms po stisku klávesy(debounce), a pokud uživatel napíše další znak, než se vrátí odpověď, tak se tento starý požadavek hned zruší.
* V mezičase jsem dělal malé grafické úpravy, hlavně tak, aby celá aplikace na webu byla responzivní a fungovala hezky i na mobilu, což jsem na konci taky ověřil. Následně jsem udělal velký branding, kde jsem použil design, který používá Vaše firma na webových stránkách (barva, font, celkové uspořádání). Nejdříve verze obsahovala i jméno a logo firmy, ale kvůli právům jsem to nakonec nepoužil a nahradil logo ikonkou mapy.
## 4. ZÁVĚR A CO BYCH S VÍCE ČASEM ŘEŠIL JINAK
* Aplikace mi zabrala cca 10 hodin čistého času i s hledáním informací a zkoušením různých možnosti. Zadání mě bavilo a každou chvilku práce jsem si užil.
* Překvapilo mě, že i můj nápád s načtením jednoho katastrálního územi najednou nebud dost optimalizovaný a nebude stačit.
* Při rozšíření aplikace na celou Českou republiku bych přešel na MapLibre GL JS a místo dynamického generování GeoJSONu z PHP bych parcely předzpracoval do vektorových dlaždic. Tím by se zmenšila zátěž databáze při posunu mapy a parcely by šlo plynule vykreslovat i při větším oddálení.
* Pohrál bych si s načítáním dat aby se zbytečně nenačítali i malé texty dokud to vážně nepotřebuji.
* Určitě bych si ještě více vyhrál s optimalizací, ale ty největší kroky jsem již udělal.
* Přidal bych přimý proklik na parcelu přimo na ČÚZK pro více informací.
* Graficky doladil.
