# Vasaras nometņu pārvaldības sistēma

Skolas PHP/MySQL projekts. Repozitorija sakne atbilst servera mapei `mm/VasarasNometne/`. Izstrādes versija; funkcijas nav pilnībā pārbaudītas skolas serverī.

## Failu struktūra

```text
VasarasNometne/
├── index.php                 Publiskā sākumlapa
├── login.php                 Administratora pieslēgšanās un izrakstīšanās
├── administracija.php        Administrācijas panelis
├── gallery_admin.php         Galerijas pārvaldība
├── attels.php                Pārkodēto attēlu piegāde
├── privatums.php             Privātuma un sīkdatņu politika (melnraksts)
├── db.php                    Datubāzes savienojums
├── secrets.php               Lokāla konfigurācija; NAV GitHub
└── includes/
    └── gallery_upload.php   Attēlu validācija un pārkodēšana
```

Repozitorijā papildus ir `secrets.example.php`, `database/001_gallery.sql`, `docs/` un `.gitignore`. SQL migrācijas, dokumentācija un konfigurācijas paraugs nav jānovieto publiski pieejamajā servera mapē.

## Izvietošana skolas serverī

1. Izveido esošo failu un datubāzes rezerves kopijas **ārpus publiskās vietnes**. Rezerves kopijas ar parolēm vai personas datiem nedrīkst augšupielādēt GitHub.
2. No `feature/repository-setup` zara lejupielādē attiecīgos PHP failus. Ja serverī jau ir vecie `index.php`, `administracija.php` vai `VasarasNometne.php`, vispirms saglabā rezerves kopijas, tad ievieto jaunās versijas **ar augstāk norādītajiem nosaukumiem**.
3. Izveido `includes/` un ievieto tajā `gallery_upload.php`. `gallery_admin.php` un `attels.php` jābūt tajā pašā mapē, kur `index.php`.
4. `secrets.php` jāpaliek lokālam: `db.php` pašlaik ielasa `__DIR__ . '/secrets.php'`. Neaizstāj īsto `secrets.php` ar `secrets.example.php`. Pirms publiskas palaišanas ierobežo pieeju noslēpumiem servera līmenī vai pārvieto failu ārpus web saknes un atbilstoši pielāgo `db.php`.
5. Pēc datubāzes rezerves kopijas pārbaudi `mm_camps.id` tipu/dzini un izpildi `database/001_gallery.sql` **phpMyAdmin SQL sadaļā**, nevis kopē SQL failu publiskajā mapē. Nepieciešams MySQL/MariaDB InnoDB; PHP GD, Fileinfo un mysqli/mysqlnd. Vairāk: `docs/gallery-testing.md`.
6. Pārbaudi vietni pārlūkā, izmantojot hostinga faktisko publisko URL. Ja `mm` ir URL ceļa daļa, sākumlapa var būt `/mm/VasarasNometne/`; citādi tā būs atbilstošajā `VasarasNometne/` adresē. Pārbaudi arī `login.php` (pieslēgšanās), `administracija.php` (administrācija) un `gallery_admin.php` (galerija).
7. Kad jaunā vietne veiksmīgi pārbaudīta, izņem vecās publiski pieejamās versijas un apmācību failus (`login_nedross.php`, `login_dross.php`, `panelis.php`, `iziet.php`, `hashgen.php`, agrākā `VasarasNometne.php`), ja tie vairs nav vajadzīgi. Nemaini citus projektus, piemēram, `plaukts/`.

## Plūsmu kartējums

`index.php` → `login.php` → `administracija.php` → `gallery_admin.php`.
Publiskie attēli: `index.php` → `attels.php?id=...`.
Privātuma politika: `privatums.php`.

Pieslēgšanās lieto `mm_users` un `mm_login_attempts`; sākumlapas saturs un nometnes: `mm_site_content`, `mm_camps`. Galerijai papildus nepieciešama `mm_gallery_images`. Pieteikumu un e-pasta automatizācijas funkcijas vēl nav pabeigtas.

## Drošības un testu piezīmes

- Repozitorijā nav īstu paroļu vai reālu bērnu datu. Pārbaudes kontus un datus veido atsevišķi serverī.
- Galerijas faili tiek pārkodēti par JPEG un glabāti datubāzē; sākotnējie augšupielādētie faili nav jāsaglabā web mapē.
- Attēlu un kontaktpersonu privātuma politika vēl jāpielāgo faktiskajam datu pārzinim un hostingam.
- Svarīgi: GitHub struktūras un saišu pārbaude **nav** izvietotas PHP/MySQL vietnes funkcionālais tests. Pirms publicēšanas jāveic manuālie testi un drošības pārbaudes.

## Izstrādes zaru kārtība

`main` — stabilā versija; `develop` — integrācija; `feature/repository-setup` — pašreizējais izstrādes zars, vēl nav integrēts `main`. Servera augšupielādei jāizmanto šī zara aktuālie faili, nevis vecās `main` versijas.
