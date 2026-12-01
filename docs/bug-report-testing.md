# Kļūdu ziņošanas sistēma — uzstādīšana un testēšana

## Funkcionalitāte

- Publiska saite **🐛 Ziņot par kļūdu** ir sākumlapas kājenē, reģistrācijas formas galvenē un privātuma lapā.
- `zinot_kludu.php`: kļūdas veids, apraksts (obligāti), atkārtošanas soļi un e-pasts (neobligāti), lapas konteksts.
- `mm_bug_reports`: ziņojuma saturs, konteksts, datumi un statuss.
- `kludas_admin.php`: aizsargāts administrācijas saraksts, ziņojumu statistika, filtri, iekšējās piezīmes, statusa maiņa (jauns → izskatīšanā → atrisināts), neatgriezeniska dzēšana ar apstiprinājumu.
- Pēc publiskas iesniegšanas redzams pateicības ziņojums un numurs. Nekādi e-pasti vai biļešu sistēmas paziņojumi netiek sūtīti.

## Izvietošana

1. Izveido datubāzes rezerves kopiju ārpus publiskās mapes un ārpus GitHub.
2. phpMyAdmin izvēlies **esošo** projekta datubāzi un izpildi `database/003_bug_reports.sql`. Nekopē SQL failu publiskajā servera mapē.
3. No `feature/repository-setup` zara augšupielādē **jaunos** `zinot_kludu.php` un `kludas_admin.php`.
4. Aizstāj serverī `index.php`, `pieteikties.php`, `privatums.php`, `administracija.php`, `pieteikumi_admin.php` un `gallery_admin.php` ar jaunākajām versijām, jo tām pievienota saite un privātuma apraksts.
5. Administrācijas sānu navigācijā atver **Kļūdu ziņojumi**. Atverot to bez pieslēgšanās, lietotājs jānovirza uz `login.php`.
6. Pārbaudi publicēto lapu ar pārlūka un mobilās ierīces skatījumu.

## Testu scenāriji (atzīmē tikai pēc reālas izpildes)

| Tests | Sagaidāmais |
|---|---|
| Publiski atver ziņotāju no sākumlapas | `zinot_kludu.php`, konteksts `index.php` |
| Atver no `pieteikties.php?camp=123` | Lapas konteksts ir `pieteikties.php?camp=123`; nav ārējo URL |
| 0–14 zīmju apraksts | Poga ir pelēka, serveris noraida iesniegumu |
| 15+ zīmju apraksts | Poga kļūst aktīva, ja pārējie lauki derīgi |
| E-pasts nav norādīts | Ziņojumu var iesniegt |
| E-pasts nepareizā formātā | Serveris noraida un saglabā pārējo ievadi |
| Atsūti izdomātu ziņojumu | Jauns ieraksts `mm_bug_reports` ar statusu `jauns`, apstiprinājums ar numuru |
| Pārlādē apstiprinājuma lapu | Nerodas otrs ieraksts (POST/redirect/GET) |
| Ziņojumu teksti satur HTML/JS | Adminā tas ir redzams kā teksts, nevis izpildās |
| Pēc iesniegšanas atkārto uzreiz | Sesijas 45 sekunžu ierobežojums |
| 6 ziņojumi vienā stundā no vienas sesijas | Sesija atļauj ne vairāk kā 5 |
| Admina lapa bez sesijas | Novirza uz `login.php` |
| POST bez CSRF vai ar kļūdainu tokenu | Serveris atbild ar HTTP 403 |
| Admin filtrē statusus | Redzami atbilstošie ziņojumi |
| Admin atzīmē izskatīšanā un atrisināts | Statuss un datumi mainās, parādās saglabāšanas apstiprinājums |
| Admin ievada un saglabā piezīmi | Piezīme atkal redzama pēc pārlādes |
| Admin mēģina saglabāt nemainītu veidlapu | Poga ir pelēka un atspējota ar ieslēgtu JavaScript |
| Admin dzēš testa ziņojumu | Ziņojums un tā e-pasts tiek neatgriezeniski izņemts no DB |
| Pie 360 px platuma | Forma un admina kartītes ir lietojamas bez liekas horizontālas ritināšanas |

## Drošība un atlikušais darbs

- Ziņotāja ierakstam izmanto prepared statements; visi dati HTML izvades vietās tiek escapoti; admina darbībām un publiskajai formai ir CSRF tokens.
- Failu augšupielāde nav atļauta. Tas apzināti samazina drošības riskus; ekrānuzņēmumu pievienošanu var ieviest atsevišķi ar stingru validāciju.
- Ir honeypot lauks un **sesijas** iesniegšanas ierobežojumi (45 sekundes; 5 stundā). Tos var apiet ar jaunu sesiju vai klientu. Pirms publiskas palaišanas nepieciešami servera/hostinga līmeņa ierobežojumi un ļaunprātīgu pieprasījumu aizsardzība.
- Brīvprātīgais e-pasts un ziņojuma saturs var saturēt personas datus. Privātuma politikā jāprecizē datu pārzinis, juridiskais pamats un glabāšanas termiņi, pirms sistēmu izmanto ar reāliem apmeklētājiem. Ziņojumi nedrīkst saturēt paroles, veselības datus vai citus sensitīvus datus.
- Visu ierakstu var dzēst administrācijā, bet jāņem vērā arī datubāzes rezerves kopijas un to glabāšanas termiņi.
- GitHub Actions `php -l` pārbauda sintaksi, nevis reālu MySQL darbību, servera konfigurāciju vai UI.
- Ziņojumi netiek sūtīti uz e-pastu vai ārēju palīdzības dienestu; tie glabājas **tikai** skolā izvietotajā MySQL tabulā.
