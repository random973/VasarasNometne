# Pieteikšanās sistēma — uzstādīšana un pārbaudes

## Kas ir ieviests

- Publiskā nometnes popup poga atver `pieteikties.php?camp=ID`.
- Formas lauki: aizbildņa vārds, e-pasts, tālrunis, bērna vārds un vecums, neobligātas aprūpes/alergiju piezīmes.
- Lauku pārbaude serverī, kļūdu ziņas pie laukiem, ievades saglabāšana kļūdas gadījumā.
- Iesniegums iegūst statusu `jauns`, to glabā `mm_applications`; POST → Redirect → GET pēc veiksmīgas iesniegšanas.
- `jauns` un `apstiprinats` aizņem vietu; `noraidits` atbrīvo vietu.
- `pieteikumi_admin.php`: kopskaits, katras nometnes aizņemtās/brīvās vietas, filtrēšana pēc nometnes/statusa, statusa maiņa. Automātiska e-pasta sūtīšana un rēķini NAV ieviesti.
- Vienā nometnē nedrīkst būt vairāk aktīvu pieteikumu nekā `capacity`; pārbaudes notiek transakcijā ar `mm_camps` rindas bloķēšanu.

## SQL / izvietošana

1. Saglabā privātu datubāzes rezerves kopiju **ārpus** GitHub un publiskā servera.
2. Pārbaudi `mm_camps.id` tipu (`INT UNSIGNED`) un InnoDB.
3. phpMyAdmin izvēlies esošo projekta datubāzi un izpildi `database/002_applications.sql`. Šo .sql nevajag augšupielādēt publiskajā vietnes mapē.
4. FileZilla pārcel jaunākās `index.php` un `administracija.php` versijas; pievieno `pieteikties.php` un `pieteikumi_admin.php` tajā pašā mapē. `db.php` un `secrets.php` ceļi nav jāmaina.
5. Ja SQL migrācija nav izpildīta, publiskā pieteikšanās netiks atļauta; administrācija var rādīt datubāzes kļūdu. Pārbaudi SQL izpildi pirms testiem.
6. Pieteikumu pārvaldība ir pieejama no `administracija.php` sānu izvēlnes.

## Manuālie testi — rezultātus pieraksti tikai pēc testēšanas

| Tests | Sagaidāmais |
|---|---|
| Nometne publicēta un sākas nākotnē, vietas ir pieejamas | Aktīva poga, forma atveras |
| Nometne nav publicēta vai ir sākusies | Pieteikties nevar |
| Pareiza forma ar izdomātiem datiem | `mm_applications` ir jauns ieraksts; redzams apstiprinājums, bet nav e-pasta |
| Trūkst obligāta lauka | Serveris noraida; pie lauka kļūda un pārējā ievade saglabāta |
| Nederīga e-pasta adrese, tālrunis, vecums ārpus nometnes robežām | Serveris noraida |
| Alerģiju/aprūpes piezīmes tukšas | Pieteikums ir derīgs |
| Iesniegta HTML/JS virkne laukos | Nekas netiek izpildīts, adminā tiek atveidots kā teksts |
| Otro reizi identiski dati tai pašai nometnei | Dublikāts tiek noraidīts |
| Nometnei 1 vieta: divi dažādi pieteikumi, arī vienlaikus | Tikai viens aktīvs pieteikums; vietu skaits 0 |
| Noraidi pieteikumu | Statuss mainās, parādās 1 brīva vieta |
| Noraidītu pieteikumu mēģini atjaunot pilnā nometnē | Sistēma nepieļauj pārpildi |
| Apstiprini jaunu pieteikumu | Statuss izmainās, brīvo vietu skaits nemainās |
| Adminā filtrē pēc nometnes un statusa | Redzami tikai atbilstošie pieteikumi |
| Mēģini atvērt admina lapu bez sesijas | Novirza uz `login.php` |
| Nepareizs / trūkstošs CSRF tokens | POST noraidīts |
| Ar pieteikumiem mēģini samazināt capacity zem aizņemto vietu skaita | Redzama kļūda, vietu limits netiek samazināts |
| Ar pieteikumiem mēģini dzēst nometni | Dzēšana netiek izpildīta; saglabājas pieteikumi |
| Pārbaude mobilajā 360 px skatā | Formas un saraksti lietojami bez horizontālas ritināšanas |

## Svarīgas robežas un drošības brīdinājums

- Šis ir **skolas prototips**. NEIEVADI īstus bērnu personas vai veselības datus, kamēr nav saskaņots datu pārzinis, tiesiskie pamati (veselības datiem arī GDPR 9. pants), glabāšanas laiks, hostinga drošība, dzēšanas/apstrādes process un privātuma politika. Pieteikšanās ekrānā ir attiecīgs brīdinājums.
- Pieteikumu tabulā aprūpes piezīmes šobrīd glabājas nešifrētas. Datubāzes piekļuvei jābūt ierobežotai, kā arī rezerves kopijām jābūt aizsargātām. Produkcijas risinājumam izvērtē šifrēšanu, piekļuves tiesības un datu dzēšanas politiku.
- Nav ieviesta e-pasta verificēšana, SMTP, rēķini, maksājumu integrācija, publiska atcelšanas saite, pilna dalībnieka anketa vai spēcīga pretspama aizsardzība. Sesijas intervāls un slēptais lauks nav pietiekami pret automatizētiem ļaunprātīgiem pieteikumiem.
- Tā kā `jauns` aizņem vietu, ļaunprātīgi vai kļūdaini pieteikumi var aizpildīt visas vietas. Pirms īstas publiskas palaišanas vajadzīgs verificēšanas vai manuālas atbrīvošanas/termiņa mehānisms.
- Servera laiks var ietekmēt pieļaujamo nometnes sākuma datumu.
- PHP/GD/MySQL darbība jāpārbauda skolas serverī; GitHub kods nav tas pats, kas sekmīgi izpildīts dzīvajā vidē.
