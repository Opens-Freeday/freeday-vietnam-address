<?php
/**
 * Remove the plugin's option (on every site of a network). Addresses and ward codes
 * already saved on orders and customers stay: they are part of those records.
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $vafw_site_id ) {
		switch_to_blog( $vafw_site_id );
		delete_option( 'vafw_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'vafw_settings' );
}
