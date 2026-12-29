<?php
/**
 * Caption requirements for one immutable LMS projection revision.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-db-result.php';
require_once __DIR__ . '/class-free-library-lms-caption-webvtt.php';

/**
 * Build the caption contract of one immutable LMS projection revision.
 *
 * The contract pairs every ready video source with every ready subtitle source
 * declared in the same timeline group and joins the current caption binding and
 * saga facts in batched reads. It performs no provider call and no write; the
 * caller owns any transaction and supplies locked versions when it needs them.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_LMS_Caption_Contract {
	/** Saga states whose candidate is complete. */
	const PREPARED_STATUSES = array( 'prepared', 'activated', 'committed', 'finalized' );

	/** Saga states whose candidate is active. */
	const ACTIVATED_STATUSES = array( 'activated', 'committed', 'finalized' );

	/** The word a caption's name begins with. Fixed, because names are stored and compared: what the Library is called on a site may change. */
	private const CANDIDATE_LABEL = 'Free Library';

	/**
	 * Injected database readers.
	 *
	 * `versions` receives a list of identities and whether the caller's
	 * transaction must retain them, and returns the exact canonical rows.
	 *
	 * @var array{versions?:callable(array<array-key,int>,bool):(array<int,array<array-key,mixed>>|WP_Error)}
	 */
	private $dependencies = array();

	/**
	 * Per-instance memo of positive table existence probes.
	 *
	 * A missing table is never memoised: it may be installed later in the
	 * same request (for example by an explicit maintenance step).
	 *
	 * @var array<string,true>
	 */
	private $table_exists_memo = array();

	/**
	 * Admit the narrow database readers this contract may use.
	 *
	 * @param array{versions?:callable(array<array-key,int>,bool):(array<int,array<array-key,mixed>>|WP_Error)} $dependencies Injected readers.
	 */
	public function __construct( array $dependencies = array() ) {
		$this->dependencies = $dependencies;
	}

	/**
	 * Read one canonical table name from the Library registry.
	 *
	 * @param string $name Logical table name.
	 * @return string|null
	 */
	private function table( $name ) {
		return Free_Library_Database::instance()->get_table_name( $name );
	}

	/**
	 * Build the caption contract for one staged or promoted revision.
	 *
	 * @param int                       $lms_course_id LMS course identity.
	 * @param int                       $lms_revision_id LMS revision identity.
	 * @param RawRecord|null            $stage Already locked immutable stage, when supplied.
	 * @param array<int,RawRecord>|null $admitted_versions Retained candidate version records.
	 * @return array{lms_course_id:int,lms_revision_id:int,checksum:string,complete:bool,activated:bool,caption_delivery_policy:string,pending_insertion_count:int,estimated_insertion_units:int,quota_estimate_basis:string,skipped_optional_count:int,requirements:list<RawRecord>}|WP_Error
	 */
	public function build( $lms_course_id, $lms_revision_id, $stage = null, $admitted_versions = null ) {
		global $wpdb;
		if ( null === $stage ) {
			$table           = $this->table( 'lms_projection_revisions' );
			$table_available = $this->table_exists( $table );
			if ( is_wp_error( $table_available ) ) {
				return $table_available;
			}
			if ( ! $table_available ) {
				return new WP_Error( 'library_projection_schema_missing', 'The Library LMS projection table is not installed.', array( 'status' => 503 ) );
			}
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course and revision IDs are typed placeholders.
			$stage = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d",
					(int) $lms_course_id,
					(int) $lms_revision_id
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_caption_stage_read_failed', 'Could not read the staged Library projection.' );
			}
			if ( ! $stage ) {
				return new WP_Error( 'library_projection_not_found', 'The staged Library projection was not found.', array( 'status' => 404 ) );
			}
		}
		if ( ! in_array( $stage['projection_state'], array( 'staged', 'promoted' ), true ) ) {
			return new WP_Error( 'library_projection_not_captionable', 'Captions can be prepared only for a staged or promoted projection.', array( 'status' => 409 ) );
		}
		if ( ! hash_equals( (string) $stage['checksum'], hash( 'sha256', (string) $stage['payload'] ) ) ) {
			return new WP_Error( 'library_projection_checksum_mismatch', 'The staged Library projection checksum no longer matches its payload.', array( 'status' => 409 ) );
		}
		$payload = json_decode( (string) $stage['payload'], true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'library_projection_payload_invalid', 'The staged Library projection is not valid JSON.', array( 'status' => 409 ) );
		}

		$policy = $payload['publication_options']['caption_delivery_policy'] ?? 'all';
		if ( ! in_array( $policy, array( 'all', 'primary' ), true ) ) {
			return new WP_Error( 'library_projection_caption_policy_invalid', 'The immutable caption delivery policy is invalid.', array( 'status' => 409 ) );
		}
		$source_language        = $this->language( $payload['course']['source_language'] ?? 'und', 'und' );
		$skipped_optional_count = 0;
		$version_ids            = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
				if ( ! empty( $source['library_version_id'] ) ) {
					$version_ids[] = (int) $source['library_version_id'];
				}
			}
		}
		$versions = null === $admitted_versions
			? $this->versions( array_values( array_unique( $version_ids ) ) )
			: $admitted_versions;
		if ( is_wp_error( $versions ) ) {
			return $versions;
		}
		if ( null !== $admitted_versions ) {
			foreach ( $version_ids as $version_id ) {
				if ( ! isset( $versions[ $version_id ] ) ) {
					return new WP_Error( 'library_projection_version_missing', "Referenced Library version {$version_id} does not exist.", array( 'status' => 409 ) );
				}
			}
		}
		$groups = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) ) {
				continue;
			}
			$role = sanitize_key( $track['role'] ?? '' );
			if ( ! in_array( $role, array( 'main', 'dub', 'subtitle' ), true ) ) {
				continue;
			}
			$group_key     = sanitize_key( $track['entity_type'] ?? '' ) . ':' . (int) ( $track['entity_id'] ?? 0 ) . ':' . sanitize_key( $track['timeline_group'] ?? 'original' );
			$ready_sources = array_values(
				array_filter(
					$this->rows( $track['sources'] ?? array() ),
					function ( $source ) {
						return 'ready' === ( $source['readiness_status'] ?? '' );
					}
				)
			);
			usort(
				$ready_sources,
				function ( $left, $right ) {
					$left_default  = ! empty( $left['is_default'] ) || ! empty( $left['is_primary'] );
					$right_default = ! empty( $right['is_default'] ) || ! empty( $right['is_primary'] );
					if ( $left_default !== $right_default ) {
						return $left_default ? -1 : 1;
					}
					$left_order  = (int) ( $left['sort_order'] ?? $left['id'] ?? $left['library_version_id'] ?? PHP_INT_MAX );
					$right_order = (int) ( $right['sort_order'] ?? $right['id'] ?? $right['library_version_id'] ?? PHP_INT_MAX );
					return $left_order <=> $right_order;
				}
			);
			if ( 'subtitle' === $role ) {
				$ready_sources = $ready_sources ? array( reset( $ready_sources ) ) : array();
			}
			foreach ( $ready_sources as $source ) {
				$version_id = (int) ( $source['library_version_id'] ?? 0 );
				$provider   = sanitize_key( $source['provider'] ?? '' );
				if ( 'subtitle' === $role ) {
					if ( ! $version_id ) {
						return new WP_Error(
							'library_projection_caption_version_required',
							'Every staged subtitle must reference a ready Library version before caption publication.',
							array(
								'status'   => 409,
								'track_id' => (int) ( $track['id'] ?? 0 ),
							)
						);
					}
					$version = $versions[ $version_id ] ?? null;
					if ( ! $version ) {
						return new WP_Error( 'library_projection_version_missing', "Referenced subtitle version {$version_id} does not exist.", array( 'status' => 409 ) );
					}
					$groups[ $group_key ]['subtitles'][ $version_id ] = array(
						'track'   => $track,
						'source'  => $source,
						'version' => $version,
					);
				} elseif ( 'youtube' === $provider || ( $version_id && 'youtube' === ( $versions[ $version_id ]['source_type'] ?? '' ) ) ) {
					if ( ! $version_id ) {
						return new WP_Error(
							'library_projection_caption_video_version_required',
							'Every staged YouTube video must reference its ready Library version before caption publication.',
							array(
								'status'   => 409,
								'track_id' => (int) ( $track['id'] ?? 0 ),
							)
						);
					}
					$version = $versions[ $version_id ] ?? null;
					if ( ! $version || 'youtube' !== ( $version['source_type'] ?? '' ) ) {
						return new WP_Error( 'library_projection_youtube_version_invalid', "Referenced YouTube version {$version_id} is missing or has the wrong source type.", array( 'status' => 409 ) );
					}
					$groups[ $group_key ]['videos'][ $version_id ] = array(
						'track'   => $track,
						'source'  => $source,
						'version' => $version,
					);
				}
			}
		}

		$requirements           = array();
		$desired_pairs          = array();
		$desired_logical_tracks = array();
		$bindings_table         = $this->table( 'youtube_caption_bindings' );
		$sagas_table            = $this->table( 'youtube_caption_sagas' );
		foreach ( array( $bindings_table, $sagas_table ) as $caption_table ) {
			$table_available = $this->table_exists( $caption_table );
			if ( is_wp_error( $table_available ) ) {
				return $table_available;
			}
			if ( ! $table_available ) {
				return new WP_Error( 'library_projection_caption_schema_missing', 'The Library caption binding/saga schema is not installed.', array( 'status' => 503 ) );
			}
		}

		// One batched read for every pair this build can inspect: the per-pair
		// binding/saga loops below would otherwise issue V x S tiny queries.
		$pair_ids = array();
		foreach ( $groups as $group ) {
			foreach ( (array) ( $group['videos'] ?? array() ) as $video_id => $video ) {
				foreach ( (array) ( $group['subtitles'] ?? array() ) as $subtitle_id => $subtitle ) {
					$pair_ids[ (int) $video_id . ':' . (int) $subtitle_id ] = array( (int) $video_id, (int) $subtitle_id );
				}
			}
		}
		$bindings_by_pair = array();
		$sagas_by_key     = array();
		if ( $pair_ids ) {
			$bindings = $this->pair_bindings( (string) $bindings_table, $pair_ids );
			if ( is_wp_error( $bindings ) ) {
				return $bindings;
			}
			$bindings_by_pair = $bindings;
			$sagas            = $this->revision_sagas( (string) $sagas_table, (int) $lms_course_id, (int) $lms_revision_id, array_keys( $pair_ids ) );
			if ( is_wp_error( $sagas ) ) {
				return $sagas;
			}
			$sagas_by_key = $sagas;
		}
		$youtube_codes = array();
		foreach ( $groups as $group_key => $group ) {
			foreach ( (array) ( $group['videos'] ?? array() ) as $video_id => $video ) {
				foreach ( (array) ( $group['subtitles'] ?? array() ) as $subtitle_id => $subtitle ) {
					$requirement_key = (int) $video_id . ':' . (int) $subtitle_id;
					$language        = $this->language( $subtitle['track']['language_code'] ?? $subtitle['track']['language'] ?? $subtitle['version']['language_code'] ?? 'und', 'und' );
					$video_language  = $this->language( $video['track']['language_code'] ?? $video['track']['language'] ?? $video['version']['language_code'] ?? 'und', 'und' );
					$source_original = 'main' === ( $video['track']['role'] ?? '' ) && 'und' !== $source_language && $video_language === $source_language;
					$matching_language = 'und' !== $language && $video_language === $language;
					$binding         = $bindings_by_pair[ $requirement_key ] ?? null;
					$saga            = $sagas_by_key[ $requirement_key ] ?? null;
					if ( 'primary' === $policy && ! $matching_language && ! $source_original ) {
						// A skipped optional replacement cannot protect its logical
						// predecessor: no upsert will execute to replace that caption.
						$optional_hash = $this->subtitle_content_hash( $subtitle['source'], $subtitle['version'] );
						if ( is_wp_error( $optional_hash ) ) {
							return $optional_hash;
						}
						if ( $binding && 'synced' === ( $binding['sync_status'] ?? '' ) && ! empty( $binding['youtube_caption_id'] ) && hash_equals( $optional_hash, (string) ( $binding['source_hash'] ?? '' ) ) ) {
							$desired_pairs[ $requirement_key ] = true;
						}
						++$skipped_optional_count;
						continue;
					}
					$youtube_code = $this->youtube_code( $wpdb, $language, $youtube_codes );
					if ( is_wp_error( $youtube_code ) ) {
						return $youtube_code;
					}
					if ( ! preg_match( '/^[A-Za-z0-9_-]{2,10}$/', $youtube_code ) ) {
						return new WP_Error(
							'library_projection_youtube_language_missing',
							"Language {$language} has no valid YouTube caption code in the shared registry.",
							array(
								'status'        => 409,
								'language_code' => $language,
							)
						);
					}
					// Track source_hash identifies the original-language translation
					// dependency, not this subtitle file's canonical byte digest.
					$source_hash = $this->subtitle_content_hash( $subtitle['source'], $subtitle['version'] );
					if ( is_wp_error( $source_hash ) ) {
						return $source_hash;
					}
					$timeline_group = $this->timeline_group( $subtitle['track']['timeline_group'] ?? 'original' );
					$active_complete = $binding && 'synced' === ( $binding['sync_status'] ?? '' ) && hash_equals( $source_hash, (string) ( $binding['source_hash'] ?? '' ) ) && ! empty( $binding['youtube_caption_id'] );
					$desired_pairs[ $requirement_key ] = true;
					$desired_logical_tracks[ (int) $video_id . ':' . $timeline_group . ':' . $language ] = true;
					$candidate_generation = max( 1, (int) ( $saga['candidate_generation'] ?? 1 ) );
					$candidate_name       = self::settled_name( $saga, self::candidate_name( (int) $lms_revision_id, $requirement_key, $source_hash, $candidate_generation ) );
					$candidate_complete   = $saga
						&& 'upsert' === ( $saga['operation_type'] ?? 'upsert' )
						&& ! empty( $saga['candidate_caption_id'] )
						&& hash_equals( $source_hash, (string) ( $saga['source_hash'] ?? '' ) )
						&& hash_equals( $candidate_name, (string) ( $saga['candidate_name'] ?? '' ) )
						&& 'serving' === ( $saga['provider_status'] ?? '' )
						&& in_array( $saga['saga_status'] ?? '', self::PREPARED_STATUSES, true );
					// Once immutable saga intent exists, it owns this revision's
					// outcome. A coincidentally matching active pointer must not
					// let a pending/failed candidate bypass activation/cleanup.
					$complete       = $saga ? $candidate_complete : $active_complete;
					$activated      = $saga
						? ( $candidate_complete && in_array( $saga['saga_status'] ?? '', self::ACTIVATED_STATUSES, true ) )
						: $active_complete;
					$requirements[] = array(
						'caption_delivery_policy'  => $policy,
						'priority'                 => $matching_language ? 0 : 1,
						'verification_basis'       => 'declared_timeline_group',
						'requirement_key'          => $requirement_key,
						'operation_type'           => 'upsert',
						'group'                    => $group_key,
						'item_id'                  => (int) ( $video['version']['item_id'] ?? 0 ),
						'youtube_video_version_id' => (int) $video_id,
						'youtube_video_id'         => (string) $video['version']['source_value'],
						'subtitle_version_id'      => (int) $subtitle_id,
						'subtitle_source_type'     => (string) $subtitle['version']['source_type'],
						'subtitle_source_value'    => (string) $subtitle['version']['source_value'],
						'timeline_group'           => $timeline_group,
						'language_code'            => $language,
						'youtube_code'             => $youtube_code,
						'source_hash'              => $source_hash,
						'active_binding_id'        => (int) ( $binding['id'] ?? 0 ),
						'active_caption_id'        => (string) ( $binding['youtube_caption_id'] ?? '' ),
						'active_sync_status'       => $binding['sync_status'] ?? 'missing',
						'candidate_name'           => $candidate_name,
						'candidate_generation'     => $candidate_generation,
						'saga_id'                  => (int) ( $saga['id'] ?? 0 ),
						'candidate_caption_id'     => (string) ( $saga['candidate_caption_id'] ?? '' ),
						'predecessor_binding_id'   => (int) ( $saga['predecessor_binding_id'] ?? 0 ),
						'predecessor_caption_id'   => (string) ( $saga['predecessor_caption_id'] ?? '' ),
						'saga_status'              => $saga['saga_status'] ?? ( $active_complete ? 'active' : 'missing' ),
						'provider_status'          => $saga['provider_status'] ?? ( $active_complete ? 'serving' : '' ),
						'last_error'               => $saga['last_error'] ?? null,
						'complete'                 => (bool) $complete,
						'activated'                => (bool) $activated,
					);
				}
			}
		}
		$removals = $this->managed_caption_removal_requirements(
			(int) $lms_course_id,
			(int) $lms_revision_id,
			$desired_pairs,
			$desired_logical_tracks,
			$admitted_versions,
			$youtube_codes
		);
		if ( is_wp_error( $removals ) ) {
			return $removals;
		}
		if ( 'primary' === $policy ) {
			usort(
				$requirements,
				static function ( $left, $right ) {
					$priority = $left['priority'] <=> $right['priority'];
					if ( 0 !== $priority ) {
						return $priority;
					}
					$video_order = $left['youtube_video_version_id'] <=> $right['youtube_video_version_id'];
					return 0 !== $video_order ? $video_order : ( $left['subtitle_version_id'] <=> $right['subtitle_version_id'] );
				}
			);
		}
		$pending_insertions = count(
			array_filter(
				$requirements,
				static function ( $row ) {
					return empty( $row['complete'] ) && empty( $row['candidate_caption_id'] );
				}
			)
		);
		$requirements       = array_merge( $requirements, $removals );
		return array(
			'lms_course_id'             => (int) $lms_course_id,
			'lms_revision_id'           => (int) $lms_revision_id,
			'checksum'                  => (string) $stage['checksum'],
			'complete'                  => ! array_filter(
				$requirements,
				function ( $row ) {
					return empty( $row['complete'] ); }
			),
			'activated'                 => ! array_filter(
				$requirements,
				function ( $row ) {
					return empty( $row['activated'] ); }
			),
			'caption_delivery_policy'   => $policy,
			'pending_insertion_count'   => $pending_insertions,
			'estimated_insertion_units' => 400 * $pending_insertions,
			'quota_estimate_basis'      => 'caption_insertions_only_excludes_other_requests',
			'skipped_optional_count'    => $skipped_optional_count,
			'requirements'              => $requirements,
		);
	}

	/**
	 * Read the bindings of many pairs in one query.
	 *
	 * @param string                              $table   Canonical binding table.
	 * @param array<string,array{0:int,1:int}>     $pair_ids Pair key to version IDs.
	 * @return array<string,RawRecord>|WP_Error
	 */
	private function pair_bindings( $table, array $pair_ids ) {
		global $wpdb;
		$conditions = array();
		$parameters = array( $table );
		foreach ( $pair_ids as $pair ) {
			$conditions[] = '(youtube_video_version_id = %d AND subtitle_version_id = %d)';
			$parameters[] = (int) $pair[0];
			$parameters[] = (int) $pair[1];
		}
		$read = Free_Library_Db_Result::rows(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE ' . implode( ' OR ', $conditions ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every condition is a prepared typed placeholder.
				$parameters
			)
		);
		if ( $read->is_error() ) {
			return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not read the active caption binding.' );
		}
		$result = array();
		foreach ( $read->is_ok() ? (array) $read->payload() : array() as $row ) {
			if ( ! is_array( $row ) ) {
				return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not read the active caption binding.' );
			}
			$key = (int) ( $row['youtube_video_version_id'] ?? 0 ) . ':' . (int) ( $row['subtitle_version_id'] ?? 0 );
			if ( ! isset( $pair_ids[ $key ] ) || isset( $result[ $key ] ) ) {
				return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not read the active caption binding.' );
			}
			$result[ $key ] = $row;
		}
		return $result;
	}

	/**
	 * Read the sagas of many requirement keys in one query.
	 *
	 * @param string          $table       Canonical saga table.
	 * @param int             $course_id   Course identity.
	 * @param int             $revision_id Revision identity.
	 * @param array<int,string> $keys       Requirement keys.
	 * @return array<string,RawRecord>|WP_Error
	 */
	private function revision_sagas( $table, $course_id, $revision_id, array $keys ) {
		global $wpdb;
		if ( ! $keys ) {
			return array();
		}
		$parameters = array_merge( array( $table, (int) $course_id, (int) $revision_id ), array_values( $keys ) );
		$read       = Free_Library_Db_Result::rows(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE lms_course_id = %d AND lms_revision_id = %d AND requirement_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Keys are prepared string placeholders.
				$parameters
			)
		);
		if ( $read->is_error() ) {
			return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not read the caption saga.' );
		}
		$result = array();
		foreach ( $read->is_ok() ? (array) $read->payload() : array() as $row ) {
			if ( ! is_array( $row ) ) {
				return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not read the caption saga.' );
			}
			$key = (string) ( $row['requirement_key'] ?? '' );
			if ( '' === $key || ! in_array( $key, $keys, true ) || isset( $result[ $key ] ) ) {
				return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not read the caption saga.' );
			}
			$result[ $key ] = $row;
		}
		return $result;
	}

	/**
	 * Describe active, saga-owned caption bindings that the candidate no
	 * longer contains. Manual/untracked YouTube captions cannot appear here:
	 * ownership requires an earlier committed host saga whose candidate ID is
	 * still the active managed binding.
	 *
	 * @param int                       $course_id Course identity.
	 * @param int                       $revision_id Revision identity.
	 * @param array<string,true>        $desired_pairs Desired version pairs.
	 * @param array<string,true>        $desired_logical_tracks Desired logical tracks.
	 * @param array<int,RawRecord>|null $admitted_versions Retained candidate version records.
	 * @param array<string,string>      $youtube_codes Build-local language code cache.
	 * @return list<RawRecord>|WP_Error
	 */
	private function managed_caption_removal_requirements( $course_id, $revision_id, array $desired_pairs, array $desired_logical_tracks, $admitted_versions = null, array $youtube_codes = array() ) {
		global $wpdb;
		$bindings = $this->table( 'youtube_caption_bindings' );
		$sagas    = $this->table( 'youtube_caption_sagas' );
		$versions = $this->table( 'item_versions' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding, saga, and version tables are fixed canonical mappings; course ID is a typed placeholder.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT b.*, video.source_value AS youtube_video_id,
                    subtitle.source_type AS subtitle_source_type,
                    subtitle.source_value AS subtitle_source_value,
                    subtitle.timeline_group, subtitle.language_code
             FROM {$bindings} b
             INNER JOIN {$sagas} owner
                ON owner.lms_course_id = %d
               AND owner.operation_type = 'upsert'
               AND owner.youtube_video_version_id = b.youtube_video_version_id
               AND owner.subtitle_version_id = b.subtitle_version_id
               AND owner.candidate_caption_id = b.youtube_caption_id
               AND owner.saga_status IN ('committed','finalized')
             LEFT JOIN {$versions} video ON video.id = b.youtube_video_version_id
             LEFT JOIN {$versions} subtitle ON subtitle.id = b.subtitle_version_id
             WHERE b.sync_status = 'synced'
               AND b.youtube_caption_id IS NOT NULL
               AND b.youtube_caption_id <> ''
             ORDER BY b.id ASC",
				(int) $course_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_caption_removal_read_failed', 'Could not inspect active managed caption bindings.' );
		}

		// Compatibility: bindings created by the pre-saga host caption worker
		// are still managed, but have no owner saga. Restrict them to pairs in
		// this course's previously promoted immutable projection.
		$seen_pairs = array();
		foreach ( (array) $rows as $row ) {
			$seen_pairs[ (int) $row['youtube_video_version_id'] . ':' . (int) $row['subtitle_version_id'] ] = true;
		}
		$previous_pairs = $this->previous_projection_caption_pairs( (int) $course_id, (int) $revision_id );
		if ( is_wp_error( $previous_pairs ) ) {
			return $previous_pairs;
		}
		if ( null !== $admitted_versions ) {
			$historical_ids = array();
			foreach ( array_merge( $rows, array_values( $previous_pairs ) ) as $pair ) {
				foreach ( array( 'youtube_video_version_id', 'subtitle_version_id' ) as $field ) {
					$id = (int) ( $pair[ $field ] ?? 0 );
					if ( $id && ! isset( $admitted_versions[ $id ] ) ) {
						$historical_ids[] = $id;
					}
				}
			}
			$historical_versions = $this->versions( $historical_ids, true );
			if ( is_wp_error( $historical_versions ) ) {
				return $historical_versions;
			}
			$retained_versions = $admitted_versions + $historical_versions;
			// Joined rows may belong to an older consistent snapshot. Only
			// retained canonical records supply historical version metadata.
			foreach ( $rows as &$row ) {
				$video                        = $retained_versions[ (int) $row['youtube_video_version_id'] ] ?? array();
				$subtitle                     = $retained_versions[ (int) $row['subtitle_version_id'] ] ?? array();
				$row['youtube_video_id']      = $video['source_value'] ?? '';
				$row['subtitle_source_type']  = $subtitle['source_type'] ?? '';
				$row['subtitle_source_value'] = $subtitle['source_value'] ?? '';
				$row['timeline_group']        = $subtitle['timeline_group'] ?? null;
				$row['language_code']         = $subtitle['language_code'] ?? null;
			}
			unset( $row );
		}
		foreach ( $previous_pairs as $pair_key => $pair ) {
			if ( isset( $seen_pairs[ $pair_key ] ) ) {
				continue;
			}
			$binding = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; both version IDs are typed placeholders.
					"SELECT * FROM {$bindings} WHERE youtube_video_version_id = %d AND subtitle_version_id = %d",
					(int) $pair['youtube_video_version_id'],
					(int) $pair['subtitle_version_id']
				),
				ARRAY_A
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_caption_removal_read_failed', 'Could not inspect active managed caption bindings.' );
			}
			if ( ! $binding || 'synced' !== ( $binding['sync_status'] ?? '' ) || empty( $binding['youtube_caption_id'] ) ) {
				continue;
			}
			$version_rows = null === $admitted_versions
				? $this->versions( array( (int) $pair['youtube_video_version_id'], (int) $pair['subtitle_version_id'] ) )
				: $retained_versions;
			if ( is_wp_error( $version_rows ) ) {
				return $version_rows;
			}
			$video                   = $version_rows[ (int) $pair['youtube_video_version_id'] ] ?? array();
			$subtitle                = $version_rows[ (int) $pair['subtitle_version_id'] ] ?? array();
			$rows[]                  = array_merge(
				$binding,
				array(
					'youtube_video_id'      => $video['source_value'] ?? '',
					'subtitle_source_type'  => $subtitle['source_type'] ?? '',
					'subtitle_source_value' => $subtitle['source_value'] ?? '',
					'timeline_group'        => $subtitle['timeline_group'] ?? $pair['timeline_group'],
					'language_code'         => $subtitle['language_code'] ?? $pair['language_code'],
				)
			);
			$seen_pairs[ $pair_key ] = true;
		}

		$removal_keys = array();
		foreach ( (array) $rows as $binding ) {
			$removal_binding_id = (int) ( $binding['id'] ?? 0 );
			if ( $removal_binding_id > 0 ) {
				$removal_keys[ 'remove:' . $removal_binding_id ] = true;
			}
		}
		$removal_sagas = $this->revision_sagas( (string) $sagas, (int) $course_id, (int) $revision_id, array_keys( $removal_keys ) );
		if ( is_wp_error( $removal_sagas ) ) {
			return $removal_sagas;
		}
		$requirements = array();
		foreach ( (array) $rows as $binding ) {
			$video_version_id    = (int) ( $binding['youtube_video_version_id'] ?? 0 );
			$subtitle_version_id = (int) ( $binding['subtitle_version_id'] ?? 0 );
			$pair_key            = $video_version_id . ':' . $subtitle_version_id;
			$timeline            = $this->timeline_group( $binding['timeline_group'] ?? 'original' );
			$language            = $this->language( $binding['language_code'] ?? 'und', 'und' );
			if ( isset( $desired_pairs[ $pair_key ] ) || isset( $desired_logical_tracks[ $video_version_id . ':' . $timeline . ':' . $language ] ) ) {
				continue;
			}

			$binding_id = (int) ( $binding['id'] ?? 0 );
			$caption_id = (string) ( $binding['youtube_caption_id'] ?? '' );
			if ( ! $binding_id || ! $video_version_id || ! $subtitle_version_id || '' === $caption_id ) {
				continue;
			}
			$requirement_key = 'remove:' . $binding_id;
			$source_hash     = (string) ( $binding['source_hash'] ?? '' );
			if ( ! preg_match( '/^[a-f0-9]{64}$/', $source_hash ) ) {
				$source_hash = hash( 'sha256', 'remove:' . $caption_id );
			}
			$saga           = $removal_sagas[ $requirement_key ] ?? null;
			$generation     = max( 1, (int) ( $saga['candidate_generation'] ?? 1 ) );
			$candidate_name = self::settled_name( $saga, self::candidate_name( (int) $revision_id, $requirement_key, $source_hash, $generation ) );
			$intent_matches = $saga
				&& 'remove' === ( $saga['operation_type'] ?? '' )
				&& (int) ( $saga['predecessor_binding_id'] ?? 0 ) === $binding_id
				&& hash_equals( $caption_id, (string) ( $saga['predecessor_caption_id'] ?? '' ) )
				&& hash_equals( $source_hash, (string) ( $saga['source_hash'] ?? '' ) )
				&& hash_equals( $candidate_name, (string) ( $saga['candidate_name'] ?? '' ) );
			$complete       = $intent_matches && in_array( $saga['saga_status'] ?? '', self::PREPARED_STATUSES, true );
			$youtube_code   = $this->youtube_code( $wpdb, $language, $youtube_codes );
			if ( is_wp_error( $youtube_code ) ) {
				return $youtube_code;
			}
			if ( ! preg_match( '/^[A-Za-z0-9_-]{2,10}$/', $youtube_code ) ) {
				$youtube_code = 'und';
			}
			$requirements[] = array(
				'requirement_key'          => $requirement_key,
				'operation_type'           => 'remove',
				'group'                    => 'removal:' . $binding_id,
				'item_id'                  => (int) ( $binding['item_id'] ?? 0 ),
				'youtube_video_version_id' => $video_version_id,
				'youtube_video_id'         => (string) ( $binding['youtube_video_id'] ?? '' ),
				'subtitle_version_id'      => $subtitle_version_id,
				'subtitle_source_type'     => (string) ( $binding['subtitle_source_type'] ?? '' ),
				'subtitle_source_value'    => (string) ( $binding['subtitle_source_value'] ?? '' ),
				'timeline_group'           => $timeline,
				'language_code'            => $language,
				'youtube_code'             => $youtube_code,
				'source_hash'              => $source_hash,
				'active_binding_id'        => $binding_id,
				'active_caption_id'        => $caption_id,
				'active_sync_status'       => (string) ( $binding['sync_status'] ?? '' ),
				'candidate_name'           => $candidate_name,
				'candidate_generation'     => $generation,
				'saga_id'                  => (int) ( $saga['id'] ?? 0 ),
				'candidate_caption_id'     => '',
				'predecessor_binding_id'   => $binding_id,
				'predecessor_caption_id'   => $caption_id,
				'saga_status'              => $saga['saga_status'] ?? 'missing',
				'provider_status'          => $saga['provider_status'] ?? 'serving',
				'last_error'               => $saga['last_error'] ?? null,
				'complete'                 => (bool) $complete,
				'activated'                => (bool) $complete,
			);
		}
		return $requirements;
	}

	/**
	 * Read the prior immutable projection and construct its caption pair map.
	 *
	 * @param int $course_id Course identity.
	 * @param int $revision_id Revision identity.
	 * @return array<string,array{youtube_video_version_id:int,subtitle_version_id:int,timeline_group:string,language_code:string}>|WP_Error
	 */
	private function previous_projection_caption_pairs( $course_id, $revision_id ) {
		global $wpdb;
		$table = $this->table( 'lms_projection_revisions' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course and revision IDs are typed placeholders.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT payload FROM {$table}
             WHERE lms_course_id = %d AND lms_revision_id <> %d AND projection_state = 'promoted'
             ORDER BY lms_revision_id DESC LIMIT 1",
				(int) $course_id,
				(int) $revision_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_caption_previous_read_failed', 'Could not inspect the previously promoted caption contract.' );
			}
			return array();
		}
		$payload = json_decode( (string) ( $row['payload'] ?? '' ), true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'library_projection_caption_previous_payload_invalid', 'The previously promoted caption contract is not valid JSON.', array( 'status' => 409 ) );
		}

		$groups = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) ) {
				continue;
			}
			$role = sanitize_key( $track['role'] ?? '' );
			if ( ! in_array( $role, array( 'main', 'dub', 'subtitle' ), true ) ) {
				continue;
			}
			$timeline = $this->timeline_group( $track['timeline_group'] ?? 'original' );
			$group    = sanitize_key( $track['entity_type'] ?? '' ) . ':' . (int) ( $track['entity_id'] ?? 0 ) . ':' . $timeline;
			foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
				if ( 'ready' !== ( $source['readiness_status'] ?? '' ) || empty( $source['library_version_id'] ) ) {
					continue;
				}
				$version_id = (int) $source['library_version_id'];
				if ( 'subtitle' === $role ) {
					$groups[ $group ]['subtitles'][ $version_id ] = array(
						'id'             => $version_id,
						'timeline_group' => $timeline,
						'language_code'  => $this->language( $track['language_code'] ?? $track['language'] ?? 'und', 'und' ),
					);
				} else {
					$groups[ $group ]['videos'][ $version_id ] = $version_id;
				}
			}
		}
		$pairs = array();
		foreach ( $groups as $group ) {
			foreach ( (array) ( $group['videos'] ?? array() ) as $video_id ) {
				foreach ( (array) ( $group['subtitles'] ?? array() ) as $subtitle ) {
					$key         = (int) $video_id . ':' . (int) $subtitle['id'];
					$pairs[ $key ] = array(
						'youtube_video_version_id' => (int) $video_id,
						'subtitle_version_id'      => (int) $subtitle['id'],
						'timeline_group'           => $subtitle['timeline_group'],
						'language_code'            => $subtitle['language_code'],
					);
				}
			}
		}
		return $pairs;
	}

	/**
	 * Resolve one language's YouTube caption code once per build.
	 *
	 * @param object               $wpdb Native database owner.
	 * @param string               $language Canonical language code.
	 * @param array<string,string> $cache Build-local code cache.
	 * @return string|WP_Error
	 */
	public function youtube_code( $wpdb, $language, array &$cache ) {
		if ( ! array_key_exists( $language, $cache ) ) {
			$table = $this->table( 'content_languages' );
			if ( ! $table ) {
				return $this->database_error( 'library_projection_caption_language_read_failed', 'Could not read the caption language mapping.' );
			}
			$code = $wpdb->get_var( $wpdb->prepare( 'SELECT youtube_code FROM %i WHERE language_code = %s', $table, $language ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_caption_language_read_failed', 'Could not read the caption language mapping.' );
			}
			$cache[ $language ] = (string) $code;
		}
		return $cache[ $language ];
	}

	/**
	 * Construct the deterministic candidate name for a revision and generation.
	 *
	 * @param int    $revision_id Revision identity.
	 * @param string $requirement_key Requirement key.
	 * @param string $source_hash Source hash.
	 * @param int    $generation Generation.
	 * @return string
	 */
	public static function candidate_name( $revision_id, $requirement_key, $source_hash, $generation = 1 ) {
		$environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : ( defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : 'production' );
		$environment = sanitize_key( $environment );
		$environment = $environment ? $environment : 'production';
		$site_id     = function_exists( 'get_current_blog_id' ) ? max( 1, (int) get_current_blog_id() ) : 1;
		$requirement = preg_replace( '/[^A-Za-z0-9_-]/', '-', (string) $requirement_key );
		$retry       = max( 1, (int) $generation ) > 1 ? ' retry-' . max( 1, (int) $generation ) : '';
		$name        = sprintf( '%s %s site-%d revision-%d%s %s %s', self::CANDIDATE_LABEL, $environment, $site_id, (int) $revision_id, $retry, $requirement, substr( (string) $source_hash, 0, 24 ) );
		return substr( $name, 0, 150 );
	}

	/**
	 * The name a caption keeps. Older names begin with what the Library was called on the site at the time, and
	 * YouTube has them so. One that says the same after that word is still this caption's name.
	 *
	 * @param array<array-key,mixed>|null $saga Stored work on the caption, if there is any.
	 * @param string                      $name The name it would get today.
	 * @return string
	 */
	private static function settled_name( ?array $saga, string $name ): string {
		$stored = (string) ( $saga['candidate_name'] ?? '' );
		return str_ends_with( $stored, substr( $name, strlen( self::CANDIDATE_LABEL ) ) ) ? $stored : $name;
	}

	/**
	 * Read canonical versions through the injected owner reader.
	 *
	 * The projection service owns the reader: it proves the native row count
	 * and diagnostics, retains rows with FOR UPDATE inside the promotion
	 * transaction, and refuses a lost staging scope. The contract never
	 * opens its own version read.
	 *
	 * @param array<array-key,int> $ids Requested identities.
	 * @param bool                 $for_update Whether the caller's transaction must retain current rows.
	 * @return array<int,RawRecord>|WP_Error
	 */
	private function versions( array $ids, $for_update = false ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$reader = $this->dependencies['versions'] ?? null;
		if ( ! is_callable( $reader ) ) {
			return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
		}
		try {
			$rows = call_user_func( $reader, $ids, (bool) $for_update );
		} catch ( Throwable $error ) {
			return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
		}
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return $rows;
	}

	/**
	 * Inspect whether the supplied canonical table mapping exists.
	 *
	 * Only a positive answer is memoised for the instance's life; a missing
	 * table may be installed later in the same request.
	 *
	 * @param string|null $table Table.
	 * @return bool|WP_Error
	 */
	private function table_exists( $table ) {
		global $wpdb;
		if ( ! $table ) {
			return false;
		}
		if ( isset( $this->table_exists_memo[ (string) $table ] ) ) {
			return true;
		}
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( (string) $table ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_schema_read_failed', 'Could not verify the Library projection schema.' );
		}
		if ( $found === $table ) {
			$this->table_exists_memo[ (string) $table ] = true;
			return true;
		}
		return false;
	}

	/**
	 * Cast each supplied array entry to a record and reindex the result.
	 *
	 * @param mixed $rows Rows.
	 * @return list<RawRecord>
	 */
	private function rows( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_values(
			array_map(
				function ( $row ) {
					return (array) $row;
				},
				$rows
			)
		);
	}

	/**
	 * Normalize a raw language value with the supplied fallback.
	 *
	 * @param mixed  $language Language.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private function language( $language, $fallback ) {
		$normalized = function_exists( 'free_library_normalize_language_code' ) ? free_library_normalize_language_code( $language, $fallback ) : strtolower( trim( (string) $language ) );
		return $normalized ? $normalized : $fallback;
	}

	/**
	 * Normalize one timeline key with the established falsey-value fallback.
	 *
	 * @param mixed $value Raw timeline value passed to WordPress sanitization.
	 * @return string Sanitized key or the original timeline default.
	 */
	private function timeline_group( $value ) {
		$normalized = sanitize_key( $value );
		return $normalized ? $normalized : 'original';
	}

	/**
	 * Resolve the immutable physical-file digest, never a translation dependency.
	 *
	 * @param array<array-key,mixed> $source Source.
	 * @param array<array-key,mixed> $version Version.
	 * @return string|WP_Error
	 */
	private function subtitle_content_hash( array $source, array $version ) {
		return Free_Library_LMS_Caption_WebVTT::content_hash( $source, $version );
	}

	/**
	 * Build a finite database failure with the supplied code and message.
	 *
	 * @param string $code Code.
	 * @param string $fallback Fallback.
	 * @return WP_Error
	 */
	private function database_error( $code, $fallback ) {
		return new WP_Error( $code, $fallback, array( 'status' => 500 ) );
	}
}
