# Theme architecture & build

Service container, block system, build pipeline, environment, testing, and
task recipes. Rules that constrain every change stay in `CLAUDE.md`.

---

## Architecture

### Directory Structure

```
aggressive-apparel/
├── build/                    # Compiled output (git-ignored)
│   ├── blocks/               # Static blocks
│   ├── blocks-interactivity/ # Interactive blocks
│   ├── interactivity/        # Shared enhancement modules + nav stores
│   ├── icons/                # Generated brand icon definitions
│   ├── scripts/              # Theme scripts
│   └── styles/               # Theme styles
├── includes/                 # PHP classes (PSR-4 autoloaded)
│   ├── Assets/               # Script and style loaders
│   ├── Blocks/               # Block registration
│   ├── Core/                 # Theme supports, image sizes, icons, updates, adaptive colors
│   └── WooCommerce/          # WooCommerce integration + store enhancements
├── parts/                    # Template parts (header, footer)
├── patterns/                 # Block patterns
├── src/                      # Source code
│   ├── blocks/               # Theme-owned static Gutenberg blocks
│   ├── blocks-interactivity/ # Theme-owned Interactivity API blocks
│   ├── interactivity/        # Shared frontend modules (filters, quick view, nav stores)
│   ├── icons/                # Brand SVG sources
│   ├── scripts/              # Theme JavaScript/TypeScript
│   └── styles/               # Theme CSS
├── templates/                # FSE templates (13 HTML + emails/)
└── tests/                    # Test suites
```

### PHP Architecture

The theme uses a **service container** for registration and lazy resolution (most services are constructed with `new`; a few receive injected deps):

```
functions.php
    └── Autoloader (PSR-4)
    └── Bootstrap (Singleton)
        └── Service_Container
            ├── Core (theme support, icons, image sizes, adaptive colors, theme features, updates)
            ├── Assets (styles, scripts)
            ├── Blocks (auto-discovery from build/)
            └── WooCommerce (conditional)
                ├── Core WC support (templates, cart, product loop, color swatches)
                ├── Feature_Settings (17 toggles + store copy)
                └── Enhancements → individual feature classes
```

**Namespace:** `Aggressive_Apparel\`

**Key Classes:**

- [class-bootstrap.php](../includes/class-bootstrap.php) - Main initialization, security headers
- [class-service-container.php](../includes/class-service-container.php) - Service registry / factory
- [class-blocks.php](../includes/Blocks/class-blocks.php) - Auto-discovers and registers blocks
- [class-theme-support.php](../includes/Core/class-theme-support.php) - Theme features
- [class-icons.php](../includes/Core/class-icons.php) - SVG icon system
- [class-enhancements.php](../includes/WooCommerce/class-enhancements.php) - Feature flag coordinator

### Block System

Blocks are auto-discovered from `build/blocks/` and `build/blocks-interactivity/` directories. Full inventory and placement rules: [`README.md`](../README.md) and [`block-placement.md`](block-placement.md).

**Static Blocks** (`src/blocks/`):

| Block                     | Description               |
| ------------------------- | ------------------------- |
| `aggressive-apparel-logo` | Brand logo component      |
| `dark-mode-toggle`        | Light/dark theme switcher |
| `icon`                    | Brand / UI icon picker    |
| `product-rating`          | Product rating display    |
| `size-guide`              | Size guide modal          |

**Interactive Blocks** (`src/blocks-interactivity/`) — highlights:

| Block                                         | Description                                                          |
| --------------------------------------------- | -------------------------------------------------------------------- |
| `navigation` / `navigation-panel`             | Desktop bar + mobile drawer (separate stores; see Navigation System) |
| `nav-link`                                    | Shared leaf link                                                     |
| `nav-submenu-*`                               | Dropdown, mega, accordion, drilldown                                 |
| `filter-toggle` / `filter-active-bar`         | Product filters UI (block-placed; ships own CSS)                     |
| `wishlist` (+ item blocks)                    | Wishlist page and heart toggle                                       |
| `free-shipping-bar` / `free-shipping-message` | Free-shipping progress / copy                                        |

**Product filter blocks:** When Product Filters is enabled, place `aggressive-apparel/filter-toggle` and `aggressive-apparel/filter-active-bar` on shop, category, and tag archive templates. There is no automatic injection — both blocks wire into the shared `aggressive-apparel/product-filters` Interactivity store. CSS lives in each block's `style.css`, not the global product-filters stylesheet. Agency placement rules for all commerce/nav blocks: [`block-placement.md`](block-placement.md).

**Creating New Blocks:**

```bash
# Static block
pnpm create-block <block-name>

# Dynamic block (PHP render)
pnpm create-block-dynamic <block-name>

# Interactive block (Interactivity API)
pnpm create-block-interactive <block-name>
```

## Build System

### Webpack Configurations

1. **webpack.config.mjs** - Block compilation (via @wordpress/scripts)
2. **webpack.assets.config.mjs** - Theme scripts/styles

### Build Commands

```bash
pnpm build               # Build all
pnpm build:blocks        # Static blocks only
pnpm build:interactivity # Interactive blocks only
pnpm build:assets        # Scripts and styles only
```

### Asset Loading

Assets use `.asset.php` files for dependency management:

```php
// Automatically generated
return array(
    'dependencies' => array('wp-blocks', 'wp-element'),
    'version' => '1.0.0-abc123' // content hash from the build, not the theme version
);
```

## Development Environment

### WordPress Studio

`bin/local/studio.mjs` discovers the registered Studio site that contains this
checkout. Never hardcode the Studio URL or port. Run WP-CLI through `pnpm cli`
or `studio wp`; Studio uses SQLite. PHPUnit uses the isolated native MySQL/Core
runner under `.cache/local/` and must never target the Studio database.

The pinned `bin/ci/.wp-env.json` configuration belongs only to CI parity.

### Debug Flags

- `WP_DEBUG`: true
- `WP_DEBUG_LOG`: true
- `SCRIPT_DEBUG`: true

## Testing

### Test Suites

```
tests/
├── Unit/                  # Fast, isolated tests
├── Integration/           # WordPress integration tests
├── Security/              # Security header tests
├── Accessibility/         # A11y compliance tests
└── Performance/           # Performance benchmarks
```

### Running Tests

```bash
# All PHP tests
pnpm test:php

# Specific suite
pnpm test:unit
pnpm test:integration
pnpm test:security
pnpm test:accessibility
pnpm test:performance

# With coverage
pnpm test:coverage

# JavaScript tests
pnpm test:js
pnpm test:js:watch

# End-to-end (Playwright, drives the real editor + front end)
pnpm test:e2e:install   # one-time: download the browser (CI: installs system deps)
pnpm test:e2e           # builds and drives the registered Studio site
pnpm test:e2e:ci        # pinned native release parity (no Docker)
```

### Test Configuration

- PHPUnit 9.6 with Yoast Polyfills
- Jest for JavaScript
- Playwright for end-to-end (`playwright.config.ts`, specs in `tests/e2e/`)
- WordPress Studio for browser tests and interactive development
- Native disposable MySQL/Core fixtures for PHPUnit
- wp-env only for CI release parity

### What the suites guarantee

- **No empty or skipped tests.** PHPUnit fails on risky, skipped and incomplete
  tests; Jest requires an assertion in every test (`src/jest.setup-assertions.ts`);
  both suites and Playwright have no-skip reporters. Environment prerequisites
  (WooCommerce, the build) fail the run in the bootstrap instead of skipping.
- **CSS is tested as shipped.** `src/styles/__tests__/css-contracts.test.ts`
  compiles stylesheets through the real PostCSS pipeline and asserts selectors,
  values, `!important` and cascade layers — plus the browser floor (prefixes,
  unlowered `light-dark()`/`@layer`). Never assert on stylesheet source text.
- **Render regressions are caught in the browser:**
    - `tests/e2e/layout-invariants.spec.ts` — key pages at phone/desktop, logged
      in and out: no sideways scroll, WCAG 2.5.8 target sizes (spacing exception
      included), no sized image collapsing to 0px.
    - `tests/e2e/component-styles.spec.ts` — computed paint of the theme's
      components in light and dark mode against a committed JSON snapshot. After
      an intended change, review the diff and re-record with
      `pnpm test:e2e tests/e2e/component-styles.spec.ts --update-snapshots`.
    - `tests/e2e/pattern-validity.spec.ts` — every registered theme pattern
      parses into valid, registered blocks in the real editor (no "unexpected or
      invalid content" on insert), naming the validator's first message.
- **Tokens are tested at the source.** `src/styles/__tests__/token-contracts.test.ts`
  reads `theme.json`: every text role clears WCAG AA on every surface in both
  schemes, every preset slug used by templates, parts, patterns and section
  styles resolves, and the token docs list every color, type role, layout
  preset and aspect ratio.
- **No fixed sleeps in e2e.** Wait on a condition (an attribute, focus, a
  finished `CSSTransition`, `expect.poll`), never `waitForTimeout`, except to
  model a user's cadence (e.g. rapid taps).

Reusable marketing blocks (animate-on-scroll, parallax, modal, card flip, horizontal scroll, hero carousel, ticker, split story, copyright) live in the **Aggressive Blocks** plugin (`wp-content/plugins/aggressive-blocks`).

**E2E** (`tests/e2e/`) covers browser behavior unit tests can't for theme-owned
commerce and navigation blocks. `global-setup.ts` logs in once (admin/password)
and saves the session; each spec builds its block
via `wp.data`, publishes, asserts on the rendered front end, and deletes the page.
CI must run `pnpm test:e2e:install` before `pnpm ci:e2e`. `ci:e2e`
([`bin/ci/e2e.sh`](../bin/ci/e2e.sh)) needs no Docker and needs PHP 8.3. It tests
what the store runs: WordPress, WooCommerce and Aggressive Blocks from
[`bin/ci/production.json`](../bin/ci/production.json), plus the Fluent Forms and
Rank Math versions in `bin/ci/.wp-env.json`. PHPUnit and packaging keep to the
oldest supported versions in that wp-env file. Update `production.json` when the
store updates; the live check warns when they differ. `pnpm ci:e2e:floor` runs the same tests on
[`bin/ci/floor.json`](../bin/ci/floor.json), the oldest supported versions; the
Minimum Versions workflow runs it on pull requests and weekly. It installs them
under `.cache/ci/e2e/` (Fluent Forms so the theme's form adapter is tested
against the plugin's real markup; Rank Math so the store's search metadata is
tested as it ships),
resets the database, and serves the site with `php -S`. The database is the one
named by `AA_E2E_DB_HOST` (the Actions MySQL service); without it, the lane starts
a native mysqld through `bin/local/mysql.sh`. (On WSL without sudo,
the browser deps can't install — run with `PLAYWRIGHT_SKIP_VALIDATE_HOST_REQUIREMENTS=1`
and an `LD_LIBRARY_PATH` to extracted libnss3/libnspr4/libasound2 debs.)

**Speed budgets.** `pnpm ci:perf` builds the same site as `ci:e2e`, fills it
with variable products that have several images, compresses static files as the
CDN does, and runs the Lighthouse budgets in `lighthouserc.cjs` twice: on a
throttled phone (warnings only) and on desktop. The Performance Budgets workflow runs it on pull
requests and weekly; it is not a required check.

**Live store check.** `pnpm check:live <url>`
([`bin/live/check-site.mjs`](../bin/live/check-site.mjs)) only reads. It fails on
menu links that redirect, dead links, pages missing from the cache, repeated
search metadata, a wrong canonical, prices only JavaScript fills in, oversized
gallery thumbnails and products without a sitemap image. Tracking parameters
that skip the cache, stray sitemap entries and untested versions are warnings.
The Live Site
Check workflow runs it daily and on demand; set the `LIVE_SITE_URL` repository
variable to point it elsewhere.

## WordPress Hooks

### Actions

```php
// After theme initialization
do_action('aggressive_apparel_init');

// After image sizes registered
do_action('aggressive_apparel_after_image_sizes');
```

### Filters

```php
// Modify body classes
add_filter('body_class', ...);

// Custom image size names in media library
add_filter('image_size_names_choose', ...);
```

## Theme Constants

```php
AGGRESSIVE_APPAREL_VERSION  // Theme version from style.css (artifact-stamped)
AGGRESSIVE_APPAREL_DIR      // Theme directory path
AGGRESSIVE_APPAREL_URI      // Theme directory URI
```

## Helper Functions

```php
aggressive_apparel_asset_uri($path)     // Get asset URL
aggressive_apparel_asset_path($path)    // Get asset file path
aggressive_apparel_free_shipping_threshold() // Customer-zone free-shipping threshold, active currency (filterable)
```

## SVG Icon System

Centralized icon library in [class-icons.php](../includes/Core/class-icons.php):

```php
// Get icon SVG markup
Icons::get('cart', ['width' => 32, 'height' => 32]);

// Render icon directly
Icons::render('search', ['class' => 'icon-search']);

// Check if icon exists
Icons::exists('hamburger'); // true

// List all available icons
Icons::list();
```

**Available Icons (UI library highlights):**

- **Navigation:** `hamburger`, `dots`, `bars`, `close`, `chevron-*`, `arrow-*`, `home`
- **Actions:** `search`, `cart`, `user`, `heart`, `heart-outline`, `eye`, `filter`, `grid-view`, `list-view`
- **UI:** `check`, `plus`, `minus`, `info`, `play`, `pause`, `warning`, `error`
- **Social / brand:** `facebook`, `twitter`, `instagram`, `brand-mark`, `paths`

Brand icons (42 SVGs under `src/icons/`) are built to `build/icons/` and loaded via `Brand_Icons` / the `icon` block.

## Custom Image Sizes

Retina-ready image sizes defined in [class-image-sizes.php](../includes/Core/class-image-sizes.php):

| Size Name                              | Dimensions | Use Case                |
| -------------------------------------- | ---------- | ----------------------- |
| `aggressive-apparel-product-featured`  | 1200x1200  | Product hero images     |
| `aggressive-apparel-product-thumbnail` | 400x400    | Product grid thumbnails |
| `aggressive-apparel-product-gallery`   | 1200x1200  | Product gallery images  |
| `aggressive-apparel-blog-featured`     | 1600x900   | Blog hero (16:9)        |
| `aggressive-apparel-blog-thumbnail`    | 600x400    | Blog cards (3:2)        |

## Block Patterns

Located in `patterns/` (96 files). Prefer the Site Editor / pattern inserter over maintaining a full list here. Representative categories include navigation, shop archives, PDP conversion, homepage merchandising, and cart recovery. Placement guidance: [`block-placement.md`](block-placement.md).

## Common Tasks

### Adding a New Block

1. Create block: `pnpm create-block-interactive my-block`
2. Edit files in `src/blocks-interactivity/my-block/`
3. Build: `pnpm build:interactivity`
4. Block auto-registers on next page load

### Adding a New Pattern

1. Create `patterns/my-pattern.php`
2. Add header comment with Title, Slug, Categories
3. Add block markup

### Adding WooCommerce Feature

1. Create class(es) in `includes/WooCommerce/`
2. Add a feature definition in `Feature_Settings::get_feature_definitions()`
   (the `Feature_Catalog` trait)
3. Map the feature key → class(es) in `Enhancements` (feature map)
4. Gate hooks/assets with `Feature_Settings::is_enabled()` so disabled features load nothing

### Running Static Analysis

```bash
pnpm analyse:php           # Run PHPStan
pnpm analyse:php:baseline  # Generate baseline for existing issues
```

## Troubleshooting

### Blocks Not Appearing

1. Run `pnpm build`
2. Check `build/` directory exists
3. Clear browser cache
4. Check for PHP errors in debug.log

### Tests Failing

1. Run `composer install`
2. Verify the native test database and Core fixtures with `pnpm test:unit`
3. Check PHP/MySQL versions printed by the native runner

### Styles Not Loading

1. Verify `build/styles/` exists
2. Check browser dev tools for 404s
3. Run `pnpm build:assets`

## Security

The theme adds security headers via `Bootstrap::add_security_headers()`:

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `X-XSS-Protection: 1; mode=block`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: geolocation=(), microphone=(), camera=()`
