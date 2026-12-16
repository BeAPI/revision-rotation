<?php
/**
 * Plugin Name:       Revision Rotation
 * Plugin URI:        https://github.com/BeAPI/revision-rotation
 * Description:       Fine-grained revision retention: count limits per post type and backup-style tiered rotation (keep everything recent, then one revision per day, week, month, year).
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            Be API
 * Author URI:        https://beapi.fr
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       revision-rotation
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.0';

if ( ! class_exists( Plugin::class ) ) {
	$revision_rotation_autoload = __DIR__ . '/vendor/autoload.php';

	if ( ! is_readable( $revision_rotation_autoload ) ) {
		// Installed from source without `composer install`: fail loudly in the admin rather than fatal.
		add_action(
			'admin_notices',
			static function (): void {
				echo '<div class="notice notice-error"><p>';
				esc_html_e( 'Revision Rotation: missing Composer autoloader. Run "composer install" in the plugin directory.', 'revision-rotation' );
				echo '</p></div>';
			}
		);
		return;
	}

	require_once $revision_rotation_autoload;
}

register_deactivation_hook( __FILE__, array( Scheduler::class, 'unschedule' ) );

Plugin::boot();
