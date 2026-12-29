<?php
/**
 * Authorized, exact-version navigation with explicit bounded preparation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

/**
 * Content policy is always evaluated here, including when dependencies are injected.
 *
 * @phpstan-type NavigationTarget array{type:'pdf',page:int,page_label?:string}|array{type:'epub',href:string}
 * @phpstan-type NavigationEntry array{id:string,label:string,target:NavigationTarget|null,children:list<array<string,mixed>>,contributors:list<array<string,mixed>>,kind?:'part'}
 * @phpstan-type NavigationEntries list<NavigationEntry>
 * @phpstan-type NavigationSourceKind ''|'manual'|'pdf_agent'|'pdf_outline'|'epub3_nav'|'epub2_ncx'
 * @phpstan-type NavigationEnvelope array{version_id:int,item_id:int,format:''|'pdf'|'epub',source_fingerprint:string,toc_revision:string,source_kind:NavigationSourceKind,entries:NavigationEntries,availability:'ready'|'empty'|'needs_preparation'|'unavailable',reader_path:string,reason?:string}
 * @phpstan-type ResolvedNavigationSelection array{version_id:int,toc_entry_id:string,toc_revision:string,source_fingerprint:string,label:string,target:NavigationTarget,source_kind:NavigationSourceKind,reader_path:string}
 * @phpstan-type ApprovedNavigationPath array{reader_path:string,label:string,review_required:bool}
 * @phpstan-type CachedNavigationPayload array{entries:NavigationEntries,source_kind:''|'pdf_outline'|'epub3_nav'|'epub2_ncx'}
 */
final class Free_Library_Version_Navigation_Service {
	/**
	 * Maximum admitted materialized source size for detached navigation extraction.
	 *
	 * @var int
	 */
	const MAX_BYTES = 104857600;

	/**
	 * Internal TOC authority and persistence reader, constructed by this service.
	 *
	 * @var Free_Library_Version_TOC_Service
	 */
	private $toc;
	/**
	 * Optional raw materializer injection; no adapter shape is validated here.
	 *
	 * @var mixed
	 */
	private $materializer;
	/**
	 * Bounded PDF-outline extractor constructed with the raw optional runner input.
	 *
	 * @var Free_Library_PDF_Outline_Extractor
	 */
	private $pdf_extractor;
	/**
	 * Optional raw cache injection; no adapter shape is validated here.
	 *
	 * @var mixed
	 */
	private $cache;

	/**
	 * Explicit working contexts established by successful working authorization
	 * during this service instance's request. The version ID maps to its course ID.
	 *
	 * @var array<int,int>
	 */
	private $working_context = array();

	/**
	 * Construct internal TOC and PDF extraction services and retain raw injections.
	 *
	 * Null materializer selects the production item-file service when preparation
	 * runs. The runner is passed through to the PDF extractor, which owns callback
	 * validation and native-runner selection. A truthy cache value is used through
	 * get()/set() calls; this constructor does not validate either adapter.
	 *
	 * @param mixed $materializer Optional raw materializer input.
	 * @param mixed $runner Optional raw PDF process-runner input.
	 * @param mixed $cache Optional raw get/set cache input.
	 */
	public function __construct( $materializer = null, $runner = null, $cache = null ) {
		$this->toc           = new Free_Library_Version_TOC_Service();
		$this->materializer  = $materializer;
		$this->pdf_extractor = new Free_Library_PDF_Outline_Extractor( $runner );
		$this->cache         = $cache;
	}

	/**
	 * Independently authorize the exact ready version row; no caller-supplied grants.
	 *
	 * An attached item must pass current content policy and projection checks. An
	 * owned LMS projection additionally requires the current published gateway
	 * decision or the explicit matching working-authority path. An item-less staged
	 * version uses working authorization. A working authorization records the
	 * request-local course context used for its reader path.
	 *
	 * @param int      $version_id Exact canonical version identity.
	 * @param int      $course_id Explicit working course context; zero means none.
	 * @param int|null $principal_id Explicit principal; null preserves current-user policy.
	 * @return object|WP_Error Raw wpdb version row with dynamic column properties, or an authorization/lookup error.
	 */
	public function authorize_version( int $version_id, int $course_id = 0, ?int $principal_id = null ) {
		$actor = null === $principal_id ? get_current_user_id() : max( 0, $principal_id );
		unset( $this->working_context[ $version_id ] );
		$version = $this->toc->get_version_record( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( Free_Library_Derived_Editions::WAITING === ( $version->readiness_status ?? '' ) ) {
			// There only for those who may edit the item (ADR-0209), whoever else asks
			// is told that there is no such version.
			$item = $this->toc->get_item_record( (int) $version->item_id );
			if ( ! $item || is_wp_error( $item ) || ! class_exists( 'Free_Library_Policy_Service' ) || ! Free_Library_Policy_Service::allows_version_state( $version, $item, $actor ) ) {
				return $this->not_found();
			}
		} elseif ( 'ready' !== ( $version->readiness_status ?? '' ) ) {
			return $this->error( 'navigation_version_unready', 409 );
		}
		if ( (int) $version->item_id > 0 ) {
			$item = $this->toc->get_item_record( (int) $version->item_id );
			if ( ! $item || is_wp_error( $item ) || ! class_exists( 'Free_Library_Policy_Service' ) ) {
				return $this->error( 'navigation_forbidden', 403 );
			}
			$content_policy  = null === $principal_id
				? Free_Library_Policy_Service::decide_item_content_read( $item )
				: Free_Library_Policy_Service::decide_item_content_read( $item, '', $actor );
			$content_allowed = ! empty( $content_policy['allowed'] );
			if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
				return $this->error( 'navigation_authority_unavailable', 503 );
			}
			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			// What belongs to a course is for the course to answer.
			if ( ! $content_allowed && 'owned' !== $projection['kind'] && Free_Library_Policy_Service::conceals_item( $item, $actor ) ) {
				return $this->not_found();
			}
			if ( 'ambiguous' === $projection['kind'] ) {
				return $this->error( 'navigation_forbidden', 403 );
			}
			if ( 'owned' === $projection['kind'] ) {
				$owner_course_id = (int) $projection['course_id'];
				$status          = (string) ( $item->status ?? '' );
				if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
					return $this->error( 'navigation_forbidden', 403 );
				}
				$published = null;
				if ( 'publish' === $status && class_exists( 'Free_Library_LMS_Adapter' ) ) {
					try {
						$published = Free_Library_LMS_Adapter::authorize_published_media_read( $owner_course_id, $version_id, $actor );
					} catch ( Throwable $error ) {
						$published = null;
					}
				}
				if ( ! $content_allowed || ! $this->lms_authority_allows( $published, $owner_course_id, $version_id ) ) {
					if ( $course_id < 1 || $owner_course_id !== $course_id || $actor < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
						return $this->error( 'navigation_forbidden', 403 );
					}
					return $this->authorize_working_version( $version_id, $course_id, $principal_id );
				}
			} elseif ( ! $content_allowed || ( 'publish' !== (string) ( $item->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $item, $actor ) ) ) {
				return $this->error( 'navigation_forbidden', 403 );
			}
		} else {
			return $this->authorize_working_version( $version_id, $course_id, $principal_id );
		}
		return $version;
	}

	/**
	 * Prove explicit current working-media authority independently of published
	 * membership, while retaining Library content policy and exact-version checks.
	 * Exact working allow returns an object marked with `working`; the separately
	 * authorized preview path returns one marked with `preview`.
	 *
	 * @param int      $version_id Exact canonical version identity.
	 * @param int      $course_id Explicit owning course context.
	 * @param int|null $principal_id Explicit principal; null preserves current-user policy.
	 * @return object|WP_Error Raw wpdb version row with dynamic column properties and an internal authority marker, or an authorization/lookup error.
	 */
	public function authorize_working_version( int $version_id, int $course_id, ?int $principal_id = null ) {
		$actor = null === $principal_id ? get_current_user_id() : max( 0, $principal_id );
		unset( $this->working_context[ $version_id ] );
		$version = $this->toc->get_version_record( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		// Course authority never reaches an edition that waits to be published.
		if ( Free_Library_Derived_Editions::WAITING === ( $version->readiness_status ?? '' ) ) {
			return $this->not_found();
		}
		if ( 'ready' !== ( $version->readiness_status ?? '' ) ) {
			return $this->error( 'navigation_version_unready', 409 );
		}
		if ( $actor < 1 ) {
			return $this->error( 'navigation_authentication_required', 401 );
		}
		if ( $course_id < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return $this->error( 'navigation_working_authority_unavailable', 403 );
		}
		$copy_claim   = null;
		$derived_copy = false;
		if ( (int) $version->item_id > 0 ) {
			$item = $this->toc->get_item_record( (int) $version->item_id );
			if ( ! $item || is_wp_error( $item ) || ! class_exists( 'Free_Library_Policy_Service' ) || ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
				return $this->error( 'navigation_forbidden', 403 );
			}
			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			if ( 'owned' !== $projection['kind'] || $course_id !== $projection['course_id'] || ! in_array( (string) ( $item->status ?? '' ), array( 'publish', 'draft' ), true ) ) {
				return $this->error( 'navigation_forbidden', 403 );
			}
			$derived_copy = $this->authorize_private_copy_projection( $version, $item, $projection, $course_id, $actor, $principal_id );
			if ( is_wp_error( $derived_copy ) ) {
				return $derived_copy;
			}
			if ( ! $derived_copy && 'attachment' === $projection['entity_type'] && 'main' === ( $version->version_role ?? null ) ) {
				$derived_copy = $this->authorize_uploaded_attachment_projection( $version, $item, $projection, $course_id, $actor, $principal_id );
				if ( is_wp_error( $derived_copy ) ) {
					return $derived_copy;
				}
			}
			if ( ! $derived_copy ) {
				$content_policy = null === $principal_id
					? Free_Library_Policy_Service::decide_item_content_read( $item )
					: Free_Library_Policy_Service::decide_item_content_read( $item, '', $actor );
				if ( empty( $content_policy['allowed'] ) ) {
					return $this->error( 'navigation_forbidden', 403 );
				}
			}
		} else {
			$metadata       = json_decode( (string) ( $version->source_metadata ?? '' ), true );
			$has_copy_claim = is_array( $metadata ) && array_key_exists( 'lms_resource_copy_claim', $metadata );
			$copy_claim     = $has_copy_claim && class_exists( 'Free_Library_Course_Resource_Copy_Service' )
				? Free_Library_Course_Resource_Copy_Service::working_claim( $version, $course_id ) : null;
			if ( $has_copy_claim ? null === $copy_claim : ( ! is_array( $metadata ) || ( $metadata['lms_upload_claim']['course_id'] ?? null ) !== $course_id ) ) {
				return $this->error( 'navigation_working_authority_unavailable', 403 );
			}
		}
		if ( $derived_copy ) {
			$working = 'working';
		} elseif ( null !== $copy_claim ) {
			try {
				$authority = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( $course_id, $copy_claim['resource_id'], $version_id, $actor );
			} catch ( Throwable $error ) {
				return $this->error( 'navigation_working_authority_unavailable', 503 );
			}
			if ( ! $this->lms_authority_allows( $authority, $course_id, $version_id ) || ( $authority['resource_id'] ?? null ) !== $copy_claim['resource_id'] ) {
				return $this->error( 'navigation_forbidden', 403 );
			}
			$working = 'working';
		} else {
			$working = $this->working_authority( $course_id, $version_id, $actor );
		}
		if ( is_wp_error( $working ) ) {
			return $working;
		}
		if ( ! $working ) {
			return $this->error( 'navigation_forbidden', 403 );
		}
		$this->working_context[ $version_id ] = $course_id;
		$version                              = clone $version;
		$version->_lms_reader_authority       = $working;
		return $version;
	}

	/**
	 * Prove one owned attachment delivery through its immediate private-copy stage.
	 *
	 * @param object              $version Raw ready delivery row with dynamic columns.
	 * @param object              $item Raw attached item row with dynamic columns.
	 * @param array<string,mixed> $projection Classifier result inspected for owned attachment fields.
	 * @param int                 $course_id Explicit current course ID.
	 * @param int                 $actor Explicit current principal ID.
	 * @param int|null            $principal_id Preserve implicit native policy when omitted.
	 * @return bool|WP_Error False when no private-copy claim is present, true for a proved derived copy, or an authorization/availability error.
	 */
	private function authorize_private_copy_projection( object $version, object $item, array $projection, int $course_id, int $actor, ?int $principal_id ) {
		$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		if ( ! is_array( $metadata ) || ! array_key_exists( 'lms_resource_copy_claim', $metadata ) ) {
			return false;
		}
		$failure         = $this->error( 'navigation_forbidden', 403 );
		$ambient_user_id = get_current_user_id();
		$connection      = $GLOBALS['wpdb'] ?? null;
		try {
			if ( $actor < 1 || $course_id < 1 || ! is_object( $connection ) || 'owned' !== $projection['kind'] || $course_id !== $projection['course_id'] || 'attachment' !== $projection['entity_type'] || 'main' !== ( $version->version_role ?? null ) || '' === $this->format( $version ) ) {
				return $failure;
			}
			$extra       = json_decode( (string) ( $item->extra_data ?? '' ), true );
			$resource_id = is_array( $extra ) ? ( $extra['lms_entity_id'] ?? null ) : null;
			if ( ! is_int( $resource_id ) || $resource_id < 1 ) {
				return $failure;
			}
			$candidate_id = $version->id ?? null;
			if ( ! is_int( $candidate_id ) && ( ! is_string( $candidate_id ) || ! preg_match( '/^[1-9][0-9]*$/D', $candidate_id ) || (string) (int) $candidate_id !== $candidate_id ) ) {
				return $failure;
			}
			if ( (int) $candidate_id < 1 ) {
				return $failure;
			}
			$source_id = $version->source_version_id ?? null;
			if ( ! is_int( $source_id ) && ( ! is_string( $source_id ) || ! preg_match( '/^[1-9][0-9]*$/D', $source_id ) || (string) (int) $source_id !== $source_id ) ) {
				return $failure;
			}
			$source_id = (int) $source_id;
			if ( $source_id < 1 || $source_id === (int) $version->id ) {
				return $failure;
			}
			if ( ! class_exists( 'Free_Library_Course_Resource_Copy_Service' ) ) {
				return $this->error( 'navigation_working_authority_unavailable', 503 );
			}
			$claim_method = new ReflectionMethod( 'Free_Library_Course_Resource_Copy_Service', 'working_claim' );
			if ( ! $claim_method->isPublic() || ! $claim_method->isStatic() || 2 !== $claim_method->getNumberOfParameters() ) {
				return $this->error( 'navigation_working_authority_unavailable', 503 );
			}
			$source = $this->toc->get_version_record( $source_id );
			if ( is_wp_error( $source ) || ! in_array( $source->item_id ?? null, array( 0, '0' ), true ) || 'ready' !== ( $source->readiness_status ?? null ) || 'main' !== ( $source->version_role ?? null ) || (int) ( $source->id ?? 0 ) !== $source_id ) {
				return $failure;
			}
			$claim       = Free_Library_Course_Resource_Copy_Service::working_claim( $source, $course_id );
			$child_claim = $metadata['lms_resource_copy_claim'];
			if ( ! is_array( $claim ) || $resource_id !== $claim['resource_id'] || ! is_array( $child_claim ) || count( $child_claim ) !== count( $claim ) ) {
				return $failure;
			}
			foreach ( $claim as $key => $value ) {
				if ( ! array_key_exists( $key, $child_claim ) || $child_claim[ $key ] !== $value ) {
					return $failure;
				}
			}
			$identity     = clone $version;
			$identity->id = $source_id;
			if ( ! hash_equals( $this->toc->source_fingerprint( $source ), $this->toc->source_fingerprint( $identity ) ) ) {
				return $failure;
			}
			$authorized = $this->authorize_working_version( $source_id, $course_id, $principal_id );
			if ( is_wp_error( $authorized ) ) {
				return $authorized;
			}
			$current_claim = Free_Library_Course_Resource_Copy_Service::working_claim( $authorized, $course_id );
			if ( ! hash_equals( $this->toc->source_fingerprint( $source ), $this->toc->source_fingerprint( $authorized ) ) || $claim !== $current_claim ) {
				return $failure;
			}
			if ( ! $this->projection_owner_is_current( $connection, $ambient_user_id ) ) {
				return $this->error( 'navigation_working_authority_unavailable', 503 );
			}
			return true;
		} catch ( Throwable $error ) {
			return $this->error( 'navigation_working_authority_unavailable', 503 );
		}
	}

	/**
	 * Prove one owned uploaded attachment through its exact current canonical source.
	 *
	 * @param object              $version Raw ready delivery row with dynamic columns.
	 * @param object              $item Raw attached item row with dynamic columns.
	 * @param array<string,mixed> $projection Classifier result for the owned attachment.
	 * @param int                 $course_id Explicit current course ID.
	 * @param int                 $actor Explicit current principal ID.
	 * @param int|null            $principal_id Preserve implicit native policy when omitted.
	 * @return bool|WP_Error False without an upload claim, true for a proved projection, or an authorization/availability error.
	 */
	private function authorize_uploaded_attachment_projection( object $version, object $item, array $projection, int $course_id, int $actor, ?int $principal_id ) {
		$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		if ( ! is_array( $metadata ) || ! array_key_exists( 'lms_upload_claim', $metadata ) ) {
			return false;
		}
		$failure         = $this->error( 'navigation_forbidden', 403 );
		$ambient_user_id = get_current_user_id();
		$connection      = $GLOBALS['wpdb'] ?? null;
		try {
			if ( $actor < 1 || $course_id < 1 || ! is_object( $connection ) || 'owned' !== $projection['kind'] || $course_id !== $projection['course_id'] || 'attachment' !== $projection['entity_type'] || 'ready' !== ( $version->readiness_status ?? null ) || 'main' !== ( $version->version_role ?? null ) || '' === $this->format( $version ) || array_key_exists( 'lms_resource_copy_claim', $metadata ) ) {
				return $failure;
			}
			$extra       = json_decode( (string) ( $item->extra_data ?? '' ), true );
			$resource_id = is_array( $extra ) ? ( $extra['lms_entity_id'] ?? null ) : null;
			if ( ! is_int( $resource_id ) || $resource_id < 1 ) {
				return $failure;
			}
			$positive_id  = static function ( $id ): bool {
				return ( is_int( $id ) && $id > 0 ) || ( is_string( $id ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $id ) && (string) (int) $id === $id );
			};
			$candidate_id = $version->id ?? null;
			$source_id    = $version->source_version_id ?? null;
			if ( ! $positive_id( $candidate_id ) || ! $positive_id( $source_id ) || (int) $source_id === (int) $candidate_id ) {
				return $failure;
			}
			$source_id = (int) $source_id;
			$source    = $this->toc->get_version_record( $source_id );
			if ( is_wp_error( $source ) || ! $positive_id( $source->id ?? null ) || (int) $source->id !== $source_id || ! in_array( $source->item_id ?? null, array( 0, '0' ), true ) || 'ready' !== ( $source->readiness_status ?? null ) || 'main' !== ( $source->version_role ?? null ) || ! in_array( $source->source_version_id ?? null, array( null, 0, '0' ), true ) || $this->format( $source ) !== $this->format( $version ) ) {
				return $failure;
			}
			$source_metadata = json_decode( (string) ( $source->source_metadata ?? '' ), true );
			$claim           = is_array( $source_metadata ) ? ( $source_metadata['lms_upload_claim'] ?? null ) : null;
			$child_claim     = $metadata['lms_upload_claim'];
			$claim_keys      = array( 'course_id', 'entity_type', 'entity_id', 'role', 'language_code', 'timeline_group', 'source_version_id', 'expected_revision', 'claimed_by_user_id', 'claimed_at_gmt' );
			if ( ! is_array( $claim ) || ! is_array( $child_claim ) || count( $claim ) !== count( $claim_keys ) || count( $child_claim ) !== count( $claim_keys ) || array_key_exists( 'lms_resource_copy_claim', $source_metadata ) ) {
				return $failure;
			}
			foreach ( $claim_keys as $key ) {
				if ( ! array_key_exists( $key, $claim ) || ! array_key_exists( $key, $child_claim ) || $claim[ $key ] !== $child_claim[ $key ] ) {
					return $failure;
				}
			}
			foreach ( array( 'course_id', 'entity_id', 'expected_revision', 'claimed_by_user_id' ) as $key ) {
				if ( ! is_int( $claim[ $key ] ) || $claim[ $key ] < 1 ) {
					return $failure;
				}
			}
			if ( $claim['course_id'] !== $course_id || $claim['entity_id'] !== $resource_id || 'attachment' !== $claim['entity_type'] || 'main' !== $claim['role'] || ! is_int( $claim['source_version_id'] ) || $claim['source_version_id'] < 0 || ! is_string( $claim['claimed_at_gmt'] ) || '' === $claim['claimed_at_gmt'] ) {
				return $failure;
			}
			foreach ( array( 'language_code', 'timeline_group' ) as $key ) {
				if ( ! is_string( $claim[ $key ] ) || ( $source->$key ?? null ) !== $claim[ $key ] || ( $version->$key ?? null ) !== $claim[ $key ] ) {
					return $failure;
				}
			}
			$fingerprint  = $this->toc->source_fingerprint( $source );
			$identity     = clone $version;
			$identity->id = $source_id;
			if ( ! hash_equals( $fingerprint, $this->toc->source_fingerprint( $identity ) ) ) {
				return $failure;
			}
			$authorized = $this->authorize_working_version( $source_id, $course_id, $principal_id );
			if ( is_wp_error( $authorized ) ) {
				return $authorized;
			}
			if ( 'working' !== ( $authorized->_lms_reader_authority ?? null ) ) {
				return $failure;
			}
			// Reprove the authority handoff before a fresh row read can clear its diagnostic.
			if ( ! $this->projection_owner_is_current( $connection, $ambient_user_id ) ) {
				return $this->error( 'navigation_working_authority_unavailable', 503 );
			}
			$current = $this->toc->get_version_record( $source_id );
			foreach ( array( $authorized, $current ) as $proof ) {
				if ( is_wp_error( $proof ) || ! $positive_id( $proof->id ?? null ) || (int) $proof->id !== $source_id || ! in_array( $proof->item_id ?? null, array( 0, '0' ), true ) || 'ready' !== ( $proof->readiness_status ?? null ) || 'main' !== ( $proof->version_role ?? null ) || ! in_array( $proof->source_version_id ?? null, array( null, 0, '0' ), true ) || ! hash_equals( $fingerprint, $this->toc->source_fingerprint( $proof ) ) ) {
					return $failure;
				}
				$proof_metadata = json_decode( (string) ( $proof->source_metadata ?? '' ), true );
				$current_claim  = is_array( $proof_metadata ) ? ( $proof_metadata['lms_upload_claim'] ?? null ) : null;
				if ( ! is_array( $current_claim ) || count( $current_claim ) !== count( $claim ) || array_key_exists( 'lms_resource_copy_claim', $proof_metadata ) ) {
					return $failure;
				}
				foreach ( $claim as $key => $value ) {
					if ( ! array_key_exists( $key, $current_claim ) || $current_claim[ $key ] !== $value ) {
						return $failure;
					}
				}
				foreach ( array( 'language_code', 'timeline_group' ) as $key ) {
					if ( ( $proof->$key ?? null ) !== $claim[ $key ] ) {
						return $failure;
					}
				}
			}
			$current_child = $this->toc->get_version_record( (int) $candidate_id );
			if ( is_wp_error( $current_child ) || ! $positive_id( $current_child->id ?? null ) || (int) $current_child->id !== (int) $candidate_id || ! $positive_id( $current_child->item_id ?? null ) || (int) $current_child->item_id !== (int) $version->item_id || ! $positive_id( $current_child->source_version_id ?? null ) || (int) $current_child->source_version_id !== $source_id || 'ready' !== ( $current_child->readiness_status ?? null ) || 'main' !== ( $current_child->version_role ?? null ) || $this->format( $current_child ) !== $this->format( $version ) ) {
				return $failure;
			}
			$current_identity     = clone $current_child;
			$current_identity->id = $source_id;
			if ( ! hash_equals( $fingerprint, $this->toc->source_fingerprint( $current_identity ) ) ) {
				return $failure;
			}
			$current_metadata = json_decode( (string) ( $current_child->source_metadata ?? '' ), true );
			$current_claim    = is_array( $current_metadata ) ? ( $current_metadata['lms_upload_claim'] ?? null ) : null;
			if ( ! is_array( $current_claim ) || count( $current_claim ) !== count( $claim ) || array_key_exists( 'lms_resource_copy_claim', $current_metadata ) ) {
				return $failure;
			}
			foreach ( $claim as $key => $value ) {
				if ( ! array_key_exists( $key, $current_claim ) || $current_claim[ $key ] !== $value ) {
					return $failure;
				}
			}
			foreach ( array( 'language_code', 'timeline_group' ) as $key ) {
				if ( ( $current_child->$key ?? null ) !== $claim[ $key ] ) {
					return $failure;
				}
			}
			$current_item = $this->toc->get_item_record( (int) $version->item_id );
			if ( ! is_object( $current_item ) || is_wp_error( $current_item ) || ! $positive_id( $current_item->id ?? null ) || (int) $current_item->id !== (int) $version->item_id || ( $current_item->status ?? null ) !== ( $item->status ?? null ) ) {
				return $failure;
			}
			$current_projection = Free_Library_LMS_Projection_Classifier::classify( $current_item );
			$current_extra      = json_decode( (string) ( $current_item->extra_data ?? '' ), true );
			if ( 'owned' !== $current_projection['kind'] || $course_id !== $current_projection['course_id'] || 'attachment' !== $current_projection['entity_type'] || ! is_array( $current_extra ) || ( $current_extra['lms_entity_id'] ?? null ) !== $resource_id ) {
				return $failure;
			}
			if ( ! $this->projection_owner_is_current( $connection, $ambient_user_id ) ) {
				return $this->error( 'navigation_working_authority_unavailable', 503 );
			}
			return true;
		} catch ( Throwable $error ) {
			return $this->error( 'navigation_working_authority_unavailable', 503 );
		}
	}

	/**
	 * Reprove live connection and principal state at a derived-projection boundary.
	 *
	 * @param object $connection Original native database connection.
	 * @param int    $ambient_user_id Original ambient WordPress principal.
	 * @return bool Whether the original owner has a current clean diagnostic.
	 * @phpstan-impure
	 */
	private function projection_owner_is_current( object $connection, int $ambient_user_id ): bool {
		if ( ( $GLOBALS['wpdb'] ?? null ) !== $connection || get_current_user_id() !== $ambient_user_id ) {
			return false;
		}
		$diagnostic = get_object_vars( $connection )['last_error'] ?? null;
		return is_string( $diagnostic ) && '' === $diagnostic;
	}

	/**
	 * Accept only an exact contract-v1 gateway allow echoing both requested IDs.
	 *
	 * @param mixed $authority Raw adapter return; the exact required fields are checked here.
	 * @param int   $course_id Exact owning course identity.
	 * @param int   $version_id Exact canonical version identity.
	 * @return bool
	 */
	private function lms_authority_allows( $authority, int $course_id, int $version_id ) {
		return is_array( $authority ) && $course_id > 0
			&& 'allow' === ( $authority['decision'] ?? null )
			&& 'gateway' === ( $authority['source'] ?? null )
			&& 1 === ( $authority['contract_version'] ?? null )
			&& ( $authority['course_id'] ?? null ) === $course_id
			&& ( $authority['library_version_id'] ?? null ) === $version_id;
	}

	/**
	 * Check ordinary working authority first; request the optional working preview
	 * only after an exact contract-v1 gateway denial. Malformed, unavailable, or
	 * otherwise non-matching authority does not grant either path.
	 *
	 * @param int $course_id Exact working course context.
	 * @param int $version_id Exact canonical version identity.
	 * @param int $actor Explicit current principal.
	 * @return 'working'|'preview'|false|WP_Error
	 */
	private function working_authority( int $course_id, int $version_id, int $actor ) {
		if ( $course_id < 1 || $actor < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			$working = Free_Library_LMS_Authoring_Adapter::authorize_working_media_read( $course_id, $version_id, $actor );
		} catch ( Throwable $error ) {
			return $this->error( 'navigation_working_authority_unavailable', 503 );
		}
		if ( $this->lms_authority_allows( $working, $course_id, $version_id ) ) {
			return 'working';
		}
		if ( 'deny' !== ( $working['decision'] ?? null )
			|| 'gateway' !== ( $working['source'] ?? null )
			|| 1 !== ( $working['contract_version'] ?? null )
			|| ( $working['course_id'] ?? null ) !== $course_id
			|| ( $working['library_version_id'] ?? null ) !== $version_id ) {
			return false;
		}
		try {
			$preview = Free_Library_LMS_Authoring_Adapter::authorize_working_preview_media_read( $course_id, $version_id, $actor );
		} catch ( Throwable $error ) {
			return false;
		}
		return $this->lms_authority_allows( $preview, $course_id, $version_id ) && 'preview_allowed' === ( $preview['reason'] ?? null ) ? 'preview' : false;
	}

	/**
	 * Authorize first, then read canonical stored navigation, the finite derived
	 * cache, or one byte-identical lineage hop. Reprove authority and immutable
	 * source, item, and lineage identity before returning a reader path. This read
	 * does not materialize bytes, run extraction, or write navigation storage.
	 *
	 * @param int $version_id Exact canonical version identity.
	 * @param int $course_id Explicit working course context; zero means none.
	 * @return NavigationEnvelope|WP_Error Service-owned navigation envelope or an authorization/identity error.
	 */
	public function read( int $version_id, int $course_id = 0 ) {
		$version = $this->authorize_version( $version_id, $course_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$source = $this->lineage( $version );
		$result = $this->navigation( $version, true );
		$fresh  = $this->recheck( $version, $course_id );
		if ( ! is_wp_error( $fresh ) && $source ) {
			$current_source = $this->lineage( $fresh );
			if ( ! $current_source || ! hash_equals( $this->toc->source_fingerprint( $source ), $this->toc->source_fingerprint( $current_source ) ) ) {
				return $this->error( 'navigation_source_changed', 409 );
			}
		}
		if ( ! is_wp_error( $fresh ) ) {
			$result['reader_path'] = $this->reader_path( $version_id );
		}
		return is_wp_error( $fresh ) ? $fresh : $result;
	}

	/**
	 * Prepare derived navigation under an advisory lock, with fresh authority and
	 * source checks around detached extraction. Cleanup always attempts release on
	 * the acquiring database object, including when owned-file cleanup throws.
	 * This operation does not publish a TOC or open a business transaction.
	 *
	 * @param int $version_id Exact canonical version identity.
	 * @param int $course_id Explicit working course context; zero means none.
	 * @return NavigationEnvelope|WP_Error Service-owned navigation envelope or an authorization/preparation error.
	 */
	public function prepare( int $version_id, int $course_id = 0 ) {
		$version = $this->authorize_version( $version_id, $course_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( get_current_user_id() < 1 ) {
			return $this->error( 'navigation_authentication_required', 401 );
		}
		$result = $this->read( $version_id, $course_id );
		if ( is_wp_error( $result ) || 'needs_preparation' !== $result['availability'] ) {
			return $result;
		}
		global $wpdb;
		$lock_owner = $wpdb;
		$lock       = 'fl_nav_' . substr( $this->toc->source_fingerprint( $version ), 0, 55 );
		if ( '1' !== (string) $lock_owner->get_var( $lock_owner->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) {
			return $this->error( 'navigation_preparation_busy', 409 );
		}
		$materialized = null;
		try {
			$result = $this->read( $version_id, $course_id );
			if ( is_wp_error( $result ) || 'needs_preparation' !== $result['availability'] ) {
				return $result;
			}
			$provider = $this->materializer ?? new Free_Library_Item_File_Service();
			/* Keep the raw materializer result mixed until the path/size admission below succeeds. */
			$materialized = $provider->materialize_navigation_version( $version_id, $course_id );
			if ( is_wp_error( $materialized ) ) {
				return $this->envelope( $version, array(), '', 'unavailable', 'navigation_materialization_failed' );
			}
			if ( ! is_array( $materialized ) || empty( $materialized['path'] ) || ! is_file( $materialized['path'] ) || filesize( $materialized['path'] ) < 1 || filesize( $materialized['path'] ) > self::MAX_BYTES ) {
				return $this->envelope( $version, array(), '', 'unavailable', 'navigation_size_invalid' );
			}
			$format = $this->format( $version );
			if ( 'pdf' === $format ) {
				$extracted = $this->pdf_extractor->extract( $materialized['path'] );
			} else {
				$epub      = Free_Library_EPUB_Extractor::extract( $materialized['path'], new stdClass() );
				$extracted = $epub['toc'];
			}
			if ( ! in_array( $extracted['status'] ?? '', array( 'ready', 'complete', 'partial', 'empty' ), true ) ) {
				return $this->envelope( $version, array(), '', 'unavailable', 'navigation_extraction_unavailable' );
			}
			$entries = $this->canonical( $extracted['entries'] ?? array(), $format );
			if ( null === $entries ) {
				return $this->envelope( $version, array(), '', 'unavailable', 'navigation_extraction_invalid' );
			}
			$fresh = $this->recheck( $version, $course_id );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			// Curated navigation may have appeared during detached extraction.
			$current = $this->navigation( $fresh, true );
			if ( 'needs_preparation' !== $current['availability'] ) {
				return $current;
			}
			$kind = (string) ( $extracted['source_kind'] ?? '' );
			if ( ! in_array( $kind, array( 'pdf_outline', 'epub3_nav', 'epub2_ncx' ), true ) ) {
				$kind = 'pdf' === $format ? 'pdf_outline' : '';
			}
			$payload = array(
				'entries'     => $entries,
				'source_kind' => $kind,
			);
			$this->cache_set( $this->cache_key( $fresh ), $payload );
			$fresh = $this->recheck( $version, $course_id );
			return is_wp_error( $fresh ) ? $fresh : $this->envelope( $fresh, $entries, $kind, empty( $entries ) ? 'empty' : 'ready' );
		} finally {
			try {
				if ( is_array( $materialized ) && ! empty( $materialized['own'] ) && ! empty( $materialized['path'] ) ) {
					wp_delete_file( $materialized['path'] );
				}
			} finally {
				$lock_owner->get_var( $lock_owner->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
		}
	}

	/**
	 * Resolve a target-bearing entry only when the current ready envelope matches
	 * both supplied hashes. The TOC revision is a SHA-256 digest of canonical
	 * entries plus source kind; it is distinct from the TOC table's integer
	 * content_revision.
	 *
	 * @param int    $version_id Exact canonical version identity.
	 * @param string $entry_id Canonical TOC entry ID.
	 * @param string $toc_revision Current navigation-content SHA-256 digest.
	 * @param string $source_fingerprint Exact version-source fingerprint.
	 * @param int    $course_id Explicit working course context; zero means none.
	 * @return ResolvedNavigationSelection|WP_Error Approved selection with a canonical non-null PDF or EPUB target, or a stale/authority error.
	 */
	public function resolve_selection( int $version_id, string $entry_id, string $toc_revision, string $source_fingerprint, int $course_id = 0 ) {
		$navigation = $this->read( $version_id, $course_id );
		if ( is_wp_error( $navigation ) ) {
			return $navigation;
		}
		$present   = $this->present_fingerprint( $source_fingerprint, $navigation['source_fingerprint'], $version_id );
		$selection = $this->selection( $navigation, $entry_id, $toc_revision, $present );
		// Whoever asks compares the answer with what was sent; the old fingerprint keeps being understood.
		if ( ! is_wp_error( $selection ) && $present !== $source_fingerprint ) {
			$selection['source_fingerprint'] = $source_fingerprint;
		}
		return $selection;
	}

	/**
	 * Rebind an untrusted selection array only across a server-proved one-hop,
	 * byte-identical source lineage. Rechecks the current delivery and requires
	 * the selected ID, label, and target to remain equivalent; never guesses a
	 * replacement entry or target.
	 *
	 * @param array<string,mixed> $selection Untrusted selection fields; each consumed field is revalidated.
	 * @param int                 $delivery_version_id Exact delivery version identity.
	 * @param int                 $course_id Explicit working course context; zero means none.
	 * @return ResolvedNavigationSelection|WP_Error Rebound approved selection or a stale/authority error.
	 */
	public function rebind_selection( array $selection, int $delivery_version_id, int $course_id = 0 ) {
		$delivery = $this->authorize_version( $delivery_version_id, $course_id );
		if ( is_wp_error( $delivery ) ) {
			return $delivery;
		}
		$source = $this->lineage( $delivery );
		if ( ! $source || ( $selection['version_id'] ?? null ) !== (int) $source->id ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$old_navigation = $this->navigation( $source, false );
		$copy_claim     = class_exists( 'Free_Library_Course_Resource_Copy_Service' )
			? Free_Library_Course_Resource_Copy_Service::working_claim( $delivery, $course_id ) : null;
		if ( null !== $copy_claim && $copy_claim['source_version_id'] === (int) $source->id ) {
			$old_navigation = $this->read( (int) $source->id, $course_id );
			if ( is_wp_error( $old_navigation ) ) {
				return $old_navigation;
			}
		}
		$given = $this->present_fingerprint( (string) ( $selection['source_fingerprint'] ?? '' ), $old_navigation['source_fingerprint'], (int) $source->id );
		$old   = $this->selection( $old_navigation, (string) ( $selection['toc_entry_id'] ?? '' ), (string) ( $selection['toc_revision'] ?? '' ), $given );
		if ( is_wp_error( $old ) || ( $selection['target'] ?? null ) !== $old['target'] ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$current = $this->read( $delivery_version_id, $course_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$fresh = $this->recheck( $delivery, $course_id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$current_source = $this->lineage( $fresh );
		if ( ! $current_source || ! hash_equals( $this->toc->source_fingerprint( $source ), $this->toc->source_fingerprint( $current_source ) ) ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$entry = $this->find( $current['entries'], $old['toc_entry_id'] );
		if ( ! $entry || $entry['target'] !== $old['target'] || $entry['label'] !== $old['label'] ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		return $this->selection( $current, $old['toc_entry_id'], $current['toc_revision'], $current['source_fingerprint'] );
	}

	/**
	 * Reauthorize the selected version and revalidate its retained target against
	 * current canonical navigation and exact source fingerprint. A changed TOC
	 * revision sets review_required while the target remains usable; changed bytes,
	 * missing entries, or changed targets fail as stale.
	 *
	 * @param array<string,mixed> $selection Untrusted stored selection fields; consumed fields are revalidated.
	 * @param int                 $course_id Explicit working course context; zero means none.
	 * @return ApprovedNavigationPath|WP_Error Current reader path, retained label, and review flag, or a stale/authority error.
	 */
	public function approved_selection_path( array $selection, int $course_id = 0 ) {
		$id = $selection['version_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$version = $this->authorize_version( $id, $course_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$fingerprint = $selection['source_fingerprint'] ?? null;
		if ( is_string( $fingerprint ) ) {
			$fingerprint = $this->present_fingerprint( $fingerprint, $this->toc->source_fingerprint( $version ), $id );
		}
		if ( ! is_string( $fingerprint ) || ! preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) || ! hash_equals( $this->toc->source_fingerprint( $version ), $fingerprint ) || ! is_string( $selection['toc_entry_id'] ?? null ) || ! preg_match( '/^toc_[a-f0-9]{24}$/D', $selection['toc_entry_id'] ) ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$entries = $this->canonical(
			array(
				array(
					'id'     => $selection['toc_entry_id'],
					'label'  => $selection['label'] ?? null,
					'target' => $selection['target'] ?? null,
				),
			),
			$this->format( $version )
		);
		if ( null === $entries || null === $entries[0]['target'] || ( $selection['target'] ?? null ) !== $entries[0]['target'] ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$current = $this->read( $id, $course_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( ! hash_equals( $current['source_fingerprint'], $fingerprint ) ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$entry  = $this->find( $current['entries'], $selection['toc_entry_id'] );
		$target = $entries[0]['target'];
		if ( ! $entry || $entry['target'] !== $target ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$path = $this->reader_path_with_target( $this->reader_path( $id ), $target );
		return array(
			'reader_path'     => $path,
			'label'           => $entries[0]['label'],
			'review_required' => ( $selection['toc_revision'] ?? null ) !== $current['toc_revision'],
		);
	}

	/**
	 * Use the configured Library installation base, including subpaths.
	 *
	 * @param int $id Exact canonical version ID.
	 * @return string
	 */
	private function reader_path( $id ) {
		$base = function_exists( 'free_library_get_catalogue_url' ) ? free_library_get_catalogue_url() : '';
		$path = '' !== $base ? (string) wp_parse_url( $base, PHP_URL_PATH ) : '';
		$path = rtrim( $path, '/' ) . '/reader/' . (int) $id;
		return isset( $this->working_context[ $id ] ) ? add_query_arg(
			array(
				'lms_course_id' => $this->working_context[ $id ],
				'view'          => 'working_draft',
			),
			$path
		) : $path;
	}

	/**
	 * Append a validated navigation target to its reader path.
	 *
	 * WordPress add_query_arg() does not encode newly added values. Encode the
	 * canonical EPUB href before passing it so its fragment remains in the query.
	 *
	 * @param string              $reader_path Reader base path and optional working-context query.
	 * @param array<string,mixed> $target Canonical PDF one-based page or safe EPUB href target.
	 * @phpstan-param NavigationTarget $target
	 * @return string Reader path with its page or href target.
	 */
	private function reader_path_with_target( string $reader_path, array $target ): string {
		$query = 'pdf' === $target['type']
			? array( 'reader_page' => $target['page'] )
			: array( 'reader_href' => rawurlencode( (string) $target['href'] ) );

		return add_query_arg( $query, $reader_path );
	}

	/**
	 * Read stored navigation when its schema is ready, then the finite compatible
	 * cache, then at most one byte-identical predecessor when requested. A failed
	 * schema probe skips stored rows but still permits cache/lineage fallback; a
	 * database query error returns unavailable. PDF cache values are outline-only;
	 * EPUB cache values are EPUB 3 nav, EPUB 2 NCX, or the empty source kind. Stored
	 * rows retain the finite editorial and PDF-copy snapshot kinds.
	 *
	 * @param object $version Raw authorized version row with dynamic column properties.
	 * @param bool   $follow_lineage Whether to follow at most one proved source version.
	 * @return NavigationEnvelope Service-owned navigation envelope.
	 */
	private function navigation( $version, $follow_lineage ) {
		$format = $this->format( $version );
		if ( '' === $format ) {
			return $this->envelope( $version, array(), '', 'unavailable', 'navigation_format_unsupported' );
		}
		$status = $this->toc->schema_status();
		if ( ! empty( $status['ready'] ) && empty( $status['probe_failed'] ) ) {
			global $wpdb;
			/* The SELECT * result is the raw object row; retain dynamic database-column properties. */
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE version_id = %d', $this->toc->table_name(), (int) $version->id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->envelope( $version, array(), '', 'unavailable', 'navigation_storage_unavailable' );
			}
			foreach ( array( 'published', 'draft' ) as $slot ) {
				$kind          = (string) ( $row->{ $slot . '_source_kind' } ?? '' );
				$copy_snapshot = 'published' === $slot && 'pdf' === $format && 'pdf_outline' === $kind
					&& is_array( json_decode( (string) ( $version->source_metadata ?? '' ), true ) )
					&& isset( json_decode( (string) $version->source_metadata, true )['lms_resource_copy_claim'] );
				if ( ! $copy_snapshot && ! in_array( $kind, array( 'manual', 'pdf_agent', 'epub3_nav', 'epub2_ncx' ), true ) ) {
					continue;
				}
				if ( 'draft' === $slot && ( 'epub' !== $format || ! in_array( $kind, array( 'epub3_nav', 'epub2_ncx' ), true ) ) ) {
					continue;
				}
				if ( ! hash_equals( $this->toc->source_fingerprint( $version ), (string) ( $row->{ $slot . '_source_fingerprint' } ?? '' ) ) ) {
					continue;
				}
				$entries = $this->toc->verify_stored_entries( (string) ( $row->{ $slot . '_json' } ?? '' ), (string) ( $row->{ $slot . '_content_hash' } ?? '' ) );
				if ( null !== $entries && null !== $this->canonical( $entries, $format ) ) {
					return $this->envelope( $version, $entries, $kind, empty( $entries ) ? 'empty' : 'ready' );
				}
			}
		}
		$cached = $this->cache_get( $this->cache_key( $version ) );
		if ( is_array( $cached ) && in_array( $cached['source_kind'] ?? null, 'pdf' === $format ? array( 'pdf_outline' ) : array( 'epub3_nav', 'epub2_ncx', '' ), true ) ) {
			$entries = $this->canonical( $cached['entries'] ?? null, $format );
			if ( null !== $entries ) {
				return $this->envelope( $version, $entries, $cached['source_kind'], empty( $entries ) ? 'empty' : 'ready' );
			}
		}
		if ( $follow_lineage ) {
			$source = $this->lineage( $version );
			if ( $source ) {
				$inherited = $this->navigation( $source, false );
				if ( in_array( $inherited['availability'], array( 'ready', 'empty' ), true ) ) {
					return $this->envelope( $version, $inherited['entries'], $inherited['source_kind'], $inherited['availability'] );
				}
			}
		}
		return $this->envelope( $version, array(), '', 'needs_preparation' );
	}

	/**
	 * Return the immediate ready predecessor only when all source-byte fields match.
	 *
	 * @param object $version Raw authorized version row with dynamic column properties.
	 * @return object|null Raw predecessor row with dynamic column properties, or null when the one-hop identity proof fails.
	 */
	private function lineage( $version ) {
		$id = (int) ( $version->source_version_id ?? 0 );
		if ( $id < 1 || $id === (int) $version->id ) {
			return null;
		}
		$source = $this->toc->get_version_record( $id );
		if ( is_wp_error( $source ) || 'ready' !== ( $source->readiness_status ?? '' ) ) {
			return null;
		}
		foreach ( array( 'source_type', 'source_value', 'source_hash', 'is_encrypted', 'file_type' ) as $key ) {
			if ( (string) ( $source->$key ?? '' ) !== (string) ( $version->$key ?? '' ) ) {
				return null;
			}
		}
		return $source;
	}

	/**
	 * Repeat authority, source fingerprint, attached-item ID, and immediate-lineage
	 * checks after detached work or selection processing.
	 *
	 * @param object $version Previously authorized raw version row with dynamic properties.
	 * @param int    $course_id Explicit working course context; zero means none.
	 * @return object|WP_Error Fresh raw version row with dynamic properties, or an authority/identity error.
	 */
	private function recheck( $version, $course_id ) {
		$fresh = $this->authorize_version( (int) $version->id, $course_id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		if ( ! hash_equals( $this->toc->source_fingerprint( $version ), $this->toc->source_fingerprint( $fresh ) ) || (int) $version->item_id !== (int) $fresh->item_id || (int) ( $version->source_version_id ?? 0 ) !== (int) ( $fresh->source_version_id ?? 0 ) ) {
			return $this->error( 'navigation_source_changed', 409 );
		}
		return $fresh;
	}

	/**
	 * Canonicalize an untrusted or cached tree, then reject targets whose type does
	 * not match the exact finite format. The recursive walk returns only its
	 * boolean format decision; the canonicalizer owns entry validation and bounds.
	 *
	 * @param mixed           $entries Raw stored, extracted, cached, or selection-entry data.
	 * @param 'pdf'|'epub'|'' $format Exact media format; empty rejects any non-null target.
	 * @return list<array<string,mixed>>|null Canonical entry arrays, or null on invalid data/format.
	 */
	private function canonical( $entries, $format ) {
		$canonical = $this->toc->canonicalize_entries( $entries );
		if ( is_wp_error( $canonical ) ) {
			return null;
		}
		/**
		 * Check each canonical target without reconstructing the bounded tree.
		 *
		 * @param list<array<string,mixed>> $nodes Canonical entry arrays at this level.
		 * @return bool
		 */
		$walk = function ( $nodes ) use ( &$walk, $format ) {
			foreach ( $nodes as $entry ) {
				if ( null !== $entry['target'] && $format !== $entry['target']['type'] ) {
					return false;
				}
				if ( ! $walk( $entry['children'] ) ) {
					return false;
				}
			}
			return true;
		};
		return $walk( $canonical ) ? $canonical : null;
	}

	/**
	 * Build the service-owned navigation envelope. `toc_revision` hashes canonical
	 * entries and source kind; it is not the persisted integer content_revision.
	 * `source_fingerprint` identifies the exact immutable version source. `reason`
	 * is omitted when empty.
	 *
	 * @param object                                            $version Raw version row with dynamic column properties.
	 * @param list<array<string,mixed>>                         $entries Canonical bounded entry tree.
	 * @param NavigationSourceKind                              $kind Finite source provenance or empty string.
	 * @param 'ready'|'empty'|'needs_preparation'|'unavailable' $availability Navigation availability.
	 * @param string                                            $reason Optional finite reason code.
	 * @return NavigationEnvelope Service-owned result shape.
	 */
	private function envelope( $version, $entries, $kind, $availability, $reason = '' ) {
		$result = array(
			'version_id'         => (int) $version->id,
			'item_id'            => (int) $version->item_id,
			'format'             => $this->format( $version ),
			'source_fingerprint' => $this->toc->source_fingerprint( $version ),
			'toc_revision'       => hash(
				'sha256',
				$this->encode(
					array(
						'entries'     => $entries,
						'source_kind' => $kind,
					)
				)
			),
			'source_kind'        => $kind,
			'entries'            => $entries,
			'availability'       => $availability,
			'reader_path'        => $this->reader_path( (int) $version->id ),
		);
		if ( '' !== $reason ) {
			$result['reason'] = $reason;
		}
		return $result;
	}

	/**
	 * Validate the untrusted scalar selection against a current ready envelope,
	 * then resolve its non-null target and build its approved reader path.
	 *
	 * @param NavigationEnvelope $navigation Current service-owned envelope.
	 * @param string             $id Canonical TOC entry ID.
	 * @param string             $revision Current navigation-content SHA-256 digest.
	 * @param string             $fingerprint Exact source SHA-256 fingerprint.
	 * @return ResolvedNavigationSelection|WP_Error Resolved non-null-target selection or a stale-selection error.
	 */
	private function selection( $navigation, $id, $revision, $fingerprint ) {
		if ( ! preg_match( '/^toc_[a-f0-9]{24}$/D', $id ) || ! preg_match( '/^[a-f0-9]{64}$/D', $revision ) || ! preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) || ! hash_equals( $navigation['toc_revision'], $revision ) || ! hash_equals( $navigation['source_fingerprint'], $fingerprint ) || 'ready' !== $navigation['availability'] ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$entry = $this->find( $navigation['entries'], $id );
		if ( ! $entry || empty( $entry['target'] ) ) {
			return $this->error( 'navigation_selection_stale', 409 );
		}
		$target = $entry['target'];
		$path   = $this->reader_path_with_target( $navigation['reader_path'], $target );
		return array(
			'version_id'         => $navigation['version_id'],
			'toc_entry_id'       => $id,
			'toc_revision'       => $revision,
			'source_fingerprint' => $fingerprint,
			'label'              => $entry['label'],
			'target'             => $target,
			'source_kind'        => $navigation['source_kind'],
			'reader_path'        => $path,
		);
	}

	/**
	 * The present fingerprint of a version in the place of one it had before its
	 * file was renamed or moved. A file that was replaced since has another
	 * present one than the memory was made for, so the old ones mean nothing.
	 *
	 * @param string $given      Fingerprint from outside.
	 * @param string $present    Present fingerprint of the version.
	 * @param int    $version_id Version.
	 */
	private function present_fingerprint( string $given, string $present, int $version_id ): string {
		if ( $given === $present ) {
			return $given;
		}
		$row = $this->toc->get_version_record( $version_id );
		if ( is_wp_error( $row ) ) {
			return $given;
		}
		$metadata = json_decode( (string) ( $row->source_metadata ?? '' ), true );
		$entry    = is_array( $metadata ) ? ( $metadata['former_fingerprints'] ?? null ) : null;
		$known    = is_array( $entry ) && ( $entry['now'] ?? null ) === $present && is_array( $entry['was'] ?? null ) && in_array( $given, $entry['was'], true );
		return $known ? $present : $given;
	}

	/**
	 * Find an entry by stable canonical ID, descending through canonical children.
	 *
	 * @param list<array<string,mixed>> $entries Canonical entry arrays at this tree level.
	 * @param string                    $id Canonical TOC entry ID.
	 * @return array<string,mixed>|null Matching canonical entry, or null.
	 */
	private function find( $entries, $id ) {
		foreach ( $entries as $entry ) {
			if ( $id === $entry['id'] ) {
				return $entry;
			}
			$child = $this->find( $entry['children'], $id );
			if ( $child ) {
				return $child;
			}
		}
		return null;
	}

	/**
	 * Resolve the finite supported media format from the raw version row.
	 *
	 * @param object $version Raw authorized version row with dynamic column properties.
	 * @return ''|'pdf'|'epub'
	 */
	private function format( $version ) {
		return free_library_contents_format_for_version( $version );
	}

	/**
	 * Bind the private derived-cache key to the exact immutable source fingerprint.
	 *
	 * @param object $version Raw authorized version row with dynamic column properties.
	 * @return string
	 */
	private function cache_key( $version ) {
		return $this->toc->navigation_cache_key( $version );
	}

	/**
	 * Read the raw private cache value. Navigation admission validates it afterward;
	 * an injected cache result is not trusted or normalized here.
	 *
	 * @param string $key Exact generated cache key.
	 * @return mixed
	 */
	private function cache_get( $key ) {
		return $this->cache ? $this->cache->get( $key ) : get_option( $key, null );
	}

	/**
	 * Write only the service-owned bounded entries/source-kind payload, using the
	 * injected get/set adapter when truthy or the nonautoload option fallback.
	 * The adapter/WordPress return value is ignored, so this method acknowledges no
	 * persistence success.
	 *
	 * @param string                  $key Exact generated cache key.
	 * @param CachedNavigationPayload $payload Canonical entries and finite cache source kind.
	 * @return void
	 */
	private function cache_set( $key, $payload ) {
		if ( strlen( $this->encode( $payload ) ) > Free_Library_Version_TOC_Service::MAX_JSON_BYTES ) {
			return;
		}
		if ( $this->cache ) {
			$this->cache->set( $key, $payload );
		} else {
			update_option( $key, $payload, false );
		}
	}

	/**
	 * Encode the supplied value with the same JSON flags used by TOC persistence.
	 *
	 * @param mixed $value Value to JSON-encode.
	 * @return string
	 */
	private function encode( $value ) {
		return (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * What the version lookup says of an id that does not exist.
	 *
	 * @return WP_Error
	 */
	private function not_found() {
		return new WP_Error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), array( 'status' => 404 ) );
	}

	/**
	 * Return the generic redacted navigation error with a finite internal code and
	 * HTTP status; no provider output or source locator is included.
	 *
	 * @param string $code Finite internal error code.
	 * @param int    $status HTTP status code.
	 * @return WP_Error
	 */
	private function error( $code, $status ) {
		return new WP_Error( $code, __( 'Navigation is unavailable for this version or selection.', 'free-library' ), array( 'status' => $status ) );
	}
}
