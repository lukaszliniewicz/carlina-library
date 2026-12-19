<?php
/**
 * Free Library translation review: review intent validation and handlers.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Review intent validation and handlers */
final class Free_Library_Translation_Review_Intents {

	/** The keys each intent's body may carry (review-v1.md section 7.4). */
	private const BODY_KEYS = array(
		'save'          => array( 'revision', 'passages', 'note', 'replace_person_version', 'worker' ),
		'mark_reviewed' => array( 'revision', 'note' ),
		'submit'        => array( 'revision', 'passages', 'note' ),
		'publish'       => array( 'revision', 'passages', 'note', 'as', 'check', 'replace_person_version', 'worker' ),
		'check'         => array( 'version', 'doubts', 'note', 'worker' ),
		'accept'        => array( 'revision', 'passages', 'note' ),
		'return'        => array( 'revision', 'note' ),
		'withdraw'      => array( 'revision', 'note', 'replace_person_version' ),
		'discard'       => array( 'revision', 'note' ),
	);

	/** The result each intent answers with. */
	private const RESULTS = array(
		'save'          => 'saved',
		'mark_reviewed' => 'confirmed',
		'submit'        => 'handed_in',
		'publish'       => 'published',
		'check'         => 'checked',
		'accept'        => 'accepted',
		'return'        => 'returned',
		'withdraw'      => 'withdrawn',
		'discard'       => 'discarded',
		'restore'       => 'restored',
	);

	/**
	 * Whether a value is a list of 0 to 200 unique passage keys.
	 * @param mixed $doubts
	 */
	private static function valid_doubts( $doubts ): bool {
		if ( ! is_array( $doubts ) || ! array_is_list( $doubts ) || count( $doubts ) > 200 || count( array_unique( $doubts, SORT_REGULAR ) ) !== count( $doubts ) ) {
			return false;
		}
		foreach ( $doubts as $key ) {
			if ( ! is_string( $key ) || 1 !== preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read and check a body against review-v1.md section 7.4.
	 *
	 * @param mixed $body Decoded JSON.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function parse_body( $body ) {
		if ( ! is_array( $body ) || ( array() !== $body && array_is_list( $body ) ) ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'body' ) );
		}
		$intent = $body['intent'] ?? null;
		if ( ! is_string( $intent ) || ! isset( self::BODY_KEYS[ $intent ] ) ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'intent' ) );
		}
		$allowed = array_merge( array( 'language', 'intent', 'source_hash' ), self::BODY_KEYS[ $intent ] );
		$bad = array();
		foreach ( array_keys( $body ) as $key ) {
			if ( ! in_array( (string) $key, $allowed, true ) ) {
				$bad[] = (string) $key;
			}
		}
		$required = array( 'language', 'source_hash', 'check' === $intent ? 'version' : 'revision' );
		if ( 'publish' === $intent ) {
			$required[] = 'as';
		}
		if ( 'save' === $intent ) {
			$required[] = 'passages';
		}
		if ( 'check' === $intent ) {
			$required[] = 'doubts';
		}
		if ( 'return' === $intent ) {
			$required[] = 'note';
		}
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $body ) ) {
				$bad[] = $key;
			}
		}
		$text = static fn( $value, int $max ): bool => is_string( $value ) && 1 === preg_match( '//u', $value ) && ( ! function_exists( 'mb_strlen' ) || mb_strlen( $value ) <= $max );
		if ( isset( $body['language'] ) && ! is_string( $body['language'] ) ) {
			$bad[] = 'language';
		}
		if ( isset( $body['source_hash'] ) && ( ! is_string( $body['source_hash'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $body['source_hash'] ) ) ) {
			$bad[] = 'source_hash';
		}
		if ( array_key_exists( 'revision', $body ) && ( ! is_int( $body['revision'] ) || $body['revision'] < 0 ) ) {
			$bad[] = 'revision';
		}
		if ( array_key_exists( 'version', $body ) && ( ! is_int( $body['version'] ) || $body['version'] < 1 ) ) {
			$bad[] = 'version';
		}
		if ( array_key_exists( 'note', $body ) && ( ! $text( $body['note'], 2000 ) || ( 'return' === $intent && '' === trim( (string) $body['note'] ) ) ) ) {
			$bad[] = 'note';
		}
		if ( array_key_exists( 'as', $body ) && ! in_array( $body['as'], array( 'person', 'model' ), true ) ) {
			$bad[] = 'as';
		}
		if ( 'publish' === $intent && 'person' === (string) ( $body['as'] ?? '' ) && array_key_exists( 'replace_person_version', $body ) ) {
			$bad[] = 'replace_person_version';
		}
		if ( array_key_exists( 'replace_person_version', $body ) && ! is_bool( $body['replace_person_version'] ) ) {
			$bad[] = 'replace_person_version';
		}
		if ( array_key_exists( 'worker', $body ) && ( ! is_string( $body['worker'] ) || 1 !== preg_match( '~' . Free_Library_Translation_Review_Provider::WORKER_PATTERN . '~D', $body['worker'] ) ) ) {
			$bad[] = 'worker';
		}
		if ( array_key_exists( 'check', $body ) ) {
			if ( 'publish' !== $intent || 'model' !== (string) ( $body['as'] ?? '' ) ) {
				$bad[] = 'check';
			} elseif ( ! is_array( $body['check'] ) || array() !== array_diff( array_keys( $body['check'] ), array( 'note', 'doubts' ) ) || ( isset( $body['check']['note'] ) && ! $text( $body['check']['note'], 2000 ) ) || ( isset( $body['check']['doubts'] ) && ! self::valid_doubts( $body['check']['doubts'] ) ) || ! isset( $body['check']['doubts'] ) ) {
				$bad[] = 'check';
			}
		}
		if ( array_key_exists( 'doubts', $body ) && ! self::valid_doubts( $body['doubts'] ) ) {
			$bad[] = 'doubts';
		}
		if ( array_key_exists( 'passages', $body ) ) {
			$passages = $body['passages'];
			$min = 'save' === $intent ? 1 : 0;
			$valid = is_array( $passages ) && array_is_list( $passages ) && count( $passages ) >= $min && count( $passages ) <= 500;
			$seen = array();
			if ( $valid ) {
				foreach ( $passages as $passage ) {
					if ( ! is_array( $passage ) || array() !== array_diff( array_keys( $passage ), array( 'key', 'fingerprint', 'text' ) ) || 3 !== count( $passage )
						|| ! is_string( $passage['key'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $passage['key'] )
						|| ! is_string( $passage['fingerprint'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{16,64}$/D', $passage['fingerprint'] )
						|| ! is_string( $passage['text'] ?? null ) || ( function_exists( 'mb_strlen' ) ? mb_strlen( $passage['text'] ) : strlen( $passage['text'] ) ) > 65536 || isset( $seen[ $passage['key'] ] )
					) {
						$valid = false;
						break;
					}
					$seen[ $passage['key'] ] = true;
				}
			}
			if ( ! $valid ) {
				$bad[] = 'passages';
			}
		}
		return array() === $bad ? $body : Free_Library_Translation_Review_Provider::invalid( array_values( array_unique( $bad ) ) );
	}

	/**
	 * The item descriptor the helper is asked about.
	 * @param array{kind:string,id:int} $parsed
	 * @param list<array{ref:string,label:string}> $within
	 * @return array{language:string,owner:string,kind:string,ref:string,within:list<string>}
	 */
	public static function descriptor( array $parsed, string $language, array $within ): array {
		return array(
			'language' => $language,
			'owner'    => Free_Library_Translation_Review_Provider::OWNER,
			'kind'     => $parsed['kind'],
			'ref'      => Free_Library_Translation_Review_Provider::ref_of( $parsed['kind'], $parsed['id'] ),
			'within'   => Free_Library_Translation_Review_Queue::within_refs_of( $within ),
		);
	}

	/**
	 * Whether the caller may accept a hand-in, as the person rule allows.
	 * @param array{kind:string,id:int} $parsed
	 * @param list<array{ref:string,label:string}> $within
	 */
	private static function may_accept( array $parsed, string $language, array $within, bool $person ): bool {
		$staff = Free_Library_Translation_Review_Provider::is_staff();
		if ( ! $person && ! $staff ) {
			return false;
		}
		if ( $staff ) {
			return true;
		}
		Free_Library_Translation_Review_Provider::load_helper();
		return class_exists( 'IARF_Translation_Review_V1', false )
			&& true === IARF_Translation_Review_V1::can( (int) get_current_user_id(), 'accept', self::descriptor( $parsed, $language, $within ) );
	}

	/**
	 * The authorisation of one intent: the person rule, the grant or staff capability.
	 *
	 * @param array<string,mixed>|null $loc Localization row.
	 * @return bool|string True, or the refusal code to answer.
	 * @param array{kind:string,id:int} $parsed
	 * @param list<array{ref:string,label:string}> $within
	 */
	public static function gate( string $intent, string $as, array $parsed, string $language, bool $person, ?array $loc, array $within ) {
		$item = self::descriptor( $parsed, $language, $within );
		$user_id = (int) get_current_user_id();
		$staff = Free_Library_Translation_Review_Provider::is_staff( $user_id );
		Free_Library_Translation_Review_Provider::load_helper();
		$authorised = static function ( string $action ) use ( $item, $staff, $user_id ): bool {
			return $staff || ( class_exists( 'IARF_Translation_Review_V1', false ) && true === IARF_Translation_Review_V1::can( $user_id, $action, $item ) );
		};
		$personal = array(
			'mark_reviewed' => 'confirm',
			'submit'        => 'submit',
			'accept'        => 'accept',
			'return'        => 'accept',
		);
		if ( isset( $personal[ $intent ] ) || ( 'publish' === $intent && 'person' === $as ) ) {
			$action = $personal[ $intent ] ?? 'publish';
			if ( $person ) {
				return $authorised( $action ) ? true : 'review_forbidden';
			}
			return $staff ? true : 'review_requires_person';
		}
		if ( 'save' === $intent ) {
			if ( $person ) {
				return $authorised( 'save' ) ? true : 'review_forbidden';
			}
			return $staff ? true : 'review_requires_person';
		}
		if ( 'discard' === $intent ) {
			if ( null === $loc ) {
				return true;
			}
			$model = 'model' === (string) ( $loc['working_written_as'] ?? '' );
			$own = (int) ( $loc['translator_id'] ?? 0 ) === $user_id;
			if ( $person ) {
				return $authorised( 'save' ) && ( $model || $own ) ? true : 'review_forbidden';
			}
			return $staff && $model ? true : ( $staff ? 'review_forbidden' : 'review_requires_person' );
		}
		if ( $staff ) {
			return true;
		}
		return $person ? 'review_forbidden' : 'review_requires_person';
	}

	/**
	 * A refusal with the item as it now is and the passages the caller sent.
	 * @param array<string,mixed> $context
	 * @param list<array<string,mixed>> $passages
	 * @param array<string,mixed> $more
	 */
	public static function refuse_with( string $code, string $message, array $context, array $passages = array(), array $more = array() ): WP_Error {
		$data = $more;
		if ( array() !== $passages ) {
			$data['passages'] = $passages;
		}
		if ( isset( $context['ref'] ) ) {
			$item = Free_Library_Translation_Review_Item_View::build_item( (string) $context['ref'], (string) $context['language'], array( 'passages' => 'none' ) );
			if ( is_array( $item ) ) {
				$data['item'] = $item;
			}
		}
		return Free_Library_Translation_Review_Provider::fail( $code, $message, $data );
	}

	/**
	 * The sent passages echoed where their fingerprints place them now.
	 * @param array<string,array{label:string,format:string,source:string,fingerprint:string}> $english
	 * @param list<array<string,mixed>> $sent
	 * @return list<array{key:string,reason:string,text:string|null,placed:string|null}>
	 */
	private static function echo_sent( array $english, array $sent ): array {
		$by_fp = array();
		foreach ( $english as $key => $passage ) {
			$by_fp[ (string) $passage['fingerprint'] ][] = (string) $key;
		}
		$out = array();
		foreach ( $sent as $passage ) {
			$match = $by_fp[ (string) ( $passage['fingerprint'] ?? '' ) ] ?? array();
			$where = 1 === count( $match ) ? $match[0] : null;
			$out[] = array(
				'key'    => (string) ( $passage['key'] ?? '' ),
				'reason' => null === $where ? 'source_changed' : 'moved',
				'text'   => isset( $passage['text'] ) && is_string( $passage['text'] ) ? $passage['text'] : null,
				'placed' => $where,
			);
		}
		return $out;
	}

	/**
	 * The key a fingerprint belongs to now, or null.
	 * @param array<string,array{label:string,format:string,source:string,fingerprint:string}> $english
	 */
	private static function key_for_fingerprint( array $english, string $fingerprint ): ?string {
		foreach ( $english as $key => $passage ) {
			if ( hash_equals( (string) $passage['fingerprint'], $fingerprint ) ) {
				return (string) $key;
			}
		}
		return null;
	}

	/** Validate one passage text against its format (review-v1.md section 8). */
	public static function text_reason( string $format, string $source, string $text, string $key ): ?string {
		Free_Library_Translation_Review_Provider::load_translation_contract();
		$problem = null;
		if ( class_exists( 'IARF_Translation_Contract_V1', false ) ) {
			try {
				$problem = IARF_Translation_Contract_V1::unit_problem( $format, $text );
			} catch ( Throwable $error ) {
				unset( $error );
				$problem = 'control';
			}
			$map = array(
				'control' => 'invalid_text',
				'empty'   => 'empty',
				'markup'  => 'not_plain',
				'entity'  => 'not_plain',
				'too_long' => 'too_long',
			);
			if ( null !== $problem && isset( $map[ $problem ] ) ) {
				return $map[ $problem ];
			}
			if ( null !== $problem ) {
				return 'invalid_text';
			}
		} else {
			if ( 1 !== preg_match( '//u', $text ) ) {
				return 'invalid_text';
			}
			if ( '' === trim( $text ) ) {
				return 'empty';
			}
			if ( ( 'plain' === $format || 'text' === $format ) && 1 === preg_match( '/<(?:[A-Za-z][^<>]*>|\/[A-Za-z]|!--|![A-Za-z]|\?)/', $text ) ) {
				return 'not_plain';
			}
		}
		if ( 'html' === $format
			&& class_exists( 'IARF_Translation_Contract_V1', false )
		) {
			try {
				if ( 'skeleton' === IARF_Translation_Contract_V1::markup_problem( $source, $text ) ) {
					return 'markup_changed';
				}
			} catch ( Throwable $error ) {
				unset( $error );
				return 'invalid_text';
			}
		}
		if ( 'title' === $key && Free_Library_Translation_Review_Provider::codepoints( $text ) > 500 ) {
			return 'too_long';
		}
		return null;
	}

	/**
	 * Place the sent passages over the English, refusing every passage that cannot be accepted.
	 *
	 * @param array<string,array{label:string,format:string,source:string,fingerprint:string}> $english English passages.
	 * @param list<array<string,mixed>> $sent Sent passages.
	 * @return array{placed:array<string,string>,refused:list<array<string,mixed>>}
	 */
	private static function place_passages( array $english, array $sent ): array {
		$placed = array();
		$refused = array();
		foreach ( $sent as $passage ) {
			$key = (string) ( $passage['key'] ?? '' );
			$text = (string) ( $passage['text'] ?? '' );
			$fingerprint = (string) ( $passage['fingerprint'] ?? '' );
			if ( ! isset( $english[ $key ] ) ) {
				$refused[] = array(
					'key'    => $key,
					'reason' => 'unknown_passage',
					'text'   => $text,
					'placed' => self::key_for_fingerprint( $english, $fingerprint ),
				);
				continue;
			}
			if ( ! hash_equals( (string) $english[ $key ]['fingerprint'], $fingerprint ) ) {
				$refused[] = array(
					'key'    => $key,
					'reason' => 'source_changed',
					'text'   => $text,
					'placed' => self::key_for_fingerprint( $english, $fingerprint ),
				);
				continue;
			}
			$reason = self::text_reason( (string) $english[ $key ]['format'], (string) $english[ $key ]['source'], $text, $key );
			if ( null !== $reason ) {
				$refused[] = array(
					'key'    => $key,
					'reason' => $reason,
					'text'   => $text,
					'placed' => $key,
				);
				continue;
			}
			$placed[ $key ] = $text;
		}
		return array(
			'placed'  => $placed,
			'refused' => $refused,
		);
	}

	/**
	 * Turn a service refusal into the contract's (review-v1.md section 9).
	 * @param array<string,mixed> $context
	 * @return WP_Error
	 */
	public static function map_error( WP_Error $error, array $context ) {
		$code = (string) $error->get_error_code();
		$data = is_array( $error->get_error_data() ) ? $error->get_error_data() : array();
		$sent = (array) ( $context['sent'] ?? array() );
		$english = (array) ( $context['english'] ?? array() );
		switch ( $code ) {
			case 'review_person_version_present':
				$sent_text = array();
				foreach ( $sent as $sent_passage ) {
					if ( is_array( $sent_passage ) && isset( $sent_passage['key'] ) && is_string( $sent_passage['key'] ) ) {
						$sent_text[ $sent_passage['key'] ] = isset( $sent_passage['text'] ) && is_string( $sent_passage['text'] ) ? $sent_passage['text'] : null;
					}
				}
				$passages = array();
				foreach ( (array) ( $data['passages'] ?? array() ) as $passage ) {
					if ( is_array( $passage ) && isset( $passage['key'] ) ) {
						$passages[] = array(
							'key'    => (string) $passage['key'],
							'reason' => 'person_passage',
							'text'   => $sent_text[ (string) $passage['key'] ] ?? null,
							'placed' => is_string( $passage['placed'] ?? null ) ? $passage['placed'] : (string) $passage['key'],
						);
					}
				}
				return self::refuse_with( 'review_person_version_present', __( 'A person wrote or confirmed this text, and this would replace it.', 'free-library' ), $context, $passages );
			case 'localization_source_changed':
				return self::refuse_with( 'review_source_changed', __( 'The English changed since you opened this.', 'free-library' ), $context, self::echo_sent( $english, $sent ) );
			case 'localization_revision_conflict':
				return self::refuse_with( 'review_conflict', __( 'This was changed by someone else since you opened it.', 'free-library' ), $context, self::echo_sent( $english, $sent ) );
			case 'translation_version_not_current':
				return self::refuse_with( 'review_state_invalid', __( 'Only a model\'s text that has not been checked yet can be checked.', 'free-library' ), $context );
			case 'invalid_localization_title':
				$title_text = null;
				foreach ( $sent as $passage ) {
					if ( 'title' === (string) ( $passage['key'] ?? '' ) ) {
						$title_text = (string) $passage['text'];
						break;
					}
				}
				return self::refuse_with(
					'review_passages_invalid',
					__( 'Some passages cannot be accepted.', 'free-library' ),
					$context,
					array(
						array(
							'key'    => 'title',
							'reason' => 'empty',
							'text'   => $title_text,
							'placed' => 'title',
						),
					)
				);
			case 'invalid_localization_transition':
			case 'localization_not_published':
				return self::refuse_with( 'review_state_invalid', __( 'This does not fit the item\'s state.', 'free-library' ), $context );
			case 'localization_managed_by_lms':
			case 'rest_forbidden':
			case 'review_forbidden':
				return self::refuse_with( 'review_forbidden', __( 'You may not do this.', 'free-library' ), $context );
			case 'free_library_migration_required':
			case 'localization_save_failed':
			case 'localization_existing_read_failed':
			case 'localization_create_failed':
			case 'localization_stale_write_failed':
				return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here right now.', 'free-library' ) );
			case 'localization_not_found':
			case 'localization_version_not_found':
			case 'rest_item_not_found':
				return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
			case 'invalid_target_language':
				return Free_Library_Translation_Review_Provider::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		if ( str_starts_with( $code, 'review_' ) ) {
			$passages = array();
			foreach ( (array) ( $data['passages'] ?? array() ) as $passage ) {
				if ( is_array( $passage ) && isset( $passage['key'], $passage['reason'] ) ) {
					$passages[] = array(
						'key'    => (string) $passage['key'],
						'reason' => (string) $passage['reason'],
						'text'   => is_string( $passage['text'] ?? null ) ? $passage['text'] : null,
						'placed' => is_string( $passage['placed'] ?? null ) ? $passage['placed'] : null,
					);
				}
			}
			$more = array_diff_key( $data, array( 'status' => 1, 'passages' => 1 ) );
			// The helper's statuses are the contract's; refuse_with rebuilds data.
			$status = (int) ( IARF_Translation_Review_V1::ERRORS[ $code ] ?? 0 );
			unset( $status );
			return self::refuse_with( $code, $error->get_error_message(), $context, $passages, $more );
		}
		error_log( 'Free Library translation review: an unexpected refusal: ' . $code ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged, then answered as unavailable.
		return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here right now.', 'free-library' ) );
	}

	/**
	 * Tell listeners an item changed (review-v1.md section 10).
	 * @param array<string,mixed> $item
	 */
	public static function announce( array $item, string $result, string $note, string $as, string $via ): void {
		$payload = array(
			'language' => (string) $item['language'],
			'owner'    => Free_Library_Translation_Review_Provider::OWNER,
			'kind'     => (string) $item['kind'],
			'ref'      => (string) $item['ref'],
			'within'   => Free_Library_Translation_Review_Queue::within_refs_of( (array) ( $item['within'] ?? array() ) ),
			'title'    => is_string( $item['title'] ?? null ) ? $item['title'] : null,
		);
		try {
			do_action(
				'iarf_translation_review_item_changed',
				$payload,
				$result,
				(int) get_current_user_id(),
				array(
					'note'       => $note,
					'written_by' => 'person' === $as && is_array( $item['written_by'] ?? null ) ? (int) $item['written_by']['id'] : 0,
					'as'         => 'model' === $as ? 'model' : 'person',
					'via'        => 'person' === $via ? 'person' : 'agent',
				)
			);
		} catch ( Throwable $error ) {
			error_log( 'Free Library translation review: a listener threw: ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged and carried on, as the contract says.
		}
	}

	/**
	 * The composed texts of the working copy, the live text, or empty fields.
	 * @param array<string,mixed>|null $loc
	 * @return array{title:string,description:string}
	 */
	private static function base_texts( ?array $loc, string $purpose ): array {
		$live = null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
		$out = array(
			'title'       => '',
			'description' => '',
		);
		if ( null === $loc ) {
			return $out;
		}
		if ( 'publish_model' === $purpose ) {
			if ( $live ) {
				$out['title'] = (string) ( $loc['published_title'] ?? '' );
				$out['description'] = (string) ( $loc['published_description'] ?? '' );
			} elseif ( 'model' === (string) ( $loc['working_written_as'] ?? '' ) ) {
				$out['title'] = (string) ( $loc['title'] ?? '' );
				$out['description'] = (string) ( $loc['description'] ?? '' );
			}
			return $out;
		}
		$out['title'] = (string) ( $loc['title'] ?? '' );
		$out['description'] = (string) ( $loc['description'] ?? '' );
		return $out;
	}

	/**
	 * Lay placed passages over a base and refuse an empty composed title.
	 *
	 * @return array<string,string>|WP_Error
	 * @param array<string,string> $base
	 * @param array<string,string> $placed
	 * @param array<string,array{label:string,format:string,source:string,fingerprint:string}> $english
	 * @param array<string,mixed> $context
	 * @param list<array<string,mixed>> $sent
	 */
	private static function compose( array $base, array $placed, array $english, array $context, array $sent ) {
		$composed = array_merge( $base, $placed );
		if ( isset( $english['title'] ) && '' === trim( (string) ( $composed['title'] ?? '' ) ) ) {
			$title_text = null;
			foreach ( $sent as $passage ) {
				if ( 'title' === (string) ( $passage['key'] ?? '' ) ) {
					$title_text = (string) $passage['text'];
					break;
				}
			}
			return self::refuse_with(
				'review_passages_invalid',
				__( 'Some passages cannot be accepted.', 'free-library' ),
				$context,
				array(
					array(
						'key'    => 'title',
						'reason' => 'empty',
						'text'   => $title_text,
						'placed' => 'title',
					),
				)
			);
		}
		return $composed;
	}

	/**
	 * `POST translation-review/items/{ref}` (review-v1.md section 7.4).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_intent( $request ) {
		if ( strlen( (string) $request->get_body() ) > 1048576 ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'passages' ) );
		}
		$body = self::parse_body( $request->get_json_params() );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$reader = Free_Library_Translation_Review_Provider::reader_of( $body['language'] );
		if ( is_wp_error( $reader ) ) {
			return $reader;
		}
		list( $language, $access ) = $reader;
		$parsed = Free_Library_Translation_Review_Provider::parse_ref( (string) Free_Library_Translation_Review_Provider::param( $request, 'ref' ) );
		if ( null === $parsed ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		return self::apply_intent( $parsed, $language, $access, $body );
	}

	/**
	 * Apply one parsed intent to one item.
	 *
	 * @param array{kind:string,id:int} $parsed Parsed ref.
	 * @param array<string,mixed>       $access Access.
	 * @param array<string,mixed>       $body   Parsed body.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function apply_intent( array $parsed, string $language, array $access, array $body ) {
		$intent = (string) $body['intent'];
		$as = 'publish' === $intent ? (string) $body['as'] : ( in_array( $intent, array( 'check', 'withdraw' ), true ) ? 'model' : 'person' );
		$person = Free_Library_Translation_Review_Provider::is_person();
		$user_id = (int) get_current_user_id();
		$staff = Free_Library_Translation_Review_Provider::is_staff( $user_id );
		$sent = array_values( (array) ( $body['passages'] ?? array() ) );
		$ref = Free_Library_Translation_Review_Provider::ref_of( $parsed['kind'], $parsed['id'] );
		$context = array(
			'ref'      => $ref,
			'kind'     => $parsed['kind'],
			'language' => $language,
			'sent'     => $sent,
		);
		$resolved = Free_Library_Translation_Review_Item_View::resolve_item( $parsed, $language );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$item = $resolved['item'];
		$loc = $resolved['loc'];
		$version = $resolved['version'];
		$within = $resolved['within'];
		if ( ! Free_Library_Translation_Review_Provider::covered( $access, $parsed['kind'], $parsed['id'], Free_Library_Translation_Review_Queue::within_refs_of( $within ) ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such item.', 'free-library' ) );
		}
		if ( 'course_item' === $parsed['kind'] ) {
			return self::refuse_with( 'review_forbidden', __( 'Course items are reviewed in the course workspace.', 'free-library' ), $context );
		}
		$denied = self::gate( $intent, $as, $parsed, $language, $person, $loc, $within );
		if ( true !== $denied ) {
			return 'review_requires_person' === $denied
				? Free_Library_Translation_Review_Provider::fail( 'review_requires_person', __( 'Do this from your signed-in browser, not through another credential.', 'free-library' ) )
				: self::refuse_with( 'review_forbidden', __( 'You may not do this.', 'free-library' ), $context );
		}
		$service = Free_Library_Translation_Review_Provider::service();
		$english = Free_Library_Translation_Review_Item_View::english_passages( $item );
		$context['english'] = $english;
		$source_hash = $service->get_source_hash( $item );
		if ( ! hash_equals( $source_hash, (string) $body['source_hash'] ) ) {
			return self::refuse_with( 'review_source_changed', __( 'The English changed since you opened this.', 'free-library' ), $context, self::echo_sent( $english, $sent ) );
		}
		$facts = Free_Library_Translation_Review_Queue::facts( $item, $loc, $version );
		$current_revision = null !== $loc ? (int) $loc['content_revision'] : 0;
		if ( 'check' === $intent ) {
			if ( ! $facts['live'] || $facts['version_id'] !== (int) $body['version'] ) {
				return self::refuse_with( 'review_conflict', __( 'The live text changed since you read it.', 'free-library' ), $context );
			}
		} elseif ( (int) $body['revision'] !== $current_revision ) {
			return self::refuse_with( 'review_conflict', __( 'This was changed by someone else since you opened it.', 'free-library' ), $context, self::echo_sent( $english, $sent ) );
		}
		$note = (string) ( $body['note'] ?? '' );
		$replace = true === ( $body['replace_person_version'] ?? false );
		$worker = is_string( $body['worker'] ?? null ) ? (string) $body['worker'] : '';
		$db_tag = Free_Library_Translation_Review_Provider::db_tag( $language );
		$via = $person ? 'person' : 'agent';
		$channel = $person ? 'rest' : 'mcp';
		$submitted = (bool) $facts['submitted'];
		$may_accept = self::may_accept( $parsed, $language, $within, $person );
		$state = static function ( string $message ) use ( $context ) {
			return self::refuse_with( 'review_state_invalid', $message, $context );
		};
		$result = null;
		$acted_as = $as;

		// Place and validate the sent passages before any write, for the intents that carry text.
		$placed = null;
		if ( in_array( $intent, array( 'save', 'submit', 'publish', 'accept' ), true ) && array() !== $sent ) {
			$place_result = self::place_passages( $english, $sent );
			if ( array() !== $place_result['refused'] ) {
				return self::refuse_with( 'review_passages_invalid', __( 'Some passages cannot be accepted.', 'free-library' ), $context, $place_result['refused'] );
			}
			$placed = $place_result['placed'];
		}

		switch ( $intent ) {
			case 'save':
				if ( $submitted && ! $may_accept ) {
					return $state( __( 'This was handed in and waits for an editor.', 'free-library' ) );
				}
				$composed = self::compose( self::base_texts( $loc, 'save' ), (array) $placed, $english, $context, $sent );
				if ( is_wp_error( $composed ) ) {
					return $composed;
				}
				$result = $service->save_localization(
					$parsed['id'],
					$db_tag,
					array(
						'title'                    => $composed['title'],
						'description'              => $composed['description'],
						'source_hash'              => $source_hash,
						'expected_revision'        => null !== $loc ? $current_revision : (int) ( $item['content_revision'] ?? 0 ),
						'replace_person_version'   => $replace,
					),
					$channel
				);
				$acted_as = $person ? 'person' : 'model';
				break;
			case 'mark_reviewed':
				if ( ! $facts['live'] ) {
					return $state( __( 'Nothing is live to confirm.', 'free-library' ) );
				}
				if ( 'review' === $facts['mode'] ) {
					return $state( __( 'This text is already reviewed.', 'free-library' ) );
				}
				if ( $facts['source_changed'] ) {
					return $state( __( 'The English changed since this text was made.', 'free-library' ) );
				}
				if ( $facts['has_draft'] || $submitted ) {
					return $state( __( 'A draft is waiting; publish it, or discard it, instead.', 'free-library' ) );
				}
				$result = $service->mark_live_reviewed( $parsed['id'], $db_tag, $current_revision, $user_id, $via );
				break;
			case 'submit':
				if ( $submitted ) {
					return $state( __( 'This is already handed in.', 'free-library' ) );
				}
				$composed = self::compose( self::base_texts( $loc, 'save' ), (array) $placed, $english, $context, $sent );
				if ( is_wp_error( $composed ) ) {
					return $composed;
				}
				$live_texts = $facts['live']
					? array( 'title' => (string) ( $loc['published_title'] ?? '' ), 'description' => (string) ( $loc['published_description'] ?? '' ) )
					: array( 'title' => '', 'description' => '' );
				if ( $composed === $live_texts ) {
					return $state( __( 'There is nothing to hand in.', 'free-library' ) );
				}
				$revision = $current_revision;
				if ( null !== $placed ) {
					$saved = $service->save_localization(
						$parsed['id'],
						$db_tag,
						array(
							'title'             => $composed['title'],
							'description'       => $composed['description'],
							'source_hash'       => $source_hash,
							'expected_revision' => null !== $loc ? $current_revision : (int) ( $item['content_revision'] ?? 0 ),
						),
						$channel
					);
					if ( is_wp_error( $saved ) ) {
						return self::map_error( $saved, $context );
					}
					$revision = (int) $saved['content_revision'];
					$loc = $saved;
				}
				$result = $service->transition(
					$parsed['id'],
					$db_tag,
					'in_review',
					$revision,
					false,
					array(
						'by'     => $user_id,
						'via'    => $via,
						'worker' => null,
						'note'   => $note,
					)
				);
				break;
			case 'publish':
				if ( 'model' === $as ) {
					$composed = self::compose( self::base_texts( $loc, 'publish_model' ), (array) $placed, $english, $context, $sent );
					if ( is_wp_error( $composed ) ) {
						return $composed;
					}
					if ( $facts['live'] ) {
						$changed = (string) ( $loc['published_title'] ?? '' ) !== (string) $composed['title']
							|| (string) ( $loc['published_description'] ?? '' ) !== (string) $composed['description'];
						if ( ! $changed ) {
							return self::refuse_with(
								'review_invalid_request',
								__( 'A model publication must change the text.', 'free-library' ),
								$context,
								array(),
								array( 'fields' => array( 'passages' ) )
							);
						}
					}
					$machine_check = null;
					if ( isset( $body['check'] ) && is_array( $body['check'] ) ) {
						$doubts = array_values( (array) ( $body['check']['doubts'] ?? array() ) );
						if ( array() !== array_diff( $doubts, array_keys( $english ) ) ) {
							return Free_Library_Translation_Review_Provider::invalid( array( 'check' ), __( 'A doubt names a passage this item does not have.', 'free-library' ) );
						}
						$machine_check = array(
							'at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
							'by'     => $user_id,
							'worker' => '' !== $worker ? $worker : null,
							'note'   => (string) ( $body['check']['note'] ?? '' ),
							'doubts' => $doubts,
						);
					}
					$revision = $current_revision;
					if ( null === $loc ) {
						$created = $service->save_localization(
							$parsed['id'],
							$db_tag,
							array(
								'title'             => $composed['title'],
								'description'       => $composed['description'],
								'source_hash'       => $source_hash,
								'expected_revision' => (int) ( $item['content_revision'] ?? 0 ),
							),
							'mcp'
						);
						if ( is_wp_error( $created ) ) {
							return self::map_error( $created, $context );
						}
						$revision = (int) $created['content_revision'];
						$loc = $created;
					}
					$facts_publish = array(
						'mode'                 => 'model',
						'authorised_publisher' => true,
						'expected_revision'    => $revision,
					);
					if ( null !== $machine_check ) {
						$facts_publish['machine_check'] = $machine_check;
					}
					$result = $service->publish_localization(
						$parsed['id'],
						$db_tag,
						array(
							'title'       => $composed['title'],
							'description' => $composed['description'],
							'source_hash' => $source_hash,
						),
						'mcp',
						$user_id,
						$worker,
						$replace,
						$facts_publish
					);
					break;
				}
				// Publish as a person.
				$handed = Free_Library_Translation_Review_Item_View::stored_record( $loc, 'handed_in' );
				$handed_by = null !== $handed && is_numeric( $handed['by'] ?? null ) ? (int) $handed['by'] : 0;
				if ( $submitted && $handed_by > 0 && $handed_by !== $user_id ) {
					return $state( __( 'This was handed in by someone else; accept it instead.', 'free-library' ) );
				}
				$composed = null;
				if ( null !== $placed ) {
					$composed = self::compose( self::base_texts( $loc, 'save' ), $placed, $english, $context, $sent );
					if ( is_wp_error( $composed ) ) {
						return $composed;
					}
				}
				if ( null === $loc && null === $composed ) {
					return self::refuse_with(
						'review_invalid_request',
						__( 'There is nothing to publish.', 'free-library' ),
						$context,
						array(),
						array( 'fields' => array( 'passages' ) )
					);
				}
				$resulting = null !== $composed
					? $composed
					: array(
						'title'       => (string) ( $loc['title'] ?? '' ),
						'description' => (string) ( $loc['description'] ?? '' ),
					);
				$live_texts = $facts['live'] && null !== $loc
					? array( 'title' => (string) ( $loc['published_title'] ?? '' ), 'description' => (string) ( $loc['published_description'] ?? '' ) )
					: null;
				if ( $facts['live'] && ! $submitted && null !== $live_texts && $resulting === $live_texts ) {
					// The result is already the live text: publishing as a
					// person confirms it under a new mode rather than inventing
					// a publication that changes nothing. The shortcut keeps
					// mark_reviewed's own preconditions, decided before any write.
					if ( 'review' === $facts['mode'] ) {
						return $state( __( 'This text is already reviewed.', 'free-library' ) );
					}
					if ( $facts['source_changed'] ) {
						return $state( __( 'The English changed since this text was made.', 'free-library' ) );
					}
					$revision = $current_revision;
					if ( null !== $placed ) {
						$saved = $service->save_localization(
							$parsed['id'],
							$db_tag,
							array(
								'title'             => $composed['title'],
								'description'       => $composed['description'],
								'source_hash'       => $source_hash,
								'expected_revision' => $current_revision,
							),
							$channel
						);
						if ( is_wp_error( $saved ) ) {
							return self::map_error( $saved, $context );
						}
						$revision = (int) $saved['content_revision'];
						$loc = $saved;
					}
					$result = $service->mark_live_reviewed( $parsed['id'], $db_tag, $revision, $user_id, $via );
					break;
				}
				$revision = $current_revision;
				if ( null !== $placed ) {
					$saved = $service->save_localization(
						$parsed['id'],
						$db_tag,
						array(
							'title'             => $composed['title'],
							'description'       => $composed['description'],
							'source_hash'       => $source_hash,
							'expected_revision' => null !== $loc ? $current_revision : (int) ( $item['content_revision'] ?? 0 ),
						),
						$channel
					);
					if ( is_wp_error( $saved ) ) {
						return self::map_error( $saved, $context );
					}
					$revision = (int) $saved['content_revision'];
					$loc = $saved;
				}
				$result = $service->publish_localization(
					$parsed['id'],
					$db_tag,
					array(
						'title'       => (string) ( $loc['title'] ?? '' ),
						'description' => (string) ( $loc['description'] ?? '' ),
						'source_hash' => $source_hash,
					),
					$channel,
					$user_id,
					'',
					false,
					array(
						'mode'                 => 'review',
						'accepted_by'          => $user_id,
						'accepted_via'         => $via,
						'authorised_publisher' => true,
						'expected_revision'    => $revision,
					)
				);
				break;
			case 'check':
				$doubts = array_values( (array) $body['doubts'] );
				if ( array() !== array_diff( $doubts, array_keys( $english ) ) ) {
					return Free_Library_Translation_Review_Provider::invalid( array( 'doubts' ), __( 'A doubt names a passage this item does not have.', 'free-library' ) );
				}
				$result = $service->record_check(
					$parsed['id'],
					$db_tag,
					(int) $body['version'],
					array(
						'at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
						'by'     => $user_id,
						'doubts' => $doubts,
						'note'   => $note,
						'worker' => $worker,
					)
				);
				break;
			case 'accept':
				if ( ! $submitted ) {
					return $state( __( 'Nothing has been handed in.', 'free-library' ) );
				}
				$handed = Free_Library_Translation_Review_Item_View::stored_record( $loc, 'handed_in' );
				$handed_by = null !== $handed && is_numeric( $handed['by'] ?? null ) ? (int) $handed['by'] : 0;
				// written_by names the text's writer. A person's working text keeps
				// its writer, falling back to the hander-in; a model's text stays
				// unattributed even when a staff member's agent hands it in
				// (LIB-R-703).
				$written_by = 0;
				if ( 'person' === ( $loc['working_written_as'] ?? null ) ) {
					$writer     = (int) ( $loc['translator_id'] ?? 0 );
					$written_by = $writer > 0 ? $writer : $handed_by;
				}
				$composed = null;
				if ( null !== $placed ) {
					$composed = self::compose( self::base_texts( $loc, 'save' ), $placed, $english, $context, $sent );
					if ( is_wp_error( $composed ) ) {
						return $composed;
					}
				}
				$resulting = null !== $composed
					? $composed
					: array(
						'title'       => (string) ( $loc['title'] ?? '' ),
						'description' => (string) ( $loc['description'] ?? '' ),
					);
				$live_texts = $facts['live'] && null !== $loc
					? array( 'title' => (string) ( $loc['published_title'] ?? '' ), 'description' => (string) ( $loc['published_description'] ?? '' ) )
					: null;
				if ( $facts['live'] && null !== $live_texts && $resulting === $live_texts ) {
					// Accepting the text that is already live confirms it, under
					// mark_reviewed's preconditions, decided before any write.
					if ( 'review' === $facts['mode'] ) {
						return $state( __( 'This text is already reviewed.', 'free-library' ) );
					}
					if ( $facts['source_changed'] ) {
						return $state( __( 'The English changed since this text was made.', 'free-library' ) );
					}
					// A handed-in row still needs its hand-in completed by publication.
				}
				$revision = $current_revision;
				if ( null !== $placed ) {
					$saved = $service->save_localization(
						$parsed['id'],
						$db_tag,
						array(
							'title'             => $composed['title'],
							'description'       => $composed['description'],
							'source_hash'       => $source_hash,
							'expected_revision' => $current_revision,
						),
						$channel
					);
					if ( is_wp_error( $saved ) ) {
						return self::map_error( $saved, $context );
					}
					$revision = (int) $saved['content_revision'];
					$loc = $saved;
				}
				$result = $service->publish_localization(
					$parsed['id'],
					$db_tag,
					array(
						'title'       => (string) ( $loc['title'] ?? '' ),
						'description' => (string) ( $loc['description'] ?? '' ),
						'source_hash' => $source_hash,
					),
					$channel,
					$user_id,
					'',
					false,
					array(
						'mode'                 => 'review',
						'accepted_by'          => $user_id,
						'accepted_via'         => $via,
						'written_by'           => $written_by,
						'authorised_publisher' => true,
						'expected_revision'    => $revision,
						'accept_intent'        => true,
					)
				);
				break;
			case 'return':
				if ( ! $submitted ) {
					return $state( __( 'Nothing has been handed in.', 'free-library' ) );
				}
				$result = $service->return_to_draft( $parsed['id'], $db_tag, $current_revision, $note );
				break;
			case 'withdraw':
				if ( ! $facts['live'] ) {
					return $state( __( 'Nothing is live to withdraw.', 'free-library' ) );
				}
				$result = $service->unpublish( $parsed['id'], $db_tag, $current_revision, $replace );
				break;
			case 'discard':
				if ( null === $loc || ! $facts['has_draft'] ) {
					return $state( __( 'There is no draft to discard.', 'free-library' ) );
				}
				if ( $submitted && ! $may_accept ) {
					return $state( __( 'This was handed in and waits for an editor.', 'free-library' ) );
				}
				$result = $service->discard_working( $parsed['id'], $db_tag, $current_revision );
				break;
		}
		if ( is_wp_error( $result ) ) {
			return self::map_error( $result, $context );
		}
		$built = Free_Library_Translation_Review_Item_View::build_item( $ref, $language, array( 'passages' => 'none' ) );
		if ( is_wp_error( $built ) ) {
			return self::map_error( $built, $context );
		}
		self::announce( $built, self::RESULTS[ $intent ], $note, $acted_as, $via );
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'result'   => self::RESULTS[ $intent ],
				'item'     => $built,
			)
		);
	}

	/**
	 * `POST translation-review/items/{ref}/history/{id}/restore` (review-v1.md section 7.5).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_restore( $request ) {
		$body = $request->get_json_params();
		// WordPress core returns null for a missing or non-JSON body, whatever the stub says.
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		if ( ! is_array( $body ) || ( array() !== $body && array_is_list( $body ) ) || array() !== array_diff( array_keys( $body ), array( 'language', 'revision' ) ) || ! is_int( $body['revision'] ?? null ) || (int) $body['revision'] < 0 || ! is_string( $body['language'] ?? null ) ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'language', 'revision' ) );
		}
		$found = Free_Library_Translation_Review_Item_View::history_item( $request, $body['language'] );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $language, $parsed, $resolved ) = $found;
		$ref = Free_Library_Translation_Review_Provider::ref_of( $parsed['kind'], $parsed['id'] );
		$context = array(
			'ref'      => $ref,
			'kind'     => $parsed['kind'],
			'language' => $language,
			'sent'     => array(),
			'english'  => Free_Library_Translation_Review_Item_View::english_passages( $resolved['item'] ),
		);
		if ( 'course_item' === $parsed['kind'] ) {
			return self::refuse_with( 'review_forbidden', __( 'Course items are reviewed in the course workspace.', 'free-library' ), $context );
		}
		$person = Free_Library_Translation_Review_Provider::is_person();
		$staff = Free_Library_Translation_Review_Provider::is_staff();
		if ( ! $person && ! $staff ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_requires_person', __( 'Do this from your signed-in browser, not through another credential.', 'free-library' ) );
		}
		$denied = self::gate( 'publish', 'person', $parsed, $language, $person, $resolved['loc'], $resolved['within'] );
		if ( true !== $denied ) {
			return 'review_requires_person' === $denied
				? Free_Library_Translation_Review_Provider::fail( 'review_requires_person', __( 'Do this from your signed-in browser, not through another credential.', 'free-library' ) )
				: self::refuse_with( 'review_forbidden', __( 'You may not do this.', 'free-library' ), $context );
		}
		$loc = $resolved['loc'];
		$facts = Free_Library_Translation_Review_Queue::facts( $resolved['item'], $loc, $resolved['version'] );
		$handed = Free_Library_Translation_Review_Item_View::stored_record( $loc, 'handed_in' );
		$handed_by = null !== $handed && is_numeric( $handed['by'] ?? null ) ? (int) $handed['by'] : 0;
		if ( $facts['submitted'] && $handed_by > 0 && $handed_by !== (int) get_current_user_id() ) {
			return self::refuse_with( 'review_state_invalid', __( 'This was handed in by someone else; accept it instead.', 'free-library' ), $context );
		}
		$service = Free_Library_Translation_Review_Provider::service();
		$version = $service->get_version( $parsed['id'], Free_Library_Translation_Review_Provider::db_tag( $language ), (int) Free_Library_Translation_Review_Provider::param( $request, 'version' ) );
		if ( is_wp_error( $version ) ) {
			return self::map_error( $version, $context );
		}
		if ( null === $version ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_found', __( 'There is no such version.', 'free-library' ) );
		}
		$current_revision = null !== $resolved['loc'] ? (int) $resolved['loc']['content_revision'] : 0;
		if ( (int) $body['revision'] !== $current_revision ) {
			return self::refuse_with( 'review_conflict', __( 'This was changed by someone else since you opened it.', 'free-library' ), $context );
		}
		$result = $service->restore_localization_version(
			$parsed['id'],
			Free_Library_Translation_Review_Provider::db_tag( $language ),
			(int) $version['id'],
			$current_revision,
			(int) get_current_user_id(),
			$person ? 'person' : 'agent'
		);
		if ( is_wp_error( $result ) ) {
			return self::map_error( $result, $context );
		}
		$built = Free_Library_Translation_Review_Item_View::build_item( $ref, $language, array( 'passages' => 'none' ) );
		if ( is_wp_error( $built ) ) {
			return self::map_error( $built, $context );
		}
		self::announce( $built, 'restored', '', 'person', $person ? 'person' : 'agent' );
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'result'   => 'restored',
				'item'     => $built,
			)
		);
	}
}
