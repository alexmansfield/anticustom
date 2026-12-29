# Anticustom Component System Guide

## Architecture

Each component is a self-contained directory:

```
components/{name}/
├── {name}.schema.json      # Component definition (fields, tabs, tokens)
├── styles/
│   ├── _base.css           # Structural layout (position, display, sizing)
│   ├── plato.css           # Named style: clean, shadowed, professional
│   └── aristotle.css       # Named style: flat, bordered, no shadows (optional)
└── templates/
    └── php.php             # PHP rendering template
```

**Key principle:** `_base.css` is structure-only (works without tokens). Named style files (e.g. `plato.css`, `aristotle.css`) map design tokens to visual properties. Components can have one or many style files — the explorer discovers them automatically via `scan_styles()`.

## Rendering

### Render a component

```php
require_once 'components/render.php';
anti_components_dir(__DIR__ . '/components');  // set once

anti_component('button', ['text' => 'Click me', 'url' => '/action']);
```

`anti_component()` loads the schema, merges default props, finds the template, and echoes HTML.

### Render multiple components

```php
render_components([
    ['type' => 'badge', 'props' => ['text' => 'New', 'variant' => 'success']],
    ['type' => 'button', 'props' => ['text' => 'Action', 'url' => '#']],
]);
```

### Get a schema

```php
$schema = anti_get_schema('hero');  // cached, returns [] if not found
```

## Schema Structure

```json
{
  "name": "badge",
  "label": "Badge",
  "version": "1.0.0",
  "category": "data-display",
  "tabs": [
    { "id": "content", "label": "Content" }
  ],
  "fields": [
    {
      "name": "text",
      "type": "text",
      "label": "Text",
      "default": "",
      "required": true,
      "tab": "content"
    }
  ],
  "tokens_used": ["space-xs", "radius-full"],
  "children": { ... }
}
```

### Fields

Each field defines a component prop:
- `name` — Prop key in templates
- `type` — Data type (text, select, boolean, array, image, url, textarea, palette)
- `default` — Default value when prop is not provided
- `required` — Whether the prop must be provided
- `tab` — Which editor tab this field appears in
- `options` — For select fields: `[{value, label, description}]`
- `runtime` — True for props that come from application data (not editor-configured)

### Children (composition)

Parent components can define child slots:

```json
"children": {
  "allowed": ["intro", "button"],
  "slots": [
    {
      "name": "intro",
      "type": "intro",
      "fixed": true,
      "defaults": { "title": "Welcome", "size": "l" }
    }
  ]
}
```

Use `resolve_child_props($schema, $slotIndex, $childProps)` to merge slot defaults with provided props.

## Template Conventions

Templates receive a `$props` array and output HTML directly:

```php
<?php
// 1. Extract props with defaults
$text    = $props['text'] ?? '';
$variant = $props['variant'] ?? 'neutral';

// 2. Guard clause for required props
if (empty($text)) { return; }

// 3. Build CSS classes
$classes = anti_classes([
    'anti-badge'                => true,
    "anti-badge--{$variant}"    => true,
]);
?>
<span class="<?php echo attr_escape($classes); ?>"><?php echo html_escape($text); ?></span>
```

### Available helpers

| Function | Purpose |
|----------|---------|
| `anti_classes(['class' => bool])` | Build conditional class string |
| `anti_attrs(['attr' => value])` | Build HTML attributes (skips null/false/empty) |
| `attr_escape($val)` | Escape for HTML attributes |
| `html_escape($val)` | Escape for HTML content |
| `url_escape($val)` | Escape for URL contexts; unsafe schemes (`javascript:`, `data:`) become `''` |
| `anti_heading_level($val, $default)` | Clamp a `level` prop to a safe tag (`h1`–`h6`/`p`) |
| `anti_component($type, $props)` | Render a child component |
| `anti_get_schema($name)` | Load a component schema (cached) |
| `resolve_child_props($schema, $i, $props)` | Merge slot defaults with child props |
| `anti_interpolate($template, $data)` | Replace `{field}` placeholders |
| `anti_interpolate_props($props, $data)` | Recursively interpolate all string values |

### Trusted HTML slots (ADR 0031)

A few runtime props carry HTML the host generated, such as the comment form. Echo them raw, and only from a top-level prop (`echo $content`), never from a loop item (`echo $item['content']`): AntiPress's translator escapes the latter. Delegate each item to a child component instead, as `comments` does with `comment`. The host is responsible for sanitizing these values.

## Semantic heading level (ADR 0028)

`intro`, `card`, and `hero` expose a `level` field (`h1`–`h6`, or `p`) that sets
the **semantic tag** of their heading. This is a third, independent axis:

- **Visual style** — the `.anti-*__title` class (→ `--h2` etc, ADR 0022).
- **Token identity** — `--{key}` (ADR 0027).
- **Semantic element** — the `level` field (this ADR).

None is derived from another: an `h2` that looks like heading-4, or a `p` carrying
heading styling, are both expressible. anticustom **never auto-derives** the level
from nesting or section depth (the document-outline algorithm is dead); the human
and per-component defaults set it, and outline correctness is *validated* later
(the layout-tier `heading-order` failure state, not built here).

Rules:

- The level sets the tag of the **post-promotion heading** — in `intro`/`hero`,
  whichever of eyebrow/title is currently the heading takes `<{level}>`; the
  demoted sibling stays `<p>`. So `level` composes with eyebrow-promotion.
- `p` styles the text as a heading (the class carries the look) but leaves the
  **document outline** — rank without level, the honest fix for heading-spam
  (a twelve-card grid needn't emit twelve outline headings).
- Per-component defaults: `intro` `h2`, `hero` `h2`, `card` `h3`.
- Templates must route the prop through `anti_heading_level()` — `level` becomes
  a raw tag name, so it is allowlisted, never trusted:

```php
$level = anti_heading_level($props['level'] ?? 'h3', 'h3');
// ...
<<?php echo $level; ?> class="anti-card__title">…</<?php echo $level; ?>>
```

## Composition Pattern

Parent components delegate rendering to children rather than handling every format themselves.

**Example: Hero delegates to intro + buttons**

```php
// In hero template:
$children = $props['children'] ?? [];
$hero_schema = anti_get_schema('hero');

foreach ($children as $index => $child) {
    $resolved = resolve_child_props($hero_schema, $index, $child['props'] ?? []);
    anti_component($child['type'], $resolved);
}
```

**Example: Table delegates cell rendering to badge**

Column definition:
```json
{
  "label": "Status",
  "component": {
    "name": "badge",
    "props": { "text": "{status}", "variant": "{severity}" }
  }
}
```

The table interpolates `{status}` and `{severity}` from each row's data, then calls `anti_component('badge', $resolved)`.

## Interpolation Syntax

Use `{field}` in child component props to reference parent data:

- `{status}` — Direct field access
- `{user.name}` — Nested property access
- `/edit/{id}` — Mixed with static text

```php
$resolved = anti_interpolate_props(
    ['text' => '{status}', 'url' => '/users/{id}'],
    ['id' => 42, 'status' => 'Active']
);
// Result: ['text' => 'Active', 'url' => '/users/42']
```

## Styling Approach

### `_base.css` — Structure

Handles layout, positioning, and responsive behavior. Uses CSS custom properties with fallbacks as hooks for the theme layer:

```css
.anti-badge {
    padding: var(--anti-badge-padding, 0.25rem 0.625rem);
    font-size: var(--anti-badge-font, 0.875rem);
}
```

**Breakpoints are container queries, never media queries** (ADR 0029). Write `@container (max-width: 768px)`, not `@media (max-width: 768px)`, so a component lays out by the width it is given rather than the window's. The host page must provide a query container: put `container-type: inline-size` on `body` or on whatever wraps the rendered components (the explorer's preview pane is one). Without a container ancestor, `@container` rules never match and components stay in their wide layout.

The bare block class must render complete — a component with no modifiers applied is the default state, not a broken one. Modifier classes (`--s`, `--l`) express deviations only, and templates emit them only when a non-default value is chosen. Per-instance `size` props exist only where instances genuinely vary within a page (button, hero, intro); everywhere else, sizing is a project-level decision made through tokens (`--anti-input-padding`, `--anti-input-font`).

### `{style}.css` — Aesthetics (named styles)

Each named style file (e.g. `plato.css`, `aristotle.css`) maps design tokens to visual properties. This is the "theme" layer:

```css
/* plato.css */
.anti-badge {
    --anti-badge-padding: var(--space-xs, 0.25rem) var(--space-s, 0.5rem);
    --anti-badge-font: var(--text-xs, 0.75rem);
    border-radius: var(--radius-full, 9999px);
}
```

Components can have multiple style files. The explorer auto-discovers them and presents a style switcher in the nav bar. A component without a given style file simply shows base-only styling.

### Palette system (ADR 0015/0016)

Components use palette CSS variables instead of hard-coded colors — a surface-anchored contrast scale plus hued intents. Always reference them **with a fallback** (palette emission is sparse, ADR 0015):
- `--palette-surface` — Surface/background color
- `--palette-ultra-soft-contrast` — Subtlest mark against the surface
- `--palette-soft-contrast` — Secondary text, dividers
- `--palette-hard-contrast` — Headings, strong/primary text
- `--palette-ultra-hard-contrast` — Maximum emphasis
- `--palette-accent` / `--palette-accent-on` — Emphasis fill + its foreground
- `--palette-{info,success,warning,danger}` / `-on` — Intents

Each slot also has generator-authored `-hover`/`-active` (`color-mix`, ADR 0026). Surface components use `surface`/`hard-contrast`; structural elements (borders, dividers) use `soft-contrast`; emphasis uses `accent`.

**Region theming:** set a palette on a container via `data-palette` — `<div data-palette="primary">` — and everything inside adopts it.

**Element intents:** a status element (e.g. badge) carries `data-intent` and reads the generic `--intent`/`--intent-on` (bound per intent by the generator), so it stays inside whatever palette surrounds it: `<span data-intent="success">`.

## Creating a New Component

1. **Create directory:** `components/{name}/styles/`, `components/{name}/templates/`
2. **Write schema:** `{name}/{name}.schema.json` with fields, tabs, tokens_used
3. **Write `_base.css`:** Structure only, no colors. Use CSS custom properties for values the theme layer should control.
4. **Write `plato.css`:** Map design tokens to CSS custom properties. Add color, typography, and visual refinements. Optionally create additional style files (e.g. `aristotle.css`) for alternative aesthetics.
5. **Write `templates/{name}.php`:** Extract props, build classes with `anti_classes()`, escape all output.
6. **Verify:** Add test case to `verify.php` and run `php components/verify.php`.

### Checklist

- [ ] Schema has `name`, `label`, `version`, `category`, `fields`, `tokens_used`
- [ ] Template extracts all props with defaults matching schema
- [ ] All user content uses `html_escape()` or `attr_escape()` (except trusted HTML slots, ADR 0031)
- [ ] CSS class prefix is `anti-{name}` (with `--` for modifiers)
- [ ] `_base.css` works standalone (has fallback values)
- [ ] Style files (e.g. `plato.css`) reference only tokens listed in `tokens_used`
- [ ] Component renders in `verify.php` without errors
