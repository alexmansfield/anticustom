---
status: accepted
thread: 01kvm96zne394smvb2xpn2hr0m
---

# Layout invariants run in a browser-driven authoring/CI harness

The layout-invariant tier is a new harness modeled on `components/verify.php`'s accounting pattern (per-check `OK`/`ERROR` strings, pass/fail counts, nonzero exit on failure), but driving a real browser: it loops `scan_components()` over components, renders each in the explorer (`localhost:8702`) with adversarial worst-case props, and measures real geometry and composite pixels via the chrome-devtools MCP (`resize_page`, `take_screenshot`, `evaluate_script`). It runs at authoring/CI time, not inside the live editor, because layout failures (upscaling, contrast, overflow) are emergent properties that only a real render exposes.

## Amendment (2026-12-17): standalone runtime behind a driver contract

[Harness runtime: does ADR 0004's MCP driver survive the checker requirements?](https://github.com/alexmansfield/anticustom/issues/80) moves gated measurement out of the agent session. A verdict that passes through an agent's hands — the agent resizing, measuring and reading numbers back — can be misread, truncated or skipped, and cannot run in CI without hosting an agent. So the harness is **one agent-free command** that launches and drives its own browser; an agent may *call* it and read the verdict, but never does the measuring. The in-session chrome-devtools MCP stays as the **advisory/debug lane** (exploring, reproducing a counterexample, taste review), never as a source of enforced verdicts.

The browser sits behind a **driver contract**, a process protocol rather than a PHP interface, so drivers in any language plug in:

- A driver is any executable that reads one JSON job on stdin — page URL, a list of viewports (width, height, container width), the path to the measurement script — and writes one JSON result on stdout: per-viewport measurements plus the driver name and browser version. The harness starts it once per run, not once per width.
- Drivers stay thin: fresh isolated profile, viewport **emulation** (not window resize, which floors near 500 px), full Chrome in new headless mode (not `chrome-headless-shell`). Fuzzing, predicates, shrinking and verdicts live harness-side; the measurement script is plain JS returning JSON, shared by every driver.
- Selection is **explicit** (`ANTI_BROWSER_DRIVER`), defaulting to a **chrome-php/chrome** driver installed via Composer — the repo's first `composer.json`. No auto-detect or silent fallback: the same command must give the same verdict.
- Every verdict records the driver and browser version that produced it.
- The known-bad fixture corpus doubles as the driver conformance suite: a driver is valid only if it flags every bad fixture and passes every good one.

Only the chrome-php driver is built for the N=1 slice; Node drivers (Playwright, the chrome-devtools MCP CLI) are permitted by the contract but unbuilt. This replaces the "Standalone Playwright/Puppeteer runner" rejection below: the objection was a *mandatory* Node toolchain, and the contract makes the toolchain the user's choice. The rest of the decision stands — authoring/CI time, not live; modeled on `verify.php`'s accounting; real geometry from a real render.

## Considered Options

- **Run layout checks live in the editor on every edit** — a contrast sweep is ~56 screenshots; infeasible latency and flakiness on the keystroke path.
- **Pure-PHP layout check (no browser)** — cannot measure rendered geometry or sample composite pixels, which is the entire point of the tier.
- **Standalone Playwright/Puppeteer runner** — adds a Node toolchain and browser dependency the in-session chrome-devtools MCP already covers.

---
*Deliberation: [grill thread →](https://decisionrecords.localhost:8453/s/01kvm93z7bc8cj1cws1qtccmjt)*
