# Cica

## Telepítés

1. Másold a `cica` mappát egy USB-meghajtóra.
2. Onnan indítsd a `masolo.exe` programot.

A `masolo.exe` a diák gépén már telepített `c:\xampp\htdocs\cica` mappába telepíti az admin alkalmazást, és létrehozza az admin felhasználót.

## Belépés

- Cím: [http://localhost/cica/admin](http://localhost/cica/admin)
- Felhasználó: `admin`
- Jelszó: `12345678`

## API lista és példák

Az admin oldalon részletes API-leírás is van.

## Ha nem lehet képet feltölteni

A képfeltöltéshez a PHP GD bővítményének be kell kapcsolva lennie.

1. **Nyisd meg a `php.ini` fájlt.** Az XAMPP Control Panelben az Apache mellett kattints a **Config** gombra, majd válaszd a **PHP (`php.ini`)** menüpontot.
2. **Keresd meg a GD sort.** Nyomj `Ctrl + F` billentyűt, keress a `gd` szóra, és találd meg a `;extension=gd` sort. Ha nincs ilyen, az extensions szakaszba írd be: `extension=gd`.
3. **Vedd ki a kommentet.** Töröld a sor elején a `;` jelet, hogy így nézzen ki: `extension=gd`.
4. **Mentsd el, és indítsd újra az Apache-t.** Mentsd a `php.ini` fájlt, majd az XAMPP Control Panelben az Apache-nál kattints a **Stop**, utána a **Start** gombra.
