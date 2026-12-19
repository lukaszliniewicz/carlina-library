<?php
/**
 * Own category-parent proof and persistence on one acknowledged transaction.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lock category ancestry before composing the native taxonomy write port.
 *
 * @phpstan-type CategoryContext array{db:wpdb,connection:string,savepoint:string}
 * @phpstan-type CategoryResult array{term_id:int|string|null,query_failed:bool,may_have_changed:bool,failure:null|'invalid_parent'|'parent_cycle'|'parent_depth'|'term_not_found'}
 */
final class Free_Library_Category_Write_Service {
	/**
	 * Create one category with current locked ancestry and committed row proof.
	 *
	 * @param wpdb                $db Captured global driver.
	 * @param string              $table Registry-owned terms table.
	 * @param array<string,mixed> $data Normalized category insert fields.
	 * @return CategoryResult Private operation facts.
	 */
	public function create( wpdb $db, string $table, array $data ): array {
		return $this->write( $db, $table, null, $data );
	}

	/**
	 * Reparent one category, including unchanged rows and root repairs.
	 *
	 * @param wpdb                $db Captured global driver.
	 * @param string              $table Registry-owned terms table.
	 * @param int                 $term_id Admitted category identity.
	 * @param array<string,mixed> $data Normalized category update fields.
	 * @return CategoryResult Private operation facts.
	 */
	public function update( wpdb $db, string $table, int $term_id, array $data ): array {
		return $this->write( $db, $table, $term_id, $data );
	}

	/**
	 * Admit normalized arguments before any native database observation.
	 *
	 * @param int|null            $term_id Update identity or null for insertion.
	 * @param array<string,mixed> $data Native normalized values.
	 * @return bool Whether the fixed raw-writer input contract is usable.
	 */
	private function admitted( ?int $term_id, array $data ): bool {
		if ( ! array_key_exists( 'parent', $data ) || false === $this->integer( $data['parent'] )
			|| ! is_string( $data['name'] ?? null ) || ! is_string( $data['slug'] ?? null )
			|| ( null === $term_id ? 'content_category' !== ( $data['taxonomy'] ?? null ) : $term_id < 1 || array_key_exists( 'taxonomy', $data ) ) ) {
			return false;
		}
		foreach ( $data as $field => $value ) {
			if ( ! in_array( $field, array( 'taxonomy', 'name', 'slug', 'description', 'parent' ), true )
				|| ( 'description' === $field && null !== $value && ! is_string( $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Prove, write and complete only the surviving original owned transaction.
	 *
	 * @param wpdb                $db Captured global driver.
	 * @param string              $table Registry-owned terms table.
	 * @param int|null            $term_id Update identity or null for insertion.
	 * @param array<string,mixed> $data Normalized category values.
	 * @return CategoryResult Private operation facts.
	 */
	private function write( wpdb $db, string $table, ?int $term_id, array $data ): array {
		$result  = array(
			'term_id'          => null,
			'query_failed'     => true,
			'may_have_changed' => false,
			'failure'          => null,
		);
		$context = null;
		try {
			if ( ! $this->admitted( $term_id, $data ) || '' === $table || ! $this->current( $db ) ) {
				return $result;
			}
			$connection = $this->positive( $this->db( $db, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
			if ( false === $connection ) {
				return $result;
			}
			$context    = array(
				'db'         => $db,
				'connection' => $connection,
				'savepoint'  => 'free_library_category_write_' . bin2hex( random_bytes( 16 ) ),
			);
			$autocommit = $this->db( $db, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
			if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== $this->state( $context ) ) {
				return $result;
			}
			$sql = $this->db( $db, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
			if ( ! is_string( $sql ) || '' === $sql || ! $this->session( $context ) ) {
				return $result;
			}
			$engine = $this->db( $db, 'get_var', array( $sql ) );
			if ( 'InnoDB' !== $engine || false !== $this->state( $context ) ) {
				return $result;
			}
			$started = $this->db( $db, 'query', array( 'START TRANSACTION' ) );
			if ( ! in_array( $started, array( 0, 1 ), true ) || true !== $this->state( $context ) ) {
				return $this->abort( $context, $result );
			}
			$sql = $this->db( $db, 'prepare', array( 'SAVEPOINT %i', $context['savepoint'] ) );
			if ( ! is_string( $sql ) || '' === $sql || true !== $this->state( $context ) ) {
				return $this->abort( $context, $result );
			}
			$saved = $this->db( $db, 'query', array( $sql ) );
			if ( ! in_array( $saved, array( 0, 1 ), true ) || ! $this->transaction( $context ) ) {
				return $this->abort( $context, $result );
			}
			if ( null !== $term_id ) {
				$row = $this->lock( $context, $table, $term_id );
				if ( false === $row ) {
					return $this->abort( $context, $result );
				}
				if ( null === $row || 'content_category' !== $row->taxonomy ) {
					return $this->abort( $context, $result, 'term_not_found' );
				}
			}
			$failure = $this->ancestry( $context, $table, (int) $data['parent'], $term_id );
			if ( null !== $failure ) {
				return $this->abort( $context, $result, false === $failure ? null : $failure );
			}
			if ( ! $this->transaction( $context ) ) {
				return $this->abort( $context, $result );
			}
			$result['may_have_changed'] = true;
			$saved                      = null === $term_id
				? $this->db( $db, 'create', array( $table, $data ) )
				: $this->db( $db, 'update', array( $table, $term_id, 'content_category', $data ) );
			if ( ! $this->transaction( $context ) || ! is_array( $saved ) || false !== ( $saved['query_failed'] ?? null ) || false === $this->positive( $saved['term_id'] ?? null ) ) {
				return $this->abort( $context, $result );
			}
			if ( null === $term_id ) {
				$failure = $this->ancestry( $context, $table, (int) $data['parent'], (int) $saved['term_id'] );
				if ( null !== $failure ) {
					return $this->abort( $context, $result, false === $failure ? null : $failure );
				}
			}
			if ( ! $this->transaction( $context ) ) {
				return $this->abort( $context, $result );
			}
			$committed = $this->db( $db, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $this->state( $context ) ) {
				return $this->abort( $context, $result );
			}
			$result['term_id']      = $saved['term_id'];
			$result['query_failed'] = false;
			return $result;
		} catch ( Throwable $error ) {
			return null === $context ? $result : $this->abort( $context, $result );
		}
	}

	/**
	 * Lock and validate one native row by primary identity.
	 *
	 * @param array  $context Captured ownership.
	 * @param string $table Registry-owned terms table.
	 * @param int    $id Current category or ancestor identity.
	 * @return object|null|false Native row, absence or uncertainty.
	 * @phpstan-param CategoryContext $context
	 */
	private function lock( array $context, string $table, int $id ): object|null|false {
		$db  = $context['db'];
		$sql = $this->db( $db, 'prepare', array( 'SELECT term_id, taxonomy, parent FROM %i WHERE term_id = %d FOR UPDATE', $table, $id ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->transaction( $context ) ) {
			return false;
		}
		$db->last_result = array();
		$count           = $this->db( $db, 'query', array( $sql ) );
		$rows            = get_object_vars( $db )['last_result'] ?? null;
		if ( ! $this->transaction( $context ) || ! in_array( $count, array( 0, 1 ), true )
			|| ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			return false;
		}
		if ( 0 === $count ) {
			return null;
		}
		$row = $rows[0];
		return is_object( $row ) && stdClass::class === get_class( $row ) && 3 === count( get_object_vars( $row ) )
			&& $this->positive( $row->term_id ?? null ) === (string) $id
			&& is_string( $row->taxonomy ?? null ) && false !== $this->integer( $row->parent ?? null ) ? $row : false;
	}

	/**
	 * Follow at most 256 locked category ancestors; retain old orphan roots.
	 *
	 * @param array    $context Captured ownership.
	 * @param string   $table Registry-owned terms table.
	 * @param int      $ancestor_id Proposed immediate parent.
	 * @param int|null $target Current or newly assigned category identity.
	 * @return null|false|'invalid_parent'|'parent_cycle'|'parent_depth' Success, uncertainty or semantic refusal.
	 * @phpstan-param CategoryContext $context
	 */
	private function ancestry( array $context, string $table, int $ancestor_id, ?int $target ): string|false|null {
		$visited = array();
		while ( 0 !== $ancestor_id ) {
			if ( 256 === count( $visited ) ) {
				return 'parent_depth';
			}
			if ( $ancestor_id === $target || isset( $visited[ $ancestor_id ] ) ) {
				return 'parent_cycle';
			}
			$row = $this->lock( $context, $table, $ancestor_id );
			if ( false === $row ) {
				return false;
			}
			if ( null === $row || 'content_category' !== $row->taxonomy ) {
				return array() === $visited ? 'invalid_parent' : null;
			}
			$visited[ $ancestor_id ] = true;
			$ancestor_id             = (int) $row->parent;
		}
		return null;
	}

	/**
	 * Admit one nonnegative canonical native integer in the PHP range.
	 *
	 * @param mixed $value Raw identity or parent.
	 * @return int|false Canonical number or uncertainty.
	 */
	private function integer( mixed $value ): int|false {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return false;
		}
		$integer = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
		return false !== $integer && (string) $integer === (string) $value ? $integer : false;
	}

	/**
	 * Admit a positive canonical native identity.
	 *
	 * @param mixed $value Raw connection or term identity.
	 * @return string|false Canonical identity or uncertainty.
	 */
	private function positive( mixed $value ): string|false {
		$integer = $this->integer( $value );
		return false !== $integer && $integer > 0 ? (string) $integer : false;
	}

	/**
	 * Check original object identity as a fresh temporal observation.
	 *
	 * @param wpdb $db Captured driver.
	 * @return bool
	 * @phpstan-impure
	 */
	private function current( wpdb $db ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) === $db;
	}

	/**
	 * Require clean native diagnostics without clearing uncertain evidence.
	 *
	 * @param wpdb $db Captured driver.
	 * @return bool
	 * @phpstan-impure
	 */
	private function clean( wpdb $db ): bool {
		return '' === $this->diagnostic( $db );
	}

	/**
	 * Read the factual raw driver diagnostic without coercion.
	 *
	 * @param wpdb $db Captured driver.
	 * @return mixed Native diagnostic value.
	 * @phpstan-impure
	 */
	private function diagnostic( wpdb $db ): mixed {
		return get_object_vars( $db )['last_error'] ?? null;
	}

	/**
	 * Check native suppression results at the raw driver boundary.
	 *
	 * @param mixed $value Native result.
	 * @return bool
	 */
	private function suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Contain only the five admitted native calls on the captured driver.
	 *
	 * @param wpdb         $db Captured driver.
	 * @param string       $method Finite native operation.
	 * @param array<mixed> $arguments Native arguments.
	 * @return mixed Native result or false on uncertainty.
	 * @phpstan-impure
	 */
	private function db( wpdb $db, string $method, array $arguments ): mixed {
		$previous = null;
		$result   = false;
		try {
			if ( ! is_string( $this->diagnostic( $db ) ) ) {
				return false;
			}
			$db->last_error = '';
			$previous       = $db->suppress_errors( true );
			if ( ! $this->suppression( $previous ) || ! $this->clean( $db ) ) {
				return false;
			}
			$result = match ( $method ) {
				'prepare' => match ( $arguments[0] ?? null ) {
					'SAVEPOINT %i' => $db->prepare( 'SAVEPOINT %i', ...array_slice( $arguments, 1 ) ),
					'RELEASE SAVEPOINT %i' => $db->prepare( 'RELEASE SAVEPOINT %i', ...array_slice( $arguments, 1 ) ),
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s' => $db->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', ...array_slice( $arguments, 1 ) ),
					'SELECT term_id, taxonomy, parent FROM %i WHERE term_id = %d FOR UPDATE' => $db->prepare( 'SELECT term_id, taxonomy, parent FROM %i WHERE term_id = %d FOR UPDATE', ...array_slice( $arguments, 1 ) ),
					default => false,
				},
				'query' => $db->query( ...$arguments ),
				'get_var' => $db->get_var( ...$arguments ),
				'create' => ( new Free_Library_Taxonomy_Write_Service() )->create( $db, ...$arguments ),
				'update' => ( new Free_Library_Taxonomy_Write_Service() )->update( $db, ...$arguments ),
				default => false,
			};
			if ( ! $this->clean( $db ) ) {
				$result = false;
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			if ( is_bool( $previous ) ) {
				try {
					if ( is_string( $this->diagnostic( $db ) ) ) {
						$db->last_error = '';
					}
					$restored = $db->suppress_errors( $previous );
					if ( ! $this->suppression( $restored ) || ! $this->clean( $db ) ) {
						$result = false;
					}
				} catch ( Throwable $error ) {
					$result = false;
				}
			}
		}
		return $result;
	}

	/**
	 * Prove the original physical session around callback-bearing reads.
	 *
	 * @param array $context Captured ownership.
	 * @param bool  $require_current Require the original global driver too.
	 * @return bool
	 * @phpstan-impure
	 * @phpstan-param CategoryContext $context
	 */
	private function session( array $context, bool $require_current = true ): bool {
		$db = $context['db'];
		if ( ( $require_current && ! $this->current( $db ) ) || ! is_string( $this->diagnostic( $db ) ) ) {
			return false;
		}
		$connection = $this->positive( $this->db( $db, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
		return $connection === $context['connection'] && $this->clean( $db ) && ( ! $require_current || $this->current( $db ) );
	}

	/**
	 * Observe shared active state only within the exact captured session.
	 *
	 * @param array $context Captured ownership.
	 * @param bool  $require_current Require the original global driver too.
	 * @return bool|null
	 * @phpstan-impure
	 * @phpstan-param CategoryContext $context
	 */
	private function state( array $context, bool $require_current = true ): ?bool {
		if ( ! $this->session( $context, $require_current ) ) {
			return null;
		}
		try {
			$active = Free_Library_Transaction_State::is_active( $context['db'] );
			return $this->session( $context, $require_current ) ? $active : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Renew only a surviving private transaction-generation witness.
	 *
	 * @param array $context Captured ownership.
	 * @param bool  $require_current Require the original global driver too.
	 * @return bool
	 * @phpstan-impure
	 * @phpstan-param CategoryContext $context
	 */
	private function transaction( array $context, bool $require_current = true ): bool {
		if ( ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$db  = $context['db'];
		$sql = $this->db( $db, 'prepare', array( 'RELEASE SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$released = $this->db( $db, 'query', array( $sql ) );
		if ( ! in_array( $released, array( 0, 1 ), true ) || ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$sql = $this->db( $db, 'prepare', array( 'SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$saved = $this->db( $db, 'query', array( $sql ) );
		return in_array( $saved, array( 0, 1 ), true ) && $this->session( $context, $require_current );
	}

	/**
	 * Roll back only a surviving original witness, then expose semantic failures.
	 *
	 * @param array                                                                $context Captured ownership.
	 * @param array                                                                $result Current uncertain operation facts.
	 * @param null|'invalid_parent'|'parent_cycle'|'parent_depth'|'term_not_found' $failure Private semantic refusal.
	 * @return CategoryResult Private operation facts.
	 * @phpstan-param CategoryContext $context
	 * @phpstan-param CategoryResult $result
	 */
	private function abort( array $context, array $result, ?string $failure = null ): array {
		try {
			if ( ! $this->transaction( $context, false ) ) {
				return $result;
			}
			$rolled_back = $this->db( $context['db'], 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
			if ( in_array( $rolled_back, array( 0, 1 ), true ) && false === $this->state( $context, false ) ) {
				$result['may_have_changed'] = false;
				if ( $this->current( $context['db'] ) ) {
					$result['failure'] = $failure;
				}
			}
		} catch ( Throwable $error ) {
			return $result;
		}
		return $result;
	}
}
