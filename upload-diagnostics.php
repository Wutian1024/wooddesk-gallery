<?php
defined( 'ABSPATH' ) || exit;

/** Bounded, private diagnostics for authorized Gallery upload requests only. */
final class WDG_Upload_Diagnostics {
 private static $context = null;
 private static $reserve = '';
 public static function begin() {
  if ( self::$context !== null ) { return; }
  $id = isset($_POST['upload_id']) && is_string($_POST['upload_id']) ? wp_unslash($_POST['upload_id']) : '';
  if ( ! preg_match('/^[a-f0-9-]{16,64}$/i', $id) ) { $id = wp_generate_uuid4(); }
  self::$context = array('id'=>$id,'time'=>gmdate('c'),'stage'=>'prepare','name'=>sanitize_file_name($_FILES['photo']['name']??''),'bytes'=>(int)($_FILES['photo']['size']??0),'attachment'=>0);
  self::$reserve = str_repeat('x', 512 * 1024);
  if (!headers_sent()) { header('X-WDG-Upload-ID: '.$id); }
  add_filter('wp_handle_upload', array(__CLASS__,'moved'));
  add_action('add_attachment', array(__CLASS__,'attached'));
  add_filter('wp_php_error_message', array(__CLASS__,'fatal_message'),10,2);
  register_shutdown_function(array(__CLASS__,'shutdown'));
 }
 public static function stage($stage) { if(self::$context!==null)self::$context['stage']=$stage; }
 public static function moved($file) { self::stage('attachment_metadata'); return $file; }
 public static function attached($id) { if(self::$context!==null){self::$context['attachment']=(int)$id;self::stage('image_sizes');} }
 public static function complete() { self::$context=null;self::$reserve=''; }
 public static function fatal_message($message,$error) { self::failure($error);return $message; }
 public static function failure($error) {
  if(self::$context===null)return;
  self::$reserve='';$entry=self::$context;self::$context=null;
  $entry['error']=substr((string)($error['message']??''),0,1500);
  $entry['file']=basename($error['file']??'');$entry['line']=(int)($error['line']??0);$entry['type']=$error['type']??'';
  $entry['memory_limit']=ini_get('memory_limit');$entry['peak_memory']=memory_get_peak_usage(true);
  $log=get_option('wdg_upload_failures',array());$log=is_array($log)?$log:array();$log[]=$entry;
  update_option('wdg_upload_failures',array_slice($log,-20),false);
 }
 public static function shutdown() {
  $error=error_get_last();
  if($error&&in_array($error['type'],array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR),true))self::failure($error);
 }
}
