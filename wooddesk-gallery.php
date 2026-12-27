<?php
/**
 * Plugin Name: WoodDesk Gallery
 * Description: Theme-independent single-photo records and FooGallery migration tools.
 * Version: 1.8.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: wooddesk-gallery
 */
defined( 'ABSPATH' ) || exit;

final class WoodDesk_Gallery {
	const TYPE = 'wd_photo';
	const TAG = 'wd_photo_tag';
	const ATTACHMENT = '_wdg_attachment_id';
	const DATE = '_wdg_taken_at';
	const CAMERA = '_wdg_camera';
	const LENS = '_wdg_lens';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_post_wdg_import_foo', array( __CLASS__, 'import_foo' ) );
		add_action( 'admin_post_wdg_bulk_create', array( __CLASS__, 'bulk_create' ) );
		add_shortcode( 'wooddesk_gallery', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wooddesk_gallery_home', 'wdg_home' );
	}

	public static function register() {
		register_post_type( self::TYPE, array( 'labels' => array( 'name' => '照片', 'singular_name' => '照片', 'add_new_item' => '添加照片' ), 'public' => true, 'show_in_menu' => false, 'show_in_rest' => true, 'has_archive' => true, 'rewrite' => array( 'slug' => 'photos' ), 'menu_icon' => 'dashicons-camera', 'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail' ) ) );
		register_taxonomy( self::TAG, self::TYPE, array( 'labels' => array( 'name' => '摄影标签', 'singular_name' => '摄影标签' ), 'public' => true, 'hierarchical' => false, 'show_in_rest' => true, 'rewrite' => array( 'slug' => 'photo-tag' ) ) );
		foreach ( array( self::ATTACHMENT => 'integer', self::DATE => 'string', self::CAMERA => 'string', self::LENS => 'string', '_wdg_province' => 'string', '_wdg_city' => 'string' ) as $key => $type ) { register_post_meta( self::TYPE, $key, array( 'single' => true, 'show_in_rest' => true, 'type' => $type, 'auth_callback' => function() { return current_user_can( 'edit_posts' ); } ) ); }
	}

	public static function add_meta_box() { add_meta_box( 'wdg_photo_meta', '照片与拍摄信息', array( __CLASS__, 'render_meta_box' ), self::TYPE, 'normal', 'high' ); }
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'wdg_save_photo', 'wdg_nonce' ); $aid = absint( get_post_meta( $post->ID, self::ATTACHMENT, true ) ); $md = $aid ? wp_get_attachment_metadata( $aid ) : array(); $exif = is_array( $md ) && isset( $md['image_meta'] ) ? $md['image_meta'] : array();
		$date = get_post_meta( $post->ID, self::DATE, true ); if ( ! $date && ! empty( $exif['created_timestamp'] ) ) { $date = wp_date( 'Y-m-d', (int) $exif['created_timestamp'] ); }
		echo '<p><button type="button" class="button" id="wdg-select">选择照片</button> <span id="wdg-file">' . esc_html( $aid ? get_the_title( $aid ) : '未选择' ) . '</span></p><input type="hidden" name="wdg_attachment" id="wdg_attachment" value="' . esc_attr( $aid ) . '">';
		foreach ( array( self::DATE => array( '拍摄日期', $date, 'date' ), self::CAMERA => array( '相机', get_post_meta( $post->ID, self::CAMERA, true ) ?: ( $exif['camera'] ?? '' ), 'text' ), self::LENS => array( '镜头', get_post_meta( $post->ID, self::LENS, true ) ?: ( $exif['lens'] ?? '' ), 'text' ) ) as $key => $field ) { echo '<p><label>' . esc_html( $field[0] ) . '<br><input class="regular-text" type="' . esc_attr( $field[2] ) . '" name="wdg_meta[' . esc_attr( $key ) . ']" value="' . esc_attr( $field[1] ) . '"></label></p>'; }
		echo '<p class="description">自动读取可用的 WordPress 附件 EXIF；可手动修正，空字段不会生成虚构值。摄影标签使用右侧分类框。</p>';
	}

	public static function save( $id, $post ) {
		if ( ! isset( $_POST['wdg_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wdg_nonce'] ) ), 'wdg_save_photo' ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) { return; }
		$aid = isset( $_POST['wdg_attachment'] ) ? absint( $_POST['wdg_attachment'] ) : 0; if ( $aid && 'attachment' === get_post_type( $aid ) && wp_attachment_is_image( $aid ) ) { update_post_meta( $id, self::ATTACHMENT, $aid ); set_post_thumbnail( $id, $aid ); }
		$data = isset( $_POST['wdg_meta'] ) && is_array( $_POST['wdg_meta'] ) ? wp_unslash( $_POST['wdg_meta'] ) : array();
		$metadata = $aid ? wp_get_attachment_metadata( $aid ) : array(); $exif = is_array( $metadata ) ? ( $metadata['image_meta'] ?? array() ) : array();
		$date = isset( $data[ self::DATE ] ) && is_scalar( $data[ self::DATE ] ) ? sanitize_text_field( $data[ self::DATE ] ) : '';
		if ( ! $date && ! empty( $exif['created_timestamp'] ) ) { $date = wp_date( 'Y-m-d', (int) $exif['created_timestamp'] ); }
		if ( $date && ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) ) { $date = ''; }
		foreach ( array( self::CAMERA => 'camera', self::LENS => 'lens' ) as $key => $exif_key ) { if ( empty( $data[ $key ] ) ) { $data[ $key ] = $exif[ $exif_key ] ?? ''; } if ( ! is_scalar( $data[ $key ] ) ) { $data[ $key ] = ''; } }
		update_post_meta( $id, self::DATE, $date ); update_post_meta( $id, self::CAMERA, sanitize_text_field( $data[ self::CAMERA ] ?? '' ) ); update_post_meta( $id, self::LENS, sanitize_text_field( $data[ self::LENS ] ?? '' ) );
	}

	public static function admin_assets( $hook ) {
		$screen = get_current_screen(); if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || self::TYPE !== $screen->post_type ) { return; }
		wp_enqueue_media();
		wp_enqueue_script( 'wooddesk-gallery-admin', plugins_url( 'admin.js', __FILE__ ), array( 'jquery', 'media-views' ), '1.0.1', true );
	}

	public static function import_menu() { add_submenu_page( 'edit.php?post_type=' . self::TYPE, '导入 FooGallery', '导入 FooGallery', 'manage_options', 'wdg-import-foo', array( __CLASS__, 'import_page' ) ); }
	public static function bulk_menu() { add_submenu_page( 'edit.php?post_type=' . self::TYPE, '批量添加照片', '批量添加照片', 'upload_files', 'wdg-bulk', array( __CLASS__, 'bulk_page' ) ); }
	public static function bulk_page() {
		if ( ! current_user_can( 'upload_files' ) ) { return; }
		echo '<div class="wrap"><h1>批量添加照片</h1><p>选择或上传多张图片；每个附件都会创建独立照片记录，EXIF 将从附件中读取。</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wdg_bulk_create' ); echo '<input type="hidden" name="action" value="wdg_bulk_create"><input type="hidden" id="wdg_bulk_ids" name="attachment_ids" value=""><p><button class="button" type="button" id="wdg-bulk-select">选择或上传多张照片</button> <span id="wdg-bulk-count">尚未选择</span></p><p><button type="submit" class="button button-primary">为所选照片建立记录</button></p></form></div>';
		wp_enqueue_media();
		wp_enqueue_script( 'wooddesk-gallery-admin', plugins_url( 'admin.js', __FILE__ ), array( 'jquery', 'media-views' ), '1.0.1', true );
	}
	public static function bulk_create() {
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'publish_posts' ) ) { wp_die( 'Forbidden', '', array( 'response' => 403 ) ); } check_admin_referer( 'wdg_bulk_create' ); self::acquire_import_lock();
		$raw = sanitize_text_field( wp_unslash( $_POST['attachment_ids'] ?? '' ) ); $ids = array_unique( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) );
		foreach ( $ids as $aid ) { if ( ! wp_attachment_is_image( $aid ) || self::existing( $aid ) ) { continue; } $attachment = get_post( $aid ); if ( ! $attachment ) { continue; } $id = wp_insert_post( array( 'post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => $attachment->post_title ?: pathinfo( get_attached_file( $aid ), PATHINFO_FILENAME ), 'post_excerpt' => $attachment->post_excerpt ), true ); if ( is_wp_error( $id ) ) { continue; } update_post_meta( $id, self::ATTACHMENT, $aid ); set_post_thumbnail( $id, $aid ); $meta = wp_get_attachment_metadata( $aid ); $exif = is_array( $meta ) ? ( $meta['image_meta'] ?? array() ) : array(); update_post_meta( $id, self::DATE, ! empty( $exif['created_timestamp'] ) ? wp_date( 'Y-m-d', (int) $exif['created_timestamp'] ) : '' ); update_post_meta( $id, self::CAMERA, sanitize_text_field( $exif['camera'] ?? '' ) ); update_post_meta( $id, self::LENS, sanitize_text_field( $exif['lens'] ?? '' ) ); WDG_Exif::refresh( $id ); }
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::TYPE ) ); exit;
	}
	public static function acquire_import_lock() {
	global $wpdb;
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', 'wdg_create_' . md5( $wpdb->posts ) ) ) ) { wp_die( '另一个照片创建任务正在运行，请稍后重试。' ); }
	register_shutdown_function( array( __CLASS__, 'release_import_lock' ) );
}
public static function release_import_lock() {
	global $wpdb;
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'wdg_create_' . md5( $wpdb->posts ) ) );
}
private static function galleries() { return get_posts( array( 'post_type' => 'foogallery', 'post_status' => 'publish', 'numberposts' => -1, 'post__not_in' => wp_parse_id_list( get_option( 'wdg_excluded_foo_galleries', array() ) ) ) ); }
	public static function existing( $aid ) { return get_posts( array( 'post_type' => self::TYPE, 'post_status' => array_keys( get_post_stati() ), 'meta_key' => self::ATTACHMENT, 'meta_value' => absint( $aid ), 'fields' => 'ids', 'numberposts' => 1 ) ); }
	public static function import_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; } $rows = array();
		foreach ( self::galleries() as $gallery ) { $ids = get_post_meta( $gallery->ID, 'foogallery_attachments', true ); if ( ! is_array( $ids ) || empty( $ids ) ) { $source = get_post_meta( $gallery->ID, 'foogallery_datasource', true ); $source = is_scalar( $source ) ? sanitize_text_field( (string) $source ) : ''; $rows[] = array( $gallery, 0, false, '无显式附件列表' . ( $source ? '（数据源：' . $source . '），需人工确认附件关系后导入' : '，未导入' ) ); continue; } foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $aid ) { $rows[] = array( $gallery, $aid, (bool) self::existing( $aid ), '' ); } }
		echo '<div class="wrap"><h1>FooGallery 导入预览</h1><p>读取已发布画廊的 foogallery_attachments 附件 ID 列表。原始附件和画廊不会更改；已导入附件会跳过。</p><table class="widefat striped"><thead><tr><th>画廊</th><th>附件</th><th>状态</th></tr></thead><tbody>';
		foreach ( $rows as $row ) { echo '<tr><td>' . esc_html( $row[0]->post_title ) . '</td><td>' . ( $row[1] ? esc_html( get_the_title( $row[1] ) . ' (#' . $row[1] . ')' ) : '—' ) . '</td><td>' . esc_html( $row[3] ?: ( $row[2] ? '跳过：已导入' : '待导入' ) ) . '</td></tr>'; }
		echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( 'wdg_import_foo' ); echo '<input type="hidden" name="action" value="wdg_import_foo"><button class="button button-primary">导入未导入附件</button></form></div>';
	}
	public static function import_foo() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Forbidden', 403 ); } check_admin_referer( 'wdg_import_foo' ); self::acquire_import_lock();
		foreach ( self::galleries() as $gallery ) { $ids = get_post_meta( $gallery->ID, 'foogallery_attachments', true ); if ( ! is_array( $ids ) ) { continue; } foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $aid ) {
			if ( ! wp_attachment_is_image( $aid ) || self::existing( $aid ) ) { continue; } $attachment = get_post( $aid ); if ( ! $attachment ) { continue; }
			$id = wp_insert_post( array( 'post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => $attachment->post_title ?: $gallery->post_title, 'post_content' => $attachment->post_content, 'post_excerpt' => $attachment->post_excerpt ), true ); if ( is_wp_error( $id ) ) { continue; }
			update_post_meta( $id, self::ATTACHMENT, $aid ); update_post_meta( $id, '_wdg_source_gallery', absint( $gallery->ID ) ); set_post_thumbnail( $id, $aid ); $md = wp_get_attachment_metadata( $aid ); $exif = is_array( $md ) ? ( $md['image_meta'] ?? array() ) : array(); update_post_meta( $id, self::DATE, ! empty( $exif['created_timestamp'] ) ? wp_date( 'Y-m-d', (int) $exif['created_timestamp'] ) : '' ); update_post_meta( $id, self::CAMERA, sanitize_text_field( $exif['camera'] ?? '' ) ); update_post_meta( $id, self::LENS, sanitize_text_field( $exif['lens'] ?? '' ) ); WDG_Exif::refresh( $id );
		} }
		wp_safe_redirect( admin_url( 'admin.php?page=wdg-manage&imported=1' ) ); exit;
	}
	public static function shortcode() { return wdg_frontend(); }
}
require_once __DIR__ . '/location.php';
require_once __DIR__ . '/frontend.php';
require_once __DIR__ . '/exif.php';
require_once __DIR__ . '/capture-time.php';
WDG_Capture_Time::init();
require_once __DIR__ . '/equipment-presets.php';
require_once __DIR__ . '/equipment-names.php';
require_once __DIR__ . '/deletion.php';
require_once __DIR__ . '/upload-diagnostics.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/admin-ui.php';
require_once __DIR__ . '/display.php';
if ( is_admin() ) {
	require_once __DIR__ . '/admin-appearance.php';
	WDG_Admin_Appearance::init();
}
WoodDesk_Gallery::init();
WDG_Display::init();
register_activation_hook( __FILE__, function() { WoodDesk_Gallery::register(); flush_rewrite_rules(); } );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

