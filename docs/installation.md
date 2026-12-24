# Installation

Requires WordPress 6.6 and PHP 7.4 or later. No third-party plugin is required.

1. Build the zips from a clone of this repository. They are written to `dist/`.

   ```sh
   npm install
   npm run package
   ```

2. Install and activate `galerio-core`. It adds the content types and fields.
3. Install and activate `galerio-blocks`. The `galerio` theme requires it. With another theme it is optional.
4. Install and activate the `galerio` theme, or a child theme with `galerio` installed as its parent.
5. Optional: install `galerio-media` and `galerio-review`.

Galerio Core 0.29.0 no longer supports the Pods plugin. On a site that still uses it, first run `wp galerio native switch` with Galerio Core 0.28.1, then update. Leave Pods inactive afterwards.

## Settings

| Screen | Contents |
| --- | --- |
| Settings → Galerio content types | [Names and addresses](content-types.md#names-and-addresses) of content types and taxonomies. |
| Settings → Galerio access | [Permissions](content-types.md#permissions) by role and content type. |
