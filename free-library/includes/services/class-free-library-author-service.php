<?php
/**
 * Canonical author persistence and managed-photo follow-ups.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Author_Identifiers' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-identifiers.php';
}

if ( ! class_exists( 'Free_Library_Author_Addresses' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-addresses.php';
}

if ( ! class_exists( 'Free_Library_Stored_Text' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-stored-text.php';
}

if ( ! class_exists( 'Free_Library_Author_Profile_Input', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-profile-input.php';
}

/**
 * Persist author identity, canonical photo paths and checked alias changes.
 */
class Free_Library_Author_Service {

	/**
	 * Who a name written on an item, without a picked person, stands for.
	 *
	 * @param string $name            Name as it would be saved.
	 * @param int    $network_user_id Account given with the name, or 0.
	 * @param bool   $oldest          Take the oldest of several people with the name,
	 *                                for a draft that nobody is there to choose for.
	 * @return array{id:int,alias:bool}|WP_Error A person to credit as they are, or
	 *                                id 0 to save the name as before; alias when
	 *                                the name is one they are also known by.
	 */
	public function resolve_name( string $name, int $network_user_id = 0, bool $oldest = false ): array|WP_Error {
		global $wpdb;
		$as_before = array(
			'id'    => 0,
			'alias' => false,
		);
		// The same ending is dropped when the name is saved.
		$name = (string) preg_replace( '/ \((Ed\.|Editor|Speaker|Organiser)\)$/i', '', $name );
		if ( '' === $name ) {
			return $as_before;
		}
		$db               = Free_Library_Database::instance();
		$authors          = $db->get_table_name( 'authors' );
		$wpdb->last_error = '';
		$people           = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, slug, network_user_id FROM %i WHERE name = %s ORDER BY CASE WHEN network_user_id = %d THEN 0 ELSE 1 END, id ASC LIMIT 20', $authors, $name, $network_user_id > 0 ? $network_user_id : -1 ) );
		if ( ! is_array( $people ) || ! $this->alias_diagnostic( $wpdb ) ) {
			return new WP_Error( 'rest_network_author_lookup_failed', __( 'The author identity could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( 1 === count( $people ) ) {
			return $as_before;
		}
		if ( $people ) {
			foreach ( $people as $person ) {
				if ( $network_user_id > 0 && (int) ( $person->network_user_id ?? 0 ) === $network_user_id ) {
					return array(
						'id'    => (int) $person->id,
						'alias' => false,
					);
				}
			}
			if ( $oldest ) {
				return array(
					'id'    => (int) $people[0]->id,
					'alias' => false,
				);
			}
			return new WP_Error(
				'author_name_ambiguous',
				__( 'Several people have this name. Choose which of them is meant.', 'free-library' ),
				array(
					'status' => 409,
					'name'   => $name,
					// Some of them may have no page that everybody finds. Who is not an editor picks from the search.
					'people' => ! free_library_is_editor_or_admin() ? array() : array_map(
						static fn( $person ): array => array(
							'id'   => (int) $person->id,
							'name' => Free_Library_Stored_Text::read( $person->name ),
							'slug' => (string) $person->slug,
						),
						$people
					),
				)
			);
		}
		// An account says who is meant better than a former name could.
		if ( $network_user_id > 0 ) {
			return $as_before;
		}
		$known = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT a.id FROM %i n INNER JOIN %i a ON a.id = n.author_id WHERE n.alias_name = %s LIMIT 2', $db->get_table_name( 'author_aliases' ), $authors, $name ) );
		if ( ! is_array( $known ) || ! $this->alias_diagnostic( $wpdb ) ) {
			return new WP_Error( 'rest_network_author_lookup_failed', __( 'The author identity could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		}
		return 1 === count( $known ) ? array(
			'id'    => (int) $known[0]->id,
			'alias' => true,
		) : $as_before;
	}

	/**
	 * Persist primary details, storage/photo effects, then checked aliases.
	 *
	 * @param mixed $author_data_array Submitted author input.
	 * @param bool  $new_person Without an ID or slug, make a new record instead of
	 *                          changing the one with this name; refused when the name
	 *                          is taken, unless the input has `allow_same_name`.
	 * @return array{id:int,slug:string}|WP_Error
	 */
	public function save_author_details( $author_data_array, bool $new_person = false ) {
		global $wpdb;
		$alias_owner = $wpdb;
		$admitted    = $this->validate_alias_input( $author_data_array );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		$primary = $this->prepare_and_persist_primary_author( $author_data_array, $new_person );
		if ( is_wp_error( $primary ) ) {
			return $primary;
		}

		$authors_table     = $primary['authors_table'];
		$aliases_table     = $primary['aliases_table'];
		$author_id         = (int) $primary['author_id'];
		$slug              = (string) $primary['slug'];
		$existing_author   = $primary['existing_author'];
		$author_data_array = $primary['input'];

		$selected_photo_id = (int) $primary['selected_photo_id'];
		if ( $selected_photo_id > 0 ) {
			$photo_before = $this->read_photo_snapshot( $alias_owner, $authors_table, $author_id );
			if ( is_wp_error( $photo_before ) ) {
				return $photo_before;
			}
			if ( $primary['photo_expected'] !== $photo_before ) {
				return $this->photo_error( 'rest_author_photo_conflict' );
			}

			require_once __DIR__ . '/class-free-library-local-storage.php';
			try {
				$local_storage = new Free_Library_Local_Storage();
				if ( ! $this->alias_diagnostic( $alias_owner ) ) {
					return $this->photo_error( 'rest_author_photo_save_failed' );
				}
				$local_folder_rel = $local_storage->get_author_folder_path( $author_id, $slug );
				if ( ! $this->alias_diagnostic( $alias_owner ) ) {
					return $this->photo_error( 'rest_author_photo_save_failed' );
				}
				$file_path = get_attached_file( $selected_photo_id );
				if ( ! $this->alias_diagnostic( $alias_owner ) || ! is_string( $file_path ) || ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
					return $this->photo_error( 'rest_author_photo_save_failed' );
				}
				$image = wp_getimagesize( $file_path );
				if ( ! $this->alias_diagnostic( $alias_owner ) || ! is_array( $image ) || empty( $image[0] ) || empty( $image[1] ) || $image[0] <= 0 || $image[1] <= 0 || ! in_array( $image['mime'], array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
					return $this->photo_error( 'rest_author_photo_save_failed' );
				}
				$ext   = pathinfo( $file_path, PATHINFO_EXTENSION );
				$saved = $local_storage->upload_file(
					array(
						'name'     => 'photo.' . $ext,
						'tmp_name' => $file_path,
						'type'     => $image['mime'],
					),
					$local_folder_rel,
					'photo.' . $ext
				);
				if ( ! $this->alias_diagnostic( $alias_owner ) || ! is_string( $saved ) || '' === trim( $saved ) || 0 !== strpos( $saved, 'free-library/' ) || false !== strpos( $saved, "\0" ) || preg_match( '#(?:^|/)(?:\.\.?|)(?:/|$)#', $saved ) ) {
					return $this->photo_error( 'rest_author_photo_save_failed' );
				}
				$og_path      = $photo_before['og_photo_path'];
				$updates      = array(
					'photo_path'    => $saved,
					'og_photo_path' => null !== $og_path && '' !== $og_path && $og_path !== $photo_before['photo_path'] ? $og_path : $saved,
				);
				$photo_result = $this->persist_photo_tuple( $alias_owner, $authors_table, $author_id, $photo_before, $updates );
				if ( is_wp_error( $photo_result ) ) {
					return $photo_result;
				}
			} catch ( Throwable $error ) {
				return $this->photo_error( 'rest_author_photo_save_failed' );
			}
		}

		if ( array_key_exists( 'aliases', $author_data_array ) ) {
			try {
				$normalized = array();
				foreach ( $author_data_array['aliases'] as $alias ) {
					$normalized[] = array(
						'alias_name' => sanitize_text_field( $alias['name'] ),
						'type'       => sanitize_text_field( $alias['type'] ?? 'pseudonym' ),
					);
				}
			} catch ( Throwable $error ) {
				return $this->alias_error( 'unconfirmed' );
			}
			$aliases_saved = $this->replace_author_aliases( $alias_owner, $authors_table, $aliases_table, $author_id, $slug, $normalized );
			if ( is_wp_error( $aliases_saved ) ) {
				return $aliases_saved;
			}
		}

		try {
			do_action( $existing_author ? 'free_library_author_updated' : 'free_library_author_created', (int) $author_id );
		} catch ( Throwable $error ) {
			return new WP_Error( 'rest_author_save_unconfirmed', __( 'The author save could not be confirmed.', 'free-library' ), array( 'status' => 500 ) );
		}

		return array(
			'id'   => $author_id,
			'slug' => $slug,
		);
	}

	/**
	 * Append one alias without replacing any current author or alias fields.
	 *
	 * @param mixed $author_id Exact expected bibliographic author ID.
	 * @param mixed $slug Exact current author slug.
	 * @param mixed $alias One raw name/type record.
	 * @return array{id:int,slug:string,alias:array{name:string,type:string},created:bool}|WP_Error
	 */
	public function append_author_alias( $author_id, $slug, $alias ): array|WP_Error {
		$owner = $GLOBALS['wpdb'] ?? null;
		$id    = $this->canonical_author_id( $author_id );
		if ( $id <= 0 || ! is_string( $slug ) || '' === trim( $slug ) ) {
			return new WP_Error( 'rest_author_alias_identity_required', __( 'A valid author identity is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$admitted = $this->validate_alias_input( array( 'aliases' => array( $alias ) ) );
		if ( is_wp_error( $admitted ) ) {
			return $this->alias_error( 'append_invalid' );
		}
		try {
			$normalized = array(
				'alias_name' => sanitize_text_field( $alias['name'] ),
				'type'       => sanitize_text_field( $alias['type'] ?? 'pseudonym' ),
			);
		} catch ( Throwable $error ) {
			return $this->alias_error( 'unconfirmed' );
		}
		if ( '' === trim( $normalized['alias_name'] ) ) {
			return $this->alias_error( 'append_invalid' );
		}
		try {
			$database = Free_Library_Database::instance();
			$authors  = $database->get_table_name( 'authors' );
			$aliases  = $database->get_table_name( 'author_aliases' );
		} catch ( Throwable $error ) {
			return $this->alias_error( 'state' );
		}
		if ( ! is_string( $authors ) || '' === trim( $authors ) || ! is_string( $aliases ) || '' === trim( $aliases ) ) {
			return $this->alias_error( 'state' );
		}
		$result = $this->persist_author_aliases( $owner, $authors, $aliases, $id, $slug, array( $normalized ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		if ( $result['created'] ) {
			try {
				do_action( 'free_library_author_updated', $id );
			} catch ( Throwable $error ) {
				return new WP_Error( 'rest_author_save_unconfirmed', __( 'The author save could not be confirmed.', 'free-library' ), array( 'status' => 500 ) );
			}
		}
		return array(
			'id'      => $id,
			'slug'    => $slug,
			'alias'   => $result['alias'],
			'created' => $result['created'],
		);
	}

	/**
	 * Refuse malformed explicit alias input before any primary or storage work.
	 *
	 * @param mixed $input Undecoded author input.
	 * @return true|WP_Error
	 */
	private function validate_alias_input( $input ): true|WP_Error {
		if ( ! is_array( $input ) || ! array_key_exists( 'aliases', $input ) ) {
			return true;
		}
		if ( ! is_array( $input['aliases'] ) || ! array_is_list( $input['aliases'] ) ) {
			return $this->alias_error( 'invalid' );
		}
		foreach ( $input['aliases'] as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['name'] ) || ! is_string( $entry['name'] ) || ( array_key_exists( 'type', $entry ) && ! is_string( $entry['type'] ) ) ) {
				return $this->alias_error( 'invalid' );
			}
		}
		return true;
	}

	/**
	 * Keep finite failures free of identities, aliases and native diagnostics.
	 *
	 * @param 'invalid'|'append_invalid'|'state'|'unconfirmed' $kind Fixed failure.
	 * @return WP_Error
	 */
	private function alias_error( string $kind ): WP_Error {
		return match ( $kind ) {
			'invalid' => new WP_Error( 'rest_author_aliases_invalid', __( 'The supplied author aliases are invalid.', 'free-library' ), array( 'status' => 400 ) ),
			'append_invalid' => new WP_Error( 'rest_author_alias_invalid', __( 'A valid alias name is required.', 'free-library' ), array( 'status' => 400 ) ),
			'state' => new WP_Error( 'rest_author_aliases_state_unavailable', __( 'The author alias state could not be checked.', 'free-library' ), array( 'status' => 503 ) ),
			'unconfirmed' => new WP_Error( 'rest_author_aliases_save_unconfirmed', __( 'The author alias save could not be confirmed.', 'free-library' ), array( 'status' => 500 ) ),
		};
	}

	/**
	 * Check a native positive integer without lossy coercion or overflow.
	 *
	 * @param mixed $value Native integer or decimal string.
	 * @return int
	 */
	private function canonical_author_id( $value ): int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		return is_string( $value ) && preg_match( '/^[1-9][0-9]*$/D', $value ) && (string) (int) $value === $value ? (int) $value : 0;
	}

	/**
	 * Admit an optional exact positive input identity without changing stored-row rules.
	 *
	 * @param mixed $value Raw optional identity.
	 * @return int|null Zero for no requested identity, an exact positive ID, or malformed input.
	 */
	private function optional_input_id( $value ): ?int {
		if ( null === $value || 0 === $value || '0' === $value ) {
			return 0;
		}
		$id = $this->canonical_author_id( $value );
		return $id > 0 ? $id : null;
	}

	/**
	 * Contain finite database operations on the original handle only.
	 *
	 * The transaction probe is the existing passive native savepoint protocol.
	 * Every ordinary operation requires a fresh string diagnostic and restores
	 * the exact prior suppression state even when the native call throws.
	 *
	 * @param wpdb         $owner Captured connection.
	 * @param string       $method Finite native method or passive state probe.
	 * @param array<mixed> $arguments Native arguments.
	 * @return mixed Native value or finite failure.
	 * @phpstan-impure
	 */
	private function alias_db( $owner, string $method, array $arguments = array() ): mixed {
		$previous = null;
		$result   = $this->alias_error( 'state' );
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $owner || ! $this->alias_method( $method ) ) {
				return $result;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->alias_suppression( $previous ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $result;
			}
			$owner->last_error = '';
			$result            = 'state' === $method ? Free_Library_Transaction_State::is_active( $owner ) : $owner->$method( ...$arguments );
			if ( ! $this->alias_diagnostic( $owner ) || ( 'prepare' === $method && ( ! is_string( $result ) || '' === trim( $result ) ) ) ) {
				$result = $this->alias_error( 'state' );
			}
		} catch ( Throwable $error ) {
			$result = $this->alias_error( 'state' );
		} finally {
			try {
				$owner->last_error = '';
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->alias_suppression( $restored ) || ! $this->alias_diagnostic( $owner ) ) {
						$result = $this->alias_error( 'state' );
					}
				}
			} catch ( Throwable $error ) {
				$result = $this->alias_error( 'state' );
			}
		}
		return $result;
	}

	/**
	 * Admit only the finite database protocol operations.
	 *
	 * @param string $method Candidate native method.
	 * @return bool
	 */
	private function alias_method( string $method ): bool {
		return in_array( $method, array( 'prepare', 'query', 'get_results', 'get_var', 'state' ), true );
	}

	/**
	 * Require the actual native suppression result rather than coercing it.
	 *
	 * @param mixed $value Native result.
	 * @return bool
	 */
	private function alias_suppression( $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Inspect fresh diagnostics after a native operation, including restoration.
	 *
	 * @param wpdb $owner Captured connection.
	 * @return bool
	 * @phpstan-impure
	 */
	private function alias_diagnostic( $owner ): bool {
		return '' === $owner->last_error && ( $GLOBALS['wpdb'] ?? null ) === $owner;
	}

	/**
	 * Reprove native ownership before and after the passive state probe.
	 *
	 * @param array<string,mixed> $context Private invocation ownership.
	 * @param bool                $active Exact expected transaction state.
	 * @return bool
	 * @phpstan-impure
	 */
	private function alias_session( array $context, bool $active ): bool {
		foreach ( array( false, true ) as $after_probe ) {
			if ( $after_probe && $active !== $this->alias_db( $context['db'], 'state' ) ) {
				return false;
			}
			$rows = $this->alias_db( $context['db'], 'get_results', array( 'SELECT CONNECTION_ID() AS connection_id, @free_library_author_alias_owner AS owner_token, @@SESSION.autocommit AS autocommit', ARRAY_A ) );
			if ( ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows ) || ! is_array( $rows[0] ) || $this->canonical_author_id( $rows[0]['connection_id'] ?? null ) !== $context['connection'] || ( $rows[0]['owner_token'] ?? null ) !== $context['token'] || ! in_array( $rows[0]['autocommit'] ?? null, array( 1, '1' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read the complete uncached alias image with exact row ownership and IDs.
	 *
	 * @param array<string,mixed> $context Private invocation ownership.
	 * @param bool                $active Current expected transaction state.
	 * @return list<array{id:int,author_id:int,alias_name:string,type:string}>|WP_Error
	 */
	private function alias_rows( array $context, bool $active ): array|WP_Error {
		if ( ! $this->alias_session( $context, $active ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		$sql = $this->alias_db( $context['db'], 'prepare', array( 'SELECT id, author_id, alias_name, type FROM %i WHERE author_id = %d AND CONNECTION_ID() = %d AND CAST(@free_library_author_alias_owner AS BINARY) = CAST(%s AS BINARY) ORDER BY id' . ( $active ? ' FOR UPDATE' : '' ), $context['aliases'], $context['id'], $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		$rows = $this->alias_db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || ! $this->alias_session( $context, $active ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		$normalized = array();
		$previous   = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || $this->canonical_author_id( $row['id'] ?? null ) <= $previous || $this->canonical_author_id( $row['author_id'] ?? null ) !== $context['id'] || ! isset( $row['alias_name'], $row['type'] ) || ! is_string( $row['alias_name'] ) || ! is_string( $row['type'] ) ) {
				return $this->alias_error( 'unconfirmed' );
			}
			$previous     = $this->canonical_author_id( $row['id'] );
			$normalized[] = array(
				'id'         => $previous,
				'author_id'  => $context['id'],
				'alias_name' => $row['alias_name'],
				'type'       => $row['type'],
			);
		}
		return $normalized;
	}

	/**
	 * Prove the exact canonical identity on the current captured session.
	 *
	 * @param array<string,mixed> $context Private invocation ownership.
	 * @param bool                $active Current expected transaction state.
	 * @return bool
	 */
	private function alias_target( array $context, bool $active ): bool {
		if ( ! $this->alias_session( $context, $active ) ) {
			return false;
		}
		$sql = $this->alias_db( $context['db'], 'prepare', array( 'SELECT id, slug FROM %i WHERE id = %d AND slug = %s AND CONNECTION_ID() = %d AND CAST(@free_library_author_alias_owner AS BINARY) = CAST(%s AS BINARY) LIMIT 2' . ( $active ? ' FOR UPDATE' : '' ), $context['authors'], $context['id'], $context['slug'], $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) ) {
			return false;
		}
		$rows = $this->alias_db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		return is_array( $rows ) && array_is_list( $rows ) && 1 === count( $rows ) && is_array( $rows[0] ) && $this->canonical_author_id( $rows[0]['id'] ?? null ) === $context['id'] && ( $rows[0]['slug'] ?? null ) === $context['slug'] && $this->alias_session( $context, $active );
	}

	/**
	 * Roll back only the proved owned scope, preserving a caller's other work.
	 *
	 * @param array<string,mixed>                                                  $context Private invocation ownership.
	 * @param list<array{id:int,author_id:int,alias_name:string,type:string}>|null $preimage Complete preimage if its read succeeded.
	 * @return WP_Error Fixed unconfirmed result even after proved alias rollback.
	 */
	private function alias_abort( array $context, ?array $preimage ): WP_Error {
		if ( ! $this->alias_session( $context, true ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		$sql = $context['owned'] ? 'ROLLBACK AND NO CHAIN NO RELEASE' : $this->alias_db( $context['db'], 'prepare', array( 'ROLLBACK TO SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || ! $this->alias_session( $context, true ) || ! in_array( $this->alias_db( $context['db'], 'query', array( $sql ) ), array( 0, 1 ), true ) || ! $this->alias_session( $context, ! $context['owned'] ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		if ( null !== $preimage && ( ! $this->alias_target( $context, ! $context['owned'] ) || $preimage !== $this->alias_rows( $context, ! $context['owned'] ) ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		if ( ! $context['owned'] ) {
			$sql = $this->alias_db( $context['db'], 'prepare', array( 'RELEASE SAVEPOINT %i', $context['savepoint'] ) );
			if ( ! is_string( $sql ) || ! $this->alias_session( $context, true ) || ! in_array( $this->alias_db( $context['db'], 'query', array( $sql ) ), array( 0, 1 ), true ) || ! $this->alias_session( $context, true ) ) {
				return $this->alias_error( 'unconfirmed' );
			}
		}
		return $this->alias_error( 'unconfirmed' );
	}

	/**
	 * Replace exactly one normalized list inside an owned or borrowed SQL scope.
	 *
	 * Primary identity, storage and photo effects precede this private boundary.
	 * No action hook or provider/file operation belongs inside this scope.
	 *
	 * @param wpdb                                       $owner Captured original database object.
	 * @param string                                     $authors Canonical author table.
	 * @param string                                     $aliases Canonical alias table.
	 * @param int                                        $id Exact saved author identity.
	 * @param string                                     $slug Exact saved author slug.
	 * @param list<array{alias_name:string,type:string}> $intended Ordered normalized input.
	 * @return true|WP_Error
	 */
	private function replace_author_aliases( $owner, string $authors, string $aliases, int $id, string $slug, array $intended ): true|WP_Error {
		$result = $this->persist_author_aliases( $owner, $authors, $aliases, $id, $slug, $intended, false );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Persist one closed append or replacement operation on the retained owner.
	 *
	 * @param wpdb                                       $owner Captured original database object.
	 * @param string                                     $authors Canonical author table.
	 * @param string                                     $aliases Canonical alias table.
	 * @param int                                        $id Exact author identity.
	 * @param string                                     $slug Exact author slug.
	 * @param list<array{alias_name:string,type:string}> $intended Normalized input; exactly one row for append.
	 * @param bool                                       $append Whether this owned operation appends one alias.
	 * @return true|array{alias:array{name:string,type:string},created:bool}|WP_Error
	 */
	private function persist_author_aliases( $owner, string $authors, string $aliases, int $id, string $slug, array $intended, bool $append ): true|array|WP_Error {
		if ( $id <= 0 || '' === $authors || '' === $aliases || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
			return $this->alias_error( 'state' );
		}
		$active = $this->alias_db( $owner, 'state' );
		if ( ! is_bool( $active ) || ( $append && ( $active || 1 !== count( $intended ) ) ) || ! in_array( $this->alias_db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) ), array( 1, '1' ), true ) ) {
			return $this->alias_error( 'state' );
		}
		foreach ( array( $authors, $aliases ) as $table ) {
			$sql = $this->alias_db( $owner, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
			if ( ! is_string( $sql ) ) {
				return $this->alias_error( 'state' );
			}
			$engine = $this->alias_db( $owner, 'get_var', array( $sql ) );
			if ( ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
				return $this->alias_error( 'state' );
			}
		}
		$connection = $this->canonical_author_id( $this->alias_db( $owner, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
		if ( 0 === $connection ) {
			return $this->alias_error( 'state' );
		}
		try {
			$token     = bin2hex( random_bytes( 16 ) );
			$savepoint = 'free_library_author_alias_' . bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $error ) {
			return $this->alias_error( 'state' );
		}
		$sql = $this->alias_db( $owner, 'prepare', array( 'SET @free_library_author_alias_owner = %s', $token ) );
		if ( ! is_string( $sql ) || ! in_array( $this->alias_db( $owner, 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return $this->alias_error( 'state' );
		}
		$context = array(
			'db'         => $owner,
			'authors'    => $authors,
			'aliases'    => $aliases,
			'id'         => $id,
			'slug'       => $slug,
			'connection' => $connection,
			'token'      => $token,
			'savepoint'  => $savepoint,
			'owned'      => ! $active,
		);
		if ( ! $this->alias_session( $context, $active ) ) {
			return $this->alias_error( 'state' );
		}
		$sql = $active ? $this->alias_db( $owner, 'prepare', array( 'SAVEPOINT %i', $savepoint ) ) : 'START TRANSACTION';
		if ( ! is_string( $sql ) || ! $this->alias_session( $context, $active ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		$started = $this->alias_db( $owner, 'query', array( $sql ) );
		if ( ! in_array( $started, array( 0, 1 ), true ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		if ( ! $this->alias_session( $context, true ) || ! $this->alias_target( $context, true ) ) {
			return $this->alias_abort( $context, null );
		}
		$preimage = $this->alias_rows( $context, true );
		if ( is_wp_error( $preimage ) ) {
			return $this->alias_abort( $context, null );
		}
		$resolved = null;
		if ( $append ) {
			foreach ( $preimage as $row ) {
				if ( $row['alias_name'] === $intended[0]['alias_name'] ) {
					$resolved = array(
						'name' => $row['alias_name'],
						'type' => $row['type'],
					);
					$intended = array();
					break;
				}
			}
		} else {
			$sql = $this->alias_db( $owner, 'prepare', array( 'DELETE FROM %i WHERE author_id = %d AND CONNECTION_ID() = %d AND CAST(@free_library_author_alias_owner AS BINARY) = CAST(%s AS BINARY)', $aliases, $id, $connection, $token ) );
			if ( ! is_string( $sql ) || ! $this->alias_session( $context, true ) || count( $preimage ) !== $this->alias_db( $owner, 'query', array( $sql ) ) || ! $this->alias_session( $context, true ) ) {
				return $this->alias_abort( $context, $preimage );
			}
		}
		foreach ( $intended as $alias ) {
			$sql = $this->alias_db( $owner, 'prepare', array( 'INSERT INTO %i (author_id, alias_name, type) SELECT %d, %s, %s WHERE CONNECTION_ID() = %d AND CAST(@free_library_author_alias_owner AS BINARY) = CAST(%s AS BINARY)', $aliases, $id, $alias['alias_name'], $alias['type'], $connection, $token ) );
			if ( ! is_string( $sql ) || ! $this->alias_session( $context, true ) || 1 !== $this->alias_db( $owner, 'query', array( $sql ) ) || ! $this->alias_session( $context, true ) ) {
				return $this->alias_abort( $context, $preimage );
			}
		}
		$postimage = $this->alias_rows( $context, true );
		if ( ! is_array( $postimage ) || ( $append && ( count( $postimage ) !== count( $preimage ) + count( $intended ) || array_slice( $postimage, 0, count( $preimage ) ) !== $preimage ) ) || array_map(
			static fn( array $row ): array => array(
				'alias_name' => $row['alias_name'],
				'type'       => $row['type'],
			),
			$append ? array_slice( $postimage, count( $preimage ) ) : $postimage
		) !== $intended || ! $this->alias_target( $context, true ) ) {
			return $this->alias_abort( $context, $preimage );
		}
		$sql = $active ? $this->alias_db( $owner, 'prepare', array( 'RELEASE SAVEPOINT %i', $savepoint ) ) : 'COMMIT AND NO CHAIN NO RELEASE';
		if ( ! is_string( $sql ) || ! $this->alias_session( $context, true ) ) {
			return $this->alias_abort( $context, $preimage );
		}
		$completed = $this->alias_db( $owner, 'query', array( $sql ) );
		if ( ! in_array( $completed, array( 0, 1 ), true ) ) {
			return $active ? $this->alias_error( 'unconfirmed' ) : $this->alias_abort( $context, $preimage );
		}
		if ( ! $this->alias_session( $context, $active ) || ! $this->alias_target( $context, $active ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		$confirmed = $this->alias_rows( $context, $active );
		if ( ! is_array( $confirmed ) || ( $append ? ! $this->alias_image_contains( $postimage, $confirmed ) : $postimage !== $confirmed ) ) {
			return $this->alias_error( 'unconfirmed' );
		}
		if ( $append ) {
			return array(
				'alias'   => $resolved ?? array(
					'name' => $intended[0]['alias_name'],
					'type' => $intended[0]['type'],
				),
				'created' => null === $resolved,
			);
		}
		return true;
	}

	/**
	 * Require every proved append row to remain byte-exact under its native ID.
	 *
	 * @param list<array{id:int,author_id:int,alias_name:string,type:string}> $expected Proved postimage.
	 * @param list<array{id:int,author_id:int,alias_name:string,type:string}> $current Complete later image.
	 * @return bool Whether later appends preserve every proved native row.
	 */
	private function alias_image_contains( array $expected, array $current ): bool {
		$indexed = array_column( $current, null, 'id' );
		foreach ( $expected as $row ) {
			if ( ( $indexed[ $row['id'] ] ?? null ) !== $row ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Keep the three finite photo failures literal for translation extraction.
	 *
	 * @param string $code One of the three class-owned photo failure codes.
	 * @phpstan-param 'rest_author_photo_state_unavailable'|'rest_author_photo_conflict'|'rest_author_photo_save_failed' $code
	 * @return WP_Error Exact failure message and status.
	 */
	private function photo_error( string $code ): WP_Error {
		return match ( $code ) {
			'rest_author_photo_state_unavailable' => new WP_Error( $code, __( 'The author photo state could not be checked.', 'free-library' ), array( 'status' => 503 ) ),
			'rest_author_photo_conflict' => new WP_Error( $code, __( 'The author photo changed while it was being saved.', 'free-library' ), array( 'status' => 409 ) ),
			'rest_author_photo_save_failed' => new WP_Error( $code, __( 'The author photo could not be saved.', 'free-library' ), array( 'status' => 500 ) ),
		};
	}

	/**
	 * Read the exact post-primary state on the captured owner before or after copy I/O.
	 *
	 * @param wpdb   $owner Captured original database object.
	 * @param string $authors_table Trusted canonical authors table.
	 * @param int    $author_id Exact target identity.
	 * @return array<string,string|null>|WP_Error Normalized fixed fields or refusal.
	 */
	private function read_photo_snapshot( $owner, string $authors_table, int $author_id ): array|WP_Error {
		try {
			$sql = $this->alias_db( $owner, 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2', $authors_table, $author_id ) );
			if ( ! is_string( $sql ) ) {
				return $this->photo_error( 'rest_author_photo_state_unavailable' );
			}
			$owner->last_result = array();
			$result             = $this->alias_db( $owner, 'query', array( $sql ) );
			$native             = get_object_vars( $owner );
			$rows               = $native['last_result'] ?? null;
			if ( 1 !== $result || 1 !== ( $native['num_rows'] ?? null ) || ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows ) || ! $rows[0] instanceof stdClass || stdClass::class !== get_class( $rows[0] ) ) {
				return $this->photo_error( 'rest_author_photo_state_unavailable' );
			}
			return $this->normalize_photo_snapshot( $rows[0], $author_id );
		} catch ( Throwable $error ) {
			return $this->photo_error( 'rest_author_photo_state_unavailable' );
		}
	}

	/**
	 * Normalize exact native or anticipated author fields without default guesses.
	 *
	 * @param stdClass $row Complete author row.
	 * @param int      $author_id Exact target identity.
	 * @return array<string,string|null>|WP_Error Fixed fields or finite refusal.
	 */
	private function normalize_photo_snapshot( stdClass $row, int $author_id ): array|WP_Error {
		$raw      = get_object_vars( $row );
		$snapshot = array();
		foreach ( array( 'id', 'slug', 'author_type', 'network_user_id', 'photo_path', 'og_photo_path' ) as $field ) {
			if ( ! array_key_exists( $field, $raw ) || ( null !== $raw[ $field ] && ! is_string( $raw[ $field ] ) && ! is_int( $raw[ $field ] ) ) ) {
				return $this->photo_error( 'rest_author_photo_state_unavailable' );
			}
			$snapshot[ $field ] = null === $raw[ $field ] ? null : (string) $raw[ $field ];
		}
		if ( (string) $author_id !== $snapshot['id'] ) {
			return $this->photo_error( 'rest_author_photo_state_unavailable' );
		}
		return $snapshot;
	}

	/**
	 * Atomically persist canonical photo paths against their exact preimage.
	 *
	 * Earlier metadata and copied files remain retained on every uncertain outcome.
	 * The captured object joins caller work without proving physical-session continuity.
	 *
	 * @param wpdb                      $owner Captured original database object.
	 * @param string                    $authors_table Trusted canonical authors table.
	 * @param int                       $author_id Exact target identity.
	 * @param array<string,string|null> $before Exact normalized post-primary snapshot.
	 * @param array<string,string>      $updates Complete two-field canonical photo-path tuple.
	 * @return true|WP_Error Checked persistence or finite refusal.
	 */
	private function persist_photo_tuple( $owner, string $authors_table, int $author_id, array $before, array $updates ): bool|WP_Error {
		$values = array( $authors_table, $updates['photo_path'], $updates['og_photo_path'], $author_id );
		$where  = array( 'id = %d' );
		foreach ( array( 'slug', 'author_type', 'network_user_id', 'photo_path', 'og_photo_path' ) as $field ) {
			if ( null === $before[ $field ] ) {
				$where[] = $field . ' IS NULL';
			} else {
				$where[]  = 'CAST(' . $field . ' AS BINARY) = CAST(%s AS BINARY)';
				$values[] = $before[ $field ];
			}
		}
		$sql = $this->alias_db( $owner, 'prepare', array( 'UPDATE %i SET photo_path = %s, og_photo_path = %s WHERE ' . implode( ' AND ', $where ), $values ) );
		if ( ! is_string( $sql ) ) {
			return $this->photo_error( 'rest_author_photo_save_failed' );
		}
		$result = $this->alias_db( $owner, 'query', array( $sql ) );
		if ( 0 !== $result && 1 !== $result ) {
			return $this->photo_error( 'rest_author_photo_save_failed' );
		}
		if ( 0 === $result ) {
			return $this->photo_error( 'rest_author_photo_conflict' );
		}
		$after = $this->read_photo_snapshot( $owner, $authors_table, $author_id );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		$desired = $before;
		foreach ( $updates as $field => $value ) {
			$desired[ $field ] = (string) $value;
		}
		if ( $desired !== $after ) {
			return $this->photo_error( 'rest_author_photo_conflict' );
		}
		return true;
	}

	/**
	 * Preserve a stored photo path without adopting another managed asset.
	 *
	 * @param array<string,mixed> $author_data_array Supplied author fields.
	 * @param object|null         $existing_author   Existing target author row, when updating.
	 * @return true|WP_Error Admission or finite photo-path failure.
	 */
	private function assert_photo_path_owned( $author_data_array, $existing_author = null ) {
		if ( ! array_key_exists( 'photo_path', $author_data_array ) ) {
			return true;
		}
		$photo_path = sanitize_text_field( $author_data_array['photo_path'] );
		if ( '' === $photo_path || ( $existing_author && ( $existing_author->photo_path ?? '' ) === $photo_path ) ) {
			return true;
		}
		return new WP_Error( 'rest_author_photo_path_invalid', __( 'Select a Media Library attachment to change the author photo.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Normalize supplied non-null name components once before any lookup.
	 *
	 * @param array<string,mixed> $input Decoded author input.
	 * @return array<string,string>|WP_Error Normalized supplied values or addressed failure.
	 */
	private function normalize_name_components( array $input ): array|WP_Error {
		$components = array();
		foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
			if ( ! isset( $input[ $field ] ) ) {
				continue;
			}
			if ( ! is_scalar( $input[ $field ] ) ) {
				return new WP_Error(
					'rest_invalid_author',
					__( 'Provide one value per name component.', 'free-library' ),
					array(
						'status' => 400,
						'field'  => $field,
					)
				);
			}
			$components[ $field ] = sanitize_text_field( $input[ $field ] );
		}
		return $components;
	}

	/**
	 * Format the admitted ordered components, retaining a literal zero.
	 *
	 * @param array<string,string|null> $components Admitted supplied/current components.
	 * @return string Canonical structured-person label.
	 */
	private function format_structured_name( array $components ): string {
		$parts = array();
		foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name' ) as $field ) {
			$value = $components[ $field ] ?? '';
			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}
		$name   = implode( ' ', $parts );
		$suffix = $components['honorific_suffix'] ?? '';
		if ( '' !== $suffix ) {
			$name .= ( '' !== $name ? ', ' : '' ) . $suffix;
		}
		return $name;
	}

	/**
	 * Compose supplied components over only consumed current native values.
	 *
	 * @param array<string,string> $supplied Normalized non-null supplied components.
	 * @param stdClass|null        $current Locked current row, or new-author defaults.
	 * @return array<string,string|null>|WP_Error Complete exact intended component tuple.
	 */
	private function current_name_components( array $supplied, ?stdClass $current ): array|WP_Error {
		$components = array();
		foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
			if ( array_key_exists( $field, $supplied ) ) {
				$components[ $field ] = $supplied[ $field ];
			} elseif ( null === $current ) {
				$components[ $field ] = '';
			} elseif ( property_exists( $current, $field ) && ( null === $current->{$field} || is_string( $current->{$field} ) ) ) {
				$components[ $field ] = $current->{$field};
			} else {
				return new WP_Error( 'rest_author_name_state_unavailable', __( 'The structured author name could not be checked.', 'free-library' ), array( 'status' => 503 ) );
			}
		}
		return $components;
	}

	/**
	 * Prepare and persist the canonical author row. The returned values are
	 * deliberately limited to what the historical media/alias tail needs.
	 *
	 * Positive host identity writes serialize on the WordPress user row.
	 * A caller transaction is joined, never completed by this service; an
	 * owned transaction is committed before the side-effecting tail runs.
	 *
	 * @param mixed $author_data_array Raw submitted author input.
	 * @return array<string,mixed>|WP_Error
	 * @throws Throwable When normalization throws outside a primary transaction.
	 */
	private function prepare_and_persist_primary_author( $author_data_array, bool $new_person = false ) {
		$author_data_array = free_library_decode_input( $author_data_array );
		if ( ! is_array( $author_data_array ) ) {
			return new WP_Error(
				'rest_invalid_author',
				__( 'Provide an author object.', 'free-library' ),
				array(
					'status' => 400,
					'field'  => 'author',
				)
			);
		}
		if ( ! empty( $author_data_array['photo_gdrive_id'] ) || ! empty( $author_data_array['og_photo_id'] ) ) {
			return new WP_Error( 'rest_author_legacy_photo_input', __( 'Select a Media Library attachment to change the author photo.', 'free-library' ), array( 'status' => 400 ) );
		}
		$author_id = $this->optional_input_id( $author_data_array['author_id'] ?? null );
		if ( null === $author_id ) {
			return new WP_Error(
				'rest_invalid_author',
				__( 'A valid author identity is required.', 'free-library' ),
				array(
					'status' => 400,
					'field'  => 'author_id',
				)
			);
		}
		$known = $this->admit_certainty_input( $author_data_array );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		$identifiers       = $known['identifiers'];
		$selected_photo_id = $this->optional_input_id( $author_data_array['photo_id'] ?? null );
		if ( null === $selected_photo_id ) {
			return new WP_Error(
				'rest_invalid_author',
				__( 'Select a valid photo attachment.', 'free-library' ),
				array(
					'status' => 400,
					'field'  => 'photo_id',
				)
			);
		}
		$requested_network_user_id = $this->optional_input_id( $author_data_array['network_user_id'] ?? null );
		if ( null === $requested_network_user_id ) {
			return new WP_Error(
				'rest_invalid_network_author',
				__( 'Select a valid linked user.', 'free-library' ),
				array(
					'status' => 400,
					'field'  => 'network_user_id',
				)
			);
		}
		if ( array_key_exists( 'user_email', $author_data_array ) && null !== $author_data_array['user_email'] && ! is_string( $author_data_array['user_email'] ) ) {
			return new WP_Error(
				'rest_invalid_author',
				__( 'Provide one email address.', 'free-library' ),
				array(
					'status' => 400,
					'field'  => 'user_email',
				)
			);
		}

		$profile_admission = Free_Library_Author_Profile_Input::validate( $author_data_array );
		if ( is_wp_error( $profile_admission ) ) {
			return $profile_admission;
		}

		$name_components = $this->normalize_name_components( $author_data_array );
		if ( is_wp_error( $name_components ) ) {
			return $name_components;
		}

		global $wpdb;

		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$aliases_table = $db_manager->get_table_name( 'author_aliases' );

		$has_structured  = array_key_exists( 'is_structured', $author_data_array );
		$has_entity_type = array_key_exists( 'entity_type', $author_data_array );
		$is_structured   = $has_structured && ! empty( $author_data_array['is_structured'] );
		$entity_type     = $has_entity_type ? sanitize_text_field( $author_data_array['entity_type'] ) : 'person';

		$author_name      = '';
		$plain_input_name = '';
		if ( $is_structured && 'person' === $entity_type ) {
			$author_name = $this->format_structured_name( $name_components );
		} else {
			$raw_name         = isset( $author_data_array['name'] ) ? sanitize_text_field( wp_unslash( $author_data_array['name'] ) ) : '';
			$author_name      = preg_replace( '/ \((Ed\.|Editor|Speaker|Organiser)\)$/i', '', $raw_name );
			$plain_input_name = $author_name;
		}

		$author_slug_from_param = isset( $author_data_array['slug'] ) ? sanitize_text_field( $author_data_array['slug'] ) : '';

		// Preserve selector priority; positive identity repeats its read under lock later.
		$primary_database = $wpdb;
		if ( $author_id > 0 ) {
			$existing_author = $this->read_primary_author( $primary_database, $authors_table, 'id', $author_id );
		} elseif ( '' !== $author_slug_from_param ) {
			$existing_author = $this->read_primary_author( $primary_database, $authors_table, 'slug', $author_slug_from_param );
		} elseif ( $new_person ) {
			if ( '' !== $author_name && ! rest_sanitize_boolean( $author_data_array['allow_same_name'] ?? false ) ) {
				$taken = $this->refuse_taken_name( $primary_database, $authors_table, $author_name );
				if ( is_wp_error( $taken ) ) {
					return $taken;
				}
			}
			$existing_author = null;
		} else {
			$existing_author = $this->read_primary_author( $primary_database, $authors_table, 'name', $author_name );
		}
		if ( is_wp_error( $existing_author ) ) {
			return $existing_author;
		}

		$has_explicit_author_selector = $author_id > 0 || '' !== $author_slug_from_param;
		if ( $has_explicit_author_selector && ! $existing_author ) {
			return new WP_Error( 'rest_author_not_found', __( 'Author with provided ID not found.', 'free-library' ), array( 'status' => 400 ) );
		}

		if ( $existing_author ) {
			if ( ! $has_structured ) {
				$is_structured = ! empty( $existing_author->is_structured );
			}
			if ( ! $has_entity_type ) {
				$stored_entity_type = $existing_author->entity_type;
				$entity_type        = $stored_entity_type ? $stored_entity_type : 'person';
			}
		}

		$has_input_author_name = '' !== $author_name;

		if ( $existing_author && '' === $author_name ) {
			$author_name = $existing_author->name;
		}

		if ( '' === $author_name ) {
			return new WP_Error( 'rest_author_name_required', __( 'Author name is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		$photo_path_guard = $this->assert_photo_path_owned( $author_data_array, $existing_author );
		if ( is_wp_error( $photo_path_guard ) ) {
			return $photo_path_guard;
		}

		$has_bio                   = array_key_exists( 'bio', $author_data_array );
		$has_type                  = array_key_exists( 'type', $author_data_array );
		$old_network_user_id       = $existing_author ? $this->positive_id( $existing_author->network_user_id ?? 0 ) : 0;
		$network_identity_supplied = array_key_exists( 'network_user_id', $author_data_array ) || array_key_exists( 'user_email', $author_data_array );
		$network_user_id           = $requested_network_user_id;
		if ( ( $network_user_id <= 0 || ! get_userdata( $network_user_id ) ) && array_key_exists( 'user_email', $author_data_array ) && '' !== trim( (string) $author_data_array['user_email'] ) ) {
			$user = get_user_by( 'email', $author_data_array['user_email'] );
			if ( $user && (int) $user->ID > 0 && get_userdata( (int) $user->ID ) ) {
				$network_user_id = (int) $user->ID;
			}
		}
		if ( $network_user_id <= 0 && $existing_author && ! array_key_exists( 'network_user_id', $author_data_array ) && ! array_key_exists( 'user_email', $author_data_array ) ) {
			$network_user_id = $old_network_user_id;
		}

		if ( $has_type ) {
			$author_type = sanitize_text_field( $author_data_array['type'] );
		} elseif ( $existing_author ) {
			$author_type = $existing_author->author_type;
		} else {
			$author_type = 'custom';
		}

		if ( ! in_array( $author_type, array( 'network', 'custom' ), true ) ) {
			return new WP_Error( 'rest_invalid_author_type', __( 'Author type must be network or custom.', 'free-library' ), array( 'status' => 400 ) );
		}

		$existing_network_identity_mismatch = $existing_author
			&& 'network' === (string) ( $existing_author->author_type ?? '' )
			&& $old_network_user_id > 0
			&& $network_identity_supplied
			&& $network_user_id !== $old_network_user_id;
		if ( 'network' === $author_type ) {
			if ( $network_user_id <= 0 || ! get_userdata( $network_user_id ) ) {
				if ( $existing_network_identity_mismatch ) {
					return $this->author_error( 'rest_network_author_identity_conflict', static fn() => __( 'The existing Network author cannot be reassigned to another user.', 'free-library' ), 409 );
				}
				return new WP_Error( 'rest_invalid_network_author', __( 'A valid network user is required for a network author.', 'free-library' ), array( 'status' => 400 ) );
			}
		} else {
			// Existing custom rows carrying a positive identity are legacy
			// conflicts. Do not silently unlink or retype those rows.
			$network_user_id = 0;
		}

		$needs_identity_transaction = $network_user_id > 0 || $old_network_user_id > 0;
		// Identifiers of a new person are saved with the record or not at all.
		$needs_primary_transaction  = $needs_identity_transaction || null !== $existing_author || ! empty( $identifiers );
		$owns_transaction           = false;
		$primary_commit_attempted   = false;
		try {
			if ( $needs_primary_transaction ) {
				if ( ( $GLOBALS['wpdb'] ?? null ) !== $primary_database ) {
					return $this->author_error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				$engine_sql = $this->alias_db( $primary_database, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $authors_table ) );
				$engine     = is_string( $engine_sql ) ? $this->alias_db( $primary_database, 'get_var', array( $engine_sql ) ) : null;
				if ( ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
					return $this->author_error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				$transaction = $this->begin_or_join_transaction( $primary_database );
				if ( is_wp_error( $transaction ) ) {
					return $transaction;
				}
				$owns_transaction = (bool) $transaction;
				if ( ( $GLOBALS['wpdb'] ?? null ) !== $primary_database ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}

				if ( $needs_identity_transaction ) {
					$user_ids = array_values(
						array_unique(
							array_filter(
								array( $network_user_id, $old_network_user_id ),
								static function ( $id ) {
									return (int) $id > 0;
								}
							)
						)
					);
					usort(
						$user_ids,
						static function ( $left, $right ) {
							return (int) $left <=> (int) $right;
						}
					);
					$users_table = $this->users_table( $primary_database );
					foreach ( $user_ids as $identity_user_id ) {
						$locked_user = $this->read_locked_identity_id( $primary_database, $users_table, 'user', (int) $identity_user_id );
						if ( is_wp_error( $locked_user ) ) {
							return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The Network user could not be locked.', 'free-library' ), 503 );
						}
						if ( $locked_user !== (int) $identity_user_id ) {
							return $this->identity_abort( $primary_database, $owns_transaction, 'rest_invalid_network_author', static fn() => __( 'A valid Network user is required for a Network author.', 'free-library' ), 400 );
						}
					}
				}

				// Re-read the selected author after acquiring the identity lock.
				// The locked row is authoritative for the rest of this operation.
				if ( $author_id > 0 ) {
					$locked_matches = $this->read_primary_author_rows( $primary_database, $authors_table, 'locked_id', $author_id );
				} elseif ( '' !== $author_slug_from_param ) {
					$locked_matches = $this->read_primary_author_rows( $primary_database, $authors_table, 'locked_slug', $author_slug_from_param );
				} elseif ( $new_person ) {
					$locked_matches = array();
				} else {
					$locked_matches = $this->read_primary_author_rows( $primary_database, $authors_table, 'locked_name', $author_name );
				}
				if ( is_wp_error( $locked_matches ) ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The author identity could not be checked.', 'free-library' ), 503 );
				}
				$locked_match_count = count( $locked_matches );
				if ( 2 === $locked_match_count ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'Multiple authors match this identity and require explicit repair.', 'free-library' ), 409 );
				}
				$locked_existing = $locked_matches[0] ?? null;
				if ( $existing_author && ! $locked_existing ) {
					if ( $has_explicit_author_selector ) {
						return $this->identity_abort( $primary_database, $owns_transaction, 'rest_author_not_found', static fn() => __( 'Author with provided ID not found.', 'free-library' ), 400 );
					}
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The author identity changed while it was being saved.', 'free-library' ), 409 );
				}
				if ( $existing_author ) {
					if ( ! $this->same_author_identity( $existing_author, $locked_existing ) ) {
						return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The author identity changed while it was being saved.', 'free-library' ), 409 );
					}
				}
				if ( $locked_existing ) {
					$existing_author = $locked_existing;
					if ( ! $has_structured ) {
						$is_structured = ! empty( $locked_existing->is_structured );
					}
					if ( ! $has_entity_type ) {
						$entity_type = ! empty( $locked_existing->entity_type ) ? $locked_existing->entity_type : 'person';
					}
					if ( ! $has_input_author_name ) {
						$author_name = $locked_existing->name;
					}
					if ( '' === $author_name ) {
						return $this->identity_abort( $primary_database, $owns_transaction, 'rest_author_name_required', static fn() => __( 'Author name is required.', 'free-library' ), 400 );
					}
					$photo_path_guard = $this->assert_photo_path_owned( $author_data_array, $locked_existing );
					if ( is_wp_error( $photo_path_guard ) ) {
						$photo_path_error_data = $photo_path_guard->get_error_data();
						$photo_path_status     = is_array( $photo_path_error_data ) ? (int) ( $photo_path_error_data['status'] ?? 400 ) : 400;
						return $this->identity_abort(
							$primary_database,
							$owns_transaction,
							$photo_path_guard->get_error_code(),
							$photo_path_guard->get_error_message(),
							$photo_path_status
						);
					}
				}
				if ( $locked_existing
					&& 'network' === (string) ( $locked_existing->author_type ?? '' )
					&& $this->positive_id( $locked_existing->network_user_id ?? 0 ) > 0
					&& $network_user_id !== $this->positive_id( $locked_existing->network_user_id ?? 0 ) ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The existing Network author cannot be reassigned to another user.', 'free-library' ), 409 );
				}
				if ( $existing_author
					&& 'custom' === (string) ( $existing_author->author_type ?? '' )
					&& ( $network_user_id > 0 || $this->positive_id( $existing_author->network_user_id ?? 0 ) > 0 ) ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The existing custom author carries a Network identity and cannot be retyped automatically.', 'free-library' ), 409 );
				}
				if ( $existing_author && $old_network_user_id > 0 && 'custom' === (string) $author_type ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The existing Network author cannot be retyped or unlinked automatically.', 'free-library' ), 409 );
				}
				if ( $network_user_id > 0 ) {
					$duplicate_id = $this->read_locked_identity_id( $primary_database, $authors_table, 'duplicate', $network_user_id, $existing_author ? (int) $existing_author->id : 0 );
					if ( is_wp_error( $duplicate_id ) ) {
						return $this->identity_abort( $primary_database, $owns_transaction, $duplicate_id->get_error_code(), $duplicate_id->get_error_message(), (int) ( $duplicate_id->get_error_data()['status'] ?? 503 ) );
					}
					if ( $duplicate_id > 0 ) {
						return $this->identity_abort( $primary_database, $owns_transaction, 'rest_duplicate_network_author', static fn() => __( 'That network user already has a canonical Library author profile.', 'free-library' ), 409, array( 'author_id' => $duplicate_id ) );
					}
				}
			}

			$derived_components = null;
			if ( $is_structured && 'person' === $entity_type && ( ! $existing_author || isset( $author_data_array['name'] ) || $has_structured || $has_entity_type || array() !== $name_components ) ) {
				$derived_components = $this->current_name_components( $name_components, $existing_author );
				if ( is_wp_error( $derived_components ) ) {
					if ( $needs_primary_transaction ) {
						return $this->identity_abort( $primary_database, $owns_transaction, $derived_components->get_error_code(), $derived_components->get_error_message(), 503 );
					}
					return $derived_components;
				}
				$author_name = $this->format_structured_name( $derived_components );
				if ( isset( $author_data_array['name'] ) && array() === $name_components && ! $has_structured && ! $has_entity_type && $plain_input_name !== $author_name ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_author_name_components_required', static fn() => __( 'Edit the name components or switch to a plain name.', 'free-library' ), 400, array( 'field' => 'name' ) );
				}
				if ( '' === $author_name ) {
					if ( $needs_primary_transaction ) {
						return $this->identity_abort( $primary_database, $owns_transaction, 'rest_author_name_required', static fn() => __( 'Author name is required.', 'free-library' ), 400 );
					}
					return new WP_Error( 'rest_author_name_required', __( 'Author name is required.', 'free-library' ), array( 'status' => 400 ) );
				}
			}

			// Generate the same deterministic slug as the historical service.
			$slug = $existing_author ? $existing_author->slug : '';
			if ( ! $existing_author || $author_name !== $existing_author->name ) {
				$slug_base = sanitize_title( $author_name );
				if ( '' === trim( $slug_base ) ) {
					$slug_base = 'author';
				}
				$slug          = $slug_base;
				$i             = 2;
				$slug_database = $primary_database;
				while ( true ) {
					$slug_id = $this->read_slug_collision( $slug_database, $authors_table, $slug, $existing_author ? (int) $existing_author->id : null );
					if ( is_wp_error( $slug_id ) ) {
						if ( $needs_primary_transaction ) {
							return $this->identity_abort( $slug_database, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The author slug could not be checked.', 'free-library' ), 503 );
						}
						return $slug_id;
					}
					// An address that somebody else had still leads to them.
					$former = null === $slug_id ? Free_Library_Author_Addresses::find( $slug ) : null;
					if ( null === $slug_id && ( null === $former || ( $existing_author && (int) $existing_author->id === $former ) ) ) {
						break;
					}
					$slug = $slug_base . '-' . ( $i++ );
				}
			}
			if ( ! is_string( $slug ) || '' === trim( $slug ) ) {
				if ( $needs_primary_transaction ) {
					return $this->identity_abort( $primary_database, $owns_transaction, 'rest_author_slug_invalid', static fn() => __( 'The author slug could not be generated.', 'free-library' ), 400 );
				}
				return new WP_Error( 'rest_author_slug_invalid', __( 'The author slug could not be generated.', 'free-library' ), array( 'status' => 400 ) );
			}

			$author_data = array(
				'name'          => $author_name,
				'slug'          => $slug,
				'author_type'   => $author_type,
				'entity_type'   => $entity_type,
				'is_structured' => $is_structured ? 1 : 0,
				'date_modified' => current_time( 'mysql' ),
			);

			foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
				if ( array_key_exists( $field, $name_components ) ) {
					$author_data[ $field ] = $name_components[ $field ];
				} elseif ( ! $existing_author ) {
					$author_data[ $field ] = '';
				}
			}

			$struct_fields = array( 'date_of_birth', 'date_of_death' );
			foreach ( $struct_fields as $field ) {
				if ( isset( $author_data_array[ $field ] ) ) {
					$author_data[ $field ] = sanitize_text_field( $author_data_array[ $field ] );
				} elseif ( ! $existing_author ) {
					$author_data[ $field ] = '';
				}
			}

			if ( isset( $author_data_array['network_user_id'] ) || isset( $author_data_array['user_email'] ) || ! $existing_author ) {
				$author_data['network_user_id'] = $network_user_id;
			}

			if ( $has_bio ) {
				$author_data['bio'] = wp_kses_post( wp_unslash( $author_data_array['bio'] ) );
			} elseif ( ! $existing_author ) {
				$author_data['bio'] = '';
			}

			if ( isset( $author_data_array['override_bio'] ) ) {
				$author_data['override_bio'] = $author_data_array['override_bio'] ? 1 : 0;
			} elseif ( ! $existing_author ) {
				$author_data['override_bio'] = 0;
			}

			if ( isset( $author_data_array['override_photo'] ) ) {
				$author_data['override_photo'] = $author_data_array['override_photo'] ? 1 : 0;
			} elseif ( ! $existing_author ) {
				$author_data['override_photo'] = 0;
			}

			if ( ! $existing_author ) {
				$author_data['photo_path']    = '';
				$author_data['og_photo_path'] = '';
			} elseif ( 0 === $selected_photo_id ) {
				if ( array_key_exists( 'photo_path', $author_data_array ) ) {
					$author_data['photo_path'] = sanitize_text_field( $author_data_array['photo_path'] );
				}
			}

			$photo_expected = null;
			if ( $selected_photo_id > 0 && $existing_author ) {
				$photo_target_id = $author_id > 0 ? $author_id : (int) ( $existing_author->id ?? 0 );
				$photo_expected  = $photo_target_id > 0
					? $this->normalize_photo_snapshot( $existing_author, $photo_target_id )
					: $this->photo_error( 'rest_author_photo_state_unavailable' );
				if ( ! is_wp_error( $photo_expected ) ) {
					$photo_expected = $this->normalize_photo_snapshot( (object) array_merge( get_object_vars( $existing_author ), $author_data ), $photo_target_id );
				}
				if ( is_wp_error( $photo_expected ) ) {
					return $this->identity_abort( $primary_database, $owns_transaction, $photo_expected->get_error_code(), $photo_expected->get_error_message(), 503 );
				}
			}

			foreach ( array( 'certainty', 'certainty_note' ) as $field ) {
				if ( array_key_exists( $field, $known ) ) {
					$author_data[ $field ] = $known[ $field ];
				}
			}

			if ( ! $existing_author ) {
				$author_data['date_created'] = current_time( 'mysql' );
			}
			$write_database = $primary_database;
			$author_id      = $this->persist_primary_author_row( $write_database, $authors_table, $author_data, $existing_author ? $this->canonical_author_id( $existing_author->id ?? null ) : null );
			if ( is_wp_error( $author_id ) ) {
				if ( $needs_primary_transaction ) {
					return $this->identity_abort( $write_database, $owns_transaction, 'rest_network_author_save_failed', static fn() => __( 'The canonical Library author could not be saved.', 'free-library' ), 500 );
				}
				return $author_id;
			}
			if ( $existing_author && $slug !== $existing_author->slug ) {
				$led = Free_Library_Author_Addresses::remember( $author_id, (string) $existing_author->slug );
				if ( is_wp_error( $led ) ) {
					return $this->identity_abort( $write_database, $owns_transaction, $led->get_error_code(), $led->get_error_message(), 500 );
				}
			}
			if ( null !== $identifiers && ( $existing_author || array() !== $identifiers ) ) {
				$stored = Free_Library_Author_Identifiers::write( $author_id, $identifiers );
				if ( is_wp_error( $stored ) ) {
					return $this->identity_abort( $write_database, $owns_transaction, $stored->get_error_code(), $stored->get_error_message(), 500 );
				}
			}
			if ( $needs_primary_transaction ) {
				$persisted = $this->read_primary_author( $write_database, $authors_table, 'locked_id', $author_id );
				if ( is_wp_error( $persisted ) || null === $persisted ) {
					return $this->identity_abort( $write_database, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The canonical Library author could not be read back.', 'free-library' ), 503 );
				}
				if ( null !== $derived_components ) {
					$readback_components = $this->current_name_components( array(), $persisted );
					if ( is_wp_error( $readback_components ) ) {
						return $this->identity_abort( $write_database, $owns_transaction, $readback_components->get_error_code(), $readback_components->get_error_message(), 503 );
					}
				}
				if ( ! $this->identity_readback_matches( $persisted, $author_id, $author_type, $network_user_id, $author_data, $derived_components ) ) {
					return $this->identity_abort( $write_database, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The canonical Library author identity changed while it was being saved.', 'free-library' ), 409 );
				}
				if ( $owns_transaction ) {
					$primary_commit_attempted = true;
					if ( ! $this->commit_transaction( $write_database ) ) {
						return $this->author_error( 'rest_network_author_commit_failed', static fn() => __( 'The canonical Library author transaction could not be committed.', 'free-library' ), 503 );
					}
				}
				if ( ( $GLOBALS['wpdb'] ?? null ) !== $write_database ) {
					return $this->author_error( 'rest_network_author_commit_failed', static fn() => __( 'The canonical Library author transaction could not be committed.', 'free-library' ), 503 );
				}
			}
		} catch ( Throwable $error ) {
			if ( ! $needs_primary_transaction ) {
				throw $error;
			}
			if ( $primary_commit_attempted ) {
				return $this->author_error( 'rest_network_author_commit_failed', static fn() => __( 'The canonical Library author transaction could not be committed.', 'free-library' ), 503 );
			}
			return $this->identity_abort( $primary_database, $owns_transaction, 'rest_network_author_save_failed', static fn() => __( 'The canonical Library author could not be saved.', 'free-library' ), 500 );
		}

		if ( $selected_photo_id > 0 && ! $existing_author ) {
			$photo_expected = $this->normalize_photo_snapshot( (object) array_merge( $author_data, array( 'id' => (int) $author_id ) ), (int) $author_id );
			if ( is_wp_error( $photo_expected ) ) {
				return $photo_expected;
			}
		}

		return array(
			'authors_table'     => $authors_table,
			'aliases_table'     => $aliases_table,
			'author_id'         => (int) $author_id,
			'slug'              => $slug,
			'selected_photo_id' => $selected_photo_id,
			'photo_expected'    => $photo_expected,
			'existing_author'   => $existing_author,
			'input'             => $author_data_array,
		);
	}

	/**
	 * Check the certainty, note and identifiers that were submitted. Fields that
	 * are absent stay as they are stored.
	 *
	 * @param array<array-key,mixed> $input Submitted author input.
	 * @return array{identifiers:array<string,string>|null,certainty?:string,certainty_note?:string|null}|WP_Error
	 */
	private function admit_certainty_input( array $input ): array|WP_Error {
		$known = array( 'identifiers' => null );
		if ( array_key_exists( 'certainty', $input ) ) {
			if ( ! in_array( $input['certainty'], Free_Library_Author_Identifiers::CERTAINTIES, true ) ) {
				return new WP_Error( 'author_certainty_invalid', __( 'Choose as printed, probable or confirmed.', 'free-library' ), array( 'status' => 400 ) );
			}
			$known['certainty'] = (string) $input['certainty'];
		}
		if ( array_key_exists( 'certainty_note', $input ) ) {
			$note = $input['certainty_note'];
			$note = is_string( $note ) ? sanitize_textarea_field( $note ) : $note;
			if ( ( null !== $note && ! is_string( $note ) ) || mb_strlen( (string) $note, 'UTF-8' ) > Free_Library_Author_Identifiers::NOTE_LENGTH ) {
				return new WP_Error( 'author_certainty_note_invalid', __( 'The note must be plain text of at most 2,000 characters.', 'free-library' ), array( 'status' => 400 ) );
			}
			$known['certainty_note'] = '' === (string) $note ? null : $note;
		}
		if ( array_key_exists( 'identifiers', $input ) ) {
			// An empty object, which arrives as an empty array, clears them all.
			$values = is_object( $input['identifiers'] ) ? get_object_vars( $input['identifiers'] ) : $input['identifiers'];
			if ( ! is_array( $values ) ) {
				return new WP_Error( 'author_identifier_invalid', __( 'Give the identifiers by name, for example viaf or orcid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$admitted = Free_Library_Author_Identifiers::admit( $values );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			$known['identifiers'] = $admitted;
		}
		return $known;
	}

	/**
	 * Refuse a new person whose name somebody has already, and say who.
	 *
	 * @param wpdb   $owner         Captured original database.
	 * @param string $authors_table Canonical author table.
	 * @param string $name          Name of the new person.
	 * @return true|WP_Error
	 */
	private function refuse_taken_name( $owner, string $authors_table, string $name ): true|WP_Error {
		$owner->last_error = '';
		$rows              = $owner->get_results( $owner->prepare( 'SELECT id, name, slug FROM %i WHERE name = %s ORDER BY id LIMIT 20', $authors_table, $name ) );
		if ( ! is_array( $rows ) || ! empty( $owner->last_error ) ) {
			return new WP_Error( 'rest_network_author_lookup_failed', __( 'The author identity could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( array() === $rows ) {
			return true;
		}
		return new WP_Error(
			'author_name_exists',
			__( 'Somebody has this name already. Choose that person, or say that this is another one.', 'free-library' ),
			array(
				'status' => 409,
				'people' => array_map(
					static fn( $row ): array => array(
						'id'   => (int) $row->id,
						'name' => (string) $row->name,
						'slug' => (string) $row->slug,
					),
					$rows
				),
			)
		);
	}

	/**
	 * Admit one native primary write and its exact positive identity.
	 *
	 * This boundary owns no transaction or physical-session proof. Ordinary
	 * writes may already have persisted when their acknowledgement is uncertain.
	 *
	 * @param wpdb                $owner Captured original database.
	 * @param string              $authors_table Canonical author table.
	 * @param array<string,mixed> $author_data Existing normalized primary data.
	 * @param int|null            $existing_id Exact existing target, or creation.
	 * @return positive-int|WP_Error
	 */
	private function persist_primary_author_row( $owner, string $authors_table, array $author_data, ?int $existing_id ): int|WP_Error {
		$failure  = new WP_Error( 'rest_author_save_failed', __( 'The Library author save could not be confirmed.', 'free-library' ), array( 'status' => 500 ) );
		$previous = null;
		$result   = $failure;
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $owner || ( null !== $existing_id && ( $existing_id <= 0 || $this->canonical_author_id( $existing_id ) !== $existing_id ) ) ) {
				return $failure;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->alias_suppression( $previous ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$owner->last_error = '';
			if ( null === $existing_id ) {
				$owner->insert_id = 0;
				$written          = $owner->insert( $authors_table, $author_data );
				$created_id       = $this->canonical_author_id( $owner->insert_id );
				if ( 1 === $written && $created_id > 0 && $this->alias_diagnostic( $owner ) ) {
					$result = $created_id;
				}
			} else {
				$written = $owner->update( $authors_table, $author_data, array( 'id' => $existing_id ) );
				if ( in_array( $written, array( 0, 1 ), true ) && $this->alias_diagnostic( $owner ) ) {
					$result = $existing_id;
				}
			}
		} catch ( Throwable $error ) {
			$result = $failure;
		} finally {
			try {
				$owner->last_error = '';
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->alias_suppression( $restored ) || ! $this->alias_diagnostic( $owner ) ) {
						$result = $failure;
					}
				}
			} catch ( Throwable $error ) {
				$result = $failure;
			}
		}
		return $result;
	}

	/**
	 * Admit only consumed native fields, retaining the original row unchanged.
	 *
	 * @param mixed $row Native default-object row.
	 * @return bool
	 */
	private function admits_primary_author_row( $row ): bool {
		if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
			return false;
		}
		$fields = get_object_vars( $row );
		foreach ( array( 'id', 'slug', 'name', 'author_type', 'entity_type', 'is_structured', 'network_user_id' ) as $field ) {
			if ( ! array_key_exists( $field, $fields ) ) {
				return false;
			}
		}
		if ( 0 === $this->canonical_author_id( $fields['id'] ) ) {
			return false;
		}
		foreach ( array( 'slug', 'name', 'author_type', 'entity_type' ) as $field ) {
			if ( ! is_string( $fields[ $field ] ) ) {
				return false;
			}
		}
		if ( ! in_array( $fields['network_user_id'], array( null, 0, '0' ), true ) && 0 === $this->canonical_author_id( $fields['network_user_id'] ) ) {
			return false;
		}
		$structured = $fields['is_structured'];
		return is_int( $structured ) || ( is_string( $structured ) && 1 === preg_match( '/^(?:0|-?[1-9][0-9]*)$/D', $structured ) && (string) (int) $structured === $structured );
	}

	/**
	 * Admit one complete default-object result without trusting native shape hints.
	 *
	 * @param mixed $rows Native required-read result.
	 * @return bool
	 */
	private function admits_primary_author_result( $rows ): bool {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 2 ) {
			return false;
		}
		foreach ( $rows as $row ) {
			if ( ! $this->admits_primary_author_row( $row ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Preserve initial selector admission and canonical postwrite readback.
	 *
	 * @param wpdb                           $owner Captured original database.
	 * @param string                         $authors_table Canonical author table.
	 * @param 'id'|'slug'|'name'|'locked_id' $selector Fixed selector kind.
	 * @param int|string                     $value Existing canonical selector value.
	 * @return stdClass|null|WP_Error
	 */
	private function read_primary_author( $owner, string $authors_table, string $selector, int|string $value ): stdClass|null|WP_Error {
		$rows = $this->read_primary_author_rows( $owner, $authors_table, $selector, $value );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$failure = new WP_Error( 'rest_network_author_lookup_failed', __( 'The author identity could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		foreach ( $rows as $row ) {
			if ( 'id' === $selector && $this->canonical_author_id( $row->id ) !== $value ) {
				return $failure;
			}
		}
		if ( 2 === count( $rows ) ) {
			return 'name' === $selector && $this->canonical_author_id( $rows[0]->id ) !== $this->canonical_author_id( $rows[1]->id ) ? null : $failure;
		}
		return $rows[0] ?? null;
	}

	/**
	 * Read bounded native primary rows on the captured original driver.
	 *
	 * @param wpdb                                                       $owner Captured original database.
	 * @param string                                                     $authors_table Canonical author table.
	 * @param 'id'|'slug'|'name'|'locked_id'|'locked_slug'|'locked_name' $selector Fixed selector kind.
	 * @param int|string                                                 $value Existing canonical selector value.
	 * @return list<stdClass>|WP_Error
	 */
	private function read_primary_author_rows( $owner, string $authors_table, string $selector, int|string $value ): array|WP_Error {
		$failure  = new WP_Error( 'rest_network_author_lookup_failed', __( 'The author identity could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		$previous = null;
		$result   = $failure;
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->alias_suppression( $previous ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$owner->last_error = '';
			$sql               = match ( $selector ) {
				'id' => $owner->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2', $authors_table, $value ),
				'locked_id' => $owner->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $authors_table, $value ),
				'locked_slug' => $owner->prepare( 'SELECT * FROM %i WHERE slug = %s LIMIT 2 FOR UPDATE', $authors_table, $value ),
				'locked_name' => $owner->prepare( 'SELECT * FROM %i WHERE name = %s LIMIT 2 FOR UPDATE', $authors_table, $value ),
				'slug' => $owner->prepare( 'SELECT * FROM %i WHERE slug = %s LIMIT 2', $authors_table, $value ),
				'name' => $owner->prepare( 'SELECT * FROM %i WHERE name = %s LIMIT 2', $authors_table, $value ),
			};
			if ( ! is_string( $sql ) || '' === trim( $sql ) || ! $this->alias_diagnostic( $owner ) ) {
				return $failure;
			}
			$owner->last_error = '';
			$rows              = $owner->get_results( $sql );
			if ( ! $this->alias_diagnostic( $owner ) || ! $this->admits_primary_author_result( $rows ) ) {
				return $failure;
			}
			$result = $rows;
		} catch ( Throwable $error ) {
			$result = $failure;
		} finally {
			try {
				$owner->last_error = '';
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->alias_suppression( $restored ) || ! $this->alias_diagnostic( $owner ) ) {
						$result = $failure;
					}
				}
			} catch ( Throwable $error ) {
				$result = $failure;
			}
		}
		return $result;
	}

	/**
	 * Check one deterministic slug candidate on the captured original handle.
	 *
	 * Only clean native absence admits a candidate. Canonical positive native
	 * IDs mean collision; every other result is an unavailable required read.
	 *
	 * @param wpdb     $owner Captured database object.
	 * @param string   $authors_table Canonical author table.
	 * @param string   $slug Candidate slug.
	 * @param int|null $exclude_id Existing author exclusion, if any.
	 * @return int|null|WP_Error
	 */
	private function read_slug_collision( $owner, string $authors_table, string $slug, ?int $exclude_id ): int|null|WP_Error {
		$failure  = new WP_Error( 'rest_network_author_lookup_failed', __( 'The author slug could not be checked.', 'free-library' ), array( 'status' => 503 ) );
		$previous = null;
		$result   = $failure;
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->alias_suppression( $previous ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$owner->last_error = '';
			$sql               = null === $exclude_id
				? $owner->prepare( 'SELECT id FROM %i WHERE slug = %s', $authors_table, $slug )
				: $owner->prepare( 'SELECT id FROM %i WHERE slug = %s AND id != %d', $authors_table, $slug, $exclude_id );
			if ( ! is_string( $sql ) || '' === trim( $sql ) || ! $this->alias_diagnostic( $owner ) ) {
				return $failure;
			}
			$owner->last_error = '';
			$native_id         = $owner->get_var( $sql );
			if ( $this->alias_diagnostic( $owner ) ) {
				if ( null === $native_id ) {
					$result = null;
				} else {
					$collision = $this->canonical_author_id( $native_id );
					$result    = $collision > 0 ? $collision : $failure;
				}
			}
		} catch ( Throwable $error ) {
			$result = $failure;
		} finally {
			try {
				$owner->last_error = '';
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->alias_suppression( $restored ) || ! $this->alias_diagnostic( $owner ) ) {
						$result = $failure;
					}
				}
			} catch ( Throwable $error ) {
				$result = $failure;
			}
		}
		return $result;
	}

	/**
	 * Admit an existing caller transaction or one checked owned transaction.
	 *
	 * @param wpdb $wpdb Captured original database.
	 * @return bool|WP_Error Transaction ownership or finite failure.
	 */
	private function begin_or_join_transaction( $wpdb ) {
		$active = $this->alias_db( $wpdb, 'state' );
		if ( ! is_bool( $active ) ) {
			return $this->author_error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}
		if ( $active ) {
			return false;
		}
		$started = $this->alias_db( $wpdb, 'query', array( 'START TRANSACTION' ) );
		if ( in_array( $started, array( 0, 1 ), true ) && true === $this->alias_db( $wpdb, 'state' ) ) {
			return true;
		}
		$drifted = ( $GLOBALS['wpdb'] ?? null ) !== $wpdb;
		$this->rollback_identity_transaction( $wpdb );
		$transaction_unavailable = $drifted || ( $GLOBALS['wpdb'] ?? null ) !== $wpdb;
		$message                 = static fn() => $transaction_unavailable
			? __( 'The author identity transaction could not be checked.', 'free-library' )
			: __( 'The author identity transaction could not be started.', 'free-library' );
		return $this->author_error( 'rest_network_author_transaction_failed', $message, 503 );
	}

	/**
	 * Complete only the owned primary scope with checked native controls.
	 *
	 * @param wpdb $wpdb Captured original database.
	 * @return bool Confirmed completion acknowledgment and idle state.
	 */
	private function commit_transaction( $wpdb ): bool {
		if ( true === $this->alias_db( $wpdb, 'state' ) ) {
			$committed = $this->alias_db( $wpdb, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( in_array( $committed, array( 0, 1 ), true ) && false === $this->alias_db( $wpdb, 'state' ) ) {
				return true;
			}
		}
		$this->rollback_identity_transaction( $wpdb );
		return false;
	}

	/**
	 * Attempt one finite rollback on the captured original, never its replacement.
	 *
	 * @param wpdb $owner Captured original database.
	 * @return bool Confirmed rollback, idle state and retained global ownership.
	 * @phpstan-impure
	 */
	private function rollback_identity_transaction( $owner ): bool {
		$previous = null;
		$result   = false;
		try {
			$previous = $owner->suppress_errors( true );
			if ( $this->alias_suppression( $previous ) ) {
				$this->clear_db_error( $owner );
				$rolled_back = $owner->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				if ( in_array( $rolled_back, array( 0, 1 ), true ) && '' === $owner->last_error ) {
					$result = false === Free_Library_Transaction_State::is_active( $owner ) && '' === $owner->last_error;
				}
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			try {
				$this->clear_db_error( $owner );
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->alias_suppression( $restored ) || '' !== $owner->last_error ) {
						$result = false;
					}
				}
			} catch ( Throwable $error ) {
				$result = false;
			}
		}
		return $result && ( $GLOBALS['wpdb'] ?? null ) === $owner;
	}

	/**
	 * Preserve the original failure only after confirmed owned cleanup.
	 *
	 * @param wpdb                $wpdb Captured original database.
	 * @param bool                $owns_transaction Existing owned-scope flag.
	 * @param string              $code Fixed failure code.
	 * @param Closure|string      $message Localized text or deferred fixed translation.
	 * @param int                 $status Existing HTTP status.
	 * @param array<string,mixed> $extra Existing finite response metadata.
	 * @phpstan-param (Closure():string)|string $message
	 * @return WP_Error
	 */
	private function identity_abort( $wpdb, $owns_transaction, $code, Closure|string $message, $status, $extra = array() ) {
		if ( $owns_transaction && ! $this->rollback_identity_transaction( $wpdb ) ) {
			return $this->author_error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}
		return $this->author_error( $code, $message, $status, $extra );
	}

	/**
	 * Admit one finite user-lock or duplicate-identity scalar read.
	 *
	 * @param wpdb               $owner Captured original database.
	 * @param string             $table Canonical users or authors table.
	 * @param 'user'|'duplicate' $kind Fixed identity read.
	 * @param int                $user_id Existing positive identity.
	 * @param int                $exclude_id Existing author exclusion for duplicate reads.
	 * @return positive-int|null|WP_Error
	 */
	private function read_locked_identity_id( $owner, string $table, string $kind, int $user_id, int $exclude_id = 0 ): int|null|WP_Error {
		$failure  = $this->author_error( 'rest_network_author_lookup_failed', static fn() => 'user' === $kind ? __( 'The Network user could not be locked.', 'free-library' ) : __( 'The Network author identity could not be checked.', 'free-library' ), 503 );
		$previous = null;
		$result   = $failure;
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->alias_suppression( $previous ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return $failure;
			}
			$owner->last_error = '';
			$sql               = match ( $kind ) {
				'user' => $owner->prepare( 'SELECT ID FROM %i WHERE ID = %d FOR UPDATE', $table, $user_id ),
				'duplicate' => $owner->prepare( 'SELECT id FROM %i WHERE network_user_id = %d AND id != %d LIMIT 1 FOR UPDATE', $table, $user_id, $exclude_id ),
			};
			if ( ! is_string( $sql ) || '' === trim( $sql ) || ! $this->alias_diagnostic( $owner ) ) {
				return $failure;
			}
			$owner->last_error = '';
			$native_id         = $owner->get_var( $sql );
			if ( $this->alias_diagnostic( $owner ) ) {
				if ( null === $native_id ) {
					$result = null;
				} else {
					$id     = $this->canonical_author_id( $native_id );
					$result = $id > 0 ? $id : $failure;
				}
			}
		} catch ( Throwable $error ) {
			$result = $failure;
		} finally {
			try {
				$owner->last_error = '';
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->alias_suppression( $restored ) || ! $this->alias_diagnostic( $owner ) ) {
						$result = $failure;
					}
				}
			} catch ( Throwable $error ) {
				$result = $failure;
			}
		}
		return $result;
	}

	/**
	 * Compare admitted canonical readback with the submitted identity.
	 *
	 * @param stdClass                       $persisted Admitted current native author row.
	 * @param int                            $author_id Canonical persisted identity.
	 * @param string                         $author_type Existing resolved author type.
	 * @param int                            $network_user_id Existing resolved principal.
	 * @param array<string,mixed>            $author_data Admitted primary metadata.
	 * @param array<string,string|null>|null $components Optional intended derived-name tuple.
	 * @return bool
	 */
	private function identity_readback_matches( $persisted, $author_id, $author_type, $network_user_id, $author_data, ?array $components = null ): bool {
		if ( (int) ( $persisted->id ?? 0 ) !== (int) $author_id
			|| (string) ( $persisted->author_type ?? '' ) !== (string) $author_type
			|| $this->positive_id( $persisted->network_user_id ?? 0 ) !== $this->positive_id( $network_user_id ) ) {
			return false;
		}

		foreach ( array( 'name', 'slug', 'entity_type', 'is_structured' ) as $field ) {
			if ( ! array_key_exists( $field, $author_data ) ) {
				continue;
			}
			if ( 'is_structured' === $field ) {
				if ( (int) ( $persisted->{$field} ?? 0 ) !== (int) $author_data[ $field ] ) {
					return false;
				}
			} elseif ( (string) ( $persisted->{$field} ?? '' ) !== (string) $author_data[ $field ] ) {
				return false;
			}
		}
		foreach ( $components ?? array() as $field => $value ) {
			if ( ! property_exists( $persisted, $field ) || ( null !== $persisted->{$field} && ! is_string( $persisted->{$field} ) ) || $persisted->{$field} !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare the initial and current selected author identities.
	 *
	 * @param stdClass      $left Admitted initial native author row.
	 * @param stdClass|null $right Admitted locked native author row or absence.
	 * @return bool
	 */
	private function same_author_identity( $left, $right ): bool {
		return (int) ( $left->id ?? 0 ) === (int) ( $right->id ?? 0 )
			&& $this->positive_id( $left->network_user_id ?? 0 ) === $this->positive_id( $right->network_user_id ?? 0 )
			&& (string) ( $left->author_type ?? '' ) === (string) ( $right->author_type ?? '' )
			&& (string) ( $left->slug ?? '' ) === (string) ( $right->slug ?? '' );
	}

	/**
	 * Resolve the existing canonical WordPress users mapping.
	 *
	 * @param object $wpdb Captured original database.
	 * @return string
	 */
	private function users_table( $wpdb ): string {
		if ( isset( $wpdb->users ) && is_string( $wpdb->users ) && '' !== $wpdb->users ) {
			return $wpdb->users;
		}
		if ( isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ) {
			return $wpdb->prefix . 'users';
		}
		return 'wp_users';
	}

	/**
	 * Preserve the legacy positive identity coercion.
	 *
	 * @param mixed $value Legacy identity value.
	 * @return int
	 */
	private function positive_id( $value ): int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && preg_match( '/^[0-9]+$/D', $value ) ) {
			$value = (int) $value;
			return $value > 0 ? $value : 0;
		}
		return 0;
	}

	/**
	 * Clear the existing driver diagnostic before a legacy operation.
	 *
	 * @param object $wpdb Captured original database.
	 * @return void
	 */
	private function clear_db_error( $wpdb ): void {
		if ( property_exists( $wpdb, 'last_error' ) ) {
			$wpdb->last_error = '';
		}
	}

	/**
	 * Inspect the diagnostic after the most recent native database operation.
	 *
	 * @param object $wpdb Current connection.
	 * @return bool Whether the current diagnostic is nonempty.
	 * @phpstan-impure
	 */
	private function has_db_error( $wpdb ): bool {
		return property_exists( $wpdb, 'last_error' ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Build the existing finite author failure.
	 *
	 * @param string              $code Fixed failure code.
	 * @param Closure|string      $message Localized text or deferred fixed translation.
	 * @param int                 $status Existing HTTP status.
	 * @param array<string,mixed> $extra Existing finite response metadata.
	 * @phpstan-param (Closure():string)|string $message
	 * @return WP_Error
	 */
	private function author_error( $code, Closure|string $message, $status, $extra = array() ) {
		return new WP_Error( $code, $message instanceof Closure ? $message() : $message, array_merge( array( 'status' => (int) $status ), (array) $extra ) );
	}
}
