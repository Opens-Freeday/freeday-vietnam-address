<?php
/**
 * WooCommerce: province list, field labels / order, ward picker script, validation
 * (block checkout, classic checkout, My Account addresses) and the ward code on orders.
 *
 * The ward is stored in the standard "city" field (official name, e.g. "Phường Bến Thành"),
 * so e-mails, invoices and shipping plugins show it without changes; its 5-digit code
 * is kept in order meta _vafw_billing_ward / _vafw_shipping_ward.
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce integration.
 */
class VAFW_WooCommerce {

	/**
	 * Hooked into WooCommerce?
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Does this plugin handle the WooCommerce address fields on this request?
	 *
	 * @return bool
	 */
	public static function active() {
		return self::$active;
	}

	/**
	 * Hook in when WooCommerce is there.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		self::$active = true;
		add_filter( 'woocommerce_states', array( __CLASS__, 'states' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'locale' ), 20 );
		add_filter( 'woocommerce_localisation_address_formats', array( __CLASS__, 'address_format' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Block checkout (Store API).
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'store_api_customer' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api_order' ), 10, 2 );
		// Classic checkout.
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'classic_order' ), 10, 2 );
		// Customer: every save (block checkout syncs the account from the order with a new
		// WC_Customer, classic checkout, My Account…) gets the official name + ward code.
		add_action( 'woocommerce_before_customer_object_save', array( __CLASS__, 'customer_save' ) );
		// My Account → Addresses.
		add_action( 'woocommerce_after_save_address_validation', array( __CLASS__, 'account_validate' ), 10, 4 );
		// Order screen.
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_billing' ) );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_shipping' ) );
	}

	/**
	 * The 34 provinces.
	 *
	 * @param array $states Country => states.
	 * @return array
	 */
	public static function states( $states ) {
		$list = VAFW_Data::states();
		if ( $list ) {
			$states['VN'] = $list;
		}
		return $states;
	}

	/**
	 * Vietnam: province required, "city" = ward / commune, no district, optional postcode.
	 *
	 * @param array $locale Country locale.
	 * @return array
	 */
	public static function locale( $locale ) {
		$vn      = isset( $locale['VN'] ) && is_array( $locale['VN'] ) ? $locale['VN'] : array();
		$reorder = (bool) VAFW::setting( 'reorder' );
		$merge   = static function ( $key, array $add ) use ( &$vn ) {
			$vn[ $key ] = array_merge( isset( $vn[ $key ] ) && is_array( $vn[ $key ] ) ? $vn[ $key ] : array(), $add );
		};
		$merge(
			'state',
			array_merge(
				array(
					'label'    => __( 'Province / City', 'freeday-vietnam-address' ),
					'required' => true,
					'hidden'   => false,
				),
				$reorder ? array( 'priority' => 41 ) : array()
			)
		);
		$merge(
			'city',
			array_merge(
				array(
					'label'    => __( 'Ward / Commune', 'freeday-vietnam-address' ),
					'required' => true,
					'hidden'   => false,
				),
				$reorder ? array( 'priority' => 42 ) : array()
			)
		);
		// Street after the ward. Works for both orders WooCommerce uses: classic forms
		// (country 40, address 50…) and the block checkout (country 1, address 40…).
		$merge(
			'address_1',
			array_merge(
				array(
					'label'       => __( 'House number, street', 'freeday-vietnam-address' ),
					'placeholder' => __( 'e.g. 12 Lê Lợi', 'freeday-vietnam-address' ),
				),
				$reorder ? array( 'priority' => 45 ) : array()
			)
		);
		if ( $reorder ) {
			$merge( 'address_2', array( 'priority' => 46 ) );
		}
		if ( VAFW::setting( 'hide_postcode' ) ) {
			$merge(
				'postcode',
				array(
					'required' => false,
					'hidden'   => true,
				)
			);
		}
		$locale['VN'] = $vn;
		return $locale;
	}

	/**
	 * Printed address: ward then province ("Phường Bến Thành, TP. Hồ Chí Minh").
	 *
	 * @param array $formats Formats.
	 * @return array
	 */
	public static function address_format( $formats ) {
		/**
		 * Filters the Vietnamese address format (WooCommerce placeholders).
		 *
		 * @param string $format Default "{name}\n{company}\n{address_1}\n{address_2}\n{city}, {state}\n{country}".
		 */
		$formats['VN'] = (string) apply_filters( 'vafw_address_format', "{name}\n{company}\n{address_1}\n{address_2}\n{city}, {state}\n{country}" );
		return $formats;
	}

	/**
	 * The ward picker on checkout, cart and My Account (filter vafw_load_picker for other pages).
	 */
	public static function assets() {
		if ( ! VAFW::setting( 'picker' ) ) {
			return;
		}
		$on = ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_account_page' ) && is_account_page() );
		if ( apply_filters( 'vafw_load_picker', $on ) ) {
			VAFW::enqueue_picker();
		}
	}

	/**
	 * Check one address. Returns the official ward or a WP_Error (null = not a checked address).
	 *
	 * @param string $country Country.
	 * @param string $state   Province key.
	 * @param string $city    Ward as typed.
	 * @param string $label   "Billing" / "Shipping" (for the message).
	 * @return array|WP_Error|null
	 */
	public static function check( $country, $state, $city, $label ) {
		if ( 'VN' !== strtoupper( (string) $country ) ) {
			return null;
		}
		if ( ! VAFW_Data::province( $state ) ) {
			return null; // WooCommerce itself reports an unknown / missing province.
		}
		$ward = VAFW_Data::find_ward( $state, $city );
		if ( $ward ) {
			return $ward;
		}
		if ( ! VAFW::setting( 'strict' ) || '' === trim( (string) $city ) ) {
			return null; // Empty: WooCommerce's own "required field" message.
		}
		$p = VAFW_Data::province( $state );
		return new WP_Error(
			'vafw_invalid_ward',
			sprintf(
				/* translators: 1: "Billing address" / "Shipping address", 2: what was typed, 3: province name */
				__( '%1$s: “%2$s” is not a ward / commune of %3$s. Choose one from the list.', 'freeday-vietnam-address' ),
				$label,
				$city,
				$p['short']
			)
		);
	}

	/**
	 * Address label for messages.
	 *
	 * @param string $type billing|shipping.
	 * @return string
	 */
	private static function label( $type ) {
		return 'billing' === $type ? __( 'Billing address', 'freeday-vietnam-address' ) : __( 'Shipping address', 'freeday-vietnam-address' );
	}

	/**
	 * Block checkout, place order: refuse a ward that is not in its province. (The name and
	 * code are written when the customer is saved: customer_save().)
	 *
	 * @param WC_Customer     $customer Customer.
	 * @param WP_REST_Request $request  Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a ward is not valid.
	 */
	public static function store_api_customer( $customer, $request ) {
		$types = WC()->cart && WC()->cart->needs_shipping() ? array( 'billing', 'shipping' ) : array( 'billing' );
		foreach ( $types as $type ) {
			$r = self::check(
				call_user_func( array( $customer, "get_{$type}_country" ) ),
				call_user_func( array( $customer, "get_{$type}_state" ) ),
				call_user_func( array( $customer, "get_{$type}_city" ) ),
				self::label( $type )
			);
			if ( is_wp_error( $r ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'vafw_invalid_ward', esc_html( $r->get_error_message() ), 400 );
			}
		}
	}

	/**
	 * Any customer save: official ward name + code (meta _vafw_billing_ward / _vafw_shipping_ward).
	 *
	 * @param WC_Customer $customer Customer about to be saved.
	 */
	public static function customer_save( $customer ) {
		if ( $customer instanceof WC_Customer ) {
			self::stamp( $customer );
		}
	}

	/**
	 * Official ward name in the city field + its code in meta _vafw_{billing|shipping}_ward,
	 * on an order or a customer (both WC_Data). Not a Vietnamese address / no ward: meta removed.
	 * WooCommerce saves the object afterwards.
	 *
	 * @param WC_Order|WC_Customer $object Order or customer.
	 * @param string[]             $types  billing and / or shipping.
	 */
	public static function stamp( $object, array $types = array( 'billing', 'shipping' ) ) {
		foreach ( $types as $type ) {
			$city = call_user_func( array( $object, "get_{$type}_city" ) );
			$r    = self::check(
				call_user_func( array( $object, "get_{$type}_country" ) ),
				call_user_func( array( $object, "get_{$type}_state" ) ),
				$city,
				self::label( $type )
			);
			if ( is_array( $r ) ) {
				if ( $r['name'] !== $city ) {
					call_user_func( array( $object, "set_{$type}_city" ), $r['name'] );
				}
				$object->update_meta_data( "_vafw_{$type}_ward", $r['code'] );
			} else {
				$object->delete_meta_data( "_vafw_{$type}_ward" );
			}
		}
	}

	/**
	 * Official ward name + code on the order (any checkout).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function stamp_order( $order ) {
		self::stamp( $order );
	}

	/**
	 * Block checkout: the order.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 */
	public static function store_api_order( $order, $request ) {
		self::stamp_order( $order );
	}

	/**
	 * Classic checkout validation.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function classic_validate( $data, $errors ) {
		$types = array( 'billing' );
		if ( ! empty( $data['ship_to_different_address'] ) && WC()->cart && WC()->cart->needs_shipping() ) {
			$types[] = 'shipping';
		}
		foreach ( $types as $type ) {
			$r = self::check(
				isset( $data[ "{$type}_country" ] ) ? $data[ "{$type}_country" ] : '',
				isset( $data[ "{$type}_state" ] ) ? $data[ "{$type}_state" ] : '',
				isset( $data[ "{$type}_city" ] ) ? $data[ "{$type}_city" ] : '',
				self::label( $type )
			);
			if ( is_wp_error( $r ) ) {
				$errors->add( 'validation', esc_html( $r->get_error_message() ), array( 'id' => "{$type}_city" ) );
			}
		}
	}

	/**
	 * Classic checkout: the order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Posted data.
	 */
	public static function classic_order( $order, $data ) {
		self::stamp_order( $order );
	}

	/**
	 * My Account → Addresses: refuse a ward that is not in its province (WooCommerce then
	 * does not save; when it saves, customer_save() writes the official name + code).
	 *
	 * @param int         $user_id      User.
	 * @param string      $address_type billing|shipping.
	 * @param array       $address      Fields.
	 * @param WC_Customer $customer     Customer (WooCommerce 3.6+).
	 */
	public static function account_validate( $user_id, $address_type, $address = array(), $customer = null ) {
		$type = 'shipping' === $address_type ? 'shipping' : 'billing';
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the nonce before this action.
		$get = static function ( $k ) use ( $type ) {
			return isset( $_POST[ "{$type}_{$k}" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "{$type}_{$k}" ] ) ) : '';
		};
		// phpcs:enable
		$r = self::check( $get( 'country' ), $get( 'state' ), $get( 'city' ), self::label( $type ) );
		if ( is_wp_error( $r ) ) {
			wc_add_notice( esc_html( $r->get_error_message() ), 'error' );
		}
	}

	/**
	 * Ward code on the order screen.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  billing|shipping.
	 */
	private static function admin_code( $order, $type ) {
		$code = $order instanceof WC_Order ? (string) $order->get_meta( "_vafw_{$type}_ward" ) : '';
		if ( '' === $code && $order instanceof WC_Order ) {
			$code = (string) $order->get_meta( "_vnaddr_{$type}_ward" ); // Orders placed with vn-address.
		}
		if ( '' !== $code ) {
			echo '<p class="vafw-code"><strong>' . esc_html__( 'Ward / commune code:', 'freeday-vietnam-address' ) . '</strong> ' . esc_html( $code ) . '</p>';
		}
	}

	/**
	 * Billing side of the order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_billing( $order ) {
		self::admin_code( $order, 'billing' );
	}

	/**
	 * Shipping side of the order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_shipping( $order ) {
		self::admin_code( $order, 'shipping' );
	}
}
