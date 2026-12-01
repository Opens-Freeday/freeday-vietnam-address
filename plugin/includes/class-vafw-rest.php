<?php
/**
 * Read-only REST API (public data, no login): namespace freeday-vietnam-address/v1.
 *
 *   GET /provinces                              all provinces / cities
 *   GET /provinces/{province}/wards[?search=]  wards of one province (key "HCM" or code "79");
 *                                               search ignores accents and the unit type
 *   GET /lookup?province=HCM&ward=ben thanh     official ward for what someone typed (404 if none / ambiguous)
 *   GET /wards/{code}                           one ward from its 5-digit code, with its province
 *   GET /meta                                   data set: source, date, counts
 *
 * Turn off in Settings → Vietnam Address (option "REST API") or with the
 * vafw_rest_enabled filter.
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes.
 */
class VAFW_REST {

	const NS = 'freeday-vietnam-address/v1';

	/**
	 * Register the routes.
	 */
	public static function register() {
		if ( ! apply_filters( 'vafw_rest_enabled', (bool) VAFW::setting( 'rest' ) ) ) {
			return;
		}
		// Public on purpose: the official list of administrative units, no personal data,
		// nothing written. Same data as the static files under data/ that the checkout loads.
		$read = array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
		);
		register_rest_route( self::NS, '/provinces', array_merge( $read, array( 'callback' => array( __CLASS__, 'provinces' ) ) ) );
		register_rest_route(
			self::NS,
			'/provinces/(?P<province>[A-Za-z0-9]{2,3})/wards',
			array_merge(
				$read,
				array(
					'callback' => array( __CLASS__, 'wards' ),
					'args'     => array(
						'search' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				)
			)
		);
		register_rest_route(
			self::NS,
			'/lookup',
			array_merge(
				$read,
				array(
					'callback' => array( __CLASS__, 'lookup' ),
					'args'     => array(
						'province' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'ward'     => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				)
			)
		);
		register_rest_route( self::NS, '/wards/(?P<code>\d{5})', array_merge( $read, array( 'callback' => array( __CLASS__, 'ward' ) ) ) );
		register_rest_route( self::NS, '/meta', array_merge( $read, array( 'callback' => array( __CLASS__, 'meta' ) ) ) );
	}

	/**
	 * Cacheable response (the data only changes with a plugin update).
	 *
	 * @param mixed $data Data.
	 * @return WP_REST_Response
	 */
	private static function ok( $data ) {
		$res = rest_ensure_response( $data );
		$res->header( 'Cache-Control', 'public, max-age=86400' );
		return $res;
	}

	/**
	 * Unknown province.
	 *
	 * @param string $province What was asked.
	 * @return WP_Error
	 */
	private static function no_province( $province ) {
		return new WP_Error( 'vafw_unknown_province', sprintf( /* translators: %s: province key or code */ __( 'Unknown province: %s', 'freeday-vietnam-address' ), $province ), array( 'status' => 404 ) );
	}

	/**
	 * GET /provinces.
	 *
	 * @return WP_REST_Response
	 */
	public static function provinces() {
		return self::ok( array_values( VAFW_Data::provinces() ) );
	}

	/**
	 * GET /provinces/{province}/wards.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function wards( $req ) {
		$p = VAFW_Data::province( $req['province'] );
		if ( ! $p ) {
			return self::no_province( $req['province'] );
		}
		$q   = VAFW_Data::fold( VAFW_Data::bare( VAFW_Data::norm( (string) $req['search'] ) ) );
		$out = array();
		foreach ( VAFW_Data::wards( $p['code'] ) as $code => $name ) {
			if ( '' === $q || false !== strpos( VAFW_Data::fold( VAFW_Data::bare( VAFW_Data::norm( $name ) ) ), $q ) || 0 === strpos( (string) $code, $q ) ) {
				$out[] = array(
					'code' => (string) $code,
					'name' => $name,
				);
			}
		}
		return self::ok(
			array(
				'province' => $p,
				'wards'    => $out,
			)
		);
	}

	/**
	 * GET /lookup.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function lookup( $req ) {
		$p = VAFW_Data::province( $req['province'] );
		if ( ! $p ) {
			return self::no_province( $req['province'] );
		}
		$w = VAFW_Data::find_ward( $p['code'], $req['ward'] );
		if ( ! $w ) {
			return new WP_Error( 'vafw_no_ward', __( 'No single ward / commune of this province matches.', 'freeday-vietnam-address' ), array( 'status' => 404 ) );
		}
		return self::ok(
			array(
				'province' => $p,
				'ward'     => $w,
			)
		);
	}

	/**
	 * GET /wards/{code}: one ward anywhere in Vietnam, with its province.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ward( $req ) {
		$w = VAFW_Data::ward( $req['code'] );
		if ( ! $w ) {
			return new WP_Error( 'vafw_unknown_ward', __( 'Unknown ward / commune code.', 'freeday-vietnam-address' ), array( 'status' => 404 ) );
		}
		return self::ok(
			array(
				'province' => $w['province'],
				'ward'     => array(
					'code' => $w['code'],
					'name' => $w['name'],
				),
			)
		);
	}

	/**
	 * GET /meta.
	 *
	 * @return WP_REST_Response
	 */
	public static function meta() {
		$m = VAFW_Data::meta();
		unset( $m['sha256'] );
		return self::ok( array_merge( $m, array( 'plugin_version' => VAFW_VERSION ) ) );
	}
}
