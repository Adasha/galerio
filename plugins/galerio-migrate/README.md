# Galerio Migrate

One-off WP-CLI migration of galerio.net and swansea.art from their old Pods models to Galerio's content model. Not part of the Galerio package: delete it once a site has been migrated.

Requires Pods and Galerio Core 0.3.0 or later, both active.

## Usage

1. Back up the database:

   ```sh
   wp db export before-migration.sql
   ```

2. Preview, then migrate. The migration can be repeated; a second run should find nothing to change.

   ```sh
   wp galerio migrate content-model --site=galerio-net --dry-run
   wp galerio migrate content-model --site=galerio-net --yes
   ```

3. Remove templates, template parts and global styles saved in the Site Editor, so that the new theme's files are used. Navigation blocks keep their menus.

   ```sh
   wp galerio migrate theme-reset --dry-run
   wp galerio migrate theme-reset --yes
   ```

## Migration steps

1. Import the Galerio Pods package (`package/galerio.json` in the zip) alongside the old fields.
2. Copy old field values to their new names, keeping the order of relationships and images. The map is in `includes/class-map.php`.
3. Merge a profile's ten link fields into `links`, and a work's or collection's website name, URL and dead-link flag into `website`.
4. Rebuild `members` and `member_of` from `collective_members`.
5. Move terms to their new taxonomies (Profile groups → Groups, Styles and Genres → Labels, Forms → Mediums), then apply the [site configuration](#site-configuration).
6. Remove old fields and their values, old taxonomies, Pods Templates and settings that are not in the package.
7. Rebuild Pods' relationship table from the lists the site shows. Where only one side of a two-way relationship lists the other, the link is added to both.
8. Compare the site's Pods configuration with the package, in a new process.

Also:

- Existing values in new fields are never overwritten. Conflicts are reported.
- Collections whose images were hidden by `managed_media` are listed, because the images become visible.
- Fields that are in neither the package nor `retire` are kept, with their group.
- Pods blocks become Field, Gallery, Exhibition Dates and Post Terms blocks.

## Site configuration

`sites/<site>.php` returns an array. All keys are optional.

| Key | Effect |
| --- | --- |
| `post_types` | Move an old post type's items to a Galerio type, keeping IDs, fields and menu items. Blocks that query the old type are updated. |
| `taxonomies` | Move old taxonomies into Galerio's, keeping term IDs. |
| `drop_taxonomies` | Delete old taxonomies. |
| `fields` | Rename further fields. |
| `profile_links` | Further link fields to merge into `links`. |
| `retire` | Old fields to remove. Their values are listed first. |
| `creators` | Set the creator of works whose old lists disagree. |
| `settings` | Set Galerio settings. |
| `rename` | Rename or merge terms. |
| `labels` | Terms to move to Labels. |
| `medium_tree` | The Medium hierarchy. Missing terms are created. A form can be under two disciplines. |
| `forms` | The parent medium of each old Form. |
| `categorisation` | Map `work_categorisation` values to Labels. |
| `infer_medium` | Patterns that assign mediums from the free-text medium. |
| `page_templates` | Map old page templates to Galerio's. |
| `type_templates` | The same, by content type. Takes precedence over `page_templates`. |
| `presents` | Old templates whose items get the "Site presents…" line. |
| `page_css` | Meta key of per-item custom CSS to move to Page style. |
| `css_replace`, `css_append` | Replace text in an item's moved CSS, or add to it. |
| `drafts` | Pages to set to draft. |
| `menu_archives` | Menu items to link to a content type's archive. |
| `navigation` | Classic menu to convert to the block menu. |
| `aliases` | Names and addresses for content types. |

## Local testing

### swansea.art

```sh
npm run env:swansea:start
npm run swansea:load -- <dump.sql> https://swansea.art
```

Loads a database dump from `data/` into a local copy (port 8891) that uses this repository's plugins and themes. Images are served from the live site. Deactivate Ignition before viewing pages, because Eclecticon's framework overrides archive templates.

### galerio.net

```sh
npm run env:trial:start
npm run trial:import -- wp/<export>.xml pods/live/<package>.json
```

Builds the trial site (port 8890) from a WordPress export and Pods package, keeping post IDs. Paths are relative to `data/`. Run the migration commands with `npx wp-env --config=.wp-env.trial.json run cli wp …`.
