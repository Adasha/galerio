# Installation

Requires WordPress 6.6 and PHP 7.4 or later. The content types are defined through the [Pods](https://wordpress.org/plugins/pods/) plugin until a site is [moved to native data](pods.md#moving-to-native-data).

1. Build the zips from a clone of this repository. They are written to `dist/`.

   ```sh
   npm install
   npm run package
   ```

2. Install and activate Pods, then `galerio-core`.
3. Import the content types, as an administrator:

   ```sh
   wp galerio pods import wp-content/plugins/galerio-core/package/galerio.json
   ```

4. Install and activate the `galerio` theme, or a child theme with `galerio` installed as its parent.
5. Optional: install `galerio-blocks`, `galerio-media` and `galerio-review`. `galerio-review` requires native data.

## Settings

| Screen | Contents |
| --- | --- |
| Settings → Galerio content types | [Names and addresses](content-types.md#names-and-addresses) of content types and taxonomies. |
| Settings → Galerio access | [Permissions](content-types.md#permissions) by role and content type. |
