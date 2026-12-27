<?php
defined( 'ABSPATH' ) || exit;

/** The original camera clock is independent of the user-curated day and the upload date. */
final class WDG_Capture_Time {
 const TIME = '_wdg_taken_time';
 const SOURCE = '_wdg_taken_time_source';
 const MAX_CHUNK = 1048576;
 public static function init() {
  add_action('added_post_meta',array(__CLASS__,'attachment_changed'),10,4);
  add_action('updated_post_meta',array(__CLASS__,'attachment_changed'),10,4);
  add_action('admin_menu',array(__CLASS__,'menu'),31);
  add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
  add_action('wp_ajax_wdg_capture_index',array(__CLASS__,'ajax'));
 }
 public static function attachment_changed($meta_id,$id,$key,$value) {
  if($key===WoodDesk_Gallery::ATTACHMENT && get_post_type($id)===WoodDesk_Gallery::TYPE)self::index($id);
 }
 // Strict camera-local wall clock, with real subsecond information when present.
 public static function normalize($value,$sub='') {
  if(!is_string($value)||!preg_match('/^(\d{4})[:-](\d{2})[:-](\d{2})[ T](\d{2}):(\d{2}):(\d{2})(?:\.(\d{1,9}))?(?:Z|[+-]\d{2}:\d{2})?$/D',trim($value),$m))return '';
  if(!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[4]>23||(int)$m[5]>59||(int)$m[6]>59)return '';
  $fraction=$m[7]??'';
  if($fraction==='' && is_scalar($sub) && preg_match('/^\d{1,9}$/D',trim((string)$sub)))$fraction=trim((string)$sub);
  return $m[4].':'.$m[5].':'.$m[6].($fraction!==''?'.'.str_pad(substr($fraction,0,6),6,'0'):'');
 }
 private static function fields($data) {
  foreach(array('DateTimeOriginal'=>'SubSecTimeOriginal','DateTimeDigitized'=>'SubSecTimeDigitized') as $key=>$fraction) {
   $value=self::normalize($data[$key]??'',$data[$fraction]??'');
   if($value!=='')return array($value,'EXIF '.$key);
  }
  return array('','');
 }
 private static function tiff($bytes) {
  if(strncmp($bytes,"Exif\0\0",6)===0)$bytes=substr($bytes,6);
  return self::fields(WDG_Exif::jpeg_exif($bytes));
 }
 private static function xmp($bytes) {
  // Only the explicitly named EXIF capture timestamp, never metadata edit/export time.
  if(!preg_match('/(?:exif:DateTimeOriginal\s*=\s*["\x27]([^"\x27]+)["\x27]|<exif:DateTimeOriginal>([^<]+)<\/exif:DateTimeOriginal>)/i',$bytes,$m))return array('','');
  $time=self::normalize($m[1]!==''?$m[1]:($m[2]??''));
  return $time!==''?array($time,'XMP DateTimeOriginal'):array('','');
 }
 public static function read_path($path) {
  if(!is_string($path)||!is_file($path)||!is_readable($path))return array('','');
  $handle=@fopen($path,'rb');if(!$handle)return array('','');
  $fallback=array('','');
  try {
   $size=filesize($path);$head=fread($handle,12);
   if(substr($head,0,2)==="\xFF\xD8") {
    fseek($handle,2);
    for($i=0;$i<256&&ftell($handle)+4<=$size;$i++){
     $head=fread($handle,4);
     if(strlen($head)!==4||ord($head[0])!==255||in_array(ord($head[1]),array(218,217),true))break;
     $length=unpack('n',substr($head,2))[1]-2;if($length<0||ftell($handle)+$length>$size)break;
     if(ord($head[1])!==225){if(fseek($handle,$length,SEEK_CUR)!==0)break;continue;}
     $bytes=fread($handle,$length);
     if(strncmp($bytes,"Exif\0\0",6)===0){$result=self::tiff($bytes);if($result[0]!=='')return $result;}
     elseif(strncmp($bytes,"http://ns.adobe.com/xap/1.0/\0",29)===0)$fallback=self::xmp(substr($bytes,29));
    }
   } elseif(strlen($head)===12 && substr($head,0,4)==='RIFF' && substr($head,8,4)==='WEBP') {
    $limit=min($size,8+unpack('V',substr($head,4,4))[1]);
    for($i=0;$i<256&&ftell($handle)+8<=$limit;$i++){
     $chunk=fread($handle,8);if(strlen($chunk)!==8)break;
     $type=substr($chunk,0,4);$length=unpack('V',substr($chunk,4,4))[1];
     $next=ftell($handle)+$length+($length%2);if($next>$limit)break;
     if($length>0&&$length<=self::MAX_CHUNK&&($type==='EXIF'||$type==='XMP ')){
      $bytes=fread($handle,$length);
      if($type==='EXIF'){$result=self::tiff($bytes);if($result[0]!=='')return $result;}
      else $fallback=self::xmp($bytes);
     }
     if(fseek($handle,$next)!==0)break;
    }
   } elseif(substr($head,0,8)==="\x89PNG\r\n\x1A\n") {
    fseek($handle,8);
    for($i=0;$i<512&&ftell($handle)+12<=$size;$i++){
     $chunk=fread($handle,8);if(strlen($chunk)!==8)break;
     $length=unpack('N',substr($chunk,0,4))[1];$type=substr($chunk,4,4);
     $next=ftell($handle)+$length+4;if($next>$size)break;
     if($type==='eXIf'&&$length>0&&$length<=self::MAX_CHUNK){$result=self::tiff(fread($handle,$length));if($result[0]!=='')return $result;}
     if($type==='IEND'||fseek($handle,$next)!==0)break;
    }
   }
  } finally { fclose($handle); }
  return $fallback;
 }
 public static function from_attachment($aid) {
  if(!$aid||!wp_attachment_is_image($aid))return array('','');
  $path=function_exists('wp_get_original_image_path')?wp_get_original_image_path($aid):get_attached_file($aid);
  $result=self::read_path($path);
  if($result[0]!=='')return $result;
  // Native EXIF is a second chance for JPEG marker variants/TIFF. Never decode image pixels.
  if($path&&is_file($path)&&is_readable($path)&&function_exists('exif_read_data')&&in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),array('jpg','jpeg','jpe','tif','tiff'),true)){
   $data=@exif_read_data($path,null,true,false);
   if(is_array($data)){
    $source=array();foreach($data as $group)if(is_array($group))$source=array_merge($source,$group);
    $result=self::fields($source);if($result[0]!=='')return $result;
   }
  }
  // WordPress interprets EXIF DateTimeDigitized with strtotime in its UTC-default PHP runtime.
  // Preserve that recorded wall-clock reading rather than introducing the upload time or UTC+8 shift.
  $meta=wp_get_attachment_metadata($aid);
  $stamp=is_array($meta)?($meta['image_meta']['created_timestamp']??0):0;
  if(is_numeric($stamp)&&(int)$stamp>0)return array(gmdate('H:i:s',(int)$stamp),'WordPress image_meta');
  return array('','');
 }
 public static function index($id) {
  $aid=absint(get_post_meta($id,WoodDesk_Gallery::ATTACHMENT,true));
  list($time,$source)=self::from_attachment($aid);
  update_post_meta($id,self::TIME,$time);update_post_meta($id,self::SOURCE,$source);
  return array($time,$source);
 }
 public static function menu() {
  add_submenu_page('wdg-manage','拍摄时间索引','拍摄时间索引','manage_options','wdg-capture-index',array(__CLASS__,'render'));
 }
 public static function assets(){
  if(($_GET['page']??'')!=='wdg-capture-index'||!current_user_can('manage_options'))return;
  wp_enqueue_script('wdg-capture-index',plugins_url('capture-index.js',__FILE__),array(),filemtime(__DIR__.'/capture-index.js'),true);
  wp_localize_script('wdg-capture-index','WDGCaptureIndex',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('wdg_capture_index')));
 }
 public static function render(){
  if(!current_user_can('manage_options'))wp_die('Forbidden','',array('response'=>403));
  global $wpdb;
  $stats=$wpdb->get_row("SELECT COUNT(*) AS total, SUM(CASE WHEN EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_wdg_taken_time') THEN 1 ELSE 0 END) AS indexed, SUM(CASE WHEN EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_wdg_taken_time' AND m.meta_value<>'') THEN 1 ELSE 0 END) AS known FROM {$wpdb->posts} p WHERE p.post_type='wd_photo' AND p.post_status IN ('publish','private','draft','pending','future')",ARRAY_A);
  echo '<div class="wrap"><h1>拍摄时间索引</h1><p>按原图 EXIF/XMP 或 WordPress 已记录的拍摄时钟建立秒级索引；不修改照片原图、手工日期、发布状态。没有可靠拍摄时间的照片在同一天排在已知时间之后。</p>';
  echo '<p>照片记录：'.(int)$stats['total'].'；已检查：'.(int)$stats['indexed'].'；已知时分秒：'.(int)$stats['known'].'。</p>';
  echo '<button type="button" class="button button-primary" id="wdg-capture-start">重新建立拍摄时间索引</button><p id="wdg-capture-progress" role="status" aria-live="polite">尚未开始本次索引。</p>';
  echo '<hr><h2>检查某天排序</h2><form method="get"><input type="hidden" name="page" value="wdg-capture-index"><label>开始日期 <input name="wdg_from" type="date" value="'.esc_attr(wdg_request('wdg_from')).'"></label> <label>结束日期 <input name="wdg_to" type="date" value="'.esc_attr(wdg_request('wdg_to')).'"></label> <button class="button">检查</button></form>';
  if(preg_match('/^\d{4}-\d{2}-\d{2}$/D',wdg_request('wdg_from'))&&wdg_request('wdg_from')===wdg_request('wdg_to')){
   $query=wdg_photo_query(48);
   echo '<table class="widefat striped"><thead><tr><th>照片</th><th>录入日期</th><th>拍摄时钟</th><th>来源</th></tr></thead><tbody>';
   foreach($query->posts as $photo){echo '<tr><td>'.esc_html($photo->post_title).'</td><td>'.esc_html(get_post_meta($photo->ID,WoodDesk_Gallery::DATE,true)).'</td><td>'.esc_html(get_post_meta($photo->ID,self::TIME,true)?:'未记录').'</td><td>'.esc_html(get_post_meta($photo->ID,self::SOURCE,true)).'</td></tr>';}
   echo '</tbody></table>';
  }
  echo '</div>';
 }
 public static function ajax(){
  check_ajax_referer('wdg_capture_index','nonce');
  if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>'权限不足'),403);
  global $wpdb;
  $cursor=absint($_POST['cursor']??0);
  $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('publish','private','draft','pending','future') AND ID>%d ORDER BY ID ASC LIMIT 50",WoodDesk_Gallery::TYPE,$cursor));
  $known=0;$missing=0;$failed=0;
  foreach($ids as $id){$cursor=(int)$id;try{list($time,$source)=self::index($id);if($time!=='')$known++;else $missing++;}catch(Throwable $error){$failed++;}}
  wp_send_json_success(array('cursor'=>$cursor,'checked'=>count($ids),'known'=>$known,'missing'=>$missing,'failed'=>$failed,'done'=>count($ids)<50));
 }
}
