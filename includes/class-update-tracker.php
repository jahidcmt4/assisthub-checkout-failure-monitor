<?php
/**
 * Records plugin, theme and WordPress changes for the timeline.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks site changes that can explain a new checkout problem.
 */
class Update_Tracker {

	/**
	 * Versions captured before files are replaced, keyed by plugin file or theme slug.
	 *
	 * @var array<string, string>
	 */
	private $old_versions = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'upgrader_pre_install', array( $this, 'remember_version' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrade' ), 10, 2 );
		add_action( '_core_updated_successfully', array( $this, 'on_core_updated' ) );
		add_action( 'activated_plugin', array( $this, 'on_activated' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_deactivated' ) );
	}

	/**
	 * Stores the current version before an update replaces it.
	 *
	 * @param mixed $response   Filter value, returned unchanged.
	 * @param mixed $hook_extra Upgrade details.
	 * @return mixed
	 */
	public function remember_version( $response, $hook_extra ) {
		if ( is_array( $hook_extra ) ) {
			if ( ! empty( $hook_extra['plugin'] ) ) {
				$plugin                        = (string) $hook_extra['plugin'];
				$this->old_versions[ $plugin ] = $this->plugin_data( $plugin )['Version'];
			} elseif ( ! empty( $hook_extra['theme'] ) ) {
				$theme                        = (string) $hook_extra['theme'];
				$this->old_versions[ $theme ] = (string) wp_get_theme( $theme )->get( 'Version' );
			}
		}

		return $response;
	}

	/**
	 * Records completed updates.
	 *
	 * @param mixed $upgrader   Upgrader instance.
	 * @param mixed $hook_extra Upgrade details.
	 * @return void
	 */
	public function on_upgrade( $upgrader, $hook_extra ) {
		if ( ! is_array( $hook_extra ) || 'update' !== ( $hook_extra['action'] ?? '' ) ) {
			return;
		}

		$type = $hook_extra['type'] ?? '';

		if ( 'plugin' === $type ) {
			$plugins = (array) ( $hook_extra['plugins'] ?? ( $hook_extra['plugin'] ?? array() ) );
			foreach ( $plugins as $plugin ) {
				$data = $this->plugin_data( (string) $plugin );
				$this->record_update( (string) $plugin, $data['Name'], $data['Version'] );
			}
		} elseif ( 'theme' === $type ) {
			$themes = (array) ( $hook_extra['themes'] ?? ( $hook_extra['theme'] ?? array() ) );
			foreach ( $themes as $slug ) {
				$theme = wp_get_theme( (string) $slug );
				$this->record_update( (string) $slug, (string) $theme->get( 'Name' ), (string) $theme->get( 'Version' ) );
			}
		}
	}

	/**
	 * Saves a plugin or theme update if the files really changed.
	 *
	 * Bulk updates fire the completion hook for every item, including ones that
	 * failed. An item that failed before installing has no stored old version, and
	 * one that failed later still has its old version on disk.
	 *
	 * @param string $key     Plugin file or theme slug.
	 * @param string $name    Display name.
	 * @param string $version Version now on disk.
	 * @return void
	 */
	private function record_update( $key, $name, $version ) {
		$old = $this->old_versions[ $key ] ?? null;

		if ( null !== $old && $old !== $version ) {
			$this->insert_update( $key, $name, $old . ' → ' . $version );
		}
	}

	/**
	 * Saves one update event.
	 *
	 * @param string $key     Plugin file, theme slug or "wordpress".
	 * @param string $name    Display name.
	 * @param string $version Version text to show.
	 * @return void
	 */
	private function insert_update( $key, $name, $version ) {
		Repository::insert(
			Repository::SITE_UPDATE,
			array(
				'source'  => sanitize_text_field( $key ),
				'message' => sanitize_text_field( '' !== $name ? $name : $key ),
				'context' => sanitize_text_field( $version ),
			)
		);
	}

	/**
	 * Records a plugin activation.
	 *
	 * @param string $plugin Plugin file.
	 * @return void
	 */
	public function on_activated( $plugin ) {
		$this->record_state_change( Repository::SITE_ACTIVATE, (string) $plugin );
	}

	/**
	 * Records a plugin deactivation.
	 *
	 * @param string $plugin Plugin file.
	 * @return void
	 */
	public function on_deactivated( $plugin ) {
		$this->record_state_change( Repository::SITE_DEACTIVATE, (string) $plugin );
	}

	/**
	 * Saves an activation or deactivation event.
	 *
	 * @param string $type   Event type.
	 * @param string $plugin Plugin file.
	 * @return void
	 */
	private function record_state_change( $type, $plugin ) {
		$data = $this->plugin_data( $plugin );

		Repository::insert(
			$type,
			array(
				'source'  => sanitize_text_field( $plugin ),
				'message' => sanitize_text_field( '' !== $data['Name'] ? $data['Name'] : $plugin ),
				'context' => sanitize_text_field( $data['Version'] ),
			)
		);
	}

	/**
	 * Reads a plugin's name and version from its file header.
	 *
	 * @param string $plugin Plugin file relative to the plugins directory.
	 * @return array{Name: string, Version: string}
	 */
	private function plugin_data( $plugin ) {
		$file = WP_PLUGIN_DIR . '/' . $plugin;

		if ( ! is_readable( $file ) ) {
			return array(
				'Name'    => '',
				'Version' => '',
			);
		}

		$data = get_file_data(
			$file,
			array(
				'Name'    => 'Plugin Name',
				'Version' => 'Version',
			)
		);

		return array(
			'Name'    => (string) $data['Name'],
			'Version' => (string) $data['Version'],
		);
	}

	/**
	 * Records the installed version supplied by WordPress after a core update.
	 *
	 * @param string $version Installed WordPress version.
	 * @return void
	 */
	public function on_core_updated( $version ) {
		$this->insert_update( 'wordpress', 'WordPress', $version );
	}
}
