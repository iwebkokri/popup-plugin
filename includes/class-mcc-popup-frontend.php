<?php
/**
 * Front end: decide which popups apply to this request, print them in the footer and load assets.
 *
 * Design notes (compatibility):
 *  - Popups are printed on `wp_footer` at priority 5, i.e. AFTER the page (and any Bricks /
 *    Elementor output) is built but BEFORE WordPress prints the footer scripts/styles at
 *    priority 20. Any CSS/JS that a shortcode inside the popup enqueues therefore still loads.
 *  - Nothing is printed inside Bricks / Elementor editors or previews.
 *  - The popup script is plain JavaScript: Bricks does not load jQuery on the front end.
 *  - Frequency, device and trigger logic run in the browser, so full-page caching keeps working.
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

class MCC_Popup_Frontend {

	/**
	 * Popups to print on this request: array of array( 'post' => WP_Post, 's' => array, 'preview' => bool ).
	 *
	 * @var array|null
	 */
	private static $items = null;

	/**
	 * Guard against themes that call wp_footer() twice.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
		add_shortcode( 'mcc_popup_button', array( __CLASS__, 'button_shortcode' ) );
		add_shortcode( 'mcc_popup', array( __CLASS__, 'popup_shortcode' ) );
	}

	/**
	 * Is this popup switched ON and Published?
	 *
	 * @param int $id Popup ID.
	 * @return bool
	 */
	public static function is_live( $id ) {
		if ( MCC_POPUP_CPT !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return false;
		}
		$s = MCC_Popup_Settings::get( $id );
		return ! empty( $s['enabled'] );
	}

	/**
	 * [mcc_popup id="12"] - show this popup on the page where the shortcode is placed
	 * (in a post, a Bricks "Shortcode" element, an Elementor "Shortcode" widget…).
	 *
	 * The shortcode itself prints nothing: the popup is added to the page footer and opens with
	 * its own trigger. The ON/OFF switch, Published status, schedule and "Who sees it" still
	 * apply; the "Show on" / "Never show on" rules are replaced by the shortcode's placement.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function popup_shortcode( $atts ) {
		$a  = shortcode_atts( array( 'id' => 0 ), $atts, 'mcc_popup' );
		$id = absint( $a['id'] );
		if ( ! $id ) {
			return '';
		}

		// Inside Bricks / Elementor editors: show a visible placeholder instead of the popup.
		if ( MCC_Popup_Compat::is_builder_context() ) {
			/* translators: %d: popup ID */
			return '<div class="mcc-popup-placeholder" style="padding:10px 14px;border:1px dashed #999;font:13px/1.4 sans-serif;color:#555;">' . esc_html( sprintf( __( 'MCC Popup #%d - appears on the live page', 'mcc-popup' ), $id ) ) . '</div>';
		}

		if ( self::$rendered || ! self::is_live( $id ) ) {
			return '';
		}

		$items = self::collect();
		foreach ( $items as $item ) {
			if ( (int) $item['post']->ID === $id ) {
				return ''; // Already on this page through its display rules.
			}
		}

		$settings = MCC_Popup_Settings::get( $id );
		if ( ! self::is_eligible( $settings, false ) ) {
			return '';
		}

		self::$items[] = array(
			'post'    => get_post( $id ),
			's'       => $settings,
			'preview' => false,
		);
		self::load_assets(); // Content shortcodes run after wp_head: WordPress prints these in the footer.

		return '';
	}

	/* ---------------------------------------------------------------------
	 * Which popups?
	 * ------------------------------------------------------------------ */

	/**
	 * Collect the popups that apply to the current request (cached for the request).
	 *
	 * @return array
	 */
	private static function collect() {
		if ( null !== self::$items ) {
			return self::$items;
		}
		self::$items = array();

		if ( is_admin() || is_feed() || is_embed() || MCC_Popup_Compat::is_builder_context() ) {
			return self::$items;
		}

		// Admin preview: ?mcc_popup_preview=ID shows that one popup, ignoring rules, status and frequency.
		$preview_id = isset( $_GET['mcc_popup_preview'] ) ? absint( $_GET['mcc_popup_preview'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $preview_id ) {
			if ( MCC_POPUP_CPT === get_post_type( $preview_id ) && current_user_can( MCC_Popup_CPT::capability() ) && current_user_can( 'edit_post', $preview_id ) ) {
				self::$items[] = array(
					'post'    => get_post( $preview_id ),
					's'       => MCC_Popup_Settings::get( $preview_id ),
					'preview' => true,
				);
				return self::$items;
			}
		}

		/**
		 * Filter the query that loads live popups.
		 *
		 * @param array $args WP_Query / get_posts arguments.
		 */
		$args = apply_filters(
			'mcc_popup/query_args',
			array(
				'post_type'           => MCC_POPUP_CPT,
				'post_status'         => 'publish',
				'posts_per_page'      => 25,
				'orderby'             => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		foreach ( get_posts( $args ) as $post ) {
			$settings = MCC_Popup_Settings::get( $post->ID );
			if ( ! empty( $settings['enabled'] ) && self::is_eligible( $settings ) ) {
				self::$items[] = array(
					'post'    => $post,
					's'       => $settings,
					'preview' => false,
				);
			}
		}

		return self::$items;
	}

	/**
	 * Server-side display rules (schedule, visibility, where, ACF condition).
	 * Device and frequency are handled in the browser so cached pages stay correct.
	 *
	 * @param array $s     Popup settings.
	 * @param bool  $where Also apply the "Show on" / "Never show on" location rules.
	 * @return bool
	 */
	private static function is_eligible( $s, $where = true ) {
		// Schedule.
		$now   = time();
		$start = self::timestamp( $s['start'] );
		$end   = self::timestamp( $s['end'] );
		if ( ( $start && $now < $start ) || ( $end && $now > $end ) ) {
			return false;
		}

		// Who.
		if ( 'logged_in' === $s['visibility'] && ! is_user_logged_in() ) {
			return false;
		}
		if ( 'logged_out' === $s['visibility'] && is_user_logged_in() ) {
			return false;
		}

		if ( ! $where ) {
			return MCC_Popup_ACF::condition_passes( $s );
		}

		// Exclusions.
		$current = MCC_Popup_Compat::current_post_id();
		if ( $current && in_array( $current, (array) $s['exclude_ids'], true ) ) {
			return false;
		}
		if ( '' !== $s['exclude_urls'] ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			foreach ( explode( "\n", $s['exclude_urls'] ) as $needle ) {
				if ( '' !== $needle && false !== stripos( $uri, $needle ) ) {
					return false;
				}
			}
		}

		// Where.
		if ( 'home' === $s['show_on'] && ! is_front_page() ) {
			return false;
		}
		if ( 'selected' === $s['show_on'] ) {
			$match = $current && in_array( $current, (array) $s['include_ids'], true );
			if ( ! $match && ! empty( $s['post_types'] ) && is_singular( $s['post_types'] ) ) {
				$match = true;
			}
			if ( ! $match ) {
				return false;
			}
		}

		// ACF condition.
		return MCC_Popup_ACF::condition_passes( $s );
	}

	/**
	 * "YYYY-MM-DDTHH:MM" in the site time zone => Unix timestamp (0 when empty).
	 *
	 * @param string $value Stored date.
	 * @return int
	 */
	private static function timestamp( $value ) {
		if ( '' === (string) $value ) {
			return 0;
		}
		$date = date_create_immutable_from_format( 'Y-m-d\TH:i', $value, wp_timezone() );
		return $date ? $date->getTimestamp() : 0;
	}

	/* ---------------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------------ */

	public static function enqueue() {
		if ( self::collect() ) {
			self::load_assets();
		}
	}

	private static function load_assets() {
		wp_enqueue_style( 'mcc-popup', MCC_POPUP_URL . 'assets/css/frontend.css', array(), MCC_POPUP_VERSION );
		wp_enqueue_script(
			'mcc-popup',
			MCC_POPUP_URL . 'assets/js/frontend.js',
			array(),
			MCC_POPUP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Output
	 * ------------------------------------------------------------------ */

	public static function render() {
		if ( self::$rendered ) {
			return;
		}
		$items = self::collect();
		if ( ! $items ) {
			return;
		}
		self::$rendered = true;

		// Make [acf], dynamic tags etc. resolve against the page being viewed, not the last loop item.
		$queried = get_queried_object();
		if ( $queried instanceof WP_Post ) {
			$GLOBALS['post'] = $queried; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $queried );
		}

		foreach ( $items as $item ) {
			$html = self::build( $item['post'], $item['s'], $item['preview'] );
			if ( '' !== $html ) {
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building; shortcode output is trusted admin content.
			}
		}

		wp_reset_postdata();
	}

	/**
	 * Build the markup of one popup ('' when it has nothing to show).
	 *
	 * @param WP_Post $post    Popup post.
	 * @param array   $s       Settings.
	 * @param bool    $preview Admin preview?
	 * @return string
	 */
	private static function build( $post, $s, $preview ) {
		$post_id = (int) $post->ID;

		try {
			$body = ( 'shortcode' === $s['type'] ) ? self::body_shortcode( $s ) : self::body_image( $post, $s );
		} catch ( \Throwable $e ) {
			// One broken shortcode must never take the whole page down.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'MCC Popup #' . $post_id . ' skipped: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return '';
		}

		if ( '' === trim( (string) $body ) ) {
			return '';
		}

		$modal = (bool) $s['overlay'];

		// Behaviour settings read by assets/js/frontend.js.
		$cfg = array(
			'id'           => $post_id,
			'trigger'      => $s['trigger'],
			'delay'        => (int) $s['delay'],
			'exitFallback' => (int) $s['exit_fallback'],
			'scroll'       => (int) $s['scroll_percent'],
			'selector'     => $s['click_selector'],
			'freq'         => $s['freq'],
			'days'         => (int) $s['freq_days'],
			'stopClick'    => (bool) $s['stop_after_click'],
			'device'       => $s['device'],
			'ver'          => (int) get_post_modified_time( 'U', true, $post ),
			'end'          => self::timestamp( $s['end'] ),
			'esc'          => (bool) $s['close_esc'],
			'modal'        => $modal,
			'anim'         => $s['animation'],
			'preview'      => (bool) $preview,
		);

		$classes = array(
			'mcc-popup',
			'mcc-popup--' . $s['position'],
			'mcc-popup--' . $s['type'],
			'mcc-anim--' . $s['animation'],
			'mcc-popup--close-' . $s['close_style'],
		);
		if ( $modal ) {
			$classes[] = 'mcc-popup--modal';
		}
		if ( '' !== $s['custom_class'] ) {
			$classes[] = $s['custom_class'];
		}

		// Re-validate at output time too (defence in depth if the database was ever tampered with).
		$bg        = sanitize_hex_color( (string) $s['bg_color'] );
		$overlay   = self::rgba( $s['overlay_color'], $s['overlay_opacity'] );
		$overlay_m = $s['mobile_overlay_custom'] ? self::rgba( $s['mobile_overlay_color'], $s['mobile_overlay_opacity'] ) : $overlay;
		$style     = sprintf(
			'--mcc-width:%s;--mcc-width-m:%s;--mcc-max:%s;--mcc-radius:%dpx;--mcc-bg:%s;--mcc-pad:%dpx;--mcc-overlay:%s;--mcc-overlay-m:%s;',
			self::css_length( $s['width'], $s['width_unit'] ),
			self::css_length( $s['mobile_width'], $s['mobile_width_unit'] ),
			$s['max_width'] > 0 ? (int) $s['max_width'] . 'px' : '100%',
			(int) $s['radius'],
			$bg ? $bg : '#ffffff',
			(int) $s['padding'],
			$overlay,
			$overlay_m
		);

		$title = get_the_title( $post );
		$label = '' !== $title ? $title : __( 'Popup', 'mcc-popup' );

		$close_icon = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>';

		$html  = '<div id="mcc-popup-' . $post_id . '" class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $style ) . '" data-mcc="' . esc_attr( wp_json_encode( $cfg ) ) . '" hidden aria-hidden="true">';
		$html .= $s['overlay'] ? '<div class="mcc-popup__overlay"' . ( $s['close_overlay'] ? ' data-mcc-close' : '' ) . '></div>' : '';
		$html .= '<div class="mcc-popup__dialog" role="dialog"' . ( $modal ? ' aria-modal="true"' : '' ) . ' aria-label="' . esc_attr( $label ) . '" tabindex="-1">';
		$html .= '<button type="button" class="mcc-popup__close" data-mcc-close aria-label="' . esc_attr__( 'Close popup', 'mcc-popup' ) . '">' . $close_icon . '</button>';
		$html .= '<div class="mcc-popup__body">' . $body . '</div>';
		$html .= '</div></div>' . "\n";

		return $html;
	}

	/**
	 * Image popup body: the picture, wrapped in a link when one is set.
	 *
	 * @param WP_Post $post Popup post.
	 * @param array   $s    Settings.
	 * @return string
	 */
	private static function body_image( $post, $s ) {
		$context = null;
		if ( 'acf' === $s['image_source'] || 'acf' === $s['link_source'] ) {
			$context = MCC_Popup_ACF::context( $s['acf_location'], $s['acf_post_id'] );
		}

		// 1. Which images? (desktop + optional mobile)
		if ( 'acf' === $s['image_source'] ) {
			$img    = MCC_Popup_ACF::normalize_image( MCC_Popup_ACF::get_value( $s['acf_image_field'], $context ) );
			$mobile = MCC_Popup_ACF::normalize_image( MCC_Popup_ACF::get_value( $s['acf_mobile_field'], $context ) );
		} else {
			$img    = $s['image_id'] ? array(
				'id'  => (int) $s['image_id'],
				'url' => '',
			) : null;
			$mobile = $s['mobile_image_id'] ? array(
				'id'  => (int) $s['mobile_image_id'],
				'url' => '',
			) : null;
		}
		// Only a mobile image set: use it everywhere.
		if ( ! $img && $mobile ) {
			$img    = $mobile;
			$mobile = null;
		}
		if ( ! $img ) {
			return '';
		}

		// 2. Where does a click go?
		$link = array(
			'url'    => '',
			'target' => '',
		);
		if ( 'acf' === $s['link_source'] ) {
			$found = MCC_Popup_ACF::normalize_link( MCC_Popup_ACF::get_value( $s['acf_link_field'], $context ) );
			if ( $found ) {
				$link = $found;
			}
		} elseif ( '' !== $s['link_url'] ) {
			$link = array(
				'url'    => $s['link_url'],
				'target' => $s['link_new_tab'] ? '_blank' : '',
			);
		}
		$url = esc_url( $link['url'] ); // '' for empty / disallowed protocols.

		// 3. Alt text: setting > Media Library > popup title (a link must have a name).
		$alt = trim( (string) $s['image_alt'] );
		if ( '' === $alt && $img['id'] ) {
			$alt = trim( wp_strip_all_tags( (string) get_post_meta( $img['id'], '_wp_attachment_image_alt', true ) ) );
		}
		if ( '' === $alt && '' !== $url ) {
			$alt = get_the_title( $post );
		}

		// 4. The <img>. "skip-lazy" & co. keep optimisation plugins' lazy loaders away; our script
		// switches loading to "eager" itself once it knows the popup is going to be shown.
		$image = '';
		if ( $img['id'] ) {
			$image = wp_get_attachment_image(
				$img['id'],
				'full',
				false,
				array(
					'class'          => 'mcc-popup__img skip-lazy no-lazy',
					'alt'            => $alt,
					'loading'        => 'lazy',
					'decoding'       => 'async',
					'sizes'          => '(max-width: 767px) ' . self::size_hint( $s['mobile_width'], $s['mobile_width_unit'] ) . ', ' . self::size_hint( $s['width'], $s['width_unit'] ),
					'data-no-lazy'   => '1',
					'data-skip-lazy' => '1',
				)
			);
		}
		if ( '' === $image && '' !== $img['url'] && '' !== esc_url( $img['url'] ) ) {
			$image = '<img class="mcc-popup__img skip-lazy no-lazy" src="' . esc_url( $img['url'] ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" data-no-lazy="1" data-skip-lazy="1">';
		}
		if ( '' === $image ) {
			return '';
		}

		// 5. Separate mobile image: <picture> lets the browser download only the one it needs.
		$source = $mobile ? self::mobile_source( $mobile, self::size_hint( $s['mobile_width'], $s['mobile_width_unit'] ) ) : '';
		if ( '' !== $source ) {
			$image = '<picture class="mcc-popup__picture">' . $source . $image . '</picture>';
		}

		if ( '' === $url ) {
			return $image;
		}

		$new_tab = '_blank' === $link['target'] ? ' target="_blank" rel="noopener noreferrer"' : '';
		return '<a class="mcc-popup__link" href="' . $url . '"' . $new_tab . ' data-mcc-link>' . $image . '</a>';
	}

	/**
	 * <source> for phones (under 768px, the same breakpoint as the "Devices" rule).
	 *
	 * @param array  $img   array( 'id' => int, 'url' => string ).
	 * @param string $sizes Displayed width hint, e.g. "100vw".
	 * @return string '' when the image cannot be resolved.
	 */
	private static function mobile_source( $img, $sizes = '100vw' ) {
		$media = '(max-width: 767px)';

		if ( $img['id'] ) {
			$src = wp_get_attachment_image_src( $img['id'], 'full' );
			if ( $src ) {
				$srcset = wp_get_attachment_image_srcset( $img['id'], 'full' );
				// width/height let the browser reserve the right shape before the image loads.
				return '<source media="' . esc_attr( $media ) . '" srcset="' . esc_attr( $srcset ? $srcset : $src[0] ) . '" sizes="' . esc_attr( $sizes ) . '"'
					. ( ! empty( $src[1] ) ? ' width="' . (int) $src[1] . '" height="' . (int) $src[2] . '"' : '' ) . '>';
			}
		}

		$url = '' !== $img['url'] ? esc_url( $img['url'] ) : '';
		return '' !== $url ? '<source media="' . esc_attr( $media ) . '" srcset="' . $url . '">' : '';
	}

	/**
	 * Shortcode / HTML popup body.
	 *
	 * We deliberately do NOT run the `the_content` filter: Elementor and other builders hook it
	 * and would re-render the current page inside the popup. Only autop + shortcodes run.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private static function body_shortcode( $s ) {
		$content = trim( (string) $s['shortcode'] );
		if ( '' === $content ) {
			return '';
		}

		// Security: no dynamic-data / tag expansion happens BEFORE do_shortcode(). Otherwise text that
		// lower-level users control (a page title, an ACF value…) could smuggle shortcodes into the
		// popup. Use [bricks_template] for Bricks dynamic data: Bricks renders it safely itself.

		$render = function () use ( $content, $s ) {
			if ( apply_filters( 'mcc_popup/use_autop', true, $s ) ) {
				$content = shortcode_unautop( wpautop( $content ) );
			}
			// Some shortcodes echo instead of return: capture that too so it lands inside the popup.
			ob_start();
			$out    = do_shortcode( $content );
			$echoed = ob_get_clean();
			return $echoed . $out;
		};

		return $s['allow_acf_shortcode'] ? MCC_Popup_ACF::with_shortcode_enabled( $render ) : $render();
	}

	/**
	 * Number + unit => safe CSS length ("600px", "80%", "90vw").
	 *
	 * @param int    $value Number.
	 * @param string $unit  px|%|vw.
	 * @return string
	 */
	private static function css_length( $value, $unit ) {
		$unit = in_array( $unit, array( 'px', '%', 'vw' ), true ) ? $unit : 'px';
		return (int) $value . $unit;
	}

	/**
	 * Hint for the browser about how wide the popup image is shown (img "sizes" attribute).
	 *
	 * @param int    $value Number.
	 * @param string $unit  px|%|vw.
	 * @return string
	 */
	private static function size_hint( $value, $unit ) {
		return 'px' === $unit ? (int) $value . 'px' : min( 100, (int) $value ) . 'vw';
	}

	/**
	 * "#RRGGBB" + opacity percent => "rgba(r,g,b,a)".
	 *
	 * @param string $hex     Colour.
	 * @param int    $opacity 0-100.
	 * @return string
	 */
	private static function rgba( $hex, $opacity ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			$hex = '000000';
		}
		return sprintf(
			'rgba(%d,%d,%d,%s)',
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
			number_format( max( 0, min( 100, (int) $opacity ) ) / 100, 2, '.', '' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Shortcode: [mcc_popup_button id="12" class="btn"]Open[/mcc_popup_button]
	 * ------------------------------------------------------------------ */

	/**
	 * Output a link that opens a popup.
	 *
	 * @param array|string $atts    Attributes.
	 * @param string       $content Link text.
	 * @return string
	 */
	public static function button_shortcode( $atts, $content = '' ) {
		$a  = shortcode_atts(
			array(
				'id'    => 0,
				'class' => '',
			),
			$atts,
			'mcc_popup_button'
		);
		$id = absint( $a['id'] );
		// No button for a popup that is switched OFF or unpublished (builders still show it while editing).
		if ( ! $id || ( ! self::is_live( $id ) && ! MCC_Popup_Compat::is_builder_context() ) ) {
			return '';
		}

		$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $a['class'] ) ) );
		array_unshift( $classes, 'mcc-popup-trigger' );

		// The label comes from post content, possibly written by a Contributor: allow safe HTML only.
		$label = '' !== trim( (string) $content ) ? wp_kses_post( do_shortcode( $content ) ) : esc_html__( 'Open', 'mcc-popup' );

		return sprintf(
			'<a href="#mcc-popup-%1$d" class="%2$s" data-mcc-popup-open="%1$d">%3$s</a>',
			$id,
			esc_attr( implode( ' ', $classes ) ),
			$label
		);
	}
}
