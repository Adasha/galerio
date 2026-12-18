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

Someone who can edit published works, profiles, collections or articles but not publish them, such as a student, no longer changes the published item directly. Their changes are kept in a held copy until someone who can publish and edit others' items approves them. Each item has one held change, shared by everyone who can change it.

Approving writes only what was changed. Links and terms added to the published item meanwhile are kept, and the reviewer is warned when someone else has changed the same thing. The item's address, author, date, order and template, and details of media files, aren't covered.

Who this applies to follows from Settings → Galerio access: roles set to "Draft and revise".

= Flags =

People who approve changes can also flag an item that's already published, with a note, without taking it off the site.

Needs Galerio Core, on a site that no longer stores Galerio's data with Pods.

Galerio is in alpha. Expect breaking changes.

== Changelog ==

= 0.1.0-alpha.1 =
* Held changes and flags: storage and permissions. There are no screens for them yet, so this isn't ready for use.
