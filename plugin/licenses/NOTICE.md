# Компоненты и обозначения

* Интерфейс перенесён из принятой пользователем сборки Медиатеки A2 test22,
  проекта Alexander Pogromsky / Juniperuscommunus. Код поставщика cbilling,
  его ключи и персональные настройки в Дуплекс не включены.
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

* Для русских логотипов используется общая конфигурация чтения AIOMetadata, опубликованная в [Melange catalog.php](https://github.com/a1d4r/dune-hd-melange/blob/main/plugin/melange/catalog.php). Личные ключи не распространяются.

* TMDb: This product uses the TMDB API but is not endorsed or certified by TMDB.
  Общий ключ чтения приложения включён по прямому разрешению владельца для некоммерческого использования. Условия API TMDb действуют отдельно от MIT на код: <https://developer.themoviedb.org/docs/faq>.
* `plugin/a2/tmdb.png`: утверждённый логотип TMDb, raster derivative of the blue_square_2 logo by Travis Bell; CC BY-SA 4.0, подробности и ссылки в `plugin/licenses/TMDB_LOGO.txt`. Лицензия MIT на код не заменяет лицензию этого изображения и права на товарный знак.

Автор Меланжа — [a1d4r](https://forum.hdtv.ru/index.php?showuser=159671). Сценарий ввода ключа с телефона в Дуплексе сделан по образцу настроек Меланжа; реализация и используемая библиотека QR-кода указаны в README.
