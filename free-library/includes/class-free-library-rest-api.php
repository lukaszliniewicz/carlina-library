<?php
/**
 * Register the plugin REST controller lifecycle.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Handles initializing the REST API controllers.
 */
class Free_Library_REST_API {

	/**
	 * Shared REST registration facade.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Return the shared REST registration facade.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register controller initialization with the existing REST lifecycle.
	 */
	private function __construct() {
		// REST API routes must be registered on the rest_api_init action.
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ), 20 );
	}

	/**
	 * Get the plugin's REST API namespace.
	 *
	 * @return string
	 */
	public function get_namespace() {
		return 'free-library/v1';
	}

	/**
	 * Get all REST API controller classes.
	 *
	 * @return list<string> Controller class names in initialization order.
	 */
	protected function get_controllers() {
		return array(
			'Free_Library_REST_Items_Controller',
			'Free_Library_REST_Item_Files_Controller',
			'Free_Library_REST_Item_Details_Controller',
			'Free_Library_REST_Source_Folders_Controller',
			'Free_Library_REST_Authors_Controller',
			'Free_Library_REST_People_Lookup_Controller',
			'Free_Library_REST_Speech_Models_Controller',
			'Free_Library_REST_Speech_Service_Controller',
			'Free_Library_REST_Taxonomies_Controller',
			'Free_Library_REST_Collections_Controller',
			'Free_Library_REST_Comments_Controller',
			'Free_Library_REST_Moderation_Controller',
			'Free_Library_REST_Uploads_Controller',
			'Free_Library_REST_Delegated_Uploads_Controller',
			'Free_Library_REST_Reader_Controller',
			'Free_Library_REST_Media_Controller',
			'Free_Library_REST_Reading_Controller',
			'Free_Library_REST_Reading_Apps_Controller',
			'Free_Library_REST_Searches_Controller',
			'Free_Library_REST_Users_Controller',
			'Free_Library_REST_Digest_Controller',
			'Free_Library_REST_Localizations_Controller',
			'Free_Library_REST_Translation_Runs_Controller',
			'Free_Library_REST_Translation_Review_Controller',
			'Free_Library_REST_Setup_Controller',
			'Free_Library_REST_Settings_Controller',
			'Free_Library_REST_Catalogue_Export_Controller',
			'Free_Library_REST_Quick_Filters_Controller',
			'Free_Library_REST_TOCs_Controller',
			'Free_Library_REST_Navigation_Controller',
			'Free_Library_REST_Highlights_Controller',
			'Free_Library_REST_Issues_Controller',
			'Free_Library_REST_Sources_Controller',
			'Free_Library_REST_Source_Proposals_Controller',
			'Free_Library_REST_Source_Checks_Controller',
			'Free_Library_REST_Source_Links_Controller',
			'Free_Library_REST_Share_Links_Controller',
			'Free_Library_REST_Invitations_Controller',
			'Free_Library_REST_Accounts_Controller',
			'Free_Library_REST_Private_Works_Controller',
			'Free_Library_REST_Own_Account_Controller',
			'Free_Library_REST_Stored_Files_Controller',
			'Free_Library_REST_Doctor_Controller',
			'Free_Library_REST_Editions_Controller',
			'Free_Library_REST_Storage_Controller',
			'Free_Library_REST_Document_Resource_Controller',
			'Free_Library_MCP_Server',
		);
	}

	/**
	 * Register all REST API routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		if ( function_exists( 'buddypress' ) ) {
			buddypress();
		}
		foreach ( $this->get_controllers() as $controller ) {
			if ( class_exists( $controller ) ) {
				$controller_instance = new $controller();
				$controller_instance->register_routes();
			}
		}
	}
}
