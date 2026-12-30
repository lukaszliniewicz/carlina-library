<?php
/**
 * Passive operation and scope manifest for optional MCP Connect admission.
 *
 * This class has no WordPress reads, persistence, or provider dependencies.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Finite operation names, normalized selectors, and delegated scope requirements. */
final class Free_Library_MCP_Operation_Manifest {
	const SCOPE_READ           = 'library.read';
	const SCOPE_PERSONAL_WRITE = 'library.personal.write';
	const SCOPE_CONTENT_WRITE  = 'library.content.write';
	const SCOPE_SHARING        = 'library.sharing';
	const SCOPE_IMPORT         = 'library.import';
	const MAX_AUDIENCE_DEPTH   = 32;
	const MAX_AUDIENCE_ENTRIES = 10000;

	/** Attached-item file commands that share acknowledgment and normalization. */
	const FILE_COMMANDS = array(
		'rename_item_file',
		'replace_item_pdf',
		'rollback_item_pdf',
		'attach_staged_epub',
		'trash_item_file',
		'restore_item_file',
		'purge_item_file',
		'replace_item_epub',
		'rollback_item_epub',
		'withdraw_item_file',
		'reinstate_item_file',
		'attach_edition',
		'publish_edition',
	);

	/** Upload actions that resolve through the file-command boundary. */
	const FILE_ACTIONS = array(
		'cancel_staged_file',
		'rename_item_file',
		'replace_item_pdf',
		'rollback_item_pdf',
		'attach_staged_epub',
		'trash_item_file',
		'restore_item_file',
		'purge_item_file',
		'replace_item_epub',
		'rollback_item_epub',
		'withdraw_item_file',
		'reinstate_item_file',
		'attach_edition',
		'publish_edition',
	);

	/** Actions of library_toc that change nothing. */
	const TOC_READS = array( 'read', 'contributions' );

	/** Actions of the source tools that change nothing. */
	const SOURCE_READS = array(
		'library_sources'       => array( 'overview', 'connection', 'folders', 'copying', 'removal' ),
		'library_source_review' => array( 'list' ),
		'library_source_checks' => array( 'status', 'runs', 'picture' ),
		'library_share_links'   => array( 'list' ),
		'library_invitations'   => array( 'list' ),
		'library_setup'         => array( 'status' ),
	);

	/** Translation-review actions that are already side-effect-free reads. */
	const TRANSLATION_REVIEW_READS = array( 'summary', 'items', 'item', 'history', 'version', 'suggestions' );

	/** Mutation tools accepted by the read-only preview wrapper. */
	const PREVIEW_TARGETS = array(
		'library_create',
		'library_update',
		'library_delete',
		'library_ensure',
		'library_upload',
		'library_toc',
		'library_translation_runs',
		'library_translation_review',
		'library_sources',
		'library_source_review',
		'library_source_checks',
		'library_share_links',
		'library_invitations',
		'library_setup',
	);

	/** Native tools whose calls can mutate state and accept dry-run previews. */
	const MUTATION_TOOLS = array(
		'library_create',
		'library_update',
		'library_delete',
		'library_ensure',
		'library_upload',
		'library_toc',
		'library_translation_runs',
		'library_translation_review',
		'library_sources',
		'library_source_review',
		'library_source_checks',
		'library_share_links',
		'library_invitations',
		'library_setup',
	);

	/**
	 * Return the attached-item file command list.
	 *
	 * @return list<string>
	 */
	public static function file_commands(): array {
		return self::FILE_COMMANDS;
	}

	/**
	 * Return every upload action resolved through the file-command boundary.
	 *
	 * @return list<string>
	 */
	public static function file_actions(): array {
		return self::FILE_ACTIONS;
	}

	/**
	 * Return the preview-wrapper target allowlist.
	 *
	 * @return list<string>
	 */
	public static function preview_targets(): array {
		return self::PREVIEW_TARGETS;
	}

	/**
	 * Return the translation-review actions that need no preview.
	 *
	 * @return list<string>
	 */
	public static function translation_review_reads(): array {
		return self::TRANSLATION_REVIEW_READS;
	}

	/** @return list<string> */
	public static function toc_reads(): array {
		return self::TOC_READS;
	}

	/**
	 * Return every scope recognized by this manifest.
	 *
	 * @return list<string>
	 */
	public static function scopes(): array {
		return array(
			self::SCOPE_READ,
			self::SCOPE_PERSONAL_WRITE,
			self::SCOPE_CONTENT_WRITE,
			self::SCOPE_SHARING,
			self::SCOPE_IMPORT,
		);
	}

	/**
	 * Return the least-privilege initial authorization request.
	 *
	 * @return list<string>
	 */
	public static function initial_scopes(): array {
		return array( self::SCOPE_READ );
	}

	/**
	 * Return the exact currently advertised tool names in their stable order.
	 *
	 * @return list<string>
	 */
	public static function tool_names(): array {
		return array(
			'library_create',
			'library_delete',
			'library_ensure',
			'library_get',
			'library_shortcode',
			'library_sources',
			'library_source_review',
			'library_source_checks',
			'library_share_links',
			'library_invitations',
			'library_setup',
			'library_toc',
			'library_translation_runs',
			'library_translation_review',
			'library_list',
			'library_preview',
			'library_private_pdf_import',
			'library_search',
			'library_update',
			'library_upload',
		);
	}

	/**
	 * Return finite per-selector and fixed MCP operation definitions.
	 *
	 * Selector-bearing definitions use the native tool name and its normalized
	 * resource/action value. Fixed RPC, resource, and prompt definitions use
	 * `rpc`, `resource`, or `prompt` in the `tool` field respectively.
	 *
	 * @return array<string,array{tool:string,selector:string,base_scopes:list<string>,conditional_scopes:list<string>}>
	 */
	public static function definitions(): array {
		$definitions = array();
		$selectors   = self::selector_census();

		foreach ( $selectors as $tool => $tool_selectors ) {
			foreach ( $tool_selectors as $selector ) {
				$operation                 = $tool . '.' . $selector;
				$definitions[ $operation ] = array(
					'tool'               => $tool,
					'selector'           => $selector,
					'base_scopes'        => self::base_scopes( $tool, $selector ),
					'conditional_scopes' => self::conditional_scopes( $tool, $selector ),
				);
			}
		}

		$definitions['library_shortcode'] = array(
			'tool'               => 'library_shortcode',
			'selector'           => '',
			'base_scopes'        => array( self::SCOPE_READ ),
			'conditional_scopes' => array(),
		);

		foreach ( self::rpc_census() as $operation => $selector ) {
			$definitions[ $operation ] = self::fixed_definition( 'rpc', $selector );
		}

		foreach ( self::resource_census() as $operation => $uri ) {
			$definitions[ $operation ] = self::fixed_definition( 'resource', $uri );
		}

		foreach ( self::prompt_census() as $operation => $name ) {
			$definitions[ $operation ] = self::fixed_definition( 'prompt', $name );
		}

		return $definitions;
	}

	/**
	 * Normalize one advertised tool call before scope admission or execution.
	 *
	 * `library_preview` is an alias for its single native mutation target; callers
	 * must authenticate their own signed derived capability before using a
	 * delegated reference with this manifest. This normalization is not caller
	 * authentication or an authorization grant.
	 *
	 * @param string              $tool      Advertised MCP tool name.
	 * @param array<string,mixed> $arguments Tool arguments.
	 * @return array{tool:string,arguments:array<string,mixed>,name:string,scopes:list<string>,preview:bool,sharing:bool,provider_upload:bool}
	 * @throws InvalidArgumentException When the tool or its operation selector is unsupported.
	 */
	public static function normalize( string $tool, array $arguments ): array {
		if ( 'library_preview' === $tool ) {
			return self::normalize_preview( $arguments );
		}

		if ( ! in_array( $tool, self::tool_names(), true ) ) {
			throw new InvalidArgumentException( 'Unknown MCP tool.' );
		}

		if ( 'library_shortcode' === $tool ) {
			return self::normalized_operation( $tool, $arguments, 'library_shortcode', false );
		}

		$selector_key = self::selector_key( $tool );
		if ( null === $selector_key || ! isset( $arguments[ $selector_key ] ) || ! is_string( $arguments[ $selector_key ] ) ) {
			if ( 'action' === $selector_key ) {
				throw new InvalidArgumentException( 'This tool needs `action`, a text. Its schema has the values.' );
			}
			throw new InvalidArgumentException( 'This tool needs `resource`, a text. Its schema has the values.' );
		}

		$selector = $arguments[ $selector_key ];
		if ( self::selector_is_sanitized( $tool ) ) {
			$selector = sanitize_key( $selector );
		}

		$operation   = $tool . '.' . $selector;
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $operation ] ) ) {
			throw new InvalidArgumentException( 'Unknown MCP tool selector.' );
		}

		$normalized_arguments                  = $arguments;
		$normalized_arguments[ $selector_key ] = $selector;

		$preview = false;
		if ( in_array( $tool, self::mutation_tools(), true ) && true === ( $normalized_arguments['dry_run'] ?? false ) ) {
			if ( 'library_toc' === $tool && in_array( $selector, self::TOC_READS, true ) ) {
				throw new InvalidArgumentException( 'A TOC read cannot be previewed.' );
			}
			if ( 'library_translation_runs' === $tool && ! in_array( $operation, array( 'library_translation_runs.start', 'library_translation_runs.delete' ), true ) ) {
				throw new InvalidArgumentException( 'Only a translation-run start or delete can be previewed.' );
			}
			if ( 'library_translation_review' === $tool && in_array( $selector, self::TRANSLATION_REVIEW_READS, true ) ) {
				throw new InvalidArgumentException( 'A review read cannot be previewed.' );
			}
			if ( self::is_source_read( $tool, $selector ) ) {
				throw new InvalidArgumentException( 'A source read cannot be previewed.' );
			}
			$preview = true;
		}

		return self::normalized_operation( $tool, $normalized_arguments, $operation, $preview );
	}

	/**
	 * Resolve the already-normalized operation's complete delegated scope set.
	 *
	 * This method deliberately never normalizes selectors or argument values.
	 *
	 * @param string              $operation            Canonical operation name.
	 * @param array<string,mixed> $normalized_arguments Normalized tool arguments.
	 * @return list<string>
	 * @throws InvalidArgumentException When the operation is unknown or audience data exceeds its bounds.
	 */
	public static function required_scopes( string $operation, array $normalized_arguments ): array {
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $operation ] ) ) {
			throw new InvalidArgumentException( 'Unknown MCP operation.' );
		}

		$scopes = $definitions[ $operation ]['base_scopes'];
		if ( in_array( self::SCOPE_SHARING, $definitions[ $operation ]['conditional_scopes'], true ) && self::contains_audience_keys( $normalized_arguments ) ) {
			$scopes[] = self::SCOPE_SHARING;
		}

		$scopes = array_values( array_unique( $scopes ) );
		sort( $scopes, SORT_STRING );

		return $scopes;
	}

	/**
	 * Normalize a preview wrapper to its one permitted native mutation target.
	 *
	 * @param array<string,mixed> $arguments Preview arguments.
	 * @return array{tool:string,arguments:array<string,mixed>,name:string,scopes:list<string>,preview:bool,sharing:bool,provider_upload:bool}
	 * @throws InvalidArgumentException When the preview target is malformed or unsupported.
	 */
	private static function normalize_preview( array $arguments ): array {
		$target_tool = $arguments['tool'] ?? null;
		$target_args = $arguments['arguments'] ?? null;

		if ( ! is_string( $target_tool ) || ! in_array( $target_tool, self::PREVIEW_TARGETS, true ) || ! is_array( $target_args ) ) {
			throw new InvalidArgumentException( 'MCP preview target is malformed or unsupported.' );
		}

		$normalized = self::normalize( $target_tool, $target_args );
		if ( 'library_toc' === $normalized['tool'] && in_array( $normalized['arguments']['action'] ?? '', self::TOC_READS, true ) ) {
			throw new InvalidArgumentException( 'A TOC read cannot be previewed.' );
		}
		if ( 'library_translation_review' === $normalized['tool'] && in_array( $normalized['arguments']['action'] ?? '', self::TRANSLATION_REVIEW_READS, true ) ) {
			throw new InvalidArgumentException( 'A translation review read cannot be previewed.' );
		}
		if ( self::is_source_read( $normalized['tool'], $normalized['arguments']['action'] ?? '' ) ) {
			throw new InvalidArgumentException( 'A source read cannot be previewed.' );
		}

		$normalized['preview'] = true;

		return $normalized;
	}

	/**
	 * Build one normalized operation result and derive only manifest metadata.
	 *
	 * @param string              $tool      Native tool name.
	 * @param array<string,mixed> $arguments Normalized arguments.
	 * @param string              $operation Canonical operation name.
	 * @param bool                $preview   Whether the call resolves as preview.
	 * @return array{tool:string,arguments:array<string,mixed>,name:string,scopes:list<string>,preview:bool,sharing:bool,provider_upload:bool}
	 */
	private static function normalized_operation( string $tool, array $arguments, string $operation, bool $preview ): array {
		return array(
			'tool'            => $tool,
			'arguments'       => $arguments,
			'name'            => $operation,
			'scopes'          => self::required_scopes( $operation, $arguments ),
			'preview'         => $preview,
			'sharing'         => self::is_explicit_sharing_operation( $operation ),
			'provider_upload' => self::is_provider_upload_operation( $operation ),
		);
	}

	/**
	 * Return exact selector census for current MCP tool families.
	 *
	 * @return array<string,list<string>>
	 */
	private static function selector_census(): array {
		return array(
			'library_get'                => array( 'doctor', 'highlights', 'item', 'item_edit', 'item_by_slug', 'item_sharing', 'item_localizations', 'media_variants', 'bibliography', 'document_resource', 'author', 'collection', 'collection_by_slug', 'collection_sharing', 'reader_version', 'reader_link', 'user_settings', 'quick_filters', 'item_file_trash', 'capabilities' ),
			'library_list'               => array( 'items', 'shared_items', 'content_languages', 'authors', 'collections', 'shared_collections', 'taxonomies', 'terms', 'comments', 'reading_progress', 'annotations', 'digest', 'user_bookmarks', 'editions' ),
			'library_search'             => array( 'items', 'authors', 'users', 'books', 'articles', 'contents_entries' ),
			'library_create'             => array( 'item', 'localization', 'author', 'collection', 'term', 'comment', 'annotation', 'book_import', 'item_share', 'collection_share', 'periodical_issue' ),
			'library_update'             => array( 'item_highlight', 'highlight_settings', 'item_patch', 'item_relations', 'item_activity', 'bibliography', 'item', 'localization', 'localization_transition', 'localization_unpublish', 'media_variant', 'item_order', 'quick_filters', 'author', 'author_merge', 'collection', 'collection_membership', 'term', 'terms_bulk', 'comment', 'reading_progress', 'annotation', 'user_settings', 'bookmark', 'moderation_approve', 'moderation_reject', 'comment_approve', 'items_bulk' ),
			'library_delete'             => array( 'item', 'author', 'collection', 'term', 'comment', 'annotation', 'item_share', 'collection_share' ),
			'library_ensure'             => array( 'network_author' ),
			'library_upload'             => array( 'file_upload_url', 'gdrive_upload_url', 'youtube_upload_url', 'process_gdrive_file', 'generate_previews', 'cleanup_previews', 'generate_item_pdf_cover', 'cancel_staged_file', 'rename_item_file', 'replace_item_pdf', 'rollback_item_pdf', 'attach_staged_epub', 'trash_item_file', 'restore_item_file', 'purge_item_file', 'replace_item_epub', 'rollback_item_epub', 'withdraw_item_file', 'reinstate_item_file', 'attach_edition', 'publish_edition' ),
			'library_toc'                => array( 'read', 'replace_draft', 'publish', 'contributions', 'describe' ),
			'library_translation_runs'   => array( 'start', 'overview', 'list', 'status', 'claim', 'get_batch', 'renew', 'release', 'submit', 'cancel', 'delete' ),
			'library_translation_review' => array( 'summary', 'items', 'item', 'save', 'publish', 'check', 'withdraw', 'discard', 'history', 'version', 'confirm', 'accept', 'return', 'restore', 'suggestions', 'decide_suggestion' ),
			'library_sources'            => array( 'overview', 'setup', 'connect', 'connection', 'disconnect', 'folders', 'add', 'reconnect', 'scan', 'pause', 'resume', 'cancel', 'schedule', 'lookups', 'confirm_absent', 'copying', 'copy', 'stop_copying', 'removal', 'remove' ),
			'library_source_review'      => array( 'list', 'correct', 'merge', 'split', 'skip', 'ignore', 'restore', 'add', 'take_back', 'publish', 'attach' ),
			'library_source_checks'      => array( 'start', 'claim', 'submit', 'release', 'status', 'runs', 'undo', 'picture' ),
			'library_share_links'        => array( 'list', 'create', 'end', 'end_earlier' ),
			'library_invitations'        => array( 'list', 'create', 'end' ),
			'library_setup'              => array( 'status', 'run' ),
			'library_private_pdf_import' => array( 'preflight', 'stage', 'process', 'finalize', 'status' ),
		);
	}

	/**
	 * Return finite fixed RPC operation keys and selectors.
	 *
	 * @return array<string,string>
	 */
	private static function rpc_census(): array {
		return array(
			'rpc.initialize'               => 'initialize',
			'rpc.server.discover'          => 'server/discover',
			'rpc.ping'                     => 'ping',
			'rpc.notification'             => 'notification',
			'rpc.tools.list'               => 'tools/list',
			'rpc.resources.list'           => 'resources/list',
			'rpc.resources.templates.list' => 'resources/templates/list',
			'rpc.prompts.list'             => 'prompts/list',
		);
	}

	/**
	 * Return finite fixed resource operation keys and their exact URIs.
	 *
	 * @return array<string,string>
	 */
	private static function resource_census(): array {
		return array(
			'resource.api-reference'                => 'free-library://api/reference',
			'resource.catalogue-status'             => 'free-library://catalogue/status',
			'resource.catalogue-taxonomies'         => 'free-library://catalogue/taxonomies',
			'resource.mcp-help'                     => 'free-library://mcp/help',
			'resource.mcp-setup'                    => 'free-library://mcp/setup',
			'resource.mcp-files'                    => 'free-library://mcp/files',
			'resource.mcp-catalogue'                => 'free-library://mcp/catalogue',
			'resource.mcp-translations'             => 'free-library://mcp/translations',
			'resource.catalogue-structure-guidance' => 'free-library://catalogue/structure-guidance',
			'resource.translation-guidance'         => 'free-library://translation/guidance',
		);
	}

	/**
	 * Return finite fixed prompt operation keys and names.
	 *
	 * @return array<string,string>
	 */
	private static function prompt_census(): array {
		return array(
			'prompt.catalogue_audit'    => 'catalogue_audit',
			'prompt.import_book'        => 'import_book',
			'prompt.metadata_cleanup'   => 'metadata_cleanup',
			'prompt.translate_item'     => 'translate_item',
			'prompt.review_translation' => 'review_translation',
		);
	}

	/**
	 * Build one fixed read operation descriptor.
	 *
	 * @param string $tool     Fixed operation kind.
	 * @param string $selector Fixed RPC method, resource URI, or prompt name.
	 * @return array{tool:string,selector:string,base_scopes:list<string>,conditional_scopes:list<string>}
	 */
	private static function fixed_definition( string $tool, string $selector ): array {
		return array(
			'tool'               => $tool,
			'selector'           => $selector,
			'base_scopes'        => array( self::SCOPE_READ ),
			'conditional_scopes' => array(),
		);
	}

	/**
	 * Return base delegated scopes for one native tool selector.
	 *
	 * @param string $tool     Native tool name.
	 * @param string $selector Native selector.
	 * @return list<string>
	 */
	private static function base_scopes( string $tool, string $selector ): array {
		$scopes = array( self::SCOPE_READ );

		if ( 'library_get' === $tool && in_array( $selector, array( 'item_sharing', 'collection_sharing' ), true ) ) {
			$scopes[] = self::SCOPE_SHARING;
		}

		if ( 'library_create' === $tool ) {
			if ( in_array( $selector, array( 'comment', 'annotation' ), true ) ) {
				$scopes[] = self::SCOPE_PERSONAL_WRITE;
			} else {
				$scopes[] = self::SCOPE_CONTENT_WRITE;
			}
			if ( 'book_import' === $selector ) {
				$scopes[] = self::SCOPE_IMPORT;
			}
			if ( in_array( $selector, array( 'item_share', 'collection_share' ), true ) ) {
				$scopes[] = self::SCOPE_SHARING;
			}
		}

		if ( 'library_update' === $tool ) {
			if ( in_array( $selector, array( 'comment', 'reading_progress', 'annotation', 'user_settings', 'bookmark' ), true ) ) {
				$scopes[] = self::SCOPE_PERSONAL_WRITE;
			} else {
				$scopes[] = self::SCOPE_CONTENT_WRITE;
			}
		}

		if ( 'library_delete' === $tool ) {
			if ( in_array( $selector, array( 'comment', 'annotation' ), true ) ) {
				$scopes[] = self::SCOPE_PERSONAL_WRITE;
			} else {
				$scopes[] = self::SCOPE_CONTENT_WRITE;
			}
			if ( in_array( $selector, array( 'item_share', 'collection_share' ), true ) ) {
				$scopes[] = self::SCOPE_SHARING;
			}
		}

		if ( 'library_ensure' === $tool || 'library_upload' === $tool || 'library_toc' === $tool ) {
			if ( ! ( 'library_toc' === $tool && in_array( $selector, self::TOC_READS, true ) ) ) {
				$scopes[] = self::SCOPE_CONTENT_WRITE;
			}
		}

		if ( 'library_translation_runs' === $tool && ! in_array( $selector, array( 'status', 'overview', 'list' ), true ) ) {
			$scopes[] = self::SCOPE_CONTENT_WRITE;
		}

		if ( 'library_translation_review' === $tool && ! in_array( $selector, self::TRANSLATION_REVIEW_READS, true ) ) {
			$scopes[] = self::SCOPE_CONTENT_WRITE;
		}

		if ( 'library_share_links' === $tool || 'library_invitations' === $tool ) {
			// Lending and inviting need the sharing grant, to read as much as to change.
			$scopes[] = self::SCOPE_SHARING;
		} elseif ( isset( self::SOURCE_READS[ $tool ] ) && ! self::is_source_read( $tool, $selector ) ) {
			$scopes[] = self::SCOPE_CONTENT_WRITE;
		}

		// A setup decides who can see the library, so it needs the sharing grant as well.
		if ( 'library_setup' === $tool && ! self::is_source_read( $tool, $selector ) ) {
			$scopes[] = self::SCOPE_SHARING;
		}

		if ( 'library_upload' === $tool && in_array( $selector, array( 'file_upload_url', 'gdrive_upload_url', 'youtube_upload_url', 'process_gdrive_file' ), true ) ) {
			$scopes[] = self::SCOPE_IMPORT;
		}

		if ( 'library_private_pdf_import' === $tool ) {
			$scopes[] = self::SCOPE_CONTENT_WRITE;
			$scopes[] = self::SCOPE_IMPORT;
		}

		return self::unique_scopes( $scopes );
	}

	/**
	 * Whether a call of a source tool changes nothing.
	 *
	 * @param string $tool     Native tool name.
	 * @param mixed  $selector Its action.
	 * @return bool
	 */
	private static function is_source_read( string $tool, $selector ): bool {
		return in_array( $selector, self::SOURCE_READS[ $tool ] ?? array(), true );
	}

	/**
	 * Return scopes that may be conditionally added for this operation.
	 *
	 * @param string $tool     Native tool name.
	 * @param string $selector Native selector.
	 * @return list<string>
	 */
	private static function conditional_scopes( string $tool, string $selector ): array {
		if (
			( 'library_create' === $tool && in_array( $selector, array( 'item', 'collection' ), true ) )
			|| ( 'library_update' === $tool && in_array( $selector, array( 'item', 'item_patch', 'collection' ), true ) )
		) {
			return array( self::SCOPE_SHARING );
		}

		return array();
	}

	/**
	 * Return the argument field that selects one operation family.
	 *
	 * @param string $tool Tool name.
	 * @return string|null Selector key or null for an unsupported family.
	 */
	private static function selector_key( string $tool ): ?string {
		if ( in_array( $tool, array( 'library_toc', 'library_translation_runs', 'library_translation_review', 'library_sources', 'library_source_review', 'library_source_checks', 'library_share_links', 'library_invitations', 'library_setup', 'library_private_pdf_import', 'library_upload' ), true ) ) {
			return 'action';
		}

		if ( in_array( $tool, array( 'library_get', 'library_list', 'library_search', 'library_create', 'library_update', 'library_delete', 'library_ensure' ), true ) ) {
			return 'resource';
		}

		return null;
	}

	/**
	 * Whether this operation's selector must pass through WordPress sanitize_key.
	 *
	 * @param string $tool Tool name.
	 * @return bool
	 */
	private static function selector_is_sanitized( string $tool ): bool {
		return 'library_upload' === $tool || in_array( $tool, array( 'library_get', 'library_list', 'library_search', 'library_create', 'library_update', 'library_delete', 'library_ensure' ), true );
	}

	/**
	 * Return exact native mutation tools that accept dry_run preview semantics.
	 *
	 * @return list<string>
	 */
	public static function mutation_tools(): array {
		return self::MUTATION_TOOLS;
	}

	/**
	 * Whether an operation is an explicit durable sharing operation.
	 *
	 * @param string $operation Canonical operation name.
	 * @return bool
	 */
	private static function is_explicit_sharing_operation( string $operation ): bool {
		return in_array(
			$operation,
			array(
				'library_get.item_sharing',
				'library_get.collection_sharing',
				'library_create.item_share',
				'library_create.collection_share',
				'library_delete.item_share',
				'library_delete.collection_share',
			),
			true
		);
	}

	/**
	 * Whether the operation returns an independently usable provider upload URL.
	 *
	 * @param string $operation Canonical operation name.
	 * @return bool
	 */
	private static function is_provider_upload_operation( string $operation ): bool {
		return in_array(
			$operation,
			array(
				'library_upload.gdrive_upload_url',
				'library_upload.youtube_upload_url',
				'library_private_pdf_import.stage',
			),
			true
		);
	}

	/**
	 * Whether array data or query parameters contain an audience field.
	 *
	 * @param array<string,mixed> $arguments Normalized tool arguments.
	 * @return bool
	 * @throws InvalidArgumentException When the traversal depth or entry bound is exceeded.
	 */
	private static function contains_audience_keys( array $arguments ): bool {
		$entries = 0;
		$found   = false;
		foreach ( array( 'data', 'params' ) as $source ) {
			$candidate = $arguments[ $source ] ?? null;
			if ( is_array( $candidate ) ) {
				self::scan_audience_data( $candidate, 1, $entries, $found );
			}
		}

		return $found;
	}

	/**
	 * Scan only array keys while enforcing finite depth and entry bounds.
	 *
	 * @param array<mixed> $data    Candidate data.
	 * @param int          $depth   Current array nesting depth.
	 * @param int          $entries Entries visited by reference.
	 * @param bool         $found   Audience-key result by reference.
	 * @return void
	 * @throws InvalidArgumentException When the traversal depth or entry bound is exceeded.
	 */
	private static function scan_audience_data( array $data, int $depth, int &$entries, bool &$found ): void {
		if ( $depth > self::MAX_AUDIENCE_DEPTH ) {
			throw new InvalidArgumentException( 'MCP audience data exceeds the maximum depth.' );
		}

		$audience_keys = array( 'visibility', 'access_level', 'bp_group_id', 'bp_group_ids' );
		foreach ( $data as $key => $value ) {
			++$entries;
			if ( $entries > self::MAX_AUDIENCE_ENTRIES ) {
				throw new InvalidArgumentException( 'MCP audience data exceeds the maximum entry count.' );
			}

			if ( is_string( $key ) && in_array( $key, $audience_keys, true ) ) {
				$found = true;
			}

			if ( is_array( $value ) ) {
				self::scan_audience_data( $value, $depth + 1, $entries, $found );
			}
		}
	}

	/**
	 * Return a deterministic duplicate-free scope list.
	 *
	 * @param array $scopes Scope values.
	 * @phpstan-param list<string> $scopes
	 * @return list<string>
	 */
	private static function unique_scopes( array $scopes ): array {
		$scopes = array_values( array_unique( $scopes ) );
		sort( $scopes, SORT_STRING );

		return $scopes;
	}
}
