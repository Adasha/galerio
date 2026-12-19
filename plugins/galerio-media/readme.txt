=== Galerio Media ===
Contributors: adasha
Tags: media library, folders, filebird, uploads, gallery
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.1-alpha.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Media Library folders, shared and per person, with a FileBird import, and uploads kept private to the people who made them.

== Description ==

= Folders =

Media files can be organised in nested folders:

* **Shared folders** are visible to everyone who can upload. Administrators and the roles chosen in Settings → Media (default: editors) manage them.
* **Personal folders** are visible only to their owner. Enable them in Settings → Media.

A file can be in one shared folder and one personal folder per person. Folders do not change where files are stored, unless folder directories are on.

The folder tree appears in the Media Library and the media picker:

* Select a folder to show its files.
* Drag files onto a folder to file them.
* Files uploaded while a folder is open are added to it.
* "New" adds a top-level folder; "New folder inside" adds a subfolder.
* Drag a folder onto another to move it, or onto the "Folders" or "My folders" heading to move it to the top level.

The list view also has a Folders column, and each file's details have a folder menu.

= Folder directories =

Optional, in Settings → Media. Files uploaded into a shared folder are saved in a directory matching its path, such as `uploads/collections/visions/`, instead of by year and month. Personal folders are excluded, to keep people's names out of file addresses. Applies to new uploads only: renaming or moving a folder does not move its files.

= Importing from FileBird =

`wp galerio media import-filebird` copies FileBird's shared and personal folders, with their files. `--dry-run` lists what would be imported. FileBird's data is not changed, and the import can be repeated.

= Private uploads =

The roles chosen in Settings → Media see only their own uploads in the Media Library, media picker and block editor. Default: roles that can upload but cannot edit others' posts. Administrators, and people who also have an unrestricted role, see all files. Clear the list to disable this. File addresses remain public.

= Attachment pages =

Settings → Media includes WordPress's option to give each file its own page. When off, those links go to the file.

Galerio is in alpha. Breaking changes are possible.

== Changelog ==

= 0.2.1-alpha.1 =
* Shorter help text in Settings → Media.

= 0.2.0-alpha.1 =
* Folder tree in the Media Library's list view.
* "New folder inside" adds a subfolder. "New" always adds a top-level folder.
* Folders can be moved by dragging.
* Settings → Media selects the roles that manage shared folders and the roles that see only their own uploads. Defaults match the previous behaviour.
* Personal folders are listed first, with amber icons.
* The folder tree stays in view in the grid, and list rows are shorter.

= 0.1.0-alpha.1 =
* Shared and personal Media Library folders.
* `wp galerio media import-filebird`.
* Private uploads.
* Folder directories for new uploads into shared folders.
* Settings → Media options for personal folders, folder directories, private uploads and attachment pages.
