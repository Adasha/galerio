=== Galerio Core ===
Contributors: adasha
Tags: gallery, art, artist, exhibition, portfolio
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.32.0-alpha.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Data layer for Galerio: creators, works, collections and articles for galleries, artists and publishers.

== Description ==

Galerio Core provides the content types behind the Galerio theme and blocks: profiles, works, collections (including exhibitions) and articles, with their fields and relationships.

No other plugin is required.

Documentation: https://github.com/Adasha/galerio/tree/main/docs

Galerio is in alpha. Breaking changes are possible.

== Changelog ==

= 0.32.0-alpha.1 =
* AI agents can search for works, profiles, collections and articles by their Galerio details, such as creator, year, medium or availability, and get an item with its fields, images and related items. They only get what visitors see. Needs WordPress 6.9.

= 0.31.0-alpha.1 =
* AI agents can find and read works, profiles, collections and articles through WordPress's own abilities, within what their user can read. Needs WordPress 7.2.
* The REST API's schema describes each field with its help text, the format of its value and, for relationships, the content type it links to.

= 0.30.1-alpha.1 =
* Fixed: captioned images added in a formatted text field showed as `[caption]` code outside the page's content, and in the description for search engines.

= 0.30.0-alpha.1 =
* The collections archive can be narrowed to on now, upcoming, past or undated, and sorted by start date in either direction. Only the choices with published collections are offered.

= 0.29.0-alpha.1 =
* Breaking: Pods is no longer supported. A site that still uses it needs to run `wp galerio native switch` with 0.28.1 before updating. Sites already on native data have nothing to do.
* Removed: the `wp galerio pods` and `wp galerio native` commands, the Pods package and the `galerio_native_data` filter.
* `wp galerio fields check` only looks at two-way relationships, as the rest was about moving from Pods.
* Administrators are warned if Pods is active and still defines Galerio's content types.
* Fixed: when a field went back to earlier words and then changed again, an editor left open could save the old excerpt as if someone had written it.

= 0.28.1-alpha.1 =
* Fixed: restoring a revision could leave an item with an old excerpt that no longer followed its field. So could an editor that was open while the field changed, or an excerpt that failed to save.
* An excerpt is never made from a field that visitors don't see: one that isn't public, that the item's own switch hides, or that the filter `galerio_field_value` empties.
* Existing items are filled a batch at a time, and only by administrators and editors opening admin pages. Before, a visitor's request could start it, and on a large site it could run out of time. Updating checks every item once more.

= 0.28.0-alpha.1 =
* An empty Excerpt is filled with the start of a work's Description, a profile's Biography, or a collection's Standfirst or Description, so search results, link previews and SEO plugins have something to show. It follows the field until someone writes their own. Items already on the site are filled once, when an administrator or editor next opens the admin area. New filter `galerio_excerpt`.

= 0.27.0-alpha.1 =
* Deleting a user with "Delete all content" deletes only what is theirs alone: works and articles they added with nobody else credited, collections they are the only curator of (whoever added them), their profiles, and their uploads that nothing else uses. The rest is given to the person deleting them. The Delete Users screen lists both. Before, works, collections and articles were left without an owner.
* Enquiry emails and search engine data name works by their definitive title. New function `galerio_get_full_title()`.
* A work with a definitive title but no title shows the definitive title everywhere.
* The description search engines are given starts with the main text when a work's or collection's Description, or a profile's Biography, is empty. A collection's Standfirst still comes first.
* Names and labels are in sentence case, such as "Collection categories" and "Add new work", and Settings → Galerio content types says "Mediums".
* Corrected the help text for a profile's Accolades.

= 0.26.0-alpha.1 =
* When the slug of a published work, collection or article changes, its old address redirects to the new one, as WordPress already did for profiles. Slugs changed before this version aren't covered. The Redirect old addresses setting turns it off.

= 0.25.0-alpha.1 =
* The editor warns when a page or post has the same address as the list of works, profiles, collections or articles, as visitors only see the list. Settings → Galerio content types warns about published ones too.

= 0.24.1-alpha.1 =
* A profile's portrait, nationality, years and links are empty in the REST API while the profile, or the site, hides them, except to people who can edit the profile. Before, anyone could read them there.

= 0.24.0-alpha.1 =
* Curators can edit the collections they curate, as far as their role lets them edit their own, but not delete them. A person is a curator when a profile they are the author of is among the collection's Curators. Check existing credits before updating. The filter `galerio_curator_can_edit` turns this off.
* A profile's Curated collections accepts only collections the person can already edit.

= 0.23.1-alpha.1 =
* Saving Settings → Galerio access shows WordPress's "Settings saved." only, not a second "Access saved." message.

= 0.23.0-alpha.1 =
* Visitors see an image's Credit and Copyright, as "Image: Rhys Parry. © Nia Morgan". They show under a work's main image (theme 3.0.0-alpha.18), a profile's portrait and other images in Field blocks, and in gallery captions (Galerio Blocks 0.4.5). Check what is in those fields before updating.
* New setting, "Show image credits", hides them all. Sites on Pods: import the package again.
* New field `work.image_credit`, function `galerio_image_credit()` and filter `galerio_image_credit`.

= 0.22.0-alpha.1 =
* Archive Filters: profiles can be narrowed to individuals or collectives, with a Type dropdown or `?type=collective` in the address. It shows when there are both, and not while "Show collective fields" is off.
* Fixed: a profile's Member of field offered every profile. It now offers only those with "Is a collective" turned on. Profiles already chosen are kept.

= 0.21.0-alpha.1 =
* Adding a link in the editor, such as a menu item, offers the lists of works, profiles, collections and articles by name. Their addresses no longer need typing.

= 0.20.1-alpha.1 =
* Fixed: Creator and other relationship fields only offered items the person could edit, and showed others as a number. Contributors can now choose any published item.
* Fixed: those fields offered nothing when someone else's unpublished item also matched the search. REST API lists now count only the items the person can read.
* Fixed: image fields showed a number instead of a preview for images the person could not edit.
* Contributors can turn on "Show nationality". They could already fill in the nationality. Sites on Pods: import the package again.

= 0.20.0-alpha.1 =
* Record label preset: collections are "Events", not "Albums". An album is a work, which the preset calls a release. Names already saved are not changed.
* Schema.org: works with an album, LP or EP medium are a MusicAlbum, not a MusicRecording.
* Schema.org: tours, concerts, launches and similar collections with dates are an Event, not an ExhibitionEvent.

= 0.19.0-alpha.1 =
* New field `profile.curated_collections`: the collections a profile curated, filled in from each collection's Curators.
* Upgrade: run `wp galerio fields repair` once, to add collections whose curators were chosen earlier. Sites on Pods: import the package again, then save each collection that has curators.
* Curators is for curators only. Helpers go in Other contributors.

= 0.18.0-alpha.1 =
* New field `profile.lifespan_label`: a profile's years as shown. Collectives read "est. 2015" or "2015–2021", people "b. 1840 – d. 1926".
* Clearer help for an article's Authors: leave it empty for no byline.

= 0.17.0-alpha.1 =
* Works started in the editor keep their location private until "Keep location private" is turned off. Existing works, and those made by an import or the REST API, are not changed.

= 0.16.1-alpha.1 =
* Fixed: linked items published in another tab stayed marked as drafts, and in the list shown before publishing, until the editor was reloaded.

= 0.16.0-alpha.1 =
* Native data: previews show linked items that are not published, marked, to people who can edit them. Published pages are unchanged.
* Native data: before publishing, the editor lists linked items that visitors will not see yet.
* Developers: the `galerio_is_preview` filter marks a plugin's own previews. `galerio_get_related()` includes unpublished items in previews, for people who can edit them.

= 0.15.0-alpha.1 =
* Profiles started in the editor show their portrait. Existing profiles, and those made by an import or the REST API, are not changed.
* The switch for using the portrait in the banner, lists and shared links is below "Show portrait", not in the Featured image panel. Sites on Pods keep it in the panel.
* Fixed: closed sections listed an empty creator or image as if it had been added.

= 0.14.0-alpha.1 =
* New sites use native data from activation, without Pods, an import or a command.
* Sites whose content types are defined in Pods stay on Pods until moved with `wp galerio native switch`.
* `wp galerio pods import` stops on a site using native data.
* The notice about Pods only shows on sites that use it.

= 0.13.0-alpha.1 =
* Fixed: a person could take another creator's work by adding it to their own profile, without permission to edit the work.
* Settings → Galerio access states that "Draft and revise" publishes changes immediately unless Galerio Review holds them.
* Shorter help text and notices.
* Developers: `galerio_fields()->sanitize()` cleans a field's value without saving it. New filters `galerio_access_levels` (wording of access levels) and `galerio_edited_post_type` (gives another post type an item's fields, page style and image choice in the editor). Galerio Review requires all three.

= 0.12.0-alpha.1 =
* Archive sort orders renamed: "Recently added" and "First added", except on articles, and "Name, A to Z" for profiles.
* Works can be sorted by year in both directions. Works without a year come last.
* Native data: years can be BCE, entered as "664 BCE". They are negative numbers in code and the REST API.
* Works dated only in words, such as "mid-19th century", sort by the start of that period. English only; the `galerio_date_period` filter adds other languages.
* Fixed: the archive Filters panel closed when a choice returned to its default.

= 0.11.0-alpha.1 =
* Native field editor: fields appear when they apply, such as price once a work is available. Fields with a value are always shown.
* Closed sections list the fields they contain. Private fields are named without their values.
* Help text opens from a button beside each label.
* Formatted text boxes grow with their content.
* Developers: `show_if`, `reveal` and `empty_label` arguments for `galerio_fields()->register()`.

= 0.10.0-alpha.1 =
* Native field editor: section links stay at the top of the pane, sections are separate cards, and related fields are grouped.
* Work fields are in shorter sections: About, Images, and Description and link replace Details. Metadata's fields moved to About.
* Private fields are marked Private.
* Help text uses the site's names for its content types.
* Developers: `galerio_field_units` filter for the headings of grouped fields.

= 0.9.0-alpha.1 =
* Native data: a site can define content types and store fields without Pods. Sites stay on Pods until switched. Pods is no longer a required plugin.
* `wp galerio native switch`, `rollback` and `status`.
* `wp galerio fields repair` fixes two-way relationships whose sides disagree. On Pods it only reports.
* `wp galerio fields check` also reports differences in registered types and field role limits.
* Native settings page, media fields and field editor, for sites on native data.
* Settings → Galerio access sets each role's access to each content type, and which roles can upload files.
* On new sites, contributors can draft every content type and upload files, and authors can publish their own items. Existing sites keep their roles.
* A work's location can be private. On Pods, import the package again to add the field.
* Relationship fields offer unpublished items to people who can edit them.
* REST API: edits to fields limited to other roles are refused. People who can edit an item can read and write its private fields, and get values as stored.

= 0.8.2-alpha.1 =
* `wp galerio fields check` lists `media_intent` and the user's link to a profile as notes, not problems.

= 0.8.1-alpha.1 =
* The editor's field pane is named "Work details", "Profile details" and so on.
* Removed the Focal point panel from the editor sidebar. Set focal points in an image's details.
* `wp galerio fields check` reports whether a site's data can be read without Pods.

= 0.8.0-alpha.1 =
* `wp galerio terms move` moves a term and its descendants to another taxonomy or parent.
* `wp galerio terms merge` merges a term into another in the same taxonomy.
* `wp galerio terms tidy` removes a term from items that also have one of its descendants.

= 0.7.1-alpha.1 =
* Fixed: items with the same date or title could repeat or be missing across archive pages.

= 0.7.0-alpha.1 =
* Image focal points: each image can store the point to keep in view when cropped. Set it in the image's details, or in the editor sidebar for the item's image. The default is the centre, or slightly above it for profile images. A Cover block's own focal point takes precedence.
* Developers: `galerio_focal_point_default` filter.

= 0.6.1-alpha.1 =
* Upgrade: update Core before the theme, then run `wp galerio pods import`.
* Works have Year to and Date in words fields, and a read-only Date as shown. Schema.org output gives ranges as intervals.
* REST API: `galerio_fields` is writable. Requests naming unknown or read-only fields are refused.

= 0.6.0-alpha.1 =
* Upgrade: run `wp galerio pods import`.
* Catalogue: availability, price, currency, editions, framing, inventory number and dealer link for works, and Represented by for profiles. Off by default, in Settings → Galerio. Prices show only while a work is available or reserved.
* Enquiries: an email form on works for sale. Nothing is stored.
* Archives: search, taxonomy filters, sort order and page numbers, with the Archive Filters block. Page sizes are in Settings → Reading. Filtered pages are not indexed.
* Image choice: when an item has both a featured image and its own image, a setting selects which represents it in cards, archives, feeds and metadata.
* Feeds: items include their image, creators and key details. Settings → Reading can add articles to the main feed and exclude types, taxonomies and author pages from the sitemap.
* Fixed: the display settings in Settings → Galerio now take effect.
* Block bindings: `omitCurrent` argument.
* The editor's field pane uses the site's names for content types.

= 0.5.1-alpha.1 =
* Block bindings: `"fallback": "featured_image"` for image fields.

= 0.5.0-alpha.1 =
* An item without a featured image uses its own image. Set per item; off by default for profiles.

= 0.4.1-alpha.1 =
* The Field block is named "Galerio Field" in the inserter.
* The Field block's Buttons style always shows a list.

= 0.4.0-alpha.1 =
* Page styles: a collection, article or page can have its own fonts, colours and CSS.
* Content types have their own permissions, such as `edit_galerio_works`. The `galerio_type_capabilities` filter disables this.
* Schema.org data for works, profiles and collections. The `galerio_schema_enabled` filter disables it.
* New fields: `collection.curators`, and private valuation fields for works, visible to editors and administrators.
* Field registry: `number` type.
* A notice shows when Pods is inactive or the content types are not imported.
* The Pods package is included at `package/galerio.json`.

= 0.3.0-alpha.1 =
* Field API: `galerio_fields()`, `galerio_get_field()` and `galerio_get_related()`.
* `galerio/field` block bindings for Paragraph, Heading, Image and Button blocks.
* Field block (`galerio/field-display`).
* New content model: renamed fields, the `galerio_link` field type, `members` and `member_of`, and hierarchical mediums.
* `wp galerio pods export`, `diff` and `import`, and `wp galerio fields list`.
* Settings → Galerio content types: site-specific names and addresses, with presets and redirects.
* Name tokens, such as `{Collections}`, for labels, headings and binding prefixes, and `galerio_expand_names()` for themes.
* Translations load from `languages/`.

= 0.2.0-alpha =
* Replaced the stub plugin, whose post types conflicted with the Pods package.
* Added `wp galerio pods import` and `wp galerio pods repair-relationships`.
