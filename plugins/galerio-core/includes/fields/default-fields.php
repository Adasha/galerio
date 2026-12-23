<?php
/**
 * Galerio's own field definitions.
 *
 * Keys are the names templates and blocks use, and each field's name is also
 * its name in the Pods package (data/pods/galerio.json). New fields must be
 * added to both, and renaming one needs a migration for existing sites' data.
 *
 * Fields are listed in the order the editor shows them. A field's `group` is
 * its box in the editor, and fields without one aren't edited there. Fields
 * next to each other with the same `unit` stay together in the editor's layout,
 * such as a field and the switch that shows it. Some units have a heading, in
 * Registry::units(). `roles`
 * limits who sees and edits it in the editor; administrators always can.
 * `private_if` names the switch that keeps a field private, and `shown_by` the
 * switch without which REST gives it as empty. `show_if` and
 * `reveal` keep a field out of the way until it's wanted, unless it has a value.
 * `offer_if` limits which items a relationship offers.
 *
 * @package Galerio\Core
 */

defined( 'ABSPATH' ) || exit;

return array(
	// Works.
	'work.definitive_title'          => array(
		'description' => __( 'The definitive name, if there is one. Leave empty to use the title above.', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Definitive title', 'galerio-core' ),
	),
	'work.creator'                   => array(
		/* translators: Keep {Profiles} as it is: it becomes this site's name for profiles. */
		'description' => __( 'Who made it. If they aren\'t listed, add them under {Profiles} first.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'relation',
		'target'      => 'profile',
		'inverse'     => 'profile.works',
		'label'       => __( 'Creator', 'galerio-core' ),
	),
	'work.year'                      => array(
		'unit'        => 'date',
		'description' => __( 'Year completed, or first year of a range. For BCE, write e.g. 664 BCE.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'year',
		'label'       => __( 'Year', 'galerio-core' ),
	),
	'work.year_to'                   => array(
		'unit'        => 'date',
		'description' => __( 'Last year of a range or uncertain date. Leave empty for a single year.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'year',
		'reveal'      => __( 'Add a range or a date in words', 'galerio-core' ),
		'label'       => __( 'Year to', 'galerio-core' ),
	),
	'work.date_text'                 => array(
		'unit'        => 'date',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Replaces the displayed date, e.g. "mid-19th century" or "600–800 CE". Without a Year, also used to sort by year.', 'galerio-core' ),
		'group'       => 'details',
		'reveal'      => __( 'Add a range or a date in words', 'galerio-core' ),
		'label'       => __( 'Date in words', 'galerio-core' ),
	),
	'work.medium'                    => array(
		'description' => __( 'What it is made of, in words, e.g. "Oil on canvas".', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Medium', 'galerio-core' ),
	),
	'work.dimensions'                => array(
		'description' => __( 'The actual size, if physical.', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Dimensions', 'galerio-core' ),
	),
	'work.duration'                  => array(
		'description' => __( 'How long it lasts, if relevant.', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Duration', 'galerio-core' ),
	),
	'work.definitive_image'          => array(
		'description' => __( 'The single true representation. The featured image falls back to it when empty.', 'galerio-core' ),
		'group'       => 'images',
		'type'        => 'image',
		'label'       => __( 'Definitive image', 'galerio-core' ),
	),
	'work.image_credit'              => array(
		'value_callback' => array( \Galerio\Core\Media\Image_Credit::class, 'for_work' ),
		'label'          => __( 'Main image’s credit', 'galerio-core' ),
	),
	'work.images'                    => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Additional images of the {work}.', 'galerio-core' ),
		'group'       => 'images',
		'type'        => 'image',
		'multiple'    => true,
		'label'       => __( 'Images', 'galerio-core' ),
	),
	'work.description'               => array(
		'description' => __( 'A description for templates to place, apart from the main text.', 'galerio-core' ),
		'group'       => 'description',
		'type'        => 'html',
		'label'       => __( 'Description', 'galerio-core' ),
	),
	'work.website'                   => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'An external website with more about the {work}.', 'galerio-core' ),
		'group'       => 'description',
		'type'        => 'link',
		'label'       => __( 'Website', 'galerio-core' ),
	),
	'work.collections'               => array(
		/* translators: Keep {Collections} and {work} as they are: they become this site's names for collections and works. */
		'description' => __( '{Collections} that have featured this {work}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'collection',
		'inverse'     => 'collection.works',
		'multiple'    => true,
		'label'       => '{Collections}',
	),
	'work.articles'                  => array(
		'group'    => 'relationships',
		'type'     => 'relation',
		'target'   => 'article',
		'inverse'  => 'article.works',
		'multiple' => true,
		'label'    => '{Articles}',
	),
	'work.related_works'             => array(
		/* translators: Keep {works} as it is: it becomes this site's name for works. */
		'description' => __( 'Other {works} that may be related to this one.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'work',
		'inverse'     => 'work.related_works',
		'multiple'    => true,
		/* translators: Keep {works} as it is: it becomes this site's name for works. */
		'label'       => __( 'Related {works}', 'galerio-core' ),
	),
	'work.location'                  => array(
		'unit'        => 'location',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Current location. Shown on the {work}’s page unless kept private.', 'galerio-core' ),
		'group'       => 'cataloging',
		'private_if'  => 'location_private',
		'label'       => __( 'Location', 'galerio-core' ),
	),
	'work.location_private'          => array(
		'unit'        => 'location',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Leaves the location off the site. People who can edit the {work} still see it here.', 'galerio-core' ),
		'group'       => 'cataloging',
		'type'        => 'boolean',
		'public'      => false,
		'label'       => __( 'Keep location private', 'galerio-core' ),
	),
	'work.owner'                     => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Who owns the {work} now. Not shown on the site.', 'galerio-core' ),
		'group'       => 'cataloging',
		'public'      => false,
		'label'       => __( 'Current owner', 'galerio-core' ),
	),
	'work.valuation'                 => array(
		'unit'        => 'valuation',
		'description' => __( 'In the site\'s currency. Seen by editors and administrators only.', 'galerio-core' ),
		'group'       => 'cataloging',
		'roles'       => array( 'administrator', 'editor' ),
		'type'        => 'number',
		'public'      => false,
		'label'       => __( 'Valuation', 'galerio-core' ),
	),
	'work.valuation_date'            => array(
		'unit'        => 'valuation',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'When the {work} was valued.', 'galerio-core' ),
		'group'       => 'cataloging',
		'roles'       => array( 'administrator', 'editor' ),
		'type'        => 'date',
		'public'      => false,
		'label'       => __( 'Valuation date', 'galerio-core' ),
	),
	'work.valued_by'                 => array(
		'unit'        => 'valuation',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Who valued the {work}.', 'galerio-core' ),
		'group'       => 'cataloging',
		'roles'       => array( 'administrator', 'editor' ),
		'public'      => false,
		'label'       => __( 'Valued by', 'galerio-core' ),
	),
	'work.valuation_notes'           => array(
		'unit'        => 'valuation',
		'description' => __( 'Anything else about the valuation, such as its purpose or the documents behind it.', 'galerio-core' ),
		'group'       => 'cataloging',
		'roles'       => array( 'administrator', 'editor' ),
		'type'        => 'textarea',
		'public'      => false,
		'label'       => __( 'Valuation notes', 'galerio-core' ),
	),
	'work.availability'              => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Leave empty to show nothing. Price fields appear for Available and Reserved. Editions with none left show as Sold.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'choice',
		'options'     => array(
			'available'    => __( 'Available', 'galerio-core' ),
			'reserved'     => __( 'Reserved', 'galerio-core' ),
			'sold'         => __( 'Sold', 'galerio-core' ),
			'on_loan'      => __( 'On loan', 'galerio-core' ),
			'not_for_sale' => __( 'Not for sale', 'galerio-core' ),
		),
		'label'       => __( 'Availability', 'galerio-core' ),
	),
	'work.price'                     => array(
		'unit'        => 'price',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Shown while the {work} is Available or Reserved.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'number',
		'show_if'     => array( 'availability' => \Galerio\Core\Catalogue\Catalogue::FOR_SALE ),
		'label'       => __( 'Price', 'galerio-core' ),
	),
	'work.currency'                  => array(
		'unit'        => 'price',
		'description' => __( 'Leave empty for the site’s currency (Settings → Galerio).', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'choice',
		'options'     => \Galerio\Core\Catalogue\Catalogue::currencies(),
		'empty_label' => __( 'The site’s currency', 'galerio-core' ),
		'show_if'     => array( 'availability' => \Galerio\Core\Catalogue\Catalogue::FOR_SALE ),
		'label'       => __( 'Currency', 'galerio-core' ),
	),
	'work.price_on_application'      => array(
		'unit'        => 'price',
		'description' => __( 'Shows “Price on application” instead of the price, which then stays private.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'boolean',
		'show_if'     => array( 'availability' => \Galerio\Core\Catalogue\Catalogue::FOR_SALE ),
		'label'       => __( 'Price on application', 'galerio-core' ),
	),
	'work.edition_size'              => array(
		'unit'        => 'editions',
		'description' => __( 'For an edition, such as a print: how many there are. Shown as “Edition of 10”.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'number',
		'label'       => __( 'Edition size', 'galerio-core' ),
	),
	'work.editions_available'        => array(
		'unit'        => 'editions',
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'How many of the edition are left. At 0 the {work} shows as Sold.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'number',
		'show_if'     => array( 'edition_size' => true ),
		'label'       => __( 'Editions available', 'galerio-core' ),
	),
	'work.framed'                    => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Whether the {work} is sold framed.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'boolean',
		'label'       => __( 'Framed', 'galerio-core' ),
	),
	'work.inventory_number'          => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Your reference for the {work}, shown on its page so buyers can quote it.', 'galerio-core' ),
		'group'       => 'sales',
		'label'       => __( 'Inventory number', 'galerio-core' ),
	),
	'work.available_from'            => array(
		/* translators: Keep {work} as it is: it becomes this site's name for works. */
		'description' => __( 'Dealer or shop selling the {work}. Defaults to the creator’s “Represented by”.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'link',
		'label'       => __( 'Available from', 'galerio-core' ),
	),
	'work.date_label'                => array(
		'value_callback' => array( \Galerio\Core\Fields\Dates::class, 'label' ),
		'label'          => __( 'Date as shown', 'galerio-core' ),
	),
	'work.price_label'               => array(
		'value_callback' => array( \Galerio\Core\Catalogue\Catalogue::class, 'price_label' ),
		'label'          => __( 'Price as shown', 'galerio-core' ),
	),

	// Creator profiles.
	'profile.portrait'               => array(
		'unit'     => 'portrait',
		'group'    => 'details',
		'type'     => 'image',
		'label'    => __( 'Portrait', 'galerio-core' ),
		'shown_by' => 'show_portrait',
	),
	'profile.show_portrait'          => array(
		'unit'        => 'portrait',
		'description' => __( 'Only valid if enabled site-wide.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'boolean',
		'label'       => __( 'Show portrait', 'galerio-core' ),
	),
	'profile.nationality'            => array(
		'unit'     => 'nationality',
		'group'    => 'details',
		'label'    => __( 'Nationality', 'galerio-core' ),
		'shown_by' => 'show_nationality',
	),
	'profile.show_nationality'       => array(
		'unit'  => 'nationality',
		'group' => 'details',
		'type'  => 'boolean',
		'label' => __( 'Show nationality', 'galerio-core' ),
	),
	'profile.year_of_birth'          => array(
		'unit'        => 'lifespan',
		'description' => __( 'Year of birth of the artist (or year collective was formed).', 'galerio-core' ),
		'group'       => 'details',
		'roles'       => array( 'administrator', 'editor', 'author' ),
		'type'        => 'year',
		'label'       => __( 'Year of birth or formation', 'galerio-core' ),
		'shown_by'    => 'show_lifespan',
	),
	'profile.year_of_death'          => array(
		'unit'        => 'lifespan',
		'description' => __( 'Year of death of the artist (or year collective was disbanded).', 'galerio-core' ),
		'group'       => 'details',
		'roles'       => array( 'administrator', 'editor', 'author' ),
		'type'        => 'year',
		'label'       => __( 'Year of death or disbanding', 'galerio-core' ),
		'shown_by'    => 'show_lifespan',
	),
	'profile.show_lifespan'          => array(
		'unit'        => 'lifespan',
		'description' => __( 'Whether to display the year of birth/death (if specified).', 'galerio-core' ),
		'group'       => 'details',
		'roles'       => array( 'administrator', 'editor', 'author' ),
		'type'        => 'boolean',
		'label'       => __( 'Show lifespan', 'galerio-core' ),
	),
	'profile.lifespan_label'         => array(
		'value_callback' => array( \Galerio\Core\Fields\Dates::class, 'lifespan' ),
		'label'          => __( 'Lifespan as shown', 'galerio-core' ),
	),
	'profile.is_collective'          => array(
		'unit'  => 'collective',
		'group' => 'details',
		'roles' => array( 'administrator', 'editor', 'author' ),
		'type'  => 'boolean',
		'label' => __( 'Is a collective', 'galerio-core' ),
	),
	'profile.members'                => array(
		'unit'     => 'collective',
		'group'    => 'details',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'profile',
		'inverse'  => 'profile.member_of',
		'multiple' => true,
		'show_if'  => array( 'is_collective' => true ),
		'label'    => __( 'Members', 'galerio-core' ),
	),
	'profile.member_of'              => array(
		'unit'        => 'collective',
		/* translators: Keep {profile} as it is: it becomes this site's name for profiles. */
		'description' => __( 'Collectives this {profile} belongs to. Only lists those with "Is a collective" turned on.', 'galerio-core' ),
		'group'       => 'details',
		'roles'       => array( 'administrator', 'editor', 'author' ),
		'type'        => 'relation',
		'target'      => 'profile',
		'inverse'     => 'profile.members',
		'offer_if'    => array( 'is_collective' => true ),
		'multiple'    => true,
		'label'       => __( 'Member of', 'galerio-core' ),
	),
	'profile.bio'                    => array(
		'group' => 'biography',
		'type'  => 'html',
		'label' => __( 'Biography', 'galerio-core' ),
	),
	'profile.notes'                  => array(
		'description' => __( 'Additional content to display at the end, e.g. credits.', 'galerio-core' ),
		'group'       => 'biography',
		'type'        => 'html',
		'label'       => __( 'Notes', 'galerio-core' ),
	),
	'profile.accolades'              => array(
		'description' => __( 'Awards, prizes etc. Read-only for contributors.', 'galerio-core' ),
		'group'       => 'biography',
		'type'        => 'textarea',
		'multiple'    => true,
		'label'       => __( 'Accolades', 'galerio-core' ),
	),
	'profile.works'                  => array(
		'group'    => 'relationships',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'work',
		'inverse'  => 'work.creator',
		'multiple' => true,
		'label'    => '{Works}',
	),
	'profile.collections'            => array(
		'group'    => 'relationships',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'collection',
		'inverse'  => 'collection.profiles',
		'multiple' => true,
		'label'    => '{Collections}',
	),
	'profile.curated_collections'    => array(
		'group'    => 'relationships',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'collection',
		'inverse'  => 'collection.curators',
		'multiple' => true,
		/* translators: Keep {collections} as it is: it becomes this site's name for collections. */
		'label'    => __( 'Curated {collections}', 'galerio-core' ),
	),
	'profile.article_mentions'       => array(
		'group'    => 'relationships',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'article',
		'inverse'  => 'article.profiles',
		'multiple' => true,
		/* translators: Keep {articles} as it is: it becomes this site's name for articles. */
		'label'    => __( 'Mentioned in {articles}', 'galerio-core' ),
	),
	'profile.related_profiles'       => array(
		'group'    => 'relationships',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'profile',
		'inverse'  => 'profile.related_profiles',
		'multiple' => true,
		/* translators: Keep {profiles} as it is: it becomes this site's name for profiles. */
		'label'    => __( 'Related {profiles}', 'galerio-core' ),
	),
	'profile.authored_articles'      => array(
		'group'    => 'relationships',
		'roles'    => array( 'administrator', 'editor', 'author' ),
		'type'     => 'relation',
		'target'   => 'article',
		'inverse'  => 'article.authors',
		'multiple' => true,
		/* translators: Keep {articles} as it is: it becomes this site's name for articles. */
		'label'    => __( 'Authored {articles}', 'galerio-core' ),
	),
	'profile.links'                  => array(
		'unit'        => 'links',
		'description' => __( 'Websites and social media. Display text is optional: recognised services show their name, others their address.', 'galerio-core' ),
		'group'       => 'external_links',
		'type'        => 'link',
		'multiple'    => true,
		'label'       => __( 'Links', 'galerio-core' ),
		'shown_by'    => 'show_links',
	),
	'profile.show_links'             => array(
		'unit'  => 'links',
		'group' => 'external_links',
		'type'  => 'boolean',
		'label' => __( 'Show links', 'galerio-core' ),
	),
	'profile.represented_by'         => array(
		/* translators: Keep {works} as it is: it becomes this site's name for works. */
		'description' => __( 'Gallery or dealer selling this creator’s work. Available {works} link to it unless they name their own.', 'galerio-core' ),
		'group'       => 'sales',
		'type'        => 'link',
		'label'       => __( 'Represented by', 'galerio-core' ),
	),

	// Collections.
	'collection.standfirst'          => array(
		'description' => __( 'Short introductory line below the title. Hidden when empty.', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Standfirst', 'galerio-core' ),
	),
	'collection.location'            => array(
		/* translators: Keep {collection} as it is: it becomes this site's name for collections. */
		'description' => __( 'Where the {collection} is located.', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Location', 'galerio-core' ),
	),
	'collection.start_date'          => array(
		'unit'        => 'dates',
		/* translators: Keep {collection} as it is: it becomes this site's name for collections. */
		'description' => __( 'When the {collection} opens or opened.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'date',
		'label'       => __( 'Start date', 'galerio-core' ),
	),
	'collection.end_date'            => array(
		'unit'        => 'dates',
		/* translators: Keep {collection} as it is: it becomes this site's name for collections. */
		'description' => __( 'When the {collection} closes or closed.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'date',
		'label'       => __( 'End date', 'galerio-core' ),
	),
	'collection.website'             => array(
		/* translators: Keep {collection} as it is: it becomes this site's name for collections. */
		'description'  => __( 'An external website for the {collection}. Switch on "Offline" when the site no longer exists.', 'galerio-core' ),
		'asks_offline' => true,
		'group'        => 'details',
		'type'         => 'link',
		'label'        => __( 'Website', 'galerio-core' ),
	),
	'collection.description'         => array(
		/* translators: Keep {collection} as it is: it becomes this site's name for collections. */
		'description' => __( 'Describe the {collection} in as much detail as you like.', 'galerio-core' ),
		'group'       => 'content',
		'type'        => 'html',
		'label'       => __( 'Description', 'galerio-core' ),
	),
	'collection.images'              => array(
		'unit'        => 'images',
		'description' => __( 'Shown as a gallery, in this order. Leave empty to show only the main text.', 'galerio-core' ),
		'group'       => 'content',
		'type'        => 'image',
		'multiple'    => true,
		'label'       => __( 'Images', 'galerio-core' ),
	),
	'collection.shuffle_images'      => array(
		'unit'        => 'images',
		'description' => __( 'Randomise the order of images?', 'galerio-core' ),
		'group'       => 'content',
		'type'        => 'boolean',
		'label'       => __( 'Shuffle images', 'galerio-core' ),
	),
	'collection.embeds'              => array(
		'group'    => 'content',
		'type'     => 'embed',
		'multiple' => true,
		'label'    => __( 'Embeds', 'galerio-core' ),
	),
	'collection.notes'               => array(
		'description' => __( 'Additional content to display at the end, e.g. credits.', 'galerio-core' ),
		'group'       => 'content',
		'type'        => 'html',
		'label'       => __( 'Notes', 'galerio-core' ),
	),
	'collection.profiles'            => array(
		'group'    => 'relationships',
		'type'     => 'relation',
		'target'   => 'profile',
		'inverse'  => 'profile.collections',
		'multiple' => true,
		'label'    => '{Profiles}',
	),
	'collection.curators'            => array(
		/* translators: Keep {collection} as it is: it becomes this site's name for collections. */
		'description' => __( 'The people who curated the {collection}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'profile',
		'inverse'     => 'profile.curated_collections',
		'multiple'    => true,
		'label'       => __( 'Curators', 'galerio-core' ),
	),
	'collection.other_contributors'  => array(
		'description' => __( 'Helpers, and contributors without a page of their own, one per line.', 'galerio-core' ),
		'group'       => 'relationships',
		'multiple'    => true,
		'label'       => __( 'Other contributors', 'galerio-core' ),
	),
	'collection.works'               => array(
		/* translators: Keep {Works} and {collection} as they are: they become this site's names for works and collections. */
		'description' => __( '{Works} featured in this {collection}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'work',
		'inverse'     => 'work.collections',
		'multiple'    => true,
		'label'       => '{Works}',
	),
	'collection.articles'            => array(
		/* translators: Keep {Articles} and {collection} as they are: they become this site's names for articles and collections. */
		'description' => __( '{Articles} that mention this {collection}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'article',
		'inverse'     => 'article.collections',
		'multiple'    => true,
		'label'       => '{Articles}',
	),
	'collection.related_collections' => array(
		'group'    => 'relationships',
		'type'     => 'relation',
		'target'   => 'collection',
		'inverse'  => 'collection.related_collections',
		'multiple' => true,
		/* translators: Keep {collections} as it is: it becomes this site's name for collections. */
		'label'    => __( 'Related {collections}', 'galerio-core' ),
	),

	// Articles.
	'article.standfirst'             => array(
		'description' => __( 'Short introductory line below the title. Hidden when empty.', 'galerio-core' ),
		'group'       => 'details',
		'label'       => __( 'Standfirst', 'galerio-core' ),
	),
	'article.authors'                => array(
		/* translators: Keep {article} as it is: it becomes this site's name for articles. */
		'description' => __( 'Who wrote the {article}. Leave empty for no byline.', 'galerio-core' ),
		'group'       => 'details',
		'type'        => 'relation',
		'target'      => 'profile',
		'inverse'     => 'profile.authored_articles',
		'multiple'    => true,
		'label'       => __( 'Authors', 'galerio-core' ),
	),
	'article.profiles'               => array(
		/* translators: Keep {Profiles} and {article} as they are: they become this site's names for profiles and articles. */
		'description' => __( '{Profiles} featured in this {article}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'profile',
		'inverse'     => 'profile.article_mentions',
		'multiple'    => true,
		'label'       => '{Profiles}',
	),
	'article.works'                  => array(
		/* translators: Keep {Works} and {article} as they are: they become this site's names for works and articles. */
		'description' => __( '{Works} featured in this {article}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'work',
		'inverse'     => 'work.articles',
		'multiple'    => true,
		'label'       => '{Works}',
	),
	'article.collections'            => array(
		/* translators: Keep {Collections} and {article} as they are: they become this site's names for collections and articles. */
		'description' => __( '{Collections} featured in this {article}.', 'galerio-core' ),
		'group'       => 'relationships',
		'type'        => 'relation',
		'target'      => 'collection',
		'inverse'     => 'collection.articles',
		'multiple'    => true,
		'label'       => '{Collections}',
	),
	'article.related_articles'       => array(
		'group'    => 'relationships',
		'type'     => 'relation',
		'target'   => 'article',
		'inverse'  => 'article.related_articles',
		'multiple' => true,
		/* translators: Keep {articles} as it is: it becomes this site's name for articles. */
		'label'    => __( 'Related {articles}', 'galerio-core' ),
	),

	// Media.
	'attachment.year'                => array(
		'group' => 'metadata',
		'type'  => 'year',
		'label' => __( 'Year', 'galerio-core' ),
	),
	'attachment.credit'              => array(
		'description' => __( 'Who made the image, such as its photographer. Shown with it.', 'galerio-core' ),
		'group'       => 'metadata',
		'label'       => __( 'Credit', 'galerio-core' ),
	),
	'attachment.copyright'           => array(
		'description' => __( 'Who holds it, or a notice. Shown with the image.', 'galerio-core' ),
		'group'       => 'metadata',
		'label'       => __( 'Copyright', 'galerio-core' ),
	),
);
