<?php
defined( 'ABSPATH' ) || exit;

/** Route only new uploads made by the Gallery workspace. Existing selections stay put. */
final class WDG_Media_Folders {
 public static function destination() {
  if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_posts' ) ) {
   return new WP_Error( 'wdg_folder_permission', '没有上传照片的权限。' );
  }
  $destination = array( 'rml' => null, 'term' => null );
  if ( function_exists( 'wp_rml_create_or_return_existing_id' ) && function_exists( 'wp_rml_move' ) ) {
   try {
    $id = wp_rml_create_or_return_existing_id( '摄影画廊', -1, 0 );
    if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
     return new WP_Error( 'wdg_folder_create', '无法准备媒体库的“摄影画廊”文件夹，请检查文件夹权限。' );
    }
    $destination['rml'] = (int) $id;
    wp_rml_structure_reset();
   } catch ( Throwable $error ) {
    return new WP_Error( 'wdg_folder_create', '无法准备媒体库的“摄影画廊”文件夹，请检查 Real Media Library 设置。' );
   }
  }
  if ( taxonomy_exists( 'wd_media_folder' ) ) {
   $terms = get_terms( array( 'taxonomy' => 'wd_media_folder', 'hide_empty' => false ) );
   if ( is_wp_error( $terms ) ) { return $terms; }
   $term_id = 0;
   foreach ( $terms as $term ) {
    $mapped = get_term_meta( $term->term_id, '_wdmf_rml_id', true );
    if ( $destination['rml'] !== null && $mapped !== '' && (int) $mapped === $destination['rml'] ) {
     $term_id = $term->term_id; break;
    }
    if ( $term->name === '摄影画廊' && $mapped === '' && (int) $term->parent === 0 ) { $term_id = $term->term_id; }
   }
   if ( ! $term_id ) {
    $created = wp_insert_term( '摄影画廊', 'wd_media_folder', array( 'parent' => 0 ) );
    if ( is_wp_error( $created ) ) {
     if ( $created->get_error_code() !== 'term_exists' ) { return $created; }
     $term_id = (int) $created->get_error_data();
    } else { $term_id = (int) $created['term_id']; }
   }
   $mapped = get_term_meta( $term_id, '_wdmf_rml_id', true );
   if ( $destination['rml'] !== null && $mapped !== '' && (int) $mapped !== $destination['rml'] ) {
    return new WP_Error( 'wdg_folder_conflict', '“摄影画廊”的文件夹映射冲突，请先检查媒体文件夹。' );
   }
   if ( $destination['rml'] !== null ) { update_term_meta( $term_id, '_wdmf_rml_id', $destination['rml'] ); }
   $destination['term'] = (int) $term_id;
  }
  return $destination;
 }

 public static function place( $attachment_id, $destination ) {
  if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
   return new WP_Error( 'wdg_folder_attachment', '照片不存在或无权整理此照片。' );
  }
  if ( $destination['rml'] !== null ) {
   try { $moved = wp_rml_move( $destination['rml'], array( (int) $attachment_id ) ); }
   catch ( Throwable $error ) { $moved = false; }
   if ( $moved !== true || (int) wp_attachment_folder( $attachment_id ) !== $destination['rml'] ) {
    return new WP_Error( 'wdg_folder_move', '照片未能存入“摄影画廊”，请检查文件夹权限后重新上传。' );
   }
  }
  if ( $destination['term'] !== null ) {
   $result = wp_set_object_terms( $attachment_id, $destination['term'], 'wd_media_folder' );
   if ( is_wp_error( $result ) ) { return $result; }
  }
  return true;
 }
}
