# Floating picture and floating video (BD-607)

Owned by `blank-desk-media`. No theme file is needed.

## Behaviour

| Case | What happens |
|---|---|
| A reader opens an article (`bd_story`) | One picture shows in the bottom corner for the set time |
| Show time | 3, 5 or 10 seconds (option `bd_float_seconds`). Any other value becomes 5 |
| Close | A button with an accessible label, or Escape, or the timer |
| Repeat | Once per session (`sessionStorage`) |
| Reduced motion | `prefers-reduced-motion: reduce` hides the picture and the script does not show it |
| Small screen | Picture is at most 60vw wide, sits above the video window |
| Option off | Nothing prints. No CSS or script is loaded |
| No picture set | Nothing prints |
| Home, desk page, archive, feed | Nothing prints |
| The video window | A small panel with a play link. A click opens the video URL in a new tab |

## Options

| Option | Value | Rule |
|---|---|---|
| `bd_float_active` | 0 or 1 | master switch |
| `bd_float_image` | attachment ID, or an http(s) URL to an image or SVG | anything else prints nothing |
| `bd_float_seconds` | 3, 5 or 10 | other values become 5 |
| `bd_float_video_url` | http(s) URL | anything else prints nothing |

Set them with `wp option update`. There is no settings screen yet.

## Safety and privacy

- An SVG is shown through `<img>`, so script inside the file cannot run.
- Only `http` and `https` URLs are used, so a stored `javascript:` value prints nothing.
- Every printed value is escaped with `esc_url` or `esc_attr`.
- No cookie, no tracking, no remote script, no third-party embed. Clicking the video is the consent.
- Width and height are set, so the picture cannot shift the layout.

## Files

- `includes/float.php` — options, markup, the `wp_footer` print, the asset enqueue.
- `assets/float.css` — the panel, the close button, reduced motion, small screens.
- `assets/float.js` — 30 lines, no library: show, close, Escape, timer, once per session.
- `tests/live-media.php` — 15 checks for this feature.

## Verified on a real page

Staging 8181, story `/Rome/Italian/Economy/hermes-idempotent-story`, options on, 5 seconds:

```
1 class="bd-float"      1 data-seconds="5"      1 float.css      1 float.js
1 class="bd-float-close"
1 class="bd-float-video" 1 rel="noopener noreferrer" 1 Watch the video in a new tab
home page markup count: 0
desk page markup count: 0
story page after the option is off: 0
```
