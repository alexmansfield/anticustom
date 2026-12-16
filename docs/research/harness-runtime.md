# Harness runtime options: driving a browser deterministically from PHP/CLI

Resolves research ticket [#79](https://github.com/alexmansfield/anticustom/issues/79)
(part of map [#77](https://github.com/alexmansfield/anticustom/issues/77),
source dossier [#76](https://github.com/alexmansfield/anticustom/issues/76)).
Facts only; the choice belongs to grilling ticket #80.

**The question.** [ADR 0004](../adr/0004-browser-layout-invariant-harness.md)
says the layout-invariant harness drives a real browser through the in-session
chrome-devtools MCP (`resize_page`, `take_screenshot`, `evaluate_script`). It
rejected a standalone Playwright/Puppeteer runner because that "adds a Node
toolchain and browser dependency the in-session chrome-devtools MCP already
covers." The dossier asks for a checker that is **deterministic, callable in a
loop, CI-runnable, and emits structured JSON**. This file surveys four ways to
drive the browser against those requirements:

1. in-session chrome-devtools MCP, and its CLI
2. headless Chrome over CDP from PHP (`chrome-php/chrome`)
3. Chrome's own headless command-line flags plus injected measurement JS
4. Playwright and Puppeteer

**Repo facts that bear on this:**

- PHP-first, with no `package.json`.
- No `.github/workflows/`, so there is no CI today.
- No web fonts. Every font stack in `explorer/css/*.css` and `components/*/styles/*.css` is a system stack (`system-ui, -apple-system, sans-serif`; `ui-monospace, …`), so the faces actually used depend on the OS (see §0).
- The checkers to model on, `fields/verify.php` and `styles/verify.php`, print labelled `OK`/`FAIL` lines, count passes and failures, and `exit(1)` on any failure.

---

## 0. Things that hold for every option (all of them drive Chrome)

**Rendering engine.**
- Since Chrome 132.0.6793.0, `--headless` on the Chrome binary runs the
  *new* headless mode. New headless is the same browser code as headful
  Chrome: "Chrome now has unified Headless and headful modes" [cr-headless].
- The old headless implementation now ships only as a separate binary,
  `chrome-headless-shell` [cr-headless].
- Google describes the shell as "in some ways more performant" and calls
  the choice "a trade-off between performance and authenticity" [cr-shell].
- Puppeteer's docs add that `chrome-headless-shell` "does not match the
  behavior of the regular Chrome completely" [pptr-headless].
- Which binary each tool uses by default differs (see §4).

**Width.**
- There are two ways to set the layout width:
  - Resize the window (`--window-size`, MCP `resize_page`).
  - Emulate the viewport (CDP `Emulation.setDeviceMetricsOverride`, which is
    stable, not experimental). It overrides `innerWidth`/`innerHeight` and the
    related media-query results [cdp-json].
- These two behave differently below about 500 px (probes P1–P3 below).
- The MCP's own tool reference warns that for `resize_page`, "Chrome may
  enforce a minimum window size, so the resulting page dimensions can differ
  from the requested values" [mcp-tools].

**Time and animation.**
- CDP `Emulation.setVirtualTimePolicy` replaces real time with a synthetic
  clock. It is marked **experimental** in the protocol [cdp-json].
- The `Animation` domain (`setPlaybackRate`) is experimental too [cdp-json].
- Repo fact: `transition`/`animation` rules exist in at least `boolean`,
  `button`, `card`, `faq`, `input` and `testimonial` styles.

**Fonts.**
- `getComputedStyle(el).fontFamily` returns the declared stack, not the face
  actually used. In probe P2 it returned `"system-ui"`.
- The face actually used comes from CDP `CSS.getPlatformFontsForNode`
  ("platform fonts which we used to render child TextNodes") [cdp-json]. The
  MCP's `get_css_styles` and `evaluate_script` do not return it.
- Playwright's own docs say screenshots differ across platforms because of
  "different rendering, fonts and more". They advise running "in the same
  environment where the baseline screenshots were generated" [pw-snap].
- In the GitHub Actions `ubuntu-24.04` image, the only font package in the
  documented apt list is `fonts-noto-color-emoji` [gha-ubuntu]. With system
  stacks, what `system-ui` resolves to on that runner differs from macOS.
  This holds whichever driver is used.

**Pixels.**
- Composite pixels (text over image, contrast) come from a screenshot.
- CDP `Page.captureScreenshot` returns base64 PNG/JPEG/WebP [cdp-json].
- PHP can decode and sample the PNG with GD (`imagecreatefromstring`,
  `imagecolorat`). GD is in the local PHP build used for the probes.
- Every option below ends in this same "PNG → sample" step. They differ
  only in how the PNG reaches PHP.

**DPR.**
- In every headless probe below, `devicePixelRatio` was 1 unless set
  otherwise.
- `--force-device-scale-factor=2` gave `dpr: 2`.
- CDP device-metrics overrides take a `deviceScaleFactor`. `chrome-php`
  sends 0 by default, which means "no override" [cp-src].

### Local probes (run for this ticket)

Environment: macOS, Google Chrome 159.0.8154.107, PHP 8.5.6,
chrome-php/chrome 1.17.1, on fixture HTML in a scratch dir (not the
explorer). The fixture had one 40px `system-ui` `<h1>` holding a long German
compound word, and a `@media (max-width:400px)` background switch so a pixel
sample shows which width the page was laid out at.

| # | Probe | Result |
|---|-------|--------|
| P1 | Chrome CLI `--headless --window-size=W,900 --dump-dom`, W ∈ {320, 375, 480, 499} | `innerWidth` came back **500** every time. At W = 501 it was 501. |
| P1b | Chrome CLI `--window-size=320,900 --screenshot` | Wrote a **320×900 PNG**, but the `max-width:400px` rule **did not apply** (pixel blue, not red). The image is a 320-wide crop of a layout at least 500 wide. |
| P2 | chrome-php: one launch + one navigation, then `setViewport(W)` → `callFunction` measure → `screenshot` → GD pixel sample, for 10 widths 320–1440 | Each width reported `innerWidth` = W, the media query matched correctly at 320/360/375, and the PNG was W wide. **Launch + navigate: 831 ms. Each width (resize + measure + screenshot + decode): 47–67 ms. All 10 widths: 1.44 s total.** |
| P3 | In-session MCP: `resize_page(320, 900)`, then `emulate(viewport: "320x900x1")` | After `resize_page`: `innerWidth` **500**, media query false. After `emulate`: `innerWidth` 320, media query true. |
| P4 | Chrome CLI `--dump-dom` without `--virtual-time-budget`, async measurement script (`load` → `await document.fonts.ready` → write JSON into DOM), 6 runs at 600 px | The JSON was **missing from the dump in some runs**. One run **hung for over 3 minutes** with no output until killed. With `--virtual-time-budget=2000`: present in 6/6. With `--virtual-time-budget=1000`, one run (at 500 px) was missing it. |
| P5 | Chrome CLI cold vs warm process launch, one width each | First run 1.34 s, then about 0.33 s per launch. |

These are single-machine observations, not benchmarks. The width floor in
P1/P3 may depend on the platform; it has not been checked on Linux.

---

## 1. In-session chrome-devtools MCP (ADR 0004's choice)

**What it is.**
- `chrome-devtools-mcp` is Google's MCP server and CLI ("Chrome DevTools for
  agents"), latest release v1.16.0 (2026-12-09) [mcp-readme] [mcp-rel].
- It uses Puppeteer internally [mcp-readme].
- It requires Node.js LTS, npm and current-stable Chrome. It is configured as
  `npx -y chrome-devtools-mcp@latest` [mcp-readme].
- The source lives in Chromium's `devtools-frontend`; the GitHub repo is a
  read-only mirror [mcp-readme].

**Can it run outside an agent session? Yes, through its CLI.**
- The npm package ships a `chrome-devtools` CLI "to control the browser from
  your terminal without MCP" [mcp-readme].
- The CLI is a client to a background daemon that starts automatically
  [mcp-cli]:
  - It talks over Unix sockets on Linux/Mac.
  - It keeps browser state between commands.
  - It runs until `stop`, or until `--idleTimeout` if one is set.
  - `--sessionId` / `CHROME_DEVTOOLS_SESSION_ID` isolates a daemon and
    browser per session.
- Every MCP tool is a CLI command, called as
  `chrome-devtools <tool> <pageId> --flags`. The exceptions are `wait_for`
  and `fill_form`, which are excluded from CLI generation [mcp-cli].
- `--output-format=json` gives "raw JSON" for "programmatic use" [mcp-cli].
- The CLI waits up to 180 s per call by default (`--rpc-timeout`) [mcp-cli].
- So a PHP loop could `shell_exec('chrome-devtools evaluate_script … --output-format=json')`.
  Each call is a subprocess talking to the persistent daemon.
- Server flags include `--headless` (default `false`), `--isolated` (temporary
  profile), `--viewport WxH` (headless maximum 3840×2160), `--executablePath`,
  `--channel`, and `--chromeArg` [mcp-config].
- Usage statistics are collected by default. Collection is disabled when the
  `CI` environment variable is set [mcp-readme].
- In this repo today the harness would run *inside* a Claude session (ADR
  0004). Nothing in the repo invokes the CLI.

**Measuring and returning results.**
- `evaluate_script` "Returns the response as JSON, so returned values have to
  be JSON-serializable". It accepts inline source or a `sourcePath` file, and
  `filePath` writes the output to disk [mcp-tools].
- `take_screenshot` attaches the image to the response, or writes PNG/JPEG/WebP
  to `filePath` [mcp-tools].
  - With `filePath`, PHP can read the PNG and sample it with GD.
  - Without `filePath`, only the agent sees the image.
- `get_css_styles` returns computed styles for an element by snapshot `uid`
  [mcp-tools].

**Width sweep.**
- `resize_page` resizes the window and runs into the minimum window size
  (P3: asking for 320 gave 500) [mcp-tools].
- `emulate` with `viewport: "<w>x<h>x<dpr>"` sets the viewport override and
  reaches 320 (P3). One page can be re-emulated per width without reloading.
- Caveat: `emulate` "Each call replaces all emulation settings", so color
  scheme, reduced motion and so on must be re-sent with each width
  [mcp-tools].

**Determinism levers.**
- `emulate` also exposes `prefersReducedMotion`, `colorScheme`,
  `forcedColors` and `cpuThrottlingRate` [mcp-tools].
- No virtual-time or animation-pause tool is listed in the tool reference.
  Disabling transitions would take injected CSS or JS through
  `evaluate_script`, or the `initScript` parameter of `navigate_page`
  [mcp-tools] [mcp-config].

**CI.**
- Through the CLI on a runner that has Node and Chrome (the `ubuntu-24.04`
  image ships Node.js 22 and Google Chrome 158 [gha-ubuntu]), with
  `--headless`.
- Running as root in containers or CI images hits Chrome sandbox issues. The
  troubleshooting guide covers them and points to Puppeteer's Linux sandbox
  setup [mcp-trouble].
- Inside an agent session, CI is only possible if CI hosts an agent.

**Dependencies added.** Node + npm and the `chrome-devtools-mcp` package (and
Puppeteer through it), plus Chrome. These are the Node-toolchain costs ADR 0004
cited against Playwright/Puppeteer. In-session use pushes them onto the
developer's agent setup instead of the repo.

---

## 2. Headless Chrome over CDP from PHP: `chrome-php/chrome`

**Maturity and maintenance.**
- MIT licence, about 2.7k stars, not archived.
- Latest release v1.17.1, 2026-12-11, which was a security fix for unsafe
  creation of the temporary user-data directory (#762). Releases 1.16.2,
  1.16.3, 1.17.0 and 1.17.1 all fell between Nov and Dec 2026
  [cp-repo] [cp-commits].
- Supports PHP 7.4–8.6 with Chrome/Chromium 65+. It is "only tested on Linux
  but is compatible with macOS and Windows" [cp-readme].
- Its CI matrix runs PHP 7.4–8.6 against Chrome 122/130/140/150 on
  `ubuntu-24.04`, using `browser-actions/setup-chrome` [cp-ci].

**Dependencies added** (Composer, all pure PHP):
- `chrome-php/wrench` (WebSocket client; requires **`ext-sockets`**)
- `evenement/evenement`
- `monolog/monolog`
- `psr/log`
- `symfony/filesystem`
- `symfony/process`
- `symfony/polyfill-mbstring`

A scratch `composer require` resolved 11 packages, 2.1 MB of `vendor/`
[cp-composer] [wrench-composer].

The repo has no `composer.json` today, so this would be its first.

**API relevant to the harness** [cp-readme] [cp-src]:
- **Launching:** `new BrowserFactory($chromePath)` (or the `CHROME_PATH` env var),
  then `->createBrowser([...])`. Options include `headless` (default true),
  `windowSize`, `noSandbox` ("useful to run in a docker container"),
  `customFlags`, `keepAlive`, and `enableImages`.
- **Default launch flags:** `--headless --disable-gpu --font-render-hinting=none --hide-scrollbars`
  plus background-throttling disablers. Because it is plain `--headless`,
  it runs the new headless mode on current Chrome (§0) [cp-bp].
- **Navigation:** `$page->navigate($url)->waitForNavigation($event, $ms)` with
  events from `DOM_CONTENT_LOADED` through `LOAD` to `NETWORK_IDLE` ("no network
  activity … for at least 500ms"). Timeouts throw `OperationTimedOut`.
- **Running script:** `$page->evaluate($expr)->getReturnValue()` and
  `$page->callFunction($fnDecl, $args)`. Both send `Runtime.evaluate` /
  `callFunctionOn` with `awaitPromise: true, returnByValue: true`, so an async
  measurement function's JSON-able result comes back as a PHP array.
  `addPreScript($js, ['onLoad'=>true])` injects before navigation.
- **Viewport:** `$page->setViewport($w, $h)->await()` → CDP
  `Emulation.setDeviceMetricsOverride`. `setDeviceMetricsOverride([...])`
  exposes `deviceScaleFactor` and `mobile`.
- **Screenshots:** `$page->screenshot(['format'=>'png', 'clip'=>…, 'captureBeyondViewport'=>…])`
  → `->getBase64()` / `->saveToFile()`. `screenshotElement($node)` and
  `getFullPageClip()` are also available.
- **Raw CDP:** `$connection->sendMessage(new Message('Domain.method', [...]))` /
  `$session->sendMessageSync(...)`. This reaches anything the wrappers don't
  cover, such as `Emulation.setVirtualTimePolicy`,
  `Emulation.setEmulatedMedia`, `Animation.setPlaybackRate`, and
  `CSS.getPlatformFontsForNode`.
- **Persistent browser:** `keepAlive` plus `BrowserFactory::connectToBrowser($uri)`
  let later script runs reuse one Chrome.

**Width sweep.**
- One launch and one navigation, then re-emulate per width on the same page.
- P2 measured 831 ms to launch and navigate, and about 50 ms per width for
  resize + measure + screenshot + GD decode.
- Emulation is not bound by the window-size floor (320 px worked).

**Determinism.**
- Font hinting is pinned by default (`--font-render-hinting=none`).
- DPR is controllable through `deviceScaleFactor`.
- Timing is whatever the harness waits on: fonts with `document.fonts.ready`
  inside the awaited function, and paints with `requestAnimationFrame`, both
  used in P2. Virtual time or animation playback rate go through raw CDP;
  both domains are experimental (§0).

**CI.**
- The `ubuntu-24.04` runner image ships PHP 8.3.6, Composer 2.11.3 and Google
  Chrome 158 [gha-ubuntu]. chrome-php's own CI runs on that image [cp-ci].
- The runner's Chrome version moves when the image updates. Pinning it takes
  `browser-actions/setup-chrome` with a version, as chrome-php's CI does
  [cp-ci].

---

## 3. Chrome's own headless CLI flags + injected measurement JS

**What the flags are.** In current Chromium the one-shot flags are handled by
`components/headless/command_handler`, used by both new headless Chrome and
the headless shell. The switches are [cr-switches] [cr-handler]:

- `--dump-dom`
- `--screenshot[=path]`
- `--print-to-pdf[=path]` (with `--no-pdf-header-footer`, `--disable-pdf-tagging`,
  `--generate-pdf-document-outline`)
- `--window-size=w,h`
- `--virtual-time-budget=ms`
- `--timeout=ms`
- `--default-background-color`

**What it actually does.** The command handler's JS [cr-js]:

1. Navigates.
2. Waits for the `load` lifecycle event.
3. If `--virtual-time-budget` is set, turns on
   `Emulation.setVirtualTimePolicy({budget, policy:'pauseIfNetworkFetchesPending'})`
   and waits for the budget to expire.
4. Then:
   - `--dump-dom`: evaluates `doctype + document.documentElement.outerHTML`
     and prints it to **stdout**.
   - `--screenshot`: calls `Page.captureScreenshot`, clipped to the
     `--window-size` width/height after `Browser.setContentsSize`, and writes
     the PNG file.
   - `--timeout`: stops loading after *ms*.

**What can be read back.**
- **Only** the serialized DOM on stdout, or a PNG/PDF file.
- There is no evaluate flag and no structured return channel.
- Injected measurement JS has to be part of the page (for example an inline
  `<script>` the harness adds to the explorer render). It has to write its
  results *into the DOM*, for example
  `<script type="application/json" id="__measure">`, so that `--dump-dom`
  serializes them. PHP then extracts and `json_decode`s that element.
- Geometry and computed styles can travel back this way.
- Composite pixels cannot. They need `--screenshot`, which is a **separate
  invocation** in the probe setup (P1/P1b used separate runs). Whether
  `--dump-dom` and `--screenshot` combine in one process is a question of
  `handleCommands`, which runs each requested command in turn [cr-js]; this
  was not probed.

**Determinism.**
- Timing has to be designed around the `load` → (optional virtual-time budget)
  → dump sequence.
- In P4, an async measurement (`await document.fonts.ready`) **was missing
  from some dumps** without a budget, and once even with a 1000 ms budget.
  One run hung for over 3 minutes until killed.
- `--timeout` and an outside watchdog are the available guards. macOS has
  no `timeout(1)` by default.
- DPR comes from `--force-device-scale-factor`.
- Fonts depend on the host, as in §0.

**Width sweep.**
- One width per Chrome process. A sweep of N widths is N launches (P5: about
  0.33 s warm each), times two if pixels are also needed.
- Widths below the window-size floor (about 500 px on macOS in P1) **cannot be
  laid out**. `--screenshot` still writes a 320-wide PNG, but it is a crop of
  a ≥500 px layout (P1b).
- There is no viewport-emulation flag in the handler's switch list
  [cr-switches].

**Dependencies added.** None beyond a Chrome binary. PHP calls it with
`proc_open`/`shell_exec`.

**CI.** Chrome is preinstalled on `ubuntu-24.04` [gha-ubuntu]. The root and
sandbox caveats from §1 apply (`--no-sandbox`).

---

## 4. Playwright / Puppeteer (for completeness)

**Playwright.**
- Latest release v1.66.0 (2026-12-10) [pw-rel].
- Official languages: Node.js, Python, Java and .NET. There is **no PHP
  binding** [pw-langs].
- The Python package bundles a Node-based driver: "adds the Node.js binary of
  NODE_VERSION" [pwpy-setup]. So even non-Node bindings carry Node.
- By default headless Chromium is the **headless shell**. New headless is
  opt-in through `channel: 'chromium'`. Google Chrome and Edge channels use
  new headless, and the docs warn to "expect different behavior in some
  cases" [pw-browsers].
- Install: `npx playwright install --with-deps [--only-shell|--no-shell]`
  installs browsers and system dependencies "useful for CI" [pw-browsers].
- Determinism features [pw-params] [pw-clock] [pw-page]:
  - Screenshot `animations: "disabled"`: finite animations are
    fast-forwarded to completion, infinite ones are cancelled to their
    initial state.
  - `caret: "hide"`.
  - `scale: "css"`: one image pixel per CSS pixel whatever the DPR.
  - `page.clock` overrides `Date`, timers and `requestAnimationFrame`.
- `page.evaluate` awaits promises and returns serializable values.
- `page.setViewportSize` resizes per page. The docs suggest setting it before
  navigation because "A lot of websites don't expect phones to change size"
  [pw-page].

**Puppeteer.**
- Latest `puppeteer-v26.2.0` (2026-12-15) [pptr-rel].
- Requires Node 22.12+ [pptr-req].
- Downloads Chrome for Testing [pptr-req].
- Defaults to new headless. `headless: 'shell'` picks the headless shell
  [pptr-headless].
- It is the engine under chrome-devtools-mcp [mcp-readme].
- It exposes the same CDP surface as §2 (viewport emulation, evaluate,
  screenshot), in JS.

**For both:**
- Width sweeps re-size one page, as in §2.
- Output is whatever the Node script prints, which can be JSON for PHP to
  consume.
- They add `package.json`, `node_modules` and a browser download. This is the
  toolchain ADR 0004 rejected.
- CI: the runner image has Node 22 [gha-ubuntu]. Playwright's `--with-deps`
  handles Linux packages [pw-browsers].

---

## Trade-off matrix (neutral)

| | 1. MCP (in-session / CLI) | 2. chrome-php (CDP from PHP) | 3. Chrome CLI flags + injected JS | 4. Playwright / Puppeteer |
|---|---|---|---|---|
| **Runs without an agent** | In-session: no. CLI: yes (daemon) | Yes | Yes | Yes |
| **Callable in a PHP loop** | `shell_exec` per call to the CLI daemon | Native PHP API, persistent connection | `shell_exec` per width, new Chrome each time | `shell_exec` a Node script, or a long-lived Node process |
| **Structured return** | JSON (`evaluate_script`; CLI `--output-format=json`) | PHP arrays from `returnByValue` evaluate | JSON smuggled through `--dump-dom` stdout, then parsed | JSON from the Node script |
| **Pixel samples** | Screenshot to `filePath` → GD | Base64 PNG in memory → GD | `--screenshot` file (separate run) → GD | Screenshot buffer/file → GD or JS |
| **Width < ~500 px** | Via `emulate` viewport (not `resize_page`) | Yes (device-metrics override) | **No** (window floor; screenshot is a crop) | Yes (viewport emulation) |
| **Sweep cost (P2/P5)** | One page re-emulated per width (not timed) | ~0.8 s once + ~50 ms/width | ~0.33 s+/width (relaunch) ×2 if pixels too | One page re-sized per width (not timed) |
| **Timing control** | No virtual-time tool; inject CSS/JS | Awaited JS; raw CDP virtual time and animation (experimental) | `--virtual-time-budget` only; P4 showed races and a hang | `animations:'disabled'`, `page.clock`, awaited evaluate |
| **Headless binary by default** | Chrome (new headless) when `--headless` | Chrome new headless (`--headless`) | Whatever binary is called | Playwright: headless shell; Puppeteer: new headless |
| **Font determinism** | Host-dependent | Host-dependent; hinting pinned by default | Host-dependent | Host-dependent; docs say pin the environment |
| **CI (GitHub Actions)** | Node + Chrome on runner; CLI `--headless` | PHP + Composer + Chrome all on `ubuntu-24.04` | Chrome on runner; nothing else | Node on runner + browser install |
| **Dependencies added** | Node, npm, chrome-devtools-mcp (+Puppeteer) | Composer + 11 PHP packages, `ext-sockets` | None (Chrome only) | Node, npm, package + browser download |
| **Fits ADR 0004's "no Node" reason** | In-session: Node lives in the agent setup. CLI: adds Node to CI | Yes | Yes | No |

---

## Sources

- [cr-headless] Chrome for Developers, *Chrome Headless mode* — <https://developer.chrome.com/docs/chromium/headless>
- [cr-shell] Chrome for Developers, *chrome-headless-shell* — <https://developer.chrome.com/blog/chrome-headless-shell>
- [cr-switches] Chromium `components/headless/command_handler/headless_command_switches.cc` — <https://source.chromium.org/chromium/chromium/src/+/main:components/headless/command_handler/headless_command_switches.cc>
- [cr-handler] Chromium `components/headless/command_handler/headless_command_handler.cc` — <https://source.chromium.org/chromium/chromium/src/+/main:components/headless/command_handler/headless_command_handler.cc>
- [cr-js] Chromium `components/headless/command_handler/headless_command.js` (`executeCommands`, `dumpDOM`, `screenshot`) — <https://source.chromium.org/chromium/chromium/src/+/main:components/headless/command_handler/headless_command.js>
- [cdp-json] Chrome DevTools Protocol, `browser_protocol.json` (Emulation, Animation, Page, Browser, CSS domains; experimental flags) — <https://github.com/ChromeDevTools/devtools-protocol/blob/master/json/browser_protocol.json>
- [mcp-readme] chrome-devtools-mcp README — <https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/README.md>
- [mcp-rel] chrome-devtools-mcp releases (v1.16.0, 2026-12-09) — <https://github.com/ChromeDevTools/chrome-devtools-mcp/releases>
- [mcp-cli] chrome-devtools-mcp `docs/cli.md` — <https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/docs/cli.md>
- [mcp-config] chrome-devtools-mcp `docs/configuration.md` — <https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/docs/configuration.md>
- [mcp-tools] chrome-devtools-mcp `docs/tool-reference.md` (`resize_page`, `emulate`, `evaluate_script`, `take_screenshot`, `get_css_styles`) — <https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/docs/tool-reference.md>
- [mcp-trouble] chrome-devtools-mcp `docs/troubleshooting.md` — <https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/docs/troubleshooting.md>
- [cp-readme] chrome-php/chrome README — <https://github.com/chrome-php/chrome/blob/1.17/README.md>
- [cp-src] chrome-php/chrome `src/Page.php` (`evaluate`, `callFunction`, `setViewport`, `setDeviceMetricsOverride`, `screenshot`) — <https://github.com/chrome-php/chrome/blob/1.17/src/Page.php>
- [cp-bp] chrome-php/chrome `src/Browser/BrowserProcess.php` (default launch flags) — <https://github.com/chrome-php/chrome/blob/1.17/src/Browser/BrowserProcess.php>
- [cp-composer] chrome-php/chrome `composer.json` — <https://github.com/chrome-php/chrome/blob/1.17/composer.json>
- [cp-ci] chrome-php/chrome `.github/workflows/tests.yml` — <https://github.com/chrome-php/chrome/blob/1.17/.github/workflows/tests.yml>
- [cp-repo] chrome-php/chrome repository and releases (v1.17.1, 2026-12-11) — <https://github.com/chrome-php/chrome/releases>
- [cp-commits] chrome-php/chrome commit "Security fix for unsafe creation of the temporary user data directory (#762)" — <https://github.com/chrome-php/chrome/commits/1.17>
- [wrench-composer] chrome-php/wrench `composer.json` (`ext-sockets`) — <https://github.com/chrome-php/wrench/blob/master/composer.json>
- [pw-langs] Playwright, *Supported languages* — <https://playwright.dev/docs/languages>
- [pw-browsers] Playwright, *Browsers* (headless shell vs new headless, install flags) — <https://playwright.dev/docs/browsers>
- [pw-snap] Playwright, *Visual comparisons* — <https://playwright.dev/docs/test-snapshots>
- [pw-params] Playwright `docs/src/api/params.md` (screenshot `animations`, `caret`, `scale`) — <https://github.com/microsoft/playwright/blob/main/docs/src/api/params.md>
- [pw-page] Playwright `Page.setViewportSize` / `Page.evaluate` — <https://playwright.dev/docs/api/class-page>
- [pw-clock] Playwright, *Clock* — <https://playwright.dev/docs/clock>
- [pw-rel] Playwright releases (v1.66.0, 2026-12-10) — <https://github.com/microsoft/playwright/releases>
- [pwpy-setup] playwright-python `setup.py` (driver bundles Node.js) — <https://github.com/microsoft/playwright-python/blob/main/setup.py>
- [pptr-headless] Puppeteer, *Headless mode* guide — <https://pptr.dev/guides/headless-modes>
- [pptr-req] Puppeteer, *System requirements* — <https://pptr.dev/guides/system-requirements>
- [pptr-rel] Puppeteer releases (`puppeteer-v26.2.0`, 2026-12-15) — <https://github.com/puppeteer/puppeteer/releases>
- [gha-ubuntu] actions/runner-images, *Ubuntu 24.04* README (Chrome 158, Node 22, PHP 8.3.6, Composer 2.11.3, apt list) — <https://github.com/actions/runner-images/blob/main/images/ubuntu/Ubuntu2404-Readme.md>
- Probes P1–P5: run locally for this ticket on 2026-12-16 (environment as stated in §0); scripts were throwaway and are not committed.
