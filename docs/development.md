# Development

## Requirements

- [Docker](https://docs.docker.com/get-docker/)
- Node.js 24 (`nvm use` reads `.nvmrc`)
- Composer (optional): `npm run composer` uses Docker if it is not installed

The development and test sites run on Pods, so that both ways of storing data stay tested. Deactivate Pods there to use native data, as a new site does.

See the [quick start](../README.md#quick-start) to create the development site. The theme and plugins are mounted into it, so PHP, template and `theme.json` edits apply immediately. Block and other compiled JavaScript needs `npm run build`.

If the theme or plugins disappear from the site after switching branches, run `npm run env:stop && npm run env:start`. Git can replace a mounted folder, leaving Docker attached to the old one.

## Commands

| Command | Effect |
| --- | --- |
| `npm run env:start`, `env:stop` | Start or stop the development site (port 8888). |
| `npm run env:reset` | Reset the development database and seed it again. |
| `npm run seed` | Import the Pods package and create demo content. Can be repeated; `-- --reset` recreates the demo content. |
| `npm run wp -- <command>` | Run WP-CLI in the development site. |
| `npm run build` | Compile the scripts of `galerio-blocks`, `galerio-media` and `galerio-core`. |
| `npm run start` | Recompile the blocks on change. |
| `npm run lint` | Run ESLint, Stylelint and PHPCS. |
| `npm run lint:php:fix` | Apply PHPCS automatic fixes. |
| `npm run docs:fields` | Regenerate the [field reference](field-reference.md). Requires the test site. |
| `npm run i18n:pot` | Regenerate the `.pot` files. |
| `npm run package` | Build the [release zips](#packaging). |

## Tests

Tests run in a separate site (port 8889):

```sh
npm run env:test:start
npm run seed:test
```

| Command | Effect |
| --- | --- |
| `npm run test:php` | Run PHPUnit. Options go after `--`, e.g. `-- --filter Test_Registry`. Uses separate `wptests_` tables. |
| `npm run test:php:parts` | Run the whole PHPUnit suite in parallel. |
| `npm run test:e2e` | Run the Playwright tests. |
| `npm run check:plugins` | Run Plugin Check. |

## Repository layout

| Path | Contents |
| --- | --- |
| `plugins/galerio-*` | Plugins. `galerio-migrate` is a [one-off migration](../plugins/galerio-migrate/README.md) from older Pods models. |
| `themes/galerio` | Block theme. |
| `themes/galerio-child-starter` | [Starter child theme](../themes/galerio-child-starter/README.md). |
| `themes/galerio-net`, `themes/swansea-art` | Child themes for galerio.net and swansea.art. |
| `data/pods/galerio.json` | [Pods package](pods.md#the-pods-package). |
| `tools/` | Development scripts. `tools/mu-plugins` is mounted into the wp-env sites only. |
| `tests/phpunit`, `tests/e2e` | PHPUnit and Playwright tests. |

## Packaging

`npm run package` compiles the scripts and builds a zip of each theme and plugin in `dist/` (not committed). It stops if a checked version number differs or a required file, such as a `.pot` file, is missing.

Before a release:

1. Update the version of each changed package:

   | Package | Locations |
   | --- | --- |
   | Plugins | Plugin header, `GALERIO_…_VERSION` constant, `Stable tag` in `readme.txt` |
   | `galerio` theme | `style.css`, `readme.txt` |
   | Child themes | `style.css` |

   Versions are semantic, with pre-release suffixes (`3.0.0-alpha.1`).
2. Add the changes to the changelog in each package's `readme.txt`.
3. Run `npm run i18n:pot`.
