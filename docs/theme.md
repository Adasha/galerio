# Theme

To customise the theme, use a child theme: see the [Galerio Child Starter](../themes/galerio-child-starter/README.md).

## Templates and patterns

Templates contain the layout and one pattern block, `<!-- wp:pattern {"slug":"galerio/template-…"} /-->`. The content is in `themes/galerio/patterns/template-*.php`, where it can be translated, and a child theme can override one pattern without copying the template. The generic fallbacks (`archive`, `index`, `front-page` and `title-page`) hold their content inline.

Each content type has three templates:

| Type | Default | Blank | Other layout |
| --- | --- | --- | --- |
| Work | `single-galerio_work` | `wp-custom-template-blank` | Wall label: the definitive image, whole, with a museum-style label |
| Profile | `single-galerio_profile` | same | Portfolio: large pictures of the works, then the biography |
| Collection | `single-galerio_collection` | same | Works list: a numbered list with details and prices, for printing |
| Article | `single-galerio_article` | same | Feature: the title over a tall picture, and one narrow column of text |

The default shows the fields and the editor's content. Blank shows only the content, which can use Field blocks and bindings. The other layouts show some of the fields and, except for Feature, not the content.

### Further reading

Every template above ends with a Further reading part, `further-reading-{type}`: a carousel of articles linked to the item, and one of related items of the same type, filled up with the latest. For articles there is one carousel, of related and latest articles. Edit the part to change it in every template, or remove it from a template. A row without items is hidden.

`further-reading` is generic. Like `card` and `card-details`, it becomes the part for the item's type, if there is one. A site can add `further-reading-post`, for example.

### Fields

Fields are shown with [block bindings](fields.md#block-bindings) and [Field blocks](fields.md#field-block) only.

Pattern helpers:

| Function | Effect |
| --- | --- |
| `galerio_theme_text()` | Replaces [name tokens](content-types.md#name-tokens) in translated text. |
| `galerio_theme_attr()` | Writes a translated string into a block attribute. |
| `galerio_related_query()` | Writes a heading and a Query Loop of related items. |
| `galerio_further_reading()` | Writes a heading and a carousel of related items. |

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
