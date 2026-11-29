<!-- Source: README.md; SHA256: 527c514a454d9b4ec681584acb901d446da5e6a9e91f04e0b50f515d0dbc4c31 -->

<!-- translations:start -->
[English](../../../README.md) | [简体中文](../zh-CN/README.md) | [हिन्दी](../hi-IN/README.md) | [Español (España)](../es-ES/README.md) | [Español (Latinoamérica)](../es-419/README.md) | [العربية (السعودية)](../ar-SA/README.md) | [Afrikaans](../af-ZA/README.md) | [አማርኛ](../am-ET/README.md) | [العربية (مصر)](../ar-EG/README.md) | [العربية (المغرب)](../ar-MA/README.md) | [বাংলা](../bn-BD/README.md) | [Bosanski](../bs-BA/README.md) | [Deutsch](../de-DE/README.md) | [فارسی](../fa-IR/README.md) | [Filipino](../fil-PH/README.md) | [Français](../fr-FR/README.md) | [Français (Maroc)](../fr-MA/README.md) | [Français (Sénégal)](../fr-SN/README.md) | [Hausa](../ha-NG/README.md) | [עברית](../he-IL/README.md) | [Hrvatski](../hr-HR/README.md) | [Bahasa Indonesia](../id-ID/README.md) | [Igbo](../ig-NG/README.md) | [Italiano](../it-IT/README.md) | [日本語](../ja-JP/README.md) | [한국어](../ko-KR/README.md) | [Malagasy](../mg-MG/README.md) | [मराठी](../mr-IN/README.md) | [Bahasa Melayu](../ms-MY/README.md) | [Nederlands](../nl-NL/README.md) | [Polski](../pl-PL/README.md) | [Português (Brasil)](../pt-BR/README.md) | [Русский](../ru-RU/README.md) | [Kinyarwanda](../rw-RW/README.md) | [Soomaali](../so-SO/README.md) | [Српски](../sr-RS/README.md) | [Svenska](../sv-SE/README.md) | [Kiswahili](../sw-KE/README.md) | [தமிழ்](../ta-IN/README.md) | [తెలుగు](../te-IN/README.md) | [ไทย](../th-TH/README.md) | [Türkçe](../tr-TR/README.md) | [Українська](../uk-UA/README.md) | [اردو](../ur-PK/README.md) | [Tiếng Việt](../vi-VN/README.md) | [isiXhosa](../xh-ZA/README.md) | [Yorùbá](../yo-NG/README.md) | [繁體中文](../zh-TW/README.md) | [isiZulu](README.md)
<!-- translations:end -->

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../../images/logo_dark.png">
    <img src="../../images/logo.png" width="200" height="200" alt="I-plugin ye-SmokePing ye-Cacti: i-cactus egqoke ibheji enegrafu ye-SmokePing">
  </picture>
</p>

# I-plugin ye-SmokePing ye-Cacti

[![CI](https://github.com/somethingwithproof/plugin_smokeping/actions/workflows/plugin-ci-workflow.yml/badge.svg)](https://github.com/somethingwithproof/plugin_smokeping/actions/workflows/plugin-ci-workflow.yml)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](../../../LICENSE)
![PHP >= 8.2](https://img.shields.io/badge/php-%3E%3D8.2-777bb4.svg)
![Cacti >= 1.2.31](https://img.shields.io/badge/cacti-%3E%3D1.2.31-2e7d32.svg)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=coverage)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Security Rating](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Reliability Rating](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
![SmokePing: read-only](https://img.shields.io/badge/smokeping-read--only-6b7280.svg)

I-plugin ye-Cacti 1.2 eletha izilinganiso zokubambezeleka nokulahleka kwamaphakethe ze-SmokePing ku-Cacti njengamadivayisi ajwayelekile, imithombo yedatha, namagrafu. Amagrafu e-smoke abe esehlala eduze kwedivayisi okungelayo, ngaphansi kwezimvume ze-Cacti, futhi i-Thold ne-Maint zingathumela izexwayiso noma zizicindezele. Lena yindlela ezimele eyenzelwe i-Cacti futhi ayiyona ingxenye ye-[SmokePing](https://oss.oetiker.ch/smokeping/), noma ayigunyaziwe yiyo, ababhali bayo bokuqala okunguTobias Oetiker noNiko Tyni. Le plugin ayifaki futhi ayisebenzisi ikhodi ye-SmokePing: ifunda ukucushwa namafayela e-RRD abhalwa yi-SmokePing, futhi izifanekiso zayo zamagrafu zakhelwe ukudweba uchungechunge olufanayo nolwamagrafu e-SmokePing uqobo.

> **Isimo: isathuthukiswa. Imodi yokubuka (isigaba 1) isebenzisiwe ku-`main` (1.0.0-rc.1) ngokuhlunga komqhubi, ukuthumela ngaphandle kwe-CSV, ukutholwa kwe-RRD ezingenamnikazi, ukuhunyushwa kwezexwayiso ze-Thold, ama-hook okuhlanganiswa kohlelo lwemvelo, kanye nokuphindaphinda komqoqi okude.** Le plugin ifunda ukucushwa kwe-SmokePing namafayela e-RRD, ibonisa isimo sawo, idale amadivayisi e-Cacti, imithombo yedatha, namagrafu awo, futhi iphakele i-Thold ne-Maint. Ayibhali lutho ku-SmokePing. Imodi ephethwe (lapho i-plugin ibhala khona ukucushwa kwe-SmokePing) yisigaba sakamuva, ayikaqalwa, futhi ayikho kulokhu kukhishwa. Ukuhlolwa ekufakweni kwangempela nokufaniswa okusondeleyo kwezincazelo zamagrafu ze-SmokePing kusavuliwe ku-milestone 4. Bheka i-[docs/install.md](../../install.md) ukuze uqale.

## Izindima zokufinyelela

| Indawo yokulawula | Ukufinyelela |
| --- | --- |
| SmokePing View | Amakhasi okugada akhona. |
| SmokePing Operator | Ukugada kanye nekhasi le-Operations kanye nokwamukelwa kokuhlukaniswa kwesikhashana komuntu siqu. |
| SmokePing Admin | Ukufinyelela kwe-Operator kanye nokucushwa okukhona nezenzo zokuphatha. |

Ngemuva kokukopisha amafayela okuthuthukisa, vula ikhasi le-Plugins njengomlawuli ukuze ubhalise indawo entsha yokulawula. Yabela indawo ye-Operator ngokucacile ngaphansi kwe-**Configuration > Users** noma amaqembu abasebenzisi. Ukuthuthukiswa kugcinela ama-ID ezindawo zokulawula ze-View ne-Admin ezikhona kanye nezimvume zazo. Ukufinyelela kwe-Admin kudla ifa lokufinyelela kwe-Operator, futhi ukufinyelela kwe-Operator kudla ifa lokufinyelela kwe-View esicelweni ngasinye; lokhu akungezi izimvume ezigciniwe kubasebenzisi noma emaqenjini. Izilungiselelo ze-plugin zidinga nokufinyelela kwe-SmokePing Admin ngaphezu kwemvume ye-Settings ye-Cacti.

Izimvume zamadivayisi ze-Cacti zisakhawulela imigqa nezenzo ezitholakalayo kumsebenzisi ngamunye; izinto ezingabalaziwe zidinga umlawuli. Imininingwane yokungena, ukucushwa, ukubalaza, ukususa nezinye izinguquko zokuphatha kuhlala emakhasini okuphatha. Ukwamukela kuhlala kuphela kuseshini yamanje yomsebenzisi, isikhathi esingeqile ehoreni elilodwa kuphela futhi kuphela uma ukubona okufanayo kusasebenza. Ukubona okusha noma okushintshile kuyakuqeda. Akukaze kumake isilinganiso esehlulekile njengesinempilo noma kucindezele izexwayiso.

## Izithombe-skrini

Kungeniswe kusuka kunethiwekhi ebukhoma ye-SmokePing 2.8.2 kuya ku-Cacti 1.2.31, emahoreni angu-12 edlule. Idivayisi yethagethi ngayinye inegrafu ye-smoke ye-master kanye neyodwa ye-slave ngayinye (`lon1`, `sgp1`), efakwe ngaphansi kwesigaba sayo se-SmokePing esihlahleni samagrafu.

![Ukubukwa kwesihlahla se-Cacti kwethagethi yase-Bangalore: amagrafu e-smoke asuka ku-master nakuma-slave i-lon1 ne-sgp1](../../images/screenshot-tree-asia.png)

![Ukubukwa kwesihlahla se-Cacti kwethagethi yase-London: i-slave i-lon1 esesifundeni esifanayo ibonisa ukubambezeleka kwama-microsecond nge-smoke ebonakalayo](../../images/screenshot-tree-europe.png)

## Kungani

I-SmokePing ilinganisa kahle ukusabalala kokubambezeleka nokulahleka kwamaphakethe, futhi amagrafu ayo e-smoke abonisa ukwehluka okufihlwa yigrafu ye-avareji kuphela. Uma isebenzisana ne-Cacti, ishiya izikhala ezintathu:

- **Ukulawulwa kokufinyelela okuhlukene.** I-CGI ye-SmokePing ayazi lutho ngabasebenzisi be-Cacti, amaqembu, noma izimvume zamadivayisi.
- **Akukho mongo wedivayisi.** Ukubambezeleka nezibali zokuxhumana zedivayisi efanayo kuhlala kumathuluzi ahlukene.
- **Ayikho indlela eya ezexwayisweni ze-Cacti.** I-Thold ne-Maint zisebenza emithonjeni yedatha nakumadivayisi e-Cacti, ngakho-ke izexwayiso ze-SmokePing zicushwa futhi zicindezelwe ngokwehlukana.

Le plugin ivala lezi zikhala ngokumela ithagethi ngayinye ye-SmokePing njengezinto ze-Cacti ezikhomba kumafayela e-RRD akhona e-SmokePing, kanye neqoqo elincane lamanani afingqiwe abuzwayo. Isebenzisa kabusha ukudweba amagrafu kwe-Cacti, izimvume, i-Thold, ne-Maint esikhundleni sokwakha izinhlelo zazo ezihambisanayo. Ukuphindaphinda kokumiswa okugxile ku-poller (`replicate_out`) kuphusha amathebula okucushwa kwe-poller ekude kuyilapho kugcina imodi yasendaweni (poller 1) kanye nama-cache okubuka asemqoqi wendawo kuhlukanisiwe.

## Ububanzi nesimo

| Isigaba | Ububanzi | Ama-milestone | Isimo |
|---|---|---|---|
| 0, ucwaningo | I-matrix yokuhambisana, ukuqinisekiswa kokuziphatha kwemithombo ephezulu, ukuhlolwa kokuthembeka kwegrafu | [M1](https://github.com/somethingwithproof/plugin_smokeping/milestone/1) | Okutholakele ku-`docs/research`; ezinye izinkinga zocwaningo zisavuliwe |
| 1, ukubuka | Ukungeniswa kohlu, amadivayisi e-Cacti, amagrafu e-smoke nawokufingqa, izexwayiso ze-Thold nokuhunyushwa kwezexwayiso, ukucindezelwa yi-Maint, ukubukwa okuhlungiwe, ukuthumela ngaphandle kwe-CSV, ukutholwa kwe-RRD ezingenamnikazi, ama-hook ohlelo lwemvelo | [M2](https://github.com/somethingwithproof/plugin_smokeping/milestone/2), [M3](https://github.com/somethingwithproof/plugin_smokeping/milestone/3), [M4](https://github.com/somethingwithproof/plugin_smokeping/milestone/4) | Kusebenzisiwe; ukuhlolwa kuvuliwe |
| 2, ukuphethwa | Indawo yamagama yokucushwa ephethwe yi-Cacti, amaphrofayili e-probe ye-ICMP ne-TCP, ukubuyekezwa, ukuqinisekiswa, ukulayisha kabusha, ukubuyisela emuva | [M5](https://github.com/somethingwithproof/plugin_smokeping/milestone/5) | Kuhleliwe, akuqalwanga |
| 3, ukude | Imibuzo egxile ku-poller nokuphindaphinda kwethebula le-`replicate_out` kubaqoqi bedatha abakude (`RemoteReplication`); ukuqinisekiswa okuphelele kokusetshenziswa kwe-SmokePing okunabaqoqi abaningi | [M6](https://github.com/somethingwithproof/plugin_smokeping/milestone/6) | Ukuphindaphinda nokugxila ku-poller kusebenzisiwe; ukuqinisekiswa kokusetshenziswa okunabaqoqi abaningi kuvuliwe |

Ukuhamba komsebenzi komqhubi okusetshenzisiwe, imiyalo ye-CLI, nama-hook ohlelo lwemvelo:

- **Uhlu nokuhlunga okuhlosiwe (`smokeping_inventory.php`, `smokeping.php`)**: I-`TargetFilter`, i-`TargetRepository::filteredForPoller()`, i-`InventoryPage`, ne-`ViewPage` zihlanganyela ukusesha (`filter`), i-probe (`probe`), nokuhlukaniswa kwamakhasi ngosayizi okukhethekayo (`rows`: `All`, `25`, `50`, `100`, `200`). I-`InventoryPage` (`smokeping_inventory.php`) yengeza ukuba khona ohlwini (`presence`) nesimo sokumepha (`mapping`), iphoqelela ukubonakala kwedivayisi ku-SQL ngaphambi kokubala ukuze isamba singalokothi siveze amadivayisi afihliwe; i-`ViewPage` (`smokeping.php`) yengeza isimo sobusha (`state`).
- **Ukuthumela ngaphandle kwe-CSV (`smokeping.php?action=export_csv`)**: I-`CsvExporter` isakaza umphumela we-RFC 4180 CRLF wokubuka okuhlungiwe okusebenzayo ngaphansi kwezimvume zedivayisi yomshayeli, ifaka i-apostrophe phambi kwamaseli aqala ngo-`=`, `+`, `-`, `@`, i-tab, noma i-carriage return ukuze ingasebenzi amafomula espredishithi.
- **Ukutholwa kwe-RRD ezingenamnikazi (`smokeping_health.php`)**: I-`OrphanRrdScanner` ne-`HealthCheck::orphanRrds()` zenza ukuhlola okunomkhawulo kwe-mount ye-SmokePing ku-poller yomfundi, zeqa i-`__cgi`, i-`__sortercache`, nezixhumanisi ezingokomfanekiso, bese ziqhathanisa amafayela e-`.rrd` angenamnikazi neziphakamiso ezivuliwe zokuxhuma kabusha.
- **Ukuguqulwa kwe-SmokePing kuya ku-Thold (`smokeping_health.php`, `cli/smokeping.php`)**: I-`TholdTranslator` ne-`TholdGenerator` zifunda izincazelo ze-SmokePing `*** Alerts ***` futhi zihumushele amaphethini asekelwayo okulahleka okulandelanayo abe yimikhawulo elinganayo ye-`loss_pct` ye-Thold ngaphandle kokushintsha amafayela okucushwa kwe-SmokePing. Ukuhamba kwewebhu kusebenzisa ukubuka kuqala kwe-GET (`action=thold_preview`, `HealthPage::renderTholdPreview()`) okulandelwa yi-POST evikelwe yi-CSRF (`action=thold_create`). Amaphethini angasekelwe (izexwayiso ze-RTT, ukwehla kwe-wildcard, amazinga axubekile) ayayekwa ngaphandle kokubhala.
- **I-CLI yomphathi (`cli/smokeping.php`)**: isekela `provision <target path> [--device=ID] [--location=NAME]`, `relink <old target path> <new target path> [--location=NAME]`, `thold-generate <target path> [--alert=NAME] [--apply]`, `size-graphs`, `upgrade-graphs`, `export [--format=yaml|xml] [--file=PATH]`, `import --file=PATH [--format=yaml|xml] [--apply --confirm=PLAN]`, kanye ne-`import-smokeping [--dry-run | --apply --confirm=PLAN] [--file=PATH] [--sections=A,B/C] [--device-per=host|target] [--device-template=ID] [--poller=ID] [--site=ID] [--tree=ID | --tree-name=NAME]`.
- **Ama-hook ohlelo lwemvelo (`setup.php`, `Schema::HOOKS`)**: ibhalisa ama-hook angu-21, okuhlanganisa i-`abilities_register` (`AbilitiesProvider`: `smokeping-list-targets` ne-`smokeping-get-health` ezifundwayo kuphela, ezilawulwa yindawo ye-View ngokumelene ne-ID yomsebenzisi obizayo, ezingabuyisi zimfihlo), i-`doctor_register_checks` (`DoctorChecks`: `smokeping_stale_targets`, `smokeping_freshness_breaches`, `smokeping_orphan_rrds`, `smokeping_config_path`), i-`casc_register_providers` (`CascProvider`: `smokeping` YAML/XML `export`, `validate`, `plan`, ne-`apply` esekelwa yi-`ConfigCodec` ne-`ConfigService`), kanye ne-`replicate_out` (`RemoteReplication`: ukuvumelanisa okugxile ku-poller kwe-`plugin_smokeping_target`, `plugin_smokeping_mapping`, `plugin_smokeping_object`, ne-`plugin_smokeping_relink` kuma-poller akude ane-`poller_id > 1`).

Okungaphandle kobubanzi: injini yezexwayiso ephethwe yi-plugin, injini yokubika, i-daemon noma iphrothokholi yenethiwekhi eyenziwe ngokwezifiso, ukuhlolwa okuphathiwe kwe-HTTP/DNS/service (i-servcheck iyakwenza lokhu), nokubhala kumafayela e-RRD e-SmokePing.

## Izinhloso zokuhambisana

| Ingxenye | Inhloso |
|---|---|
| Cacti | 1.2.31 noma ngaphezulu ku-1.2.x, azikho izichibiyelo zomgogodla |
| PHP | 8.2 noma ngaphezulu; i-`setup.php` ihlala ifundeka ku-8.0 ukuze indawo yokusebenza engasekelwe ithole ukwenqatshwa esikhundleni se-UI ye-Cacti ephukile |
| SmokePing | 2.9.0, 2.8.2, kanye ne-2.7.3 (Ubuntu 22.04 kuphela, kuze kube ngu-2027-06-01) |
| Thold, Maint | Azikho izinguquko ezidingekayo |
| Uchungechunge | 10,000 ngokufaka ngakunye ngama-ping angu-20 kanye nesinyathelo sika-300 s ([ukusebenza](../../performance.md#supported-series-count)) |

## Amadokhumenti

| | |
|---|---|
| [Faka](../../install.md) | Izidingo, ukukhweza okufundeka kuphela kwefolda yedatha ye-SmokePing, ukufakwa, ama-container, izinhlobo ezisekelwe |
| [Sebenzisa](../../operations.md) | Lokho okushiwo yisimo ngasinye nobufakazi baso, ukuhlolwa kwempilo, ukuziphatha lapho okokufaka kwehluleka |
| [Engeza izithagethi ku-Cacti](../../provisioning.md) | Ithagethi eyodwa, amadivayisi amaningi, ukuxhumanisa kabusha, izimvume |
| [Izexwayiso](../../alerting.md) | Amanani afingqiwe, ubude besikhathi se-Thold, ukuphelelwa isikhathi, idatha efika sekwedlule isikhathi, ukudibana nezexwayiso ze-SmokePing, i-Maint |
| [Ifomethi yokucushwa](../../configuration-format.md) | Ukuthekelisa nokungenisa kwe-YAML ne-XML |
| [Ukusekelisa nokubuyisela](../../backup-restore.md) | Okumele kusekeliswe nokuthi ukubuyisela kuqhubeka kanjani |
| [Ukusebenza](../../performance.md) | Izilinganiso zasendaweni nezomgijimi wokukhishwa kuchungechunge oluyi-100, 1,000, no-10,000, kanye nenani lochungechunge elisekelwe: 10,000 ngokufaka ngakunye |
| [Ukuhlola ukwehluleka](../../failure-qualification.md) | Izimo zokwehluleka nokuthi ngasinye sihlolwa kanjani |
| [Ukukhishwa](../../RELEASING.md) | Inqubo yokukhishwa: i-pull request, ithegi esayiniwe, okwenziwa yi-workflow, nendlela yokuqinisekisa umphumela |
| [Ingobo yomlando yokukhishwa](../../release.md) | Inguqulo, i-changelog, kanye nengobo yomlando yokukhishwa |
| [Ukuhlola](../../testing.md) | Amaqoqo okuhlola, lokho okwenziwa yi-CI, kanye neqoqo elibukhoma ngokumelene ne-SmokePing yangempela |

## Umklamo

- I-[docs/PLAN.md](../../PLAN.md) iyipulani ephelele: ukwakheka, amaqiniso emithombo ephezulu encike kuwo (nemithombo), imodeli yesimo, imingcele yezokuphepha, izibalo zokusebenza, ukuhlola, nobungozi.
- I-[docs/decisions/](../../decisions) igcina amarekhodi ezinqumo zokwakheka ezithathiwe kakade.
- I-[docs/REQUIREMENTS.md](../../REQUIREMENTS.md) ibalaza yonke i-ID yemfuneko enkingeni yayo.
- Ukuqinisekiswa kwendawo kuqhuba ukuhlolwa kweyunithi ye-Pest kanye nokuhlolwa komthetho womthombo (`pest --configuration=phpunit.xml`), i-PHPStan Izinga 9 (`CACTI_PATH=<cacti-dir> phpstan analyse -c phpstan.neon --no-progress`), ukuhlolwa kwesintaksi yendawo yokungena (`php -l` ku-`*.php`, `include/*.php`, `scripts/*.php`, `cli/*.php`), nokuhlolwa kokuhumusha (`sh locales/build_gettext.sh --check`). Bheka i-[docs/testing.md](../../testing.md) ukuze uthole amaqoqo okuhlanganiswa nawokuphela-kuya-ekupheleni kwe-container.

```mermaid
flowchart LR
    SP[I-daemon ye-SmokePing] --> RRD[(Amafayela e-RRD)]
    RRD -->|kufundeka kuphela| R[Umfundi ku-poller ye-Cacti eseduze]
    RRD -->|kufundeka kuphela| G[Izifanekiso zamagrafu ze-Cacti]
    R --> SS[Imithombo yedatha yokufingqa ye-script server]
    SS -->|poller_output| T[I-Thold ne-Maint]
    G --> P[Izimvume zamagrafu ze-Cacti]
```

## Indlela umsebenzi olandelwa ngayo

- **Ama-milestone** alandela ama-milestone epulani. Ngayinye inenkinga eyi-epic ebala izinkinga zayo ezingaphansi nobufakazi bokuphuma.
- **Izinkinga** zihlelwe ngethegi: `type: requirement`, `type: research`, `type: decision`, `type: epic`. Izinkinga zezimfuneko zibeka izimfuneko ezinenombolo ezihlolekayo (`REQ-AREA-NNN`) kanye nemibandela yokwamukelwa.
- **Amalebula** aphinde aphathe `area:`, `phase:`, `priority:`, kanye ne-`status:`. Bheka i-[CONTRIBUTING.md](../../../CONTRIBUTING.md#labels).
- [Ibhodi lephrojekthi](https://github.com/users/somethingwithproof/projects/6) libonisa zonke izinkinga kuwo wonke ama-milestone.

## Ukunikela

Funda i-[CONTRIBUTING.md](../../../CONTRIBUTING.md). Ama-commit adinga i-DCO sign-off. Ingxoxo yomklamo yenzeka ezinkingeni; izinqumo ezivuliwe zithwala ilebula elithi `type: decision`.

## Ezokuphepha

Bika ubungozi ngasese; bheka i-[SECURITY.md](../../../SECURITY.md).

## Ilayisensi

I-GNU General Public License v2.0, ilayisensi efanayo neye-Cacti nama-plugin ayo. Bheka i-[LICENSE](../../../LICENSE).
