<!-- Source: README.md; SHA256: 527c514a454d9b4ec681584acb901d446da5e6a9e91f04e0b50f515d0dbc4c31 -->

<!-- translations:start -->
[English](../../../README.md) | [简体中文](../zh-CN/README.md) | [हिन्दी](../hi-IN/README.md) | [Español (España)](../es-ES/README.md) | [Español (Latinoamérica)](../es-419/README.md) | [العربية (السعودية)](../ar-SA/README.md) | [Afrikaans](../af-ZA/README.md) | [አማርኛ](../am-ET/README.md) | [العربية (مصر)](../ar-EG/README.md) | [العربية (المغرب)](../ar-MA/README.md) | [বাংলা](../bn-BD/README.md) | [Bosanski](../bs-BA/README.md) | [Deutsch](../de-DE/README.md) | [فارسی](README.md) | [Filipino](../fil-PH/README.md) | [Français](../fr-FR/README.md) | [Français (Maroc)](../fr-MA/README.md) | [Français (Sénégal)](../fr-SN/README.md) | [Hausa](../ha-NG/README.md) | [עברית](../he-IL/README.md) | [Hrvatski](../hr-HR/README.md) | [Bahasa Indonesia](../id-ID/README.md) | [Igbo](../ig-NG/README.md) | [Italiano](../it-IT/README.md) | [日本語](../ja-JP/README.md) | [한국어](../ko-KR/README.md) | [Malagasy](../mg-MG/README.md) | [मराठी](../mr-IN/README.md) | [Bahasa Melayu](../ms-MY/README.md) | [Nederlands](../nl-NL/README.md) | [Polski](../pl-PL/README.md) | [Português (Brasil)](../pt-BR/README.md) | [Русский](../ru-RU/README.md) | [Kinyarwanda](../rw-RW/README.md) | [Soomaali](../so-SO/README.md) | [Српски](../sr-RS/README.md) | [Svenska](../sv-SE/README.md) | [Kiswahili](../sw-KE/README.md) | [தமிழ்](../ta-IN/README.md) | [తెలుగు](../te-IN/README.md) | [ไทย](../th-TH/README.md) | [Türkçe](../tr-TR/README.md) | [Українська](../uk-UA/README.md) | [اردو](../ur-PK/README.md) | [Tiếng Việt](../vi-VN/README.md) | [isiXhosa](../xh-ZA/README.md) | [Yorùbá](../yo-NG/README.md) | [繁體中文](../zh-TW/README.md) | [isiZulu](../zu-ZA/README.md)
<!-- translations:end -->

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../../images/logo_dark.png">
    <img src="../../images/logo.png" width="200" height="200" alt="افزونه SmokePing برای Cacti: کاکتوسی که نشان نمودار SmokePing به سینه دارد">
  </picture>
</p>

# افزونه SmokePing برای Cacti

[![CI](https://github.com/somethingwithproof/plugin_smokeping/actions/workflows/plugin-ci-workflow.yml/badge.svg)](https://github.com/somethingwithproof/plugin_smokeping/actions/workflows/plugin-ci-workflow.yml)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](../../../LICENSE)
![PHP >= 8.2](https://img.shields.io/badge/php-%3E%3D8.2-777bb4.svg)
![Cacti >= 1.2.31](https://img.shields.io/badge/cacti-%3E%3D1.2.31-2e7d32.svg)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=coverage)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Security Rating](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Reliability Rating](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
![SmokePing: read-only](https://img.shields.io/badge/smokeping-read--only-6b7280.svg)

یک افزونه Cacti 1.2 که اندازه‌گیری‌های تاخیر و از دست رفتن بسته SmokePing را به‌عنوان دستگاه‌ها، منابع داده و نمودارهای عادی به Cacti می‌آورد. در این حالت، نمودارهای دود در کنار دستگاه مربوط به خود و تحت مجوزهای Cacti قرار می‌گیرند و Thold و Maint می‌توانند برای آن‌ها هشدار صادر کرده و آن‌ها را سرکوب کنند. این افزونه یک پیاده‌سازی مستقل برای Cacti است و بخشی از [SmokePing](https://oss.oetiker.ch/smokeping/) (که نویسندگان اصلی آن Tobias Oetiker و Niko Tyni هستند) نیست و مورد تایید آن قرار ندارد. این افزونه کد SmokePing را در بر ندارد و آن را اجرا نمی‌کند: بلکه پیکربندی و فایل‌های RRD نوشته‌شده توسط SmokePing را می‌خواند و قالب‌های نمودار آن به‌گونه‌ای ساخته شده‌اند که همان سری‌های نمودارهای خود SmokePing را رسم کنند.

> **وضعیت: در حال توسعه. حالت مشاهده (فاز ۱) روی `main` (نسخه 1.0.0-rc.1) همراه با فیلتر کردن اپراتور، خروجی CSV، تشخیص فایل‌های RRD بدون مالک، ترجمه هشدارهای Thold، قلاب‌های یکپارچه‌سازی اکوسیستم و همسان‌سازی جمع‌آوری‌کننده از راه دور پیاده‌سازی شده است.** این افزونه پیکربندی و فایل‌های RRD مربوط به SmokePing را می‌خواند، وضعیت آن‌ها را نمایش می‌دهد، دستگاه‌ها، منابع داده و نمودارهای Cacti را برای آن‌ها ایجاد می‌کند و داده‌ها را در اختیار Thold و Maint قرار می‌دهد. هیچ چیزی در SmokePing نمی‌نویسد. حالت مدیریت‌شده (نوشتن پیکربندی SmokePing توسط افزونه) یک فاز بعدی است که هنوز شروع نشده و در این انتشار وجود ندارد. آزمایش‌های پایلوت روی نصب‌های واقعی و تطبیق نزدیک‌تر با راهنمای نمودار SmokePing همچنان در نقطه عطف ۴ باز هستند. برای شروع به [docs/install.md](../../install.md) مراجعه کنید.

## نقش‌های دسترسی

| قلمرو | دسترسی |
| --- | --- |
| SmokePing View | صفحات نظارت موجود. |
| SmokePing Operator | نظارت به همراه صفحه عملیات و تاییدهای تریاژ شخصی. |
| SmokePing Admin | دسترسی Operator به همراه پیکربندی موجود و اقدام‌های مدیریتی. |

پس از کپی کردن فایل‌های ارتقا، به‌عنوان مدیر صفحه Plugins را باز کنید تا قلمرو جدید ثبت شود. قلمرو Operator را به‌صورت صریح در بخش **Configuration > Users** یا گروه‌های کاربری تخصیص دهید.
ارتقاها شناسه‌ها و مجوزهای اعطاشده قلمروهای View و Admin موجود را حفظ می‌کنند. دسترسی Admin
دسترسی Operator را به ارث می‌برد و دسترسی Operator در هر درخواست دسترسی View را به ارث می‌برد؛
این کار مجوز ذخیره‌شده جدیدی به کاربران یا گروه‌ها اضافه نمی‌کند. تنظیمات افزونه علاوه بر مجوز Settings در Cacti،
به دسترسی SmokePing Admin نیز نیاز دارد.

مجوزهای دستگاه Cacti همچنان سطرها و اقدام‌های در دسترس هر کاربر را محدود می‌کنند؛ اشیای نگاشت‌نشده نیاز به مدیر دارند.
اعتبارنامه‌ها، پیکربندی، نگاشت، حذف و سایر تغییرات مدیریتی
در صفحات مدیریتی باقی می‌مانند. تاییدها فقط در نشست فعلی کاربر،
حداکثر به مدت یک ساعت و تنها تا زمانی که همان مشاهده تازه باقی بماند، دوام دارند.
مشاهدات جدید یا تغییریافته آن‌ها را باطل می‌کنند. آن‌ها هرگز یک اندازه‌گیری ناموفق را
سالم علامت‌گذاری نمی‌کنند و هشدارها را سرکوب نمی‌کنند.

## تصاویر محیط کاربری

واردشده از یک شبکه زنده SmokePing 2.8.2 به Cacti 1.2.31، ۱۲ ساعت گذشته. دستگاه هر هدف دارای یک نمودار دود برای مستر و یک نمودار برای هر اسلیو (`lon1`، `sgp1`) است که در درخت نمودار زیر بخش SmokePing خود ثبت شده‌اند.

![نمای درختی Cacti از هدف بنگلور: نمودارهای دود از مستر و اسلیوهای lon1 و sgp1](../../images/screenshot-tree-asia.png)

![نمای درختی Cacti از هدف لندن: اسلیو lon1 در همان منطقه تاخیر در حد میکروثانیه را با دود قابل مشاهده نشان می‌دهد](../../images/screenshot-tree-europe.png)

## چرا

SmokePing توزیع تاخیر و از دست رفتن بسته را به‌خوبی اندازه‌گیری می‌کند و نمودارهای دود آن نوساناتی را نشان می‌دهند که یک نمودار مبتنی بر میانگین آن‌ها را پنهان می‌کند. اجرای آن در کنار Cacti سه شکاف باقی می‌گذارد:

- **کنترل دسترسی جداگانه.** CGI مربوط به SmokePing هیچ اطلاعی از کاربران، گروه‌ها یا مجوزهای دستگاه Cacti ندارد.
- **نبود زمینه دستگاه.** تاخیر و شمارنده‌های رابط برای یک دستگاه واحد در ابزارهای متفاوتی قرار دارند.
- **نبود مسیر به هشداردهی Cacti.** Thold و Maint روی منابع داده و دستگاه‌های Cacti کار می‌کنند، بنابراین هشدارهای SmokePing به‌طور جداگانه پیکربندی و سرکوب می‌شوند.

این افزونه با نمایش هر هدف SmokePing به‌عنوان اشیای Cacti که به فایل‌های RRD موجود SmokePing اشاره می‌کنند، به همراه مجموعه کوچکی از مقادیر خلاصه نظرسنجی‌شده، این شکاف‌ها را پر می‌کند. به‌جای ساخت نسخه‌های موازی، از نمودارکشی، مجوزها، Thold و Maint خود Cacti استفاده مجدد می‌کند. همسان‌سازی پیکربندی در سطح پویشگر (`replicate_out`) جدول‌های پیکربندی پویشگرهای از راه دور را ارسال می‌کند و در عین حال حالت محلی (پویشگر ۱) و حافظه‌های نهان مشاهده محلی جمع‌آوری‌کننده را ایزوله نگه می‌دارد.

## محدوده و وضعیت

| فاز | محدوده | نقاط عطف | وضعیت |
|---|---|---|---|
| ۰، پژوهش | ماتریس سازگاری، تایید رفتار بالادست، بررسی دقت نمودار | [M1](https://github.com/somethingwithproof/plugin_smokeping/milestone/1) | یافته‌ها در `docs/research`؛ برخی مسائل پژوهشی باز هستند |
| ۱، مشاهده | وارد کردن فهرست دارایی، دستگاه‌های Cacti، نمودارهای دود و خلاصه، هشداردهی Thold و ترجمه هشدارها، سرکوب Maint، نماهای فیلترشده، خروجی CSV، تشخیص RRDهای بدون مالک، قلاب‌های اکوسیستم | [M2](https://github.com/somethingwithproof/plugin_smokeping/milestone/2), [M3](https://github.com/somethingwithproof/plugin_smokeping/milestone/3), [M4](https://github.com/somethingwithproof/plugin_smokeping/milestone/4) | پیاده‌سازی‌شده؛ پایلوت‌ها باز هستند |
| ۲، مدیریت‌شده | فضای نام پیکربندی متعلق به Cacti، پروفایل‌های کاوشگر ICMP و TCP، بازبینی‌ها، اعتبارسنجی، بارگذاری مجدد، بازگشت به عقب | [M5](https://github.com/somethingwithproof/plugin_smokeping/milestone/5) | برنامه‌ریزی‌شده، شروع نشده |
| ۳، از راه دور | پرس‌وجوهای محدود به پویشگر و همسان‌سازی جدول `replicate_out` برای جمع‌آوری‌کننده‌های داده از راه دور (`RemoteReplication`)؛ ارزیابی کامل استقرار SmokePing چندجمع‌آوری‌کننده‌ای | [M6](https://github.com/somethingwithproof/plugin_smokeping/milestone/6) | همسان‌سازی و محدودسازی پویشگر پیاده‌سازی شده است؛ ارزیابی استقرار چندجمع‌آوری‌کننده‌ای باز است |

گردش‌کارهای اپراتور، دستورهای CLI و قلاب‌های اکوسیستم پیاده‌سازی‌شده:

- **فیلتر کردن موجودی و هدف‌ها (`smokeping_inventory.php`، `smokeping.php`)**: کلاس‌های `TargetFilter`، `TargetRepository::filteredForPoller()`، `InventoryPage` و `ViewPage` به‌طور مشترک جستجو (`filter`)، کاوشگر (`probe`) و صفحه‌بندی اختیاری با اندازه صفحه (`rows`: `All`، `25`، `50`، `100`، `200`) را فراهم می‌کنند. `InventoryPage` (`smokeping_inventory.php`) حضور در موجودی (`presence`) و وضعیت نگاشت (`mapping`) را اضافه می‌کند و نمایانی دستگاه را پیش از شمارش در SQL اعمال می‌کند تا مجموع‌ها هرگز دستگاه‌های پنهان را افشا نکنند؛ `ViewPage` (`smokeping.php`) وضعیت تازگی (`state`) را اضافه می‌کند.
- **خروجی CSV (`smokeping.php?action=export_csv`)**: کلاس `CsvExporter` خروجی RFC 4180 با پایان خط CRLF را برای نمای فیلترشده فعال تحت مجوزهای دستگاه فراخواننده ارسال می‌کند و سلول‌هایی که با `=`، `+`، `-`، `@`، تب یا بازگشت به سرخط شروع می‌شوند را برای خنثی‌سازی فرمول‌های صفحه‌گسترده با یک آپاستروف پیشوندگذاری می‌کند.
- **تشخیص RRDهای بدون مالک (`smokeping_health.php`)**: کلاس `OrphanRrdScanner` و متد `HealthCheck::orphanRrds()` یک پویش محدود از مسیر مونت SmokePing روی پویشگر خواننده انجام می‌دهند، از `__cgi`، `__sortercache` و پیوندهای نمادین چشم‌پوشی می‌کنند و فایل‌های `.rrd` بدون مالک را با پیشنهادهای باز اتصال مجدد تطبیق می‌دهند.
- **تبدیل SmokePing به Thold (`smokeping_health.php`، `cli/smokeping.php`)**: کلاس‌های `TholdTranslator` و `TholdGenerator` تعریف‌های `*** Alerts ***` مربوط به SmokePing را می‌خوانند و الگوهای پشتیبانی‌شده از دست رفتن پیاپی بسته را بدون تغییر فایل‌های پیکربندی SmokePing به آستانه‌های معادل `loss_pct` در Thold ترجمه می‌کنند. جریان وب از پیش‌نمایش GET (`action=thold_preview`، `HealthPage::renderTholdPreview()`) و سپس POST محافظت‌شده با CSRF (`action=thold_create`) استفاده می‌کند. الگوهای پشتیبانی‌نشده (هشدارهای RTT، افت وایلدکارد، سطوح ترکیبی) بدون نوشتن نادیده گرفته می‌شوند.
- **رابط خط فرمان مدیر (`cli/smokeping.php`)**: از دستورهای `provision <target path> [--device=ID] [--location=NAME]`، `relink <old target path> <new target path> [--location=NAME]`، `thold-generate <target path> [--alert=NAME] [--apply]`، `size-graphs`، `upgrade-graphs`، `export [--format=yaml|xml] [--file=PATH]`، `import --file=PATH [--format=yaml|xml] [--apply --confirm=PLAN]` و `import-smokeping [--dry-run | --apply --confirm=PLAN] [--file=PATH] [--sections=A,B/C] [--device-per=host|target] [--device-template=ID] [--poller=ID] [--site=ID] [--tree=ID | --tree-name=NAME]` پشتیبانی می‌کند.
- **قلاب‌های اکوسیستم (`setup.php`، `Schema::HOOKS`)**: تعداد ۲۱ قلاب را ثبت می‌کند، از جمله `abilities_register` (`AbilitiesProvider`: فقط‌خواندنی اکید `smokeping-list-targets` و `smokeping-get-health`، محدود به قلمرو View برای شناسه کاربری فراخواننده و بدون بازگرداندن هیچ رازی)، `doctor_register_checks` (`DoctorChecks`: `smokeping_stale_targets`، `smokeping_freshness_breaches`، `smokeping_orphan_rrds`، `smokeping_config_path`)، `casc_register_providers` (`CascProvider`: `export`، `validate`، `plan` و `apply` برای `smokeping` با قالب YAML/XML مبتنی بر `ConfigCodec` و `ConfigService`) و `replicate_out` (`RemoteReplication`: همگام‌سازی محدود به پویشگر برای جدول‌های `plugin_smokeping_target`، `plugin_smokeping_mapping`، `plugin_smokeping_object` و `plugin_smokeping_relink` جهت پویشگرهای از راه دور با `poller_id > 1`).

خارج از محدوده: موتور هشداردهی متعلق به افزونه، موتور گزارش‌دهی، دیمن یا پروتکل شبکه سفارشی، بررسی‌های مدیریت‌شده HTTP/DNS/سرویس (servcheck آن‌ها را پوشش می‌دهد) و نوشتن در فایل‌های RRD مربوط به SmokePing.

## اهداف سازگاری

| مولفه | هدف |
|---|---|
| Cacti | 1.2.31 یا جدیدتر در شاخه 1.2.x، بدون نیاز به وصله هسته |
| PHP | 8.2 یا جدیدتر؛ `setup.php` روی نسخه 8.0 قابل تجزیه باقی می‌ماند تا یک محیط اجرای پشتیبانی‌نشده به‌جای خراب کردن رابط کاربری Cacti، با پیام رد مواجه شود |
| SmokePing | 2.9.0، 2.8.2 و 2.7.3 (فقط Ubuntu 22.04، تا 2027-06-01) |
| Thold، Maint | نیازی به تغییر نیست |
| سری‌ها | ۱۰٬۰۰۰ سری در هر نصب با ۲۰ پینگ و گام ۳۰۰ ثانیه‌ای ([کارایی](../../performance.md#supported-series-count)) |

## مستندات

| | |
|---|---|
| [نصب](../../install.md) | پیش‌نیازها، اتصال فقط‌خواندنی دایرکتوری داده SmokePing، نصب، کانتینرها، نسخه‌های پشتیبانی‌شده |
| [عملیات](../../operations.md) | معنای هر وضعیت و شواهد آن، بررسی‌های سلامت، رفتار هنگام خطای ورودی‌ها |
| [افزودن اهداف به Cacti](../../provisioning.md) | یک هدف، چندین دستگاه، اتصال مجدد، مجوزها |
| [هشداردهی](../../alerting.md) | مقادیر خلاصه، بازه‌های زمانی Thold، کهنگی داده، داده‌های دیررس، همپوشانی با هشدارهای SmokePing، Maint |
| [قالب پیکربندی](../../configuration-format.md) | خروجی گرفتن و وارد کردن با YAML و XML |
| [پشتیبان‌گیری و بازیابی](../../backup-restore.md) | چه چیزهایی باید پشتیبان‌گیری شوند و بازیابی چگونه از سر گرفته می‌شود |
| [کارایی](../../performance.md) | اندازه‌گیری‌های محلی و روی اجراکننده انتشار در ۱۰۰، ۱٬۰۰۰ و ۱۰٬۰۰۰ سری، و تعداد سری پشتیبانی‌شده: ۱۰٬۰۰۰ در هر نصب |
| [ارزیابی خرابی](../../failure-qualification.md) | سناریوهای خرابی و نحوه آزمایش هر یک |
| [انتشار](../../RELEASING.md) | روند انتشار: پول‌ریکوئست، برچسب امضاشده، کارهایی که گردش کار انجام می‌دهد، نحوه تایید نتیجه |
| [آرشیو انتشار](../../release.md) | نسخه، گزارش تغییرات و آرشیو انتشار |
| [آزمایش](../../testing.md) | مجموعه‌های آزمایش، مواردی که CI اجرا می‌کند و مجموعه آزمایش زنده در برابر یک SmokePing واقعی |

## طراحی

- [docs/PLAN.md](../../PLAN.md) طرح کامل است: معماری، حقایق بالادستی که به آن‌ها وابسته است (همراه با منابع)، مدل وضعیت، مرزهای امنیتی، محاسبات کارایی، آزمایش و ریسک‌ها.
- [docs/decisions/](../../decisions) سوابق تصمیم‌گیری معماری را برای انتخاب‌های انجام‌شده نگه می‌دارد.
- [docs/REQUIREMENTS.md](../../REQUIREMENTS.md) هر شناسه نیازمندی را به مسئله مربوط به آن نگاشت می‌کند.
- راستی‌آزمایی محلی شامل آزمون‌های واحد و قوانین منبع Pest (`pest --configuration=phpunit.xml`)، تحلیل PHPStan سطح ۹ (`CACTI_PATH=<cacti-dir> phpstan analyse -c phpstan.neon --no-progress`)، بررسی نحوی نقاط ورود (`php -l` روی `*.php`، `include/*.php`، `scripts/*.php`، `cli/*.php`) و بررسی‌های ترجمه (`sh locales/build_gettext.sh --check`) است. برای مجموعه‌های یکپارچه‌سازی و سرتاسری کانتینری به [docs/testing.md](../../testing.md) مراجعه کنید.

```mermaid
flowchart LR
    SP["دیمن SmokePing"] --> RRD[("فایل‌های RRD")]
    RRD -->|"فقط‌خواندنی"| R["خواننده روی نظرسنج مجاور Cacti"]
    RRD -->|"فقط‌خواندنی"| G["قالب‌های نمودار Cacti"]
    R --> SS["منابع داده خلاصه سرور اسکریپت"]
    SS -->|poller_output| T["Thold و Maint"]
    G --> P["مجوزهای نمودار Cacti"]
```

## نحوه پیگیری کارها

- **نقاط عطف** از نقاط عطف طرح پیروی می‌کنند. هر کدام یک مسئله اپیک دارند که زیرمسئله‌ها و شواهد خروج آن را فهرست می‌کند.
- **مسئله‌ها** بر اساس برچسب دسته‌بندی می‌شوند: `type: requirement`، `type: research`، `type: decision`، `type: epic`. مسئله‌های نیازمندی، نیازمندی‌های شماره‌گذاری‌شده و قابل آزمایش (`REQ-AREA-NNN`) و معیارهای پذیرش را بیان می‌کنند.
- **برچسب‌ها** همچنین شامل `area:`، `phase:`، `priority:` و `status:` هستند. به [CONTRIBUTING.md](../../../CONTRIBUTING.md#labels) مراجعه کنید.
- [تابلوی پروژه](https://github.com/users/somethingwithproof/projects/6) همه مسئله‌ها را در میان نقاط عطف نمایش می‌دهد.

## مشارکت

فایل [CONTRIBUTING.md](../../../CONTRIBUTING.md) را بخوانید. کامیت‌ها به امضای DCO نیاز دارند. بحث‌های طراحی در مسئله‌ها انجام می‌شود؛ تصمیم‌های باز دارای برچسب `type: decision` هستند.

## امنیت

آسیب‌پذیری‌ها را به‌صورت خصوصی گزارش دهید؛ به [SECURITY.md](../../../SECURITY.md) مراجعه کنید.

## مجوز

پروانه عمومی همگانی گنو نسخه ۲.۰، همان مجوز Cacti و افزونه‌های آن. به [LICENSE](../../../LICENSE) مراجعه کنید.
