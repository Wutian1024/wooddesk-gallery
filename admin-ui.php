<?php
defined( 'ABSPATH' ) || exit;

final class WDG_Admin_UI {
	private const MENU = 'wdg-manage';
	private const TAGS_MENU = 'edit-tags.php?taxonomy=' . WoodDesk_Gallery::TAG . '&post_type=' . WoodDesk_Gallery::TYPE;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'redirect_legacy_add' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_wdg_manage', array( __CLASS__, 'ajax' ) );
	}
	public static function url() { return admin_url( 'admin.php?page=' . self::MENU ); }
	public static function menu() {
		add_menu_page( 'WoodDesk 摄影', '照片', 'edit_posts', self::MENU, array( __CLASS__, 'render' ), 'dashicons-camera', 20 );
		add_submenu_page( self::MENU, '照片管理', '照片管理', 'edit_posts', self::MENU, array( __CLASS__, 'render' ) );
		add_submenu_page( self::MENU, 'FooGallery 导入', 'FooGallery 导入', 'manage_options', 'wdg-import-foo', array( 'WoodDesk_Gallery', 'import_page' ) );
		add_submenu_page( self::MENU, '摄影标签', '摄影标签', get_taxonomy( WoodDesk_Gallery::TAG )->cap->manage_terms, self::TAGS_MENU );
	}
	private static function is_tag_screen() {
		$screen = get_current_screen();
		return $screen && WoodDesk_Gallery::TAG === $screen->taxonomy && in_array( $screen->base, array( 'edit-tags', 'term' ), true );
	}
	public static function parent_file( $parent_file ) {
		return self::is_tag_screen() ? self::MENU : $parent_file;
	}
	public static function submenu_file( $submenu_file ) {
		return self::is_tag_screen() ? self::TAGS_MENU : $submenu_file;
	}
	public static function redirect_legacy_add() {
		global $pagenow, $plugin_page;
		// Resolve former menu URLs before WordPress checks registered page access.
		if ( ! current_user_can( 'edit_posts' ) ) { return; }
		if ( $pagenow === 'edit.php' && $plugin_page === 'wdg-bulk' ) { wp_safe_redirect( self::url() ); exit; }
		if ( $pagenow !== 'admin.php' || $plugin_page !== 'wdg-add' ) { return; }
		$args = array();
		if ( isset( $_GET['photo'] ) && is_scalar( $_GET['photo'] ) ) { $args['photo'] = absint( $_GET['photo'] ); }
		if ( isset( $_GET['status'] ) && is_string( $_GET['status'] ) ) { $args['status'] = sanitize_key( wp_unslash( $_GET['status'] ) ); }
		wp_safe_redirect( add_query_arg( $args, self::url() ) );
		exit;
	}
	public static function redirect() {
		global $pagenow;
		if ( ! current_user_can( 'edit_posts' ) ) { return; }
		$type = isset( $_GET['post_type'] ) && is_scalar( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : '';
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( $pagenow === 'post.php' && $id && get_post_type( $id ) === 'wd_photo' && in_array( $_GET['action'] ?? '', array( 'trash', 'delete' ), true ) ) {
			check_admin_referer( ( $_GET['action'] === 'trash' ? 'trash' : 'delete' ) . '-post_' . $id );
			$result = WDG_Deletion::permanently_delete( array( $id ) );
			if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '删除失败', array( 'response' => 400, 'back_link' => true ) ); }
			wp_safe_redirect( self::url() ); exit;
		}
		if ( $pagenow === 'post-new.php' && $type === 'wd_photo' ) { wp_safe_redirect( self::url() ); exit; }
		if ( $pagenow === 'edit.php' && $type === 'wd_photo' && empty( $_GET['page'] ) ) { wp_safe_redirect( ( $_GET['post_status'] ?? '' ) === 'trash' ? add_query_arg( 'status', 'trash', self::url() ) : self::url() ); exit; }
		if ( $pagenow === 'post.php' && $id && get_post_type( $id ) === 'wd_photo' && ( $_GET['action'] ?? 'edit' ) === 'edit' ) { wp_safe_redirect( add_query_arg( 'photo', $id, self::url() ) ); exit; }
		if ( $pagenow === 'edit.php' && ( $_GET['page'] ?? '' ) === 'wdg-import-foo' ) { wp_safe_redirect( admin_url( 'admin.php?page=wdg-import-foo' ) ); exit; }
	}
	public static function render() { require __DIR__ . '/admin-view.php'; }
	public static function enqueue_styles() {
		wp_enqueue_style( 'wdg-workspace', plugins_url( 'admin-ui.css', __FILE__ ), array(), filemtime( __DIR__ . '/admin-ui.css' ) );
	}
	public static function assets( $hook ) {
		if ( $hook !== 'toplevel_page_' . self::MENU ) { return; }
		$can_upload = current_user_can( 'upload_files' );
		if ( $can_upload ) { wp_enqueue_media(); }
		self::enqueue_styles();
		wp_enqueue_script( 'wdg-workspace', plugins_url( 'admin-ui.js', __FILE__ ), $can_upload ? array( 'media-views' ) : array(), filemtime( __DIR__ . '/admin-ui.js' ), true );
		wp_localize_script( 'wdg-workspace', 'WDGAdmin', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'wdg_manage' ), 'photo' => absint( $_GET['photo'] ?? 0 ), 'status' => isset($_GET['status']) && is_scalar($_GET['status']) ? sanitize_key($_GET['status']) : '', 'canPublish' => current_user_can( 'publish_posts' ), 'maxSize' => wp_max_upload_size(), 'chunkUpload' => $can_upload ? WDG_Uploads::config() : null, 'presets' => WDG_Equipment_Presets::all(), 'presetsRevision' => WDG_Equipment_Presets::revision() ) );
	}
	private static function input( $key, $default = '' ) { return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default; }
	private static function checked_photo( $id, $cap = 'edit_post' ) {
		if ( ! $id ) { throw new RuntimeException( '缺少有效的照片记录 photo_id。请刷新页面重试。' ); }
		$post = get_post( $id ); if ( ! $post ) { throw new RuntimeException( '照片记录不存在：#' . $id ); }
		if ( $post->post_type !== 'wd_photo' ) { throw new RuntimeException( 'ID #' . $id . ' 不是照片记录（类型为 ' . $post->post_type . '），不能将附件 ID 当作 photo_id。' ); }
		if ( ! current_user_can( $cap, $id ) ) { throw new RuntimeException( '当前账号无权操作照片记录 #' . $id . '。' ); } return $post;
	}
	private static function record( $post ) {
		$aid = absint( get_post_meta( $post->ID, WoodDesk_Gallery::ATTACHMENT, true ) );
		$meta = wp_get_attachment_metadata( $aid ); $exif = is_array( $meta ) ? ( $meta['image_meta'] ?? array() ) : array();
		$date = ! empty( $exif['created_timestamp'] ) ? wp_date( 'Y-m-d', (int) $exif['created_timestamp'] ) : '';
		$values = array(); foreach ( array( 'date' => array( WoodDesk_Gallery::DATE, $date ), 'camera' => array( WoodDesk_Gallery::CAMERA, $exif['camera'] ?? '' ), 'lens' => array( WoodDesk_Gallery::LENS, $exif['lens'] ?? '' ) ) as $name => $field ) { $values[ $name ] = metadata_exists( 'post', $post->ID, $field[0] ) ? get_post_meta( $post->ID, $field[0], true ) : $field[1]; }
		$overrides = get_post_meta( $post->ID, '_wdg_exif_overrides', true ); $overrides = is_array( $overrides ) ? $overrides : array(); $display_exif = array();
		$exif = WDG_Exif::effective( $post->ID, $exif );
		foreach ( array( 'aperture', 'shutter_speed', 'focal_length', 'iso', 'copyright', 'credit' ) as $key ) { $display_exif[ $key ] = $key === 'shutter_speed' ? WDG_Exif::format_shutter( $exif[ $key ] ?? '' ) : WDG_Exif::nonzero( $exif[ $key ] ?? '' ); }
		$tags = wp_get_object_terms( $post->ID, WoodDesk_Gallery::TAG, array( 'fields' => 'names' ) );
		return array_merge( $values, array( 'display_camera' => WDG_Equipment_Names::name('camera',$values['camera']), 'display_lens' => WDG_Equipment_Names::name('lens',$values['lens']), 'province' => get_post_meta($post->ID,'_wdg_province',true), 'city' => get_post_meta($post->ID,'_wdg_city',true), 'location' => WDG_Location::label($post->ID), 'id' => $post->ID, 'title' => $post->post_title, 'description' => $post->post_content, 'status' => $post->post_status, 'attachment' => $aid, 'thumb' => wp_get_attachment_image_url( $aid, 'medium' ) ?: '', 'image' => wp_get_attachment_image_url( $aid, 'large' ) ?: '', 'tags' => is_wp_error( $tags ) ? array() : $tags, 'exif' => $display_exif ) );
	}
	private static function create( $aid ) {
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_posts' ) || ! wp_attachment_is_image( $aid ) || ! current_user_can( 'read_post', $aid ) ) { throw new RuntimeException( '请选择可用的图片附件。' ); }
		WoodDesk_Gallery::acquire_import_lock();
		try {
			$existing = WoodDesk_Gallery::existing( $aid ); if ( $existing ) { $post = self::checked_photo( $existing[0] ); return array( 'photo' => self::record( $post ), 'existing' => true ); }
			$attachment = get_post( $aid ); $id = wp_insert_post( array( 'post_type' => 'wd_photo', 'post_status' => 'draft', 'post_title' => $attachment->post_title, 'post_content' => $attachment->post_content, 'post_excerpt' => $attachment->post_excerpt, 'meta_input' => array( WoodDesk_Gallery::ATTACHMENT => $aid ) ), true );
			if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
			set_post_thumbnail( $id, $aid ); WDG_Exif::refresh( $id ); $record = self::record( get_post( $id ) );
			foreach ( array( 'date' => WoodDesk_Gallery::DATE, 'camera' => WoodDesk_Gallery::CAMERA, 'lens' => WoodDesk_Gallery::LENS ) as $name => $key ) { update_post_meta( $id, $key, $record[ $name ] ); }
			$status = current_user_can( 'publish_posts' ) ? 'publish' : 'pending';
			$result = wp_update_post( array( 'ID' => $id, 'post_status' => $status ), true );
			if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
			return array( 'photo' => self::record( get_post( $id ) ), 'existing' => false );
		} finally { WoodDesk_Gallery::release_import_lock(); }
	}
	public static function ajax() {
		if ( ! wp_verify_nonce( self::input( 'nonce' ), 'wdg_manage' ) ) { wp_send_json_error( array( 'message' => '验证已过期，请刷新页面后重新编辑。' ), 403 ); }
		if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => '当前账号没有照片编辑权限。' ), 403 ); }
		try {
			$task = self::input( 'task' );
			if ( $task === 'tag_options' ) {
				$terms = get_terms( array( 'taxonomy'=>WoodDesk_Gallery::TAG, 'hide_empty'=>false, 'orderby'=>'name', 'order'=>'ASC' ) );
				if ( is_wp_error($terms) ) { throw new RuntimeException($terms->get_error_message()); }
				wp_send_json_success( array( 'tags'=>array_map(static function($term){return array('id'=>(int)$term->term_id,'name'=>$term->name);},$terms) ) );
			}
			if ( $task === 'list' ) {
				$status = self::input( 'status' ); $allowed = array( 'publish', 'draft', 'pending', 'private', 'trash' );
				$args = array( 'post_type' => 'wd_photo', 'post_status' => in_array( $status, $allowed, true ) ? $status : array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 24, 'paged' => max( 1, absint( self::input( 'page', 1 ) ) ), 's' => self::input( 'search' ), 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) );
				if ( ! current_user_can( 'edit_others_posts' ) ) { $args['author'] = get_current_user_id(); }
				if ( self::input( 'tag' ) ) { $args['tax_query'] = array( array( 'taxonomy' => WoodDesk_Gallery::TAG, 'field' => 'name', 'terms' => self::input( 'tag' ) ) ); }
				$query = new WP_Query( $args ); $records = array(); foreach ( $query->posts as $post ) { if ( current_user_can( 'edit_post', $post->ID ) ) { $records[] = self::record( $post ); } }
				wp_send_json_success( array( 'photos' => $records, 'total' => $query->found_posts, 'pages' => $query->max_num_pages ) );
			}
			if ( $task === 'get' ) { wp_send_json_success( self::record( self::checked_photo( absint( self::input( 'photo_id' ) ) ) ) ); }
			if ( $task === 'reread' ) { $id = absint( self::input( 'photo_id' ) ); self::checked_photo( $id ); $result = WDG_Exif::refresh( $id ); if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); } wp_send_json_success( array( 'photo' => self::record( get_post( $id ) ), 'source' => $result ) ); }
			if ( $task === 'upload' ) {
				if ( ! current_user_can( 'upload_files' ) || empty( $_FILES['photo'] ) ) { throw new RuntimeException( '无上传权限或未选择文件。' ); }
				WDG_Upload_Diagnostics::begin();
				require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
				require_once __DIR__ . '/media-folders.php';
				$destination = WDG_Media_Folders::destination();
				if ( is_wp_error( $destination ) ) { throw new RuntimeException( $destination->get_error_message() ); }
				$_FILES['photo'] = WDG_Uploads::prepare_image( $_FILES['photo'] );
				$aid = media_handle_upload( 'photo', 0, array(), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif' ) ) );
				if ( is_wp_error( $aid ) ) { throw new RuntimeException( $aid->get_error_message() ); }
				WDG_Upload_Diagnostics::stage( 'folders' );
				$placed = WDG_Media_Folders::place( $aid, $destination );
				if ( is_wp_error( $placed ) ) { wp_delete_attachment( $aid, true ); throw new RuntimeException( $placed->get_error_message() ); }
				WDG_Upload_Diagnostics::stage( 'photo_record' );
				$created = self::create( $aid );
				WDG_Upload_Diagnostics::complete();
				wp_send_json_success( $created );
			}
			if ( $task === 'create' ) { wp_send_json_success( self::create( absint( self::input( 'attachment' ) ) ) ); }
			if ( $task === 'save' ) {
				$id = absint( self::input( 'photo_id' ) ); self::checked_photo( $id ); $status = self::input( 'status', 'draft' );
				if ( ! in_array( $status, array( 'draft', 'pending', 'publish', 'private' ), true ) ) { throw new RuntimeException( '无效发布状态。' ); }
				if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( 'publish_posts' ) ) { throw new RuntimeException( '没有发布权限。' ); }
				$date = self::input( 'date' ); if ( $date && ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ) { throw new RuntimeException( '拍摄日期无效。' ); }
				$location = WDG_Location::clean(self::input('province'), self::input('city'));
				$tags = array_values( array_filter( array_map( 'trim', explode( ',', str_replace( '，', ',', self::input( 'tags' ) ) ) ) ) );
				$exif = array( 'shutter_speed' => WDG_Exif::shutter( self::input( 'shutter_speed' ) ) ); foreach ( array( 'aperture', 'focal_length', 'iso' ) as $key ) { $value = self::input( $key ); if ( $value !== '' && ( ! is_numeric( $value ) || (float) $value < 0 ) ) { throw new RuntimeException( 'EXIF 数值须为非负数字。' ); } $exif[ $key ] = WDG_Exif::nonzero( $value ); }
				foreach ( array( 'copyright', 'credit' ) as $key ) { $exif[ $key ] = self::input( $key ); }
				$result = wp_update_post( array( 'ID' => $id, 'post_title' => self::input( 'title' ), 'post_content' => wp_kses_post( wp_unslash( is_scalar( $_POST['description'] ?? '' ) ? ( $_POST['description'] ?? '' ) : '' ) ), 'post_status' => $status ), true ); if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
				foreach ( array( 'date' => WoodDesk_Gallery::DATE, 'camera' => WoodDesk_Gallery::CAMERA, 'lens' => WoodDesk_Gallery::LENS ) as $name => $key ) { update_post_meta( $id, $key, self::input( $name ) ); }
				if(isset($_POST['province'])||isset($_POST['city'])) WDG_Location::save($id,$location);
				update_post_meta( $id, '_wdg_exif_overrides', $exif ); $result = wp_set_object_terms( $id, $tags, WoodDesk_Gallery::TAG ); if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
				wp_send_json_success( self::record( get_post( $id ) ) );
			}
			if ( $task === 'bulk' ) {
				$ids = array_unique( array_filter( array_map( 'absint', explode( ',', self::input( 'ids' ) ) ) ) ); if ( count( $ids ) > 100 || ! $ids ) { throw new RuntimeException( '每次请选择 1–100 张照片。' ); }
				$operation = self::input( 'operation' ); if ( ! in_array( $operation, array( 'publish', 'draft', 'tags', 'delete', 'restore', 'location', 'equipment' ), true ) ) { throw new RuntimeException( '无效批量操作。' ); }
				foreach ( $ids as $id ) { $photo = self::checked_photo( $id, in_array( $operation, array( 'delete', 'restore' ), true ) ? 'delete_post' : 'edit_post' ); if ( $photo->post_status === 'trash' && ! in_array( $operation, array( 'delete', 'restore' ), true ) ) { throw new RuntimeException( '请先从回收站恢复照片。' ); } }
				if ( $operation === 'equipment' ) { wp_send_json_success( WDG_Equipment_Presets::apply_bulk( $ids, self::input('camera_preset'), self::input('lens_preset'), self::input('preset_mode','fill'), self::input('preset_revision') ) ); }
				if ( $operation === 'publish' && ! current_user_can( 'publish_posts' ) ) { throw new RuntimeException( '没有发布权限。' ); }
				if ( $operation === 'delete' ) { $result = WDG_Deletion::permanently_delete( $ids ); if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); } wp_send_json_success( $result ); }
				$tags = array_values( array_filter( array_map( 'trim', explode( ',', str_replace( '，', ',', self::input( 'tags' ) ) ) ) ) );
				if ( $operation === 'tags' ) {
					if ( ! current_user_can(get_taxonomy(WoodDesk_Gallery::TAG)->cap->assign_terms) ) { throw new RuntimeException('没有设置摄影标签的权限。'); }
					if ( ! in_array(self::input('tag_mode','append'),array('append','replace'),true) ) { throw new RuntimeException('无效的标签设置方式。'); }
					$raw_ids=self::input('tag_ids');$term_ids=array();
					if($raw_ids!==''){
						foreach(explode(',',$raw_ids) as $value){if(!preg_match('/^[1-9][0-9]*$/',$value))throw new RuntimeException('所选标签无效，请刷新标签后重试。');$term_ids[]=absint($value);}
						$term_ids=array_values(array_unique($term_ids));if(count($term_ids)>200)throw new RuntimeException('每次最多选择 200 个标签。');
						$available=get_terms(array('taxonomy'=>WoodDesk_Gallery::TAG,'hide_empty'=>false,'include'=>$term_ids,'fields'=>'ids'));
						if(is_wp_error($available)||count($available)!==count($term_ids))throw new RuntimeException('部分标签已被删除，请刷新标签后重新选择。');
					}
					$tags=array_merge($term_ids,$tags);
					if(!$tags)throw new RuntimeException('请勾选已有标签，或填写要补充的新标签。');
				}
				$location = $operation === 'location' ? (self::input('location_mode') === 'clear' ? array('province'=>'','city'=>'') : WDG_Location::clean(self::input('province'), self::input('city'))) : null;
				if($operation==='location' && self::input('location_mode')!=='clear' && $location['province']==='')throw new RuntimeException('请填写省份或直辖市，或选择清除省市。');
				$done = 0; foreach ( $ids as $id ) { $result = true;
					if ( $operation === 'location' ) { WDG_Location::save($id,$location); }
					if ( in_array( $operation, array( 'publish', 'draft' ), true ) ) { $result = wp_update_post( array( 'ID' => $id, 'post_status' => $operation ), true ); }
					if ( $operation === 'tags' ) { $result = wp_set_object_terms( $id, $tags, WoodDesk_Gallery::TAG, self::input( 'tag_mode' ) !== 'replace' ); }
					if ( $operation === 'restore' ) { $result = wp_untrash_post( $id ); }
					if ( ! $result || is_wp_error( $result ) ) { throw new RuntimeException( '已完成 ' . $done . ' 张；后续操作失败，请刷新检查。' ); } $done++;
				} wp_send_json_success( array( 'count' => $done ) );
			}
			throw new RuntimeException( '未知操作。' );
		} catch ( RuntimeException $e ) {
			WDG_Upload_Diagnostics::failure( array( 'message'=>$e->getMessage(), 'file'=>$e->getFile(), 'line'=>$e->getLine(), 'type'=>get_class($e) ) );
			wp_send_json_error( array( 'message' => $e->getMessage() ), 400 );
		} catch ( Throwable $e ) {
			if ( ( $task ?? '' ) !== 'upload' ) { throw $e; }
			WDG_Upload_Diagnostics::failure( array( 'message'=>$e->getMessage(), 'file'=>$e->getFile(), 'line'=>$e->getLine(), 'type'=>get_class($e) ) );
			wp_send_json_error( array( 'message'=>'图片处理异常，已记录错误详情，请重试或联系管理员。' ), 500 );
		}
	}
}
WDG_Admin_UI::init();
