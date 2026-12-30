<?php
/**
 * Passive JSON schemas for the Library MCP protocol.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-mcp-operation-manifest.php';

/** Own schema construction without authentication, routing or persistent state. */
final class Free_Library_MCP_Tool_Schemas {
	/**
	 * Builds the focused schema for library_list inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_list_input_schema() {
		$resources = array( 'items', 'shared_items', 'content_languages', 'authors', 'collections', 'shared_collections', 'taxonomies', 'terms', 'comments', 'reading_progress', 'annotations', 'digest', 'user_bookmarks', 'editions' );
		$defs      = array(
			'params'   => self::get_open_params_schema(),
			'response' => self::get_response_input_schema(),
		);
		$params    = array( '$ref' => '#/$defs/params' );
		$response  = array( '$ref' => '#/$defs/response' );
		$branches  = array(
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'resource' => array( 'const' => 'items' ),
					'params'   => $params,
					'filters'  => self::get_item_list_filters_schema(),
					'response' => $response,
				),
				'required'             => array( 'resource' ),
			),
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'resource' => array(
						'type' => 'string',
						'enum' => array( 'shared_items', 'content_languages', 'authors', 'collections', 'shared_collections', 'taxonomies', 'comments', 'reading_progress', 'annotations', 'digest', 'editions' ),
					),
					'params'   => $params,
					'response' => $response,
				),
				'required'             => array( 'resource' ),
			),
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'resource' => array( 'const' => 'terms' ),
					'taxonomy' => array(
						'type'        => 'string',
						'enum'        => array( 'type', 'content_category', 'collection_type' ),
						'description' => 'Taxonomy key for term listing.',
					),
					'params'   => $params,
					'response' => $response,
				),
				'required'             => array( 'resource', 'taxonomy' ),
			),
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'resource' => array( 'const' => 'user_bookmarks' ),
					'id'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'params'   => $params,
					'response' => $response,
				),
				'required'             => array( 'resource', 'id' ),
			),
		);
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'$defs'                => $defs,
			'properties'           => array(
				'resource' => array(
					'type'        => 'string',
					'enum'        => $resources,
					'description' => 'The library list resource.',
				),
			),
			'required'             => array( 'resource' ),
			'oneOf'                => $branches,
		);
	}

	/** The checks of the Library Doctor, in the order its overview lists them. */
	const DOCTOR_CHECKS = array( 'file_gone', 'no_file', 'file_waiting', 'contents_outdated', 'file_year', 'same_number', 'same_person', 'odd_name', 'no_type', 'no_cover', 'no_description', 'no_date', 'no_language', 'nobody_named', 'no_publisher', 'no_number', 'no_contents', 'contents_draft', 'contents_names', 'unused_person' );

	/**
	 * Read schema with closed resource, slug, configuration, highlights and trash branches.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_get_input_schema() {
		$id_resources        = array( 'item', 'item_edit', 'item_sharing', 'item_localizations', 'media_variants', 'bibliography', 'document_resource', 'collection', 'collection_sharing', 'reader_version' );
		$slug_resources      = array( 'item_by_slug', 'author', 'collection_by_slug' );
		$config_resources    = array( 'user_settings', 'quick_filters' );
		$all_resources       = array_merge( $id_resources, $slug_resources, $config_resources, array( 'capabilities', 'doctor', 'highlights', 'item_file_trash', 'reader_link' ) );
		$defs                = array(
			'params'   => self::get_open_params_schema(),
			'response' => self::get_response_input_schema(),
			'id'       => array( 'type' => 'integer', 'minimum' => 1 ),
			'slug'     => array( 'type' => 'string', 'minLength' => 1 ),
		);
		$params              = array( '$ref' => '#/$defs/params' );
		$response            = array( '$ref' => '#/$defs/response' );
		$id_schema           = array( '$ref' => '#/$defs/id' );
		$slug_schema         = array( '$ref' => '#/$defs/slug' );
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'$defs'                => $defs,
			'properties'           => array(
				'resource' => array(
					'type'        => 'string',
					'enum'        => $all_resources,
					'description' => 'The library resource or operation variant.',
				),
			),
			'required'             => array( 'resource' ),
			'oneOf'                => array(
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array( 'type' => 'string', 'enum' => $id_resources ),
						'id'       => $id_schema,
						'params'   => $params,
						'response' => $response,
					),
					'required'             => array( 'resource', 'id' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array( 'type' => 'string', 'enum' => $slug_resources ),
						'slug'     => $slug_schema,
						'params'   => $params,
						'response' => $response,
					),
					'required'             => array( 'resource', 'slug' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array( 'type' => 'string', 'enum' => $config_resources ),
						'params'   => $params,
						'response' => $response,
					),
					'required'             => array( 'resource' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array( 'const' => 'capabilities' ),
						'response' => $response,
					),
					'required'             => array( 'resource' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array(
							'const'       => 'doctor',
							'description' => 'Library Doctor, for editors: what is missing or does not fit. It changes nothing. Without params.check it counts each check; with it, one page of findings. For a finding, look at the item, correct it with the usual tools only if the source says so, and never merge people or invent data. complete=false means time ran out before everything was looked at.',
						),
						'params'   => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'check'    => array(
									'type' => 'string',
									'enum' => self::DOCTOR_CHECKS,
								),
								'item'     => array(
									'type'        => 'integer',
									'minimum'     => 1,
									'description' => 'Only this item and everything below it. Checks about people are then left out.',
								),
								'drafts'   => array(
									'type'        => 'boolean',
									'default'     => false,
									'description' => 'Also look at draft and pending items.',
								),
								'page'     => array(
									'type'    => 'integer',
									'minimum' => 1,
									'default' => 1,
								),
								'per_page' => array(
									'type'    => 'integer',
									'minimum' => 1,
									'maximum' => 100,
									'default' => 50,
								),
							),
						),
						'response' => $response,
					),
					'required'             => array( 'resource' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array(
							'const'       => 'highlights',
							'description' => 'Curated homepage highlights. MCP defaults to the management projection (context=edit).',
						),
						'params'   => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'context' => array(
									'type'        => 'string',
									'enum'        => array( 'view', 'edit' ),
									'default'     => 'edit',
									'description' => 'Use edit for management reads or view for the public projection.',
								),
								'lang'    => array(
									'type'        => 'string',
									'description' => 'Optional requested content language.',
								),
							),
						),
						'response' => $response,
					),
					'required'             => array( 'resource' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array(
							'const'       => 'item_file_trash',
							'description' => 'List recoverably trashed versions for one item. Expiry never purges automatically; eligible versions require explicit purge and current references block purge.',
						),
						'id'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Existing item ID; the canonical REST item-edit gate applies to this read.',
						),
						'params'   => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'limit'  => array(
									'type'    => 'integer',
									'minimum' => 1,
									'maximum' => 100,
									'default' => 50,
								),
								'offset' => array(
									'type'    => 'integer',
									'minimum' => 0,
									'default' => 0,
								),
							),
							'description'          => 'Optional pagination only; no other query parameters are accepted.',
						),
						'response' => $response,
					),
					'required'             => array( 'resource', 'id' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'resource' => array(
							'const'       => 'reader_link',
							'description' => 'Canonical reader deep link. The page is a 1-based scan page (reader reader_page), never a printed page number.',
						),
						'id'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Item ID; its readable primary version is used unless version_id pins one.',
						),
						'params'   => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'version_id'  => array(
									'type'        => 'integer',
									'minimum'     => 1,
									'description' => 'Optional version to link instead of the primary readable version.',
								),
								'reader_page' => array(
									'type'        => 'integer',
									'minimum'     => 1,
									'maximum'     => 9999999,
									'description' => '1-based PDF scan page (reader reader_page), never a printed page number.',
								),
								'cfi'         => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 2048,
									'description' => 'EPUB CFI, for example epubcfi(/6/2!/4/2:1).',
								),
								'toc'         => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 256,
									'description' => 'Published TOC entry ID.',
								),
							),
							'description'          => 'Exactly one of reader_page, cfi or toc, plus optional version_id.',
						),
						'response' => $response,
					),
					'required'             => array( 'resource', 'id' ),
				),
			),
		);
	}

	/**
	 * Publish the small resource-aware search envelope instead of the broad
	 * generic read schema.  The provider-specific parameter surface remains
	 * open because each existing REST search owns its own filters.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_search_input_schema() {
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'resource' => array(
					'type'        => 'string',
					'enum'        => array( 'items', 'authors', 'users', 'books', 'articles', 'contents_entries' ),
					'description' => 'Internal resources use params.term. External resources books/articles use params.query.',
				),
				'params'   => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'description'          => 'Internal items/authors/users/contents_entries require a nonempty term string (contents_entries: or author_id; takes page); query is accepted only as a compatibility alias when term is absent. External books/articles require a nonempty query string. Other resource-specific filters are forwarded unchanged. Internal author matches use positive canonical IDs.',
					'properties'           => array(
						'term'  => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => 'Required for internal items/authors/users. Internal query is accepted as an alias only when term is absent.',
						),
						'query' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => 'Required for external books/articles. For internal resources this is a compatibility alias for term only when term is absent.',
						),
					),
				),
				'response' => self::get_response_input_schema(),
			),
			'required'             => array( 'resource', 'params' ),
		);
	}

	/**
	 * Builds the shared open query-parameter object schema.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_open_params_schema() {
		return array(
			'type'                 => 'object',
			'description'          => 'Query parameters and filters accepted by the matching REST operation.',
			'additionalProperties' => true,
		);
	}

	/**
	 * Builds the schema for response projection inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_response_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Optional successful-read projection. Reads default to compact; use mode=full for the complete REST-shaped response.',
			'properties'           => array(
				'mode'   => array(
					'type'        => 'string',
					'enum'        => array( 'full', 'compact' ),
					'description' => 'Use compact for the resource defaults or explicit top-level fields; use full for the complete REST body.',
				),
				'fields' => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 32,
					'uniqueItems' => true,
					'items'       => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$',
					),
					'description' => 'Compact-only unique top-level field names; nested selectors are not accepted.',
				),
			),
			'required'             => array( 'mode' ),
		);
	}

	/**
	 * Builds the schema for item-list filter inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_item_list_filters_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Strict item-list filters. Submitter is the owning WordPress user; bibliographic_author_ids are relational catalogue authors.',
			'properties'           => array(
				'author'                   => array(
					'type'        => 'string',
					'description' => 'Exact canonical bibliographic author name.',
				),
				'submitter'                => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Owning WordPress user ID, not a bibliographic author ID.',
				),
				'type'                     => array( 'type' => 'string' ),
				'content_category'         => array( 'type' => 'string' ),
				'tags'                     => array( 'type' => 'string' ),
				'language'                 => array(
					'type'        => 'string',
					'description' => 'Legacy alias of available_in: declared resource language.',
				),
				'lang'                     => array(
					'type'        => 'string',
					'description' => 'Catalogue title/description language with fallback; does not filter membership.',
				),
				'content_language'         => array(
					'type'        => 'string',
					'description' => 'Legacy alias of lang: catalogue text language.',
				),
				'available_in'             => array(
					'type'        => 'string',
					'description' => 'Declared resource language, including eligible ready media/subtitle variants; catalogue text translations alone do not qualify.',
				),
				'is_recommendation'        => array( 'type' => array( 'boolean', 'integer', 'string' ) ),
				'search'                   => array( 'type' => 'string' ),
				'search_in'                => array(
					'type' => 'string',
					'enum' => array( 'all', 'title', 'description', 'author' ),
				),
				'include'                  => array(
					'type'  => 'array',
					'items' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'collections'              => array( 'type' => 'string' ),
				'bibliographic_author_ids' => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 100,
					'uniqueItems' => true,
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'description' => 'Relational bibliographic author IDs; this is separate from submitter ownership.',
				),
			),
		);
	}

	/**
	 * Builds the closed update envelope with per-resource branches.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_update_input_schema() {
		$resources = array(
			'item', 'localization', 'localization_transition', 'localization_unpublish', 'media_variant', 'item_order',
			'author', 'author_merge', 'collection', 'term', 'terms_bulk', 'comment', 'reading_progress', 'annotation',
			'user_settings', 'moderation_approve', 'moderation_reject', 'item_patch', 'item_relations', 'item_activity',
			'bibliography', 'item_highlight', 'highlight_settings', 'bookmark', 'collection_membership', 'quick_filters',
			'comment_approve',
		);
		$defs      = array(
			'params'       => self::get_open_params_schema(),
			'empty_params' => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'maxProperties'        => 0,
				'description'          => 'This explicit command has no query parameters; supply its complete revision-bound payload in data.',
			),
			'dry_run'      => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => 'When true, resolve the target request without dispatching REST.',
			),
			'id'           => array( 'type' => 'integer', 'minimum' => 1 ),
			'slug'         => array( 'type' => 'string', 'minLength' => 1 ),
			'taxonomy'     => self::get_taxonomy_schema(),
			'language'     => self::get_language_tag_schema( 'Explicit BCP 47 target language for localization operations.' ),
			'source_language' => self::get_language_tag_schema( 'Explicit BCP 47 canonical source language required for localization operations.' ),
			'version_id'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Media version ID for media_variant updates.' ),
			'plain_data'   => self::get_plain_data_schema(),
			'localization_data' => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'description'          => 'Localization write payload with current source_hash and expected_revision.',
				'properties'           => array(
					'source_hash'       => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
					'expected_revision' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
				'required'             => array( 'source_hash', 'expected_revision' ),
			),
		);
		$params    = array( '$ref' => '#/$defs/params' );
		$dry_run   = array( '$ref' => '#/$defs/dry_run' );
		$id        = array( '$ref' => '#/$defs/id' );
		$empty_params = array( '$ref' => '#/$defs/empty_params' );
		$plain_data = array( '$ref' => '#/$defs/plain_data' );
		$localization_data = array( '$ref' => '#/$defs/localization_data' );
		$closed_branches = array(
			array(
				'resource' => 'item_patch',
				'id'       => true,
				'params'   => $empty_params,
				'data'     => self::get_item_patch_data_schema(),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'item_relations',
				'id'       => true,
				'params'   => $empty_params,
				'data'     => self::get_item_relations_data_schema(),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'item_activity',
				'id'       => true,
				'params'   => $empty_params,
				'data'     => self::get_item_activity_data_schema(),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'bibliography',
				'id'       => true,
				'params'   => $empty_params,
				'data'     => self::get_bibliography_data_schema(),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'item_highlight',
				'id'       => true,
				'params'   => $empty_params,
				'data'     => self::get_item_highlight_data_schema(),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'highlight_settings',
				'params'   => $empty_params,
				'data'     => self::get_highlight_settings_data_schema(),
				'required' => array( 'resource', 'data' ),
			),
			array(
				'resource' => 'bookmark',
				'id'       => true,
				'params'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'maxProperties'        => 0,
					'description'          => 'Bookmark state has no query parameters.',
				),
				'data'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'is_bookmarked' => array(
							'type' => 'boolean',
						),
					),
					'required'             => array( 'is_bookmarked' ),
				),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'collection_membership',
				'id'       => true,
				'params'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'maxProperties'        => 0,
					'description'          => 'Collection membership commands do not accept query parameters; supply explicit intent in data.',
				),
				'data'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'description'          => 'At most 200 supplied IDs total across add_item_ids and remove_item_ids, counted before deduplication. Empty explicit lists are valid no-ops.',
					'properties'           => array(
						'add_item_ids'    => array(
							'type'     => 'array',
							'maxItems' => 200,
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'remove_item_ids' => array(
							'type'     => 'array',
							'maxItems' => 200,
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
					),
					'anyOf'                => array(
						array( 'required' => array( 'add_item_ids' ) ),
						array( 'required' => array( 'remove_item_ids' ) ),
					),
				),
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => 'quick_filters',
				'params'   => $params,
				'data'     => array(
					'type'        => 'object',
					'description' => 'Read quick_filters first: state contains schema_version1, revision, boolean enabled and the complete filters list. This command replaces both settings; it is not a partial update. Unrelated top-level fields are ignored.',
					'properties'  => array(
						'expected_revision' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'expected_user_id'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'enabled'           => array( 'type' => 'boolean' ),
						'filters'           => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'label'  => array( 'type' => 'string' ),
									'icon'   => array( 'type' => 'string' ),
									'params' => array(
										'type'                 => 'object',
										'additionalProperties' => array( 'type' => 'string' ),
									),
								),
								'required'             => array( 'label', 'icon', 'params' ),
							),
						),
					),
					'required'    => array( 'expected_revision', 'filters', 'enabled' ),
				),
				'required' => array( 'resource', 'data' ),
			),
			array(
				'resource' => array( 'enum' => array( 'item', 'collection' ) ),
				'id'       => true,
				'params'   => $params,
				'data'     => $plain_data,
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => array( 'enum' => array( 'localization', 'localization_transition', 'localization_unpublish' ) ),
				'id'       => true,
				'params'   => $params,
				'data'     => $localization_data,
				'extra'    => array(
					'language'        => array( '$ref' => '#/$defs/language' ),
					'source_language' => array( '$ref' => '#/$defs/source_language' ),
				),
				'required' => array( 'resource', 'id', 'language', 'source_language', 'data' ),
			),
			array(
				'resource' => 'media_variant',
				'id'       => true,
				'params'   => $params,
				'data'     => $plain_data,
				'extra'    => array(
					'version_id' => array( '$ref' => '#/$defs/version_id' ),
				),
				'required' => array( 'resource', 'id', 'version_id', 'data' ),
			),
			array(
				'resource' => 'author',
				'slug'     => true,
				'params'   => $params,
				'data'     => self::get_author_data_schema(),
				'required' => array( 'resource', 'slug', 'data' ),
			),
			array(
				'resource' => 'term',
				'id'       => true,
				'params'   => $params,
				'data'     => self::get_term_data_schema(),
				'extra'    => array(
					'taxonomy' => array( '$ref' => '#/$defs/taxonomy' ),
				),
				'required' => array( 'resource', 'taxonomy', 'id', 'data' ),
			),
			array(
				'resource' => 'terms_bulk',
				'params'   => $params,
				'data'     => $plain_data,
				'extra'    => array(
					'taxonomy' => array( '$ref' => '#/$defs/taxonomy' ),
				),
				'required' => array( 'resource', 'taxonomy', 'data' ),
			),
			array(
				'resource' => array( 'enum' => array( 'comment', 'annotation', 'moderation_approve', 'moderation_reject', 'comment_approve' ) ),
				'id'       => true,
				'params'   => $params,
				'data'     => $plain_data,
				'required' => array( 'resource', 'id', 'data' ),
			),
			array(
				'resource' => array( 'enum' => array( 'reading_progress', 'user_settings', 'item_order' ) ),
				'params'   => $params,
				'data'     => $plain_data,
				'required' => array( 'resource', 'data' ),
			),
			array(
				'resource' => 'author_merge',
				'params'   => $params,
				'data'     => self::get_author_merge_data_schema(),
				'required' => array( 'resource', 'data' ),
			),
		);
		$branches = array();
		foreach ( $closed_branches as $branch ) {
			$properties = array(
				'resource' => is_array( $branch['resource'] )
					? array( 'type' => 'string', 'enum' => $branch['resource']['enum'] )
					: array( 'const' => $branch['resource'] ),
			);
			if ( ! empty( $branch['id'] ) ) {
				$properties['id'] = $id;
			}
			if ( ! empty( $branch['slug'] ) ) {
				$properties['slug'] = array( '$ref' => '#/$defs/slug' );
			}
			if ( isset( $branch['extra'] ) ) {
				$properties = array_merge( $properties, $branch['extra'] );
			}
			$properties['params']  = $branch['params'];
			$properties['data']    = $branch['data'];
			$properties['dry_run'] = $dry_run;
			$branches[]            = array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $properties,
				'required'             => $branch['required'],
			);
		}
		return array(
			'$schema'    => 'https://json-schema.org/draft/2020-12/schema',
			'type'       => 'object',
			'$defs'      => $defs,
			'properties' => array(
				'resource' => array(
					'type'        => 'string',
					'enum'        => $resources,
					'description' => 'The library update resource or operation variant.',
				),
			),
			'required'   => array( 'resource' ),
			'oneOf'      => $branches,
		);
	}

	/**
	 * Shared open payload schema for generic REST-backed operations.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_plain_data_schema() {
		return array(
			'type'                 => 'object',
			'description'          => 'Request payload accepted by the matching REST operation.',
			'additionalProperties' => true,
		);
	}

	/**
	 * Shared taxonomy selector schema.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_taxonomy_schema() {
		return array(
			'type'        => 'string',
			'enum'        => array( 'type', 'content_category', 'collection_type' ),
			'description' => 'Taxonomy key for term operations.',
		);
	}

	/**
	 * Shared explicit BCP 47 language field schema.
	 *
	 * @param string $description Field description.
	 * @return array<array-key,mixed>
	 */
	private static function get_language_tag_schema( string $description ) {
		return array(
			'type'        => 'string',
			'minLength'   => 2,
			'maxLength'   => 35,
			'description' => $description,
		);
	}

	/**
	 * Person payload schema, for creating and updating one.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_author_data_schema() {
		$text = array( 'type' => 'string' );
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => 'Person or organisation. Omitted certainty fields and identifiers stay as they are.',
			'properties'           => array(
				'certainty'       => array(
					'type'        => 'string',
					'enum'        => array( 'printed', 'probable', 'confirmed' ),
					'description' => 'Confirmed only when somebody has checked.',
				),
				'certainty_note'  => array(
					'type'      => 'string',
					'maxLength' => 2000,
				),
				'identifiers'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'description'          => 'Whole set; {} removes all.',
					'properties'           => array(
						'viaf'     => $text,
						'wikidata' => $text,
						'isni'     => $text,
						'orcid'    => $text,
					),
				),
				'allow_same_name' => array(
					'type'        => 'boolean',
					'description' => 'Create a second person with an existing name.',
				),
			),
		);
	}

	/**
	 * Term payload schema; legacy term aliases appear only in term branches.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_term_data_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => 'Term payload. Canonical name, description and parent are preferred; legacy term_name, term_description and term_parent aliases are accepted when they do not conflict. For a localization write the server assigns provenance from the channel.',
			'properties'           => array(
				'name'             => array(
					'type'        => 'string',
					'description' => 'Canonical taxonomy-term name.',
				),
				'description'      => array(
					'type'        => 'string',
					'description' => 'Canonical taxonomy-term description.',
				),
				'parent'           => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Canonical taxonomy-term parent ID.',
				),
				'term_name'        => array(
					'type'        => 'string',
					'description' => 'Legacy alias for the canonical term name; do not supply a conflicting name value.',
				),
				'term_description' => array(
					'type'        => 'string',
					'description' => 'Legacy alias for the canonical term description; do not supply a conflicting description value.',
				),
				'term_parent'      => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Legacy alias for the canonical term parent ID; do not supply a conflicting parent value.',
				),
			),
		);
	}

	/**
	 * Exact bibliographic edit vocabulary; document creation remains the normal item workflow.
	 *
	 * @return array<string,mixed>
	 */
	private static function get_bibliography_data_schema() {
		// Bounds mirror Free_Library_Bibliography_Service exactly: short
		// provenance/authorisation text is 500 chars, review scope and scope
		// notes are 1000, citations are 500, at most 50 relations and 20
		// language codes. Language tags use the canonical BCP 47 shape.
		$short_text = array(
			'type'      => 'string',
			'maxLength' => 500,
		);
		$long_text  = array(
			'type'      => 'string',
			'maxLength' => 1000,
		);
		$relation   = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'relation_type'     => array(
					'type' => 'string',
					'enum' => array( 'translation_of', 'edition_of', 'revision_of', 'excerpt_of', 'adaptation_of' ),
				),
				'source_item_id'    => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Zero denotes an external or unidentified source and requires source_citation.',
				),
				'source_version_id' => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Optional Library version ID pinned to source_item_id. Must be 0 for an unknown or external source and is never a provider hash, checksum, or output digest.',
				),
				'source_citation'   => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'source_scope'      => array(
					'type'        => 'string',
					'enum'        => array( 'full', 'partial', 'unknown' ),
					'description' => 'Omitted scopes are stored as unknown by the bibliography service.',
				),
				'scope_note'        => $long_text,
				'toc_citation'      => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
			),
			'required'             => array( 'relation_type', 'source_item_id' ),
		);
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Revision-checked bibliography patch. An omitted relations, provenance, language_codes, or rights section is preserved; a supplied rights object replaces the statement of rights; a supplied relations array replaces the typed edges (never reference edges), an explicit provenance object replaces its section, and an explicit language array (including []) replaces the stored codes. Does not translate bytes, publish an item, or modify the source record.',
			'properties'           => array(
				'expected_revision' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'relations'         => array(
					'type'     => 'array',
					'maxItems' => 50,
					'items'    => $relation,
				),
				'language_codes'    => array(
					'type'        => 'array',
					'maxItems'    => 20,
					'uniqueItems' => true,
					'items'       => array(
						'type'      => 'string',
						'pattern'   => '^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$',
						'maxLength' => 35,
					),
					'description' => 'Actual document languages. Empty means not established, not the interface or course language.',
				),
				'rights'            => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'description'          => 'Why this item may be offered; an edition made by machine cannot be published without it. State only what the person has told you. An empty basis takes the statement back.',
					'properties'           => array(
						'basis' => array(
							'type' => 'string',
							'enum' => array( '', 'public_domain', 'own', 'permission' ),
						),
						'from'  => array(
							'type'        => 'string',
							'maxLength'   => 300,
							'description' => 'Who gave permission. Required for permission, otherwise empty.',
						),
						'date'  => array(
							'type'      => 'string',
							'maxLength' => 50,
						),
						'note'  => $short_text,
					),
					'required'             => array( 'basis' ),
				),
				'provenance'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'prepared_by'   => $short_text,
						'supplied_by'   => $short_text,
						'review_scope'  => $long_text,
						'authorisation' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'basis'    => $short_text,
								'issuer'   => $short_text,
								'evidence' => $short_text,
							),
						),
					),
				),
			),
			'required'             => array( 'expected_revision' ),
		);
	}

	/**
	 * Builds the schema for revision-checked item metadata patches.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_item_patch_data_schema() {
		$properties = array(
			'expected_revision' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Current item content_revision required for the atomic patch.',
			),
			'title'             => array(
				'type'        => 'string',
				'minLength'   => 1,
				'description' => 'Optional replacement title; an empty title is invalid.',
			),
		);
		foreach ( array( 'description', 'date_display', 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent' ) as $field ) {
			$properties[ $field ] = array(
				'type'        => 'string',
				'description' => 'Optional replacement ' . str_replace( '_', ' ', $field ) . '; an empty string clears the field.',
			);
		}

		$properties['date_end'] = array(
			'type'        => 'string',
			'description' => 'Optional explicit end date: YYYY-MM-DD or YYYY-MM-DD HH:MM:SS without a time zone; an empty string clears the field.',
		);

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Revision-checked metadata patch. Only the listed scalar fields may be supplied; omitted fields are preserved.',
			'properties'           => $properties,
			'required'             => array( 'expected_revision' ),
		);
	}

	/**
	 * Builds the schema for item author and taxonomy relations.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_item_relations_data_schema() {
		$author_value        = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'author_id'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'role'         => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 20,
					'pattern'   => '^[a-z][a-z0-9_-]{0,19}$',
					'default'   => 'author',
				),
				'display_name' => array(
					'type'      => array( 'string', 'null' ),
					'maxLength' => 255,
				),
			),
			'required'             => array( 'author_id' ),
		);
		$author_remove_value = $author_value;
		unset( $author_remove_value['properties']['display_name'] );

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Revision-checked explicit relation-set command. Replace is a complete set for the selected family; add/remove are explicit deltas.',
			'properties'           => array(
				'expected_revision' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'family'            => array(
					'type' => 'string',
					'enum' => array( 'authors', 'taxonomies', 'collections' ),
				),
				'mode'              => array(
					'type' => 'string',
					'enum' => array( 'replace', 'add', 'remove' ),
				),
				'values'            => array(
					'type'     => 'array',
					'maxItems' => 500,
				),
				'taxonomy'          => array(
					'type'        => 'string',
					'enum'        => array( 'content_category' ),
					'description' => 'Optional taxonomy selector; only content_category is supported by this command.',
				),
			),
			'required'             => array( 'expected_revision', 'family', 'mode', 'values' ),
			'oneOf'                => array(
				array(
					'properties' => array(
						'family' => array( 'const' => 'authors' ),
						'mode'   => array( 'enum' => array( 'replace', 'add' ) ),
						'values' => array(
							'type'     => 'array',
							'maxItems' => 500,
							'items'    => $author_value,
						),
					),
					'not'        => array( 'required' => array( 'taxonomy' ) ),
				),
				array(
					'properties' => array(
						'family' => array( 'const' => 'authors' ),
						'mode'   => array( 'const' => 'remove' ),
						'values' => array(
							'type'        => 'array',
							'maxItems'    => 500,
							'description' => 'Removal values omit display_name.',
							'items'       => $author_remove_value,
						),
					),
					'not'        => array( 'required' => array( 'taxonomy' ) ),
				),
				array(
					'properties' => array(
						'family' => array( 'const' => 'taxonomies' ),
						'values' => array(
							'type'     => 'array',
							'maxItems' => 500,
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
					),
					'required'   => array( 'taxonomy' ),
				),
				array(
					'properties' => array(
						'family' => array( 'const' => 'collections' ),
						'values' => array(
							'type'     => 'array',
							'maxItems' => 500,
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
					),
					'not'        => array( 'required' => array( 'taxonomy' ) ),
				),
			),
		);
	}

	/**
	 * Builds the schema for revision-checked item activity publication.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_item_activity_data_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Revision-checked activity publication. Repeating an explicit request may create another activity entry; automatic retry is not allowed.',
			'properties'           => array(
				'expected_revision' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
			'required'             => array( 'expected_revision' ),
		);
	}

	/**
	 * Builds the schema for item homepage-highlight data.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_item_highlight_data_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Set one item registry membership. This changes only the homepage highlight option.',
			'properties'           => array(
				'highlighted' => array(
					'type'        => 'boolean',
					'description' => 'True to add the item, false to remove it.',
				),
			),
			'required'             => array( 'highlighted' ),
		);
	}

	/**
	 * Builds the schema for homepage-highlight display settings.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_highlight_settings_data_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'minProperties'        => 1,
			'description'          => 'Nonempty partial homepage display settings. Defaults are disabled, carousel, and eight items.',
			'properties'           => array(
				'enabled' => array( 'type' => 'boolean' ),
				'mode'    => array(
					'type' => 'string',
					'enum' => array( 'carousel', 'cards' ),
				),
				'limit'   => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 24,
				),
			),
		);
	}

	/**
	 * Builds the focused create-tool input schema.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_create_input_schema() {
		$defs      = array(
			'dry_run'         => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => 'When true, resolve the target request without dispatching REST.',
			),
			'params'          => self::get_open_params_schema(),
			'id'              => array( 'type' => 'integer', 'minimum' => 1 ),
			'data'            => self::get_plain_data_schema(),
			'language'        => self::get_language_tag_schema( 'Explicit BCP 47 target language for localization operations.' ),
			'source_language' => self::get_language_tag_schema( 'Explicit BCP 47 canonical source language required for localization operations.' ),
			'taxonomy'        => self::get_taxonomy_schema(),
			'localization_data' => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'description'          => 'Localization write payload with current source_hash and expected_revision.',
				'properties'           => array(
					'source_hash'       => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
					'expected_revision' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
				'required'             => array( 'source_hash', 'expected_revision' ),
			),
		);
		$dry_run   = array( '$ref' => '#/$defs/dry_run' );
		$params    = array( '$ref' => '#/$defs/params' );
		$id        = array( '$ref' => '#/$defs/id' );
		$data      = array( '$ref' => '#/$defs/data' );
		$resources = array( 'item', 'localization', 'author', 'collection', 'term', 'comment', 'annotation', 'book_import', 'item_share', 'collection_share', 'periodical_issue' );
		$branches = array(
			self::closed_input_branch(
				array(
					'resource' => array( 'type' => 'string', 'enum' => array( 'item', 'collection', 'comment', 'annotation', 'book_import' ) ),
					'params'   => $params,
					'data'     => $data,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'data' )
			),
			self::closed_input_branch(
				array(
					'resource'        => array( 'const' => 'localization' ),
					'id'              => $id,
					'language'        => array( '$ref' => '#/$defs/language' ),
					'source_language' => array( '$ref' => '#/$defs/source_language' ),
					'params'          => $params,
					'data'            => array( '$ref' => '#/$defs/localization_data' ),
					'dry_run'         => $dry_run,
				),
				array( 'resource', 'id', 'language', 'source_language', 'data' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'const' => 'term' ),
					'taxonomy' => array( '$ref' => '#/$defs/taxonomy' ),
					'params'   => $params,
					'data'     => self::get_term_data_schema(),
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'taxonomy', 'data' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'const' => 'author' ),
					'params'   => $params,
					'data'     => self::get_author_data_schema(),
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'data' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'type' => 'string', 'enum' => array( 'item_share', 'collection_share' ) ),
					'id'       => $id,
					'params'   => $params,
					'data'     => $data,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'id' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'const' => 'periodical_issue' ),
					'data'     => self::get_periodical_issue_data_schema(),
					'dry_run'  => $dry_run,
					'response' => array_merge( self::get_response_input_schema(), array( 'description' => 'Optional projection of the answer. Omit for the whole answer.' ) ),
				),
				array( 'resource', 'data' )
			),
		);
		return array(
			'$schema'    => 'https://json-schema.org/draft/2020-12/schema',
			'type'       => 'object',
			'$defs'      => $defs,
			'properties' => array(
				'resource' => array(
					'type'        => 'string',
					'enum'        => $resources,
					'description' => 'The library create resource or operation variant.',
				),
			),
			'required'   => array( 'resource' ),
			'oneOf'      => $branches,
		);
	}

	/**
	 * What a merge of people takes. The route checks it, so nothing is closed here.
	 *
	 * @return array<string,mixed>
	 */
	private static function get_author_merge_data_schema() {
		return array(
			'type'        => 'object',
			'description' => 'Merge records of one person. This cannot be undone: look first with dry_run=true, show the person what would change, and merge only what somebody has decided.',
			'properties'  => array(
				'primary_id'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'The record that remains.',
				),
				'merge_ids'       => array(
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'description' => 'Records merged into it, in the order in which the remaining one takes over what it lacks. At most 100.',
				),
				'make_pseudonyms' => array(
					'type'        => 'boolean',
					'description' => 'Keep the merged names as other names of the person, and print each credit as it was. When false (the default) a credit that only repeated the old name shows the remaining name.',
				),
				'expected_state'  => array(
					'type'        => 'string',
					'pattern'     => '^[a-f0-9]{64}$',
					'description' => 'The state answered by the look. The merge is refused with author_merge_changed when anything it was worked out from has changed since.',
				),
			),
		);
	}

	/**
	 * Builds the closed data of a new issue of a periodical. The route holds the
	 * rules; this names the keys and their types.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_periodical_issue_data_schema() {
		$text = static function ( string $description ): array {
			return array(
				'type'        => 'string',
				'description' => $description,
			);
		};
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'periodical_id'     => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'key'               => $text( 'Your own name for this request, 16 to 128 characters of A-Za-z0-9._:-. Repeat it to repeat the request.' ),
				'date'              => $text( 'The date as printed, such as "April 1931".' ),
				'volume'            => $text( 'As printed. Give the volume, the number or both.' ),
				'number'            => $text( 'As printed.' ),
				'title'             => $text( 'Leave out to have one made from the periodical, volume and number.' ),
				'description'       => $text( 'HTML, as in an item.' ),
				'publisher'         => $text( 'Only where this issue differs from its periodical.' ),
				'issn'              => $text( 'Only where this issue differs from its periodical.' ),
				'language_code'     => $text( 'Only where this issue differs from its periodical.' ),
				'status'            => array(
					'type'    => 'string',
					'enum'    => array( 'draft', 'publish' ),
					'default' => 'draft',
				),
				'version_id'        => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'staged_file_id of a file uploaded with library_upload. Without it the issue has no file.',
				),
				'allow_same_number' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Create it although an issue with this number exists.',
				),
			),
			'required'             => array( 'periodical_id', 'key', 'date' ),
		);
	}

	/**
	 * Builds the focused delete-tool input schema.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_delete_input_schema() {
		$defs      = array(
			'dry_run'  => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => 'When true, resolve the target request without dispatching REST.',
			),
			'params'   => self::get_open_params_schema(),
			'id'       => array( 'type' => 'integer', 'minimum' => 1 ),
			'slug'     => array( 'type' => 'string', 'minLength' => 1 ),
			'data'     => self::get_plain_data_schema(),
			'taxonomy' => self::get_taxonomy_schema(),
		);
		$dry_run   = array( '$ref' => '#/$defs/dry_run' );
		$params    = array( '$ref' => '#/$defs/params' );
		$id        = array( '$ref' => '#/$defs/id' );
		$data      = array( '$ref' => '#/$defs/data' );
		$resources = array( 'item', 'author', 'collection', 'term', 'comment', 'annotation', 'item_share', 'collection_share' );
		$branches = array(
			self::closed_input_branch(
				array(
					'resource' => array( 'const' => 'item' ),
					'id'       => $id,
					'params'   => $params,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'id' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'const' => 'author' ),
					'slug'     => array( '$ref' => '#/$defs/slug' ),
					'params'   => $params,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'slug' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'type' => 'string', 'enum' => array( 'collection', 'comment', 'annotation' ) ),
					'id'       => $id,
					'params'   => $params,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'id' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'const' => 'term' ),
					'taxonomy' => array( '$ref' => '#/$defs/taxonomy' ),
					'id'       => $id,
					'params'   => $params,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'taxonomy', 'id' )
			),
			self::closed_input_branch(
				array(
					'resource' => array( 'type' => 'string', 'enum' => array( 'item_share', 'collection_share' ) ),
					'id'       => $id,
					'params'   => $params,
					'data'     => $data,
					'dry_run'  => $dry_run,
				),
				array( 'resource', 'id' )
			),
		);
		return array(
			'$schema'    => 'https://json-schema.org/draft/2020-12/schema',
			'type'       => 'object',
			'$defs'      => $defs,
			'properties' => array(
				'resource' => array(
					'type'        => 'string',
					'enum'        => $resources,
					'description' => 'The library delete resource or operation variant.',
				),
			),
			'required'   => array( 'resource' ),
			'oneOf'      => $branches,
		);
	}

	/**
	 * Build one closed object input branch.
	 *
	 * @param array<array-key,mixed> $properties Branch properties.
	 * @param list<string>           $required   Required property names.
	 * @return array<array-key,mixed>
	 */
	private static function closed_input_branch( array $properties, array $required ) {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => $properties,
			'required'             => $required,
		);
	}

	/**
	 * Builds the schema for passive metadata translation-run tool inputs.
	 *
	 * The result object stays unconstrained here: the run service validates it
	 * against the packet's manifest, and a flat schema keeps the published tool
	 * definition small.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_translation_runs_input_schema() {
		$run    = array(
			'type'      => 'string',
			'minLength' => 1,
			'maxLength' => 64,
			'pattern'   => '^[A-Za-z0-9-]+$',
		);
		$token  = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$hash   = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$result = array(
			'type'        => 'object',
			'description' => '{kind, items}.',
		);

		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'action'              => array(
					'type' => 'string',
					'enum' => array( 'start', 'claim', 'get_batch', 'submit', 'status', 'list', 'cancel', 'renew', 'release', 'overview', 'delete' ),
				),
				'run'                 => $run,
				'batch'               => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'lease_token'         => $token,
				'item_ids'            => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 200,
					'uniqueItems' => true,
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'target_language'     => array(
					'type'      => 'string',
					'minLength' => 2,
					'maxLength' => 35,
				),
				'source_language'     => array(
					'type'      => 'string',
					'minLength' => 2,
					'maxLength' => 35,
				),
				'submit_for_review'   => array( 'type' => 'boolean' ),
				'max_units'           => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 32,
				),
				'claim'               => array( 'type' => 'boolean' ),
				'claim_next'          => array( 'type' => 'boolean' ),
				'ending'              => array(
					'type' => 'string',
					'enum' => array( 'draft', 'review', 'publish' ),
				),
				'selector'            => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'description'          => 'Typed run selector; see MCP.md and free-library://translation/guidance.',
					'properties'           => array(
						'states'     => array(
							'type'        => 'array',
							'minItems'    => 1,
							'maxItems'    => 3,
							'uniqueItems' => true,
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'missing', 'source_changed', 'unchecked' ),
							),
						),
						'kinds'      => array(
							'type'        => 'array',
							'maxItems'    => 100,
							'uniqueItems' => true,
							'items'       => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
						),
						'within'     => array( 'type' => 'string', 'pattern' => '^collection\\.[1-9][0-9]*$' ),
						'since'      => array( 'type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' ),
						'limit'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
						'made_by_run'=> array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'pattern' => '^[A-Za-z0-9-]+$' ),
						'pass'       => array( 'type' => 'string', 'enum' => array( 'translate', 'check' ) ),
					),
					'anyOf'                => array(
						array( 'required' => array( 'states' ) ),
						array( 'required' => array( 'made_by_run' ) ),
					),
				),
				'cursor'              => array( 'type' => 'string' ),
				'pass'                => array(
					'type' => 'string',
					'enum' => array( 'translate', 'check' ),
				),
				'replace_person_version' => array( 'type' => 'boolean' ),
				'worker'              => array(
					'type'    => 'string',
					'pattern' => '^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$',
				),
				'page'                => array( 'type' => 'integer' ),
				'per_page'            => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 50,
				),
				'all'                 => array( 'type' => 'boolean' ),
				'known_manifest_hash' => $hash,
				'idempotency_key'     => array(
					'type'      => 'string',
					'minLength' => 8,
					'maxLength' => 64,
					'pattern'   => '^[A-Za-z0-9_-]+$',
				),
				'result'              => $result,
				'detail'              => array( 'type' => 'boolean' ),
				'dry_run'             => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
			'required'             => array( 'action' ),
		);
	}

	/**
	 * Builds the schema for translation review tool inputs.
	 *
	 * One flat object: `action` plus every argument the contract's tool table
	 * lists, with no top-level oneOf. Each action takes only its own
	 * arguments, checked again by the server's resolver and the routes.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_translation_review_input_schema() {
		$passage = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'key'         => array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_.:-]{1,191}$' ),
				'fingerprint' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{16,64}$' ),
				'text'        => array( 'type' => 'string', 'maxLength' => 65536 ),
			),
			'required'             => array( 'key', 'fingerprint', 'text' ),
		);
		$check = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'note'   => array( 'type' => 'string', 'maxLength' => 2000 ),
				'doubts' => array(
					'type'     => 'array',
					'maxItems' => 200,
					'items'    => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z0-9_.:-]{1,191}$',
					),
				),
			),
			'required'             => array( 'doubts' ),
		);

		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'action'                  => array(
					'type' => 'string',
					'enum' => array( 'summary', 'items', 'item', 'save', 'publish', 'check', 'withdraw', 'discard', 'history', 'version', 'confirm', 'accept', 'return', 'restore', 'suggestions', 'decide_suggestion' ),
				),
				'language'                => array( 'type' => 'string', 'minLength' => 2, 'maxLength' => 35 ),
				'ref'                     => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64}$' ),
				'filter'                  => array(
					'type' => 'string',
					'enum' => array( 'all', 'missing', 'to_review', 'reviewed', 'source_changed', 'has_draft', 'submitted', 'suggestions' ),
				),
				'kind'                    => array(
					'type' => 'string',
					'enum' => array( 'item', 'course_item' ),
				),
				'search'                  => array( 'type' => 'string', 'maxLength' => 100 ),
				'within'                  => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64}$' ),
				'refs'                    => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 100,
					'items'    => array(
						'type'    => 'string',
						'pattern' => '^[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64}$',
					),
				),
				'orderby'                 => array(
					'type' => 'string',
					'enum' => array( 'title', 'updated' ),
				),
				'page'                    => array( 'type' => 'integer', 'minimum' => 1 ),
				'per_page'                => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
				'passages'                => array( 'type' => array( 'string', 'array' ), 'items' => $passage ),
				'from'                    => array( 'type' => 'integer', 'minimum' => 0 ),
				'limit'                   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
				'source_hash'             => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'revision'                => array( 'type' => 'integer', 'minimum' => 0 ),
				'version'                 => array( 'type' => 'integer', 'minimum' => 1 ),
				'version_id'              => array( 'type' => 'integer', 'minimum' => 1 ),
				'doubts'                  => array(
					'type'     => 'array',
					'maxItems' => 200,
					'items'    => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z0-9_.:-]{1,191}$',
					),
				),
				'note'                    => array( 'type' => 'string', 'maxLength' => 2000 ),
				'replace_person_version'  => array( 'type' => 'boolean' ),
				'worker'                  => array(
					'type'    => 'string',
					'pattern' => '^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$',
				),
				'check'                   => $check,
				'as'                      => array(
					'type' => 'string',
					'enum' => array( 'model', 'person' ),
				),
				'state'                   => array( 'type' => 'string' ),
				'suggestion_id'           => array( 'type' => 'integer', 'minimum' => 1 ),
				'dry_run'                 => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'When true, resolve the REST mutation without dispatching it.',
				),
			),
			'required'             => array( 'action' ),
		);
	}

	/**
	 * Builds the schema for table-of-contents tool inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_toc_input_schema() {
		$dry_run            = array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => 'When true, resolve the REST mutation without dispatching it.',
		);
		$response           = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'description'          => 'Optional response projection. Omit for the full read body or the compact mutation receipt; use mode=full for the exact REST body or mode=compact for the bounded TOC summary.',
			'properties'           => array(
				'mode' => array(
					'type' => 'string',
					'enum' => array( 'compact', 'full' ),
				),
			),
			'required'             => array( 'mode' ),
		);
		$contributor_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'name'         => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 300,
					'description' => 'Presentation name. Legacy {name, role} remains accepted.',
				),
				'display_name' => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 300,
					'description' => 'Optional entry-specific display name kept alongside the canonical author.',
				),
				'author_id'    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Optional canonical Library author ID. The author must already exist.',
				),
				'role'         => array(
					'type' => 'string',
					'enum' => array( 'author', 'editor', 'translator', 'compiler', 'contributor', 'corporate_author' ),
				),
			),
			'required'             => array( 'role' ),
		);
		$pdf_target_schema  = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'type'       => array( 'const' => 'pdf' ),
				'page'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'One-based physical PDF page.',
				),
				'page_label' => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 100,
				),
			),
			'required'             => array( 'type', 'page' ),
		);
		$epub_target_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'type' => array( 'const' => 'epub' ),
				'href' => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 2048,
					'description' => 'Package-local content-document href, optionally with a fragment.',
				),
			),
			'required'             => array( 'type', 'href' ),
		);

		// Some model providers reject recursive schemas and cap schema nesting.
		// Publish one fully typed entry level and describe nested children as the
		// same runtime-validated shape. The TOC service remains authoritative: it
		// validates every nested entry and rejects depth greater than eight.
		$entry_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'id'           => array(
					'type'        => 'string',
					'pattern'     => '^toc_[a-f0-9]{24}$',
					'description' => 'Stable entry ID. Omit only when asking the server to derive one for a new entry.',
				),
				'label'        => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 500,
					'description' => 'Source heading, preserving any printed chapter/part numbering. Do not add invented sequence numbers or strip authentic numbering. Leave unnumbered headings unnumbered; put page numbers in target fields.',
				),
				'kind'         => array(
					'type'        => 'string',
					'enum'        => array( 'part' ),
					'description' => 'Optional explicit published part (volume/booklet). Omit for ordinary chapters. Keep original part designation in label; never infer from file count.',
				),
				'contributors' => array(
					'type'     => 'array',
					'maxItems' => 20,
					'items'    => $contributor_schema,
				),
				'target'       => array( 'oneOf' => array( array( 'type' => 'null' ), $pdf_target_schema, $epub_target_schema ) ),
				'children'     => array(
					'type'        => 'array',
					'maxItems'    => 512,
					'items'       => array( 'type' => 'object' ),
					'description' => 'Nested TOC entries use the same id/label/contributors/target/children shape, with optional kind=part. The server validates nested entries exactly, allows at most eight levels total, and rejects unknown fields.',
				),
			),
			'required'             => array( 'label' ),
		);

		$data = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'source_kind' => array(
					'type'        => 'string',
					'enum'        => array( 'manual', 'pdf_agent' ),
					'description' => 'Use pdf_agent for PDF page outlines.',
				),
				'entries'     => array(
					'type'        => 'array',
					'maxItems'    => 512,
					'items'       => $entry_schema,
					'description' => 'Complete replacement tree. Across all nesting levels the service accepts at most 512 entries and depth 8; a nonempty tree needs at least one target.',
				),
				'warnings'    => array(
					'type'     => 'array',
					'maxItems' => 64,
					'items'    => array(
						'oneOf' => array(
							array(
								'type'      => 'string',
								'minLength' => 1,
								'maxLength' => 500,
							),
							array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'code'    => array(
										'type'      => 'string',
										'minLength' => 1,
										'maxLength' => 64,
									),
									'message' => array(
										'type'      => 'string',
										'minLength' => 1,
										'maxLength' => 500,
									),
								),
								'required'             => array( 'message' ),
							),
						),
					),
				),
			),
			'required'             => array( 'source_kind', 'entries' ),
		);

		return array(
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
			'type'    => 'object',
			'oneOf'   => array(
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'version_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'action'     => array( 'const' => 'read' ),
						'response'   => $response,
					),
					'required'             => array( 'version_id', 'action' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'version_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'action'            => array( 'const' => 'replace_draft' ),
						'expected_revision' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'data'              => $data,
						'dry_run'           => $dry_run,
						'response'          => $response,
					),
					'required'             => array( 'version_id', 'action', 'expected_revision', 'data' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'version_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'action'            => array( 'const' => 'publish' ),
						'expected_revision' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'dry_run'           => $dry_run,
						'response'          => $response,
					),
					'required'             => array( 'version_id', 'action', 'expected_revision' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'version_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'action'     => array( 'const' => 'contributions' ),
					),
					'required'             => array( 'version_id', 'action' ),
				),
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'version_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'action'     => array( 'const' => 'describe' ),
						'entries'    => self::get_contribution_entries_schema(),
						'dry_run'    => $dry_run,
					),
					'required'             => array( 'version_id', 'action', 'entries' ),
				),
			),
		);
	}

	/**
	 * What library_toc action=describe says about entries.
	 *
	 * @return array<array-key,mixed>
	 */
	private static function get_contribution_entries_schema() {
		$id = array(
			'type'      => 'string',
			'minLength' => 1,
			'maxLength' => 64,
		);
		return array(
			'type'     => 'array',
			'minItems' => 1,
			'maxItems' => Free_Library_Contributions::MAX_ENTRIES,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'id'      => $id,
					'genre'   => array(
						'type'        => 'string',
						'enum'        => array_merge( Free_Library_Contributions::GENRES, array( '' ) ),
						'description' => 'section: heading or administrative part; poem: also hymns; "": clear.',
					),
					'same_as' => array(
						'oneOf'       => array(
							array( 'type' => 'null' ),
							array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'version_id' => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
									'entry_id'   => $id,
								),
								'required'             => array( 'version_id', 'entry_id' ),
							),
						),
						'description' => 'Same work in a published list; null unlinks.',
					),
				),
				'required'             => array( 'id' ),
			),
		);
	}

	/**
	 * Exact published contracts for the two-stage Google Drive upload lifecycle,
	 * with the remaining legacy upload actions kept explicit and bounded.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_upload_input_schema() {
		$defs = array(
			'params_open'         => array(
				'type'                 => 'object',
				'description'          => 'Optional query parameters.',
				'additionalProperties' => true,
			),
			'params_empty'        => array(
				'type'                 => 'object',
				'description'          => 'No query parameters.',
				'additionalProperties' => false,
				'maxProperties'        => 0,
			),
			'dry_run'             => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => 'When true, resolve the request without dispatching REST.',
			),
			'id'                  => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'version_id'          => array( '$ref' => '#/$defs/id' ),
			'staged_file_id'      => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Unattached staged version ID.',
			),
			'staged_version_id'   => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Unattached ready staged version.',
			),
			'expected_revision'   => array( '$ref' => '#/$defs/id' ),
			'idempotency_key'     => array(
				'type'      => 'string',
				'minLength' => 16,
				'maxLength' => 128,
				'pattern'   => '^[\\x20-\\x7E]{16,128}$',
			),
			'file_name'           => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 255,
			),
			'file_name_rename'    => array(
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 255,
				'description' => 'New basename; changes original_filename only.',
			),
			'expected_sha256'     => array(
				'type'        => 'string',
				'minLength'   => 64,
				'maxLength'   => 64,
				'pattern'     => '^[a-f0-9]{64}$',
				'description' => 'Lowercase hex SHA-256 of staged bytes; separate from source_hash.',
			),
			'live_change'         => array(
				'type'        => 'boolean',
				'description' => 'Transport acknowledgment, never authorization. Execution requires true via live_change_authorized or iarf_mcp_live_change_authorized (must agree); previews ignore and strip both.',
			),
			'retention_days'      => array(
				'type'        => array( 'integer', 'null' ),
				'minimum'     => 1,
				'maximum'     => 3650,
				'default'     => 30,
				'description' => 'Days (1-3650), default 30; null keeps the predecessor indefinitely. Expiry only allows explicit purge; no timer purges it, and current references block purge.',
			),
			'trash_retention_days'=> array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 3650,
				'default'     => 30,
				'description' => 'Days (1-3650), default 30. Expiry only allows explicit purge; no timer purges it, and current references block purge.',
			),
		);
		$params_schema     = array( '$ref' => '#/$defs/params_open' );
		$dry_run_schema    = array( '$ref' => '#/$defs/dry_run' );
		$common_properties = array(
			'params'  => $params_schema,
			'dry_run' => $dry_run_schema,
		);

		$file_upload = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$common_properties,
				array(
					'action' => array( 'const' => 'file_upload_url' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'file_name'         => array(
								'type'        => 'string',
								'minLength'   => 3,
								'maxLength'   => 200,
								'description' => 'Name with its ending, such as book.pdf.',
							),
							'file_size'         => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Bytes.' ),
							'sha256'            => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'description' => 'Of the file, to be compared with what arrives.' ),
							'auto_select_cover' => array( 'type' => 'boolean', 'description' => 'Take the first page of a PDF, or the cover of an EPUB, as the cover.' ),
						),
						'required'             => array( 'file_name', 'file_size' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$gdrive_stage = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$common_properties,
				array(
					'action' => array( 'const' => 'gdrive_upload_url' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'properties'           => array(
							'file_name' => array( 'type' => 'string', 'minLength' => 1 ),
							'file_type' => array( 'type' => 'string', 'minLength' => 1 ),
							'file_size' => array( 'type' => 'integer', 'minimum' => 1 ),
						),
						'required'             => array( 'file_name', 'file_type', 'file_size' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$gdrive_process = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$common_properties,
				array(
					'action' => array( 'const' => 'process_gdrive_file' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'properties'           => array(
							'gdrive_id'         => array( 'type' => 'string', 'minLength' => 1 ),
							'staged_file_id'    => array( '$ref' => '#/$defs/id' ),
							'visibility'        => array( 'type' => 'string', 'enum' => array( 'public', 'private' ) ),
							'auto_select_cover' => array( 'type' => 'boolean' ),
						),
						'required'             => array( 'gdrive_id', 'staged_file_id' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$other_actions = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$common_properties,
				array(
					'action' => array(
						'type' => 'string',
						'enum' => array( 'youtube_upload_url', 'generate_previews', 'cleanup_previews' ),
					),
					'data'   => array(
						'type'                 => 'object',
						'description'          => 'Operation payload accepted by the matching REST operation.',
						'additionalProperties' => true,
					),
				)
			),
			'required'             => array( 'action' ),
		);

		$item_pdf_cover = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$common_properties,
				array(
					'action' => array( 'const' => 'generate_item_pdf_cover' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id'           => array( '$ref' => '#/$defs/id' ),
							'version_id'        => array( '$ref' => '#/$defs/id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
						),
						'required'             => array( 'item_id', 'version_id', 'expected_revision' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$empty_params_schema         = array( '$ref' => '#/$defs/params_empty' );
		$idempotency_schema          = array( '$ref' => '#/$defs/idempotency_key' );
		$live_change_schema          = array( '$ref' => '#/$defs/live_change' );
		$retention_days_schema       = array( '$ref' => '#/$defs/retention_days' );
		$trash_retention_days_schema = array( '$ref' => '#/$defs/trash_retention_days' );
		$file_command_properties     = array(
			'params'  => $empty_params_schema,
			'dry_run' => $dry_run_schema,
		);

		$cancel_staged_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array( 'const' => 'cancel_staged_file' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'staged_file_id' => array( '$ref' => '#/$defs/staged_file_id' ),
						),
						'required'             => array( 'staged_file_id' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$rename_item_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array( 'const' => 'rename_item_file' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'version_id' => array( '$ref' => '#/$defs/id' ),
							'file_name' => array( '$ref' => '#/$defs/file_name_rename' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id', 'file_name', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$replace_item_pdf = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'replace_item_pdf',
						'description' => 'Replace the primary PDF; table of contents is not copied.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'old_version_id' => array( '$ref' => '#/$defs/id' ),
							'staged_version_id' => array( '$ref' => '#/$defs/staged_version_id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'expected_sha256'   => array( '$ref' => '#/$defs/expected_sha256' ),
							'file_name' => array( '$ref' => '#/$defs/file_name' ),
							'retention_days'    => $retention_days_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'old_version_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$rollback_item_pdf = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array( 'const' => 'rollback_item_pdf' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'replacement_version_id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => 'Successor version whose predecessor is restored.',
							),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'        => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'replacement_version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		// Bounded EPUB attach. The staged version must already be processed
		// (validated, ready) through the normal staged-upload lifecycle; the
		// command re-verifies EPUB bytes, checksum, readiness, and
		// owner+revision before binding the row as an additional non-primary
		// format. Query params stay closed and the routing item_id never
		// enters the body.
		$attach_staged_epub = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array( 'const' => 'attach_staged_epub' ),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'staged_version_id' => array( '$ref' => '#/$defs/staged_version_id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'expected_sha256'   => array( '$ref' => '#/$defs/expected_sha256' ),
							'file_name' => array( '$ref' => '#/$defs/file_name' ),
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$trash_item_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'trash_item_file',
						'description' => 'Move one attached version into recoverable trash; its old reader link is blocked while trashed and expiry never purges automatically.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'version_id' => array( '$ref' => '#/$defs/id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'retention_days'    => $trash_retention_days_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$restore_item_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'restore_item_file',
						'description' => 'Restore a trashed version with its original ID and reader link.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'version_id' => array( '$ref' => '#/$defs/id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$withdraw_item_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'withdraw_item_file',
						'description' => 'Withdraw a ready, non-primary version without trashing it. course history, links, TOCs and annotations still resolve it; item pages, catalogue payloads, embeds and new course links stop offering it. No deletion reference guard runs.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'version_id' => array( '$ref' => '#/$defs/id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$reinstate_item_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'reinstate_item_file',
						'description' => 'Offer a withdrawn version to readers again with its original ID; it never becomes primary.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'version_id' => array( '$ref' => '#/$defs/id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$purge_item_file = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'purge_item_file',
						'description' => 'Explicitly purge an expired trashed version. There is no automatic purge, and any current reference blocks purge.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'version_id' => array( '$ref' => '#/$defs/id' ),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$replace_item_epub = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'replace_item_epub',
						'description' => 'Replace the selected EPUB; table of contents is not copied.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'old_version_id' => array( '$ref' => '#/$defs/id' ),
							'staged_version_id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => 'Actor-owned unattached ready staged EPUB version.',
							),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'   => $idempotency_schema,
							'expected_sha256' => array( '$ref' => '#/$defs/expected_sha256' ),
							'file_name' => array( '$ref' => '#/$defs/file_name' ),
							'retention_days'    => $retention_days_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'old_version_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$rollback_item_epub = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'rollback_item_epub',
						'description' => 'Restore the retained predecessor of this EPUB replacement.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id' => array( '$ref' => '#/$defs/id' ),
							'replacement_version_id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => 'Successor version whose predecessor is restored.',
							),
							'expected_revision' => array( '$ref' => '#/$defs/id' ),
							'idempotency_key'        => $idempotency_schema,
							'live_change_authorized'           => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'replacement_version_id', 'expected_revision', 'idempotency_key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		$hex_schema      = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$attach_edition  = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'attach_edition',
						'description' => 'Bring back an EPUB a program made from a PDF of the item (kind=text), or a recording made from a PDF or EPUB of it (kind=audio). It waits, unseen by readers, until somebody publishes it.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id'                         => array( '$ref' => '#/$defs/id' ),
							'kind'                            => array(
								'enum'        => array( 'text', 'audio' ),
								'description' => 'audio: one audio file with its chapters inside, preferably M4B, with made_with.voice named. Whether the licence of that voice allows publication is yours to check.',
							),
							'source_version_id'               => array( '$ref' => '#/$defs/id' ),
							'source_sha256'                   => $hex_schema + array( 'description' => 'SHA-256 of the original bytes the program worked on.' ),
							'staged_version_id'               => array( '$ref' => '#/$defs/staged_version_id' ),
							'sha256'                          => $hex_schema + array( 'description' => 'SHA-256 of the uploaded file.' ),
							'made_with'                       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'tool'     => array(
										'type'      => 'string',
										'minLength' => 1,
										'maxLength' => 100,
									),
									'version'  => array(
										'type'      => 'string',
										'maxLength' => 50,
									),
									'model'    => array(
										'type'      => 'string',
										'maxLength' => 200,
									),
									'voice'    => array(
										'type'      => 'string',
										'maxLength' => 200,
									),
									'settings' => array(
										'type'                 => 'object',
										'maxProperties'        => 40,
										'additionalProperties' => array( 'type' => array( 'string', 'number', 'boolean' ) ),
									),
									'made_at'  => array(
										'type'   => 'string',
										'format' => 'date-time',
									),
								),
								'required'             => array( 'tool' ),
							),
							'language_code'                   => array( 'type' => 'string' ),
							'label'                           => array(
								'type'      => 'string',
								'maxLength' => 100,
							),
							'file_name'                       => array( '$ref' => '#/$defs/file_name' ),
							'key'                             => array(
								'type'        => 'string',
								'minLength'   => 16,
								'maxLength'   => 128,
								'description' => 'Your own key. Repeat it to ask again after a lost answer.',
							),
							'live_change_authorized'          => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'kind', 'source_version_id', 'source_sha256', 'staged_version_id', 'sha256', 'made_with', 'key' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);
		$publish_edition = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_merge(
				$file_command_properties,
				array(
					'action' => array(
						'const'       => 'publish_edition',
						'description' => 'Offer a waiting edition to readers. Only when the person asks for it.',
					),
					'data'   => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'item_id'                         => array( '$ref' => '#/$defs/id' ),
							'version_id'                      => array( '$ref' => '#/$defs/id' ),
							'rights'                          => array(
								'type'                 => 'object',
								'description'          => 'Why the Library may publish it, when the item does not say yet. Ask the person; never guess.',
								'additionalProperties' => false,
								'properties'           => array(
									'basis' => array( 'enum' => array( 'public_domain', 'own', 'permission' ) ),
									'from'  => array(
										'type'        => 'string',
										'maxLength'   => 300,
										'description' => 'Who gave permission; only with basis=permission.',
									),
									'date'  => array(
										'type'      => 'string',
										'maxLength' => 50,
									),
									'note'  => array(
										'type'      => 'string',
										'maxLength' => 500,
									),
								),
								'required'             => array( 'basis' ),
							),
							'live_change_authorized'          => $live_change_schema,
							'iarf_mcp_live_change_authorized' => $live_change_schema,
						),
						'required'             => array( 'item_id', 'version_id' ),
					),
				)
			),
			'required'             => array( 'action', 'data' ),
		);

		return array(
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
			'type'    => 'object',
			'$defs'   => $defs,
			'oneOf'   => array( $gdrive_stage, $gdrive_process, $item_pdf_cover, $other_actions, $cancel_staged_file, $rename_item_file, $replace_item_pdf, $rollback_item_pdf, $attach_staged_epub, $trash_item_file, $restore_item_file, $purge_item_file, $replace_item_epub, $rollback_item_epub, $withdraw_item_file, $reinstate_item_file, $attach_edition, $publish_edition, $file_upload ),
		);
	}

	/**
	 * Builds the schema for library ensure tool inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_ensure_input_schema() {
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'resource' => array(
					'type'        => 'string',
					'const'       => 'network_author',
					'description' => 'Resolve the canonical Library author for a WordPress user.',
				),
				'id'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'WordPress user ID (the Network user ID on multisite).',
				),
				'params'   => array(
					'type'                 => 'object',
					'description'          => 'Optional query parameters accepted by the REST operation.',
					'additionalProperties' => true,
				),
				'dry_run'  => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'When true, resolve and return the exact target request without dispatching it.',
				),
			),
			'required'             => array( 'resource', 'id' ),
		);
	}

	/**
	 * Schema for the standalone read-only preview tool.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_preview_input_schema() {
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'tool'      => array(
					'type'        => 'string',
					'description' => 'Mutation tool to resolve without executing, including library_translation_runs action=start and library_translation_review write actions.',
					'enum'        => Free_Library_MCP_Operation_Manifest::preview_targets(),
				),
				'arguments' => array(
					'type'                 => 'object',
					'description'          => 'Arguments that would be supplied to the target mutation tool.',
					'additionalProperties' => true,
				),
			),
			'required'             => array( 'tool', 'arguments' ),
		);
	}

	/**
	 * Builds the schema for collection shortcode tool inputs.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_shortcode_input_schema() {
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'resource'    => array(
					'type' => 'string',
					'enum' => array( 'collection' ),
				),
				'id'          => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Existing collection ID, resolved with library_list or library_get.',
				),
				'display'     => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'carousel' ),
					'default'     => 'list',
					'description' => 'Collection layout.',
				),
				'view'        => array(
					'type'        => 'string',
					'enum'        => array( 'default', 'compact' ),
					'default'     => 'default',
					'description' => 'Card style.',
				),
				'width'       => array(
					'type'        => 'string',
					'enum'        => array( 'content', '90vw' ),
					'default'     => 'content',
					'description' => 'Use 90vw to centre the embed across 90 percent of the usable viewport, beyond the article column.',
				),
				'show_header' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => 'Show the collection title and description.',
				),
			),
			'required'             => array( 'resource', 'id' ),
		);
	}

	/**
	 * Builds the MCP tool result schema.
	 *
	 * @return array<array-key,mixed>
	 */
	public static function get_tool_output_schema() {
		return array(
			'$schema'    => 'https://json-schema.org/draft/2020-12/schema',
			'type'       => 'object',
			'properties' => array(
				'status' => array( 'type' => 'integer' ),
				'data'   => new stdClass(),
				'meta'   => array( 'type' => 'object' ),
			),
			'required'   => array( 'status', 'data', 'meta' ),
		);
	}
}
