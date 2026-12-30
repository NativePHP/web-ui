<?php

namespace Native\Mobile\Edge\Web\Renderer;

/**
 * The `?_platform=ios` dev preview: what an iPhone adds around a screen.
 *
 * WebRenderer draws the screen's own elements the same way for every
 * target. This class adds the phone: a status bar and home indicator, the
 * safe areas, and the system's top bar. Their look is in
 * resources/css/ios-preview.css, scoped to `body.edge-ios`, so a normal web
 * page never loads any of it.
 */
class IosPreview
{
    /** Points an iPhone keeps clear at the top and bottom of the screen. */
    public const INSET_TOP = 47;

    public const INSET_BOTTOM = 34;

    /** Extra <head> markup: the preview's stylesheet and its rounded icons. */
    public static function head(): string
    {
        return '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200">'
            ."\n<style>\n".file_get_contents(__DIR__.'/../../resources/css/ios-preview.css').'</style>';
    }

    public static function frame(string $html, array $tree): string
    {
        return '<div data-edge-phone'.(static::startsDark($tree) ? ' data-edge-dark' : '').' class="relative h-full w-full overflow-hidden">'
            .$html
            .'<div data-edge-status aria-hidden="true"><span>9:41</span><span>'
            .'<svg width="18" height="12" viewBox="0 0 18 12" fill="currentColor"><rect x="0" y="8" width="3" height="4" rx="1"/><rect x="5" y="5.5" width="3" height="6.5" rx="1"/><rect x="10" y="3" width="3" height="9" rx="1"/><rect x="15" y="0" width="3" height="12" rx="1"/></svg>'
            .'<svg width="16" height="12" viewBox="0 0 16 12" fill="currentColor"><path d="M8 2.2c2.4 0 4.6.9 6.2 2.5l1.2-1.2A10.4 10.4 0 0 0 8 .5 10.4 10.4 0 0 0 .6 3.5l1.2 1.2A8.8 8.8 0 0 1 8 2.2Zm0 3.3c1.5 0 2.9.6 3.9 1.6l1.2-1.2A7.2 7.2 0 0 0 8 3.8c-2 0-3.8.8-5.1 2.1l1.2 1.2c1-1 2.4-1.6 3.9-1.6Zm0 3.3c-.7 0-1.3.3-1.8.7L8 11.3l1.8-1.8c-.5-.4-1.1-.7-1.8-.7Z"/></svg>'
            .'<svg width="27" height="13" viewBox="0 0 27 13" fill="none"><rect x=".5" y=".5" width="22" height="12" rx="3.5" stroke="currentColor" opacity=".4"/><rect x="2" y="2" width="19" height="9" rx="2" fill="currentColor"/><path d="M24.5 4.5v4c.8-.3 1.3-1.1 1.3-2s-.5-1.7-1.3-2Z" fill="currentColor" opacity=".5"/></svg>'
            .'</span></div><div data-edge-home aria-hidden="true"></div></div>';
    }

    /**
     * The safe areas an element asked for, on top of its own padding. Read
     * from the layout, because `pt-4 safe-area-top` means both.
     */
    public static function insetCss(array $node): string
    {
        $edges = (int) ($node['layout']['safe_area'] ?? 0);
        $padding = $node['layout']['padding'] ?? 0;
        $padding = is_array($padding) ? $padding + [0, 0, 0, 0] : array_fill(0, 4, $padding);

        return (in_array($edges, [1, 2], true) ? 'padding-top:'.(static::INSET_TOP + (float) $padding[0]).'px;' : '')
            .(in_array($edges, [1, 3], true) ? 'padding-bottom:'.(static::INSET_BOTTOM + (float) $padding[2]).'px;' : '');
    }

    /** SF Symbols come as an outline and a `.fill`; Material has one glyph with a fill axis. */
    public static function iconClass(array $p): string
    {
        return preg_match('/\.fill(\.|$)/', (string) static::symbol($p)) === 1 ? 'edge-icon-fill ' : '';
    }

    /** The SF Symbol an element named, which is all it has when it named no other icon. */
    public static function symbol(array $p): ?string
    {
        $ios = $p['web_ios'] ?? null;
        $ios = $ios instanceof \BackedEnum ? $ios->value : $ios;

        return is_string($ios) && $ios !== '' ? $ios : null;
    }

    /**
     * The system's navigation bar. Its title is the system's, centered or
     * large, unless the screen styles it for the web with `web-title-class`.
     * `$p` is the chrome root's props: prefixed with `nav_` under tabs.
     */
    public static function topBar(array $p, string $title, bool $back, string $actions, string $search): string
    {
        $prop = fn (string $key) => $p['nav_'.$key] ?? $p[$key] ?? null;
        $mode = (string) $prop('display_mode');
        $styled = WebRenderer::toWebClasses((string) ($p['nav_web_title_class'] ?? ''));
        $row = WebRenderer::toWebClasses((string) ($p['nav_web_only_class'] ?? ''));
        $large = $mode === 'large' || ($mode === 'automatic' && ! $back);
        $subtitle = (string) $prop('subtitle');

        $colors = '';
        foreach (['background_color' => 'background-color', 'text_color' => 'color'] as $key => $css) {
            if (is_string($prop($key)) && str_starts_with($prop($key), '#')) {
                $colors .= $css.':'.WebRenderer::cssColor($prop($key)).';';
            }
        }

        // The bar's own font key: under tabs `font_name` is the tab bar's.
        $font = array_key_exists('nav_title', $p) ? ($p['nav_font_name'] ?? null) : ($p['font_name'] ?? null);
        $font = WebRenderer::fontAttr(['font_name' => $p['nav_web_title_font'] ?? $font]);

        return '<header data-edge-top-bar="'.($styled !== '' ? 'styled' : ($large ? 'large' : 'inline')).'"'
            .($colors !== '' ? ' style="'.WebRenderer::e($colors).'"' : '')
            .' class="shrink-0 z-10">'
            .'<div data-edge-bar-row class="flex flex-row items-center '.($row !== '' ? $row : 'gap-3 px-4 pb-2').'">'
            .($back ? '<button type="button" data-edge-back data-edge-bar-button aria-label="Back"></button>' : '')
            .'<div data-edge-bar-title class="min-w-0'.($styled !== '' ? ' flex-1' : '').'">'
            .'<div class="'.WebRenderer::e($styled).'"'.$font.'>'.WebRenderer::e($title).'</div>'
            .($subtitle !== '' ? '<div data-edge-bar-subtitle>'.WebRenderer::e($subtitle).'</div>' : '')
            .'</div>'
            .$actions
            .'</div>'
            .$search
            .'</header>';
    }

    /** Whether what sits behind the status bar is dark, so its text must be white. */
    protected static function startsDark(array $node): bool
    {
        for ($depth = 0; $depth < 8; $depth++) {
            $color = $node['style']['bg_color'] ?? null;

            if (is_string($color) && preg_match('/^#(?:[0-9a-f]{2})?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $color, $m) === 1) {
                return 0.299 * hexdec($m[1]) + 0.587 * hexdec($m[2]) + 0.114 * hexdec($m[3]) < 110;
            }

            $children = array_values(array_filter(
                $node['children'] ?? [],
                fn (array $child) => ! in_array($child['type'] ?? '', ['bottom_nav_item', 'top_bar_action', 'search_item'], true),
            ));

            if ($children === []) {
                return false;
            }

            $node = $children[0];
        }

        return false;
    }
}
