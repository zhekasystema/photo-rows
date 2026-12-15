<?php
/**
 * Plugin Name: Photo Rows
 * Description: Аккуратные фотографии в статьях: подряд идущие снимки выстраиваются парами (слева и справа, без текста между ними), одиночные «слева/справа» обтекаются текстом, на телефоне всё складывается в колонку. Текст статей в базе не меняется — работает на выводе.
 * Version: 2.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Евгений Федь
 * Author URI: https://github.com/zhekasystema
 * Plugin URI: https://github.com/zhekasystema/wp-photo-rows
 * License: GPL-2.0-or-later
 * Text Domain: photo-rows
 * Update URI: false
 */
defined('ABSPATH') || exit;

define('SG_PR_VERSION', '2.1.0');

/*
 * Как это работает.
 *  1. Фильтр the_content (приоритет 20, после [caption] и wpautop) находит подряд идущие «только фото»:
 *     [caption]/<figure>, <p> с одними картинками, голые <img> (между ними допустимы пробелы и пустые <p>).
 *  2. Если в такой серии набирается хотя бы одна пара — серия оборачивается в <div class="sg-photos">
 *     (CSS-сетка в 2 колонки). Горизонтальные снимки без явного «слева/справа» занимают всю ширину,
 *     вертикальные и явно выровненные влево/вправо встают парами, одинокий — по центру.
 *  3. Одиночные alignleft/alignright остаются плавающими, их оформляет style.css (ширина, отступы, clear у заголовков).
 *  Включено для всех записей; в отдельной записи отключается галочкой в редакторе (мета `_sg_photo_rows_off` = 1).
 *  Срабатывает только на странице записи в основном цикле — ленты (Дзен, Яндекс.Новости, RSS) не затрагиваются.
 */

/** Разобрать HTML и обернуть серии фотографий. Чистая функция — удобно гонять из CLI. */
function sg_pr_process(string $html): string {
	if ($html === '' || stripos($html, '<img') === false) {
		return $html;
	}

	// Картинка (в ссылке или <picture>)
	$unit_re = '(?:<a\b[^>]*>\s*)?(?:<picture\b[^>]*>.*?</picture>|<img\b[^>]*>)(?:\s*</a>)?';
	// Элемент «только фото»: подпись-<figure> или <p> с картинками/<br>/пробелами
	$item_re = '#<figure\b[^>]*>(?:(?!</figure>).)*?<img\b(?:(?!</figure>).)*</figure>'
		. '|<p\b[^>]*>(?:\s|&nbsp;|<br\s*/?>|' . $unit_re . ')*</p>#isu';

	if (!preg_match_all($item_re, $html, $m, PREG_OFFSET_CAPTURE)) {
		return $html;
	}

	// Диапазоны таблиц — фото внутри них не трогаем
	$tables = [];
	if (stripos($html, '<table') !== false && preg_match_all('#<table\b.*?</table>#is', $html, $tm, PREG_OFFSET_CAPTURE)) {
		foreach ($tm[0] as [$tt, $to]) {
			$tables[] = [$to, $to + strlen($tt)];
		}
	}

	// Оставляем только элементы, где есть <img> (пустые <p> — это разделители)
	$items = [];
	foreach ($m[0] as [$text, $off]) {
		foreach ($tables as [$ts, $te]) {
			if ($off >= $ts && $off < $te) {
				continue 2;
			}
		}
		if (stripos($text, '<img') === false) {
			continue;
		}
		if (stripos($text, '<figure') === 0 && preg_match('#<figure\b#i', substr($text, 7))) {
			continue; // вложенные figure — не трогаем
		}
		$items[] = ['text' => $text, 'start' => $off, 'end' => $off + strlen($text)];
	}
	if (!$items) {
		return $html;
	}

	// Склеиваем соседей, между которыми только пробелы / пустые <p>
	$groups = [];
	$cur = [$items[0]];
	for ($i = 1; $i < count($items); $i++) {
		$gap = substr($html, $cur[count($cur) - 1]['end'], $items[$i]['start'] - $cur[count($cur) - 1]['end']);
		if (preg_match('#^(?:\s|&nbsp;|<p\b[^>]*>(?:\s|&nbsp;|<br\s*/?>)*</p>)*$#iu', $gap)) {
			$cur[] = $items[$i];
		} else {
			$groups[] = $cur;
			$cur = [$items[$i]];
		}
	}
	$groups[] = $cur;

	// Собираем результат с конца, чтобы смещения не сбивались
	for ($g = count($groups) - 1; $g >= 0; $g--) {
		$grp = $groups[$g];
		$new = sg_pr_build_group($grp, $unit_re);
		if ($new === null) {
			continue;
		}
		$s = $grp[0]['start'];
		$e = $grp[count($grp) - 1]['end'];
		$html = substr($html, 0, $s) . $new . substr($html, $e);
	}
	return $html;
}

/** Серия → HTML сетки, либо null, если оборачивать нечего. */
function sg_pr_build_group(array $grp, string $unit_re): ?string {
	$units = [];
	foreach ($grp as $it) {
		$t = $it['text'];
		if (stripos($t, '<figure') === 0) {
			$units[] = sg_pr_unit($t, true, $unit_re);
		} else {
			if (preg_match_all('#' . $unit_re . '#isu', $t, $mm)) {
				foreach ($mm[0] as $one) {
					$units[] = sg_pr_unit($one, false, $unit_re);
				}
			}
		}
	}
	if (count($units) < 2) {
		return null;
	}

	// Раскладка по рядам: широкие — на всю ширину, остальные парами
	$out = [];
	$pending = [];
	$pairs = 0;
	$flush = function () use (&$pending, &$out) {
		if (count($pending) === 1) {
			$pending[0]['cls'] = 'solo';
		}
		foreach ($pending as $u) {
			$out[] = $u;
		}
		$pending = [];
	};
	foreach ($units as $u) {
		if ($u['full']) {
			$flush();
			$u['cls'] = 'full';
			$out[] = $u;
		} else {
			$pending[] = $u;
			if (count($pending) === 2) {
				$pairs++;
				$u1 = $pending[0];
				$u2 = $pending[1];
				$u1['cls'] = 'half';
				$u2['cls'] = 'half';
				$out[] = $u1;
				$out[] = $u2;
				$pending = [];
			}
		}
	}
	$flush();
	if ($pairs === 0) {
		return null; // ни одной пары — оставляем как было
	}

	$captioned = false;
	$body = '';
	foreach ($out as $u) {
		if ($u['caption']) {
			$captioned = true;
		}
		$body .= '<div class="sg-photos__item sg-photos__item--' . $u['cls'] . '">' . $u['html'] . '</div>';
	}
	return '<div class="sg-photos' . ($captioned ? ' sg-photos--captioned' : '') . '">' . $body . '</div>';
}

/** Описание одной картинки: ширина/высота, выравнивание, есть ли подпись. */
function sg_pr_unit(string $html, bool $is_figure, string $unit_re): array {
	$open = $is_figure ? (preg_match('#^<figure\b[^>]*>#i', $html, $o) ? $o[0] : '') : '';
	$img = preg_match('#<img\b[^>]*>#i', $html, $im) ? $im[0] : '';
	$aligned = (bool) preg_match('#\balign(?:left|right)\b#i', $open . ' ' . $img);
	$w = preg_match('#\bwidth="(\d+)"#i', $img, $a) ? (int) $a[1] : 0;
	$h = preg_match('#\bheight="(\d+)"#i', $img, $a) ? (int) $a[1] : 0;
	if ((!$w || !$h) && function_exists('wp_get_attachment_metadata') && preg_match('#\bwp-image-(\d+)\b#', $img, $a)) {
		$meta = wp_get_attachment_metadata((int) $a[1]);
		$w = (int) ($meta['width'] ?? 0);
		$h = (int) ($meta['height'] ?? 0);
	}
	// размер неизвестен — считаем широким: вид снимка не меняем
	$landscape = $w > 0 && $h > 0 ? $w > $h : true;
	// Рамка с жёстким соотношением сторон: высота не зависит от того, как браузер считает размер картинки
	$ratio = $w > 0 && $h > 0 ? $w . ' / ' . $h : '3 / 2';
	$html = preg_replace_callback('#' . $unit_re . '#isu', function ($mm) use ($ratio) {
		return '<span class="sg-photos__frame" style="--r:' . $ratio . '">' . $mm[0] . '</span>';
	}, $html, 1);
	return [
		'html'    => $html,
		'caption' => $is_figure && stripos($html, '<figcaption') !== false,
		'full'    => $landscape && !$aligned,
		'cls'     => 'half',
	];
}

/** Включено для всех записей; отключить в одной — мета `_sg_photo_rows_off` = 1 (галочка в редакторе). Фильтр sg_pr_enabled. */
function sg_pr_enabled(int $post_id): bool {
	return (bool) apply_filters('sg_pr_enabled', get_post_meta($post_id, '_sg_photo_rows_off', true) !== '1', $post_id);
}

/** Фильтр: только страница записи, основной цикл, не лента, только для записей с включённой меткой. */
function sg_pr_filter($content) {
	if (is_feed() || is_admin() || !is_singular('post') || !in_the_loop() || !is_main_query() || !sg_pr_enabled((int) get_the_ID())) {
		return $content;
	}
	return sg_pr_process((string) $content);
}
add_filter('the_content', 'sg_pr_filter', 20);

/** Стили — только на страницах записей. */
add_action('wp_enqueue_scripts', function () {
	if (!is_singular('post') || !sg_pr_enabled((int) get_queried_object_id())) {
		return;
	}
	$file = __DIR__ . '/style.css';
	wp_enqueue_style('photo-rows', plugins_url('style.css', __FILE__), [], file_exists($file) ? (string) filemtime($file) : SG_PR_VERSION);
}, 30);

/* ── Галочка в редакторе записи ── */
add_action('add_meta_boxes_post', function () {
	add_meta_box('photo-rows', 'Фото в статье', 'sg_pr_metabox', 'post', 'side', 'default');
});

function sg_pr_metabox(WP_Post $post): void {
	wp_nonce_field('sg_pr_save', 'sg_pr_nonce');
	$off = get_post_meta($post->ID, '_sg_photo_rows_off', true) === '1';
	echo '<label style="display:block;margin-bottom:8px"><input type="checkbox" name="sg_photo_rows_off" value="1"' . checked($off, true, false) . '> <strong>Не группировать фото в этой статье</strong></label>';
	echo '<p class="description" style="margin:0 0 6px">По умолчанию фото, идущие подряд, сами встают парами в две колонки (подписи остаются под фото). Широкие горизонтальные — на всю ширину. Галочка отключает это для статьи.</p>';
	echo '<p class="description" style="margin:0 0 6px"><strong>Слева и справа рядом:</strong> у двух подряд идущих фото выберите в редакторе «Слева» и «Справа» — текст между ними не вклинится.</p>';
	echo '<p class="description" style="margin:0">Одиночное фото «Слева»/«Справа» обтекается текстом. На телефоне всё идёт в столбик. Смотрите «Предпросмотр» после сохранения.</p>';
}

add_action('save_post_post', function (int $post_id) {
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
		return;
	}
	if (!isset($_POST['sg_pr_nonce']) || !wp_verify_nonce(wp_unslash($_POST['sg_pr_nonce']), 'sg_pr_save') || !current_user_can('edit_post', $post_id)) {
		return;
	}
	if (!empty($_POST['sg_photo_rows_off'])) {
		update_post_meta($post_id, '_sg_photo_rows_off', '1');
	} else {
		delete_post_meta($post_id, '_sg_photo_rows_off');
	}
});
