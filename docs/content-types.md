# Content types

Galerio's content types are works, profiles, collections and articles. Its taxonomies include mediums, labels, groups and roles.

## Permissions

Each content type has its own capabilities, such as `edit_galerio_works`. Defaults on a new site:

| Role | Access |
| --- | --- |
| Editor | Full. |
| Author | Publish own items. |
| Contributor | Draft items and upload files for them. |

Settings → Galerio access changes these, and which roles can upload files. Choices are stored in the WordPress roles, so `wp cap` and role-editing plugins see the same values.

A collection's curators can edit it as if it were their own, within what their role allows: a contributor's changes still need approval with Galerio Review. They can't delete it. A user is a curator when a profile they are the author of is in `collection.curators`. In `profile.curated_collections`, users can add or remove only collections they can already edit. To make curators a credit only:

```php
add_filter( 'galerio_curator_can_edit', '__return_false' );
```

## AI agents

From WordPress 7.2, works, profiles, collections and articles are available to WordPress's `core/content-query` ability, which is read-only and needs a signed-in user. It returns an item's title, text, excerpt, dates and author, not its Galerio fields; those are in the [REST API](fields.md#rest-api). Users get only items they can read. To leave a type out:

```php
add_filter(
	'register_post_type_args',
	function ( $args, $post_type ) {
		if ( 'galerio_profile' === $post_type ) {
			$args['show_in_abilities'] = false;
		}
		return $args;
	},
	10,
	2
);
```

## Names and addresses

Settings → Galerio content types sets a site's own names and slugs, for example Collections → Exhibitions at `/exhibitions/`. An empty box keeps the default. The Gallery, Record label and Publisher presets fill in the form; filter `galerio_alias_presets` to add or change presets.

- Names and slugs are stored in the `galerio_aliases` option.
- Internal names, such as `galerio_collection` and `collection.works`, do not change.
- A page or post at an archive's address, such as `/collections/`, is hidden by the archive. The editor and this screen warn about it.
- When a slug changes, old addresses that would otherwise return 404 redirect (301) to the new ones. Disable this if another plugin manages redirects.
- When a published item's own slug changes, its old address redirects too. WordPress does this for profiles; `Old_Slugs` does it for works, collections and articles, with the same `_wp_old_slug` meta and under the same setting. For any other redirect, use a plugin such as Redirection.

### Name tokens

Tokens insert the site's name for a type. Case and number follow the token:

| Token | Output when Collections is renamed Exhibitions |
| --- | --- |
| `{Collections}` | Exhibitions |
| `{collections}` | exhibitions |
| `{Collection}` | Exhibition |
| `{collection}` | exhibition |

Tokens exist for works, profiles, collections, articles, mediums, labels, groups and roles. Unknown tokens are left unchanged.

They work in Field block headings, the `prefix` and `suffix` of block bindings, field labels in the registry, and theme text passed through `galerio_theme_text()`.

## Reorganising terms

Each command accepts `--dry-run`. Terms are identified by ID or slug.

| Command | Effect |
| --- | --- |
| `wp galerio terms move <taxonomy> <term> [--to=<taxonomy>] [--parent=<term>]` | Move a term and its descendants to another taxonomy, parent or both. |
| `wp galerio terms merge <taxonomy> <term> <into>` | Move a term's items and child terms to another term, then delete it. |
| `wp galerio terms tidy <taxonomy>` | Remove a term from items that also have one of its descendants. |

`move`:

- `--parent` is a term in the destination taxonomy. The default, `0`, is the top level.
- IDs, names, slugs, descriptions, items and the hierarchy below the term are kept.
- Nothing changes if a slug is already used in the destination, or if the destination does not support an item's type.
- Old and new addresses are listed, for redirects.

```sh
wp galerio terms move galerio_group staff --to=galerio_role --dry-run
wp galerio terms move galerio_role fellows --parent=0
wp galerio terms merge galerio_collection_category group-project project --dry-run
wp galerio terms tidy galerio_collection_category --dry-run
```
