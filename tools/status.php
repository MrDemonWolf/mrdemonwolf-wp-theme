<?php
/**
 * Print the import state of a site, one line per runbook step.
 *
 * Read-only. Every line maps to a step in docs/install.html so a paste of this
 * output is enough to say which boxes are done and which are not.
 *
 *   wp eval-file tools/status.php
 */

/**
 * Print one status line.
 *
 * @param bool   $ok    Whether the check passed.
 * @param string $step  Runbook step number.
 * @param string $label What was checked.
 * @param string $detail Observed value.
 */
function mdw_line( $ok, $step, $label, $detail = '' ) {
	printf(
		"[%s] %s  %-34s %s\n",
		$ok ? 'x' : ' ',
		$step,
		$label,
		$detail
	);
}

/**
 * Count posts of a type regardless of status.
 *
 * @param string $type Post type.
 * @return int
 */
function mdw_count( $type ) {
	$counts = (array) wp_count_posts( $type );
	// auto-draft is WordPress's empty placeholder and trash is not content;
	// counting either makes a clean site look like it has a stray post.
	unset( $counts['auto-draft'], $counts['trash'] );
	return (int) array_sum( array_map( 'intval', $counts ) );
}

echo "\n=== MrDemonWolf theme — import status ===\n\n";

// 01 — theme.
$theme = wp_get_theme();
$slug  = $theme->get_stylesheet();
mdw_line( 'mrdemonwolf' === $slug, '01', 'active theme', $slug . ' (parent: ' . $theme->get_template() . ')' );

// 02 — plugins.
foreach ( array( 'svg-support/svg-support.php', 'wordpress-importer/wordpress-importer.php' ) as $plugin ) {
	$name = strtok( $plugin, '/' );
	mdw_line( is_plugin_active( $plugin ), '02', 'plugin ' . $name, is_plugin_active( $plugin ) ? 'active' : 'INACTIVE' );
}

// 03 — permalinks.
$perma = get_option( 'permalink_structure' );
mdw_line( '/blog/%postname%/' === $perma, '03', 'permalink structure', $perma ? $perma : '(plain)' );

// 04 — global colours live inside the single et_divi option row.
$et_divi = get_option( 'et_divi', array() );
$colors  = is_array( $et_divi ) && ! empty( $et_divi['et_global_colors'] ) ? $et_divi['et_global_colors'] : array();
mdw_line( count( $colors ) > 0, '04', 'global colors in et_divi', count( $colors ) . ' defined' );
mdw_line( ! empty( $et_divi['accent_color'] ), '04', 'divi theme options', ! empty( $et_divi['accent_color'] ) ? 'accent ' . $et_divi['accent_color'] : 'not imported' );

// 05 — Divi Library.
$layouts = mdw_count( 'et_pb_layout' );
mdw_line( $layouts > 0, '05', 'divi library layouts', $layouts . ' et_pb_layout' );

// 06 — content.
$content = array(
	'page'       => 11,
	'project'    => 7,
	'service'    => 6,
	'attachment' => 85,
	'et_template' => 9,
);
foreach ( $content as $type => $expected ) {
	$have = mdw_count( $type );
	mdw_line( $have >= $expected, '06', 'post type ' . $type, $have . ' / ' . $expected . ' expected' );
}
$posts = mdw_count( 'post' );
printf( "[-] 06  %-34s %d (0 is correct unless you imported the website repo)\n", 'post type post', $posts );

// 07 — module presets.
$gp = '\\ET\\Builder\\Packages\\GlobalData\\GlobalPreset';
if ( class_exists( $gp ) ) {
	$data    = $gp::get_data();
	$modules = isset( $data['module']['items'] ) ? $data['module']['items'] : ( isset( $data['module'] ) ? $data['module'] : array() );
	$n       = is_array( $modules ) ? count( $modules ) : 0;
	mdw_line( $n > 0, '07', 'module presets stored', $n . ' module types' );
} else {
	mdw_line( false, '07', 'module presets stored', 'GlobalPreset class not found' );
}

// 08 — theme builder attachment.
if ( function_exists( 'et_theme_builder_get_theme_builder_post_id' ) ) {
	$container = (int) et_theme_builder_get_theme_builder_post_id( true );
	$linked    = $container ? get_post_meta( $container, '_et_template', false ) : array();
	mdw_line( count( $linked ) > 0, '08', 'templates attached', count( $linked ) . ' linked to container #' . $container );
} else {
	mdw_line( false, '08', 'templates attached', 'theme builder functions unavailable' );
}

// 09 — SVG dimensions.
$svgs = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image/svg+xml',
		'post_status'    => 'inherit',
		'numberposts'    => -1,
		'fields'         => 'ids',
	)
);
$zero = 0;
foreach ( $svgs as $id ) {
	$meta = wp_get_attachment_metadata( $id );
	if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		$zero++;
	}
}
mdw_line( $svgs && 0 === $zero, '09', 'svg dimensions', count( $svgs ) . ' svg, ' . $zero . ' still 0x0' );

// 10 — front page, posts page, menu.
$front = (int) get_option( 'page_on_front' );
$blog  = (int) get_option( 'page_for_posts' );
mdw_line( 'page' === get_option( 'show_on_front' ) && $front, '10', 'front page', $front ? get_the_title( $front ) . ' (#' . $front . ')' : 'not set' );
mdw_line( (bool) $blog, '10', 'posts page', $blog ? get_the_title( $blog ) . ' (#' . $blog . ')' : 'not set' );
$locations = get_nav_menu_locations();
$primary   = isset( $locations['primary-menu'] ) ? (int) $locations['primary-menu'] : 0;
$menu      = $primary ? wp_get_nav_menu_object( $primary ) : null;
mdw_line( (bool) $menu, '10', 'primary menu', $menu ? $menu->name : 'unassigned' );

// Leftovers that mean the site was never cleaned up.
$stock = array();
foreach ( array( 'hello-world', 'sample-page', 'privacy-policy' ) as $name ) {
	$found = get_posts(
		array(
			'post_type'   => array( 'post', 'page' ),
			'post_status' => 'any',
			'name'        => $name,
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	if ( $found ) {
		$stock[] = $name;
	}
}
mdw_line( empty( $stock ), '10', 'wordpress stock content', $stock ? 'still present: ' . implode( ', ', $stock ) : 'removed' );

// 12 — newsletter account name the footer module expects.
$accounts = isset( $et_divi['et_pb_signup_accounts'] ) ? $et_divi['et_pb_signup_accounts'] : array();
$names    = array();
foreach ( (array) $accounts as $provider => $list ) {
	foreach ( (array) $list as $account => $_ ) {
		$names[] = $provider . '/' . $account;
	}
}
mdw_line( ! empty( $names ), '12', 'email accounts', $names ? implode( ', ', $names ) : 'none — footer form will render empty' );

echo "\n";
