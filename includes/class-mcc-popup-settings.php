<?php
/**
 * Popup settings: defaults, allowed choices, sanitising and human readable summaries.
 *
 * Every popup keeps all of its settings in ONE post meta row (an array), so the
 * admin screen, the saver and the front-end all read the same, fully
 * normalised structure.
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

class MCC_Popup_Settings {

	/**
	 * Default value for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// On / off switch (popups saved before this setting existed stay on).
			'enabled'             => 1,
			// Content.
			'type'                => 'image',
			'image_source'        => 'media',
			'image_id'            => 0,
			'mobile_image_id'     => 0,
			'image_alt'           => '',
			'link_source'         => 'manual',
			'link_url'            => '',
			'link_new_tab'        => 0,
			'acf_image_field'     => '',
			'acf_mobile_field'    => '',
			'acf_link_field'      => '',
			'acf_location'        => 'current',
			'acf_post_id'         => '',
			'shortcode'           => '',
			'allow_acf_shortcode' => 0,
			// Trigger & frequency.
			'trigger'             => 'delay',
			'delay'               => 3,
			'exit_fallback'       => 0,
			'scroll_percent'      => 40,
			'click_selector'      => '',
			'freq'                => 'session',
			'freq_days'           => 7,
			'stop_after_click'    => 1,
			// Display rules.
			'show_on'             => 'all',
			'post_types'          => array(),
			'include_ids'         => array(),
			'exclude_ids'         => array(),
			'exclude_urls'        => '',
			'visibility'          => 'all',
			'device'              => 'all',
			'acf_cond_enabled'    => 0,
			'acf_cond_field'      => '',
			'acf_cond_location'   => 'current',
			'acf_cond_post_id'    => '',
			'acf_cond_op'         => 'not_empty',
			'acf_cond_value'      => '',
			'start'               => '',
			'end'                 => '',
			// Appearance.
			'position'            => 'center',
			'width'               => 600,
			'width_unit'          => 'px',
			'max_width'           => 0,
			'mobile_width'        => 100,
			'mobile_width_unit'   => '%',
			'animation'           => 'fade',
			'overlay'             => 1,
			'overlay_color'       => '#000000',
			'overlay_opacity'     => 60,
			'mobile_overlay_custom'  => 0,
			'mobile_overlay_color'   => '#000000',
			'mobile_overlay_opacity' => 60,
			'close_overlay'       => 1,
			'close_esc'           => 1,
			'close_style'         => 'inside',
			'radius'              => 8,
			'bg_color'            => '#ffffff',
			'padding'             => 24,
			'custom_class'        => '',
		);
	}

	/**
	 * Allowed values (value => label) for every "pick one" setting.
	 *
	 * @param string $key Setting key.
	 * @return array
	 */
	public static function choices( $key ) {
		$units = array(
			'px' => __( 'px (fixed)', 'mcc-popup' ),
			'%'  => __( '% of screen', 'mcc-popup' ),
			'vw' => __( 'vw (viewport width)', 'mcc-popup' ),
		);

		$locations = array(
			'current' => __( 'The page being viewed', 'mcc-popup' ),
			'option'  => __( 'ACF Options page', 'mcc-popup' ),
			'custom'  => __( 'A specific post / ACF ID…', 'mcc-popup' ),
		);

		$all = array(
			'type'              => array(
				'image'     => __( 'Image (with optional link)', 'mcc-popup' ),
				'shortcode' => __( 'Shortcode / HTML', 'mcc-popup' ),
			),
			'image_source'      => array(
				'media' => __( 'Media Library', 'mcc-popup' ),
				'acf'   => __( 'ACF field (dynamic)', 'mcc-popup' ),
			),
			'link_source'       => array(
				'manual' => __( 'Type a URL', 'mcc-popup' ),
				'acf'    => __( 'ACF field (dynamic)', 'mcc-popup' ),
			),
			'width_unit'        => $units,
			'mobile_width_unit' => $units,
			'acf_location'      => $locations,
			'acf_cond_location' => $locations,
			'trigger'           => array(
				'delay'  => __( 'After a delay', 'mcc-popup' ),
				'scroll' => __( 'After scrolling down', 'mcc-popup' ),
				'exit'   => __( 'Exit intent (visitor is about to leave)', 'mcc-popup' ),
				'click'  => __( 'Only when a button / link is clicked', 'mcc-popup' ),
			),
			'freq'              => array(
				'always'  => __( 'Every page view', 'mcc-popup' ),
				'session' => __( 'Once per visit (browser tab session)', 'mcc-popup' ),
				'days'    => __( 'Once every N days', 'mcc-popup' ),
				'once'    => __( 'Only once, ever', 'mcc-popup' ),
			),
			'show_on'           => array(
				'all'      => __( 'Entire site', 'mcc-popup' ),
				'home'     => __( 'Front page only', 'mcc-popup' ),
				'selected' => __( 'Selected content only', 'mcc-popup' ),
			),
			'visibility'        => array(
				'all'        => __( 'Everyone', 'mcc-popup' ),
				'logged_out' => __( 'Logged-out visitors only', 'mcc-popup' ),
				'logged_in'  => __( 'Logged-in users only', 'mcc-popup' ),
			),
			'device'            => array(
				'all'     => __( 'All devices', 'mcc-popup' ),
				'desktop' => __( 'Desktop / tablet (768px and wider)', 'mcc-popup' ),
				'mobile'  => __( 'Mobile (under 768px)', 'mcc-popup' ),
			),
			'acf_cond_op'       => array(
				'not_empty'  => __( 'is not empty', 'mcc-popup' ),
				'empty'      => __( 'is empty', 'mcc-popup' ),
				'equals'     => __( 'equals', 'mcc-popup' ),
				'not_equals' => __( 'does not equal', 'mcc-popup' ),
				'contains'   => __( 'contains', 'mcc-popup' ),
			),
			'position'          => array(
				'center'       => __( 'Center', 'mcc-popup' ),
				'top'          => __( 'Top', 'mcc-popup' ),
				'bottom'       => __( 'Bottom', 'mcc-popup' ),
				'bottom-right' => __( 'Bottom right corner', 'mcc-popup' ),
				'bottom-left'  => __( 'Bottom left corner', 'mcc-popup' ),
			),
			'animation'         => array(
				'fade'  => __( 'Fade', 'mcc-popup' ),
				'slide' => __( 'Slide', 'mcc-popup' ),
				'zoom'  => __( 'Zoom', 'mcc-popup' ),
				'none'  => __( 'None', 'mcc-popup' ),
			),
			'close_style'       => array(
				'inside'  => __( 'Inside the popup', 'mcc-popup' ),
				'outside' => __( 'Overlapping the corner', 'mcc-popup' ),
			),
		);

		return isset( $all[ $key ] ) ? $all[ $key ] : array();
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @param int $post_id Popup post ID.
	 * @return array
	 */
	public static function get( $post_id ) {
		$saved = get_post_meta( $post_id, MCC_POPUP_META, true );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Turn raw (untrusted) form input into a clean settings array.
	 *
	 * @param array $in Raw input, already unslashed.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$out = array();
		$in  = is_array( $in ) ? $in : array();

		// Only "post_types" may be a list. Any other non-plain value (e.g. a crafted array) is dropped,
		// and so are unknown keys, so nothing unexpected is ever stored.
		foreach ( $in as $key => $value ) {
			if ( ! array_key_exists( $key, $d ) || ( 'post_types' !== $key && ! is_scalar( $value ) ) ) {
				unset( $in[ $key ] );
			}
		}
		if ( isset( $in['post_types'] ) ) {
			$in['post_types'] = array_filter( (array) $in['post_types'], 'is_scalar' );
		}

		// "Pick one" fields: must be one of the allowed values.
		$enum_keys = array(
			'type',
			'image_source',
			'link_source',
			'acf_location',
			'acf_cond_location',
			'trigger',
			'freq',
			'show_on',
			'visibility',
			'device',
			'acf_cond_op',
			'position',
			'animation',
			'close_style',
			'width_unit',
			'mobile_width_unit',
		);
		foreach ( $enum_keys as $key ) {
			// Units contain "%", which sanitize_key() would strip: compare the raw value instead.
			$value       = isset( $in[ $key ] ) ? ( in_array( $key, array( 'width_unit', 'mobile_width_unit' ), true ) ? trim( (string) $in[ $key ] ) : sanitize_key( $in[ $key ] ) ) : '';
			$out[ $key ] = array_key_exists( $value, self::choices( $key ) ) ? $value : $d[ $key ];
		}

		// Checkboxes.
		$bool_keys = array( 'enabled', 'link_new_tab', 'allow_acf_shortcode', 'stop_after_click', 'acf_cond_enabled', 'overlay', 'mobile_overlay_custom', 'close_overlay', 'close_esc' );
		foreach ( $bool_keys as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}

		// Numbers (min, max).
		$int_keys = array(
			'image_id'        => array( 0, PHP_INT_MAX ),
			'mobile_image_id' => array( 0, PHP_INT_MAX ),
			'delay'           => array( 0, 600 ),
			'exit_fallback'   => array( 0, 600 ),
			'scroll_percent'  => array( 1, 100 ),
			'freq_days'       => array( 1, 3650 ),
			'width'           => array( 10, 2000 ),
			'mobile_width'    => array( 10, 2000 ),
			'max_width'       => array( 0, 3000 ),
			'overlay_opacity' => array( 0, 100 ),
			'mobile_overlay_opacity' => array( 0, 100 ),
			'radius'          => array( 0, 100 ),
			'padding'         => array( 0, 120 ),
		);
		foreach ( $int_keys as $key => $range ) {
			$value       = isset( $in[ $key ] ) && is_numeric( $in[ $key ] ) ? (int) $in[ $key ] : $d[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		// Widths: px 100-2000, % and vw 10-100.
		foreach ( array( 'width' => 'width_unit', 'mobile_width' => 'mobile_width_unit' ) as $key => $unit_key ) {
			$out[ $key ] = 'px' === $out[ $unit_key ] ? max( 100, $out[ $key ] ) : min( 100, $out[ $key ] );
		}

		// Plain text.
		foreach ( array( 'image_alt', 'click_selector', 'acf_cond_value' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
		}

		// ACF field names / keys and IDs: letters, numbers, underscore, dash.
		foreach ( array( 'acf_image_field', 'acf_mobile_field', 'acf_link_field', 'acf_cond_field', 'acf_post_id', 'acf_cond_post_id' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $in[ $key ] ) : '';
		}

		// URL (absolute, relative, #anchor, mailto:, tel:).
		$out['link_url'] = isset( $in['link_url'] ) ? esc_url_raw( trim( (string) $in['link_url'] ) ) : '';

		// Shortcode / HTML: users without unfiltered_html get kses-filtered markup.
		$shortcode        = isset( $in['shortcode'] ) ? (string) $in['shortcode'] : '';
		$out['shortcode'] = current_user_can( 'unfiltered_html' ) ? $shortcode : wp_kses_post( $shortcode );

		// Colours.
		foreach ( array( 'overlay_color', 'mobile_overlay_color', 'bg_color' ) as $key ) {
			$color       = isset( $in[ $key ] ) ? sanitize_hex_color( (string) $in[ $key ] ) : '';
			$out[ $key ] = $color ? $color : $d[ $key ];
		}

		// Post types (only real, public ones).
		$public_types      = array_keys( get_post_types( array( 'public' => true ) ) );
		$types             = isset( $in['post_types'] ) ? array_map( 'sanitize_key', (array) $in['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $types, $public_types ) );

		// Picked posts.
		$out['include_ids'] = self::sanitize_ids( isset( $in['include_ids'] ) ? $in['include_ids'] : '' );
		$out['exclude_ids'] = self::sanitize_ids( isset( $in['exclude_ids'] ) ? $in['exclude_ids'] : '' );

		// URL fragments to exclude, one per line.
		$lines                = isset( $in['exclude_urls'] ) ? preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( $in['exclude_urls'] ) ) : array();
		$lines                = array_filter( array_map( 'trim', (array) $lines ), 'strlen' );
		$out['exclude_urls']  = implode( "\n", $lines );

		// Schedule (site time zone, "YYYY-MM-DDTHH:MM").
		foreach ( array( 'start', 'end' ) as $key ) {
			$value       = isset( $in[ $key ] ) ? trim( (string) $in[ $key ] ) : '';
			$out[ $key ] = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ? $value : '';
		}

		// CSS classes.
		$classes             = isset( $in['custom_class'] ) ? preg_split( '/\s+/', trim( (string) $in['custom_class'] ) ) : array();
		$out['custom_class'] = implode( ' ', array_filter( array_map( 'sanitize_html_class', (array) $classes ) ) );

		return $out;
	}

	/**
	 * "12, 40,abc" or array => array( 12, 40 ).
	 *
	 * @param string|array $value Raw IDs.
	 * @return int[]
	 */
	public static function sanitize_ids( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
	}

	/**
	 * Short description of when a popup opens (admin list).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function trigger_summary( $s ) {
		switch ( $s['trigger'] ) {
			case 'scroll':
				/* translators: %d: scroll percentage */
				return sprintf( __( 'After scrolling %d%%', 'mcc-popup' ), $s['scroll_percent'] );
			case 'exit':
				return __( 'Exit intent', 'mcc-popup' );
			case 'click':
				return __( 'On click', 'mcc-popup' );
			default:
				/* translators: %d: seconds */
				return sprintf( __( 'After %ds', 'mcc-popup' ), $s['delay'] );
		}
	}

	/**
	 * Short description of where a popup appears (admin list).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function where_summary( $s ) {
		if ( 'home' === $s['show_on'] ) {
			return __( 'Front page', 'mcc-popup' );
		}
		if ( 'selected' === $s['show_on'] ) {
			return __( 'Selected content', 'mcc-popup' );
		}
		return __( 'Entire site', 'mcc-popup' );
	}
}
