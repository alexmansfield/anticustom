# Hand-fixed layout bugs in git history, and the checks that would have caught them

Resolves ticket [#78](https://github.com/alexmansfield/anticustom/issues/78)
(part of map [#77](https://github.com/alexmansfield/anticustom/issues/77),
feeding dossier [#76](https://github.com/alexmansfield/anticustom/issues/76)
lesson 6: "a checker that can't catch a bug we already fixed by hand isn't
trustworthy").

**Method.** I walked all 101 commits on `main` (plus the pre-squash commits
on `origin/m3-color`, which `main` squashed into `b9d2a62`). I grepped commit
messages for overflow/clip/wrap/contrast/heading/spacing/fix/responsive/mobile/width
and diffs under `components/*/styles`, `components/*/templates`, `styles/` and
`fields/styles.json` for overflow, wrap and breakpoint changes. Sources are commit
messages, diffs, PR bodies (#69, #75), issues (#52, #53) and ADRs (0028, 0029).
"Measured" means I reproduced the state in headless Chrome 159 (macOS). The old
trees came from `git archive <sha> components styles fields`, rendered through
`anti_component()` with tokens from that tree's `styles/generate.php` and all
`_base.css` + `plato.css`, inside a same-origin iframe whose width sets the
viewport. anticustom sets no `font-family`, so text widths are Chrome's default
font and the pixel thresholds below depend on the font. Anything not measured
or stated in a primary source is marked *(unverified)*.

## Summary

| # | Bug | Broken → fixed | Component(s) | Kind | Predicate certainty | Reproducible from old CSS/templates alone? |
|---|-----|----------------|--------------|------|---------------------|--------------------------------------------|
| 1 | Viewport `@media` breakpoints ignore the component's real width | `bff7a4d` → `42aa94c` (#69) | card, container, faq, hero, stats, testimonial (+ card/testimonial plato & aristotle) | layout (responsive) | simulated (or decided as a lint) | **Yes**, CSS only. But it shows **only when container width ≠ viewport width** |
| 2 | Heading scale too large: one word overflows/clips on a phone | `56fd60b` (mobile 114px) / `eb5dee4` (static 177px) → `a796b6e` (#75) | intro (size `l` → `--h1`), hero (uses intro `l`), stats (`--h1`/`--h2`) | overflow / clipping | simulated | **No.** Needs old **token data** (`styles/defaults.json`), not old CSS. The current generator reproduces it from the old JSON |
| 3 | Hero `size` had no effect (dead modifier selectors) | `bff7a4d` → `f5bddfd` | hero | layout (sizing) | decided (static selector reachability) or simulated | **Yes**, old `hero/_base.css` alone (measured) |
| 4 | `.anti-style-highlight` dark-on-dark, 1.3:1 | `7e2981d` → `bc6f471` (branch `m3-color` only; never on `main`) | leantext named style (rendered in card, intro samples) | contrast | decided | Needs old `fields/styles.json` **and** the M3.3 token data. Exists only on `origin/m3-color` |
| 5 | Subtle borders/fills rendering as heavy lines after the colorway→palette sweep | `7e2981d` → `bc6f471` (branch `m3-color` only) | 22 refs across badge, boolean, button, card, code-block, faq, hero, input, section, select, stats, table, testimonial, textarea | taste (weight) | taste | Old CSS + M3.3 tokens; branch-only |
| 6 | Contrast scale's faintest fills too heavy (#53) | `b9d2a62` → `a421707` | table header/zebra, card body, anything on `ultra-soft-contrast` | taste (AA passed, 5.60:1) | taste | **No**, token data only (`defaults.json`). Current generator reproduces it (generator unchanged since) |
| 7 | code-block plato lost its dark-editor identity (#52) | `b9d2a62` → `0476d29` | code-block (plato) | taste/identity (legible) | taste, or decided if identity were declared | **Yes**, old `code-block/styles/plato.css` on current tokens *(unverified by render)* |
| 8 | Inherited-colorway children painted an opaque box over the parent's background | `be41d3a` → `215c82f` | intro (inside hero), card, code-block, faq, section, stats, table, testimonial, hero | occlusion | decided-on-render (computed style) / simulated (pixels) | Faithful repro needs the old tree (hero then composed an intro **child**; tokens were `--colorway-*`) *(unverified by render)* |
| 9 | Explorer served an **empty** `#anti-tokens` block; it only looked styled because of client-side JS | `d04aceb` → `27bb9cc` (branch `m3-color` only) | explorer / generator (not a component) | harness integrity | decided | Needs old `styles/generate.php` |

Searched for but **not found** as a hand-fixed bug: heading-order regressions,
spacing regressions, text wrapping fixes (`overflow-wrap`/`word-break`/`hyphens`
were never added or changed in component CSS), and any WCAG failure on `main`.
See the end of this doc.

---

## 1. Viewport media queries (pre-#69)

- **Range.** The width `@media` rules arrived with the Phase 1 bootstrap,
  `bff7a4d`. The named-style copies came in `408da73` (card) and `be41d3a`
  (testimonial). All twelve became `@container` in `42aa94c` (PR #69), with
  widths unchanged. The explorer's `.anti-playground__preview` gained
  `container-type: inline-size` in the same commit. ADR 0029 records the
  decision.
- **Observable failure.** From the PR #69 body: "the AntiPress editor opens its
  side panels by padding `<body>`, so the page canvas shrinks while the
  viewport doesn't, and a 688px canvas rendered desktop multi-column layouts"
  (Nonboxed/antipress#59). ADR 0029 adds that the explorer preview pane "has
  the same problem".
- **Exposing conditions.** The component's available width must differ from
  the viewport width and straddle a breakpoint (639, 768, 900 or 1024px). In
  the PR's case that was a 1280px window with 272px + 320px of body padding,
  leaving 688px.
- **Measured.** 1280px viewport, body padding `0 320px 0 272px`, body as the
  query container:
  - hero: old CSS gives `min-height: 600px` and actions `flex-direction: row`
    (desktop). New CSS gives 450px and `column`. That matches the PR's own
    verification.
  - container (`columns: 4`) of 4 cards titled "Accessibility": old CSS keeps 4
    columns of 160px, and every `.anti-card__title` overflows (scrollWidth 210
    vs clientWidth 114). The overflow is **clipped** by the plato skin's
    `.anti-card { overflow: hidden }`, so the document never scrolls. New CSS drops to 2
    columns and nothing overflows.
  - Control: with "Internationalization" both versions overflow (338 > 306 in
    the new 2-column layout). On current `main` (post-#75 tokens) the same case
    is clean at 688 canvas and at 320–1100px viewports.
  - **When viewport = container (688px viewport, no padding), the old and new
    CSS give identical results.**
- **Predicate that flags old and passes new.**
  - *Simulated, content-dependent:* over a sweep where **container width and
    viewport width vary independently**, no element inside the component has
    `scrollWidth > clientWidth`. It catches #69 only with content long enough
    to overflow a desktop-width column (the 13-char word did; short sample
    content would not).
  - *Simulated, content-independent (metamorphic):* a component's computed
    layout at (viewport V, container W) equals its layout at (viewport W,
    container W).
  - *Decided (lint):* component CSS contains no width `@media` rule. That is
    now the GUIDE rule from #69/ADR 0029. It is a code-shape check, not a
    layout invariant.
- **New failure mode the fix introduced (ADR 0029).** "Without one [a query
  container], `@container` rules never match and components stay in their
  default (wide) layout instead of breaking." Measured: new CSS with body
  padding but **no** `container-type` renders the desktop hero (600px, row),
  the same as the old bug. The host contract is a check target in its own
  right: some ancestor must have `container-type: inline-size`.
- **Reproducible from old CSS alone?** Yes. `42aa94c` changed only CSS, GUIDE
  and the ADR (plus the explorer's playground.css). A fixture must still supply
  a **host whose container is narrower than the viewport**.

## 2. Heading scale too large (pre-#75)

- **Range.**
  - The desktop ratio 1.618 is in `bff7a4d`'s `defaults.json` (`baseSize 16,
    scale 1.618`). The pre-M1 generator computed `round(16 × 1.618^5)` = 177px
    as a static `--heading-1`.
  - M1 `758c42b` kept 1.618. Its message records a live test where "ratio
    1.618->1.333 moved --h1 177->67px". That is the value #75 later adopted.
  - M2 `56fd60b` made the scale per-device: mobile 15 × 1.5 (h1 = 114px),
    desktop 16 × 1.618 (177px), and fluid `--h1: clamp(114px, calc(90.6px +
    6vw), 177px)`.
  - Fixed in `a796b6e` (PR #75): mobile 1.2, desktop 1.333, giving `--h1:
    clamp(37px, calc(25.8571px + 2.8571vw), 67px)`. The PR changed only
    `defaults.json`, the GUIDE table and the verify assertion.
- **Observable failure.** From the PR #75 body: "h1 was 114px on a 390px phone
  and 177px on desktop. On a phone, a single word like 'Flattened' was wider
  than the screen."
- **Consumers.** `--h1` is read by `.anti-intro[data-size="l"] .anti-intro__title`
  and by `.anti-stats__number` at container widths above 768px. Hero renders
  its title inside `.anti-intro[data-size="l"]`, so hero titles are h1-sized
  whatever their semantic `level`.
- **Measured** (hero, `title: "Flattened"`, old tokens vs new):

  | viewport | old font-size | title scrollW / clientW | text right edge vs hero right | new |
  |---|---|---|---|---|
  | 320 | 114px | 443 / 284 | 461 vs 320 | 37px, fits |
  | 390 | 114px | 443 / 354 | 461 vs 390 | 37px, fits |
  | 480 | 119.4px | 464 / 443 | 482 vs 480 | fits |
  | 520 | 121.8px | 473 / 473 | fits | fits |
  | 768, 1280 | 137 / 167px | fits | fits | fits |

  With this font, a 9-letter word overflows somewhere between 480 and 520px.
  **Inside hero, `document.documentElement.scrollWidth` stays equal to the
  viewport** because `.anti-hero` has `overflow: hidden`: the word is clipped,
  not scrolled. Standalone intro (`size: l`) at 390px does make the page
  scroll (document scrollWidth 461).
- **Exposing conditions.** A narrow width (≤ ~480px here), the h1 visual size
  (intro `l` / hero), and a long unbreakable word. Short words, `size: m`
  intros and desktop widths pass.
- **Predicate.** *Simulated:* for every text-bearing element in the
  component, `scrollWidth ≤ clientWidth`, or the text's range rect lies inside
  the nearest clipping ancestor. It must be **element-level**: a page-level
  "no horizontal scroll" check passes the broken hero. The preservation partner
  (dossier lesson 2) matters here, because the hero already carries the reward
  hack in its CSS: `overflow: hidden` turns overflow into silent clipping.
- **Reproducible from old CSS alone?** **No.** The bug lives in token data.
  `generate.php` is unchanged between `a796b6e^` and `a796b6e`. Running the
  current generator on `git show a796b6e^:styles/defaults.json` reproduces
  `--h1: clamp(114px, calc(90.6px + 6vw), 177px)` exactly. A fixture needs to
  carry the token file (or the emitted token CSS), not just component CSS.

## 3. Hero `size` had no effect (dead modifier selectors)

- **Range.** From `bff7a4d` (template `php.php` emitted `anti-hero--{$size}`
  with schema values `sm|md|lg`, while CSS defined `.anti-hero--s/--m/--l`) to
  `f5bddfd`. The `f5bddfd` message says: "fixes dead hero size CSS
  (.anti-hero--s/m/l never matched the template's sm|md|lg values, so
  min-heights and the mobile shrink rule never applied)".
- **Observable failure.** Every hero size rendered at content height, with no
  min-height and no mobile cap. Measured at `f5bddfd^`: sm/md/lg heights were
  280/294/294px with `min-height: 0px` at both 1280 and 390. At `f5bddfd` they
  were 372/522/744 (min-heights 300/450/600), and lg was capped to 450 at 390px.
- **Exposing conditions.** None, width-independent. Any hero shows it.
- **Predicate.**
  - *Decided, static, no browser:* every modifier selector in a component's
    CSS is reachable from some value the template can emit for a schema enum.
    The old `--s/--m/--l` are unreachable from `sm|md|lg`, which flags it; the
    new `--sm/--md` are reachable, which passes.
  - *Simulated:* distinct `size` values produce distinct `min-height` (or
    rendered height).
- **Reproducible from old CSS alone?** Yes. Measured: old `hero/_base.css`
  dropped into the current tree gives 183/196/196px and `min-height: 0px` for
  sm/md/lg.

## 4. `.anti-style-highlight` dark-on-dark (M3.3, branch only)

- **Range.** `7e2981d` (M3.3 palette break) → `bc6f471` ("M3 follow-up:
  realign subtle borders/fills"), both on `origin/m3-color`. `main` received
  the squash `b9d2a62`, so **the broken state never existed on `main`**.
- **Failure.** From the `bc6f471` message: ".anti-style-highlight background →
  ultra-soft-contrast (dark-on-dark 1.3:1 → legible 5.6:1)". The M3.3 sweep was
  name-preserving, but `soft-contrast` changed meaning from the softest step
  (~L80) to a medium-dark L35. In `fields/styles.json` the highlight
  `background` moved from `--palette-soft-contrast` to
  `--palette-ultra-soft-contrast`, and text stayed `--palette-hard-contrast`.
- **Exposing conditions.** Width-independent. Any leantext containing a
  highlight span on the default palette. The explorer's card sample includes
  one.
- **Predicate.** *Decided:* the WCAG ratio of each declared (background, color)
  pair, resolved through the default palette, is ≥ 4.5. **The current
  `styles/verify.php` matrix would not catch it.** Its advisory pairs are
  surface vs hard/ultra-hard contrast and intent vs `-on` (lines ~528–560). It
  doesn't read pairs out of component CSS or `fields/styles.json`.
- **Reproducibility.** Needs the M3.3-era `fields/styles.json` and token data.
  Fetchable only from `origin/m3-color`.

## 5. Subtle borders/fills heavy after the sweep (branch only)

Same range and cause as #4. From `bc6f471`: "Borders/fills designed for a light
hairline were rendering heavy". The fix moved 22 border/outline/background refs
to `ultra-soft-contrast` ("a card border now reads a soft 2.4:1 not a heavy
line"). Muted **text** stayed on `soft-contrast` because "L65 would fail". This
is **taste**: no invariant was violated. The one decided side-fact is that the
fix *preserved* text legibility on purpose, an example of a fix constrained by
a contrast floor.

## 6. Contrast scale's faintest fills too heavy (#53)

`b9d2a62` → `a421707`, `defaults.json` only. Issue #53: "Not a legibility
failure. Everything still passes AA (table header 5.60:1)… aesthetic weight".
The fix renamed the light-side contrast steps to mirror the dark side
(`surface` → white, `ultra-soft` → L90 `#dedede`, `soft` → L80 `#bebebe`).
**Taste.** No gate would flag it. Reproducible from the old `defaults.json`
with the current generator. Checked: `generate.php` has no diff since
`a421707^`, and the old JSON emits `--palette-ultra-soft-contrast:
var(--neutral-semi-light)`.

## 7. code-block lost its dark identity (#52)

`b9d2a62` → `0476d29`, `code-block/styles/plato.css` + schema. Issue #52: "It
is legible, but it reads as a plain light box, not a code editor… Cosmetic".
The fix pinned plato to fixed dark neutral ramp tokens. **Taste/identity.** A
decided check would need the skin to *declare* its identity, for example "this
skin's background luminance < X in any palette". No such declaration exists
today. Old `plato.css` on current tokens should reproduce it, since the
background resolves to `--palette-surface` (white since `a421707`)
*(unverified by render)*.

## 8. Opaque backgrounds on inherited-colorway children

- **Range.** `be41d3a` ("add … colorway root styling") gave intro plato
  `background-color: var(--colorway-base, #ffffff)` (the diff shows it). The
  backgrounds became conditional on `[data-colorway]` in `215c82f`.
- **Failure.** From the `215c82f` message: "Components that inherit a colorway
  no longer paint their own background-color, allowing parent background
  images and gradients to remain visible." In that era hero composed an `intro`
  **child** (`215c82f^:components/hero/templates/hero.php`), so the intro's
  white box covered the hero's background image. This motive comes only from
  the commit message; no issue or PR exists.
- **Exposing conditions.** Width-independent. A parent with a background image
  or colour, and a child without its own colorway.
- **Predicate.** *Decided on a render:* a component with no explicit
  colorway/palette attribute has a transparent computed `background-color`.
  *Simulated:* the parent background is visible through the child (pixel
  sampling).
- **Reproducibility.** A faithful repro needs the old tree. Hero has since been
  flattened (`7b4b4ec`) and tokens renamed `--colorway-*` → `--palette-*` (M3),
  so old CSS on new templates/tokens is not the same page *(unverified)*.

## 9. Explorer's server-side token CSS was empty (branch only)

`d04aceb` (M3.2 library-mode guard) → `27bb9cc`, both on `origin/m3-color`.
From the `27bb9cc` message: the guard "bailed whenever generate.php was
`include`d… This left the explorer's `<style id="anti-tokens">` block empty;
the tool only looked styled because panel.js injects overrides client-side, so
initial paint was unstyled". This is not a component layout bug. It matters to
the harness because **a check reading the explorer after JS ran would have
passed an empty server stylesheet**. *Decided:* the server-rendered
`#anti-tokens` is non-empty and contains the spec tokens.

---

## How the explorer renders a component (for fixtures)

From `explorer/index.php`, `explorer/views/components.php`,
`explorer/shared/*.php`, `explorer/js/playground.js` and
`explorer/css/{explorer,playground}.css` at `a796b6e`:

- **Server render of the page.** `index.php` builds `<style id="anti-tokens">`
  from `explorer_get_token_css()`, which `include`s `styles/generate.php` with
  `$argv[0]` spoofed to `generate.php` (the #9 seam). It builds
  `<style id="anti-components">` from `explorer_get_component_css($style)`:
  every component's `_base.css` + `{style}.css`, with the style taken from the
  `antiExplorer_style` cookie (default `plato`). `index.php` also inlines
  `defaults.json`, `tokens.schema.json` and the followed spec as JS globals for
  `panel.js`.
- **Initial component.** `views/components.php` server-pre-renders the
  component named by the `antiExplorer_selectedComponent` cookie (else the
  first in category order). Props are `get_default_props(schema)` merged with
  a hard-coded `$samples[...]` array, rendered with `anti_component()`. The
  result is handed to JS as `window.__antiInitialPreview`.
- **Subsequent renders.** `playground.js` POSTs `{component, props}` (plus
  `children` parsed from a JSON textarea) to `/shared/render.php`, which
  returns the HTML fragment from `anti_component()`. Alpine injects it into
  `.anti-playground__render` inside `.anti-playground__preview`. Per-component
  CSS for the source view comes from `/shared/component-css.php?name=…&style=…`
  (`?all=1` returns every component).
- **Token overrides are client-side.** `panel.js` applies localStorage edits
  over the server stylesheet (see #9). Server output and what the browser shows
  can differ.
- **Width.** The preview pane is the query container (since #69). Its width
  is the viewport minus the left panel (200px nav, or 56 + 320 open, or 0
  hidden) and the right component panel (same sizes). Those states come from
  localStorage. `.anti-playground__render` adds 24px padding, is a flex box
  centred on both axes, and has `overflow: auto`. **Container width and viewport
  width therefore already differ in the explorer**, which is the condition #1
  needs. But they differ by panel state, not by a controllable parameter, and a
  component that overflows the pane scrolls inside `.anti-playground__render`
  rather than the page.
- **No URL addressing.** Component, props and style are chosen through cookies
  or localStorage and Alpine state, not query parameters. `/shared/render.php`
  (POST JSON → fragment, no CSS) is the only addressable render seam.
- **Stale sample.** The hero sample in `$samples` still passes the pre-flatten
  `children: [intro, button]` shape. The flattened hero template (`7b4b4ec`)
  ignores it, so the explorer's hero preview shows schema defaults ("Welcome to
  Our Site", one CTA).

My reproductions bypassed the explorer: a standalone page per (tree, component,
props) with tokens + all `_base.css`/`plato.css`, `body` as the container, and
an iframe to set the viewport. Headless Chrome would not go below a 500px
window, so the iframe was needed.

## Implications for the first-invariant choice (facts, not a decision)

1. Of the nine items, **one** (#2, pre-#75) is a classic text-overflow bug on
   `main`. It is caught by an element-level `scrollWidth > clientWidth` (or
   range-rect-vs-clip-ancestor) predicate at widths ≤ ~480px with a single 9+
   letter word in an h1-sized title.
2. **Page-level overflow checks miss #2 inside hero.** `.anti-hero` and `.anti-card` (in both the
   plato and aristotle skins) have `overflow: hidden`, so the document
   never scrolls; the text is clipped. The clip that dossier lesson 2 warns an
   agent might add **already exists** in shipped CSS.
3. **#1 (pre-#69) is invisible to a viewport-only width sweep.** With
   container = viewport, old and new CSS render identically (measured). An
   overflow predicate flagged it only when container width (688) ≠ viewport
   (1280) **and** content was long enough ("Accessibility" yes, short samples
   no). A metamorphic (V, W) vs (W, W) comparison or a static no-`@media` lint
   catches it regardless of content.
4. ADR 0029's host contract (an ancestor must declare `container-type`) is
   itself a failure mode. Without it, current CSS reproduces the #1 symptom.
   Any fixture or harness host must declare a container, or it tests nothing
   below desktop.
5. **#3 is caught by a decided, browser-free check** (schema enum → emitted
   class → CSS selector reachability). It needs no width sweep or fuzzing.
6. Contrast: the one real WCAG failure (#4, 1.3:1) never reached `main`, and
   the existing `styles/verify.php` advisory matrix does not cover the
   (background, color) pairs where it occurred. #5, #6 and #7 passed AA and
   were fixed on taste grounds.
7. **Fixture representation.** "Old CSS alone" reproduces #1, #3 and (likely)
   #7. #2 and #6 need old **token data** (`defaults.json`) but **not** an old
   generator: the current `generate.php` reproduces both exactly from the old
   JSON. #4, #5 and #9 exist only on `origin/m3-color`. #8 needs the whole old
   tree.
8. Width-dependence: only #1 and #2 depend on width. #3, #4, #6, #7, #8 and #9
   are width-independent.
9. No heading-order regression was ever fixed by hand. M4 (`9e8319e`) replaced
   hard-coded `<h2>/<h3>` with the `level` field as a capability change. ADR
   0028's `heading-order` (R1–R3) therefore has **no historical known-bad
   fixture** in this repo.
10. Excluded or uncertain: `4b308a4` removed `overflow: hidden` from card
    `_base.css` with no stated motive, and the card skins still set
    `.anti-card { overflow: hidden }` (aristotle has done so since `408da73`),
    so it is not counted as a bug fix. `7478fc9` wired unused derived heading
    tokens (no visible failure stated). `62c34b5`, `a8048bd`, `3309bfb` and
    `c15a025` are explorer-chrome fixes, not component layout.
