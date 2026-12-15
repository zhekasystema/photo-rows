<div align="center">

# Photo Rows

**Аккуратные фотографии в статьях: снимки подряд встают парами, одиночные «слева/справа» обтекаются текстом. База не меняется.**<br>
**Tidy photos in posts: consecutive images line up in pairs, single left/right images get text wrap. Post content in the database is untouched.**

![WordPress 6.0+](https://img.shields.io/badge/WordPress-6.0%2B-21759b?logo=wordpress)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php)
![No JS](https://img.shields.io/badge/JavaScript-none-green)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-lightgrey)

[Русский](#русский) · [English](#english)

</div>

---

## Русский

Полезно новостным сайтам и блогам, где в статьях много фото подряд, особенно после переноса со старой CMS: снимки шли столбиком на всю ширину или наползали на текст.

### Что делает

1. Фильтр `the_content` (приоритет 20, после `[caption]` и wpautop) находит подряд идущие «только фото»: `[caption]` и `<figure>`, абзацы `<p>` с одними картинками, отдельные `<img>`. Между ними допустимы пробелы и пустые абзацы.
2. Если в серии набирается хотя бы одна пара, серия оборачивается в `<div class="sg-photos">` — сетку в две колонки. Горизонтальные снимки без явного «слева/справа» занимают всю ширину. Вертикальные и выровненные влево/вправо встают парами, одинокий — по центру.
3. Одиночные `alignleft` и `alignright` остаются плавающими: ширина до 45 %, отступы, `clear` у заголовков.
4. На телефоне всё складывается в одну колонку.

Работает только на выводе: текст записей в базе не меняется, отключение плагина возвращает прежний вид.

### Настройка

- Включено для всех записей. В отдельной записи группировку отключает галочка «Не группировать фото в этой статье» в боковой панели редактора (мета `_sg_photo_rows_off` = `1`).
- Фильтр `sg_pr_enabled` (`$enabled, $post_id`) — включить или выключить программно.
- Стили в `style.css` рассчитаны на темы, где текст записи лежит в `.entry-content` (так в большинстве тем). Если у вашей темы другой класс, поправьте селекторы.
- Префиксы `sg_pr_` и класс `sg-photos` остались от первой версии и сохранены для совместимости.

### Установка

1. Скачайте zip из [Releases](https://github.com/zhekasystema/wp-photo-rows/releases) и установите через «Плагины → Добавить новый → Загрузить», или скопируйте папку `photo-rows` в `wp-content/plugins/`.
2. Активируйте и откройте статью с несколькими фото подряд. Если на сайте кэш страниц, сбросьте его.

### Лицензия

[GPL-2.0-or-later](LICENSE) © 2026 Евгений Федь

---

## English

Handy for news sites and blogs with many photos in a row, especially after migrating from an old CMS.

### What it does

- A `the_content` filter (priority 20) finds runs of photo-only content (`[caption]`, `<figure>`, image-only paragraphs, bare `<img>`) and wraps runs that contain at least one pair into a two-column grid `<div class="sg-photos">`. Landscape photos without explicit alignment span the full width; portrait and left/right-aligned photos pair up; a lone one is centered.
- Single `alignleft` / `alignright` images float with text wrap.
- Everything stacks into one column on phones.
- Output-only: post content in the database is never modified.
- Per-post opt-out checkbox in the editor sidebar (meta `_sg_photo_rows_off`), filter `sg_pr_enabled`.
- `style.css` targets themes that wrap post content in `.entry-content`; adjust selectors for other themes.

The editor text is in Russian.

### Installation

Download the zip from [Releases](https://github.com/zhekasystema/wp-photo-rows/releases) and upload it in Plugins → Add New, or copy the `photo-rows` folder to `wp-content/plugins/`, then activate.

### License

[GPL-2.0-or-later](LICENSE) © 2026 Евгений Федь
