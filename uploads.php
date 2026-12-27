<?php
defined( 'ABSPATH' ) || exit;

/** Gallery-specific bridge to Big File Uploads; other media uploaders are unchanged. */
final class WDG_Uploads {
 private static $original_name = '';
 private static $total = 0;
 private static $destination = array();
 public static function mimes() { return array('jpg|jpeg|jpe'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','avif'=>'image/avif'); }
 public static function direct_limit() {
  $limits=array_filter(array(wp_convert_hr_to_bytes(ini_get('upload_max_filesize')),wp_convert_hr_to_bytes(ini_get('post_max_size'))),static function($v){return $v>0;});
  return (int)floor(($limits?min($limits):50*MB_IN_BYTES)*0.8);
 }
 public static function chunk_size() { return max(1,min(4*MB_IN_BYTES,self::direct_limit())); }
 public static function config() { return class_exists('BigFileUploads')?array('nonce'=>wp_create_nonce('media-form'),'directLimit'=>self::direct_limit(),'chunkSize'=>self::chunk_size()):null; }
 public static function prepare_image($file) {
  if(!empty($file['error']))throw new RuntimeException('图片传输不完整，请重新上传。');
  $check=wp_check_filetype_and_ext($file['tmp_name'],$file['name'],self::mimes());
  if(empty($check['type'])||!in_array($check['type'],array_values(self::mimes()),true))throw new RuntimeException('请上传有效的 JPEG、PNG、GIF、WebP 或 AVIF 图片。');
  $size=wp_getimagesize($file['tmp_name']);
  if(!$size||$size[0]<=0||$size[1]<=0)throw new RuntimeException('无法读取图片尺寸，请检查原图文件。');
  // GD may hold two decoded canvases while rotating a JPEG. Budget pixels, source and PHP overhead.
  $needed=(float)$size[0]*$size[1]*8+filesize($file['tmp_name'])+memory_get_usage(true)+32*MB_IN_BYTES;
  $current=wp_convert_hr_to_bytes(ini_get('memory_limit'));
  if($current!==-1&&$needed>$current){
   if($needed>GB_IN_BYTES)throw new RuntimeException('图片分辨率超出当前服务器的安全处理预算，请使用较小尺寸的副本。');
   $target=max(512*MB_IN_BYTES,(int)(ceil($needed/(128*MB_IN_BYTES))*128*MB_IN_BYTES));
   $raise=static function($limit)use($target){$bytes=wp_convert_hr_to_bytes($limit);return $bytes===-1||$bytes>=$target?$limit:$target;};
   add_filter('image_memory_limit',$raise,PHP_INT_MAX);
   try{wp_raise_memory_limit('image');}finally{remove_filter('image_memory_limit',$raise,PHP_INT_MAX);}
   $actual=wp_convert_hr_to_bytes(ini_get('memory_limit'));
   if($actual!==-1&&$actual<$needed)throw new RuntimeException('服务器可用的图片处理内存不足，请联系管理员调整。');
  }
  return $file;
 }
 public static function assembled($file) {
  if((int)filesize($file['tmp_name'])!==self::$total)throw new RuntimeException('分块合并后的文件大小不一致，请重新上传。');
  $file['name']=self::$original_name;
  return self::prepare_image($file);
 }
 public static function attached($id) {
  WDG_Upload_Diagnostics::stage('folders');
  $placed=WDG_Media_Folders::place($id,self::$destination);
  if(is_wp_error($placed)){wp_delete_attachment($id,true);throw new RuntimeException($placed->get_error_message());}
  WDG_Upload_Diagnostics::stage('image_sizes');
 }
 public static function receive() {
  if(($_POST['wdg_gallery']??'')!=='1')return;
  if(!current_user_can('upload_files')||!current_user_can('edit_posts')||!isset($_POST['nonce'])||!is_string($_POST['nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])),'wdg_manage')||!isset($_POST['_wpnonce'])||!is_string($_POST['_wpnonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])),'media-form'))wp_send_json_error(array('message'=>'无上传权限或验证已过期，请刷新页面。'),403);
  try{
   $id=isset($_POST['upload_id'])&&is_string($_POST['upload_id'])?wp_unslash($_POST['upload_id']):'';
   if(!preg_match('/^[a-f0-9-]{16,64}$/i',$id))throw new RuntimeException('缺少有效的上传编号。');
   $name=isset($_POST['wdg_original_name'])&&is_string($_POST['wdg_original_name'])?sanitize_file_name(wp_unslash($_POST['wdg_original_name'])):'';
   if(!$name||strlen($name)>240||!wp_check_filetype($name,self::mimes())['type'])throw new RuntimeException('图片文件名或格式无效。');
   self::$original_name=$name;self::$total=isset($_POST['wdg_total'])&&is_scalar($_POST['wdg_total'])?absint($_POST['wdg_total']):0;
   $bfu=BigFileUploads::get_instance();$limit=min(wp_max_upload_size(),$bfu->get_upload_limit($name));
   if(self::$total<=0||self::$total>$limit)throw new RuntimeException('图片超过站点允许的上传大小。');
   $chunk=isset($_POST['chunk'])&&is_scalar($_POST['chunk'])?filter_var($_POST['chunk'],FILTER_VALIDATE_INT):false;
   $chunks=isset($_POST['chunks'])&&is_scalar($_POST['chunks'])?filter_var($_POST['chunks'],FILTER_VALIDATE_INT):false;
   $expected=(int)ceil(self::$total/self::chunk_size());
   if($chunk===false||$chunks!==$expected||$chunk<0||$chunk>=$chunks||empty($_FILES['async-upload'])||$_FILES['async-upload']['error']!==UPLOAD_ERR_OK)throw new RuntimeException('上传分块信息无效，请重新选择图片。');
   $part_bytes=min(self::chunk_size(),self::$total-$chunk*self::chunk_size());
   if((int)$_FILES['async-upload']['size']!==$part_bytes)throw new RuntimeException('上传分块大小不符，请重新上传。');
   // Isolate equal filenames across users and concurrent uploads while retaining the final original name.
   $internal='wdg-'.get_current_user_id().'-'.$id.'-'.$name;
   $_REQUEST['name']=$_POST['name']=$internal;
   $partial=$bfu->chunk_path($internal);
   if($chunk>0&&(!is_file($partial)||(int)filesize($partial)!==$chunk*self::chunk_size()))throw new RuntimeException('上传分块顺序不一致，请重新上传。');
   $_FILES['photo']=$_FILES['async-upload'];$_FILES['photo']['name']=$name;$_FILES['photo']['size']=self::$total;
   WDG_Upload_Diagnostics::begin();WDG_Upload_Diagnostics::stage('chunk_'.($chunk+1).'_of_'.$chunks);
   require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';require_once __DIR__.'/media-folders.php';
   self::$destination=WDG_Media_Folders::destination();if(is_wp_error(self::$destination))throw new RuntimeException(self::$destination->get_error_message());
   add_filter('wp_handle_sideload_prefilter',array(__CLASS__,'assembled'),PHP_INT_MAX);
   add_action('add_attachment',array(__CLASS__,'attached'),20);
   $bfu->ajax_chunk_receiver();
  }catch(Throwable $e){
   WDG_Upload_Diagnostics::failure(array('message'=>$e->getMessage(),'file'=>$e->getFile(),'line'=>$e->getLine(),'type'=>get_class($e)));
   wp_send_json_error(array('message'=>$e instanceof RuntimeException?$e->getMessage():'分块上传处理异常，已记录详情，请联系管理员。'),$e instanceof RuntimeException?400:500);
  }
 }
}
add_action('wp_ajax_bfu_chunker',array('WDG_Uploads','receive'),0);
