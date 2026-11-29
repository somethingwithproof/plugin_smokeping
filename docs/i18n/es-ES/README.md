<!-- Source: README.md; SHA256: 527c514a454d9b4ec681584acb901d446da5e6a9e91f04e0b50f515d0dbc4c31 -->

<!-- translations:start -->
[English](../../../README.md) | [简体中文](../zh-CN/README.md) | [हिन्दी](../hi-IN/README.md) | [Español (España)](README.md) | [Español (Latinoamérica)](../es-419/README.md) | [العربية (السعودية)](../ar-SA/README.md) | [Afrikaans](../af-ZA/README.md) | [አማርኛ](../am-ET/README.md) | [العربية (مصر)](../ar-EG/README.md) | [العربية (المغرب)](../ar-MA/README.md) | [বাংলা](../bn-BD/README.md) | [Bosanski](../bs-BA/README.md) | [Deutsch](../de-DE/README.md) | [فارسی](../fa-IR/README.md) | [Filipino](../fil-PH/README.md) | [Français](../fr-FR/README.md) | [Français (Maroc)](../fr-MA/README.md) | [Français (Sénégal)](../fr-SN/README.md) | [Hausa](../ha-NG/README.md) | [עברית](../he-IL/README.md) | [Hrvatski](../hr-HR/README.md) | [Bahasa Indonesia](../id-ID/README.md) | [Igbo](../ig-NG/README.md) | [Italiano](../it-IT/README.md) | [日本語](../ja-JP/README.md) | [한국어](../ko-KR/README.md) | [Malagasy](../mg-MG/README.md) | [मराठी](../mr-IN/README.md) | [Bahasa Melayu](../ms-MY/README.md) | [Nederlands](../nl-NL/README.md) | [Polski](../pl-PL/README.md) | [Português (Brasil)](../pt-BR/README.md) | [Русский](../ru-RU/README.md) | [Kinyarwanda](../rw-RW/README.md) | [Soomaali](../so-SO/README.md) | [Српски](../sr-RS/README.md) | [Svenska](../sv-SE/README.md) | [Kiswahili](../sw-KE/README.md) | [தமிழ்](../ta-IN/README.md) | [తెలుగు](../te-IN/README.md) | [ไทย](../th-TH/README.md) | [Türkçe](../tr-TR/README.md) | [Українська](../uk-UA/README.md) | [اردو](../ur-PK/README.md) | [Tiếng Việt](../vi-VN/README.md) | [isiXhosa](../xh-ZA/README.md) | [Yorùbá](../yo-NG/README.md) | [繁體中文](../zh-TW/README.md) | [isiZulu](../zu-ZA/README.md)
<!-- translations:end -->

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../../images/logo_dark.png">
    <img src="../../images/logo.png" width="200" height="200" alt="Complemento SmokePing para Cacti: un cactus con una insignia y un gráfico SmokePing">
  </picture>
</p>

<a id="smokeping-plugin-for-cacti"></a>
# Complemento SmokePing para Cacti

[![CI](https://github.com/somethingwithproof/plugin_smokeping/actions/workflows/plugin-ci-workflow.yml/badge.svg)](https://github.com/somethingwithproof/plugin_smokeping/actions/workflows/plugin-ci-workflow.yml)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](../../../LICENSE)
![PHP >= 8.2](https://img.shields.io/badge/php-%3E%3D8.2-777bb4.svg)
![Cacti >= 1.2.31](https://img.shields.io/badge/cacti-%3E%3D1.2.31-2e7d32.svg)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=coverage)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Security Rating](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
[![Reliability Rating](https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_smokeping&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_smokeping)
![SmokePing: read-only](https://img.shields.io/badge/smokeping-read--only-6b7280.svg)

Un complemento para Cacti 1.2 que incorpora las mediciones de latencia y pérdida de SmokePing como dispositivos, fuentes de datos y gráficos normales de Cacti. Los gráficos de humo aparecen junto al dispositivo al que pertenecen, bajo los permisos de Cacti, y Thold y Maint pueden alertar sobre ellos y suprimirlos. Es una implementación independiente para Cacti, no forma parte de [SmokePing](https://oss.oetiker.ch/smokeping/) ni está respaldada por él; sus autores originales son Tobias Oetiker y Niko Tyni. El complemento no incluye ni ejecuta código SmokePing: lee su configuración y sus archivos RRD, y sus plantillas dibujan las mismas series que los gráficos originales de SmokePing.

> **Estado: en desarrollo. El modo de observación (fase 1) está implementado en `main` (1.0.0-rc.1) con filtrado de operadores, exportación CSV, detección de RRD huérfanos, traducción de alertas Thold, hooks de integración del ecosistema y replicación de recolectores remotos.** El complemento lee la configuración y los archivos RRD de SmokePing, muestra su estado, crea dispositivos, fuentes y gráficos Cacti para ellos, y alimenta Thold y Maint. No escribe nada en SmokePing. El modo gestionado (escritura de configuración SmokePing por el complemento) es una fase posterior, no iniciada y no incluida aquí. Las pruebas piloto en instalaciones reales y un ajuste mayor de la leyenda de los gráficos de SmokePing siguen pendientes en el hito 4. Consulte [docs/install.md](docs/install.md) para empezar.

<a id="access-roles"></a>
## Roles de acceso

| Permiso | Acceso |
| --- | --- |
| SmokePing View | Páginas de supervisión existentes. |
| SmokePing Operator | Supervisión, página de operaciones y acuses personales de investigación. |
| SmokePing Admin | Acceso de operador más configuración y acciones administrativas existentes. |

Después de copiar los archivos de actualización, abra la página Complementos como administrador para registrar el nuevo permiso. Asigne expresamente Operator en **Configuración > Usuarios** o en los grupos de usuarios. Las actualizaciones conservan los identificadores y las concesiones de View y Admin. En cada petición, Admin hereda el acceso Operator y Operator hereda View; esto no añade concesiones almacenadas a usuarios ni grupos. Los ajustes del complemento también requieren SmokePing Admin, además del permiso Ajustes de Cacti.

Los permisos de dispositivos de Cacti siguen limitando las filas y acciones disponibles para cada usuario; los objetos sin asociación requieren un administrador. Credenciales, configuración, asociaciones, eliminación y otros cambios administrativos permanecen en las páginas administrativas. Los acuses solo duran en la sesión del usuario actual, como máximo una hora y mientras la misma observación siga vigente. Las observaciones nuevas o modificadas los invalidan. Nunca marcan como correcta una medición fallida ni suprimen alertas.

<a id="screenshots"></a>
## Capturas de pantalla

Importado desde una red SmokePing 2.8.2 en funcionamiento a Cacti 1.2.31, últimas 12 horas. El dispositivo de cada objetivo tiene un gráfico de humo del maestro y uno por esclavo (`lon1`, `sgp1`), archivados bajo su sección SmokePing en el árbol de gráficos.

![Árbol Cacti del objetivo Bangalore: gráficos de humo del maestro y los esclavos lon1 y sgp1](../../images/screenshot-tree-asia.png)

![Árbol Cacti del objetivo Londres: el esclavo lon1 de la misma región muestra latencia de microsegundos y humo visible](../../images/screenshot-tree-europe.png)

<a id="why"></a>
## Motivo

SmokePing mide bien la distribución de latencia y la pérdida de paquetes; sus gráficos de humo muestran variaciones que oculta un gráfico de medias. Al ejecutarlo junto a Cacti quedan tres carencias:

- **Control de acceso separado.** El CGI de SmokePing no conoce usuarios, grupos ni permisos de dispositivos Cacti.
- **Sin contexto de dispositivo.** La latencia y los contadores de interfaces del mismo dispositivo residen en herramientas distintas.
- **Sin integración con las alertas de Cacti.** Thold y Maint trabajan sobre dispositivos y fuentes Cacti, por lo que las alertas SmokePing se configuran y suprimen aparte.

El complemento cubre esas carencias representando cada objetivo SmokePing mediante objetos Cacti que apuntan a sus archivos RRD existentes, más un pequeño conjunto de valores resumen sondeados. Reutiliza los gráficos, permisos, Thold y Maint de Cacti. La replicación de configuración con ámbito de sondeador (`replicate_out`) distribuye las tablas de configuración de los sondeadores remotos manteniendo aislados el modo local (sondeador 1) y las cachés de observación locales de cada recolector.

<a id="scope-and-status"></a>
## Alcance y estado

| Fase | Alcance | Hitos | Estado |
|---|---|---|---|
| 0, investigación | Matriz de compatibilidad, confirmación del comportamiento original, prototipo de fidelidad de gráficos | [M1](https://github.com/somethingwithproof/plugin_smokeping/milestone/1) | Resultados en `docs/research`; algunas investigaciones siguen abiertas |
| 1, observación | Importación de inventario, dispositivos Cacti, gráficos de humo y resumen, alertas Thold y traducción de alertas, supresión Maint, vistas filtradas, exportación CSV, detección de RRD huérfanos, hooks del ecosistema | [M2](https://github.com/somethingwithproof/plugin_smokeping/milestone/2), [M3](https://github.com/somethingwithproof/plugin_smokeping/milestone/3), [M4](https://github.com/somethingwithproof/plugin_smokeping/milestone/4) | Implementado; pilotos pendientes |
| 2, gestionado | Espacio de configuración propiedad de Cacti, perfiles de sondas ICMP y TCP, revisiones, validación, recarga y reversión | [M5](https://github.com/somethingwithproof/plugin_smokeping/milestone/5) | Previsto, no iniciado |
| 3, remoto | Consultas con ámbito de sondeador y replicación de tablas `replicate_out` para recolectores remotos de datos (`RemoteReplication`); calificación completa de despliegue de SmokePing con múltiples recolectores | [M6](https://github.com/somethingwithproof/plugin_smokeping/milestone/6) | Replicación y ámbito de sondeador implementados; calificación de despliegue con múltiples recolectores pendiente |

Flujos de operador, órdenes CLI y hooks del ecosistema implementados:

- **Filtrado de inventario y objetivos (`smokeping_inventory.php`, `smokeping.php`)**: `TargetFilter`, `TargetRepository::filteredForPoller()`, `InventoryPage` y `ViewPage` comparten búsqueda (`filter`), sonda (`probe`) y paginación opcional por tamaño de página (`rows`: `All`, `25`, `50`, `100`, `200`). `InventoryPage` (`smokeping_inventory.php`) añade presencia en inventario (`presence`) y estado de asignación (`mapping`), aplicando la visibilidad de dispositivos en SQL antes del recuento para que los totales nunca expongan dispositivos ocultos; `ViewPage` (`smokeping.php`) añade estado de actualización (`state`).
- **Exportación CSV (`smokeping.php?action=export_csv`)**: `CsvExporter` transmite salida RFC 4180 con terminación CRLF para la vista filtrada activa bajo los permisos de dispositivo del usuario, anteponiendo un apóstrofo a las celdas que comienzan por `=`, `+`, `-`, `@`, tabulación o retorno de carro para neutralizar fórmulas en hojas de cálculo.
- **Detección de RRD huérfanos (`smokeping_health.php`)**: `OrphanRrdScanner` y `HealthCheck::orphanRrds()` realizan un recorrido acotado del montaje de SmokePing en el sondeador lector, omitiendo `__cgi`, `__sortercache` y enlaces simbólicos, y cruzando los ficheros `.rrd` sin propietario con las propuestas de reasignación abiertas.
- **Conversión de SmokePing a Thold (`smokeping_health.php`, `cli/smokeping.php`)**: `TholdTranslator` y `TholdGenerator` leen las definiciones `*** Alerts ***` de SmokePing y traducen los patrones de pérdida consecutiva admitidos a umbrales equivalentes `loss_pct` de Thold sin modificar los ficheros de configuración de SmokePing. El flujo web usa una vista previa GET (`action=thold_preview`, `HealthPage::renderTholdPreview()`) seguida de un POST protegido por CSRF (`action=thold_create`). Los patrones no admitidos (alertas RTT, decaimiento con comodines, niveles mixtos) se omiten sin escribir.
- **CLI de administración (`cli/smokeping.php`)**: admite `provision <target path> [--device=ID] [--location=NAME]`, `relink <old target path> <new target path> [--location=NAME]`, `thold-generate <target path> [--alert=NAME] [--apply]`, `size-graphs`, `upgrade-graphs`, `export [--format=yaml|xml] [--file=PATH]`, `import --file=PATH [--format=yaml|xml] [--apply --confirm=PLAN]` e `import-smokeping [--dry-run | --apply --confirm=PLAN] [--file=PATH] [--sections=A,B/C] [--device-per=host|target] [--device-template=ID] [--poller=ID] [--site=ID] [--tree=ID | --tree-name=NAME]`.
- **Hooks del ecosistema (`setup.php`, `Schema::HOOKS`)**: registra 21 hooks, incluidos `abilities_register` (`AbilitiesProvider`: `smokeping-list-targets` y `smokeping-get-health` estrictamente de solo lectura, restringidos al ámbito View según el ID de usuario solicitante, sin devolver secretos), `doctor_register_checks` (`DoctorChecks`: `smokeping_stale_targets`, `smokeping_freshness_breaches`, `smokeping_orphan_rrds`, `smokeping_config_path`), `casc_register_providers` (`CascProvider`: `export`, `validate`, `plan` y `apply` YAML/XML para `smokeping` respaldados por `ConfigCodec` y `ConfigService`) y `replicate_out` (`RemoteReplication`: sincronización por sondeador de `plugin_smokeping_target`, `plugin_smokeping_mapping`, `plugin_smokeping_object` y `plugin_smokeping_relink` para sondeadores remotos con `poller_id > 1`).

Fuera de alcance: motor propio de alertas, motor de informes, servicio o protocolo de red personalizado, comprobaciones gestionadas HTTP/DNS/servicios (las cubre servcheck), y escritura en archivos RRD de SmokePing.

<a id="compatibility-targets"></a>
## Objetivos de compatibilidad

| Componente | Objetivo |
|---|---|
| Cacti | 1.2.31 o posterior de 1.2.x, sin parches del núcleo |
| PHP | 8.2 o posterior; `setup.php` sigue siendo interpretable en 8.0 para rechazar un entorno incompatible sin romper la interfaz Cacti |
| SmokePing | 2.9.0, 2.8.2 y 2.7.3 (solo Ubuntu 22.04, hasta 2027-06-01) |
| Thold, Maint | No requieren cambios |
| Series | 10.000 por instalación con 20 pings y paso de 300 s ([rendimiento](docs/performance.md#supported-series-count)) |

<a id="documentation"></a>
## Documentación

| | |
|---|---|
| [Instalar](docs/install.md) | Requisitos, montaje de solo lectura del directorio de datos, instalación, contenedores, versiones admitidas |
| [Operar](docs/operations.md) | Significado y evidencias de cada estado, comprobaciones de salud, comportamiento ante fallos de entradas |
| [Añadir objetivos a Cacti](docs/provisioning.md) | Un objetivo, muchos dispositivos, reasociación, permisos |
| [Alertas](docs/alerting.md) | Valores resumen, duraciones Thold, obsolescencia, datos tardíos, solapamiento con alertas SmokePing, Maint |
| [Formato de configuración](docs/configuration-format.md) | Exportación e importación YAML y XML |
| [Copia y restauración](docs/backup-restore.md) | Qué respaldar y cómo se reanuda tras una restauración |
| [Rendimiento](docs/performance.md) | Mediciones locales y del ejecutor de publicaciones con 100, 1.000 y 10.000 series, y el número admitido: 10.000 por instalación |
| [Calificación de fallos](../../failure-qualification.md) | Escenarios de fallo y pruebas de cada uno |
| [Publicar](../../RELEASING.md) | Procedimiento de publicación: solicitud de cambios, etiqueta firmada, flujo de trabajo y comprobación del resultado |
| [Archivo de publicación](../../release.md) | Versión, historial de cambios y archivo distribuido |
| [Pruebas](../../testing.md) | Suites, ejecución de CI y suite en vivo contra un SmokePing real |

<a id="design"></a>
## Diseño

- [docs/PLAN.md](../../PLAN.md) es el plan completo: arquitectura, hechos originales de los que depende (con fuentes), modelo de estados, límites de seguridad, cálculos de rendimiento, pruebas y riesgos.
- [docs/decisions/](../../decisions) contiene registros de decisiones de arquitectura ya tomadas.
- [docs/REQUIREMENTS.md](../../REQUIREMENTS.md) relaciona cada requisito con su incidencia.
- La verificación local ejecuta pruebas unitarias y reglas de código con Pest (`pest --configuration=phpunit.xml`), análisis PHPStan nivel 9 (`CACTI_PATH=<cacti-dir> phpstan analyse -c phpstan.neon --no-progress`), comprobaciones sintácticas de puntos de entrada (`php -l` en `*.php`, `include/*.php`, `scripts/*.php`, `cli/*.php`) y verificación de traducciones (`sh locales/build_gettext.sh --check`). Consulte [docs/testing.md](../../testing.md) para las suites de integración y de extremo a extremo en contenedor.

```mermaid
flowchart LR
    SP[SmokePing daemon] --> RRD[(RRD files)]
    RRD -->|read-only| R[Reader on the adjacent Cacti poller]
    RRD -->|read-only| G[Cacti graph templates]
    R --> SS[Script server summary data sources]
    SS -->|poller_output| T[Thold and Maint]
    G --> P[Cacti graph permissions]
```

<a id="how-work-is-tracked"></a>
## Seguimiento del trabajo

- Los **hitos** siguen los del plan. Cada uno tiene una incidencia épica con sus subincidencias y pruebas de finalización.
- Las **incidencias** se clasifican mediante `type: requirement`, `type: research`, `type: decision` y `type: epic`. Los requisitos indican condiciones numeradas y comprobables (`REQ-AREA-NNN`) y criterios de aceptación.
- Las **etiquetas** incluyen también `area:`, `phase:`, `priority:` y `status:`. Consulte [CONTRIBUTING.md](../../../CONTRIBUTING.md#labels).
- El [tablero del proyecto](https://github.com/users/somethingwithproof/projects/6) muestra todas las incidencias de los distintos hitos.

<a id="contributing"></a>
## Contribuir

Lea [CONTRIBUTING.md](../../../CONTRIBUTING.md). Los commits requieren la firma DCO. El diseño se debate en las incidencias; las decisiones abiertas llevan la etiqueta `type: decision`.

<a id="security"></a>
## Seguridad

Comunique las vulnerabilidades de forma privada; consulte [SECURITY.md](../../../SECURITY.md).

<a id="license"></a>
## Licencia

Licencia Pública General GNU v2.0, la misma que Cacti y sus complementos. Consulte [LICENSE](../../../LICENSE).
