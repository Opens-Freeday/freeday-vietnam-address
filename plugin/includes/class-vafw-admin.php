<?php
/**
 * Settings → Vietnam Address: data set information, options, REST API, ward lookup.
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page.
 */
class VAFW_Admin {

	const SLUG = 'freeday-vietnam-address';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_vafw_save', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VAFW_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		self::$hook = (string) add_options_page( __( 'Freeday Vietnam Address', 'freeday-vietnam-address' ), __( 'Vietnam Address', 'freeday-vietnam-address' ), 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/**
	 * Screen id of the settings page (set by menu()).
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Script + style of the settings page (look-up table), only on that page.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function assets( $hook_suffix ) {
		if ( '' === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}
		$meta = VAFW_Data::meta();
		$ver  = VAFW_VERSION . '-' . ( isset( $meta['as_of'] ) ? $meta['as_of'] : '0' );
		wp_enqueue_style( 'vafw-admin', VAFW_URL . 'assets/vafw-admin.css', array(), $ver );
		wp_enqueue_script( 'vafw-admin', VAFW_URL . 'assets/vafw-admin.js', array(), $ver, true );
		wp_add_inline_script(
			'vafw-admin',
			'window.vafwAdmin=' . wp_json_encode(
				array(
					'data' => VAFW_Data::url(),
					'v'    => $ver,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * "Settings" link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'freeday-vietnam-address' ) . '</a>' );
		return $links;
	}

	/**
	 * Option rows: key => [label, help].
	 *
	 * @return array
	 */
	private static function fields() {
		return array(
			'picker'        => array( __( 'Ward picker', 'freeday-vietnam-address' ), __( 'On checkout, cart and My Account, the ward / commune field opens a searchable list of the chosen province (typing without accents works).', 'freeday-vietnam-address' ) ),
			'strict'        => array( __( 'Require a valid ward', 'freeday-vietnam-address' ), __( 'A Vietnamese address is refused unless its ward / commune belongs to its province. Close spellings are corrected to the official name.', 'freeday-vietnam-address' ) ),
			'reorder'       => array( __( 'Field order', 'freeday-vietnam-address' ), __( 'Country → province / city → ward / commune → house number and street.', 'freeday-vietnam-address' ) ),
			'hide_postcode' => array( __( 'Hide postcode', 'freeday-vietnam-address' ), __( 'Vietnamese addresses rarely use one.', 'freeday-vietnam-address' ) ),
			'rest'          => array( __( 'REST API', 'freeday-vietnam-address' ), __( 'Public read-only endpoints (freeday-vietnam-address/v1) so any form, theme or app can list provinces and wards.', 'freeday-vietnam-address' ) ),
		);
	}

	/**
	 * Save the options.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'freeday-vietnam-address' ) );
		}
		check_admin_referer( 'vafw_save' );
		$out = array();
		foreach ( array_keys( self::fields() ) as $key ) {
			$out[ $key ] = empty( $_POST[ $key ] ) ? 0 : 1;
		}
		update_option( VAFW::OPTION, $out );
		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'options-general.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$meta  = VAFW_Data::meta();
		$set   = VAFW::settings( false );
		$live  = VAFW::settings();
		$types = isset( $meta['ward_types'] ) && is_array( $meta['ward_types'] ) ? $meta['ward_types'] : array();
		$codes = array();
		foreach ( VAFW_Data::provinces() as $p ) {
			$codes[ $p['key'] ] = $p['code'];
		}
		$wards = isset( $meta['wards'] ) ? number_format_i18n( (int) $meta['wards'] ) : '0';
		if ( $types ) {
			$parts = array();
			foreach ( $types as $type => $count ) {
				$parts[] = number_format_i18n( (int) $count ) . ' ' . $type;
			}
			$wards .= ' (' . implode( ', ', $parts ) . ')';
		}

		echo '<div class="wrap vafw-admin"><h1>' . esc_html__( 'Freeday Vietnam Address', 'freeday-vietnam-address' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a "saved" message after the redirect from save().
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'freeday-vietnam-address' ) . '</p></div>';
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'WooCommerce is not active: the data is available to other plugins (vafw_provinces(), vafw_wards()) and through the REST API, but no address form uses it.', 'freeday-vietnam-address' ) . '</p></div>';
		} elseif ( ! VAFW::legacy_active() && ! VAFW_WooCommerce::active() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Another plugin handles the WooCommerce address fields (filter vafw_woocommerce_enabled), so the WooCommerce options below have no effect. Data, REST API and picker stay available.', 'freeday-vietnam-address' ) . '</p></div>';
		}
		if ( $live !== $set ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Another plugin changes some of these options (filter vafw_settings): what is saved here may not be what is in use.', 'freeday-vietnam-address' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Data set', 'freeday-vietnam-address' ) . '</h2>';
		echo '<table class="widefat striped vafw-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Source', 'freeday-vietnam-address' ) . '</th><td>';
		if ( isset( $meta['source'], $meta['source_url'] ) ) {
			echo '<a href="' . esc_url( $meta['source_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $meta['source'] ) . '</a>';
		} else {
			echo '—';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Legal basis', 'freeday-vietnam-address' ) . '</th><td>' . esc_html( isset( $meta['legal_basis'] ) ? $meta['legal_basis'] : '—' ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Valid as of', 'freeday-vietnam-address' ) . '</th><td>' . esc_html( isset( $meta['as_of'] ) ? wp_date( get_option( 'date_format' ), strtotime( $meta['as_of'] . ' 12:00:00' ) ) : '—' ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Provinces / cities', 'freeday-vietnam-address' ) . '</th><td>' . esc_html( isset( $meta['provinces'] ) ? number_format_i18n( (int) $meta['provinces'] ) : '0' ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Wards / communes', 'freeday-vietnam-address' ) . '</th><td>' . esc_html( $wards ) . '</td></tr>';
		echo '</tbody></table>';
		echo '<p class="description vafw-note">' . esc_html__( 'When the State changes administrative units, a plugin update brings the new list. Province keys (HCM, HN…) never change, so shipping zones and saved addresses keep working.', 'freeday-vietnam-address' ) . '</p>';

		echo '<h2>' . esc_html__( 'Options', 'freeday-vietnam-address' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'vafw_save' );
		echo '<input type="hidden" name="action" value="vafw_save"><table class="form-table" role="presentation"><tbody>';
		foreach ( self::fields() as $key => $f ) {
			echo '<tr><th scope="row">' . esc_html( $f[0] ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" ' . checked( ! empty( $set[ $key ] ), true, false ) . '> ' . esc_html( $f[1] ) . '</label></td></tr>';
		}
		echo '</tbody></table>';
		submit_button();
		echo '</form>';

		if ( ! empty( $live['rest'] ) ) {
			$base = rest_url( VAFW_REST::NS );
			echo '<h2>' . esc_html__( 'REST API', 'freeday-vietnam-address' ) . '</h2><ul class="vafw-endpoints">';
			foreach ( array( '/provinces', '/provinces/HCM/wards?search=ben thanh', '/lookup?province=HN&ward=hoan kiem', '/wards/26743', '/meta' ) as $path ) {
				echo '<li><a href="' . esc_url( $base . $path ) . '" target="_blank" rel="noopener noreferrer"><code>GET ' . esc_html( '/wp-json/' . VAFW_REST::NS . $path ) . '</code></a></li>';
			}
			echo '</ul>';
		}

		echo '<h2>' . esc_html__( 'Look up a ward / commune', 'freeday-vietnam-address' ) . '</h2>';
		echo '<p><label class="screen-reader-text" for="vafw-lookup-p">' . esc_html__( 'Province / City', 'freeday-vietnam-address' ) . '</label><select id="vafw-lookup-p">';
		foreach ( VAFW_Data::states() as $key => $name ) {
			echo '<option value="' . esc_attr( $codes[ $key ] ) . '">' . esc_html( $name . ' (' . $key . ' · ' . $codes[ $key ] . ')' ) . '</option>';
		}
		echo '</select> <label class="screen-reader-text" for="vafw-lookup-q">' . esc_html__( 'Name or code…', 'freeday-vietnam-address' ) . '</label><input type="search" id="vafw-lookup-q" class="regular-text" placeholder="' . esc_attr__( 'Name or code…', 'freeday-vietnam-address' ) . '"></p>';
		echo '<p id="vafw-lookup-n" class="description" aria-live="polite"></p>';
		echo '<table class="widefat striped vafw-table"><thead><tr><th class="vafw-code-col">' . esc_html__( 'Code', 'freeday-vietnam-address' ) . '</th><th>' . esc_html__( 'Name', 'freeday-vietnam-address' ) . '</th></tr></thead><tbody id="vafw-lookup-r"></tbody></table>';
		echo '</div>';
	}
}
