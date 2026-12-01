<?php
/**
 * Boot + settings (option vafw_settings).
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core.
 */
class VAFW {

	const OPTION = 'vafw_settings';

	/**
	 * Hook everything.
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'textdomain' ) );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_wc_compat' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'start' ), 20 );
		add_action( 'rest_api_init', array( 'VAFW_REST', 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_picker' ), 5 );
		if ( is_admin() ) {
			VAFW_Admin::init();
		}
	}

	/**
	 * Hook WooCommerce unless the older "Vietnam Address Units" (vn-address) plugin is
	 * also active (both would edit the same fields, so this one steps aside and says so)
	 * or another plugin takes the WooCommerce address fields over (filter
	 * vafw_woocommerce_enabled). Data, PHP functions, REST API and picker stay available.
	 */
	public static function start() {
		if ( self::legacy_active() ) {
			add_action( 'admin_notices', array( __CLASS__, 'legacy_notice' ) );
		} elseif ( apply_filters( 'vafw_woocommerce_enabled', true ) ) {
			VAFW_WooCommerce::init();
		}
		/**
		 * Fires once the plugin is ready: functions, data and hooks are available.
		 *
		 * @param int $api VAFW_API_VERSION.
		 */
		do_action( 'vafw_loaded', VAFW_API_VERSION );
	}

	/**
	 * Register the ward / commune picker (script + style + config) without loading it.
	 * Loaded by the WooCommerce integration on address pages, or by vafw_enqueue_picker().
	 */
	public static function register_picker() {
		if ( wp_script_is( 'vafw', 'registered' ) ) {
			return;
		}
		$meta  = VAFW_Data::meta();
		$ver   = VAFW_VERSION . '-' . ( isset( $meta['as_of'] ) ? $meta['as_of'] : '0' );
		$codes = array();
		foreach ( VAFW_Data::provinces() as $p ) {
			$codes[ $p['key'] ] = $p['code'];
		}
		wp_register_style( 'vafw', VAFW_URL . 'assets/vafw.css', array(), $ver );
		wp_register_script(
			'vafw',
			VAFW_URL . 'assets/vafw.js',
			array(),
			$ver,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'vafw',
			'window.vafwConfig=' . wp_json_encode(
				array(
					'data'      => VAFW_Data::url(),
					'v'         => $ver,
					'provinces' => $codes,
					// WooCommerce address fields (#billing_city…) only when this plugin handles them.
					'woo'       => VAFW_WooCommerce::active() && (bool) self::setting( 'picker' ),
					'i18n'      => array(
						'pick'    => __( 'Choose a ward / commune from the list.', 'freeday-vietnam-address' ),
						'none'    => __( 'No ward / commune matches. Check the province.', 'freeday-vietnam-address' ),
						'state'   => __( 'Choose the province / city first.', 'freeday-vietnam-address' ),
						'list'    => __( 'Wards and communes', 'freeday-vietnam-address' ),
						'loading' => __( 'Loading…', 'freeday-vietnam-address' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Load the picker on the current page (front end).
	 */
	public static function enqueue_picker() {
		if ( ! did_action( 'wp_enqueue_scripts' ) && ! doing_action( 'wp_enqueue_scripts' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_picker' ), 20 );
			return;
		}
		self::register_picker();
		wp_enqueue_style( 'vafw' );
		wp_enqueue_script( 'vafw' );
	}

	/**
	 * Is the older vn-address plugin running?
	 *
	 * @return bool
	 */
	public static function legacy_active() {
		return defined( 'VNADDR_VERSION' );
	}

	/**
	 * Notice while both plugins are active.
	 */
	public static function legacy_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>Freeday Vietnam Address</strong>: '
			. esc_html__( 'the older "Vietnam Address Units" plugin is active, so this plugin does not change the address fields. Deactivate "Vietnam Address Units": the province keys, saved addresses and its settings carry over.', 'freeday-vietnam-address' )
			. '</p></div>';
	}

	/**
	 * On activation: take over the settings of vn-address if this plugin has none yet.
	 */
	public static function activate() {
		self::migrate();
	}

	/**
	 * Copy vnaddr_settings → vafw_settings once (same keys).
	 */
	public static function migrate() {
		if ( false === get_option( self::OPTION, false ) ) {
			$old = get_option( 'vnaddr_settings' );
			if ( is_array( $old ) ) {
				add_option( self::OPTION, array_intersect_key( $old, self::defaults() ) );
			}
		}
	}

	/**
	 * Bundled translations (languages/freeday-vietnam-address-<locale>.l10n.php).
	 *
	 * Kept on purpose until the Vietnamese language pack is approved on
	 * translate.wordpress.org; remove it (and languages/) then.
	 * Runs on init, as WordPress 6.7+ expects.
	 */
	public static function textdomain() {
		load_plugin_textdomain( 'freeday-vietnam-address', false, dirname( plugin_basename( VAFW_FILE ) ) . '/languages' );
	}

	/**
	 * HPOS + block cart/checkout.
	 */
	public static function declare_wc_compat() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', VAFW_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', VAFW_FILE, true );
		}
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'picker'        => 1, // Ward list with search on the city field.
			'strict'        => 1, // A Vietnamese address must use a ward of its province.
			'hide_postcode' => 1, // Vietnam addresses rarely use one.
			'reorder'       => 1, // Country → province → ward → street.
			'rest'          => 1, // Read-only REST API (freeday-vietnam-address/v1).
		);
	}

	/**
	 * Current settings.
	 *
	 * @param bool $filtered Apply the vafw_settings filter (false = as saved).
	 * @return array
	 */
	public static function settings( $filtered = true ) {
		self::migrate();
		$saved = get_option( self::OPTION, array() );
		$set   = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		if ( ! $filtered ) {
			return $set; // What the settings page saved.
		}
		/**
		 * Filters the settings in use (e.g. another plugin forcing the picker off).
		 *
		 * @param array $set picker, strict, hide_postcode, reorder, rest (1 / 0).
		 */
		$set = apply_filters( 'vafw_settings', $set );
		return is_array( $set ) ? $set : self::defaults();
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}
}
