<?php

namespace Native\Mobile\Edge\Web\Protocol;

use Closure;
use Native\Mobile\Edge\CallbackRegistry;
use Native\Mobile\Edge\Element;
use Native\Mobile\Edge\Layouts\NativeLayout;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Edge\NativeElementCollector;
use Native\Mobile\Edge\TailwindParser;
use Native\Mobile\Edge\Web\Renderer\WebAttributes;
use Native\Mobile\Edge\Web\Renderer\WebRenderer;
use Native\Mobile\Edge\Web\Renderer\WebTheme;
use Native\Mobile\System;
use RuntimeException;

/**
 * One screen as a standalone HTML page: a picture of it, for a tool that
 * shows screens of an app it isn't.
 *
 * WebScreenRunner serves the app it is installed in, from a routed component,
 * the app's theme and its fonts. Here the caller brings all of those, for one
 * render, and nothing is routed, stored or dispatched:
 *
 *     $page = ScreenDocument::make(function () {
 *         NativeElementCollector::open('column', ['class' => 'p-4 bg-theme-surface']);
 *         NativeElementCollector::close();
 *     })
 *         ->theme(['light' => [...], 'dark' => [...]], ['default' => 'Inter-Regular'])
 *         ->fontFiles(['Inter-Regular.ttf' => 'https://example.com/Inter-Regular.ttf'])
 *         ->layout(new TabsLayout)
 *         ->uri('/home')
 *         ->toHtml();
 *
 * The page runs no script but Tailwind's, and its Content-Security-Policy
 * allows no other. Everything static this touches (theme, parser, captured
 * attributes, preview flags) is put back afterwards, so two apps can be drawn
 * in one process.
 */
class ScreenDocument
{
    private const THEME = 'Native\\Mobile\\UI\\Theme';

    private const TAILWIND = 'https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4';

    /** @var array<string, mixed> */
    private array $theme = [];

    /** @var array<string, string> */
    private array $fontAliases = [];

    /** @var array<string, string> */
    private array $fontFiles = [];

    /** @var array<string, string> */
    private array $icons = [];

    private ?NativeLayout $layout = null;

    private string $uri = '/';

    private ?string $appearance = null;

    private string $platform = 'ios';

    private ?Closure $images = null;

    private string $title = 'Preview';

    /** @param  Closure(): void  $build  emits the screen through NativeElementCollector */
    private function __construct(private Closure $build) {}

    /** @param  Closure(): void  $build  emits the screen through NativeElementCollector */
    public static function make(Closure $build): self
    {
        return new self($build);
    }

    /**
     * The app's config/native-ui.php: its `theme` and its `fonts`.
     *
     * @param  array<string, mixed>  $tokens
     * @param  array<string, string>  $fontAliases
     */
    public function theme(array $tokens, array $fontAliases = []): self
    {
        $this->theme = $tokens;
        $this->fontAliases = $fontAliases;

        return $this;
    }

    /** @param  array<string, string>  $files  file name in resources/fonts => a URL that serves it */
    public function fontFiles(array $files): self
    {
        $this->fontFiles = $files;

        return $this;
    }

    /** @param  array<string, string>  $icons  file name in resources/icons, without .svg => trusted SVG */
    public function icons(array $icons): self
    {
        $this->icons = $icons;

        return $this;
    }

    /** The route's layout, for its bars. */
    public function layout(?NativeLayout $layout): self
    {
        $this->layout = $layout;

        return $this;
    }

    /** The screen's route, which lights up its tab. */
    public function uri(string $uri): self
    {
        $this->uri = $uri;

        return $this;
    }

    /** `light` or `dark`. Without it the page follows the reader's own setting. */
    public function appearance(?string $appearance): self
    {
        $this->appearance = $appearance;

        return $this;
    }

    /** `ios` frames it as an iPhone, `android` leaves it bare. */
    public function platform(string $platform): self
    {
        $this->platform = $platform;

        return $this;
    }

    /**
     * Where the browser gets an image the app has at an absolute path.
     *
     * @param  Closure(string): ?string  $resolver
     */
    public function images(Closure $resolver): self
    {
        $this->images = $resolver;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /** The wire tree, as the phone would get it plus the captured web attributes. */
    public function tree(): array
    {
        return $this->isolated(fn () => $this->build());
    }

    public function toHtml(): string
    {
        return $this->isolated(function () {
            $tree = $this->build();
            $nonce = bin2hex(random_bytes(16));

            return WebShell::document(
                html: WebRenderer::screen($tree),
                title: $this->title,
                head: $this->head($nonce),
                fonts: WebShell::fontFaces($this->fontFiles),
                ios: $this->platform === 'ios',
                htmlClass: $this->appearance === 'dark' ? 'edge-dark' : '',
            );
        });
    }

    private function head(string $nonce): string
    {
        $theme = WebShell::themeCss($this->appearance);
        // `dark:` classes follow the appearance asked for, not the reader's.
        $dark = $this->appearance !== null ? '@custom-variant dark (&:where(.edge-dark, .edge-dark *));' : '';

        return '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; base-uri \'none\'; form-action \'none\'; '
            ."script-src 'nonce-{$nonce}'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https: http: data:; img-src https: http: data:\">\n"
            ."<meta name=\"referrer\" content=\"no-referrer\">\n"
            ."<script nonce=\"{$nonce}\" src=\"".self::TAILWIND."\"></script>\n"
            ."<style type=\"text/tailwindcss\">\n{$dark}\n{$theme}\n</style>";
    }

    /** @return array<string, mixed> */
    private function build(): array
    {
        $screen = new class extends NativeComponent
        {
            public ?Closure $build = null;

            public ?NativeLayout $chrome = null;

            public function render(): Element
            {
                NativeElementCollector::reset();
                NativeElementCollector::setCallbacks($this->nativeCallbacks);
                NativeElementCollector::setOwner($this);
                ($this->build)();
                NativeElementCollector::takePollIntervals();
                $content = NativeElementCollector::collect();
                $bar = $this->capturedOnTopBar($content);
                $root = $this->wrapWithChrome($content);

                foreach ($bar as $prop => $value) {
                    $root->setProp('nav_'.$prop, $value);
                }

                return $root;
            }

            protected function chromeLayout(): ?NativeLayout
            {
                return $this->chrome;
            }

            /**
             * Core folds an inline top bar into the chrome root. Releases up to
             * 4.10.2 leave the captured attributes behind, and IosPreview reads
             * them there. Setting them again on a newer core changes nothing.
             *
             * @return array<string, mixed>
             */
            private function capturedOnTopBar(Element $content): array
            {
                foreach ([$content, ...$content->getChildren()] as $element) {
                    if ($element->getType() === 'top_bar' && ! $element->isCustomChrome()) {
                        return array_intersect_key(
                            $element->getResolvedProps(new CallbackRegistry),
                            array_flip(NativeElementCollector::capturedAttributes()),
                        );
                    }
                }

                return [];
            }
        };
        $screen->build = $this->build;
        $screen->chrome = $this->layout;
        WebScreenRunner::attach($screen, $this->uri);

        return WebScreenRunner::renderTree($screen);
    }

    /**
     * Run with this document's theme and flags in place, and put back what
     * was there, whether or not the screen could be drawn.
     */
    private function isolated(Closure $draw): mixed
    {
        if (! class_exists(self::THEME)) {
            throw new RuntimeException('ScreenDocument draws with a theme, which nativephp/mobile-ui holds. Install it first.');
        }

        $themeBefore = $this->themeState();
        $resolversBefore = $this->resolverState();
        $capturedBefore = NativeElementCollector::capturedAttributes();
        $imagesBefore = WebRenderer::localSrcResolver();
        $configBefore = config('native-ui.theme');

        try {
            // Icons by their Material names, which the web's icon font has.
            System::rememberPlatform('android');
            WebAttributes::capture(ios: $this->platform === 'ios');
            WebRenderer::setMobilePreview(true);
            WebRenderer::setIosPreview($this->platform === 'ios');
            // An app's own files are never read from this machine.
            WebRenderer::setLocalSrcResolver($this->images ?? fn () => '');
            WebTheme::useIcons($this->icons);
            (self::THEME)::fonts($this->fontAliases);
            (self::THEME)::load($this->theme);
            TailwindParser::setThemeResolver(fn (string $token) => $this->color('light', $token));
            TailwindParser::setThemeDarkResolver(fn (string $token) => $this->color('dark', $token));

            return $draw();
        } finally {
            NativeElementCollector::reset();
            NativeElementCollector::setOwner(null);
            NativeElementCollector::setCallbacks(null);
            NativeElementCollector::stopCapturingAttributes();
            foreach ($capturedBefore as $attribute => $prop) {
                NativeElementCollector::captureAttribute($attribute, $prop);
            }
            System::rememberPlatform(null);
            WebRenderer::setMobilePreview(false);
            WebRenderer::setIosPreview(false);
            WebRenderer::setLocalSrcResolver($imagesBefore);
            WebTheme::useIcons(null);
            $this->themeState($themeBefore);
            config(['native-ui.theme' => $configBefore]);
            TailwindParser::setThemeResolver($resolversBefore[0]);
            TailwindParser::setThemeDarkResolver($resolversBefore[1]);
        }
    }

    private function color(string $mode, string $token): ?string
    {
        $value = (self::THEME)::get("{$mode}.{$token}");

        return is_string($value) ? $value : null;
    }

    /**
     * The theme store as it is, or put back as it was. Theme::all() derives
     * tokens, so loading its answer again would not restore the same thing.
     *
     * @param  array{array<string, mixed>, array<string, string>}|null  $restore
     * @return array{array<string, mixed>, array<string, string>}
     */
    private function themeState(?array $restore = null): array
    {
        return Closure::bind(static function () use ($restore) {
            if ($restore !== null) {
                [self::$tokens, self::$fonts] = $restore;
            }

            return [self::$tokens, self::$fonts];
        }, null, self::THEME)();
    }

    /** @return array{?callable, ?callable} */
    private function resolverState(): array
    {
        return Closure::bind(
            static fn () => [self::$themeResolver, self::$themeDarkResolver],
            null,
            TailwindParser::class,
        )();
    }
}
