<?php
/**
 * Native acknowledgment and submitted-field proof for single taxonomy writes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persist normalized term fields; the caller retains policy and transactions.
 *
 * Driver identity and row proof do not establish physical-session continuity
 * or commit acknowledgment for a borrowed transaction.
 */
final class Free_Library_Taxonomy_Write_Service {
	/** Current writable columns; identifiers are never supplied by a transport. */
	private const FIELDS = array(
		'taxonomy'          => true,
		'name'              => true,
		'slug'              => true,
		'description'       => true,
		'parent'            => true,
		'media_type'        => true,
		'allowed_formats'   => true,
		'allowed_roles'     => true,
		'is_subsidiary'     => true,
		'show_in_catalogue' => true,
		'logical_archetype' => true,
		'type_config'       => true,
	);

	/** Native integer columns, independent of their current business values. */
	private const INTEGERS = array(
		'term_id'           => true,
		'parent'            => true,
		'is_subsidiary'     => true,
		'show_in_catalogue' => true,
	);

	/**
	 * Insert and prove the exact normalized fields on the captured connection.
	 *
	 * @param wpdb                $db Captured operation driver.
	 * @param string              $table Registry-owned terms table.
	 * @param array<string,mixed> $data Current normalized insert fields.
	 * @return array{term_id:int|string|null,query_failed:bool,may_have_changed:bool} Private write facts.
	 */
	public function create( wpdb $db, string $table, array $data ): array {
		$result = array(
			'term_id'          => null,
			'query_failed'     => true,
			'may_have_changed' => false,
		);
		try {
			if ( ! self::current( $db ) || ! self::admitted_data( $data ) || ! is_string( $data['taxonomy'] ?? null ) ) {
				return $result;
			}
			$db->last_error             = '';
			$result['may_have_changed'] = true;
			$written                    = $db->insert( $table, $data );
			$observed                   = get_object_vars( $db );
			$result['may_have_changed'] = false !== $written;
			$id                         = $observed['insert_id'] ?? null;
			if ( ! self::current( $db ) || 1 !== $written || '' !== ( $observed['last_error'] ?? null )
				|| ( ! is_int( $id ) && ! is_string( $id ) ) || ! self::positive_id( $id ) ) {
				return $result;
			}
			$expected = array_merge(
				array(
					'term_id'  => $id,
					'taxonomy' => $data['taxonomy'],
				),
				$data
			);
			if ( ! self::prove( $db, $table, $expected ) ) {
				return $result;
			}
			$result['term_id']      = $id;
			$result['query_failed'] = false;
			return $result;
		} catch ( Throwable $error ) {
			return $result;
		}
	}

	/**
	 * Update and prove submitted fields, including an actual unchanged native row.
	 *
	 * @param wpdb                $db Captured operation driver.
	 * @param string              $table Registry-owned terms table.
	 * @param int                 $term_id Existing admitted term identity.
	 * @param string              $taxonomy Existing admitted taxonomy.
	 * @param array<string,mixed> $data Current normalized update fields.
	 * @return array{term_id:int|string|null,query_failed:bool,may_have_changed:bool} Private write facts.
	 */
	public function update( wpdb $db, string $table, int $term_id, string $taxonomy, array $data ): array {
		$result = array(
			'term_id'          => null,
			'query_failed'     => true,
			'may_have_changed' => false,
		);
		try {
			if ( ! self::current( $db ) || ! self::positive_id( $term_id ) || ! self::admitted_data( $data ) || array_key_exists( 'taxonomy', $data ) ) {
				return $result;
			}
			$db->last_error             = '';
			$result['may_have_changed'] = true;
			$written                    = $db->update(
				$table,
				$data,
				array(
					'term_id'  => $term_id,
					'taxonomy' => $taxonomy,
				)
			);
			$observed                   = get_object_vars( $db );
			$result['may_have_changed'] = false !== $written && 0 !== $written;
			if ( ! self::current( $db ) || ! is_int( $written ) || ! in_array( $written, array( 0, 1 ), true ) || '' !== ( $observed['last_error'] ?? null ) ) {
				return $result;
			}
			$expected = array_merge(
				array(
					'term_id'  => $term_id,
					'taxonomy' => $taxonomy,
				),
				$data
			);
			if ( ! self::prove( $db, $table, $expected ) ) {
				return $result;
			}
			$result['term_id']      = $term_id;
			$result['query_failed'] = false;
			return $result;
		} catch ( Throwable $error ) {
			return $result;
		}
	}

	/**
	 * Admit only the current internal columns and native normalized values.
	 *
	 * @param array<string,mixed> $data Already normalized operation fields.
	 * @return bool Whether the submitted record is structurally usable.
	 */
	private static function admitted_data( array $data ): bool {
		if ( array() === $data ) {
			return false;
		}
		foreach ( $data as $field => $value ) {
			if ( ! isset( self::FIELDS[ $field ] ) || ! self::same_cell( $field, $value, $value )
				|| ( in_array( $field, array( 'taxonomy', 'name', 'slug', 'media_type' ), true ) && ! is_string( $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read one uncached exact identity and compare only its submitted fields.
	 *
	 * @param wpdb                $db Captured operation driver.
	 * @param string              $table Registry-owned terms table.
	 * @param array<string,mixed> $expected Identity and submitted fields.
	 * @return bool Whether one current native row proves the write.
	 */
	private static function prove( wpdb $db, string $table, array $expected ): bool {
		if ( ! self::current( $db ) ) {
			return false;
		}
		$columns        = implode( ', ', array_map( static fn( string $field ): string => '`' . $field . '`', array_keys( $expected ) ) );
		$db->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Column identifiers come only from the fixed current field allowlist; the registry table and identity remain prepared values.
		$sql      = $db->prepare( "SELECT {$columns} FROM %i WHERE term_id = %d AND taxonomy = %s", $table, $expected['term_id'], $expected['taxonomy'] );
		$prepared = get_object_vars( $db );
		if ( ! self::current( $db ) || ! is_string( $sql ) || '' === trim( $sql ) || '' !== ( $prepared['last_error'] ?? null ) ) {
			return false;
		}
		$db->last_error  = '';
		$db->last_result = array();
		$count           = $db->query( $sql );
		$observed        = get_object_vars( $db );
		$rows            = $observed['last_result'] ?? null;
		if ( ! self::current( $db ) || 1 !== $count || '' !== ( $observed['last_error'] ?? null )
			|| ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows )
			|| ! is_object( $rows[0] ) || stdClass::class !== get_class( $rows[0] ) ) {
			return false;
		}
		$fields = get_object_vars( $rows[0] );
		if ( count( $expected ) !== count( $fields ) ) {
			return false;
		}
		foreach ( $expected as $field => $value ) {
			if ( ! array_key_exists( $field, $fields ) || ! self::same_cell( $field, $value, $fields[ $field ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare native representations without permitting unsupported coercions.
	 *
	 * @param string $field Selected known column.
	 * @param mixed  $expected Normalized submitted value.
	 * @param mixed  $actual Native observed value.
	 * @return bool Whether the cell proves its intended value.
	 */
	private static function same_cell( string $field, mixed $expected, mixed $actual ): bool {
		if ( isset( self::INTEGERS[ $field ] ) ) {
			if ( ( ! is_int( $actual ) && ! is_string( $actual ) ) || ( ! is_int( $expected ) && ! is_string( $expected ) ) ) {
				return false;
			}
			$number = filter_var( $actual, FILTER_VALIDATE_INT );
			return false !== $number && ( ! is_string( $actual ) || (string) $number === $actual ) && (string) $number === (string) $expected;
		}
		return ( null === $expected && null === $actual ) || ( is_string( $expected ) && is_string( $actual ) && $expected === $actual );
	}

	/**
	 * Admit a positive native identifier within the supported PHP integer range.
	 *
	 * @param mixed $value Raw native identity.
	 * @return bool Whether the identity can be bound without coercion.
	 */
	private static function positive_id( mixed $value ): bool {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return false;
		}
		$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return false !== $id && ( ! is_string( $value ) || (string) $id === $value );
	}

	/**
	 * Observe identity without probing or controlling a replacement connection.
	 *
	 * @param wpdb $db Captured operation driver.
	 * @return bool Whether the operation still has its original global driver.
	 */
	private static function current( wpdb $db ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) === $db;
	}
}
