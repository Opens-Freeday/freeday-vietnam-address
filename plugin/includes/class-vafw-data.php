<?php
/**
 * Reads the bundled data (data/*.json, built by tools/fetch-data.mjs from the
 * official registry of the General Statistics Office).
 *
 * @package FreedayVietnamAddress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data access.
 */
class VAFW_Data {

	/**
	 * Cache of decoded files.
	 *
	 * @var array<string,mixed>
	 */
	private static $cache = array();

	/**
	 * Ward code => province code, for all wards (built on first use by ward()).
	 *
	 * @var array<string,string>|null
	 */
	private static $index = null;

	/**
	 * Folder holding provinces.json, meta.json and wards/. Filter: vafw_data_dir.
	 *
	 * @return string
	 */
	public static function dir() {
		return trailingslashit( (string) apply_filters( 'vafw_data_dir', VAFW_DIR . 'data' ) );
	}

	/**
	 * Public URL of the data folder (the checkout script loads wards/<code>.json from it).
	 *
	 * @return string
	 */
	public static function url() {
		return trailingslashit( (string) apply_filters( 'vafw_data_url', VAFW_URL . 'data' ) );
	}

	/**
	 * Decode a JSON file of the data folder.
	 *
	 * @param string $rel Path relative to dir().
	 * @return array
	 */
	private static function read( $rel ) {
		if ( ! isset( self::$cache[ $rel ] ) ) {
			$file = self::dir() . $rel;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$raw                 = is_readable( $file ) ? file_get_contents( $file ) : '';
			$data                = $raw ? json_decode( $raw, true ) : null;
			self::$cache[ $rel ] = is_array( $data ) ? $data : array();
		}
		return self::$cache[ $rel ];
	}

	/**
	 * Data set information (source, date, counts).
	 *
	 * @return array
	 */
	public static function meta() {
		return self::read( 'meta.json' );
	}

	/**
	 * Provinces as stored: list of { code, key, name, short, type }.
	 *
	 * @return array[]
	 */
	public static function provinces() {
		return self::read( 'provinces.json' );
	}

	/**
	 * WooCommerce states for VN: key => short name, in the data order.
	 *
	 * @return array<string,string>
	 */
	public static function states() {
		$out = array();
		foreach ( self::provinces() as $p ) {
			$out[ $p['key'] ] = $p['short'];
		}
		return $out;
	}

	/**
	 * Province record from a key ('HCM') or an official code ('79').
	 *
	 * @param string $province Key or code.
	 * @return array|null
	 */
	public static function province( $province ) {
		$province = strtoupper( trim( (string) $province ) );
		foreach ( self::provinces() as $p ) {
			if ( $p['key'] === $province || $p['code'] === $province ) {
				return $p;
			}
		}
		return null;
	}

	/**
	 * Wards of a province.
	 *
	 * @param string $province Key or code.
	 * @return array<string,string> code => name.
	 */
	public static function wards( $province ) {
		$p = self::province( $province );
		if ( ! $p ) {
			return array();
		}
		$out = array();
		foreach ( self::read( 'wards/' . $p['code'] . '.json' ) as $row ) {
			if ( is_array( $row ) && isset( $row[0], $row[1] ) ) {
				$out[ (string) $row[0] ] = (string) $row[1];
			}
		}
		return $out;
	}

	/**
	 * One ward anywhere in Vietnam from its official 5-digit code (codes are unique
	 * nationwide), with its province.
	 *
	 * @param string $code 5-digit code, e.g. '26743'.
	 * @return array{code: string, name: string, province: array}|null
	 */
	public static function ward( $code ) {
		$code = trim( (string) $code );
		if ( ! preg_match( '/^\d{5}$/', $code ) ) {
			return null;
		}
		if ( null === self::$index ) {
			self::$index = array();
			foreach ( self::provinces() as $p ) {
				foreach ( array_keys( self::wards( $p['code'] ) ) as $c ) {
					self::$index[ (string) $c ] = $p['code'];
				}
			}
		}
		if ( ! isset( self::$index[ $code ] ) ) {
			return null;
		}
		$p     = self::province( self::$index[ $code ] );
		$wards = self::wards( $p['code'] );
		return array(
			'code'     => $code,
			'name'     => $wards[ $code ],
			'province' => $p,
		);
	}

	/**
	 * Lower-case, NFC, single spaces.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function norm( $s ) {
		$s = (string) $s;
		if ( class_exists( 'Normalizer' ) ) {
			$s = (string) Normalizer::normalize( $s, Normalizer::FORM_C );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', self::lower( $s ) ) );
	}

	/**
	 * Lower case without needing mbstring (not every host has it): ASCII + Vietnamese letters.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function lower( $s ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $s, 'UTF-8' );
		}
		static $map = null;
		if ( null === $map ) {
			$up  = preg_split( '//u', 'ÀÁẢÃẠĂẰẮẲẴẶÂẦẤẨẪẬĐÈÉẺẼẸÊỀẾỂỄỆÌÍỈĨỊÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢÙÚỦŨỤƯỪỨỬỮỰỲÝỶỸỴ', -1, PREG_SPLIT_NO_EMPTY );
			$low = preg_split( '//u', 'àáảãạăằắẳẵặâầấẩẫậđèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵ', -1, PREG_SPLIT_NO_EMPTY );
			$map = array_combine( $up, $low );
		}
		return strtr( strtolower( $s ), $map );
	}

	/**
	 * Without the unit type ("Phường", "Xã", "Đặc khu"; also "P." / "X.").
	 *
	 * @param string $s Normalised name.
	 * @return string
	 */
	public static function bare( $s ) {
		return trim( preg_replace( '/^(phường|xã|đặc khu|p\.|x\.)\s*/u', '', $s ) );
	}

	/**
	 * Without accents (for "ben thanh" typed on a keyboard without Vietnamese input).
	 *
	 * @param string $s Normalised name.
	 * @return string
	 */
	public static function fold( $s ) {
		// remove_accents() (WordPress) covers precomposed Vietnamese letters; norm() made them NFC when intl is there.
		return str_replace( array( 'đ', 'Đ' ), 'd', remove_accents( $s ) );
	}

	/**
	 * Find a ward of a province from free text or a code. Tries, in order: the 5-digit
	 * code, the exact official name, the name without its type, then the same without
	 * accents — a looser match is used only when it designates exactly one ward
	 * (e.g. "Xã Thanh An" / "Xã Thạnh An" both exist in TP. Hồ Chí Minh).
	 *
	 * @param string $province Key or code.
	 * @param string $text     What was typed.
	 * @return array{code: string, name: string}|null
	 */
	public static function find_ward( $province, $text ) {
		/**
		 * Filters the ward found for what was typed (also used by the checkout check).
		 *
		 * @param array|null $ward     array{code, name} or null when none / ambiguous.
		 * @param string     $province Province key or code.
		 * @param string     $text     What was typed.
		 */
		$ward = apply_filters( 'vafw_find_ward', self::match( $province, $text ), $province, $text );
		return is_array( $ward ) && isset( $ward['code'], $ward['name'] ) ? $ward : null;
	}

	/**
	 * The matching behind find_ward().
	 *
	 * @param string $province Key or code.
	 * @param string $text     What was typed.
	 * @return array{code: string, name: string}|null
	 */
	private static function match( $province, $text ) {
		$wards = self::wards( $province );
		$text  = trim( (string) $text );
		if ( ! $wards || '' === $text ) {
			return null;
		}
		if ( preg_match( '/^\d{5}$/', $text ) ) {
			return isset( $wards[ $text ] ) ? array( 'code' => $text, 'name' => $wards[ $text ] ) : null;
		}
		$t      = self::norm( $text );
		$checks = array(
			static function ( $n ) use ( $t ) {
				return $n === $t;
			},
			static function ( $n ) use ( $t ) {
				return self::bare( $n ) === self::bare( $t );
			},
			static function ( $n ) use ( $t ) {
				return self::fold( $n ) === self::fold( $t );
			},
			static function ( $n ) use ( $t ) {
				return self::fold( self::bare( $n ) ) === self::fold( self::bare( $t ) );
			},
		);
		foreach ( $checks as $check ) {
			$hits = array();
			foreach ( $wards as $code => $name ) {
				if ( $check( self::norm( $name ) ) ) {
					$hits[ $code ] = $name;
				}
			}
			if ( 1 === count( $hits ) ) {
				$code = (string) key( $hits );
				return array( 'code' => $code, 'name' => $hits[ $code ] );
			}
			if ( count( $hits ) > 1 ) {
				return null; // Ambiguous at this level: a looser one would be too.
			}
		}
		return null;
	}
}
