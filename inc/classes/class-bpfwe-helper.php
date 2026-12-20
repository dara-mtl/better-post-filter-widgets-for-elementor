<?php
/**
 * Handles the Helper Functions.
 *
 * @package BPFWE_Widgets
 * @since 1.0.0
 */

namespace BPFWE\Inc\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;   // Exit if accessed directly.
}

/**
 * BPFWE_Helper class
 *
 * This class contains helper functions used throughout the BPFWE widget plugin.
 * These functions provide various utilities such as retrieving taxonomies, post types,
 * Elementor templates, user roles, and more. Each function is intended to be static,
 * allowing them to be accessed without needing to instantiate the class.
 *
 * @since 1.0.0
 */
class BPFWE_Helper {

	/**
	 * Retrieves a list of taxonomies and formats them for use in an options dropdown.
	 *
	 * @return array Options array of taxonomies.
	 */
	public static function get_taxonomies_options() {
		$options = [];

		$taxonomies = get_taxonomies(
			array(),
			'objects'
		);

		if ( empty( $taxonomies ) ) {
			$options[''] = __( 'No taxonomies found', 'better-post-filter-widgets-for-elementor' );
			return $options;
		}

		foreach ( $taxonomies as $taxonomy ) {
			$options[ $taxonomy->name ] = $taxonomy->label . ' (' . $taxonomy->name . ')';
		}

		return $options;
	}

	/**
	 * Retrieves a list of taxonomies based on given arguments.
	 *
	 * @param array  $args     Arguments to filter taxonomies.
	 * @param string $output   The format to return the taxonomies ('names' or full object).
	 * @param string $operator Logical operator to combine the arguments.
	 * @return array List of taxonomies.
	 */
	public static function bpfwe_get_taxonomies( $args = [], $output = 'names', $operator = 'and' ) {
		global $wp_taxonomies;

		$field = ( 'names' === $output ) ? 'name' : false;

		if ( isset( $args['object_type'] ) ) {
			$object_type = (array) $args['object_type'];
			unset( $args['object_type'] );
		}

		$taxonomies = wp_filter_object_list( $wp_taxonomies, $args, $operator );

		if ( $field ) {
			$taxonomies = wp_list_pluck( $taxonomies, $field );
		}

		return $taxonomies;
	}

	/**
	 * Resolve the target selector for a filter, search or sorting widget.
	 *
	 * The picker control stores a ready-made selector in target_widget. The
	 * manual field stores one or more in target_selector. Only one of the two
	 * is ever visible, so the picker simply takes precedence.
	 *
	 * @param array $settings Widget settings.
	 * @return string Selector, or an empty string when no target is set.
	 */
	public static function bpfwe_get_target_selector( $settings ) {
		$target_widget = self::sanitize_target_selector( $settings['target_widget'] ?? '', 'target_widget' );

		if ( '' !== $target_widget ) {
			return $target_widget;
		}

		return self::sanitize_target_selector( $settings['target_selector'] ?? '', 'target_selector' );
	}

	/**
	 * Reduce a target setting to a plain CSS selector.
	 *
	 * @param mixed  $value Saved setting value.
	 * @param string $key   'target_widget' or 'target_selector'.
	 * @return string Selector, or an empty string when the value is not usable.
	 */
	public static function sanitize_target_selector( $value, $key = 'target_selector' ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		if ( 'target_widget' === $key ) {
			return preg_match( '/^\[data-id="[a-z0-9]+"\]$/i', $value ) ? $value : '';
		}

		// Entities are decoded first, since the browser decodes them before the value reaches JS.
		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( str_replace( [ '<', '>' ], '', $value ) );
	}

	/**
	 * Sanitize target settings in a widget's frontend (data-settings) settings.
	 *
	 * @param array $settings Frontend settings.
	 * @return array
	 */
	public static function sanitize_frontend_target_settings( $settings ) {
		foreach ( [ 'target_widget', 'target_selector' ] as $key ) {
			if ( isset( $settings[ $key ] ) ) {
				$settings[ $key ] = self::sanitize_target_selector( $settings[ $key ], $key );
			}
		}

		return $settings;
	}

	/**
	 * Render a featured / fallback image for the Post, User and Term loops.
	 *
	 * Replaces the legacy spacer-PNG + CSS-background technique with a real
	 * responsive <img>. The box shape is enforced by the `aspect-ratio` CSS
	 * emitted by the `img-aspect-ratio` control (and its static fallback in
	 * bpfwe-widget.css), not by the intrinsic size of a placeholder file.
	 *
	 * @since 1.9.0
	 *
	 * @param array $args {
	 *     Arguments for rendering the image.
	 *     @type int    $attachment_id Attachment ID. 0 when unknown (external URL, meta value).
	 *     @type string $url           Image URL, used when $attachment_id is 0.
	 *     @type string $size         Registered image size. Default 'full'.
	 *     @type string $alt          Alt text. Empty string renders a decorative image.
	 *     @type string $fallback_url URL used when the primary image is missing.
	 *     @type bool   $swiper_lazy Emit Swiper lazy-load markup instead of a loaded <img>.
	 *     @type bool   $eager       LCP hint: loading="eager" + fetchpriority="high".
	 * }
	 * @return string The <img> markup, or an empty string when nothing can be rendered.
	 */
	public static function bpfwe_render_featured_image( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'attachment_id' => 0,
				'url'           => '',
				'size'          => 'full',
				'alt'           => '',
				'fallback_url'  => '',
				'swiper_lazy'   => false,
				'eager'         => false,
			)
		);

		$attachment_id = absint( $args['attachment_id'] );
		$url           = $args['url'] ? $args['url'] : ( $attachment_id ? wp_get_attachment_image_url( $attachment_id, $args['size'] ) : '' );

		if ( ! $url && $args['fallback_url'] ) {
			$attachment_id = 0;
			$url           = $args['fallback_url'];
		}

		if ( ! $url ) {
			return '';
		}

		$alt = trim( wp_strip_all_tags( (string) $args['alt'] ) );

		if ( $args['swiper_lazy'] ) {
			// Markup for the Lazy module of the Swiper version bundled with Elementor
			// (v8): a `swiper-lazy` element with data-src plus a sibling preloader.
			// The transparent src prevents a broken-image glyph before Swiper swaps
			// in the real source. data-srcset lets Swiper pick a responsive size.
			$srcset = $attachment_id ? wp_get_attachment_image_srcset( $attachment_id, $args['size'] ) : '';

			return sprintf(
				'<img class="swiper-lazy bpfwe-post-thumbnail" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" data-src="%1$s"%3$s data-bpfwe-src="%1$s" alt="%2$s" decoding="async" /><div class="swiper-lazy-preloader"></div>',
				esc_url( $url ),
				esc_attr( $alt ),
				$srcset ? ' data-srcset="' . esc_attr( $srcset ) . '"' : ''
			);
		}

		$loading_attrs = $args['eager']
			? array(
				'loading'       => 'eager',
				'fetchpriority' => 'high',
			)
			: array( 'loading' => 'lazy' );

		// A known attachment gives us srcset / sizes / width / height for free.
		if ( $attachment_id ) {
			return wp_get_attachment_image(
				$attachment_id,
				$args['size'],
				false,
				array_merge(
					array(
						'class'          => 'bpfwe-post-thumbnail',
						'alt'            => $alt,
						'decoding'       => 'async',
						'data-bpfwe-src' => $url,
					),
					$loading_attrs
				)
			);
		}

		$extra = '';
		foreach ( $loading_attrs as $key => $value ) {
			$extra .= sprintf( ' %s="%s"', esc_attr( $key ), esc_attr( $value ) );
		}

		return sprintf(
			'<img class="bpfwe-post-thumbnail" src="%1$s" data-bpfwe-src="%1$s" alt="%2$s" decoding="async"%3$s />',
			esc_url( $url ),
			esc_attr( $alt ),
			$extra
		);
	}

	/**
	 * Retrieves a list of public post types that can be displayed in navigation menus.
	 *
	 * @return array Options array of post types.
	 */
	public static function bpfwe_get_post_types() {
		$post_lists = [];

		$post_type_args = array(
			'public'            => true,
			'show_in_nav_menus' => true,
		);

		$post_types        = get_post_types( $post_type_args, 'objects' );
		$post_lists['any'] = 'Any';

		foreach ( $post_types as $post_type ) {
			$post_lists[ $post_type->name ] = $post_type->labels->singular_name;
		}

		return $post_lists;
	}

	/**
	 * Retrieves a list of posts from a given custom post type.
	 *
	 * @param string $cpt             Custom post type slug.
	 * @param int    $posts_per_page Number of posts to retrieve.
	 * @return array Options array of post titles.
	 */
	public static function bpfwe_get_post_list( $cpt = 'post', $posts_per_page = 20 ) {
		$options = [];

		$list = get_posts(
			array(
				'post_type'      => $cpt,
				'posts_per_page' => $posts_per_page,
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $list ) && ! is_wp_error( $list ) ) {
			foreach ( $list as $post_id ) {
				$options[ $post_id ] = esc_html( get_the_title( $post_id ) );
			}
		}

		return $options;
	}

	/**
	 * Registers a custom query variable for an Elementor widget.
	 *
	 * @param string $widget_id Widget ID.
	 * @param string $query_var Query variable name.
	 */
	public static function register_custom_query_var( $widget_id, $query_var ) {
		add_filter(
			'elementor/query/get/query_vars',
			function ( $query_vars ) use ( $widget_id, $query_var ) {
				$query_vars[] = $query_var . '_' . $widget_id;
				return $query_vars;
			}
		);
	}

	/**
	 * Retrieves the rendered HTML for an Elementor icon.
	 *
	 * @param string $icon Icon name.
	 * @return string|false The rendered icon HTML or false if no icon.
	 */
	public static function bpfwe_get_icons( $icon = '' ) {
		if ( ! empty( $icon ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon( $icon, [ 'aria-hidden' => 'true' ] );
			return ob_get_clean();
		} else {
			return false;
		}
	}

	/**
	 * Retrieves a list of Elementor templates.
	 *
	 * @return array Options array of Elementor templates.
	 */
	public static function get_elementor_templates() {
		$args                = array(
			'post_type'   => 'elementor_library',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		);
		$elementor_templates = get_posts( $args );
		$options             = [ '' => esc_html__( 'Select...', 'better-post-filter-widgets-for-elementor' ) ];

		if ( ! empty( $elementor_templates ) ) {
			foreach ( $elementor_templates as $elementor_template ) {
				if ( is_object( $elementor_template ) ) {
					$options[ $elementor_template->ID ] = $elementor_template->post_title;
				}
			}
		}

		return $options;
	}

	/**
	 * Retrieves a list of all WordPress user roles.
	 *
	 * @return array Options array of user roles.
	 */
	public static function get_all_user_roles() {
		$roles   = wp_roles()->get_names();
		$options = array();

		if ( empty( $roles ) ) {
			// Handle the case where roles are not available.
			return [];
		}

		foreach ( $roles as $role_key => $role_name ) {
			$options[ $role_key ] = $role_name;
		}

		return $options;
	}

	/**
	 * Retrieves a list of all user meta keys for the current user.
	 *
	 * @return array|null Options array of user meta keys or null if no data is found.
	 */
	public static function get_all_user_meta_keys() {
		$sample_user_id = get_current_user_ID();
		$user_meta_data = get_user_meta( $sample_user_id );

		if ( empty( $user_meta_data ) ) {
			return;
		}

		$options = [
			'' => esc_html__( 'Select...', 'better-post-filter-widgets-for-elementor' ),
		];

		foreach ( $user_meta_data as $key => $value ) {
			$options[ $key ] = $key;
		}

		return $options;
	}

	/**
	 * Returns a human-readable string for time elapsed.
	 *
	 * @param string $datetime The datetime string to compare.
	 * @param bool   $full     Whether to display the full elapsed time.
	 * @return string The time elapsed string.
	 */
	public static function time_elapsed_string( $datetime, $full = false ) {
		$now  = new \DateTime();
		$ago  = new \DateTime( $datetime );
		$diff = $now->diff( $ago );

		$weeks    = (int) floor( $diff->d / 7 );
		$diff->d -= $weeks * 7;

		$units = [
			'y' => [ __( 'year', 'better-post-filter-widgets-for-elementor' ), __( 'years', 'better-post-filter-widgets-for-elementor' ) ],
			'm' => [ __( 'month', 'better-post-filter-widgets-for-elementor' ), __( 'months', 'better-post-filter-widgets-for-elementor' ) ],
			'w' => [ __( 'week', 'better-post-filter-widgets-for-elementor' ), __( 'weeks', 'better-post-filter-widgets-for-elementor' ) ],
			'd' => [ __( 'day', 'better-post-filter-widgets-for-elementor' ), __( 'days', 'better-post-filter-widgets-for-elementor' ) ],
			'h' => [ __( 'hour', 'better-post-filter-widgets-for-elementor' ), __( 'hours', 'better-post-filter-widgets-for-elementor' ) ],
			'i' => [ __( 'minute', 'better-post-filter-widgets-for-elementor' ), __( 'minutes', 'better-post-filter-widgets-for-elementor' ) ],
			's' => [ __( 'second', 'better-post-filter-widgets-for-elementor' ), __( 'seconds', 'better-post-filter-widgets-for-elementor' ) ],
		];

		$string_values = [];
		foreach ( $units as $k => $labels ) {
			$count = ( 'w' === $k ) ? $weeks : $diff->$k;
			if ( $count ) {
				$string_values[ $k ] = $count . ' ' . ( 1 === $count ? $labels[0] : $labels[1] );
			}
		}

		if ( ! $full ) {
			$string_values = array_slice( $string_values, 0, 1 );
		}

		if ( ! $string_values ) {
			return __( 'just now', 'better-post-filter-widgets-for-elementor' );
		}

		return sprintf(
			/* translators: %s: time difference, e.g. "3 minutes" */
			__( '%s ago', 'better-post-filter-widgets-for-elementor' ),
			implode( ', ', $string_values )
		);
	}

	/**
	 * Sanitizes a text input and strips any unsafe tags and attributes, but allows SVG.
	 *
	 * @param string $input The input string.
	 * @return string Sanitized input.
	 */
	public static function sanitize_and_escape_svg_input( $input ) {
		static $allowed_html = null;

		if ( null === $allowed_html ) {
			// SVG tags get the same global attributes as the post tags, so icon classes and aria-hidden survive.
			$global = [ 'class' => [], 'id' => [], 'style' => [], 'role' => [], 'aria-hidden' => [], 'aria-label' => [], 'aria-labelledby' => [], 'data-*' => [] ];
			$paint  = [ 'fill' => [], 'fill-rule' => [], 'fill-opacity' => [], 'stroke' => [], 'stroke-width' => [], 'stroke-linecap' => [], 'stroke-linejoin' => [], 'stroke-opacity' => [], 'clip-rule' => [], 'clip-path' => [], 'opacity' => [], 'transform' => [] ];
			$svg    = [
				'svg'            => [ 'xmlns' => [], 'width' => [], 'height' => [], 'viewbox' => [], 'preserveaspectratio' => [], 'focusable' => [], 'x' => [], 'y' => [] ],
				'g'              => [],
				'title'          => [],
				'defs'           => [],
				'path'           => [ 'd' => [] ],
				'circle'         => [ 'cx' => [], 'cy' => [], 'r' => [] ],
				'ellipse'        => [ 'cx' => [], 'cy' => [], 'rx' => [], 'ry' => [] ],
				'rect'           => [ 'x' => [], 'y' => [], 'width' => [], 'height' => [], 'rx' => [], 'ry' => [] ],
				'line'           => [ 'x1' => [], 'y1' => [], 'x2' => [], 'y2' => [] ],
				'polygon'        => [ 'points' => [] ],
				'polyline'       => [ 'points' => [] ],
				'text'           => [ 'x' => [], 'y' => [], 'dx' => [], 'dy' => [], 'font-size' => [], 'font-family' => [], 'text-anchor' => [] ],
				'tspan'          => [ 'x' => [], 'y' => [], 'dx' => [], 'dy' => [], 'font-size' => [], 'font-family' => [] ],
				'clippath'       => [ 'clippathunits' => [] ],
				'lineargradient' => [ 'x1' => [], 'y1' => [], 'x2' => [], 'y2' => [], 'gradientunits' => [], 'gradienttransform' => [] ],
				'radialgradient' => [ 'cx' => [], 'cy' => [], 'r' => [], 'fx' => [], 'fy' => [], 'gradientunits' => [], 'gradienttransform' => [] ],
				'stop'           => [ 'offset' => [], 'stop-color' => [], 'stop-opacity' => [] ],
			];

			foreach ( $svg as $tag => $attributes ) {
				$svg[ $tag ] = array_merge( $global, $paint, $attributes );
			}

			$allowed_html = array_merge( wp_kses_allowed_html( 'post' ), $svg );
		}

		return wp_kses( $input, $allowed_html );
	}

	/**
	 * Retrieves Elementor's breakpoints array for responsive settings.
	 *
	 * @return array Elementor breakpoints.
	 */
	public static function get_elementor_breakpoints() {
		if ( \Elementor\Plugin::$instance ) {
			$breakpoints_manager = \Elementor\Plugin::$instance->breakpoints;

			if ( $breakpoints_manager ) {
				$breakpoints           = $breakpoints_manager->get_breakpoints();
				$breakpoint_labels     = [];
				$breakpoint_labels[''] = __( 'None', 'better-post-filter-widgets-for-elementor' );

				foreach ( $breakpoints as $key => $breakpoint ) {
					$label                       = $breakpoint->get_label();
					$value                       = $breakpoint->get_value();
					$breakpoint_labels[ $value ] = $value . 'px';
				}

				return $breakpoint_labels;
			}
		}

		return [];
	}

	/**
	 * Determine if a meta is ACF.
	 *
	 * @param string $meta_key The meta key.
	 * @return true or false.
	 */
	public static function is_acf_field( $meta_key ) {
		return function_exists( 'get_field_object' ) && get_field_object( $meta_key ) !== false;
	}

	/**
	 * Get the author of the Elementor document currently being rendered.
	 *
	 * @return int Author ID, or 0 when unknown.
	 */
	public static function get_rendering_author_id() {
		$post = null;

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
			$document = \Elementor\Plugin::$instance->documents->get_current();
			if ( $document ) {
				$post = $document->get_post();
			}
		}

		if ( ! $post ) {
			$post = get_post();
		}

		// No content context (e.g. editor AJAX): judge the user making the request.
		return $post ? (int) $post->post_author : get_current_user_id();
	}

	/**
	 * Whether the author of the rendered content may read any data source in dynamic tags.
	 *
	 * Authors without unfiltered_html or manage_options (e.g. Contributors) are limited
	 * so their tags cannot print site options or other users' private data.
	 *
	 * @return bool
	 */
	public static function is_trusted_tag_author() {
		static $cache = [];

		$author_id = self::get_rendering_author_id();

		if ( ! isset( $cache[ $author_id ] ) ) {
			// Content with no known author comes from imports or code, never from a limited user.
			$cache[ $author_id ] = ! $author_id || ! get_userdata( $author_id ) || user_can( $author_id, 'unfiltered_html' ) || user_can( $author_id, 'manage_options' );
		}

		return $cache[ $author_id ];
	}

	/**
	 * Remove the plugin's pager classes from markup written by limited authors.
	 *
	 * @param string $html Markup already passed through wp_kses_post().
	 * @return string
	 */
	public static function strip_reserved_classes( $html ) {
		if ( self::is_trusted_tag_author() || ! class_exists( '\WP_HTML_Tag_Processor' ) || false === stripos( $html, 'class' ) ) {
			return $html;
		}

		$reserved  = [ 'pagination', 'pagination-filter', 'page-numbers', 'next', 'prev', 'load-more', 'load-more-filter', 'bpfwe-load-more-anchor' ];
		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag() ) {
			if ( null === $processor->get_attribute( 'class' ) ) {
				continue;
			}
			foreach ( $reserved as $class_name ) {
				$processor->remove_class( $class_name );
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Keep profile text from running as a shortcode when the profile owner cannot write one.
	 *
	 * Output from Elementor goes through the_content, so square brackets in a name or bio
	 * would be parsed by do_shortcode(). Users who can edit posts already write shortcodes
	 * freely, so their text is left alone.
	 *
	 * Hex entities are deliberate: do_shortcode() turns "&#91;" back into a bracket when it
	 * finishes, block themes run it a second time on the whole template, and since WordPress 7
	 * wp_kses_post() rewrites "&#091;" to "&#91;". "&#x5B;" survives all of these and still
	 * displays as a bracket.
	 *
	 * @param mixed $value   Profile value, already escaped or passed through wp_kses_post().
	 * @param int   $user_id ID of the user the value belongs to.
	 * @return mixed
	 */
	public static function protect_profile_text( $value, $user_id ) {
		if ( ! is_string( $value ) || ( false === strpos( $value, '[' ) && false === strpos( $value, ']' ) ) ) {
			return $value;
		}

		if ( $user_id && user_can( $user_id, 'edit_posts' ) ) {
			return $value;
		}

		return str_replace( [ '[', ']' ], [ '&#x5B;', '&#x5D;' ], $value );
	}

	/**
	 * Whether a dynamic tag may read site options.
	 *
	 * @return bool
	 */
	public static function tag_can_read_options() {
		return self::is_trusted_tag_author();
	}

	/**
	 * Whether a dynamic tag may read meta from the given post.
	 *
	 * @param int    $post_id Post ID, 0 for the current post.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	public static function tag_can_read_post( $post_id, $key = '' ) {
		if ( self::is_trusted_tag_author() ) {
			return true;
		}

		$author_id = self::get_rendering_author_id();
		$target_id = $post_id ? $post_id : get_the_ID();

		if ( $target_id && $author_id && user_can( $author_id, 'edit_post', $target_id ) ) {
			return true;
		}

		// Limited authors only get public meta of posts they cannot edit.
		if ( '' !== (string) $key && is_protected_meta( $key, 'post' ) ) {
			return false;
		}

		return ! $post_id || is_post_publicly_viewable( $post_id );
	}

	/**
	 * Whether a dynamic tag may read the given field of a user.
	 *
	 * Limited authors get their own data, the viewer's own data, and public profile fields of others.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Field or meta key.
	 * @return bool
	 */
	public static function tag_can_read_user_field( $user_id, $key ) {
		$key = strtolower( (string) $key );

		// get_the_author_meta() maps 'pass' and 'activation_key' to the user_ columns.
		if ( in_array( $key, [ 'user_pass', 'pass', 'user_activation_key', 'activation_key', 'session_tokens', '_application_passwords' ], true ) ) {
			return false;
		}

		if ( self::is_trusted_tag_author() ) {
			return true;
		}

		if ( is_protected_meta( $key, 'user' ) ) {
			return false;
		}

		$user_id = (int) $user_id;
		if ( $user_id && ( self::get_rendering_author_id() === $user_id || get_current_user_id() === $user_id ) ) {
			return true;
		}

		$public_keys = [ 'id', 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'user_url', 'url', 'user_nicename', 'profile_url' ];

		return in_array( $key, $public_keys, true );
	}

	/**
	 * Whether a field-source dynamic tag (post, tax, user, author, theme) may read its value.
	 *
	 * @param string $source    Field source setting.
	 * @param int    $object_id Post or user ID the source resolves to, 0 for the current one.
	 * @param string $key       Field or meta key.
	 * @return bool
	 */
	public static function tag_can_read_source( $source, $object_id, $key ) {
		switch ( $source ) {
			case 'theme':
				return self::tag_can_read_options();
			case 'post':
				return self::tag_can_read_post( $object_id, $key );
			case 'user':
			case 'author':
				return self::tag_can_read_user_field( $object_id, $key );
			default:
				return true;
		}
	}

	/**
	 * Check whether an ACF field stores its value as a serialized PHP array.
	 *
	 * ACF checkbox fields always serialize, and select fields serialize when
	 * "Allow Multiple Values" is enabled. Knowing this at query time lets us
	 * switch from an equality comparison to a LIKE search on the serialized string.
	 *
	 * @param string $meta_key The ACF field name (not the field_XXXX key).
	 * @return bool True when the field stores arrays in wp_postmeta.
	 */
	public static function acf_field_uses_serialized_storage( $meta_key ) {
		if ( ! function_exists( 'acf_get_field' ) ) {
			return false;
		}

		// Use acf_get_field() instead of get_field_object() -- the latter requires
		// a post ID context to resolve by field name and returns false without one.
		$field = acf_get_field( $meta_key );

		if ( ! $field || empty( $field['type'] ) ) {
			return false;
		}

		if ( 'checkbox' === $field['type'] ) {
			return true;
		}

		if ( 'select' === $field['type'] && ! empty( $field['multiple'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Format a meta value based on given format type and options.
	 *
	 * @param mixed  $value  The raw meta value.
	 * @param string $format The format type ('none', 'date', 'number', 'text', 'custom_pattern').
	 * @param array  $args   Optional. Additional formatting options depending on $format.
	 *                       For 'date': ['date_format' => string].
	 *                       For 'time': ['time_format' => string].
	 *                       For 'number': ['decimals' => int, 'suffix' => string].
	 *                       For 'text': ['text_case' => string].
	 *                       For 'custom_pattern': ['pattern' => string].
	 *                       For 'custom_format': ['custom_format_string' => string].
	 * @return string Formatted value.
	 */
	public static function format_meta_value( $value, $format = 'none', $args = [] ) {
		// Bail on non-scalar inputs.
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		switch ( $format ) {
			case 'date':
				$timestamp = false;
				if ( is_numeric( $value ) ) {
					// Handle ACF date stored as YYYYMMDD string (8 digits).
					if ( preg_match( '/^\d{8}$/', $value ) ) {
						$year      = substr( $value, 0, 4 );
						$month     = substr( $value, 4, 2 );
						$day       = substr( $value, 6, 2 );
						$timestamp = strtotime( "$year-$month-$day" );
					} else {
						$timestamp = (int) $value;
					}
				} else {
					$timestamp = strtotime( $value );
				}

				$date_format = ! empty( $args['date_format'] ) ? $args['date_format'] : get_option( 'date_format' );

				if ( false !== $timestamp ) {
					return date_i18n( $date_format, $timestamp );
				}
				return $value;

			case 'time':
				$time_format = ! empty( $args['time_format'] ) ? $args['time_format'] : get_option( 'time_format' );

				if ( 'dur_hm' === $time_format || 'dur_hms' === $time_format ) {
					$total_minutes = (int) $value;
					$hours         = (int) floor( $total_minutes / 60 );
					$minutes       = $total_minutes % 60;
					if ( 'dur_hms' === $time_format ) {
						return sprintf( '%dhrs %dmin', $hours, $minutes );
					}
					return sprintf( '%dh %dm', $hours, $minutes );
				}

				$timestamp = false;
				if ( is_numeric( $value ) ) {
					$timestamp = (int) $value;
				} else {
					$timestamp = strtotime( $value );
				}
				if ( false !== $timestamp ) {
					return date_i18n( $time_format, $timestamp );
				}
				return $value;

			case 'number':
				$decimals = isset( $args['decimals'] ) ? (int) $args['decimals'] : 0;
				$suffix   = isset( $args['suffix'] ) ? $args['suffix'] : '';

				$number    = floatval( $value );
				$formatted = number_format_i18n( $number, $decimals );
				return $formatted . ( '' !== $suffix ? ' ' . $suffix : '' );

			case 'text':
				$text_case = isset( $args['text_case'] ) ? $args['text_case'] : 'as_is';

				switch ( $text_case ) {
					case 'uppercase':
						return strtoupper( $value );
					case 'lowercase':
						return strtolower( $value );
					case 'capitalize':
						return ucwords( strtolower( $value ) );
					case 'as_is':
					default:
						return $value;
				}

			case 'custom_pattern':
				$pattern = isset( $args['pattern'] ) ? $args['pattern'] : '#VALUE#';
				return str_replace( '#VALUE#', esc_html( $value ), $pattern );

			case 'custom_format':
				$format_string = ! empty( $args['custom_format_string'] ) ? $args['custom_format_string'] : '';
				if ( '' === $format_string ) {
					return $value;
				}
				$timestamp = false;
				if ( is_numeric( $value ) ) {
					if ( preg_match( '/^\d{8}$/', $value ) ) {
						$year      = substr( $value, 0, 4 );
						$month     = substr( $value, 4, 2 );
						$day       = substr( $value, 6, 2 );
						$timestamp = strtotime( "$year-$month-$day" );
					} else {
						$timestamp = (int) $value;
					}
				} else {
					$timestamp = strtotime( $value );
				}
				if ( false !== $timestamp ) {
					return date_i18n( $format_string, $timestamp );
				}
				return $value;

			case 'boolean':
				$format     = isset( $args['boolean_format'] ) ? $args['boolean_format'] : 'yes_no';
				$normalized = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );

				if ( null === $normalized ) {
					return $value;
				}

				switch ( $format ) {
					case 'true_false':
						$formatted = $normalized ? esc_html__( 'True', 'better-post-filter-widgets-for-elementor' ) : esc_html__( 'False', 'better-post-filter-widgets-for-elementor' );
						break;

					case 'custom':
						$true_label  = isset( $args['boolean_true_label'] ) && '' !== $args['boolean_true_label'] ? $args['boolean_true_label'] : esc_html__( 'Yes', 'better-post-filter-widgets-for-elementor' );
						$false_label = isset( $args['boolean_false_label'] ) && '' !== $args['boolean_false_label'] ? $args['boolean_false_label'] : esc_html__( 'No', 'better-post-filter-widgets-for-elementor' );

						$formatted = $normalized ? $true_label : $false_label;
						break;

					case 'yes_no':
					default:
						$formatted = $normalized ? esc_html__( 'Yes', 'better-post-filter-widgets-for-elementor' ) : esc_html__( 'No', 'better-post-filter-widgets-for-elementor' );
						break;
				}

				return $formatted;

			case 'none':
			default:
				return $value;
		}
	}

	/**
	 * Prepare all HTML attributes for a post widget: wrapper, inner wrapper, and post.
	 *
	 * @param string                 $query_id  Unique query ID for the widget.
	 * @param \Elementor\Widget_Base $widget    The widget instance.
	 * @param array                  $defaults  Optional default attributes to merge.
	 *
	 * @return array {
	 *     @type array $wrapper       Outer wrapper attributes ['class' => '', 'attributes' => '']
	 *     @type array $wrapper_inner Inner wrapper attributes ['class' => '', 'attributes' => '']
	 *     @type array $post          Post container attributes ['class' => '', 'attributes' => '']
	 * }
	 */
	public static function bpfwe_prepare_post_widget_attributes( $query_id, $widget, $defaults = array() ) {
		if ( empty( $query_id ) || ! is_string( $query_id ) ) {
			$query_id = 'default';
		}
		if ( ! $widget instanceof \Elementor\Widget_Base ) {
			return [
				'wrapper'       => [
					'class'      => '',
					'attributes' => '',
				],
				'wrapper_inner' => [
					'class'      => '',
					'attributes' => '',
				],
				'post'          => [
					'class'      => '',
					'attributes' => '',
				],
			];
		}
		$defaults = is_array( $defaults ) ? $defaults : [];

		// Prepare attributes for each component.
		// Priority: Loop (global) -> Query-specific. Both hooks are chained
		// against the same raw attribute array (see bpfwe_prepare_attributes()),
		// so the query-specific filter builds on top of whatever the loop
		// filter contributed instead of silently replacing it. Formatting
		// the loop and query-specific results into strings separately and
		// then array_merge()-ing them would let the second string simply
		// overwrite the first on the shared "class"/"attributes" keys,
		// discarding the loop hook's output even when the query-specific
		// hook added nothing.
		$attributes = [
			'wrapper'       => self::bpfwe_prepare_attributes(
				[ 'bpfwe/post_wrapper_attr/loop', "bpfwe/post_wrapper_attr/{$query_id}" ],
				$widget,
				'wrapper',
				$defaults
			),
			'wrapper_inner' => self::bpfwe_prepare_attributes(
				[ 'bpfwe/post_wrapper_inner_attr/loop', "bpfwe/post_wrapper_inner_attr/{$query_id}" ],
				$widget,
				'wrapper_inner',
				$defaults
			),
			'post'          => self::bpfwe_prepare_attributes(
				[ 'bpfwe/post_attr/loop', "bpfwe/post_attr/{$query_id}" ],
				$widget,
				'post',
				$defaults
			),
		];

		// Ensure each component has valid attributes.
		foreach ( $attributes as $key => $attr ) {
			if ( ! isset( $attr['class'] ) || ! isset( $attr['attributes'] ) ) {
				$attributes[ $key ] = [
					'class'      => '',
					'attributes' => '',
				];
			}
		}

		return $attributes;
	}

	/**
	 * Prepare HTML attributes for wrapper or post containers.
	 *
	 * Accepts either a single filter hook name or an ordered list of them
	 * (e.g. the "loop" global hook followed by a query-specific hook). When
	 * multiple hook names are given, they are chained against the same raw
	 * structured array, each one receiving the previous hook's output as its
	 * starting point, so a later hook can add to what an earlier hook set
	 * (e.g. append another class) instead of replacing it outright. The
	 * array is only converted to the final class/attributes strings once,
	 * after every hook has had a chance to run.
	 *
	 * @param string|string[]        $filter_names One filter hook name, or an ordered array of them
	 *                                              (e.g. ['bpfwe/post_wrapper_attr/loop', 'bpfwe/post_wrapper_attr/query_id']).
	 * @param \Elementor\Widget_Base $widget The widget instance.
	 * @param string                 $context Optional. Context string passed to filter (e.g. 'wrapper' or 'post').
	 * @param array                  $defaults Optional. Default attributes to start with.
	 *
	 * @return array {
	 *     @type string $class       Final class attribute string.
	 *     @type string $attributes  Final key/value attribute string (escaped).
	 * }
	 */
	public static function bpfwe_prepare_attributes( $filter_names, $widget, $context = '', $defaults = array() ) {
		$filter_names = array_filter( (array) $filter_names, 'is_string' );

		if ( empty( $filter_names ) ) {
			return [
				'class'      => '',
				'attributes' => '',
			];
		}
		if ( ! $widget instanceof \Elementor\Widget_Base ) {
			return [
				'class'      => '',
				'attributes' => '',
			];
		}
		$defaults = is_array( $defaults ) ? $defaults : [];

		$defaults = wp_parse_args(
			$defaults,
			array(
				'class' => array(),
			)
		);

		// Chain every filter in order against the same raw structured
		// array. Each hook receives the previous hook's output as $attributes,
		// so hooks that add a class or attribute build on one another
		// instead of one wiping out the other.
		$attributes = $defaults;
		foreach ( $filter_names as $filter_name ) {
			if ( empty( $filter_name ) ) {
				continue;
			}
			$attributes = apply_filters(
				$filter_name,
				$attributes,
				$widget,
				$context
			);
		}

		// Merge classes into a string.
		$class_attr = '';
		if ( ! empty( $attributes['class'] ) ) {
			$class_array = (array) $attributes['class'];
			$class_attr  = esc_attr( implode( ' ', array_filter( $class_array ) ) );
		}

		// Build other attributes.
		$other_attrs = '';
		foreach ( $attributes as $key => $value ) {
			if ( 'class' === $key || '' === $value ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$value = implode( ' ', array_filter( $value ) );
			}
			$other_attrs .= sprintf( ' %s="%s"', esc_attr( $key ), esc_attr( $value ) );
		}

		return array(
			'class'      => $class_attr,
			'attributes' => $other_attrs,
		);
	}

	/**
	 * Get terms with query ID support and filter injection.
	 *
	 * @param array                  $args      Arguments to pass to get_terms().
	 * @param string                 $query_id  Unique query ID to scope the filter.
	 * @param \Elementor\Widget_Base $widget   The widget instance or context object.
	 *
	 * @return WP_Term[]|int[]|WP_Error Array of terms, term IDs, or WP_Error if invalid.
	 */
	public static function bpfwe_get_terms( $args, $query_id = '', $widget = null ) {
		$args = wp_parse_args(
			$args,
			array(
				'fields'            => 'all',
				'hide_empty'        => true,
				'update_meta_cache' => false,
			)
		);

		if ( ! empty( $query_id ) ) {
			$args['bpfwe_query_id'] = sanitize_key( $query_id );

			$args = apply_filters(
				"bpfwe/get_terms_args/{$args['bpfwe_query_id']}",
				$args,
				$widget
			);
		}

		return get_terms( $args );
	}
}
