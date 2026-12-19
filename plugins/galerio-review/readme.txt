=== Galerio Review ===
Contributors: adasha
Tags: editorial, review, moderation, approval, gallery
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0-alpha.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Holds changes to published Galerio items until an editor approves them, and lets editors flag published items for review.

== Description ==

= Held changes =

Someone who can edit published works, profiles, collections or articles but not publish them, such as a student, no longer changes the published item directly. Their changes are kept in a held copy until someone who can publish and edit others' items approves them. Each item has one held change, shared by everyone who can change it. It opens in the editor from the item's own Edit links, and is sent with Submit for Review.

Approving writes only what was changed. Links and terms added to the published item meanwhile are kept, and the reviewer is warned when someone else has changed the same thing. The item's address, author, date, order and template, and details of media files, aren't covered.

Who this applies to follows from Settings → Galerio access: roles set to "Draft and revise".

= The Review screen =

New items that were submitted and changes to published ones wait in one list. New items stay WordPress's own pending posts, so they can still be published from the editor. A reviewer can also send back only some parts of a change: approving publishes the rest, and the author keeps working on what was sent back. The menu item is left out on sites where no role needs review and nothing is waiting or flagged.

= Previews =

Held changes can be previewed on the item's own page, as it will look once they're approved: from the editor, which saves them first, and from the Review screen. Only people who can work on the change can open its preview. The rest of the site, such as other items' pages and lists, shows what's published.

= Emails =

People are emailed when their new item or changes are approved, in full or in part, or sent back, with the reviewer's note, in their own language. They're also emailed when a published item of theirs is flagged, if the reviewer chose to tell them. An address in Settings → Galerio can also be told when something is submitted; it's empty to begin with. Developers can change or stop any of these with the `galerio_review_email` filter.

= Flags =

People who approve changes can also flag an item that's already published, with a note, without taking it off the site. The flag is listed on the Review screen until someone marks the item as checked. Its author sees the flag and note in their list and the editor, unless the reviewer chooses otherwise; visitors never do. Approving a change can clear the flag too.

An item's flag page shows what changed since the item was last checked, or since it was first flagged if nobody has checked it, with Galerio's fields included. Any of those parts can be put back, as far as the reviewer could edit them, and links are put back on both items. Marking the item as checked keeps its new version to compare with next time. What reviewers change themselves, and changes they approve, count as checked. Changes to an item's address, author, date, order and template aren't shown.

= Automatic flags =

For sites that check things after they're published. With "Flag automatically" on, in Settings → Galerio, an item is flagged whenever someone who can publish but not edit others' items publishes or changes their own: roles set to "Publish" in Settings → Galerio access. Off by default. Only reviewers see these flags, unless one of them adds a note for the author, which is kept beside the reason for the flag.

Needs Galerio Core, on a site that no longer stores Galerio's data with Pods.

Galerio is in alpha. Expect breaking changes.

== Changelog ==

= 0.1.0-alpha.1 =
* Changes to published items are held until someone approves them, for people who can edit published items but not publish. This goes by the permissions people hold, so it also works beside PublishPress Capabilities.
* Held changes open in the editor, with the item's fields, terms, images and page style. An item's usual Edit links lead to its change for people whose changes are held, and the admin's lists say how a change stands.
* A Review screen lists new items and changes waiting for approval, for everyone who can publish and edit others' items. Each can be approved, or sent back with a note that its author sees in the editor. Changes are shown beside what's published, with a warning when someone else has changed the same thing.
* Published items can be flagged from the admin's lists, and flags are listed on the Review screen.
* An optional setting flags items automatically when people who publish only their own publish or change them.
* A flagged item's page shows what changed since it was last checked, and can put it back, Galerio's fields included.
* Parts of a change can be sent back while the rest is approved.
* Held changes can be previewed on the item's own page.
* People are emailed when their work is approved, sent back or flagged, and an address can be told of submissions.
