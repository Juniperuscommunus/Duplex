# Компоненты и обозначения

* Интерфейс перенесён из принятой пользователем сборки Медиатеки A2 test22,
  проекта Juniperus_communus. Код поставщика cbilling,
  его ключи и персональные настройки в DuPlex не включены.
* QR Code for PHP5, Copyright (c) 2009 Kazuhiko Arase, MIT. Исходные уведомления
  сохранены в `plugin/lib/qr`; текст MIT поставляется с плагином.
* ARM-обработчик изображений написан на Go, использует стандартную библиотеку.
  Её уведомление находится в `plugin/licenses/GO_LICENSE.txt`.
* Иконка плагина предоставлена пользователем; при переводе WebP в PNG сохранены
  все пиксели. Дополнительный бейдж не используется.
* Изображения IMDb и Кинопоиска служат обозначением источника данных. MIT на код
  не передаёт права на чужие товарные знаки или данные фильмов. Обозначение
  Кинопоиска использует предоставленный пользователем Wikimedia-файл:
  <https://commons.wikimedia.org/wiki/File:Kinopoisk_colored_square_icon.svg>.
* Файлы прошивки Dune не распространяются. Плагин взаимодействует с установленной
  прошивкой и сторонними API; права на их содержимое принадлежат правообладателям.

* Для части сведений может использоваться конфигурация Melange из [catalog.php](https://github.com/a1d4r/dune-hd-melange/blob/main/plugin/melange/catalog.php). Личные ключи не распространяются.

* TMDb: This product uses the TMDB API but is not endorsed or certified by TMDB.
  Общий ключ чтения приложения включён по прямому разрешению владельца для некоммерческого использования. Условия API TMDb действуют отдельно от MIT на код: <https://developer.themoviedb.org/docs/faq>.
* `plugin/a2/tmdb.png`: утверждённый логотип TMDb, raster derivative of the blue_square_2 logo by Travis Bell; CC BY-SA 4.0, подробности и ссылки в `plugin/licenses/TMDB_LOGO.txt`. Лицензия MIT на код не заменяет лицензию этого изображения и права на товарный знак.

Автор Меланжа — [a1d4r](https://forum.hdtv.ru/index.php?showuser=159671). Сценарий ввода ключа с телефона в DuPlex сделан по образцу настроек Меланжа; реализация и используемая библиотека QR-кода указаны в README.


Current development branch reuses Melange 0.86.0 client code under MIT.

Upstream: https://github.com/a1d4r/dune-hd-melange
Author: a1d4r — https://forum.hdtv.ru/index.php?showuser=159671
Copyright (c) 2026 Aidar Garikhanov <a1d4r@yandex.ru>

Complete client modules: view_catalog.php, view_catalog_info.php, cp_meta.php,
catalog.php, kit.php, kit_comp.php, kit_layout.php, kit_tokens.php, kit_font.php,
gcomps.php, font_w.php, net.php and http_client.php. Scalar parsers and host
helpers are extracted from their upstream modules. The original LICENSE is
included in plugin/lib/vendor/melange/LICENSE. UPSTREAM.json records source
hashes and the limited host/resource/rating/technical adaptations.

The native ribbon calls the original selection handler. Neighbor metadata uses
the original bounded batch loader. Duplex host bindings retain its own playback,
favorites, TV isolation and lower ribbons; Melange private user stores are not
imported. Retired partial header/resident implementations have been removed.

Melange's external AIOMetadata artwork compositor is not required for DuPlex fanart. The source URL is obtained from Dune data or cache and can point to a third-party host. Titles are rendered as text.

For the optional franchise row, verbatim mel_cm_time from card_meta.php, mel_cm_parts_tiles and mel_cm_parts_key from card_more.php, and mel_oc_poster_rows from view_card_rows.php are included in franchise_parts.php. A DuPlex adapter obtains collection metadata from TMDb asynchronously; the original Melange collection server is not copied. The upstream MIT notice remains in the vendor directory. Content, service and trademark terms apply separately from MIT on the plugin.

The original `mel_srch_rows_clear` function from Melange view_search.php is also
copied verbatim (apart from line endings) into host_bindings.php. Its source hash
is recorded in UPSTREAM.json. The native Duplex adapter uses the source clear-and-
requery path before first publication; updates to an already displayed complete
panel are marked stale once for a later focus using the native invalidate_cache
flag. The own-card page/facts scopes follow mel_oc_kit_page in view_card_kit.php.
No server source is included.


Additional Melange cache transfer (work in progress): the unchanged cp_meta.php
now supplies the complete mel_cpm_fill request/retry/cache path. cache_support.php
contains verbatim functions from settings_files.php, card_meta.php, continue.php
and main.php by a1d4r. UPSTREAM.json records each source and function digest.
Duplex-specific parts are typed native-ID adapters, a detached-process lock and
pause persistence, and native row/card entry points. Foreign Melange history and
library stores remain unconnected; Duplex retains its own playback and favorites.
