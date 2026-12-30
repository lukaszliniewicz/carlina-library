<?php
/**
 * Coordinate private PDF imports initiated through the MCP boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}
require_once dirname( __DIR__ ) . '/mcp/class-free-library-mcp-private-pdf-envelope.php';

/**
 * Durable, private PDF import session for the MCP boundary.
 *
 * This declaration is intentionally inert.  The MCP server may require the
 * class, but it must construct it only from an explicit tool call.
 *
 * @package FreeLibrary
 */
class Free_Library_MCP_Private_PDF_Import_Service {

	/** Domain separator for operation references and encrypted envelopes. */
	const DOMAIN = Free_Library_MCP_Private_PDF_Envelope::DOMAIN;
	/** Version of the persisted import envelope. */
	const ENVELOPE_VERSION = Free_Library_MCP_Private_PDF_Envelope::VERSION;
	/** Maximum number of normalized authors in an import request. */
	const MAX_AUTHOR_COUNT = 100;
	/** Maximum number of normalized tags in an import request. */
	const MAX_TAG_COUNT = 100;
	/** Maximum number of rows admitted from each collision lookup. */
	const MAX_COLLISION_ROWS = 500;
	/** Maximum identifiers bound into one batched collision lookup. */
	const COLLISION_QUERY_CHUNK = 100;

	/** Optional upload controller, resolved lazily when omitted.
	 *
	 * @var mixed
	 */
	protected $upload_controller;

	/** Optional item writer, resolved lazily when omitted.
	 *
	 * @var mixed
	 */
	protected $item_write_service;

	/** Optional media service, resolved lazily when omitted.
	 *
	 * @var mixed
	 */
	protected $media_service;

	/** Envelope codec over this installation's derived secret.
	 *
	 * @var Free_Library_MCP_Private_PDF_Envelope|null
	 */
	private $envelope_codec = null;

	/**
	 * Initialize the optional upload, item, and media collaborators.
	 *
	 * @param mixed $upload_controller Upload controller to use when provided.
	 * @param mixed $item_write_service Item writer to use when provided.
	 * @param mixed $media_service Media service to use when provided.
	 */
	public function __construct( $upload_controller = null, $item_write_service = null, $media_service = null ) {
		$this->upload_controller  = $upload_controller;
		$this->item_write_service = $item_write_service;
		$this->media_service      = $media_service;
	}

	/**
	 * Prove a completed personal import is a reusable private course-copy source.
	 * This predicate never resolves collaborators, reads rows, or performs writes.
	 *
	 * @param array<string,mixed> $item Canonical attached item row.
	 * @param array<string,mixed> $version Canonical import version row.
	 * @return bool
	 */
	public function is_completed_resource_copy_source( array $item, array $version ): bool {
		try {
			$positive_id = static function ( $value ): int {
				if ( is_int( $value ) ) {
					return $value > 0 ? $value : 0;
				}
				if ( is_string( $value ) && 0 < (int) $value && (string) (int) $value === $value ) {
					return (int) $value;
				}
				return 0;
			};
			$actor       = (int) get_current_user_id();
			$item_id     = $positive_id( $item['id'] ?? null );
			if ( $actor < 1 || $item_id < 1 || $positive_id( $version['id'] ?? null ) < 1
				|| $positive_id( $version['item_id'] ?? null ) !== $item_id
				|| $positive_id( $item['author_id'] ?? null ) !== $actor || $positive_id( $version['author_id'] ?? null ) !== $actor
				|| 'private' !== ( $item['visibility'] ?? null )
				|| ! in_array( $item['status'] ?? null, array( 'publish', 'draft' ), true )
				|| 'ready' !== ( $version['readiness_status'] ?? null ) || 'main' !== ( $version['version_role'] ?? null )
				|| 'google_drive' !== ( $version['source_type'] ?? null ) || 'pdf' !== ( $version['file_type'] ?? null )
				|| ! in_array( $version['is_encrypted'] ?? null, array( 1, '1' ), true )
				|| ! is_string( $version['source_value'] ?? null ) || '' === trim( $version['source_value'] ) ) {
				return false;
			}
			$metadata = $this->decode_json( $version['source_metadata'] ?? null );
			$envelope = $this->validate_envelope( is_array( $metadata ) ? ( $metadata['mcp_private_import'] ?? null ) : null );
			if ( is_wp_error( $envelope ) || 'complete' !== $envelope['lifecycle']
				|| ! is_string( $envelope['completed_at_gmt'] ?? null ) || '' === trim( $envelope['completed_at_gmt'] )
				|| array_key_exists( 'encrypted_upload_url', $envelope ) ) {
				return false;
			}
			$extra  = $this->decode_json( $item['extra_data'] ?? null );
			$marker = is_array( $extra ) ? ( $extra['mcp_private_import'] ?? null ) : null;
			$keys   = array( 'operation_ref', 'trace_id', 'intent_fingerprint' );
			if ( ! is_array( $marker ) || count( $marker ) !== 3 || array_diff( array_keys( $marker ), $keys ) ) {
				return false;
			}
			foreach ( $keys as $key ) {
				if ( ! is_string( $marker[ $key ] ?? null ) || ! hash_equals( $envelope[ $key ], $marker[ $key ] ) ) {
					return false;
				}
			}
			return get_current_user_id() === $actor;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Return the strict input schema for the private PDF import tool.
	 *
	 * The action branches are deliberately explicit so clients cannot infer
	 * that a process/status call accepts an item or a file payload.
	 *
	 * @return array<string,mixed>
	 */
	public static function tool_schema() {
		$properties = array(
			'action'            => array(
				'type' => 'string',
				'enum' => array( 'preflight', 'stage', 'process', 'finalize', 'status' ),
			),
			'idempotency_key'   => array(
				'type'      => 'string',
				'minLength' => 16,
				'maxLength' => 128,
				'pattern'   => '^[\\x20-\\x7E]{16,128}$',
			),
			'item'              => array( '$ref' => '#/$defs/item' ),
			'file'              => array( '$ref' => '#/$defs/file' ),
			'preflight_receipt' => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
			'accept_collisions' => array( 'type' => 'boolean' ),
		);

		$branch = static function ( $action, $required, $allowed ) use ( $properties ) {
			$branch_properties           = array_intersect_key( $properties, array_fill_keys( array_merge( array( 'action', 'idempotency_key' ), $allowed ), true ) );
			$branch_properties['action'] = array(
				'type'  => 'string',
				'const' => $action,
			);
			return array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $branch_properties,
				'required'             => array_merge( array( 'action', 'idempotency_key' ), $required ),
			);
		};

		return array(
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
			'title'   => 'Free Library private PDF import',
			'type'    => 'object',
			'oneOf'   => array(
				$branch( 'preflight', array( 'item', 'file' ), array( 'item', 'file' ) ),
				$branch( 'stage', array( 'item', 'file', 'preflight_receipt' ), array( 'item', 'file', 'preflight_receipt', 'accept_collisions' ) ),
				$branch( 'process', array(), array() ),
				$branch( 'finalize', array( 'item', 'file', 'preflight_receipt' ), array( 'item', 'file', 'preflight_receipt', 'accept_collisions' ) ),
				$branch( 'status', array(), array() ),
			),
			'$defs'   => array(
				'item'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'title'         => array(
							'type'      => 'string',
							'minLength' => 1,
						),
						'language_code' => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 35,
						),
						'identifier_1'  => array( 'type' => 'string' ),
						'description'   => array( 'type' => 'string' ),
						'publisher'     => array( 'type' => 'string' ),
						'date_display'  => array( 'type' => 'string' ),
						'authors'       => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::MAX_AUTHOR_COUNT,
							'items'    => array( '$ref' => '#/$defs/author' ),
						),
						'tags'          => array(
							'type'     => 'array',
							'maxItems' => self::MAX_TAG_COUNT,
							'items'    => array( 'type' => 'string' ),
						),
						'type'          => array( 'type' => array( 'string', 'integer' ) ),
					),
					'required'             => array( 'title', 'language_code', 'authors' ),
				),
				'author'           => array(
					'type'  => 'object',
					'anyOf' => array(
						array( '$ref' => '#/$defs/author_reference' ),
						array( '$ref' => '#/$defs/author_identity' ),
					),
				),
				'author_reference' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'author_id'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'role'         => array( 'type' => 'string' ),
						'display_name' => array( 'type' => 'string' ),
					),
					'required'             => array( 'author_id' ),
				),
				'author_identity'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'name'             => array( 'type' => 'string' ),
						'type'             => array(
							'type' => 'string',
							'enum' => array( 'custom', 'network' ),
						),
						'entity_type'      => array( 'type' => 'string' ),
						'is_structured'    => array( 'type' => 'boolean' ),
						'honorific_prefix' => array( 'type' => 'string' ),
						'first_name'       => array( 'type' => 'string' ),
						'middle_name'      => array( 'type' => 'string' ),
						'last_name_prefix' => array( 'type' => 'string' ),
						'last_name'        => array( 'type' => 'string' ),
						'honorific_suffix' => array( 'type' => 'string' ),
						'date_of_birth'    => array( 'type' => 'string' ),
						'date_of_death'    => array( 'type' => 'string' ),
						'network_user_id'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'user_email'       => array( 'type' => 'string' ),
						'role'             => array( 'type' => 'string' ),
						'display_name'     => array( 'type' => 'string' ),
					),
					// Name components only form an identity when they are
					// explicitly structured, matching the runtime.
					'anyOf'                => array(
						array( 'required' => array( 'name' ) ),
						array(
							'required'   => array( 'is_structured', 'first_name' ),
							'properties' => array( 'is_structured' => array( 'const' => true ) ),
						),
						array(
							'required'   => array( 'is_structured', 'last_name' ),
							'properties' => array( 'is_structured' => array( 'const' => true ) ),
						),
					),
				),
				'file'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'file_name'      => array(
							'type'      => 'string',
							'minLength' => 1,
						),
						'mime_type'      => array(
							'type'  => 'string',
							'const' => 'application/pdf',
						),
						'file_size'      => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'content_sha256' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
					),
					'required'             => array( 'file_name', 'mime_type', 'file_size' ),
				),
			),
		);
	}

	/**
	 * Validate and inspect an import without locks, provider I/O, or writes.
	 *
	 * @param array<string,mixed> $arguments Tool arguments.
	 * @return array<string,mixed>|WP_Error
	 */
	public function preview( array $arguments ) {
		$normalized = $this->normalize_arguments( $arguments );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		$business = $this->validate_item_business( $normalized );
		if ( is_wp_error( $business ) ) {
			return $business;
		}

		if ( in_array( $normalized['action'], array( 'preflight', 'stage' ), true ) ) {
			$storage = $this->private_pdf_storage_ready( $normalized['file'] );
			if ( is_wp_error( $storage ) ) {
				return $storage;
			}
		}

		if ( in_array( $normalized['action'], array( 'preflight', 'stage', 'finalize' ), true ) ) {
			$collision = $this->inspect_collisions( $normalized );
			if ( is_wp_error( $collision ) ) {
				return $collision;
			}
			return $this->preflight_result( $normalized, $collision );
		}

		return array(
			'trace_id'             => $normalized['trace_id'],
			'operation_state'      => 'not_started',
			'storage_readiness'    => 'not_checked',
			'delivery_readiness'   => 'not_checked',
			'reader_compatibility' => 'not_probed',
			'preview'              => true,
		);
	}

	/**
	 * Execute one import action under the operation advisory lock where the
	 * action can reprove or mutate durable state.
	 *
	 * @param array<string,mixed> $arguments Tool arguments.
	 * @return array<string,mixed>|WP_Error
	 */
	public function execute( array $arguments ) {
		$normalized = $this->normalize_arguments( $arguments );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		if ( 'preflight' === $normalized['action'] ) {
			return $this->preview( $arguments );
		}

		$business = $this->validate_item_business( $normalized );
		if ( is_wp_error( $business ) ) {
			return $business;
		}

		if ( 'stage' === $normalized['action'] ) {
			$storage = $this->private_pdf_storage_ready( $normalized['file'] );
			if ( is_wp_error( $storage ) ) {
				return $storage;
			}
		}

		$lock = $this->acquire_lock( $normalized['operation_ref'] );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		try {
			switch ( $normalized['action'] ) {
				case 'stage':
					return $this->execute_stage( $normalized );
				case 'process':
					return $this->execute_process( $normalized );
				case 'finalize':
					return $this->execute_finalize( $normalized );
				case 'status':
					return $this->execute_status( $normalized );
			}
		} catch ( Throwable $error ) {
			return $this->generic_error( 'mcp_private_import_failed', 500 );
		} finally {
			$this->release_lock( $normalized['operation_ref'] );
		}

		return $this->generic_error( 'mcp_private_import_invalid_action', 400 );
	}

	/**
	 * Normalize and validate all client-controlled input.
	 *
	 * @param array<string,mixed> $arguments Tool arguments supplied by the caller.
	 * @return array<string,mixed>|WP_Error Normalized input or a validation error.
	 */
	private function normalize_arguments( array $arguments ) {
		$allowed = array( 'action', 'idempotency_key', 'item', 'file', 'preflight_receipt', 'accept_collisions' );
		foreach ( array_keys( $arguments ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return $this->validation_error( 'mcp_private_import_unknown_field', 400 );
			}
		}

		$action = isset( $arguments['action'] ) && is_string( $arguments['action'] ) ? $arguments['action'] : '';
		if ( ! in_array( $action, array( 'preflight', 'stage', 'process', 'finalize', 'status' ), true ) ) {
			return $this->validation_error( 'mcp_private_import_invalid_action', 400 );
		}

		$raw_key = $arguments['idempotency_key'] ?? null;
		if ( ! is_string( $raw_key ) || ! preg_match( '/^[\x20-\x7E]{16,128}$/D', $raw_key ) ) {
			return $this->validation_error( 'mcp_private_import_invalid_idempotency_key', 400 );
		}

		$actor = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $actor < 1 ) {
			return $this->validation_error( 'mcp_private_import_authentication_required', 401 );
		}
		// This service calls upload and writer collaborators directly. Recheck the
		// canonical policy on every preview/action, including resumed imports.
		if ( ! $this->is_editor() ) {
			return new WP_Error(
				'mcp_private_import_forbidden',
				'Editorial permissions are required for private PDF imports.',
				array( 'status' => 403 )
			);
		}

		$result             = array(
			'action'        => $action,
			'actor_user_id' => $actor,
			'operation_ref' => $this->operation_ref( $raw_key, $actor ),
		);
		$result['trace_id'] = 'flimp_' . substr( $result['operation_ref'], 0, 24 );

		if ( in_array( $action, array( 'preflight', 'stage', 'finalize' ), true ) ) {
			if ( ! isset( $arguments['item'] ) || ! is_array( $arguments['item'] ) || ! isset( $arguments['file'] ) || ! is_array( $arguments['file'] ) ) {
				return $this->validation_error( 'mcp_private_import_item_file_required', 400 );
			}
			$item = $this->normalize_item( $arguments['item'] );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$file = $this->normalize_file( $arguments['file'] );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$result['item']               = $item;
			$result['file']               = $file;
			$result['intent_fingerprint'] = $this->intent_fingerprint( $item, $file );
			// The name as it was given, for the file's record. The fingerprint is of the sanitised one.
			$result['arrival_name'] = (string) $arguments['file']['file_name'];
		} elseif ( array_key_exists( 'item', $arguments ) || array_key_exists( 'file', $arguments ) ) {
			return $this->validation_error( 'mcp_private_import_unexpected_item_file', 400 );
		}

		if ( in_array( $action, array( 'stage', 'finalize' ), true ) ) {
			$receipt = $arguments['preflight_receipt'] ?? '';
			if ( ! is_string( $receipt ) || ! preg_match( '/^[a-f0-9]{64}$/D', $receipt ) ) {
				return $this->validation_error( 'mcp_private_import_preflight_receipt_required', 400 );
			}
			$result['preflight_receipt'] = $receipt;
			if ( array_key_exists( 'accept_collisions', $arguments ) && ! is_bool( $arguments['accept_collisions'] ) ) {
				return $this->validation_error( 'mcp_private_import_invalid_collision_acceptance', 400 );
			}
			$result['accept_collisions'] = ! empty( $arguments['accept_collisions'] );
		} elseif ( array_key_exists( 'preflight_receipt', $arguments ) || array_key_exists( 'accept_collisions', $arguments ) ) {
			return $this->validation_error( 'mcp_private_import_unexpected_preflight_fields', 400 );
		}

		return $result;
	}

	/**
	 * Normalize and validate item fields for a private PDF import.
	 *
	 * @param array<string,mixed> $item Item values submitted by the caller.
	 * @return array<string,mixed>|WP_Error Normalized item data or a validation error.
	 */
	private function normalize_item( array $item ) {
		$allowed = array( 'title', 'language_code', 'identifier_1', 'description', 'publisher', 'date_display', 'authors', 'tags', 'type' );
		foreach ( array_keys( $item ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return $this->validation_error( 'mcp_private_import_item_field_forbidden', 400 );
			}
		}
		if ( ! isset( $item['title'] ) || ! is_scalar( $item['title'] ) || '' === trim( (string) $item['title'] ) ) {
			return $this->validation_error( 'mcp_private_import_title_required', 400 );
		}
		if ( ! isset( $item['language_code'] ) || ! is_scalar( $item['language_code'] ) ) {
			return $this->validation_error( 'mcp_private_import_language_required', 400 );
		}
		$language = $this->normalize_language( (string) $item['language_code'] );
		if ( is_wp_error( $language ) ) {
			return $language;
		}
		if ( ! isset( $item['authors'] ) || ! is_array( $item['authors'] ) || count( $item['authors'] ) < 1 || count( $item['authors'] ) > self::MAX_AUTHOR_COUNT ) {
			return $this->validation_error( 'mcp_private_import_authors_required', 400 );
		}

		$normalized = array(
			'title'         => $this->text( $item['title'] ),
			'language_code' => $language,
			'authors'       => array(),
		);
		if ( '' === $normalized['title'] ) {
			return $this->validation_error( 'mcp_private_import_title_required', 400 );
		}
		foreach ( $item['authors'] as $index => $author ) {
			$normalized_author = $this->normalize_author( $author, $index );
			if ( is_wp_error( $normalized_author ) ) {
				return $normalized_author;
			}
			$normalized['authors'][] = $normalized_author;
		}
		foreach ( array( 'identifier_1', 'description', 'publisher', 'date_display' ) as $field ) {
			if ( array_key_exists( $field, $item ) ) {
				if ( ! is_scalar( $item[ $field ] ) ) {
					return $this->validation_error( 'mcp_private_import_item_field_invalid', 400 );
				}
				$normalized[ $field ] = $this->text( $item[ $field ] );
			}
		}
		if ( array_key_exists( 'tags', $item ) ) {
			if ( ! is_array( $item['tags'] ) || count( $item['tags'] ) > self::MAX_TAG_COUNT ) {
				return $this->validation_error( 'mcp_private_import_tags_invalid', 400 );
			}
			$normalized['tags'] = array();
			foreach ( $item['tags'] as $tag ) {
				if ( ! is_scalar( $tag ) || '' === trim( (string) $tag ) ) {
					return $this->validation_error( 'mcp_private_import_tags_invalid', 400 );
				}
				$normalized['tags'][] = $this->text( $tag );
			}
		}
		if ( array_key_exists( 'type', $item ) ) {
			if ( ! is_int( $item['type'] ) && ! is_string( $item['type'] ) && ! is_float( $item['type'] ) ) {
				return $this->validation_error( 'mcp_private_import_type_invalid', 400 );
			}
			$type = $this->text( $item['type'] );
			if ( '' === $type ) {
				return $this->validation_error( 'mcp_private_import_type_invalid', 400 );
			}
			$normalized['type'] = ctype_digit( $type ) ? (int) $type : $type;
		}
		return $normalized;
	}

	/**
	 * Normalize one author value for a private PDF import.
	 *
	 * @param mixed $author Author value to normalize.
	 * @param mixed $index Position used in any field-specific validation error.
	 * @return array<string,mixed>|WP_Error Normalized author data or a validation error.
	 */
	private function normalize_author( $author, $index ) {
		if ( ! is_array( $author ) ) {
			return $this->validation_error( 'mcp_private_import_author_invalid', 400, array( 'field' => 'authors[' . (int) $index . ']' ) );
		}
		$allowed = array( 'author_id', 'name', 'type', 'entity_type', 'is_structured', 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix', 'date_of_birth', 'date_of_death', 'network_user_id', 'user_email', 'role', 'display_name' );
		foreach ( array_keys( $author ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return $this->validation_error( 'mcp_private_import_author_field_forbidden', 400, array( 'field' => 'authors[' . (int) $index . ']' ) );
			}
		}
		if ( array_key_exists( 'author_id', $author ) ) {
			$author_id = Free_Library_Input::strict_id( $author['author_id'] );
			if ( null === $author_id ) {
				return $this->validation_error( 'mcp_private_import_author_id_invalid', 400, array( 'field' => 'authors[' . (int) $index . '].author_id' ) );
			}
			$result = array( 'author_id' => $author_id );
			foreach ( array( 'role', 'display_name' ) as $field ) {
				if ( array_key_exists( $field, $author ) ) {
					if ( ! is_scalar( $author[ $field ] ) ) {
						return $this->validation_error( 'mcp_private_import_author_invalid', 400 );
					}
					$result[ $field ] = $this->text( $author[ $field ] );
				}
			}
			foreach ( array_keys( $author ) as $field ) {
				if ( ! in_array( $field, array( 'author_id', 'role', 'display_name' ), true ) ) {
					return $this->validation_error( 'mcp_private_import_author_id_payload_invalid', 400 );
				}
			}
			return $result;
		}

		$result = array();
		foreach ( $allowed as $field ) {
			if ( ! array_key_exists( $field, $author ) ) {
				continue;
			}
			if ( 'is_structured' === $field ) {
				if ( ! is_bool( $author[ $field ] ) ) {
					return $this->validation_error( 'mcp_private_import_author_invalid', 400 );
				}
				$result[ $field ] = $author[ $field ];
			} elseif ( 'network_user_id' === $field ) {
				$network_user_id = Free_Library_Input::strict_id( $author[ $field ] );
				if ( null === $network_user_id ) {
					return $this->validation_error( 'mcp_private_import_network_author_invalid', 400 );
				}
				$result[ $field ] = $network_user_id;
			} elseif ( ! is_scalar( $author[ $field ] ) ) {
				return $this->validation_error( 'mcp_private_import_author_invalid', 400 );
			} else {
				$result[ $field ] = $this->text( $author[ $field ] );
			}
		}
		$identity = $this->author_identity( $result );
		if ( '' === $identity ) {
			return $this->validation_error( 'mcp_private_import_author_name_required', 400, array( 'field' => 'authors[' . (int) $index . ']' ) );
		}
		$type = array_key_exists( 'type', $result ) ? $result['type'] : 'custom';
		if ( ! in_array( $type, array( 'custom', 'network' ), true ) ) {
			return $this->validation_error( 'mcp_private_import_author_type_invalid', 400 );
		}
		$result['type'] = $type;
		if ( 'network' === $type && empty( $result['network_user_id'] ) && empty( $result['user_email'] ) ) {
			return $this->validation_error( 'mcp_private_import_network_author_invalid', 400 );
		}
		if ( ! isset( $result['entity_type'] ) || '' === $result['entity_type'] ) {
			$result['entity_type'] = 'person';
		}
		return $result;
	}

	/**
	 * Normalize and validate the submitted PDF file metadata.
	 *
	 * @param array<string,mixed> $file File values submitted by the caller.
	 * @return array<string,mixed>|WP_Error Normalized file data or a validation error.
	 */
	private function normalize_file( array $file ) {
		$allowed = array( 'file_name', 'mime_type', 'file_size', 'content_sha256' );
		foreach ( array_keys( $file ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return $this->validation_error( 'mcp_private_import_file_field_forbidden', 400 );
			}
		}
		if ( ! isset( $file['file_name'] ) || ! is_scalar( $file['file_name'] ) ) {
			return $this->validation_error( 'mcp_private_import_file_name_required', 400 );
		}
		$raw_name = (string) $file['file_name'];
		if ( '' === trim( $raw_name ) || false !== strpos( $raw_name, "\0" ) || false !== strpos( $raw_name, '/' ) || false !== strpos( $raw_name, '\\' ) ) {
			return $this->validation_error( 'mcp_private_import_file_name_invalid', 400 );
		}
		$name = function_exists( 'sanitize_file_name' ) ? sanitize_file_name( $raw_name ) : preg_replace( '/[^A-Za-z0-9._-]/', '-', $raw_name );
		if ( ! is_string( $name ) || '' === $name ) {
			return $this->validation_error( 'mcp_private_import_file_name_invalid', 400 );
		}
		if ( ! isset( $file['mime_type'] ) || 'application/pdf' !== (string) $file['mime_type'] ) {
			return $this->validation_error( 'mcp_private_import_pdf_mime_required', 400 );
		}
		$size = $file['file_size'] ?? null;
		if ( ( ! is_int( $size ) && ! ( is_string( $size ) && ctype_digit( $size ) ) ) || (int) $size < 1 ) {
			return $this->validation_error( 'mcp_private_import_file_size_invalid', 400 );
		}
		$maximum = $this->maximum_provider_upload_size();
		// This workflow always adopts and encrypts the PDF server-side. Refuse
		// declarations the configured processing path cannot finish, before any
		// resumable session or staged row is created.
		$processing_maximum = 128 * 1024 * 1024;
		if ( function_exists( 'apply_filters' ) ) {
			$processing_maximum = max( 1, (int) apply_filters( 'free_library_max_gdrive_processing_bytes', $processing_maximum, 'application/pdf', $name ) );
		}
		$maximum = min( $maximum, $processing_maximum );
		if ( (int) $size > $maximum ) {
			return $this->validation_error( 'mcp_private_import_file_size_exceeded', 413, array( 'maximum_bytes' => $maximum ) );
		}
		$result = array(
			'file_name' => $name,
			'mime_type' => 'application/pdf',
			'file_size' => (int) $size,
		);
		if ( array_key_exists( 'content_sha256', $file ) ) {
			if ( ! is_string( $file['content_sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['content_sha256'] ) ) {
				return $this->validation_error( 'mcp_private_import_content_hash_invalid', 400 );
			}
			$result['content_sha256'] = $file['content_sha256'];
		}
		return $result;
	}

	/**
	 * Reuse the writer's already-established field/business validation when
	 * available.  This is intentionally read-only and runs before any lock or
	 * provider call; the service's own shape checks remain authoritative for
	 * injected test writers that do not expose the optional method.
	 *
	 * @param array<string,mixed> $normalized Normalized import fields.
	 * @return bool|WP_Error Whether validation passed or a validation error.
	 */
	private function validate_item_business( array $normalized ) {
		if ( ! isset( $normalized['item'] ) ) {
			return true;
		}
		try {
			$writer = $this->item_writer();
			if ( is_object( $writer ) && method_exists( $writer, 'validate_item_payload' ) ) {
				$result = $writer->validate_item_payload( $normalized['item'] );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				if ( false === $result ) {
					return $this->generic_error( 'mcp_private_import_item_invalid', 400 );
				}
			}
		} catch ( Throwable $error ) {
			return $this->generic_error( 'mcp_private_import_item_validation_failed', 400 );
		}
		return true;
	}

	/**
	 * Normalize a language code into its canonical casing.
	 *
	 * @param mixed $value Language value to normalize.
	 * @return string|WP_Error Normalized language code or a validation error.
	 */
	private function normalize_language( $value ) {
		$raw = trim( str_replace( '_', '-', (string) $value ) );
		if ( ! preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/D', $raw ) ) {
			return $this->validation_error( 'mcp_private_import_language_invalid', 400 );
		}
		$parts      = explode( '-', $raw );
		$parts[0]   = strtolower( $parts[0] );
		$part_count = count( $parts );
		for ( $i = 1; $i < $part_count; $i++ ) {
			$parts[ $i ] = preg_match( '/^[A-Za-z]{4}$/D', $parts[ $i ] ) ? ucfirst( strtolower( $parts[ $i ] ) ) : strtoupper( $parts[ $i ] );
		}
		return implode( '-', $parts );
	}

	/**
	 * Return the configured maximum provider upload size.
	 *
	 * @return int Maximum upload size in bytes.
	 */
	private function maximum_provider_upload_size() {
		$default = 2 * 1024 * 1024 * 1024;
		if ( function_exists( 'apply_filters' ) ) {
			$value = apply_filters( 'free_library_max_provider_upload_bytes', $default, 'application/pdf' );
			if ( is_numeric( $value ) && (int) $value > 0 ) {
				$default = (int) $value;
			}
		}
		return $default;
	}

	/**
	 * Whether the private PDF workflow can reach its Google Drive storage.
	 *
	 * Google is optional: a site without the SDK classes, or without a
	 * completed Drive authorization, keeps the tool unavailable instead of
	 * advertising work that would fail at stage. The MCP tool listing uses
	 * this check; per-file readiness additionally proves encryption.
	 *
	 * @return bool Whether Drive storage is available.
	 */
	public function is_available(): bool {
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
	 * Check whether the private PDF storage path is available for this file.
	 *
	 * @param array<string,mixed> $file Normalized PDF file details.
	 * @return bool|WP_Error Whether storage is ready or an availability error.
	 */
	private function private_pdf_storage_ready( array $file ) {
		if ( ! $this->is_available() ) {
			return $this->generic_error( 'mcp_private_import_provider_unavailable', 503 );
		}
		if ( ! function_exists( 'free_library_should_encrypt' ) ) {
			return $this->generic_error( 'mcp_private_import_private_storage_unavailable', 503 );
		}
		try {
			if ( ! free_library_should_encrypt( 'application/pdf', (int) $file['file_size'], (string) $file['file_name'] ) ) {
				return $this->generic_error( 'mcp_private_import_private_storage_unavailable', 503 );
			}
		} catch ( Throwable $error ) {
			return $this->generic_error( 'mcp_private_import_private_storage_unavailable', 503 );
		}
		return true;
	}

	/**
	 * Derive the operation reference for an idempotency key and actor.
	 *
	 * @param mixed $key Idempotency key supplied to the operation.
	 * @param mixed $actor WordPress principal identifier.
	 * @return string Hashed operation reference.
	 */
	private function operation_ref( $key, $actor ) {
		$secret = $this->site_secret();
		return hash_hmac( 'sha256', (string) $key, $secret . "\0" . (int) $actor . "\0" . self::DOMAIN );
	}

	/**
	 * Derive the service secret from the available WordPress salts.
	 *
	 * @return string Binary secret material.
	 */
	private function site_secret() {
		$parts = array();
		if ( function_exists( 'wp_salt' ) ) {
			try {
				$parts[] = (string) wp_salt( 'secure_auth' ); } catch ( Throwable $error ) {
				/* fall through */ }
		}
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $constant ) {
			if ( defined( $constant ) && '' !== (string) constant( $constant ) ) {
				$parts[] = (string) constant( $constant );
			}
		}
		if ( empty( $parts ) ) {
			$parts[] = 'free-library-site-secret-unavailable';
		}
		return hash( 'sha256', implode( "\0", $parts ), true );
	}

	/**
	 * Return the envelope codec over this installation's derived secret.
	 *
	 * @return Free_Library_MCP_Private_PDF_Envelope
	 */
	private function envelope_codec() {
		if ( null === $this->envelope_codec ) {
			$this->envelope_codec = new Free_Library_MCP_Private_PDF_Envelope( $this->site_secret() );
		}
		return $this->envelope_codec;
	}

	/**
	 * Hash the normalized item and file intent.
	 *
	 * @param array<string,mixed> $item Normalized item data.
	 * @param array<string,mixed> $file Normalized file data.
	 * @return string SHA-256 intent fingerprint.
	 */
	private function intent_fingerprint( array $item, array $file ) {
		return hash(
			'sha256',
			self::DOMAIN . ':intent\0' . $this->canonical_json(
				array(
					'item' => $item,
					'file' => $file,
				)
			)
		);
	}

	/**
	 * Build the preflight result from normalized input and collision data.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @param array<string,mixed> $collision Collision summary.
	 * @return array<string,mixed> Preflight response data.
	 */
	private function preflight_result( array $normalized, array $collision ) {
		return array(
			'trace_id'             => $normalized['trace_id'],
			'operation_state'      => 'preflight',
			'collision_count'      => (int) $collision['collision_count'],
			'collision_receipt'    => $collision['collision_receipt'],
			'candidates'           => $collision['candidates'],
			'storage_readiness'    => 'not_checked',
			'delivery_readiness'   => 'not_checked',
			'reader_compatibility' => 'not_probed',
			'projection_note'      => 'assets is a derived projection of versions and not a second import.',
		);
	}

	/**
	 * Read bounded collision candidates, including trashed items, without writing.
	 *
	 * @param array<string,mixed> $normalized Normalized import input used to build collision queries.
	 * @return array<string,mixed>|WP_Error Collision summary or an underlying read error.
	 */
	private function inspect_collisions( array $normalized ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$items_table   = Free_Library_Database::instance()->get_table_name( 'items' );
		$rel_table     = Free_Library_Database::instance()->get_table_name( 'item_author_relationships' );
		$authors_table = Free_Library_Database::instance()->get_table_name( 'authors' );
		$rows          = array();
		$title         = $this->normalized_compare_text( $normalized['item']['title'] );
		$slug          = $this->slug( $normalized['item']['title'] );
		$isbn          = $this->isbn( $normalized['item']['identifier_1'] ?? '' );
		$query         = "SELECT i.* FROM {$items_table} i WHERE (LOWER(i.title) = LOWER(%s) OR i.slug = %s";
		$args          = array( $normalized['item']['title'], $slug );
		if ( '' !== $isbn ) {
			// Loose ordered-character prefilter: the exact [0-9X] form is
			// compared in PHP below, so any separator or prefix style in the
			// stored identifier still reaches that check.
			$query .= ' OR UPPER(i.identifier_1) LIKE %s';
			$args[] = '%' . implode( '%', str_split( $isbn ) ) . '%';
		}
		$query .= ')';
		// What somebody else keeps private is no reason that could be given (ADR-0226).
		$known = Free_Library_Own_Works::known_sql( 'i' );
		if ( null !== $known ) {
			$query .= ' AND ' . $known['sql'];
			$args   = array_merge( $args, $known['query_params'] );
		}
		$query .= ' ORDER BY i.id ASC LIMIT ' . ( self::MAX_COLLISION_ROWS + 1 );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is assembled from canonical table identifiers and fixed clauses; every value is supplied to prepare immediately below.
		$found = $wpdb->get_results( $wpdb->prepare( $query, ...$args ) );
		$found = $this->admit_import_query_rows( $found, 'id', self::MAX_COLLISION_ROWS );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		foreach ( $found as $row ) {
			$rows[ (int) $row['id'] ] = $row;
		}

		$author_names = array();
		$author_ids   = array();
		foreach ( $normalized['item']['authors'] as $author ) {
			if ( isset( $author['author_id'] ) ) {
				$author_ids[] = (int) $author['author_id'];
			}
			$identity = $this->author_identity( $author );
			if ( '' !== $identity ) {
				$author_names[] = $identity;
			}
		}
		$author_conditions = array();
		$author_args       = array();
		if ( $author_ids ) {
			$author_conditions[] = 'r.author_id IN (' . implode( ',', array_fill( 0, count( $author_ids ), '%d' ) ) . ')';
			$author_args         = array_merge( $author_args, $author_ids );
		}
		if ( $author_names ) {
			$author_conditions[] = 'LOWER(a.name) IN (' . implode( ',', array_fill( 0, count( $author_names ), '%s' ) ) . ')';
			$author_args         = array_merge( $author_args, $author_names );
		}
		if ( $author_conditions ) {
			$author_query = "SELECT DISTINCT i.* FROM {$items_table} i INNER JOIN {$rel_table} r ON r.item_id = i.id INNER JOIN {$authors_table} a ON a.id = r.author_id WHERE (" . implode( ' OR ', $author_conditions ) . ')' . ( null === $known ? '' : ' AND ' . $known['sql'] ) . ' ORDER BY i.id ASC LIMIT ' . ( self::MAX_COLLISION_ROWS + 1 );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is assembled from canonical table identifiers and placeholder-only author clauses; values are prepared here.
			$found_authors = $wpdb->get_results( $wpdb->prepare( $author_query, ...array_merge( $author_args, $known['query_params'] ?? array() ) ) );
			$found_authors = $this->admit_import_query_rows( $found_authors, 'id', self::MAX_COLLISION_ROWS );
			if ( is_wp_error( $found_authors ) ) {
				return $found_authors;
			}
			foreach ( $found_authors as $row ) {
				$rows[ (int) $row['id'] ] = $row;
			}
		}

		$descriptors   = array();
		$candidates    = array();
		$candidate_ids = array();
		foreach ( $rows as $row ) {
			$candidate_id = (int) ( $row['id'] ?? 0 );
			if ( $candidate_id > 0 && ! $this->item_has_operation( $row, $normalized['operation_ref'] ) ) {
				$candidate_ids[] = $candidate_id;
			}
		}
		// One bounded query per chunk for each per-candidate family instead of
		// one query per candidate.
		$author_map = $this->candidate_author_map( $candidate_ids, $rel_table, $authors_table );
		if ( is_wp_error( $author_map ) ) {
			return $author_map;
		}
		$version_map = $this->candidate_version_map( $candidate_ids, $normalized['file'] );
		if ( is_wp_error( $version_map ) ) {
			return $version_map;
		}
		foreach ( $rows as $row ) {
			$candidate_id = (int) ( $row['id'] ?? 0 );
			if ( $candidate_id < 1 || $this->item_has_operation( $row, $normalized['operation_ref'] ) ) {
				continue;
			}
			$reasons = array();
			if ( $title === $this->normalized_compare_text( $row['title'] ?? '' ) ) {
				$reasons[] = 'title';
			}
			if ( '' !== $slug && $slug === $this->slug( $row['slug'] ?? '' ) ) {
				$reasons[] = 'slug';
			}
			if ( '' !== $isbn && $isbn === $this->isbn( $row['identifier_1'] ?? '' ) ) {
				$reasons[] = 'isbn';
			}
			if ( $this->author_set_matches( $author_map[ $candidate_id ] ?? array(), $normalized['item']['authors'] ) ) {
				$reasons[] = 'author_set';
			}
			$version_info = $version_map[ $candidate_id ] ?? array(
				'version_ids'   => array(),
				'content_match' => false,
			);
			if ( $version_info['content_match'] ) {
				$reasons[] = 'file_identity';
			}
			if ( empty( $reasons ) ) {
				continue;
			}
			$reasons = array_values( array_unique( array_intersect( $reasons, array( 'title', 'slug', 'isbn', 'author_set', 'file_identity' ) ) ) );
			sort( $reasons, SORT_STRING );
			$descriptor    = array(
				'id'            => $candidate_id,
				'status'        => (string) ( $row['status'] ?? '' ),
				'visibility'    => (string) ( $row['visibility'] ?? '' ),
				'owner_user_id' => (int) ( $row['author_id'] ?? 0 ),
				'version_ids'   => $version_info['version_ids'],
				'reasons'       => $reasons,
			);
			$descriptors[] = $descriptor;
			$candidate     = array( 'reasons' => $reasons );
			if ( $this->can_disclose_candidate( $row ) ) {
				$candidate = array_merge( $descriptor, array( 'redacted' => false ) );
			} else {
				$candidate['redacted'] = true;
			}
			$candidates[] = $candidate;
		}
		usort(
			$descriptors,
			static function ( $left, $right ) {
				return (int) $left['id'] <=> (int) $right['id'];
			}
		);
		usort(
			$candidates,
			static function ( $left, $right ) {
				return (int) ( $left['id'] ?? PHP_INT_MAX ) <=> (int) ( $right['id'] ?? PHP_INT_MAX );
			}
		);
		$receipt = hash(
			'sha256',
			self::DOMAIN . ':collision\0' . $this->canonical_json(
				array(
					'intent_fingerprint' => $normalized['intent_fingerprint'],
					'candidates'         => $descriptors,
				)
			)
		);
		$staged  = $this->find_operation_rows( $normalized['operation_ref'], $normalized['actor_user_id'] );
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		return array(
			'collision_count'   => count( $descriptors ),
			'collision_receipt' => $receipt,
			'candidates'        => $candidates,
			'staged_identity'   => $staged ? array( 'staged_version_id' => (int) $staged[0]['id'] ) : null,
		);
	}

	/**
	 * Load the version summary for each candidate item in bounded chunks.
	 *
	 * @param list<int>           $item_ids Candidate item identifiers.
	 * @param array<string,mixed> $file File data used to read the candidate content hash.
	 * @return array<int,array{version_ids:list<int>,content_match:bool}>|WP_Error Summary by item or database-unavailable error.
	 */
	private function candidate_version_map( array $item_ids, array $file ) {
		global $wpdb;
		if ( array() === $item_ids ) {
			return array();
		}
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$map   = array();
		foreach ( array_chunk( $item_ids, self::COLLISION_QUERY_CHUNK ) as $chunk ) {
			$requested    = array_fill_keys( $chunk, true );
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The table identifier comes from the canonical database map and the placeholder list is generated from the bounded chunk of prepared item IDs.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source_metadata, source_hash, item_id FROM {$table} WHERE item_id IN ({$placeholders}) ORDER BY item_id ASC, id ASC", ...$chunk ) );
			$rows = $this->admit_import_query_rows( $rows );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $row ) {
				$item_id = (int) ( $row['item_id'] ?? 0 );
				if ( ! isset( $requested[ $item_id ] ) ) {
					return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
				}
				if ( ! isset( $map[ $item_id ] ) ) {
					$map[ $item_id ] = array(
						'version_ids'   => array(),
						'content_match' => false,
					);
				}
				$map[ $item_id ]['version_ids'][] = (int) $row['id'];
				$metadata                        = $this->decode_json( $row['source_metadata'] ?? null );
				$stored_hash                     = is_array( $metadata ) ? (string) ( $metadata['content_sha256'] ?? ( $metadata['mcp_private_import']['content_sha256'] ?? '' ) ) : '';
				if ( '' !== (string) ( $file['content_sha256'] ?? '' ) && hash_equals( (string) $file['content_sha256'], $stored_hash ) ) {
					$map[ $item_id ]['content_match'] = true;
				}
			}
		}
		return $map;
	}

	/**
	 * Load candidate author relationships in bounded chunks.
	 *
	 * @param list<int> $item_ids Candidate item identifiers.
	 * @param mixed     $rel_table Relationship table identifier.
	 * @param mixed     $authors_table Author table identifier.
	 * @return array<int,list<array{author_id:int,name:string}>>|WP_Error Relationships by item or unavailable-query error.
	 */
	private function candidate_author_map( array $item_ids, $rel_table, $authors_table ) {
		global $wpdb;
		if ( array() === $item_ids ) {
			return array();
		}
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$map = array();
		foreach ( array_chunk( $item_ids, self::COLLISION_QUERY_CHUNK ) as $chunk ) {
			$requested    = array_fill_keys( $chunk, true );
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Both table identifiers are canonical and the placeholder list is generated from the bounded chunk of prepared item IDs.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT r.author_id, r.item_id, COALESCE(NULLIF(r.display_name, ''), a.name, '') AS effective_name FROM {$rel_table} r INNER JOIN {$authors_table} a ON a.id = r.author_id WHERE r.item_id IN ({$placeholders}) ORDER BY r.item_id ASC, r.id ASC", ...$chunk ) );
			$found = $this->admit_import_query_rows( $found, 'author_id' );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			foreach ( $found as $relationship ) {
				$item_id = (int) ( $relationship['item_id'] ?? 0 );
				if ( ! isset( $requested[ $item_id ] ) || ! array_key_exists( 'effective_name', $relationship ) || ! is_string( $relationship['effective_name'] ) ) {
					return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
				}
				$map[ $item_id ][] = array(
					'author_id' => (int) $relationship['author_id'],
					'name'      => $this->normalized_compare_text( $relationship['effective_name'] ),
				);
			}
		}
		return $map;
	}

	/**
	 * Compare one candidate's canonical author relationships with requested authors.
	 *
	 * @param list<array{author_id:int,name:string}> $relationships Canonical relationships for one item.
	 * @param list<array<string,mixed>>              $authors Proposed normalized author values.
	 * @return bool Whether the canonical relationship set matches exactly.
	 */
	private function author_set_matches( array $relationships, array $authors ): bool {
		if ( array() === $relationships ) {
			return false;
		}
		$remaining = $relationships;
		foreach ( $authors as $author ) {
			$match = null;
			foreach ( $remaining as $index => $relationship ) {
				if ( isset( $author['author_id'] ) ) {
					if ( (int) $author['author_id'] === $relationship['author_id'] ) {
						$match = $index;
						break;
					}
				} elseif ( $this->normalized_compare_text( $this->author_identity( $author ) ) === $relationship['name'] ) {
					$match = $index;
					break;
				}
			}
			if ( null === $match ) {
				return false;
			}
			unset( $remaining[ $match ] );
		}
		return array() === $remaining;
	}

	/**
	 * Check whether candidate details may be disclosed to the actor.
	 *
	 * @param array<string,mixed> $row Candidate item row.
	 * @return bool Whether candidate details may be disclosed.
	 */
	private function can_disclose_candidate( array $row ) {
		// Ownership and editorial capabilities cannot substitute for item policy,
		// including optional LMS authority over course projections.
		if ( function_exists( 'free_library_can_user_access_item' ) ) {
			try {
				return (bool) free_library_can_user_access_item( (object) $row, 'view', '' );
			} catch ( Throwable $error ) {
				return false; }
		}
		return false;
	}

	/**
	 * Check whether an item row carries the requested operation marker.
	 *
	 * @param array<string,mixed> $row Candidate item row.
	 * @param mixed               $operation_ref Operation reference to match.
	 * @return bool Whether the row carries the operation marker.
	 */
	private function item_has_operation( array $row, $operation_ref ) {
		$extra = $this->decode_json( $row['extra_data'] ?? null );
		return is_array( $extra ) && is_array( $extra['mcp_private_import'] ?? null ) && hash_equals( (string) $operation_ref, (string) ( $extra['mcp_private_import']['operation_ref'] ?? '' ) );
	}

	/**
	 * Stage the normalized PDF import under its operation reference.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @return array<string,mixed>|WP_Error Stage result or an operation error.
	 */
	private function execute_stage( array $normalized ) {
		$sessions = $this->find_operation_rows( $normalized['operation_ref'], $normalized['actor_user_id'] );
		if ( is_wp_error( $sessions ) ) {
			return $sessions;
		}
		if ( $sessions ) {
			$session = $sessions[0];
			$intent  = $this->assert_session_intent( $session, $normalized );
			if ( is_wp_error( $intent ) ) {
				return $intent;
			}
			if ( $normalized['preflight_receipt'] !== (string) $session['envelope']['collision_receipt'] ) {
				return $this->generic_error( 'mcp_private_import_collision_receipt_drift', 409 );
			}
			$result = $this->state_result( $normalized, $session );
			if ( 'staged' === (string) $session['envelope']['lifecycle'] && isset( $session['envelope']['encrypted_upload_url'] ) ) {
				$private = $this->verify_private_staged_upload( $session );
				if ( is_wp_error( $private ) ) {
					return $private;
				}
				$upload_url = $this->decrypt_upload_url( $session['envelope']['encrypted_upload_url'] );
				if ( is_wp_error( $upload_url ) ) {
					return $upload_url;
				}
				$result['upload_url'] = $upload_url;
			}
			return $result;
		}
		$collision = $this->inspect_collisions( $normalized );
		if ( is_wp_error( $collision ) ) {
			return $collision;
		}
		if ( $normalized['preflight_receipt'] !== $collision['collision_receipt'] ) {
			return $this->generic_error( 'mcp_private_import_collision_receipt_drift', 409 );
		}
		if ( $collision['collision_count'] > 0 && empty( $normalized['accept_collisions'] ) ) {
			return $this->collision_warning( $normalized, $collision );
		}

		$response = $this->call_upload_controller( 'stage', $normalized );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$staged_id   = $this->response_integer( $response, array( 'staged_file_id', 'staged_version_id', 'library_version_id', 'file_id', 'id' ) );
		$upload_url  = isset( $response['upload_url'] ) && is_string( $response['upload_url'] ) ? $response['upload_url'] : '';
		$provider_id = isset( $response['gdrive_id'] ) && is_scalar( $response['gdrive_id'] ) ? (string) $response['gdrive_id'] : '';
		if ( $staged_id < 1 || '' === $upload_url || '' === $provider_id ) {
			if ( $staged_id > 0 ) {
				$this->compensate_stage( $staged_id, $normalized['actor_user_id'] );
			}
			return $this->generic_error( 'mcp_private_import_stage_invalid_response', 502 );
		}
		foreach ( array( 'staged_version_id', 'library_version_id', 'file_id', 'id' ) as $alias ) {
			if ( array_key_exists( $alias, $response ) && (int) $response[ $alias ] !== $staged_id ) {
				$this->compensate_stage( $staged_id, $normalized['actor_user_id'] );
				return $this->generic_error( 'mcp_private_import_stage_id_mismatch', 502 );
			}
		}
		$encrypted = $this->encrypt_upload_url( $upload_url );
		if ( is_wp_error( $encrypted ) ) {
			$this->compensate_stage( $staged_id, $normalized['actor_user_id'] );
			return $encrypted;
		}
		$envelope                      = array(
			'schema_version'       => self::ENVELOPE_VERSION,
			'operation_ref'        => $normalized['operation_ref'],
			'trace_id'             => $normalized['trace_id'],
			'intent_fingerprint'   => $normalized['intent_fingerprint'],
			'collision_receipt'    => $collision['collision_receipt'],
			'lifecycle'            => 'staged',
			'created_at_gmt'       => $this->now_gmt(),
			'encrypted_upload_url' => $encrypted,
		);
		$envelope['authority_receipt'] = $this->envelope_authority_receipt( $envelope );
		if ( isset( $normalized['file']['content_sha256'] ) ) {
			$envelope['content_sha256'] = $normalized['file']['content_sha256'];
		}
		$patched = $this->patch_staged_metadata(
			$staged_id,
			$normalized['actor_user_id'],
			array(
				'upload_state'       => 'pending',
				'provider'           => 'google_drive',
				'mcp_private_import' => $envelope,
				'arrival_name'       => $normalized['arrival_name'],
			),
			$envelope
		);
		if ( is_wp_error( $patched ) ) {
			$this->compensate_stage( $staged_id, $normalized['actor_user_id'] );
			return $patched;
		}
		$session              = $patched;
		$result               = $this->state_result( $normalized, $session );
		$result['upload_url'] = $upload_url;
		return $result;
	}

	/**
	 * Process the staged PDF import through the upload controller.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @return array<string,mixed>|WP_Error Process result or an operation error.
	 */
	private function execute_process( array $normalized ) {
		$sessions = $this->find_operation_rows( $normalized['operation_ref'], $normalized['actor_user_id'] );
		if ( is_wp_error( $sessions ) ) {
			return $sessions;
		}
		if ( ! $sessions ) {
			return $this->generic_error( 'mcp_private_import_not_found', 404 );
		}
		$session   = $sessions[0];
		$authority = $this->assert_session_intent( $session, $normalized );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		if ( 'complete' === $session['envelope']['lifecycle'] || 'processed' === $session['envelope']['lifecycle'] ) {
			return $this->state_result( $normalized, $session );
		}
		if ( 'staged' === $session['envelope']['lifecycle'] && 'ready' === (string) $session['readiness_status'] ) {
			if ( 0 !== (int) $session['item_id'] || (int) $session['author_id'] !== (int) $normalized['actor_user_id'] || 'google_drive' !== (string) $session['source_type'] || 'pdf' !== strtolower( (string) $session['file_type'] ) || empty( $session['is_encrypted'] ) ) {
				return $this->generic_error( 'mcp_private_import_process_row_invalid', 409 );
			}
			$envelope = $this->processed_envelope( $session );
			$metadata = $this->processed_metadata( $session['metadata'], $envelope );
			$updated  = $this->update_version_metadata( (int) $session['id'], $normalized['actor_user_id'], $metadata, $envelope );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			return $this->state_result( $normalized, $updated );
		}
		if ( 'staged' !== $session['envelope']['lifecycle'] || 0 !== (int) $session['item_id'] || 'google_drive' !== (string) $session['source_type'] ) {
			return $this->generic_error( 'mcp_private_import_staged_row_invalid', 409 );
		}
		$response = $this->call_upload_controller( 'process', $normalized, $session );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$returned_id = $this->response_integer( $response, array( 'staged_file_id', 'staged_version_id', 'library_version_id', 'file_id', 'id' ) );
		if ( $returned_id !== (int) $session['id'] ) {
			return $this->generic_error( 'mcp_private_import_process_id_mismatch', 502 );
		}
		$promoted_provider_id = isset( $response['gdrive_file_id'] ) && is_scalar( $response['gdrive_file_id'] ) ? trim( (string) $response['gdrive_file_id'] ) : '';
		if ( '' === $promoted_provider_id ) {
			return $this->generic_error( 'mcp_private_import_process_provider_id_invalid', 502 );
		}
		$fresh = $this->load_version( (int) $session['id'] );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		if ( ! $fresh || 0 !== (int) $fresh['item_id'] || (int) $fresh['author_id'] !== (int) $normalized['actor_user_id'] || 'google_drive' !== (string) $fresh['source_type'] || 'pdf' !== strtolower( (string) $fresh['file_type'] ) || empty( $fresh['is_encrypted'] ) || 'ready' !== (string) $fresh['readiness_status'] || ! hash_equals( $promoted_provider_id, (string) $fresh['source_value'] ) ) {
			return $this->generic_error( 'mcp_private_import_process_row_invalid', 409 );
		}
		$envelope = $this->processed_envelope( $fresh );
		$metadata = $this->processed_metadata( $fresh['metadata'], $envelope );
		$updated  = $this->update_version_metadata( (int) $session['id'], $normalized['actor_user_id'], $metadata, $envelope );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		return $this->state_result( $normalized, $updated );
	}

	/**
	 * Finalize a processed import using its current session state.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @return array<string,mixed>|WP_Error Finalization result or an operation error.
	 */
	private function execute_finalize( array $normalized ) {
		$sessions = $this->find_operation_rows( $normalized['operation_ref'], $normalized['actor_user_id'] );
		if ( is_wp_error( $sessions ) ) {
			return $sessions;
		}
		if ( ! $sessions ) {
			return $this->generic_error( 'mcp_private_import_not_found', 404 );
		}
		$session = $sessions[0];
		$intent  = $this->assert_session_intent( $session, $normalized );
		if ( is_wp_error( $intent ) ) {
			return $intent;
		}
		if ( 'complete' === $session['envelope']['lifecycle'] && (int) $session['item_id'] > 0 ) {
			return $this->complete_result_from_session( $normalized, $session );
		}
		$collision = $this->inspect_collisions( $normalized );
		if ( is_wp_error( $collision ) ) {
			return $collision;
		}
		$receipt_drift = $normalized['preflight_receipt'] !== $collision['collision_receipt'];
		if ( $receipt_drift ) {
			return $this->collision_warning( $normalized, $collision );
		}
		if ( $collision['collision_count'] > 0 && empty( $normalized['accept_collisions'] ) ) {
			return $this->collision_warning( $normalized, $collision );
		}

		$items = $this->find_operation_items( $normalized );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		if ( 'processed' !== $session['envelope']['lifecycle'] || 'ready' !== (string) $session['readiness_status'] ) {
			return $this->generic_error( 'mcp_private_import_process_required', 409 );
		}
		if ( 'pdf' !== strtolower( (string) $session['file_type'] ) || empty( $session['is_encrypted'] ) ) {
			return $this->generic_error( 'mcp_private_import_private_storage_unavailable', 409 );
		}
		$item_id  = 0;
		$item_row = null;
		if ( $items ) {
			$item_row = $items[0]['row'];
			if ( (int) ( $item_row['author_id'] ?? 0 ) !== (int) $normalized['actor_user_id'] || 'private' !== (string) ( $item_row['visibility'] ?? '' ) ) {
				return $this->generic_error( 'mcp_private_import_existing_item_forbidden', 403 );
			}
			if ( ! empty( $item_row['sharing_token'] ) ) {
				return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
			}
			$item_id = (int) $item_row['id'];
		}
		if ( (int) $session['item_id'] > 0 ) {
			if ( $item_id !== (int) $session['item_id'] ) {
				return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
			}
			return $this->complete_attached_session( $normalized, $session, $item_row, $collision['collision_receipt'] );
		}
		$payload = $this->item_payload( $normalized, $session, $item_id );
		$writer  = $this->item_writer();
		try {
			if ( $item_id > 0 ) {
				$revision = (int) ( $item_row['content_revision'] ?? 0 );
				if ( $revision > 0 ) {
					$payload['expected_revision'] = $revision;
				}
				$saved = $writer->update_item( $item_id, $payload );
			} else {
				$saved = $writer->create_item( $payload, null, false );
			}
		} catch ( Throwable $error ) {
			return $this->generic_error( 'mcp_private_import_item_write_failed', 500 );
		}
		if ( is_wp_error( $saved ) ) {
			return $this->generic_error( 'mcp_private_import_item_write_failed', 500 );
		}
		if ( $item_id < 1 ) {
			$item_id = $this->response_integer( $saved, array( 'id', 'item_id' ) );
		}
		if ( $item_id < 1 ) {
			return $this->generic_error( 'mcp_private_import_item_write_failed', 500 );
		}
		$item    = $this->load_item( $item_id );
		$version = $this->load_version( (int) $session['id'] );
		if ( is_wp_error( $item ) || is_wp_error( $version ) || ! $item || ! $version ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 500 );
		}
		if ( (int) $item['author_id'] !== (int) $normalized['actor_user_id'] || 'private' !== (string) $item['visibility'] || 'publish' !== (string) $item['status'] || ! empty( $item['sharing_token'] ) || (int) $version['item_id'] !== $item_id || (int) $version['id'] !== (int) $session['id'] || 'ready' !== (string) $version['readiness_status'] || 'google_drive' !== (string) $version['source_type'] || 'pdf' !== (string) $version['file_type'] || empty( $version['is_encrypted'] ) ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		$cover_state = $this->effective_cover_state( $session['envelope'] );
		if ( 'staged' === $cover_state && ! $this->item_cover_is_protected( $item ) ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		if ( 'attached' === $cover_state && ! $this->item_cover_is_protected( $item ) ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		if ( 'not_generated' === $cover_state && ! array_key_exists( 'cover_state', $session['envelope'] ) ) {
			$session['envelope']['cover_state'] = 'not_generated';
		}
		$envelope                     = $session['envelope'];
		$envelope['lifecycle']        = 'complete';
		$envelope['completed_at_gmt'] = $this->now_gmt();
		if ( 'staged' === $cover_state ) {
			$envelope['cover_state'] = 'attached';
		}
		unset( $envelope['encrypted_upload_url'] );
		$envelope['authority_receipt'] = $this->envelope_authority_receipt( $envelope );
		$metadata                      = $this->processed_metadata( $version['metadata'], $envelope );
		if ( 'staged' === $cover_state || 'attached' === (string) ( $envelope['cover_state'] ?? '' ) ) {
			unset( $metadata['staged_preview_path'] );
		}
		$updated = $this->update_version_metadata( (int) $session['id'], $normalized['actor_user_id'], $metadata, $envelope );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		$version = $updated;
		return $this->complete_result( $normalized, $item, $version );
	}

	/**
	 * Complete recovery for an item already attached to a staged session.
	 *
	 * @param array<string,mixed> $normalized Normalized import fields.
	 * @param array<string,mixed> $session Validated staged session data.
	 * @param array<string,mixed> $item Persisted item row.
	 * @param mixed               $collision_receipt Current collision receipt.
	 * @return array<string,mixed>|WP_Error Completion result or a finite error.
	 */
	private function complete_attached_session( array $normalized, array $session, array $item, $collision_receipt ) {
		if ( (int) $item['author_id'] !== (int) $normalized['actor_user_id'] || 'private' !== (string) $item['visibility'] || 'publish' !== (string) $item['status'] ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		$item = $this->load_item( (int) $item['id'] );
		if ( is_wp_error( $item ) || ! $item || ! empty( $item['sharing_token'] ) ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		$version = $this->load_version( (int) $session['id'] );
		if ( is_wp_error( $version ) || ! $version ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		$cover_state = $this->effective_cover_state( $session['envelope'] );
		if ( 'not_generated' === $cover_state && ! array_key_exists( 'cover_state', $session['envelope'] ) ) {
			$session['envelope']['cover_state'] = 'not_generated';
		}
		if ( 'staged' === $cover_state && ! $this->item_cover_is_protected( $item ) ) {
			$writer_session             = $session;
			$writer_session['metadata'] = $version['metadata'];
			$payload                    = $this->item_payload( $normalized, $writer_session, (int) $item['id'] );
			$revision                   = (int) ( $item['content_revision'] ?? 0 );
			if ( $revision > 0 ) {
				$payload['expected_revision'] = $revision;
			}
			try {
				$saved = $this->item_writer()->update_item( (int) $item['id'], $payload );
			} catch ( Throwable $error ) {
				return $this->generic_error( 'mcp_private_import_item_write_failed', 500 );
			}
			if ( is_wp_error( $saved ) ) {
				return $this->generic_error( 'mcp_private_import_item_write_failed', 500 );
			}
			$item    = $this->load_item( (int) $item['id'] );
			$version = $this->load_version( (int) $session['id'] );
			if ( is_wp_error( $item ) || is_wp_error( $version ) || ! $item || ! $version ) {
				return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
			}
		}
		if ( (int) $item['author_id'] !== (int) $normalized['actor_user_id'] || 'private' !== (string) $item['visibility'] || 'publish' !== (string) $item['status'] || ! empty( $item['sharing_token'] ) || (int) $version['item_id'] !== (int) $item['id'] || (int) $version['id'] !== (int) $session['id'] || 'ready' !== (string) $version['readiness_status'] || 'google_drive' !== (string) $version['source_type'] || 'pdf' !== strtolower( (string) $version['file_type'] ) || empty( $version['is_encrypted'] ) || ( 'staged' === $cover_state && ! $this->item_cover_is_protected( $item ) ) || ( 'attached' === $cover_state && ! $this->item_cover_is_protected( $item ) ) ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		if ( 'staged' === $cover_state ) {
			$session['envelope']['cover_state'] = 'attached';
		}
		$envelope                      = $session['envelope'];
		$envelope['lifecycle']         = 'complete';
		$envelope['completed_at_gmt']  = $this->now_gmt();
		$envelope['collision_receipt'] = (string) $collision_receipt;
		unset( $envelope['encrypted_upload_url'] );
		$envelope['authority_receipt'] = $this->envelope_authority_receipt( $envelope );
		$metadata                      = $this->processed_metadata( $version['metadata'], $envelope );
		if ( 'staged' === $cover_state || 'attached' === (string) ( $envelope['cover_state'] ?? '' ) ) {
			unset( $metadata['staged_preview_path'] );
		}
		$version = $this->update_version_metadata( (int) $session['id'], $normalized['actor_user_id'], $metadata, $envelope );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		return $this->complete_result( $normalized, $item, $version );
	}

	/**
	 * Read and format status for the normalized operation.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @return array<string,mixed>|WP_Error Status result or an operation error.
	 */
	private function execute_status( array $normalized ) {
		$sessions = $this->find_operation_rows( $normalized['operation_ref'], $normalized['actor_user_id'] );
		if ( is_wp_error( $sessions ) ) {
			return $sessions;
		}
		if ( ! $sessions ) {
			return $this->generic_error( 'mcp_private_import_not_found', 404 );
		}
		$session   = $sessions[0];
		$authority = $this->assert_session_intent( $session, $normalized );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		if ( (int) $session['item_id'] > 0 ) {
			$authority                       = $normalized;
			$authority['intent_fingerprint'] = $session['envelope']['intent_fingerprint'];
			if ( 'complete' === $session['envelope']['lifecycle'] ) {
				return $this->complete_result_from_session( $authority, $session );
			}
			$items = $this->find_operation_items( $authority );
			if ( is_wp_error( $items ) ) {
				return $items;
			}
			if ( 1 !== count( $items ) || (int) $items[0]['row']['id'] !== (int) $session['item_id'] || 'private' !== (string) $items[0]['row']['visibility'] || 'publish' !== (string) $items[0]['row']['status'] || ! empty( $items[0]['row']['sharing_token'] ) ) {
				return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
			}
		}
		return $this->state_result( $normalized, $session );
	}

	/**
	 * Build a collision warning response from the preflight summary.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @param array<string,mixed> $collision Current collision summary.
	 * @return array<string,mixed> Collision warning response data.
	 */
	private function collision_warning( array $normalized, array $collision ) {
		return array(
			'trace_id'              => $normalized['trace_id'],
			'operation_state'       => 'collision_warning',
			'collision_warning'     => true,
			'collision_count'       => (int) $collision['collision_count'],
			'collision_receipt'     => $collision['collision_receipt'],
			'candidates'            => $collision['candidates'],
			'write_performed'       => false,
			'provider_io_performed' => false,
			'storage_readiness'     => 'not_checked',
			'delivery_readiness'    => 'not_checked',
			'reader_compatibility'  => 'not_probed',
		);
	}

	/**
	 * Invoke an upload-controller operation for the normalized import.
	 *
	 * @param mixed                    $operation Upload-controller operation name.
	 * @param array<string,mixed>      $normalized Normalized import data.
	 * @param array<string,mixed>|null $session Staged session data, when the operation uses one.
	 * @return array<string,mixed>|WP_Error Controller response data or an operation error.
	 */
	private function call_upload_controller( $operation, array $normalized, ?array $session = null ) {
		$controller = $this->upload_controller();
		if ( ! is_object( $controller ) ) {
			return $this->generic_error( 'mcp_private_import_upload_unavailable', 503 );
		}
		if ( ! class_exists( 'WP_REST_Request' ) ) {
			return $this->generic_error( 'mcp_private_import_upload_unavailable', 503 );
		}
		try {
			$route   = 'stage' === $operation ? '/free-library/v1/uploads/gdrive-url' : '/free-library/v1/uploads/process-gdrive-file';
			$request = new WP_REST_Request( 'POST', $route );
			if ( 'stage' === $operation ) {
				$request->set_param( 'file_name', $normalized['file']['file_name'] );
				$request->set_param( 'file_type', 'application/pdf' );
				$request->set_param( 'file_size', (int) $normalized['file']['file_size'] );
				$response = $controller->get_private_pdf_upload_url( $request );
			} else {
				$request->set_param( 'gdrive_id', (string) $session['source_value'] );
				$request->set_param( 'staged_file_id', (int) $session['id'] );
				$request->set_param( 'visibility', 'private' );
				$request->set_param( 'auto_select_cover', true );
				$response = $controller->process_gdrive_file( $request );
			}
		} catch ( Throwable $error ) {
			return $this->generic_error( 'mcp_private_import_provider_failed', 502 );
		}
		if ( is_wp_error( $response ) ) {
			return $this->generic_error( 'mcp_private_import_provider_failed', 502 );
		}
		$data = $this->response_data( $response );
		if ( ! is_array( $data ) ) {
			return $this->generic_error( 'mcp_private_import_provider_failed', 502 );
		}
		return $data;
	}

	/**
	 * Reprove provider ownership before returning any retained plaintext session.
	 *
	 * @param array<string,mixed> $session Exact actor-owned native stage.
	 * @return true|WP_Error Current provider proof or a redacted refusal.
	 */
	private function verify_private_staged_upload( array $session ) {
		try {
			$controller = $this->upload_controller();
			if ( is_object( $controller ) && method_exists( $controller, 'verify_private_pdf_stage' )
				&& true === $controller->verify_private_pdf_stage( (string) $session['source_value'] ) ) {
				return true;
			}
		} catch ( Throwable $error ) {
			return $this->generic_error( 'mcp_private_import_staging_privacy_unavailable', 503 );
		}
		return $this->generic_error( 'mcp_private_import_staging_privacy_unavailable', 503 );
	}

	/**
	 * Run best-effort compensation for a staged upload.
	 *
	 * @param mixed $staged_id Staged version identifier.
	 * @param mixed $actor WordPress principal identifier.
	 * @return void
	 */
	private function compensate_stage( $staged_id, $actor ) {
		try {
			$media = $this->media_service();
			if ( is_object( $media ) && method_exists( $media, 'cancel_staged_upload' ) ) {
				$media->cancel_staged_upload( (int) $staged_id, (int) $actor, $this->is_editor() );
			}
		} catch ( Throwable $error ) {
			// Compensation is intentionally best effort; no provider detail is
			// allowed to replace the finite failure returned to the client.
		}
	}

	/**
	 * Write the initial import envelope to a staged version row.
	 *
	 * @param mixed               $version_id Staged version identifier.
	 * @param mixed               $actor WordPress principal identifier.
	 * @param array<string,mixed> $metadata Metadata to persist.
	 * @param array<string,mixed> $envelope Expected import envelope.
	 * @return array<string,mixed>|WP_Error Updated version data or an operation error.
	 */
	private function patch_staged_metadata( $version_id, $actor, array $metadata, array $envelope ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		// The controller intentionally creates a plain pending row first; its
		// MCP envelope is the first durable marker written by this service.
		$row = $this->load_version_row( $version_id );
		if ( is_wp_error( $row ) || ! $row || 0 !== (int) $row['item_id'] || (int) $row['author_id'] !== (int) $actor || 'google_drive' !== (string) $row['source_type'] || 'pending' !== (string) $row['readiness_status'] || empty( $row['provider_managed'] ) ) {
			return $this->generic_error( 'mcp_private_import_stage_row_invalid', 409 );
		}
		$json = $this->json( $metadata );
		if ( false === $wpdb->update(
			$table,
			array( 'source_metadata' => $json ),
			array(
				'id'               => (int) $version_id,
				'item_id'          => 0,
				'author_id'        => (int) $actor,
				'source_type'      => 'google_drive',
				'readiness_status' => 'pending',
			),
			array( '%s' ),
			array( '%d', '%d', '%d', '%s', '%s' )
		) || $this->db_error() ) {
			return $this->generic_error( 'mcp_private_import_stage_metadata_failed', 500 );
		}
		$fresh = $this->load_version( $version_id );
		if ( is_wp_error( $fresh ) || ! $fresh || ! $this->envelope_equal( $fresh['envelope'], $envelope ) ) {
			return $this->generic_error( 'mcp_private_import_stage_metadata_failed', 500 );
		}
		return $fresh;
	}

	/**
	 * Update and verify import metadata on an existing version row.
	 *
	 * @param mixed               $version_id Version identifier.
	 * @param mixed               $actor WordPress principal identifier.
	 * @param array<string,mixed> $metadata Metadata to persist.
	 * @param array<string,mixed> $envelope Expected import envelope.
	 * @return array<string,mixed>|WP_Error Updated version data or an operation error.
	 */
	private function update_version_metadata( $version_id, $actor, array $metadata, array $envelope ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$row   = $this->load_version( $version_id );
		if ( is_wp_error( $row ) || ! $row || (int) $row['author_id'] !== (int) $actor || 'google_drive' !== (string) $row['source_type'] ) {
			return $this->generic_error( 'mcp_private_import_version_invalid', 409 );
		}
		if ( false === $wpdb->update(
			$table,
			array( 'source_metadata' => $this->json( $metadata ) ),
			array(
				'id'        => (int) $version_id,
				'author_id' => (int) $actor,
			),
			array( '%s' ),
			array( '%d', '%d' )
		) || $this->db_error() ) {
			return $this->generic_error( 'mcp_private_import_metadata_failed', 500 );
		}
		$fresh = $this->load_version( $version_id );
		if ( is_wp_error( $fresh ) || ! $fresh || ! $this->envelope_equal( $fresh['envelope'], $envelope ) ) {
			return $this->generic_error( 'mcp_private_import_metadata_failed', 500 );
		}
		return $fresh;
	}

	/**
	 * Find at most one usable session for the exact actor and operation marker.
	 *
	 * @param mixed $operation_ref Normalized operation reference.
	 * @param mixed $actor Normalized WordPress principal identifier.
	 * @return list<array<array-key,mixed>>|WP_Error Matching session rows or a finite lookup error.
	 */
	private function find_operation_rows( $operation_ref, $actor ): array|WP_Error {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$like  = '%' . $operation_ref . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is canonical; actor and exact operation marker are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE author_id = %d AND source_metadata LIKE %s ORDER BY id ASC LIMIT 2", (int) $actor, $like ) );
		$rows = $this->admit_import_query_rows( $rows, 'id', 2 );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$result = array();
		foreach ( $rows as $row ) {
			$metadata = $this->decode_json( $row['source_metadata'] ?? null );
			if ( ! is_array( $metadata ) || ! isset( $metadata['mcp_private_import'] ) ) {
				return $this->generic_error( 'mcp_private_import_envelope_corrupt', 409 );
			}
			$envelope = $this->validate_envelope( $metadata['mcp_private_import'] );
			if ( is_wp_error( $envelope ) ) {
				return $envelope;
			}
			if ( ! hash_equals( (string) $operation_ref, (string) $envelope['operation_ref'] ) ) {
				return $this->generic_error( 'mcp_private_import_envelope_corrupt', 409 );
			}
			$row['metadata'] = $metadata;
			$row['envelope'] = $envelope;
			$result[]        = $row;
		}
		if ( count( $result ) > 1 ) {
			return $this->generic_error( 'mcp_private_import_operation_ambiguous', 409 );
		}
		return $result;
	}

	/**
	 * Admit native import lookup rows before interpreting a missing match.
	 *
	 * @param mixed    $rows Native query result.
	 * @param string   $identity_field Selected item/version or relationship identity.
	 * @param int|null $maximum Maximum admitted rows, when bounded.
	 * @return list<array<array-key,mixed>>|WP_Error Admitted rows or an unavailable-query error.
	 * @phpstan-impure
	 */
	private function admit_import_query_rows( $rows, string $identity_field = 'id', ?int $maximum = null ): array|WP_Error {
		if ( $this->db_error() || ! is_array( $rows ) || ! array_is_list( $rows ) || ( null !== $maximum && count( $rows ) > $maximum ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$result = array();
		foreach ( $rows as $raw ) {
			if ( ! is_object( $raw ) && ! is_array( $raw ) ) {
				return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
			}
			$row         = $this->row_array( $raw );
			$stored_id   = $row[ $identity_field ] ?? null;
			$id_is_valid = is_int( $stored_id ) && 0 < $stored_id;
			if ( is_string( $stored_id ) ) {
				$id_is_valid = 0 < (int) $stored_id && (string) (int) $stored_id === $stored_id;
			}
			if ( ! $id_is_valid ) {
				return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
			}
			$result[] = $row;
		}
		return $result;
	}

	/**
	 * Admit one native row for the exact queried identity, retaining clean absence.
	 *
	 * @param mixed $row Native query result.
	 * @param int   $expected_id Identity bound to the prepared query.
	 * @return array<array-key,mixed>|WP_Error|null Admitted row, absence, or an unavailable-query error.
	 * @phpstan-impure
	 */
	private function admit_import_query_row( $row, int $expected_id ): array|WP_Error|null {
		if ( $this->db_error() ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		if ( null === $row ) {
			return null;
		}
		$rows = $this->admit_import_query_rows( array( $row ), 'id', 1 );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( (int) $rows[0]['id'] !== $expected_id ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		return $rows[0];
	}

	/**
	 * Validate the persisted private-import envelope shape and receipt.
	 *
	 * @param mixed $envelope Envelope value read from version metadata.
	 * @return array<string,mixed>|WP_Error Validated envelope or an envelope error.
	 */
	private function validate_envelope( $envelope ) {
		return $this->envelope_codec()->validate( $envelope );
	}

	/**
	 * Find item rows carrying the exact private-import marker.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @return array<array<string,mixed>>|WP_Error Matching item rows or a lookup error.
	 */
	private function find_operation_items( array $normalized ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$table = Free_Library_Database::instance()->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is canonical; actor and exact operation marker are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE author_id = %d AND extra_data LIKE %s ORDER BY id ASC LIMIT 2", (int) $normalized['actor_user_id'], '%' . $normalized['operation_ref'] . '%' ) );
		$rows = $this->admit_import_query_rows( $rows, 'id', 2 );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$result = array();
		foreach ( $rows as $row ) {
			$extra = $this->decode_json( $row['extra_data'] ?? null );
			if ( ! is_array( $extra ) || ! isset( $extra['mcp_private_import'] ) ) {
				return $this->generic_error( 'mcp_private_import_item_envelope_corrupt', 409 );
			}
			$marker = $extra['mcp_private_import'];
			if ( ! is_array( $marker ) || array_diff( array_keys( $marker ), array( 'operation_ref', 'trace_id', 'intent_fingerprint' ) ) || count( $marker ) !== 3 ) {
				return $this->generic_error( 'mcp_private_import_item_envelope_corrupt', 409 );
			}
			foreach ( array( 'operation_ref', 'trace_id', 'intent_fingerprint' ) as $field ) {
				if ( ! isset( $marker[ $field ] ) || ! is_string( $marker[ $field ] ) || ! hash_equals( (string) $normalized[ $field ], $marker[ $field ] ) ) {
					return $this->generic_error( 'mcp_private_import_item_envelope_corrupt', 409 );
				}
			}
			$result[] = array(
				'row'    => $row,
				'marker' => $marker,
			);
		}
		if ( count( $result ) > 1 ) {
			return $this->generic_error( 'mcp_private_import_operation_ambiguous', 409 );
		}
		return $result;
	}

	/**
	 * Verify that a session matches the operation and optional intent.
	 *
	 * @param array<string,mixed> $session Validated session data.
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @return bool|WP_Error Whether the session matches or an intent error.
	 */
	private function assert_session_intent( array $session, array $normalized ) {
		foreach ( array( 'operation_ref', 'trace_id' ) as $field ) {
			if ( ! isset( $normalized[ $field ] ) || ! hash_equals( (string) $session['envelope'][ $field ], (string) $normalized[ $field ] ) ) {
				return $this->generic_error( 'mcp_private_import_envelope_corrupt', 409 );
			}
		}
		if ( isset( $normalized['intent_fingerprint'] ) && ! hash_equals( (string) $session['envelope']['intent_fingerprint'], (string) $normalized['intent_fingerprint'] ) ) {
			return $this->generic_error( 'mcp_private_import_intent_conflict', 409 );
		}
		return true;
	}

	/**
	 * Load and validate the private-import envelope on a version row.
	 *
	 * @param mixed $version_id Version identifier used in the lookup.
	 * @return array<array-key,mixed>|null|WP_Error Validated version data, absence, or a lookup error.
	 */
	private function load_version( $version_id ) {
		$row = $this->load_version_row( $version_id );
		if ( is_wp_error( $row ) || null === $row ) {
			return $row;
		}
		$row['metadata'] = $this->decode_json( $row['source_metadata'] ?? null );
		if ( ! is_array( $row['metadata'] ) || ! isset( $row['metadata']['mcp_private_import'] ) ) {
			return $this->generic_error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		$envelope = $this->validate_envelope( $row['metadata']['mcp_private_import'] );
		if ( is_wp_error( $envelope ) ) {
			return $envelope;
		}
		$row['envelope'] = $envelope;
		return $row;
	}

	/**
	 * Load a raw version row for staging or validated-envelope recovery.
	 *
	 * @param mixed $version_id Version identifier used in the lookup.
	 * @return array<array-key,mixed>|null|WP_Error Raw row data, absence, or a lookup error.
	 */
	private function load_version_row( $version_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$table     = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$lookup_id = (int) $version_id;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is canonical; the row ID is prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $lookup_id ) );
		return $this->admit_import_query_row( $row, $lookup_id );
	}

	/**
	 * Load an item row by identifier.
	 *
	 * @param mixed $item_id Item identifier used in the lookup.
	 * @return array<array-key,mixed>|null|WP_Error Item data, absence, or a lookup error.
	 */
	private function load_item( $item_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$table     = Free_Library_Database::instance()->get_table_name( 'items' );
		$lookup_id = (int) $item_id;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is canonical; the row ID is prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $lookup_id ) );
		return $this->admit_import_query_row( $row, $lookup_id );
	}

	/**
	 * Format the current state of an import session.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @param array<string,mixed> $session Validated session data.
	 * @return array<string,mixed> Import state response data.
	 */
	private function state_result( array $normalized, array $session ) {
		$state   = (string) $session['envelope']['lifecycle'];
		$item_id = (int) ( $session['item_id'] ?? 0 );
		$ready   = 'ready' === (string) ( $session['readiness_status'] ?? '' ) ? 'ready' : (string) ( $session['readiness_status'] ?? 'not_checked' );
		return array(
			'trace_id'             => $normalized['trace_id'],
			'operation_state'      => $state,
			'staged_version_id'    => (int) $session['id'],
			'item_id'              => $item_id > 0 ? $item_id : null,
			'version_id'           => $item_id > 0 ? (int) $session['id'] : null,
			'privacy'              => $item_id > 0 ? 'private' : null,
			'owner_user_id'        => (int) $session['author_id'],
			'status'               => $item_id > 0 ? 'publish' : null,
			'cover_state'          => $this->effective_cover_state( $session['envelope'] ),
			'storage_readiness'    => $ready,
			'delivery_readiness'   => 'not_checked',
			'reader_compatibility' => 'not_probed',
			'cleanup_state'        => $item_id > 0 ? 'attached' : ( ! empty( $session['provider_managed'] ) ? 'staged_provider_owned' : 'none' ),
			'partial_side_effects' => array(
				'provider_object_owned' => ! empty( $session['provider_managed'] ) && '' !== (string) ( $session['source_value'] ?? '' ),
				'staged_version_exists' => true,
				'item_attached'         => $item_id > 0,
			),
			'projection_note'      => 'assets is a derived projection of versions and not a second import.',
		);
	}

	/**
	 * Reconstruct the completed import result from a persisted session.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @param array<string,mixed> $session Validated session data.
	 * @return array<string,mixed>|WP_Error Completion result or a verification error.
	 */
	private function complete_result_from_session( array $normalized, array $session ) {
		if ( ! isset( $normalized['intent_fingerprint'] ) ) {
			$normalized['intent_fingerprint'] = $session['envelope']['intent_fingerprint'];
		}
		$items = $this->find_operation_items( $normalized );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		if ( 1 !== count( $items ) || (int) $items[0]['row']['id'] !== (int) $session['item_id'] ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		$item    = $items[0]['row'];
		$version = $this->load_version( (int) $session['id'] );
		if ( is_wp_error( $item ) || is_wp_error( $version ) || ! $item || ! $version ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 500 );
		}
		// A completed session is a durable receipt: verify ownership and the
		// version attachment, not the item's current presentation. The owner may
		// legitimately draft the item, add a share link or change its cover after
		// completion, and the status or finalize replay must not hide that the
		// import itself completed. Privacy invariants stay enforced while
		// finalizing from the processed state.
		if ( (int) $item['author_id'] !== (int) $normalized['actor_user_id']
			|| (int) $version['item_id'] !== (int) $item['id'] || (int) $version['id'] !== (int) $session['id']
			|| 'ready' !== (string) $version['readiness_status'] || 'google_drive' !== (string) $version['source_type']
			|| 'pdf' !== (string) $version['file_type'] || empty( $version['is_encrypted'] ) ) {
			return $this->generic_error( 'mcp_private_import_finalize_verification_failed', 409 );
		}
		return $this->complete_result( $normalized, $item, $version );
	}

	/**
	 * Format a verified completed import result.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @param array<string,mixed> $item Verified item data.
	 * @param array<string,mixed> $version Verified version data.
	 * @return array<string,mixed> Completed import response data.
	 */
	private function complete_result( array $normalized, array $item, array $version ) {
		$reader = isset( $version['envelope']['reader_compatibility'] ) && $this->valid_reader_compatibility( $version['envelope']['reader_compatibility'] ) ? $version['envelope']['reader_compatibility'] : array(
			'state'                 => 'not_probed',
			'detected_pdf_features' => array(),
		);
		return array(
			'trace_id'             => $normalized['trace_id'],
			'operation_state'      => 'complete',
			'item_id'              => (int) $item['id'],
			'version_id'           => (int) $version['id'],
			'privacy'              => 'private' === (string) ( $item['visibility'] ?? '' ) ? 'private' : 'public',
			'owner_user_id'        => (int) $item['author_id'],
			'status'               => (string) $item['status'],
			'cover_state'          => $this->effective_cover_state( $version['envelope'] ),
			'storage_readiness'    => (string) $version['readiness_status'],
			'delivery_readiness'   => 'not_checked',
			'reader_compatibility' => $reader,
			'cleanup_state'        => 'attached',
			'partial_side_effects' => array(
				'provider_object_owned' => true,
				'staged_version_exists' => true,
				'item_attached'         => true,
			),
			'projection_note'      => 'assets is a derived projection of versions and not a second import.',
		);
	}

	/**
	 * Build the item-writer payload for a staged import.
	 *
	 * @param array<string,mixed> $normalized Normalized import data.
	 * @param array<string,mixed> $session Validated session data.
	 * @param mixed               $item_id Existing item identifier, or zero when creating an item.
	 * @return array<string,mixed> Item-writer payload.
	 */
	private function item_payload( array $normalized, array $session, $item_id = 0 ) {
		$item                = $normalized['item'];
		$marker              = array(
			'operation_ref'      => $normalized['operation_ref'],
			'trace_id'           => $normalized['trace_id'],
			'intent_fingerprint' => $normalized['intent_fingerprint'],
		);
		$payload             = array(
			'title'            => $item['title'],
			'language_code'    => $item['language_code'],
			'authors'          => $item['authors'],
			'description'      => $item['description'] ?? '',
			'publisher'        => $item['publisher'] ?? '',
			'date_display'     => $item['date_display'] ?? '',
			'identifier_1'     => $item['identifier_1'] ?? '',
			'tags'             => $item['tags'] ?? array(),
			'visibility'       => 'private',
			'status'           => 'publish',
			'is_unlisted'      => 1,
			'post_to_activity' => 0,
			'lms_mode'         => 0,
			'extra_data'       => array( 'mcp_private_import' => $marker ),
			'versions'         => array(
				array(
					'id'             => (int) $session['id'],
					'source_type'    => 'google_drive',
					'source_value'   => (string) $session['source_value'],
					'version_role'   => 'main',
					'timeline_group' => 'original',
					'is_primary'     => 1,
					'language_code'  => $item['language_code'],
				),
			),
		);
		$staged_preview_path = $this->staged_preview_path( $session );
		if ( 'staged' === (string) ( $session['envelope']['cover_state'] ?? '' ) && '' !== $staged_preview_path ) {
			$payload['thumbnail_path'] = $staged_preview_path;
		}
		if ( array_key_exists( 'type', $item ) ) {
			if ( is_int( $item['type'] ) ) {
				$payload['type_term_id'] = $item['type'];
			} else {
				$payload['type_slug'] = $item['type'];
			}
		}
		if ( $item_id > 0 ) {
			$payload['item_id'] = $item_id;
		}
		return $payload;
	}

	/**
	 * Build envelope values for the processed lifecycle.
	 *
	 * @param array<string,mixed> $session Validated session data.
	 * @return array<string,mixed> Processed import envelope.
	 */
	private function processed_envelope( array $session ) {
		$envelope = $session['envelope'];
		$features = array();
		if ( isset( $session['metadata']['detected_pdf_features'] ) && is_array( $session['metadata']['detected_pdf_features'] ) ) {
			$features = array_values( array_unique( array_intersect( array( 'ccitt_fax', 'flate', 'jbig2', 'jpeg2000_jpx', 'jpeg_dct' ), $session['metadata']['detected_pdf_features'] ) ) );
			sort( $features, SORT_STRING );
		}
		$envelope['lifecycle']            = 'processed';
		$envelope['reader_compatibility'] = array(
			'state'                 => 'not_probed',
			'detected_pdf_features' => $features,
		);
		$envelope['cover_state']          = '' !== $this->staged_preview_path( $session ) ? 'staged' : 'not_generated';
		unset( $envelope['encrypted_upload_url'] );
		$envelope['authority_receipt'] = $this->envelope_authority_receipt( $envelope );
		return $envelope;
	}

	/**
	 * Add processed-import data to the version metadata array.
	 *
	 * @param array<string,mixed> $metadata Existing version metadata.
	 * @param array<string,mixed> $envelope Processed import envelope.
	 * @return array<string,mixed> Updated metadata array.
	 */
	private function processed_metadata( array $metadata, array $envelope ) {
		$metadata['upload_state']       = 'ready';
		$metadata['provider']           = 'google_drive';
		$metadata['mcp_private_import'] = $envelope;
		return $metadata;
	}

	/**
	 * Encrypt a URL value with authenticated encryption.
	 *
	 * @param mixed $url Value converted to a string before encryption.
	 * @return array<string, string>|WP_Error Encoded ciphertext, nonce and tag, or a crypto error.
	 */
	private function encrypt_upload_url( $url ) {
		return $this->envelope_codec()->encrypt_url( $url );
	}

	/**
	 * Decrypt a URL stored in the authenticated envelope format.
	 *
	 * @param array<string,mixed> $encrypted Ciphertext, nonce, and authentication tag.
	 * @return string|WP_Error Decrypted URL or a crypto error.
	 */
	private function decrypt_upload_url( array $encrypted ) {
		return $this->envelope_codec()->decrypt_url( $encrypted );
	}

	/**
	 * Calculate the authority receipt for the envelope fields.
	 *
	 * @param array<string,mixed> $envelope Envelope fields used in the receipt.
	 * @return string HMAC authority receipt.
	 */
	private function envelope_authority_receipt( array $envelope ) {
		return $this->envelope_codec()->authority_receipt( $envelope );
	}

	/**
	 * Compare metadata with the expected import envelope.
	 *
	 * @param mixed               $metadata Metadata envelope to compare.
	 * @param array<string,mixed> $expected Expected envelope values.
	 * @return bool Whether the values match exactly.
	 */
	private function envelope_equal( $metadata, array $expected ) {
		return $this->envelope_codec()->equal( $metadata, $expected );
	}

	/**
	 * Validate the stored reader-compatibility value shape.
	 *
	 * @param mixed $value Reader-compatibility value to validate.
	 * @return bool Whether the value has the accepted shape.
	 */
	private function valid_reader_compatibility( $value ) {
		return $this->envelope_codec()->valid_reader_compatibility( $value );
	}

	/**
	 * Return the server-produced staged cover without exposing it in results.
	 *
	 * @param array<string,mixed> $session Validated session data.
	 * @return string Staged preview path, or an empty string when absent.
	 */
	private function staged_preview_path( array $session ) {
		$metadata = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
		$path     = $metadata['staged_preview_path'] ?? '';
		return is_string( $path ) ? trim( $path ) : '';
	}

	/**
	 * Check whether an item cover is a protected local reference.
	 *
	 * @param array<string,mixed> $item Persisted item data.
	 * @return bool Whether the cover path passes the protected-reference check.
	 */
	private function item_cover_is_protected( array $item ) {
		$path = isset( $item['thumbnail_path'] ) && is_scalar( $item['thumbnail_path'] ) ? trim( (string) $item['thumbnail_path'] ) : '';
		return '' !== $path && strlen( $path ) > strlen( 'protected-local://' ) && 0 === strpos( $path, 'protected-local://' ) && false === strpos( $path, 'temp/' );
	}

	/**
	 * Resolve a cover state, including older envelopes without that field.
	 *
	 * @param array<string,mixed> $envelope Validated import envelope.
	 * @return string|null Effective cover state, or null before cover processing.
	 */
	private function effective_cover_state( array $envelope ) {
		if ( array_key_exists( 'cover_state', $envelope ) ) {
			return (string) $envelope['cover_state'];
		}
		return in_array( (string) ( $envelope['lifecycle'] ?? '' ), array( 'processed', 'complete' ), true ) ? 'not_generated' : null;
	}

	/**
	 * Acquire the database advisory lock for an operation.
	 *
	 * @param mixed $operation_ref Operation reference used to name the lock.
	 * @return bool|WP_Error Whether the lock was acquired or a lock error.
	 */
	private function acquire_lock( $operation_ref ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $this->generic_error( 'mcp_private_import_database_unavailable', 503 );
		}
		$name   = 'flimp_lock_' . substr( (string) $operation_ref, 0, 48 );
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 2 ) );
		if ( '1' !== (string) $locked ) {
			return $this->generic_error( 'mcp_private_import_busy', 503 );
		}
		return true;
	}

	/**
	 * Release the database advisory lock on a best-effort basis.
	 *
	 * @param mixed $operation_ref Operation reference used to name the lock.
	 * @return void
	 */
	private function release_lock( $operation_ref ) {
		global $wpdb;
		try {
			if ( is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'prepare' ) ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'flimp_lock_' . substr( (string) $operation_ref, 0, 48 ) ) );
			}
		} catch ( Throwable $error ) {
			/* connection-scoped best effort */ }
	}

	/**
	 * Resolve and return the upload-controller dependency.
	 *
	 * @return mixed Supplied collaborator or the lazily constructed default.
	 */
	private function upload_controller() {
		if ( null === $this->upload_controller ) {
			if ( ! class_exists( 'Free_Library_REST_Uploads_Controller' ) ) {
				require_once dirname( __DIR__ ) . '/rest-api/class-free-library-rest-uploads-controller.php';
			}
			$this->upload_controller = new Free_Library_REST_Uploads_Controller();
		}
		return $this->upload_controller;
	}

	/**
	 * Resolve and return the item-writer dependency.
	 *
	 * @return mixed Supplied collaborator or the lazily constructed default.
	 */
	private function item_writer() {
		if ( null === $this->item_write_service ) {
			if ( ! class_exists( 'Free_Library_Item_Write_Service' ) ) {
				require_once __DIR__ . '/class-free-library-item-write-service.php';
			}
			// The file is stored by now and only its owner sees the item, so the
			// oldest of several namesakes will do; the owner can choose another.
			$this->item_write_service = new Free_Library_Item_Write_Service( true );
		}
		return $this->item_write_service;
	}

	/**
	 * Resolve and return the media-service dependency.
	 *
	 * @return mixed Supplied collaborator or the lazily constructed default.
	 */
	private function media_service() {
		if ( null === $this->media_service ) {
			if ( ! class_exists( 'Free_Library_Media_Service' ) ) {
				require_once __DIR__ . '/class-free-library-media-service.php';
			}
			$this->media_service = new Free_Library_Media_Service();
		}
		return $this->media_service;
	}

	/**
	 * Check the current principal through the editor capability helper.
	 *
	 * @return bool Whether the current principal is an editor or administrator.
	 */
	private function is_editor() {
		return function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin(); }

	/**
	 * Extract data from a response object when it supports that operation.
	 *
	 * @param mixed $response Response value to inspect.
	 * @return mixed Response data or the original response value.
	 */
	private function response_data( $response ) {
		return is_object( $response ) && method_exists( $response, 'get_data' ) ? $response->get_data() : $response; }

	/**
	 * Read an integer identifier from a response value.
	 *
	 * @param mixed             $response Response value to inspect.
	 * @param array<int,string> $keys Response keys to check in order.
	 * @return int Integer response identifier, or zero when none is found.
	 */
	private function response_integer( $response, array $keys ) {
		$response = $this->response_data( $response );
		if ( is_int( $response ) || ( is_string( $response ) && ctype_digit( $response ) ) ) {
			return (int) $response;
		}
		if ( ! is_array( $response ) ) {
			return 0;
		}
		foreach ( $keys as $key ) {
			if ( isset( $response[ $key ] ) && ( is_int( $response[ $key ] ) || ctype_digit( (string) $response[ $key ] ) ) ) {
				return (int) $response[ $key ];
			}
		}
		return 0;
	}

	/**
	 * Convert a database row to an array.
	 *
	 * @param mixed $row Raw database row value.
	 * @return array<array-key,mixed> Row values, or an empty array for other inputs.
	 */
	private function row_array( $row ) {
		return is_object( $row ) ? get_object_vars( $row ) : ( is_array( $row ) ? $row : array() ); }

	/**
	 * Decode JSON data when it represents an array.
	 *
	 * @param mixed $value JSON string or already-decoded value.
	 * @return array<mixed>|null Decoded array, or null when unavailable or invalid.
	 */
	private function decode_json( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		$decoded = json_decode( $value, true );
		return JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Encode a value using WordPress JSON support when available.
	 *
	 * @param mixed $value Value to encode.
	 * @return string Encoded JSON, or an empty string when encoding fails.
	 */
	private function json( $value ) {
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return false === $encoded ? '' : $encoded; }

	/**
	 * Encode arrays after recursively ordering associative keys.
	 *
	 * @param mixed $value Value to encode.
	 * @return string Encoded JSON representation.
	 */
	private function canonical_json( $value ) {
		return $this->envelope_codec()->canonical_json( $value );
	}

	/**
	 * Build the comparison identity for a normalized author.
	 *
	 * @param array<string,mixed> $author Normalized author data.
	 * @return string Author comparison identity.
	 */
	private function author_identity( array $author ) {
		if ( isset( $author['author_id'] ) ) {
			return 'id:' . (int) $author['author_id'];
		}
		if ( ! empty( $author['is_structured'] ) && 'person' === (string) ( $author['entity_type'] ?? 'person' ) ) {
			$parts = array();
			foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name' ) as $field ) {
				if ( ! empty( $author[ $field ] ) ) {
					$parts[] = trim( (string) $author[ $field ] );
				}
			}
			$identity = implode( ' ', $parts );
			if ( ! empty( $author['honorific_suffix'] ) ) {
				$identity .= ( '' === $identity ? '' : ', ' ) . trim( (string) $author['honorific_suffix'] );
			}
			return trim( $identity );
		}
		return trim( (string) ( $author['name'] ?? '' ) );
	}

	/**
	 * Normalize text for case-insensitive comparison.
	 *
	 * @param mixed $value Value to normalize.
	 * @return string Normalized comparison text.
	 */
	private function normalized_compare_text( $value ) {
		$value = trim( preg_replace( '/\s+/u', ' ', (string) $value ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value ); }
	/**
	 * Remove non-ISBN characters from a value for comparison.
	 *
	 * @param mixed $value Value to normalize.
	 * @return string Normalized ISBN-like value.
	 */
	private function isbn( $value ) {
		$value = strtoupper( (string) $value );
		return preg_replace( '/[^0-9X]/', '', $value ); }
	/**
	 * Create a normalized slug for comparison.
	 *
	 * @param mixed $value Value to normalize.
	 * @return string Normalized slug.
	 */
	private function slug( $value ) {
		if ( function_exists( 'sanitize_title' ) ) {
			return (string) sanitize_title( $value );
		} return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' ); }
	/**
	 * Sanitize a scalar value as text.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string Sanitized text.
	 */
	private function text( $value ) {
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $value ) : trim( strip_tags( (string) $value ) ); }
	/**
	 * Return the current UTC timestamp in MySQL format.
	 *
	 * @return string Current UTC timestamp.
	 */
	private function now_gmt() {
		if ( function_exists( 'current_time' ) ) {
			return (string) current_time( 'mysql', true );
		} return gmdate( 'Y-m-d H:i:s' ); }
	/**
	 * Observe the current mutable database diagnostic.
	 *
	 * @return bool Whether the current database reported an error.
	 * @phpstan-impure
	 */
	private function db_error(): bool {
		global $wpdb;
		return isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Create a validation error with the supplied status and data.
	 *
	 * @param mixed               $code WordPress error code.
	 * @param mixed               $status HTTP status value.
	 * @param array<string,mixed> $data Additional error data.
	 * @return WP_Error Validation error.
	 */
	private function validation_error( $code, $status = 400, array $data = array() ) {
		$data['status'] = (int) $status;
		return new WP_Error( (string) $code, 'The private PDF import arguments are invalid.', $data ); }
	/**
	 * Create a generic operation error with the supplied status.
	 *
	 * @param mixed $code WordPress error code.
	 * @param mixed $status HTTP status value.
	 * @return WP_Error Generic operation error.
	 */
	private function generic_error( $code, $status = 500 ) {
		return new WP_Error( (string) $code, 'The private PDF import could not be completed. Please retry.', array( 'status' => (int) $status ) ); }
}
