<?php
defined( 'ABSPATH' ) || exit;

function wdg_request( $key, $default = '' ) {
	$value = isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
	if(in_array($key,array('wdg_camera','wdg_lens'),true))$value=WDG_Equipment_Names::name($key==='wdg_camera'?'camera':'lens',$value);
	return $value;
}

// Select only distinct facet strings, never load the entire photo collection.
function wdg_facets( $key, $year = false ) {
	global $wpdb;
	$expression = $year ? 'LEFT(pm.meta_value,4)' : 'pm.meta_value';
	$values = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT $expression FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password='' AND pm.meta_key=%s AND pm.meta_value<>'' ORDER BY 1 DESC", WoodDesk_Gallery::TYPE, $key ) );
	$type=WDG_Equipment_Names::type($key);if($type)$values=array_values(array_unique(array_map(function($v)use($type){return WDG_Equipment_Names::name($type,$v);},$values)));return $values;
}

// Accept legacy single IDs, comma-separated URLs and native checkbox arrays.
function wdg_tag_ids( $key ) {
 $raw = $_GET[$key] ?? array(); $values = is_array($raw) ? $raw : explode(',', (string)$raw); $ids = array();
 foreach(array_slice($values,0,100) as $value){if(is_scalar($value)&&preg_match('/^[1-9][0-9]*$/',(string)$value))$ids[]=absint($value);}
 return array_values(array_unique($ids));
}
function wdg_photo_query( $limit = 12, $home = false, $home_year_override = null ) {
	global $wpdb;
	$args = array( 'post_type' => WoodDesk_Gallery::TYPE, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => $limit, 'paged' => $home ? 1 : max( 1, absint( wdg_request( 'wdg_page', 1 ) ) ), 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) );
	$meta = array( 'relation' => 'AND' );
	$year = $home_year_override !== null ? $home_year_override : wdg_request( $home ? 'wdg_home_year' : 'wdg_year' );
	if ( preg_match( '/^\d{4}$/', $year ) ) { $meta[] = array( 'key' => WoodDesk_Gallery::DATE, 'value' => array( $year . '-01-01', $year . '-12-31' ), 'compare' => 'BETWEEN', 'type' => 'DATE' ); }
	if ( ! $home ) {
		foreach ( array( 'wdg_from' => '>=', 'wdg_to' => '<=' ) as $key => $comparison ) {
			$date = wdg_request( $key ); if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) { $meta[] = array( 'key' => WoodDesk_Gallery::DATE, 'value' => $date, 'compare' => $comparison, 'type' => 'DATE' ); }
		}
		foreach ( array( 'wdg_camera' => WoodDesk_Gallery::CAMERA, 'wdg_lens' => WoodDesk_Gallery::LENS, 'wdg_province' => '_wdg_province', 'wdg_city' => '_wdg_city' ) as $param => $key ) { if ( wdg_request( $param ) !== '' ) { $meta[] = array( 'key' => $key, 'value' => WDG_Equipment_Names::type($key)?WDG_Equipment_Names::aliases(WDG_Equipment_Names::type($key),wdg_request($param)):wdg_request($param), 'compare' => WDG_Equipment_Names::type($key)?'IN':'=' ); } }
		$excluded = wdg_tag_ids('wdg_not_tag'); $included = array_values(array_diff(wdg_tag_ids('wdg_tag'),$excluded));
		$tag_query = array('relation'=>'AND');
		if($included)$tag_query[]=array('taxonomy'=>WoodDesk_Gallery::TAG,'field'=>'term_id','terms'=>$included,'operator'=>'IN');
		if($excluded)$tag_query[]=array('taxonomy'=>WoodDesk_Gallery::TAG,'field'=>'term_id','terms'=>$excluded,'operator'=>'NOT IN');
		if(count($tag_query)>1)$args['tax_query']=$tag_query;
	}
	$args['meta_query'] = $meta;
	$args['no_found_rows'] = $home;
	$term = $home ? '' : wdg_request( 'wdg_q' );
	$direction = ! $home && wdg_request( 'wdg_sort' ) === 'asc' ? 'ASC' : 'DESC';
	// Scoped to this query instance; keyword matching is an OR across content,
	// camera, lens and tag names. LIMIT/OFFSET remain in WordPress SQL.
	$filter = function( $clauses, $query ) use ( $wpdb, $term, $direction ) {
		if ( ! $query->get( 'wdg_scoped' ) ) { return $clauses; }
		// Preserve the curated calendar date and order within it by the indexed original capture clock.
		// Missing values sort last in both directions; post ID is only a deterministic final tie-breaker.
		$date = "(SELECT NULLIF(d.meta_value,'') FROM {$wpdb->postmeta} d WHERE d.post_id={$wpdb->posts}.ID AND d.meta_key='_wdg_taken_at' ORDER BY d.meta_id DESC LIMIT 1)";
		$time = "(SELECT NULLIF(t.meta_value,'') FROM {$wpdb->postmeta} t WHERE t.post_id={$wpdb->posts}.ID AND t.meta_key='_wdg_taken_time' ORDER BY t.meta_id DESC LIMIT 1)";
		$clauses['orderby'] = "$date IS NULL ASC, $date $direction, $time IS NULL ASC, $time $direction, {$wpdb->posts}.ID $direction";
		if ( $term !== '' ) {
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$clauses['where'] .= $wpdb->prepare( " AND ({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id={$wpdb->posts}.ID AND m.meta_key IN ('_wdg_camera','_wdg_lens') AND m.meta_value LIKE %s) OR EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE tr.object_id={$wpdb->posts}.ID AND tt.taxonomy='wd_photo_tag' AND t.name LIKE %s)" . WDG_Equipment_Names::search_sql($term) . ")", $like, $like, $like, $like );
		}
		return $clauses;
	};
	$args['wdg_scoped'] = true;
	add_filter( 'posts_clauses', $filter, 10, 2 );
	try { return new WP_Query( $args ); } finally { remove_filter( 'posts_clauses', $filter, 10 ); }
}

function wdg_select( $name, $label, $options ) {
	echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '"><option value="">全部</option>';
	foreach ( $options as $value => $text ) { echo '<option value="' . esc_attr( $value ) . '"' . selected( wdg_request( $name ), (string) $value, false ) . '>' . esc_html( $text ) . '</option>'; }
	echo '</select></label>';
}

function wdg_frontend() {
	$size = absint( wdg_request( 'wdg_size', 12 ) ); if ( ! in_array( $size, array( 12, 24, 48 ), true ) ) { $size = 12; }
	$query = wdg_photo_query( $size ); ob_start();
	echo '<form method="get" class="wd-photo-tools">';
	if ( ! get_option( 'permalink_structure' ) ) { foreach ( array( 'page_id', 'post_type', 'p' ) as $routing ) { if ( wdg_request( $routing ) ) { echo '<input type="hidden" name="' . esc_attr( $routing ) . '" value="' . esc_attr( wdg_request( $routing ) ) . '">'; } } }
	$years = wdg_facets( WoodDesk_Gallery::DATE, true );
	$reference_years = range( (int) wp_date( 'Y' ), (int) wp_date( 'Y' ) - 2 );
	$years = array_values( array_unique( array_merge( $years, array_map( 'strval', $reference_years ) ) ) );
	rsort( $years ); wdg_select( 'wdg_year', '年份', array_combine( $years, $years ) ?: array() );
	foreach ( array( 'wdg_q' => array( '关键词', 'search' ), 'wdg_from' => array( '开始日期', 'date' ), 'wdg_to' => array( '结束日期', 'date' ) ) as $name => $field ) { echo '<label>' . esc_html( $field[0] ) . '<input type="' . esc_attr( $field[1] ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( wdg_request( $name ) ) . '"></label>'; }
	echo '<details><summary>高级筛选</summary>';
	foreach ( array( 'wdg_camera' => array( WoodDesk_Gallery::CAMERA, '相机' ), 'wdg_lens' => array( WoodDesk_Gallery::LENS, '镜头' ), 'wdg_province' => array('_wdg_province','省份／直辖市'), 'wdg_city' => array('_wdg_city','城市') ) as $name => $data ) { $values = wdg_facets( $data[0] ); wdg_select( $name, $data[1], array_combine( $values, $values ) ?: array() ); }
	$tags = get_terms( array( 'taxonomy' => WoodDesk_Gallery::TAG, 'hide_empty' => true ) ); $options = array(); if ( ! is_wp_error( $tags ) ) { foreach ( $tags as $tag ) { $options[ $tag->term_id ] = $tag->name; } } wdg_select( 'wdg_tag', '标签', $options ); echo '</details>';
	wdg_select( 'wdg_sort', '排序', array( 'desc' => '较新优先', 'asc' => '较早优先' ) ); wdg_select( 'wdg_size', '每页', array( 12 => 12, 24 => 24, 48 => 48 ) ); echo '<button type="submit">筛选</button></form>';
	echo '<p>' . esc_html( $query->found_posts ) . ' 张照片</p><div class="wd-photo-grid">'; $last_date = null; $last_month = null;
	foreach ( $query->posts as $photo ) {
		$aid = absint( get_post_meta( $photo->ID, WoodDesk_Gallery::ATTACHMENT, true ) ); if ( ! wp_attachment_is_image( $aid ) ) { continue; }
		$date = get_post_meta( $photo->ID, WoodDesk_Gallery::DATE, true ); $month = substr( $date, 0, 7 );
		if ( $month !== $last_month ) { echo '<h3 class="wd-photo-month">' . esc_html( $month ? substr( $month, 0, 4 ) . '年' . substr( $month, 5 ) . '月' : '拍摄日期未记录' ) . '</h3>'; $last_month = $month; }
		if ( $date !== $last_date ) { echo '<h4 class="wd-photo-day">' . esc_html( $date ) . '</h4>'; $last_date = $date; }
		$metadata = wp_get_attachment_metadata( $aid ); $exif = is_array( $metadata ) ? ( $metadata['image_meta'] ?? array() ) : array();
		$exif = WDG_Exif::effective( $photo->ID, $exif ); $exif['shutter_speed'] = WDG_Exif::format_shutter( $exif['shutter_speed'] ?? '' );
		$detail = array_filter( array( '拍摄日期' => $date, '相机' => WDG_Equipment_Names::photo( $photo->ID, WoodDesk_Gallery::CAMERA ), '镜头' => WDG_Equipment_Names::photo( $photo->ID, WoodDesk_Gallery::LENS ), '光圈' => $exif['aperture'] ?? '', '快门' => $exif['shutter_speed'] ?? '', '焦距' => $exif['focal_length'] ?? '', 'ISO' => $exif['iso'] ?? '' ) );
		echo '<article class="wd-photo-card"><a href="' . esc_url( wp_get_attachment_image_url( $aid, 'full' ) ) . '" target="_blank" rel="noopener">' . wp_get_attachment_image( $aid, 'large' ) . '</a><div class="wd-photo-caption"><h2>' . esc_html( $photo->post_title ) . '</h2><details><summary>照片详情</summary><dl>';
		foreach ( $detail as $label => $value ) { echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>'; } echo '</dl></details></div></article>';
	}
	echo '</div><nav class="wd-photo-pagination">'; echo wp_kses_post( paginate_links( array( 'base' => str_replace( '999999999', '%#%', add_query_arg( 'wdg_page', 999999999 ) ), 'format' => '', 'current' => max( 1, absint( wdg_request( 'wdg_page', 1 ) ) ), 'total' => $query->max_num_pages ) ) ); echo '</nav>';
	return ob_get_clean();
}

function wdg_recent_photos() {
	$query = wdg_photo_query( 3, true, '' );
	ob_start();
	echo '<div class="wd-photo-recent">';
	$shown = false;
	foreach ( $query->posts as $photo ) {
		$aid = absint( get_post_meta( $photo->ID, WoodDesk_Gallery::ATTACHMENT, true ) );
		$image = wp_get_attachment_image( $aid, 'medium_large' );
		if ( ! $image ) { continue; }
		echo '<a class="wd-photo-recent-item" href="' . esc_url( get_permalink( $photo ) ) . '">' . $image . '<strong>' . esc_html( $photo->post_title ) . '</strong></a>';
		$shown = true;
	}
	if ( ! $shown ) { echo '<p>暂时没有已发布的照片。</p>'; }
	echo '</div>';
	return ob_get_clean();
}

function wdg_home() {
	$years = wdg_facets( WoodDesk_Gallery::DATE, true );
	$reference_years = range( (int) wp_date( 'Y' ), (int) wp_date( 'Y' ) - 2 );
	$years = array_values( array_unique( array_merge( $years, array_map( 'strval', $reference_years ) ) ) );
	rsort( $years );
	$all_query = wdg_photo_query( 3, true, '' );
	$all_ids = array_fill_keys( wp_list_pluck( $all_query->posts, 'ID' ), true );
	$records = array();
	foreach ( $years as $year ) {
		$query = wdg_photo_query( 3, true, $year );
		foreach ( $query->posts as $photo ) { $records[ $photo->ID ] = array( 'post' => $photo, 'year' => $year ); }
	}
	ob_start();
	echo '<div class="wd-home-year-filter" role="group" aria-label="按拍摄年份筛选照片"><button type="button" class="active" data-home-year="all" aria-pressed="true">全部</button>';
	foreach ( $years as $year ) { echo '<button type="button" data-home-year="' . esc_attr( $year ) . '" aria-pressed="false">' . esc_html( $year ) . '</button>'; }
	echo '</div><div class="wd-home-photo-grid" id="wdHomePhotoGrid">';
	foreach ( $records as $record ) {
		$photo = $record['post']; $aid = absint( get_post_meta( $photo->ID, WoodDesk_Gallery::ATTACHMENT, true ) );
		if ( ! wp_attachment_is_image( $aid ) ) { continue; }
		$date = get_post_meta( $photo->ID, WoodDesk_Gallery::DATE, true );
		$class = isset( $all_ids[ $photo->ID ] ) ? 'wd-home-photo is-home-latest' : 'wd-home-photo';
		echo '<a class="' . esc_attr( $class ) . '" data-year="' . esc_attr( $record['year'] ) . '" href="' . esc_url( get_permalink( $photo ) ) . '">' . wp_get_attachment_image( $aid, 'medium_large' ) . '<strong>' . esc_html( $photo->post_title ) . '</strong><small>' . esc_html( $date ) . '</small></a>';
	}
	if ( empty( $records ) ) { echo '<p class="wd-home-photos-empty">暂时没有已发布的照片。</p>'; }
	echo '</div>';
	return ob_get_clean();
}
