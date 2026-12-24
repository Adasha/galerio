=== Galerio Review ===
Contributors: adasha
Tags: editorial, review, moderation, approval, gallery
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.5-alpha.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Holds changes to published Galerio items until an editor approves them, and lets editors flag published items for review.

== Description ==

Requires Galerio Core 0.29.0 or later.

= Held changes =

Applies to roles set to "Draft and revise" in Settings → Galerio access: people who can edit published works, profiles, collections or articles, but not publish them. Their changes are held in a copy until approved by someone who can publish and edit others' items.

* Each item has one held change, shared by everyone who can edit it.
* The item's Edit links open the held change. "Submit for Review" sends it.
* Approval writes only what was changed. Links and terms added to the published item in the meantime are kept.
* The reviewer is warned when someone else has changed the same part.
* Not covered: address, author, date, order, template and media file details.

= The Review screen =

Lists submitted new items and changes to published ones. New items are standard WordPress pending posts and can also be published from the editor. Reviewers can send back parts of a change and publish the rest. The menu item is hidden when no role needs review and nothing is waiting or flagged.

= Previews =

A held change can be previewed on the item's own page, from the editor (which saves first) or the Review screen, by people who can work on it. Other pages show the published version.

= Emails =

Authors are emailed, in their own language, when:

* their item or change is approved, in full or in part
* it is sent back, with the reviewer's note
* their published item is flagged, if the reviewer chooses to tell them

An optional address in Settings → Galerio is emailed about submissions. The `galerio_review_email` filter changes or stops any email.

= Flags =

Reviewers can flag a published item, with a note, without unpublishing it. It stays on the Review screen until marked as checked. The author sees the flag unless the reviewer chooses otherwise; visitors never do. Approving a change can also clear the flag.

The flag page shows what changed since the item was last checked, or first flagged, including Galerio's fields. Reviewers can restore any part they can edit. Reviewers' own changes, and those they approve, count as checked. Changes to address, author, date, order and template are not shown.

= Automatic flags =

Optional, in Settings → Galerio. Flags an item when someone who can publish only their own items (the "Publish" access level) publishes or changes one. Only reviewers see these flags, unless one adds a note for the author.

Galerio is in alpha. Breaking changes are possible.

== Changelog ==

= 0.1.5-alpha.1 =
* Requires Galerio Core 0.29.0, which no longer supports Pods.

= 0.1.4-alpha.1 =
* Fixed: the preview of a held change showed the old excerpt when the change edited the field it's made from. Requires Galerio Core 0.28.1.

= 0.1.3-alpha.1 =
* An excerpt that Galerio Core 0.28.0 made from a field isn't shown as a change, as it follows the field by itself.

= 0.1.2-alpha.1 =
* Fixed: in a held change to an item with no featured image, the sidebar said its featured image was used.
* Automatic flags include changes by a collection's curators, who can edit it from Galerio Core 0.24.0.
* In the editor of a held change, Galerio's Gallery and Carousel show the change's saved images and linked items, not the published ones. The carousel needs Galerio Blocks 0.4.7.

= 0.1.1-alpha.1 =
* Previews of held changes show linked items that are not published, marked, to people who can edit them. Requires Galerio Core 0.16.0.

= 0.1.0-alpha.1 =
* Changes to published items by people who cannot publish are held for approval. Based on capabilities, so it works with PublishPress Capabilities.
* Held changes open in the editor with the item's fields, terms, images and page style. Admin lists show their status.
* Review screen: compare changes with the published version, then approve them or send back all or part with a note.
* Flags for published items, set by hand or automatically.
* A flagged item's page shows changes since the last check and can restore them.
* Previews of held changes on the item's own page.
* Emails about approved, returned and flagged items, and about submissions.
