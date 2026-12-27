<?php
defined( 'ABSPATH' ) || exit;

final class WDG_Equipment_Presets {
 const OPTION = 'wdg_equipment_presets';
 public static function init() {
  add_action( 'admin_menu', array( __CLASS__, 'menu' ), 11 );
  add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
  add_action( 'wp_ajax_wdg_presets_save', array( __CLASS__, 'save' ) );
  add_action( 'wp_ajax_wdg_presets_get', array( __CLASS__, 'read' ) );
 }
 public static function fields() { return array( 'focal_length' => '焦距（mm）', 'aperture' => '光圈 f/', 'shutter_speed' => '快门（分数或秒）', 'iso' => 'ISO', 'credit' => '署名', 'copyright' => '版权' ); }
 public static function all() {
  $rows = get_option( self::OPTION, null );
  // The user's example is available immediately; an explicitly empty list stays empty.
  return is_array( $rows ) ? array_values( $rows ) : array( array( 'id' => 'helios-44-2', 'type' => 'lens', 'name' => 'Helios-44-2', 'exif' => array( 'focal_length' => '58', 'aperture' => '2.0' ) ) );
 }
 public static function revision() { return hash( 'sha256', wp_json_encode( self::all() ) ); }
 /** Apply saved presets to photo records only; never rewrite attachments or files. */
 public static function apply_bulk( $ids, $camera_id, $lens_id, $mode, $revision ) {
  if ( ! current_user_can( 'edit_posts' ) ) throw new RuntimeException( '当前账号没有照片编辑权限。' );
  $ids = wp_parse_id_list( $ids );
  if ( ! $ids || count( $ids ) > 100 ) throw new RuntimeException( '每次请选择 1–100 张照片。' );
  if ( ! in_array( $mode, array( 'fill', 'replace' ), true ) ) throw new RuntimeException( '无效的 EXIF 应用方式。' );
  if ( ! is_string( $revision ) || ! hash_equals( self::revision(), $revision ) ) throw new RuntimeException( '设备预设已变更，请点击“刷新预设”后重新选择并应用。' );
  if ( $camera_id === '' && $lens_id === '' ) throw new RuntimeException( '请至少选择一个相机或镜头预设。' );
  $rows = self::sanitize( self::all() );
  if ( is_wp_error( $rows ) ) throw new RuntimeException( $rows->get_error_message() );
  $devices = array(); $parameters = array();
  // Lens values win when both selected presets define the same EXIF field.
  foreach ( array( 'camera' => $camera_id, 'lens' => $lens_id ) as $kind => $preset_id ) {
   if ( $preset_id === '' ) continue;
   $match = null;
   foreach ( $rows as $row ) if ( $row['id'] === $preset_id && $row['type'] === $kind ) { $match = $row; break; }
   if ( ! $match ) throw new RuntimeException( ( $kind === 'camera' ? '相机' : '镜头' ) . '预设不存在或类型不匹配，请刷新预设。' );
   $devices[ $kind === 'camera' ? WoodDesk_Gallery::CAMERA : WoodDesk_Gallery::LENS ] = $match['name'];
   $parameters = array_merge( $parameters, $match['exif'] );
  }
  $plans = array(); $kept = 0; $exif_changes = 0; $device_changes = 0;
  // Validate every record and prepare every change before the first write.
  foreach ( $ids as $id ) {
   $post = get_post( $id );
   if ( ! $post || $post->post_type !== WoodDesk_Gallery::TYPE || ! current_user_can( 'edit_post', $id ) ) throw new RuntimeException( '照片记录不存在或没有编辑权限：#' . $id );
   if ( $post->post_status === 'trash' ) throw new RuntimeException( '请先从回收站恢复照片：#' . $id );
   $updates = array();
   foreach ( $devices as $key => $value ) if ( (string) get_post_meta( $id, $key, true ) !== $value ) { $updates[$key] = $value; $device_changes++; }
   $aid = absint( get_post_meta( $id, WoodDesk_Gallery::ATTACHMENT, true ) );
   $metadata = wp_get_attachment_metadata( $aid );
   $effective = WDG_Exif::effective( $id, is_array( $metadata ) && is_array( $metadata['image_meta'] ?? null ) ? $metadata['image_meta'] : array() );
   $original = get_post_meta( $id, '_wdg_exif_overrides', true );
   $overrides = is_array( $original ) ? $original : array();
   foreach ( $parameters as $key => $value ) {
    $current = is_scalar( $effective[$key] ?? null ) ? trim( (string) $effective[$key] ) : '';
    if ( $key === 'shutter_speed' ) { try { $current = WDG_Exif::shutter( $current ); } catch ( RuntimeException $e ) { $current = ''; } }
    elseif ( in_array( $key, array( 'aperture', 'focal_length', 'iso' ), true ) ) $current = WDG_Exif::nonzero( $current );
    if ( $mode === 'fill' && $current !== '' ) { $kept++; continue; }
    if ( ! array_key_exists( $key, $overrides ) || (string) $overrides[$key] !== $value ) { $overrides[$key] = $value; $exif_changes++; }
   }
   if ( $overrides !== $original && $overrides ) $updates['_wdg_exif_overrides'] = $overrides;
   $plans[$id] = $updates;
  }
  $changed = 0; $done = 0;
  foreach ( $plans as $id => $updates ) {
   foreach ( $updates as $key => $value ) {
    update_post_meta( $id, $key, wp_slash( $value ) );
    if ( get_post_meta( $id, $key, true ) !== $value ) throw new RuntimeException( '已处理 ' . $done . ' 张；照片 #' . $id . ' 保存失败，请刷新检查后重试。' );
   }
   if ( $updates ) { clean_post_cache( $id ); $changed++; }
   $done++;
  }
  return array( 'count' => $done, 'changed' => $changed, 'device_changes' => $device_changes, 'exif_changes' => $exif_changes, 'kept' => $kept );
 }
 public static function url() { return admin_url( 'admin.php?page=wdg-equipment' ); }
 public static function menu() { add_submenu_page( 'wdg-manage', '设备预设', '设备预设', 'manage_options', 'wdg-equipment', array( __CLASS__, 'render' ) ); }
 public static function assets() {
  $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
  if ( ! in_array( $page, array( 'wdg-manage', 'wdg-equipment' ), true ) ) return;
  wp_enqueue_style( 'wdg-equipment', plugins_url( 'equipment-presets.css', __FILE__ ), array(), filemtime( __DIR__ . '/equipment-presets.css' ) );
  wp_enqueue_script( 'wdg-equipment', plugins_url( 'equipment-presets.js', __FILE__ ), $page === 'wdg-equipment' ? array() : array( 'wdg-workspace' ), filemtime( __DIR__ . '/equipment-presets.js' ), true );
  if ( $page === 'wdg-equipment' ) wp_localize_script( 'wdg-equipment', 'WDGEquipment', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'wdg_equipment' ), 'presets' => self::all(), 'revision' => self::revision() ) );
 }
 public static function sanitize( $rows ) {
  if ( ! is_array( $rows ) || count( $rows ) > 200 ) return new WP_Error( 'presets', '最多保存 200 个设备预设。' );
  $out = array(); $names = array(); $ids = array();
  foreach ( $rows as $row ) {
   if ( ! is_array( $row ) ) return new WP_Error( 'preset', '设备预设格式无效。' );
   foreach ( array( 'id', 'type', 'name' ) as $key ) if ( ! isset( $row[$key] ) || ! is_string( $row[$key] ) ) return new WP_Error( 'preset', '请完整填写设备类型和型号。' );
   $name = sanitize_text_field( $row['name'] ); $type = $row['type']; $id = $row['id'];
   if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/', $id ) || isset( $ids[$id] ) ) return new WP_Error( 'id', '设备标识重复或无效，请刷新后重试。' );
   if ( ! in_array( $type, array( 'camera', 'lens' ), true ) || $name === '' || mb_strlen( $name ) > 160 ) return new WP_Error( 'name', '请选择相机或镜头，并填写不超过 160 字的型号。' );
   $key = $type . ':' . mb_strtolower( $name ); if ( isset( $names[$key] ) ) return new WP_Error( 'duplicate', '同类型设备型号不能重复：' . $name );
   $exif = $row['exif'] ?? array(); if ( ! is_array( $exif ) ) return new WP_Error( 'exif', 'EXIF 格式无效。' ); $clean = array();
   foreach ( self::fields() as $field => $label ) {
    $value = $exif[$field] ?? ''; if ( ! is_scalar( $value ) ) return new WP_Error( 'exif', $label . ' 格式无效。' );
    $value = trim( sanitize_text_field( (string) $value ) ); if ( $value === '' ) continue;
    if ( in_array( $field, array( 'focal_length', 'aperture', 'iso' ), true ) ) {
     if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value <= 0 || (float) $value > 1000000000 ) return new WP_Error( 'number', $name . '：' . $label . ' 须为正数，未记录时请留空。' );
    } elseif ( $field === 'shutter_speed' ) {
     try { $value = WDG_Exif::shutter( $value ); } catch ( RuntimeException $e ) { return new WP_Error( 'shutter', $name . '：' . $e->getMessage() ); }
    } elseif ( mb_strlen( $value ) > 240 ) return new WP_Error( 'text', $label . ' 不得超过 240 字。' );
    if ( $value !== '' ) $clean[$field] = $value;
   }
   $out[] = array( 'id' => $id, 'type' => $type, 'name' => $name, 'exif' => $clean ); $names[$key] = true; $ids[$id] = true;
  }
  return $out;
 }
 public static function read() {
  if ( ! current_user_can( 'edit_posts' ) || ! check_ajax_referer( 'wdg_manage', 'nonce', false ) ) wp_send_json_error( array( 'message' => '无权读取设备预设，或验证已过期。' ), 403 );
  wp_send_json_success( array( 'presets' => self::all(), 'revision' => self::revision() ) );
 }
 public static function save() {
  if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'wdg_equipment', 'nonce', false ) ) wp_send_json_error( array( 'message' => '无权管理设备预设，或验证已过期。' ), 403 );
  $revision = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? sanitize_text_field( wp_unslash( $_POST['revision'] ) ) : '';
  if ( ! hash_equals( self::revision(), $revision ) ) wp_send_json_error( array( 'message' => '预设已被另一页面修改。请保留当前输入并刷新页面后重新编辑。' ), 409 );
  $json = isset( $_POST['presets'] ) && is_string( $_POST['presets'] ) ? wp_unslash( $_POST['presets'] ) : '';
  if ( strlen( $json ) > 200000 ) wp_send_json_error( array( 'message' => '预设内容过长。' ), 400 );
  $rows = self::sanitize( json_decode( $json, true, 8 ) );
  if ( is_wp_error( $rows ) ) wp_send_json_error( array( 'message' => $rows->get_error_message() ), 400 );
  update_option( self::OPTION, $rows, false );
  if ( self::all() !== $rows ) wp_send_json_error( array( 'message' => '保存失败，请重试。' ), 500 );
  wp_send_json_success( array( 'presets' => $rows, 'revision' => self::revision() ) );
 }
 public static function render() {
  if ( ! current_user_can( 'manage_options' ) ) return;
  ?>
  <div class="wrap wdg-equipment-page"><h1>设备预设</h1><p><a href="<?php echo esc_url(admin_url('admin.php?page=wdg-equipment-names')); ?>">管理设备显示名称与镜头合并 →</a></p><p>为胶片相机、手动镜头或常用设备保存参数。照片编辑窗口选择设备后会自动补齐空项，仍可逐张手动调整。</p><p>镜头光圈可填写常用默认值；实际拍摄光圈不同，请在照片中修正。</p>
  <form id="wdg-presets-form"><div class="wdg-presets-toolbar"><button type="button" class="button" id="wdg-preset-add">添加设备</button><button type="submit" class="button button-primary" id="wdg-presets-save">保存所有预设</button><a href="<?php echo esc_url( WDG_Admin_UI::url() ); ?>">返回照片管理 →</a></div><p id="wdg-presets-status" role="status" aria-live="polite"></p><div id="wdg-presets-list"></div><p id="wdg-presets-empty" hidden>还没有设备预设，点击“添加设备”开始。</p></form>
  <template id="wdg-preset-template"><details class="wdg-preset-card" open><summary><span class="wdg-preset-summary"></span><small class="wdg-preset-values"></small></summary><div class="wdg-preset-content"><div class="wdg-preset-basics"><label>设备类型<select data-field="type"><option value="camera">相机</option><option value="lens">镜头</option></select></label><label>设备型号<input data-field="name" type="text" maxlength="160" required placeholder="例如 Helios-44-2"></label></div><div class="wdg-preset-exif"><?php foreach ( self::fields() as $key => $label ) : $number = in_array( $key, array( 'aperture', 'focal_length', 'iso' ), true ); ?><label><?php echo esc_html( $label ); ?><input data-exif="<?php echo esc_attr( $key ); ?>" type="<?php echo $number ? 'number' : 'text'; ?>" <?php echo $number ? 'min="0.000001" step="any" max="1000000000"' : 'maxlength="240"'; ?> placeholder="<?php echo $key === 'shutter_speed' ? '例如 1/125 或 0.008' : '留空则不联动'; ?>"></label><?php endforeach; ?></div><button type="button" class="button-link-delete wdg-preset-remove">删除这个预设</button></div></details></template>
  </div>
  <?php
 }
}
WDG_Equipment_Presets::init();
