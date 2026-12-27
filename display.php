<?php
defined( 'ABSPATH' ) || exit;

final class WDG_Display {
	private const BLOCK = 'wdg/photo-gallery';
	private const SLUG = 'photo-gallery';
	private const PAGE_OPTION = 'wdg_display_page';
	private const AUTO_OPTION = 'wdg_display_auto';
	private const SETTINGS = 'wdg-display';
	private const STATUSES = array( 'publish', 'draft', 'pending', 'future', 'private' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wdg_display', array( __CLASS__, 'save_settings' ) );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'auto_connect' ), 20, 4 );
	}

	public static function register_block() {
		wp_register_script( 'wdg-gallery-block', plugins_url( 'gallery-block.js', __FILE__ ), array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element' ), filemtime( __DIR__ . '/gallery-block.js' ), true );
		wp_register_style( 'wdg-gallery-block', plugins_url( 'gallery-block.css', __FILE__ ), array(), filemtime( __DIR__ . '/gallery-block.css' ) );
		register_block_type( self::BLOCK, array(
			'api_version' => 2,
			'attributes' => array( 'mode' => array( 'type' => 'string', 'enum' => array( 'full', 'recent' ), 'default' => 'full' ) ),
			'editor_script' => 'wdg-gallery-block',
			'style' => 'wdg-gallery-block',
			'supports' => array( 'html' => false ),
			'render_callback' => array( __CLASS__, 'render_block' ),
		) );
	}

	public static function render_block( $attributes ) {
		$content = ( $attributes['mode'] ?? 'full' ) === 'recent' ? wdg_recent_photos() : wdg_frontend();
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'wdg-gallery-display' ) ) . '>' . $content . '</div>';
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::SETTINGS );
	}

	public static function menu() {
		add_submenu_page( 'wdg-manage', '展示设置', '展示设置', 'manage_options', self::SETTINGS, array( __CLASS__, 'settings' ) );
	}

	private static function posts_page_id() {
		return get_option( 'show_on_front' ) === 'page' ? (int) get_option( 'page_for_posts' ) : 0;
	}

	private static function valid_page( $id ) {
		if ( ! $id || $id === self::posts_page_id() ) { return null; }
		$page = get_post( $id );
		return $page && $page->post_type === 'page' && in_array( $page->post_status, self::STATUSES, true ) ? $page : null;
	}

	private static function assigned_page() {
		global $wpdb;
		// A second request may have assigned a page while this request waited for the lock.
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PAGE_OPTION ) );
		return self::valid_page( (int) $id );
	}

	public static function settings() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$page = self::assigned_page();
		$auto = get_option( self::AUTO_OPTION ) === '1';
		$messages = array(
			'created' => '已创建画廊草稿，可预览或进入页面编辑器发布。',
			'bound' => '展示页面已绑定。',
			'unbound' => '展示页面已解除绑定。',
			'saved' => '自动接入设置已保存。',
			'invalid-page' => '请选择有编辑权限的页面。博客文章列表页不能用作展示页面。',
			'error' => '保存失败，请刷新页面后重试。',
		);
		$notice = isset( $_GET['wdg_notice'] ) && is_string( $_GET['wdg_notice'] ) ? sanitize_key( wp_unslash( $_GET['wdg_notice'] ) ) : '';
		?>
		<div class="wrap">
			<h1>展示设置</h1>
			<?php if ( isset( $messages[ $notice ] ) ) : ?>
				<div class="notice <?php echo in_array( $notice, array( 'invalid-page', 'error' ), true ) ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ] ); ?></p></div>
			<?php endif; ?>
			<h2>摄影画廊页面</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wdg_display">
				<?php wp_nonce_field( 'wdg_display' ); ?>
				<?php if ( $page ) : ?>
					<p>当前页面 <strong><?php echo esc_html( get_the_title( $page ) ?: '（无标题）' ); ?></strong></p>
					<p>
						<?php if ( current_user_can( 'edit_post', $page->ID ) ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( get_edit_post_link( $page->ID, 'raw' ) ); ?>">编辑页面</a>
							<a class="button" href="<?php echo esc_url( get_preview_post_link( $page ) ); ?>" target="_blank" rel="noopener">前台预览</a>
						<?php endif; ?>
						<?php if ( $page->post_status === 'publish' ) : ?>
							<a class="button" href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank" rel="noopener">查看页面</a>
						<?php endif; ?>
						<button type="submit" name="wdg_operation" value="unbind" class="button">解除绑定</button>
					</p>
					<p class="description">解除绑定后，原页面和其中的画廊区块仍可使用。</p>
				<?php elseif ( current_user_can( get_post_type_object( 'page' )->cap->create_posts ) ) : ?>
					<p><button type="submit" name="wdg_operation" value="create" class="button button-primary">创建画廊草稿</button></p>
				<?php endif; ?>
				<p><label for="wdg_display_page">绑定现有页面</label></p>
				<p><?php wp_dropdown_pages( array( 'name' => 'wdg_display_page', 'show_option_none' => '选择页面', 'option_none_value' => '0', 'post_status' => self::STATUSES, 'exclude' => (string) self::posts_page_id(), 'selected' => $page ? $page->ID : 0 ) ); ?>
				<button type="submit" name="wdg_operation" value="bind" class="button">绑定所选页面</button></p>
				<p class="description">保留页面已有正文。页面尚未包含画廊时，会在文末插入画廊。</p>
				<h2>自动接入空页面</h2>
				<p><label><input type="checkbox" name="wdg_display_auto" value="1" <?php checked( $auto ); ?>> 未绑定展示页面时，为新发布的空白顶级页面接入画廊。页面别名设为 <code>photo-gallery</code>。</label></p>
				<p><button type="submit" name="wdg_operation" value="auto" class="button">保存自动接入设置</button></p>
			</form>
		</div>
		<?php
	}

	private static function lock_name() {
		global $wpdb;
		return 'wdg_display_' . md5( $wpdb->posts );
	}

	private static function acquire_lock() {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', self::lock_name() ) );
	}

	private static function release_lock() {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
	}

	private static function contains_gallery_block( $blocks ) {
		foreach ( $blocks as $block ) {
			if ( $block['blockName'] === self::BLOCK || self::contains_gallery_block( $block['innerBlocks'] ) ) { return true; }
		}
		return false;
	}

	private static function markup() {
		return use_block_editor_for_post_type( 'page' ) ? '<!-- wp:' . self::BLOCK . ' /-->' : '[wooddesk_gallery]';
	}

	private static function bind( $page ) {
		$content = $page->post_content;
		if ( ! has_shortcode( $content, 'wooddesk_gallery' ) && ! self::contains_gallery_block( parse_blocks( $content ) ) ) {
			$updated = wp_update_post( wp_slash( array(
				'ID' => $page->ID,
				'post_content' => $content . ( trim( $content ) === '' ? '' : "\n\n" ) . self::markup(),
			) ), true );
			if ( ! $updated || is_wp_error( $updated ) ) { return false; }
		}
		update_option( self::PAGE_OPTION, $page->ID );
		return (int) get_option( self::PAGE_OPTION ) === $page->ID;
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( '没有管理展示设置的权限。', '', array( 'response' => 403 ) ); }
		check_admin_referer( 'wdg_display' );
		$operation = isset( $_POST['wdg_operation'] ) && is_string( $_POST['wdg_operation'] ) ? sanitize_key( wp_unslash( $_POST['wdg_operation'] ) ) : '';
		$notice = 'error';
		if ( self::acquire_lock() ) {
			try {
				if ( $operation === 'create' && current_user_can( get_post_type_object( 'page' )->cap->create_posts ) ) {
					if ( self::assigned_page() ) {
						$notice = 'bound';
					} else {
						$id = wp_insert_post( array(
							'post_type' => 'page',
							'post_title' => '摄影画廊',
							'post_status' => 'draft',
							'post_name' => wp_unique_post_slug( self::SLUG, 0, 'publish', 'page', 0 ),
							'post_content' => self::markup(),
						), true );
						if ( $id && ! is_wp_error( $id ) ) {
							update_option( self::PAGE_OPTION, $id );
							$notice = 'created';
						}
					}
				} elseif ( $operation === 'bind' ) {
					$id = isset( $_POST['wdg_display_page'] ) && is_scalar( $_POST['wdg_display_page'] ) ? absint( $_POST['wdg_display_page'] ) : 0;
					$page = self::valid_page( $id );
					$notice = ! $page || ! current_user_can( 'edit_post', $id ) ? 'invalid-page' : ( self::bind( $page ) ? 'bound' : 'error' );
				} elseif ( $operation === 'unbind' ) {
					delete_option( self::PAGE_OPTION );
					$notice = 'unbound';
				} elseif ( $operation === 'auto' ) {
					update_option( self::AUTO_OPTION, isset( $_POST['wdg_display_auto'] ) && $_POST['wdg_display_auto'] === '1' ? '1' : '0' );
					$notice = 'saved';
				}
			} finally {
				self::release_lock();
			}
		}
		wp_safe_redirect( add_query_arg( 'wdg_notice', $notice, self::url() ) );
		exit;
	}

	private static function is_auto_page( $page ) {
		return $page && $page->post_status === 'publish' && $page->post_name === self::SLUG && ! $page->post_parent && $page->post_password === '' && trim( $page->post_content ) === '';
	}

	public static function auto_connect( $id, $post, $update, $before ) {
		if ( $post->post_type !== 'page' || ( $before && $before->post_status === 'publish' ) || ! self::is_auto_page( $post ) || self::posts_page_id() === $id || get_option( self::AUTO_OPTION ) !== '1' || self::assigned_page() || ! self::acquire_lock() ) { return; }
		try {
			$page = self::valid_page( $id );
			if ( get_option( self::AUTO_OPTION ) === '1' && ! self::assigned_page() && self::is_auto_page( $page ) && self::bind( $page ) ) {
				// The REST controller renders its response from this same post object.
				$post->post_content = get_post_field( 'post_content', $id, 'raw' );
			}
		} finally {
			self::release_lock();
		}
	}
}
