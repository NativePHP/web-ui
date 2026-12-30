# Changelog

All notable changes to `nativephp/web-ui` are documented here. The format
follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

- Add `ScreenDocument`, which draws one screen from its elements alone as a
  standalone page, with a theme, fonts and icons that belong to it and not to
  the running app.
- Draw `custom:` icons from the app's own SVG files.
- Fix browser input and action events on NativePHP versions that expose
  `dispatchUiEvent()`, retaining the legacy dispatcher for older versions.
- Draw `popover` as a bubble while it is visible. A closed one showed its
  content in the page.
- Fold `accordion` content away until it is expanded, and report changes.
- Scroll inside a `refreshable`, keep a `bottom_bar` at the bottom of the
  screen, and read bare hex color classes such as `from-#B72D55`.
- Leave the alignment of an element placed with the `absolute` class to its
  own classes. Its children were always centered.
- Add `?_platform=ios`, a dev preview that frames a screen as an iPhone does:
  status bar, safe areas, glass title and tab bars, rounded icons, and
  children clipped to rounded corners. Pages without it are unchanged.
- Read `web-class`, `web-title-class` and `web-title-font`, which style the
  web's drawing of a part the phone draws itself, such as a top bar. On a top
  bar they need a `nativephp/mobile` that passes them on.
- Open a pressable's `:menu` when it is tapped. Its rows were drawn in the page.

First public alpha, installable from `main`. Renders `Route::native()`
screens as HTML in a browser from the same Blade source the mobile app
ships.

- Stateless Livewire-style protocol: sealed HMAC snapshots, APP_KEY-hashed
  endpoints, uploads with progress.
- Client runtime (`edge-web.js`): keyed DOM morph, event queue, SPA nav,
  effects, polls, lazy boot, virtual-list windowing, overlay focus trap.
- `edge:css` build-time Tailwind compilation and `edge:watch` live updates.
- Browser drivers standing in for device APIs, with per-action loading and
  dirty tracking.
- Time-travel replay viewer for recorded tree sessions.
