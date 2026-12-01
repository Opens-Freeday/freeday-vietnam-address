<?php
/**
 * Plugin Name:       Freeday Vietnam Address
 * Plugin URI:        https://opens.freedayos.com/freeday-vietnam-address/
 * Description:       Vietnam's official 34 provinces and 3,321 wards / communes for WooCommerce addresses: searchable ward picker, validation and a REST API.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Freeday Technology Teams
 * Author URI:        https://opens.freedayos.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       freeday-vietnam-address
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VAFW_VERSION', '1.0.0' );
/*
 * Version of the public API below (functions, hooks, REST, picker attributes, meta keys).
 * Raised when something is added; nothing listed in readme.txt → "Developers" is removed
 * or changed in a breaking way without a new major version. Other plugins check it:
 * defined( 'VAFW_API_VERSION' ) && VAFW_API_VERSION >= 1.
 */
define( 'VAFW_API_VERSION', 1 );
define( 'VAFW_FILE', __FILE__ );
define( 'VAFW_DIR', plugin_dir_path( __FILE__ ) );
define( 'VAFW_URL', plugin_dir_url( __FILE__ ) );

require_once VAFW_DIR . 'includes/class-vafw-data.php';
require_once VAFW_DIR . 'includes/class-vafw.php';
require_once VAFW_DIR . 'includes/class-vafw-woocommerce.php';
require_once VAFW_DIR . 'includes/class-vafw-admin.php';
require_once VAFW_DIR . 'includes/class-vafw-rest.php';

register_activation_hook( __FILE__, array( 'VAFW', 'activate' ) );

VAFW::boot();

/**
 * Provinces: key => short name (e.g. 'HCM' => 'TP. Hồ Chí Minh').
 *
 * @return array<string,string>
 */
function vafw_provinces() {
	return VAFW_Data::states();
}

/**
 * Wards / communes of a province (key such as 'HCM' or official code such as '79').
 *
 * @param string $province Province key or code.
 * @return array<string,string> ward code => official name ("Phường Bến Thành").
 */
function vafw_wards( $province ) {
	return VAFW_Data::wards( $province );
}

/**
 * Find a ward of a province from what a customer typed.
 *
 * @param string $province Province key or code.
 * @param string $text     Ward name ("Phường Bến Thành", "Bến Thành", "ben thanh"…) or 5-digit code.
 * @return array{code: string, name: string}|null
 */
function vafw_find_ward( $province, $text ) {
	return VAFW_Data::find_ward( $province, $text );
}

/**
 * One province from its key ('HCM') or official code ('79').
 *
 * @param string $province Key or code.
 * @return array{code: string, key: string, name: string, short: string, type: string}|null
 */
function vafw_get_province( $province ) {
	return VAFW_Data::province( $province );
}

/**
 * One ward / commune anywhere in Vietnam from its official 5-digit code, with its province.
 * Use it to show an address saved as a code (e.g. order meta _vafw_billing_ward).
 *
 * @param string $code 5-digit code, e.g. '26743'.
 * @return array{code: string, name: string, province: array}|null
 */
function vafw_get_ward( $code ) {
	return VAFW_Data::ward( $code );
}

/**
 * Load the ward / commune picker on the current front-end page, for forms other than
 * WooCommerce's. Mark the ward input with data attributes:
 *
 *   <select name="province" id="my-province">…keys (HCM) or codes (79)…</select>
 *   <input name="ward" data-vafw-ward data-vafw-province="#my-province" data-vafw-code="#my-ward-code">
 *   <input type="hidden" name="ward_code" id="my-ward-code">
 *
 * Optional: data-vafw-country="#my-country" (picker only when its value is "VN").
 * JavaScript: window.vafw.attach( input, { province, country, code } ) for inputs added later.
 * Check the value again on the server with vafw_find_ward().
 */
function vafw_enqueue_picker() {
	VAFW::enqueue_picker();
}
