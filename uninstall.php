<?php
/**
 * Removes the plugin settings and scheduling state on every site. Revisions already pruned are not restored.
 *
 * @package BeAPI\RevisionRotation
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Removes the options and the scheduled event of the current site.
$revision_rotation_uninstall_site = static function (): void {
	delete_option( 'revision_rotation_policies' );
	delete_option( 'revision_rotation_cursor' );
	delete_option( 'revision_rotation_lock' );
	wp_clear_scheduled_hook( 'revision_rotation_scheduled_prune' );
};

if ( ! is_multisite() ) {
	$revision_rotation_uninstall_site();
	return;
}

// Options and events are stored per site; a network deactivation only clears the current site's event.
foreach ( get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) as $revision_rotation_site_id ) {
	switch_to_blog( $revision_rotation_site_id );
	$revision_rotation_uninstall_site();
	restore_current_blog();
}
