<?php

declare(strict_types=1);
use League\CommonMark\GithubFlavoredMarkdownConverter;

$rootDir = dirname(__DIR__);
$docsDir = $rootDir.DIRECTORY_SEPARATOR.'docs';
$autoloadPath = $rootDir.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

if (is_file($autoloadPath)) {
    require_once $autoloadPath;
}

$args = array_slice($argv, 1);

if (in_array('--install-hook', $args, true)) {
    installGitPreCommitHook($rootDir);
    exit(0);
}

if (in_array('--watch', $args, true)) {
    watchMarkdownDocs($docsDir);
    exit(0);
}

$count = buildAllMarkdownDocs($docsDir);
fwrite(STDOUT, "Synced {$count} HTML documentation file(s) from docs/*.md.\n");

function buildAllMarkdownDocs(string $docsDir): int
{
    if (! is_dir($docsDir)) {
        return 0;
    }

    $markdownFiles = glob($docsDir.DIRECTORY_SEPARATOR.'*.md') ?: [];
    sort($markdownFiles);

    $generatedCount = 0;

    foreach ($markdownFiles as $mdPath) {
        $htmlPath = preg_replace('/\.md$/i', '.html', $mdPath);
        if (! is_string($htmlPath)) {
            continue;
        }

        $markdown = file_get_contents($mdPath);
        if ($markdown === false) {
            continue;
        }

        $html = renderMarkdownDocument($markdown, basename($mdPath), basename($htmlPath));
        $existing = is_file($htmlPath) ? file_get_contents($htmlPath) : false;

        if ($existing !== $html) {
            file_put_contents($htmlPath, $html);
        }

        $generatedCount++;
    }

    return $generatedCount;
}

function watchMarkdownDocs(string $docsDir): void
{
    fwrite(STDOUT, "Watching {$docsDir}/*.md for changes (Ctrl+C to stop)...\n");
    $hashes = [];

    while (true) {
        $markdownFiles = glob($docsDir.DIRECTORY_SEPARATOR.'*.md') ?: [];
        sort($markdownFiles);

        $current = [];
        $changed = false;

        foreach ($markdownFiles as $file) {
            $hash = md5_file($file) ?: '';
            $current[$file] = $hash;
            if (($hashes[$file] ?? null) !== $hash) {
                $changed = true;
            }
        }

        if ($hashes === [] || $changed || count($current) !== count($hashes)) {
            $count = buildAllMarkdownDocs($docsDir);
            $time = date('H:i:s');
            fwrite(STDOUT, "[{$time}] Synced {$count} HTML file(s) from docs/*.md\n");
            $hashes = $current;
        }

        sleep(1);
    }
}

function installGitPreCommitHook(string $rootDir): void
{
    $hooksDir = $rootDir.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'hooks';
    if (! is_dir($hooksDir)) {
        fwrite(STDERR, "Git hooks directory not found at {$hooksDir}.\n");
        exit(1);
    }

    $hookPath = $hooksDir.DIRECTORY_SEPARATOR.'pre-commit';
    $marker = '# filament-password-policy auto-docs-sync';

    $snippet = <<<'SH'
# filament-password-policy auto-docs-sync
if git diff --cached --name-only --diff-filter=ACMR | grep -qE '^docs/.*\.md$'; then
    php scripts/build-docs.php || exit 1
    git add docs/*.html
fi
SH;

    if (is_file($hookPath)) {
        $existing = (string) file_get_contents($hookPath);
        if (str_contains($existing, $marker)) {
            fwrite(STDOUT, "Git pre-commit hook already installed.\n");

            return;
        }
        $content = rtrim($existing)."\n\n".$snippet."\n";
    } else {
        $content = "#!/bin/sh\n\n".$snippet."\n";
    }

    file_put_contents($hookPath, $content);
    @chmod($hookPath, 0755);
    fwrite(STDOUT, "Installed git pre-commit hook at {$hookPath}.\n");
}

function renderMarkdownDocument(string $markdown, string $sourceBasename, string $targetBasename): string
{
    $isRtl = preg_match('/\p{Arabic}/u', $markdown) === 1;
    $lang = $isRtl ? 'ar' : 'en';
    $dir = $isRtl ? 'rtl' : 'ltr';

    $title = extractFirstHeading($markdown) ?? pathinfo($sourceBasename, PATHINFO_FILENAME);
    $markdownWithoutTitle = stripLeadingH1($markdown);

    $bodyHtml = convertMarkdownToHtml($markdownWithoutTitle);
    [$bodyHtml, $tocItems] = injectHeadingAnchorsAndToc($bodyHtml);
    $bodyHtml = enhanceCodeAndMermaidBlocks($bodyHtml, $isRtl);
    $bodyHtml = wrapTablesForResponsiveScroll($bodyHtml);

    $hasMermaid = str_contains($bodyHtml, 'class="mermaid"');

    $escapedTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $escapedSource = htmlspecialchars($sourceBasename, ENT_QUOTES, 'UTF-8');
    $tocHeading = $isRtl ? 'فهرس المحتويات' : 'Table of Contents';
    $subtitle = $isRtl
        ? "مولّد تلقائيًا من {$escapedSource} — تحديث تلقائي عند تعديل ملفات Markdown"
        : "Auto-generated from {$escapedSource} — stays synced when Markdown changes";
    $guideLinkLabel = $isRtl ? 'دليل الربط الشامل' : 'Integration Guide';

    $tocHtml = '';
    foreach ($tocItems as $item) {
        $id = htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($item['text'], ENT_QUOTES, 'UTF-8');
        $tocHtml .= "            <li><a href=\"#{$id}\">{$label}</a></li>\n";
    }

    $mermaidScript = $hasMermaid
        ? <<<'HTML'
<script type="module">
    import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.esm.min.mjs';
    mermaid.initialize({
        startOnLoad: true,
        theme: 'dark',
        securityLevel: 'loose',
        themeVariables: {
            primaryColor: '#1e293b',
            primaryTextColor: '#f8fafc',
            primaryBorderColor: '#f59e0b',
            lineColor: '#10b981',
            secondaryColor: '#0f172a',
            tertiaryColor: '#111827',
            fontFamily: '"IBM Plex Sans Arabic", system-ui, sans-serif'
        }
    });
</script>
HTML
        : '';

    $textAlign = $isRtl ? 'right' : 'left';
    $quoteBorderSide = $isRtl ? 'border-right: 3px solid var(--primary);' : 'border-left: 3px solid var(--primary);';
    $listPadSide = $isRtl ? 'padding-right: 1.4rem;' : 'padding-left: 1.4rem;';

    return <<<HTML
<!DOCTYPE html>
<html lang="{$lang}" dir="{$dir}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$escapedTitle} | Filament Password Policy</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #f59e0b;
            --primary-soft: rgba(245, 158, 11, 0.14);
            --emerald: #10b981;
            --emerald-soft: rgba(16, 185, 129, 0.14);
            --bg: #0b0f17;
            --card: rgba(17, 24, 39, 0.88);
            --border: rgba(255, 255, 255, 0.09);
            --text: #f8fafc;
            --muted: #94a3b8;
            --code-bg: #060910;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; scroll-behavior: smooth; }
        body {
            font-family: 'IBM Plex Sans Arabic', system-ui, sans-serif;
            -webkit-font-smoothing: antialiased;
            background: var(--bg);
            color: var(--text);
            line-height: 1.9;
            background-image:
                radial-gradient(circle at 85% 10%, rgba(245, 158, 11, 0.14) 0%, transparent 45%),
                radial-gradient(circle at 10% 70%, rgba(16, 185, 129, 0.1) 0%, transparent 50%);
            background-attachment: fixed;
        }
        #read-progress {
            position: fixed; top: 0; left: 0; height: 4px; width: 0%;
            background: linear-gradient(90deg, #f59e0b, #10b981);
            z-index: 1000; transition: width 0.1s ease-out;
        }
        header {
            position: sticky; top: 0; z-index: 900;
            backdrop-filter: blur(14px);
            background: rgba(11, 15, 23, 0.88);
            border-bottom: 1px solid var(--border);
            padding: 1rem 2rem;
        }
        .header-inner {
            max-width: 1320px; margin: 0 auto;
            display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
        }
        .brand { display: flex; align-items: center; gap: 0.85rem; }
        .brand-badge {
            width: 42px; height: 42px; border-radius: 12px;
            background: linear-gradient(135deg, #f59e0b, #d97706);
            display: grid; place-items: center; font-weight: 800; color: #0b0f17; font-size: 1.1rem; flex-shrink: 0;
        }
        .brand h1 { font-size: 1.12rem; font-weight: 800; }
        .brand p { font-size: 0.82rem; color: var(--muted); }
        .badges { display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center; }
        .pill {
            padding: 0.25rem 0.75rem; border-radius: 999px; font-size: 0.78rem; font-weight: 700;
            border: 1px solid var(--border); background: rgba(255,255,255,0.04); color: var(--muted);
            text-decoration: none; transition: 0.15s;
        }
        .pill:hover { border-color: rgba(255,255,255,0.25); color: var(--text); }
        .pill.accent { background: var(--primary-soft); border-color: rgba(245, 158, 11, 0.35); color: #fbbf24; }
        .pill.ok { background: var(--emerald-soft); border-color: rgba(16, 185, 129, 0.35); color: #34d399; }
        .layout {
            max-width: 1320px; margin: 2rem auto; padding: 0 1.5rem;
            display: grid; grid-template-columns: 270px minmax(0, 1fr); gap: 2rem; align-items: start;
        }
        @media (max-width: 960px) {
            .layout { grid-template-columns: 1fr; }
            aside { position: static !important; }
        }
        aside {
            position: sticky; top: 5.5rem;
            background: var(--card); border: 1px solid var(--border);
            border-radius: 16px; padding: 1.25rem;
        }
        aside h2 { font-size: 0.95rem; margin-bottom: 0.75rem; color: #fbbf24; }
        aside ul { list-style: none; display: grid; gap: 0.35rem; }
        aside a {
            display: block; padding: 0.4rem 0.65rem; border-radius: 8px;
            color: var(--muted); text-decoration: none; font-size: 0.88rem; transition: 0.15s;
        }
        aside a:hover { background: rgba(255,255,255,0.05); color: var(--text); }
        main.doc-card {
            background: var(--card); border: 1px solid var(--border);
            border-radius: 16px; padding: 2rem; display: grid; gap: 1rem;
        }
        main.doc-card h2 {
            font-size: 1.28rem; font-weight: 800; color: #f8fafc;
            margin-top: 1.25rem; padding-bottom: 0.5rem; border-bottom: 1px solid var(--border);
        }
        main.doc-card h2:first-child { margin-top: 0; }
        main.doc-card h3 { font-size: 1.02rem; color: #fbbf24; margin-top: 0.75rem; }
        main.doc-card h4 { font-size: 0.95rem; color: #34d399; margin-top: 0.5rem; }
        main.doc-card p, main.doc-card li { color: #cbd5e1; font-size: 0.95rem; }
        main.doc-card ul, main.doc-card ol { {$listPadSide} display: grid; gap: 0.4rem; }
        main.doc-card hr { border: none; border-top: 1px solid var(--border); margin: 0.75rem 0; }
        main.doc-card blockquote {
            padding: 0.85rem 1rem; border-radius: 10px; {$quoteBorderSide}
            background: rgba(245, 158, 11, 0.08); color: #fde68a;
        }
        main.doc-card a { color: #fbbf24; text-decoration: none; }
        main.doc-card a:hover { text-decoration: underline; }
        main.doc-card code:not(pre code) {
            font-family: 'JetBrains Mono', monospace; font-size: 0.82rem;
            padding: 0.1rem 0.42rem; border-radius: 5px;
            background: rgba(255,255,255,0.08); color: #fbbf24;
            direction: ltr; display: inline-block;
        }
        .code-wrap {
            position: relative; background: var(--code-bg); border: 1px solid var(--border);
            border-radius: 12px; overflow: hidden; direction: ltr; text-align: left;
        }
        .code-head {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0.45rem 0.9rem; background: rgba(255,255,255,0.03); border-bottom: 1px solid var(--border);
            font-family: 'JetBrains Mono', monospace; font-size: 0.75rem; color: var(--muted);
        }
        .copy-btn {
            font-family: 'IBM Plex Sans Arabic', system-ui, sans-serif; cursor: pointer;
            padding: 0.2rem 0.65rem; border-radius: 6px; border: 1px solid rgba(245,158,11,0.4);
            background: rgba(245,158,11,0.12); color: #fbbf24; font-size: 0.76rem; font-weight: 700;
        }
        .copy-btn:hover { background: rgba(245,158,11,0.22); }
        .code-wrap pre {
            padding: 1rem; overflow-x: auto; font-family: 'JetBrains Mono', monospace;
            font-size: 0.84rem; line-height: 1.65; color: #e2e8f0;
        }
        .mermaid-wrap {
            background: var(--code-bg); border: 1px solid var(--border);
            border-radius: 12px; padding: 1.25rem; overflow-x: auto; direction: ltr; text-align: center;
        }
        main.doc-card p:has(> img), main.doc-card figure {
            margin: 0.35rem 0;
        }
        main.doc-card img {
            display: block;
            width: 100%;
            max-width: 100%;
            height: auto;
            border-radius: 14px;
            border: 1px solid var(--border);
            background: #0b0f17;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
            cursor: zoom-in;
            transition: transform 0.18s ease, border-color 0.18s ease;
        }
        main.doc-card img:hover {
            border-color: rgba(245, 158, 11, 0.45);
        }
        .img-caption-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-top: 0.45rem;
            font-size: 0.8rem;
            color: var(--muted);
        }
        .img-open-link {
            color: #fbbf24;
            font-weight: 700;
            text-decoration: none;
            padding: 0.18rem 0.65rem;
            border-radius: 999px;
            border: 1px solid rgba(245, 158, 11, 0.35);
            background: rgba(245, 158, 11, 0.08);
        }
        .img-open-link:hover { background: rgba(245, 158, 11, 0.18); text-decoration: none !important; }
        .lightbox-overlay {
            position: fixed;
            inset: 0;
            z-index: 2000;
            background: rgba(5, 8, 15, 0.94);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            cursor: zoom-out;
        }
        .lightbox-overlay.open { display: flex; }
        .lightbox-overlay img {
            max-width: 96vw;
            max-height: 94vh;
            width: auto;
            height: auto;
            border-radius: 14px;
            border: 1px solid rgba(255, 255, 255, 0.18);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.65);
        }
        .table-wrap { overflow-x: auto; border: 1px solid var(--border); border-radius: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
        th, td {
            padding: 0.7rem 0.85rem; border-bottom: 1px solid var(--border); text-align: {$textAlign}; vertical-align: top;
        }
        tr:last-child td { border-bottom: none; }
        th { color: #fbbf24; font-weight: 700; background: rgba(255,255,255,0.03); }
    </style>
</head>
<body>
<!-- Auto-generated from {$escapedSource} into {$targetBasename}. Edit the .md file and run composer docs:build. -->
<div id="read-progress"></div>

<header>
    <div class="header-inner">
        <div class="brand">
            <div class="brand-badge">PP</div>
            <div>
                <h1>{$escapedTitle}</h1>
                <p>{$subtitle}</p>
            </div>
        </div>
        <div class="badges">
            <a class="pill accent" href="guide-ar.html">{$guideLinkLabel}</a>
            <span class="pill ok">Filament 4 &amp; 5</span>
            <span class="pill">Laravel 12 &amp; 13</span>
        </div>
    </div>
</header>

<div class="layout">
    <aside>
        <h2>{$tocHeading}</h2>
        <ul>
{$tocHtml}        </ul>
    </aside>

    <main class="doc-card">
{$bodyHtml}
    </main>
</div>

<script>
    window.addEventListener('scroll', () => {
        const doc = document.documentElement;
        const max = doc.scrollHeight - doc.clientHeight;
        const scrolled = max > 0 ? (doc.scrollTop / max) * 100 : 0;
        document.getElementById('read-progress').style.width = scrolled + '%';
    });

    function copyCode(button) {
        const pre = button.closest('.code-wrap').querySelector('pre');
        navigator.clipboard.writeText(pre.innerText).then(() => {
            const old = button.innerText;
            button.innerText = '✓';
            setTimeout(() => button.innerText = old, 1400);
        });
    }

    const lightbox = document.createElement('div');
    lightbox.className = 'lightbox-overlay';
    lightbox.innerHTML = '<img alt="">';
    lightbox.addEventListener('click', () => lightbox.classList.remove('open'));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') lightbox.classList.remove('open');
    });
    document.body.appendChild(lightbox);

    document.querySelectorAll('main.doc-card img').forEach((img) => {
        img.addEventListener('click', () => {
            lightbox.querySelector('img').src = img.currentSrc || img.src;
            lightbox.querySelector('img').alt = img.alt || '';
            lightbox.classList.add('open');
        });

        const bar = document.createElement('div');
        bar.className = 'img-caption-bar';
        const label = document.createElement('span');
        label.textContent = img.alt || '';
        const link = document.createElement('a');
        link.className = 'img-open-link';
        link.href = img.getAttribute('src') || '#';
        link.target = '_blank';
        link.rel = 'noopener';
        link.textContent = 'فتح الصورة بدقة كاملة ↗';
        bar.append(label, link);
        img.insertAdjacentElement('afterend', bar);
    });
</script>
{$mermaidScript}
</body>
</html>
HTML;
}

function extractFirstHeading(string $markdown): ?string
{
    if (preg_match('/^\s*#\s+(.+?)\s*$/m', $markdown, $matches) === 1) {
        return trim(str_replace('`', '', $matches[1]));
    }

    return null;
}

function stripLeadingH1(string $markdown): string
{
    return (string) preg_replace('/^\s*#\s+.+?\R+/u', '', $markdown, 1);
}

function convertMarkdownToHtml(string $markdown): string
{
    if (class_exists(GithubFlavoredMarkdownConverter::class)) {
        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
        ]);

        return (string) $converter->convert($markdown);
    }

    $escaped = htmlspecialchars($markdown, ENT_QUOTES, 'UTF-8');

    return '<pre>'.$escaped.'</pre>';
}

/**
 * @return array{0: string, 1: list<array{id: string, text: string}>}
 */
function injectHeadingAnchorsAndToc(string $html): array
{
    $toc = [];
    $index = 0;

    $updated = (string) preg_replace_callback(
        '/<h2>(.*?)<\/h2>/su',
        static function (array $matches) use (&$toc, &$index): string {
            $index++;
            $id = 'section-'.$index;
            $text = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $toc[] = ['id' => $id, 'text' => $text];

            return "<h2 id=\"{$id}\">{$matches[1]}</h2>";
        },
        $html,
    );

    return [$updated, $toc];
}

function enhanceCodeAndMermaidBlocks(string $html, bool $isRtl): string
{
    $copyLabel = $isRtl ? 'نسخ الكود' : 'Copy';

    return (string) preg_replace_callback(
        '/<pre><code(?:\s+class="language-([^"]+)")?>(.*?)<\/code><\/pre>/su',
        static function (array $matches) use ($copyLabel): string {
            $lang = strtolower(trim($matches[1] ?? 'text'));
            $code = $matches[2];

            if ($lang === 'mermaid') {
                $rawDiagram = html_entity_decode($code, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return "<div class=\"mermaid-wrap\"><pre class=\"mermaid\">{$rawDiagram}</pre></div>";
            }

            $label = htmlspecialchars($lang !== '' ? $lang : 'code', ENT_QUOTES, 'UTF-8');

            return "<div class=\"code-wrap\"><div class=\"code-head\"><span>{$label}</span><button class=\"copy-btn\" onclick=\"copyCode(this)\">{$copyLabel}</button></div><pre><code>{$code}</code></pre></div>";
        },
        $html,
    );
}

function wrapTablesForResponsiveScroll(string $html): string
{
    return (string) preg_replace('/(<table>.*?<\/table>)/su', '<div class="table-wrap">$1</div>', $html);
}
