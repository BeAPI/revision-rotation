<?php
/**
 * Removes the plugin settings. Revisions already pruned are not restored.
 *
 * @package BeAPI\RevisionRotation
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'revision_rotation_policies' );
