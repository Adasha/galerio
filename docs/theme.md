# Theme

To customise the theme, use a child theme: see the [Galerio Child Starter](../themes/galerio-child-starter/README.md).

## Templates and patterns

Templates contain the layout and one pattern block, `<!-- wp:pattern {"slug":"galerio/template-…"} /-->`. The content is in `themes/galerio/patterns/template-*.php`, where it can be translated, and a child theme can override one pattern without copying the template. The generic fallbacks (`archive`, `index`, `front-page` and `title-page`) hold their content inline.

Fields are shown with [block bindings](fields.md#block-bindings) and [Field blocks](fields.md#field-block) only.

Pattern helpers:

| Function | Effect |
| --- | --- |
| `galerio_theme_text()` | Replaces [name tokens](content-types.md#name-tokens) in translated text. |
| `galerio_theme_attr()` | Writes a translated string into a block attribute. |

## Layouts

Both headers show the site logo, if one is set, with the site title and tagline.

Two patterns start a new template in the Site Editor:

- **Side menu layout** (default): menu in a 16rem sticky column on the left, content and footer on the right. On phones the columns stack and the header becomes a bar.
- **Top header layout**: site title and menu in a bar (the `header-bar` template part), content and footer below.

## Style variations

| Variation | Type | Description |
| --- | --- | --- |
| Gallery White | Colours | White and near-black, without the red accent. |
| Dark Room | Colours | Dark background, amber links. |
| Editorial | Typography | Lato headings in sentence case, serif body text with more line spacing. |

A colour variation must define all eight of Galerio's colour slugs, with text contrast of at least 4.5:1 (WCAG AA). `tests/phpunit/theme/test-style-variations.php` checks both.
