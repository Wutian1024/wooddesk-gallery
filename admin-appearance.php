<?php
defined( 'ABSPATH' ) || exit;

final class WDG_Admin_Appearance {
	private const OPTION = 'wdg_admin_appearance';
	private const PAGE = 'wdg-admin-appearance';
	private const FIELDS = array(
		'columns' => array(
			'label' => '桌面卡片列数',
			'default' => 'auto',
			'choices' => array( 'auto' => '自动', '2' => '2 列', '3' => '3 列', '4' => '4 列' ),
		),
		'ratio' => array(
			'label' => '缩略图比例',
			'default' => 'standard',
			'choices' => array( 'standard' => '4:3', 'square' => '1:1', 'wide' => '16:9' ),
		),
		'fit' => array(
			'label' => '缩略图摆放',
			'default' => 'cover',
			'choices' => array( 'cover' => '裁切填满', 'contain' => '完整显示' ),
		),
		'spacing' => array(
			'label' => '卡片间距',
			'default' => 'normal',
			'choices' => array( 'normal' => '标准', 'compact' => '紧凑', 'spacious' => '宽松' ),
		),
		'corners' => array(
			'label' => '卡片圆角',
			'default' => 'normal',
			'choices' => array( 'normal' => '标准', 'square' => '直角', 'rounded' => '大圆角' ),
		),
		'accent' => array(
			'label' => '主按钮强调色',
			'default' => 'default',
			'choices' => array( 'default' => '跟随后台配色', 'blue' => '深蓝', 'green' => '墨绿', 'brown' => '棕色' ),
		),
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wdg_admin_appearance', array( __CLASS__, 'save' ) );
	}

	public static function menu() {
		$hook = add_submenu_page( 'wdg-manage', '外观设置', '外观设置', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		if ( $hook ) { add_action( 'load-' . $hook, array( __CLASS__, 'assets' ) ); }
	}

	public static function assets() {
		WDG_Admin_UI::enqueue_styles();
		wp_enqueue_script( 'wdg-admin-appearance', plugins_url( 'admin-appearance.js', __FILE__ ), array(), filemtime( __DIR__ . '/admin-appearance.js' ), true );
	}

	private static function normalize( $input ) {
		$values = array();
		foreach ( self::FIELDS as $name => $field ) {
			$value = is_array( $input ) ? ( $input[ $name ] ?? null ) : null;
			$values[ $name ] = is_string( $value ) && isset( $field['choices'][ $value ] ) ? $value : $field['default'];
		}
		return $values;
	}

	public static function print_attributes() {
		foreach ( self::normalize( get_option( self::OPTION ) ) as $name => $value ) {
			printf( ' data-wdg-%s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( '没有管理外观设置的权限。', '', array( 'response' => 403 ) ); }
		check_admin_referer( self::OPTION );
		$operation = isset( $_POST['wdg_operation'] ) && is_string( $_POST['wdg_operation'] ) ? wp_unslash( $_POST['wdg_operation'] ) : '';
		$status = 'error';
		if ( $operation === 'reset' ) {
			delete_option( self::OPTION );
			if ( get_option( self::OPTION ) === false ) { $status = 'reset'; }
		} elseif ( $operation === 'save' && isset( $_POST['wdg_appearance'] ) && is_array( $_POST['wdg_appearance'] ) ) {
			$values = self::normalize( wp_unslash( $_POST['wdg_appearance'] ) );
			update_option( self::OPTION, $values, false );
			if ( get_option( self::OPTION ) === $values ) { $status = 'saved'; }
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'wdg_status' => $status ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$values = self::normalize( get_option( self::OPTION ) );
		$status = isset( $_GET['wdg_status'] ) && is_string( $_GET['wdg_status'] ) ? sanitize_key( wp_unslash( $_GET['wdg_status'] ) ) : '';
		$messages = array( 'saved' => '后台外观设置已保存。', 'reset' => '已恢复默认外观。', 'error' => '外观设置保存失败，请重试。' );
		$photos = get_posts( array( 'post_type' => WoodDesk_Gallery::TYPE, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 4 ) );
		?>
		<div class="wrap">
			<h1>后台外观设置</h1>
			<p>调整「照片管理」的布局和样式。此设置仅用于后台。</p>
			<?php if ( isset( $messages[ $status ] ) ) : ?>
				<div class="notice <?php echo $status === 'error' ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html( $messages[ $status ] ); ?></p></div>
			<?php endif; ?>
			<form id="wdg-appearance-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wdg_admin_appearance">
				<?php wp_nonce_field( self::OPTION ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( self::FIELDS as $name => $field ) : ?>
						<tr>
							<th scope="row"><label for="wdg-appearance-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
							<td>
								<select id="wdg-appearance-<?php echo esc_attr( $name ); ?>" name="wdg_appearance[<?php echo esc_attr( $name ); ?>]" data-wdg-field="<?php echo esc_attr( $name ); ?>">
									<?php foreach ( $field['choices'] as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $values[ $name ], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<p>
					<button type="submit" name="wdg_operation" value="save" class="button button-primary">保存外观</button>
					<button type="submit" name="wdg_operation" value="reset" class="button">恢复默认</button>
					<a class="button" href="<?php echo esc_url( WDG_Admin_UI::url() ); ?>">返回照片管理</a>
				</p>
			</form>
			<section id="wdg-appearance-preview" class="wdg-app" aria-labelledby="wdg-appearance-preview-title" <?php self::print_attributes(); ?>>
				<h2 id="wdg-appearance-preview-title">外观预览</h2>
				<div class="wdg-grid">
					<?php for ( $i = 0; $i < 4; $i++ ) :
						$photo = $photos[ $i ] ?? null;
						$image = $photo ? wp_get_attachment_image( absint( get_post_meta( $photo->ID, WoodDesk_Gallery::ATTACHMENT, true ) ), 'medium' ) : '';
						?>
						<article class="wdg-card">
							<div class="wdg-appearance-thumbnail"><?php if ( $image ) { echo $image; } ?></div>
							<div class="wdg-card-body">
								<h3><?php echo esc_html( $photo ? ( get_the_title( $photo ) ?: '（无标题）' ) : '示例照片' ); ?></h3>
								<div><span class="button button-primary" aria-hidden="true">编辑照片</span></div>
							</div>
						</article>
					<?php endfor; ?>
				</div>
			</section>
		</div>
		<?php
	}
}
