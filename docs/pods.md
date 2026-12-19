# Pods

New sites do not need Pods: `galerio-core` defines the content types and fields itself ("native data"). This page is for sites set up on Pods before Galerio Core 0.14.0, and for the development site.

Galerio Core decides once, the first time it runs, and stores the answer in the `galerio_native_data` option:

| Option | Meaning |
| --- | --- |
| `1` | Native data. The default. |
| `0` | Pods. Set on sites whose database already has Galerio's types defined in Pods, and after a rollback. |

Updating Galerio Core does not move a site from Pods. Both store values in the same place, so moving converts no content.

## The Pods package

[`data/pods/galerio.json`](../data/pods/galerio.json) defines the content types and fields on sites using Pods. `wp galerio pods import` stops on a site using native data.

| Command | Effect |
| --- | --- |
| `wp galerio pods import <file>` | Import the package and repair its two-way relationships. |
| `wp galerio pods diff <file>` | List differences between the site and the package. `--exit-code` exits with status 1 if there are any. |
| `wp galerio pods export [<file>]` | Export the site's configuration. `--raw` gives Pods' own export. |
| `wp galerio pods repair-relationships <file>` | Repair relationships after an import through the Pods admin. |

### Importing

- Use `wp galerio pods import`, not the Pods admin. Packages refer to relationship fields by numeric ID, which Pods does not remap, so its own import links two-way relationships to the wrong fields.
- Settings removed from the package stay on sites that already have them. `diff` lists them as "site only".

### Exporting

To copy changes made in the Pods admin of the development site to the repository:

```sh
npm run wp -- galerio pods diff wp-content/galerio-data/pods/galerio.json
npm run wp -- galerio pods export wp-content/galerio-data/pods/galerio.json
git diff data/pods/galerio.json
```

Exports have a fixed order and numbering, and omit site-specific values, so `git diff` shows only configuration changes.

## Moving to native data

| Command | Effect |
| --- | --- |
| `wp galerio native status` | Show whether the site uses Pods or native data. |
| `wp galerio native switch` | Check the site, turn on native data and deactivate Pods. Stops if a check fails, unless `--force` is given. |
| `wp galerio native rollback` | Return to Pods, keeping changes made on native data. |

`switch` and `rollback` accept `--dry-run`.

1. Back up the database: `wp db export`.
2. Run `wp galerio native switch --dry-run` and resolve any problems.
3. Run `wp galerio native switch`.
4. Clear any page cache.

To keep rollback possible, leave Pods installed but inactive, and do not reset its data.
