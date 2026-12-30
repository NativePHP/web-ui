<?php

namespace Native\Mobile\Edge\Web\Renderer;

use Native\Mobile\Edge\NativeElementCollector;

/**
 * The Blade attributes WebRenderer reads as they were written, which core
 * would otherwise parse into layout or drop. Registered with core's generic
 * capture registry before a render, for every way of drawing a screen here.
 */
class WebAttributes
{
    /** Registering again is harmless, so a reused worker can do it per request. */
    public static function capture(bool $ios = false): void
    {
        // The raw class string (real Tailwind runs in the browser), raw inline
        // style (runtime-computed values the build-time class scan can't see),
        // and the web= icon name.
        NativeElementCollector::captureAttribute('class', 'web_class');
        NativeElementCollector::captureAttribute('style', 'web_style');
        NativeElementCollector::captureAttribute('web', 'web_icon');
        // `id="pricing"` → a real DOM id, so in-page anchors (`#pricing`),
        // analytics hooks and CSS can target an element by name.
        NativeElementCollector::captureAttribute('id', 'web_id');
        // `web-class`, `web-title-class` and `web-title-font` style the web's drawing of parts the
        // phone draws itself, such as a top bar and its title.
        NativeElementCollector::captureAttribute('web-class', 'web_only_class');
        NativeElementCollector::captureAttribute('web-title-class', 'web_title_class');
        NativeElementCollector::captureAttribute('web-title-font', 'web_title_font');

        // The SF Symbol says whether an icon is a filled one.
        if ($ios) {
            NativeElementCollector::captureAttribute('ios', 'web_ios');
        }
    }
}
