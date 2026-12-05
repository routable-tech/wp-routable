<?php
/**
 * The deactivate dialog on the Plugins page.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;

/**
 * WordPress doesn't run a deactivated plugin's code, and only a deactivated plugin can be deleted, so the warning about
 * deleting comes when deactivating: clicking Deactivate opens a dialog saying what deleting removes, with a choice to
 * keep it ({@see Options::KEEP_DATA}). Its form saves the choice, then goes on to WordPress's own deactivate link.
 * Without JavaScript, or with bulk actions, the plain link works and the saved choice stands.
 */
final class PluginsPage implements Registrable {

	/** The `admin_post_` action and its nonce action. */
	public const ACTION = 'routable_deactivate';

	/** The nonce's field. */
	public const NONCE_FIELD = '_routable_nonce';

	/** The checkbox's field. */
	public const KEEP_FIELD = 'routable_keep_data';

	/** Who may deactivate plugins. */
	private const CAPABILITY = 'activate_plugins';

	/**
	 * Builds it.
	 *
	 * @param Services $services The plugin's services.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks: admin_enqueue_scripts, the Plugins page's footer and the form's post.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_footer-plugins.php', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * On admin_enqueue_scripts: the admin bundle, on the Plugins page only.
	 *
	 * @param string $hook The screen.
	 */
	public function enqueue( string $hook ): void {
		if ( 'plugins.php' === $hook && current_user_can( self::CAPABILITY ) ) {
			AdminAssets::enqueue( $this->services->options() );
		}
	}

	/**
	 * On the Plugins page's footer: the dialog.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		View::render(
			'deactivate-dialog',
			array(
				'plugin'      => Plugin::instance()->basename(),
				'post_url'    => admin_url( 'admin-post.php' ),
				'action'      => self::ACTION,
				'nonce_field' => self::NONCE_FIELD,
				'keep_field'  => self::KEEP_FIELD,
				'keep'        => $this->services->options()->yes( Options::KEEP_DATA ),
			)
		);
	}

	/**
	 * On the form's post: saves the choice and goes on to deactivate.
	 */
	public function handle(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wp-routable' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION, self::NONCE_FIELD );

		$this->services->options()->update( array( Options::KEEP_DATA => isset( $_POST[ self::KEEP_FIELD ] ) ? 'yes' : 'no' ) );

		$plugin = Plugin::instance()->basename();
		Redirect::to(
			add_query_arg(
				array(
					'action'   => 'deactivate',
					'plugin'   => $plugin,
					'_wpnonce' => wp_create_nonce( 'deactivate-plugin_' . $plugin ),
				),
				admin_url( 'plugins.php' )
			)
		);
	}
}
