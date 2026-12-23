# Field reference

Every Galerio field, by content type. Keys work in `galerio_get_field()`, [block bindings](fields.md#block-bindings) and the [Field block](fields.md#field-block). `wp galerio fields list` prints the same list.

Generated from the field registry by `npm run docs:fields`. Do not edit the tables.

<!-- field-reference:start -->

## Works

| Key | Label | Type | Notes |
| --- | --- | --- | --- |
| `work.definitive_title` | Definitive title | Text |  |
| `work.creator` | Creator | Relationship to profiles |  |
| `work.year` | Year | Year |  |
| `work.year_to` | Year to | Year |  |
| `work.date_text` | Date in words | Text |  |
| `work.medium` | Medium | Text |  |
| `work.dimensions` | Dimensions | Text |  |
| `work.duration` | Duration | Text |  |
| `work.definitive_image` | Definitive image | Image |  |
| `work.image_credit` | Main image’s credit | Text | Read-only: worked out from other fields. |
| `work.images` | Images | Image (list) |  |
| `work.description` | Description | Formatted text |  |
| `work.website` | Website | Link |  |
| `work.collections` | Collections | Relationship to collections (list) |  |
| `work.articles` | Articles | Relationship to articles (list) |  |
| `work.related_works` | Related works | Relationship to works (list) |  |
| `work.location` | Location | Text | Reads as empty while `work.location_private` is on. |
| `work.location_private` | Keep location private | On/off | Private: not shown on the site, in REST or in block bindings. |
| `work.owner` | Current owner | Text | Private: not shown on the site, in REST or in block bindings. |
| `work.valuation` | Valuation | Number | Private: not shown on the site, in REST or in block bindings. |
| `work.valuation_date` | Valuation date | Date | Private: not shown on the site, in REST or in block bindings. |
| `work.valued_by` | Valued by | Text | Private: not shown on the site, in REST or in block bindings. |
| `work.valuation_notes` | Valuation notes | Plain text, several lines | Private: not shown on the site, in REST or in block bindings. |
| `work.availability` | Availability | Choice | One of: available, reserved, sold, on_loan, not_for_sale. Catalogue: empty while the catalogue is off. |
| `work.price` | Price | Number | Catalogue: empty while the catalogue is off. |
| `work.currency` | Currency | Choice | One of: GBP, EUR, USD, CAD, AUD, NZD, CHF, SEK, NOK, DKK, PLN, JPY, CNY, HKD, INR, ZAR. Catalogue: empty while the catalogue is off. |
| `work.price_on_application` | Price on application | On/off | Catalogue: empty while the catalogue is off. |
| `work.edition_size` | Edition size | Number | Catalogue: empty while the catalogue is off. |
| `work.editions_available` | Editions available | Number | Catalogue: empty while the catalogue is off. |
| `work.framed` | Framed | On/off | Catalogue: empty while the catalogue is off. |
| `work.inventory_number` | Inventory number | Text | Catalogue: empty while the catalogue is off. |
| `work.available_from` | Available from | Link | Catalogue: empty while the catalogue is off. |
| `work.date_label` | Date as shown | Text | Read-only: worked out from other fields. |
| `work.price_label` | Price as shown | Text | Read-only: worked out from other fields. Catalogue: empty while the catalogue is off. |

## Profiles

| Key | Label | Type | Notes |
| --- | --- | --- | --- |
| `profile.portrait` | Portrait | Image | Empty in REST while `profile.show_portrait` is off, except to people who can edit the item. |
| `profile.show_portrait` | Show portrait | On/off |  |
| `profile.nationality` | Nationality | Text | Empty in REST while `profile.show_nationality` is off, except to people who can edit the item. |
| `profile.show_nationality` | Show nationality | On/off |  |
| `profile.year_of_birth` | Year of birth or formation | Year | Empty in REST while `profile.show_lifespan` is off, except to people who can edit the item. |
| `profile.year_of_death` | Year of death or disbanding | Year | Empty in REST while `profile.show_lifespan` is off, except to people who can edit the item. |
| `profile.show_lifespan` | Show lifespan | On/off |  |
| `profile.lifespan_label` | Lifespan as shown | Text | Read-only: worked out from other fields. |
| `profile.is_collective` | Is a collective | On/off |  |
| `profile.members` | Members | Relationship to profiles (list) |  |
| `profile.member_of` | Member of | Relationship to profiles (list) |  |
| `profile.bio` | Biography | Formatted text |  |
| `profile.notes` | Notes | Formatted text |  |
| `profile.accolades` | Accolades | Plain text, several lines (list) |  |
| `profile.works` | Works | Relationship to works (list) |  |
| `profile.collections` | Collections | Relationship to collections (list) |  |
| `profile.curated_collections` | Curated collections | Relationship to collections (list) |  |
| `profile.article_mentions` | Mentioned in articles | Relationship to articles (list) |  |
| `profile.related_profiles` | Related profiles | Relationship to profiles (list) |  |
| `profile.authored_articles` | Authored articles | Relationship to articles (list) |  |
| `profile.links` | Links | Link (list) | Empty in REST while `profile.show_links` is off, except to people who can edit the item. |
| `profile.show_links` | Show links | On/off |  |
| `profile.represented_by` | Represented by | Link | Catalogue: empty while the catalogue is off. |

## Collections

| Key | Label | Type | Notes |
| --- | --- | --- | --- |
| `collection.standfirst` | Standfirst | Text |  |
| `collection.location` | Location | Text |  |
| `collection.start_date` | Start date | Date |  |
| `collection.end_date` | End date | Date |  |
| `collection.website` | Website | Link |  |
| `collection.description` | Description | Formatted text |  |
| `collection.images` | Images | Image (list) |  |
| `collection.shuffle_images` | Shuffle images | On/off |  |
| `collection.embeds` | Embeds | Embed URL (list) |  |
| `collection.notes` | Notes | Formatted text |  |
| `collection.profiles` | Profiles | Relationship to profiles (list) |  |
| `collection.curators` | Curators | Relationship to profiles (list) |  |
| `collection.other_contributors` | Other contributors | Text (list) |  |
| `collection.works` | Works | Relationship to works (list) |  |
| `collection.articles` | Articles | Relationship to articles (list) |  |
| `collection.related_collections` | Related collections | Relationship to collections (list) |  |

## Articles

| Key | Label | Type | Notes |
| --- | --- | --- | --- |
| `article.standfirst` | Standfirst | Text |  |
| `article.authors` | Authors | Relationship to profiles (list) |  |
| `article.profiles` | Profiles | Relationship to profiles (list) |  |
| `article.works` | Works | Relationship to works (list) |  |
| `article.collections` | Collections | Relationship to collections (list) |  |
| `article.related_articles` | Related articles | Relationship to articles (list) |  |

## Media

| Key | Label | Type | Notes |
| --- | --- | --- | --- |
| `attachment.year` | Year | Year |  |
| `attachment.credit` | Credit | Text |  |
| `attachment.copyright` | Copyright | Text |  |

<!-- field-reference:end -->
