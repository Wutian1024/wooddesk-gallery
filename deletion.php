<?php
defined( 'ABSPATH' ) || exit;

/** Explicit administrator deletion; never runs during cron or uninstall. */
final class WDG_Deletion {
	public static function permanently_delete( $ids ) {
		$ids = wp_parse_id_list( $ids );
		if ( ! $ids || count( $ids ) > 100 ) { return new WP_Error( 'selection', '每次请选择 1–100 张照片。' ); }
		WoodDesk_Gallery::acquire_import_lock();
		try {
			$attachments = array();
			// Validate the whole selection before removing either records or files.
			foreach ( $ids as $id ) {
				$photo = get_post( $id );
				if ( ! $photo || $photo->post_type !== WoodDesk_Gallery::TYPE || ! current_user_can( 'delete_post', $id ) ) {
					return new WP_Error( 'photo', '照片记录不存在或没有删除权限：#' . $id );
				}
				$aid = absint( get_post_meta( $id, WoodDesk_Gallery::ATTACHMENT, true ) );
				$attachment = $aid ? get_post( $aid ) : null;
				if ( ! $attachment ) { continue; }
				if ( $attachment->post_type !== 'attachment' || ! wp_attachment_is_image( $aid ) || ! current_user_can( 'delete_post', $aid ) ) {
					return new WP_Error( 'attachment', '没有删除对应图片附件的权限，或附件无效：#' . $aid );
				}
				$references = get_posts( array( 'post_type' => WoodDesk_Gallery::TYPE, 'post_status' => array_keys( get_post_stati() ), 'meta_key' => WoodDesk_Gallery::ATTACHMENT, 'meta_value' => $aid, 'fields' => 'ids', 'numberposts' => -1 ) );
				if ( array_diff( $references, $ids ) ) {
					return new WP_Error( 'shared_attachment', '图片附件 #' . $aid . ' 还被其他照片记录使用，请一并选中这些照片后删除。' );
				}
				$attachments[ $aid ] = true;
			}
			$done = 0; $deleted_media = 0;
			foreach ( array_keys( $attachments ) as $aid ) {
				// Core removes the original, scaled image, generated sizes and metadata.
				$deleted = wp_delete_attachment( $aid, true );
				if ( ! $deleted || is_wp_error( $deleted ) ) {
					return new WP_Error( 'delete_attachment', '已删除 ' . $deleted_media . ' 个媒体附件；附件 #' . $aid . ' 删除失败。照片记录尚未删除，请刷新检查或重试。' );
				}
				$deleted_media++;
			}
			foreach ( $ids as $id ) {
				$deleted = wp_delete_post( $id, true );
				if ( ! $deleted || is_wp_error( $deleted ) ) {
					return new WP_Error( 'delete_photo', '已删除 ' . $done . ' 张照片记录；记录 #' . $id . ' 删除失败，请刷新检查。' );
				}
				$done++;
			}
			return array( 'count' => $done, 'attachments' => count( $attachments ) );
		} finally { WoodDesk_Gallery::release_import_lock(); }
	}
}
