<?php
declare(strict_types=1);

function layout(string $title, string $body, array $o = []): string
{
    $admin = is_admin();
    $site = (string) cfg('title');
    $full = $title === '' ? $site : $title . ' - ' . $site;
    $head = '';
    if (!empty($o['noindex']) || cfg('noindex')) {
        $head .= '<meta name="robots" content="noindex">';
    }
    if (!empty($o['canonical'])) {
        $head .= '<link rel="canonical" href="' . e($o['canonical']) . '">';
    }
    if (!empty($o['desc'])) {
        $head .= '<meta name="description" content="' . e($o['desc']) . '">';
    }
    foreach (['prev', 'next'] as $rel) {
        if (!empty($o[$rel])) {
            $head .= '<link rel="' . $rel . '" href="' . e($o[$rel]) . '">';
        }
    }
    $nav = '<a href="' . e(url('/tags/cloud')) . '">' . t('nav.tags') . '</a><a href="' . e(url('/feed/atom')) . '">' . t('nav.rss') . '</a>';
    if ($admin) {
        $n = (int) q('SELECT COUNT(*) FROM links WHERE flagged=1')->fetchColumn();
        $nav .= '<a href="' . e(url('/admin/shaare')) . '">' . t('nav.add') . '</a>'
            . '<a href="' . e(url('/admin/tools')) . '">' . t('nav.admin') . ($n ? ' <b class="count" title="' . t('nav.flagged_title') . '">' . $n . '</b>' : '') . '</a>'
            . '<form method="post" action="' . e(url('/admin/logout')) . '">' . csrf_field() . '<button class="linklike">' . t('nav.logout') . '</button></form>';
    } else {
        $nav .= '<a href="' . e(url('/login')) . '" rel="nofollow">' . t('nav.login') . '</a>';
    }
    $banner = '';
    if ($admin && function_exists('update_available') && ($up = update_available()) !== null) {
        $banner = '<p class="banner">' . t('update.banner', ['version' => e($up['version']), 'current' => e(APP_VERSION)]) . ' '
            . '<a href="' . e($up['url']) . '" target="_blank" rel="noopener noreferrer">' . t('update.banner_link') . '</a></p>';
    }
    $search = '<form class="search" method="get" action="' . e(url('/')) . '" role="search">'
        . '<input type="search" name="searchterm" value="' . e($o['term'] ?? '') . '" placeholder="' . t('search.placeholder') . '" aria-label="' . t('search.label') . '">'
        . '<button>' . t('search.submit') . '</button></form>';
    // page épurée (ajout d'un lien, fenêtre du bookmarklet) : ni en-tête ni pied de page
    $min = !empty($o['minimal']);
    $theme = '<span class="theme" role="group" aria-label="' . t('theme.label') . '" hidden><button type="button" value="light" aria-label="' . t('theme.light') . '" title="' . t('theme.light_short') . '"><svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10zm0-5a1 1 0 0 1 1 1v1.5a1 1 0 1 1-2 0V3a1 1 0 0 1 1-1zm0 16.5a1 1 0 0 1 1 1V21a1 1 0 1 1-2 0v-1.5a1 1 0 0 1 1-1zM21 11a1 1 0 1 1 0 2h-1.5a1 1 0 1 1 0-2H21zM4.5 11a1 1 0 1 1 0 2H3a1 1 0 1 1 0-2h1.5zm13.9-5.9a1 1 0 0 1 0 1.4l-1 1a1 1 0 1 1-1.4-1.4l1-1a1 1 0 0 1 1.4 0zM7 16.9a1 1 0 0 1 0 1.5l-1 1a1 1 0 0 1-1.5-1.5l1-1a1 1 0 0 1 1.5 0zm11.4.1a1 1 0 0 1 0 1.4l-1 1a1 1 0 0 1-1.4-1.5l1-1a1 1 0 0 1 1.4 0zM7 5.1a1 1 0 0 1 0 1.5L6 7.6A1 1 0 0 1 4.6 6.2l1-1a1 1 0 0 1 1.4 0z"/></svg></button><button type="button" value="dark" aria-label="' . t('theme.dark') . '" title="' . t('theme.dark_short') . '"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 3a9 9 0 1 0 9 9c0-.46-.03-.92-.1-1.36a5.5 5.5 0 0 1-7.54-7.54A9.1 9.1 0 0 0 12 3z"/></svg></button><button type="button" value="auto" aria-label="' . t('theme.auto') . '" title="' . t('theme.auto_short') . '"><svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M4 5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-5v2h3a1 1 0 1 1 0 2H8a1 1 0 1 1 0-2h3v-2H6a2 2 0 0 1-2-2V5zm2 0v9h12V5H6z"/></svg></button></span>';
    $header = $min ? '' : '<header class="top"><a class="brand" href="' . e(url('/')) . '">' . e($site) . '</a>' . $search . '<nav>' . $nav . '</nav>' . $theme . '</header>';
    $footer = $min ? '' : '<footer class="foot">' . e($site) . ' · <a href="' . e(url('/feed/atom')) . '">Atom</a> · <a href="' . e(url('/feed/rss')) . '">RSS</a>'
            . '<br>Crafted with ❤️ in 🇧🇪 by <a href="https://iooner.io/" rel="noopener">iooner</a> - '
            . '<a href="https://github.com/iooner/Shaarlite" rel="noopener">GitHub</a>'
            . '<br>' . t('footer.inspired', [
                'shaarli' => '<a href="https://github.com/shaarli/Shaarli" rel="noopener">Shaarli</a>',
                'sauvage' => '<a href="https://sebsauvage.net/" rel="noopener">Sébastien Sauvage</a>',
                'contributors' => '<a href="https://github.com/shaarli/Shaarli/graphs/contributors" rel="noopener">' . t('footer.contributors') . '</a>',
            ])
            . '</footer>';
    return '<!doctype html><html lang="' . e((string) cfg('lang', 'fr')) . '"' . (!empty($o['close']) ? ' data-close' : '') . '><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($full) . '</title>' . $head
        . '<link rel="stylesheet" href="' . e(asset_url('/style.css')) . '">'
        . (($ac = accent_colors()) ? '<link rel="stylesheet" href="' . e(url('/custom.css', ['v' => substr(md5(implode($ac)), 0, 8)])) . '">' : '')
        . '<link rel="icon" type="image/svg+xml" href="' . e(asset_url('/logo.svg')) . '">'
        . '<link rel="icon" type="image/png" sizes="180x180" href="' . e(asset_url('/icon.png')) . '">'
        . '<link rel="apple-touch-icon" href="' . e(asset_url('/icon.png')) . '">'
        . '<script src="' . e(asset_url('/site.js')) . '"></script>'
        . (string) cfg('head_code', '')
        . '<link rel="alternate" type="application/atom+xml" title="' . e($site) . '" href="' . e(url('/feed/atom')) . '">'
        . '<link rel="search" type="application/opensearchdescription+xml" title="' . e($site) . '" href="' . e(url('/open-search')) . '">'
        . '</head><body' . ($min ? ' class="minimal"' : '') . '>' . $header . $banner . '<main>' . $body . '</main>' . $footer . '</body></html>';
}

function fmt_date(int $ts): string
{
    return date('d/m/Y H:i', $ts);
}

/** Texte brut -> HTML sûr, avec URL cliquables et retours à la ligne. */
function rich_text(string $s): string
{
    $h = e($s);
    $h = preg_replace_callback('~\bhttps?://(?:(?!&quot;|&#039;|&lt;|&gt;)[^\s<])+~i', function ($m) {
        $u = rtrim($m[0], '.,;:!?)');
        return '<a href="' . $u . '" rel="noopener nofollow">' . $u . '</a>' . substr($m[0], strlen($u));
    }, $h) ?? $h;
    return nl2br($h, false);
}

function short_url_label(string $u): string
{
    $u = preg_replace('~^https?://(www\.)?~i', '', $u) ?? $u;
    return mb_strlen($u) > 80 ? mb_substr($u, 0, 79) . '…' : $u;
}

function archive_url(array $l): string
{
    return 'https://web.archive.org/web/' . date('YmdHis', (int) $l['created']) . '/' . $l['url'];
}

function state_label(?string $s): string
{
    return match ($s) {
        'ok' => t('check.state.ok'), 'dead' => t('check.state.dead'),
        'dns' => t('check.state.dns'), 'error' => t('check.state.error'),
        'soft' => t('check.state.soft'), 'blocked' => t('check.state.blocked'),
        'skipped' => t('check.state.skipped'), default => (string) $s,
    };
}

/** Tag marqueur : un lien qui le porte a eu sa description ou ses tags complétés par une IA. Affiché comme un pictogramme. */
const AI_TAG = '.ia-review';

function render_link(array $l, bool $admin, string $back = '/'): string
{
    $isHttp = valid_http_url($l['url']);
    $tags = '';
    $ai = false;
    foreach (array_filter(explode(' ', $l['tags'])) as $t) {
        if (strcasecmp($t, AI_TAG) === 0) {
            $ai = true; // montré par le pictogramme, pas dans la liste des tags
            continue;
        }
        if (is_hidden_tag($t)) {
            if ($admin) { // tag réservé : affiché seulement une fois connecté, dans un style discret
                $tags .= '<a class="tag hid" href="' . e(url('/', ['searchtags' => $t])) . '" title="' . t('tag.reserved_title') . '">' . e($t) . '</a>';
            }
            continue;
        }
        $tags .= '<a class="tag" href="' . e(url('/', ['searchtags' => $t])) . '">' . e($t) . '</a>';
    }
    $newtab = cfg('links_new_tab') ? ' target="_blank" rel="noopener noreferrer"' : ' rel="noopener"';
    $hits = $isHttp && cfg('count_hits', 1) && ($admin || cfg('public_hits', 0)) ? (int) ($l['hits'] ?? 0) : 0;
    $h = '<article class="link' . ($l['private'] ? ' private' : '') . ($admin && $l['flagged'] ? ' flagged' : '') . ($ai && $admin ? ' ai' : '') . ($hits ? ' hit' : '') . '">'
        . ($hits ? '<span class="hits" title="' . t($hits > 1 ? 'link.hits_other' : 'link.hits_one', ['n' => $hits]) . '">'
            . '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M12 2.5a6 6 0 0 1 6 6v7a6 6 0 0 1-12 0v-7a6 6 0 0 1 6-6zm0 4v4"/></svg>'
            . $hits . '</span>' : '')
        . ($ai && $admin ? '<a class="aimark" href="' . e(url('/', ['searchtags' => AI_TAG])) . '" title="' . t('link.ai_title') . '" aria-label="' . t('link.ai_label') . '">'
            . '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 1.5a1.6 1.6 0 0 1 .9 2.9V6H17a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3h4.1V4.4A1.6 1.6 0 0 1 12 1.5zM7 8a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1H7zm2.2 2.6a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm5.6 0a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zM9 15.2h6v1.3H9v-1.3zM1.5 11.5h1.6v4H1.5v-4zm19.4 0h1.6v4h-1.6v-4z"/></svg></a>' : '')
        . '<h2><a href="' . e(link_href($l)) . '"' . ($isHttp ? $newtab . (cfg('count_hits', 1) ? ' data-hit="' . e($l['shorturl']) . '"' : '') : ' rel="noopener"') . '>' . e($l['title']) . '</a></h2>';
    if ($isHttp) {
        $h .= '<p class="url">' . e(short_url_label($l['url'])) . '</p>';
    }
    if ($l['description'] !== '') {
        $h .= '<div class="desc">' . rich_text($l['description']) . '</div>';
    }
    $h .= '<footer><a class="perma" href="' . e(url('/shaare/' . $l['shorturl'])) . '" title="' . t('link.perma_title') . '">'
        . '<time datetime="' . e(date('c', (int) $l['created'])) . '">' . e(fmt_date((int) $l['created'])) . '</time></a>';
    if ($l['private']) {
        $h .= '<span class="badge">' . t('link.private_badge') . '</span>';
    }
    if ($isHttp) {
        $h .= '<a href="' . e(archive_url($l)) . '"' . (cfg('links_new_tab') ? ' target="_blank" rel="noopener noreferrer nofollow"' : ' rel="noopener nofollow"') . '>' . t('link.archive') . '</a>';
    }
    if ($admin) {
        $h .= '<a href="' . e(url('/admin/shaare/' . $l['id'])) . '">' . t('link.edit') . '</a>'
            // suppression en deux clics, sans JavaScript : le premier ouvre, le second confirme
            . '<details class="del"><summary>' . t('link.delete') . '</summary><form method="post" action="' . e(url('/admin/shaare/delete')) . '">' . csrf_field()
            . '<input type="hidden" name="id" value="' . (int) $l['id'] . '"><input type="hidden" name="confirm" value="1">'
            . '<input type="hidden" name="back" value="' . e(str_starts_with($back, '/shaare/') ? '/' : $back) . '">'
            . '<button class="linklike" title="' . t('link.delete_title') . '">' . t('link.delete_confirm') . '</button></form></details>';
    }
    $h .= '<span class="tags">' . $tags . '</span></footer>';

    if ($admin && ($l['flagged'] || $l['check_ignore'] || !in_array($l['check_state'], [null, 'ok'], true))) {
        $st = state_label($l['check_state']);
        $h .= '<div class="check"><span class="badge ' . ($l['flagged'] ? 'warn' : '') . '">'
            . ($l['flagged'] ? t('check.flagged') : ($l['check_ignore'] ? t('check.ignored') : t('check.state_prefix'))) . '</span> ' . e($st)
            . ($l['http_status'] ? ' · HTTP ' . (int) $l['http_status'] : '')
            . ($l['check_info'] ? ' · ' . e($l['check_info']) : '')
            . ' · ' . t('check.failures', ['n' => (int) $l['fail_count']])
            . ($l['last_checked'] ? ' · ' . t('check.seen', ['date' => e(fmt_date((int) $l['last_checked']))]) : '');
        if ($l['final_url'] && $l['final_url'] !== $l['url']) {
            $h .= '<br>→ ' . e(short_url_label($l['final_url']));
        }
        $h .= '<form method="post" action="' . e(url('/admin/check')) . '">' . csrf_field()
            . '<input type="hidden" name="id" value="' . (int) $l['id'] . '">'
            . '<input type="hidden" name="back" value="' . e($back) . '">'
            . '<button name="do" value="recheck">' . t('check.recheck') . '</button>'
            . '<button name="do" value="ignore" title="' . t('check.mark_ok_title') . '">' . t('check.mark_ok') . '</button>'
            . '<button name="do" value="archive" title="' . t('check.use_archive_title') . '">' . t('check.use_archive') . '</button>'
            . '</form></div>';
    }
    return $h . '</article>';
}

function pager(int $page, int $pages, array $params): string
{
    if ($pages <= 1) {
        return '';
    }
    $h = '<nav class="pager">';
    $h .= $page > 1 ? '<a rel="prev" href="' . e(url('/', $params + ['page' => $page - 1 > 1 ? $page - 1 : null])) . '">' . t('pager.newer') . '</a>' : '<span></span>';
    $h .= '<span>' . t('pager.page', ['page' => $page, 'pages' => $pages]) . '</span>';
    $h .= $page < $pages ? '<a rel="next" href="' . e(url('/', $params + ['page' => $page + 1])) . '">' . t('pager.older') . '</a>' : '<span></span>';
    return $h . '</nav>';
}

function tag_datalist(): string
{
    $tags = q('SELECT tag FROM tags GROUP BY tag ORDER BY COUNT(*) DESC, tag')->fetchAll(PDO::FETCH_COLUMN);
    if (!$tags) {
        return '';
    }
    $opts = '';
    foreach ($tags as $t) {
        $opts .= '<option value="' . e($t) . '">';
    }
    return '<datalist id="taglist">' . $opts . '</datalist>';
}

function view_link_form(array $l, ?int $id, string $source, string $notice = ''): string
{
    $h = '<h1>' . ($id ? t('form.edit_title') : t('form.add_title')) . '</h1>';
    if ($notice !== '') {
        $h .= '<p class="notice">' . e($notice) . '</p>';
    }
    $h .= '<form class="form" method="post" action="' . e(url('/admin/shaare')) . '">' . csrf_field()
        . '<input type="hidden" name="id" value="' . ($id ?? '') . '">'
        . '<input type="hidden" name="source" value="' . e($source) . '">'
        . '<label>' . t('form.url_label') . ' <small>' . t('form.url_hint') . '</small><input type="text" name="url" value="' . e($l['url']) . '" inputmode="url" autocomplete="off"></label>'
        . '<label>' . t('form.title_label') . '<input type="text" name="title" value="' . e($l['title']) . '" maxlength="500"' . ($id ? '' : ' autofocus') . '></label>'
        . '<label>' . t('form.desc_label') . '<textarea name="description" rows="7">' . e($l['description']) . '</textarea></label>'
        . '<p class="suggest"><button name="suggest" value="1" formnovalidate title="' . t('form.suggest_title') . '">' . t('form.suggest_btn') . '</button>'
        . ' <small>' . t('form.suggest_hint') . '</small></p>'
        . '<label>' . t('form.tags_label') . ' <small>' . t('form.tags_hint') . '</small>'
        . '<input type="text" name="tags" value="' . e($l['tags']) . '" autocapitalize="off" autocomplete="off" list="taglist" data-tags'
        . ' aria-label="' . e(t('form.tags_label')) . '" data-l-reserved="' . e(t('tag.reserved_title')) . '" data-l-remove="' . e(t('tag.remove_aria')) . '">' . tag_datalist() . '</label>'
        . '<label class="inline"><input type="checkbox" name="private" value="1"' . ($l['private'] ? ' checked' : '') . '> ' . t('form.private') . '</label>'
        . '<p><button class="primary">' . t('form.save') . '</button> <a href="' . e(url('/')) . '">' . t('form.cancel') . '</a></p></form>';
    if ($id) {
        $h .= '<form class="form danger" method="post" action="' . e(url('/admin/shaare/delete')) . '">' . csrf_field()
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<label class="inline"><input type="checkbox" name="confirm" value="1" required> ' . t('form.confirm_delete') . '</label>'
            . '<p><button>' . t('form.delete') . '</button></p></form>';
    }
    return $h;
}

function view_login(string $r, string $error = ''): string
{
    return '<h1>' . t('login.title') . '</h1>' . ($error !== '' ? '<p class="notice warn">' . e($error) . '</p>' : '')
        . '<form class="form narrow" method="post" action="' . e(url('/login')) . '">' . csrf_field()
        . '<input type="hidden" name="r" value="' . e($r) . '">'
        . '<label>' . t('login.user') . '<input type="text" name="login" autocomplete="username" required autofocus></label>'
        . '<label>' . t('login.password') . '<input type="password" name="password" autocomplete="current-password" required></label>'
        . '<label class="inline"><input type="checkbox" name="remember" value="1"> ' . t('login.remember') . '</label>'
        . '<p><button class="primary">' . t('login.submit') . '</button></p></form>';
}

function netscape_export(array $rows): string
{
    $o = "<!DOCTYPE NETSCAPE-Bookmark-file-1>\n<META HTTP-EQUIV=\"Content-Type\" CONTENT=\"text/html; charset=UTF-8\">\n"
        . '<TITLE>' . e((string) cfg('title')) . "</TITLE>\n<H1>" . e((string) cfg('title')) . "</H1>\n<DL><p>\n";
    foreach ($rows as $l) {
        $o .= '<DT><A HREF="' . e(abs_link_href($l)) . '" ADD_DATE="' . (int) $l['created'] . '"'
            . ($l['updated'] ? ' LAST_MODIFIED="' . (int) $l['updated'] . '"' : '')
            . ' PRIVATE="' . (int) $l['private'] . '" TAGS="' . e(str_replace(' ', ',', $l['tags'])) . '">' . e($l['title']) . "</A>\n";
        if ($l['description'] !== '') {
            $o .= '<DD>' . e($l['description']) . "\n";
        }
    }
    return $o . "</DL><p>\n";
}

function x(?string $s): string
{
    // XML 1.0 : on retire les caractères de contrôle interdits
    return htmlspecialchars(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function feed(string $type, array $rows, string $self, bool $permalinks = false): string
{
    $target = fn(array $l): string => $permalinks ? abs_url('/shaare/' . $l['shorturl']) : abs_link_href($l);
    $site = (string) cfg('title');
    $upd = $rows ? max(array_map(fn($l) => (int) ($l['updated'] ?: $l['created']), $rows)) : time();
    $o = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    if ($type === 'atom') {
        $o .= '<feed xmlns="http://www.w3.org/2005/Atom"><title>' . x($site) . '</title><id>' . x(abs_url('/')) . '</id>'
            . '<link href="' . x(abs_url('/')) . '"/><link rel="self" href="' . x($self) . '"/>'
            . '<updated>' . date(DATE_ATOM, $upd) . '</updated><author><name>' . x($site) . '</name></author>' . "\n";
        foreach ($rows as $l) {
            $perma = abs_url('/shaare/' . $l['shorturl']);
            $o .= '<entry><title>' . x($l['title']) . '</title><link href="' . x($target($l)) . '"/><id>' . x($perma) . '</id>'
                . '<published>' . date(DATE_ATOM, (int) $l['created']) . '</published>'
                . '<updated>' . date(DATE_ATOM, (int) ($l['updated'] ?: $l['created'])) . '</updated>'
                . '<content type="html">' . x(rich_text($l['description']) . '<p><a href="' . e($perma) . '">' . t('feed.permalink') . '</a></p>') . '</content>';
            foreach (array_filter(explode(' ', $l['tags']), fn($t) => $t !== '' && !is_hidden_tag($t)) as $t) {
                $o .= '<category term="' . x($t) . '"/>';
            }
            $o .= "</entry>\n";
        }
        return $o . '</feed>';
    }
    $o .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>' . x($site) . '</title><link>' . x(abs_url('/')) . '</link>'
        . '<description>' . x($site) . '</description><atom:link rel="self" type="application/rss+xml" href="' . x($self) . '"/>'
        . '<lastBuildDate>' . date(DATE_RSS, $upd) . '</lastBuildDate>' . "\n";
    foreach ($rows as $l) {
        $perma = abs_url('/shaare/' . $l['shorturl']);
        $o .= '<item><title>' . x($l['title']) . '</title><link>' . x($target($l)) . '</link><guid isPermaLink="true">' . x($perma) . '</guid>'
            . '<pubDate>' . date(DATE_RSS, (int) $l['created']) . '</pubDate>'
            . '<description>' . x(rich_text($l['description']) . '<p><a href="' . e($perma) . '">' . t('feed.permalink') . '</a></p>') . '</description>';
        foreach (array_filter(explode(' ', $l['tags']), fn($t) => $t !== '' && !is_hidden_tag($t)) as $t) {
            $o .= '<category>' . x($t) . '</category>';
        }
        $o .= "</item>\n";
    }
    return $o . '</channel></rss>';
}
