<?php
/**
 * Admin: the popup editing screen (tabbed meta box), saving and the content search used by the pickers.
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

class MCC_Popup_Admin {

	public static function init() {
		add_action( 'add_meta_boxes_' . MCC_POPUP_CPT, array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . MCC_POPUP_CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_mcc_popup_search', array( __CLASS__, 'ajax_search' ) );
		add_action( 'wp_ajax_mcc_popup_toggle', array( __CLASS__, 'ajax_toggle' ) );
	}

	/**
	 * Turn one popup on or off (list-table switch). Does not touch the post itself, so the
	 * visitor frequency history is kept.
	 */
	public static function ajax_toggle() {
		check_ajax_referer( 'mcc_popup_admin', 'nonce' );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || MCC_POPUP_CPT !== get_post_type( $id ) || ! current_user_can( MCC_Popup_CPT::capability() ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( null, 403 );
		}

		$enabled = ! empty( $_POST['enabled'] ) ? 1 : 0;
		self::set_enabled( $id, $enabled );

		wp_send_json_success( array( 'enabled' => $enabled ) );
	}

	/**
	 * Save only the on/off flag, keeping every other setting.
	 *
	 * @param int $id      Popup ID.
	 * @param int $enabled 1 or 0.
	 */
	public static function set_enabled( $id, $enabled ) {
		$settings            = MCC_Popup_Settings::get( $id );
		$settings['enabled'] = $enabled ? 1 : 0;
		update_post_meta( $id, MCC_POPUP_META, $settings );
	}

	/* ---------------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------------ */

	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || MCC_POPUP_CPT !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( 'mcc-popup-admin', MCC_POPUP_URL . 'assets/css/admin.css', array(), MCC_POPUP_VERSION );

		$editor = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		if ( ! $editor && 'edit.php' !== $hook ) {
			return;
		}

		if ( $editor ) {
			wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
		}
		wp_enqueue_script( 'mcc-popup-admin', MCC_POPUP_URL . 'assets/js/admin.js', array( 'jquery' ), MCC_POPUP_VERSION, true );
		wp_localize_script(
			'mcc-popup-admin',
			'mccPopupAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mcc_popup_admin' ),
				'i18n'    => array(
					'chooseImage' => __( 'Choose the popup image', 'mcc-popup' ),
					'useImage'    => __( 'Use this image', 'mcc-popup' ),
					'noResults'   => __( 'Nothing found.', 'mcc-popup' ),
					'remove'      => __( 'Remove', 'mcc-popup' ),
					'on'          => __( 'On', 'mcc-popup' ),
					'off'         => __( 'Off', 'mcc-popup' ),
					'saveFailed'  => __( 'Could not save. Please reload the page and try again.', 'mcc-popup' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Meta boxes
	 * ------------------------------------------------------------------ */

	public static function add_meta_boxes() {
		add_meta_box( 'mcc_popup_settings', __( 'Popup settings', 'mcc-popup' ), array( __CLASS__, 'render_settings' ), MCC_POPUP_CPT, 'normal', 'high' );
		add_meta_box( 'mcc_popup_info', __( 'Open it from a button', 'mcc-popup' ), array( __CLASS__, 'render_info' ), MCC_POPUP_CPT, 'side', 'default' );
	}

	/**
	 * Side box: how to trigger / preview the popup.
	 *
	 * @param WP_Post $post Popup.
	 */
	public static function render_info( $post ) {
		$id = (int) $post->ID;
		$s  = MCC_Popup_Settings::get( $id );

		// On / off switch (saved with the rest of the form).
		echo '<div class="mcc-onoff">';
		echo '<input type="hidden" name="mcc_popup[enabled]" value="0">';
		echo '<label class="mcc-toggle"><input type="checkbox" name="mcc_popup[enabled]" value="1"' . checked( (int) $s['enabled'], 1, false ) . '>';
		echo '<span class="mcc-toggle__track" aria-hidden="true"></span>';
		echo '<span class="mcc-toggle__text"><strong>' . esc_html__( 'Popup is ON', 'mcc-popup' ) . '</strong><strong>' . esc_html__( 'Popup is OFF', 'mcc-popup' ) . '</strong></span></label>';
		echo '<p class="description">' . esc_html__( 'Visitors see the popup only when it is ON and Published. Click Update to save.', 'mcc-popup' ) . '</p>';
		echo '</div><hr>';

		echo '<p><strong>' . esc_html__( 'Show on a specific page', 'mcc-popup' ) . '</strong><br>' . esc_html__( 'Paste this into the page (Bricks "Shortcode" element, Elementor "Shortcode" widget or the block editor). The popup then appears on that page with its own trigger, even if the Display rules do not include it:', 'mcc-popup' ) . '</p>';
		self::copy_field( __( 'Popup shortcode', 'mcc-popup' ), '[mcc_popup id="' . $id . '"]' );
		echo '<hr>';

		echo '<p>' . esc_html__( 'Link any button, menu item or text (Bricks, Elementor, block editor, plain HTML) to this popup using any ONE of these:', 'mcc-popup' ) . '</p>';

		self::copy_field( __( 'Link URL', 'mcc-popup' ), '#mcc-popup-' . $id );
		self::copy_field( __( 'CSS class', 'mcc-popup' ), 'mcc-popup-open-' . $id );
		self::copy_field( __( 'Shortcode', 'mcc-popup' ), '[mcc_popup_button id="' . $id . '"]Open[/mcc_popup_button]' );

		echo '<p class="description">' . esc_html__( 'To add a "No thanks" button inside a Bricks / Elementor template, give it the CSS class mcc-popup-close.', 'mcc-popup' ) . '</p>';
		echo '<hr>';
		echo '<p><a class="button" href="' . esc_url( MCC_Popup_CPT::preview_url( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview on site', 'mcc-popup' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Save your changes first. Previews ignore the display rules and work for drafts too, but only for people who can edit popups.', 'mcc-popup' ) . '</p>';
	}

	private static function copy_field( $label, $value ) {
		echo '<p class="mcc-copy-wrap"><label><span class="mcc-copy-label">' . esc_html( $label ) . '</span>';
		echo '<input type="text" readonly class="widefat mcc-copy" value="' . esc_attr( $value ) . '"></label></p>';
	}

	/**
	 * Main settings box (tabs).
	 *
	 * @param WP_Post $post Popup.
	 */
	public static function render_settings( $post ) {
		$s = MCC_Popup_Settings::get( $post->ID );
		wp_nonce_field( 'mcc_popup_save', 'mcc_popup_nonce' );

		$tabs = array(
			'content' => __( 'Content', 'mcc-popup' ),
			'trigger' => __( 'Trigger & frequency', 'mcc-popup' ),
			'rules'   => __( 'Display rules', 'mcc-popup' ),
			'style'   => __( 'Appearance', 'mcc-popup' ),
		);

		echo '<div class="mcc-box" id="mcc-box">';

		echo '<div class="mcc-tabs" role="tablist" aria-label="' . esc_attr__( 'Popup settings', 'mcc-popup' ) . '">';
		$first = true;
		foreach ( $tabs as $id => $label ) {
			printf(
				'<button type="button" role="tab" class="mcc-tab%1$s" id="mcc-tab-%2$s" data-tab="%2$s" aria-controls="mcc-panel-%2$s" aria-selected="%3$s">%4$s</button>',
				$first ? ' is-active' : '',
				esc_attr( $id ),
				$first ? 'true' : 'false',
				esc_html( $label )
			);
			$first = false;
		}
		echo '</div>';

		$first = true;
		foreach ( array_keys( $tabs ) as $id ) {
			printf(
				'<div class="mcc-panel" id="mcc-panel-%1$s" role="tabpanel" aria-labelledby="mcc-tab-%1$s"%2$s>',
				esc_attr( $id ),
				$first ? '' : ' hidden'
			);
			call_user_func( array( __CLASS__, 'panel_' . $id ), $s );
			echo '</div>';
			$first = false;
		}

		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Panels
	 * ------------------------------------------------------------------ */

	private static function panel_content( $s ) {
		$c = array( 'MCC_Popup_Settings', 'choices' );

		// ACF status.
		if ( MCC_Popup_ACF::is_active() ) {
			$version = MCC_Popup_ACF::version();
			/* translators: %s: ACF version number */
			$badge = '<span class="mcc-badge mcc-badge--ok">' . esc_html( sprintf( __( 'ACF %s detected', 'mcc-popup' ), $version ) ) . '</span>';
		} else {
			$badge = '<span class="mcc-badge mcc-badge--warn">' . esc_html__( 'ACF not detected', 'mcc-popup' ) . '</span>';
		}
		self::row(
			__( 'Advanced Custom Fields', 'mcc-popup' ),
			$badge,
			__( 'Optional. When ACF is active you can pull the image, the link or a display rule from your ACF fields.', 'mcc-popup' )
		);

		self::row( __( 'Popup type', 'mcc-popup' ), self::radios( 'type', call_user_func( $c, 'type' ), $s['type'], 'mcc-cards' ) );

		// Image.
		self::row( __( 'Image source', 'mcc-popup' ), self::radios( 'image_source', call_user_func( $c, 'image_source' ), $s['image_source'] ), '', 'type=image' );
		self::row( __( 'Desktop image', 'mcc-popup' ), self::image_picker( 'image_id', (int) $s['image_id'] ), __( 'Shown on screens 768px and wider (and on phones too when no mobile image is set). Tip: upload at 2x the display width so it stays sharp.', 'mcc-popup' ), 'type=image;image_source=media' );
		self::row( __( 'Mobile image', 'mcc-popup' ), self::image_picker( 'mobile_image_id', (int) $s['mobile_image_id'] ), __( 'Optional. Shown on phones (under 768px) instead of the desktop image, e.g. a taller portrait version. Both images use the same link.', 'mcc-popup' ), 'type=image;image_source=media' );
		self::row( __( 'Alt text', 'mcc-popup' ), self::text( 'image_alt', $s['image_alt'] ), __( 'Describes the image for screen readers (used for both images). Leave empty to use the alt text from the Media Library.', 'mcc-popup' ), 'type=image;image_source=media' );
		self::row(
			__( 'ACF desktop image field', 'mcc-popup' ),
			self::text( 'acf_image_field', $s['acf_image_field'], array( 'placeholder' => 'popup_image' ) ),
			__( 'The field name (or field key). Image fields (any return format), Gallery (first image) and URL fields work. If both image fields are empty, the popup is simply not shown.', 'mcc-popup' ),
			'type=image;image_source=acf'
		);
		self::row(
			__( 'ACF mobile image field', 'mcc-popup' ),
			self::text( 'acf_mobile_field', $s['acf_mobile_field'], array( 'placeholder' => 'popup_image_mobile' ) ),
			__( 'Optional. Used on phones (under 768px). Leave empty to use the desktop image everywhere.', 'mcc-popup' ),
			'type=image;image_source=acf'
		);

		// Link.
		self::row( __( 'Click-through link', 'mcc-popup' ), self::radios( 'link_source', call_user_func( $c, 'link_source' ), $s['link_source'] ), '', 'type=image' );
		self::row( __( 'Link URL', 'mcc-popup' ), self::text( 'link_url', $s['link_url'], array( 'placeholder' => 'https://example.com/special-offer' ) ), __( 'Visitors who click the image are sent here. Leave empty for an image that does not link anywhere.', 'mcc-popup' ), 'type=image;link_source=manual' );
		self::row( __( 'New tab', 'mcc-popup' ), self::checkbox( 'link_new_tab', $s['link_new_tab'], __( 'Open the link in a new tab', 'mcc-popup' ) ), '', 'type=image;link_source=manual' );
		self::row(
			__( 'ACF link field', 'mcc-popup' ),
			self::text( 'acf_link_field', $s['acf_link_field'], array( 'placeholder' => 'popup_link' ) ),
			__( 'Works with ACF Link (also uses its "open in new tab" choice), URL, Page Link and Post Object fields.', 'mcc-popup' ),
			'type=image;link_source=acf'
		);

		self::row(
			__( 'Read ACF fields from', 'mcc-popup' ),
			self::acf_location( 'acf_location', 'acf_post_id', $s ),
			__( '"The page being viewed" lets one popup show a different image/link on each page. Use "ACF Options page" for a single, site-wide field.', 'mcc-popup' ),
			'type=image;image_source=acf,link_source=acf'
		);

		// Shortcode.
		self::row(
			__( 'Shortcode / HTML', 'mcc-popup' ),
			self::template_picker() . '<textarea class="large-text code mcc-shortcode" rows="7" name="' . esc_attr( self::n( 'shortcode' ) ) . '" placeholder="[elementor-template id=&quot;123&quot;]">' . esc_textarea( $s['shortcode'] ) . '</textarea>',
			__( 'Any shortcode works, e.g. [elementor-template id="123"], [bricks_template id="123"], [contact-form-7 id="45"] or [acf field="promo_text" post_id="option"]. You can mix in plain HTML.', 'mcc-popup' ),
			'type=shortcode'
		);
		self::row(
			__( 'ACF shortcode', 'mcc-popup' ),
			self::checkbox( 'allow_acf_shortcode', $s['allow_acf_shortcode'], __( 'Make sure the [acf] shortcode works inside this popup', 'mcc-popup' ) ),
			__( 'ACF 6.3+ disables its [acf] shortcode by default. This switches it on for THIS popup only (the rest of your site is not changed). Inside the popup, [acf field="x"] reads from the page being viewed unless you add post_id="…".', 'mcc-popup' ),
			'type=shortcode'
		);
	}

	private static function panel_trigger( $s ) {
		$c = array( 'MCC_Popup_Settings', 'choices' );

		self::row( __( 'Open the popup', 'mcc-popup' ), self::select( 'trigger', call_user_func( $c, 'trigger' ), $s['trigger'] ) );
		self::row( __( 'Delay', 'mcc-popup' ), self::number( 'delay', $s['delay'], 0, 600, __( 'seconds after the page loads', 'mcc-popup' ) ), '', 'trigger=delay' );
		self::row( __( 'Scroll depth', 'mcc-popup' ), self::number( 'scroll_percent', $s['scroll_percent'], 1, 100, __( '% of the page', 'mcc-popup' ) ), '', 'trigger=scroll' );
		self::row(
			__( 'Touch-device fallback', 'mcc-popup' ),
			self::number( 'exit_fallback', $s['exit_fallback'], 0, 600, __( 'seconds (0 = never)', 'mcc-popup' ) ),
			__( 'Exit intent is detected with the mouse, so it only works on desktop. On phones and tablets the popup can open after this delay instead.', 'mcc-popup' ),
			'trigger=exit'
		);
		self::row(
			__( 'Extra CSS selector', 'mcc-popup' ),
			self::text( 'click_selector', $s['click_selector'], array( 'placeholder' => '.my-button, #hero a.cta' ) ),
			__( 'Optional. The popup always opens from the link #mcc-popup-ID, the class mcc-popup-open-ID, or the [mcc_popup_button] shortcode (see the box on the right). Add a selector here to also open it from any existing element.', 'mcc-popup' ),
			'trigger=click'
		);

		self::row( __( 'How often', 'mcc-popup' ), self::select( 'freq', call_user_func( $c, 'freq' ), $s['freq'] ), __( 'Remembered in the visitor\'s browser. Saving changes to the popup starts the count again.', 'mcc-popup' ), 'trigger=delay|scroll|exit' );
		self::row( __( 'Days between showings', 'mcc-popup' ), self::number( 'freq_days', $s['freq_days'], 1, 3650, __( 'days', 'mcc-popup' ) ), '', 'trigger=delay|scroll|exit;freq=days' );
		self::row( __( 'After a click', 'mcc-popup' ), self::checkbox( 'stop_after_click', $s['stop_after_click'], __( 'Never show it again to a visitor who clicked the image link', 'mcc-popup' ) ), '', 'type=image;trigger=delay|scroll|exit' );
	}

	private static function panel_rules( $s ) {
		$c = array( 'MCC_Popup_Settings', 'choices' );

		self::row( __( 'Show on', 'mcc-popup' ), self::radios( 'show_on', call_user_func( $c, 'show_on' ), $s['show_on'] ) );

		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$checks = '';
		foreach ( $types as $type ) {
			$checks .= '<label class="mcc-check"><input type="checkbox" name="' . esc_attr( self::n( 'post_types' ) ) . '[]" value="' . esc_attr( $type->name ) . '"' . checked( in_array( $type->name, (array) $s['post_types'], true ), true, false ) . '> ' . esc_html( $type->labels->name ) . '</label> ';
		}
		self::row( __( 'Content types', 'mcc-popup' ), $checks, __( 'Show on every single page / post / product / … of the ticked types.', 'mcc-popup' ), 'show_on=selected' );
		self::row( __( 'Specific content', 'mcc-popup' ), self::picker( 'include_ids', (array) $s['include_ids'] ), __( 'Also show on these individual pages, posts or products. Type to search.', 'mcc-popup' ), 'show_on=selected' );

		self::row( __( 'Never show on', 'mcc-popup' ), self::picker( 'exclude_ids', (array) $s['exclude_ids'] ), __( 'These pages never show the popup, whatever the setting above.', 'mcc-popup' ) );
		self::row(
			__( 'Never show on URLs containing', 'mcc-popup' ),
			'<textarea class="large-text code" rows="3" name="' . esc_attr( self::n( 'exclude_urls' ) ) . '" placeholder="/checkout&#10;/my-account">' . esc_textarea( $s['exclude_urls'] ) . '</textarea>',
			__( 'One per line. Matches any part of the address, e.g. /checkout also covers /checkout/order-received/.', 'mcc-popup' )
		);

		self::row( __( 'Who sees it', 'mcc-popup' ), self::select( 'visibility', call_user_func( $c, 'visibility' ), $s['visibility'] ) );
		self::row( __( 'Devices', 'mcc-popup' ), self::select( 'device', call_user_func( $c, 'device' ), $s['device'] ), __( 'Applies to popups that open automatically (delay, scroll, exit intent).', 'mcc-popup' ) );

		// ACF condition.
		self::row(
			__( 'ACF condition', 'mcc-popup' ),
			self::checkbox( 'acf_cond_enabled', $s['acf_cond_enabled'], __( 'Only show when an ACF field matches', 'mcc-popup' ) ),
			__( 'For example: show only on pages where the true/false field "show_promo" is ticked.', 'mcc-popup' )
		);
		self::row( __( 'ACF field', 'mcc-popup' ), self::text( 'acf_cond_field', $s['acf_cond_field'], array( 'placeholder' => 'show_promo' ) ), '', 'acf_cond_enabled=1' );
		self::row( __( 'Read it from', 'mcc-popup' ), self::acf_location( 'acf_cond_location', 'acf_cond_post_id', $s ), '', 'acf_cond_enabled=1' );
		self::row(
			__( 'Condition', 'mcc-popup' ),
			self::select( 'acf_cond_op', call_user_func( $c, 'acf_cond_op' ), $s['acf_cond_op'] )
				. ' <span data-mcc-show="acf_cond_op=equals|not_equals|contains">'
				. self::text( 'acf_cond_value', $s['acf_cond_value'], array( 'placeholder' => '1' ) )
				. '</span>',
			__( 'A ticked true/false field equals 1. For checkbox / multi-select fields "equals" and "contains" match any selected value.', 'mcc-popup' ),
			'acf_cond_enabled=1'
		);

		// Schedule.
		$tz = wp_timezone_string();
		self::row(
			__( 'Start', 'mcc-popup' ),
			'<input type="datetime-local" name="' . esc_attr( self::n( 'start' ) ) . '" value="' . esc_attr( $s['start'] ) . '">',
			/* translators: %s: time zone, e.g. America/Toronto */
			sprintf( __( 'Optional. Uses your site time zone (%s).', 'mcc-popup' ), $tz )
		);
		self::row( __( 'End', 'mcc-popup' ), '<input type="datetime-local" name="' . esc_attr( self::n( 'end' ) ) . '" value="' . esc_attr( $s['end'] ) . '">' );
	}

	private static function panel_style( $s ) {
		$c = array( 'MCC_Popup_Settings', 'choices' );

		self::row( __( 'Position', 'mcc-popup' ), self::select( 'position', call_user_func( $c, 'position' ), $s['position'] ), __( 'Corner positions work best with the overlay switched off, so visitors can keep using the page.', 'mcc-popup' ) );
		$c_units = MCC_Popup_Settings::choices( 'width_unit' );
		self::row(
			__( 'Desktop width', 'mcc-popup' ),
			self::number( 'width', $s['width'], 10, 2000 ) . ' ' . self::select( 'width_unit', $c_units, $s['width_unit'] ),
			__( 'Screens 768px and wider (laptops, desktops, tablets in landscape). Use % or vw to scale with the screen, e.g. 60 %.', 'mcc-popup' )
		);
		self::row(
			__( 'Desktop max width', 'mcc-popup' ),
			self::number( 'max_width', $s['max_width'], 0, 3000, __( 'px (0 = no limit)', 'mcc-popup' ) ),
			__( 'Optional cap for % / vw widths so the popup does not get huge on very large monitors, e.g. 60 % but never wider than 1000px.', 'mcc-popup' )
		);
		self::row(
			__( 'Mobile width', 'mcc-popup' ),
			self::number( 'mobile_width', $s['mobile_width'], 10, 2000 ) . ' ' . self::select( 'mobile_width_unit', $c_units, $s['mobile_width_unit'] ),
			__( 'Phones under 768px. 100 % fills the screen, leaving a small margin. On every device the popup never gets wider than the screen.', 'mcc-popup' )
		);
		self::row( __( 'Animation', 'mcc-popup' ), self::select( 'animation', call_user_func( $c, 'animation' ), $s['animation'] ) );
		self::row( __( 'Dark overlay', 'mcc-popup' ), self::checkbox( 'overlay', $s['overlay'], __( 'Dim the page behind the popup (also locks page scrolling)', 'mcc-popup' ) ) );
		self::row(
			__( 'Overlay colour', 'mcc-popup' ),
			'<input type="text" class="mcc-color" name="' . esc_attr( self::n( 'overlay_color' ) ) . '" value="' . esc_attr( $s['overlay_color'] ) . '" data-default-color="#000000"> '
				. self::number( 'overlay_opacity', $s['overlay_opacity'], 0, 100, __( '% opacity', 'mcc-popup' ) ),
			__( 'Desktop (and mobile, unless set below). 0 % = fully transparent, 100 % = solid colour.', 'mcc-popup' ),
			'overlay=1'
		);
		self::row(
			__( 'Mobile overlay', 'mcc-popup' ),
			self::checkbox( 'mobile_overlay_custom', $s['mobile_overlay_custom'], __( 'Use a different overlay colour / opacity on phones', 'mcc-popup' ) ),
			'',
			'overlay=1'
		);
		self::row(
			__( 'Mobile overlay colour', 'mcc-popup' ),
			'<input type="text" class="mcc-color" name="' . esc_attr( self::n( 'mobile_overlay_color' ) ) . '" value="' . esc_attr( $s['mobile_overlay_color'] ) . '" data-default-color="#000000"> '
				. self::number( 'mobile_overlay_opacity', $s['mobile_overlay_opacity'], 0, 100, __( '% opacity', 'mcc-popup' ) ),
			__( 'Phones under 768px.', 'mcc-popup' ),
			'overlay=1;mobile_overlay_custom=1'
		);
		self::row( __( 'Closing', 'mcc-popup' ), self::checkbox( 'close_overlay', $s['close_overlay'], __( 'Close when the overlay is clicked', 'mcc-popup' ) ) . '<br>' . self::checkbox( 'close_esc', $s['close_esc'], __( 'Close when the Esc key is pressed', 'mcc-popup' ) ), '', 'overlay=1' );
		self::row( __( 'Close button', 'mcc-popup' ), self::select( 'close_style', call_user_func( $c, 'close_style' ), $s['close_style'] ) );
		self::row( __( 'Rounded corners', 'mcc-popup' ), self::number( 'radius', $s['radius'], 0, 100, 'px' ) );
		self::row( __( 'Background', 'mcc-popup' ), '<input type="text" class="mcc-color" name="' . esc_attr( self::n( 'bg_color' ) ) . '" value="' . esc_attr( $s['bg_color'] ) . '" data-default-color="#ffffff">', '', 'type=shortcode' );
		self::row( __( 'Inner spacing', 'mcc-popup' ), self::number( 'padding', $s['padding'], 0, 120, 'px' ), '', 'type=shortcode' );
		self::row( __( 'Extra CSS class', 'mcc-popup' ), self::text( 'custom_class', $s['custom_class'] ), __( 'Added to the popup wrapper so you can style it from Bricks, Elementor or your theme CSS.', 'mcc-popup' ) );
	}

	/* ---------------------------------------------------------------------
	 * Field helpers (return HTML strings, everything dynamic is escaped)
	 * ------------------------------------------------------------------ */

	private static function n( $key ) {
		return 'mcc_popup[' . $key . ']';
	}

	private static function row( $label, $field_html, $help = '', $show = '' ) {
		$allowed = array(
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
		);

		echo '<div class="mcc-row"' . ( $show ? ' data-mcc-show="' . esc_attr( $show ) . '"' : '' ) . '>';
		echo '<div class="mcc-row__label">' . esc_html( $label ) . '</div>';
		echo '<div class="mcc-row__field">';
		echo $field_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by the helpers below, which escape their input.
		if ( '' !== $help ) {
			echo '<p class="description">' . wp_kses( $help, $allowed ) . '</p>';
		}
		echo '</div></div>';
	}

	private static function attrs( $attrs ) {
		$html = '';
		foreach ( $attrs as $key => $value ) {
			$html .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}
		return $html;
	}

	private static function text( $key, $value, $attrs = array() ) {
		return '<input type="text" class="regular-text" name="' . esc_attr( self::n( $key ) ) . '" value="' . esc_attr( $value ) . '"' . self::attrs( $attrs ) . '>';
	}

	private static function number( $key, $value, $min, $max, $suffix = '' ) {
		$html = '<input type="number" class="small-text" name="' . esc_attr( self::n( $key ) ) . '" value="' . esc_attr( $value ) . '" min="' . (int) $min . '" max="' . (int) $max . '" step="1">';
		if ( '' !== $suffix ) {
			$html .= ' <span class="mcc-suffix">' . esc_html( $suffix ) . '</span>';
		}
		return $html;
	}

	private static function select( $key, $options, $value ) {
		$html = '<select name="' . esc_attr( self::n( $key ) ) . '">';
		foreach ( $options as $option => $label ) {
			$html .= '<option value="' . esc_attr( $option ) . '"' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	private static function radios( $key, $options, $value, $class = '' ) {
		$html = '<div class="mcc-radios ' . esc_attr( $class ) . '">';
		foreach ( $options as $option => $label ) {
			$html .= '<label class="mcc-radio"><input type="radio" name="' . esc_attr( self::n( $key ) ) . '" value="' . esc_attr( $option ) . '"' . checked( (string) $value, (string) $option, false ) . '> <span>' . esc_html( $label ) . '</span></label>';
		}
		return $html . '</div>';
	}

	private static function checkbox( $key, $value, $label ) {
		return '<input type="hidden" name="' . esc_attr( self::n( $key ) ) . '" value="0">'
			. '<label><input type="checkbox" name="' . esc_attr( self::n( $key ) ) . '" value="1"' . checked( (int) $value, 1, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	private static function acf_location( $loc_key, $id_key, $s ) {
		return self::select( $loc_key, MCC_Popup_Settings::choices( $loc_key ), $s[ $loc_key ] )
			. ' <span data-mcc-show="' . esc_attr( $loc_key . '=custom' ) . '">'
			. self::text( $id_key, $s[ $id_key ], array( 'placeholder' => '123  |  term_5  |  user_2  |  my_options' ) )
			. '</span>';
	}

	private static function image_picker( $key, $id ) {
		$img = $id ? wp_get_attachment_image( $id, 'medium' ) : '';

		$html  = '<div class="mcc-media' . ( $img ? ' has-image' : '' ) . '">';
		$html .= '<div class="mcc-media__preview">' . $img . '</div>';
		$html .= '<input type="hidden" class="mcc-media__id" name="' . esc_attr( self::n( $key ) ) . '" value="' . (int) $id . '">';
		$html .= '<button type="button" class="button mcc-media__select">' . esc_html__( 'Select / change image', 'mcc-popup' ) . '</button> ';
		$html .= '<button type="button" class="button-link button-link-delete mcc-media__remove">' . esc_html__( 'Remove image', 'mcc-popup' ) . '</button>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * Search-as-you-type picker for pages / posts / products.
	 *
	 * @param string $key Setting key.
	 * @param int[]  $ids Selected IDs.
	 * @return string
	 */
	private static function picker( $key, $ids ) {
		$html  = '<div class="mcc-picker">';
		$html .= '<input type="hidden" class="mcc-picker__value" name="' . esc_attr( self::n( $key ) ) . '" value="' . esc_attr( implode( ',', $ids ) ) . '">';
		$html .= '<ul class="mcc-picker__chips">';
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$type  = get_post_type_object( $post->post_type );
			$title = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
			$html .= '<li data-id="' . (int) $post->ID . '"><span>' . esc_html( $title ) . ( $type ? ' <em>' . esc_html( $type->labels->singular_name ) . '</em>' : '' ) . '</span>'
				. '<button type="button" class="mcc-picker__remove" aria-label="' . esc_attr__( 'Remove', 'mcc-popup' ) . '">&times;</button></li>';
		}
		$html .= '</ul>';
		$html .= '<input type="search" class="regular-text mcc-picker__search" autocomplete="off" placeholder="' . esc_attr__( 'Search pages, posts, products…', 'mcc-popup' ) . '">';
		$html .= '<ul class="mcc-picker__results" hidden></ul>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * "Insert a template" dropdown: lists Elementor and Bricks templates as ready-made shortcodes.
	 *
	 * @return string
	 */
	private static function template_picker() {
		$sources = array(
			'elementor_library' => array( __( 'Elementor templates', 'mcc-popup' ), '[elementor-template id="%d"]' ),
			'bricks_template'   => array( __( 'Bricks templates', 'mcc-popup' ), '[bricks_template id="%d"]' ),
		);

		$options = '';
		foreach ( $sources as $post_type => $info ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => 'publish',
					'numberposts'      => 100,
					'orderby'          => 'title',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$options .= '<optgroup label="' . esc_attr( $info[0] ) . '">';
			foreach ( $posts as $template ) {
				$title    = '' !== $template->post_title ? $template->post_title : '#' . $template->ID;
				$options .= '<option value="' . esc_attr( sprintf( $info[1], $template->ID ) ) . '">' . esc_html( $title ) . '</option>';
			}
			$options .= '</optgroup>';
		}

		if ( '' === $options ) {
			return '';
		}

		return '<p class="mcc-quick"><select class="mcc-quick__select" aria-label="' . esc_attr__( 'Insert a Bricks or Elementor template', 'mcc-popup' ) . '"><option value="">' . esc_html__( '— Insert a Bricks / Elementor template —', 'mcc-popup' ) . '</option>' . $options . '</select></p>';
	}

	/* ---------------------------------------------------------------------
	 * Saving
	 * ------------------------------------------------------------------ */

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['mcc_popup_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mcc_popup_nonce'] ) ), 'mcc_popup_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( MCC_Popup_CPT::capability() ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Each value is validated one by one in MCC_Popup_Settings::sanitize().
		$raw = isset( $_POST['mcc_popup'] ) && is_array( $_POST['mcc_popup'] ) ? wp_unslash( $_POST['mcc_popup'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		update_post_meta( $post_id, MCC_POPUP_META, MCC_Popup_Settings::sanitize( $raw ) );
	}

	/* ---------------------------------------------------------------------
	 * AJAX: search content for the pickers
	 * ------------------------------------------------------------------ */

	public static function ajax_search() {
		check_ajax_referer( 'mcc_popup_admin', 'nonce' );

		if ( ! current_user_can( MCC_Popup_CPT::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$term  = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );

		$query = new WP_Query(
			array(
				'post_type'           => array_values( $types ),
				'post_status'         => array( 'publish', 'private' ),
				's'                   => $term,
				'posts_per_page'      => 12,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		$results = array();
		foreach ( $query->posts as $found ) {
			if ( 'private' === $found->post_status && ! current_user_can( 'read_post', $found->ID ) ) {
				continue;
			}
			$type      = get_post_type_object( $found->post_type );
			$results[] = array(
				'id'    => (int) $found->ID,
				'title' => '' !== $found->post_title ? $found->post_title : '#' . $found->ID,
				'type'  => $type ? $type->labels->singular_name : $found->post_type,
			);
		}

		wp_send_json_success( $results );
	}
}
