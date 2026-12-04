<?php
/**
 * Advanced Custom Fields (ACF) integration.
 *
 * Everything here degrades gracefully: when ACF is not active the helpers
 * return "nothing" and the popup is simply skipped (or the rule fails closed).
 *
 * What ACF gives the popup:
 *  - the popup IMAGE can come from an ACF field (current page, Options page or any ACF context);
 *  - the popup LINK can come from an ACF Link / URL / Page Link / Post Object field;
 *  - a DISPLAY RULE can check an ACF field ("only show when `promo_active` is true");
 *  - the [acf] shortcode works inside a popup, resolving against the page being viewed.
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

class MCC_Popup_ACF {

	/**
	 * Is ACF (free or Pro) loaded?
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'get_field' );
	}

	/**
	 * ACF version string, or ''.
	 *
	 * @return string
	 */
	public static function version() {
		return defined( 'ACF_VERSION' ) ? (string) ACF_VERSION : '';
	}

	/**
	 * Translate the admin "location" choice into an ACF post ID / context.
	 *
	 * @param string $location current|option|custom.
	 * @param string $custom   Custom context (123, term_5, user_2, my_options…).
	 * @return int|string|null Null when no sensible context exists.
	 */
	public static function context( $location, $custom = '' ) {
		if ( 'option' === $location ) {
			return 'option';
		}
		if ( 'custom' === $location ) {
			if ( '' === (string) $custom ) {
				return null;
			}
			return preg_match( '/^\d+$/', (string) $custom ) ? (int) $custom : (string) $custom;
		}
		return self::current_context();
	}

	/**
	 * ACF context for whatever the visitor is looking at.
	 *
	 * We never rely on ACF's "current post" because by the time the footer
	 * runs, the global $post can point at some other loop item.
	 *
	 * @return int|string|null
	 */
	public static function current_context() {
		$post_id = MCC_Popup_Compat::current_post_id();
		if ( $post_id ) {
			return $post_id;
		}

		$object = get_queried_object();
		if ( $object instanceof WP_Term ) {
			return $object->taxonomy . '_' . $object->term_id;
		}
		if ( $object instanceof WP_User ) {
			return 'user_' . $object->ID;
		}
		return null;
	}

	/**
	 * Read an ACF field.
	 *
	 * @param string          $field   Field name or key.
	 * @param int|string|null $context ACF post ID / context.
	 * @return mixed|null
	 */
	public static function get_value( $field, $context ) {
		if ( ! self::is_active() || '' === (string) $field || null === $context ) {
			return null;
		}
		return get_field( $field, $context );
	}

	/**
	 * Any ACF image return format (array, ID, URL) => array( 'id' => int, 'url' => string ) or null.
	 *
	 * @param mixed $value ACF value.
	 * @return array|null
	 */
	public static function normalize_image( $value ) {
		if ( is_array( $value ) ) {
			if ( isset( $value[0] ) ) { // Gallery: use the first image.
				return self::normalize_image( $value[0] );
			}
			$id = 0;
			if ( ! empty( $value['ID'] ) ) {
				$id = (int) $value['ID'];
			} elseif ( ! empty( $value['id'] ) ) {
				$id = (int) $value['id'];
			}
			if ( $id ) {
				return array(
					'id'  => $id,
					'url' => '',
				);
			}
			if ( ! empty( $value['url'] ) ) {
				return array(
					'id'  => 0,
					'url' => (string) $value['url'],
				);
			}
			return null;
		}

		if ( is_numeric( $value ) && (int) $value > 0 ) {
			return array(
				'id'  => (int) $value,
				'url' => '',
			);
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return array(
				'id'  => 0,
				'url' => trim( $value ),
			);
		}

		return null;
	}

	/**
	 * Any ACF link-ish value (Link array, URL, Page Link, Post Object, ID) => array( 'url', 'target' ) or null.
	 *
	 * @param mixed $value ACF value.
	 * @return array|null
	 */
	public static function normalize_link( $value ) {
		$url    = '';
		$target = '';

		if ( is_array( $value ) ) {
			if ( isset( $value[0] ) ) {
				return self::normalize_link( $value[0] );
			}
			$url    = isset( $value['url'] ) ? (string) $value['url'] : '';
			$target = isset( $value['target'] ) ? (string) $value['target'] : '';
		} elseif ( $value instanceof WP_Post ) {
			$url = (string) get_permalink( $value );
		} elseif ( $value instanceof WP_Term ) {
			$link = get_term_link( $value );
			$url  = is_wp_error( $link ) ? '' : (string) $link;
		} elseif ( is_numeric( $value ) && (int) $value > 0 ) {
			$url = (string) get_permalink( (int) $value );
		} elseif ( is_string( $value ) ) {
			$url = trim( $value );
		}

		if ( '' === $url ) {
			return null;
		}

		return array(
			'url'    => $url,
			'target' => $target,
		);
	}

	/**
	 * Evaluate the popup's ACF display rule.
	 *
	 * @param array $s Popup settings.
	 * @return bool True when the popup may be shown.
	 */
	public static function condition_passes( $s ) {
		if ( empty( $s['acf_cond_enabled'] ) ) {
			return true;
		}
		// The rule cannot be evaluated without ACF: stay hidden rather than show it unconditionally.
		if ( ! self::is_active() || '' === $s['acf_cond_field'] ) {
			return false;
		}

		$context = self::context( $s['acf_cond_location'], $s['acf_cond_post_id'] );
		if ( null === $context ) {
			return false;
		}

		$value   = get_field( $s['acf_cond_field'], $context );
		$strings = self::to_strings( $value );
		$wanted  = strtolower( trim( (string) $s['acf_cond_value'] ) );

		switch ( $s['acf_cond_op'] ) {
			case 'empty':
				return self::is_blank( $value );
			case 'equals':
				return in_array( $wanted, array_map( 'strtolower', $strings ), true );
			case 'not_equals':
				return ! in_array( $wanted, array_map( 'strtolower', $strings ), true );
			case 'contains':
				foreach ( $strings as $string ) {
					if ( '' !== $wanted && false !== stripos( $string, $wanted ) ) {
						return true;
					}
				}
				return false;
			case 'not_empty':
			default:
				return ! self::is_blank( $value );
		}
	}

	/**
	 * Is an ACF value "nothing"? (0 and "0" are real values, false/''/null/[] are not.)
	 *
	 * @param mixed $value ACF value.
	 * @return bool
	 */
	private static function is_blank( $value ) {
		return null === $value || false === $value || '' === $value || array() === $value;
	}

	/**
	 * Flatten any ACF value into comparable strings.
	 *
	 * @param mixed $value ACF value.
	 * @return string[]
	 */
	private static function to_strings( $value ) {
		if ( is_bool( $value ) ) {
			return array( $value ? '1' : '0' );
		}
		if ( $value instanceof WP_Post ) {
			return array( (string) $value->ID );
		}
		if ( is_scalar( $value ) ) {
			return array( trim( (string) $value ) );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		// Choice fields with "array" return format: array( 'value' => …, 'label' => … ).
		if ( isset( $value['value'] ) && ! is_array( $value['value'] ) ) {
			return array( trim( (string) $value['value'] ) );
		}
		if ( isset( $value['ID'] ) ) {
			return array( (string) $value['ID'] );
		}

		$out = array();
		foreach ( $value as $item ) {
			$out = array_merge( $out, self::to_strings( $item ) );
		}
		return $out;
	}

	/**
	 * Run a callback with ACF's [acf] shortcode switched on.
	 *
	 * Since ACF 6.3 the shortcode is OFF by default for new installs. The admin opts in
	 * per popup, and we only enable it while that popup's content is rendered - never
	 * site-wide.
	 *
	 * @param callable $callback What to run.
	 * @return mixed Whatever the callback returns.
	 */
	public static function with_shortcode_enabled( $callback ) {
		add_filter( 'acf/settings/enable_shortcode', '__return_true', 99 );
		try {
			return call_user_func( $callback );
		} finally {
			remove_filter( 'acf/settings/enable_shortcode', '__return_true', 99 );
		}
	}
}
