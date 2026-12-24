# Fields

Read fields through `galerio-core`, not Pods, so that code does not depend on the storage. All keys are listed in the [field reference](field-reference.md).

## PHP

```php
galerio_get_field( 'year' );                         // 2018 (current post)
galerio_get_field( 'work.creator', $post );          // 149 (profile post ID)
galerio_get_field( 'creator', $post, 'display' );    // '<a href="…">Tomos Price</a>'
galerio_get_related( 'collections', $post );         // WP_Post[] (in saved order; published only, except in previews)
galerio_get_full_title( $work );                     // 'Study for Low Water': the definitive title, or else the title (HTML)
galerio_image_credit( $image_id );                     // 'Image: Rhys Parry. © Nia Morgan' (plain text: escape it)
galerio_get_field( 'links', $profile );              // [ [ 'url' => …, 'label' => …, 'offline' => false ], … ]
```

Display values are escaped HTML. Raw values by type:

| Type | Value |
| --- | --- |
| Text | String |
| Date | `Y-m-d` string |
| Year | Integer |
| On/off | Boolean |
| Image, relationship | Post ID |
| Link | `{url, label, offline}` array |

Fields that hold several values return a list.

Fields are declared in [`default-fields.php`](../plugins/galerio-core/includes/fields/default-fields.php). Plugins and child themes add fields on the `galerio_register_fields` action.

## REST API

Responses for each content type include its public fields under `galerio_fields`. A profile's portrait, nationality, years and links are empty while its `show_` switch, or the site's, is off, except to people who can edit the profile. Custom fields can do the same with `shown_by`, naming the on/off field.

## Field behaviour

- **Links:** display text is optional. Without it, recognised services, such as Instagram, show their name and other links show their address. Filter `galerio_link_services` to add services.
- **Excerpt:** an empty one is filled with the start of `work.description`, `profile.bio`, or `collection.standfirst` or `description`. It's saved in `post_excerpt`, follows the field until someone writes their own, and stays empty behind a password. It leaves out what `public`, `private_if`, `shown_by` or `galerio_field_value` hides, as read when the item is saved, so save the items again after changing such a rule. Filter `galerio_excerpt` to change it, or return an empty string to turn it off.
- **Featured image:** a work without one uses its `definitive_image`, including in core blocks.

## Block bindings

The `galerio/field` source binds fields to core Paragraph, Heading, List item, Image and Button blocks. Choose a field in the block's **Attributes** panel, or write the binding in a template:

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.year"}}}}} -->
<p>Year</p>
<!-- /wp:paragraph -->
```

Optional arguments:

| Argument | Example | Effect |
| --- | --- | --- |
| `fallback` | `"title"`, `"featured_image"` | When the field is empty, use the post title or, for an image field, the featured image. |
| `prefix`, `suffix` | `"b. "` | Plain text around a non-empty value. Accepts [name tokens](content-types.md#name-tokens). |
| `if` | `"show_lifespan"` | Empty the block unless this on/off field is on. |
| `link` | `true` | Link the value to the post. |
| `omitCurrent` | `true` | In a list, omit the item the page is about. The block is empty if nothing remains. |

The value matches the attribute: an image field supplies an Image block's URL, alt text and caption; a relationship supplies a Button's link; text attributes get the display value.

If the field is empty, private or from another content type, and no `fallback` applies, the block shows its saved content.

## Field block

`galerio/field-display` shows any public field, including formatted text and lists that core blocks cannot hold. It renders nothing when the field is empty.

```html
<!-- wp:galerio/field-display {"key":"profile.accolades","label":"{field}:","layout":"list"} /-->
```

| Attribute | Effect |
| --- | --- |
| `key` | Field key. |
| `label` | Optional heading. `{field}` inserts the field's translated label; [name tokens](content-types.md#name-tokens) are accepted. |
| `layout` | `inline` (default), or `list` for one value per line. |
| `showIf` | Show only when this on/off field is on. |

## Checking and repairing data

| Command | Effect |
| --- | --- |
| `wp galerio fields list` | List all fields. |
| `wp galerio fields check` | Report problems in a site's stored data, including any that would prevent it being read without Pods. Changes nothing. `--exit-code` exits with status 1 if there are any. |
| `wp galerio fields repair` | Fix two-way relationships whose sides disagree. `--dry-run` lists the changes. On a site using Pods it only reports. |

`check` covers values that read differently from what is stored, two-way relationships whose sides disagree, Pods shortcodes and blocks in content, and types and fields Galerio does not define.

`repair` adds a link that only one side has to the other, and removes links to missing items. Where a single-item field, such as a work's creator, disagrees with a list, the single-item field is used.
