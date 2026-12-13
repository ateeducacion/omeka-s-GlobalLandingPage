# GlobalLandingPage (Omeka S Module)

[![codecov](https://codecov.io/gh/ateeducacion/omeka-s-GlobalLandingPage/branch/main/graph/badge.svg)](https://codecov.io/gh/ateeducacion/omeka-s-GlobalLandingPage)

<a href="https://ateeducacion.github.io/omeka-s-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Fateeducacion%2Fomeka-s-GlobalLandingPage%2Frefs%2Fheads%2Fmain%2Fblueprint.json">
  <img src="https://raw.githubusercontent.com/ateeducacion/omeka-s-GlobalLandingPage/refs/heads/main/.github/assets/playground-preview-button.svg" alt="Try GlobalLandingPage in your browser" width="224">
</a><br>
<small><a href="https://ateeducacion.github.io/omeka-s-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Fateeducacion%2Fomeka-s-GlobalLandingPage%2Frefs%2Fheads%2Fmain%2Fblueprint.json">Try in your browser</a></small>

GlobalLandingPage gives Omeka S installations a polished, self-contained landing experience. When enabled, the module intercepts the global index route (`/`), renders its own controller, layout, view templates, and static assets, and provides a curated front door for your collections—no public site or theme dependency required.

Use this module when you need:
- A global entry point that looks consistent across all public sites.
- A curated set of featured sites, navigation, and branding managed from a single form.
- Quick toggling between the custom landing page and the default Omeka S homepage without editing themes.

## Features
- Toggle the bundled landing page on or off with a single checkbox in the module configuration.
- Override `omeka/index/index` with module-provided layout, header/footer partials, and hero/feature sections.
- Serve CSS, JavaScript, fonts, and imagery from the module’s `asset/` directory via `assetUrl()` helpers.
- Fall back to Omeka S’s default behaviour whenever the override is disabled.
- Built for Omeka S 4.x following Laminas best practices.

## Installation
1. Copy this directory into `modules/GlobalLandingPage` inside your Omeka S installation.
2. From the Omeka S admin dashboard, open **Modules** and install **GlobalLandingPage**.
3. The module installs with the override disabled so Omeka continues to use its default landing page until you opt in.

Requirements: Omeka S 4.x and PHP 8.3+.

> Omeka S checks `omeka_version_constraint` when it discovers a module, but it does
> not check the module's PHP requirement when installing from a ZIP. Upgrade PHP
> before installing or activating this module.

## Configuration
Open *Modules → GlobalLandingPage → Configure* to manage the landing page. The form includes:

- **Use custom landing page** (`globallandingpage_use_custom`): Master switch that enables the module’s landing experience. Leave unchecked to keep the default Omeka homepage.
- **Featured sites** (`globallandingpage_featured_sites`): Multi-select list of sites to highlight in the featured panel. Uses Select2 for easier searching; order follows Omeka’s sort-by-title response.
- **Base site for navigation** (`globallandingpage_base_site`): Pick the site whose pages populate the global header navigation. Leaving it empty hides the navigation menu.
- **Navigation pages** (`globallandingpage_nav_pages`): After choosing a base site, select the pages (slugs) that should appear in the header menu. The list auto-refreshes when the base site changes.
- **Footer Copyright HTML** (`globallandingpage_footer_html`): Optional HTML snippet rendered inside the footer for legal notices or custom links.
- **Display top bar** (`globallandingpage_show_top_bar`): Adds a slim bar above the main header—ideal for alerts or institutional branding.
- **Top bar logo** (`globallandingpage_top_bar_logo`): Optional asset displayed within the top bar. A preview appears under the form when a logo is already stored.
- **Primary / Secondary / Accent color** (`globallandingpage_primary_color`, `..._secondary_color`, `..._accent_color`): Hex colour pickers that drive the header, buttons, and highlight accents.
- **Header logo, Header logo 2, Header logo 3** (`globallandingpage_logo_1`, `..._logo_2`, `..._logo_3`): Up to three assets shown side-by-side in the main header. Logo 1 is required for branding; logos 2 and 3 are optional extras (for partner seals, etc.). Existing selections are previewed below the form.

Logo previews refresh automatically when you save, giving a quick check on current branding assets.

### omeka-s-cli commands

With an [omeka-s-cli](https://github.com/GhentCDH/Omeka-S-Cli) release that supports extension commands,
an active GlobalLandingPage module adds these commands to keep its settings as code (blueprints,
deployments). The module declares them under `omeka_s_cli` in `config/module.config.php`; only
omeka-s-cli loads them, and they need the PHP 8.1 that omeka-s-cli requires.

| Command | What it does |
|---|---|
| `global-landing:config-export [-o file]` | Print the settings as a JSON document, or write it to a file |
| `global-landing:config-import <file>` | Validate and save the settings of a document, or `-` for standard input |

The document holds the eleven settings listed above, keyed by setting name (the three header logos
as one `globallandingpage_logos` list of asset IDs), inside a `format`/`version` envelope:

```json
{
    "format": "omeka-s-global-landing-page",
    "version": 1,
    "settings": {
        "globallandingpage_use_custom": true,
        "globallandingpage_base_site": "main",
        "globallandingpage_primary_color": "#e77f11"
    }
}
```

The import normalises every value exactly as the configuration form does (the base site is a site
slug, navigation labels come from the base site's pages, the footer HTML is purified). Settings left
out keep their current value. Nothing is saved when the document has an unknown setting or an invalid
value, such as a malformed colour or the slug of a site that does not exist; the command fails with
the reason. Site and asset IDs are not portable between installations, so check them when you copy a
document to another one.

```bash
omeka-s-cli global-landing:config-export > landing.json
omeka-s-cli global-landing:config-import landing.json --base-path /var/www/other-omeka
```

`--skip-extensions` makes omeka-s-cli ignore these commands.

## Module Structure Highlights
- `Module.php` – Boots the route listener, handles install/uninstall, and wires the configuration checkbox.
- `src/Controller/LandingController.php` – Renders `view/omeka/index/index.phtml` with the custom layout.
- `view/layout/layout.phtml` and `view/common/*.phtml` – Layout and reusable partials.
- `asset/` – Static resources organised under `css/`, `sass/`, `js/`, `fonts/`, and `img/` for use with `assetUrl()`.
- `config/config_form.php` – Admin configuration view that renders the form described above.

## Development Notes
This repository includes optional helpers for Docker-based development, Composer tooling, and translation utilities inherited from the original template. Handy commands:

- `make up` / `make down` – Start and stop the local Docker stack (`erseco/alpine-omeka-s:4.2`).
- `make clean` – Stop the stack and remove its volumes, to start again from scratch.
- `make test` – Run the PHPUnit suite in `test/`.
- `make package VERSION=x.y.z` – Build a distributable ZIP while preserving the original version in `config/module.ini`.

The Docker stack stores the data in a SQLite file in the `omekas_data` volume, so there is no database service. SQLite support is experimental and for development only.

## Playground blueprint
The repository-level [`blueprint.json`](blueprint.json) is prepared for [`omeka-s-playground`](https://github.com/ateeducacion/omeka-s-playground), and the local Docker stack uses the same file: on the first start it installs Omeka S from its `install` block (title, locale, timezone, administrator), and on every start it applies the rest:

- It logs in with `admin@example.com` / `password` (the administrator from `install.admin`).
- It pre-creates extra users for permission testing:
  - `editor@example.com` / `1234`
  - `siteadmin@example.com` / `1234`
  - `reviewer@example.com` / `1234`
- It seeds a demo site, two item sets, and six sample items with one media file each: three reused from the playground sample assets and three Wikimedia Commons images. Existing items (matched by title) are not created again.

Because the module intentionally installs with the landing-page override disabled, the playground blueprint leaves you on `/admin` so you can go straight to **Modules → GlobalLandingPage → Configure**, enable the custom landing page, and pick the seeded site/resources as needed.

Feel free to adapt or remove the development tooling to match your workflow.

## Test coverage

After `composer install`, run `make test-coverage` with PCOV enabled (or `XDEBUG_MODE=coverage make test-coverage` with Xdebug). This writes `coverage.xml` and fails below 90% line coverage across `Module.php` and all PHP code in `src/`. CI uploads the report to Codecov using GitHub OIDC; no upload token is required. Both Codecov project and patch coverage targets are 90%.

The PHPUnit suite tests routing, configuration normalization, controller responses and helper output using the existing lightweight framework doubles. It does not boot a full Omeka installation or execute browser tests.
