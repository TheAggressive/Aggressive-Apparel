# theme.json tokens & the override contract

How theme.json, the `--aa-*` token layer, and the three editor surfaces relate.
For the full design system (colour ramps, primitives, pattern rules) see
[`design-system.md`](design-system.md).

---

## Layout

- **Content Width:** 1200px
- **Wide Width:** 1600px

## Color Palette

Theme colors are written as `rgb()` and blends as `color-mix(in srgb, …)`: the
WordPress color picker and payment widgets cannot read `oklch()`. A browser
reports a blend as `color(srgb …)`, so code that hands one to a widget converts
it with `src/utils/computed-color.ts`.

The editor swatch **name matches the slug** (so `var(--aa-color-foreground)` ↔
"Foreground"), and adaptive (light/dark) colors carry an **"(Adaptive)"** suffix
so it's clear they shift with the color scheme.

| Editor name                         | Slug (= CSS)           | Value                                                                                                 |
| ----------------------------------- | ---------------------- | ----------------------------------------------------------------------------------------------------- |
| Primary                             | `primary`              | Legacy alias to adaptive Accent                                                                       |
| Red                                 | `red`                  | Legacy alias to adaptive Accent                                                                       |
| White                               | `white`                | `#ffffff`                                                                                             |
| Black                               | `black`                | `#000000`                                                                                             |
| Transparent                         | `transparent`          | `transparent` (explicit "no fill")                                                                    |
| Light Gray                          | `light-gray`           | `rgb(158 158 158)` (footer copy on the dark footer)                                           |
| Bright Red                          | `bright-red`           | `rgb(231 0 11)` (absolute brand red)                                                      |
| Surface (Adaptive)                  | `surface`              | Adaptive page/section background                                                                      |
| Surface Elevated (Adaptive)         | `surface-elevated`     | Adaptive higher-contrast surface                                                                      |
| Surface Muted (Adaptive)            | `surface-muted`        | Soft panel between elevated and surface                                                               |
| Surface Sunken (Adaptive)           | `surface-sunken`       | Recessed wells / input fills                                                                          |
| Product Media                       | `product-media`        | Studio surface behind every product photo, the same in both schemes (photos are transparent cut-outs) |
| Foreground (Adaptive)               | `foreground`           | Adaptive primary text                                                                                 |
| Foreground Muted (Adaptive)         | `foreground-muted`     | Adaptive secondary text                                                                               |
| Accent (Adaptive)                   | `accent`               | Adaptive brand interactive color                                                                      |
| Accent Fill (Adaptive)              | `accent-fill`          | Brand red used as a fill (buttons, badges)                                                            |
| Accent on Foreground (Adaptive)     | `accent-on-foreground` | Inverse accent for foreground surfaces                                                                |
| Accent on Raised Surface (Adaptive) | `accent-on-raised`     | Accent text on raised dark surfaces where `accent` fails AA                                           |
| Border (Adaptive)                   | `border`               | Adaptive borders/dividers                                                                             |
| Border Muted (Adaptive)             | `border-muted`         | Quieter hairlines than `border`                                                                       |
| Success                             | `success`              | `rgb(21 128 61)` (status)                                                                   |
| Warning                             | `warning`              | `rgb(194 65 11)` (status)                                                                    |
| Error                               | `error`                | `rgb(220 38 38)` (status)                                                                    |
| Info                                | `info`                 | `rgb(29 78 216)` (status)                                                                   |
| Neutral                             | `neutral`              | `rgb(107 114 128)` (status)                                                                   |

Adaptive colors are injected as `light-dark()` palette entries by
`Core/Adaptive_Colors` from `settings.custom.adaptiveColors` (edit their `light`/
`dark` values there). Status colors are plain palette swatches.

## Source of Truth & Token Layer

**theme.json `settings` is the single source of truth.** `src/styles/base/tokens.css`
(`--aa-*`) is a thin **consumer/alias + derivation + `@property`** layer on top of
the WordPress-generated `--wp--preset--*` / `--wp--custom--*` variables — not the
source. Don't move values out of theme.json into tokens.css.

Slot rule: values an editor should be able to pick live in **UI-backed preset
slots** (`color.palette`, `shadow.presets`, `spacing.spacingSizes`,
`typography.fontSizes`); CSS-only internals (radius, motion, z-index) stay in
`settings.custom`. Status colors → palette; shadows → `shadow.presets`; the
matching `--aa-*` tokens repoint at those presets.

**Three editor surfaces:** front end; the editor **canvas iframe** (gets theme.json
presets + tokens via `add_theme_support('editor-styles')` + `add_editor_style('build/styles/base/tokens.css')` in `Core/Theme_Support`); and the editor **chrome**
(sidebar/popovers — no presets, so `var(--aa-*)` can't resolve there — use the JS
map in `src/utils/editor-style-tokens.ts`).

**Override principle:** the design system must NOT style what the block editor
controls (buttons, element/block styling), and our CSS must stay overridable by
the editor. Style only what the editor can't reach (raw inputs, WC-encapsulated
fields, select2, autofill); keep it low priority (`@layer` + `:where()`); never use
`!important` or unlayered/high-specificity to beat editor/theme.json output. WC
overrides may be unlayered only to beat WooCommerce's own unlayered CSS, and set
only structural props (use `color: inherit` so editor colors win).

## Forms

One field design everywhere — the WooCommerce checkout look: translucent
adaptive fill, `radius-lg`, a reserved 3px left bar (accent on focus, error on
`:user-invalid` / `aria-invalid`), 16px values, and uppercase tracked labels
above the control.

- **Source:** `settings.custom.field` in theme.json (font, size, padding, radius,
  bar width, fill strengths, label type) → `--aa-field-*` aliases and derived
  paint (`--aa-field-bg`, `-bg-hover`, `-bg-solid`, `-placeholder`,
  `-bar-focus|invalid|valid`) in `tokens.css`. Every consumer below reads these;
  none restates the values. Labels and placeholders use foreground-muted nudged
  10% toward foreground: labels can sit on the fill (checkout's floating
  labels), where plain foreground-muted is ~4.0:1.
- **Status text:** `--aa-color-error-text` / `--aa-color-success-text` mix 30%
  of the adaptive foreground into the static status swatches, which alone sit
  near 3.3–3.7:1. Use them for validation messages and thin indicators (≥ 4.5:1
  on every surface, both schemes); keep the swatches for fills and badges.
  Exception: dark-mode error text is a fixed `rgb(255 54 42)` — mixing in
  white turns the red salmon-pink. It matches the dark `accent` (one red for
  dark-mode text) but is not an alias, so re-theming the accent never recolours
  errors or sale prices (`--aa-commerce-sale-text`).
- **`src/styles/components/forms.css`** (frontend, enqueued after main; also an
  editor style, so server-rendered previews match): the native baseline for
  text-like inputs, `textarea`, checkbox/radio/range, file, color, raw `input`
  submit/reset/button, labels, fieldset/legend, output, autofill. Plus unlayered
  bridges for WooCommerce classic forms, select2 and the core Comments Form
  block. `<button>` elements are NOT styled (editor-controlled). The entry is
  three partials, imported in cascade order: `_forms-baseline.css` (layered),
  `_forms-core.css` and `_forms-woocommerce.css` (unlayered).
- **`components/forms-fluent-forms.css`** — the Fluent Forms "Inherit Theme
  Style" adapter (`.fluentform.ff-inherit-theme-style`): maps `--fluentform-*`,
  status messages, Choices.js multiselects (choice-pill chips, theme chevron,
  picker-style list) and the flatpickr date field + calendar (appended to
  `<body>`, so those rules are global and prefixed with `body` to beat
  flatpickr's equal-specificity CSS). Enqueued and added as an editor style
  only when `FLUENTFORM` is defined.
- **Icons:** `--aa-icon-chevron|check|close|calendar` (defined in `_forms-baseline.css`) are
  black SVG masks — paint them with `background-color` so they take any token
  colour.
- **Button fallback tokens:** raw `input` submits and `.aggressive-apparel-button`
  variants read `--aa-button-*` (`settings.custom.button` typography/padding).
  `styles.elements.button` keeps literal values so Global Styles can edit them;
  `Test_Styles` fails if the two drift.
- **`<select>` paint** is `styles.elements.select` in theme.json (unlayered), so
  its states in forms.css are unlayered too. Where the browser supports
  `appearance: base-select`, the baseline also themes the open list
  (`::picker(select)`: elevated surface, rows with the field's accent bar on
  hover/keyboard focus, an accent `::checkmark`, a turning `::picker-icon`).
  The end padding is `--aa-select-padding-end` (read by theme.json), which
  shrinks there because the chevron moves into the content box. Other browsers
  keep the native list. WooCommerce selects keep WC's own `appearance: none`.
- **Checkboxes / radios** are drawn (`appearance: none`): field fill, a muted
  frame (≥ 3:1), accent fill plus the variation pills' check, a dash for
  `:indeterminate`, and an accent dot for radios. The mark is a background
  image animated through `background-size` with `--aa-ease-spring`, so it works
  whatever `display` a plugin forces. `forced-colors` restores the native
  widgets.
- **Choice gap:** every checkbox/radio sits `--aa-field-choice-gap`
  (`settings.custom.field.choiceGap`, the checkout's 12px) from its text. Each
  markup gets there differently: a leading control in its label or one
  followed by a sibling label takes the gap minus the space character the
  markup adds; the field primitive uses a flex gap; the Fluent Forms adapter
  restates it because Fluent Forms zeroes choice margins with unlayered CSS.
  `form-choice-spacing.spec.ts` measures the rendered gap for each structure
  (Fluent Forms rendered for real) and `checkout-field-contract.spec.ts` pins
  the checkout reference, so a new structure or a plugin markup change fails
  in CI.
- **`.aggressive-apparel-field`** (`components/field.css`, in main.css) is the
  class-based wrapper for the same field.
- **Checkout/cart** (`woocommerce/checkout.css`) consumes the same tokens and
  keeps only what WooCommerce's DOM needs: floating labels and the `!important`
  that beats WC's field selectors.

**Layer order matters.** The `aa-reset` layer (`base/reset.css`) zeroes input
padding, border, radius and background. `main.css` orders it first and the
form baseline's own `aa-forms` layer last (`aa-reset, … aa-utilities,
aa-forms`), so the baseline beats the reset and every other `aa-*` layer but
loses to all unlayered CSS (theme.json, WooCommerce, plugins, components).

**Boundaries** live in ONE wrapper selector at the top of the baseline (every
rule nests inside it): WooCommerce Blocks (`[class*='wc-block']` itself or any
ancestor), WordPress components and block placeholders in the editor canvas,
Fluent Forms presets other than Inherit Theme Style, and the flatpickr
calendar's own controls. Text controls also
skip quantity steppers (`.qty`, `.quantity *`, `.aa-sticky-cart__qty-input`,
`.aggressive-apparel-quick-view__qty-input`) and the search modal input. Choice
labels (wrapping or followed by a checkbox/radio) stay sentence case.
flatpickr inputs are exempt from the read-only look: their `readonly` only keeps
the mobile keyboard closed.

Locked by `tests/e2e/native-form-baseline.spec.ts` (native + Fluent Forms
computed result), `tests/e2e/checkout-field-contract.spec.ts` (checkout fields
read the tokens, labels still float, focus/error bar), and the compiled-CSS
contracts in `src/styles/__tests__/css-contracts.test.ts` (layer order, the
aa-forms baseline).

## Style Variations (FSE)

Theme style variations live in `/styles/*.json` (e.g. `styles/section-surface.json`). Block
style variations are defined in theme.json `styles.blocks.*.variations` (e.g. the
`core/group` "Card") or via `register_block_style` in `Core/Theme_Support`.

## Spacing Scale

47 spacing presets from `0.5` (0.125rem) to `96` (24rem), including fluid variants with `clamp()` for responsive spacing.

## Typography

System font stack with 20+ fluid font sizes using `clamp()` for responsive scaling.

Font-family tokens:

- `--aa-font-body` — the global-styles body family (theme.json
  `styles.typography.fontFamily`, or its Site Editor override). WordPress emits
  no variable for it, so `Assets\Body_Font_Token` prints it inline on the token
  stylesheet. Use it where an element must read body type while nested in
  something with its own font (the mini-cart drawer inside the Mini-Cart block).
- `--aa-font-mono` — `settings.custom.fontFamily.mono` (theme.json registers no
  monospace preset); used by code/preformatted content and the reset.
