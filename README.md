# Vasaras nometņu pārvaldības sistēma

Skolas PHP/MySQL projekts. Repozitorija sakne atbilst servera mapei `mm/VasarasNometne/`. Izstrādes versija; funkcijas nav pilnībā pārbaudītas skolas serverī.

## Failu struktūra

```text
VasarasNometne/
├── index.php                 Publiskā sākumlapa
├── login.php                 Administratora pieslēgšanās un izrakstīšanās
├── administracija.php        Administrācijas panelis
├── gallery_admin.php         Galerijas pārvaldība
├── pieteikties.php           Publiska sākotnējā pieteikuma forma
├── pieteikumi_admin.php      Pieteikumu pārvaldība un vietu statistika
├── zinot_kludu.php           Publiskais kļūdu ziņošanas formulārs
├── kludas_admin.php          Administratora kļūdu ziņojumi
├── attels.php                Pārkodēto attēlu piegāde
├── privatums.php             Privātuma un sīkdatņu politika (melnraksts)
├── db.php                    Datubāzes savienojums
├── secrets.php               Lokāla konfigurācija; NAV GitHub
└── includes/
    └── gallery_upload.php   Attēlu validācija un pārkodēšana
```

Repozitorijā papildus ir `secrets.example.php`, `database/001_gallery.sql`, `database/002_applications.sql`, `database/003_bug_reports.sql`, `docs/` un `.gitignore`. SQL migrācijas, dokumentācija un konfigurācijas paraugs nav jānovieto publiski pieejamajā servera mapē.

## Izvietošana skolas serverī

1. Izveido esošo failu un datubāzes rezerves kopijas **ārpus publiskās vietnes**. Rezerves kopijas ar parolēm vai personas datiem nedrīkst augšupielādēt GitHub.
2. No `feature/repository-setup` zara lejupielādē attiecīgos PHP failus. Ja serverī jau ir vecie `index.php`, `administracija.php` vai `VasarasNometne.php`, vispirms saglabā rezerves kopijas, tad ievieto jaunās versijas **ar augstāk norādītajiem nosaukumiem**.
3. Izveido `includes/` un ievieto tajā `gallery_upload.php`. `gallery_admin.php` un `attels.php` jābūt tajā pašā mapē, kur `index.php`.
4. `secrets.php` jāpaliek lokālam: `db.php` pašlaik ielasa `__DIR__ . '/secrets.php'`. Neaizstāj īsto `secrets.php` ar `secrets.example.php`. Pirms publiskas palaišanas ierobežo pieeju noslēpumiem servera līmenī vai pārvieto failu ārpus web saknes un atbilstoši pielāgo `db.php`.
5. Pēc datubāzes rezerves kopijas pārbaudi `mm_camps.id` tipu/dzini un izpildi `database/001_gallery.sql` (ja galerijas tabulas nav) un `database/002_applications.sql`, kā arī `database/003_bug_reports.sql` **phpMyAdmin SQL sadaļā**. Nekopē SQL failus publiskajā mapē. Nepieciešams MySQL/MariaDB InnoDB, PHP mysqli/mysqlnd; galerijai arī GD un Fileinfo. Vairāk: `docs/gallery-testing.md` un `docs/application-testing.md`.
6. Pārbaudi vietni pārlūkā, izmantojot hostinga faktisko publisko URL. Šobrīd skolas vietnes adrese ir `https://mvg.lv/12ab/mm/VasarasNometne/`. Pārbaudi arī `login.php`, `administracija.php`, `gallery_admin.php`, `pieteikties.php?camp=ID` (esošai, nākotnē sākošai nometnei) un `pieteikumi_admin.php`, kā arī `zinot_kludu.php` un `kludas_admin.php`. Neizmanto īstus bērnu datus. Kļūdu ziņošanas pārbaude: `docs/bug-report-testing.md`.
7. Kad jaunā vietne veiksmīgi pārbaudīta, izņem vecās publiski pieejamās versijas un apmācību failus (`login_nedross.php`, `login_dross.php`, `panelis.php`, `iziet.php`, `hashgen.php`, agrākā `VasarasNometne.php`), ja tie vairs nav vajadzīgi. Nemaini citus projektus, piemēram, `plaukts/`.

## Plūsmu kartējums

`index.php` → nometnes uznirstošais logs → `pieteikties.php?camp=ID` → `mm_applications` → `pieteikumi_admin.php` (statuss).
Administrācija: `login.php` → `administracija.php` → `pieteikumi_admin.php` vai `gallery_admin.php`.
Publiskie attēli: `index.php` → `attels.php?id=...`. Privātuma politika: `privatums.php`.
Galerijas skats: ar 1–3 attēliem nekustīgs, ar 4+ attēliem lēna bezgalīga foto lente pa labi (Pauzēt/Turpināt, samazinātas kustības atbalsts); galerijas testu scenāriji: `docs/gallery-testing.md`.
Kļūdas: jebkuras publiskās lapas saite → `zinot_kludu.php` → `mm_bug_reports` → `kludas_admin.php` (statuss, piezīmes, dzēšana).

Pieslēgšanās lieto `mm_users` un `mm_login_attempts`; sākumlapas saturs un nometnes: `mm_site_content`, `mm_camps`; galerija: `mm_gallery_images`; pieteikumi: `mm_applications`; kļūdu ziņojumi: `mm_bug_reports`.
Jauns un apstiprināts pieteikums rezervē vietu; noraidīts pieteikums vietu atbrīvo. E-pasts, maksājumi un rēķini vēl nav ieviesti.

### Administrācijas pārskats un mazie UX uzlabojumi

- `administracija.php` sadaļā **Nepieciešama uzmanība** rāda jauno pieteikumu skaitu (`status=jauns`) un neatrisināto kļūdu skaitu (`status=jauns` vai `izskatisana`). Noklikšķinot atver atbilstošu filtrēto sarakstu.
- Ja `mm_applications` vai `mm_bug_reports` tabula vēl nav izveidota, paneļa skaitītājs rāda **—**, nevis maldinošu nulli; pārējais panelis joprojām darbojas.
- Sākumlapas informatīvā sīkdatņu paziņojuma aizvēršana ar “Sapratu” tiek atcerēta līdz **180 dienām** pārlūka `localStorage`. Tā nav reklāmas vai analītikas piekrišana; uzvedība aprakstīta `privatums.php`.
- Kļūdu ziņošanas lapas “Atcelt” un atgriešanās saites ved atpakaļ uz sākotnējo atļauto lapu, tostarp nometnes pieteikuma formu ar tās `camp` parametru. Nav atļautas ārējās novirzīšanas adreses.

## Drošības un testu piezīmes

- Repozitorijā nav īstu paroļu vai reālu bērnu datu. Pārbaudes kontus un datus veido atsevišķi serverī.
- Galerijas faili tiek pārkodēti par JPEG un glabāti datubāzē; sākotnējie augšupielādētie faili nav jāsaglabā web mapē.
- Attēlu, bērnu un vecāku datu privātuma politika vēl jāpielāgo faktiskajam datu pārzinim un hostingam. Veselības piezīmes ir sensitīvi dati; skolas prototipā lieto tikai izdomātus testa datus. Pievieno tiesisku pamatu, glabāšanas un dzēšanas politiku, drošības pasākumus pirms reālas datu vākšanas.
- Neapstiprināti pieteikumi pašlaik aizņem vietu; bez e-pasta verifikācijas nav spēcīgas aizsardzības pret ļaunprātīgiem masveida pieteikumiem. Produkcijā nepieciešama papildu pretspama/verifikācijas aizsardzība.
- Kļūdu ziņošanas formā ir tikai sesijas līmeņa iesniegumu limits un slēpts pretspama lauks. Tā nav pietiekama aizsardzība pret automatizētiem uzbrukumiem; pirms reāliem apmeklētājiem jāievieš servera līmeņa ierobežojumi. Kļūdu ziņojumos nedrīkst ievadīt paroles vai sensitīvus datus; datu pārzinis un glabāšanas termiņi jāprecizē.
- Svarīgi: GitHub struktūras un saišu pārbaude **nav** izvietotas PHP/MySQL vietnes funkcionālais tests. Pirms publicēšanas jāveic manuālie testi un drošības pārbaudes.

## Izstrādes zaru kārtība

`main` — stabilā versija; `develop` — integrācija; `feature/repository-setup` — pašreizējais izstrādes zars, vēl nav integrēts `main`. Servera augšupielādei jāizmanto šī zara aktuālie faili, nevis vecās `main` versijas.
