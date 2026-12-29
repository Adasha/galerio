=== Galerio ===
Contributors: adasha
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Version: 3.0.0-alpha.28
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A block theme for artists, galleries, collectives and publishers.

== Description ==

Presents creators, works, collections and articles, with a page for each, archives, and links between related items.

* Requires the Galerio Core and Galerio Blocks plugins.
* Two layouts: side menu (default) or top header.
* Style variations: Gallery White and Dark Room (colours), Editorial (typography).
* Page content is in patterns, so a child theme can change a page without copying its template. See the Galerio Child Starter theme.
* Card template parts draw items in archives, Query Loops and Galerio Carousel slides. Four designs work for every content type: Overlay, Stacked, Stacked with the whole picture, and Side by side. Each shows the Card details part for the item's type, e.g. `card-details-work`.
* `--galerio-card-height` sets the Overlay card's least height in a list. In a carousel, the block's Height setting applies. `--galerio-collection-card-height` still works.
* The designs are also patterns for Query Loops. In a child theme's own card pattern, add `"metadata":{"galerioCards":true}` to the Query Loop so that a list keeps its settings when it is chosen.
* Three templates for each content type: the default, Blank, and another layout (Wall label, Portfolio, Works list or Feature). Each ends with a Further reading part for its type.
* Images open in a lightbox, including those linked to their own file on works, collections, articles and profiles. Links to pages are kept. The `galerio_lightbox_post_types` filter changes the content types covered. Its colours are `settings.custom.lightbox` in `theme.json`.
* Translatable. Wording follows the names set in Settings → Galerio content types.

Documentation: https://github.com/Adasha/galerio/tree/main/docs

== Changelog ==

Templates and parts customised in the Site Editor do not receive template changes. Add them by hand, or reset the template.

= 3.0.0-alpha.28 =
* Captioned images in fields, such as a collection's Description, no longer run off the page.

= 3.0.0-alpha.27 =
* The lightbox's colours are settings in `theme.json`: `settings.custom.lightbox.background` and `text`. They apply to WordPress's lightbox for single images and, with Galerio Blocks 0.19.0-alpha.1, to galleries. The default is the site's background and text colours, so style variations are followed.

= 3.0.0-alpha.26 =
* Item pages end with Further reading: a carousel of linked articles, and one of related and latest items of the same type. They replace the lists of articles and related items. Each content type has a template part for it. Requires Galerio Blocks 0.14.0-alpha.1.
* The Blank template is offered for works and profiles too, and ends with Further reading. Remove any similar list from the content of pages using it.
* New templates: Wall label (works), Portfolio (profiles), Works list (collections) and Feature (articles).
* The Single-item collection (project) template moved to the swansea.art theme. Update that theme before this one. On other sites, collections using it show the default template.
* The Collection layout pattern no longer includes articles and related collections, which Further reading shows.
* Titles on work cards in carousels have no underline, as in lists.

= 3.0.0-alpha.25 =
* Article card: its words are the Article card details part, as in the other designs, so its title and categories match other cards. The picture, layout and dotted line are as before.
* New Standard cards pattern for lists, which is also under Change design: each content type's own card, to go back to after choosing another design.

= 3.0.0-alpha.24 =
* Side by side cards pattern: at most two cards per row.

= 3.0.0-alpha.23 =
* Card patterns are offered to the Galerio List in Galerio Blocks 0.9.0-alpha.1.

= 3.0.0-alpha.22 =
* Card details keep their vertical layout in the Carousel's editor preview.
* A child theme's template parts and custom templates in theme.json are added to Galerio's. WordPress replaced Galerio's first ones with them, so the Blank template lost its name and post types.

= 3.0.0-alpha.21 =
* The card designs are patterns for Query Loops: Overlay cards, Side by side cards, Stacked cards, and Stacked cards with the whole picture. Choose one for a new list, or under Change design in the toolbar. With Galerio Blocks 0.6.4, a list keeps its settings when its design changes.
* Lists in archive templates offer Change design after Edit pattern. Their Query Loops were marked as WordPress's own patterns, which hid it.

= 3.0.0-alpha.20 =
* Upgrade: update Galerio Blocks to 0.6.3 first, or carousels that use the Collection card may have the wrong height.
* Four card designs for every content type: Overlay, Stacked, Stacked with the whole picture, and Side by side. The words on a card are in its own part for each type, so an edit there applies to every design.
* The Work, Profile and Collection cards use these designs. Titles are in the text colour, terms are plain capitals, and work cards also show labels.

= 3.0.0-alpha.19 =
* Both headers show the logo chosen under Appearance → Editor → Identity.
* The home page has the footer, like other pages.

= 3.0.0-alpha.18 =
* Work pages show the main image's credit and copyright below it. Requires Galerio Core 0.23.0.

= 3.0.0-alpha.17 =
* Fixed: the collections page was blank when there were none, or none matched a search. It now says so, as the other lists do.

= 3.0.0-alpha.16 =
* Profile pages list the collections they curated, separately from those they are featured in. Requires Galerio Core 0.19.0.

= 3.0.0-alpha.15 =
* Profile pages show a collective's years as "est. 2015" or "2015–2021". Requires Galerio Core 0.18.0: update it first.

= 3.0.0-alpha.14 =
* Galerio Blocks is required, as well as Galerio Core. Administrators see a notice when either is not active.

= 3.0.0-alpha.13 =
* Shorter Site Editor description of card template parts.

= 3.0.0-alpha.12 =
* Upgrade: **locations already entered on works become visible.** To hide one, turn on Keep location private (requires Galerio Core 0.9.0).
* Upgrade: pages with a portrait placed by hand show it twice.
* Work pages show the description, duration, location and website. Profile pages show related profiles. Collection pages show embeds. Empty fields are hidden.
* Profile pages show the portrait beside the biography when Show portrait is on, unless the banner shows the same image or Show portraits is off in Settings → Galerio.
* The editor shows titles as typed, not in capitals.

= 3.0.0-alpha.11 =
* Profile pages and cards show Roles before Groups.
* Role pages list their profiles, using the new `galerio/template-taxonomy-role` pattern.

= 3.0.0-alpha.10 =
* Breaking: the Documentation page template moved to galerio.net's child theme. Sites using it need that theme, or their own copy of the template, before updating.

= 3.0.0-alpha.9 =
* The Documentation page's content is a pattern.
* Two-pane layouts stack when their container is narrower than 40rem, instead of at a fixed window width. "Stays in view" columns do not stick once stacked.
* `--galerio-sticky-clearance` (default 0) keeps sticky columns and the side header below a child theme's sticky top bar.

= 3.0.0-alpha.8 =
* The side menu shows submenus as an open nested list instead of pop-ups. Header bar menus keep pop-ups.
* Search blocks match the theme's form fields.
* Empty related-item headings on sites running the Gutenberg plugin are fixed in Galerio Blocks 0.4.1-alpha.1.

= 3.0.0-alpha.7 =
* Upgrade: update Galerio Core to 0.6.1-alpha.1 or later first.
* Work cards and pages show the date in words or the year range, from the "Date as shown" field.

= 3.0.0-alpha.6 =
* Upgrade: requires Galerio Core 0.6.0-alpha.1.
* Text is 18px on wide screens as well as phones, with larger sizes scaled down to match.
* Cards align in mixed grids. Work cards omit the creator on that creator's profile.
* The work page's terms table uses the details table's layout. Empty rows are hidden.
* Long site titles hyphenate.
* Images linked to their own file open in the lightbox on works, collections, articles and profiles.
* Archives have the Filters panel and page numbers.
* With Galerio Core's catalogue on, works for sale show price, availability and an enquiry button.
* The Work details pattern is no longer offered as a starter for new pages.
* Fixed: spacing of wrapped term buttons, and alignment of the "Featured in" list.

= 3.0.0-alpha.5 =
* A work without a definitive image shows its featured image. Requires Galerio Core 0.5.1-alpha.1.

= 3.0.0-alpha.4 =
* "Stays in view" style for Column blocks, used by the Single-item collection (project) template.
* Fixed: the side menu moved slightly before sticking.
* Works archive: wider columns, and cards split equally between image and text.

= 3.0.0-alpha.3 =
* Card template parts for works, profiles, articles and collections, used by archives, Galerio Query Loops and Carousel slides. The generic Card part uses each item's own type's card.
* With Galerio Blocks, single templates show the item's gallery, exhibition dates and related items. The template gallery is hidden when the content has its own.
* New templates: term archive, search, page, and Blank for collections and articles.
* New patterns: Collection layout, Site presents… and Work details.
* Archives have pagination.
* Template names follow the site's names for its content types.
* Items without a featured image show their own image or a plain colour band.
* The default palette passes WCAG AA contrast.
* Menu highlight on hover, a simpler phone header, list titles without underlines, and Site Title styles for word breaking.

= 3.0.0-alpha.2 =
* Buttons style for the Galerio Field block.

= 3.0.0-alpha.1 =
* Breaking: requires Galerio Core. Templates use Galerio's block bindings and Field block instead of Pods shortcodes, blocks and templates.
* Breaking: font presets are named `heading` (Arvo) and `body` (Lato). The `arvo` and `lato` presets remain for existing content only.
* Template content and the footer credit are translatable patterns (`galerio/template-*`).
* Wording follows the site's names for its content types.
* Responsive layout: 16rem menu column, header bar on phones, and a work details table for narrow screens.
* Top header layout pattern and `header-bar` template part.
* Gallery White, Dark Room and Editorial style variations.
* Own spacing and font-size scales, under WordPress's slugs.
* Article templates, and archive templates for each content type.
* Fixed: the 404 page links to the site's own home page.

= 2.0.1a =
* Template improvements.

= 2.0.0a =
* Re-implemented as a block theme.

= 1.0.0 =
* Initial release.

== Copyright ==

Galerio, Copyright 2026 Adasha.
Galerio is distributed under the terms of the GNU GPL.

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

Galerio began from the Full Site Editing starter theme by Carolina Nymark, https://fullsiteediting.com.

== Resources ==

* Arvo, Copyright 2010-2013 Anton Koovit. License: SIL Open Font License, 1.1, https://openfontlicense.org. Source: https://fonts.google.com/specimen/Arvo
* Lato, Copyright 2010-2014 tyPoland Łukasz Dziedzic. License: SIL Open Font License, 1.1, https://openfontlicense.org. Source: https://fonts.google.com/specimen/Lato
* Screenshot: demo content generated for Galerio. License: GPLv2 or later.
