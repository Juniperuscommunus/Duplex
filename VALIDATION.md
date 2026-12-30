# Проверка Дуплекс 1.1.0

За основу взят архив 1.0.9. Проверены сценарии холодного фона, смены выбранного фильма, предварительного ответа, журнала, настроек, карточек, источников, воспроизведения и регистрации. Проверки актуального дерева прошли на PHP 5.3 и PHP 8.4 под Windows; проверен синтаксис 62 PHP-файлов. Linux/Dune-специфичные проверки жизненного цикла отдельно выполняются сборкой GitHub.

Реальную приставку, исходное мигание и регрессии на устройстве проверить не удалось: локальное соединение из среды выполнения было заблокировано. Устранение мигания и работа автообновления непосредственно на Dune требуют проверки. Журнал записывает действия плагина, а не фактическую отрисовку экрана.

## Предыдущие проверки

# Duplex 1.0.8 validation - 2026-12-29

Current code is installed on the test Cinema Duo. Publication is a separate step.
Earlier entries below are historical and do not describe the current installation.

## Confirmed causes and fixes

- Foreground lists previously omitted neighbours absent from native RAM. A single
  detached native-ID batch now resolves those rows, preserves row order and
  namespaces, and passes prepared seeds to original Melange `mel_cpm_fill` and
  `cp_meta.json`. Existing complete native graphics skip redundant provider work.
- Rewarming identical artwork used a wall-clock revision and started another
  redraw. The revision now identifies the actual image tuple. The obsolete
  separate banner/artwork loader was removed. Unchanged header definitions are
  not sent again when lower-card metadata changes.
- Brief native descriptions containing `x` hid full cached overviews. Ribbon,
  card and Melange seed adapters now use one cached text choice and preserve a
  valid earlier overview. No synchronous HTTP lookup was added. A reproducing
  native test failed before the fix and passes after it.
- Movie and series button captions, glyph indices and actions share one table.
  Information is second; trailers are fifth. Play, favourite and seen indices
  remain unchanged. Actual windows were opened on One Battle After Another and
  Fallout, in addition to automated dispatch and rendered-glyph checks.
- Native rows-info epoch changes once to discard old description replies. Image
  files, watch history, provider credentials and favourites are retained.

## Same-device comparison with original installed Melange

Film: The Odyssey, IMDb tt33764258. Both use the same Melange composition server
and ribbon image tuple. Three recordings per condition and implementation.
Screenrecord: 960x540, 3 Mbps; analysis at 30 fps. Focus is detected visually.
Logo: correct pattern correlation above 0.97 and at least 30% final intensity,
confirmed across two frames. Background: final-region mean absolute error below
3 across three frames. Card-ready timing also requires visible card controls;
therefore it is stricter than first visibility of a retained title alone.
One-frame timing precision is approximately 33 ms. ADB command scheduling is
included in card timings and was identical for both implementations.

Cold **image cache**: target composed images were moved aside reversibly and the
application restarted. Catalogues and metadata were retained and prepared by
normal navigation. This is not a fully empty metadata-cache test.

| Condition / implementation | Logo median / worst | Background median / worst | Card-ready median / worst |
| --- | ---: | ---: | ---: |
| Cold images / Melange | 533 / 533 ms | 933 / 967 ms | 674 / 681 ms |
| Cold images / Duplex | 700 / 733 ms | 1033 / 1067 ms | 823 / 829 ms |
| Warm / Melange | 567 / 567 ms | 967 / 967 ms | 561 / 610 ms |
| Warm / Duplex | 633 / 633 ms | 967 / 1000 ms | 520 / 553 ms |

Warm trials retained images and metadata, using the same film and explicit
adjacent-item round trips. Card first-frame detection is used for the variable
frame-rate warm recordings; cold detection used two frames. This limits direct
cold/warm card comparisons to roughly one frame. Early warm attempts selected a
different film after the server reordered its trending list and were discarded.
There is no valid new timed 1.0.5 baseline. Timing samples are not a movie count.

## Hardware observations and limits

Checked representative entries in All, My Collection, Max, Disney+, Netflix,
Prime Video and Apple TV; movie/card return; actor filmography to a new Duplex
card; Dune recommendations and reviews below that card. Max melodrama neighbour
preparation now includes all first ten entries, including A Star Is Born and
Bridget Jones's Baby. Artwork tests use provider-independent routes, including
an unknown future provider. Actor photographs were observed completing in the
background without blocking card entry.

A partial native text repaint was captured in Prime's ribbon and also reproduced
in unmodified installed Melange. It is not claimed resolved. All catalogue items,
all linked folders, a complete empty-metadata timing campaign and RTD1619 hardware
were not exhaustively tested. Playback boundary/offline/reordered-response,
favourite/seen, editor, lifecycle, TV isolation and Android Icons integration are
covered by focused suites; those assertions are not a claim that every physical
scenario was replayed in this session. Previous packages and private rollback
snapshots are retained. User profile data and private Kinopoisk keys must not be
included in published files or new commit metadata.

---

## Multi-service artwork and direct card entry — 2026-12-28 (WIP, not installed)

The user marked Dune .17 busy during investigation. Device interaction stopped.
The changes below exist only in the working source; they are not a verified build,
not installed in the live plugin, and not published as a release or update.

Code changes:
- Replaced the separate warm/warmMany request/cache loop with original Melange
  mel_cpm_fill, judgement, bounded batches, retries, cp_meta reader and writer.
  Necessary original support functions were transferred with source digests and
  a1d4r attribution. Detached-process locking/backoff are host adapters.
- Native list callbacks now all register delivered rows. Initial row delivery,
  current selection, similar entries and person filmographies feed one preparer.
  The row preparer no longer builds full cards or fetches KP data on every focus.
- Removed the first-focus hold of up to 2.5 seconds. Metadata-only enrichment no
  longer starts a background transition; a changed artwork tuple may be upgraded.
- Exact typed IDs are authoritative over a conflicting native year hint.
- Main-row, related and filmography entry points now share direct Duplex opening;
  the complete native playback URL remains in the registry. No full catalogue is
  copied on Enter. Cached native artwork/technical tags/recommendations are kept.
- Synthetic TMDb filmography cards can resolve full Dune recommendations in a
  detached worker only after a typed external ID matches the selected Dune record.

Host verification (Windows PHP, mock firmware fields/transports):
UI suite 173, Melange pipeline suite 72, recommendations 16, v103 suite 15,
v105 suite 34 passed after the final changes. Earlier host passes also cover v1,
v104, v106 and v107. Linux/native lifecycle checks were explicitly skipped on
Windows; they are not claimed passed. No local assertion count is a movie count.

Before the device became busy, one Max transition was recorded as a baseline.
It contains a dark interval while changing artwork. This is one sample, not a
median/worst comparison or a cold-cache qualification. New-device timings, a
paired Melange comparison, Disney+ visual confirmation and native PHP 5.3 checks
remain pending. No new measured speed improvement is claimed.

Required next gate on the free device: stage current source (the old temporary
stage is incomplete), run native regression/lint, install only after those pass,
then measure movie/series entry and artwork timing for Max, Disney+, other online
providers, collection/folders, related and filmographies, with cold/warm runs.
Retain the pre-task source copy and existing installation archives for rollback.

## Missing movie recommendations — 2026-12-28 (unreleased)

Installed the focused fix on test Dune .17. Scrooge had 64 recommendations in
Duplex's detached full Dune response, but no native disk document. Movie cards
used only live native connections/the native disk document; the movie rebuild
also ignored the detached recommendations (series had a separate reader).

- Movie builds and native card enrichment now use the same cached Dune response.
- Brief native records supplement, rather than hide, detached full responses;
  native artwork retains priority. Cached responses must match the Dune ID.
- Missing full recommendations are fetched only by the existing background worker.
- The banner worker no longer overwrites newly populated recommendations with an
  empty previous list. Existing completed card jobs are invalidated once.
- No artwork renderer, ratings layout, playback route or TV patch was changed.

Hardware: Scrooge displayed ten Dune recommendations and its existing KP reviews.
Opened Spirited from that ribbon and returned: Scrooge still had ten entries.
Mulan also displayed its recommendations and reviews after images completed.
These are targeted UI checks, not a full-provider/cold-cache performance claim.

Native PHP 5.3: the new ten-case recommendations test failed against the old
implementation and passed after the fix. Existing UI, Melange, v1, v103, v104,
v105, v106 and v107 suites passed. Tests cover offline full-cache use, brief-cache
merging, identity mismatch, background completion, movie rebuilds and series rows.
All five installed changed PHP files passed native syntax checks.

Pre-change files and the affected Scrooge card were saved privately for rollback.
No new release/archive or auto-update feed was published for this focused fix.

# Comedy regressions reported by user — 2026-12-28 (unreleased)

The earlier 389 automated assertions did not prove that the native GUI applied a prepared reply. The user reproduced failures on Cruella, Roofman, Breadwinner and The French Dispatch in All / Comedy. The French Dispatch was captured with a text title although both the metadata and the composed JPEG were available. The device image-cache copy matched the downloaded composed JPEG: this was not missing artwork.

## Confirmed defects and changes

- A native rows-info reply was returned directly from an ordinary timer. Melange documents that r25 ignores the info payload in that context. The original `mel_srch_rows_clear` function from `view_search.php` has now been copied, with source/hash/author attribution. A requery is used when the first pending panel becomes ready.
- Timer recovery invented a visible folder key from a normalized metadata URL. The native pane belongs to `shell_ext:movies_all`, not the genre JSON URL used to route metadata. Recovery preserves or derives the actual native key; an internal synthetic Melange folder is never exposed to the native GUI.
- Duplex used `info` / `info_facts` for both the ribbon and own card. Upstream own cards use `card` / `card_facts`. The scopes are now separate. An automated ID-intersection test failed before this change and passes afterward. A real Cruella card round trip now preserves the title and description.
- Returning from an own card did not rearm the native browse timer. Actual return context on .17 was captured; rearming was tested by moving left after return and observing the newly selected item in browse state. Native actions are retained, and unrelated/TV contexts are excluded.
- Clearing the current panel after every enrichment produced another fade for the same film. That approach was rejected after a controlled one-time no-logo probe visibly flashed. The probe was removed. Initial unknown metadata is now awaited asynchronously before caching an intermediate panel, with a 2.5-second bounded text fallback. Already published panel revisions are invalidated once for later focus rather than forcing another visible transition. The timeout is not restarted by a requery, and recent source failures use the existing failure cache.

## Actual hardware evidence

On .17, Cruella (index 2), Roofman (4), Breadwinner (5), and The French Dispatch (11) were explicitly selected and their cards opened/closed. All four showed graphical titles on entry and return. This pass used metadata already obtained during diagnosis, and is **not a fully cold metadata test**. The Breadwinner title selected by the source is English. No claim is made that every film/provider has been checked.

A 12.6-second, 8 Mbps screen recording of selection into Cruella was decoded at 30 fps. It shows one ordinary movie-change fade, with no second dip afterward. At 480x270, the unchanged fanart ROI (x=290,y=15,w=175,h=130) had mean RGB brightness 47.11–47.19 from 3 seconds to the end. This is a stability check, not a new complete Melange performance comparison.

Controlled tests cover pending metadata before first publication, arrival of a ready graphical title, bounded fallback, native requery semantics, duplicate invalidation suppression, card/ribbon ID separation, actual folder identity, and timer restoration. The complete native PHP 5.3 regression set passed after updating one old test that still required the erroneous `info_title` own-card ID; it now verifies `card_title`, readable content and absence of network requests. There are 409 numbered assertions plus the firmware integration check. These counts do not stand for checked movies.

## Still not qualified as a release

Fully cold metadata timing across providers remains unverified. Partial text was seen in captures while transitioning between the main ribbon and full genre grid; its actual TV impact and relation to native cached painting remain unresolved. An experimental additional per-folder component namespace/layout adaptation did not improve that capture and was reverted. No new public release or auto-update is published. Previous archives and source snapshots are retained.

# Whole-module Melange transfer — 2026-12-28 (unreleased)

This section describes the current code. Notes below are historical and do not establish current performance.

## Implementation and causes

The earlier partial transfer kept competing native-header wrappers, old rows-info cache identities and per-item render state. Native HTTP TMDb artwork was also rejected by the input adapter. The current native ribbon calls the complete original `mel_catv_info` handler; complete `view_catalog.php`, `view_catalog_info.php` and `cp_meta.php` modules replace extracted header/resident subsets. Neighbor metadata uses the original bounded `mel_cpm_ask_many` loader. Typed source adapters retain Dune movie identities and normalize artwork URLs. Header state uses one small current-selection record; unchanged replies do not redraw. The previous decorator no longer changes native masks/background geometry. A separate neighbor-cache version mismatch (read 6 / write 7) was corrected to avoid repeated background work.

Only resource namespaces, native host bindings, rating logos, technical badges and yellow actor names are adapted. The imported original scalar helpers are retained where needed; Melange private user stores and TV functionality are not imported. The external AIOMetadata composition endpoint is available; its server code is not bundled.

## Actual hardware checks

On Dune .17: all first 20 items in the All/Fantasy ribbon/grid showed graphical titles without first opening their cards. Movie cards and return navigation were checked. Direct Netflix movie and series entry showed graphical titles on first focus. These are visual checks, not a proof for every provider/item. Original Melange and Duplex both show partly visible unselected neighbors at the left edge; the selected frame stayed inside. Extra experimental clipping was reverted after the user accepted this behavior.

## Paired image-cold measurement

One Dune, Odyssey (2026), exact same composed 1920x1080 JPEG in both clients (SHA-256 matched). Three paired runs. The target image cache entry was removed and the app restarted before each run. Metadata and poster thumbnails were already cached; remote server cache state was uncontrolled. This is **cold images with ready metadata**, not a fully cold metadata/startup comparison.

8 Mbps screen recordings were decoded at 30 fps. Timing starts at the first sustained poster-strip movement. Correct-title and fanart regions were compared to a matching final frame; three consecutive frames with mean absolute pixel difference below 3 established arrival. Resolution is about 33 ms per event. Entry routes differ: native genre ribbon versus the first Melange on-disk tile. Plugin-launch time is excluded.

| Client | Title median / worst | Fanart median / worst | Runs |
| --- | --- | --- | --- |
| Duplex current transfer | 1000 / 1067 ms | 1100 / 1133 ms | 3 |
| Melange 0.86.0 | 1000 / 1000 ms | 1100 / 1100 ms | 3 |

Raw title/fanart delays: Duplex 1000/1100, 967/1100, 1067/1133 ms; Melange 1000/1100, 967/1100, 1000/1067 ms. A separate real original-batch request for three movies with an empty isolated metadata cache completed in 269 ms; that is retrieval time, not UI paint time. These results do not establish parity across films, cold metadata, warm browsing or card opening.

## Fresh automated checks

Native PHP 5.3 regression suites passed: current-firmware exact patch/ownership/reset/ARM image helper; lifecycle 25, Melange transfer 65, registration 6, UI/settings/phone/native-ID/TV 148, v1 providers/specials 22, v1.0.3 25, folder lifecycle/native artwork 25, playback/title persistence/filmography 34, v1.0.6 9, v1.0.7 30. Total: 389 numbered assertions plus the firmware integration check. Original `view_catalog_info.php` and `cp_meta.php` hashes match; complete `view_catalog.php` matches after resource-namespace and line-ending normalization. Retired subset files were removed from the isolated test tree before running. The old v1.0.8 local-compositor assertions remain historical; their replacement is `test_melange.php`.

The first integration attempt failed because ADB staging lost executable permissions on the image helpers; staging permissions were restored and the full suite rerun successfully. This was an isolated test-tree issue, not an installed-plugin change.

## Limits and release status

A complete fresh hardware run of every playback boundary, favorite/person/editor action, filmography, similar/review/fact ribbon, provider, TV and Android-icons interaction remains outstanding. Automated coverage is not equivalent to those hardware checks. RTD1619 hardware was not tested. No complete warm/cold-metadata/card-opening comparison is claimed. No ready release or auto-update is published. Previous source and installed-plugin snapshots are preserved for rollback.

## Direct Melange rows correction, 2026-12-28 (unreleased)

Confirmed defects: native TMDb background addresses using HTTP were rejected by the Duplex input adapter, leaving text titles; the native shell retained old rows-info replies by unchanged tile ids; the imported rows action was being replaced with a Duplex header wrapper. HTTP TMDb inputs are now canonicalized to HTTPS before the original image-address functions. The original Melange mode-tagged tile-id functions are imported, with a bridge that changes only the native row-key field and preserves Dune movie ids. The original mel_catv_info_act output is used directly, with no Duplex title overlay. A newly available complete composition can replace an earlier background-only URL.

Actual checks on Dune .17: first selection in My Collection, five neighboring movies, opening a movie and returning; online movie and series rows, rapid left/right browsing, opening Stranger Things and returning. Graphical titles were confirmed for Odyssey, Disclosure Day, Obsession, Caddo Lake, Tenet, Spider-Man: Brand New Day, Russian Doll and Stranger Things. The three installed Melange source files match the source snapshot hashes. Six extracted renderer/mode functions match the original functions after line-ending normalization. No speed-parity claim is made from these visual checks.

Native regression checks passed: firmware patch/reset and ownership, lifecycle, registration, UI/settings/phone/TV guards, playback, providers, folders and filmography. The focused imported-chain suite has 54 checks. Two existing UI assertions were updated to inspect the original Melange background tuple and panel ids instead of the removed overlay. The first-row wrong-header observation in the earlier note is addressed by the native cache mode tagging.

Full release/performance comparison remains pending. No new public release was published for this correction.

## Development Melange port, 2026-12-28 (unreleased)

The client catalog cache, parser, resident tiles, HTTP transport and UI Kit/header functions have been imported. The older 1.0.8 measurements below do not describe this branch. Full new Melange/port timing comparison and the cross-provider visual regression matrix remain incomplete.

Portrait/lower-background check on Dune .17: the seven prepared Odyssey portraits and matching available source/background cache files were temporarily isolated (9 files); image metadata remained. This is a local prepared-image cold check, not an upstream-server cold test. Screen recording was sampled at 10 fps. One opening: all seven portraits stabilized at approximately 1.2-1.4 seconds after the opening command. No median or worst-case population result is claimed. The first seven portraits precede lower-background preparation in the background worker. The lower background was then confirmed as a local ready file; its lookup took 2.88 ms (lookup only, not screen rendering). The eighth portrait, neighboring covers and full dimmed background were visually checked after moving beyond the initial seven.

The original no-op lower-background warmer was replaced with the existing image-cache adapter, using the background URL chosen by the imported client. This is only for Duplex lower ribbons; the main Melange composition does not use a local compositor. Yellow actor names and grey cast label were checked on the actual device. The focused imported-chain suite now contains 44 checks.

Release is blocked pending the full comparison and remaining visual scenarios. An inconsistent first row header was observed once after navigation; it must be reproduced or excluded before release. No ready-release claim is made. Source and installed-plugin backups remain available for rollback.

# Дуплекс 1.0.8 — фактические проверки кандидата

Дата: 28 декабря 2026 года. Статус: тестовый кандидат, не опубликованный релиз.

## Причина задержки и изменение

В 1.0.7 первый показ ждал загрузку исходников и локальную сборку JPEG на ARM.
При отдельном холодном измерении загрузки и подготовки двух фильмов (три повтора)
медиана старого пути составила 1409 мс, оптимизированного локального — 544 мс,
готового серверного JPEG Melange — 283,5 мс. Это время получения файла,
а не время появления на телевизоре. Одной оптимизации локального обработчика
недостаточно: в 1.0.8 основной путь заменён прямым серверным изображением Melange.

Используются те же исходные файлы и URL композиции. Готовый JPEG хранит штатный
загрузчик Дуни. Известный URL возвращается без сетевого ожидания в обработчике
пульта; недостающий адрес разрешается фоновым процессом. Отдельно сохранены
идентичность исходного фанарта и адрес готового кадра. Подготовленный фон карточки
сохраняется при возврате из актёров; догрузка сведений не запускает его повторно.
Локальные/нестандартные изображения используют независимый резервный обработчик.

## Сравнение холодного кэша на одной Дуне

Условия: одна Дуня .17, одна сеть, одинаковые фильмы и те же URL изображений.
Дуплекс: Моя коллекция / Недавно добавленные. Melange: На диске.
Перед каждым из трёх проходов адресно изолировались изображения этих четырёх
фильмов из штатного кэша и кэша Дуплекса. Метаданные каталога, история, ключи
и избранное не очищались. Серверный кэш AIOMetadata не контролируется.
Таким образом, это холодный кэш изображений устройства, а не новый пользователь
с пустой базой метаданных или холодный сервер.

Фильмы: Одиссея (начальный объект), Дьявол носит Prada 2, День разоблачения,
Обсессия. Прямое листание вправо, без предварительного открытия карточек.
Метод: Android screenrecord, извлечение 20 кадров/с, шаг измерения 50 мс.
Начало — первый кадр с новой рамкой; название — 50% и 95% появления правильных
штрихов; фанарт — отличие от конечного кадра менее 2 уровней RGB в правой области.
Метод и координаты приведены в tools/measure_artwork_frames.py.
Два последних перехода исключены симметрично: запись завершилась до надёжного
конечного кадра затухания. Осталось семь переходов на плагин в трёх холодных
проходах. Эталонные кадры просмотрены, пустое изображение не засчитывалось как 0 мс.

| Показатель, мс | Melange медиана / худший | 1.0.8 медиана / худший |
|---|---:|---:|
| Название, 50% появления | 650 / 700 | 800 / 850 |
| Название, 95% появления | 950 / 1000 | 1050 / 1200 |
| Фанарт, завершённый переход | 1000 / 1000 | 1100 / 1250 |

Разница сохраняется: медиана полного появления примерно на 100 мс больше.
Равная скорость не подтверждена. Эти измерения включают callback, штатную
загрузку, сеть и анимацию; отдельно приписывать остаточную разницу сети или
интерфейсу без дополнительной трассировки нельзя. Холодная запись старой 1.0.7
не дала корректного нового названия в окне наблюдения, поэтому её нельзя
подменять прежним сравнением на прогретом кэше или выдуманным числом.

## Выполнено

- 342 автоматических PHP-проверки на компьютере; синтаксис 42 PHP-файлов,
  манифест и проверка публичного пакета прошли.
- 380 проверок в PHP текущей Дуни, включая изолированное применение патчей
  к её прошивке, права, повторную установку, сброс и ссылки раздела ТВ.
- 34 новых проверки серверных URL, пространств идентификаторов,
  фонового разрешения адресов, обновления существующего изображения без
  пересоздания группы, сохранения названия и геометрии текста.
- На .17 установлены исходники 1.0.8. Проверены карточка фильма, переход
  к актёрам, возврат к кнопкам и в ленту: графическое название сохраняется.
- На реальном экране проверены логотипы рейтингов высотой 36 пикселей,
  уменьшенный интервал режиссёр/актёры и описание с line_spacing=5.
- Предыдущие установленные файлы сохранены отдельно для отката.
- После измерений изолированные файлы кэша возвращены без перезаписи новых.
- Дуня переведена в standby; Android сообщает Asleep и Display Power OFF.

## Ограничения кандидата

Полная повторная экранная проверка каждого онлайн-сервиса, всех фильмографий,
истории воспроизведения, порога 98%, границы сезонов, Избранного, Просмотрено,
редактора и рабочего отключения на этой версии не завершена. Автоматические
проверки соответствующих маршрутов не заменяют эти сценарии на телевизоре.
Показ серии с отсутствующими изображениями и позднее обновление внешнего
фонового адреса требуют дополнительной экранной проверки. Все типы лент
пользуются общим резолвером, но одинаковые времена во всех лентах не измерены.
Поэтому сборка не публикуется как проверенный релиз и не включается в обновление.
Старые 1.0.5/1.0.6 не публикуются.

---

## Исторический отчёт 1.0.7

Ниже сохранён отчёт предыдущего кандидата. Его сравнение на прогретом кэше
не подтверждает холодную скорость и не является результатом 1.0.8.

# Дуплекс 1.0.7 — проверка кандидата

Дата: 28 декабря 2026 года. Статус: кандидат, не опубликованный готовый релиз.

## Причины и изменения

Начало сериала: намерение запустить первый эпизод терялось в сериализованном callback выбора поставщика. Исправлен внешний маршрут и вложенный JSON callback. После получения реального каталога выбирается первый доступный эпизод первого положительного сезона; сезон 0 исключён из автоматического начала. Ручной выбор, сохранённая позиция и переход после более 98% сохранены.

Графика: штатный предварительный просмотр ожидал полные связи объекта. Разные этапы меняли адреса локального и удалённого логотипа; подготовка файла после первого показа не обновляла закэшированное штатное описание элемента. Введён общий резолвер с приоритетом Дуня, TMDb, Кинопоиск, постоянный адрес подготовленного изображения с первого показа и отдельный worker. Фанарт, маска и логотип собираются в один JPEG, как в изученной цепочке Melange. Готовая карточка использует тот же локальный JPEG. Привязки отдельных элементов и адресные обновления заголовка не инвалидируют фон ленты. Исходный фанарт хранится отдельно от готового изображения: повторная подача готового CGI-фона на вход композитору исключена.

Используется собственный кэш и готовые исходные изображения штатного кэша Дуни. Запросы дедуплицируются; для отображаемого объекта зарезервирован слот, подготовка соседей не занимает его. Устаревшие активные сетевые обходы прежнего механизма отключены. Неудачный запрос не сохраняет картинку ошибки по постоянному адресу. Для нейтральных чёрных логотипов исправлен контраст, цветовые акценты и прозрачность сохраняются.

## Melange и серверная зависимость

Изучены установленный клиент Melange (catalog.php, view_catalog.php, parse.php) и открытый серверный addon/lib/posterCache/card.ts AIOMetadata, ревизия 3a012fd4ca9f0688b744b7369b750f0e8dcebc59. Автор — a1d4r, ссылки и уведомления приведены в NOTICE.md.

Серверный компонент доступен, но готовый endpoint использует геометрию Melange и ограничения известных логотипов. Дуплекс повторяет последовательность подготовки и кэширования своим локальным ARM-обработчиком с геометрией Дуплекса. Это архитектурная адаптация, а не утверждение о буквальном копировании GPL-сервера. Постоянно работающий компьютер и отдельный сервер композиции не требуются. Получение отсутствующих исходных изображений зависит от их поставщиков.

## Сравнение на одной Дуне

Одинаковая сеть, те же четыре объекта: «Одиссея» (2026), «Дьявол носит Prada 2», «День разоблачения», «Обсессия». Дуплекс: «Моя коллекция / Недавно добавленные». Melange: «На диске». Три перехода вправо, три влево, два повтора: 12 переходов для каждого плагина. Интервал команд 2,2 секунды. Исходные изображения и изображения показа прогреты. Это не замер холодной сети.

Метод: Android screenrecord, 20 кадров в секунду, tools/measure_artwork_frames.py. Начало — первый кадр с новой рамкой выделения. Появление — 50% изменения ярких штрихов правильного нового логотипа; полное проявление — 95%. Готовность фанарта — средняя разница области с установившимся кадром менее 2 уровней RGB. Кадры проверены визуально, включая контраст Prada. Временная дискретность 50 мс.

| Показатель | Melange | Дуплекс 1.0.7 |
|---|---:|---:|
| Появление названия, медиана | 650 мс | 550 мс |
| Появление названия, максимум | 700 мс | 600 мс |
| Полное проявление названия, медиана | 900 мс | 725 мс |
| Полное проявление названия, максимум | 950 мс | 800 мс |
| Установившийся фанарт, медиана | 975 мс | 750 мс |
| Установившийся фанарт, максимум | 1000 мс | 850 мс |

В предварительном прогоне 1.0.7 был выброс 1600 мс; после него сделан повтор окончательной реализации на 12 переходах. Прежнее промежуточное утверждение о равной скорости по четырём переходам не используется как итоговый результат.

Сопоставимого инструментального прогона 1.0.5 в окончательных условиях нет; числовой результат для неё не придуман. Таблица подтверждает только данный сценарий готового кэша и не доказывает отсутствие задержек во всех сервисах и на холодной загрузке.

## Фактические проверки и ограничения

На реальной Дуне подтверждён запуск непросмотренного сериала «11.22.63» через автоматический онлайн-источник: S01E01, без окна выбора сезона и эпизода; состояние player — playing, позиция 27 секунд. После проверки воспроизведение остановлено. Отдельно проверены открытие карточки «Одиссеи» и возврат в ленту: графическое название сохраняется в обоих состояниях. В двух временных профилях PHP построение карточки заняло 338 и 143 мс; это время серверной функции, а не сопоставимый многократный замер времени появления названия на экране. Временная инструментализация удалена из установленного файла и в пакет не входит.

Пройдены 305 проверок на хосте, 343 проверки через PHP установленной прошивки, 42 проверки синтаксиса PHP и 5 тестов Go. Автоматические проверки выполняются на хосте и через PHP установленной прошивки. Тесты порога 98%, границы сезонов, специальных материалов, сериализованных callback и разных пространств идентификаторов — изолированные проверки; они не означают воспроизведения каждого сценария на устройстве. Патчер проверяется с текущими файлами прошивки в отдельном временном каталоге: ровно две изменённые копии, ссылки на штатный ТВ, повторное применение и восстановление.

Не завершён полный ручной прогон всех онлайн-сервисов, всех фильмографий, похожих, холодной загрузки, быстрого листания и всех сочетаний resume. Совместимость с Realtek 1619 на физическом аппарате не проверена. Полная совместимость с «Иконками Андроида» не объявляется подтверждённой только по наличию неповреждённых плиток. По этой причине 1.0.7 не включена в публичный канал автообновления и не объявляется окончательным релизом.

Предыдущая установленная сборка и её файлы сохранены для отката. Записи экрана и подробные журналы находятся в рабочем каталоге проверки и в установочный архив не включаются.

Авторство пользователя: только Juniperus_communus. Личный ключ Кинопоиска не входит в пакет. Сторонние уведомления сохранены.
