<?php
/**
 * Dependency-free validator for the review contract's JSON Schema subset.
 *
 * Implements exactly the subset in README section 12 and refuses a schema that
 * uses anything else, so the schema cannot drift silently. See README.md.
 *
 * @package iarf-site-platform
 */

if ( ! class_exists( 'IARF_Translation_Review_Conformance_V1', false ) ) {
	/**
	 * Validates one named $defs shape of review-v1.schema.json.
	 */
	final class IARF_Translation_Review_Conformance_V1 {
		/** Keywords a schema node may use. */
		private const KEYWORDS = array( 'type', 'enum', 'const', 'properties', 'required', 'additionalProperties', 'items', 'minItems', 'maxItems', 'uniqueItems', 'minLength', 'maxLength', 'pattern', 'minimum', 'maximum', '$ref', 'oneOf' );

		/** Keywords the schema document's root may use. */
		private const ROOT_KEYWORDS = array( '$schema', '$id', 'title', 'description', '$defs' );

		/** The JSON types the subset knows. */
		private const TYPES = array( 'object', 'array', 'string', 'integer', 'number', 'boolean', 'null' );

		/**
		 * The loaded schema document.
		 *
		 * @var array<string,mixed>|null
		 */
		private static ?array $schema = null;

		/**
		 * The schema document, loaded once from ../schemas/review-v1.schema.json.
		 *
		 * @return array<string,mixed>
		 */
		public static function schema(): array {
			if ( null !== self::$schema ) {
				return self::$schema;
			}
			$path = dirname( __DIR__ ) . '/schemas/review-v1.schema.json';
			$raw  = file_get_contents( $path );
			if ( ! is_string( $raw ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Cannot read the review schema: ' . $path );
			}
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'The review schema is not a JSON object: ' . $path );
			}
			self::assert_document( $decoded );
			self::$schema = $decoded;
			return self::$schema;
		}

		/**
		 * Validates what would be sent: the value is encoded as JSON and decoded
		 * again into objects (`stdClass`) and lists, so a PHP `array()` is a list,
		 * an empty object has to be a `stdClass` (or come from `json_decode()`
		 * without the associative flag), and object keys are always strings. A
		 * value that cannot be encoded as JSON has one error at the root.
		 *
		 * @param string $name  The $defs entry name.
		 * @param mixed  $value The value to validate.
		 * @return list<array{path:string,message:string}> Empty when valid.
		 */
		public static function validate( string $name, $value ): array {
			$schema = self::schema();
			if ( ! isset( $schema['$defs'][ $name ] ) || ! is_array( $schema['$defs'][ $name ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Unknown review schema name: ' . $name );
			}
			$json = json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- A portable file with no WordPress.
			if ( ! is_string( $json ) ) {
				return array(
					array(
						'path'    => '',
						'message' => 'cannot be encoded as JSON',
					),
				);
			}
			$normalised = json_decode( $json );
			if ( null === $normalised && 'null' !== $json ) {
				return array(
					array(
						'path'    => '',
						'message' => 'cannot be decoded as JSON',
					),
				);
			}
			$errors = array();
			self::check( $schema['$defs'][ $name ], $normalised, '', $schema, $errors );
			return $errors;
		}

		/**
		 * Checks one schema node against one value.
		 *
		 * @param array<string,mixed>                  $node     Schema node.
		 * @param mixed                                $value    Value.
		 * @param string                               $path     JSON pointer of the value.
		 * @param array<string,mixed>                  $document Whole schema.
		 * @param list<array{path:string,message:string}> $errors   Collected errors.
		 */
		private static function check( array $node, $value, string $path, array $document, array &$errors ): void {
			if ( isset( $node['$ref'] ) && is_string( $node['$ref'] ) ) {
				$target = self::resolve( $node['$ref'], $document );
				self::check( $target, $value, $path, $document, $errors );
				return;
			}
			if ( isset( $node['type'] ) ) {
				$types = is_array( $node['type'] ) ? $node['type'] : array( $node['type'] );
				$match = false;
				foreach ( $types as $type ) {
					if ( is_string( $type ) && self::type_matches( $type, $value ) ) {
						$match = true;
						break;
					}
				}
				if ( ! $match ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must be of type ' . implode( ' or ', array_map( 'strval', $types ) ),
					);
					return;
				}
			}
			if ( isset( $node['enum'] ) && is_array( $node['enum'] ) ) {
				$found = false;
				foreach ( $node['enum'] as $allowed ) {
					if ( self::same( $allowed, $value ) ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must be one of the allowed values',
					);
					return;
				}
			}
			if ( array_key_exists( 'const', $node ) && ! self::same( $node['const'], $value ) ) {
				$errors[] = array(
					'path'    => $path,
					'message' => 'must be the constant value',
				);
				return;
			}
			if ( isset( $node['oneOf'] ) && is_array( $node['oneOf'] ) ) {
				$matched = 0;
				foreach ( $node['oneOf'] as $branch ) {
					if ( is_array( $branch ) ) {
						$branch_errors = array();
						self::check( $branch, $value, $path, $document, $branch_errors );
						if ( array() === $branch_errors ) {
							$matched++;
						}
					}
				}
				if ( 1 !== $matched ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must match exactly one of the allowed shapes (matched ' . $matched . ')',
					);
					return;
				}
			}
			if ( is_object( $value ) ) {
				// Property names that look like integers come back as integer keys.
				$object     = get_object_vars( $value );
				$properties = isset( $node['properties'] ) && is_array( $node['properties'] ) ? $node['properties'] : array();
				if ( isset( $node['required'] ) && is_array( $node['required'] ) ) {
					foreach ( $node['required'] as $required ) {
						if ( is_string( $required ) && ! array_key_exists( $required, $object ) ) {
							$errors[] = array(
								'path'    => self::child( $path, $required ),
								'message' => 'is required',
							);
						}
					}
				}
				foreach ( $properties as $key => $child_schema ) {
					if ( array_key_exists( $key, $object ) && is_array( $child_schema ) ) {
						self::check( $child_schema, $object[ $key ], self::child( $path, (string) $key ), $document, $errors );
					}
				}
				$additional = $node['additionalProperties'] ?? null;
				foreach ( $object as $key => $child ) {
					if ( array_key_exists( $key, $properties ) ) {
						continue;
					}
					if ( false === $additional ) {
						$errors[] = array(
							'path'    => self::child( $path, (string) $key ),
							'message' => 'is not an allowed property',
						);
					} elseif ( is_array( $additional ) ) {
						self::check( $additional, $child, self::child( $path, (string) $key ), $document, $errors );
					}
				}
			}
			if ( is_array( $value ) ) {
				$count = count( $value );
				if ( isset( $node['minItems'] ) && is_int( $node['minItems'] ) && $count < $node['minItems'] ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must have at least ' . $node['minItems'] . ' items',
					);
				}
				if ( isset( $node['maxItems'] ) && is_int( $node['maxItems'] ) && $count > $node['maxItems'] ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must have at most ' . $node['maxItems'] . ' items',
					);
				}
				if ( isset( $node['uniqueItems'] ) && true === $node['uniqueItems'] ) {
					for ( $left = 0; $left < $count; $left++ ) {
						for ( $right = $left + 1; $right < $count; $right++ ) {
							if ( self::same( $value[ $left ], $value[ $right ] ) ) {
								$errors[] = array(
									'path'    => $path,
									'message' => 'must not repeat items',
								);
								break 2;
							}
						}
					}
				}
				if ( isset( $node['items'] ) && is_array( $node['items'] ) ) {
					foreach ( $value as $index => $child ) {
						self::check( $node['items'], $child, self::child( $path, (string) $index ), $document, $errors );
					}
				}
			}
			if ( is_string( $value ) ) {
				$length = self::length( $value );
				if ( isset( $node['minLength'] ) && is_int( $node['minLength'] ) && $length < $node['minLength'] ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must be at least ' . $node['minLength'] . ' characters',
					);
				}
				if ( isset( $node['maxLength'] ) && is_int( $node['maxLength'] ) && $length > $node['maxLength'] ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must be at most ' . $node['maxLength'] . ' characters',
					);
				}
				if ( isset( $node['pattern'] ) && is_string( $node['pattern'] ) ) {
					// u: code points, as in JavaScript's u flag. D: a $ matches only at the very end, never before a final line feed.
					$regex = '~' . str_replace( '~', '\\~', $node['pattern'] ) . '~uD';
					if ( 1 !== preg_match( $regex, $value ) ) {
						$errors[] = array(
							'path'    => $path,
							'message' => 'must match the pattern',
						);
					}
				}
			}
			if ( is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
				if ( array_key_exists( 'minimum', $node ) && ( is_int( $node['minimum'] ) || is_float( $node['minimum'] ) ) && $value < $node['minimum'] ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must be at least ' . $node['minimum'],
					);
				}
				if ( array_key_exists( 'maximum', $node ) && ( is_int( $node['maximum'] ) || is_float( $node['maximum'] ) ) && $value > $node['maximum'] ) {
					$errors[] = array(
						'path'    => $path,
						'message' => 'must be at most ' . $node['maximum'],
					);
				}
			}
		}

		/**
		 * Resolves a `#/$defs/<name>` reference.
		 *
		 * @param string              $reference Reference.
		 * @param array<string,mixed> $document  Whole schema.
		 * @return array<string,mixed>
		 */
		private static function resolve( string $reference, array $document ): array {
			$name = substr( $reference, strlen( '#/$defs/' ) );
			$defs = $document['$defs'] ?? null;
			if ( ! is_array( $defs ) || ! isset( $defs[ $name ] ) || ! is_array( $defs[ $name ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Unresolvable review schema reference: ' . $reference );
			}
			return $defs[ $name ];
		}

		/**
		 * Whether a value matches one JSON type.
		 *
		 * @param string $type  JSON type name.
		 * @param mixed  $value Value.
		 */
		private static function type_matches( string $type, $value ): bool {
			switch ( $type ) {
				case 'object':
					return self::object_like( $value );
				case 'array':
					return is_array( $value );
				case 'string':
					return is_string( $value );
				case 'integer':
					return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value );
				case 'number':
					return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) );
				case 'boolean':
					return is_bool( $value );
				case 'null':
					return null === $value;
			}
			return false;
		}

		/**
		 * Whether a value is a JSON object: a stdClass. A PHP list is an array,
		 * and an empty list is never an object.
		 *
		 * @param mixed $value Value.
		 */
		private static function object_like( $value ): bool {
			return is_object( $value );
		}

		/**
		 * A child JSON pointer.
		 *
		 * @param string $path Parent pointer.
		 * @param string $key  Child name or index.
		 */
		private static function child( string $path, string $key ): string {
			return $path . '/' . str_replace( array( '~', '/' ), array( '~0', '~1' ), $key );
		}

		/**
		 * Unicode code points in a string.
		 *
		 * @param string $value String.
		 */
		private static function length( string $value ): int {
			if ( function_exists( 'mb_strlen' ) ) {
				return mb_strlen( $value, 'UTF-8' );
			}
			$count = preg_match_all( '/./us', $value );
			return false === $count ? PHP_INT_MAX : $count;
		}

		/**
		 * JSON value equality: objects compare by keys, lists by position, numbers
		 * by value. An object never equals a list, not even an empty one.
		 *
		 * @param mixed $left  Value.
		 * @param mixed $right Value.
		 */
		private static function same( $left, $right ): bool {
			if ( ( is_int( $left ) || is_float( $left ) ) && ( is_int( $right ) || is_float( $right ) ) ) {
				return (float) $left === (float) $right;
			}
			if ( is_object( $left ) || is_object( $right ) ) {
				if ( ! is_object( $left ) || ! is_object( $right ) ) {
					return false;
				}
				$left_vars  = get_object_vars( $left );
				$right_vars = get_object_vars( $right );
				if ( count( $left_vars ) !== count( $right_vars ) ) {
					return false;
				}
				foreach ( $left_vars as $key => $item ) {
					if ( ! array_key_exists( $key, $right_vars ) || ! self::same( $item, $right_vars[ $key ] ) ) {
						return false;
					}
				}
				return true;
			}
			if ( is_array( $left ) && is_array( $right ) ) {
				if ( count( $left ) !== count( $right ) ) {
					return false;
				}
				foreach ( $left as $index => $item ) {
					if ( ! array_key_exists( $index, $right ) || ! self::same( $item, $right[ $index ] ) ) {
						return false;
					}
				}
				return true;
			}
			return $left === $right;
		}

		/**
		 * Refuses a schema document that leaves the supported subset.
		 *
		 * @param array<string,mixed> $document Decoded document.
		 */
		private static function assert_document( array $document ): void {
			foreach ( array_keys( $document ) as $key ) {
				if ( ! in_array( $key, self::ROOT_KEYWORDS, true ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Unsupported schema keyword at the root: ' . $key );
				}
			}
			$defs = $document['$defs'] ?? null;
			if ( ! is_array( $defs ) ) {
				throw new InvalidArgumentException( 'The review schema has no $defs object.' );
			}
			foreach ( $defs as $name => $node ) {
				if ( ! is_string( $name ) || 1 !== preg_match( '/^[A-Za-z0-9_]+$/D', $name ) || ! is_array( $node ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid review schema definition: ' . (string) $name );
				}
				self::assert_node( $node, $defs, $name );
			}
		}

		/**
		 * Refuses one node that leaves the supported subset.
		 *
		 * @param array<string,mixed> $node Schema node.
		 * @param array<mixed>        $defs The document's $defs.
		 * @param string              $path Where the node is, for messages.
		 */
		private static function assert_node( array $node, array $defs, string $path ): void {
			foreach ( array_keys( $node ) as $key ) {
				if ( ! in_array( $key, self::KEYWORDS, true ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Unsupported schema keyword at ' . $path . ': ' . $key );
				}
			}
			if ( isset( $node['$ref'] ) ) {
				$reference = $node['$ref'];
				if ( 1 !== count( $node ) || ! is_string( $reference ) || 1 !== preg_match( '/^#\/\$defs\/[A-Za-z0-9_]+$/D', $reference ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Unsupported schema reference at ' . $path );
				}
				$name = substr( $reference, strlen( '#/$defs/' ) );
				if ( ! isset( $defs[ $name ] ) || ! is_array( $defs[ $name ] ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Unresolvable schema reference at ' . $path . ': ' . $reference );
				}
				return;
			}
			if ( isset( $node['type'] ) ) {
				$types = is_array( $node['type'] ) ? $node['type'] : array( $node['type'] );
				$names = array();
				foreach ( $types as $type ) {
					$names[] = is_string( $type ) ? $type : '';
				}
				if ( array() === $types || count( array_unique( $names ) ) !== count( $types ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid type at ' . $path );
				}
				foreach ( $types as $type ) {
					if ( ! is_string( $type ) || ! in_array( $type, self::TYPES, true ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
						throw new InvalidArgumentException( 'Invalid type at ' . $path );
					}
				}
			}
			if ( isset( $node['enum'] ) && ( ! is_array( $node['enum'] ) || ! array_is_list( $node['enum'] ) || array() === $node['enum'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Invalid enum at ' . $path );
			}
			foreach ( is_array( $node['enum'] ?? null ) ? $node['enum'] : array() as $literal ) {
				if ( ! is_scalar( $literal ) && null !== $literal ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Unsupported enum value at ' . $path . ': only strings, numbers, booleans and null are compared' );
				}
			}
			if ( array_key_exists( 'const', $node ) && ! is_scalar( $node['const'] ) && null !== $node['const'] ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Unsupported const at ' . $path . ': only a string, number, boolean or null is compared' );
			}
			if ( isset( $node['properties'] ) ) {
				$properties = $node['properties'];
				if ( ! is_array( $properties ) || ( array() !== $properties && array_is_list( $properties ) ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid properties at ' . $path );
				}
				foreach ( $properties as $key => $child ) {
					if ( ! is_string( $key ) || ! is_array( $child ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
						throw new InvalidArgumentException( 'Invalid property at ' . $path );
					}
					self::assert_node( $child, $defs, $path . '/properties/' . $key );
				}
			}
			if ( isset( $node['required'] ) ) {
				$required = $node['required'];
				$names    = array();
				if ( is_array( $required ) ) {
					foreach ( $required as $name ) {
						$names[] = is_string( $name ) ? $name : '';
					}
				}
				if ( ! is_array( $required ) || ! array_is_list( $required ) || count( array_unique( $names ) ) !== count( $required ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid required at ' . $path );
				}
				foreach ( $required as $name ) {
					if ( ! is_string( $name ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
						throw new InvalidArgumentException( 'Invalid required at ' . $path );
					}
				}
			}
			if ( array_key_exists( 'additionalProperties', $node ) ) {
				$additional = $node['additionalProperties'];
				if ( ! is_bool( $additional ) ) {
					if ( ! is_array( $additional ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
						throw new InvalidArgumentException( 'Invalid additionalProperties at ' . $path );
					}
					self::assert_node( $additional, $defs, $path . '/additionalProperties' );
				}
			}
			if ( isset( $node['items'] ) ) {
				if ( ! is_array( $node['items'] ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid items at ' . $path );
				}
				self::assert_node( $node['items'], $defs, $path . '/items' );
			}
			foreach ( array( 'minItems', 'maxItems', 'minLength', 'maxLength' ) as $numeric ) {
				if ( isset( $node[ $numeric ] ) && ( ! is_int( $node[ $numeric ] ) || $node[ $numeric ] < 0 ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid ' . $numeric . ' at ' . $path );
				}
			}
			foreach ( array( 'minimum', 'maximum' ) as $numeric ) {
				if ( isset( $node[ $numeric ] ) && ! is_int( $node[ $numeric ] ) && ! is_float( $node[ $numeric ] ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid ' . $numeric . ' at ' . $path );
				}
			}
			if ( isset( $node['uniqueItems'] ) && ! is_bool( $node['uniqueItems'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Invalid uniqueItems at ' . $path );
			}
			if ( isset( $node['pattern'] ) && ! is_string( $node['pattern'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Invalid pattern at ' . $path );
			}
			if ( isset( $node['pattern'] ) && 1 === preg_match( '/(?<!\\\\)(?:\\\\\\\\)*\\\\[dwsbDWSB]/', $node['pattern'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
				throw new InvalidArgumentException( 'Unsupported pattern at ' . $path . ': \\d, \\w, \\s and \\b mean different things in PCRE and JavaScript; write [0-9] and the like' );
			}
			if ( isset( $node['oneOf'] ) ) {
				$branches = $node['oneOf'];
				if ( ! is_array( $branches ) || ! array_is_list( $branches ) || array() === $branches ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
					throw new InvalidArgumentException( 'Invalid oneOf at ' . $path );
				}
				foreach ( $branches as $index => $branch ) {
					if ( ! is_array( $branch ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered output.
						throw new InvalidArgumentException( 'Invalid oneOf at ' . $path );
					}
					self::assert_node( $branch, $defs, $path . '/oneOf/' . (string) $index );
				}
			}
		}
	}
}
