<?php

namespace Native\Mobile\Edge\Web\Protocol;

use Native\Mobile\Edge\Web\Renderer\IosPreview;
use Native\Mobile\Edge\Web\Renderer\WebTheme;

/**
 * Full-page HTML shell for the web render target (POC).
 *
 * Ships the Tailwind v4 browser build (JIT in the browser — the whole
 * point of the raw-class passthrough), the theme token palette as
 * --color-theme-* variables so `bg-theme-primary` etc. resolve, Material
 * Symbols for <native:icon>, and the edge.js client runtime inline.
 */
class WebShell
{
    /**
     * @param  string  $head  Extra <head> markup a screen contributes via
     *                        HasWebHead (meta, Open Graph, JSON-LD) — trusted,
     *                        emitted raw after <title>.
     */
    public static function page(string $html, array $state, string $title = 'App', string $head = ''): string
    {
        // Raw JSON inside <script type="application/json"> — entities are
        // NOT decoded there, so escape via \uXXXX (JSON_HEX_TAG guards
        // against `</script>` breakout) instead of htmlspecialchars.
        $stateJson = json_encode([
            'endpoint' => EdgeEndpoint::updatePath(),
            'uploadEndpoint' => EdgeEndpoint::uploadPath(),
            ...$state,
            'csrf' => csrf_token(),
        ], JSON_HEX_TAG | JSON_HEX_AMP);

        $runtime = file_get_contents(__DIR__.'/../../resources/js/edge-web.js');

        return static::document(
            html: $html,
            title: $title,
            head: $head."\n".static::tailwindHead(),
            fonts: static::fontCss(),
            ios: ($state['preview'] ?? null) === 'ios',
            scripts: "<script type=\"application/json\" id=\"edge-state\">{$stateJson}</script>\n<script>\n{$runtime}\n</script>",
        );
    }

    /**
     * The page around a rendered screen, without deciding what runs in it:
     * page() adds the live runtime, ScreenDocument leaves it a picture.
     *
     * @param  string  $head  Trusted markup, emitted raw after <title>.
     * @param  string  $fonts  @font-face rules.
     * @param  string  $scripts  Trusted markup, emitted raw at the end of <body>.
     */
    public static function document(string $html, string $title, string $head, string $fonts = '', bool $ios = false, string $scripts = '', string $htmlClass = ''): string
    {
        $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $htmlAttr = $htmlClass !== '' ? ' class="'.htmlspecialchars($htmlClass, ENT_QUOTES, 'UTF-8').'"' : '';

        // App-wide default face (Theme fonts.default), same as native.
        $defaultFont = isset(WebTheme::fontAliases()['default'])
            ? WebTheme::resolveFont('default')
            : null;
        $bodyStyle = $defaultFont !== null
            ? ' style="font-family:\''.htmlspecialchars($defaultFont, ENT_QUOTES, 'UTF-8').'\', system-ui, sans-serif"'
            : '';

        $bodyClass = $ios ? 'edge-ios ' : '';
        $previewHead = $ios ? IosPreview::head() : '';

        return <<<HTML
<!doctype html>
<html lang="en"{$htmlAttr}>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$titleEsc}</title>
{$head}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200">
<style>
{$fonts}
</style>
<style>
html, body { height: 100%; }
#edge-root { height: 100%; position: relative; }
.edge-stack > * { grid-area: 1 / 1; }
.material-symbols-outlined {
  font-family: 'Material Symbols Outlined';
  font-weight: normal; font-style: normal; line-height: 1;
  letter-spacing: normal; text-transform: none; display: inline-block;
  white-space: nowrap; word-wrap: normal; direction: ltr;
  -webkit-font-smoothing: antialiased; user-select: none;
}
</style>
{$previewHead}
</head>
<body class="{$bodyClass}bg-theme-background text-theme-on-surface antialiased"{$bodyStyle}>
<div id="edge-root">{$html}</div>
{$scripts}
</body>
</html>
HTML;
    }

    /**
     * The Tailwind side of the <head>: the build-time stylesheet
     * (`php artisan edge:css` → public/vendor/edge/app.css) when it
     * exists — it already contains the compiled utilities AND the @theme
     * token palette, so the CDN script and the inline @theme block are
     * omitted. Falls back to the Tailwind browser CDN + inline @theme so
     * dev-without-a-build keeps working exactly as before.
     */
    protected static function tailwindHead(): string
    {
        $built = public_path('vendor/edge/app.css');

        if (is_file($built)) {
            // filemtime cache-buster: redeploys/rebuilds change the URL.
            return '<link rel="stylesheet" href="/vendor/edge/app.css?v='.filemtime($built).'">';
        }

        $theme = static::themeCss();

        return "<script src=\"https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4\"></script>\n"
            ."<style type=\"text/tailwindcss\">\n{$theme}\n</style>";
    }

    /**
     * @font-face rules for every file in the app's resources/fonts — the
     * same files the native build bundles. Family name = file basename,
     * which is exactly what `font="..."` tokens (and Theme aliases)
     * resolve to, so the native font vocabulary works unchanged.
     */
    protected static function fontCss(): string
    {
        $faces = [];

        foreach (WebTheme::fontFiles() as $file) {
            $faces[$file] = EdgeEndpoint::fontUrl($file);
        }

        return static::fontFaces($faces);
    }

    /**
     * @param  array<string, string>  $files  font file name => where the browser gets it
     */
    public static function fontFaces(array $files): string
    {
        $css = '';

        foreach ($files as $file => $url) {
            $family = addslashes(preg_replace('/\.(ttf|otf|woff2?)$/i', '', $file));
            $url = addslashes($url);
            $format = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
                'otf' => 'opentype',
                'woff' => 'woff',
                'woff2' => 'woff2',
                default => 'truetype',
            };

            $css .= "@font-face { font-family: '{$family}'; src: url('{$url}') format('{$format}'); font-display: swap; }\n";
        }

        return $css;
    }

    /**
     * The bg-theme-* / text-theme-* palette as Tailwind v4 @theme tokens.
     * Uses the app's mobile-ui Theme when resolvable; otherwise a
     * Material-ish default so screens are legible out of the box.
     *
     * Public: `edge:css` embeds the same block in its build input so the
     * static sheet carries identical tokens to the CDN fallback.
     *
     * @param  string|null  $appearance  `light` or `dark` to use that palette
     *                                   whatever the reader's own setting is
     */
    public static function themeCss(?string $appearance = null): string
    {
        [$light, $dark] = WebTheme::palette();

        if ($appearance !== null) {
            $light = $dark = $appearance === 'dark' ? $dark : $light;
        }

        $themeVars = '';
        foreach ($light as $token => $hex) {
            $themeVars .= "  --color-theme-{$token}: {$hex};\n";
        }

        $darkVars = '';
        foreach ($dark as $token => $hex) {
            $darkVars .= "    --color-theme-{$token}: {$hex};\n";
        }

        return <<<CSS
@theme {
{$themeVars}}

@media (prefers-color-scheme: dark) {
  :root {
{$darkVars}  }
}
CSS;
    }
}
