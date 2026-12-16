<?php
/**
 * Removes the plugin settings on every site. Revisions already pruned are not restored.
 *
 * @package BeAPI\RevisionRotation
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! is_multisite() ) {
	delete_option( 'revision_rotation_policies' );
	return;
}

// The option is stored per site: leftovers would resume pruning on reinstall.
foreach ( get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) as $revision_rotation_site_id ) {
	switch_to_blog( $revision_rotation_site_id );
	delete_option( 'revision_rotation_policies' );
	restore_current_blog();
}
