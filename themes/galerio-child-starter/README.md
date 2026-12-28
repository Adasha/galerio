# Galerio Child Starter

A starting point for a Galerio child theme. Requires the Galerio theme, and the Galerio Core and Galerio Blocks plugins.

It changes four things:

- **Colours:** palette in `theme.json`.
- **Fonts:** heading and body fonts in `theme.json`.
- **Pattern:** footer credit in `patterns/footer-credit.php`.
- **Layout:** a top header bar instead of the side menu, in `templates/`.

## Create a theme

1. Copy this folder and rename it, e.g. `my-gallery`.
2. In `style.css`, change `Theme Name`, `Text Domain`, `Author` and `Description`. Keep `Template: galerio`, which sets the parent theme.
3. Replace the text domain `galerio-child-starter` in `patterns/*.php`.
4. Activate the theme under Appearance → Themes.

## Customise

Override only what is needed: files that are not overridden continue to receive Galerio's updates.

Changes made in the Site Editor are saved in the database and take precedence over theme files. Site Editor → Templates → Reset restores the theme's version.

### `theme.json`

Merged over Galerio's file, but each preset list replaces Galerio's whole list, so define every slug:

- **Colours:** `base`, `contrast`, `primary`, `secondary`, `custom-lower-contrast`, `custom-highlight`, `custom-hint`, `custom-lowlight`.
- **Fonts:** `heading`, `body`. Put font files in `assets/fonts/` and add a `fontFace` list, as in Galerio's `theme.json`.

The lightbox's colours are `settings.custom.lightbox.background` and `settings.custom.lightbox.text`, by default the `base` and `contrast` colours. Any CSS colour works, e.g. `rgba(0, 0, 0, 0.92)` and `#fff` for a dark lightbox.

Template parts (`templateParts`) and custom templates (`customTemplates`) are added to Galerio's, or replace those of the same name. A part in the `galerio-card` area is a card design, offered in carousels.

### Patterns

A file in `patterns/` with the same `Slug:` as a Galerio pattern replaces it. Start from a copy of Galerio's file.

| Pattern | Used by |
| --- | --- |
| `galerio/template-single-work` | Work page |
| `galerio/template-single-profile` | Profile page |
| `galerio/template-single-collection` | Collection page |
| `galerio/template-single-article` | Article page |
| `galerio/template-archive-works`, `-profiles`, `-collections`, `-articles` | Archives |
| `galerio/template-taxonomy-group` | Group page |
| `galerio/template-taxonomy-role` | Role page |
| `galerio/template-404` | "Page not found" page |
| `galerio/template-blank` | Blank template |
| `galerio/template-work-wall-label`, `-profile-portfolio`, `-collection-works-list`, `-article-feature` | Wall label, Portfolio, Works list and Feature templates |
| `galerio/further-reading-work`, `-profile`, `-collection`, `-article` | Further reading, at the end of each item's page |
| `galerio/footer-credit` | Footer credit |

Functions for pattern text:

- `esc_html_e()`: translated text, with the theme's text domain.
- `galerio_theme_attr( __( '…', 'my-gallery' ) )`: text in a block's settings.
- `galerio_theme_text()`: text containing the site's names for content types, as tokens such as `{Collections}` or `{works}`.

### Template parts

To replace the header (`site-header`, or `header-bar` for the top header layout) or the `footer`, copy Galerio's file into `parts/`.

### Templates

`templates/` has a copy of each Galerio page template with the top header layout: the `header-bar` part, the content pattern and the footer. Content comes from Galerio's patterns, except in the fallbacks `archive.html`, `index.html`, `front-page.html` and `title-page.html`, which hold it inline.

- **Side menu layout:** delete `templates/`.
- **Custom layout:** edit the three outer groups, which are the same in every template.
- **Sticky header bar:** set `--galerio-sticky-clearance` to the bar's height, so that sticky columns stop below it.
