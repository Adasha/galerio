=== Galerio Blocks ===
Contributors: adasha
Tags: carousel, slider, gallery, exhibition, art
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.20.0-alpha.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blocks for galleries, artists and publishers: a carousel, a gallery, exhibition dates, and Query Loops of exhibitions and related items.

== Description ==

Blocks for presenting creative work. Designed for the Galerio theme and Galerio Core, but compatible with any block theme and content type.

= Carousel =

Slide sources:

* **Latest items:** of one or more content types, in one order. Each type can have its own filter: by terms, by dates for collections and, with Galerio Core's catalogue on, by availability for works. The item whose page the carousel is on can be left out.
* **Chosen items:** selected by hand, from any of the ticked types.
* **Related items:** items related to the current one, such as a creator's works. Hidden when there are none, unless set to fill up with the latest items of the same type.
* **Query Loop:** transform a Query Loop into a carousel, and each of its items becomes a slide.

With the Galerio theme, slides are drawn by one of its card designs, or a child theme's own: any template part in the Card area. With other themes, they show the featured image, title, and optional excerpt and button, or use a template part as their design.

A Group holding only headings and carousels is hidden while its carousels have nothing to show.

Several slides can be visible at once. With cards, tablets show two, and phones one and the edge of the next. Block spacing sets the space between slides, for one carousel or, under Styles, for all. Arrows sit at the sides, above the slides beside a heading placed before the carousel, or on the caption box of designs that have one (class `galerio-card-caption`).

Slides change by sliding or fading, with arrows, dots and keyboard arrow keys. Autoplay includes a pause button, pauses on keyboard focus and, by default, when the pointer is over a link or control, and starts paused for visitors who prefer reduced motion. Slides out of view cannot receive focus. Without JavaScript, slides scroll horizontally.

Customisation:

* CSS custom properties, listed in `src/carousel/style.scss`.
* PHP filters: `galerio_carousel_query_args`, `galerio_carousel_transitions`.
* JavaScript hooks for the [Embla](https://www.embla-carousel.com/) engine: `galerio.carousel.options`, `galerio.carousel.plugins`, `galerio.carousel.init`.

= Gallery =

Shows images as a cropped grid, masonry, tiles (rows of equal height, uncropped), a mosaic of large and small images, full-width images in sequence, a slideshow or a filmstrip. Images come from the current item, through Galerio Core, or are chosen in the block. For a collection or profile, they can include the definitive or featured image of each of its works. Order is as saved, random, or automatic, which follows a collection's "Shuffle images" setting. Captions can include the title.

Block spacing sets the space between images, and the corner radius applies to the images. Both can be set for all galleries under Styles. Grid, mosaic, full-width and slideshow images can be cropped to a chosen shape.

A slideshow shows one image at a time, or up to six, and slides or fades. Images are shown whole unless a shape is chosen, up to a maximum height. Below them are dots, thumbnails (with one image at a time) or nothing. A filmstrip is a row of whole images of one height, each as wide as its own shape. Both have optional arrows and autoplay, which work as in the Carousel. Without JavaScript, the images scroll sideways.

Clicking an image opens a lightbox with zoom, thumbnails, buttons, arrow keys and swiping, the page of the work whose definitive or featured image it is (with Galerio Core), or the image file, or does nothing. Without JavaScript, the lightbox's images link to the full-size file. On a work's own page, the lightbox holds its main image and all of its galleries' images, in page order. The main image is an Image block showing `work.definitive_image`.

The lightbox's colours come from the theme: `settings.custom.lightbox.background` and `settings.custom.lightbox.text` in `theme.json`. Without them it is dark. Phones show two columns at most, or one if chosen.

Customisation: the CSS custom properties listed in `src/gallery/style.scss`, the `galerio_gallery_images` filter, and for slideshows and filmstrips the JavaScript hooks `galerio.gallery.options`, `galerio.gallery.plugins` and `galerio.gallery.init`.

= Exhibition Dates =

Shows a collection's opening and closing dates, in full or as a short range such as "19–23 May 2023", with an optional Upcoming, On now or Past label. Uses the site's date format and time zone. Hidden when there are no dates.

= Related items in Query Loops =

Query Loops in single templates and in the content of works, profiles, collections and articles have a Related items panel. It limits the loop to published items in a chosen relationship of the current item, in the item's order, at random or in the loop's order. With no related items, the loop and its heading are hidden unless the No results block has content. The editor previews recent items instead.

= Galerio List =

A Query Loop that shows works, profiles, collections, articles or any other content type as cards, with WordPress's own settings and design patterns. Collections can be limited to those on now, upcoming, both or past, and are then in date order. With Galerio Core's catalogue on, works can be limited by availability. The editor previews all items.

The number of items is set as items per row and rows. Phones show one item per row. These are WordPress's own column count and items per page, so the Post Template's "Max. columns" changes the same setting. "Item spacing", under Styles, Dimensions, sets the space between items, across and down.

The inserter also finds it by the site's names for its content types.

Galerio is in alpha. Breaking changes are possible.

== Changelog ==

= 0.20.0-alpha.1 =
* The gallery and carousel previews in the editor load again by themselves if the server doesn't answer properly. After three failures they show the error with a Try again button.

= 0.19.0-alpha.1 =
* Gallery lightbox: the theme sets its colours, in `theme.json`. With the Galerio theme (3.0.0-alpha.27) it has the site's background and text colours. Other themes keep the dark one.
* Gallery lightbox: images grow from their place on the page, and return to it on closing. No animation for visitors who prefer reduced motion.
* A work's main image opens in the same lightbox as the images of the galleries on its page.
* Fixed: opening the lightbox could move the page sideways by the width of its scrollbar.

= 0.18.0-alpha.1 =
* Gallery lightbox: zoom, with a button or by clicking the image. Drag, scroll or use the arrow keys to move around it.
* Gallery lightbox: a row of thumbnails, if there are several images. Visitors can hide it, and "Thumbnails in the lightbox" turns it off for a gallery.
* Gallery lightbox: images are downloaded at the size the screen needs, instead of the full-size file. Zooming in downloads the full file.
* Gallery lightbox: the next and previous images are downloaded ahead, and the thumbnail is shown until an image has loaded.
* Fixed: spreading two fingers in the lightbox could move to another image.

= 0.17.0-alpha.1 =
* Gallery: slideshows and filmstrips show three lines of a caption, so a long one no longer leaves a gap below the others. Hovering, focusing or tapping shows the rest over the image. Themes can change the number with `--galerio-gallery-caption-lines`.

= 0.16.0-alpha.1 =
* Gallery: "Clicking an image" replaces the lightbox switch. Images can open a lightbox, their work's page or the image file, or do nothing. Existing galleries are unchanged.
* Gallery: "One column on phones", for all layouts with columns.
* Fixed: links to images without alt text had no name for screen readers. They use the caption or the image's number.

= 0.15.0-alpha.1 =
* Gallery: two new layouts. Slideshow shows one or several images at a time, sliding or fading, with dots or thumbnails. Filmstrip is a row of whole images of one height that moves sideways. Both have optional arrows and autoplay.
* Gallery: the Layout setting is a list with a drawing of each layout.
* Gallery: in the editor, links in the preview no longer take the keyboard focus.

= 0.14.1-alpha.1 =
* Fixed: after an update, browsers and CDNs could keep showing the old styles of the Carousel, Gallery and Exhibition Dates blocks for days. The address of each stylesheet now carries the plugin's version.

= 0.14.0-alpha.1 =
* Carousel: "Fill up with the latest" adds the latest items of the same type after the related ones, when there are fewer than the most items.
* A Group holding only headings and carousels is hidden while its carousels have nothing to show.
* Related items can be chosen when editing a template part named after a content type, such as `further-reading-work`.

= 0.13.0-alpha.1 =
* Carousel: "Block spacing", under Styles, Dimensions, sets the space between slides, per block or for all carousels under Styles. Applies on every screen size, and to the built-in slides, which have none by default.
* A Query Loop turned into a carousel keeps the space it had between columns, and a carousel turned into a Galerio List keeps its spacing.

= 0.12.0-alpha.1 =
* Galerio List: "Item spacing", under Styles, Dimensions, sets the space between items, across and down. "Block spacing" there is WordPress's own, for the space above the page links.

= 0.11.1-alpha.1 =
* Galerio List: with the Galerio theme, a list of articles starts at one per row, which its card is made for. Lists whose items per row have been changed keep them.

= 0.11.0-alpha.1 =
* Galerio List: "Items per row" and "Rows" replace "Items per page" and "Rows to show". The list loads exactly the items it shows, on every screen size. Existing lists look the same until one of these is changed.
* Query Loop: "Rows to show" is only offered where it is already used.

= 0.10.0-alpha.1 =
* Carousel: "Leave out the current item", so that a carousel on an exhibition's page can show the others.
* Carousel: with Galerio Core's catalogue on, works can be filtered by availability.
* Carousel: collections alone can be ordered by closing date.
* Carousel: choosing dates for collections alone puts them in date order, as in a Galerio List: past ones by closing date, others by opening date. Another order can still be chosen. Existing carousels keep theirs.
* A carousel turned into a Galerio List keeps these settings.

= 0.9.0-alpha.1 =
* New Galerio List, a Query Loop for any content type, replaces Galerio Works, Profiles, Collections, and current and upcoming collections. Existing lists look the same and have the new list's settings.
* Galerio List: the content type can be changed. The order and card follow it, unless they have been changed.
* Galerio List: the Dates setting is available for any list of collections, and Availability for any list of works.
* Galerio List: WordPress's "Exclude current" setting, so that a list on an exhibition's page can leave that exhibition out. Requires WordPress 7.1.
* Galerio List: "Reset all" no longer turns a list into one that follows the page it is on.
* A carousel turned into a Query Loop becomes a Galerio List.

= 0.8.1-alpha.1 =
* Carousel: the pointer over a card's linked picture no longer pauses autoplay, unless "Pause on hover" is set to anywhere.

= 0.8.0-alpha.1 =
* Carousel: with the Galerio theme, "Slide design" offers the theme's card designs, and new carousels start with the Overlay card. Existing carousels keep their design until another is chosen.
* Carousel: slides drawn by a card are as tall as the tallest card, and are no longer cut off. The height setting is their minimum, and can be empty.
* Carousel: gaps between cards. Tablets show two, and phones one and the edge of the next. Also applies to carousels made from a Query Loop.
* Carousel: arrows can sit above the slides, beside a heading placed before the carousel, and on the caption box of cards that have one.
* Carousel: dots are below the slides when these are cards or come from a Query Loop.
* Carousel: arrows and dots are hidden when every slide is in view.
* Carousel: keyboard focus stays on the arrows when the slide holding them moves out of view.
* Carousel: the editor preview shows the arrows and pause button.

= 0.7.0-alpha.1 =
* Carousel: several content types in one carousel, e.g. articles and collections, sharing one order and number of items.
* Carousel: a filter for each content type, by terms and, for collections, by dates: on now, upcoming, past, or on now and upcoming.
* Carousel: collections alone can be ordered by opening date.
* Carousel: "Show" chooses between the latest items, chosen items and related items. Chosen items can be of several types.
* Carousel: "Slides come from" is gone. To use a Query Loop, transform it into a carousel. Existing carousels keep working.
* Carousel: a carousel filtered by dates becomes a Query Loop with the same dates.
* Gallery: clearer block description.

= 0.6.4-alpha.1 =
* Query Loop: changing a list's design to one of the Galerio theme's card patterns changes the card only. Filters, order, number of items, dates, related items, rows, columns and page numbers stay as they are.

= 0.6.3-alpha.1 =
* Carousel: slides drawn with a card keep the carousel's height when the card uses another template part.

= 0.6.2-alpha.1 =
* Gallery: galleries on profiles show the definitive or featured image of each of the profile's works. They were empty before.

= 0.6.1-alpha.1 =
* Gallery: "This item's images" on a collection, now called "Images and works", adds each work's definitive image, or its featured image. "Images" still shows only the collection's own.
* Gallery: "Images" is no longer offered where it does the same as "This item's images".

= 0.6.0-alpha.1 =
* Gallery: two new layouts. Tiles shows uncropped images in rows of equal height. Mosaic mixes large and small images.

= 0.5.0-alpha.1 =
* Gallery: settings for the space between images (Block spacing) and the images' corner radius, per block or for all galleries under Styles.
* Gallery: full-width images can be cropped to a shape. Added a 9:16 shape.

= 0.4.9-alpha.1 =
* Carousel: corrected the help text for Show the excerpt, as Galerio Core 0.28.0 fills in empty excerpts.

= 0.4.8-alpha.1 =
* Carousel: slides name works by their definitive title, as cards do. Requires Galerio Core 0.27.0.

= 0.4.7-alpha.1 =
* Carousel: in the editor, related items are those of the item being edited, as on the site. With Galerio Review 0.1.2, a held change shows its own.

= 0.4.6-alpha.1 =
* Galerio's Query Loops have WordPress's Items per page setting, so they can show more or fewer than nine items.
* Gallery: "Images come from" no longer offers "Images" twice. Pages offer only lists they can use, and templates name the content type.

= 0.4.5-alpha.1 =
* Gallery: captions, and so the lightbox, include each image's credit and copyright, unless the caption already gives them. Requires Galerio Core 0.23.0.

= 0.4.4-alpha.1 =
* Related items in Query Loops and carousels include drafts in previews, for people who can edit them. Requires Galerio Core 0.16.0.

= 0.4.3-alpha.1 =
* Shorter help text in block settings.

= 0.4.2-alpha.1 =
* Carousel slides use Galerio Core's focal points.

= 0.4.1-alpha.1 =
* Fixed: with the Gutenberg plugin active, Query Loops without related items still showed their headings.

= 0.4.0-alpha.1 =
* Query Loops: a Rows panel limits the number of rows shown, as laid out at each screen size.
* Transforms between Query Loop and Galerio Carousel, in both directions.
* With Galerio Core's catalogue on, the works Query Loop can filter by availability.
* Includes the fixes from 0.3.1 to 0.3.3.

= 0.3.3-alpha.1 =
* Fixed: in the editor, a Query Loop containing a Cover with the featured image redrew endlessly when images mixed dark and light.

= 0.3.2-alpha.1 =
* Exhibition Dates: editor previews no longer send a server request per card.

= 0.3.1-alpha.1 =
* Carousel: "Pause on hover" setting: over links and buttons (default), anywhere or never. Previously the pointer resting on a slide stopped autoplay.
* Carousel: "Link the image to the item" setting.

= 0.3.0-alpha.1 =
* Breaking: removed the Galerio Related Items block. Use a Query Loop's Related items setting. Remaining copies render nothing.
* Query Loops: Related items setting.
* Carousel: its own query can show related items, and any template part can be the slide design.
* New Galerio Query Loops use the theme's card for their type.

= 0.2.0-alpha.1 =
* New blocks: Galerio Gallery, Galerio Exhibition Dates and Galerio Related Items.
* Query Loop variations for works, profiles, collections, and current and upcoming collections.
* Blocks are named "Galerio …" in the inserter.
* In the editor, clicking a gallery image or carousel slide selects the block.

= 0.1.0-alpha.1 =
* Carousel block, replacing the Post Slider and Query Carousel prototypes. Their blocks can be transformed into it while the prototype's plugin is active.
