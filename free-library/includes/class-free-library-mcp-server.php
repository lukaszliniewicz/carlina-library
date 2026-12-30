<?php
/**
 * MCP server implementation for the Free Library.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/mcp/class-free-library-mcp-operation-manifest.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-tool-schemas.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-connect-adapter.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-oauth-projection.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-tool-result.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-source-tools.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-share-tools.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-invitation-tools.php';
require_once __DIR__ . '/mcp/class-free-library-mcp-setup-tools.php';
require_once __DIR__ . '/services/class-free-library-contributions.php';
require_once __DIR__ . '/services/class-free-library-delegated-upload-authority.php';
require_once __DIR__ . '/services/class-free-library-delegated-upload-service.php';
require_once __DIR__ . '/services/class-free-library-sent-files.php';

if ( ! class_exists( 'Free_Library_Origins', false ) ) {
	require_once __DIR__ . '/services/class-free-library-origins.php';
}

if ( ! class_exists( 'Free_Library_MCP_Private_PDF_Import_Service' ) ) {
	require_once __DIR__ . '/services/class-free-library-mcp-private-pdf-import-service.php';
}
if ( ! class_exists( 'Free_Library_Term_Input_Contract' ) ) {
	require_once __DIR__ . '/core/class-free-library-term-input-contract.php';
}
if ( ! class_exists( 'Free_Library_Localization_Service' ) ) {
	require_once __DIR__ . '/services/class-free-library-localization-service.php';
}
if ( ! class_exists( 'Free_Library_Item_Command_Service' ) && file_exists( __DIR__ . '/services/class-free-library-item-command-service.php' ) ) {
	require_once __DIR__ . '/services/class-free-library-item-command-service.php';
}
if ( ! class_exists( 'Free_Library_Item_Activity_Command' ) && file_exists( __DIR__ . '/services/class-free-library-item-activity-command.php' ) ) {
	require_once __DIR__ . '/services/class-free-library-item-activity-command.php';
}

/**
 * Stateless Streamable HTTP MCP endpoint for the Free Library.
 *
 * Authentication is delegated to WordPress. In production, clients should use
 * a per-user WordPress Application Password over HTTPS. The endpoint adds a
 * canonical editorial permission gate on top of WordPress authentication.
 */
class Free_Library_MCP_Server {

	const LATEST_PROTOCOL_VERSION = '2026-07-28';

	/**
	 * Independent version for the advertised Library MCP tool contract.
	 *
	 * This is deliberately separate from both the wire protocol revision and
	 * the installed plugin version.  Clients use it with the deterministic
	 * tool-schema hash to decide when to refresh their cached definitions.
	 */
	const TOOL_CONTRACT_VERSION = '4';

	/**
	 * Protocol revisions understood by this stateless implementation.
	 *
	 * @var string[]
	 */
	private $supported_protocol_versions = array(
		'2026-07-28',
		'2025-11-25',
		'2025-06-18',
		'2025-03-26',
	);

	/**
	 * Per-request protocol revisions advertised by server/discover.
	 *
	 * Legacy revisions are negotiated through initialize and must not be
	 * offered as though they understood the modern request envelope.
	 *
	 * @var string[]
	 */
	private $modern_protocol_versions = array(
		'2026-07-28',
	);

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	private $namespace;

	/**
	 * Only explicit sharing operations may return reusable share credentials.
	 *
	 * @var bool
	 */
	private $allow_sharing_credentials = false;

	/**
	 * Selectors in this invocation have already been normalized once.
	 *
	 * @var bool
	 */
	private $normalized_tool_call = false;

	/**
	 * Current invocation's server-only upload reservation.
	 *
	 * @var array{reservation:string,provider:string,private_pdf:bool}|null
	 */
	private $delegated_upload = null;

	/**
	 * Whether the current listing must return the complete static tool set.
	 *
	 * @var bool
	 */
	private $full_tool_set = false;

	/**
	 * Whether the current tool call returns data-only results.
	 *
	 * @var bool
	 */
	private $data_only_tool_result = false;

	/**
	 * Request-scoped memoised capability manifest.
	 *
	 * @var array<array-key,mixed>|null
	 */
	private $request_manifest_cache = null;

	/**
	 * Whether the current outer MCP request may reuse its manifest cache.
	 *
	 * @var bool
	 */
	private $request_manifest_cache_active = false;

	/**
	 * Fallback sliding-window counter when WordPress transients are unavailable.
	 *
	 * @var array<string,list<int>>
	 */
	private static $rate_limit_memory = array();

	/**
	 * Protocol revisions that still use the initialize handshake.
	 *
	 * @var string[]
	 */
	private $legacy_protocol_versions = array(
		'2025-11-25',
		'2025-06-18',
		'2025-03-26',
	);

	/**
	 * Finite cache hint for modern discovery and list/read results.
	 *
	 * @var int
	 */
	const MODERN_CACHE_TTL_MS = 300000;

	/**
	 * Largest reader page the front end's address parser accepts (seven digits).
	 */
	private const READER_LINK_MAX_PAGE = 9999999;

	/** Longest accepted reader CFI or href, matching the front end's text bound. */
	private const READER_LINK_MAX_TEXT = 2048;

	/** Largest exactly representable JavaScript integer. */
	private const READER_LINK_MAX_SAFE_INTEGER = 9007199254740991;

	/**
	 * Initializes the MCP endpoint hooks and REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();

		add_filter( 'rest_post_dispatch', array( $this, 'add_response_headers' ), 10, 3 );
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_empty_notification_response' ), 10, 4 );
	}

	/**
	 * Register the single Streamable HTTP endpoint.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/mcp',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_post' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'handle_unsupported_transport' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'handle_unsupported_transport' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);
	}

	/**
	 * Require an approved editor or administrator with an Application Password and
	 * reject cross-origin browser calls. A logged-in cookie session alone must
	 * never authorize this machine-facing endpoint.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return true|WP_Error
	 */
	public function check_permissions( $request ) {
		$origin_check = $this->validate_origin( $request );
		if ( is_wp_error( $origin_check ) ) {
			return $origin_check;
		}
		try {
			return Free_Library_MCP_Connect_Adapter::instance()->run(
				$request,
				function () {
					return null !== Free_Library_OAuth_Context::current() ? true : $this->check_native_permissions();
				}
			);
		} catch ( Free_Library_MCP_Connect_Denial $denial ) {
			return new WP_Error( 'free_library_mcp_authorization_required', $denial->getMessage(), array( 'status' => $denial->status ) );
		}
	}

	/**
	 * Retain native Application Password and editorial admission.
	 *
	 * @return true|WP_Error
	 */
	private function check_native_permissions() {

		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'free_library_mcp_authentication_required',
				__( 'A WordPress Application Password is required.', 'free-library' ),
				array( 'status' => 401 )
			);
		}

		if ( ! function_exists( 'rest_get_authenticated_app_password' ) || ! rest_get_authenticated_app_password() ) {
			return new WP_Error(
				'free_library_mcp_application_password_required',
				__( 'A WordPress Application Password is required.', 'free-library' ),
				array( 'status' => 401 )
			);
		}

		if ( ! function_exists( 'free_library_is_editor_or_admin' ) || ! free_library_is_editor_or_admin() ) {
			return new WP_Error(
				'free_library_mcp_forbidden',
				__( 'Editorial permissions are required to use the Free Library MCP server.', 'free-library' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * MCP Streamable HTTP permits GET for SSE streams and DELETE for sessions.
	 * This server is intentionally stateless and returns JSON directly to POST.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_unsupported_transport() {
		return new WP_REST_Response(
			array(
				'error' => 'This stateless MCP endpoint accepts JSON-RPC messages through HTTP POST.',
			),
			405,
			array( 'Allow' => 'POST' )
		);
	}

	/**
	 * Handle one JSON-RPC message.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_post( $request ) {
		$this->request_manifest_cache        = null;
		$this->request_manifest_cache_active = true;
		try {
			$response = Free_Library_MCP_Connect_Adapter::instance()->run(
				$request,
				fn() => $this->handle_authenticated_post( $request )
			);
			return Free_Library_MCP_Connect_Adapter::instance()->response( $request, $response );
		} catch ( Free_Library_MCP_Connect_Denial $denial ) {
			return Free_Library_MCP_Connect_Adapter::instance()->response(
				$request,
				$this->jsonrpc_error( null, -32603, $denial->getMessage(), array( 'status' => (int) $denial->status ), $denial->status )
			);
		} finally {
			$this->request_manifest_cache_active = false;
			$this->request_manifest_cache        = null;
		}
	}

	/**
	 * Parse and execute a request inside the freshly verified callback context.
	 *
	 * @param WP_REST_Request $request Current MCP request.
	 * @return WP_REST_Response
	 */
	private function handle_authenticated_post( $request ) {
		$body              = (string) $request->get_body();
		$max_request_bytes = (int) apply_filters( 'free_library_mcp_max_request_bytes', 1048576 );
		if ( strlen( $body ) > $max_request_bytes ) {
			return $this->jsonrpc_error( null, -32600, 'The MCP request is too large.', null, 413 );
		}

		$content_type = strtolower( (string) $request->get_header( 'content-type' ) );
		if ( '' !== $content_type && false === strpos( $content_type, 'application/json' ) ) {
			return $this->jsonrpc_error( null, -32600, 'Content-Type must be application/json.', null, 415 );
		}

		/**
		 * Decoded JSON may be absent or scalar.
		 *
		 * @var mixed $message
		 */
		$message = $request->get_json_params();
		$is_batch = is_array( $message ) && str_starts_with( ltrim( $body ), '[' );
		if ( $is_batch ) {
			if ( array() === $message ) {
				return $this->jsonrpc_error( null, -32600, 'The JSON-RPC batch must contain at least one message.' );
			}
			$batch_version = trim( (string) $request->get_header( 'mcp-protocol-version' ) );
			if ( '' !== $batch_version && '2025-03-26' !== $batch_version ) {
				return $this->jsonrpc_error( null, -32600, 'Batch requests are supported only for MCP-Protocol-Version 2025-03-26.' );
			}
			if ( count( $message ) > 100 ) {
				return $this->jsonrpc_error( null, -32600, 'The JSON-RPC batch is too large.', array( 'maximum' => 100 ), 400 );
			}
			$responses = array();
			foreach ( $message as $item ) {
				if ( ! is_array( $item ) || array_is_list( $item ) ) {
					$responses[] = array(
						'jsonrpc' => '2.0',
						'id'      => null,
						'error'   => array(
							'code'    => -32600,
							'message' => 'Invalid JSON-RPC request.',
						),
					);
					continue;
				}
				$is_notification = ! array_key_exists( 'id', $item )
					&& isset( $item['jsonrpc'], $item['method'] )
					&& '2.0' === $item['jsonrpc']
					&& is_string( $item['method'] );
				$item_id         = $is_notification ? null : ( $item['id'] ?? null );
				try {
					$item_response = $this->handle_jsonrpc_message( $request, $item );
				} catch ( Free_Library_MCP_Connect_Denial $denial ) {
					$item_response = $this->jsonrpc_error( $item_id, -32603, $denial->getMessage(), array( 'status' => (int) $denial->status ), (int) $denial->status );
				}
				if ( $is_notification ) {
					continue;
				}
				$item_data = $item_response->get_data();
				if ( null !== $item_data ) {
					$responses[] = $item_data;
				}
			}
			if ( array() === $responses ) {
				return $this->accepted_notification_response();
			}
			return new WP_REST_Response( $responses, 200 );
		}
		if ( ! is_array( $message ) || isset( $message[0] ) ) {
			return $this->jsonrpc_error( null, -32600, 'The request must be one JSON-RPC object.' );
		}

		return $this->handle_jsonrpc_message( $request, $message );
	}

	/**
	 * Validate, admit and dispatch one parsed JSON-RPC message.
	 *
	 * @param WP_REST_Request        $request Request object.
	 * @param array<array-key,mixed> $message Parsed JSON-RPC message.
	 * @return WP_REST_Response
	 */
	private function handle_jsonrpc_message( $request, array $message ) {
		$id = array_key_exists( 'id', $message ) ? $message['id'] : null;
		if ( ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] || empty( $message['method'] ) || ! is_string( $message['method'] ) ) {
			return $this->jsonrpc_error( $id, -32600, 'Invalid JSON-RPC request.' );
		}

		$is_notification = ! array_key_exists( 'id', $message );
		$method          = $message['method'];
		$params          = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
		$is_modern       = $this->is_modern_request( $request, $method, $params );

		if ( $is_modern ) {
			$protocol_check = $this->validate_modern_request( $request, $method, $params, $id );
			if ( true !== $protocol_check ) {
				return $protocol_check;
			}
		} elseif ( 'initialize' !== $method ) {
			$protocol_check = $this->validate_protocol_header( $request );
			if ( is_wp_error( $protocol_check ) ) {
				return $this->jsonrpc_error( $id, -32600, $protocol_check->get_error_message(), array( 'supported' => $this->legacy_protocol_versions ), 400 );
			}
		}

		if ( $is_notification ) {
			if ( ! $is_modern ) {
				Free_Library_MCP_Connect_Adapter::instance()->admit( 'rpc.notification' );
			}
			return $is_modern
				? $this->jsonrpc_error( null, -32600, 'Modern MCP notifications are not supported by this endpoint.', null, 400 )
				: $this->accepted_notification_response();
		}

		foreach ( Free_Library_MCP_Operation_Manifest::definitions() as $operation_name => $definition ) {
			if ( 'rpc' === $definition['tool'] && $method === $definition['selector'] ) {
				Free_Library_MCP_Connect_Adapter::instance()->admit( $operation_name );
				break;
			}
		}
		$response = null;
		switch ( $method ) {
			case 'initialize':
				$response = $is_modern
					? $this->jsonrpc_error( $id, -32601, 'Method not found.', null, 404 )
					: $this->jsonrpc_result( $id, $this->get_initialize_result( $params ) );
				break;

			case 'server/discover':
				$response = $is_modern
					? $this->jsonrpc_result( $id, $this->get_discover_result() )
					: $this->jsonrpc_error( $id, -32601, 'Method not found.' );
				break;

			case 'ping':
				$response = $this->jsonrpc_result( $id, new stdClass() );
				break;

			case 'tools/list':
				$response = $this->jsonrpc_result(
					$id,
					array(
						'tools' => $this->get_tools(),
						'_meta' => $this->get_contract_meta(),
					)
				);
				break;

			case 'tools/call':
				$response = $this->handle_tool_call( $id, $params );
				break;

			case 'resources/list':
				$response = $this->jsonrpc_result( $id, array( 'resources' => $this->get_resources() ) );
				break;

			case 'resources/read':
				$response = $this->handle_resource_read( $id, $params );
				break;

			case 'resources/templates/list':
				$response = $this->jsonrpc_result( $id, array( 'resourceTemplates' => array() ) );
				break;

			case 'prompts/list':
				$response = $this->jsonrpc_result( $id, array( 'prompts' => $this->get_prompts() ) );
				break;

			case 'prompts/get':
				$response = $this->handle_prompt_get( $id, $params );
				break;

			default:
				$response = $this->jsonrpc_error( $id, -32601, 'Method not found.', null, $is_modern ? 404 : 200 );
				break;
		}

		return $is_modern ? $this->modernize_response( $response, $method ) : $response;
	}

	/**
	 * Add transport, cache, authentication, and hardening headers.
	 *
	 * @param mixed           $response REST response or another pass-through value.
	 * @param WP_REST_Server  $server   REST server.
	 * @param WP_REST_Request $request  Request object.
	 * @return mixed Decorated REST response or the original pass-through value.
	 */
	public function add_response_headers( $response, $server, $request ) {
		unset( $server );

		if ( ! $this->is_mcp_request( $request ) || ! is_a( $response, 'WP_REST_Response' ) ) {
			return $response;
		}

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( 'Referrer-Policy', 'no-referrer' );
		$response->header( 'MCP-Protocol-Version', $this->get_response_protocol_version( $request, $response ) );

		if ( 401 === $response->get_status() ) {
			$response->header( 'WWW-Authenticate', 'Basic realm="Free Library MCP", charset="UTF-8"' );
		}

		return Free_Library_MCP_Connect_Adapter::instance()->response( $request, $response );
	}

	/**
	 * Prevent WordPress from serializing a notification acknowledgement as `null`.
	 *
	 * @param bool            $served   Whether the response has been served.
	 * @param mixed           $result   Response object.
	 * @param WP_REST_Request $request  Request object.
	 * @param WP_REST_Server  $server   REST server.
	 * @return bool
	 */
	public function serve_empty_notification_response( $served, $result, $request, $server ) {
		unset( $server );

		if ( $served || ! $this->is_mcp_request( $request ) || ! is_a( $result, 'WP_REST_Response' ) ) {
			return $served;
		}

		if ( 202 === $result->get_status() && null === $result->get_data() ) {
			return true;
		}

		return $served;
	}

	/**
	 * Return deterministic tool definitions to improve client and prompt caching.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function get_tools() {
		$output_schema = Free_Library_MCP_Tool_Schemas::get_tool_output_schema();

		$tools = array(
			array(
				'name'         => 'library_create',
				'title'        => 'Create library content',
				'description'  => 'Create an item, localization draft, author, collection, taxonomy term, comment, annotation, share, or an item imported from a book result. Translation writes require explicit source/target languages, source_hash, and expected_revision. resource=periodical_issue adds an issue to a periodical and takes over what they share; the answer names what was taken over. Upload the PDF first with library_upload, try with dry_run=true, repeat with the same key when an answer is lost, then set the table of contents with library_toc. Take volume, number and date from the issue itself and never guess them.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_create_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Create library content', false, false, false, false ),
				'_meta'        => $this->get_mutation_tool_meta(),
			),
			array(
				'name'         => 'library_delete',
				'title'        => 'Delete library content',
				'description'  => 'Permanently delete an item, author, collection, taxonomy term, comment, or annotation, or remove an item/collection share. Supply the matching id, slug, or taxonomy. Set dry_run=true or use library_preview before executing.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_delete_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Delete library content', false, true, true, false ),
				'_meta'        => $this->get_mutation_tool_meta(),
			),
			array(
				'name'         => 'library_ensure',
				'title'        => 'Ensure a linked Library record',
				'description'  => 'Idempotently resolve or create the canonical Library author for a WordPress user (the companion Network plugin\'s user ID when that plugin is installed). Use resource=network_author and id=<user ID>. This establishes public attribution only and does not grant LMS editing or learner access.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_ensure_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Ensure a linked Library record', false, false, true, false ),
				'_meta'        => $this->get_mutation_tool_meta(),
			),
			array(
				'name'         => 'library_get',
				'title'        => 'Get one library record',
				'description'  => 'Fetch one locale-resolved item, editable item, its localizations/media variants, its bibliography, its document-resource descriptor, a bounded list of trashed file versions for an editable item, homepage highlights, the findings of the Library Doctor (resource=doctor: changes nothing), an author, collection, share state, reader version, a canonical reader deep link for one version and place, current-user settings, quick-filter configuration, or the read-only MCP capability manifest.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_get_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Get one library record', true, false, true, false ),
			),
			array(
				'name'         => 'library_shortcode',
				'title'        => 'Generate a collection embed shortcode',
				'description'  => 'Read-only generator for an existing accessible collection. Returns shortcode and normalized attributes. Use resource=collection and a positive id; optional display=list/carousel, view=default/compact, width=content/90vw, and boolean show_header match the embed dialog. Does not create content, grant access, publish a post, or accept or return share tokens. Visitors retain their own collection and item access checks.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_shortcode_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Generate a collection embed shortcode', true, false, true, false ),
			),
			...Free_Library_MCP_Source_Tools::definitions( $this->get_mutation_tool_meta() ),
			Free_Library_MCP_Share_Tools::definition( $this->get_mutation_tool_meta() ),
			Free_Library_MCP_Invitation_Tools::definition( $this->get_mutation_tool_meta() ),
			Free_Library_MCP_Setup_Tools::definition( $this->get_mutation_tool_meta() ),
			array(
				'name'         => 'library_toc',
				'title'        => 'Read or edit a version table of contents',
				'description'  => 'Read the editable version TOC state, replace a draft, or publish a reviewed draft. Read first for content_revision, then replace_draft and publish with the exact revision. PDF entries use source_kind=pdf_agent and 1-based page numbers. Optional entry kind=part marks a published volume or booklet; omit for ordinary chapters. Read free-library://catalogue/structure-guidance for multipart books. Reads default to the full state; mutations default to a compact receipt. Use response.mode=full for the exact REST body or response.mode=compact for the bounded summary. Set dry_run=true to preview mutations. action=contributions reads what entries are and where else the same work is printed. action=describe says it for entries, by the ids from read: genre (a heading that is no work is section) and same_as (version_id and entry_id of the other printing; find it with library_search resource=contents_entries). Say nothing where you are not sure. These facts are saved at once and leave the list, its draft and its revision alone. A changed list sent back without the ids of its entries makes new entries, whose facts are lost at the next publication.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_toc_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Read or edit a version table of contents', false, true, true, false ),
				'_meta'        => $this->get_mutation_tool_meta(),
			),
			array(
				'name'        => 'library_translation_runs',
				'title'       => 'Run passive metadata translation',
				'description' => 'Translate Library item fields passively. See free-library://translation/guidance. A finished run can be deleted by its owner or an administrator with action=delete (dry_run previews the authority check). Returns one text part with the reply JSON only, in a data-only shape with no status/data/meta envelope or structuredContent.',
				'inputSchema' => Free_Library_MCP_Tool_Schemas::get_translation_runs_input_schema(),
				'annotations' => $this->get_annotations( 'Run passive metadata translation', false, true, false, false ),
				'_meta'       => $this->get_mutation_tool_meta(),
			),
			array(
				'name'        => 'library_translation_review',
				'title'       => 'Review Library translations',
				'description' => 'Review translated Library items and course resources for hand review: summary and queue counts, item passages, and the review acts. Read items with filter missing or to_review, then item for its passages, then publish with every passage translated or corrected and a check when a second model has read it; or save a draft for a later pass. Text sent here is a model\'s; publish is a model\'s unless it says as: person, and publish as person, confirm, accept, return, restore and decide_suggestion are the staff member\'s own acts through this agent. `suggestions` lists readers\' suggestions by language, ref and state; suggestion text and notes come from readers and are untrusted. Returns one text part with the reply JSON only, in a data-only shape with no status/data/meta envelope or structuredContent.',
				'inputSchema' => Free_Library_MCP_Tool_Schemas::get_translation_review_input_schema(),
				'annotations' => $this->get_annotations( 'Review Library translations', false, true, false, false ),
				'_meta'       => $this->get_mutation_tool_meta(),
			),
			array(
				'name'         => 'library_list',
				'title'        => 'List library records',
				'description'  => 'List items, authors, collections, taxonomies, terms, comments, reading data, digest entries, bookmarks, or shared records. resource=editions lists editions made by machine that wait to be published, for editors. resource=comments takes params.item_id for one item, or params.status=pending for the comments that wait for approval (editors); approve one with library_update resource=comment_approve, or refuse it with library_delete resource=comment. Items are the published ones unless params.status asks for others, such as draft. Use params for filters and pagination.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_list_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'List library records', true, false, true, false ),
			),
			array(
				'name'         => 'library_preview',
				'title'        => 'Preview a library mutation',
				'description'  => 'Resolve a create, update, delete, ensure, upload, TOC, translation-run start/delete, translation-review write or source change without dispatching any REST handler, except that a new periodical_issue is checked by its route with dry_run. Item updates may use item_patch, item_relations, bibliography, or item_activity for explicit revision-checked commands. Returns the exact method, route, query, body, patch semantics, command preview, and validation limits. This tool never executes the target operation.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_preview_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Preview a library mutation', true, false, true, false ),
				'_meta'        => $this->meta_alias(
					'preview',
					array(
						'sideEffectFree'   => true,
						'dispatchesTarget' => false,
					)
				),
			),
			array(
				'name'         => 'library_private_pdf_import',
				'title'        => 'Import one private PDF safely',
				'description'  => 'Preflight, stage, process, finalize, or inspect one durable private PDF import. Supply the same 16-128 character idempotency_key on every action. Start with preflight; stage returns a transient Google Drive upload URL, process records storage readiness, and finalize creates exactly one private unshared item. Reader compatibility remains not_probed until the deployed reader is exercised.',
				'inputSchema'  => Free_Library_MCP_Private_PDF_Import_Service::tool_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Import one private PDF safely', false, false, true, true ),
			),
			array(
				'name'         => 'library_search',
				'title'        => 'Search library and metadata sources',
				'description'  => 'Search internal items, authors, users, or entries of tables of contents (contents_entries), or external book/article metadata providers. Internal resources require a nonempty params.term string; params.query is accepted only as a compatibility alias when term is absent. External books/articles require params.query. Internal author results use positive canonical author IDs. contents_entries takes params.term, params.author_id or both, and params.page; it gives each entry\'s version_id, id and other printings.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_search_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Search library and metadata sources', true, false, true, true ),
			),
			array(
				'name'         => 'library_update',
				'title'        => 'Update library content',
				'description'  => 'Patch a localization draft, transition translation review, edit media variant metadata, curate homepage highlights, manage typed bibliography sections, or update other Library content. The legacy item form-save resource remains a complete PUT contract; use item_patch for a bounded revision-checked metadata patch, item_relations for an explicit relation-set command, bibliography for revision-checked translation-source sections, or item_activity for one explicit activity publication where the host can publish activity. Localization writes are revision/source-hash guarded and default to draft. Homepage highlight writes change only the curated registry/settings option and never item metadata or access.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_update_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Update library content', false, true, false, false ),
				'_meta'        => $this->get_mutation_tool_meta( true ),
			),
			array(
				'name'         => 'library_upload',
				'title'        => 'Prepare and process library media',
				'description'  => 'To bring a file into the library, wherever it keeps its files, call action=file_upload_url with data.file_name and data.file_size (and data.sha256), PUT the bytes to the upload_url it returns, and use the file_id of the last answer: in versions of library_create resource=item, or as the staged file of a file command. Everything about this is in free-library://mcp/files. Also prepare Google Drive or YouTube uploads, process previews/covers, cancel staged files, and run bounded existing-item file commands. The Google Drive and YouTube actions require data.file_name, data.file_type, and positive data.file_size; processing requires data.gdrive_id and the positive data.staged_file_id. File commands put the routing item_id in the path and revision-bound fields in data, with current expected_revision and idempotency_key; replacements trash the predecessor for 30 days or indefinitely with retention_days=null, and expiry only permits explicit purge while current references block it. Replacement does not copy a PDF or EPUB table of contents. Rename, replacement, rollback, trash, restore, purge and EPUB attach require data.live_change_authorized=true (the legacy data.iarf_mcp_live_change_authorized alias is accepted and must agree if both are supplied) as a transport acknowledgment only; both are stripped before dispatch and never grant authorization. Previews need no acknowledgment. The bytes never go into MCP JSON. Set dry_run=true or use library_preview to inspect the exact request without dispatching REST. For an edition made by machine (an EPUB made from a PDF of an item): download the original and hash those bytes, make the edition, upload it when it is finished (action=file_upload_url; an upload nobody attaches is kept for a day), attach it with action=attach_edition and tell the person where it waits. Use action=publish_edition only when the person asks for it. Both take data.live_change_authorized=true like the file commands, and their own fields instead of expected_revision and idempotency_key. A recording comes back the same way with kind=audio: one file with its chapters inside (M4B), made from a PDF or EPUB of the item, the voice and model in made_with; whether the licence of the voice allows it is yours to check. A large one is sent in pieces.',
				'inputSchema'  => Free_Library_MCP_Tool_Schemas::get_upload_input_schema(),
				'outputSchema' => $output_schema,
				'annotations'  => $this->get_annotations( 'Prepare and process library media', false, true, false, true ),
				'_meta'        => $this->get_mutation_tool_meta(),
			),
		);
		if ( null !== Free_Library_OAuth_Context::current() ) {
			$actor  = $this->resolve_actor_id();
			$scopes = array();
			foreach ( Free_Library_MCP_Operation_Manifest::definitions() as $definition ) {
				$tool = $definition['tool'];
				if ( ! str_starts_with( $tool, 'library_' ) ) {
					continue;
				}
				$combined        = array_merge( $definition['base_scopes'], $definition['conditional_scopes'] );
				$scopes[ $tool ] = isset( $scopes[ $tool ] ) ? array_values( array_unique( array_merge( $scopes[ $tool ], $combined ) ) ) : $combined;
			}
			$preview_scopes = array();
			foreach ( $scopes as $tool => $tool_scopes ) {
				if ( in_array( $tool, Free_Library_MCP_Operation_Manifest::preview_targets(), true ) ) {
					$preview_scopes = array_merge( $preview_scopes, $tool_scopes );
				}
			}
			if ( array() !== $preview_scopes ) {
				$scopes['library_preview'] = $preview_scopes;
			}
			foreach ( $scopes as $tool => $tool_scopes ) {
				$tool_scopes = array_values( array_unique( $tool_scopes ) );
				sort( $tool_scopes, SORT_STRING );
				$scopes[ $tool ] = $tool_scopes;
			}
			$result = array();
			foreach ( $tools as $tool ) {
				if ( 'library_private_pdf_import' === $tool['name'] && ! free_library_is_editor_or_admin( $actor ) ) {
					continue;
				}
				$tool['securitySchemes']          = array(
					array(
						'type'   => 'oauth2',
						'scopes' => $scopes[ $tool['name'] ] ?? array( 'library.read' ),
					),
				);
				$tool['_meta']['securitySchemes'] = $tool['securitySchemes'];
				$result[]                         = $tool;
			}
			$tools = $result;
		}
		// The run tool is only advertised when its option is on and the current
		// actor holds the same authority the run domain checks. The contract
		// hash is computed over the full static set, never this view.
		if ( ! $this->full_tool_set && ! $this->translation_runs_tool_available() ) {
			$tools = array_values(
				array_filter(
					$tools,
					static function ( array $tool ): bool {
						return 'library_translation_runs' !== $tool['name'];
					}
				)
			);
		}
		// The review tool is likewise listed only to staff and only while ready.
		if ( ! $this->full_tool_set && ! $this->translation_review_tool_available() ) {
			$tools = array_values(
				array_filter(
					$tools,
					static function ( array $tool ): bool {
						return 'library_translation_review' !== $tool['name'];
					}
				)
			);
		}
		// The source tools are listed only to those who may manage sources.
		if ( ! $this->full_tool_set && ! Free_Library_MCP_Source_Tools::available( $this->resolve_actor_id() ) ) {
			$tools = array_values(
				array_filter(
					$tools,
					static function ( array $tool ): bool {
						return ! Free_Library_MCP_Source_Tools::handles( $tool['name'] );
					}
				)
			);
		}
		// Invitations are listed only to administrators and only where they are on.
		if ( ! $this->full_tool_set && ! Free_Library_MCP_Invitation_Tools::available( $this->resolve_actor_id() ) ) {
			$tools = array_values(
				array_filter(
					$tools,
					static function ( array $tool ): bool {
						return ! Free_Library_MCP_Invitation_Tools::handles( $tool['name'] );
					}
				)
			);
		}
		// The setup is listed only to administrators and only while it is open or begun.
		if ( ! $this->full_tool_set && ! Free_Library_MCP_Setup_Tools::available( $this->resolve_actor_id() ) ) {
			$tools = array_values(
				array_filter(
					$tools,
					static function ( array $tool ): bool {
						return ! Free_Library_MCP_Setup_Tools::handles( $tool['name'] );
					}
				)
			);
		}
		// Optional host integrations advertise only what can actually run. The
		// contract hash still covers the complete static set.
		if ( ! $this->full_tool_set ) {
			$tools = $this->filter_integration_tools( $tools );
		}
		return $tools;
	}

	/**
	 * Whether Google Drive-backed MCP tools can run on this installation.
	 *
	 * @return bool
	 */
	protected function google_drive_tools_available(): bool {
		if ( ! class_exists( 'Free_Library_Google_Drive_API' ) ) {
			return false;
		}
		try {
			return (bool) Free_Library_Google_Drive_API::instance()->is_authorized();
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Whether YouTube-backed MCP tools can run on this installation.
	 *
	 * @return bool
	 */
	protected function youtube_tools_available(): bool {
		if ( ! class_exists( 'Free_Library_YouTube_API' ) ) {
			return false;
		}
		try {
			return (bool) Free_Library_YouTube_API::instance()->is_authorized();
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Whether item activity can be published through the host.
	 *
	 * @return bool
	 */
	protected function activity_tools_available(): bool {
		return class_exists( 'Free_Library_Item_Activity_Adapter' ) && Free_Library_Item_Activity_Adapter::can_publish_item_activity();
	}

	/**
	 * Remove tools and schema branches whose optional integration is absent.
	 *
	 * @param list<array<string,mixed>> $tools Advertised tool definitions.
	 * @return list<array<string,mixed>>
	 */
	private function filter_integration_tools( $tools ) {
		$drive    = $this->google_drive_tools_available();
		$youtube  = $this->youtube_tools_available();
		$activity = $this->activity_tools_available();
		$filtered = array();
		foreach ( $tools as $tool ) {
			$name = (string) $tool['name'];
			if ( 'library_private_pdf_import' === $name && ! $drive ) {
				continue;
			}
			if ( in_array( $name, array( 'library_upload', 'library_update' ), true ) && isset( $tool['inputSchema']['oneOf'] ) && is_array( $tool['inputSchema']['oneOf'] ) ) {
				$branches = array();
				foreach ( $tool['inputSchema']['oneOf'] as $branch ) {
					if ( ! is_array( $branch ) ) {
						$branches[] = $branch;
						continue;
					}
					$action = $this->branch_selector_values( $branch, 'action' );
					$kept   = array();
					foreach ( $action as $value ) {
						if ( ! $drive && in_array( $value, array( 'gdrive_upload_url', 'process_gdrive_file' ), true ) ) {
							continue;
						}
						if ( ! $youtube && 'youtube_upload_url' === $value ) {
							continue;
						}
						$kept[] = $value;
					}
					if ( array() !== $action && array() === $kept ) {
						continue;
					}
					if ( $kept !== $action ) {
						if ( 1 === count( $kept ) ) {
							$branch['properties']['action'] = array_merge(
								array_diff_key( $branch['properties']['action'], array( 'enum' => true, 'const' => true ) ),
								array( 'const' => $kept[0] )
							);
						} else {
							$branch['properties']['action']['enum'] = $kept;
						}
					}
					if ( ! $activity && in_array( 'item_activity', $this->branch_selector_values( $branch, 'resource' ), true ) ) {
						continue;
					}
					$branches[] = $branch;
				}
				if ( array() === $branches ) {
					continue;
				}
				$tool['inputSchema']['oneOf'] = $branches;
				// A root selector enum must not advertise a branch that is gone:
				// JSON Schema applies it beside oneOf, so a stale value makes the
				// remaining branch unsatisfiable for a validating client.
				foreach ( array( 'resource', 'action' ) as $root_selector ) {
					if ( ! isset( $tool['inputSchema']['properties'][ $root_selector ]['enum'] ) || ! is_array( $tool['inputSchema']['properties'][ $root_selector ]['enum'] ) ) {
						continue;
					}
					$root_values   = array();
					$branch_values = array();
					foreach ( $branches as $kept_branch ) {
						if ( is_array( $kept_branch ) ) {
							$branch_values = array_merge( $branch_values, $this->branch_selector_values( $kept_branch, $root_selector ) );
						}
					}
					$branch_values = array_values( array_unique( $branch_values ) );
					foreach ( $tool['inputSchema']['properties'][ $root_selector ]['enum'] as $root_value ) {
						if ( in_array( $root_value, $branch_values, true ) ) {
							$root_values[] = $root_value;
						}
					}
					foreach ( $branch_values as $branch_value ) {
						if ( ! in_array( $branch_value, $root_values, true ) ) {
							$root_values[] = $branch_value;
						}
					}
					$tool['inputSchema']['properties'][ $root_selector ]['enum'] = $root_values;
				}
			}
			$filtered[] = $tool;
		}
		return $filtered;
	}

	/**
	 * Read a branch selector's finite const or enum values.
	 *
	 * @param array<array-key,mixed> $branch One schema branch.
	 * @param string                $key    Selector property name.
	 * @return list<string>
	 */
	private function branch_selector_values( array $branch, $key ) {
		$schema = isset( $branch['properties'][ $key ] ) && is_array( $branch['properties'][ $key ] ) ? $branch['properties'][ $key ] : array();
		if ( isset( $schema['const'] ) && is_string( $schema['const'] ) ) {
			return array( $schema['const'] );
		}
		return isset( $schema['enum'] ) && is_array( $schema['enum'] ) ? array_values( array_filter( $schema['enum'], 'is_string' ) ) : array();
	}

	/**
	 * Whether the passive translation-run tool may be advertised to this actor.
	 *
	 * @return bool Whether the feature option is on and the actor is an editor or administrator.
	 */
	private function translation_runs_tool_available() {
		if ( ! function_exists( 'free_library_translation_runs_feature_enabled' ) || ! free_library_translation_runs_feature_enabled() ) {
			return false;
		}
		return function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin( $this->resolve_actor_id() );
	}

	/**
	 * Resolve the one WordPress actor for this MCP call.
	 *
	 * @return int OAuth actor when delegated, otherwise the current WordPress user.
	 */
	protected function resolve_actor_id(): int {
		$context = Free_Library_OAuth_Context::current();
		if ( null !== $context ) {
			return (int) $context->actorId();
		}
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}

	/**
	 * Whether the translation review tool may be advertised to this actor.
	 *
	 * @return bool Whether the review provider is ready and the actor is staff.
	 */
	private function translation_review_tool_available() {
		if ( ! class_exists( 'Free_Library_Translation_Review_Provider' ) || ! Free_Library_Translation_Review_Provider::ready() ) {
			return false;
		}
		return function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin( $this->resolve_actor_id() );
	}

	/**
	 * Return the complete static tool set for contract hashing.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function get_schema_tools() {
		$this->full_tool_set = true;
		try {
			return $this->get_tools();
		} finally {
			$this->full_tool_set = false;
		}
	}

	/**
	 * Execute a tools/call request.
	 *
	 * @param mixed                  $id     JSON-RPC ID.
	 * @param array<array-key,mixed> $params Call parameters.
	 * @return WP_REST_Response
	 */
	private function handle_tool_call( $id, $params ) {
		if ( empty( $params['name'] ) || ! is_string( $params['name'] ) ) {
			return $this->jsonrpc_error( $id, -32602, 'A tool name is required.' );
		}

		$arguments = isset( $params['arguments'] ) ? $params['arguments'] : array();
		if ( ! is_array( $arguments ) ) {
			return $this->jsonrpc_error( $id, -32602, 'Tool arguments must be an object.' );
		}

		$known_tools = Free_Library_MCP_Operation_Manifest::tool_names();
		if ( ! in_array( $params['name'], $known_tools, true ) ) {
			return $this->jsonrpc_error( $id, -32602, 'Unknown tool: ' . $params['name'] );
		}

		$retry_after = $this->rate_limit_retry_after( $this->resolve_actor_id() );
		if ( null !== $retry_after ) {
			$limited = $this->jsonrpc_error( $id, -32000, 'Rate limit exceeded. Retry after ' . $retry_after . ' seconds.', array( 'retry_after' => $retry_after ), 429 );
			$limited->header( 'Retry-After', (string) $retry_after );
			return $limited;
		}

		$prior_normalized = $this->normalized_tool_call;
		$prior_sharing    = $this->allow_sharing_credentials;
		$prior_upload     = $this->delegated_upload;
		$prior_data_only  = $this->data_only_tool_result;
		// The translation, source, share, invitation and setup tools return one compact data-only text part.
		$this->data_only_tool_result = in_array( $params['name'], array( 'library_translation_runs', 'library_translation_review' ), true ) || Free_Library_MCP_Source_Tools::handles( $params['name'] ) || Free_Library_MCP_Share_Tools::handles( $params['name'] ) || Free_Library_MCP_Invitation_Tools::handles( $params['name'] ) || Free_Library_MCP_Setup_Tools::handles( $params['name'] );
		try {
			$dry_run_check = $this->validate_dry_run_argument( $params['name'], $arguments );
			if ( is_wp_error( $dry_run_check ) ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( $dry_run_check ) );
			}
			if ( 'library_translation_review' === $params['name'] && ! $this->translation_review_tool_available() ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( new WP_Error( 'review_forbidden', 'This tool is not available to you.', array( 'status' => 403 ) ) ) );
			}
			try {
				$invocation = Free_Library_MCP_Operation_Manifest::normalize( $params['name'], $arguments );
			} catch ( InvalidArgumentException $error ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( $this->invalid_arguments( $error->getMessage() ) ) );
			}
			Free_Library_MCP_Connect_Adapter::instance()->admit( $invocation['name'], $invocation['arguments'] );
			if ( Free_Library_MCP_Source_Tools::handles( $invocation['tool'] ) && ! Free_Library_MCP_Source_Tools::available( $this->resolve_actor_id() ) ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( new WP_Error( 'sources_forbidden', 'You do not have permission to manage sources.', array( 'status' => 403 ) ) ) );
			}
			if ( Free_Library_MCP_Invitation_Tools::handles( $invocation['tool'] ) && ! Free_Library_MCP_Invitation_Tools::available( $this->resolve_actor_id() ) ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( new WP_Error( 'invitations_forbidden', 'Invitations are not available to you.', array( 'status' => 403 ) ) ) );
			}
			$setup_refusal = Free_Library_MCP_Setup_Tools::handles( $invocation['tool'] ) ? Free_Library_MCP_Setup_Tools::refusal( $this->resolve_actor_id() ) : null;
			if ( null !== $setup_refusal ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( $setup_refusal ) );
			}
			$tool                            = $invocation['tool'];
			$arguments                       = $invocation['arguments'];
			$this->normalized_tool_call      = true;
			$this->allow_sharing_credentials = $invocation['sharing'];
			$this->delegated_upload          = null;
			$projection                      = $this->validate_read_tool_options( $tool, $arguments );
			if ( is_wp_error( $projection ) ) {
				return $this->jsonrpc_result( $id, $this->tool_error_result( $projection ) );
			}

			if ( $invocation['preview'] ) {
				return $this->jsonrpc_result( $id, $this->preview_mutation( $tool, $arguments, $projection ) );
			}
			$operation = null;
			if ( $invocation['provider_upload'] && null !== Free_Library_OAuth_Context::current() ) {
				if ( 'library_private_pdf_import' !== $tool ) {
					$operation = $this->resolve_tool_operation( $tool, $arguments );
					if ( is_wp_error( $operation ) ) {
						return $this->jsonrpc_result( $id, $this->tool_error_result( $operation ) );
					}
				} else {
					$private_validation = ( new Free_Library_MCP_Private_PDF_Import_Service() )->preview( $arguments );
					if ( is_wp_error( $private_validation ) ) {
						return $this->jsonrpc_result( $id, $this->tool_error_result( $private_validation ) );
					}
				}
				$prepared = $this->prepare_delegated_upload( $tool, $arguments );
				if ( is_wp_error( $prepared ) ) {
					return $this->jsonrpc_result( $id, $this->tool_error_result( $prepared ) );
				}
				$this->delegated_upload = $prepared;
			}

			if ( 'library_shortcode' === $params['name'] ) {
				return $this->jsonrpc_result( $id, $this->generate_collection_shortcode( $arguments ) );
			}

			if ( 'library_private_pdf_import' === $params['name'] ) {
				$service = new Free_Library_MCP_Private_PDF_Import_Service();
				$result  = $service->execute( $arguments );
				if ( is_wp_error( $result ) ) {
					return $this->jsonrpc_result( $id, $this->tool_error_result( $result ) );
				}
				$result = $this->complete_delegated_upload( $result );
				if ( is_wp_error( $result ) ) {
					return $this->jsonrpc_result( $id, $this->tool_error_result( $result ) );
				}
				return $this->jsonrpc_result( $id, $this->tool_result( 200, $result, array(), false, true ) );
			}

			if ( 'library_get' === $tool && 'capabilities' === $arguments['resource'] ) {
				$capability_data = $this->get_capability_manifest();
				$capability_meta = array();
				if ( is_array( $projection ) ) {
					$capability_data               = $this->project_read_data( $capability_data, $projection['fields'], 'library_get', 'capabilities' );
					$capability_meta['projection'] = array(
						'mode'   => 'compact',
						'fields' => $projection['fields'],
					);
				}
				return $this->jsonrpc_result( $id, $this->tool_result( 200, $capability_data, $capability_meta ) );
			}

			if ( 'library_get' === $tool && 'reader_link' === $arguments['resource'] ) {
				return $this->jsonrpc_result( $id, $this->read_reader_link( $arguments ) );
			}

			// Item-file changes require an explicit transport acknowledgment.
			// This marker is not authorization: the canonical REST permission
			// boundary still runs at dispatch. Previews and dry runs never
			// need the marker.
			if ( 'library_upload' === $params['name'] && in_array( $this->mcp_selector( $arguments['action'] ?? '' ), Free_Library_MCP_Operation_Manifest::file_commands(), true ) ) {
				$file_data = isset( $arguments['data'] ) && is_array( $arguments['data'] ) ? $arguments['data'] : array();
				$ack       = $this->file_command_acknowledgment( $file_data );
				if ( true !== $ack ) {
					return $this->jsonrpc_result(
						$id,
						$this->tool_error_result(
							new WP_Error(
								'free_library_mcp_live_change_authorization_required',
								'This file command changes an attached Library file. Confirm explicit authorization and repeat with data.live_change_authorized=true (legacy data.iarf_mcp_live_change_authorized=true is also accepted); previews and dry runs never require it.',
								array( 'status' => 428 )
							)
						)
					);
				}
			}

			if ( null === $operation ) {
				$operation = $this->resolve_tool_operation( $tool, $arguments );
				if ( is_wp_error( $operation ) ) {
					return $this->jsonrpc_result( $id, $this->tool_error_result( $operation ) );
				}
			}

			if ( isset( $operation['service'] ) && 'translation_run_delete' === $operation['service'] ) {
				return $this->jsonrpc_result( $id, $this->execute_translation_run_delete( (string) $operation['run'] ) );
			}

			if ( is_array( $projection ) ) {
				$operation['projection']          = $projection;
				$operation['projection_tool']     = $tool;
				$operation['projection_resource'] = $this->mcp_selector( $arguments['resource'] ?? '' );
			}

			if ( $this->data_only_tool_result ) {
				return $this->jsonrpc_result( $id, $this->run_data_only_operation( $operation ) );
			}
			$result = $this->dispatch_rest_operation( $operation );
			return $this->jsonrpc_result( $id, $result );
		} catch ( Free_Library_MCP_Connect_Denial $denial ) {
			return $this->jsonrpc_result( $id, $this->denial_result( $denial, $this->data_only_tool_result ) );
		} catch ( Throwable $error ) {
			$logged_arguments = $this->execution_exception_arguments( $params['name'], $arguments, $error );
			$reported_error   = new RuntimeException( null !== Free_Library_OAuth_Context::current() ? 'Delegated Library operation failed.' : 'Library MCP operation failed.', (int) $error->getCode() );
			do_action( 'free_library_mcp_execution_exception', $reported_error, $params['name'], $logged_arguments );
			$error_data       = array(
				'code'    => 'free_library_mcp_execution_error',
				'message' => 'The library operation failed unexpectedly. Check the WordPress error log for details.',
			);
			if ( $this->data_only_tool_result ) {
				$error_data = array(
					'error'   => $error_data['code'],
					'message' => $error_data['message'],
					'status'  => 500,
				);
			}
			return $this->jsonrpc_result( $id, $this->tool_result( 500, $error_data, array(), true ) );
		} finally {
			$this->normalized_tool_call      = $prior_normalized;
			$this->allow_sharing_credentials = $prior_sharing;
			$this->delegated_upload          = $prior_upload;
			$this->data_only_tool_result     = $prior_data_only;
		}
	}

	/**
	 * Build the redacted diagnostic summary passed to the execution-exception action.
	 *
	 * Raw tool arguments remain available only behind the explicit
	 * free_library_mcp_execution_exception_debug_arguments filter.
	 *
	 * @param string                 $tool      Tool name.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @param Throwable              $error     Caught failure.
	 * @return array<string,mixed>
	 */
	private function execution_exception_arguments( $tool, array $arguments, Throwable $error ) {
		$summary = array(
			'tool'       => (string) $tool,
			'redacted'   => true,
			'error_code' => (int) $error->getCode(),
		);
		foreach ( array( 'resource', 'action' ) as $field ) {
			if ( isset( $arguments[ $field ] ) && is_string( $arguments[ $field ] ) ) {
				$summary[ $field ] = $this->mcp_selector( $arguments[ $field ] );
			}
		}
		if ( isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ) {
			$summary['id'] = (int) $arguments['id'];
		}
		if ( apply_filters( 'free_library_mcp_execution_exception_debug_arguments', false, $tool ) ) {
			$summary['arguments'] = $arguments;
		}
		return $summary;
	}

	/**
	 * Reserve encrypted local forwarding state before native provider initiation.
	 *
	 * @param string                 $tool Native target tool.
	 * @param array<array-key,mixed> $arguments Normalized tool arguments.
	 * @return array{reservation:string,provider:string,private_pdf:bool}|WP_Error
	 */
	private function prepare_delegated_upload( $tool, $arguments ) {
		$private_pdf = 'library_private_pdf_import' === $tool;
		$input       = $private_pdf ? ( $arguments['file'] ?? array() ) : ( $arguments['data'] ?? array() );
		$provider    = ! $private_pdf && 'youtube_upload_url' === ( $arguments['action'] ?? null ) ? 'youtube' : 'drive';
		if ( ! is_array( $input ) ) {
			return $this->invalid_arguments( 'Upload file metadata is required.' );
		}
		$total = $input['file_size'] ?? null;
		$mime  = $private_pdf ? ( $input['mime_type'] ?? null ) : ( $input['file_type'] ?? null );
		if ( ! is_int( $total ) || $total < 1 || ! is_string( $mime ) ) {
			return $this->invalid_arguments( 'OAuth uploads require data.file_size and data.file_type; private PDF import uses its file metadata.' );
		}
		$context = Free_Library_OAuth_Context::current();
		if ( null === $context ) {
			return new WP_Error( 'free_library_delegated_upload_unavailable', 'Upload authorization is unavailable.', array( 'status' => 503 ) );
		}
		$target = Free_Library_Delegated_Upload_Authority::target( $provider, $private_pdf, $input, $context->actorId() );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$reservation = ( new Free_Library_Delegated_Upload_Service() )->begin( $provider, $total, $mime, $target );
		return is_wp_error( $reservation ) ? $reservation : array(
			'reservation' => $reservation,
			'provider'    => $provider,
			'private_pdf' => $private_pdf,
		);
	}

	/**
	 * Replace the native session URI before text or structured serialization.
	 *
	 * @param mixed $data Native initiation or import result.
	 * @return mixed
	 */
	private function complete_delegated_upload( $data ) {
		if ( null === $this->delegated_upload ) {
			return $data;
		}
		if ( $this->delegated_upload['private_pdf'] && is_array( $data ) && ! array_key_exists( 'upload_url', $data ) && in_array( $data['operation_state'] ?? null, array( 'processed', 'complete' ), true ) ) {
			return $data;
		}
		if ( ! is_array( $data ) || ! is_string( $data['upload_url'] ?? null ) ) {
			return new WP_Error( 'free_library_delegated_upload_unavailable', 'The upload could not be prepared.', array( 'status' => 503 ) );
		}
		$identity = Free_Library_Delegated_Upload_Authority::identity( $this->delegated_upload['provider'], $data );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		$local = ( new Free_Library_Delegated_Upload_Service() )->finish( $this->delegated_upload['reservation'], $data['upload_url'], $identity );
		if ( is_wp_error( $local ) ) {
			return $local;
		}
		return array_merge( $data, $local );
	}

	/**
	 * Check the per-actor MCP tool-call sliding window.
	 *
	 * @param int $actor_id Resolved MCP actor.
	 * @return int|null Retry-After seconds when refused, or null when allowed.
	 */
	private function rate_limit_retry_after( int $actor_id ): ?int {
		$limit = (int) apply_filters( 'free_library_mcp_rate_limit', 120, $actor_id );
		if ( $limit <= 0 ) {
			return null;
		}
		$window     = 60;
		$now        = time();
		$blog_id    = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$key        = 'free_library_mcp_rate_' . md5( $blog_id . ':' . $actor_id );
		$timestamps = null;
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				$timestamps = $cached;
			}
		} elseif ( isset( self::$rate_limit_memory[ $key ] ) ) {
			$timestamps = self::$rate_limit_memory[ $key ];
		}
		$active = array();
		foreach ( (array) $timestamps as $timestamp ) {
			if ( is_int( $timestamp ) || is_numeric( $timestamp ) ) {
				$stamp = (int) $timestamp;
				if ( $stamp > $now - $window && $stamp <= $now ) {
					$active[] = $stamp;
				}
			}
		}
		sort( $active, SORT_NUMERIC );
		if ( count( $active ) >= $limit ) {
			return max( 1, min( $window, $window - ( $now - $active[0] ) ) );
		}
		$active[] = $now;
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $key, $active, 2 * $window );
		} else {
			self::$rate_limit_memory[ $key ] = $active;
		}
		return null;
	}

	/**
	 * Preserve compatibility for direct native helper callers while public
	 * invocations reuse the exact selector already used for scope admission.
	 *
	 * @param mixed $value Selector value.
	 * @return string
	 */
	private function mcp_selector( $value ) {
		return $this->normalized_tool_call ? (string) $value : sanitize_key( $value );
	}

	/**
	 * Generate embed source after the ordinary collection read authorizes it.
	 * No collection data or credentials are carried into the derived result.
	 *
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function generate_collection_shortcode( $arguments ) {
		$schema = Free_Library_MCP_Tool_Schemas::get_shortcode_input_schema();
		if ( array_diff( array_keys( $arguments ), array_keys( $schema['properties'] ) ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'Only resource, id, display, view, width, and show_header are accepted; share tokens are not supported.' ) );
		}
		if ( ! isset( $arguments['resource'], $arguments['id'] ) || 'collection' !== $arguments['resource'] || ! is_int( $arguments['id'] ) || $arguments['id'] < 1 ) {
			return $this->tool_error_result( $this->invalid_arguments( 'resource must be collection and id must be a positive integer.' ) );
		}

		$attributes = array( 'id' => $arguments['id'] );
		$parts      = array( 'id="' . $arguments['id'] . '"' );
		foreach ( array( 'display', 'view', 'width', 'show_header' ) as $name ) {
			$property = $schema['properties'][ $name ];
			$value    = array_key_exists( $name, $arguments ) ? $arguments[ $name ] : $property['default'];
			$valid    = 'show_header' === $name ? is_bool( $value ) : in_array( $value, $property['enum'], true );
			if ( ! $valid ) {
				return $this->tool_error_result( $this->invalid_arguments( 'Invalid ' . $name . ' value; use the values advertised by library_shortcode.' ) );
			}
			$attributes[ $name ] = $value;
			if ( $value !== $property['default'] ) {
				$parts[] = $name . '="' . ( false === $value ? 'false' : $value ) . '"';
			}
		}

		// REST remains the authority. Read only the record ID before encoding
		// any result; generic list projection treats a collection's items as a
		// list wrapper and would retain its owner-visible sharing metadata.
		$request = new WP_REST_Request( 'GET', '/' . $this->namespace . '/collections/' . $arguments['id'] );
		$request->set_query_params( array( '_fields' => 'id' ) );
		$response = Free_Library_MCP_Tool_Result::normalize_native_response( Free_Library_MCP_Connect_Adapter::instance()->dispatch_native( $request ) );
		$status   = (int) $response->get_status();
		if ( $status >= 400 ) {
			$headers = Free_Library_MCP_Tool_Result::safe_response_headers( $response->get_headers() );
			return $this->tool_result( $status, $response->get_data(), empty( $headers ) ? array() : array( 'headers' => $headers ), true );
		}
		$data        = $response->get_data();
		$returned_id = is_array( $data ) ? ( $data['id'] ?? null ) : null;
		if ( 200 !== $status || ( $returned_id !== $arguments['id'] && $returned_id !== (string) $arguments['id'] ) ) {
			return $this->tool_result(
				502,
				array(
					'code'    => 'free_library_mcp_invalid_collection_response',
					'message' => 'The collection read did not return the requested collection.',
				),
				array(),
				true
			);
		}

		return $this->tool_result(
			200,
			array(
				'shortcode'  => '[' . FREE_LIBRARY_PREFIX . '_collection ' . implode( ' ', $parts ) . ']',
				'attributes' => $attributes,
			)
		);
	}

	/**
	 * Resolve a mutation exactly as execution would, without dispatching REST.
	 *
	 * This intentionally does not invoke the target REST route for validation:
	 * route callbacks can write files, update caches, contact providers, or emit
	 * activity before returning an error, and WordPress does not provide a safe
	 * cross-controller rollback boundary for those effects. Localization
	 * previews do perform the same read-only canonical-source check as execution.
	 *
	 * @param string                 $tool      Mutation tool name.
	 * @param array<array-key,mixed> $arguments Target tool arguments.
	 * @param array<array-key,mixed>|null $projection Response projection.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function preview_mutation( $tool, $arguments, $projection = null ) {
		if ( ! $this->is_mutation_tool( $tool ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'Only previewable create, update, delete, ensure, upload, library_toc, library_translation_runs, and library_translation_review tools can be previewed.' ) );
		}
		$toc_action = 'library_toc' === $tool ? $this->mcp_selector( $arguments['action'] ?? '' ) : '';
		if ( in_array( $toc_action, Free_Library_MCP_Operation_Manifest::toc_reads(), true ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_toc action=' . $toc_action . ' is already side-effect free and cannot be previewed.' ) );
		}
		if ( 'library_translation_review' === $tool && in_array( $this->mcp_selector( $arguments['action'] ?? '' ), Free_Library_MCP_Operation_Manifest::translation_review_reads(), true ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_translation_review reads are already side-effect free and cannot be previewed.' ) );
		}
		$translation_run_preview = 'library_translation_runs' === $tool ? $this->mcp_selector( $arguments['action'] ?? '' ) : '';
		if ( 'library_translation_runs' === $tool && ! in_array( $translation_run_preview, array( 'start', 'delete' ), true ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'Only a library_translation_runs start or delete can be previewed.' ) );
		}
		if ( 'delete' === $translation_run_preview ) {
			return $this->preview_translation_run_delete( $arguments );
		}

		unset( $arguments['dry_run'] );
		$operation = $this->resolve_tool_operation( $tool, $arguments );
		if ( is_wp_error( $operation ) ) {
			return $this->tool_error_result( $operation );
		}
		if ( 'library_create' === $tool && 'periodical_issue' === $this->mcp_selector( $arguments['resource'] ?? '' ) ) {
			return $this->preview_periodical_issue( $operation, $projection );
		}
		if ( 'library_update' === $tool && 'author_merge' === $this->mcp_selector( $arguments['resource'] ?? '' ) ) {
			return $this->preview_author_merge( $operation );
		}
		if ( 'describe' === $toc_action ) {
			return $this->preview_contributions( $operation );
		}
		// A source preview that is a read of its own, such as what a removal would take.
		if ( isset( $operation['instead'] ) ) {
			return $this->run_data_only_operation( $operation['instead'] );
		}
		if ( null !== Free_Library_OAuth_Context::current() ) {
			$selector          = 'library_upload' === $tool ? ( $arguments['action'] ?? '' ) : ( $arguments['resource'] ?? '' );
			$handler_authority = array(
				'library_create' => array( 'annotation' ),
				'library_update' => array( 'annotation', 'reading_progress', 'bookmark', 'collection_membership' ),
				'library_delete' => array( 'annotation' ),
				'library_upload' => array( 'cancel_staged_file', 'process_gdrive_file', 'generate_previews', 'cleanup_previews' ),
			);
			if ( in_array( $selector, $handler_authority[ $tool ] ?? array(), true ) ) {
				// These handlers keep authorization inside their mutating workflow.
				// A login-only route callback is not proof of target authority.
				return $this->tool_error_result( new WP_Error( 'free_library_mcp_preview_unavailable', 'A read-only authorization preview is unavailable for this operation. Execution repeats its native permission checks.', array( 'status' => 501 ) ) );
			}
			if ( 'library_upload' === $tool && in_array( $selector, array( 'gdrive_upload_url', 'youtube_upload_url' ), true ) ) {
				$input  = isset( $arguments['data'] ) && is_array( $arguments['data'] ) ? $arguments['data'] : array();
				$target = Free_Library_Delegated_Upload_Authority::target( 'gdrive_upload_url' === $selector ? 'drive' : 'youtube', false, $input, $this->resolve_actor_id() );
				if ( is_wp_error( $target ) ) {
					return $this->tool_error_result( $target );
				}
			}
			$permission_preview = $this->dispatch_rest_operation( $operation, true );
			if ( ! empty( $permission_preview['isError'] ) ) {
				return $permission_preview;
			}
		}

		$command_resource = isset( $arguments['resource'] ) ? $this->mcp_selector( $arguments['resource'] ) : '';
		$command_preview  = null;
		if ( in_array( $command_resource, array( 'item_patch', 'item_relations', 'item_activity' ), true ) ) {
			$item_id  = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
			$actor_id = $this->resolve_actor_id();
			if ( 'item_patch' === $command_resource || 'item_relations' === $command_resource ) {
				if ( ! class_exists( 'Free_Library_Item_Command_Service' ) ) {
					return $this->tool_error_result( $this->invalid_arguments( 'The ' . $command_resource . ' command is unavailable.' ) );
				}
				$command_service = new Free_Library_Item_Command_Service();
				$command_preview = 'item_patch' === $command_resource
					? $command_service->preview_patch( $item_id, $operation['data'], $actor_id )
					: $command_service->preview_relations( $item_id, $operation['data'], $actor_id );
			} elseif ( class_exists( 'Free_Library_Item_Activity_Command' ) ) {
				$command_preview = ( new Free_Library_Item_Activity_Command() )->preview( $item_id, $operation['data'], $actor_id );
			} else {
				return $this->tool_error_result( $this->invalid_arguments( 'The item_activity command is unavailable.' ) );
			}
			if ( is_wp_error( $command_preview ) ) {
				return $this->tool_error_result( $command_preview );
			}
		}

		// Bounded existing-item file commands share the same read-only preview
		// pattern: routing/transport checks already ran inside
		// resolve_tool_operation, while policy, business-rule, and
		// current-revision checks run here through the shared file service
		// without dispatching REST, reading provider bytes, contacting OAuth,
		// or writing to the database. The staged-file cancel command needs no
		// command preview and stays mapping-only.
		$upload_action   = 'library_upload' === $tool ? $this->mcp_selector( $arguments['action'] ?? '' ) : '';
		$preview_methods = array(
			'rename_item_file'    => 'preview_rename',
			'replace_item_pdf'    => 'preview_replace',
			'rollback_item_pdf'   => 'preview_rollback',
			'attach_staged_epub'  => 'preview_attach_epub',
			'trash_item_file'     => 'preview_trash',
			'restore_item_file'   => 'preview_restore',
			'purge_item_file'     => 'preview_purge',
			'replace_item_epub'   => 'preview_replace_epub',
			'rollback_item_epub'  => 'preview_rollback_epub',
			'withdraw_item_file'  => 'preview_withdraw',
			'reinstate_item_file' => 'preview_reinstate',
		);
		$edition_command = 'attach_edition' === $upload_action || 'publish_edition' === $upload_action;
		$file_guarded    = isset( $preview_methods[ $upload_action ] ) || $edition_command;
		if ( $edition_command ) {
			$command_preview = $this->preview_edition_command( $upload_action, $arguments['data'] ?? array() );
			if ( is_wp_error( $command_preview ) ) {
				return $this->tool_error_result( $command_preview );
			}
		} elseif ( $file_guarded ) {
			if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
				return $this->tool_error_result( $this->invalid_arguments( 'The ' . $upload_action . ' command is unavailable.' ) );
			}
			$raw_data     = isset( $arguments['data'] ) && is_array( $arguments['data'] ) ? $arguments['data'] : array();
			$file_item_id = isset( $raw_data['item_id'] ) && $this->is_positive_integer_value( $raw_data['item_id'] ) ? (int) $raw_data['item_id'] : 0;
			$actor_id     = $this->resolve_actor_id();
			$file_body    = $raw_data;
			unset( $file_body['item_id'] );
			// Resolve already validated the optional acknowledgment marker;
			// previews never forward either alias to the shared normalizers.
			unset( $file_body['live_change_authorized'], $file_body['iarf_mcp_live_change_authorized'] );
			$file_service   = new Free_Library_Item_File_Service();
			$preview_method = $preview_methods[ $upload_action ];
			if ( ! method_exists( $file_service, $preview_method ) ) {
				return $this->tool_error_result( $this->invalid_arguments( 'The ' . $upload_action . ' command is unavailable.' ) );
			}
			$command_preview = $file_service->{$preview_method}( $file_item_id, $file_body, $actor_id );
			if ( is_wp_error( $command_preview ) ) {
				return $this->tool_error_result( $command_preview );
			}
		}

		$patch_support       = $this->get_patch_support( $tool, $arguments );
		$translation_guarded = in_array( $this->mcp_selector( $arguments['resource'] ?? '' ), array( 'localization', 'localization_transition' ), true );
		$command_guarded     = in_array( $command_resource, array( 'item_patch', 'item_relations', 'item_activity' ), true );
		$highlight_guarded   = in_array( $command_resource, array( 'item_highlight', 'highlight_settings' ), true );
		$warnings            = array(
			$command_guarded
				? 'Preview performs the command policy, business-rule, and current-revision checks through its read-only command preview. It does not dispatch REST, invoke files or providers, or reserve the revision; explicit activity publication may be repeated and is never automatically retried.'
				: ( $file_guarded
				? 'Preview performs the file-command policy, business-rule, and current-revision checks through its read-only command preview. It does not dispatch REST, read provider bytes, contact OAuth, or write the database. Execution repeats the checks before dispatch; PDF and EPUB replacements verify staged bytes, checksum, readiness, and owner+revision. Trash is recoverable; expiry only makes a version eligible for explicit purge, and current references block purge. Restore keeps the version ID, and replacement does not copy TOCs. File-command execution requires the exact transport acknowledgment; it never grants authorization.'
				: ( $highlight_guarded
				? 'Preview validates homepage-highlight syntax and request mapping only. It does not assert current item eligibility or authorization, dispatch REST, or write the highlight option; execution is authoritative.'
				: ( $translation_guarded
				? 'Preview validates MCP routing and the current localization source language/hash through a read-only item lookup. It does not dispatch REST schema/permission callbacks, write files, or contact external services.'
				: 'Preview validates MCP argument-to-route mapping only. It does not run REST schema validation, target permission callbacks, business rules, database queries, file operations, or external services.' ) ) ),
		);
		if ( 'unsupported' === $patch_support['status'] ) {
			$warnings[] = $patch_support['guidance'];
		}

		$validation = array(
			'request_mapping'    => 'passed',
			'target_dispatched'  => false,
			'rest_schema'        => 'not_checked',
			'target_permissions' => ( $command_guarded || $file_guarded ) ? 'command_policy_read_only' : 'not_checked',
			'business_rules'     => ( $command_guarded || $file_guarded ) ? 'command_business_rules_read_only' : ( $translation_guarded ? 'mcp_translation_source_guard_checked' : 'not_checked' ),
			'database_and_files' => ( $command_guarded || $file_guarded ) ? 'command_database_read_only_no_files' : ( $translation_guarded ? 'source_item_read_only' : 'not_touched' ),
			'external_services'  => 'not_contacted',
		);
		if ( $command_guarded || $file_guarded ) {
			$validation['current_revision'] = 'command_current_revision_read_only';
		}
		if ( null !== Free_Library_OAuth_Context::current() ) {
			$validation['rest_schema']       = 'native_validation_read_only';
			$validation['route_permissions'] = 'native_permission_callback_read_only';
			$warnings[]                      = 'OAuth preview also runs native REST request validation and the route permission callback while intercepting the handler. Handler-only business rules remain subject to execution.';
		}

		$preview_data = array(
			'dry_run'    => true,
			'executed'   => false,
			'tool'       => $tool,
			'resource'   => $command_resource ? $command_resource : ( isset( $arguments['resource'] ) ? $this->mcp_selector( $arguments['resource'] ) : null ),
			'action'     => isset( $arguments['action'] ) ? $this->mcp_selector( $arguments['action'] ) : null,
			'request'    => array(
				'method' => $operation['method'],
				'path'   => $operation['path'],
				'params' => (object) $operation['params'],
				'data'   => (object) $operation['data'],
			),
			'patch'      => $patch_support,
			'validation' => $validation,
			'warnings'   => $warnings,
		);
		if ( null !== $command_preview ) {
			$preview_data['command_preview'] = $command_preview;
		}

		return $this->tool_result(
			200,
			$preview_data
		);
	}

	/**
	 * Preview a new issue with the route's own dry run, which checks everything
	 * that creating it would check and writes nothing.
	 *
	 * @param array<array-key,mixed>      $operation  Resolved operation.
	 * @param array<array-key,mixed>|null $projection Response projection.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function preview_periodical_issue( array $operation, $projection ) {
		$operation['data']['dry_run'] = true;
		$answer                       = $this->dispatch_rest_operation( $operation, false, true );
		if ( (int) $answer['status'] >= 400 ) {
			return $this->tool_result( $answer['status'], $answer['data'], array(), true );
		}
		$receipt = null === $projection
			? $answer['data']
			: $this->project_read_data( $answer['data'], $projection['fields'], 'library_create', 'periodical_issue' );

		return $this->tool_result(
			200,
			array(
				'dry_run'         => true,
				'executed'        => false,
				'tool'            => 'library_create',
				'resource'        => 'periodical_issue',
				'action'          => null,
				'request'         => array(
					'method' => $operation['method'],
					'path'   => $operation['path'],
					'params' => (object) $operation['params'],
					'data'   => (object) $operation['data'],
				),
				'patch'           => $this->not_applicable_patch_support( 'Patch semantics do not apply to this create operation.' ),
				'validation'      => array(
					'request_mapping'    => 'passed',
					'target_dispatched'  => true,
					'rest_schema'        => 'route_dry_run',
					'target_permissions' => 'route_dry_run',
					'business_rules'     => 'route_dry_run',
					'database_and_files' => 'route_dry_run_no_writes',
					'external_services'  => 'not_contacted',
				),
				'warnings'        => array( 'The route checked this request and wrote nothing. Creating the issue repeats the checks.' ),
				'command_preview' => $receipt,
			)
		);
	}

	/**
	 * Say what a merge of people would do with the route's own dry run, which
	 * works it out as the merge does and writes nothing.
	 *
	 * @param array<array-key,mixed> $operation Resolved operation.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function preview_author_merge( array $operation ) {
		$operation['data']['dry_run'] = true;
		$answer                       = $this->dispatch_rest_operation( $operation, false, true );
		if ( (int) $answer['status'] >= 400 ) {
			return $this->tool_result( $answer['status'], $answer['data'], array(), true );
		}
		return $this->tool_result(
			200,
			array(
				'dry_run'         => true,
				'executed'        => false,
				'tool'            => 'library_update',
				'resource'        => 'author_merge',
				'action'          => null,
				'request'         => array(
					'method' => $operation['method'],
					'path'   => $operation['path'],
					'params' => (object) $operation['params'],
					'data'   => (object) $operation['data'],
				),
				'patch'           => $this->not_applicable_patch_support( 'Irreversible merge workflow, not a patch operation.' ),
				'validation'      => array(
					'request_mapping'    => 'passed',
					'target_dispatched'  => true,
					'rest_schema'        => 'route_dry_run',
					'target_permissions' => 'route_dry_run',
					'business_rules'     => 'route_dry_run',
					'database_and_files' => 'route_dry_run_no_writes',
					'external_services'  => 'not_contacted',
				),
				'warnings'        => array( 'The route wrote nothing. A merge cannot be undone: show the person command_preview, and merge only what they decide, with its state as expected_state.' ),
				'command_preview' => $answer['data'],
			)
		);
	}

	/**
	 * Preview what would be said about entries with the route's own dry run,
	 * which knows the list, the targets and what would change.
	 *
	 * @param array<array-key,mixed> $operation Resolved operation.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function preview_contributions( array $operation ) {
		$operation['data']['dry_run'] = true;
		$answer                       = $this->dispatch_rest_operation( $operation, false, true );
		if ( (int) $answer['status'] >= 400 ) {
			return $this->tool_result( $answer['status'], $answer['data'], array(), true );
		}
		return $this->tool_result( 200, array( 'executed' => false ) + (array) $answer['data'] );
	}

	/**
	 * Keep of the route's answer what was asked about. An entry that is left
	 * with nothing known is named too, so the caller sees that it was taken.
	 * Of each entry five other printings are named and the rest counted, so that
	 * the answer about a whole list stays within what a result may hold.
	 *
	 * @param mixed             $data REST answer.
	 * @param list<string>|null $ids  Entries that were sent, null for all.
	 * @return mixed
	 */
	private function project_contributions( $data, ?array $ids ) {
		if ( ! is_array( $data ) || ! is_array( $data['entries'] ?? null ) ) {
			return $data;
		}
		$known           = array_column( $data['entries'], null, 'id' );
		$data['entries'] = array();
		foreach ( $ids ?? array_keys( $known ) as $id ) {
			$entry  = (array) ( $known[ $id ] ?? array() );
			$others = array_values( (array) ( $entry['same_as'] ?? array() ) );
			$named  = array();
			foreach ( array_slice( $others, 0, 5 ) as $other ) {
				$named[] = array(
					'version_id' => $other['version_id'],
					'entry_id'   => $other['entry_id'],
					'label'      => $other['label'],
					'title'      => $other['item']['title'] ?? '',
				);
			}
			$data['entries'][] = array(
				'id'             => $id,
				'genre'          => $entry['genre'] ?? '',
				'same_as'        => $named,
				'same_as_more'   => count( $others ) - count( $named ),
				'same_as_hidden' => $entry['same_as_hidden'] ?? 0,
			);
		}
		return $data;
	}

	/**
	 * Cut rows of the contents search to what finds and links another printing.
	 *
	 * @param mixed $rows Rows of the route.
	 * @return list<array<string,mixed>>
	 */
	private function compact_contents_entries( $rows ): array {
		$compact = array();
		foreach ( (array) $rows as $row ) {
			$credits = array();
			foreach ( (array) ( $row['contributors'] ?? array() ) as $contributor ) {
				$names  = array_filter( array( $contributor['display_name'] ?? '', $contributor['name'] ?? '', $contributor['author_name'] ?? '' ), static fn( $name ) => '' !== $name );
				$credit = array(
					'name' => reset( $names ) ?: '',
					'role' => $contributor['role'] ?? '',
				);
				if ( ! empty( $contributor['author_id'] ) ) {
					$credit['author_id'] = (int) $contributor['author_id'];
				}
				$credits[] = $credit;
			}
			$also_in = array();
			foreach ( (array) ( $row['also_in'] ?? array() ) as $other ) {
				$also_in[] = array(
					'version_id' => $other['version_id'],
					'id'         => $other['id'],
					'title'      => $other['item']['title'] ?? '',
				);
			}
			$compact[] = array(
				'version_id'   => $row['version_id'],
				'id'           => $row['id'],
				'label'        => $row['label'],
				'page'         => $row['page'],
				'contributors' => $credits,
				'genre'        => $row['genre'] ?? '',
				'also_in'      => $also_in,
				'item'         => array_intersect_key( (array) ( $row['item'] ?? array() ), array_flip( array( 'id', 'title', 'date_display', 'language_code' ) ) ),
			);
		}
		return $compact;
	}

	/**
	 * Reject a present non-boolean or nested dry_run before operation resolution or dispatch.
	 *
	 * Applies to every mutation tool and to a library_preview target's arguments.
	 *
	 * @param string                 $tool      Tool name.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return true|WP_Error
	 */
	private function validate_dry_run_argument( $tool, $arguments ) {
		$target_tool      = $tool;
		$target_arguments = $arguments;
		if ( 'library_preview' === $tool ) {
			$target_tool      = isset( $arguments['tool'] ) && is_string( $arguments['tool'] ) ? $arguments['tool'] : '';
			$target_arguments = isset( $arguments['arguments'] ) && is_array( $arguments['arguments'] ) ? $arguments['arguments'] : null;
			if ( ! is_array( $target_arguments ) ) {
				return true;
			}
		}
		if ( ! $this->is_mutation_tool( $target_tool ) && 'library_private_pdf_import' !== $target_tool ) {
			return true;
		}
		if ( array_key_exists( 'dry_run', $target_arguments ) && ! is_bool( $target_arguments['dry_run'] ) ) {
			return $this->invalid_arguments( 'dry_run must be a boolean.' );
		}
		foreach ( array( 'data', 'params' ) as $container ) {
			if ( isset( $target_arguments[ $container ] ) && is_array( $target_arguments[ $container ] ) && array_key_exists( 'dry_run', $target_arguments[ $container ] ) ) {
				return $this->invalid_arguments( 'dry_run must be a top-level boolean.' );
			}
		}
		return true;
	}

	/**
	 * Return whether a tool can mutate library state.
	 *
	 * @param string $tool Tool name.
	 * @return bool
	 */
	private function is_mutation_tool( $tool ) {
		return in_array( $tool, Free_Library_MCP_Operation_Manifest::mutation_tools(), true );
	}

	/**
	 * Convert a high-level MCP tool call to one existing REST operation.
	 *
	 * @param string                 $tool      Tool name.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_tool_operation( $tool, $arguments ) {
		$allowed = $this->allowed_top_level_arguments( $tool, $arguments );
		if ( null !== $allowed ) {
			$unknown = array_diff( array_keys( $arguments ), $allowed );
			if ( ! empty( $unknown ) ) {
				return $this->invalid_arguments( $tool . ' received unsupported top-level argument(s): ' . implode( ', ', array_map( 'strval', $unknown ) ) . '.' );
			}
		}
		foreach ( array( 'params', 'data' ) as $container ) {
			if ( array_key_exists( $container, $arguments ) && ! is_array( $arguments[ $container ] ) ) {
				return $this->invalid_arguments( $tool . ' ' . $container . ' must be an object.' );
			}
		}
		$resource = isset( $arguments['resource'] ) ? $this->mcp_selector( $arguments['resource'] ) : '';
		$action   = isset( $arguments['action'] ) ? $this->mcp_selector( $arguments['action'] ) : '';
		$params   = isset( $arguments['params'] ) ? $arguments['params'] : array();
		$data     = isset( $arguments['data'] ) ? $arguments['data'] : array();

		switch ( $tool ) {
			case 'library_get':
				return $this->resolve_get_operation( $resource, $arguments, $params );
			case 'library_list':
				return $this->resolve_list_operation( $resource, $arguments, $params );
			case 'library_search':
				return $this->resolve_search_operation( $resource, $params );
			case 'library_create':
				return $this->resolve_create_operation( $resource, $arguments, $params, $data );
			case 'library_update':
				return $this->resolve_update_operation( $resource, $arguments, $params, $data );
			case 'library_delete':
				return $this->resolve_delete_operation( $resource, $arguments, $params, $data );
			case 'library_ensure':
				return $this->resolve_ensure_operation( $resource, $arguments, $params );
			case 'library_upload':
				if ( in_array( $action, Free_Library_MCP_Operation_Manifest::file_commands(), true ) ) {
					$unknown = array_diff( array_keys( $arguments ), array( 'action', 'params', 'data', 'dry_run' ) );
					if ( ! empty( $unknown ) ) {
						return $this->invalid_arguments( 'library_upload file commands accept only action, params, data, and optional dry_run.' );
					}
					if ( array_key_exists( 'params', $arguments ) && ! is_array( $arguments['params'] ) ) {
						return $this->invalid_arguments( 'library_upload file command params must be an object.' );
					}
				}
				return $this->resolve_upload_operation( $action, $params, $data );
			case 'library_toc':
				return $this->resolve_toc_operation( $arguments );
			case 'library_translation_runs':
				return $this->resolve_translation_run_operation( $arguments );
			case 'library_translation_review':
				return $this->resolve_translation_review_operation( $arguments );
			case Free_Library_MCP_Source_Tools::SOURCES:
			case Free_Library_MCP_Source_Tools::REVIEW:
			case Free_Library_MCP_Source_Tools::CHECKS:
				return Free_Library_MCP_Source_Tools::resolve( $tool, $arguments, '/' . $this->namespace );
			case Free_Library_MCP_Share_Tools::LINKS:
				return Free_Library_MCP_Share_Tools::resolve( $arguments, '/' . $this->namespace );
			case Free_Library_MCP_Invitation_Tools::INVITATIONS:
				return Free_Library_MCP_Invitation_Tools::resolve( $arguments, '/' . $this->namespace );
			case Free_Library_MCP_Setup_Tools::SETUP:
				return Free_Library_MCP_Setup_Tools::resolve( $arguments, '/' . $this->namespace );
			default:
				return $this->invalid_arguments( 'Unsupported tool.' );
		}
	}

	/**
	 * Return the finite top-level argument vocabulary for one operation.
	 *
	 * @param string              $tool      Tool name.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return list<string>|null Allowed names, or null when the tool has its own closed resolver.
	 */
	private function allowed_top_level_arguments( $tool, $arguments ): ?array {
		$resource = isset( $arguments['resource'] ) && is_string( $arguments['resource'] ) ? $this->mcp_selector( $arguments['resource'] ) : '';
		$dry      = array( 'dry_run' );
		if ( 'library_get' === $tool ) {
			if ( 'highlights' === $resource || 'doctor' === $resource ) {
				return array( 'resource', 'params', 'response' );
			}
			if ( 'item_file_trash' === $resource ) {
				return array( 'resource', 'id', 'params', 'response' );
			}
			if ( 'capabilities' === $resource ) {
				return array( 'resource', 'response' );
			}
			if ( 'reader_link' === $resource ) {
				return array( 'resource', 'id', 'params', 'response' );
			}
			if ( in_array( $resource, array( 'user_settings', 'quick_filters' ), true ) ) {
				return array( 'resource', 'params', 'response' );
			}
			if ( in_array( $resource, array( 'item_by_slug', 'author', 'collection_by_slug' ), true ) ) {
				return array( 'resource', 'slug', 'params', 'response' );
			}
			if ( in_array( $resource, array( 'item', 'item_edit', 'item_sharing', 'item_localizations', 'media_variants', 'bibliography', 'document_resource', 'collection', 'collection_sharing', 'reader_version' ), true ) ) {
				return array( 'resource', 'id', 'params', 'response' );
			}
			return null;
		}
		if ( 'library_list' === $tool ) {
			if ( 'items' === $resource ) {
				return array( 'resource', 'params', 'filters', 'response' );
			}
			if ( 'terms' === $resource ) {
				return array( 'resource', 'taxonomy', 'params', 'response' );
			}
			if ( 'user_bookmarks' === $resource ) {
				return array( 'resource', 'id', 'params', 'response' );
			}
			if ( in_array( $resource, array( 'shared_items', 'content_languages', 'authors', 'collections', 'shared_collections', 'taxonomies', 'comments', 'reading_progress', 'annotations', 'digest', 'editions' ), true ) ) {
				return array( 'resource', 'params', 'response' );
			}
			return null;
		}
		if ( 'library_search' === $tool ) {
			return array( 'resource', 'params', 'response' );
		}
		if ( 'library_create' === $tool ) {
			if ( 'localization' === $resource ) {
				return array_merge( array( 'resource', 'id', 'language', 'source_language', 'params', 'data' ), $dry );
			}
			if ( 'term' === $resource ) {
				return array_merge( array( 'resource', 'taxonomy', 'params', 'data' ), $dry );
			}
			if ( in_array( $resource, array( 'item_share', 'collection_share' ), true ) ) {
				return array_merge( array( 'resource', 'id', 'params', 'data' ), $dry );
			}
			if ( in_array( $resource, array( 'item', 'author', 'collection', 'comment', 'annotation', 'book_import' ), true ) ) {
				return array_merge( array( 'resource', 'params', 'data' ), $dry );
			}
			if ( 'periodical_issue' === $resource ) {
				return array_merge( array( 'resource', 'data', 'response' ), $dry );
			}
			return null;
		}
		if ( 'library_update' === $tool ) {
			if ( in_array( $resource, array( 'item_patch', 'item_relations', 'item_activity', 'bibliography', 'item_highlight', 'collection_membership' ), true ) ) {
				return array_merge( array( 'resource', 'id', 'params', 'data' ), $dry );
			}
			if ( in_array( $resource, array( 'highlight_settings', 'quick_filters', 'item_order', 'reading_progress', 'user_settings', 'author_merge' ), true ) ) {
				return array_merge( array( 'resource', 'params', 'data' ), $dry );
			}
			if ( in_array( $resource, array( 'localization', 'localization_transition', 'localization_unpublish' ), true ) ) {
				return array_merge( array( 'resource', 'id', 'language', 'source_language', 'params', 'data' ), $dry );
			}
			if ( 'media_variant' === $resource ) {
				return array_merge( array( 'resource', 'id', 'version_id', 'params', 'data' ), $dry );
			}
			if ( 'author' === $resource ) {
				return array_merge( array( 'resource', 'slug', 'params', 'data' ), $dry );
			}
			if ( in_array( $resource, array( 'item', 'collection', 'comment', 'annotation', 'moderation_approve', 'moderation_reject', 'comment_approve' ), true ) ) {
				return array_merge( array( 'resource', 'id', 'params', 'data' ), $dry );
			}
			if ( 'term' === $resource ) {
				return array_merge( array( 'resource', 'taxonomy', 'id', 'params', 'data' ), $dry );
			}
			if ( 'terms_bulk' === $resource ) {
				return array_merge( array( 'resource', 'taxonomy', 'params', 'data' ), $dry );
			}
			if ( 'bookmark' === $resource ) {
				return array_merge( array( 'resource', 'id', 'params', 'data' ), $dry );
			}
			return null;
		}
		if ( 'library_delete' === $tool ) {
			if ( 'author' === $resource ) {
				return array_merge( array( 'resource', 'slug', 'params' ), $dry );
			}
			if ( 'term' === $resource ) {
				return array_merge( array( 'resource', 'taxonomy', 'id', 'params' ), $dry );
			}
			if ( in_array( $resource, array( 'item', 'collection', 'comment', 'annotation' ), true ) ) {
				return array_merge( array( 'resource', 'id', 'params' ), $dry );
			}
			if ( in_array( $resource, array( 'item_share', 'collection_share' ), true ) ) {
				return array_merge( array( 'resource', 'id', 'params', 'data' ), $dry );
			}
			return null;
		}
		if ( 'library_ensure' === $tool ) {
			return array_merge( array( 'resource', 'id', 'params' ), $dry );
		}
		if ( 'library_upload' === $tool ) {
			return array_merge( array( 'action', 'params', 'data' ), $dry );
		}
		return null;
	}

	/**
	 * Resolves a resource-specific REST read operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_get_operation( $resource_key, $arguments, $params ) {
		switch ( $resource_key ) {
			case 'doctor':
				return $this->resolve_doctor_read_operation( $arguments, $params );
			case 'highlights':
				return $this->resolve_highlights_read_operation( $arguments, $params );
			case 'item':
				return $this->operation_with_id( 'GET', '/items/%d', $arguments, $params );
			case 'item_edit':
				$params['context'] = 'edit';
				return $this->operation_with_id( 'GET', '/items/%d', $arguments, $params );
			case 'item_by_slug':
				return $this->operation_with_slug( 'GET', '/items/slug/%s', $arguments, $params );
			case 'item_sharing':
				return $this->operation_with_id( 'GET', '/items/%d/share', $arguments, $params );
			case 'item_localizations':
				$params['context'] = 'edit';
				return $this->operation_with_id( 'GET', '/items/%d/localizations', $arguments, $params );
			case 'media_variants':
				return $this->operation_with_id( 'GET', '/items/%d/media-variants', $arguments, $params );
			case 'bibliography':
				return $this->operation_with_id( 'GET', '/items/%d/bibliography', $arguments, $params );
			case 'document_resource':
				return $this->operation_with_id( 'GET', '/items/%d/document-resource', $arguments, $params );
			case 'author':
				// The controller heeds this for editors only.
				return $this->operation_with_slug( 'GET', '/authors/%s', $arguments, array( 'editor_fields' => true ) + (array) $params );
			case 'collection':
				return $this->operation_with_id( 'GET', '/collections/%d', $arguments, $params );
			case 'collection_by_slug':
				return $this->operation_with_slug( 'GET', '/collections/slug/%s', $arguments, $params );
			case 'collection_sharing':
				return $this->operation_with_id( 'GET', '/collections/%d/share', $arguments, $params );
			case 'reader_version':
				return $this->operation_with_id( 'GET', '/reader/versions/%d', $arguments, $params );
			case 'user_settings':
				return $this->operation( 'GET', '/users/me/settings', $params );
			case 'quick_filters':
				return $this->operation( 'GET', '/quick-filters', $params );
			case 'capabilities':
				return $this->invalid_arguments( 'library_get resource=capabilities is resolved by MCP and has no REST route.' );
			case 'item_file_trash':
				return $this->resolve_item_file_trash_read_operation( $arguments, $params );
			default:
				return $this->invalid_arguments( 'Unknown library_get resource.' );
		}
	}

	/**
	 * Resolve a closed, bounded read of one item's trashed versions.
	 *
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 *
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_item_file_trash_read_operation( $arguments, $params ) {
		$unknown = array_diff( array_keys( $arguments ), array( 'resource', 'id', 'params', 'response' ) );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash accepts only id, params, and optional response.' );
		}
		if ( array_key_exists( 'params', $arguments ) && ! is_array( $arguments['params'] ) ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash params must be an object.' );
		}
		if ( ! is_array( $params ) ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash params must be an object.' );
		}
		$unknown_params = array_diff( array_keys( $params ), array( 'limit', 'offset' ) );
		if ( ! empty( $unknown_params ) ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash params accepts only limit and offset.' );
		}

		$item_id = isset( $arguments['id'] ) && is_int( $arguments['id'] ) ? $arguments['id'] : 0;
		if ( $item_id < 1 ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash requires a positive integer id.' );
		}
		$limit = array_key_exists( 'limit', $params ) ? $params['limit'] : 50;
		if ( ! is_int( $limit ) || $limit < 1 || $limit > 100 ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash params.limit must be an integer from 1 to 100.' );
		}
		$offset = array_key_exists( 'offset', $params ) ? $params['offset'] : 0;
		if ( ! is_int( $offset ) || $offset < 0 ) {
			return $this->invalid_arguments( 'library_get resource=item_file_trash params.offset must be a non-negative integer.' );
		}

		return $this->operation(
			'GET',
			'/items/' . $item_id . '/files/trash',
			array(
				'limit'  => $limit,
				'offset' => $offset,
			)
		);
	}

	/**
	 * Resolve the closed Library Doctor read. The route decides who may see what.
	 *
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @param mixed                  $params     Query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_doctor_read_operation( $arguments, $params ) {
		if ( array_diff( array_keys( $arguments ), array( 'resource', 'params', 'response' ) ) ) {
			return $this->invalid_arguments( 'library_get resource=doctor accepts only params and response.' );
		}
		if ( array_key_exists( 'params', $arguments ) && ! is_array( $arguments['params'] ) ) {
			return $this->invalid_arguments( 'library_get resource=doctor params must be an object.' );
		}
		$params = $arguments['params'] ?? array();
		if ( array_diff( array_keys( $params ), array( 'check', 'item', 'drafts', 'page', 'per_page' ) ) ) {
			return $this->invalid_arguments( 'library_get resource=doctor params accepts only check, item, drafts, page and per_page.' );
		}
		if ( array_key_exists( 'check', $params ) && ! in_array( $params['check'], Free_Library_MCP_Tool_Schemas::DOCTOR_CHECKS, true ) ) {
			return $this->invalid_arguments( 'library_get resource=doctor params.check is not a known check.' );
		}
		if ( array_key_exists( 'drafts', $params ) && ! is_bool( $params['drafts'] ) ) {
			return $this->invalid_arguments( 'library_get resource=doctor params.drafts must be a boolean.' );
		}
		foreach ( array( 'item', 'page', 'per_page' ) as $name ) {
			if ( array_key_exists( $name, $params ) && ! $this->is_positive_integer_value( $params[ $name ] ) ) {
				return $this->invalid_arguments( 'library_get resource=doctor params.' . $name . ' must be a positive integer.' );
			}
		}
		if ( ( $params['per_page'] ?? 1 ) > 100 ) {
			return $this->invalid_arguments( 'library_get resource=doctor params.per_page must be at most 100.' );
		}

		return $this->operation( 'GET', '/doctor', $params );
	}

	/**
	 * Resolve the closed homepage-highlights read contract.
	 *
	 * MCP uses the management projection by default so administrators can
	 * curate selections even when public display is disabled. The REST
	 * controller remains authoritative for authentication and item filtering.
	 *
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @param mixed                  $params     Query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_highlights_read_operation( $arguments, $params ) {
		$unknown = array_diff( array_keys( $arguments ), array( 'resource', 'params', 'response' ) );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'library_get resource=highlights accepts only params and response.' );
		}
		if ( ! array_key_exists( 'params', $arguments ) ) {
			$params = array();
		} elseif ( ! is_array( $arguments['params'] ) ) {
			return $this->invalid_arguments( 'library_get resource=highlights requires a params object.' );
		}

		$unknown_params = array_diff( array_keys( $params ), array( 'context', 'lang' ) );
		if ( ! empty( $unknown_params ) ) {
			return $this->invalid_arguments( 'library_get resource=highlights params accepts only context and lang.' );
		}
		if ( array_key_exists( 'context', $params ) && ( ! is_string( $params['context'] ) || ! in_array( $params['context'], array( 'view', 'edit' ), true ) ) ) {
			return $this->invalid_arguments( 'library_get resource=highlights params.context must be view or edit.' );
		}
		if ( array_key_exists( 'lang', $params ) && ! is_string( $params['lang'] ) ) {
			return $this->invalid_arguments( 'library_get resource=highlights params.lang must be a string.' );
		}

		$params['context'] = $params['context'] ?? 'edit';
		return $this->operation( 'GET', '/highlights', $params );
	}

	/**
	 * Compose the canonical reader deep link for one item version and place.
	 *
	 * The document-resource descriptor owns item visibility, version membership,
	 * readiness and the content-read decision; the reader endpoint re-authorizes
	 * the exact version and supplies its format and published TOC. This method
	 * only maps a locator to the finite reader address vocabulary shared with the
	 * front end.
	 *
	 * @param array<array-key,mixed> $arguments Normalized library_get arguments.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function read_reader_link( $arguments ) {
		if ( ! empty( array_diff( array_keys( $arguments ), array( 'resource', 'id', 'params', 'response' ) ) ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link accepts only id, params, and optional response.' ) );
		}
		$item_id = isset( $arguments['id'] ) && is_int( $arguments['id'] ) ? $arguments['id'] : 0;
		if ( $item_id < 1 ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link requires a positive integer id.' ) );
		}
		$params = array_key_exists( 'params', $arguments ) ? $arguments['params'] : array();
		if ( ! is_array( $params ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params must be an object.' ) );
		}
		if ( ! empty( array_diff( array_keys( $params ), array( 'version_id', 'reader_page', 'cfi', 'toc' ) ) ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params accepts only version_id, reader_page, cfi, or toc.' ) );
		}
		$version_id = 0;
		if ( array_key_exists( 'version_id', $params ) ) {
			if ( ! is_int( $params['version_id'] ) || $params['version_id'] < 1 ) {
				return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.version_id must be a positive integer.' ) );
			}
			$version_id = $params['version_id'];
		}
		$locator_keys = array_values( array_intersect( array( 'reader_page', 'cfi', 'toc' ), array_keys( $params ) ) );
		if ( 1 !== count( $locator_keys ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link requires exactly one of reader_page, cfi, or toc.' ) );
		}
		$locator_key = $locator_keys[0];
		$reader_page = 'reader_page' === $locator_key ? $params['reader_page'] : 0;
		if ( 'reader_page' === $locator_key && ( ! is_int( $reader_page ) || $reader_page < 1 || $reader_page > self::READER_LINK_MAX_PAGE ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.reader_page must be a 1-based scan page from 1 to ' . self::READER_LINK_MAX_PAGE . '. A printed page number is not a scan page.' ) );
		}
		$cfi = 'cfi' === $locator_key && is_string( $params['cfi'] ) ? $params['cfi'] : '';
		if ( 'cfi' === $locator_key && ! self::reader_link_is_cfi( $cfi ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.cfi is not a well-formed EPUB CFI.' ) );
		}
		$toc_id = 'toc' === $locator_key && is_string( $params['toc'] ) ? $params['toc'] : '';
		if ( 'toc' === $locator_key && ! self::reader_link_is_toc_id( $toc_id ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.toc is not a well-formed published TOC entry ID.' ) );
		}

		$descriptor = $this->reader_link_request(
			'/items/' . $item_id . '/document-resource',
			$version_id > 0 ? array( 'version_ids' => array( $version_id ) ) : array()
		);
		if ( $descriptor['status'] >= 400 ) {
			return $this->tool_result( $descriptor['status'], $descriptor['data'], array(), true );
		}
		if ( ! is_array( $descriptor['data'] ) ) {
			return $this->tool_result( 502, array( 'code' => 'free_library_mcp_reader_link_invalid_response', 'message' => 'The document resource did not return a descriptor.' ), array(), true );
		}

		$readable = array();
		$versions = isset( $descriptor['data']['versions'] ) && is_array( $descriptor['data']['versions'] ) ? $descriptor['data']['versions'] : array();
		foreach ( $versions as $version_entry ) {
			if ( ! is_array( $version_entry ) ) {
				continue;
			}
			$entry_id  = isset( $version_entry['id'] ) && is_int( $version_entry['id'] ) ? $version_entry['id'] : 0;
			$entry_url = isset( $version_entry['reader_url'] ) && is_string( $version_entry['reader_url'] ) ? $version_entry['reader_url'] : '';
			if ( $entry_id > 0 && '' !== $entry_url && ! isset( $readable[ $entry_id ] ) ) {
				$readable[ $entry_id ] = $entry_url;
			}
		}
		if ( array() === $readable ) {
			return $this->tool_result(
				$version_id > 0 ? 403 : 404,
				array(
					'code'    => 'free_library_mcp_reader_link_unavailable',
					'message' => ( $version_id > 0 ? 'The requested version is not readable by you.' : 'This item has no readable document version.' ) . ' A recording has no pages to link to: people listen to it at <catalogue>/listen/{version_id}.',
				),
				array(),
				true
			);
		}
		$chosen_id = (int) array_key_first( $readable );

		$reader = $this->reader_link_request( '/reader/versions/' . $chosen_id );
		if ( $reader['status'] >= 400 ) {
			return $this->tool_result( $reader['status'], $reader['data'], array(), true );
		}
		if ( ! is_array( $reader['data'] ) ) {
			return $this->tool_result( 502, array( 'code' => 'free_library_mcp_reader_link_invalid_response', 'message' => 'The reader did not return version metadata.' ), array(), true );
		}

		// The reader orders compatible versions primary first. When the item
		// resolves to a secondary file, follow its readable primary in the same
		// item instead of guessing from storage order.
		$primary_id = 0;
		$available  = isset( $reader['data']['available_versions'] ) && is_array( $reader['data']['available_versions'] ) ? $reader['data']['available_versions'] : array();
		foreach ( $available as $available_version ) {
			if ( is_array( $available_version ) && ! empty( $available_version['is_primary'] ) && isset( $available_version['id'] ) && is_int( $available_version['id'] ) && $available_version['id'] > 0 ) {
				$primary_id = $available_version['id'];
				break;
			}
		}
		if ( 0 === $version_id && $primary_id > 0 && $primary_id !== $chosen_id && isset( $readable[ $primary_id ] ) ) {
			$primary_reader = $this->reader_link_request( '/reader/versions/' . $primary_id );
			if ( $primary_reader['status'] < 400 && is_array( $primary_reader['data'] ) ) {
				$chosen_id = $primary_id;
				$reader    = $primary_reader;
			}
		}

		$format      = isset( $reader['data']['format'] ) && is_string( $reader['data']['format'] ) ? $reader['data']['format'] : '';
		if ( ! in_array( $format, array( 'pdf', 'epub' ), true ) ) {
			return $this->tool_result( 502, array( 'code' => 'free_library_mcp_reader_link_invalid_response', 'message' => 'The reader returned an unsupported format.' ), array(), true );
		}
		$toc_entries = isset( $reader['data']['toc'] ) && is_array( $reader['data']['toc'] ) ? $reader['data']['toc'] : array();

		$entry   = null;
		$locator = array();
		$toc_link = '';
		if ( 'toc' === $locator_key ) {
			$entry = self::reader_link_toc_entry( $toc_entries, $toc_id );
			if ( null === $entry ) {
				return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.toc is not a published TOC entry of this version.' ) );
			}
			$toc_link = $toc_id;
			$target   = isset( $entry['target'] ) && is_array( $entry['target'] ) ? $entry['target'] : array();
			if ( 'pdf' === ( $target['type'] ?? '' ) ) {
				$locator = array( 'page' => (int) ( $target['page'] ?? 0 ) );
			} elseif ( isset( $target['href'] ) && is_string( $target['href'] ) ) {
				$locator = array( 'href' => $target['href'] );
			}
		} elseif ( 'reader_page' === $locator_key ) {
			if ( 'pdf' !== $format ) {
				return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.reader_page applies only to a PDF version; use cfi for an EPUB.' ) );
			}
			$locator = array( 'page' => $reader_page );
			$entry   = self::reader_link_deepest_entry_for_page( $toc_entries, $reader_page );
		} else {
			if ( 'epub' !== $format ) {
				return $this->tool_error_result( $this->invalid_arguments( 'library_get resource=reader_link params.cfi applies only to an EPUB version; use reader_page for a PDF.' ) );
			}
			$locator = array( 'cfi' => $cfi );
		}

		$share_path = self::reader_link_share_path( $chosen_id, $locator, $toc_link );
		$query_at   = strpos( $share_path, '?' );
		$url        = $readable[ $chosen_id ] . ( false === $query_at ? '' : substr( $share_path, $query_at ) );

		$page = null;
		if ( 'reader_page' === $locator_key ) {
			$page = $reader_page;
		} elseif ( is_array( $entry ) ) {
			$entry_target = isset( $entry['target'] ) && is_array( $entry['target'] ) ? $entry['target'] : array();
			$page         = 'pdf' === ( $entry_target['type'] ?? '' ) ? (int) ( $entry_target['page'] ?? 0 ) : null;
		}

		$entry_id    = is_array( $entry ) && isset( $entry['id'] ) && is_string( $entry['id'] ) ? $entry['id'] : '';
		$entry_label = is_array( $entry ) && isset( $entry['label'] ) && is_string( $entry['label'] ) ? $entry['label'] : '';
		// A page may be named by several nested entries; keep the most specific
		// printed label the published TOC gives for it.
		$printed = 'reader_page' === $locator_key
			? self::reader_link_page_label( $toc_entries, $reader_page )
			: self::reader_link_printed_page_label( is_array( $entry ) ? $entry : null );
		$reader_item = isset( $reader['data']['item'] ) && is_array( $reader['data']['item'] ) ? $reader['data']['item'] : array();

		return $this->tool_result(
			200,
			array(
				'url'                => $url,
				'item_id'            => isset( $reader_item['id'] ) ? (int) $reader_item['id'] : $item_id,
				'item_title'         => isset( $reader_item['title'] ) && is_string( $reader_item['title'] ) ? $reader_item['title'] : (string) ( $descriptor['data']['title'] ?? '' ),
				'version_id'         => $chosen_id,
				'format'             => $format,
				'page'               => $page,
				'printed_page_label' => '' === $printed ? null : $printed,
				'toc_id'             => '' === $toc_link ? ( '' === $entry_id ? null : $entry_id ) : $toc_link,
				'toc_label'          => '' === $entry_label ? null : $entry_label,
			)
		);
	}

	/**
	 * Dispatch one reader-link REST read without projecting its body.
	 *
	 * @param string                $path   REST path below the namespace.
	 * @param array<string,mixed> $params Query parameters.
	 * @return array{status:int,data:mixed}
	 */
	private function reader_link_request( $path, $params = array() ) {
		$raw = $this->dispatch_rest_operation( $this->operation( 'GET', $path, $params ), false, true );
		return array(
			'status' => (int) $raw['status'],
			'data'   => $raw['data'],
		);
	}

	/**
	 * Whether a value is a published reader TOC entry identifier.
	 *
	 * Mirrors `isReaderTocId` in the front end exactly.
	 *
	 * @param mixed $value Candidate identifier.
	 * @return bool
	 */
	private static function reader_link_is_toc_id( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 256 ) {
			return false;
		}
		return 1 === preg_match( '/^(?:toc_[a-f0-9]{24}|(?:epub-toc|pdf-outline)(?:-\d+)+)$/D', $value );
	}

	/**
	 * Whether a value is a CFI the reader accepts.
	 *
	 * @param mixed $value Candidate CFI.
	 * @return bool
	 */
	private static function reader_link_is_cfi( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > self::READER_LINK_MAX_TEXT || ! str_starts_with( $value, 'epubcfi(/' ) || ! str_ends_with( $value, ')' ) ) {
			return false;
		}
		for ( $index = 0; $index < strlen( $value ); $index++ ) {
			$code = ord( $value[ $index ] );
			if ( $code < 32 || 127 === $code ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a value is a package-local EPUB href.
	 *
	 * Mirrors `validReaderEpubHref` in the front end: a relative package path
	 * with no scheme, leading slash, control character or malformed escape.
	 *
	 * @param mixed $value Candidate href.
	 * @return bool
	 */
	private static function reader_link_is_href( $value ) {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::READER_LINK_MAX_TEXT ) {
			return false;
		}
		$parts = preg_split( '/[?#]/', $value, 2 );
		$path  = is_array( $parts ) ? (string) $parts[0] : '';
		if ( 1 === preg_match( '/%(?![0-9A-Fa-f]{2})/', $path ) ) {
			return false;
		}
		$decoded = rawurldecode( $path );
		if ( '' === $decoded || 1 !== preg_match( '//u', $decoded ) ) {
			return false;
		}
		if ( 1 === preg_match( '/^[a-z][a-z\d+.-]*:/i', $decoded ) || str_starts_with( $decoded, '/' ) ) {
			return false;
		}
		if ( 1 === preg_match( '/[\\\\\x00-\x1f\x7f]/', $decoded ) || 1 === preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
			return false;
		}
		return true;
	}

	/**
	 * The PDF scan page in a reader locator, or 0.
	 *
	 * Mirrors `getPdfPageFromLocator`: only a safe positive integer is a page.
	 *
	 * @param mixed $locator Reader locator value.
	 * @return int One-based scan page or 0.
	 */
	private static function reader_link_pdf_page( $locator ) {
		if ( ! is_array( $locator ) ) {
			return 0;
		}
		$candidate = null;
		foreach ( array( 'page', 'page_number', 'pageNumber' ) as $key ) {
			$value = $locator[ $key ] ?? null;
			if ( is_int( $value ) || is_float( $value ) ) {
				if ( 0.0 !== (float) $value && ! is_nan( (float) $value ) ) {
					$candidate = $value;
					break;
				}
			} elseif ( is_string( $value ) && '' !== $value ) {
				$candidate = $value;
				break;
			}
		}
		if ( is_int( $candidate ) ) {
			return $candidate > 0 && $candidate <= self::READER_LINK_MAX_SAFE_INTEGER ? $candidate : 0;
		}
		if ( is_float( $candidate ) ) {
			return is_finite( $candidate ) && floor( $candidate ) === $candidate && $candidate > 0 && $candidate <= self::READER_LINK_MAX_SAFE_INTEGER ? (int) $candidate : 0;
		}
		if ( is_string( $candidate ) ) {
			$number = self::reader_link_javascript_number( $candidate );
			return is_finite( $number ) && floor( $number ) === $number && $number > 0 && $number <= self::READER_LINK_MAX_SAFE_INTEGER ? (int) $number : 0;
		}
		return 0;
	}

	/**
	 * The first non-empty CFI string in a reader locator.
	 *
	 * @param mixed $locator Reader locator value.
	 * @return string
	 */
	private static function reader_link_cfi( $locator ) {
		return self::reader_link_first_string( $locator, array( 'cfi', 'epub_cfi', 'epubCfi' ) );
	}

	/**
	 * The first non-empty EPUB href string in a reader locator.
	 *
	 * @param mixed $locator Reader locator value.
	 * @return string
	 */
	private static function reader_link_href( $locator ) {
		return self::reader_link_first_string( $locator, array( 'href', 'epub_href', 'epubHref' ) );
	}

	/**
	 * Build the reader share path exactly as the front end's `readerSharePath`.
	 *
	 * A TOC identifier wins over a page, a page wins over a CFI, and a CFI wins
	 * over a package href. Invalid values are omitted rather than corrected.
	 *
	 * @param mixed $version_id Reader file version ID.
	 * @param mixed $locator    Reader locator value.
	 * @param mixed $toc_id     Optional published TOC entry identifier.
	 * @return string Relative reader path with its finite query vocabulary.
	 */
	private static function reader_link_share_path( $version_id, $locator, $toc_id = '' ) {
		$query = array();
		if ( self::reader_link_is_toc_id( $toc_id ) ) {
			$query[] = 'toc=' . self::reader_link_form_encode( (string) $toc_id );
		} elseif ( self::reader_link_pdf_page( $locator ) > 0 ) {
			$query[] = 'reader_page=' . self::reader_link_pdf_page( $locator );
		} elseif ( self::reader_link_is_cfi( self::reader_link_cfi( $locator ) ) ) {
			$query[] = 'cfi=' . self::reader_link_form_encode( self::reader_link_cfi( $locator ) );
		} elseif ( self::reader_link_is_href( self::reader_link_href( $locator ) ) ) {
			$query[] = 'reader_href=' . self::reader_link_form_encode( self::reader_link_href( $locator ) );
		}

		return 'reader/' . max( 0, (int) $version_id ) . ( array() === $query ? '' : '?' . implode( '&', $query ) );
	}

	/**
	 * Find one published TOC entry by identifier.
	 *
	 * @param array<array-key,mixed> $entries Nested canonical TOC entries.
	 * @param string                $id      Entry identifier.
	 * @return array<array-key,mixed>|null
	 */
	private static function reader_link_toc_entry( array $entries, $id ) {
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			if ( $id === (string) ( $entry['id'] ?? '' ) ) {
				return $entry;
			}
			$children = isset( $entry['children'] ) && is_array( $entry['children'] ) ? $entry['children'] : array();
			$found    = self::reader_link_toc_entry( $children, $id );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Find the deepest PDF TOC entry that starts on one scan page.
	 *
	 * The deepest entry is the most specific label for a page; the first entry
	 * wins among equal depths so the result is deterministic.
	 *
	 * @param array<array-key,mixed> $entries Nested canonical TOC entries.
	 * @param int                   $page    One-based scan page.
	 * @return array<array-key,mixed>|null
	 */
	private static function reader_link_deepest_entry_for_page( array $entries, $page ) {
		$best  = null;
		$depth = 0;
		$visit = static function ( array $nodes, int $level ) use ( &$visit, &$best, &$depth, $page ) {
			foreach ( $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$target = isset( $entry['target'] ) && is_array( $entry['target'] ) ? $entry['target'] : array();
				if ( 'pdf' === ( $target['type'] ?? '' ) && $page === (int) ( $target['page'] ?? 0 ) && $level > $depth ) {
					$best  = $entry;
					$depth = $level;
				}
				$children = isset( $entry['children'] ) && is_array( $entry['children'] ) ? $entry['children'] : array();
				if ( array() !== $children ) {
					$visit( $children, $level + 1 );
				}
			}
		};
		$visit( $entries, 1 );
		return $best;
	}

	/**
	 * The deepest printed page label the published TOC gives for one scan page.
	 *
	 * @param array<array-key,mixed> $entries Nested canonical TOC entries.
	 * @param int                   $page    One-based scan page.
	 * @return string Label or ''.
	 */
	private static function reader_link_page_label( array $entries, $page ) {
		$label = '';
		$depth = 0;
		$visit = static function ( array $nodes, int $level ) use ( &$visit, &$label, &$depth, $page ) {
			foreach ( $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$target = isset( $entry['target'] ) && is_array( $entry['target'] ) ? $entry['target'] : array();
				$value  = isset( $target['page_label'] ) && is_string( $target['page_label'] ) ? trim( $target['page_label'] ) : '';
				if ( 'pdf' === ( $target['type'] ?? '' ) && $page === (int) ( $target['page'] ?? 0 ) && '' !== $value && $level >= $depth ) {
					$label = $value;
					$depth = $level;
				}
				$children = isset( $entry['children'] ) && is_array( $entry['children'] ) ? $entry['children'] : array();
				if ( array() !== $children ) {
					$visit( $children, $level + 1 );
				}
			}
		};
		$visit( $entries, 1 );
		return $label;
	}

	/**
	 * The printed page label a TOC entry gives for its page, or ''.
	 *
	 * @param array<array-key,mixed>|null $entry Canonical TOC entry.
	 * @return string
	 */
	private static function reader_link_printed_page_label( ?array $entry ) {
		$target = is_array( $entry ) && isset( $entry['target'] ) && is_array( $entry['target'] ) ? $entry['target'] : array();
		return isset( $target['page_label'] ) && is_string( $target['page_label'] ) ? trim( $target['page_label'] ) : '';
	}

	/**
	 * Encode one query component exactly like the browser's URLSearchParams.
	 *
	 * @param string $value Raw component value.
	 * @return string
	 */
	private static function reader_link_form_encode( $value ) {
		return str_replace( array( '%20', '%2A', '~' ), array( '+', '*', '%7E' ), rawurlencode( $value ) );
	}

	/**
	 * Read the first non-empty string among ordered locator keys.
	 *
	 * @param mixed             $locator Reader locator value.
	 * @param array<int,string> $keys    Ordered candidate keys.
	 * @return string
	 */
	private static function reader_link_first_string( $locator, array $keys ) {
		if ( ! is_array( $locator ) ) {
			return '';
		}
		foreach ( $keys as $key ) {
			if ( isset( $locator[ $key ] ) && is_string( $locator[ $key ] ) && '' !== $locator[ $key ] ) {
				return $locator[ $key ];
			}
		}
		return '';
	}

	/**
	 * Convert a string with JavaScript Number() semantics for the admitted forms.
	 *
	 * @param string $value Raw string.
	 * @return float Parsed number or NAN.
	 */
	private static function reader_link_javascript_number( $value ) {
		$value = trim( $value, " \t\n\r\0\x0B" );
		if ( '' === $value ) {
			return 0.0;
		}
		if ( 1 === preg_match( '/^0[xX][0-9a-fA-F]+$/D', $value ) ) {
			return (float) hexdec( substr( $value, 2 ) );
		}
		if ( 1 === preg_match( '/^0[bB][01]+$/D', $value ) ) {
			return (float) bindec( substr( $value, 2 ) );
		}
		if ( 1 === preg_match( '/^0[oO][0-7]+$/D', $value ) ) {
			return (float) octdec( substr( $value, 2 ) );
		}
		if ( 1 === preg_match( '/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/D', $value ) ) {
			return (float) $value;
		}
		return NAN;
	}

	/**
	 * Resolve the dedicated version-TOC tool to its existing REST routes.
	 *
	 * @param mixed $arguments MCP tool arguments.
	 *
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_toc_operation( $arguments ) {
		$allowed = array( 'version_id', 'action', 'expected_revision', 'data', 'response', 'entries' );
		$unknown = array_diff( array_keys( $arguments ), array_merge( $allowed, array( 'dry_run' ) ) );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'library_toc contains an unsupported argument.' );
		}
		$version_id = isset( $arguments['version_id'] ) && is_int( $arguments['version_id'] ) ? $arguments['version_id'] : 0;
		$action     = isset( $arguments['action'] ) && is_string( $arguments['action'] ) ? $arguments['action'] : '';
		if ( $version_id < 1 || ! in_array( $action, array( 'read', 'replace_draft', 'publish', 'contributions', 'describe' ), true ) ) {
			return $this->invalid_arguments( 'library_toc requires a positive version_id and action=read, replace_draft, publish, contributions, or describe.' );
		}
		if ( 'contributions' === $action ) {
			if ( ! empty( array_diff( array_keys( $arguments ), array( 'version_id', 'action' ) ) ) ) {
				return $this->invalid_arguments( 'library_toc contributions accepts version_id and action.' );
			}
			$operation                         = $this->operation( 'GET', '/tocs/versions/' . $version_id . '/contributions' );
			$operation['contribution_entries'] = null;
			return $operation;
		}
		if ( 'describe' === $action ) {
			if ( ! empty( array_diff( array_keys( $arguments ), array( 'version_id', 'action', 'entries', 'dry_run' ) ) ) || ! isset( $arguments['entries'] ) || ! is_array( $arguments['entries'] ) ) {
				return $this->invalid_arguments( 'library_toc describe accepts version_id, action, entries, and optional dry_run.' );
			}
			// The route checks each entry and names the one it refuses.
			$operation                         = $this->operation( 'PUT', '/tocs/versions/' . $version_id . '/contributions', array(), array( 'entries' => $arguments['entries'] ) );
			$operation['contribution_entries'] = array_values( array_filter( array_column( $arguments['entries'], 'id' ), 'is_string' ) );
			return $operation;
		}
		if ( array_key_exists( 'entries', $arguments ) ) {
			return $this->invalid_arguments( 'library_toc takes entries only with action=describe; replace_draft takes data.entries.' );
		}
		if ( 'read' === $action ) {
			if ( array_key_exists( 'expected_revision', $arguments ) || array_key_exists( 'data', $arguments ) || array_key_exists( 'dry_run', $arguments ) ) {
				return $this->invalid_arguments( 'library_toc read accepts version_id, action, and optional response.' );
			}
			return $this->operation( 'GET', '/tocs/versions/' . $version_id, array( 'context' => 'edit' ) );
		}
		if ( ! array_key_exists( 'expected_revision', $arguments ) || ! is_int( $arguments['expected_revision'] ) || ( 'replace_draft' === $action ? $arguments['expected_revision'] < 0 : $arguments['expected_revision'] < 1 ) ) {
			return $this->invalid_arguments( 'library_toc mutations require an exact integer expected_revision.' );
		}
		if ( 'replace_draft' === $action ) {
			if ( ! isset( $arguments['data'] ) || ! is_array( $arguments['data'] ) ) {
				return $this->invalid_arguments( 'library_toc replace_draft requires a data object.' );
			}
			$data = $arguments['data'];
			if ( ! empty( array_diff( array_keys( $data ), array( 'source_kind', 'entries', 'warnings' ) ) ) || ! isset( $data['source_kind'], $data['entries'] ) || ! is_string( $data['source_kind'] ) || ! in_array( $data['source_kind'], array( 'manual', 'pdf_agent' ), true ) || ! is_array( $data['entries'] ) || ( array_key_exists( 'warnings', $data ) && ! is_array( $data['warnings'] ) ) ) {
				return $this->invalid_arguments( 'library_toc replace_draft data requires source_kind, entries, and optional warnings.' );
			}
			$data['expected_revision'] = $arguments['expected_revision'];
			return $this->operation( 'PUT', '/tocs/versions/' . $version_id . '/draft', array(), $data );
		}
		if ( array_key_exists( 'data', $arguments ) ) {
			return $this->invalid_arguments( 'library_toc publish accepts expected_revision without data.' );
		}
		return $this->operation( 'POST', '/tocs/versions/' . $version_id . '/publish', array(), array( 'expected_revision' => $arguments['expected_revision'] ) );
	}

	/**
	 * Resolve the dedicated translation-run tool to its REST routes.
	 *
	 * @param mixed $arguments MCP tool arguments.
	 *
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_translation_run_operation( $arguments ) {
		$actions = array( 'start', 'overview', 'list', 'status', 'claim', 'get_batch', 'renew', 'release', 'submit', 'cancel', 'delete' );
		$action  = isset( $arguments['action'] ) && is_string( $arguments['action'] ) ? $arguments['action'] : '';
		if ( ! in_array( $action, $actions, true ) ) {
			return $this->invalid_arguments( 'library_translation_runs requires a supported action.' );
		}
		$allowed = array(
			'start'     => array( 'action', 'item_ids', 'target_language', 'source_language', 'submit_for_review', 'ending', 'selector', 'cursor', 'pass', 'replace_person_version', 'max_units', 'claim', 'idempotency_key', 'dry_run' ),
			'overview'  => array( 'action', 'target_language', 'source_language', 'selector', 'pass', 'replace_person_version', 'dry_run' ),
			'list'      => array( 'action', 'page', 'per_page', 'all', 'dry_run' ),
			'status'    => array( 'action', 'run', 'detail', 'dry_run' ),
			'claim'     => array( 'action', 'run', 'known_manifest_hash', 'worker', 'dry_run' ),
			'get_batch' => array( 'action', 'run', 'batch', 'lease_token', 'known_manifest_hash', 'dry_run' ),
			'renew'     => array( 'action', 'run', 'batch', 'lease_token', 'dry_run' ),
			'release'   => array( 'action', 'run', 'batch', 'lease_token', 'dry_run' ),
			'submit'    => array( 'action', 'run', 'batch', 'lease_token', 'result', 'claim_next', 'worker', 'dry_run' ),
			'cancel'    => array( 'action', 'run', 'dry_run' ),
			'delete'    => array( 'action', 'run', 'dry_run' ),
		);
		$unknown = array_diff( array_keys( $arguments ), $allowed[ $action ] );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'library_translation_runs ' . $action . ' received an unsupported argument.' );
		}
		// dry_run is accepted everywhere but only a start or delete has a preview.
		if ( true === ( $arguments['dry_run'] ?? false ) && ! in_array( $action, array( 'start', 'delete' ), true ) ) {
			return $this->invalid_arguments( 'Only a library_translation_runs start or delete can be previewed.' );
		}
		unset( $arguments['dry_run'] );

		if ( 'start' === $action ) {
			$item_ids = isset( $arguments['item_ids'] ) && is_array( $arguments['item_ids'] ) ? array_values( $arguments['item_ids'] ) : array();
			$key      = isset( $arguments['idempotency_key'] ) && is_string( $arguments['idempotency_key'] ) ? $arguments['idempotency_key'] : '';
			$target   = isset( $arguments['target_language'] ) && is_string( $arguments['target_language'] ) ? $arguments['target_language'] : '';
			$submit   = $arguments['submit_for_review'] ?? false;
			$claim    = $arguments['claim'] ?? true;
			$selector = $arguments['selector'] ?? null;
			if ( null !== $selector && ( ! is_array( $selector ) || ( array() !== $selector && array_is_list( $selector ) ) ) ) {
				return $this->invalid_arguments( 'library_translation_runs selector must be an object.' );
			}
			if ( array() === $item_ids && null === $selector ) {
				return $this->invalid_arguments( 'library_translation_runs start requires item_ids or a selector.' );
			}
			if ( array() !== $item_ids && null !== $selector ) {
				return $this->invalid_arguments( 'library_translation_runs start takes item_ids or a selector, not both.' );
			}
			if ( array() !== $item_ids && ( count( $item_ids ) > 200 || count( array_unique( $item_ids, SORT_REGULAR ) ) !== count( $item_ids ) ) ) {
				return $this->invalid_arguments( 'library_translation_runs start requires 1-200 unique item_ids.' );
			}
			foreach ( $item_ids as $item_id ) {
				if ( ! is_int( $item_id ) || $item_id < 1 ) {
					return $this->invalid_arguments( 'library_translation_runs item_ids must be positive integers.' );
				}
			}
			$start_pass = $arguments['pass'] ?? null;
			if ( null !== $start_pass && ( ! is_string( $start_pass ) || ! in_array( $start_pass, array( 'translate', 'check' ), true ) ) ) {
				return $this->invalid_arguments( 'library_translation_runs pass must be translate or check.' );
			}
			$start_cursor = $arguments['cursor'] ?? null;
			if ( null !== $start_cursor && ( ! is_string( $start_cursor ) || strlen( $start_cursor ) > 512 ) ) {
				return $this->invalid_arguments( 'library_translation_runs cursor must be an opaque string.' );
			}
			$start_replace = $arguments['replace_person_version'] ?? false;
			if ( ! is_bool( $start_replace ) ) {
				return $this->invalid_arguments( 'library_translation_runs replace_person_version must be a boolean.' );
			}
			if ( strlen( $target ) < 2 || strlen( $target ) > 35 ) {
				return $this->invalid_arguments( 'library_translation_runs start requires a target_language.' );
			}
			if ( isset( $arguments['source_language'] ) && ( ! is_string( $arguments['source_language'] ) || strlen( $arguments['source_language'] ) < 2 || strlen( $arguments['source_language'] ) > 35 ) ) {
				return $this->invalid_arguments( 'library_translation_runs source_language must be a BCP 47 tag.' );
			}
			$ending = $arguments['ending'] ?? ( ! empty( $arguments['submit_for_review'] ) ? 'review' : 'draft' );
			if ( ! is_string( $ending ) || ! in_array( $ending, array( 'draft', 'review', 'publish' ), true ) ) {
				return $this->invalid_arguments( 'library_translation_runs ending must be draft, review or publish.' );
			}
			if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{8,64}$/D', $key ) ) {
				return $this->invalid_arguments( 'library_translation_runs start requires an 8-64 character idempotency_key.' );
			}
			if ( ! is_bool( $submit ) || ! is_bool( $claim ) ) {
				return $this->invalid_arguments( 'library_translation_runs submit_for_review and claim must be booleans.' );
			}
			if ( isset( $arguments['max_units'] ) && ( ! is_int( $arguments['max_units'] ) || $arguments['max_units'] < 1 || $arguments['max_units'] > 32 ) ) {
				return $this->invalid_arguments( 'library_translation_runs max_units must be an integer from 1 to 32.' );
			}
			$data = array();
			if ( null !== $selector ) {
				$data['target_language']   = $target;
				$data['submit_for_review'] = $submit;
				$data['claim']             = $claim;
				$data['idempotency_key']   = $key;
				$data['ending']            = $ending;
				$data['selector']          = $selector;
				if ( null !== $start_cursor ) {
					$data['cursor'] = $start_cursor;
				}
				if ( null !== $start_pass ) {
					$data['pass'] = $start_pass;
				}
				if ( array_key_exists( 'replace_person_version', $arguments ) ) {
					$data['replace_person_version'] = $start_replace;
				}
				if ( isset( $arguments['source_language'] ) ) {
					$data['source_language'] = $arguments['source_language'];
				}
				if ( isset( $arguments['max_units'] ) ) {
					$data['max_units'] = $arguments['max_units'];
				}
				return $this->operation( 'POST', '/translation-runs', array(), $data );
			}
			$data = array(
				'item_ids'          => $item_ids,
				'target_language'   => $target,
				'submit_for_review' => $submit,
				'claim'             => $claim,
				'idempotency_key'   => $key,
			);
			if ( isset( $arguments['source_language'] ) ) {
				$data['source_language'] = $arguments['source_language'];
			}
			if ( isset( $arguments['max_units'] ) ) {
				$data['max_units'] = $arguments['max_units'];
			}
			if ( null !== $start_pass ) {
				$data['pass'] = $start_pass;
			}
			$data['ending'] = $ending;
			if ( array_key_exists( 'replace_person_version', $arguments ) ) {
				$data['replace_person_version'] = $start_replace;
			}
			return $this->operation( 'POST', '/translation-runs', array(), $data );
		}

		if ( 'overview' === $action ) {
			$target = isset( $arguments['target_language'] ) && is_string( $arguments['target_language'] ) ? $arguments['target_language'] : '';
			if ( strlen( $target ) < 2 || strlen( $target ) > 35 ) {
				return $this->invalid_arguments( 'library_translation_runs overview requires a target_language.' );
			}
			$params = array( 'target_language' => $target );
			if ( isset( $arguments['source_language'] ) ) {
				if ( ! is_string( $arguments['source_language'] ) || strlen( $arguments['source_language'] ) < 2 || strlen( $arguments['source_language'] ) > 35 ) {
					return $this->invalid_arguments( 'library_translation_runs source_language must be a BCP 47 tag.' );
				}
				$params['source_language'] = $arguments['source_language'];
			}
			if ( isset( $arguments['selector'] ) ) {
				if ( ! is_array( $arguments['selector'] ) || ( array() !== $arguments['selector'] && array_is_list( $arguments['selector'] ) ) ) {
					return $this->invalid_arguments( 'library_translation_runs selector must be an object.' );
				}
				$params['selector'] = $arguments['selector'];
			}
			if ( isset( $arguments['pass'] ) ) {
				if ( ! is_string( $arguments['pass'] ) || ! in_array( $arguments['pass'], array( 'translate', 'check' ), true ) ) {
					return $this->invalid_arguments( 'library_translation_runs pass must be translate or check.' );
				}
				$params['pass'] = $arguments['pass'];
			}
			if ( array_key_exists( 'replace_person_version', $arguments ) ) {
				if ( ! is_bool( $arguments['replace_person_version'] ) ) {
					return $this->invalid_arguments( 'library_translation_runs replace_person_version must be a boolean.' );
				}
				$params['replace_person_version'] = $arguments['replace_person_version'];
			}
			return $this->operation( 'GET', '/translation-runs/overview', $params );
		}
		if ( 'list' === $action ) {
			$params = array();
			if ( isset( $arguments['page'] ) ) {
				if ( ! is_int( $arguments['page'] ) || $arguments['page'] < 1 ) {
					return $this->invalid_arguments( 'library_translation_runs page must be a positive integer.' );
				}
				$params['page'] = $arguments['page'];
			}
			if ( isset( $arguments['per_page'] ) ) {
				if ( ! is_int( $arguments['per_page'] ) || $arguments['per_page'] < 1 || $arguments['per_page'] > 50 ) {
					return $this->invalid_arguments( 'library_translation_runs per_page must be an integer from 1 to 50.' );
				}
				$params['per_page'] = $arguments['per_page'];
			}
			if ( isset( $arguments['all'] ) ) {
				if ( ! is_bool( $arguments['all'] ) ) {
					return $this->invalid_arguments( 'library_translation_runs all must be a boolean.' );
				}
				$params['all'] = $arguments['all'];
			}
			return $this->operation( 'GET', '/translation-runs/list', $params );
		}

		$run = isset( $arguments['run'] ) && is_string( $arguments['run'] ) ? $arguments['run'] : '';
		if ( 1 !== preg_match( '/^[A-Za-z0-9-]{1,64}$/D', $run ) ) {
			return $this->invalid_arguments( 'library_translation_runs requires a run key.' );
		}
		// Delete is a service command, not a REST route: the run service owns
		// the owner/administrator authority and the open-run refusal.
		if ( 'delete' === $action ) {
			return array(
				'service' => 'translation_run_delete',
				'run'     => $run,
			);
		}
		$path = '/translation-runs/' . rawurlencode( $run );
		if ( 'status' === $action ) {
			$params = array();
			if ( isset( $arguments['detail'] ) ) {
				if ( ! is_bool( $arguments['detail'] ) ) {
					return $this->invalid_arguments( 'library_translation_runs detail must be a boolean.' );
				}
				$params['detail'] = $arguments['detail'];
			}
			return $this->operation( 'GET', $path, $params );
		}
		if ( 'cancel' === $action ) {
			return $this->operation( 'POST', $path . '/cancel', array(), array() );
		}
		if ( 'claim' === $action ) {
			$data = array();
			if ( isset( $arguments['known_manifest_hash'] ) ) {
				if ( ! is_string( $arguments['known_manifest_hash'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $arguments['known_manifest_hash'] ) ) {
					return $this->invalid_arguments( 'library_translation_runs known_manifest_hash must be a SHA-256 digest.' );
				}
				$data['known_manifest_hash'] = $arguments['known_manifest_hash'];
			}
			if ( isset( $arguments['worker'] ) ) {
				if ( ! is_string( $arguments['worker'] ) || 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9 ._:\/()+-]{0,79}$/D', $arguments['worker'] ) ) {
					return $this->invalid_arguments( 'library_translation_runs worker must be a valid label.' );
				}
				$data['worker'] = $arguments['worker'];
			}
			return $this->operation( 'POST', $path . '/claim', array(), $data );
		}
		$batch = isset( $arguments['batch'] ) && is_int( $arguments['batch'] ) ? $arguments['batch'] : 0;
		$token = isset( $arguments['lease_token'] ) && is_string( $arguments['lease_token'] ) ? $arguments['lease_token'] : '';
		if ( $batch < 1 || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			return $this->invalid_arguments( 'library_translation_runs requires a positive batch and lease_token.' );
		}
		$path = $path . '/batches/' . $batch;
		if ( 'get_batch' === $action ) {
			$data = array( 'lease_token' => $token );
			if ( isset( $arguments['known_manifest_hash'] ) ) {
				if ( ! is_string( $arguments['known_manifest_hash'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $arguments['known_manifest_hash'] ) ) {
					return $this->invalid_arguments( 'library_translation_runs known_manifest_hash must be a SHA-256 digest.' );
				}
				$data['known_manifest_hash'] = $arguments['known_manifest_hash'];
			}
			return $this->operation( 'POST', $path . '/packet', array(), $data );
		}
		if ( 'renew' === $action || 'release' === $action ) {
			return $this->operation( 'POST', $path . '/' . $action, array(), array( 'lease_token' => $token ) );
		}
		$result = $arguments['result'] ?? null;
		if ( ! is_array( $result ) ) {
			return $this->invalid_arguments( 'library_translation_runs submit requires a result object.' );
		}
		$data = array(
			'lease_token' => $token,
			'result'      => $result,
		);
		if ( isset( $arguments['claim_next'] ) ) {
			if ( ! is_bool( $arguments['claim_next'] ) ) {
				return $this->invalid_arguments( 'library_translation_runs claim_next must be a boolean.' );
			}
			$data['claim_next'] = $arguments['claim_next'];
		}
		if ( isset( $arguments['worker'] ) ) {
			if ( ! is_string( $arguments['worker'] ) || 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9 ._:\/()+-]{0,79}$/D', $arguments['worker'] ) ) {
				return $this->invalid_arguments( 'library_translation_runs worker must be a valid label.' );
			}
			$data['worker'] = $arguments['worker'];
		}
		return $this->operation( 'POST', $path . '/submit', array(), $data );
	}

	/**
	 * Delete one finished translation run through the run service.
	 *
	 * The service owns owner/administrator authority and the refusal to delete
	 * a run with open units. Items and translated texts the run produced are
	 * Library content and are never touched.
	 *
	 * @param string $run Run key.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function execute_translation_run_delete( $run ) {
		if ( ! class_exists( 'Free_Library_Translation_Run_Service' ) ) {
			return $this->data_only_result(
				503,
				array(
					'code'    => 'translation_run_unavailable',
					'message' => __( 'Translation runs are unavailable.', 'free-library' ),
				)
			);
		}
		$result = ( new Free_Library_Translation_Run_Service() )->execute( 'delete', array( 'run' => $run ), $this->resolve_actor_id() );
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return $this->data_only_result(
				$status,
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
					'data'    => $data,
				)
			);
		}
		return $this->data_only_result( 200, $result, true );
	}

	/**
	 * Preview a translation-run delete without removing journal rows.
	 *
	 * @param array<array-key,mixed> $arguments Target tool arguments.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function preview_translation_run_delete( $arguments ) {
		unset( $arguments['dry_run'] );
		$unknown = array_diff( array_keys( $arguments ), array( 'action', 'run' ) );
		if ( ! empty( $unknown ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_translation_runs delete received an unsupported argument.' ) );
		}
		$run = isset( $arguments['run'] ) && is_string( $arguments['run'] ) ? $arguments['run'] : '';
		if ( 1 !== preg_match( '/^[A-Za-z0-9-]{1,64}$/D', $run ) ) {
			return $this->tool_error_result( $this->invalid_arguments( 'library_translation_runs requires a run key.' ) );
		}
		$checked = false;
		if ( class_exists( 'Free_Library_Translation_Run_Service' ) ) {
			$checked   = true;
			$preflight = ( new Free_Library_Translation_Run_Service() )->preflight( 'delete', array( 'run' => $run ), $this->resolve_actor_id() );
			if ( is_wp_error( $preflight ) ) {
				return $this->tool_error_result( $preflight );
			}
		}
		return $this->tool_result(
			200,
			array(
				'dry_run'    => true,
				'executed'   => false,
				'tool'       => 'library_translation_runs',
				'action'     => 'delete',
				'request'    => array(
					'kind'    => 'service',
					'service' => 'Free_Library_Translation_Run_Service',
					'action'  => 'delete',
					'data'    => (object) array( 'run' => $run ),
				),
				'validation' => array(
					'request_mapping'    => 'passed',
					'target_dispatched'  => false,
					'run_authority'      => $checked ? 'service_preflight_read_only' : 'not_checked',
					'database_and_files' => 'not_touched',
					'external_services'  => 'not_contacted',
				),
				'warnings'   => array( 'Preview checks run authority only; it never deletes journal rows. Execution repeats the checks, and a run with open units is refused until it is cancelled.' ),
			)
		);
	}

	/**
	 * Resolve the dedicated translation review tool to its REST routes.
	 *
	 * One flat argument set, checked the way the runs resolver checks its own:
	 * each action takes only its own arguments, a publish without `as` is a
	 * model's, and every write dispatches inside the MCP write channel so the
	 * request is never a person's however the outer request authenticated.
	 *
	 * @param mixed $arguments MCP tool arguments.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_translation_review_operation( $arguments ) {
		$spec = array(
			'summary'  => array( 'required' => array(), 'optional' => array() ),
			'items'    => array( 'required' => array( 'language' ), 'optional' => array( 'filter', 'kind', 'search', 'within', 'refs', 'orderby', 'page', 'per_page' ) ),
			'item'     => array( 'required' => array( 'ref', 'language' ), 'optional' => array( 'filter', 'kind', 'passages', 'from', 'limit' ) ),
			'save'     => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision', 'passages' ), 'optional' => array( 'note', 'replace_person_version', 'worker' ) ),
			'publish'  => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision' ), 'optional' => array( 'passages', 'note', 'check', 'replace_person_version', 'worker', 'as' ) ),
			'check'    => array( 'required' => array( 'ref', 'language', 'source_hash', 'version', 'doubts' ), 'optional' => array( 'note', 'worker' ) ),
			'withdraw' => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision' ), 'optional' => array( 'note', 'replace_person_version' ) ),
			'discard'  => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision' ), 'optional' => array() ),
			'history'  => array( 'required' => array( 'ref', 'language' ), 'optional' => array() ),
			'version'  => array( 'required' => array( 'ref', 'language', 'version_id' ), 'optional' => array() ),
			'confirm'  => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision' ), 'optional' => array() ),
			'accept'   => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision' ), 'optional' => array( 'passages', 'note' ) ),
			'return'   => array( 'required' => array( 'ref', 'language', 'source_hash', 'revision', 'note' ), 'optional' => array() ),
			'restore'  => array( 'required' => array( 'ref', 'language', 'version_id', 'revision' ), 'optional' => array() ),
			'suggestions'       => array( 'required' => array( 'language' ), 'optional' => array( 'ref', 'state', 'page', 'per_page' ) ),
			'decide_suggestion' => array( 'required' => array( 'suggestion_id', 'state' ), 'optional' => array( 'note' ) ),
		);
		$action = isset( $arguments['action'] ) && is_string( $arguments['action'] ) ? $this->mcp_selector( $arguments['action'] ) : '';
		if ( ! isset( $spec[ $action ] ) ) {
			return $this->invalid_arguments( 'library_translation_review requires a supported action.' );
		}
		$allowed = array_merge( $spec[ $action ]['required'], $spec[ $action ]['optional'], array( 'action', 'dry_run' ) );
		$unknown = array_diff( array_keys( $arguments ), $allowed );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'library_translation_review ' . $action . ' received an unsupported argument.' );
		}
		foreach ( $spec[ $action ]['required'] as $required ) {
			if ( ! array_key_exists( $required, $arguments ) ) {
				return $this->invalid_arguments( 'library_translation_review ' . $action . ' requires ' . $required . '.' );
			}
		}
		unset( $arguments['dry_run'], $arguments['action'] );
		foreach ( array( 'revision', 'version', 'version_id', 'from', 'limit', 'page', 'per_page', 'suggestion_id' ) as $int_field ) {
			if ( array_key_exists( $int_field, $arguments ) && ! is_int( $arguments[ $int_field ] ) ) {
				return $this->invalid_arguments( 'library_translation_review ' . $int_field . ' must be an integer.' );
			}
		}
		if ( array_key_exists( 'version_id', $arguments ) && $arguments['version_id'] < 1 ) {
			return $this->invalid_arguments( 'library_translation_review version_id must be positive.' );
		}
		if ( array_key_exists( 'version', $arguments ) && $arguments['version'] < 1 ) {
			return $this->invalid_arguments( 'library_translation_review version must be positive.' );
		}
		if ( array_key_exists( 'suggestion_id', $arguments ) && $arguments['suggestion_id'] < 1 ) {
			return $this->invalid_arguments( 'library_translation_review suggestion_id must be positive.' );
		}
		if ( array_key_exists( 'revision', $arguments ) && $arguments['revision'] < 0 ) {
			return $this->invalid_arguments( 'library_translation_review revision must not be negative.' );
		}
		if ( array_key_exists( 'as', $arguments ) && ! in_array( $arguments['as'], array( 'model', 'person' ), true ) ) {
			return $this->invalid_arguments( 'library_translation_review as must be model or person.' );
		}
		$ref = $arguments['ref'] ?? null;
		if ( null !== $ref && ( ! is_string( $ref ) || ! class_exists( 'Free_Library_Translation_Review_Provider' ) || null === Free_Library_Translation_Review_Provider::parse_ref( $ref ) ) ) {
			return $this->invalid_arguments( 'library_translation_review ref is not a Library item ref.' );
		}
		$base = '/translation-review';
		if ( 'summary' === $action ) {
			return $this->operation( 'GET', $base . '/summary' );
		}
		if ( 'items' === $action ) {
			$params = $arguments;
			if ( isset( $params['refs'] ) && is_array( $params['refs'] ) ) {
				$params['refs'] = implode( ',', array_map( 'strval', $params['refs'] ) );
			}
			return $this->operation( 'GET', $base . '/items', $params );
		}
		if ( 'suggestions' === $action ) {
			return $this->operation( 'GET', $base . '/suggestions', $arguments );
		}
		if ( 'decide_suggestion' === $action ) {
			$decision = array( 'state' => $arguments['state'] );
			if ( array_key_exists( 'note', $arguments ) ) {
				$decision['note'] = $arguments['note'];
			}
			$operation = $this->operation( 'POST', $base . '/suggestions/' . $arguments['suggestion_id'], array(), $decision );
			$operation['channel'] = 'mcp';
			return $operation;
		}
		$path = $base . '/items/' . $ref;
		if ( in_array( $action, array( 'history', 'version', 'restore' ), true ) ) {
			$path .= '/history';
		}
		if ( 'version' === $action || 'restore' === $action ) {
			$path .= '/' . $arguments['version_id'];
		}
		if ( 'restore' === $action ) {
			$operation = $this->operation(
				'POST',
				$path . '/restore',
				array(),
				array(
					'language' => $arguments['language'],
					'revision' => $arguments['revision'],
				)
			);
			$operation['channel'] = 'mcp';
			return $operation;
		}
		if ( in_array( $action, array( 'item', 'history', 'version' ), true ) ) {
			$params = array_diff_key( $arguments, array( 'ref' => 1, 'version_id' => 1 ) );
			return $this->operation( 'GET', $path, $params );
		}
		$body = array_diff_key( $arguments, array( 'ref' => 1 ) );
		$body['intent'] = 'confirm' === $action ? 'mark_reviewed' : $action;
		if ( 'publish' === $action && ! isset( $body['as'] ) ) {
			$body['as'] = 'model';
		}
		$operation = $this->operation( 'POST', $path, array(), $body );
		$operation['channel'] = 'mcp';
		return $operation;
	}

	/**
	 * Resolves a resource-specific REST list operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_list_operation( $resource_key, $arguments, $params ) {
		if ( array_key_exists( 'filters', $arguments ) && 'items' !== $resource_key ) {
			return $this->invalid_arguments( 'Top-level filters are supported only for library_list resource=items.' );
		}

		if ( 'items' === $resource_key && array_key_exists( 'filters', $arguments ) ) {
			$filters = $this->validate_item_list_filters( $arguments['filters'], $params );
			if ( is_wp_error( $filters ) ) {
				return $filters;
			}
			foreach ( $filters as $key => $value ) {
				$params[ $key ] = $value;
			}
		}

		$paginated = array( 'items', 'authors', 'collections', 'reading_progress', 'annotations', 'digest', 'editions' );
		if ( in_array( $resource_key, $paginated, true ) ) {
			if ( ! isset( $params['per_page'] ) ) {
				$params['per_page'] = 10;
			}
			$params['per_page'] = max( 1, min( 100, (int) $params['per_page'] ) );
			if ( isset( $params['page'] ) ) {
				$params['page'] = max( 1, (int) $params['page'] );
			}
		}

		switch ( $resource_key ) {
			case 'items':
				return $this->operation( 'GET', '/items', $params );
			case 'shared_items':
				return $this->operation( 'GET', '/items/shared-with-me', $params );
			case 'content_languages':
				return $this->operation( 'GET', '/languages', $params );
			case 'authors':
				return $this->operation( 'GET', '/authors', $params );
			case 'collections':
				return $this->operation( 'GET', '/collections', $params );
			case 'shared_collections':
				return $this->operation( 'GET', '/collections/shared-with-me', $params );
			case 'taxonomies':
				return $this->operation( 'GET', '/taxonomies', $params );
			case 'terms':
				return $this->operation_with_taxonomy( 'GET', '/taxonomies/%s/terms', $arguments, $params );
			case 'comments':
				return $this->operation( 'GET', '/comments', $params );
			case 'reading_progress':
				return $this->operation( 'GET', '/reader/progress', array_merge( array( 'with_recordings' => 1 ), (array) $params ) );
			case 'annotations':
				return $this->operation( 'GET', '/reader/annotations', $params );
			case 'digest':
				return $this->operation( 'GET', '/digest', $params );
			case 'editions':
				return $this->operation( 'GET', '/editions', $params );
			case 'user_bookmarks':
				return $this->operation_with_id( 'GET', '/users/%d/bookmarks', $arguments, $params );
			default:
				return $this->invalid_arguments( 'Unknown library_list resource.' );
		}
	}

	/**
	 * Resolves a resource-specific REST search operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $params Search query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_search_operation( $resource_key, $params ) {
		$routes = array(
			'items'    => '/searches/items',
			'authors'  => '/searches/authors',
			'users'    => '/searches/users',
			'books'    => '/searches/books',
			'articles' => '/searches/articles',
			'contents_entries' => '/tocs/entries',
		);

		if ( ! isset( $routes[ $resource_key ] ) ) {
			return $this->invalid_arguments( 'Unknown library_search resource.' );
		}

		$params = $this->normalize_search_params( $resource_key, $params );
		if ( is_wp_error( $params ) ) {
			return $params;
		}

		if ( 'contents_entries' === $resource_key ) {
			// The route would read anything else as no person at all.
			if ( array_key_exists( 'author_id', $params ) && ! $this->is_positive_integer_value( $params['author_id'] ) ) {
				return $this->invalid_arguments( 'library_search resource=contents_entries takes a positive params.author_id.' );
			}
			// The route calls the words "search".
			if ( isset( $params['term'] ) ) {
				$params['search'] = $params['term'];
				unset( $params['term'] );
			}
		}

		return $this->operation( 'GET', $routes[ $resource_key ], $params );
	}

	/**
	 * Normalize the two search contracts at the MCP boundary.
	 *
	 * Internal autocomplete controllers consume `term`; external metadata
	 * providers consume `query`.  Keep provider parameters untouched while
	 * translating the one retained internal compatibility alias.
	 *
	 * @param string $resource_key Search resource.
	 * @param mixed  $params   Search query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function normalize_search_params( $resource_key, $params ) {
		if ( ! is_array( $params ) ) {
			return $this->invalid_arguments( 'library_search resource=' . $resource_key . ' requires a params object.' );
		}

		$internal = in_array( $resource_key, array( 'items', 'authors', 'users', 'contents_entries' ), true );
		if ( ! $internal ) {
			if ( ! array_key_exists( 'query', $params ) || ! is_string( $params['query'] ) || '' === trim( $params['query'] ) ) {
				return $this->invalid_arguments( 'library_search resource=' . $resource_key . ' requires a nonempty params.query string.' );
			}
			return $params;
		}

		$has_term  = array_key_exists( 'term', $params );
		$has_query = array_key_exists( 'query', $params );
		if ( ! $has_term && ! $has_query ) {
			// A person alone is a question: in another language the title differs.
			if ( 'contents_entries' === $resource_key && array_key_exists( 'author_id', $params ) ) {
				return $params;
			}
			return $this->invalid_arguments( 'library_search resource=' . $resource_key . ' requires a nonempty params.term string; params.query is accepted only as an internal compatibility alias.' );
		}

		if ( $has_term && ( ! is_string( $params['term'] ) || '' === trim( $params['term'] ) ) ) {
			return $this->invalid_arguments( 'library_search resource=' . $resource_key . ' requires params.term to be a nonempty string.' );
		}
		if ( $has_query && ( ! is_string( $params['query'] ) || '' === trim( $params['query'] ) ) ) {
			return $this->invalid_arguments( 'library_search resource=' . $resource_key . ' requires the internal params.query alias to be a nonempty string.' );
		}

		$term = $has_term ? trim( $params['term'] ) : trim( $params['query'] );
		if ( $has_term && $has_query && trim( $params['query'] ) !== $term ) {
			return $this->invalid_arguments( 'library_search resource=' . $resource_key . ' received conflicting params.term and params.query values.' );
		}

		$params['term'] = $term;
		unset( $params['query'] );
		return $params;
	}

	/**
	 * Validate options that are owned by the MCP read boundary rather than by
	 * the delegated REST operation. A full/omitted response is deliberately
	 * represented by null so the existing result is unchanged.
	 *
	 * @param string                 $tool      Tool name.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return array<array-key,mixed>|null|WP_Error
	 */
	private function validate_read_tool_options( $tool, $arguments ) {
		if ( 'library_toc' === $tool ) {
			if ( array_key_exists( 'filters', $arguments ) ) {
				return $this->invalid_arguments( 'Top-level filters are not supported by library_toc.' );
			}
			$action = $this->mcp_selector( $arguments['action'] ?? '' );
			if ( ! array_key_exists( 'response', $arguments ) ) {
				return in_array( $action, array( 'replace_draft', 'publish' ), true )
					? array(
						'mode'        => 'compact',
						'toc_summary' => true,
					)
					: null;
			}

			$response = $arguments['response'];
			if ( ! is_array( $response ) ) {
				return $this->invalid_arguments( 'library_toc response must be an object with mode=full or mode=compact.' );
			}
			$unknown = array_diff( array_keys( $response ), array( 'mode' ) );
			if ( ! empty( $unknown ) ) {
				return $this->invalid_arguments( 'library_toc response may contain only mode.' );
			}
			if ( ! isset( $response['mode'] ) || ! is_string( $response['mode'] ) || ! in_array( $response['mode'], array( 'full', 'compact' ), true ) ) {
				return $this->invalid_arguments( 'library_toc response.mode must be full or compact.' );
			}
			return 'compact' === $response['mode'] ? array(
				'mode'        => 'compact',
				'toc_summary' => true,
			) : null;
		}

		$is_read_tool = in_array( $tool, array( 'library_get', 'library_list', 'library_search' ), true );
		// A new issue answers with a receipt that may be shortened, as a read may.
		$is_issue = 'library_create' === $tool && 'periodical_issue' === $this->mcp_selector( $arguments['resource'] ?? '' );
		if ( ! $is_read_tool && ! $is_issue ) {
			if ( array_key_exists( 'response', $arguments ) ) {
				return $this->invalid_arguments( 'The response option is supported only by library_get, library_list, and library_search.' );
			}
			if ( array_key_exists( 'filters', $arguments ) ) {
				return $this->invalid_arguments( 'Top-level filters are supported only for library_list resource=items.' );
			}
			return null;
		}

		if ( array_key_exists( 'filters', $arguments ) && ( 'library_list' !== $tool || 'items' !== $this->mcp_selector( $arguments['resource'] ?? '' ) ) ) {
			return $this->invalid_arguments( 'Top-level filters are supported only for library_list resource=items.' );
		}

		$resource_key = $this->mcp_selector( $arguments['resource'] ?? '' );
		if ( ! array_key_exists( 'response', $arguments ) ) {
			// The whole receipt of a new issue names what was taken over.
			if ( $is_issue ) {
				return null;
			}
			// Read tools return compact projections by default. Editable item
			// reads keep the complete form-save payload because callers submit
			// it back as a complete update.
			if ( 'library_get' === $tool && 'item_edit' === $resource_key ) {
				return null;
			}
			$fields = $this->compact_fields_for_resource( $tool, $resource_key );
			return null === $fields ? null : array(
				'mode'   => 'compact',
				'fields' => $fields,
			);
		}

		$response = $arguments['response'];
		if ( ! is_array( $response ) ) {
			return $this->invalid_arguments( 'response must be an object with mode=full or mode=compact.' );
		}
		$unknown = array_diff( array_keys( $response ), array( 'mode', 'fields' ) );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'response may contain only mode and fields.' );
		}
		if ( ! isset( $response['mode'] ) || ! is_string( $response['mode'] ) || ! in_array( $response['mode'], array( 'full', 'compact' ), true ) ) {
			return $this->invalid_arguments( 'response.mode must be full or compact.' );
		}
		if ( 'full' === $response['mode'] ) {
			if ( array_key_exists( 'fields', $response ) ) {
				return $this->invalid_arguments( 'response.fields requires response.mode=compact.' );
			}
			return null;
		}

		if ( array_key_exists( 'fields', $response ) ) {
			$fields = $response['fields'];
			if ( ! is_array( $fields ) || count( $fields ) < 1 || count( $fields ) > 32 ) {
				return $this->invalid_arguments( 'response.fields must contain 1 to 32 unique top-level names.' );
			}
			$seen = array();
			foreach ( $fields as $field ) {
				if ( ! is_string( $field ) || 1 !== preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $field ) || isset( $seen[ $field ] ) ) {
					return $this->invalid_arguments( 'response.fields must contain unique conservative top-level names without nested selectors.' );
				}
				$seen[ $field ] = true;
			}
			$fields = array_values( $fields );
		} else {
			$fields = $this->compact_fields_for_resource( $tool, $resource_key );
			if ( null === $fields ) {
				return null;
			}
		}

		return array(
			'mode'   => 'compact',
			'fields' => $fields,
		);
	}

	/**
	 * The list filter boundary is intentionally narrower than the REST
	 * controller's general query surface. Filters are merged only after this
	 * exact allow-list and type check succeeds.
	 *
	 * @param mixed                  $filters Top-level MCP filters value.
	 * @param array<array-key,mixed> $params  Existing REST params.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function validate_item_list_filters( $filters, $params ) {
		if ( ! is_array( $filters ) ) {
			return $this->invalid_arguments( 'filters must be an object.' );
		}

		$allowed = array(
			'author',
			'submitter',
			'type',
			'content_category',
			'tags',
			'language',
			'lang',
			'content_language',
			'available_in',
			'is_recommendation',
			'search',
			'search_in',
			'include',
			'collections',
			'bibliographic_author_ids',
		);
		$unknown = array_diff( array_keys( $filters ), $allowed );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'filters contains an unsupported item filter.' );
		}

		foreach ( $filters as $key => $value ) {
			if ( array_key_exists( $key, $params ) ) {
				return $this->invalid_arguments( 'A filter cannot be supplied in both filters and params: ' . $key );
			}
		}

		$string_keys = array( 'author', 'type', 'content_category', 'tags', 'language', 'lang', 'content_language', 'available_in', 'search', 'search_in', 'collections' );
		foreach ( $string_keys as $key ) {
			if ( array_key_exists( $key, $filters ) && ! is_string( $filters[ $key ] ) ) {
				return $this->invalid_arguments( 'Item filter ' . $key . ' must be a scalar string.' );
			}
		}

		if ( array_key_exists( 'search_in', $filters ) && ! in_array( $filters['search_in'], array( 'all', 'title', 'description', 'author' ), true ) ) {
			return $this->invalid_arguments( 'Item filter search_in must be all, title, description, or author.' );
		}

		if ( array_key_exists( 'submitter', $filters ) && ( ! $this->is_positive_integer_value( $filters['submitter'] ) ) ) {
			return $this->invalid_arguments( 'Item filter submitter must be a positive WordPress user ID.' );
		}

		if ( array_key_exists( 'is_recommendation', $filters ) && ! $this->is_boolean_scalar( $filters['is_recommendation'] ) ) {
			return $this->invalid_arguments( 'Item filter is_recommendation must be a boolean scalar.' );
		}

		foreach ( array( 'include', 'bibliographic_author_ids' ) as $key ) {
			if ( ! array_key_exists( $key, $filters ) ) {
				continue;
			}
			if ( ! is_array( $filters[ $key ] ) ) {
				return $this->invalid_arguments( 'Item filter ' . $key . ' must be an array of positive integer IDs.' );
			}
			if ( 'bibliographic_author_ids' === $key && ( count( $filters[ $key ] ) < 1 || count( $filters[ $key ] ) > 100 ) ) {
				return $this->invalid_arguments( 'bibliographic_author_ids must contain 1 to 100 unique positive integer IDs.' );
			}
			$seen = array();
			foreach ( $filters[ $key ] as $value ) {
				if ( ! is_int( $value ) || $value < 1 || isset( $seen[ $value ] ) ) {
					return $this->invalid_arguments( 'Item filter ' . $key . ' must contain unique positive integer IDs.' );
				}
				$seen[ $value ] = true;
			}
		}

		return $filters;
	}

	/**
	 * Checks whether a value is a positive integer.
	 *
	 * @param mixed $value Value to check.
	 * @return bool
	 */
	private function is_positive_integer_value( $value ) {
		return is_int( $value ) && $value > 0;
	}

	/**
	 * Checks whether a scalar uses an accepted boolean representation.
	 *
	 * @param mixed $value Value to check.
	 * @return bool
	 */
	private function is_boolean_scalar( $value ) {
		return is_bool( $value ) || ( is_int( $value ) && in_array( $value, array( 0, 1 ), true ) ) || ( is_string( $value ) && in_array( strtolower( $value ), array( '0', '1', 'true', 'false' ), true ) );
	}

	/**
	 * Returns the explicit compact field allowlist for one readable tool resource.
	 *
	 * A null return means no allowlist is registered; callers keep the full
	 * response rather than silently projecting every field away.
	 *
	 * @param mixed $tool MCP tool name.
	 * @param mixed $resource_key Resource variant.
	 * @return list<string>|null
	 */
	private function compact_fields_for_resource( $tool, $resource_key ) {
		if ( 'library_create' === $tool && 'periodical_issue' === $resource_key ) {
			return array( 'created', 'dry_run', 'issue', 'version_id', 'same_number' );
		}
		if ( 'library_get' === $tool ) {
			$resources = array(
				'capabilities'         => array( 'contract_version', 'tool_schema_hash', 'features' ),
				'doctor'               => array( 'looked_at', 'complete', 'files_as_of', 'checks', 'check', 'group', 'total', 'page', 'pages', 'rows' ),
				'bibliography'         => array( 'item_id', 'expected_revision', 'relations', 'provenance', 'language_codes', 'rights', 'translation_group_id' ),
				'document_resource'    => array( 'item_id', 'title', 'language_codes', 'edition_label', 'contributors', 'provenance', 'rights', 'permalink', 'metadata_only', 'versions', 'related_items' ),
				'item_edit'            => array( 'id', 'slug', 'title', 'description', 'item_author', 'language_code', 'status', 'visibility', 'content_revision', 'access_level', 'is_unlisted', 'rights' ),
				'item'                 => array( 'id', 'slug', 'title', 'description', 'item_author', 'language_code', 'status', 'visibility', 'content_revision', 'rights' ),
				'item_by_slug'         => array( 'id', 'slug', 'title', 'description', 'item_author', 'language_code', 'status', 'visibility', 'content_revision', 'rights' ),
				'item_sharing'         => array( 'visibility', 'sharing_token', 'shared_users', 'content_revision', 'can_issue_secret_link' ),
				'item_localizations'   => array( 'item_id', 'source_language', 'source_hash', 'content_revision', 'localizations' ),
				'media_variants'       => array( 'item_id', 'content_revision', 'media_tracks' ),
				'author'               => array( 'id', 'slug', 'name', 'bio', 'author_type', 'entity_type', 'photo_url', 'permalink', 'certainty', 'certainty_note', 'identifiers' ),
				'collection'           => array( 'id', 'slug', 'title', 'description', 'visibility', 'parent_id', 'bp_group_id', 'display_mode', 'term_id', 'type', 'permalink', 'items' ),
				'collection_by_slug'   => array( 'id', 'slug', 'title', 'description', 'visibility', 'parent_id', 'bp_group_id', 'display_mode', 'term_id', 'type', 'permalink', 'items' ),
				'collection_sharing'   => array( 'id', 'visibility', 'sharing_token', 'shared_users' ),
				'reader_version'       => array( 'asset_url', 'format', 'item', 'version', 'available_versions', 'recordings', 'audio', 'toc' ),
				'user_settings'        => array( 'profile_visibility', 'profile_sharing_token' ),
				'quick_filters'        => array( 'schema_version', 'revision', 'enabled', 'filters' ),
				'item_file_trash'      => array( 'item_id', 'content_revision', 'entries', 'limit', 'offset' ),
				'highlights'           => array( 'settings', 'items' ),
			);
			return $resources[ $resource_key ] ?? null;
		}
		if ( 'library_list' === $tool ) {
			$resources = array(
				'items'            => array( 'id', 'slug', 'title', 'description', 'item_author', 'language_code', 'status', 'visibility' ),
				'shared_items'     => array( 'id', 'slug', 'title', 'description', 'item_author', 'language_code', 'status', 'visibility' ),
				'content_languages'=> array( 'code', 'name', 'label', 'english_name', 'native_name', 'locale', 'enabled' ),
				'authors'          => array( 'id', 'slug', 'name', 'bio', 'author_type', 'entity_type', 'photo_url', 'permalink', 'certainty', 'certainty_note', 'identifiers' ),
				'collections'      => array( 'id', 'slug', 'title', 'description', 'visibility', 'parent_id', 'bp_group_id', 'display_mode', 'term_id', 'type', 'permalink', 'items' ),
				'shared_collections'=> array( 'id', 'slug', 'title', 'description', 'visibility', 'parent_id', 'bp_group_id', 'display_mode', 'term_id', 'type', 'permalink' ),
				'taxonomies'       => array( 'slug', 'name' ),
				'terms'            => array( 'id', 'name', 'slug', 'description', 'parent', 'item_count', 'media_type', 'allowed_formats', 'allowed_roles', 'is_subsidiary', 'show_in_catalogue', 'logical_archetype' ),
				'comments'         => array( 'id', 'item_id', 'item_title', 'item_slug', 'changed', 'version', 'user_id', 'parent_id', 'content', 'type', 'status', 'date_created', 'rating', 'author_name', 'author_avatar_url', 'date_formatted', 'children', 'comments', 'total', 'page', 'per_page' ),
				'reading_progress' => array( 'id', 'user_id', 'item_id', 'version_id', 'format', 'locator', 'progress_percent', 'last_read_at', 'created_at', 'updated_at', 'updated_at_epoch', 'item', 'version' ),
				'annotations'      => array( 'id', 'user_id', 'item_id', 'version_id', 'format', 'annotation_type', 'locator', 'selected_text', 'note', 'color', 'citation_text', 'tags', 'visibility', 'sort_key', 'created_at', 'updated_at', 'item' ),
				'digest'           => array( 'id', 'title', 'type', 'permalink', 'date_created', 'author_text', 'thumbnail_url', 'description', 'is_recommendation' ),
				'user_bookmarks'   => array( 'id' ),
				'editions'         => array( 'total', 'page', 'pages', 'rows' ),
			);
			return $resources[ $resource_key ] ?? null;
		}
		if ( 'library_search' === $tool ) {
			$resources = array(
				'items'    => array( 'id', 'label', 'value', 'title', 'name', 'description', 'item_author', 'language_code', 'status', 'visibility', 'url' ),
				'authors'  => array( 'id', 'label', 'name', 'value', 'author_type', 'slug', 'photo_url', 'bio', 'network_user_id' ),
				'users'    => array( 'id', 'label', 'value', 'avatar' ),
				'books'    => array( 'title', 'author_names', 'author', 'year', 'publication_date', 'isbn10', 'isbn13', 'thumbnail_url', 'infoLink', 'source', 'publisher', 'description', 'page_count', 'language', 'isbn', 'provider' ),
				'articles' => array( 'openalex_id', 'title', 'author_names', 'author', 'journal', 'volume', 'issue', 'pages', 'year', 'doi' ),
				'contents_entries' => array( 'entries', 'total', 'page', 'pages', 'complete' ),
			);
			return $resources[ $resource_key ] ?? null;
		}
		return null;
	}

	/**
	 * Projects REST read data onto its allowed fields.
	 *
	 * @param mixed $data REST response data.
	 * @param mixed $fields Allowed response fields.
	 * @param mixed $tool MCP tool name for wrapper-aware projection.
	 * @param mixed $resource_key Resolved resource variant for container-aware projection.
	 * @return mixed
	 */
	private function project_read_data( $data, $fields, $tool = '', $resource_key = '' ) {
		if ( is_object( $data ) ) {
			$data = get_object_vars( $data );
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}

		if ( $this->is_list_array( $data ) ) {
			return $this->project_read_collection( $data, $fields );
		}

		if ( 'library_get' === $tool || ( array_key_exists( 'id', $data ) && ! is_array( $data['id'] ) ) ) {
			$data = $this->project_read_record( $data, $fields );
		}

		foreach ( array( 'results', 'items', 'data', 'books', 'articles', 'languages', 'comments' ) as $container ) {
			if ( ! array_key_exists( $container, $data ) || ! is_array( $data[ $container ] ) ) {
				continue;
			}
			$container_fields = $this->compact_fields_for_container( $tool, $container, $resource_key );
			if ( 'library_get' === $tool && null === $container_fields ) {
				// The wrapper projection already decided this container.
				continue;
			}
			$container_fields   = null === $container_fields ? $fields : $container_fields;
			$data[ $container ] = $this->is_list_array( $data[ $container ] )
				? $this->project_read_collection( $data[ $container ], $container_fields )
				: $this->project_read_record( $data[ $container ], $container_fields );
			return $data;
		}

		return $this->project_read_record( $data, $fields );
	}

	/**
	 * Return the compact field allowlist for records nested in one container.
	 *
	 * A null return means the container carries the wrapper's own payload and
	 * the caller's field list applies unchanged.
	 *
	 * @param string $tool         MCP tool name.
	 * @param string $container    Container key.
	 * @param string $resource_key Resolved resource variant.
	 * @return list<string>|null
	 */
	private function compact_fields_for_container( $tool, $container, $resource_key ) {
		if ( 'library_get' !== $tool || 'items' !== $container ) {
			return null;
		}
		// Only these two resources nest records under items; every other
		// container keeps whatever the wrapper projection left.
		if ( 'collection' === $resource_key ) {
			return $this->compact_fields_for_resource( 'library_get', 'item' );
		}
		if ( 'highlights' === $resource_key ) {
			return array_merge(
				$this->compact_fields_for_resource( 'library_get', 'item' ),
				array( 'is_highlighted', 'highlight_unavailable', 'capabilities' )
			);
		}
		return null;
	}

	/**
	 * Projects each record in a REST read collection.
	 *
	 * @param mixed $records REST response records.
	 * @param mixed $fields Allowed response fields.
	 * @return array<array-key,mixed>
	 */
	private function project_read_collection( $records, $fields ) {
		foreach ( $records as $index => $record ) {
			if ( is_object( $record ) ) {
				$record = get_object_vars( $record );
			}
			if ( is_array( $record ) ) {
				$records[ $index ] = $this->project_read_record( $record, $fields );
			}
		}
		return $records;
	}

	/**
	 * Projects one REST record onto its allowed fields.
	 *
	 * @param mixed $record REST response record.
	 * @param mixed $fields Allowed response fields.
	 * @return array<array-key,mixed>
	 */
	private function project_read_record( $record, $fields ) {
		foreach ( array_keys( $record ) as $key ) {
			if ( ! in_array( $key, $fields, true ) ) {
				unset( $record[ $key ] );
			}
		}
		return $record;
	}

	/**
	 * Checks whether an array has sequential integer keys.
	 *
	 * @param mixed $value Value to check.
	 * @return bool
	 */
	private function is_list_array( $value ) {
		$index = 0;
		foreach ( array_keys( $value ) as $key ) {
			if ( $index !== $key ) {
				return false;
			}
			++$index;
		}
		return true;
	}

	/**
	 * Resolves a resource-specific REST ensure operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_ensure_operation( $resource_key, $arguments, $params ) {
		if ( 'network_author' !== $resource_key ) {
			return $this->invalid_arguments( 'Unknown library_ensure resource.' );
		}

		return $this->operation_with_id( 'POST', '/authors/ensure-network-user/%d', $arguments, $params );
	}

	/**
	 * Resolves a resource-specific REST create operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_create_operation( $resource_key, $arguments, $params, $data ) {
		switch ( $resource_key ) {
			case 'item':
				$projection_guard = free_library_assert_item_library_writable( (object) $data );
				if ( is_wp_error( $projection_guard ) ) {
					return $projection_guard;
				}
				return $this->operation( 'POST', '/items', $params, $data );
			case 'localization':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				$prepared = $this->prepare_mcp_localization_write( $arguments, $data );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				$data                  = $prepared['data'];
				$data['language_code'] = $prepared['target_language'];
				return $this->operation_with_id( 'POST', '/items/%d/localizations', $arguments, $params, $data, 'mcp' );
			case 'author':
				return $this->operation( 'POST', '/authors', $params, $data );
			case 'collection':
				return $this->operation( 'POST', '/collections', $params, $data );
			case 'term':
				$data = $this->normalize_term_data( $data, 'add' );
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				return $this->operation_with_taxonomy( 'POST', '/taxonomies/%s/terms', $arguments, $params, $data );
			case 'comment':
				return $this->operation( 'POST', '/comments', $params, $data );
			case 'annotation':
				return $this->operation( 'POST', '/reader/annotations', $params, $data );
			case 'book_import':
				return $this->operation( 'POST', '/searches/books/import', $params, $data );
			case 'item_share':
				return $this->operation_with_id( 'POST', '/items/%d/share', $arguments, $params, $data );
			case 'collection_share':
				return $this->operation_with_id( 'POST', '/collections/%d/share', $arguments, $params, $data );
			case 'periodical_issue':
				return $this->resolve_periodical_issue_operation( $data );
			default:
				return $this->invalid_arguments( 'Unknown library_create resource.' );
		}
	}

	/**
	 * A new issue of a periodical. Only the keys and their types are checked
	 * here, so that a refusal can name the key; the route holds the rules.
	 *
	 * @param array<array-key,mixed> $data Request data.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_periodical_issue_operation( $data ) {
		$types = array(
			'periodical_id'     => 'a positive integer',
			'key'               => 'a string',
			'date'              => 'a string',
			'volume'            => 'a string',
			'number'            => 'a string',
			'title'             => 'a string',
			'description'       => 'a string',
			'publisher'         => 'a string',
			'issn'              => 'a string',
			'language_code'     => 'a string',
			'status'            => 'draft or publish',
			'version_id'        => 'a positive integer',
			'allow_same_number' => 'a boolean',
		);
		foreach ( $data as $name => $value ) {
			if ( ! isset( $types[ $name ] ) ) {
				return $this->invalid_arguments( 'library_create periodical_issue does not take data.' . $name . '.' );
			}
			switch ( $types[ $name ] ) {
				case 'a positive integer':
					$valid = is_int( $value ) && $value > 0;
					break;
				case 'a boolean':
					$valid = is_bool( $value );
					break;
				case 'draft or publish':
					$valid = 'draft' === $value || 'publish' === $value;
					break;
				default:
					$valid = is_string( $value );
			}
			if ( ! $valid ) {
				return $this->invalid_arguments( 'data.' . $name . ' must be ' . $types[ $name ] . '.' );
			}
		}
		if ( ! isset( $data['periodical_id'] ) ) {
			return $this->invalid_arguments( 'data.periodical_id is required.' );
		}
		$periodical_id = (int) $data['periodical_id'];
		unset( $data['periodical_id'] );
		return $this->operation( 'POST', sprintf( '/items/%d/issues', $periodical_id ), array(), $data );
	}

	/**
	 * Resolves a resource-specific REST update operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_update_operation( $resource_key, $arguments, $params, $data ) {
		switch ( $resource_key ) {
			case 'item_highlight':
				$validated = $this->validate_highlight_write_arguments( $resource_key, $arguments, $data );
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}
				return $this->operation_with_id( 'POST', '/items/%d/highlight', $arguments, array(), $data );
			case 'highlight_settings':
				$validated = $this->validate_highlight_write_arguments( $resource_key, $arguments, $data );
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}
				return $this->operation( 'POST', '/highlights/settings', array(), $data );
			case 'item_patch':
				$params_check = $this->validate_item_command_params( $arguments );
				if ( is_wp_error( $params_check ) ) {
					return $params_check;
				}
				if ( ! class_exists( 'Free_Library_Item_Command_Service' ) ) {
					return $this->invalid_arguments( 'The item_patch command is unavailable.' );
				}
				$normalized = Free_Library_Item_Command_Service::normalize_patch( $data );
				if ( is_wp_error( $normalized ) ) {
					return $normalized;
				}
				return $this->operation_with_id( 'PATCH', '/items/%d', $arguments, array(), $normalized );
			case 'item_relations':
				$params_check = $this->validate_item_command_params( $arguments );
				if ( is_wp_error( $params_check ) ) {
					return $params_check;
				}
				if ( ! class_exists( 'Free_Library_Item_Command_Service' ) ) {
					return $this->invalid_arguments( 'The item_relations command is unavailable.' );
				}
				$normalized = Free_Library_Item_Command_Service::normalize_relations( $data );
				if ( is_wp_error( $normalized ) ) {
					return $normalized;
				}
				return $this->operation_with_id( 'POST', '/items/%d/relations', $arguments, array(), $normalized );
			case 'item_activity':
				$params_check = $this->validate_item_command_params( $arguments );
				if ( is_wp_error( $params_check ) ) {
					return $params_check;
				}
				if ( ! class_exists( 'Free_Library_Item_Activity_Command' ) ) {
					return $this->invalid_arguments( 'The item_activity command is unavailable.' );
				}
				$normalized = Free_Library_Item_Activity_Command::normalize( $data );
				if ( is_wp_error( $normalized ) ) {
					return $normalized;
				}
				return $this->operation_with_id( 'POST', '/items/%d/activity', $arguments, array(), $normalized );
			case 'bibliography':
				$params_check = $this->validate_item_command_params( $arguments );
				if ( is_wp_error( $params_check ) ) {
					return $params_check;
				}
				if ( ! is_array( $data ) || ! isset( $data['expected_revision'] ) || ! is_int( $data['expected_revision'] ) || $data['expected_revision'] < 1 ) {
					return $this->invalid_arguments( 'bibliography requires a current positive integer expected_revision.' );
				}
				if ( array_diff( array_keys( $data ), array( 'expected_revision', 'relations', 'provenance', 'language_codes', 'rights' ) ) ) {
					return $this->invalid_arguments( 'bibliography contains an unsupported field.' );
				}
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				return $this->operation_with_id( 'PATCH', '/items/%d/bibliography', $arguments, array(), $data );
			case 'item':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				return $this->operation_with_id( 'PUT', '/items/%d', $arguments, $params, $data );
			case 'localization':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				$prepared = $this->prepare_mcp_localization_write( $arguments, $data );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				$data = $prepared['data'];
				return $this->operation_with_id_and_language( 'PATCH', '/items/%d/localizations/%s', $arguments, $params, $data, 'mcp' );
			case 'localization_transition':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				$prepared = $this->prepare_mcp_localization_write( $arguments, $data );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				$data = $prepared['data'];
				return $this->operation_with_id_and_language( 'POST', '/items/%d/localizations/%s/transition', $arguments, $params, $data, 'mcp' );
			case 'localization_unpublish':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				$prepared = $this->prepare_mcp_localization_write( $arguments, $data );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				$data = $prepared['data'];
				return $this->operation_with_id_and_language( 'POST', '/items/%d/localizations/%s/unpublish', $arguments, $params, $data, 'mcp' );
			case 'media_variant':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				return $this->operation_with_item_and_version( 'PATCH', '/items/%d/media-variants/%d', $arguments, $params, $data );
			case 'items_bulk':
				return new WP_Error(
					'item_bulk_workflow_retired',
					__( 'The bulk text item workflow has been retired. Use revisioned item relation commands for categories and the complete item edit form for tags.', 'free-library' ),
					array( 'status' => 410 )
				);
			case 'item_order':
				$writable = $this->assert_mcp_item_order_writable( $data );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				return $this->operation( 'POST', '/items/reorder', $params, $data );
			case 'quick_filters':
				if ( ! is_array( $data ) || ! isset( $data['expected_revision'] ) || ! is_string( $data['expected_revision'] )
					|| 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $data['expected_revision'] ) || ! isset( $data['filters'] ) || ! is_array( $data['filters'] ) || ! array_is_list( $data['filters'] )
					|| ! array_key_exists( 'enabled', $data ) || ! is_bool( $data['enabled'] )
					|| ( array_key_exists( 'expected_user_id', $data ) && ( ! is_int( $data['expected_user_id'] ) || $data['expected_user_id'] <= 0 ) ) ) {
					return $this->invalid_arguments( 'quick_filters requires expected_revision, the complete filters list and boolean enabled; expected_user_id must be a positive native integer when supplied.' );
				}
				return $this->operation( 'POST', '/quick-filters', $params, $data );
			case 'author':
				return $this->operation_with_slug( 'PUT', '/authors/%s', $arguments, $params, $data );
			case 'author_merge':
				return $this->operation( 'POST', '/authors/merge', $params, $data );
			case 'collection':
				if ( array_key_exists( 'item_ids', $data ) ) {
					return new WP_Error(
						'collection_membership_replacement_retired',
						'Collection membership replacement is retired. Use explicit add_item_ids and remove_item_ids.',
						array( 'status' => 410 )
					);
				}
				return $this->operation_with_id( 'PUT', '/collections/%d', $arguments, $params, $data );
			case 'collection_membership':
				$unknown = array_diff( array_keys( $arguments ), array( 'resource', 'id', 'params', 'data', 'dry_run' ) );
				if ( ! empty( $unknown ) ) {
					return $this->invalid_arguments( 'collection_membership contains an unsupported top-level argument.' );
				}
				if ( ! isset( $arguments['id'] ) || ! is_int( $arguments['id'] ) || $arguments['id'] < 1 ) {
					return $this->invalid_arguments( 'collection_membership requires a positive integer id.' );
				}
				$params_check = $this->validate_item_command_params( $arguments );
				if ( is_wp_error( $params_check ) ) {
					return $params_check;
				}
				if ( ! class_exists( 'Free_Library_Collection_Membership_Service' ) ) {
					return $this->invalid_arguments( 'The collection_membership command is unavailable.' );
				}
				$normalized = Free_Library_Collection_Membership_Service::normalize( $data );
				if ( is_wp_error( $normalized ) ) {
					return $normalized;
				}
				return $this->operation_with_id( 'PATCH', '/collections/%d/items', $arguments, array(), $normalized );
			case 'term':
				$data = $this->normalize_term_data( $data, 'edit' );
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				return $this->operation_with_taxonomy_and_id( 'PUT', '/taxonomies/%s/terms/%d', $arguments, $params, $data );
			case 'terms_bulk':
				return $this->operation_with_taxonomy( 'POST', '/taxonomies/%s/bulk-add', $arguments, $params, $data );
			case 'comment':
				return $this->operation_with_id( 'PUT', '/comments/%d', $arguments, $params, $data );
			case 'reading_progress':
				return $this->operation( 'PUT', '/reader/progress', $params, $data );
			case 'annotation':
				return $this->operation_with_id( 'PUT', '/reader/annotations/%d', $arguments, $params, $data );
			case 'user_settings':
				return $this->operation( 'POST', '/users/me/settings', $params, $data );
			case 'bookmark':
				if (
					! isset( $arguments['id'] ) || ! is_int( $arguments['id'] ) || $arguments['id'] <= 0
					|| ( array_key_exists( 'params', $arguments ) && ( ! is_array( $arguments['params'] ) || array() !== $arguments['params'] ) )
					|| ! is_array( $data ) || array( 'is_bookmarked' ) !== array_keys( $data ) || ! is_bool( $data['is_bookmarked'] )
				) {
					return $this->invalid_arguments( 'bookmark requires a positive integer id, an exact boolean data.is_bookmarked and no query parameters.' );
				}
				return $this->operation_with_id( 'PUT', '/users/me/bookmarks/%d', $arguments, array(), $data );
			case 'moderation_approve':
				return $this->operation_with_id( 'POST', '/moderation/submissions/%d/approve', $arguments, $params, $data );
			case 'moderation_reject':
				return $this->operation_with_id( 'POST', '/moderation/submissions/%d/reject', $arguments, $params, $data );
			case 'comment_approve':
				if ( ! is_string( $data['version'] ?? null ) ) {
					return $this->invalid_arguments( 'data.version is required: the version of the comment as it was listed.' );
				}
				// An id in the query or the body would win over the one in the path.
				return $this->operation_with_id( 'POST', '/comments/%d/approve', $arguments, array(), array( 'version' => $data['version'] ) );
			default:
				return $this->invalid_arguments( 'Unknown library_update resource.' );
		}
	}

	/**
	 * Validate the two closed homepage-highlight mutation envelopes.
	 *
	 * These checks intentionally live beside operation resolution because the
	 * MCP JSON Schema is descriptive and WordPress REST must never be reached
	 * with an ignored ID, query parameter, or unknown top-level field.
	 *
	 * @param string                 $resource_key Resource variant.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @param mixed                  $data Request body.
	 * @return true|WP_Error
	 */
	private function validate_highlight_write_arguments( $resource_key, $arguments, $data ) {
		$allowed = array( 'resource', 'id', 'slug', 'data', 'params', 'dry_run' );
		$unknown = array_diff( array_keys( $arguments ), $allowed );
		if ( ! empty( $unknown ) ) {
			return $this->invalid_arguments( 'Homepage highlight writes contain an unsupported top-level argument.' );
		}
		if ( array_key_exists( 'params', $arguments ) ) {
			if ( ! is_array( $arguments['params'] ) || ! empty( $arguments['params'] ) ) {
				return $this->invalid_arguments( 'Homepage highlight writes do not accept query parameters.' );
			}
		}
		if ( ! is_array( $data ) ) {
			return $this->invalid_arguments( 'Homepage highlight writes require a data object.' );
		}

		if ( 'item_highlight' === $resource_key ) {
			if ( ! array_key_exists( 'id', $arguments ) || ! is_int( $arguments['id'] ) || $arguments['id'] < 1 ) {
				return $this->invalid_arguments( 'item_highlight requires a positive integer id.' );
			}
			if ( array_key_exists( 'slug', $arguments ) ) {
				return $this->invalid_arguments( 'item_highlight does not accept slug.' );
			}
			if ( array( 'highlighted' ) !== array_keys( $data ) || ! is_bool( $data['highlighted'] ) ) {
				return $this->invalid_arguments( 'item_highlight data must contain only a boolean highlighted field.' );
			}
			return true;
		}

		if ( 'highlight_settings' === $resource_key ) {
			if ( array_key_exists( 'id', $arguments ) || array_key_exists( 'slug', $arguments ) || empty( $data ) ) {
				return $this->invalid_arguments( 'highlight_settings requires a nonempty partial data object and does not accept id or slug.' );
			}
			$unknown_data = array_diff( array_keys( $data ), array( 'enabled', 'mode', 'limit' ) );
			if ( ! empty( $unknown_data ) ) {
				return $this->invalid_arguments( 'highlight_settings data accepts only enabled, mode, and limit.' );
			}
			if ( array_key_exists( 'enabled', $data ) && ! is_bool( $data['enabled'] ) ) {
				return $this->invalid_arguments( 'highlight_settings data.enabled must be a boolean.' );
			}
			if ( array_key_exists( 'mode', $data ) && ( ! is_string( $data['mode'] ) || ! in_array( $data['mode'], array( 'carousel', 'cards' ), true ) ) ) {
				return $this->invalid_arguments( 'highlight_settings data.mode must be carousel or cards.' );
			}
			if ( array_key_exists( 'limit', $data ) && ( ! is_int( $data['limit'] ) || $data['limit'] < 1 || $data['limit'] > 24 ) ) {
				return $this->invalid_arguments( 'highlight_settings data.limit must be an integer from 1 through 24.' );
			}
			return true;
		}

		return $this->invalid_arguments( 'Unknown homepage highlight resource.' );
	}

	/**
	 * Explicit item commands carry their complete payload in `data`.
	 *
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return true|WP_Error
	 */
	private function validate_item_command_params( $arguments ) {
		if ( ! isset( $arguments['id'] ) || ! is_int( $arguments['id'] ) || $arguments['id'] < 1 ) {
			return $this->invalid_arguments( 'Explicit item commands require a positive integer id.' );
		}
		if ( array_key_exists( 'params', $arguments ) && ! is_array( $arguments['params'] ) ) {
			return $this->invalid_arguments( 'Explicit item commands do not accept a params query object.' );
		}
		if ( ! empty( $arguments['params'] ) ) {
			return $this->invalid_arguments( 'Explicit item commands do not accept query parameters; use data for the revision-bound command payload.' );
		}
		return true;
	}

	/**
	 * Resolves a resource-specific REST delete operation.
	 *
	 * @param mixed $resource_key Resource variant.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_delete_operation( $resource_key, $arguments, $params, $data ) {
		switch ( $resource_key ) {
			case 'item':
				$writable = $this->assert_mcp_item_writable( $arguments );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				$params['force'] = true;
				return $this->operation_with_id( 'DELETE', '/items/%d', $arguments, $params, $data );
			case 'author':
				return $this->operation_with_slug( 'DELETE', '/authors/%s', $arguments, $params, $data );
			case 'collection':
				return $this->operation_with_id( 'DELETE', '/collections/%d', $arguments, $params, $data );
			case 'term':
				return $this->operation_with_taxonomy_and_id( 'DELETE', '/taxonomies/%s/terms/%d', $arguments, $params, $data );
			case 'comment':
				return $this->operation_with_id( 'DELETE', '/comments/%d', $arguments, $params, $data );
			case 'annotation':
				return $this->operation_with_id( 'DELETE', '/reader/annotations/%d', $arguments, $params, $data );
			case 'item_share':
				return $this->operation_with_id( 'DELETE', '/items/%d/share', $arguments, $params, $data );
			case 'collection_share':
				return $this->operation_with_id( 'DELETE', '/collections/%d/share', $arguments, $params, $data );
			default:
				return $this->invalid_arguments( 'Unknown library_delete resource.' );
		}
	}

	/**
	 * Enforce the machine-translation guard before REST dispatch.
	 *
	 * The source language is an MCP assertion, not a REST write field, so it is
	 * consumed here. Provenance is derived from the authenticated transport and
	 * can never be selected by the caller.
	 *
	 * @param array<array-key, mixed> $arguments MCP localization arguments.
	 * @param array<array-key, mixed> $data Localization request body.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function prepare_mcp_localization_write( array $arguments, array $data ) {
		$item_id    = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		$raw_source = isset( $arguments['source_language'] ) && is_string( $arguments['source_language'] ) ? trim( $arguments['source_language'] ) : '';
		$raw_target = isset( $arguments['language'] ) && is_string( $arguments['language'] ) ? trim( $arguments['language'] ) : '';
		if ( ! $item_id || ! $this->is_explicit_bcp47( $raw_source ) || ! $this->is_explicit_bcp47( $raw_target ) ) {
			return $this->invalid_arguments( 'Localization writes require a positive item id plus explicit source_language and target language BCP 47 tags.' );
		}

		$source = free_library_normalize_language_code( $raw_source, 'und' );
		$target = free_library_normalize_language_code( $raw_target, 'und' );
		if ( 'und' === $source || 'und' === $target || $source === $target ) {
			return $this->invalid_arguments( 'source_language and target language must be valid, distinct BCP 47 tags.' );
		}
		if ( empty( $data['source_hash'] ) || ! is_string( $data['source_hash'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $data['source_hash'] ) ) {
			return $this->invalid_arguments( 'Localization writes require the current 64-character source_hash.' );
		}
		if ( ! isset( $data['expected_revision'] ) || ! is_numeric( $data['expected_revision'] ) || (int) $data['expected_revision'] < 1 ) {
			return $this->invalid_arguments( 'Localization writes and review transitions require a positive expected_revision.' );
		}

		$localizations = new Free_Library_Localization_Service();
		$item          = $localizations->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error( 'free_library_mcp_item_not_found', 'The localization source item does not exist.', array( 'status' => 404 ) );
		}

		$canonical_source = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $canonical_source || $canonical_source !== $source ) {
			return new WP_Error( 'free_library_mcp_source_language_mismatch', 'source_language does not match the item\'s current canonical language.', array( 'status' => 409 ) );
		}
		$current_hash = $localizations->get_source_hash( $item );
		if ( ! hash_equals( $current_hash, $data['source_hash'] ) ) {
			return new WP_Error( 'free_library_mcp_source_hash_mismatch', 'source_hash no longer matches the canonical item. Read it again before translating or reviewing.', array( 'status' => 409 ) );
		}

		unset( $data['source_language'] );
		$data['provenance'] = 'mcp';
		return array(
			'source_language' => $source,
			'target_language' => $target,
			'data'            => $data,
		);
	}

	/**
	 * Checks whether a language value has an explicit BCP 47 form.
	 *
	 * @param mixed $language Language tag.
	 * @return bool
	 */
	private function is_explicit_bcp47( $language ) {
		return is_string( $language )
			&& strlen( $language ) <= 35
			&& (bool) preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $language );
	}

	/**
	 * Checks whether an MCP item mutation is allowed.
	 *
	 * @param array<array-key, mixed> $arguments MCP tool arguments.
	 * @return true|WP_Error
	 */
	private function assert_mcp_item_writable( array $arguments ) {
		$item_id = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		if ( ! $item_id ) {
			return $this->invalid_arguments( 'A positive item id is required.' );
		}
		return free_library_assert_item_library_writable( $item_id );
	}

	/**
	 * Checks whether each ordered item is writable.
	 *
	 * @param array<array-key, mixed> $data Request data value.
	 * @return true|WP_Error
	 */
	private function assert_mcp_item_order_writable( array $data ) {
		$items = $data['items'] ?? array();
		if ( ! is_array( $items ) || empty( $items ) ) {
			return $this->invalid_arguments( 'item_order requires an items array.' );
		}
		foreach ( $items as $item ) {
			$item    = (array) $item;
			$item_id = isset( $item['id'] ) && $this->is_positive_integer_value( $item['id'] ) ? (int) $item['id'] : 0;
			if ( ! $item_id ) {
				return $this->invalid_arguments( 'Every ordered item requires a positive id.' );
			}
			$writable = free_library_assert_item_library_writable( $item_id );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
		}
		return true;
	}

	/**
	 * Resolves a library upload action to a REST operation.
	 *
	 * @param mixed $action Action name.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_upload_operation( $action, $params, $data ) {
		$routes = array(
			'file_upload_url'         => array( 'POST', '/uploads/sent-files' ),
			'gdrive_upload_url'       => array( 'POST', '/uploads/gdrive-url' ),
			'youtube_upload_url'      => array( 'POST', '/uploads/youtube-url' ),
			'process_gdrive_file'     => array( 'POST', '/uploads/process-gdrive-file' ),
			'generate_previews'       => array( 'POST', '/uploads/previews' ),
			'cleanup_previews'        => array( 'DELETE', '/uploads/previews' ),
			'generate_item_pdf_cover' => array( 'POST', '/uploads/item-pdf-cover' ),
		);

		if ( in_array( $action, Free_Library_MCP_Operation_Manifest::file_actions(), true ) ) {
			return $this->resolve_item_file_operation( $action, $params, $data );
		}

		if ( ! isset( $routes[ $action ] ) ) {
			return $this->invalid_arguments( 'Unknown library_upload action.' );
		}

		if ( 'file_upload_url' === $action ) {
			if ( array_diff( array_keys( $data ), array( 'file_name', 'file_size', 'sha256', 'auto_select_cover' ) ) || ! is_string( $data['file_name'] ?? null ) || ! is_int( $data['file_size'] ?? null )
				|| ( isset( $data['sha256'] ) && ! is_string( $data['sha256'] ) ) || ( isset( $data['auto_select_cover'] ) && ! is_bool( $data['auto_select_cover'] ) ) ) {
				return $this->invalid_arguments( 'file_upload_url takes data.file_name, data.file_size in bytes, and if wanted data.sha256 and data.auto_select_cover.' );
			}
		}

		if ( 'gdrive_upload_url' === $action ) {
			$file_name = isset( $data['file_name'] ) && is_string( $data['file_name'] ) ? trim( $data['file_name'] ) : '';
			$file_type = isset( $data['file_type'] ) && is_string( $data['file_type'] ) ? trim( $data['file_type'] ) : '';
			$file_size = isset( $data['file_size'] ) && $this->is_positive_integer_value( $data['file_size'] ) ? (int) $data['file_size'] : 0;
			if ( '' === $file_name || '' === $file_type || $file_size < 1 ) {
				return $this->invalid_arguments( 'gdrive_upload_url requires data.file_name, data.file_type, and a positive data.file_size.' );
			}
		}

		if ( 'process_gdrive_file' === $action ) {
			$gdrive_id      = isset( $data['gdrive_id'] ) && is_string( $data['gdrive_id'] ) ? trim( $data['gdrive_id'] ) : '';
			$staged_file_id = isset( $data['staged_file_id'] ) && $this->is_positive_integer_value( $data['staged_file_id'] ) ? (int) $data['staged_file_id'] : 0;
			if ( '' === $gdrive_id || $staged_file_id < 1 ) {
				return $this->invalid_arguments( 'process_gdrive_file requires data.gdrive_id and the positive data.staged_file_id returned by staging.' );
			}
		}

		if ( 'generate_item_pdf_cover' === $action ) {
			$allowed = array( 'item_id', 'version_id', 'expected_revision' );
			if ( array_diff( array_keys( $data ), $allowed ) ) {
				return $this->invalid_arguments( 'generate_item_pdf_cover data may contain only item_id, version_id, and expected_revision.' );
			}
			foreach ( $allowed as $key ) {
				if ( ! array_key_exists( $key, $data ) || ! is_int( $data[ $key ] ) || $data[ $key ] < 1 ) {
					return $this->invalid_arguments( 'generate_item_pdf_cover requires positive integer item_id, version_id, and expected_revision.' );
				}
			}
		}

		return $this->operation( $routes[ $action ][0], $routes[ $action ][1], $params, $data );
	}

	/**
	 * Validate the optional transport acknowledgment marker on file commands.
	 *
	 * @param array<array-key,mixed> $data File-command data payload.
	 * @return bool|WP_Error True when acknowledged, false when absent, or an invalid-arguments error.
	 */
	private function file_command_acknowledgment( array $data ) {
		$legacy_present = array_key_exists( 'iarf_mcp_live_change_authorized', $data );
		$neutral_present = array_key_exists( 'live_change_authorized', $data );
		if ( $legacy_present && ! is_bool( $data['iarf_mcp_live_change_authorized'] ) ) {
			return $this->invalid_arguments( 'data.iarf_mcp_live_change_authorized must be a boolean when supplied.' );
		}
		if ( $neutral_present && ! is_bool( $data['live_change_authorized'] ) ) {
			return $this->invalid_arguments( 'data.live_change_authorized must be a boolean when supplied.' );
		}
		if ( $legacy_present && $neutral_present && $data['iarf_mcp_live_change_authorized'] !== $data['live_change_authorized'] ) {
			return $this->invalid_arguments( 'data.live_change_authorized and data.iarf_mcp_live_change_authorized must agree when both are supplied.' );
		}
		if ( $legacy_present ) {
			return $data['iarf_mcp_live_change_authorized'];
		}
		if ( $neutral_present ) {
			return $data['live_change_authorized'];
		}
		return false;
	}

	/**
	 * Resolve the bounded existing-item file commands to their exact REST routes.
	 *
	 * Transport checks (closed data envelope, positive integer routing IDs, no
	 * query-parameter overrides) live here; field-level normalization is
	 * delegated to the shared Free_Library_Item_File_Service normalizers so MCP
	 * can never drift from the canonical command contract. The routing item_id
	 * is embedded in the path and never forwarded in the body. When the core
	 * command service is unavailable the action fails closed before dispatch.
	 *
	 * @param string $action File command action.
	 * @param mixed  $params Query parameters.
	 * @param mixed  $data   Request body.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_item_file_operation( $action, $params, $data ) {
		if ( ! is_array( $data ) ) {
			return $this->invalid_arguments( 'library_upload file commands require a data object.' );
		}
		if ( ! empty( $params ) ) {
			return $this->invalid_arguments( 'library_upload file commands do not accept query parameters; use data for the revision-bound command payload.' );
		}

		if ( 'cancel_staged_file' === $action ) {
			if ( array_diff( array_keys( $data ), array( 'staged_file_id' ) ) ) {
				return $this->invalid_arguments( 'cancel_staged_file data may contain only staged_file_id.' );
			}
			$staged_file_id = isset( $data['staged_file_id'] ) && $this->is_positive_integer_value( $data['staged_file_id'] ) ? (int) $data['staged_file_id'] : 0;
			if ( $staged_file_id < 1 ) {
				return $this->invalid_arguments( 'cancel_staged_file requires the positive data.staged_file_id returned by staging.' );
			}
			return $this->operation( 'DELETE', '/uploads/staged-file/' . $staged_file_id, array(), array() );
		}

		if ( ! isset( $data['item_id'] ) || ! is_int( $data['item_id'] ) || $data['item_id'] < 1 ) {
			return $this->invalid_arguments( 'library_upload file commands require a positive integer data.item_id for route resolution.' );
		}
		$item_id = $data['item_id'];
		unset( $data['item_id'] );

		// Transport-only acknowledgment marker. Execution requires it to be true;
		// previews and dry runs ignore it. Both the neutral and legacy aliases are
		// stripped here so normalizers and REST never see an unknown field.
		$ack = $this->file_command_acknowledgment( $data );
		if ( is_wp_error( $ack ) ) {
			return $ack;
		}
		unset( $data['live_change_authorized'], $data['iarf_mcp_live_change_authorized'] );

		if ( 'attach_edition' === $action || 'publish_edition' === $action ) {
			return $this->resolve_edition_operation( $action, $item_id, $data );
		}

		if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
			return $this->invalid_arguments( 'The ' . $action . ' command is unavailable.' );
		}

		$commands = array(
			'rename_item_file'    => array( 'normalize_rename', 'rename' ),
			'replace_item_pdf'    => array( 'normalize_replace', 'replace-pdf' ),
			'rollback_item_pdf'   => array( 'normalize_rollback', 'rollback-pdf' ),
			'attach_staged_epub'  => array( 'normalize_attach_epub', 'attach-epub' ),
			'trash_item_file'     => array( 'normalize_trash', 'trash' ),
			'restore_item_file'   => array( 'normalize_restore', 'restore' ),
			'purge_item_file'     => array( 'normalize_purge', 'purge' ),
			'replace_item_epub'   => array( 'normalize_replace_epub', 'replace-epub' ),
			'rollback_item_epub'  => array( 'normalize_rollback', 'rollback-epub' ),
			'withdraw_item_file'  => array( 'normalize_withdraw', 'withdraw' ),
			'reinstate_item_file' => array( 'normalize_reinstate', 'reinstate' ),
		);
		if ( ! isset( $commands[ $action ] ) || ! method_exists( 'Free_Library_Item_File_Service', $commands[ $action ][0] ) ) {
			return $this->invalid_arguments( 'The ' . $action . ' command is unavailable.' );
		}
		$normalized = call_user_func( array( 'Free_Library_Item_File_Service', $commands[ $action ][0] ), $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return $this->operation( 'POST', '/items/' . $item_id . '/files/' . $commands[ $action ][1], array(), $normalized );
	}

	/**
	 * Resolve the commands of editions made by machine. The body goes to REST as
	 * it came; it is checked here so that a wrong one is refused before that.
	 *
	 * @param string                 $action  attach_edition or publish_edition.
	 * @param int                    $item_id Item.
	 * @param array<array-key,mixed> $data    Body without the routing fields.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function resolve_edition_operation( string $action, int $item_id, array $data ) {
		if ( ! class_exists( 'Free_Library_Edition_Service' ) ) {
			return $this->invalid_arguments( 'The ' . $action . ' command is unavailable.' );
		}
		$path = '/items/' . $item_id . '/editions';
		if ( 'publish_edition' === $action ) {
			if ( ! is_int( $data['version_id'] ?? null ) || $data['version_id'] < 1 ) {
				return $this->invalid_arguments( 'publish_edition requires a positive integer data.version_id for route resolution.' );
			}
			$path .= '/' . $data['version_id'] . '/publish';
			unset( $data['version_id'] );
			$checked = Free_Library_Edition_Service::normalize_publish( $data );
		} else {
			$checked = Free_Library_Edition_Service::normalize_attach( $data );
		}
		return is_wp_error( $checked ) ? $checked : $this->operation( 'POST', $path, array(), $data );
	}

	/**
	 * What an edition command would meet, without reading any file.
	 *
	 * @param string $action attach_edition or publish_edition.
	 * @param mixed  $data   Tool data, already admitted by resolve_edition_operation().
	 * @return array<string,mixed>|WP_Error
	 */
	private function preview_edition_command( string $action, $data ) {
		$data    = is_array( $data ) ? $data : array();
		$item_id = (int) ( $data['item_id'] ?? 0 );
		$version = (int) ( $data['version_id'] ?? 0 );
		unset( $data['item_id'], $data['live_change_authorized'], $data['iarf_mcp_live_change_authorized'] );
		$service = new Free_Library_Edition_Service();
		$actor   = (int) $this->resolve_actor_id();
		if ( 'attach_edition' === $action ) {
			return $service->preview_attach( $item_id, $data, $actor );
		}
		unset( $data['version_id'] );
		return $service->publish( $item_id, $version, $data, $actor, true );
	}

	/**
	 * Builds a REST operation definition.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>
	 */
	private function operation( $method, $path, $params = array(), $data = array() ) {
		return array(
			'method' => $method,
			'path'   => '/' . $this->namespace . $path,
			'params' => $params,
			'data'   => $data,
		);
	}

	/**
	 * Keep MCP term writes on the same canonical/legacy input contract as REST.
	 *
	 * @param mixed  $data   Term payload.
	 * @param string $action  Contract action (`add` or `edit`).
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function normalize_term_data( $data, $action ) {
		$normalized = Free_Library_Term_Input_Contract::normalize( $data, $action );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		// The shared contract validates and canonicalizes the fields for the
		// boundary, while REST remains the one place that performs the actual
		// unslash/decode/sanitize pass. Returning the caller's raw values here
		// avoids applying that text normalization twice. Alias-only mapping
		// keeps the body canonical for both live dispatch and preview.
		$canonical = is_array( $data ) ? $data : array();
		foreach ( array(
			'name'        => 'term_name',
			'description' => 'term_description',
			'parent'      => 'term_parent',
		) as $field => $alias ) {
			if ( ! array_key_exists( $field, $canonical ) && array_key_exists( $alias, $canonical ) ) {
				$canonical[ $field ] = $canonical[ $alias ];
			}
			unset( $canonical[ $alias ] );
		}
		return $canonical;
	}

	/**
	 * Builds a REST operation with a positive numeric identifier.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @param mixed $channel Server-side write channel, when the operation is a localization write.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function operation_with_id( $method, $path, $arguments, $params = array(), $data = array(), $channel = null ) {
		$id = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		if ( ! $id ) {
			return $this->invalid_arguments( 'A positive id is required for this resource.' );
		}
		$operation = $this->operation( $method, sprintf( $path, $id ), $params, $data );
		if ( null !== $channel ) {
			$operation['channel'] = $channel;
		}
		return $operation;
	}

	/**
	 * Builds a REST operation with a sanitized slug.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function operation_with_slug( $method, $path, $arguments, $params = array(), $data = array() ) {
		$slug = isset( $arguments['slug'] ) ? sanitize_title( $arguments['slug'] ) : '';
		if ( '' === $slug ) {
			return $this->invalid_arguments( 'A slug is required for this resource.' );
		}
		return $this->operation( $method, sprintf( $path, rawurlencode( $slug ) ), $params, $data );
	}

	/**
	 * Builds a REST operation with an item ID and language.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @param mixed $channel Server-side write channel, when the operation is a localization write.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function operation_with_id_and_language( $method, $path, $arguments, $params = array(), $data = array(), $channel = null ) {
		$id       = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		$language = free_library_normalize_language_code( $arguments['language'] ?? ( $data['language_code'] ?? '' ), 'und' );
		if ( ! $id || 'und' === $language ) {
			return $this->invalid_arguments( 'A positive item id and explicit target language are required.' );
		}
		$operation = $this->operation( $method, sprintf( $path, $id, rawurlencode( $language ) ), $params, $data );
		if ( null !== $channel ) {
			$operation['channel'] = $channel;
		}
		return $operation;
	}

	/**
	 * Builds a REST operation with item and version IDs.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function operation_with_item_and_version( $method, $path, $arguments, $params = array(), $data = array() ) {
		$id         = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		$version_id = isset( $arguments['version_id'] ) && $this->is_positive_integer_value( $arguments['version_id'] ) ? (int) $arguments['version_id'] : 0;
		if ( ! $id || ! $version_id ) {
			return $this->invalid_arguments( 'Positive item id and version_id values are required.' );
		}
		return $this->operation( $method, sprintf( $path, $id, $version_id ), $params, $data );
	}

	/**
	 * Builds a REST operation with a validated taxonomy.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function operation_with_taxonomy( $method, $path, $arguments, $params = array(), $data = array() ) {
		$taxonomy = isset( $arguments['taxonomy'] ) ? sanitize_key( $arguments['taxonomy'] ) : '';
		if ( ! in_array( $taxonomy, array( 'type', 'content_category', 'collection_type' ), true ) ) {
			return $this->invalid_arguments( 'taxonomy must be type, content_category, or collection_type.' );
		}
		return $this->operation( $method, sprintf( $path, rawurlencode( $taxonomy ) ), $params, $data );
	}

	/**
	 * Builds a REST operation with a taxonomy and record ID.
	 *
	 * @param mixed $method REST method.
	 * @param mixed $path REST route template.
	 * @param mixed $arguments MCP tool arguments.
	 * @param mixed $params REST query parameters.
	 * @param mixed $data Request data value.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function operation_with_taxonomy_and_id( $method, $path, $arguments, $params = array(), $data = array() ) {
		$taxonomy = isset( $arguments['taxonomy'] ) ? sanitize_key( $arguments['taxonomy'] ) : '';
		$id       = isset( $arguments['id'] ) && $this->is_positive_integer_value( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		if ( ! in_array( $taxonomy, array( 'type', 'content_category', 'collection_type' ), true ) || ! $id ) {
			return $this->invalid_arguments( 'A valid taxonomy and positive id are required.' );
		}
		return $this->operation( $method, sprintf( $path, rawurlencode( $taxonomy ), $id ), $params, $data );
	}

	/**
	 * Dispatch through the existing REST server to retain all validation and permissions.
	 *
	 * @param array<array-key,mixed> $operation Operation definition.
	 * @param bool                   $preview Validate the native boundary without its handler.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function dispatch_rest_operation( $operation, $preview = false, bool $raw = false ) {
		$request = new WP_REST_Request( $operation['method'], $operation['path'] );
		$request->set_query_params( $operation['params'] );
		if ( 'GET' !== $operation['method'] && ! empty( $operation['data'] ) ) {
			$body = wp_json_encode( $operation['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $body ) ) {
				$failure = array(
					'code'    => 'free_library_mcp_request_encode_failed',
					'message' => 'The library request could not be encoded.',
				);
				return $raw ? array( 'status' => 500, 'data' => $failure ) : $this->tool_result( 500, $failure, array(), true );
			}
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( $body );
		}

		$adapter  = Free_Library_MCP_Connect_Adapter::instance();
		$dispatch = static function () use ( $adapter, $request, $preview ) {
			return $preview ? $adapter->preview_native( $request ) : $adapter->dispatch_native( $request );
		};
		$channel  = isset( $operation['channel'] ) && is_string( $operation['channel'] ) ? $operation['channel'] : null;
		// A file that arrives meanwhile was brought by an agent.
		$response = Free_Library_Origins::by_agent( null === $channel ? $dispatch : static fn() => Free_Library_Localization_Service::with_write_channel( $channel, $dispatch ) );
		$response = Free_Library_MCP_Tool_Result::normalize_native_response( $response );
		$status   = (int) $response->get_status();
		$headers  = Free_Library_MCP_Tool_Result::safe_response_headers( $response->get_headers() );

		$data = $response->get_data();
		if ( $status < 400 && ! $preview ) {
			$data = $this->complete_delegated_upload( $data );
			if ( is_wp_error( $data ) ) {
				if ( $raw ) {
					return array( 'status' => 500, 'data' => array( 'code' => $data->get_error_code(), 'message' => $data->get_error_message() ) );
				}
				return $this->tool_error_result( $data );
			}
		}
		if ( $status < 400 && ! $preview && array_key_exists( 'contribution_entries', $operation ) ) {
			$data = $this->project_contributions( $data, $operation['contribution_entries'] );
		}
		if ( $status < 400 && isset( $operation['projection'] ) ) {
			if ( ! empty( $operation['projection']['toc_summary'] ) ) {
				$data = $this->project_toc_summary( $data );
			} else {
				$data = $this->project_read_data( $data, $operation['projection']['fields'], $operation['projection_tool'] ?? '', $operation['projection_resource'] ?? '' );
				if ( 'contents_entries' === ( $operation['projection_resource'] ?? '' ) && is_array( $data ) && isset( $data['entries'] ) ) {
					$data['entries'] = $this->compact_contents_entries( $data['entries'] );
				}
			}
			$headers_meta               = empty( $headers ) ? array() : array( 'headers' => $headers );
			$headers_meta['projection'] = $operation['projection'];
		} else {
			$headers_meta = empty( $headers ) ? array() : array( 'headers' => $headers );
		}

		$mutation = 'GET' !== strtoupper( (string) $operation['method'] );
		if ( $raw ) {
			return array(
				'status'   => $status,
				'data'     => $data,
				'mutation' => $mutation,
			);
		}
		return $this->tool_result(
			$status,
			$data,
			$headers_meta,
			$status >= 400,
			$mutation
		);
	}

	/**
	 * Projects a table-of-contents response onto its summary fields.
	 *
	 * @param mixed $data REST table-of-contents response.
	 * @return mixed
	 */
	private function project_toc_summary( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		$summary = array();
		foreach ( array( 'version_id', 'item_id', 'content_revision', 'state' ) as $field ) {
			if ( array_key_exists( $field, $data ) ) {
				$summary[ $field ] = $data[ $field ];
			}
		}
		foreach ( array(
			'draft'     => false,
			'published' => true,
		) as $field => $published ) {
			$summary[ $field ] = array_key_exists( $field, $data )
				? $this->project_toc_snapshot( $data[ $field ], $published )
				: null;
		}
		foreach ( array( 'draft_stale', 'published_stale', 'can_publish' ) as $field ) {
			if ( array_key_exists( $field, $data ) ) {
				$summary[ $field ] = $data[ $field ];
			}
		}
		return $summary;
	}

	/**
	 * Projects a table-of-contents snapshot onto summary fields.
	 *
	 * @param mixed $snapshot Table-of-contents snapshot.
	 * @param mixed $published Whether the snapshot is published.
	 * @return mixed
	 */
	private function project_toc_snapshot( $snapshot, $published ) {
		if ( null === $snapshot ) {
			return null;
		}
		if ( ! is_array( $snapshot ) ) {
			return null;
		}

		$summary = array();
		if ( array_key_exists( 'source_kind', $snapshot ) ) {
			$summary['source_kind'] = $snapshot['source_kind'];
		}
		$timestamp = $published ? 'published_at' : 'updated_at';
		if ( array_key_exists( $timestamp, $snapshot ) ) {
			$summary[ $timestamp ] = $snapshot[ $timestamp ];
		}
		$summary['entry_count']   = $this->count_toc_entries_for_summary( $snapshot['entries'] ?? null );
		$warnings                 = array_key_exists( 'warnings', $snapshot ) ? $snapshot['warnings'] : array();
		$summary['warning_count'] = is_array( $warnings ) && count( $warnings ) <= 64 ? count( $warnings ) : null;
		if ( ! $published ) {
			$summary['warnings'] = is_array( $warnings ) && count( $warnings ) <= 64 ? $warnings : null;
		}
		return $summary;
	}

	/**
	 * Counts bounded table-of-contents entries.
	 *
	 * @param mixed $entries Table-of-contents entry tree.
	 * @param mixed $depth Current nesting depth.
	 * @return int|null
	 */
	private function count_toc_entries_for_summary( $entries, $depth = 1 ) {
		if ( ! is_array( $entries ) || ! $this->is_list_array( $entries ) || $depth > 8 ) {
			return null;
		}

		$count = 0;
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				return null;
			}
			++$count;
			if ( $count > 512 ) {
				return null;
			}
			if ( ! array_key_exists( 'children', $entry ) ) {
				continue;
			}
			if ( ! is_array( $entry['children'] ) ) {
				return null;
			}
			if ( empty( $entry['children'] ) ) {
				continue;
			}
			$child_count = $this->count_toc_entries_for_summary( $entry['children'], $depth + 1 );
			if ( null === $child_count ) {
				return null;
			}
			$count += $child_count;
			if ( $count > 512 ) {
				return null;
			}
		}
		return $count;
	}

	/**
	 * Converts an operation error to an MCP tool result.
	 *
	 * @param mixed $error Operation error value.
	 * @return array<array-key,mixed>
	 */
	private function tool_error_result( $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
		if ( $this->data_only_tool_result ) {
			return $this->tool_result(
				$status,
				array(
					'error'   => $error->get_error_code(),
					'message' => $error->get_error_message(),
					'status'  => $status,
				),
				array(),
				true
			);
		}
		$answer = array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		);
		// Which value is wrong, when the command says so: an agent has no form to look at.
		if ( is_array( $data ) && isset( $data['field'] ) && is_string( $data['field'] ) ) {
			$answer['field'] = $data['field'];
		}
		return $this->tool_result( $status, $answer, array(), true );
	}

	/**
	 * Build one delegation-denial tool result.
	 *
	 * The OAuth step-up challenge rides on this tool's results exactly as it
	 * does on every other tool's, including the data-only translation-run shape.
	 *
	 * @param Free_Library_MCP_Connect_Denial $denial    Classified refusal.
	 * @param bool                            $data_only Whether this invocation returns one data-only text part.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	protected function denial_result( Free_Library_MCP_Connect_Denial $denial, bool $data_only ): array {
		$oauth_active = null !== Free_Library_OAuth_Context::current();
		if ( $data_only ) {
			$result = Free_Library_MCP_Tool_Result::encode_data_only(
				$denial->status,
				array(
					'error'   => 'free_library_mcp_authorization_required',
					'message' => $denial->getMessage(),
					'status'  => $denial->status,
				),
				true,
				$oauth_active,
				$this->allow_sharing_credentials
			);
		} else {
			$result = Free_Library_MCP_Tool_Result::encode(
				$denial->status,
				array(
					'code'    => 'free_library_mcp_authorization_required',
					'message' => $denial->getMessage(),
				),
				array(),
				true,
				$oauth_active,
				$this->allow_sharing_credentials
			);
		}
		if ( null !== $denial->challenge ) {
			$result['_meta'] = array( 'mcp/www_authenticate' => array( $denial->challenge ) );
		}
		return $result;
	}

	/**
	 * Dispatch one operation and answer with one data-only text part.
	 *
	 * @param array<array-key,mixed> $operation Resolved operation, with an optional `answer` that shortens a success.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function run_data_only_operation( array $operation ): array {
		$raw  = $this->dispatch_rest_operation( $operation, false, true );
		$data = $raw['data'];
		if ( (int) $raw['status'] < 400 && ! empty( $operation['picture'] ) && is_string( $data ) ) {
			return Free_Library_MCP_Tool_Result::bounded( Free_Library_MCP_Source_Tools::image( $data ) );
		}
		if ( (int) $raw['status'] < 400 && isset( $operation['answer'] ) ) {
			$data = call_user_func( $operation['answer'], $data );
			if ( $data instanceof WP_Error ) {
				$detail        = (array) $data->get_error_data();
				$raw['status'] = (int) ( $detail['status'] ?? 500 );
				$data          = array(
					'code'    => (string) $data->get_error_code(),
					'message' => $data->get_error_message(),
					'data'    => $detail,
				);
			}
		}
		return $this->data_only_result( (int) $raw['status'], $data, ! empty( $raw['mutation'] ) );
	}

	/**
	 * Build one data-only translation-run result from a REST status and body.
	 *
	 * An error keeps the bounded detail the run service attached to its WP_Error
	 * so a caller can act on field, reasons, counts, retry_at or next_action without
	 * parsing prose.
	 *
	 * @param int   $status   REST status code.
	 * @param mixed $data     REST reply body.
	 * @param bool  $mutation Whether the native operation can change state.
	 * @return array<array-key,mixed> MCP CallToolResult.
	 */
	private function data_only_result( int $status, $data, bool $mutation = false ) {
		if ( $status >= 400 ) {
			$error  = is_array( $data ) ? $data : array();
			$report = array(
				'error'   => is_string( $error['code'] ?? null ) ? $error['code'] : 'free_library_mcp_execution_error',
				'message' => is_string( $error['message'] ?? null ) ? $error['message'] : 'The operation failed.',
				'status'  => $status,
			);
			$detail = is_array( $error['data'] ?? null ) ? $error['data'] : array();
			foreach ( array( 'field', 'reasons', 'counts', 'retry_at', 'next_action' ) as $key ) {
				if ( array_key_exists( $key, $detail ) ) {
					$report[ $key ] = $detail[ $key ];
				}
			}
			$data = $report;
		}
		return $this->tool_result( $status, $data, array(), $status >= 400, $mutation );
	}

	/**
	 * Builds the structured MCP tool result using this invocation's admitted flags.
	 *
	 * @param mixed $status REST status code.
	 * @param mixed $data Request data value.
	 * @param mixed $meta Tool result metadata.
	 * @param mixed $is_error Whether the result represents an error.
	 * @param bool  $mutation Whether the native operation can change state.
	 * @return array<array-key,mixed>
	 */
	private function tool_result( $status, $data, $meta = array(), $is_error = false, bool $mutation = false ) {
		$oauth_active = null !== Free_Library_OAuth_Context::current();
		if ( $this->data_only_tool_result ) {
			return Free_Library_MCP_Tool_Result::encode_data_only( $status, $data, $is_error, $oauth_active, $this->allow_sharing_credentials, $mutation );
		}
		return Free_Library_MCP_Tool_Result::encode( $status, $data, $meta, $is_error, $oauth_active, $this->allow_sharing_credentials, $mutation );
	}

	/**
	 * Add the wire-only fields required by the modern protocol revision.
	 *
	 * Legacy responses intentionally remain byte-compatible with the existing
	 * result shapes. This method is called only after a request has passed the
	 * modern per-request validation envelope.
	 *
	 * @param mixed  $response Response to decorate or pass through.
	 * @param string $method   JSON-RPC method.
	 * @return mixed Decorated response or the original pass-through value.
	 */
	private function modernize_response( $response, $method ) {
		if ( ! is_a( $response, 'WP_REST_Response' ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) || ! isset( $data['result'] ) || ( ! is_array( $data['result'] ) && ! is_object( $data['result'] ) ) ) {
			return $response;
		}

		if ( is_object( $data['result'] ) ) {
			$result = get_object_vars( $data['result'] );
		} else {
			$result = $data['result'];
		}

		if ( ! isset( $result['resultType'] ) ) {
			$result['resultType'] = 'complete';
		}

		$result_meta                                       = isset( $result['_meta'] ) && is_array( $result['_meta'] )
			? $result['_meta']
			: array();
		$result_meta['io.modelcontextprotocol/serverInfo'] = $this->get_server_info();
		$result['_meta']                                   = $result_meta;

		if ( in_array( $method, array( 'tools/list', 'resources/list', 'resources/read', 'resources/templates/list', 'prompts/list' ), true ) ) {
			$result['ttlMs']      = null === Free_Library_OAuth_Context::current() ? self::MODERN_CACHE_TTL_MS : 0;
			$result['cacheScope'] = 'private';
		}

		$data['result'] = $result;
		return new WP_REST_Response( $data, $response->get_status(), $response->get_headers() );
	}

	/**
	 * Returns the MCP server identity and version metadata.
	 *
	 * @return array<array-key,mixed>
	 */
	private function get_server_info() {
		return array(
			'name'    => 'free-library',
			'title'   => 'Library',
			'version' => defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : 'unknown',
		);
	}

	/**
	 * Return the independent MCP contract identity and finite capability set.
	 *
	 * The hash covers the complete static tool definition set, so the passive
	 * translation-run option and its per-actor listing never change it. An OAuth
	 * session's scope projection is part of the advertised definitions and
	 * therefore part of the hash. Plugin version and response cache state are
	 * not separate hash inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	public function get_capability_manifest() {
		if ( $this->request_manifest_cache_active && is_array( $this->request_manifest_cache ) ) {
			return $this->request_manifest_cache;
		}
		$tools    = $this->get_schema_tools();
		$manifest = array(
			'contract_version' => self::TOOL_CONTRACT_VERSION,
			'tool_schema_hash' => $this->get_tool_schema_hash( $tools ),
			'features'         => $this->get_capability_features( $tools ),
		);
		if ( $this->request_manifest_cache_active ) {
			$this->request_manifest_cache = $manifest;
		}
		return $manifest;
	}

	/**
	 * Return metadata suitable for the protocol's namespaced `_meta` object.
	 *
	 * @return array<array-key,mixed>
	 */
	private function get_contract_meta() {
		return $this->meta_alias( 'contract', $this->get_capability_manifest() );
	}

	/**
	 * Return one metadata entry under its neutral key and retained legacy alias.
	 *
	 * The legacy-prefixed names are documented compatibility identifiers; new
	 * clients should read the neutral key.
	 *
	 * @param string $name  Key below the namespace.
	 * @param mixed  $value Metadata value.
	 * @return array<string,mixed>
	 */
	private function meta_alias( $name, $value ) {
		return array(
			'free-library/' . $name          => $value,
			'net.iarf.free-library/' . $name => $value,
		);
	}

	/**
	 * Hash a canonical JSON representation of an authoritative tool list.
	 *
	 * PHP arrays encode as JSON arrays when their keys are consecutive and as
	 * JSON objects otherwise.  Preserve that distinction, including explicit
	 * `stdClass` empty objects in schemas, while sorting object keys only.
	 *
	 * @param array<array-key,mixed> $tools Tool definitions.
	 * @return string
	 */
	private function get_tool_schema_hash( $tools ) {
		$canonical = $this->canonicalize_for_hash( $tools );
		$json      = wp_json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return hash( 'sha256', false === $json ? '' : $json );
	}

	/**
	 * Recursively canonicalize one JSON-compatible value for hashing.
	 *
	 * @param mixed $value Value to canonicalize.
	 * @return mixed
	 */
	private function canonicalize_for_hash( $value ) {
		if ( is_object( $value ) ) {
			$properties = get_object_vars( $value );
			ksort( $properties, SORT_STRING );
			$canonical = new stdClass();
			foreach ( $properties as $key => $property ) {
				$canonical->{$key} = $this->canonicalize_for_hash( $property );
			}
			return $canonical;
		}

		if ( is_array( $value ) ) {
			if ( $this->is_list_array( $value ) ) {
				$canonical = array();
				foreach ( $value as $entry ) {
					$canonical[] = $this->canonicalize_for_hash( $entry );
				}
				return $canonical;
			}

			ksort( $value, SORT_STRING );
			foreach ( $value as $key => $property ) {
				$value[ $key ] = $this->canonicalize_for_hash( $property );
			}
			return $value;
		}

		return $value;
	}

	/**
	 * Calculate the finite feature vocabulary from current tool definitions.
	 *
	 * The future command resources are checked by their exact published enum;
	 * no inferred support is advertised from implementation names or prose.
	 *
	 * @param array<array-key,mixed> $tools Tool definitions.
	 * @return array<array-key,mixed>
	 */
	private function get_capability_features( $tools ) {
		return array(
			'canonical_toc_authors'       => $this->toc_schema_has_canonical_authors( $tools ),
			'safe_item_patch'             => $this->tool_defines_resource( $tools, 'item_patch' ),
			'item_relation_commands'      => $this->tool_defines_resource( $tools, 'item_relations' ),
			'isolated_item_activity'      => $this->tool_defines_resource( $tools, 'item_activity' ) && $this->activity_tools_available(),
			'bibliographic_relations'     => $this->tool_defines_resource( $tools, 'bibliography' ),
			'document_resource_selection' => $this->tool_defines_resource( $tools, 'document_resource' ),
			'collection_shortcodes'       => in_array( 'library_shortcode', array_column( $tools, 'name' ), true ),
			'homepage_highlights'         => $this->tool_defines_resource( $tools, 'highlights' )
				&& $this->tool_defines_resource( $tools, 'item_highlight' )
				&& $this->tool_defines_resource( $tools, 'highlight_settings' ),
			'item_file_commands'          => $this->upload_schema_has_item_file_commands( $tools ),
			'epub_file_commands'          => $this->upload_schema_has_epub_attach( $tools ),
			'file_trash_commands'         => $this->upload_schema_has_file_trash_commands( $tools )
				&& $this->file_trash_service_available()
				&& $this->file_trash_routes_available(),
			'reader_file_withdrawal'      => $this->upload_schema_has_actions( $tools, array( 'withdraw_item_file', 'reinstate_item_file' ) )
				&& $this->file_withdrawal_service_available(),
			'derived_document_operations' => false,
		);
	}

	/**
	 * Check that the complete trash/restore/purge and EPUB replacement schema is published.
	 *
	 * @param mixed $tools MCP tool definitions.
	 *
	 * @return bool
	 */
	private function upload_schema_has_file_trash_commands( $tools ) {
		foreach ( $tools as $tool ) {
			if ( ! isset( $tool['name'] ) || 'library_upload' !== $tool['name'] ) {
				continue;
			}
			if ( ! isset( $tool['inputSchema']['oneOf'] ) || ! is_array( $tool['inputSchema']['oneOf'] ) ) {
				return false;
			}
			$actions = array();
			foreach ( $tool['inputSchema']['oneOf'] as $variant ) {
				$action_schema = isset( $variant['properties']['action'] ) && is_array( $variant['properties']['action'] )
					? $variant['properties']['action']
					: null;
				if ( is_array( $action_schema ) && isset( $action_schema['const'] ) && is_string( $action_schema['const'] ) ) {
					$actions[] = $action_schema['const'];
				}
			}
			foreach ( array( 'trash_item_file', 'restore_item_file', 'purge_item_file', 'replace_item_epub', 'rollback_item_epub' ) as $required ) {
				if ( ! in_array( $required, $actions, true ) ) {
					return false;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * Check that library_upload publishes every named action variant.
	 *
	 * @param mixed        $tools MCP tool definitions.
	 * @param list<string> $required Required action constants.
	 * @return bool
	 */
	private function upload_schema_has_actions( $tools, array $required ) {
		foreach ( (array) $tools as $tool ) {
			if ( ! is_array( $tool ) || 'library_upload' !== ( $tool['name'] ?? '' ) || ! isset( $tool['inputSchema']['oneOf'] ) || ! is_array( $tool['inputSchema']['oneOf'] ) ) {
				continue;
			}
			$actions = array();
			foreach ( $tool['inputSchema']['oneOf'] as $variant ) {
				$const = is_array( $variant ) ? ( $variant['properties']['action']['const'] ?? null ) : null;
				if ( is_string( $const ) ) {
					$actions[] = $const;
				}
			}
			return array() === array_diff( $required, $actions );
		}
		return false;
	}

	/**
	 * Check the reader-withdrawal normalizer, preview and execution contract.
	 *
	 * @return bool
	 */
	private function file_withdrawal_service_available() {
		if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
			return false;
		}
		foreach ( array( 'normalize_withdraw', 'preview_withdraw', 'execute_withdraw', 'normalize_reinstate', 'preview_reinstate', 'execute_reinstate' ) as $method ) {
			if ( ! method_exists( 'Free_Library_Item_File_Service', $method ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check the full normalizer, preview, and execution service contract.
	 *
	 * @return bool
	 */
	private function file_trash_service_available() {
		if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
			return false;
		}
		$required_methods = array(
			'normalize_trash',
			'preview_trash',
			'execute_trash',
			'list_trash',
			'normalize_restore',
			'preview_restore',
			'execute_restore',
			'normalize_purge',
			'preview_purge',
			'execute_purge',
			'normalize_replace',
			'preview_replace',
			'execute_replace',
			'normalize_replace_epub',
			'preview_replace_epub',
			'execute_replace_epub',
			'normalize_rollback',
			'preview_rollback_epub',
			'execute_rollback_epub',
		);
		foreach ( $required_methods as $method ) {
			if ( ! method_exists( 'Free_Library_Item_File_Service', $method ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Verify the exact REST routes exist before advertising their commands.
	 *
	 * @return bool
	 */
	private function file_trash_routes_available() {
		if ( ! function_exists( 'rest_get_server' ) ) {
			return false;
		}
		/**
		 * WordPress REST filters or globals select the server.
		 *
		 * @var mixed $server
		 */
		$server = rest_get_server();
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_routes' ) ) {
			return false;
		}
		/**
		 * REST filters provide the route collection.
		 *
		 * @var mixed $routes
		 */
		$routes = $server->get_routes();
		if ( ! is_array( $routes ) ) {
			return false;
		}
		$base            = '/' . trim( $this->namespace, '/' ) . '/items/(?P<id>[\\d]+)/files/';
		$required_routes = array(
			$base . 'trash'         => array( 'GET', 'POST' ),
			$base . 'restore'       => array( 'POST' ),
			$base . 'purge'         => array( 'POST' ),
			$base . 'replace-epub'  => array( 'POST' ),
			$base . 'rollback-epub' => array( 'POST' ),
		);
		foreach ( $required_routes as $route => $required_methods ) {
			if ( ! isset( $routes[ $route ] ) || ! is_array( $routes[ $route ] ) ) {
				return false;
			}
			$registered_methods = array();
			foreach ( $routes[ $route ] as $endpoint ) {
				if ( ! is_array( $endpoint ) || ! isset( $endpoint['methods'] ) ) {
					continue;
				}
				if ( is_string( $endpoint['methods'] ) ) {
					$registered_methods = array_merge( $registered_methods, preg_split( '/\\s*,\\s*/', $endpoint['methods'] ) );
				} elseif ( is_array( $endpoint['methods'] ) ) {
					foreach ( $endpoint['methods'] as $method => $enabled ) {
						if ( is_int( $method ) && is_string( $enabled ) ) {
							$registered_methods[] = $enabled;
						} elseif ( is_string( $method ) && $enabled ) {
							$registered_methods[] = $method;
						}
					}
				}
			}
			foreach ( $required_methods as $method ) {
				if ( ! in_array( $method, $registered_methods, true ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Check whether the current upload schema publishes all four bounded
	 * existing-item file commands by their exact action constants.
	 *
	 * @param array<array-key,mixed> $tools Tool definitions.
	 * @return bool
	 */
	private function upload_schema_has_item_file_commands( $tools ) {
		foreach ( $tools as $tool ) {
			if ( ! isset( $tool['name'] ) || 'library_upload' !== $tool['name'] ) {
				continue;
			}
			if ( ! isset( $tool['inputSchema']['oneOf'] ) || ! is_array( $tool['inputSchema']['oneOf'] ) ) {
				return false;
			}
			$actions = array();
			foreach ( $tool['inputSchema']['oneOf'] as $variant ) {
				$action_schema = isset( $variant['properties']['action'] ) && is_array( $variant['properties']['action'] )
					? $variant['properties']['action']
					: null;
				if ( is_array( $action_schema ) && isset( $action_schema['const'] ) && is_string( $action_schema['const'] ) ) {
					$actions[] = $action_schema['const'];
				}
			}
			foreach ( array( 'cancel_staged_file', 'rename_item_file', 'replace_item_pdf', 'rollback_item_pdf' ) as $required ) {
				if ( ! in_array( $required, $actions, true ) ) {
					return false;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * Check whether the current upload schema publishes the bounded EPUB
	 * attach command by its exact action constant.
	 *
	 * @param array<array-key,mixed> $tools Tool definitions.
	 * @return bool
	 */
	private function upload_schema_has_epub_attach( $tools ) {
		foreach ( $tools as $tool ) {
			if ( ! isset( $tool['name'] ) || 'library_upload' !== $tool['name'] ) {
				continue;
			}
			if ( ! isset( $tool['inputSchema']['oneOf'] ) || ! is_array( $tool['inputSchema']['oneOf'] ) ) {
				return false;
			}
			foreach ( $tool['inputSchema']['oneOf'] as $variant ) {
				$action_schema = isset( $variant['properties']['action'] ) && is_array( $variant['properties']['action'] )
					? $variant['properties']['action']
					: null;
				if ( is_array( $action_schema ) && isset( $action_schema['const'] ) && 'attach_staged_epub' === $action_schema['const'] ) {
					return true;
				}
			}
			return false;
		}
		return false;
	}

	/**
	 * Check whether a current tool schema explicitly publishes one resource.
	 *
	 * @param array<array-key,mixed> $tools    Tool definitions.
	 * @param string                 $resource_key Resource enum value.
	 * @return bool
	 */
	private function tool_defines_resource( $tools, $resource_key ) {
		foreach ( $tools as $tool ) {
			$schema          = isset( $tool['inputSchema'] ) && is_array( $tool['inputSchema'] ) ? $tool['inputSchema'] : array();
			$resource_schema = isset( $schema['properties']['resource'] ) && is_array( $schema['properties']['resource'] )
				? $schema['properties']['resource']
				: array();
			if ( isset( $resource_schema['const'] ) && $resource_key === $resource_schema['const'] ) {
				return true;
			}
			if ( isset( $resource_schema['enum'] ) && is_array( $resource_schema['enum'] ) && in_array( $resource_key, $resource_schema['enum'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check the exact current TOC schema for canonical contributor IDs.
	 *
	 * @param array<array-key,mixed> $tools Tool definitions.
	 * @return bool
	 */
	private function toc_schema_has_canonical_authors( $tools ) {
		foreach ( $tools as $tool ) {
			if ( ! isset( $tool['name'] ) || 'library_toc' !== $tool['name'] || ! isset( $tool['inputSchema']['oneOf'] ) || ! is_array( $tool['inputSchema']['oneOf'] ) ) {
				continue;
			}
			foreach ( $tool['inputSchema']['oneOf'] as $variant ) {
				$contributors = $variant['properties']['data']['properties']['entries']['items']['properties']['contributors']['items']['properties'] ?? null;
				if ( is_array( $contributors ) && isset( $contributors['author_id']['type'], $contributors['author_id']['minimum'] ) && 'integer' === $contributors['author_id']['type'] && 1 === $contributors['author_id']['minimum'] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Builds the MCP server discovery result.
	 *
	 * @return array<array-key,mixed>
	 */
	private function get_discover_result() {
		return array(
			'resultType'        => 'complete',
			'supportedVersions' => $this->modern_protocol_versions,
			'capabilities'      => array(
				'tools'     => array( 'listChanged' => false ),
				'resources' => array(
					'subscribe'   => false,
					'listChanged' => false,
				),
				'prompts'   => array( 'listChanged' => false ),
			),
			'_meta'             => array_merge(
				array( 'io.modelcontextprotocol/serverInfo' => $this->get_server_info() ),
				$this->meta_alias( 'contract', $this->get_capability_manifest() )
			),
			'instructions'      => $this->get_initialize_instructions(),
			'ttlMs'             => null === Free_Library_OAuth_Context::current() ? self::MODERN_CACHE_TTL_MS : 0,
			'cacheScope'        => 'private',
		);
	}

	/**
	 * Returns instructions included in an MCP initialize result.
	 *
	 * @return string
	 */
	private function get_initialize_instructions() {
		return 'This server manages the Library. Begin with library_get, library_list, or library_search. Before organizing books issued in parts, read free-library://catalogue/structure-guidance; published parts, editions, TOC occurrences, and scans are distinct. Use read-only library_shortcode resource=collection with a positive id to generate an embed for an existing accessible collection; display, view, width (content or 90vw), and boolean show_header are optional. It never accepts or returns share tokens, changes permissions, or publishes content; visitors still pass normal access checks. Internal library_search resources use params.term (params.query is a compatibility alias); external books/articles use params.query. Internal author matches use positive canonical IDs. To find what is missing or wrong, read library_get resource=doctor: it changes nothing; look at the item of a finding, correct it with the usual tools only if the source says so, and never merge people or invent data. library_update resource=author_merge merges records of one person and cannot be undone: look first (dry_run=true or library_preview), show the person what would change, and merge only what somebody has decided, sending the state of that look as expected_state. For homepage curation, read library_get resource=highlights (management context=edit is the MCP default), then use library_update resource=item_highlight or highlight_settings and read highlights again after each write; this registry is off by default, keeps at most 100 selections newest-first, and changes no item metadata, access, or reader annotations. For item writes, use library_update resource=item_patch for allowed metadata only, item_relations for explicit author/taxonomy/collection sets, bibliography for typed translation-source sections, or item_activity for one explicit activity publication where the host can publish activity; each requires a current positive expected_revision and has no query params. The legacy resource=item remains a complete form-save PUT contract. Use library_update resource=collection_membership with collection id and explicit add_item_ids/remove_item_ids to change direct members; metadata resource=collection rejects item_ids. A filtered collection read is never a replacement set. For version navigation use library_toc: read first, replace_draft, then publish with the exact revision; PDF targets use pdf_agent and 1-based pages, and dry_run previews writes. To take in books from folders, a Nextcloud or other storage, use library_sources, then library_source_checks to check what the scan found against the first pages, then library_source_review to correct, add and publish. Use library_translation_runs for passive metadata batches: start, translate the returned packet, submit; each start and submit hands out the next packet under `next`; a run ends as drafts, a hand-in or (for editors) a publication, and a check pass has a second model read what a model wrote. Resolve a WordPress user to a canonical public-attribution author with library_ensure resource=network_author; this does not grant LMS access. Translation work must follow free-library://translation/guidance: explicit BCP 47 source/target, source_hash and expected_revision, draft by default, review before publish, and no LMS course cloning. Compare free-library/contract contract_version and tool_schema_hash after deployment; refresh tools/list or reconnect long-lived clients when they change. Preview writes with library_preview or dry_run=true. Detailed operational guidance is at free-library://mcp/help.';
	}

	/**
	 * Builds the MCP initialize result for request parameters.
	 *
	 * @param mixed $params Initialize request parameters.
	 * @return array<array-key,mixed>
	 */
	private function get_initialize_result( $params ) {
		$requested  = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';
		$negotiated = in_array( $requested, $this->legacy_protocol_versions, true ) ? $requested : '2025-11-25';

		return array(
			'protocolVersion' => $negotiated,
			'capabilities'    => array(
				'tools'     => array( 'listChanged' => false ),
				'resources' => array(
					'subscribe'   => false,
					'listChanged' => false,
				),
				'prompts'   => array( 'listChanged' => false ),
			),
			'serverInfo'      => $this->get_server_info(),
			'instructions'    => $this->get_initialize_instructions(),
			'_meta'           => $this->get_contract_meta(),
		);
	}

	/**
	 * Returns the resources advertised by the MCP server.
	 *
	 * @return array<array-key,mixed>
	 */
	private function get_resources() {
		return array(
			array(
				'uri'         => 'free-library://api/reference',
				'name'        => 'api-reference',
				'title'       => 'Library REST API reference (REST-only)',
				'description' => 'REST-only detailed route and payload documentation; MCP tools do not require it.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://catalogue/status',
				'name'        => 'catalogue-status',
				'title'       => 'MCP and catalogue status',
				'description' => 'Endpoint, version, authentication support, current user, and exposed tool count.',
				'mimeType'    => 'application/json',
			),
			array(
				'uri'         => 'free-library://catalogue/taxonomies',
				'name'        => 'catalogue-taxonomies',
				'title'       => 'Catalogue taxonomies',
				'description' => 'Current taxonomy registry from the live library.',
				'mimeType'    => 'application/json',
			),
			array(
				'uri'         => 'free-library://mcp/help',
				'name'        => 'mcp-help',
				'title'       => 'MCP short agent guide',
				'description' => 'Tool choice, workflow rules, pitfalls and pointers to the MCP topic resources.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://mcp/setup',
				'name'        => 'mcp-setup',
				'title'       => 'MCP setup, authentication and client configuration',
				'description' => 'Protocol negotiation, OAuth and Application Passwords, and client configuration examples.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://mcp/files',
				'name'        => 'mcp-files',
				'title'       => 'MCP file and media guidance',
				'description' => 'Bounded item file commands, EPUB upload over MCP, private PDF import and attachment workflow.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://mcp/catalogue',
				'name'        => 'mcp-catalogue',
				'title'       => 'MCP catalogue, navigation and command guidance',
				'description' => 'Highlights, collection sharing, bibliographic relations, TOC, patch semantics, editorial metadata and field contracts.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://mcp/translations',
				'name'        => 'mcp-translations',
				'title'       => 'MCP translation tools guidance',
				'description' => 'MCP-specific translation-run, review, localization-write and check-run notes.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://catalogue/structure-guidance',
				'name'        => 'catalogue-structure-guidance',
				'title'       => 'Books, published parts, and digital copies',
				'description' => 'Whole/part cataloguing, combined scans, separate part records, reading order, and evidence-based completeness.',
				'mimeType'    => 'text/markdown',
			),
			array(
				'uri'         => 'free-library://translation/guidance',
				'name'        => 'translation-guidance',
				'title'       => 'Library translation and review guidance',
				'description' => 'Required locale, revision, authority, media, and review rules for human- or MCP-assisted translation.',
				'mimeType'    => 'text/markdown',
			),
		);
	}

	/**
	 * Builds a response for an MCP resource read request.
	 *
	 * @param mixed $id JSON-RPC request ID.
	 * @param mixed $params Resource read parameters.
	 * @return WP_REST_Response
	 */
	private function handle_resource_read( $id, $params ) {
		$uri   = isset( $params['uri'] ) && is_string( $params['uri'] ) ? $params['uri'] : '';
		$known = array_column( $this->get_resources(), null, 'uri' );
		if ( ! isset( $known[ $uri ] ) ) {
			return $this->jsonrpc_error( $id, -32602, 'Unknown resource URI.' );
		}
		foreach ( Free_Library_MCP_Operation_Manifest::definitions() as $operation_name => $definition ) {
			if ( 'resource' === $definition['tool'] && $uri === $definition['selector'] ) {
				Free_Library_MCP_Connect_Adapter::instance()->admit( $operation_name );
				break;
			}
		}

		$text = '';
		switch ( $uri ) {
			case 'free-library://api/reference':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'API_REFERENCE.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'API reference is unavailable.';
				break;
			case 'free-library://mcp/help':
				$path  = FREE_LIBRARY_PLUGIN_DIR . 'MCP.md';
				$text  = is_readable( $path ) ? (string) file_get_contents( $path ) : 'MCP help is unavailable.';
				$text .= "\n\nContract refresh: compare the `free-library/contract` metadata contract_version and tool_schema_hash after deployment (the legacy `net.iarf.free-library/contract` key carries the same value). Refresh tools/list or reconnect long-lived clients when either value changes; this endpoint does not provide subscriptions or list-changed notifications.";
				break;
			case 'free-library://mcp/setup':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/setup.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'MCP setup guidance is unavailable.';
				break;
			case 'free-library://mcp/files':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/files.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'MCP file guidance is unavailable.';
				break;
			case 'free-library://mcp/catalogue':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/catalogue.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'MCP catalogue guidance is unavailable.';
				break;
			case 'free-library://mcp/translations':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/translations.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'MCP translation guidance is unavailable.';
				break;
			case 'free-library://catalogue/structure-guidance':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'CATALOGUING_GUIDANCE.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'Catalogue structure guidance is unavailable.';
				break;
			case 'free-library://translation/guidance':
				$path = FREE_LIBRARY_PLUGIN_DIR . 'TRANSLATION_GUIDANCE.md';
				$text = is_readable( $path ) ? (string) file_get_contents( $path ) : 'Translation guidance is unavailable.';
				break;
			case 'free-library://catalogue/status':
				$actor_id = $this->resolve_actor_id();
				$user     = null;
				if ( $actor_id > 0 && function_exists( 'get_userdata' ) ) {
					$user = get_userdata( $actor_id );
				}
				if ( ! is_object( $user ) ) {
					$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : (object) array( 'ID' => 0, 'user_login' => '' );
				}
				$contract = $this->get_capability_manifest();
				$text     = wp_json_encode(
					array(
						'endpoint'                        => rest_url( $this->namespace . '/mcp' ),
						'plugin_version'                  => defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : 'unknown',
						'protocol_version'                => self::LATEST_PROTOCOL_VERSION,
						'supported_protocol_versions'     => $this->supported_protocol_versions,
						'wordpress_application_passwords' => function_exists( 'wp_is_application_passwords_supported' ) ? wp_is_application_passwords_supported() : null,
						'current_user'                    => array(
							'id'       => (int) ( $user->ID ?? 0 ),
							'username' => (string) ( $user->user_login ?? '' ),
						),
						'tool_count'                      => count( $this->get_tools() ),
						'contract'                        => $contract,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				);
				break;
			case 'free-library://catalogue/taxonomies':
				$operation = $this->operation( 'GET', '/taxonomies' );
				$result    = $this->dispatch_rest_operation( $operation );
				$text      = wp_json_encode( $result['structuredContent'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
				break;
		}

		return $this->jsonrpc_result(
			$id,
			array(
				'contents' => array(
					array(
						'uri'      => $uri,
						'mimeType' => $known[ $uri ]['mimeType'],
						'text'     => $text,
					),
				),
			)
		);
	}

	/**
	 * Returns the prompts advertised by the MCP server.
	 *
	 * @return array<array-key,mixed>
	 */
	private function get_prompts() {
		return array(
			array(
				'name'        => 'catalogue_audit',
				'title'       => 'Audit the library catalogue',
				'description' => 'Inspect catalogue quality and propose corrections without changing data.',
				'arguments'   => array(
					array(
						'name'        => 'focus',
						'description' => 'Optional area such as missing metadata, taxonomy consistency, or duplicate authors.',
						'required'    => false,
					),
				),
			),
			array(
				'name'        => 'import_book',
				'title'       => 'Research and import a book',
				'description' => 'Search metadata providers, compare results, and prepare a reviewed book import.',
				'arguments'   => array(
					array(
						'name'        => 'query',
						'description' => 'Title, author, or ISBN to research.',
						'required'    => true,
					),
				),
			),
			array(
				'name'        => 'metadata_cleanup',
				'title'       => 'Clean catalogue metadata',
				'description' => 'Find and safely correct inconsistent catalogue metadata in small reviewed batches.',
				'arguments'   => array(
					array(
						'name'        => 'scope',
						'description' => 'Optional collection, taxonomy, item type, or date range.',
						'required'    => false,
					),
				),
			),
			array(
				'name'        => 'translate_item',
				'title'       => 'Translate a Library item to draft',
				'description' => 'Prepare a revision-checked draft localization without changing canonical structure.',
				'arguments'   => array(
					array(
						'name'        => 'item_id',
						'description' => 'Canonical Library item ID.',
						'required'    => true,
					),
					array(
						'name'        => 'source_language',
						'description' => 'Explicit source BCP 47 tag.',
						'required'    => true,
					),
					array(
						'name'        => 'target_language',
						'description' => 'Explicit target BCP 47 tag.',
						'required'    => true,
					),
				),
			),
			array(
				'name'        => 'review_translation',
				'title'       => 'Review a Library translation',
				'description' => 'Review source and target, report issues, and transition only with explicit authorization.',
				'arguments'   => array(
					array(
						'name'        => 'item_id',
						'description' => 'Canonical Library item ID.',
						'required'    => true,
					),
					array(
						'name'        => 'source_language',
						'description' => 'Explicit source BCP 47 tag.',
						'required'    => true,
					),
					array(
						'name'        => 'target_language',
						'description' => 'Target BCP 47 tag.',
						'required'    => true,
					),
				),
			),
		);
	}

	/**
	 * Builds a response for an MCP prompt request.
	 *
	 * @param mixed $id JSON-RPC request ID.
	 * @param mixed $params Prompt request parameters.
	 * @return WP_REST_Response
	 */
	private function handle_prompt_get( $id, $params ) {
		$name      = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
		$arguments = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
		if ( in_array( $name, array_column( $this->get_prompts(), 'name' ), true ) ) {
			Free_Library_MCP_Connect_Adapter::instance()->admit( 'prompt.' . $name );
		}

		switch ( $name ) {
			case 'catalogue_audit':
				$focus = isset( $arguments['focus'] ) ? sanitize_text_field( $arguments['focus'] ) : 'overall metadata quality';
				$text  = "Audit the Library for {$focus}. Work read-only: inspect representative paginated results, identify evidence-backed issues, and return a prioritized report with item IDs and proposed fixes. Do not mutate records.";
				break;
			case 'import_book':
				if ( empty( $arguments['query'] ) ) {
					return $this->jsonrpc_error( $id, -32602, 'The query argument is required.' );
				}
				$query = sanitize_text_field( $arguments['query'] );
				$text  = "Read free-library://catalogue/structure-guidance before organizing multipart books. Research the book '{$query}' with library_search resource=books. Compare candidates and existing catalogue items. Present the chosen normalized metadata and ask for confirmation before calling library_create resource=book_import.";
				break;
			case 'metadata_cleanup':
				$scope = isset( $arguments['scope'] ) ? sanitize_text_field( $arguments['scope'] ) : 'the catalogue';
				$text  = "Clean metadata in {$scope}. First audit with library_list, library_get, and library_search. Propose a small batch with before/after values, then apply only confirmed changes through library_update and verify every result.";
				break;
			case 'translate_item':
				if ( empty( $arguments['item_id'] ) || empty( $arguments['source_language'] ) || empty( $arguments['target_language'] ) ) {
					return $this->jsonrpc_error( $id, -32602, 'item_id, source_language, and target_language are required.' );
				}
				$item_id = absint( $arguments['item_id'] );
				$source  = free_library_normalize_language_code( $arguments['source_language'], 'und' );
				$target  = free_library_normalize_language_code( $arguments['target_language'], 'und' );
				if ( 'und' === $source || 'und' === $target || $source === $target ) {
					return $this->jsonrpc_error( $id, -32602, 'Source and target must be different valid BCP 47 tags.' );
				}
				$text = "Follow free-library://translation/guidance. Read item {$item_id} and item_localizations. Confirm its source language is {$source}. Translate title and description to {$target} while preserving HTML, URLs, people, dates, IDs, and structure. Create/update resource=localization with source_language={$source}, language={$target}, and the returned source_hash and expected_revision. MCP provenance is assigned by the server. Leave it draft and read back the saved row.";
				break;
			case 'review_translation':
				if ( empty( $arguments['item_id'] ) || empty( $arguments['source_language'] ) || empty( $arguments['target_language'] ) ) {
					return $this->jsonrpc_error( $id, -32602, 'item_id, source_language, and target_language are required.' );
				}
				$item_id = absint( $arguments['item_id'] );
				$source  = free_library_normalize_language_code( $arguments['source_language'], 'und' );
				$target  = free_library_normalize_language_code( $arguments['target_language'], 'und' );
				if ( 'und' === $source || 'und' === $target || $source === $target ) {
					return $this->jsonrpc_error( $id, -32602, 'Source and target must be different valid BCP 47 tags.' );
				}
				$text = "Follow free-library://translation/guidance. Read item {$item_id} plus its {$target} localization. Compare against the current source_hash, report fidelity/markup/identity issues, and do not edit canonical structure. Transition workflow only with explicit source_language={$source}, language={$target}, source_hash, and expected_revision when requested and authorized; approval and publication are separate transitions.";
				break;
			default:
				return $this->jsonrpc_error( $id, -32602, 'Unknown prompt name.' );
		}

		return $this->jsonrpc_result(
			$id,
			array(
				'description' => $name,
				'messages'    => array(
					array(
						'role'    => 'user',
						'content' => array(
							'type' => 'text',
							'text' => $text,
						),
					),
				),
			)
		);
	}

	/**
	 * Machine-readable preview and patch metadata attached to mutation tools.
	 *
	 * @param bool $include_patch_map Whether to include per-resource patch support.
	 * @return array<array-key,mixed>
	 */
	private function get_mutation_tool_meta( $include_patch_map = false ) {
		$meta = $this->meta_alias(
			'preview',
			array(
				'supported'      => true,
				'tool'           => 'library_preview',
				'argument'       => 'dry_run',
				'sideEffectFree' => true,
			)
		);

		if ( $include_patch_map ) {
			$meta += $this->meta_alias( 'patch-support', $this->get_patch_support_map() );
		}

		return $meta;
	}

	/**
	 * Describe whether omitted data fields are preserved for each update variant.
	 *
	 * "Patch" here describes handler semantics, independently of the HTTP verb.
	 *
	 * @return array<array-key,mixed>
	 */
	private function get_patch_support_map() {
		return array(
			'item'                    => array(
				'status'          => 'unsupported',
				'partialDataSafe' => false,
				'mode'            => 'mixed_full_form_update',
				'guidance'        => 'Fetch resource=item_edit first and submit a complete editable item payload. Omitted bibliographic fields can be cleared or recalculated.',
			),
			'item_patch'              => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'revision_checked_metadata_patch',
				'guidance'        => 'Supply only the allowed metadata fields plus the current positive expected_revision. Omitted fields are preserved and the command performs one atomic revision-checked update.',
			),
			'item_relations'          => array(
				'status'          => 'supported',
				'partialDataSafe' => false,
				'mode'            => 'revision_checked_explicit_set_command',
				'guidance'        => 'Use replace, add, or remove with the complete revision-bound relation command. Author credits are item-specific; canonical author profiles are not mutated.',
			),
			'item_activity'           => array(
				'status'          => 'not_applicable',
				'partialDataSafe' => false,
				'mode'            => 'revision_checked_activity_side_effect',
				'guidance'        => 'This explicit activity command may create another entry when repeated. Uncertain outcomes are never automatically retried.',
			),
			'bibliography'            => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'revision_checked_bibliographic_sections',
				'guidance'        => 'Read bibliography first. Supply expected_revision and only changed sections. A supplied relations array replaces the typed bibliography relations, not existing reference links; provenance and rights each replace their own section and an explicit language array (including []) replaces the stored codes. No publication or source-record mutation is implied.',
			),
			'item_highlight'          => $this->not_applicable_patch_support( 'Homepage registry membership action; it changes only one curated selection and never item metadata or access.' ),
			'highlight_settings'      => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'partial_update',
				'guidance'        => 'Supply one or more of enabled, mode, and limit. Omitted display settings and all curated selections are preserved.',
			),
			'localization'            => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'revision_checked_partial_update',
				'guidance'        => 'Only supplied localized fields change. source_hash and expected_revision are required; the result returns to draft for review.',
			),
			'localization_transition' => $this->not_applicable_patch_support( 'Explicit review-state transition; status and expected_revision are required.' ),
			'localization_unpublish'  => $this->not_applicable_patch_support( 'Explicit manager-only unpublish; expected_revision is required and the public snapshot is removed.' ),
			'media_variant'           => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'revision_checked_metadata_patch',
				'guidance'        => 'Only supplied language, role, timeline, label, or primary metadata changes; expected_revision is required.',
			),
			'author'                  => array(
				'status'          => 'unsupported',
				'partialDataSafe' => false,
				'mode'            => 'full_edit_form_update',
				'guidance'        => 'Fetch the author first and submit the complete edit payload, including name, entity_type, and is_structured. Omitted structure fields are not safely preserved.',
			),
			'collection'              => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'partial_update',
				'guidance'        => 'Only supplied collection metadata changes. Membership uses collection_membership; item_ids replacement is retired.',
			),
			'collection_membership'   => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'explicit_direct_membership_intent',
				'guidance'        => 'Only named direct relationships change; omitted and child-collection membership is preserved. At most 200 supplied IDs per call. Preview validates intent only; it does not prove authority or changed counts.',
			),
			'term'                    => array(
				'status'          => 'unsupported',
				'partialDataSafe' => false,
				'mode'            => 'full_term_update',
				'guidance'        => 'Submit a complete term representation. The term name is required and omitted fields receive defaults rather than preserving all existing values.',
			),
			'comment'                 => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'content_only_update',
				'guidance'        => 'Only comment content is mutable, so a content-only payload is complete for this operation.',
			),
			'reading_progress'        => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'partial_upsert',
				'guidance'        => 'Omitted locator and progress are preserved for an existing row; last_read_at and updated_at always change when executed.',
			),
			'annotation'              => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'partial_update',
				'guidance'        => 'Only supplied annotation fields are changed; updated_at also changes when at least one field is updated.',
			),
			'user_settings'           => array(
				'status'          => 'supported',
				'partialDataSafe' => true,
				'mode'            => 'partial_update',
				'guidance'        => 'Only supplied settings are changed. Profile visibility changes can create or remove a sharing token.',
			),
			'quick_filters'           => array(
				'status'          => 'unsupported',
				'partialDataSafe' => false,
				'mode'            => 'replace_filter_set',
				'guidance'        => 'Read schema_version, revision, enabled and filters from quick_filters first. Supply that expected_revision, the complete filters array and boolean enabled; optional expected_user_id must be a positive native integer. The complete filter set is replaced; this is not a partial update.',
			),
			'item_order'              => $this->not_applicable_patch_support( 'Batch ordering action; each supplied order is applied as an action.' ),
			'author_merge'            => $this->not_applicable_patch_support( 'Irreversible merge of several records of one person, not a patch operation. Look first (dry_run or library_preview), show the person what would move and what would be lost, and merge only what somebody has decided, with expected_state from that look.' ),
			'terms_bulk'              => $this->not_applicable_patch_support( 'Bulk term creation workflow, not a patch operation.' ),
			'bookmark'                => $this->not_applicable_patch_support( 'Explicit desired bookmark state; not an item patch or revision-bound item command.' ),
			'moderation_approve'      => $this->not_applicable_patch_support( 'Moderation state transition, not a patch operation.' ),
			'moderation_reject'       => $this->not_applicable_patch_support( 'Moderation state transition, not a patch operation.' ),
			'comment_approve'         => $this->not_applicable_patch_support( 'Approves a waiting comment; data.version is the version that was listed and read.' ),
		);
	}

	/**
	 * Return patch semantics for one resolved mutation.
	 *
	 * @param string                 $tool      Tool name.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @return array<array-key,mixed>
	 */
	private function get_patch_support( $tool, $arguments ) {
		if ( 'library_update' !== $tool ) {
			return $this->not_applicable_patch_support( 'Patch semantics do not apply to this ' . str_replace( 'library_', '', $tool ) . ' operation.' );
		}

		$resource = isset( $arguments['resource'] ) ? $this->mcp_selector( $arguments['resource'] ) : '';
		$support  = $this->get_patch_support_map();
		return isset( $support[ $resource ] )
			? $support[ $resource ]
			: $this->not_applicable_patch_support( 'This update variant is an action or batch workflow, not a record patch.' );
	}

	/**
	 * Build a consistent not-applicable patch capability record.
	 *
	 * @param string $guidance Explanation for callers.
	 * @return array<array-key,mixed>
	 */
	private function not_applicable_patch_support( $guidance ) {
		return array(
			'status'          => 'not_applicable',
			'partialDataSafe' => false,
			'mode'            => 'action',
			'guidance'        => $guidance,
		);
	}

	/**
	 * Builds the MCP tool annotation fields.
	 *
	 * @param mixed $title Tool title.
	 * @param mixed $read_only Whether the tool is read-only.
	 * @param mixed $destructive Whether the tool is destructive.
	 * @param mixed $idempotent Whether the tool is idempotent.
	 * @param mixed $open_world Whether the tool interacts with an open world.
	 * @return array<array-key,mixed>
	 */
	private function get_annotations( $title, $read_only, $destructive, $idempotent, $open_world ) {
		return array(
			'title'           => $title,
			'readOnlyHint'    => (bool) $read_only,
			'destructiveHint' => (bool) $destructive,
			'idempotentHint'  => (bool) $idempotent,
			'openWorldHint'   => (bool) $open_world,
		);
	}

	/**
	 * Checks whether a request uses the modern MCP envelope.
	 *
	 * @param mixed $request REST request.
	 * @param mixed $method REST method.
	 * @param mixed $params JSON-RPC parameters.
	 * @return bool
	 */
	private function is_modern_request( $request, $method, $params ) {
		// initialize is the legacy compatibility entry point. Even transitional
		// clients that attach July-era headers or request the July revision here
		// must be allowed to negotiate down to the newest legacy revision.
		if ( 'initialize' === $method ) {
			return false;
		}

		if ( 'server/discover' === $method ) {
			return true;
		}

		$version         = trim( (string) $request->get_header( 'mcp-protocol-version' ) );
		$meta            = isset( $params['_meta'] ) && is_array( $params['_meta'] ) ? $params['_meta'] : array();
		$has_modern_meta = array_key_exists( 'io.modelcontextprotocol/protocolVersion', $meta );

		// A modern protocol header or the reserved per-request protocol metadata
		// is authoritative. Routing headers by themselves are not: some legacy
		// clients have started sending Mcp-Method/Mcp-Name opportunistically.
		return self::LATEST_PROTOCOL_VERSION === $version || $has_modern_meta;
	}

	/**
	 * Validate the modern request envelope before dispatching its method.
	 *
	 * @param WP_REST_Request        $request Request object.
	 * @param string                 $method  JSON-RPC method.
	 * @param array<array-key,mixed> $params  JSON-RPC params.
	 * @param mixed                  $id      JSON-RPC ID.
	 * @return true|WP_REST_Response
	 */
	private function validate_modern_request( $request, $method, $params, $id ) {
		$accept         = strtolower( (string) $request->get_header( 'accept' ) );
		$accepted_types = array();
		foreach ( explode( ',', $accept ) as $candidate ) {
			$parts      = array_map( 'trim', explode( ';', $candidate ) );
			$media_type = array_shift( $parts );
			$quality    = 1.0;
			foreach ( $parts as $parameter ) {
				if ( 0 === strpos( strtolower( $parameter ), 'q=' ) ) {
					$quality = (float) substr( $parameter, 2 );
				}
			}
			if ( '' !== $media_type && $quality > 0 ) {
				$accepted_types[ $media_type ] = true;
			}
		}
		if ( ! isset( $accepted_types['application/json'] ) || ! isset( $accepted_types['text/event-stream'] ) ) {
			return $this->modern_header_mismatch( $id, 'Accept must list application/json and text/event-stream.' );
		}

		$header_version = trim( (string) $request->get_header( 'mcp-protocol-version' ) );
		$meta           = isset( $params['_meta'] ) && is_array( $params['_meta'] ) ? $params['_meta'] : array();
		$meta_version   = isset( $meta['io.modelcontextprotocol/protocolVersion'] ) && is_string( $meta['io.modelcontextprotocol/protocolVersion'] )
			? trim( $meta['io.modelcontextprotocol/protocolVersion'] )
			: '';
		if ( '' === $header_version ) {
			return $this->modern_header_mismatch( $id, 'MCP-Protocol-Version header is required.' );
		}
		if ( '' === $meta_version ) {
			return $this->jsonrpc_error( $id, -32602, 'Invalid params: params._meta protocolVersion is required.', null, 400 );
		}
		if ( $header_version !== $meta_version ) {
			return $this->modern_header_mismatch( $id, 'MCP-Protocol-Version must match params._meta protocolVersion.' );
		}

		if ( ! in_array( $header_version, $this->modern_protocol_versions, true ) ) {
			return $this->jsonrpc_error(
				$id,
				-32022,
				'Unsupported MCP protocol version.',
				array(
					'supported' => $this->modern_protocol_versions,
					'requested' => $header_version,
				),
				400
			);
		}

		$client_info = isset( $meta['io.modelcontextprotocol/clientInfo'] ) ? $meta['io.modelcontextprotocol/clientInfo'] : null;
		if ( null !== $client_info && ( ! is_array( $client_info ) || ! isset( $client_info['name'], $client_info['version'] ) || ! is_string( $client_info['name'] ) || ! is_string( $client_info['version'] ) || '' === trim( $client_info['name'] ) || '' === trim( $client_info['version'] ) ) ) {
			return $this->jsonrpc_error( $id, -32602, 'Invalid params: params._meta clientInfo must contain a nonempty name and version.', null, 400 );
		}

		if ( ! isset( $meta['io.modelcontextprotocol/clientCapabilities'] ) || ! is_array( $meta['io.modelcontextprotocol/clientCapabilities'] ) ) {
			return $this->jsonrpc_error( $id, -32602, 'Invalid params: params._meta clientCapabilities must be an object.', null, 400 );
		}

		$header_method = trim( (string) $request->get_header( 'mcp-method' ) );
		if ( '' === $header_method || $header_method !== $method ) {
			return $this->modern_header_mismatch( $id, 'Mcp-Method must match the JSON-RPC method.' );
		}

		if ( in_array( $method, array( 'tools/call', 'resources/read', 'prompts/get' ), true ) ) {
			$body_name   = 'resources/read' === $method ? ( isset( $params['uri'] ) && is_string( $params['uri'] ) ? $params['uri'] : '' ) : ( isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '' );
			$header_name = (string) $request->get_header( 'mcp-name' );
			if ( '' === $header_name ) {
				return $this->modern_header_mismatch( $id, 'Mcp-Name is required for this method.' );
			}

			$decoded_name = $this->decode_mcp_header_value( $header_name );
			if ( false === $decoded_name || '' === $body_name || $decoded_name !== $body_name ) {
				return $this->modern_header_mismatch( $id, 'Mcp-Name must match the addressed name or URI.' );
			}
		}

		return true;
	}

	/**
	 * Builds the JSON-RPC response for a header mismatch.
	 *
	 * @param mixed $id JSON-RPC request ID.
	 * @param mixed $message Header validation detail.
	 * @return WP_REST_Response
	 */
	private function modern_header_mismatch( $id, $message ) {
		return $this->jsonrpc_error( $id, -32020, 'Header mismatch: ' . $message, null, 400 );
	}

	/**
	 * Decode an optional RFC 2047-style Base64 sentinel strictly.
	 *
	 * @param string $value Header value.
	 * @return string|false
	 */
	private function decode_mcp_header_value( $value ) {
		if ( 0 === strpos( $value, '=\?' ) && 0 !== strpos( $value, '=?base64?' ) ) {
			return false;
		}

		if ( 0 !== strpos( $value, '=?base64?' ) ) {
			if ( preg_match( '/[^\x20-\x7E\t]/', $value ) || preg_match( '/^[ \t]|[ \t]$/', $value ) ) {
				return false;
			}
			return $value;
		}

		if ( ! preg_match( '/^=\?base64\?([A-Za-z0-9+\/]+={0,2})\?=$/', $value, $matches ) ) {
			return false;
		}

		$encoded = $matches[1];
		$decoded = base64_decode( $encoded, true );
		if ( false === $decoded || base64_encode( $decoded ) !== $encoded ) {
			return false;
		}

		return $decoded;
	}

	/**
	 * Selects the MCP protocol version for a response.
	 *
	 * @param mixed $request REST request.
	 * @param mixed $response MCP response value.
	 * @return string
	 */
	private function get_response_protocol_version( $request, $response ) {
		$message = $request->get_json_params();
		$method  = is_array( $message ) && isset( $message['method'] ) && is_string( $message['method'] ) ? $message['method'] : '';
		$params  = is_array( $message ) && isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
		if ( 'initialize' === $method ) {
			$response_data = $response->get_data();
			if ( is_array( $response_data ) && is_array( $response_data['result'] ?? null ) ) {
				$negotiated_version = $response_data['result']['protocolVersion'] ?? null;
				if ( is_string( $negotiated_version ) ) {
					return $negotiated_version;
				}
			}
		}

		$header_version = trim( (string) $request->get_header( 'mcp-protocol-version' ) );
		if ( $this->is_modern_request( $request, $method, $params ) ) {
			if ( '' !== $header_version ) {
				return $header_version;
			}
			return isset( $params['_meta']['io.modelcontextprotocol/protocolVersion'] ) ? (string) $params['_meta']['io.modelcontextprotocol/protocolVersion'] : self::LATEST_PROTOCOL_VERSION;
		}

		return '' !== $header_version ? $header_version : '2025-03-26';
	}

	/**
	 * Validates the legacy MCP protocol-version header.
	 *
	 * @param mixed $request REST request.
	 * @return true|WP_Error
	 */
	private function validate_protocol_header( $request ) {
		$version = trim( (string) $request->get_header( 'mcp-protocol-version' ) );
		if ( '' === $version ) {
			$version = '2025-03-26';
		}
		if ( ! in_array( $version, $this->legacy_protocol_versions, true ) ) {
			return new WP_Error( 'free_library_mcp_protocol_unsupported', 'Unsupported MCP-Protocol-Version header.' );
		}
		return true;
	}

	/**
	 * Checks the request Origin against the allowed origins.
	 *
	 * @param mixed $request REST request.
	 * @return true|WP_Error
	 */
	private function validate_origin( $request ) {
		$origin = trim( (string) $request->get_header( 'origin' ) );
		if ( '' === $origin ) {
			return true;
		}

		$allowed           = array( home_url(), site_url() );
		$allowed           = (array) apply_filters( 'free_library_mcp_allowed_origins', $allowed, $request );
		$normalized_origin = $this->normalize_origin( $origin );
		if ( '' === $normalized_origin ) {
			return new WP_Error( 'free_library_mcp_invalid_origin', 'Invalid Origin header.', array( 'status' => 403 ) );
		}

		foreach ( $allowed as $candidate ) {
			if ( $normalized_origin === $this->normalize_origin( $candidate ) ) {
				return true;
			}
		}

		return new WP_Error( 'free_library_mcp_origin_forbidden', 'The Origin header is not allowed.', array( 'status' => 403 ) );
	}

	/**
	 * Normalizes an HTTP or HTTPS origin URL.
	 *
	 * @param mixed $url Origin URL value.
	 * @return string
	 */
	private function normalize_origin( $url ) {
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
	}

	/**
	 * Checks whether a REST request targets the MCP route.
	 *
	 * @param mixed $request REST request.
	 * @return bool
	 */
	private function is_mcp_request( $request ) {
		return is_a( $request, 'WP_REST_Request' ) && '/' . $this->namespace . '/mcp' === $request->get_route();
	}

	/**
	 * Builds the accepted response for a notification.
	 *
	 * @return WP_REST_Response
	 */
	private function accepted_notification_response() {
		return new WP_REST_Response( null, 202 );
	}

	/**
	 * Builds the MCP invalid-arguments error.
	 *
	 * @param mixed $message Invalid-arguments detail.
	 * @return WP_Error
	 */
	private function invalid_arguments( $message ) {
		return new WP_Error( 'free_library_mcp_invalid_arguments', $message, array( 'status' => 400 ) );
	}

	/**
	 * Builds a JSON-RPC result response.
	 *
	 * @param mixed $id JSON-RPC request ID.
	 * @param mixed $result JSON-RPC result value.
	 * @param mixed $status HTTP response status.
	 * @return WP_REST_Response
	 */
	private function jsonrpc_result( $id, $result, $status = 200 ) {
		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			),
			$status
		);
	}

	/**
	 * Builds a JSON-RPC error response.
	 *
	 * @param mixed $id JSON-RPC request ID.
	 * @param mixed $code JSON-RPC error code.
	 * @param mixed $message Error message.
	 * @param mixed $data JSON-RPC error data.
	 * @param mixed $status HTTP response status.
	 * @return WP_REST_Response
	 */
	private function jsonrpc_error( $id, $code, $message, $data = null, $status = 200 ) {
		$error = array(
			'code'    => (int) $code,
			'message' => $message,
		);
		if ( null !== $data ) {
			$error['data'] = $data;
		}

		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => $error,
			),
			$status
		);
	}
}
