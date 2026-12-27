<?php
defined( 'ABSPATH' ) || exit;

final class WDG_Exif {
	public static function shutter( $input ) {
		$value = trim( (string) $input ); $value = preg_replace( '/\s*s$/i', '', $value ); $value = trim( $value );
		if ( $value === '' ) { return ''; }
		if ( strlen( $value ) > 80 ) { throw new RuntimeException( '曝光时间过长。' ); }
		if ( strpos( $value, '/' ) !== false ) {
			if ( ! preg_match( '/^(\d{1,18})\s*\/\s*(\d{1,18})$/', $value, $m ) ) { throw new RuntimeException( '曝光时间请输入分数或小数。' ); }
			if ( (float) $m[2] == 0 ) { throw new RuntimeException( '曝光时间的分母不能为零。' ); }
			return (float) $m[1] > 0 ? $m[1] . '/' . $m[2] : '';
		}
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 ) { throw new RuntimeException( '曝光时间须为正分数或小数。' ); }
		return (float) $value > 0 ? $value : '';
	}
	public static function format_shutter( $input ) {
		try { $value = self::shutter( $input ); } catch ( RuntimeException $e ) { return ''; }
		if ( $value === '' ) { return ''; }
		if ( strpos( $value, '/' ) !== false ) {
			list( $n, $d ) = array_map( 'intval', explode( '/', $value ) ); $a = $n; $b = $d;
			while ( $b ) { $c = $a % $b; $a = $b; $b = $c; }
			$n = intdiv( $n, $a ); $d = intdiv( $d, $a ); return ( $d === 1 ? (string) $n : $n . '/' . $d ) . ' s';
		}
		$seconds = (float) $value;
		if ( $seconds < 1 ) { $inverse = 1 / $seconds; $rounded = round( $inverse ); if ( $rounded >= 1 && abs( $inverse - $rounded ) < 0.00000001 ) { return '1/' . sprintf( '%.0f', $rounded ) . ' s'; } }
		return $value . ' s';
	}
	public static function nonzero( $value ) { return is_scalar( $value ) && (string) $value !== '' && ( ! is_numeric( $value ) || (float) $value != 0 ) ? (string) $value : ''; }
	/** Read only the capture tags used by the gallery from one JPEG EXIF segment. */
	public static function jpeg_exif( $tiff ) {
		$size = strlen( $tiff );
		$order = substr( $tiff, 0, 2 );
		if ( $size < 8 || ! in_array( $order, array( 'II', 'MM' ), true ) ) { return array(); }
		$short = $order === 'II' ? 'v' : 'n';
		$long = $order === 'II' ? 'V' : 'N';
		$number = static function ( $format, $offset ) use ( $tiff, $size ) {
			$width = in_array( $format, array( 'v', 'n' ), true ) ? 2 : 4;
			return $offset >= 0 && $offset <= $size - $width ? unpack( $format, $tiff, $offset )[1] : null;
		};
		if ( $number( $short, 2 ) !== 42 ) { return array(); }
		$read_ifd = static function ( $offset, $tags ) use ( $tiff, $size, $short, $long, $number ) {
			if ( $offset === null || $offset < 8 ) { return array(); }
			$count = $number( $short, $offset );
			if ( $count === null || $count > intdiv( $size - $offset - 2, 12 ) ) { return array(); }
			$values = array();
			for ( $entry = $offset + 2, $end = $entry + 12 * $count; $entry < $end; $entry += 12 ) {
				$tag = $number( $short, $entry );
				if ( ! isset( $tags[ $tag ] ) ) { continue; }
				$type = $number( $short, $entry + 2 );
				$items = $number( $long, $entry + 4 );
				list( $name, $allowed ) = $tags[ $tag ];
				if ( ! in_array( $type, $allowed, true ) || $items < 1 || $items > 512 ) { continue; }
				$bytes = $items * array( 2 => 1, 3 => 2, 4 => 4, 5 => 8 )[ $type ];
				$at = $bytes > 4 ? $number( $long, $entry + 8 ) : $entry + 8;
				if ( $at < 8 || $at > $size - $bytes ) { continue; }
				if ( $type === 2 ) {
					$values[ $name ] = trim( explode( "\0", substr( $tiff, $at, $bytes ), 2 )[0] );
				} elseif ( $type === 5 ) {
					$denominator = $number( $long, $at + 4 );
					if ( $denominator ) { $values[ $name ] = $number( $long, $at ) . '/' . $denominator; }
				} else {
					$values[ $name ] = $number( $type === 3 ? $short : $long, $at );
				}
			}
			return $values;
		};
		$primary = $read_ifd( $number( $long, 4 ), array( 0x0110 => array( 'Model', array( 2 ) ), 0x8769 => array( 'ExifIFD', array( 4 ) ) ) );
		$capture = $read_ifd( $primary['ExifIFD'] ?? null, array(
			0x829A => array( 'ExposureTime', array( 5 ) ),
			0x829D => array( 'FNumber', array( 5 ) ),
			0x8827 => array( 'ISOSpeedRatings', array( 3, 4 ) ),
			0x8833 => array( 'ISOSpeed', array( 3, 4 ) ),
			0x9003 => array( 'DateTimeOriginal', array( 2 ) ),
			0x9004 => array( 'DateTimeDigitized', array( 2 ) ),
			0x9291 => array( 'SubSecTimeOriginal', array( 2 ) ),
			0x9292 => array( 'SubSecTimeDigitized', array( 2 ) ),
			0x920A => array( 'FocalLength', array( 5 ) ),
			0xA434 => array( 'LensModel', array( 2 ) ),
		) );
		unset( $primary['ExifIFD'] );
		return $primary + $capture;
	}

	public static function read( $aid ) {
		$path = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $aid ) : get_attached_file( $aid );
		if ( ! $path || ! is_file( $path ) || ! is_readable( $path ) ) { return new WP_Error( 'original_missing', 'WordPress 保留的上传原图不存在或不可读。' ); }
		$data = array(); $source = array();
		if ( function_exists( 'exif_read_data' ) ) { $raw = @exif_read_data( $path, null, true, false ); if ( is_array( $raw ) ) { foreach ( $raw as $group ) { if ( is_array( $group ) ) { $source = array_merge( $source, $group ); } } } }
		// Read JPEG APP1 metadata without decoding the image or fetching URLs.
		$xmp = ''; $embedded = array(); $handle = fopen( $path, 'rb' );
		if ( $handle ) {
			if ( fread( $handle, 2 ) === "\xFF\xD8" ) { for ( $i = 0; $i < 256; $i++ ) {
				$header = fread( $handle, 4 ); if ( strlen( $header ) !== 4 || ord( $header[0] ) !== 255 || in_array( ord( $header[1] ), array( 218, 217 ), true ) ) { break; }
				$len = unpack( 'n', substr( $header, 2 ) )[1]; if ( $len < 2 ) { break; } $bytes = fread( $handle, $len - 2 );
				if ( ord( $header[1] ) !== 225 ) { continue; }
				if ( !$embedded && str_starts_with( $bytes, "Exif\0\0" ) ) { $embedded = self::jpeg_exif( substr( $bytes, 6 ) ); }
				if ( !$xmp && str_starts_with( $bytes, "http://ns.adobe.com/xap/1.0/\0" ) ) { $xmp = substr( $bytes, 29 ); }
			} } fclose( $handle );
		}
		$source = array_replace( $embedded, array_filter( $source, static function ( $value ) { return is_scalar( $value ) && trim( (string) $value ) !== ''; } ) );
		$lens = ''; $lens_source = '';
		// Some PHP EXIF builds expose the standard LensModel tag (0xA434)
		// under its numeric fallback name instead of the descriptive name.
		foreach ( array( 'LensModel', 'UndefinedTag:0xA434' ) as $lens_key ) {
			if ( isset( $source[ $lens_key ] ) && is_scalar( $source[ $lens_key ] ) && trim( (string) $source[ $lens_key ] ) !== '' ) {
				$lens = trim( (string) $source[ $lens_key ] ); $lens_source = 'EXIF:' . $lens_key; break;
			}
		}
		if ( $lens === '' && $xmp && function_exists( 'simplexml_load_string' ) ) {
			$prior = libxml_use_internal_errors( true ); $xml = simplexml_load_string( $xmp, 'SimpleXMLElement', LIBXML_NONET ); libxml_clear_errors(); libxml_use_internal_errors( $prior );
			if ( $xml ) { foreach ( array( array( 'http://cipa.jp/exif/1.0/', 'LensModel' ), array( 'http://ns.adobe.com/exif/1.0/aux/', 'Lens' ) ) as $field ) {
				$expr = '//*[namespace-uri()="' . $field[0] . '" and local-name()="' . $field[1] . '"] | //@*[namespace-uri()="' . $field[0] . '" and local-name()="' . $field[1] . '"]'; $values = $xml->xpath( $expr );
				if ( $values && trim( (string) $values[0] ) !== '' ) { $lens = trim( (string) $values[0] ); $lens_source = 'XMP:' . $field[1]; break; }
			} }
		}
		$data['lens'] = sanitize_text_field( $lens ); $data['camera'] = sanitize_text_field( $source['Model'] ?? '' ); $data['date'] = '';
		$date = $source['DateTimeOriginal'] ?? ''; if ( preg_match( '/^(\d{4}):(\d{2}):(\d{2})/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) { $data['date'] = $m[1] . '-' . $m[2] . '-' . $m[3]; }
		$data['exif'] = array(); foreach ( array( 'FNumber' => 'aperture', 'FocalLength' => 'focal_length', 'ISOSpeedRatings' => 'iso' ) as $key => $name ) { $v = $source[ $key ] ?? ( $key === 'ISOSpeedRatings' ? ( $source['ISOSpeed'] ?? '' ) : '' ); if ( is_string( $v ) && preg_match( '#^(\d+)/(\d+)$#', $v, $m ) ) { $v = (float) $m[2] > 0 ? (string) ( (float) $m[1] / (float) $m[2] ) : ''; } $data['exif'][ $name ] = self::nonzero( $v ); }
		try { $data['exif']['shutter_speed'] = self::shutter( $source['ExposureTime'] ?? '' ); } catch ( RuntimeException $e ) { $data['exif']['shutter_speed'] = ''; }
		$data['source'] = array( 'file' => basename( $path ), 'lens_field' => $lens_source, 'LensModel' => sanitize_text_field( $source['LensModel'] ?? '' ), 'UndefinedTag:0xA434' => sanitize_text_field( is_scalar( $source['UndefinedTag:0xA434'] ?? '' ) ? (string) ( $source['UndefinedTag:0xA434'] ?? '' ) : '' ), 'ExposureTime' => is_scalar( $source['ExposureTime'] ?? '' ) ? (string) ( $source['ExposureTime'] ?? '' ) : '' );
		if ( ! $data['camera'] && ! $data['lens'] && ! $data['date'] && ! array_filter( $data['exif'] ) ) { return new WP_Error( 'exif_empty', '原图没有可读取的相机、镜头或曝光参数。' ); }
		return $data;
	}
	public static function refresh( $id ) {
		$aid = absint( get_post_meta( $id, WoodDesk_Gallery::ATTACHMENT, true ) ); WDG_Capture_Time::index( $id ); $data = self::read( $aid ); if ( is_wp_error( $data ) ) { return $data; }
		foreach ( array( 'lens' => WoodDesk_Gallery::LENS, 'camera' => WoodDesk_Gallery::CAMERA, 'date' => WoodDesk_Gallery::DATE ) as $name => $key ) { if ( trim( (string) get_post_meta( $id, $key, true ) ) === '' && $data[ $name ] !== '' ) { update_post_meta( $id, $key, $data[ $name ] ); } }
		$overrides = get_post_meta( $id, '_wdg_exif_overrides', true ); $overrides = is_array( $overrides ) ? $overrides : array();
		$automatic = get_post_meta( $id, '_wdg_source_exif', true ); $automatic = is_array( $automatic ) ? $automatic : array();
		foreach ( $data['exif'] as $key => $value ) { if ( self::nonzero( $overrides[ $key ] ?? '' ) === '' && self::nonzero( $automatic[ $key ] ?? '' ) === '' && $value !== '' ) { $automatic[ $key ] = $value; } }
		update_post_meta( $id, '_wdg_source_exif', $automatic ); update_post_meta( $id, '_wdg_exif_source', $data['source'] ); return $data['source'];
	}
	public static function effective( $id, $exif ) {
		$auto = get_post_meta( $id, '_wdg_source_exif', true ); if ( is_array( $auto ) ) { $exif = array_merge( $exif, $auto ); }
		$manual = get_post_meta( $id, '_wdg_exif_overrides', true ); if ( is_array( $manual ) ) { foreach ( $manual as $key => $value ) { if ( self::nonzero( $value ) !== '' || ! isset( $exif[ $key ] ) ) { $exif[ $key ] = $value; } } }
		return $exif;
	}
}
