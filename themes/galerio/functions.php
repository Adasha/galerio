<?php
/**
 * Galerio theme functions.
 *
 * @package Galerio
 */

add_action( 'after_setup_theme', 'galerio_load_textdomain' );
add_action( 'init', 'galerio_register_pattern_category' );
add_action( 'init', 'galerio_register_block_styles' );
add_action( 'init', 'galerio_register_scripts' );
add_action( 'admin_notices', 'galerio_missing_plugins_notice' );
add_filter( 'render_block_core/cover', 'galerio_mark_imageless_cover', 10, 3 );
add_filter( 'render_block_core/column', 'galerio_stays_in_view_script', 10, 2 );
add_filter( 'render_block_galerio/gallery', 'galerio_skip_template_gallery', 10, 3 );
add_filter( 'render_block_galerio/field-display', 'galerio_skip_repeated_portrait', 10, 3 );
add_filter( 'block_editor_settings_all', 'galerio_editor_title_as_typed' );
add_filter( 'wp_theme_json_data_theme', 'galerio_child_theme_lists' );
add_filter( 'default_wp_template_part_areas', 'galerio_template_part_areas' );
add_filter( 'render_block_data', 'galerio_part_for_item' );
add_filter( 'register_block_type_args', 'galerio_template_part_context', 10, 2 );
add_action( 'enqueue_block_editor_assets', 'galerio_card_parts_script' );
add_filter( 'render_block_data', 'galerio_lightbox_linked_image' );
add_filter( 'default_template_types', 'galerio_template_types' );
add_filter( 'get_block_templates', 'galerio_name_saved_templates' );
add_filter( 'pre_get_block_template', 'galerio_name_saved_template_early', 10, 3 );

/**
 * Load the theme's bundled translations.
 */
function galerio_load_textdomain() {
	load_theme_textdomain( 'galerio', get_template_directory() . '/languages' );
}

/**
 * Register the theme's pattern categories.
 */
function galerio_register_pattern_category() {
	register_block_pattern_category(
		'galerio',
		array( 'label' => __( 'Galerio', 'galerio' ) )
	);
	register_block_pattern_category(
		'galerio-cards',
		array( 'label' => __( 'Galerio card lists', 'galerio' ) )
	);
}

/**
 * Register custom block styles.
 */
function galerio_register_block_styles() {

	$styles = array(
		'core/post-terms'       => array(
			array(
				'name'  => 'buttons',
				'label' => __( 'Buttons', 'galerio' ),
			),
		),
		'galerio/field-display' => array(
			array(
				'name'  => 'buttons',
				'label' => __( 'Buttons', 'galerio' ),
			),
		),
		'core/site-title'       => array(
			array(
				'name'  => 'keep-words',
				'label' => __( 'Keep words whole', 'galerio' ),
			),
			array(
				'name'  => 'hyphenate',
				'label' => __( 'Hyphenate', 'galerio' ),
			),
		),
		'core/navigation'       => array(
			array(
				'name'  => 'main-menu',
				'label' => __( 'Main Menu', 'galerio' ),
			),
		),
		'core/column'           => array(
			array(
				'name'  => 'stays-in-view',
				'label' => __( 'Stays in view', 'galerio' ),
			),
		),
		'core/group'            => array(
			array(
				'name'  => 'asides',
				'label' => __( 'Asides', 'galerio' ),
			),
			array(
				'name'  => 'image-box',
				'label' => __( 'Image Box', 'galerio' ),
			),
		),
	);

	foreach ( $styles as $block => $block_styles ) {
		foreach ( $block_styles as $style_props ) {
			register_block_style( $block, $style_props );
		}
	}
}

/**
 * Register the theme's scripts. Blocks enqueue them as needed.
 */
function galerio_register_scripts() {
	wp_register_script(
		'galerio-stays-in-view',
		get_template_directory_uri() . '/assets/js/stays-in-view.js',
		array(),
		wp_get_theme( 'galerio' )->get( 'Version' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

/**
 * Show a notice when a required plugin is inactive, as WordPress has no plugin
 * dependencies for themes. Shown on the Dashboard, Themes and Plugins screens to
 * users who can activate plugins.
 */
function galerio_missing_plugins_notice() {
	$screen = get_current_screen();

	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'themes', 'plugins' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$missing = array_filter(
		array(
			'Galerio Core'   => ! defined( 'GALERIO_CORE_VERSION' ),
			'Galerio Blocks' => ! defined( 'GALERIO_BLOCKS_VERSION' ),
		)
	);

	if ( ! $missing ) {
		return;
	}

	wp_admin_notice(
		sprintf(
			/* translators: 1: names of plugins, 2: link to the Plugins screen. */
			__( 'The Galerio theme requires plugins that aren’t active: %1$s. Install or activate them on the %2$s screen.', 'galerio' ),
			esc_html( wp_sprintf( '%l', array_keys( $missing ) ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugins.php' ) ), esc_html__( 'Plugins', 'galerio' ) )
		),
		array( 'type' => 'warning' )
	);
}

/**
 * Enqueue the script for "Stays in view" columns.
 *
 * @param string $content Rendered column.
 * @param array  $block   Parsed block.
 * @return string
 */
function galerio_stays_in_view_script( $content, $block ) {
	if ( isset( $block['attrs']['className'] ) && false !== strpos( $block['attrs']['className'], 'is-style-stays-in-view' ) ) {
		wp_enqueue_script( 'galerio-stays-in-view' );
	}

	return $content;
}

if ( ! function_exists( 'galerio_theme_text' ) ) {
	/**
	 * Replace name tokens such as "{Collections}" in translated pattern text.
	 *
	 * Without Galerio Core, only the braces are removed, which leaves the
	 * standard names.
	 *
	 * @param string $text Translated text.
	 * @return string
	 */
	function galerio_theme_text( $text ) {
		return function_exists( 'galerio_expand_names' )
			? galerio_expand_names( $text )
			: preg_replace( '/\{([A-Za-z]+)\}/', '$1', $text );
	}
}

if ( ! function_exists( 'galerio_theme_has_block' ) ) {
	/**
	 * Whether a block is registered, so that patterns can use a fallback.
	 *
	 * @param string $name Block name, e.g. "galerio/gallery".
	 * @return bool
	 */
	function galerio_theme_has_block( $name ) {
		return WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}
}

if ( ! function_exists( 'galerio_theme_has_related' ) ) {
	/**
	 * Whether Query Loops support related items. Requires Galerio Blocks and
	 * Galerio Core.
	 *
	 * @return bool
	 */
	function galerio_theme_has_related() {
		return class_exists( '\\Galerio\\Blocks\\Related_Query' ) && function_exists( 'galerio_fields' );
	}
}

if ( ! function_exists( 'galerio_related_query' ) ) {
	/**
	 * Echo a Query Loop of related items for a pattern, using the related type's
	 * card. Hidden when there are no related items.
	 *
	 * @param string $key     Relationship field key, e.g. "profile.works".
	 * @param string $heading Translated heading. Defaults to the field's label.
	 * @param int    $columns Grid columns; 1 for a list.
	 */
	function galerio_related_query( $key, $heading = '', $columns = 3 ) {
		static $query_id = 100;

		$field = galerio_fields()->get( $key );
		if ( ! $field || ! isset( \Galerio\Core\Fields\Registry::OBJECTS[ $field->target ] ) ) {
			return;
		}

		$heading = '' !== $heading ? $heading : galerio_theme_text( $field->label );
		$layout  = $columns > 1 ? array(
			'type'        => 'grid',
			'columnCount' => (int) $columns,
		) : array( 'type' => 'default' );
		$attrs   = array(
			'queryId'  => ++$query_id,
			'query'    => array(
				'perPage'        => 100,
				'pages'          => 0,
				'offset'         => 0,
				'postType'       => \Galerio\Core\Fields\Registry::OBJECTS[ $field->target ],
				'order'          => 'desc',
				'orderBy'        => 'date',
				'inherit'        => false,
				'galerioRelated' => $key,
			),
			'metadata' => array( 'name' => $heading ),
		);

		printf(
			"<!-- wp:query %1\$s -->\n<div class=\"wp-block-query\"><!-- wp:heading -->\n<h2 class=\"wp-block-heading\">%2\$s</h2>\n<!-- /wp:heading -->\n\n<!-- wp:post-template %3\$s -->\n<!-- wp:template-part {\"slug\":\"card-%4\$s\",\"tagName\":\"div\"} /-->\n<!-- /wp:post-template --></div>\n<!-- /wp:query -->\n",
			serialize_block_attributes( $attrs ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for a block comment.
			esc_html( $heading ),
			serialize_block_attributes( array( 'layout' => $layout ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for a block comment.
			esc_attr( $field->target )
		);
	}
}

if ( ! function_exists( 'galerio_further_reading' ) ) {
	/**
	 * Echo a heading and a carousel of related items for a Further reading
	 * pattern. The heading is hidden with the carousel.
	 *
	 * @param string $key      Relationship field key, e.g. "work.related_works".
	 * @param string $heading  Translated heading.
	 * @param int    $per_view Slides in view.
	 * @param bool   $fill_up  Whether the latest items follow the related ones.
	 */
	function galerio_further_reading( $key, $heading, $per_view, $fill_up = false ) {
		$field = galerio_theme_has_related() && galerio_theme_has_block( 'galerio/carousel' ) ? galerio_fields()->get( $key ) : null;
		if ( ! $field || ! isset( \Galerio\Core\Fields\Registry::OBJECTS[ $field->target ] ) ) {
			return;
		}

		galerio_carousel_row(
			$heading,
			array(
				'postTypes' => array( \Galerio\Core\Fields\Registry::OBJECTS[ $field->target ] ),
				'related'   => $key,
				'fillUp'    => $fill_up,
				'orderBy'   => 'post__in',
				'order'     => 'asc',
			),
			$per_view
		);
	}
}

if ( ! function_exists( 'galerio_carousel_row' ) ) {
	/**
	 * Echo a heading and a carousel of cards.
	 *
	 * @param string $heading  Translated heading.
	 * @param array  $items    The carousel's attributes for its items.
	 * @param int    $per_view Slides in view.
	 */
	function galerio_carousel_row( $heading, $items, $per_view ) {
		$group = array(
			'metadata' => array( 'name' => $heading ),
			'style'    => array( 'spacing' => array( 'margin' => array( 'top' => 'var:preset|spacing|70' ) ) ),
			'layout'   => array( 'type' => 'default' ),
		);
		$attrs = $items + array(
			'perPage'        => 2 * $per_view,
			'slidePart'      => 'card-stacked',
			'height'         => '',
			'slidesPerView'  => $per_view,
			'loop'           => false,
			'arrowsPosition' => 'above',
			'showDots'       => false,
			'label'          => $heading,
		);

		printf(
			"<!-- wp:group %1\$s -->\n<div class=\"wp-block-group\" style=\"margin-top:var(--wp--preset--spacing--70)\"><!-- wp:heading -->\n<h2 class=\"wp-block-heading\">%2\$s</h2>\n<!-- /wp:heading -->\n\n<!-- wp:galerio/carousel %3\$s /--></div>\n<!-- /wp:group -->\n",
			serialize_block_attributes( $group ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for a block comment.
			esc_html( $heading ),
			serialize_block_attributes( $attrs ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for a block comment.
		);
	}
}

if ( ! function_exists( 'galerio_theme_attr' ) ) {
	/**
	 * Echo translated text as a quoted JSON string for a block attribute in a
	 * pattern. Name tokens are kept for the block to replace.
	 *
	 * @param string $text Translated text.
	 */
	function galerio_theme_attr( $text ) {
		// serialize_block_attributes() escapes quotes, <, >, & and "--" for block comments.
		echo substr( serialize_block_attributes( array( (string) $text ) ), 1, -1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for a block comment.
	}
}

/**
 * Set titles for type and taxonomy templates, such as single-galerio_work, based
 * on the type's labels.
 *
 * Otherwise the Site Editor shows their file names, and WordPress offers them as
 * custom templates for every item.
 *
 * @param array $types Template types: slug => title and description.
 * @return array
 */
function galerio_template_types( $types ) {
	$own = array(
		'public'   => true,
		'_builtin' => false,
	);

	foreach ( get_post_types( $own, 'objects' ) as $post_type ) {
		$types += array(
			"single-{$post_type->name}"  => array(
				/* translators: %s: A content type's name, such as Work. */
				'title'       => sprintf( __( '%s page', 'galerio' ), $post_type->labels->singular_name ),
				/* translators: %s: A content type's name, such as Work. */
				'description' => sprintf( __( 'Shows one item of the type %s.', 'galerio' ), $post_type->labels->singular_name ),
			),
			"archive-{$post_type->name}" => array(
				/* translators: %s: A content type's plural name, such as Works. */
				'title'       => sprintf( __( '%s archive', 'galerio' ), $post_type->labels->name ),
				/* translators: %s: A content type's plural name, such as Works. */
				'description' => sprintf( __( 'Lists the %s.', 'galerio' ), $post_type->labels->name ),
			),
		);
	}

	foreach ( get_taxonomies( $own, 'objects' ) as $taxonomy ) {
		$types += array(
			"taxonomy-{$taxonomy->name}" => array(
				/* translators: %s: A taxonomy's name, such as Group. */
				'title'       => sprintf( __( '%s archive', 'galerio' ), $taxonomy->labels->singular_name ),
				/* translators: %s: A taxonomy's plural name, such as Groups. */
				'description' => sprintf( __( 'Lists the items in one of the %s.', 'galerio' ), $taxonomy->labels->name ),
			),
		);
	}

	return $types;
}

/**
 * Set the title of an edited template that is still titled with its file name.
 *
 * @param WP_Block_Template|null $template Template.
 * @return WP_Block_Template|null
 */
function galerio_name_saved_template( $template ) {
	if ( $template && 'wp_template' === $template->type && $template->title === $template->slug ) {
		$types = get_default_block_template_types();

		if ( isset( $types[ $template->slug ] ) ) {
			$template->title       = $types[ $template->slug ]['title'];
			$template->description = $template->description ? $template->description : $types[ $template->slug ]['description'];
		}
	}

	return $template;
}

/**
 * Set the title of an edited template requested individually.
 * get_block_template() returns templates from the database unfiltered, so look
 * it up here first.
 *
 * @param WP_Block_Template|null $template      Template, if already found.
 * @param string                 $id            Template ID, theme//slug.
 * @param string                 $template_type wp_template or wp_template_part.
 * @return WP_Block_Template|null
 */
function galerio_name_saved_template_early( $template, $id, $template_type ) {
	static $looking = false;

	if ( null !== $template || $looking || 'wp_template' !== $template_type ) {
		return $template;
	}

	$looking  = true;
	$template = get_block_template( $id, $template_type );
	$looking  = false;

	return galerio_name_saved_template( $template );
}

/**
 * Set the titles of edited templates in a list.
 *
 * @param WP_Block_Template[] $templates Templates.
 * @return WP_Block_Template[]
 */
function galerio_name_saved_templates( $templates ) {
	return array_map( 'galerio_name_saved_template', $templates );
}

/**
 * Mark a cover whose item has no featured image, so that the theme can show a
 * plain colour band. Runs after Galerio Core's fallback to the item's own image.
 *
 * @param string   $content Rendered cover.
 * @param array    $block   Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function galerio_mark_imageless_cover( $content, $block, $instance ) {
	if ( empty( $block['attrs']['useFeaturedImage'] ) ) {
		return $content;
	}

	$post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : (int) get_the_ID();

	if ( $post_id && has_post_thumbnail( $post_id ) ) {
		return $content;
	}

	$cover = new WP_HTML_Tag_Processor( $content );
	if ( $cover->next_tag( array( 'class_name' => 'wp-block-cover' ) ) ) {
		$cover->add_class( 'galerio-cover-no-image' );
	}

	return $cover->get_updated_html();
}

/**
 * Omit a template's gallery (class galerio-template-gallery) when the item's
 * content already contains one.
 *
 * @param string   $content  Rendered gallery.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function galerio_skip_template_gallery( $content, $block, $instance ) {
	if ( empty( $block['attrs']['className'] ) || ! in_array( 'galerio-template-gallery', explode( ' ', $block['attrs']['className'] ), true ) ) {
		return $content;
	}

	$post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : (int) get_the_ID();
	$post    = $post_id ? get_post( $post_id ) : null;

	if ( $post && ( has_block( 'galerio/gallery', $post ) || has_block( 'core/gallery', $post ) ) ) {
		return '';
	}

	return $content;
}

/**
 * Omit the portrait next to a profile's biography (class galerio-portrait) when
 * the banner already shows the same image.
 *
 * @param string   $content  Rendered portrait.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function galerio_skip_repeated_portrait( $content, $block, $instance ) {
	if ( '' === $content || empty( $block['attrs']['className'] ) || ! in_array( 'galerio-portrait', explode( ' ', $block['attrs']['className'] ), true ) ) {
		return $content;
	}

	$post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : (int) get_the_ID();
	$banner  = \Galerio\Core\Settings\Features::enabled( 'show_featured_images' ) ? (int) get_post_thumbnail_id( $post_id ) : 0;

	return $banner && (int) galerio_get_field( 'profile.portrait', $post_id ) === $banner ? '' : $content;
}

/**
 * Disable uppercase titles in the editor, so that their actual capitalisation is
 * visible.
 *
 * @param array $settings Editor settings.
 * @return array
 */
function galerio_editor_title_as_typed( $settings ) {
	$settings['styles'][] = array(
		'css' => '.editor-post-title, .wp-block-post-title[contenteditable="true"] { text-transform: none; }',
	);

	return $settings;
}

/**
 * Add a child theme's template parts and custom templates to Galerio's.
 *
 * WordPress merges both themes' lists in theme.json by position, so a child
 * theme's first entry would replace Galerio's first. An entry here takes the
 * position of Galerio's entry of the same name, or one after the last.
 *
 * @param WP_Theme_JSON_Data $theme_json The active theme's data, before Galerio's is merged.
 * @return WP_Theme_JSON_Data
 */
function galerio_child_theme_lists( $theme_json ) {
	if ( ! is_child_theme() ) {
		return $theme_json;
	}

	$data    = $theme_json->get_data();
	$parent  = null;
	$changed = false;

	foreach ( array( 'templateParts', 'customTemplates' ) as $list ) {
		if ( empty( $data[ $list ] ) ) {
			continue;
		}

		$parent    = $parent ?? wp_json_file_decode( get_template_directory() . '/theme.json', array( 'associative' => true ) );
		$names     = array_column( $parent[ $list ] ?? array(), 'name' );
		$positions = array();

		foreach ( $data[ $list ] as $item ) {
			$position = array_search( $item['name'], $names, true );
			if ( false === $position ) {
				$position = count( $names );
				$names[]  = $item['name'];
			}
			$positions[ $position ] = $item;
		}

		$data[ $list ] = $positions;
		$changed       = true;
	}

	return $changed ? new WP_Theme_JSON_Data( $data, 'theme' ) : $theme_json;
}

/**
 * Add areas for template parts: Card, for card designs, and Card details, for
 * the words inside them.
 *
 * @param array $areas Template part areas.
 * @return array
 */
function galerio_template_part_areas( $areas ) {
	$areas[] = array(
		'area'        => 'galerio-card',
		'label'       => _x( 'Card', 'template part area', 'galerio' ),
		'description' => __( 'How an item looks in lists such as archives, Query Loops and carousels. Edits apply to every list using it.', 'galerio' ),
		'icon'        => 'layout',
		'area_tag'    => 'div',
	);
	$areas[] = array(
		'area'        => 'galerio-card-details',
		'label'       => _x( 'Card details', 'template part area', 'galerio' ),
		'description' => __( 'The words on a card, for each content type. Every card design uses them.', 'galerio' ),
		'icon'        => 'layout',
		'area_tag'    => 'div',
	);

	return $areas;
}

/**
 * Template parts replaced with the one for the item's type.
 *
 * @return string[] Slugs.
 */
function galerio_parts_by_type() {
	return array( 'card', 'card-details', 'further-reading' );
}

/**
 * Replace a generic Card, Card details or Further reading part with the one for
 * the item's type, e.g. card-work or further-reading-work, if it exists.
 *
 * The name ends in the post type without "galerio_". Sites can add parts for
 * other types, e.g. card-post or further-reading-post.
 *
 * @param array $block Parsed block.
 * @return array
 */
function galerio_part_for_item( $block ) {
	if ( 'core/template-part' !== $block['blockName'] || ! isset( $block['attrs']['slug'] ) || ! in_array( $block['attrs']['slug'], galerio_parts_by_type(), true ) ) {
		return $block;
	}

	if ( isset( $block['attrs']['theme'] ) && get_stylesheet() !== $block['attrs']['theme'] ) {
		return $block;
	}

	$post_type = get_post_type();
	if ( ! $post_type ) {
		return $block;
	}

	$slug = galerio_part_slug( $post_type, $block['attrs']['slug'] );
	if ( $slug ) {
		$block['attrs']['slug'] = $slug;
	}

	return $block;
}

/**
 * Template part for a post type.
 *
 * @param string $post_type Post type.
 * @param string $part      Generic part, from galerio_parts_by_type().
 * @return string Part slug, or empty for none.
 */
function galerio_part_slug( $post_type, $part ) {
	static $slugs = array();

	$slug = $part . '-' . preg_replace( '/^galerio_/', '', $post_type );

	if ( ! isset( $slugs[ $slug ] ) ) {
		$slugs[ $slug ] = get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' ) ? $slug : '';
	}

	return $slugs[ $slug ];
}

/**
 * Give Template Part blocks the post type of the list they are in, for
 * card-parts.js.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array
 */
function galerio_template_part_context( $args, $name ) {
	if ( 'core/template-part' === $name ) {
		$args['uses_context'] = array_values( array_unique( array_merge( isset( $args['uses_context'] ) ? $args['uses_context'] : array(), array( 'postType' ) ) ) );
	}

	return $args;
}

/**
 * Enqueue the editor script that shows generic parts as the item's type.
 */
function galerio_card_parts_script() {
	$parts = array();

	foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
		foreach ( galerio_parts_by_type() as $part ) {
			$slug = galerio_part_slug( $post_type, $part );
			if ( $slug ) {
				$parts[ $part ][ $post_type ] = $slug;
			}
		}
	}

	wp_enqueue_script(
		'galerio-card-parts',
		get_template_directory_uri() . '/assets/js/card-parts.js',
		array( 'wp-compose', 'wp-element', 'wp-hooks' ),
		wp_get_theme( 'galerio' )->get( 'Version' ),
		true
	);
	wp_add_inline_script( 'galerio-card-parts', 'window.galerioCardParts = ' . wp_json_encode( (object) $parts ) . ';', 'before' );
}

/**
 * Post types whose images open in the lightbox by default.
 *
 * @return string[] Post types.
 */
function galerio_lightbox_post_types() {
	/**
	 * Filters the post types whose images open in the lightbox by default.
	 *
	 * @param string[] $post_types Post types. Works, collections, articles and profiles.
	 */
	return apply_filters( 'galerio_lightbox_post_types', array( 'galerio_work', 'galerio_collection', 'galerio_article', 'galerio_profile' ) );
}

/**
 * Open images that link to their own file in the lightbox.
 *
 * Links to pages, profile portraits (the featured image) and images with the
 * lightbox disabled are unchanged.
 *
 * @param array $block Parsed block.
 * @return array
 */
function galerio_lightbox_linked_image( $block ) {
	if ( 'core/image' !== $block['blockName'] || ! in_array( get_post_type(), galerio_lightbox_post_types(), true ) ) {
		return $block;
	}

	$attrs = $block['attrs'];
	$link  = isset( $attrs['linkDestination'] ) ? $attrs['linkDestination'] : 'none';

	// With attachment pages disabled, attachment links redirect to the file.
	$to_file = 'media' === $link || ( 'attachment' === $link && ! get_option( 'wp_attachment_pages_enabled' ) );

	if ( ! $to_file || ( isset( $attrs['lightbox']['enabled'] ) && ! $attrs['lightbox']['enabled'] ) ) {
		return $block;
	}

	if ( 'galerio_profile' === get_post_type() && isset( $attrs['id'] ) && (int) get_post_thumbnail_id() === (int) $attrs['id'] ) {
		return $block;
	}

	$unlink = function ( $html ) {
		return is_string( $html ) ? preg_replace( '#<a\b[^>]*>\s*(<img\b[^>]*>)\s*</a>#i', '$1', $html ) : $html;
	};

	$block['attrs']['linkDestination'] = 'none';
	$block['attrs']['lightbox']        = array( 'enabled' => true );
	$block['innerHTML']                = $unlink( $block['innerHTML'] );
	$block['innerContent']             = array_map( $unlink, $block['innerContent'] );

	return $block;
}
