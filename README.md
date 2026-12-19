# Galerio

A WordPress theme and plugins for galleries, artists and publishers. Galerio adds content types for creators, works, collections and articles, with blocks and templates to present them.

Status: alpha. Breaking changes are possible.

- Demo and test site: <https://galerio.net>
- Production site: <https://swansea.art>

## Packages

| Package | Purpose |
| --- | --- |
| [`galerio-core`](plugins/galerio-core) | Content types, fields, settings and WP-CLI commands. Required. |
| [`galerio-blocks`](plugins/galerio-blocks) | Carousel, Gallery and Exhibition Dates blocks, and Query Loop variations. |
| [`galerio-media`](plugins/galerio-media) | Media Library folders and private uploads. |
| [`galerio-review`](plugins/galerio-review) | Approval of changes to published items. Not available on sites still [using Pods](docs/pods.md). |
| [`galerio`](themes/galerio) | Block theme. Requires `galerio-core` and `galerio-blocks`. |
| [`galerio-child-starter`](themes/galerio-child-starter) | Starter child theme. |

Requires WordPress 6.6 and PHP 7.4 or later.

## Quick start

Requires [Docker](https://docs.docker.com/get-docker/) and Node.js 24.

```sh
npm install
npm run build
npm run env:start   # http://localhost:8888 (admin / password)
npm run seed        # content types and demo content
```

To install Galerio on an existing site, see [Installation](docs/installation.md).

## Documentation

- [Installation](docs/installation.md)
- [Content types](docs/content-types.md): permissions, names and addresses, terms
- [Fields](docs/fields.md): PHP, REST, block bindings and the Field block
- [Field reference](docs/field-reference.md)
- [Theme](docs/theme.md): templates, patterns and style variations
- [Pods](docs/pods.md): older sites that use Pods, and moving them to native data
- [Development](docs/development.md): commands, repository layout and packaging

## Licence

GPL-2.0-or-later.
