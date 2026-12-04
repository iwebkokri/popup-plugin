<?php
/**
 * The "Popup" post type and its admin list screen.
 *
 * A popup is "live" while its status is Published. Drafts / Pending / Trash are never shown
 * to visitors (administrators can still preview them, see MCC_Popup_Frontend).
 *
 * The post type is registered with `show_ui` so ACF field groups can be attached to it too
 * (Location rule: Post Type = Popup).
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

class MCC_Popup_CPT {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
		add_filter( 'manage_' . MCC_POPUP_CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . MCC_POPUP_CPT . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . MCC_POPUP_CPT, array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . MCC_POPUP_CPT, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
	}

	/**
	 * "Turn on" / "Turn off" in the Bulk actions dropdown.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['mcc_turn_on']  = __( 'Turn popup ON', 'mcc-popup' );
		$actions['mcc_turn_off'] = __( 'Turn popup OFF', 'mcc-popup' );
		return $actions;
	}

	/**
	 * Apply a bulk on/off.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Chosen action.
	 * @param int[]  $ids      Selected popups.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( 'mcc_turn_on' !== $action && 'mcc_turn_off' !== $action ) {
			return $redirect;
		}
		$count = 0;
		foreach ( (array) $ids as $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				MCC_Popup_Admin::set_enabled( (int) $id, 'mcc_turn_on' === $action ? 1 : 0 );
				$count++;
			}
		}
		return add_query_arg(
			array(
				'mcc_toggled' => $count,
				'mcc_state'   => 'mcc_turn_on' === $action ? 'on' : 'off',
			),
			$redirect
		);
	}

	public static function bulk_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET['mcc_toggled'], $_GET['post_type'] ) || MCC_POPUP_CPT !== $_GET['post_type'] ) {
			return;
		}
		$count = absint( $_GET['mcc_toggled'] );
		$on    = isset( $_GET['mcc_state'] ) && 'on' === $_GET['mcc_state'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$message = $on
			/* translators: %d: number of popups */
			? sprintf( _n( '%d popup turned ON.', '%d popups turned ON.', $count, 'mcc-popup' ), $count )
			/* translators: %d: number of popups */
			: sprintf( _n( '%d popup turned OFF.', '%d popups turned OFF.', $count, 'mcc-popup' ), $count );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	public static function register() {
		$labels = array(
			'name'               => _x( 'Popups', 'post type general name', 'mcc-popup' ),
			'singular_name'      => _x( 'Popup', 'post type singular name', 'mcc-popup' ),
			'menu_name'          => _x( 'Popups', 'admin menu', 'mcc-popup' ),
			'name_admin_bar'     => _x( 'Popup', 'add new on admin bar', 'mcc-popup' ),
			'add_new'            => __( 'Add New', 'mcc-popup' ),
			'add_new_item'       => __( 'Add New Popup', 'mcc-popup' ),
			'new_item'           => __( 'New Popup', 'mcc-popup' ),
			'edit_item'          => __( 'Edit Popup', 'mcc-popup' ),
			'view_item'          => __( 'View Popup', 'mcc-popup' ),
			'all_items'          => __( 'All Popups', 'mcc-popup' ),
			'search_items'       => __( 'Search Popups', 'mcc-popup' ),
			'not_found'          => __( 'No popups found.', 'mcc-popup' ),
			'not_found_in_trash' => __( 'No popups found in Trash.', 'mcc-popup' ),
		);

		register_post_type(
			MCC_POPUP_CPT,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false, // Classic screen: keeps our meta boxes and ACF boxes simple.
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'menu_position'       => 58,
				'menu_icon'           => 'dashicons-megaphone',
				'capability_type'     => 'post',
				// Popups appear site-wide, so only administrators may create / edit / publish them.
				'capabilities'        => self::capabilities(),
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'page-attributes' ),
			)
		);
	}

	/**
	 * Capability needed to manage popups. Default: manage_options (administrators).
	 * Developers can widen it, e.g. to "edit_others_posts" for Editors.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'mcc_popup/capability', 'manage_options' );
	}

	/**
	 * Map every primitive post-type capability to the single admin capability.
	 *
	 * @return array
	 */
	private static function capabilities() {
		$cap  = self::capability();
		$caps = array();
		foreach ( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' ) as $primitive ) {
			$caps[ $primitive ] = $cap;
		}
		return $caps;
	}

	/**
	 * Friendlier "saved" notices.
	 *
	 * @param array $messages Existing messages.
	 * @return array
	 */
	public static function messages( $messages ) {
		$messages[ MCC_POPUP_CPT ] = array(
			0  => '',
			1  => __( 'Popup updated.', 'mcc-popup' ),
			2  => __( 'Field updated.', 'mcc-popup' ),
			3  => __( 'Field deleted.', 'mcc-popup' ),
			4  => __( 'Popup updated.', 'mcc-popup' ),
			5  => __( 'Popup restored to revision.', 'mcc-popup' ),
			6  => __( 'Popup published. It is now live on your site.', 'mcc-popup' ),
			7  => __( 'Popup saved.', 'mcc-popup' ),
			8  => __( 'Popup submitted.', 'mcc-popup' ),
			9  => __( 'Popup scheduled.', 'mcc-popup' ),
			10 => __( 'Popup draft updated. It is not live until you publish it.', 'mcc-popup' ),
		);
		return $messages;
	}

	/**
	 * Extra columns on Popups > All Popups.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$new['mcc_enabled'] = __( 'On / Off', 'mcc-popup' );
			}
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['mcc_content'] = __( 'Content', 'mcc-popup' );
				$new['mcc_trigger'] = __( 'Opens', 'mcc-popup' );
				$new['mcc_where']   = __( 'Where', 'mcc-popup' );
				$new['mcc_link']    = __( 'Button / link target', 'mcc-popup' );
			}
		}
		return $new;
	}

	/**
	 * Fill the extra columns.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Popup ID.
	 */
	public static function column_content( $column, $post_id ) {
		$s = MCC_Popup_Settings::get( $post_id );

		switch ( $column ) {
			case 'mcc_enabled':
				$on = ! empty( $s['enabled'] );
				if ( current_user_can( 'edit_post', $post_id ) ) {
					printf(
						'<button type="button" class="mcc-switch" role="switch" aria-checked="%1$s" data-id="%2$d" aria-label="%3$s"><span class="mcc-switch__track" aria-hidden="true"></span><span class="mcc-switch__text">%4$s</span></button>',
						$on ? 'true' : 'false',
						(int) $post_id,
						/* translators: %s: popup title */
						esc_attr( sprintf( __( 'Turn "%s" on or off', 'mcc-popup' ), get_the_title( $post_id ) ) ),
						$on ? esc_html__( 'On', 'mcc-popup' ) : esc_html__( 'Off', 'mcc-popup' )
					);
				} else {
					echo $on ? esc_html__( 'On', 'mcc-popup' ) : esc_html__( 'Off', 'mcc-popup' );
				}
				if ( 'publish' !== get_post_status( $post_id ) ) {
					echo '<br><small class="mcc-muted">' . esc_html__( 'Not published, so not live', 'mcc-popup' ) . '</small>';
				}
				break;

			case 'mcc_content':
				if ( 'shortcode' === $s['type'] ) {
					echo '<code>' . esc_html( wp_html_excerpt( $s['shortcode'], 60, '…' ) ) . '</code>';
				} elseif ( 'acf' === $s['image_source'] ) {
					/* translators: %s: ACF field name */
					echo esc_html( sprintf( __( 'Image from ACF field: %s', 'mcc-popup' ), $s['acf_image_field'] ) );
				} elseif ( $s['image_id'] ) {
					echo wp_get_attachment_image( $s['image_id'], array( 60, 60 ), false, array( 'style' => 'height:auto;max-width:60px' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					echo '&mdash;';
				}
				break;

			case 'mcc_trigger':
				echo esc_html( MCC_Popup_Settings::trigger_summary( $s ) );
				break;

			case 'mcc_where':
				echo esc_html( MCC_Popup_Settings::where_summary( $s ) );
				break;

			case 'mcc_link':
				echo '<code>#mcc-popup-' . (int) $post_id . '</code>';
				break;
		}
	}

	/**
	 * "Preview" link in the list table.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( MCC_POPUP_CPT === $post->post_type && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['mcc_preview'] = '<a href="' . esc_url( self::preview_url( $post->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview on site', 'mcc-popup' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Front-end URL that force-shows one popup to people who can edit it.
	 *
	 * @param int $post_id Popup ID.
	 * @return string
	 */
	public static function preview_url( $post_id ) {
		return add_query_arg( 'mcc_popup_preview', (int) $post_id, home_url( '/' ) );
	}
}
