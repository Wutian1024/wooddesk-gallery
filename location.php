<?php
defined( 'ABSPATH' ) || exit;
final class WDG_Location {
 public static function clean( $province, $city ) {
  if ( ! is_scalar( $province ) || ! is_scalar( $city ) ) throw new RuntimeException( '省市格式无效。' );
  $province = trim( sanitize_text_field( (string) $province ) ); $city = trim( sanitize_text_field( (string) $city ) );
  if ( mb_strlen( $province ) > 40 || mb_strlen( $city ) > 40 ) throw new RuntimeException( '省市名称各不得超过 40 字。' );
  if ( $city !== '' && $province === '' ) throw new RuntimeException( '请先填写省份或直辖市，再填写城市。' );
  foreach ( array( '北京', '上海', '天津', '重庆' ) as $municipality ) if ( $province === $municipality || $province === $municipality . '市' ) { $province = $municipality . '市'; $city = ''; }
  return array( 'province' => $province, 'city' => $city );
 }
 public static function save( $id, $location ) { foreach ( $location as $key => $value ) update_post_meta( $id, '_wdg_' . $key, $value ); }
 public static function parts( $id ) {
  $p=trim((string)get_post_meta($id,'_wdg_province',true));$c=trim((string)get_post_meta($id,'_wdg_city',true));
  $aliases=array('内蒙古'=>'内蒙古自治区','广西'=>'广西壮族自治区','宁夏'=>'宁夏回族自治区','新疆'=>'新疆维吾尔自治区','西藏'=>'西藏自治区');
  if(isset($aliases[$p]))$p=$aliases[$p];
  $ordinary=array('河北','山西','辽宁','吉林','黑龙江','江苏','浙江','安徽','福建','江西','山东','河南','湖北','湖南','广东','海南','四川','贵州','云南','陕西','甘肃','青海','台湾');
  if(in_array($p,$ordinary,true))$p.='省';
  foreach(array('北京','上海','天津','重庆')as$m)if($p===$m||$p===$m.'市')return array($m.'市','');
  $chinese=preg_match('/(省|自治区)$/u',$p);
  if($chinese && $c!=='' && !preg_match('/(市|区|县|旗|盟|自治州|地区)$/u',$c))$c.='市';
  return array($p,$c===$p?'':$c);
 }
 public static function label( $id ) { return implode(' · ',array_filter(self::parts($id))); }
 public static function cities( $province = '' ) {
  global $wpdb;
  $sql="SELECT DISTINCT c.meta_value FROM {$wpdb->postmeta} c JOIN {$wpdb->posts} p ON p.ID=c.post_id WHERE p.post_type='wd_photo' AND p.post_status='publish' AND p.post_password='' AND c.meta_key='_wdg_city' AND c.meta_value<>''";
  if($province!=='')$sql.=$wpdb->prepare(" AND EXISTS(SELECT 1 FROM {$wpdb->postmeta} r WHERE r.post_id=p.ID AND r.meta_key='_wdg_province' AND r.meta_value=%s)",$province);
  return $wpdb->get_col($sql.' ORDER BY c.meta_value');
 }
}
