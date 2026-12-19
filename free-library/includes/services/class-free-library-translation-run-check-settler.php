<?php
/**
 * Probe planting, check settlement and verdict persistence for translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settles check-pass items, records machine checks and manages planted probes.
 */
final class Free_Library_Translation_Run_Check_Settler {

	/** @var Free_Library_Translation_Run_Domain_Interface */
	private $domain;

	/** @var Free_Library_Translation_Run_Repository */
	private $repository;

	/** @var callable */
	private $snapshot_item;

	/** @var callable */
	private $invalidate_snapshot_cb;

	/** @var callable */
	private $read_run_cb;

	/** @var callable */
	private $read_run_units_cb;

	/** @var callable */
	private $infrastructure_error_cb;

	/** @var callable */
	private $refusal_reason_cb;

	/** @var callable */
	private $mark_written_cb;

	/** @var callable */
	private $handed_workers_cb;

	/** @var callable */
	private $about_cb;

	/** @var callable */
	private $problem_cb;

	/**
	 * @param Free_Library_Translation_Run_Domain_Interface $domain Domain.
	 * @param Free_Library_Translation_Run_Repository $repository Journal repository.
	 * @param callable $snapshot_item Item snapshot reader.
	 * @param callable $invalidate_snapshot Snapshot cache invalidator.
	 * @param callable $read_run Run reader.
	 * @param callable $read_run_units Unit rows reader.
	 * @param callable $infrastructure_error Infrastructure classifier.
	 * @param callable $refusal_reason Refusal mapper.
	 * @param callable $mark_written Written-text marker.
	 * @param callable $handed_workers Worker join.
	 * @param callable $about About evidence builder.
	 * @param callable $problem Problem recorder.
	 */
	public function __construct( $domain, $repository, callable $snapshot_item, callable $invalidate_snapshot, callable $read_run, callable $read_run_units, callable $infrastructure_error, callable $refusal_reason, callable $mark_written, callable $handed_workers, callable $about, callable $problem ) {
		$this->domain = $domain;
		$this->repository = $repository;
		$this->snapshot_item = $snapshot_item;
		$this->invalidate_snapshot_cb = $invalidate_snapshot;
		$this->read_run_cb = $read_run;
		$this->read_run_units_cb = $read_run_units;
		$this->infrastructure_error_cb = $infrastructure_error;
		$this->refusal_reason_cb = $refusal_reason;
		$this->mark_written_cb = $mark_written;
		$this->handed_workers_cb = $handed_workers;
		$this->about_cb = $about;
		$this->problem_cb = $problem;
	}

	/**
	 * Fingerprint one field's English as the localization record does.
	 *
	 * @param string $field title or description.
	 * @param string $text English text.
	 * @return string SHA-256 hex digest.
	 */
	private function field_fingerprint( string $field, string $text ): string {
		return hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( array( 'format' => 'title' === $field ? 'plain' : 'html', 'text' => $text ) ) );
	}

	/**
	 * Stable SHA-256 text fingerprint.
	 *
	 * @param string $text Text.
	 * @return string Digest.
	 */
	private static function text_fingerprint( string $text ): string {
		return hash( 'sha256', $text );
	}

	/**
	 * Encode one journal JSON value deterministically.
	 *
	 * @param mixed $value JSON-compatible value.
	 * @return string Encoded JSON.
	 */
	private static function json( $value ): string {
		return (string) json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
	}

	/**
	 * Write one check item once every unit of it has a verdict.
	 *
	 * Corrections are laid over the text under check, field by field, and the
	 * item takes the run's ending; nothing corrected writes nothing at all, so a
	 * check that only reads a text never looks like a run that wrote it. Units
	 * keep their verdict ending except when the item's publication is refused.
	 *
	 * @param array<string,mixed> $run     Decoded run.
	 * @param int                 $item_id Item identifier.
	 * @param int                 $actor   Explicit current user.
	 * @return true|WP_Error Whether the item is settled.
	 */
	public function finish_check_item( array $run, int $item_id, int $actor ) {
		$rows = $this->repository->item_unit_rows( (int) $run['id'], $item_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$handed = array();
		foreach ( $rows as $row ) {
			if ( 'leased' === $row['status'] && null === $row['handed_json'] ) {
				return true;
			}
			if ( 'leased' === $row['status'] ) {
				$handed[] = $row;
				continue;
			}
			if ( in_array( (string) $row['status'], Free_Library_Translation_Run_Service::OPEN_STATES, true ) ) {
				return true;
			}
		}
		if ( array() === $handed ) {
			// Every unit of the item already ended: the item is settled.
			return true;
		}
		$snapshot = ($this->snapshot_item)( $item_id, (string) $run['target_language'], $actor );
		if ( is_wp_error( $snapshot ) ) {
			if ( ($this->infrastructure_error_cb)( $snapshot ) ) {
				$reopened = $this->repository->reopen_units( $handed, 'server_error' );
		if ( is_wp_error( $reopened ) ) {
			return $reopened;
		}
				return true;
			}
			$data   = $snapshot->get_error_data();
			$reason = ($this->refusal_reason_cb)( is_array( $data ) && is_string( $data['reason'] ?? null ) ? $data['reason'] : 'unsupported' );
			return $this->end_open_check_units( $rows, 'skipped', $reason );
		}
		$translation = is_array( $snapshot['translation'] ?? null ) ? $snapshot['translation'] : null;
		$revision    = (int) ( $translation['content_revision'] ?? ( $snapshot['expected_revision'] ?? 0 ) );
		$check       = is_array( $snapshot['check'] ?? null ) ? $snapshot['check'] : array();
		$kind        = (string) ( $check['text'] ?? '' );
		if ( '' === $kind ) {
			return $this->end_open_check_units( $rows, 'skipped', 'current_changed' );
		}
		// The same rule the plan applied: if any field's English moved since the
		// text under check was made, a write here would stamp it as current.
		$english = array(
			'title'       => (string) ( $snapshot['title'] ?? '' ),
			'description' => (string) ( $snapshot['description'] ?? '' ),
		);
		$stored_hashes = is_array( $check['hashes'] ?? null ) ? $check['hashes'] : array();
		foreach ( array( 'title', 'description' ) as $english_field ) {
			$english_text = (string) $english[ $english_field ];
			if ( '' === trim( $english_text ) ) {
				continue;
			}
			$stored = isset( $stored_hashes[ $english_field ] ) && is_string( $stored_hashes[ $english_field ] ) ? (string) $stored_hashes[ $english_field ] : null;
			if ( null === $stored || ! hash_equals( $stored, $this->field_fingerprint( $english_field, $english_text ) ) ) {
				return $this->end_open_check_units( $rows, 'skipped', 'source_changed' );
			}
		}
		// Each handed verdict judged a text bound when its unit was leased: if the
		// text under check, or which text that is, moved since, the verdict no
		// longer answers it.
		foreach ( $handed as $row ) {
			$field        = (string) $row['field_key'];
			$current_text = (string) ( $check['current'][ $field ] ?? '' );
			if ( (string) ( $row['checked_text'] ?? '' ) !== $kind || ! is_string( $row['current_fingerprint'] ) || ! hash_equals( (string) $row['current_fingerprint'], self::text_fingerprint( $current_text ) ) ) {
				return $this->end_open_check_units( $rows, 'skipped', 'current_changed' );
			}
		}
		$map = array(
			'title'       => (string) ( $check['current']['title'] ?? '' ),
			'description' => (string) ( $check['current']['description'] ?? '' ),
		);
		$blocked = false;
		foreach ( $rows as $row ) {
			if ( ! empty( $row['offered'] ) && self::check_unit_blocks_ending( $row ) ) {
				$blocked = true;
				break;
			}
		}
		$endings   = array();
		$corrected = false;
		foreach ( $handed as $row ) {
			$data    = is_string( $row['handed_json'] ) ? json_decode( (string) $row['handed_json'], true ) : null;
			$verdict = is_array( $data ) ? (string) ( $data['verdict'] ?? 'doubtful' ) : 'doubtful';
			$endings[ (string) $row['unit_id'] ] = 'right' === $verdict ? 'confirmed' : ( 'corrected' === $verdict ? 'corrected' : 'doubted' );
			if ( 'corrected' === $verdict && is_array( $data ) && isset( $data['text'] ) ) {
				$map[ (string) $row['field_key'] ] = (string) $data['text'];
				$corrected                         = true;
			}
		}
		foreach ( array( 'title', 'description' ) as $field ) {
			$map[ $field ] = Free_Library_Translation_Run_Service::stored_text( $field, (string) $map[ $field ] );
		}
		$source_hash = (string) ( $snapshot['source_hash'] ?? '' );
		// The contract: a check never writes into a person's working text, so a
		// check write never asks to replace one, whatever the run was started with.
		$replace = false;
		$worker  = ($this->handed_workers_cb)( $handed );

		if ( $blocked ) {
			// The item is not published and no check is recorded. A correction
			// the run did make is still kept as a model's working text.
			if ( $corrected ) {
				$saved = $this->domain->save( $item_id, (string) $run['target_language'], $map['title'], $map['description'], $source_hash, $revision, $replace );
				if ( is_wp_error( $saved ) ) {
					return $this->end_check_write_failure( $rows, $handed, $saved, $actor );
				}
				$marked = ($this->mark_written_cb)( $rows, $map );
				if ( is_wp_error( $marked ) ) {
					return $marked;
				}
			}
			return $this->end_check_verdicts( $rows, $endings );
		}

		if ( 'publish' === (string) $run['ending'] ) {
			$did_publish = $corrected || 'working' === $kind;
			if ( $did_publish ) {
				$published = $this->domain->publish( $item_id, (string) $run['target_language'], $map['title'], $map['description'], $source_hash, (int) $run['owner_user_id'], $worker, $replace, $revision );
				if ( is_wp_error( $published ) ) {
					$code = $published->get_error_code();
					if ( in_array( $code, array( 'review_person_version_present', 'localization_person_version_present', 'person_version' ), true ) ) {
						return $this->end_open_check_units( $rows, 'skipped', 'person_version' );
					}
					if ( in_array( $code, array( 'localization_source_changed', 'localization_revision_conflict' ), true ) ) {
						return $this->end_open_check_units( $rows, 'skipped', 'source_changed' );
					}
					if ( ($this->infrastructure_error_cb)( $published ) ) {
						$reopened = $this->repository->reopen_units( $handed, 'server_error' );
						if ( is_wp_error( $reopened ) ) {
							return $reopened;
						}
						return true;
					}
					$kept = $this->domain->save( $item_id, (string) $run['target_language'], $map['title'], $map['description'], $source_hash, $revision, $replace );
					if ( ! is_wp_error( $kept ) ) {
						$marked = ($this->mark_written_cb)( $rows, $map );
						if ( is_wp_error( $marked ) ) {
							return $marked;
						}
					}
					return $this->end_open_check_units( $rows, 'refused', 'publication_refused' );
				}
				$marked = ($this->mark_written_cb)( $rows, $map );
				if ( is_wp_error( $marked ) ) {
					return $marked;
				}
				return $this->end_check_verdicts( $rows, $endings );
			}
			// The text under check was already live and nothing was corrected: it
			// stays as it is and no column of its row moves.
			return $this->end_check_verdicts( $rows, $endings );
		}

		if ( $corrected ) {
			$saved = $this->domain->save( $item_id, (string) $run['target_language'], $map['title'], $map['description'], $source_hash, $revision, $replace );
			if ( is_wp_error( $saved ) ) {
				return $this->end_check_write_failure( $rows, $handed, $saved, $actor );
			}
			if ( 'review' === (string) $run['ending'] ) {
				$review = $this->domain->transition_in_review( $item_id, (string) $run['target_language'], (int) ( $saved['content_revision'] ?? $revision + 1 ), $worker );
				if ( is_wp_error( $review ) ) {
					$reopened = $this->repository->reopen_units( $handed, 'server_error' );
					if ( is_wp_error( $reopened ) ) {
						return $reopened;
					}
					return true;
				}
			}
			$marked = ($this->mark_written_cb)( $rows, $map );
			if ( is_wp_error( $marked ) ) {
				return $marked;
			}
			return $this->end_check_verdicts( $rows, $endings );
		}

		if ( 'review' === (string) $run['ending'] && 'working' === $kind ) {
			// Nothing to correct, but the text under check is a model's working
			// text: the check hands it in as the model, as the README's table says.
			// A draft already waiting for a person is handed in already.
			if ( 'in_review' !== (string) ( $translation['workflow_status'] ?? '' ) ) {
				$review = $this->domain->transition_in_review( $item_id, (string) $run['target_language'], $revision, $worker );
				if ( is_wp_error( $review ) ) {
					$reopened = $this->repository->reopen_units( $handed, 'server_error' );
					if ( is_wp_error( $reopened ) ) {
						return $reopened;
					}
					return true;
				}
			}
			$marked = ($this->mark_written_cb)( $rows, $map );
			if ( is_wp_error( $marked ) ) {
				return $marked;
			}
			return $this->end_check_verdicts( $rows, $endings );
		}

		// Nothing corrected and nothing to hand in: no save, no transition, no
		// change to any column of the item's row (F3).
		return $this->end_check_verdicts( $rows, $endings );
	}
	/**
	 * Apply one check item write failure to its handed units.
	 *
	 * @param list<array<string,mixed>> $rows    The item's unit rows.
	 * @param list<array<string,mixed>> $handed  The handed-in rows.
	 * @param WP_Error                  $error   Write failure.
	 * @param int                       $actor   Explicit current user.
	 * @return true|WP_Error Whether the failure was applied.
	 */
	private function end_check_write_failure( array $rows, array $handed, WP_Error $error, int $actor ) {
		unset( $actor );
		$code = $error->get_error_code();
		if ( in_array( $code, array( 'review_person_version_present', 'localization_person_version_present', 'person_version' ), true ) ) {
			return $this->end_open_check_units( $rows, 'skipped', 'person_version' );
		}
		if ( in_array( $code, array( 'localization_source_changed', 'localization_revision_conflict' ), true ) ) {
			return $this->end_open_check_units( $rows, 'skipped', 'source_changed' );
		}
		return $this->repository->reopen_units( $handed, 'server_error' );
	}
	/**
	 * End every open unit of a check item with its verdict ending.
	 *
	 * @param list<array<string,mixed>> $rows    The item's unit rows.
	 * @param array<string,string>      $endings Unit id => ending.
	 * @return true|WP_Error Whether every unit ended.
	 */
	private function end_check_verdicts( array $rows, array $endings ) {
		foreach ( $rows as $row ) {
			if ( ! in_array( (string) $row['status'], Free_Library_Translation_Run_Service::OPEN_STATES, true ) ) {
				continue;
			}
			$ending = (string) ( $endings[ (string) $row['unit_id'] ] ?? 'doubted' );
			// A check's hand-in stays with its unit: the machine check reads the
			// verdict and the note after the run ends.
			$updated = $this->repository->update_unit(
				$row,
				array(
					'status'     => $ending,
					'reason'     => null,
					'batch_id'   => null,
					'updated_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		return true;
	}
	/**
	 * End every open unit of a check item with one state and reason.
	 *
	 * @param list<array<string,mixed>> $rows   The item's unit rows.
	 * @param string                    $status Ending.
	 * @param string                    $reason Reason.
	 * @return true|WP_Error Whether every unit ended.
	 */
	private function end_open_check_units( array $rows, string $status, string $reason ) {
		foreach ( $rows as $row ) {
			if ( ! in_array( (string) $row['status'], Free_Library_Translation_Run_Service::OPEN_STATES, true ) ) {
				continue;
			}
			$updated = $this->repository->update_unit(
				$row,
				array(
					'status'     => $status,
					'reason'     => '' === $reason ? null : $reason,
					'batch_id'   => null,
					'updated_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		return true;
	}
	/**
	 * Record the machine check of every item whose units all reached a verdict.
	 *
	 * @param array<string,mixed>       $run  Decoded run.
	 * @param list<array<string,mixed>> $rows The run's real unit rows.
	 * @return bool False when a database or lock failure leaves the sweep to try again.
	 */
	private function record_item_checks( array $run, array $rows ): bool {
		$items = array();
		foreach ( $rows as $row ) {
			$item_id = (int) $row['item_id'];
			if ( $item_id > 0 ) {
				$items[ $item_id ][] = $row;
			}
		}
		ksort( $items, SORT_NUMERIC );
		foreach ( $items as $item_id => $item_rows ) {
			$all       = true;
			$corrected = false;
			$kind      = '';
			$version   = 0;
			foreach ( $item_rows as $row ) {
				if ( ! in_array( (string) $row['status'], array( 'confirmed', 'corrected', 'doubted' ), true ) ) {
					$all = false;
					break;
				}
				if ( 'corrected' === (string) $row['status'] ) {
					$corrected = true;
				}
				$kind    = (string) ( $row['checked_text'] ?? $kind );
				$version = (int) ( $row['checked_version_id'] ?? $version );
			}
			if ( ! $all ) {
				continue;
			}
			$published_here = 'publish' === (string) $run['ending'] && ( $corrected || 'working' === $kind );
			$target_version = 0;
			if ( $published_here ) {
				// The write moved the row: read it again, not the memo of the read
				// that composed it.
				($this->invalidate_snapshot_cb)( $item_id, (string) $run['target_language'], (int) $run['owner_user_id'] );
				$snapshot = ($this->snapshot_item)( $item_id, (string) $run['target_language'], (int) $run['owner_user_id'] );
				if ( is_wp_error( $snapshot ) ) {
					continue;
				}
				$translation = is_array( $snapshot['translation'] ?? null ) ? $snapshot['translation'] : array();
				// Only a text this run wrote can carry its check: a later
				// publication, by a person or another model, is not its work.
				$written_fields = array();
				foreach ( $item_rows as $row ) {
					$fingerprint = is_string( $row['written_fingerprint'] ?? null ) ? (string) $row['written_fingerprint'] : '';
					if ( '' !== $fingerprint ) {
						$written_fields[ (string) $row['field_key'] ] = $fingerprint;
					}
				}
				if ( array() === $written_fields ) {
					continue;
				}
				$live_text = array(
					'title'       => (string) ( $translation['published_title'] ?? '' ),
					'description' => (string) ( $translation['published_description'] ?? '' ),
				);
				$still_ours = true;
				foreach ( $written_fields as $written_field => $written_fingerprint ) {
					if ( ! hash_equals( $written_fingerprint, self::text_fingerprint( (string) ( $live_text[ $written_field ] ?? '' ) ) ) ) {
						$still_ours = false;
						break;
					}
				}
				if ( ! $still_ours ) {
					continue;
				}
				$target_version = (int) ( $translation['published_version_id'] ?? 0 );
			} elseif ( 'live' === $kind && ! $corrected ) {
				$target_version = $version;
			}
			if ( $target_version < 1 ) {
				continue;
			}
			$recorded = $this->domain->record_check( $item_id, (string) $run['target_language'], $target_version, $this->machine_check( $item_rows, (int) $run['owner_user_id'] ) );
			if ( is_wp_error( $recorded ) ) {
				$data   = $recorded->get_error_data();
				$status = is_array( $data ) ? (int) ( $data['status'] ?? 500 ) : 500;
				if ( $status >= 500 ) {
					return false;
				}
				// A version that moved on is refused; the sweep moves on too.
				continue;
			}
		}
		return true;
	}
	/**
	 * Build one item's machine check from its ended units.
	 *
	 * @param list<array<string,mixed>> $rows  The item's unit rows.
	 * @param int                       $owner The run's owner.
	 * @return array{at:int,by:int,doubts:list<string>,note:string,worker:string} Machine check.
	 */
	private function machine_check( array $rows, int $owner ): array {
		$ordered = $rows;
		usort(
			$ordered,
			static function ( array $a, array $b ): int {
				$rank = array(
					'title'       => 0,
					'description' => 1,
				);
				return array( $rank[ (string) ( $a['field_key'] ?? '' ) ] ?? 2, (int) $a['id'] ) <=> array( $rank[ (string) ( $b['field_key'] ?? '' ) ] ?? 2, (int) $b['id'] );
			}
		);
		$doubts = array();
		$lines  = array();
		foreach ( $ordered as $row ) {
			$data    = is_string( $row['handed_json'] ) ? json_decode( (string) $row['handed_json'], true ) : null;
			$verdict = is_array( $data ) ? (string) ( $data['verdict'] ?? '' ) : '';
			if ( 'doubted' === $verdict || 'doubtful' === $verdict ) {
				$doubts[] = (string) $row['field_key'];
			}
			$note = is_array( $data ) && is_string( $data['note'] ?? null ) ? trim( (string) $data['note'] ) : '';
			if ( '' === $note ) {
				continue;
			}
			$unit  = is_string( $row['unit_json'] ) ? json_decode( (string) $row['unit_json'], true ) : null;
			$label = is_array( $unit ) && is_string( $unit['about']['field'] ?? null ) ? (string) $unit['about']['field'] : (string) $row['field_key'];
			$lines[] = $label . ': ' . $note;
		}
		return array(
			'at'     => time(),
			'by'     => $owner,
			'doubts' => array_slice( array_values( array_unique( $doubts ) ), 0, 200 ),
			'note'   => self::check_note( $lines ),
			'worker' => ($this->handed_workers_cb)( $ordered ),
		);
	}
	/**
	 * Join a check's note lines, keeping whole lines while a last line fits.
	 *
	 * @param list<string> $lines Lines in reading order.
	 * @return string Note, at most 2,000 characters.
	 */
	private static function check_note( array $lines ): string {
		$note = '';
		foreach ( $lines as $line ) {
			$candidate = '' === $note ? $line : $note . "\n" . $line;
			if ( self::string_length( $candidate . "\n…" ) > 2000 ) {
				return '' === $note ? '…' : $note . "\n…";
			}
			$note = $candidate;
		}
		return $note;
	}
	/**
	 * Count one text's characters as the protocol does.
	 *
	 * @param string $text Text.
	 * @return int Characters.
	 */
	private static function string_length( string $text ): int {
		$count = preg_match_all( '/./us', $text );
		return false === $count ? strlen( $text ) : $count;
	}
	/**
	 * Plant a check run's probes from its real units.
	 *
	 * The contract chooses the probes; this method gives each one an identifier
	 * that names no Library item and no unit of the run, builds it as a check
	 * unit of its target's shape, and stores it beside the real units.
	 *
	 * @param array<string,mixed>       $run      Decoded run.
	 * @param array<string,mixed>       $manifest Check manifest.
	 * @param list<array<string,mixed>> $units    Inserted real units, with their item ids and fields.
	 * @return true|WP_Error Whether the probes were planted.
	 */
	public function plant_probes( array $run, array $manifest, array $units ) {
		$inputs   = array();
		$targets  = array();
		$used     = array();
		foreach ( $units as $unit ) {
			$item_id = (int) ( $unit['item_id'] ?? 0 );
			$field   = (string) ( $unit['field'] ?? '' );
			$status  = (string) ( $unit['status'] ?? '' );
			if ( $item_id < 1 || '' === $field ) {
				continue;
			}
			$used[ $item_id ] = true;
			if ( 'pending' !== $status ) {
				continue;
			}
			$snapshot = ($this->snapshot_item)( $item_id, (string) $run['target_language'], (int) $run['owner_user_id'] );
			if ( is_wp_error( $snapshot ) ) {
				continue;
			}
			$check   = is_array( $snapshot['check'] ?? null ) ? $snapshot['check'] : array();
			$current = (string) ( $check['current'][ $field ] ?? '' );
			if ( '' === $current ) {
				continue;
			}
			$unit_id           = (string) $unit['unit_id'];
			$inputs[ $unit_id ] = array(
				'format'  => 'description' === $field ? 'html' : 'plain',
				'english' => (string) ( $snapshot[ $field ] ?? '' ),
				'current' => $current,
			);
			$targets[ $unit_id ] = array(
				'item_id'           => $item_id,
				'field'             => $field,
				'source_hash'       => (string) ( $snapshot['source_hash'] ?? '' ),
				'checked_text'      => (string) ( $unit['checked_text'] ?? '' ),
				'checked_version_id' => (int) ( $unit['checked_version_id'] ?? 0 ),
			);
		}
		try {
			$probes = IARF_Translation_Contract_V1::check_probes( (string) $run['run_key'], $inputs );
		} catch ( InvalidArgumentException $error ) {
			// A chooser that refuses this run leaves no probe to settle, so the run
			// records no machine check rather than settling as if one had passed.
			$tables  = $this->repository->tables();
			$settled = $this->repository->update( $tables['translation_runs'], array( 'checks_recorded' => 1 ), array( 'id' => (int) $run['id'] ) );
			return is_wp_error( $settled ) ? $settled : true;
		}
		$tables = $this->repository->tables();
		$now    = gmdate( 'Y-m-d H:i:s' );
		foreach ( $probes as $probe ) {
			$target_id = (string) $probe['english_of'];
			$donor_id  = (string) $probe['current_of'];
			if ( ! isset( $targets[ $target_id ], $inputs[ $target_id ], $inputs[ $donor_id ] ) ) {
				continue;
			}
			$target   = $targets[ $target_id ];
			$field    = (string) $target['field'];
			$place    = $this->probe_place( $run, $target_id );
			$centre   = (int) ( $run['units'][ $place ]['item_id'] ?? 0 );
			$item_id  = $this->probe_item_id( $centre, $used );
			$used[ $item_id ] = true;
			$unit_id  = Free_Library_Translation_Run_Service::unit_id( $item_id, $field );
			$options  = array( 'format' => $inputs[ $target_id ]['format'] );
			$snapshot = ($this->snapshot_item)( (int) $target['item_id'], (string) $run['target_language'], (int) $run['owner_user_id'] );
			if ( is_array( $snapshot ) ) {
				$about = ($this->about_cb)( $snapshot, $field );
				if ( array() !== $about ) {
					$options['about'] = $about;
				}
			}
			try {
				$unit = IARF_Translation_Contract_V1::check_unit( $manifest, $unit_id, array( 'text' => $inputs[ $target_id ]['english'] ), array( 'text' => $inputs[ $donor_id ]['current'] ), $options );
			} catch ( InvalidArgumentException $error ) {
				continue;
			}
			$packet_budget = (int) ( $manifest['limits']['max_packet_bytes'] ?? 0 );
			if ( $packet_budget > 0 && IARF_Translation_Contract_V1::unit_bytes( $unit ) + Free_Library_Translation_Run_Service::PACKET_HEADROOM > $packet_budget ) {
				// A probe larger than a whole packet could never be claimed.
				continue;
			}
			$saved = $this->repository->insert(
				$tables['translation_run_units'],
				array(
					'run_id'              => (int) $run['id'],
					'unit_id'             => $unit_id,
					'item_id'             => 0,
					'field_key'           => $field,
					'status'              => 'pending',
					'reason'              => null,
					'problems'            => 0,
					'offered'             => 0,
					'batch_id'            => null,
					'source_fingerprint'  => $this->field_fingerprint( $field, $inputs[ $target_id ]['english'] ),
					'source_hash'         => (string) $target['source_hash'],
					'expected_revision'   => 0,
					'handed_json'         => null,
					'handed_at'           => null,
					'unit_json'           => self::json( $unit ),
					'worker'              => null,
					'probe'               => 1,
					'probe_of_json'       => self::json(
						array(
							'target' => $target_id,
							'donor'  => $donor_id,
						)
					),
					'checked_text'        => '' !== (string) $target['checked_text'] ? (string) $target['checked_text'] : null,
					'checked_version_id'  => (int) $target['checked_version_id'] > 0 ? (int) $target['checked_version_id'] : null,
					'current_fingerprint' => self::text_fingerprint( $inputs[ $donor_id ]['current'] ),
					'written_fingerprint' => null,
					'created_at'          => $now,
					'updated_at'          => $now,
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		return true;
	}
	/**
	 * The place of one probe among the run's real units.
	 *
	 * The probe has no identity before this is chosen, so the place is derived
	 * from the run key and the unit id of the probe's target, which exists
	 * first. The same run and units always give the same place.
	 *
	 * @param array<string,mixed> $run       Decoded run.
	 * @param string              $target_id The probe's target unit id.
	 * @return int Place, zero-based.
	 */
	public static function probe_place( array $run, string $target_id ): int {
		$total = count( is_array( $run['units'] ?? null ) ? $run['units'] : array() );
		if ( $total < 1 ) {
			return 0;
		}
		$hash = hash( 'sha256', (string) $run['run_key'] . "\n" . $target_id );
		return (int) ( hexdec( substr( $hash, 0, 8 ) ) % $total );
	}
	/**
	 * A free Library item id for one probe, nearest its place.
	 *
	 * Searching outwards from the item at the probe's place, lower first on a
	 * tie, within 1,000; failing that, one above the largest item id.
	 *
	 * @param int                $centre The item at the probe's place.
	 * @param array<int,bool>    $used   Item ids the run already uses.
	 * @return int A free item id.
	 */
	private function probe_item_id( int $centre, array $used ): int {
		$low      = max( 1, $centre - 1000 );
		$high     = $centre + 1000;
		$existing = $this->domain->item_ids_between( $low, $high );
		$taken    = array_flip( array_map( 'intval', $existing ) );
		for ( $step = 0; $step <= 1000; $step++ ) {
			$candidates = 0 === $step ? array( $centre ) : array( $centre - $step, $centre + $step );
			foreach ( $candidates as $candidate ) {
				if ( $candidate < 1 || isset( $used[ $candidate ] ) || isset( $taken[ $candidate ] ) ) {
					continue;
				}
				return (int) $candidate;
			}
		}
		return max( 0, $this->domain->largest_item_id() ) + 1;
	}
	/**
	 * Judge one probe's answer: drop it, and void the run when it was right.
	 *
	 * @param array<string,mixed>      $run      Decoded run.
	 * @param array<string,mixed>      $row      Leased probe row.
	 * @param array<string,mixed>|null $peer     Returned item.
	 * @param array<string,mixed>      $manifest Check manifest.
	 * @param int                      $actor    Explicit current user.
	 * @return array<string,mixed>|WP_Error Outcome or a storage error.
	 */
	public function probe_result( array $run, array $row, ?array $peer, array $manifest, int $actor ) {
		$unit = is_string( $row['unit_json'] ) ? json_decode( (string) $row['unit_json'], true ) : null;
		if ( ! is_array( $unit ) ) {
			return ($this->problem_cb)( $row, 'unit_mismatch', $actor );
		}
		if ( ! is_array( $peer ) ) {
			return ($this->problem_cb)( $row, 'missing_field', $actor );
		}
		$problem = IARF_Translation_Contract_V1::result_problem( $manifest, $peer, $unit );
		if ( null !== $problem ) {
			return ($this->problem_cb)( $row, $problem, $actor );
		}
		if ( 'right' === (string) ( $peer['verdict'] ?? '' ) ) {
			$tables = $this->repository->tables();
			$voided = $this->repository->update( $tables['translation_runs'], array( 'checks_voided' => 'probe_right' ), array( 'id' => (int) $run['id'] ) );
			if ( is_wp_error( $voided ) ) {
				return $voided;
			}
		}
		$dropped = $this->repository->update_unit(
			$row,
			array(
				'status'      => 'dropped',
				'batch_id'    => null,
				'handed_json' => null,
				'handed_at'   => null,
				'updated_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		if ( is_wp_error( $dropped ) ) {
			return $dropped;
		}
		return array(
			'unit_id' => (string) $row['unit_id'],
			'status'  => 'dropped',
		);
	}
	/**
	 * Drop every probe still open once the run has ended, or on cancel.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return true|WP_Error Whether every open probe was dropped.
	 */
	public function drop_open_probes( array $run ) {
		$probes = $this->repository->run_probe_rows( (int) $run['id'] );
		if ( is_wp_error( $probes ) ) {
			return $probes;
		}
		foreach ( $probes as $probe ) {
			if ( ! in_array( (string) $probe['status'], Free_Library_Translation_Run_Service::OPEN_STATES, true ) ) {
				continue;
			}
			$dropped = $this->repository->update_unit(
				$probe,
				array(
					'status'      => 'dropped',
					// Unanswered is not a verdict: the run records no check for it.
					'reason'      => 'probe_unanswered',
					'batch_id'    => null,
					'handed_json' => null,
					'handed_at'   => null,
					'updated_at'  => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			if ( is_wp_error( $dropped ) ) {
				return $dropped;
			}
		}
		return true;
	}
	/**
	 * Record a finished check run's machine checks, once.
	 *
	 * The sweep is reached from every path that ends a run's last real unit.
	 * Nothing is recorded while a real unit is open, while the run's checks are
	 * voided, or while a planted probe has not settled; the decision is then
	 * remembered, so a later read never records a different one.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return true|WP_Error Whether the sweep ran.
	 */
	public function maybe_finish_checks( array $run ) {
		if ( 'check' !== (string) ( $run['pass'] ?? 'translate' ) ) {
			return true;
		}
		// A caller may hold the run as it was before an earlier sweep recorded the
		// decision; read the journal so a second path never records it again.
		$fresh = ($this->read_run_cb)( (string) $run['run_key'] );
		if ( is_array( $fresh ) ) {
			$run = $fresh;
		}
		if ( ! empty( $run['checks_recorded'] ) ) {
			return true;
		}
		$rows = ($this->read_run_units_cb)( (int) $run['id'] );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			if ( in_array( (string) $row['status'], Free_Library_Translation_Run_Service::OPEN_STATES, true ) ) {
				return true;
			}
		}
		$probes = $this->repository->run_probe_rows( (int) $run['id'] );
		if ( is_wp_error( $probes ) ) {
			return $probes;
		}
		$settled = true;
		foreach ( $probes as $probe ) {
			// Only an answered probe is a verdict; a drop says the answer never came.
			if ( 'dropped' !== (string) $probe['status'] || 'probe_unanswered' === (string) ( $probe['reason'] ?? '' ) ) {
				$settled = false;
				break;
			}
		}
		if ( ! $settled ) {
			// A probe still open when every real unit has ended is dropped; the
			// run settles none of its checks.
			$dropped = $this->drop_open_probes( $run );
			if ( is_wp_error( $dropped ) ) {
				return $dropped;
			}
		}
		if ( $settled && null === $run['checks_voided'] && ! $this->record_item_checks( $run, $rows ) ) {
			// A database or lock failure leaves the decision unrecorded, so a
			// later sweep tries again rather than settling with no checks.
			return true;
		}
		$tables = $this->repository->tables();
		$stored = $this->repository->update( $tables['translation_runs'], array( 'checks_recorded' => 1 ), array( 'id' => (int) $run['id'] ) );
		return is_wp_error( $stored ) ? $stored : true;
	}
	/**
	 * Whether one offered check unit ended in a way that blocks the item's ending.
	 *
	 * @param array<string,mixed> $row Unit row.
	 * @return bool Whether the unit blocks the ending.
	 */
	private static function check_unit_blocks_ending( array $row ): bool {
		$status = (string) ( $row['status'] ?? '' );
		if ( in_array( $status, array( 'failed', 'refused', 'cancelled' ), true ) ) {
			return true;
		}
		return 'skipped' === $status && 'unchanged' !== (string) ( $row['reason'] ?? '' );
	}
}
