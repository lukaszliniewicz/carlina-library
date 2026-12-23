<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

function phase0_contract_inventory_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function phase0_contract_inventory_root() {
	return dirname( __DIR__ );
}

function phase0_contract_inventory_source( $relative_path ) {
	$path = phase0_contract_inventory_root() . '/' . $relative_path;
	phase0_contract_inventory_assert( is_file( $path ), "Expected source path to exist: {$relative_path}" );

	$source = file_get_contents( $path );
	phase0_contract_inventory_assert( false !== $source, "Expected source path to be readable: {$relative_path}" );

	return $source;
}

function phase0_contract_inventory_sorted_unique( array $values ) {
	$unique = array_values( array_unique( $values ) );
	sort( $unique );

	return $unique;
}

function phase0_contract_inventory_collect_sources( $value, array &$sources ) {
	if ( ! is_array( $value ) ) {
		return;
	}

	if ( isset( $value['path'], $value['anchor'] ) && is_string( $value['path'] ) && is_string( $value['anchor'] ) ) {
		$sources[] = $value;
	}

	foreach ( $value as $child ) {
		phase0_contract_inventory_collect_sources( $child, $sources );
	}
}

function phase0_contract_inventory_literal_option_names() {
	$root     = phase0_contract_inventory_root() . '/free-library';
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
	);
	$names    = array();

	foreach ( $iterator as $file ) {
		$path = $file->getPathname();
		if ( '.php' !== substr( $path, -4 ) || false !== strpos( $path, '/vendor/' ) ) {
			continue;
		}

		$source = file_get_contents( $path );
		if ( false === $source ) {
			continue;
		}

		preg_match_all(
			"/\\b(?:get_option|add_option|update_option|delete_option)\\s*\\(\\s*['\"](free_library_[a-z0-9_]+)['\"]/",
			$source,
			$matches
		);
		$names = array_merge( $names, $matches[1] );

		preg_match_all(
			"/\\bregister_setting\\s*\\(\\s*['\"][^'\"]+['\"]\\s*,\\s*['\"](free_library_[a-z0-9_]+)['\"]/",
			$source,
			$matches
		);
		$names = array_merge( $names, $matches[1] );
	}

	return phase0_contract_inventory_sorted_unique( $names );
}

function phase0_contract_inventory_user_meta_names() {
	$root     = phase0_contract_inventory_root() . '/free-library';
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
	);
	$names    = array();

	foreach ( $iterator as $file ) {
		$path = $file->getPathname();
		if ( '.php' !== substr( $path, -4 ) || false !== strpos( $path, '/vendor/' ) ) {
			continue;
		}

		$source = file_get_contents( $path );
		if ( false === $source ) {
			continue;
		}

		preg_match_all(
			"/\\b(?:get_user_meta|add_user_meta|update_user_meta|delete_user_meta)\\s*\\([^\\n]*?['\"]((?:_free_library_|notification_free_library_)[a-z0-9_]+)['\"]/",
			$source,
			$matches
		);
		$names = array_merge( $names, $matches[1] );
		// Include key constants used by the metadata API or native usermeta owners.
		preg_match_all(
			"/\\bconst\\s+([A-Z][A-Z0-9_]*)\\s*=\\s*['\"]((?:_free_library_|notification_free_library_)[a-z0-9_]+)['\"]/",
			$source,
			$constants,
			PREG_SET_ORDER
		);
		foreach ( $constants as $constant ) {
			$uses_metadata_api = preg_match( '/\\b(?:get_user_meta|add_user_meta|update_user_meta|delete_user_meta)\\s*\\([^\\n]*?self::' . preg_quote( $constant[1], '/' ) . '\\b/', $source );
			$uses_native_table = false !== strpos( $source, '$wpdb->usermeta' ) && preg_match( '/\\bself::' . preg_quote( $constant[1], '/' ) . '\\b/', $source );
			if ( $uses_metadata_api || $uses_native_table ) {
				$names[] = $constant[2];
			}
		}
	}

	return phase0_contract_inventory_sorted_unique( $names );
}

function phase0_contract_inventory_next_code_token( array $tokens, $index ) {
	$token_count = count( $tokens );

	for ( $cursor = $index + 1; $cursor < $token_count; $cursor++ ) {
		$token = $tokens[ $cursor ];
		if ( ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			return $token;
		}
	}

	return null;
}

function phase0_contract_inventory_previous_code_token( array $tokens, $index ) {
	for ( $cursor = $index - 1; $cursor >= 0; $cursor-- ) {
		$token = $tokens[ $cursor ];
		if ( ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			return $token;
		}
	}

	return null;
}

function phase0_contract_inventory_inert_contract_violations( $source ) {
	$forbidden_functions    = array(
		'add_action',
		'add_filter',
		'add_option',
		'add_user_meta',
		'current_user_can',
		'curl_exec',
		'curl_init',
		'delete_option',
		'delete_transient',
		'delete_user_meta',
		'file_get_contents',
		'file_put_contents',
		'fopen',
		'fwrite',
		'get_current_user_id',
		'get_option',
		'get_transient',
		'get_user_meta',
		'glob',
		'register_rest_route',
		'rest_url',
		'scandir',
		'set_transient',
		'unlink',
		'update_option',
		'update_user_meta',
		'user_can',
		'wp_get_current_user',
		'wp_remote_get',
		'wp_remote_post',
		'wp_remote_request',
		'wp_schedule_event',
		'wp_schedule_single_event',
	);
	$forbidden_variables    = array( '$wpdb', '$GLOBALS' );
	$forbidden_constructors = array( 'mysqli', 'pdo', 'wpdb' );
	$violations             = array();
	$tokens                 = token_get_all( $source );

	foreach ( $tokens as $index => $token ) {
		if ( ! is_array( $token ) ) {
			continue;
		}

		if ( T_GLOBAL === $token[0] ) {
			$violations[] = 'global';
			continue;
		}

		if ( T_VARIABLE === $token[0] && in_array( $token[1], $forbidden_variables, true ) ) {
			$violations[] = $token[1];
			continue;
		}

		if ( T_STRING !== $token[0] ) {
			continue;
		}

		$name       = strtolower( $token[1] );
		$next_token = phase0_contract_inventory_next_code_token( $tokens, $index );
		if ( in_array( $name, $forbidden_functions, true ) && '(' === $next_token ) {
			$violations[] = $name;
			continue;
		}

		$previous_token = phase0_contract_inventory_previous_code_token( $tokens, $index );
		if ( in_array( $name, $forbidden_constructors, true ) && T_NEW === ( is_array( $previous_token ) ? $previous_token[0] : null ) ) {
			$violations[] = 'new ' . $name;
		}
	}

	return phase0_contract_inventory_sorted_unique( $violations );
}

function phase0_contract_inventory_assert_inert_contract_source( $relative_path ) {
	$violations = phase0_contract_inventory_inert_contract_violations( phase0_contract_inventory_source( $relative_path ) );
	phase0_contract_inventory_assert(
		array() === $violations,
		'Metadata contract ' . $relative_path . ' must remain inert: ' . implode( ', ', $violations ) . '.'
	);
}

/**
 * Normalize lexical spacing without changing quoted evidence or admitting comments.
 *
 * @param string $source Whole PHP source or a PHP evidence fragment.
 * @return string Code tokens separated by one space.
 */
function phase0_contract_inventory_evidence_source( string $source ): string {
	$source     = ltrim( $source );
	$php_source = 0 === strpos( $source, '<?php' ) ? $source : '<?php ' . $source;
	$pieces     = array();
	foreach ( token_get_all( $php_source ) as $token ) {
		if ( is_array( $token ) ) {
			if ( in_array( $token[0], array( T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$pieces[] = $token[1];
		} else {
			$pieces[] = $token;
		}
	}
	return implode( ' ', $pieces );
}

function phase0_contract_inventory_dynamic_option_names( array $inventory ) {
	$families = $inventory['scope']['option_literal_scan']['excluded_dynamic_option_families'] ?? null;
	phase0_contract_inventory_assert( is_array( $families ) && array() !== $families, 'Dynamic option exclusions must be explicitly declared.' );
	$names = array();

	foreach ( $families as $family ) {
		phase0_contract_inventory_assert( is_array( $family ), 'Each dynamic option exclusion must be an object.' );
		phase0_contract_inventory_assert( isset( $family['pattern'], $family['reason'], $family['options'] ), 'Each dynamic option exclusion must include a pattern, reason, and exact options.' );
		phase0_contract_inventory_assert( is_string( $family['pattern'] ) && '' !== $family['pattern'], 'Each dynamic option exclusion must name its source pattern.' );
		phase0_contract_inventory_assert( is_string( $family['reason'] ) && '' !== $family['reason'], 'Each dynamic option exclusion must record its reason.' );
		phase0_contract_inventory_assert( is_array( $family['options'] ) && array() !== $family['options'], 'Each dynamic option exclusion must list exact expanded options.' );
		$family_names = array();

		foreach ( $family['options'] as $option ) {
			phase0_contract_inventory_assert( is_array( $option ) && isset( $option['name'], $option['source'], $option['evidence'] ), 'Each exact dynamic option must include its name, source anchor, and source evidence.' );
			phase0_contract_inventory_assert( is_string( $option['name'] ) && 0 === strpos( $option['name'], 'free_library_' ), 'Each exact dynamic option must remain in the Free Library namespace.' );
			phase0_contract_inventory_assert( is_string( $option['evidence'] ) && '' !== $option['evidence'], "Dynamic option {$option['name']} must include source evidence." );
			phase0_contract_inventory_assert( is_array( $option['source'] ) && isset( $option['source']['path'], $option['source']['anchor'] ), "Dynamic option {$option['name']} must include a source anchor." );

			$source       = phase0_contract_inventory_source( $option['source']['path'] );
			$anchor_parts = explode( '::', $option['source']['anchor'], 2 );
			foreach ( $anchor_parts as $anchor_part ) {
				phase0_contract_inventory_assert( false !== strpos( $source, $anchor_part ), "Dynamic option {$option['name']} must remain traceable to {$option['source']['anchor']}." );
			}
			phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source ), phase0_contract_inventory_evidence_source( $option['evidence'] ) ), "Dynamic option {$option['name']} source evidence must remain present." );
			$family_names[] = $option['name'];
			$names[]        = $option['name'];
		}

		phase0_contract_inventory_assert( $family_names === phase0_contract_inventory_sorted_unique( $family_names ), "Dynamic option exclusion {$family['pattern']} must not repeat an exact option." );
	}

	phase0_contract_inventory_assert( count( $names ) === count( phase0_contract_inventory_sorted_unique( $names ) ), 'Exact dynamic option names must be globally unique.' );

	return phase0_contract_inventory_sorted_unique( $names );
}

function phase0_contract_inventory_code_tokens( $source ) {
	$tokens      = token_get_all( $source );
	$code_tokens = array();

	foreach ( $tokens as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG ), true ) ) {
			continue;
		}

		$code_tokens[] = $token;
	}

	return $code_tokens;
}

function phase0_contract_inventory_token_text( $token ) {
	return is_array( $token ) ? $token[1] : $token;
}

function phase0_contract_inventory_token_is( $token, $text ) {
	return phase0_contract_inventory_token_text( $token ) === $text;
}

function phase0_contract_inventory_token_has_type( $token, $type ) {
	return is_array( $token ) && $type === $token[0];
}

function phase0_contract_inventory_tokens_are_empty( array $tokens ) {
	return 0 === count( $tokens );
}

function phase0_contract_inventory_matching_token_index( array $tokens, $start, $open, $close, $context ) {
	phase0_contract_inventory_assert( isset( $tokens[ $start ] ) && phase0_contract_inventory_token_is( $tokens[ $start ], $open ), "{$context} must begin with {$open}." );
	$depth = 0;

	foreach ( $tokens as $index => $token ) {
		if ( $index < $start ) {
			continue;
		}

		$text = phase0_contract_inventory_token_text( $token );
		if ( $open === $text ) {
			++$depth;
		} elseif ( $close === $text ) {
			--$depth;
			if ( 0 === $depth ) {
				return $index;
			}
		}
	}

	phase0_contract_inventory_assert( false, "{$context} must close {$open}." );

	return -1;
}

function phase0_contract_inventory_split_top_level_tokens( array $tokens, $context ) {
	$entries     = array();
	$entry       = array();
	$parentheses = 0;
	$brackets    = 0;
	$braces      = 0;

	foreach ( $tokens as $token ) {
		$text = phase0_contract_inventory_token_text( $token );
		if ( '(' === $text ) {
			++$parentheses;
		} elseif ( ')' === $text ) {
			--$parentheses;
		} elseif ( '[' === $text ) {
			++$brackets;
		} elseif ( ']' === $text ) {
			--$brackets;
		} elseif ( '{' === $text ) {
			++$braces;
		} elseif ( '}' === $text ) {
			--$braces;
		}

		phase0_contract_inventory_assert( $parentheses >= 0 && $brackets >= 0 && $braces >= 0, "{$context} must retain balanced delimiters." );
		if ( ',' === $text && 0 === $parentheses && 0 === $brackets && 0 === $braces ) {
			phase0_contract_inventory_assert( ! phase0_contract_inventory_tokens_are_empty( $entry ), "{$context} must not contain an empty entry." );
			$entries[] = $entry;
			$entry     = array();
			continue;
		}

		$entry[] = $token;
	}

	phase0_contract_inventory_assert( 0 === $parentheses && 0 === $brackets && 0 === $braces, "{$context} must retain balanced delimiters." );
	if ( ! phase0_contract_inventory_tokens_are_empty( $entry ) ) {
		$entries[] = $entry;
	}

	return $entries;
}

function phase0_contract_inventory_call_arguments( array $tokens, $open_parenthesis, $context ) {
	$close_parenthesis = phase0_contract_inventory_matching_token_index( $tokens, $open_parenthesis, '(', ')', $context );
	$arguments         = phase0_contract_inventory_split_top_level_tokens( array_slice( $tokens, $open_parenthesis + 1, $close_parenthesis - $open_parenthesis - 1 ), $context );

	return array( $arguments, $close_parenthesis );
}

function phase0_contract_inventory_method_body_tokens( $source, $method_name, $context ) {
	$tokens      = phase0_contract_inventory_code_tokens( $source );
	$bodies      = array();
	$token_count = count( $tokens );

	for ( $index = 0; $index < $token_count; $index++ ) {
		if ( ! phase0_contract_inventory_token_has_type( $tokens[ $index ], T_FUNCTION ) ) {
			continue;
		}

		$name_index = $index + 1;
		if ( isset( $tokens[ $name_index ] ) && phase0_contract_inventory_token_is( $tokens[ $name_index ], '&' ) ) {
			++$name_index;
		}
		if ( ! isset( $tokens[ $name_index ] ) || ! phase0_contract_inventory_token_has_type( $tokens[ $name_index ], T_STRING ) || $method_name !== $tokens[ $name_index ][1] ) {
			continue;
		}

		$open_parenthesis = $name_index + 1;
		phase0_contract_inventory_assert( isset( $tokens[ $open_parenthesis ] ) && phase0_contract_inventory_token_is( $tokens[ $open_parenthesis ], '(' ), "{$context} must declare {$method_name} with a parameter list." );
		$close_parenthesis = phase0_contract_inventory_matching_token_index( $tokens, $open_parenthesis, '(', ')', "{$context} {$method_name} parameter list" );
		$open_brace        = $close_parenthesis + 1;
		if ( isset( $tokens[ $open_brace ] ) && phase0_contract_inventory_token_is( $tokens[ $open_brace ], ':' ) ) {
			++$open_brace;
			while ( isset( $tokens[ $open_brace ] ) && ! phase0_contract_inventory_token_is( $tokens[ $open_brace ], '{' ) ) {
				$type_token = $tokens[ $open_brace ];
				phase0_contract_inventory_assert( ( is_array( $type_token ) && in_array( $type_token[0], array( T_STRING, T_ARRAY, T_CALLABLE, T_STATIC, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE ), true ) ) || in_array( phase0_contract_inventory_token_text( $type_token ), array( '?', '|', '&', '(', ')' ), true ), "{$context} {$method_name} must retain a finite native return type." );
				++$open_brace;
			}
		}
		phase0_contract_inventory_assert( isset( $tokens[ $open_brace ] ) && phase0_contract_inventory_token_is( $tokens[ $open_brace ], '{' ), "{$context} {$method_name} must use a braced body." );
		$close_brace = phase0_contract_inventory_matching_token_index( $tokens, $open_brace, '{', '}', "{$context} {$method_name} body" );
		$bodies[]    = array_slice( $tokens, $open_brace + 1, $close_brace - $open_brace - 1 );
	}

	phase0_contract_inventory_assert( 1 === count( $bodies ), "{$context} must declare exactly one {$method_name} method." );

	return $bodies[0];
}

function phase0_contract_inventory_function_calls( array $tokens, $function_name, $context ) {
	$calls       = array();
	$token_count = count( $tokens );

	for ( $index = 0; $index < $token_count; $index++ ) {
		if ( ! phase0_contract_inventory_token_has_type( $tokens[ $index ], T_STRING ) || $function_name !== $tokens[ $index ][1] ) {
			continue;
		}

		$open_parenthesis = $index + 1;
		if ( ! isset( $tokens[ $open_parenthesis ] ) || ! phase0_contract_inventory_token_is( $tokens[ $open_parenthesis ], '(' ) ) {
			continue;
		}

		list( $arguments, $close_parenthesis ) = phase0_contract_inventory_call_arguments( $tokens, $open_parenthesis, "{$context} {$function_name} call" );
		$calls[]                               = $arguments;
		$index                                 = $close_parenthesis;
	}

	return $calls;
}

function phase0_contract_inventory_parse_single_quoted_string( array $tokens, $context ) {
	phase0_contract_inventory_assert( 1 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_CONSTANT_ENCAPSED_STRING ), "{$context} must be a static string literal." );
	$literal = $tokens[0][1];
	phase0_contract_inventory_assert( "'" === substr( $literal, 0, 1 ) && "'" === substr( $literal, -1 ), "{$context} must use a single-quoted static string literal." );
	$value = substr( $literal, 1, -1 );

	return str_replace( array( '\\\\', "\\'" ), array( '\\', "'" ), $value );
}

function phase0_contract_inventory_parse_array_entries( array $tokens, $context ) {
	if ( isset( $tokens[0], $tokens[1] ) && phase0_contract_inventory_token_has_type( $tokens[0], T_ARRAY ) && phase0_contract_inventory_token_is( $tokens[1], '(' ) ) {
		$open_index = 1;
		$open       = '(';
		$close      = ')';
	} elseif ( isset( $tokens[0] ) && phase0_contract_inventory_token_is( $tokens[0], '[' ) ) {
		$open_index = 0;
		$open       = '[';
		$close      = ']';
	} else {
		phase0_contract_inventory_assert( false, "{$context} must use a static array literal." );
	}

	$close_index = phase0_contract_inventory_matching_token_index( $tokens, $open_index, $open, $close, $context );
	phase0_contract_inventory_assert( count( $tokens ) - 1 === $close_index, "{$context} must contain one complete static array literal." );

	return phase0_contract_inventory_split_top_level_tokens( array_slice( $tokens, $open_index + 1, $close_index - $open_index - 1 ), $context );
}

function phase0_contract_inventory_find_top_level_double_arrow( array $tokens, $context ) {
	$parentheses = 0;
	$brackets    = 0;
	$braces      = 0;

	foreach ( $tokens as $index => $token ) {
		$text = phase0_contract_inventory_token_text( $token );
		if ( '(' === $text ) {
			++$parentheses;
		} elseif ( ')' === $text ) {
			--$parentheses;
		} elseif ( '[' === $text ) {
			++$brackets;
		} elseif ( ']' === $text ) {
			--$brackets;
		} elseif ( '{' === $text ) {
			++$braces;
		} elseif ( '}' === $text ) {
			--$braces;
		} elseif ( '=>' === $text && 0 === $parentheses && 0 === $brackets && 0 === $braces ) {
			return $index;
		}
	}

	phase0_contract_inventory_assert( false, "{$context} must contain a top-level array key." );

	return -1;
}

function phase0_contract_inventory_parse_associative_array( array $tokens, $context ) {
	$entries = phase0_contract_inventory_parse_array_entries( $tokens, $context );
	$result  = array();

	foreach ( $entries as $entry ) {
		$double_arrow = phase0_contract_inventory_find_top_level_double_arrow( $entry, $context );
		$key          = phase0_contract_inventory_parse_single_quoted_string( array_slice( $entry, 0, $double_arrow ), "{$context} key" );
		phase0_contract_inventory_assert( ! array_key_exists( $key, $result ), "{$context} must not repeat {$key}." );
		$result[ $key ] = array_slice( $entry, $double_arrow + 1 );
	}

	return $result;
}

function phase0_contract_inventory_parse_rest_base( $source, $context ) {
	$tokens      = phase0_contract_inventory_code_tokens( $source );
	$rest_bases  = array();
	$token_count = count( $tokens );

	for ( $index = 0; $index < $token_count; $index++ ) {
		if ( ! phase0_contract_inventory_token_has_type( $tokens[ $index ], T_VARIABLE ) || '$rest_base' !== $tokens[ $index ][1] ) {
			continue;
		}

		if ( isset( $tokens[ $index + 1 ], $tokens[ $index + 2 ], $tokens[ $index + 3 ] ) && phase0_contract_inventory_token_is( $tokens[ $index + 1 ], '=' ) && phase0_contract_inventory_token_has_type( $tokens[ $index + 2 ], T_CONSTANT_ENCAPSED_STRING ) && phase0_contract_inventory_token_is( $tokens[ $index + 3 ], ';' ) ) {
			$rest_bases[] = phase0_contract_inventory_parse_single_quoted_string( array( $tokens[ $index + 2 ] ), "{$context} rest base" );
		}
	}

	if ( array() === $rest_bases ) {
		return '';
	}

	phase0_contract_inventory_assert( 1 === count( $rest_bases ), "{$context} must declare at most one static rest base." );

	return $rest_bases[0];
}

function phase0_contract_inventory_parse_rest_route_template( array $tokens, $rest_base, $context ) {
	$route       = '';
	$token_count = count( $tokens );
	$index       = 0;

	while ( $index < $token_count ) {
		if ( phase0_contract_inventory_token_has_type( $tokens[ $index ], T_CONSTANT_ENCAPSED_STRING ) ) {
			$route .= phase0_contract_inventory_parse_single_quoted_string( array( $tokens[ $index ] ), "{$context} route segment" );
			++$index;
		} elseif ( phase0_contract_inventory_token_has_type( $tokens[ $index ], T_VARIABLE ) && '$this' === $tokens[ $index ][1] ) {
			phase0_contract_inventory_assert( isset( $tokens[ $index + 1 ], $tokens[ $index + 2 ] ) && phase0_contract_inventory_token_has_type( $tokens[ $index + 1 ], T_OBJECT_OPERATOR ) && phase0_contract_inventory_token_has_type( $tokens[ $index + 2 ], T_STRING ) && 'rest_base' === $tokens[ $index + 2 ][1], $context . ' route must resolve only through $this->rest_base.' );
			$route .= $rest_base;
			$index += 3;
		} else {
			phase0_contract_inventory_assert( false, $context . ' route must be a static concatenation of strings and $this->rest_base.' );
		}

		if ( $index < $token_count ) {
			phase0_contract_inventory_assert( phase0_contract_inventory_token_is( $tokens[ $index ], '.' ), "{$context} route segments must be concatenated." );
			++$index;
		}
	}

	return $route;
}

function phase0_contract_inventory_parse_this_callback( array $tokens, $context ) {
	if ( 1 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_CONSTANT_ENCAPSED_STRING ) ) {
		return phase0_contract_inventory_parse_single_quoted_string( $tokens, $context );
	}

	$entries = phase0_contract_inventory_parse_array_entries( $tokens, $context );
	phase0_contract_inventory_assert( 2 === count( $entries ), "{$context} must contain a two-part callback array." );
	phase0_contract_inventory_assert( 1 === count( $entries[0] ) && phase0_contract_inventory_token_has_type( $entries[0][0], T_VARIABLE ) && '$this' === $entries[0][0][1], $context . ' callback target must be $this.' );

	return phase0_contract_inventory_parse_single_quoted_string( $entries[1], "{$context} callback method" );
}

function phase0_contract_inventory_parse_rest_method( array $tokens, $context ) {
	if ( 1 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_CONSTANT_ENCAPSED_STRING ) ) {
		return phase0_contract_inventory_parse_single_quoted_string( $tokens, $context );
	}

	phase0_contract_inventory_assert( 3 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_STRING ) && 'WP_REST_Server' === $tokens[0][1] && '::' === phase0_contract_inventory_token_text( $tokens[1] ) && phase0_contract_inventory_token_has_type( $tokens[2], T_STRING ), "{$context} must use a WP_REST_Server method token." );

	return 'WP_REST_Server::' . $tokens[2][1];
}

function phase0_contract_inventory_parse_rest_controller_records( array $controller ) {
	$source    = phase0_contract_inventory_source( $controller['path'] );
	$context   = $controller['class'];
	$rest_base = phase0_contract_inventory_parse_rest_base( $source, $context );
	$body      = phase0_contract_inventory_method_body_tokens( $source, 'register_routes', $context );
	$calls     = phase0_contract_inventory_function_calls( $body, 'register_rest_route', $context );
	$records   = array();

	phase0_contract_inventory_assert( array() !== $calls, "{$context} must register at least one route." );
	foreach ( $calls as $call_index => $arguments ) {
		$call_context = "{$context} register_rest_route #" . ( $call_index + 1 );
		phase0_contract_inventory_assert( 3 === count( $arguments ), "{$call_context} must have namespace, route template, and route definitions." );
		phase0_contract_inventory_assert( 3 === count( $arguments[0] ) && phase0_contract_inventory_token_has_type( $arguments[0][0], T_VARIABLE ) && '$this' === $arguments[0][0][1] && phase0_contract_inventory_token_has_type( $arguments[0][1], T_OBJECT_OPERATOR ) && phase0_contract_inventory_token_has_type( $arguments[0][2], T_STRING ) && 'namespace' === $arguments[0][2][1], $call_context . ' must use $this->namespace.' );
		$route_template = phase0_contract_inventory_parse_rest_route_template( $arguments[1], $rest_base, $call_context );
		$definitions    = phase0_contract_inventory_parse_array_entries( $arguments[2], "{$call_context} definitions" );

		phase0_contract_inventory_assert( array() !== $definitions, "{$call_context} must define at least one route handler." );
		foreach ( $definitions as $definition_index => $definition ) {
			$definition_context = "{$call_context} definition #" . ( $definition_index + 1 );
			$definition_values  = phase0_contract_inventory_parse_associative_array( $definition, $definition_context );
			foreach ( array( 'methods', 'callback', 'permission_callback' ) as $required_key ) {
				phase0_contract_inventory_assert( array_key_exists( $required_key, $definition_values ), "{$definition_context} must declare {$required_key}." );
			}
			$records[] = array(
				'route_template'      => $route_template,
				'method'              => phase0_contract_inventory_parse_rest_method( $definition_values['methods'], "{$definition_context} methods" ),
				'callback'            => phase0_contract_inventory_parse_this_callback( $definition_values['callback'], "{$definition_context} callback" ),
				'permission_callback' => phase0_contract_inventory_parse_this_callback( $definition_values['permission_callback'], "{$definition_context} permission callback" ),
				'controller'          => $controller['class'],
				'source'              => array(
					'path'   => $controller['path'],
					'anchor' => $controller['anchor'],
				),
			);
		}
	}

	return $records;
}

function phase0_contract_inventory_rest_route_descriptor( array $record ) {
	return implode(
		"\x1f",
		array(
			$record['controller'],
			$record['route_template'],
			$record['method'],
			$record['callback'],
			$record['permission_callback'],
			$record['source']['path'],
			$record['source']['anchor'],
		)
	);
}

function phase0_contract_inventory_normalized_rest_route_descriptors( array $records, $context ) {
	$descriptors = array();

	foreach ( $records as $record ) {
		phase0_contract_inventory_assert( is_array( $record ) && array( 'route_template', 'method', 'callback', 'permission_callback', 'controller', 'source' ) === array_keys( $record ), "{$context} route records must contain only the reviewed static metadata fields." );
		phase0_contract_inventory_assert( is_array( $record['source'] ) && array( 'path', 'anchor' ) === array_keys( $record['source'] ), "{$context} route sources must contain a path and anchor." );
		foreach ( array( 'route_template', 'method', 'callback', 'permission_callback', 'controller' ) as $field ) {
			phase0_contract_inventory_assert( is_string( $record[ $field ] ) && '' !== $record[ $field ], "{$context} route {$field} must be a non-empty string." );
		}
		$descriptors[] = phase0_contract_inventory_rest_route_descriptor( $record );
	}

	$normalized = phase0_contract_inventory_sorted_unique( $descriptors );
	phase0_contract_inventory_assert( count( $descriptors ) === count( $normalized ), "{$context} route records must be unique." );

	return $normalized;
}

function phase0_contract_inventory_parse_rest_api_hook_records( $source, $path, $class_name ) {
	$body    = phase0_contract_inventory_method_body_tokens( $source, '__construct', $class_name );
	$calls   = phase0_contract_inventory_function_calls( $body, 'add_action', $class_name );
	$records = array();

	phase0_contract_inventory_assert( array() !== $calls, "{$class_name} must register at least one action." );
	foreach ( $calls as $call_index => $arguments ) {
		$context = "{$class_name} add_action #" . ( $call_index + 1 );
		phase0_contract_inventory_assert( 3 === count( $arguments ), "{$context} must declare action, callback, and priority." );
		phase0_contract_inventory_assert( 1 === count( $arguments[2] ) && phase0_contract_inventory_token_has_type( $arguments[2][0], T_LNUMBER ), "{$context} priority must be a static integer." );
		$records[] = array(
			'action'   => phase0_contract_inventory_parse_single_quoted_string( $arguments[0], "{$context} action" ),
			'priority' => (int) $arguments[2][0][1],
			'callback' => $class_name . '::' . phase0_contract_inventory_parse_this_callback( $arguments[1], "{$context} callback" ),
			'source'   => array(
				'path'   => $path,
				'anchor' => $class_name . '::__construct',
			),
		);
	}

	return $records;
}

/**
 * Build a bounded, source-derived runtime-hook inventory.
 *
 * This intentionally describes registration syntax, not the behaviour of the
 * registered callbacks.  Keeping the parser here makes additions and drift
 * visible without executing plugin code or depending on a WordPress runtime.
 */
function phase0_contract_inventory_runtime_hook_apis() {
	return array( 'add_action', 'add_filter', 'register_activation_hook', 'register_deactivation_hook' );
}

function phase0_contract_inventory_runtime_hook_source_files() {
	$root     = phase0_contract_inventory_root() . '/free-library';
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
	);
	$paths    = array();

	foreach ( $iterator as $file ) {
		$path = $file->getPathname();
		if ( '.php' !== substr( $path, -4 ) || false !== strpos( $path, '/vendor/' ) || false !== strpos( $path, '/build/' ) ) {
			continue;
		}

		$paths[] = substr( $path, strlen( phase0_contract_inventory_root() ) + 1 );
	}

	sort( $paths );

	return $paths;
}

function phase0_contract_inventory_runtime_hook_next_token( array $tokens, $index ) {
	for ( $cursor = $index + 1; $cursor < count( $tokens ); $cursor++ ) {
		if ( ! is_array( $tokens[ $cursor ] ) || ! in_array( $tokens[ $cursor ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			return $cursor;
		}
	}

	return null;
}

function phase0_contract_inventory_runtime_hook_token_expression( array $tokens ) {
	$expression = '';
	foreach ( $tokens as $token ) {
		$expression .= phase0_contract_inventory_token_text( $token );
	}

	return $expression;
}

function phase0_contract_inventory_runtime_hook_literal( array $tokens, $context ) {
	phase0_contract_inventory_assert( 1 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_CONSTANT_ENCAPSED_STRING ), "{$context} must be a static string literal or an explicit dynamic expression." );
	$literal = $tokens[0][1];
	$quote   = substr( $literal, 0, 1 );
	phase0_contract_inventory_assert( in_array( $quote, array( "'", '"' ), true ) && $quote === substr( $literal, -1 ), "{$context} must be a complete quoted literal." );

	return stripslashes( substr( $literal, 1, -1 ) );
}

function phase0_contract_inventory_runtime_hook_integer( array $tokens, $default, $context ) {
	if ( array() === $tokens ) {
		return $default;
	}

	phase0_contract_inventory_assert( 1 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_LNUMBER ), "{$context} must be a static integer or omitted." );

	return (int) $tokens[0][1];
}

function phase0_contract_inventory_runtime_hook_class_and_method_scopes( array $tokens, $context ) {
	$classes     = array();
	$methods     = array();
	$token_count = count( $tokens );

	for ( $index = 0; $index < $token_count; $index++ ) {
		if ( ! phase0_contract_inventory_token_has_type( $tokens[ $index ], T_CLASS ) ) {
			continue;
		}

		$name_index = phase0_contract_inventory_runtime_hook_next_token( $tokens, $index );
		if ( null === $name_index || ! phase0_contract_inventory_token_has_type( $tokens[ $name_index ], T_STRING ) ) {
			continue;
		}

		$open_brace = phase0_contract_inventory_runtime_hook_next_token( $tokens, $name_index );
		while ( null !== $open_brace && '{' !== phase0_contract_inventory_token_text( $tokens[ $open_brace ] ) ) {
			$open_brace = phase0_contract_inventory_runtime_hook_next_token( $tokens, $open_brace );
		}
		phase0_contract_inventory_assert( null !== $open_brace, "{$context} class {$tokens[ $name_index ][1]} must have a braced body." );
		$close_brace = phase0_contract_inventory_matching_token_index( $tokens, $open_brace, '{', '}', "{$context} class {$tokens[ $name_index ][1]} body" );
		$classes[]   = array(
			'name'  => $tokens[ $name_index ][1],
			'start' => $open_brace,
			'end'   => $close_brace,
		);
	}

	for ( $index = 0; $index < $token_count; $index++ ) {
		if ( ! phase0_contract_inventory_token_has_type( $tokens[ $index ], T_FUNCTION ) ) {
			continue;
		}

		$name_index = phase0_contract_inventory_runtime_hook_next_token( $tokens, $index );
		if ( null !== $name_index && '&' === phase0_contract_inventory_token_text( $tokens[ $name_index ] ) ) {
			$name_index = phase0_contract_inventory_runtime_hook_next_token( $tokens, $name_index );
		}
		$name               = null;
		$anonymous_function = null !== $name_index && '(' === phase0_contract_inventory_token_text( $tokens[ $name_index ] );
		if ( ! $anonymous_function && null !== $name_index && phase0_contract_inventory_token_has_type( $tokens[ $name_index ], T_STRING ) ) {
			$name = $tokens[ $name_index ][1];
		}

		$parameter_start = $anonymous_function ? $name_index : ( null === $name_index ? null : phase0_contract_inventory_runtime_hook_next_token( $tokens, $name_index ) );
		phase0_contract_inventory_assert( null !== $parameter_start && '(' === phase0_contract_inventory_token_text( $tokens[ $parameter_start ] ), "{$context} functions must declare a parameter list." );
		$parameter_end = phase0_contract_inventory_matching_token_index( $tokens, $parameter_start, '(', ')', "{$context} function parameter list" );
		$open_brace    = phase0_contract_inventory_runtime_hook_next_token( $tokens, $parameter_end );
		while ( null !== $open_brace && ! in_array( phase0_contract_inventory_token_text( $tokens[ $open_brace ] ), array( '{', ';' ), true ) ) {
			$open_brace = phase0_contract_inventory_runtime_hook_next_token( $tokens, $open_brace );
		}
		if ( null !== $open_brace && ';' === phase0_contract_inventory_token_text( $tokens[ $open_brace ] ) ) {
			continue;
		}
		phase0_contract_inventory_assert( null !== $open_brace, "{$context} functions must use braced bodies." );
		$close_brace = phase0_contract_inventory_matching_token_index( $tokens, $open_brace, '{', '}', "{$context} function body" );

		$class_name = null;
		foreach ( $classes as $class ) {
			if ( $class['start'] < $open_brace && $class['end'] > $close_brace ) {
				$class_name = $class['name'];
				break;
			}
		}

		$methods[] = array(
			'name'  => $name,
			'class' => $class_name,
			'start' => $open_brace,
			'end'   => $close_brace,
			'line'  => is_array( $tokens[ $index ] ) ? $tokens[ $index ][2] : null,
		);
	}

	return array( $classes, $methods );
}

function phase0_contract_inventory_runtime_hook_scope_for_call( array $methods, array $classes, $call_index ) {
	$method_scope = null;
	foreach ( $methods as $method ) {
		if ( $method['start'] < $call_index && $method['end'] > $call_index ) {
			if ( null === $method_scope || $method['start'] > $method_scope['start'] ) {
				$method_scope = $method;
			}
		}
	}

	$class_name = null;
	foreach ( $classes as $class ) {
		if ( $class['start'] < $call_index && $class['end'] > $call_index ) {
			if ( null === $class_name || $class['start'] > $class_name['start'] ) {
				$class_name = $class;
			}
		}
	}

	return array( $class_name, $method_scope );
}

function phase0_contract_inventory_runtime_hook_control_ranges( array $tokens, $context ) {
	$ranges         = array();
	$control_tokens = array( T_IF, T_ELSEIF, T_ELSE, T_CATCH );

	foreach ( $tokens as $index => $token ) {
		if ( ! is_array( $token ) || ! in_array( $token[0], $control_tokens, true ) ) {
			continue;
		}

		$cursor = phase0_contract_inventory_runtime_hook_next_token( $tokens, $index );
		if ( T_ELSE === $token[0] ) {
			if ( null !== $cursor && T_IF === ( is_array( $tokens[ $cursor ] ) ? $tokens[ $cursor ][0] : null ) ) {
				continue;
			}
		} else {
			phase0_contract_inventory_assert( null !== $cursor && '(' === phase0_contract_inventory_token_text( $tokens[ $cursor ] ), "{$context} control expression must use parentheses." );
			$cursor = phase0_contract_inventory_matching_token_index( $tokens, $cursor, '(', ')', "{$context} control expression" );
			$cursor = phase0_contract_inventory_runtime_hook_next_token( $tokens, $cursor );
		}

		if ( null === $cursor || '{' !== phase0_contract_inventory_token_text( $tokens[ $cursor ] ) ) {
			continue;
		}

		$ranges[] = array(
			'start' => $cursor,
			'end'   => phase0_contract_inventory_matching_token_index( $tokens, $cursor, '{', '}', "{$context} control body" ),
		);
	}

	return $ranges;
}

function phase0_contract_inventory_runtime_hook_guard( array $tokens, array $methods, array $control_ranges, $call_index ) {
	foreach ( $control_ranges as $range ) {
		if ( $range['start'] < $call_index && $range['end'] > $call_index ) {
			return 'conditional';
		}
	}

	foreach ( $methods as $method ) {
		if ( ! ( $method['start'] < $call_index && $method['end'] > $call_index ) ) {
			continue;
		}

		for ( $index = $method['start'] + 1; $index < $call_index; $index++ ) {
			if ( ! phase0_contract_inventory_token_has_type( $tokens[ $index ], T_IF ) ) {
				continue;
			}
			$cursor = phase0_contract_inventory_runtime_hook_next_token( $tokens, $index );
			if ( null === $cursor || '(' !== phase0_contract_inventory_token_text( $tokens[ $cursor ] ) ) {
				continue;
			}
			$condition_end   = phase0_contract_inventory_matching_token_index( $tokens, $cursor, '(', ')', 'Runtime hook guard condition' );
			$after_condition = phase0_contract_inventory_runtime_hook_next_token( $tokens, $condition_end );
			if ( null !== $after_condition && '{' === phase0_contract_inventory_token_text( $tokens[ $after_condition ] ) ) {
				$after_condition = phase0_contract_inventory_runtime_hook_next_token( $tokens, $after_condition );
			}
			if ( null !== $after_condition && T_RETURN === ( is_array( $tokens[ $after_condition ] ) ? $tokens[ $after_condition ][0] : null ) ) {
				return 'conditional';
			}
		}
	}

	return 'unconditional';
}

function phase0_contract_inventory_runtime_hook_callback( array $tokens, $class_name, $context ) {
	if ( 1 === count( $tokens ) && phase0_contract_inventory_token_has_type( $tokens[0], T_CONSTANT_ENCAPSED_STRING ) ) {
		return phase0_contract_inventory_runtime_hook_literal( $tokens, "{$context} callback" );
	}

	$expression = phase0_contract_inventory_runtime_hook_token_expression( $tokens );
	if ( 2 <= count( $tokens ) && ( 'array' === strtolower( phase0_contract_inventory_token_text( $tokens[0] ) ) || '[' === phase0_contract_inventory_token_text( $tokens[0] ) ) ) {
		$entries = phase0_contract_inventory_parse_array_entries( $tokens, "{$context} callback" );
		phase0_contract_inventory_assert( 2 === count( $entries ), "{$context} callback must contain two parts." );
		$target = phase0_contract_inventory_runtime_hook_token_expression( $entries[0] );
		$method = phase0_contract_inventory_runtime_hook_literal( $entries[1], "{$context} callback method" );
		if ( '$this' === $target ) {
			phase0_contract_inventory_assert( is_string( $class_name ) && '' !== $class_name, "{$context} callback must resolve its class owner." );
			return $class_name . '::' . $method;
		}
		if ( '__CLASS__' === $target || 'self::class' === $target ) {
			phase0_contract_inventory_assert( is_string( $class_name ) && '' !== $class_name, "{$context} callback must resolve __CLASS__." );
			return $class_name . '::' . $method;
		}
	}

	if ( false !== strpos( strtolower( $expression ), 'function' ) ) {
		return 'closure';
	}

	return 'dynamic:' . $expression;
}

function phase0_contract_inventory_runtime_hook_records_for_source( $path, $source, &$dynamic_expressions ) {
	$tokens                    = phase0_contract_inventory_code_tokens( $source );
	list( $classes, $methods ) = phase0_contract_inventory_runtime_hook_class_and_method_scopes( $tokens, $path );
	$control_ranges            = phase0_contract_inventory_runtime_hook_control_ranges( $tokens, $path );
	$records                   = array();
	$apis                      = phase0_contract_inventory_runtime_hook_apis();

	foreach ( $tokens as $index => $token ) {
		if ( ! phase0_contract_inventory_token_has_type( $token, T_STRING ) || ! in_array( $token[1], $apis, true ) ) {
			continue;
		}
		$open_parenthesis = phase0_contract_inventory_runtime_hook_next_token( $tokens, $index );
		if ( null === $open_parenthesis || '(' !== phase0_contract_inventory_token_text( $tokens[ $open_parenthesis ] ) ) {
			continue;
		}
		list( $arguments, $close_parenthesis ) = phase0_contract_inventory_call_arguments( $tokens, $open_parenthesis, "{$path} {$token[1]}" );
		$type                                  = 'add_action' === $token[1] ? 'action' : ( 'add_filter' === $token[1] ? 'filter' : ( 'register_activation_hook' === $token[1] ? 'activation' : 'deactivation' ) );
		phase0_contract_inventory_assert( ( 'action' === $type || 'filter' === $type ) ? 2 <= count( $arguments ) && 4 >= count( $arguments ) : 2 === count( $arguments ), "{$path} {$token[1]} must use its supported argument count." );
		list( $class_scope, $method_scope ) = phase0_contract_inventory_runtime_hook_scope_for_call( $methods, $classes, $index );
		$class_name                         = null === $class_scope ? null : $class_scope['name'];
		$method_name                        = null === $method_scope ? null : $method_scope['name'];
		$target_expression                  = 'activation' === $type || 'deactivation' === $type ? phase0_contract_inventory_runtime_hook_token_expression( $arguments[0] ) : null;
		$hook_is_literal                    = 'activation' !== $type && 'deactivation' !== $type && 1 === count( $arguments[0] ) && phase0_contract_inventory_token_has_type( $arguments[0][0], T_CONSTANT_ENCAPSED_STRING );
		$hook_expression                    = 'activation' === $type || 'deactivation' === $type ? null : ( $hook_is_literal ? phase0_contract_inventory_runtime_hook_literal( $arguments[0], "{$path} {$token[1]} hook" ) : phase0_contract_inventory_runtime_hook_token_expression( $arguments[0] ) );
		$callback_arguments_index           = 'activation' === $type || 'deactivation' === $type ? 1 : 1;
		$callback                           = phase0_contract_inventory_runtime_hook_callback( $arguments[ $callback_arguments_index ], $class_name, "{$path} {$token[1]}" );
		$anchor                             = null !== $method_name && null !== $class_name ? $class_name . '::' . $method_name : $token[1] . '::' . ( null === $hook_expression ? phase0_contract_inventory_runtime_hook_token_expression( $arguments[0] ) : $hook_expression );
		$source_descriptor                  = array(
			'path'   => $path,
			'anchor' => $anchor,
		);
		$records[]                          = array(
			'type'               => $type,
			'hook'               => $hook_expression,
			'target'             => $target_expression,
			'callback'           => $callback,
			'priority'           => 'activation' === $type || 'deactivation' === $type ? null : phase0_contract_inventory_runtime_hook_integer( $arguments[2] ?? array(), 10, "{$path} {$token[1]} priority" ),
			'accepted_args'      => 'activation' === $type || 'deactivation' === $type ? null : phase0_contract_inventory_runtime_hook_integer( $arguments[3] ?? array(), 1, "{$path} {$token[1]} accepted args" ),
			'registration_guard' => phase0_contract_inventory_runtime_hook_guard( $tokens, $methods, $control_ranges, $index ),
			'source'             => $source_descriptor,
		);
		if ( ( 'action' === $type || 'filter' === $type ) && ! $hook_is_literal ) {
			$dynamic_expressions[] = array(
				'registration_api' => $token[1],
				'expression'       => $hook_expression,
				'source'           => $source_descriptor,
			);
		}
		$index = $close_parenthesis;
	}

	return $records;
}

function phase0_contract_inventory_runtime_hook_records_from_source( &$dynamic_expressions ) {
	$records             = array();
	$dynamic_expressions = array();
	foreach ( phase0_contract_inventory_runtime_hook_source_files() as $path ) {
		$records = array_merge( $records, phase0_contract_inventory_runtime_hook_records_for_source( $path, phase0_contract_inventory_source( $path ), $dynamic_expressions ) );
	}

	return $records;
}

function phase0_contract_inventory_runtime_hook_descriptor( array $record ) {
	return implode(
		"\x1f",
		array(
			(string) $record['type'],
			null === $record['hook'] ? '' : (string) $record['hook'],
			(string) $record['target'],
			(string) $record['callback'],
			null === $record['priority'] ? '' : (string) $record['priority'],
			null === $record['accepted_args'] ? '' : (string) $record['accepted_args'],
			(string) $record['registration_guard'],
			$record['source']['path'],
			$record['source']['anchor'],
		)
	);
}

function phase0_contract_inventory_runtime_hook_descriptors( array $records, $context ) {
	$descriptors = array();
	foreach ( $records as $record ) {
		phase0_contract_inventory_assert( is_array( $record ) && array( 'type', 'hook', 'target', 'callback', 'priority', 'accepted_args', 'registration_guard', 'source' ) === array_keys( $record ), "{$context} records must expose the exact runtime registration fields." );
		phase0_contract_inventory_assert( in_array( $record['type'], array( 'action', 'filter', 'activation', 'deactivation' ), true ), "{$context} records must use a known registration type." );
		phase0_contract_inventory_assert( null === $record['hook'] || is_string( $record['hook'] ) && '' !== $record['hook'], "{$context} hooks must be a static expression or null for lifecycle registrations." );
		phase0_contract_inventory_assert( null === $record['target'] || is_string( $record['target'] ) && '' !== $record['target'], "{$context} lifecycle targets must be static expressions or null." );
		phase0_contract_inventory_assert( is_string( $record['callback'] ) && '' !== $record['callback'], "{$context} callbacks must be explicit descriptors." );
		phase0_contract_inventory_assert( null === $record['priority'] || is_int( $record['priority'] ), "{$context} priorities must be integers or null for lifecycle registrations." );
		phase0_contract_inventory_assert( null === $record['accepted_args'] || is_int( $record['accepted_args'] ), "{$context} accepted args must be integers or null for lifecycle registrations." );
		phase0_contract_inventory_assert( in_array( $record['registration_guard'], array( 'unconditional', 'conditional' ), true ), "{$context} records must classify registration guards." );
		phase0_contract_inventory_assert( is_array( $record['source'] ) && array( 'path', 'anchor' ) === array_keys( $record['source'] ), "{$context} records must include path and anchor metadata." );
		$descriptors[] = phase0_contract_inventory_runtime_hook_descriptor( $record );
	}

	$normalized = phase0_contract_inventory_sorted_unique( $descriptors );
	phase0_contract_inventory_assert( count( $records ) === count( $normalized ), "{$context} records must be unique." );

	return $normalized;
}

function phase0_contract_inventory_method_body_text( $source, $method_name, $context ) {
	$tokens = phase0_contract_inventory_method_body_tokens( $source, $method_name, $context );
	$text   = '';

	foreach ( $tokens as $token ) {
		$text .= phase0_contract_inventory_token_text( $token );
	}

	return preg_replace( '/\s+/', '', $text );
}

function phase0_contract_inventory_method_body_source( $source, $method_name, $context ) {
	$tokens = phase0_contract_inventory_method_body_tokens( $source, $method_name, $context );
	$text   = '';

	foreach ( $tokens as $token ) {
		$text .= phase0_contract_inventory_token_text( $token );
	}

	return $text;
}

function phase0_contract_inventory_seed_slug_from_name( $name ) {
	$slug = strtolower( $name );
	$slug = preg_replace( '/[^a-z0-9]+/', '-', $slug );

	return trim( $slug, '-' );
}

function phase0_contract_inventory_source_block( $source, $start_marker, $end_marker, $context ) {
	$start = strpos( $source, $start_marker );
	phase0_contract_inventory_assert( false !== $start, "{$context} must retain its start marker." );
	$end = strpos( $source, $end_marker, $start );
	phase0_contract_inventory_assert( false !== $end && $end > $start, "{$context} must retain its end marker." );

	return substr( $source, $start, $end - $start );
}

function phase0_contract_inventory_named_method_stats( array $method_names ) {
	$definitions = array_fill_keys( $method_names, 0 );
	$invocations = array_fill_keys( $method_names, 0 );

	foreach ( phase0_contract_inventory_runtime_hook_source_files() as $path ) {
		$tokens = phase0_contract_inventory_code_tokens( phase0_contract_inventory_source( $path ) );
		foreach ( $tokens as $index => $token ) {
			if ( ! phase0_contract_inventory_token_has_type( $token, T_STRING ) || ! in_array( $token[1], $method_names, true ) ) {
				continue;
			}

			$next = $index + 1;
			if ( ! isset( $tokens[ $next ] ) || ! phase0_contract_inventory_token_is( $tokens[ $next ], '(' ) ) {
				continue;
			}

			$previous = $index - 1;
			if ( isset( $tokens[ $previous ] ) && phase0_contract_inventory_token_has_type( $tokens[ $previous ], T_FUNCTION ) ) {
				++$definitions[ $token[1] ];
			} else {
				++$invocations[ $token[1] ];
			}
		}
	}

	return array( $definitions, $invocations );
}

function phase0_contract_inventory_assert_order( $source, array $needles, $context ) {
	$previous = -1;
	foreach ( $needles as $needle ) {
		$position = strpos( $source, $needle, $previous + 1 );
		phase0_contract_inventory_assert( false !== $position, "{$context} must retain {$needle}." );
		phase0_contract_inventory_assert( $position > $previous, "{$context} must retain {$needle} in exact source order." );
		$previous = $position;
	}
}

function phase0_contract_inventory_compact_source( $source ) {
	return preg_replace( '/\s+/', '', $source );
}

function phase0_contract_inventory_cli_method_body( $source, $method_name ) {
	return phase0_contract_inventory_compact_source( phase0_contract_inventory_method_body_source( $source, $method_name, "WP-CLI {$method_name}" ) );
}

function phase0_contract_inventory_literal_create_table_count( $source, $context ) {
	preg_match_all( '/\$sql_[a-z0-9_]+\s*=\s*"CREATE TABLE\s+\$[a-z0-9_]+/i', $source, $matches );
	phase0_contract_inventory_assert( ! empty( $matches[0] ), "{$context} must retain literal CREATE TABLE builders." );

	return count( $matches[0] );
}

$runtime_hook_guard_cases = array(
	"if ( ! ready() ) return; add_action( 'fixture', 'fixture' );" => 'conditional',
	"if ( ! ready() ) { return; } add_action( 'fixture', 'fixture' );" => 'conditional',
	"add_action( 'fixture', 'fixture' );" => 'unconditional',
);
foreach ( $runtime_hook_guard_cases as $body => $expected_guard ) {
	$dynamic_expressions = array();
	$records             = phase0_contract_inventory_runtime_hook_records_for_source( 'guard-fixture.php', '<?php ( static function () { ' . $body . ' } )();', $dynamic_expressions );
	phase0_contract_inventory_assert( 1 === count( $records ) && $expected_guard === $records[0]['registration_guard'], 'Runtime-hook guards must preserve equivalent braced and unbraced early returns.' );
}

require_once phase0_contract_inventory_root() . '/free-library/includes/core/class-free-library-policy-contract.php';
require_once phase0_contract_inventory_root() . '/free-library/includes/core/class-free-library-configuration-contract.php';
require_once phase0_contract_inventory_root() . '/free-library/includes/core/class-free-library-source-boundary-contract.php';

$inventory_path = phase0_contract_inventory_root() . '/docs/inventory/runtime-state.v1.json';
$inventory_json = file_get_contents( $inventory_path );
phase0_contract_inventory_assert( false !== $inventory_json, 'The runtime-state inventory must be readable.' );
$inventory = json_decode( $inventory_json, true );
phase0_contract_inventory_assert( JSON_ERROR_NONE === json_last_error() && is_array( $inventory ), 'The runtime-state inventory must be valid JSON.' );
phase0_contract_inventory_assert( 1 === $inventory['schema_version'], 'The runtime-state inventory must expose schema version 1.' );

phase0_contract_inventory_assert_inert_contract_source( 'free-library/includes/core/class-free-library-policy-contract.php' );
phase0_contract_inventory_assert_inert_contract_source( 'free-library/includes/core/class-free-library-configuration-contract.php' );
phase0_contract_inventory_assert_inert_contract_source( 'free-library/includes/core/class-free-library-source-boundary-contract.php' );
phase0_contract_inventory_assert_inert_contract_source( 'free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php' );
phase0_contract_inventory_assert_inert_contract_source( 'free-library/includes/core/class-free-library-source-import-direct-probe-authority-contract.php' );

$inert_fixture            = <<<'PHP'
<?php
/** get_option( 'free_library_fixture' ) and $wpdb are explanatory prose. */
global $wpdb;
$wpdb->get_var( 'SELECT 1' );
get_option( 'free_library_fixture' );
PHP;
$inert_fixture_violations = phase0_contract_inventory_inert_contract_violations( $inert_fixture );
foreach ( array( 'global', '$wpdb', 'get_option' ) as $expected_violation ) {
	phase0_contract_inventory_assert( in_array( $expected_violation, $inert_fixture_violations, true ), "The inertness guard must reject {$expected_violation} code." );
}
$docblock_only_fixture = <<<'PHP'
<?php
/** global $wpdb; get_option( 'free_library_fixture' ); */
PHP;
phase0_contract_inventory_assert( array() === phase0_contract_inventory_inert_contract_violations( $docblock_only_fixture ), 'The inertness guard must ignore docblock prose.' );

$spaced_option_source = <<<'PHP'
<?php
return array(
	'initializing_option'           => 'free_library_subtitle_archive_folder_initializing',
);
PHP;
$option_evidence      = "'initializing_option' => 'free_library_subtitle_archive_folder_initializing'";
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $spaced_option_source ), phase0_contract_inventory_evidence_source( $option_evidence ) ), 'Option evidence must tolerate lexical alignment.' );
phase0_contract_inventory_assert( false === strpos( phase0_contract_inventory_evidence_source( $spaced_option_source ), phase0_contract_inventory_evidence_source( "'initializing_option' => 'free_library_other_option'" ) ), 'A different option literal must not satisfy ownership evidence.' );
phase0_contract_inventory_assert( false === strpos( phase0_contract_inventory_evidence_source( "<?php /* 'initializing_option' => 'free_library_subtitle_archive_folder_initializing' */" ), phase0_contract_inventory_evidence_source( $option_evidence ) ), 'Comment-only text must not satisfy option evidence.' );
phase0_contract_inventory_assert( false === strpos( phase0_contract_inventory_evidence_source( "<?php return 'two  spaces';" ), phase0_contract_inventory_evidence_source( "return 'two spaces';" ) ), 'Lexical normalization must preserve bytes inside quoted literals.' );

$dynamic_option_names = phase0_contract_inventory_dynamic_option_names( $inventory );
phase0_contract_inventory_assert(
	array(
		'free_library_cover_derivative_queue',
		'free_library_external_media_cleanup_queue',
		'free_library_google_drive_refresh_token_expires_at',
		'free_library_google_drive_token_client_id',
		'free_library_google_oauth_client_secret',
		'free_library_google_oauth_migration_lock',
		'free_library_google_refresh_lock_drive',
		'free_library_google_refresh_lock_youtube',
		'free_library_installation_context',
		'free_library_installation_lifecycle',
		'free_library_periodical_cover_collage_queue',
		'free_library_public_presentation',
		'free_library_quick_filters',
		'free_library_quick_filters_enabled',
		'free_library_recommendation_settings',
		'free_library_resource_archive_folder_id',
		'free_library_resource_archive_folder_initializing',
		'free_library_setup_adoption_journal',
		'free_library_subtitle_archive_folder_id',
		'free_library_subtitle_archive_folder_initializing',
		'free_library_youtube_refresh_token_expires_at',
		'free_library_youtube_token_client_id',
	) === $dynamic_option_names,
	'Dynamic option exclusions must expand to the reviewed exact option set.'
);

$policy = Free_Library_Policy_Contract::get_schema();
phase0_contract_inventory_assert( 1 === $policy['schema_version'], 'The policy contract must expose schema version 1.' );
phase0_contract_inventory_assert( true === $policy['metadata_only'], 'The policy contract must remain metadata-only.' );
phase0_contract_inventory_assert(
	array( 'discover', 'metadata.view', 'content.read', 'content.download', 'annotate', 'edit', 'delete', 'audience.manage', 'share', 'publish', 'index', 'catalogue.import.apply', 'admin' ) === $policy['operations'],
	'The policy operation vocabulary must remain stable.'
);
phase0_contract_inventory_assert(
	array( 'anonymous', 'wp_user', 'service' ) === $policy['principal_kinds'],
	'The policy principal vocabulary must remain stable.'
);
phase0_contract_inventory_assert(
	array( 'installation', 'item', 'collection', 'creator', 'localization', 'media', 'annotation', 'item_version', 'lms_projection' ) === $policy['subject_kinds'],
	'The policy subject vocabulary must remain stable.'
);
phase0_contract_inventory_assert(
	array( 'none', 'share_token', 'media_capability', 'application_password' ) === $policy['credential_kinds'],
	'The policy credential vocabulary must remain stable.'
);
phase0_contract_inventory_assert(
	array( 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $policy['result_fields'] ),
	'The future policy result must retain its complete stable envelope.'
);
phase0_contract_inventory_assert(
	array( 'raw_tokens', 'identity_names', 'annotation_notes', 'selected_text', 'credentials', 'provider_paths' ) === $policy['diagnostic_redaction']['forbidden_fields'],
	'Policy diagnostics must explicitly forbid raw credentials, identities, research text, and provider paths.'
);
phase0_contract_inventory_assert(
	false === strpos( phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-policy-contract.php' ), 'function evaluate' ),
	'The policy contract must not introduce an evaluator.'
);

$configuration_enums = Free_Library_Configuration_Contract::get_classification_enums();
$configuration       = Free_Library_Configuration_Contract::get_option_descriptors();
phase0_contract_inventory_assert( 1 === Free_Library_Configuration_Contract::SCHEMA_VERSION, 'The configuration contract must expose schema version 1.' );
phase0_contract_inventory_assert( ! array_key_exists( 'free_library_items_per_page', $configuration ), 'The retired Items per page option must not remain in the configuration contract.' );
phase0_contract_inventory_assert( $configuration === array_filter( $configuration ), 'Configuration descriptors must not contain empty entries.' );

foreach ( $configuration as $option_name => $descriptor ) {
	phase0_contract_inventory_assert( 0 === strpos( $option_name, 'free_library_' ), "Configuration key must remain in the Free Library option namespace: {$option_name}" );
	foreach ( array( 'domain', 'type', 'legacy_default', 'allowed_values', 'reader_authority', 'writer_authority', 'sensitivity', 'public_exposure', 'migration_posture', 'authority', 'absence_behavior' ) as $field ) {
		phase0_contract_inventory_assert( array_key_exists( $field, $descriptor ), "Configuration descriptor {$option_name} must classify {$field}." );
	}
	phase0_contract_inventory_assert( in_array( $descriptor['domain'], $configuration_enums['domains'], true ), "Configuration descriptor {$option_name} must use a valid domain." );
	phase0_contract_inventory_assert( in_array( $descriptor['type'], $configuration_enums['types'], true ), "Configuration descriptor {$option_name} must use a valid type." );
	phase0_contract_inventory_assert( in_array( $descriptor['sensitivity'], $configuration_enums['sensitivities'], true ), "Configuration descriptor {$option_name} must use a valid sensitivity." );
	phase0_contract_inventory_assert( in_array( $descriptor['public_exposure'], $configuration_enums['public_exposures'], true ), "Configuration descriptor {$option_name} must use a valid public-exposure class." );
	phase0_contract_inventory_assert( in_array( $descriptor['migration_posture'], $configuration_enums['migration_postures'], true ), "Configuration descriptor {$option_name} must use a valid migration posture." );
	phase0_contract_inventory_assert( in_array( $descriptor['authority'], $configuration_enums['authorities'], true ), "Configuration descriptor {$option_name} must use a valid authority." );
	phase0_contract_inventory_assert( is_string( $descriptor['reader_authority'] ) && '' !== $descriptor['reader_authority'], "Configuration descriptor {$option_name} must identify a current reader authority." );
	phase0_contract_inventory_assert( is_string( $descriptor['writer_authority'] ) && '' !== $descriptor['writer_authority'], "Configuration descriptor {$option_name} must identify a current writer authority." );
	phase0_contract_inventory_assert( null === $descriptor['allowed_values'] || $descriptor['allowed_values'] === array_values( array_unique( $descriptor['allowed_values'], SORT_REGULAR ) ), "Configuration descriptor {$option_name} must not repeat closed allowed values." );
	phase0_contract_inventory_assert( null === $descriptor['absence_behavior'] || ( is_string( $descriptor['absence_behavior'] ) && '' !== $descriptor['absence_behavior'] ), "Configuration descriptor {$option_name} must classify reader variance only with a non-empty note." );

	if ( 'server_only_secret' === $descriptor['sensitivity'] ) {
		phase0_contract_inventory_assert( 'none' === $descriptor['public_exposure'], "Secret option {$option_name} must remain server-only." );
		phase0_contract_inventory_assert( 'redacted' === $descriptor['legacy_default'], "Secret option {$option_name} must not expose a default value." );
	}
}

$drive_folder_descriptor = $configuration['free_library_google_drive_folder_id'];
phase0_contract_inventory_assert( 'string' === $drive_folder_descriptor['type'] && '' === $drive_folder_descriptor['legacy_default'], 'The Drive folder option must use its effective empty-string runtime default.' );
phase0_contract_inventory_assert( 'protected_settings_reader_defaults_to_empty_string; bare_provider_reads_may_receive_false_when_absent' === $drive_folder_descriptor['absence_behavior'] && 'protected_admin' === $drive_folder_descriptor['public_exposure'], 'The Drive folder descriptor must retain protected settings exposure and bare-reader false variance.' );
$drive_runtime_source  = phase0_contract_inventory_source( 'free-library/includes/class-free-library-frontend-assets.php' );
$drive_settings_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-settings-service.php' );
$drive_provider_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-google-drive-api.php' );
phase0_contract_inventory_assert( false === strpos( $drive_runtime_source, "'gdrive_folder_id'" ) && false === strpos( $drive_runtime_source, "'free_library_google_drive_folder_id'" ), 'The retired Drive folder field and option must remain absent from public bootstrap.' );
phase0_contract_inventory_assert( 1 === preg_match( "/get_option\\(\\s*'free_library_google_drive_folder_id'\\s*,\\s*''\\s*\\)/", $drive_settings_source ), 'Protected settings must retain the empty-string folder default.' );
phase0_contract_inventory_assert( 1 === preg_match( "/get_option\\(\\s*'free_library_google_drive_folder_id'\\s*\\)/", $drive_provider_source ), 'The Drive provider must retain its bare legacy option reader.' );

$lifecycle_descriptor = $configuration['free_library_installation_lifecycle'];
phase0_contract_inventory_assert( 'activation_lifecycle' === $lifecycle_descriptor['reader_authority'] && 'activation_lifecycle' === $lifecycle_descriptor['writer_authority'], 'The private lifecycle marker must retain one activation-only read/write authority.' );
phase0_contract_inventory_assert( 'activation_lifecycle_owned' === $lifecycle_descriptor['migration_posture'] && 'none' === $lifecycle_descriptor['public_exposure'], 'The lifecycle marker must not be classified as legacy-owned or publicly exposed.' );

$literal_option_names       = phase0_contract_inventory_literal_option_names();
$configuration_option_names = array_keys( $configuration );
sort( $configuration_option_names );
$observed_option_names = phase0_contract_inventory_sorted_unique( array_merge( $literal_option_names, $dynamic_option_names ) );
phase0_contract_inventory_assert(
	$observed_option_names === $configuration_option_names,
	'Configuration descriptors must equal literal option usage plus explicitly declared dynamic names. Undeclared: '
		. implode( ', ', array_diff( $observed_option_names, $configuration_option_names ) )
		. '; unused: ' . implode( ', ', array_diff( $configuration_option_names, $observed_option_names ) )
);

$inventory_option_names = array_keys( $inventory['options'] );
sort( $inventory_option_names );
phase0_contract_inventory_assert(
	$configuration_option_names === $inventory_option_names,
	'Configuration-contract and runtime-inventory option keys must remain synchronized.'
);

foreach ( $inventory['options'] as $option_name => $entry ) {
	foreach ( array( 'domain', 'type', 'sensitivity', 'public_exposure', 'source' ) as $field ) {
		phase0_contract_inventory_assert( array_key_exists( $field, $entry ), "Inventory option {$option_name} must classify {$field}." );
	}
	phase0_contract_inventory_assert( in_array( $entry['domain'], $configuration_enums['domains'], true ), "Inventory option {$option_name} must use a valid domain." );
	phase0_contract_inventory_assert( in_array( $entry['type'], $configuration_enums['types'], true ), "Inventory option {$option_name} must use a valid type." );
	phase0_contract_inventory_assert( in_array( $entry['sensitivity'], $configuration_enums['sensitivities'], true ), "Inventory option {$option_name} must use a valid sensitivity." );
	phase0_contract_inventory_assert( in_array( $entry['public_exposure'], $configuration_enums['public_exposures'], true ), "Inventory option {$option_name} must use a valid public-exposure class." );
	if ( 'server_only_secret' === $entry['sensitivity'] ) {
		phase0_contract_inventory_assert( 'none' === $entry['public_exposure'], "Inventory secret {$option_name} must remain server-only." );
		phase0_contract_inventory_assert( ! array_key_exists( 'legacy_default', $entry ) || 'redacted' === $entry['legacy_default'], "Inventory secret {$option_name} must not include a value." );
	}
}

phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/free-library-public-cache.php',
		'anchor' => 'free_library_get_public_cache_version',
	) === $inventory['options']['free_library_public_cache_version']['source'],
	'The public-cache generation must retain its exact passive helper owner.'
);
$cache_completion = $inventory['options']['free_library_public_cache_version']['checked_completion'];
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-public-cache-completion.php',
		'anchor' => 'Free_Library_Public_Cache_Completion::complete',
	) === $cache_completion['source']
	&& 'entry_captured_owner_checked_before_and_after_idle_probes_reads_and_fixed_effects' === $cache_completion['driver']
	&& 'original_driver_entry_error_suppression_only_even_after_global_replacement' === $cache_completion['restoration']
	&& 'false_completion_no_later_proof_or_effect_no_replacement_probe_or_transaction_control' === $cache_completion['drift']
	&& array( 'fixed_cache_protocol_only', 'in_flight_callbacks_are_not_preempted', 'object_identity_not_physical_session_continuity' ) === $cache_completion['limits'],
	'Checked cache completion must retain its original database owner without extending its fixed protocol or session guarantees.'
);

$inventory_drive_folder = $inventory['options']['free_library_google_drive_folder_id'];
phase0_contract_inventory_assert( '' === $inventory_drive_folder['legacy_default'], 'The Drive folder inventory must record its effective empty-string runtime default.' );
phase0_contract_inventory_assert( 'protected_settings_reader_defaults_to_empty_string; bare_provider_reads_may_receive_false_when_absent' === $inventory_drive_folder['absence_behavior'] && 'protected_admin' === $inventory_drive_folder['public_exposure'], 'The Drive folder inventory must retain protected settings exposure and bare-reader false variance.' );
foreach ( array( 'free_library_localization_enabled', 'free_library_variant_player_enabled' ) as $absent_false_option ) {
	$entry = $inventory['options'][ $absent_false_option ];
	phase0_contract_inventory_assert( false === $entry['legacy_default'], "{$absent_false_option} inventory must retain its exact false runtime default." );
	phase0_contract_inventory_assert( 'absent; exact runtime fallback is false' === $entry['marked_fresh_persistence'], "{$absent_false_option} inventory must record marked-fresh absence rather than a materialized choice." );
}

$table_map_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-database.php' );
$table_map        = phase0_contract_inventory_method_body_source( $table_map_source, 'get_table_name', 'Canonical database table-name map' );
preg_match_all( '/\'([a-z_]+)\'\s*=>\s*\$wpdb->prefix\s*\.\s*\'([a-z_]+)\'/', $table_map, $table_matches, PREG_SET_ORDER );
$declared_tables = array();
foreach ( $table_matches as $match ) {
	$declared_tables[ $match[1] ] = $match[2];
}
ksort( $declared_tables );
$inventory_tables        = array();
$language_registry_table = null;
$localization_table      = null;
foreach ( $inventory['tables'] as $table ) {
	$inventory_tables[ $table['key'] ] = $table['suffix'];
	if ( 'content_languages' === $table['key'] ) {
		$language_registry_table = $table;
	}
	if ( 'item_localizations' === $table['key'] ) {
		$localization_table = $table;
	}
}
ksort( $inventory_tables );
phase0_contract_inventory_assert( $declared_tables === $inventory_tables, 'The runtime inventory must cover the complete declared database table-name map.' );
phase0_contract_inventory_assert( is_array( $language_registry_table ), 'The shared language-registry table must retain explicit ownership.' );
$language_registry_read = $language_registry_table['read_contract'];
phase0_contract_inventory_assert( 'free-library/includes/free-library-language-registry.php' === $language_registry_read['source']['path'] && 'free_library_read_content_language_records' === $language_registry_read['source']['anchor'], 'The shared registry read must belong to its analyzed module.' );
phase0_contract_inventory_assert( true === $language_registry_read['ordinary_read_fallback'] && false === $language_registry_read['save_read_fallback'] && true === $language_registry_read['save_requires_observed_code'], 'Ordinary fallback must not become proof of a successful registry save.' );
phase0_contract_inventory_assert( 'Free_Library_Public_Cache_Completion::complete' === $language_registry_read['save_cache_completion'] && false === $language_registry_read['read_writes'], 'Registry save acknowledgement must reuse checked cache completion while reads remain passive.' );
phase0_contract_inventory_assert( is_array( $localization_table ), 'Localization storage must retain explicit write-completion ownership.' );
$localization_completion = $localization_table['write_completion'];
phase0_contract_inventory_assert( 'Free_Library_Localization_Service::complete_localization_save' === $localization_completion['source']['anchor'] && 'free-library/includes/services/class-free-library-localization-service.php' === $localization_completion['source']['path'], 'Localization save completion must remain service-owned.' );
phase0_contract_inventory_assert( array( 'save_localization', 'publish_localization', 'transition', 'unpublish' ) === $localization_completion['operations'] && true === $localization_completion['requires_known_idle_before_write'], 'Every localization writer must require known idle state before mutation.' );
phase0_contract_inventory_assert( 'Free_Library_Public_Cache_Completion::complete' === $localization_completion['cache_completion'] && array( 'positive_id', 'item_id', 'canonical_language_code', 'expected_content_revision' ) === $localization_completion['readback'], 'Localization save acknowledgement must retain checked cache completion and target/revision proof.' );
phase0_contract_inventory_assert( false === $localization_completion['rollback_after_write'], 'Localization completion failure must not claim to undo an earlier write.' );
$item_relations = array_values(
	array_filter(
		$inventory['tables'],
		static function ( $table ) {
			return 'item_relations' === $table['key'];
		}
	)
);
phase0_contract_inventory_assert( 1 === count( $item_relations ), 'The table inventory must contain one item_relations entry.' );
phase0_contract_inventory_assert( 'database_service_created' === $item_relations[0]['status'], 'item_relations must record its canonical-DDL ownership.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-migration.php' ), 'CREATE TABLE $relations' ), 'The retained migration must create item_relations.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_source( 'free-library/includes/class-free-library-database.php' ), 'CREATE TABLE $table_item_relations' ), 'The canonical database service must create item_relations.' );

$inventory_user_meta = array_map(
	static function ( $entry ) {
		return $entry['key'];
	},
	$inventory['user_meta']
);
phase0_contract_inventory_assert( $inventory_user_meta === array_values( array_unique( $inventory_user_meta ) ), 'Free Library user-meta inventory entries must be unique.' );
phase0_contract_inventory_assert( phase0_contract_inventory_user_meta_names() === phase0_contract_inventory_sorted_unique( $inventory_user_meta ), 'The user-meta inventory must cover all literal Free Library user-meta keys.' );
$sharing_meta = array_values(
	array_filter(
		$inventory['user_meta'],
		static function ( $entry ) {
			return '_free_library_profile_sharing_token' === $entry['key'];
		}
	)
);
phase0_contract_inventory_assert( 1 === count( $sharing_meta ) && 'server_only_secret' === $sharing_meta[0]['classification'], 'Profile sharing-token metadata must be classified as secret without a stored value.' );

$inventory_controller_classes = array_map(
	static function ( $entry ) {
		return $entry['class'];
	},
	$inventory['rest']['controllers']
);
phase0_contract_inventory_assert( $inventory_controller_classes === array_values( array_unique( $inventory_controller_classes ) ), 'REST controller inventory entries must be unique.' );
$rest_loader = phase0_contract_inventory_source( 'free-library/includes/class-free-library-rest-api.php' );
preg_match_all( "/'((?:Free_Library_REST_[A-Za-z_]+_Controller))'/", $rest_loader, $rest_matches );
phase0_contract_inventory_assert( phase0_contract_inventory_sorted_unique( $rest_matches[1] ) === phase0_contract_inventory_sorted_unique( $inventory_controller_classes ), 'REST controller inventory must match the loader family.' );
foreach ( $inventory['rest']['controllers'] as $controller ) {
	$source = phase0_contract_inventory_source( $controller['path'] );
	phase0_contract_inventory_assert( false !== strpos( $source, 'class ' . $controller['class'] ), "REST controller source must declare {$controller['class']}." );
}

$authorization_route_ownership = $inventory['rest']['authorization_route_ownership'] ?? null;
$bookmark_owner                = $inventory['rest']['bookmark_mutations'] ?? null;
phase0_contract_inventory_assert(
	is_array( $bookmark_owner )
	&& 'free-library/includes/core/class-free-library-bookmark-service.php' === $bookmark_owner['source']['path']
	&& 'current_wordpress_user' === $bookmark_owner['setter_principal']
	&& 'wordpress_privacy_resolved_user' === $bookmark_owner['eraser_principal']
	&& array( 'rest_set_state', 'privacy_erase' ) === $bookmark_owner['shared_writers']
	&& 'idle_admission_session_token_user_row_lock_checked_owned_completion' === $bookmark_owner['transaction_owner']
	&& 'prepared_private_key_dml_with_session_token_predicate' === $bookmark_owner['write_boundary']
	&& 'unverified_no_replay_write_on_replacement_session' === $bookmark_owner['session_loss']
	&& 'bounded_uncached_metadata_fail_closed' === $bookmark_owner['profile_reads'],
	'Bookmark storage must identify both canonical writers, checked ownership and fail-closed profile reads.'
);
phase0_contract_inventory_assert(
	'3' === $bookmark_owner['mcp_contract_version']
	&& '/users/me/bookmarks/toggle' === $bookmark_owner['retired_route']
	&& 'bookmark_toggle' === $bookmark_owner['retired_mcp_resource']
	&& 'wordpress_user_meta_invalidation_no_plugin_static_snapshot' === $bookmark_owner['cache'],
	'Bookmark retirement must record MCP refresh and WordPress cache ownership.'
);
$collection_membership = $inventory['rest']['collection_membership'] ?? null;
phase0_contract_inventory_assert(
	is_array( $collection_membership )
	&& 'Free_Library_Collection_Membership_Service' === $collection_membership['source']['anchor']
	&& 'explicit_current_wordpress_user_under_locked_collection_management_policy' === $collection_membership['principal']
	&& 'native_positive_id_add_remove_lists_combined_200_before_dedup_no_overlap' === $collection_membership['intent']
	&& 'sorted_requested_items_then_collection_then_requested_pairs' === $collection_membership['locks']
	&& 'prepared_pair_and_date_dml_with_session_token_predicate' === $collection_membership['write_boundary']
	&& 'policy_filtered_direct_members_with_exact_item_scope_marker' === $collection_membership['read_projection']
	&& 'collection_create_and_update_item_ids_any_present_value_410' === $collection_membership['retired_input']
	&& '3' === $collection_membership['mcp_contract_version']
	&& 200 === $collection_membership['other_writers']['group_delete']['cohort_bound']
	&& 'retain_cohort_and_refuse' === $collection_membership['other_writers']['group_delete']['outside_children']
	&& ! in_array( 'group_root_enrollment_is_not_fenced_with_group_deletion', $collection_membership['limits'], true ),
	'Collection membership must retain direct intent, current collection authority, bounded writer coordination and explicit remaining hierarchy limits.'
);
$collection_creation = $inventory['rest']['collection_creation'] ?? null;
phase0_contract_inventory_assert(
	is_array( $collection_creation )
	&& 'Free_Library_Collection_Record_Service' === $collection_creation['source']['anchor']
	&& 'first_transactional_table_read_exact_parent_for_update_retained_through_commit' === $collection_creation['parent']
	&& 'submitted_group_and_term_remain_independent_of_parent' === $collection_creation['identity']
	&& 'normal_base_then_numbered_suffixes_at_most_200_probes_one_insert_attempt' === $collection_creation['slug']
	&& 'prepared_insert_select_with_connection_and_fresh_session_token_predicate' === $collection_creation['write_boundary']
	&& 'same_object_session_checked_owned_commit_identity_only_unverified_on_loss' === $collection_creation['completion']
	&& ! in_array( 'group_root_enrollment_is_not_fenced_with_group_deletion', $collection_creation['limits'], true )
	&& in_array( 'no_cross_client_creation_idempotency', $collection_creation['limits'], true )
	&& 'hold_until_explicit_draft_discard_never_infer_absence_from_refresh' === $collection_creation['clients']['uncertainty']
	&& 'context_owned_abortable_native_id_list_at_most_100_rows' === $collection_creation['clients']['management_read'],
	'Collection creation owns its locked parent/session completion and preserves explicit remaining limits.'
);

phase0_contract_inventory_assert(
	array(
		'source'         => array(
			'path'    => 'src/components/form/useCollectionChoices.ts',
			'anchors' => array( 'readCollectionChoices', 'useCollectionChoices' ),
		),
		'consumer'       => 'src/components/form/CollectionSelector.tsx',
		'classification' => array(
			'path'   => 'src/components/wizard/TaxonomyStep.tsx',
			'anchor' => 'TaxonomyStep',
		),
		'read'           => 'captured_principal_nonce_endpoint_editor_key_abort_owner_copied_id_title_visibility_complete_bounded_page_no_rendered_alias',
		'creation'       => 'existing_shared_owner_private_intent_exact_commit_identity_latest_committed_selection_no_nested_receipt_guess',
		'failure'        => 'read_failure_not_empty_nonce_refusal_reload_uncertain_post_holds_until_explicit_new_intent',
		'form'           => 'typed_tags_only_no_whole_draft_setter_locked_ids_preserved_enter_prevents_parent_submit',
	) === ( $collection_creation['clients']['wizard'] ?? null )
	&& in_array( 'wizard_selector_is_one_100_row_page_no_complete_census', $collection_creation['limits'], true ),
	'Wizard collection selection must retain its read owner, shared creation uncertainty and typed local intent without guessing empty success or resubmitting the parent form.'
);

$collection_metadata = $inventory['rest']['collection_metadata'] ?? null;
phase0_contract_inventory_assert(
	is_array( $collection_metadata )
	&& 'Free_Library_Collection_Record_Service::update' === $collection_metadata['source']['anchor']
	&& 'sparse_canonical_fields_omission_preserves_raw_nullable_values_no_author_slug_or_created_date_writes' === $collection_metadata['input']
	&& 'target_then_parent_ancestor_primary_locks_cycle_and_256_node_bounds_no_retry' === $collection_metadata['hierarchy']
	&& 'resolved_public_visibility_clears_token_private_omission_never_generates_one' === $collection_metadata['public_token']
	&& 'prepared_update_with_connection_and_fresh_session_token_predicate_exact_full_postimage' === $collection_metadata['write_boundary']
	&& 'zero_rows_only_with_exact_postimage_same_session_checked_owned_commit' === $collection_metadata['completion']
	&& 'exact_receipt_stops_membership_write_and_retains_review_required_draft' === $collection_metadata['client']['partial_commit']
	&& ! in_array( 'group_root_enrollment_is_not_fenced_with_group_deletion', $collection_metadata['limits'], true ),
	'Collection metadata shares checked record persistence, preserves raw omission and exact partial completion, and retains separate lifecycle limits.'
);

$group_enrollment = $inventory['rest']['collection_group_enrollment'] ?? null;
phase0_contract_inventory_assert(
	is_array( $group_enrollment )
	&& 'Free_Library_Collection_Record_Service' === $group_enrollment['source']['anchor']
	&& 'collection_enrollment_table' === $group_enrollment['provider']['anchor']
	&& 'positive_create_and_explicit_positive_update_including_same_group' === $group_enrollment['scope']
	&& 'zero_or_omitted_group_never_resolves_or_reads_provider_storage' === $group_enrollment['neutral']
	&& 'existing_explicit_principal_collection_group_parent_and_public_policy_no_new_grant' === $group_enrollment['authority']
	&& 'existing_target_parent_ancestor_then_canonical_group_primary_row_through_owned_commit' === $group_enrollment['locks']
	&& 'active_provider_innodb_single_full_primary_btree_id_no_ddl' === $group_enrollment['storage']
	&& 'exact_native_group_identity_and_same_provider_session_principal_reproved_before_commit' === $group_enrollment['proof']
	&& 'healthy_absent_group_existing_forbidden_403_owned_rollback' === $group_enrollment['missing']
	&& 'existing_storage_503_diagnostics_or_malformed_proof_500' === $group_enrollment['unready']
	&& 'actual_buddypress_physical_group_delete_then_library_after_hook_cleanup' === $group_enrollment['deletion_order']
	&& in_array( 'no_atomic_buddypress_membership_or_metadata_deletion', $group_enrollment['limits'], true ),
	'Group enrollment must retain current authority, neutral paths and checked canonical group-row coordination with explicit limits.'
);

$collection_save_navigation = $inventory['rest']['collection_save_navigation'] ?? null;
phase0_contract_inventory_assert(
	array(
		'source'                        => array(
			'path'   => 'free-library/includes/core/class-free-library-network-group-navigation-adapter.php',
			'anchor' => 'Free_Library_Network_Group_Navigation_Adapter::group_library_url',
		),
		'collection_source'             => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-collections-controller.php',
			'anchor' => 'Free_Library_REST_Collections_Controller::get_collection',
		),
		'ui_source'                     => array(
			'path'   => 'src/components/form/itemSaveDestination.ts',
			'anchor' => 'readCollectionSaveDestination',
		),
		'entry_context'                 => 'collection_id_and_authorized_canonical_collection_row_not_query_group_slug',
		'provider_result'               => 'opt_in_fresh_network_application_url_only_for_current_group_reader_without_authority_grant',
		'fallback'                      => 'same_origin_collection_permalink_then_existing_save_route',
		'list_provider_reads'           => 'none',
		'completion_owner'              => 'mounted_editor_scope_principal_nonce_single_inflight',
		'projection'                    => 'navigation_only_boolean_true_returns_only_id_permalink_group_library_url',
		'default_detail_provider_reads' => 'none',
		'limits'                        => array( 'no_whole_form_atomicity', 'no_creation_idempotency', 'current_network_application_root_not_new_root_configuration', 'installed_network_and_broader_subpath_acceptance_separate' ),
	) === $collection_save_navigation,
	'Collection save navigation must retain current metadata authority, neutral fallback, exact context and explicit host limits.'
);
$workspace_collections = $inventory['rest']['workspace_collection_read'] ?? null;
phase0_contract_inventory_assert(
	is_array( $workspace_collections )
	&& 'readWorkspaceCollections' === $workspace_collections['source']['anchor']
	&& 'selectWorkspaceCollections' === $workspace_collections['selectors']['anchor']
	&& 100 === $workspace_collections['page_bound']
	&& 'canonical_consumed_fields_native_counts_nullable_metadata_database_or_native_collection_ids' === $workspace_collections['projection']
	&& 'whole_required_read_fails_generic_context_owned_retry_no_raw_payload' === $workspace_collections['failure']
	&& 'explicit_include_item_ids_existing_visible_descendant_scope_never_direct_write_authority' === $workspace_collections['reading_membership']
	&& array( 'total_items', 'updated_at', 'created_at', 'embedded_collection_items' ) === $workspace_collections['retired_fallbacks'],
	'Workspace collections must validate canonical render fields, bound the page, retain read scope and retire unused presentation aliases.'
);

$item_list = $inventory['rest']['library_item_list_read'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_list )
	&& 'src/utils/itemListRecords.ts' === $item_list['source']['path']
	&& 'readLibraryItemPage' === $item_list['source']['anchor']
	&& array( 'loadWorkspaceSnapshot', 'useAuthorProfileRead', 'handleAuthorUpdate' ) === array_column( $item_list['consumers'], 'anchor' )
	&& 'checked_pair_captured_get_no_seed_404_retry_session_reload' === $item_list['author_initial_read']
	&& 'invalid_refresh_retains_items_notice_session_refusal_clears' === $item_list['author_refresh_failure']
	&& 'route_principal_nonce_endpoint_retry_and_modal_owner' === $item_list['author_lifetime']
	&& array( 'summarizeSavedBooks', 'selectSavedBooks' ) === $item_list['selectors']['anchors']
	&& 100 === $item_list['page_bound']
	&& 'existing_first_ten_row_page_no_complete_census_claim' === $item_list['shared_items']
	&& 'active_assets_only_current_language_playback_timeline_nullable_delivery_no_master_or_flat_youtube_projection' === $item_list['media']
	&& 'absent_delivery_fields_normalize_to_absence_without_reconstructing_sources' === $item_list['redaction']
	&& 'existing_server_authority_unchanged_no_client_grant' === $item_list['policy']
	&& array( 'author_name', 'excerpt', 'image_url', 'updated_at', 'created_at', 'string_type_terms', 'master_history_projection', 'flat_youtube_id', 'non_youtube_locators' ) === $item_list['retired_fallbacks'],
	'Shared item lists must validate canonical card fields, preserve distinct media/redaction/policy and retire un-emitted aliases; author initial reads and refresh failures retain their owned recovery.'
);

$author_directory = $inventory['rest']['author_directory_read'] ?? null;
phase0_contract_inventory_assert(
	is_array( $author_directory )
	&& 'src/components/authors-list/records.ts' === $author_directory['source']['path']
	&& array( 'readDirectoryAuthors', 'readDirectoryTotal' ) === $author_directory['source']['anchors']
	&& 'src/utils/authorRecords.ts' === $author_directory['identity']['path']
	&& array( 'readAuthorPhotoUrl', 'readAuthorSearchResult', 'readAuthorSearchResults' ) === $author_directory['identity']['anchors']
	&& 'src/components/AuthorsList.tsx' === $author_directory['caller']['path']
	&& array(
		'path'   => 'src/components/authors-list/useAuthorDirectoryRead.ts',
		'anchor' => 'useAuthorDirectoryRead',
	) === $author_directory['lifetime_owner']
	&& array(
		'path'   => 'src/utils/libraryReadRequest.ts',
		'anchor' => 'libraryReadResponse',
	) === $author_directory['transport']
	&& 24 === $author_directory['page_bound']
	&& 'required_header_safe_total_covers_page_rows' === $author_directory['count']
	&& 'checked_page_and_total_retained_same_query_page_retry_or_session_reload' === $author_directory['failure']
	&& 'application_seed_retired_php_seo_unchanged' === $author_directory['seed']
	&& 'query_principal_nonce_endpoint_request_retry_and_immediate_retirement' === $author_directory['lifetime']
	&& 'confirmed_page_label_stable_name_id_ties_single_first_page_recovery' === $author_directory['paging']
	&& 'existing_server_directory_authority_unchanged_no_client_grant' === $author_directory['policy'],
	'Author directory reads must share canonical identity, bound the page, admit counts before publication and preserve query-owned failure recovery without raw transport errors.'
);

$item_detail = $inventory['rest']['item_detail_read'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_detail )
	&& array(
		'path'   => 'src/components/item-view/useItemDetailRead.ts',
		'anchor' => 'useItemDetailRead',
	) === $item_detail['source']
	&& 'src/components/ItemView.tsx' === $item_detail['caller']
	&& 'src/utils/libraryReadRequest.ts::libraryReadRequest' === $item_detail['transport']
	&& 'committed_route_language_session_nonce_endpoint_share_token_retry_owner' === $item_detail['lifetime']
	&& 'application_seed_retired_php_seo_unchanged' === $item_detail['seed']
	&& 'only_clean_rest_item_not_found_404' === $item_detail['absence']
	&& 'malformed_or_other_failure_retry_nonce_refusal_clears_and_reloads' === $item_detail['failure']
	&& 'current_read_owner_two_value_local_projection_no_write_authority' === $item_detail['visibility']
	&& 'current_read_owner_item_and_exact_intent_no_reopen_or_old_close' === $item_detail['dialogs']
	&& 'consumed_fields_admitted_by_owned_readers_no_complete_item_assertion' === $item_detail['dto'],
	'Item detail reads must preserve captured credentials and current owners, retire application seed replay and distinguish absence, failure and session refusal.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/utils/itemCardPresentation.ts',
			'anchor' => 'readItemCardPresentation',
		),
		'consumer'        => 'src/components/ItemCard.tsx',
		'admission'       => 'copied_consumed_view_root_metadata_credits_safe_urls_complete_enabled_language_codes_no_edit_aliases',
		'authority'       => 'presentation_only_existing_action_media_and_server_policy_owners_retained',
		'language_labels' => 'one_Intl_DisplayNames_per_current_document_locale_with_code_fallback',
		'retired'         => 'ItemCard_any_and_language_delivery_level_guess',
	) === ( $inventory['rest']['library_item_list_read']['card_presentation'] ?? null )
	&& array(
		'source'    => array(
			'path'   => 'src/hooks/useEmbeddedItemRead.ts',
			'anchor' => 'useEmbeddedItemRead',
		),
		'consumer'  => 'src/components/EmbedItem.tsx',
		'transport' => 'src/utils/libraryReadRequest.ts::libraryReadRequest',
		'lifetime'  => 'committed_item_token_principal_nonce_endpoint_retry_owner_cleanup_and_late_result_refusal',
		'admission' => 'checked_card_projection_and_exact_requested_item_id_no_seed_replay',
		'absence'   => 'only_clean_rest_item_not_found_404',
		'failure'   => 'other_failure_retry_session_refusal_clears_and_reloads',
		'retired'   => 'EmbedItem_any_and_unowned_apiFetch_completion',
	) === ( $inventory['rest']['library_item_list_read']['embedded_read'] ?? null ),
	'Cards must admit consumed view fields independently of action authority; embedded reads must retain captured ownership, identity and failure distinctions.'
);

phase0_contract_inventory_assert(
	array(
		'source'      => array(
			'path'   => 'src/components/item-view/itemDetailFields.ts',
			'anchor' => 'readItemDetailFields',
		),
		'memberships' => array(
			'path'   => 'src/components/item-view/ItemCollections.tsx',
			'anchor' => 'readCollections',
		),
		'citations'   => array(
			'path'   => 'src/utils/citation.ts',
			'anchor' => 'readCitationInput',
		),
		'admission'   => 'checked_display_cells_exact_true_action_hints_modern_false_precedes_legacy_complete_membership_and_credit_lists_no_object_coercion',
		'dialogs'     => 'closed_no_apa_or_ris_work_existing_clipboard_lifetime_retained',
		'authority'   => 'presentation_only_delivery_and_commands_reauthorize',
		'retired'     => array( 'ItemView_any', 'item_view_LibraryItem_render_interface', 'CitationModal_any', 'citation_any' ),
	) === ( $item_detail['render_fields'] ?? null ),
	'Item detail must admit consumed display, membership and citation fields, keep closed dialogs inert and preserve server operation authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/item-view/typeConfiguration.ts',
			'anchor' => 'readItemTypeConfiguration',
		),
		'consumers' => array( 'ItemView', 'DynamicMetadataRenderer', 'StructureRenderer', 'CourseCurriculum', 'PeriodicalArchive' ),
		'canonical' => 'root_type_config_only_no_term_alias',
		'malformed' => 'contained_checked_descriptors_no_response_mutation',
		'defaults'  => 'explicit_metadata_and_parent_configuration_preserved',
		'authority' => 'independent_display_settings_no_item_or_field_grant',
		'deferred'  => array(),
	) === ( $item_detail['configuration'] ?? null ),
	'Item presentation configuration must share one checked canonical decoder, retain display semantics and never mutate its response or grant authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/item-view/metadataFields.ts',
			'anchor' => 'readParentMetadata',
		),
		'consumers' => array( 'DynamicMetadataRenderer', 'CourseCurriculum', 'PeriodicalArchive' ),
		'values'    => 'own_nonempty_string_or_finite_nonzero_number_before_react_and_date_formatting',
		'subjects'  => 'complete_canonical_name_records_no_string_alias_or_object_coercion',
		'parent'    => 'one_projection_both_positions_standard_before_custom_distinct_keys',
		'fallbacks' => 'archive_date_curriculum_date_and_unplaced_public_custom_preserved',
		'authority' => 'existing_display_hints_only_no_response_mutation_or_policy_grant',
		'deferred'  => array(),
	) === ( $item_detail['metadata'] ?? null )
	&& array(
		'source'    => array(
			'path'   => 'src/components/item-view/languagePresentation.ts',
			'anchor' => 'readItemLanguagePresentation',
		),
		'admission' => 'atomic_with_current_item_and_enabled_owner',
		'options'   => 'unique_canonical_language_and_finite_delivery_level_no_legacy_option_aliases',
		'failure'   => 'malformed_present_consumed_fields_existing_read_error_retry_no_partial_options',
		'disabled'  => 'availability_not_consumed_media_language_preserved',
	) === ( $item_detail['languages'] ?? null ),
	'Item presentation must admit consumed scalar metadata and language options without mutating responses, reviving aliases or replacing policy.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/item-view/itemFileLinks.ts',
			'anchor' => 'readItemFileLinks',
		),
		'consumer'  => 'src/components/item-view/ItemFileLinks.tsx',
		'canonical' => 'active_assets_subtitles_and_resource_text_alternates_no_versions_or_flat_aliases',
		'delivery'  => 'validated_emitted_http_urls_preserved_no_provider_reconstruction_or_unknown_file_inference',
		'labels'    => 'shared_finite_format_and_human_variant_effective_language_no_stored_filename',
		'failure'   => 'structural_failure_holds_projection_delivery_unavailability_retains_other_valid_links',
		'authority' => 'current_response_content_verdict_no_delivery_or_write_grant',
		'deferred'  => array( 'whole_item_render_values' ),
	) === ( $item_detail['file_links'] ?? null ),
	'Item file links must consume checked active canonical buckets and emitted delivery URLs without alias, history or provider fallbacks.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/item-view/itemResources.ts',
			'anchor' => 'readItemResources',
		),
		'consumer'  => 'src/components/item-view/ItemResourceList.tsx',
		'buckets'   => 'root_auxiliary_recursive_resources_only_no_mixed_or_child_auxiliary_alias',
		'metadata'  => 'complete_unique_native_identity_checked_string_title_and_nullable_description',
		'files'     => 'shared_active_file_links_including_canonical_translated_document_and_transcript',
		'failure'   => 'malformed_list_holds_census_file_uncertainty_retains_resource_metadata',
		'authority' => 'each_resource_own_exact_content_verdict_no_parent_token_inheritance',
	) === ( $item_detail['resources'] ?? null ),
	'Root and recursive resource presentation must share canonical buckets and checked metadata while preserving content omissions and delivery authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'       => array(
			'path'   => 'free-library/includes/services/class-free-library-localization-service.php',
			'anchor' => 'Free_Library_Localization_Service::build_media_tracks',
		),
		'history'      => 'nonempty_superseded_marker_excluded_before_grouping_input_versions_unchanged_in_both_modes',
		'occurrences'  => 'canonical_structure_curriculum_only_unproduced_mixed_component_retired_date_precision_preserved',
		'client'       => array(
			'source'      => array(
				'path'   => 'src/components/item-view/itemPlayback.ts',
				'anchor' => 'readItemPlayback',
			),
			'consumer'    => 'src/components/item-view/VideoPlayer.tsx',
			'inputs'      => 'active_assets_and_subtitles_only_no_history_derived_or_flat_provider_fallback',
			'eligibility' => 'typed_youtube_or_compatible_unencrypted_mp4_emitted_url_same_origin_drive_and_vtt_captions',
			'captions'    => 'vtt_full_body_encrypted_requires_emitted_same_origin',
			'selection'   => 'model_and_page_language_owned_stable_tracks_provider_preference_and_matching_timeline_captions',
			'resume'      => 'same_timeline_only_current_owner_position_no_replacement_carryover',
			'failure'     => 'malformed_projection_held_unavailable_rows_retain_other_ready_sources_no_locator_reconstruction',
			'authority'   => 'current_response_content_verdict_and_root_course_suppression_delivery_reauthorizes',
		),
		'delivery_url' => array(
			'source'    => array(
				'path'   => 'src/utils/mediaDeliveryUrl.ts',
				'anchor' => 'readMediaDeliveryUrl',
			),
			'consumers' => array( 'readItemFileLinks', 'readItemPlayback', 'getRecommendationDestination', 'getEditorialRecommendation' ),
			'contract'  => 'emitted_http_or_relative_url_exact_bytes_no_credentials_or_locator_fallback',
		),
		'deferred'     => array( 'remaining_complete_item_hierarchy_dtos' ),
	) === ( $item_detail['current_media'] ?? null ),
	'Current media tracks must omit historical replacements while canonical structure owns occurrence presentation; remaining client conversion stays explicit.'
);

phase0_contract_inventory_assert(
	array(
		'languages' => array(
			'source'     => array(
				'path'   => 'src/components/item-view/usePlayerLanguages.ts',
				'anchor' => 'usePlayerLanguages',
			),
			'projection' => array(
				'path'   => 'src/components/item-view/playerLanguages.ts',
				'anchor' => 'readPlayerLanguages',
			),
			'request'    => 'optional_enabled_context_GET_captured_initial_principal_nonce_endpoint_abort_no_shared_account_cache_or_nonce_refresh',
			'admission'  => 'native_languages_envelope_language_code_optional_string_youtube_code_first_exact_then_base_no_code_or_language_alias',
			'failure'    => 'optional_failure_keeps_playback_native_nonce_or_observed_session_endpoint_replacement_requires_reload_no_revival',
		),
		'sdk'       => array(
			'source'   => array(
				'path'   => 'src/components/item-view/youtubeApi.ts',
				'anchor' => 'loadYouTubeApi',
			),
			'resource' => 'fixed_public_document_script_separate_from_account_metadata_shared_healthy_factory_and_pending_request',
			'failure'  => 'script_error_malformed_ready_or_15_second_deadline_finite_explicit_retry_replaces_only_owned_failed_tag',
			'host'     => 'previous_callback_chained_sync_failure_isolated_replacement_callback_and_foreign_tag_preserved',
		),
		'instance'  => array(
			'source'    => array(
				'path'   => 'src/components/item-view/useYouTubePlayer.ts',
				'anchor' => 'useYouTubePlayer',
			),
			'dom'       => 'permanent_empty_React_host_private_island_inner_SDK_replaced_slot_exact_instance_cleanup',
			'scope'     => 'committed_model_source_effective_locale_caption_attempt_and_read_owner_stale_ready_error_resume_and_iframe_mutation_refused',
			'readiness' => 'unknown_factory_result_and_event_target_checked_required_methods_owned_iframe_numeric_dimensions_responsive_size_20_second_lease_deadline',
		),
		'preserved' => 'canonical_source_policy_native_file_exact_delivery_URL_caption_selection_and_explicit_same_timeline_resume_no_autoplay_or_provider_fallback',
		'retired'   => array( 'VideoPlayer_global_languageRegistryPromise', 'VideoPlayer_global_youtubeApiPromise', 'SDK_replacement_of_React_owned_host', 'unchecked_global_YT_any' ),
		'deferred'  => array( 'actual_provider_device_and_installed_acceptance', 'optional_undocumented_unloadModule_best_effort', 'script_transport_and_SDK_internals_not_cancelled' ),
	) === ( $item_detail['player_lifetimes'] ?? null ),
	'Player metadata, SDK loading and exact iframe instances must retain separate finite current owners without changing source selection or server authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/utils/libraryAccess.ts',
			'anchor' => 'canReadLibraryItemContent',
		),
		'field'     => 'capabilities.read_content',
		'producer'  => 'ordinary_root_both_existing_content_verdicts_recursive_own_verdict_lms_redactor_false',
		'consumers' => array( 'VideoPlayer', 'CourseCurriculum', 'ItemResourceList', 'ItemSidebarActions', 'ItemCardActions', 'DownloadSection' ),
		'admission' => 'exact_true_only_absent_or_malformed_unavailable_no_client_membership_visibility_or_token_guess',
		'outline'   => 'denied_node_preserves_independently_authorized_structural_descendants',
		'authority' => 'response_presentation_only_delivery_and_commands_reauthorize',
		'retired'   => 'canAccessLibraryItemFiles_logged_in_visibility_access_level_and_parent_token_heuristics',
	) === ( $item_detail['content_access'] ?? null ),
	'Content presentation must use each response node\'s exact server verdict, preserve independent outlines and leave delivery authority separate.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/item-view/rootDownloads.ts',
			'anchor' => 'readRootDownloads',
		),
		'consumer'  => 'src/components/item-view/DownloadSection.tsx',
		'canonical' => 'root_active_assets_and_translated_documents_only_no_main_file_requirement',
		'grouping'  => 'map_owned_effective_languages_linear_per_group_url_dedup_and_format_ordinals_stable_version_ids',
		'admission' => 'shared_checked_file_links_safe_emitted_urls_finite_readable_pdf_epub_no_filename_or_alias_projection',
		'authority' => 'exact_current_content_verdict_delivery_reauthorizes_no_reader_id_coercion',
		'failure'   => 'malformed_consumed_structure_held_unavailable_rows_retain_other_valid_files_empty_has_no_section',
		'retired'   => 'raw_groupAssets_mainFiles_translatedFiles_props_and_unused_getDownloadRowTitle',
		'scope'     => 'root_subtitles_and_transcripts_unchanged_not_added_by_this_conversion',
	) === ( $item_detail['root_downloads'] ?? null ),
	'Root downloads must own checked active files, language grouping and readable actions without requiring a main download or reviving old aliases.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/components/item-view/itemActionFiles.ts',
			'anchor' => 'readItemActionFiles',
		),
		'consumers'       => array( 'ItemCardActions', 'ItemSidebarActions', 'ReaderFormatChooser', 'ItemActionDownloads' ),
		'files'           => 'checked_current_root_files_and_player_eligibility_positive_ids_finite_formats_no_history_flat_or_locator_fallback',
		'picker'          => 'readonly_human_copies_primary_labels_linear_numbering_embedded_paths_denied_or_empty_closed',
		'recommendations' => 'active_assets_unique_primary_or_single_noncourse_main_exact_absolute_http_uri_checked_attribution_no_provider_metadata_fallback',
		'authority'       => 'current_read_content_only_delivery_reauthorizes_no_file_presence_or_discovery_grant',
		'root_course'     => 'root_player_suppressed_canonical_download_anchor_reachable',
		'retired'         => array( 'customFiles_prop', 'isReadableLibraryFile', 'getReadableLibraryFiles', 'isDownloadSectionResource', 'dedupeDownloadableFiles', 'isPlayableLibraryVideoFile', 'Free_Library_Recommendations::destination' ),
		'deferred'        => array( 'complete_bibliographic_and_hierarchy_dtos' ),
	) === ( $item_detail['action_media'] ?? null ),
	'File actions must share current canonical media with the player, preserve checked copy and URI semantics, and retire historical discovery selectors.'
);

phase0_contract_inventory_assert(
	array(
		'source'     => array(
			'path'   => 'src/components/item-view/itemActionPresentation.ts',
			'anchor' => 'readItemActionPresentation',
		),
		'consumers'  => array( 'ItemCardActions', 'ItemSidebarActions' ),
		'identity'   => 'copied_native_positive_integer_id_string_title_optional_slug_encoded_routes_no_collection_inference',
		'links'      => 'usable_emitted_HTTP_permalink_preserved_no_credentials_or_current_page_copy_redirect_fallback_missing_link_stays_absent',
		'summary'    => 'optional_complete_boolean_map_is_login_presentation_only_missing_has_no_hints_no_file_or_command_grant',
		'card_state' => 'readItemActionState_only_optional_boolean_bookmark_highlight_finite_visibility_null_absent_unknown_never_guessed_public',
		'management' => array(
			'source'    => array(
				'path'   => 'src/components/item-view/itemManagement.ts',
				'anchor' => 'readItemManagement',
			),
			'admission' => 'complete_native_boolean_edit_delete_share_optional_boolean_highlight_missing_or_malformed_set_unavailable_no_partial_grant',
			'retired'   => 'can_edit_delete_share_alias_administrator_author_id_and_truthy_value_inference',
		),
		'lifetime'   => 'admit_before_mount_canonical_item_key_current_media_deletion_bookmark_share_clipboard_and_reader_chooser_owners_preserved',
		'failure'    => 'malformed_consumed_presentation_holds_consumer_with_visible_status_management_failure_holds_only_management_set',
		'retired'    => array( 'raw_ItemCardActions_any_fields', 'duplicate_parent_highlight_subscription', 'unused_collection_entity_inference', 'current_page_permalink_substitution' ),
		'deferred'   => array( 'complete_item_dtos_and_other_administration_surfaces', 'installed_acceptance' ),
	) === ( $item_detail['action_metadata'] ?? null ),
	'Item actions must admit only consumed native presentation and operation capabilities, preserve specialized command owners and never infer item identity or authority from aliases.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/components/translation/useRelatedEditionsRead.ts',
			'anchor' => 'useRelatedEditionsRead',
		),
		'projection'      => array(
			'path'   => 'src/translation/relatedEditions.ts',
			'anchor' => 'readRelatedEditions',
		),
		'consumers'       => array( 'TranslationsAndEditionsPanel', 'ReaderMoreMenu', 'EditionRecordList' ),
		'transport'       => 'libraryReadRequest_captured_nonce_endpoint_share_token_abort',
		'lifetime'        => 'committed_item_session_nonce_endpoint_token_retry_owner_stale_success_failure_and_dialogs_expire',
		'records'         => 'exact_native_item_identity_complete_consumed_fields_unique_max50_directed_sources_distinct_group_current_slug_paths',
		'languages'       => 'descriptor_content_codes_only_explicit_empty_preserved_no_item_label_or_absent_top_level_fallback',
		'policy'          => 'metadata_authorized_descriptor_only_no_content_or_cross_item_share_grant',
		'failure'         => 'malformed_or_network_finite_retry_invalid_nonce_refuses_same_scope_no_silent_empty_or_stale_model',
		'retired'         => array( 'RelatedTranslationRecord_false_raw_type', 'RelatedSiblingLink', 'groupRelatedRecords', 'resolveRelatedLink', 'directedRelationLabel_permissive_helper', 'item_panel_siblings_and_languageCodes_props' ),
		'metadata_policy' => 'backend_unavailable_is_failure_never_clean_related_omission',
		'deferred'        => array(),
	) === ( $item_detail['related_editions'] ?? null ),
	'Related-edition presentation must use one current descriptor owner and exact finite summaries, without sibling fallbacks or invented relation direction.'
);

phase0_contract_inventory_assert(
	array(
		'source'            => array(
			'path'   => 'free-library/includes/services/class-free-library-document-resource-service.php',
			'anchor' => 'describe',
		),
		'bibliography'      => array(
			'path'   => 'free-library/includes/services/class-free-library-bibliography-service.php',
			'anchor' => 'typed_relation_rows',
		),
		'consumers'         => array( 'get_document_resource', 'describe_many', 'describe_public_resource', 'describe_linkable_resource' ),
		'required'          => 'root_identity_contributors_bibliography_group_related_rows_and_translators_complete_or_unavailable',
		'failure'           => 'ordinary_document_resource_unavailable500_admitted_fixed503_no_partial_metadata_or_sql_details',
		'absence'           => 'clean_null_root404_clean_missing_related_skipped_empty_lists_preserved',
		'denial'            => 'exact_bibliography_forbidden_native403_omits_directed_only_existing_metadata_and_same_owner_bearer_checks_preserved',
		'public_projection' => 'private_builder_skips_unconsumed_bibliography_group_related_translator_queries_root_contributors_still_required',
		'schema'            => 'failed_uncached_probe_unavailable_not_cached_clean_absent_column_legacy_read_preserved_cached_schema_does_not_reuse_prior_diagnostic',
		'read_only'         => 'no_new_write_ddl_backfill_transaction_or_provider_io',
		'fixture'           => array(
			'path'   => 'tests/integration/required-rest-read-rehearsal.php',
			'anchor' => 'filecmd_descriptor_read_cases',
			'scope'  => 'required-rest-reads',
		),
		'metadata_policy'   => 'exact_unavailable_reason_uses_existing_root_source500_before_deny_or_omission',
		'deferred'          => array(),
	) === ( $item_detail['descriptor_required_reads'] ?? null ),
	'Descriptor required reads must distinguish direct failures from clean absence and policy denial, without adding unused related dependencies to admitted resources.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/components/item-view/itemHeader.ts',
			'anchor' => 'readItemHeader',
		),
		'consumers'       => array( 'useItemDetailRead', 'ItemHeader', 'ItemContributors' ),
		'publication'     => 'one_copied_readonly_model_committed_with_current_item_and_languages_before_ready_no_extra_request',
		'credits'         => 'native_or_exact_canonical_decimal_positive_safe_ids_printed_names_canonical_roles_shared_safe_profile_targets_photos_and_server_sanitized_biography',
		'siblings'        => 'current_metadata_filtered_group_projection_native_unique_nonself_ids_preserved_order_labels_no_invented_cap_or_directed_edge',
		'links'           => 'safe_emitted_http_urls_unchanged_clean_empty_permalink_only_checked_encoded_slug_fallback_unsafe_values_have_no_guessed_target',
		'recommendations' => 'native_boolean_flags_nullable_community_reason_and_checked_submitter_distinct_from_credits_editorial_omits_unconsumed_personal_fields',
		'failure'         => 'malformed_consumed_fields_current_read_error_retry_no_partial_or_previous_header_declared_malformed_editorial_never_community_fallback',
		'retired'         => array( 'ItemHeader_any_props', 'author_role_render_alias', 'Number_flag_coercion', 'raw_contributor_profile_props' ),
		'deferred'        => array( 'sibling_query_order_and_continuation', 'denormalized_display_credit_conversion' ),
	) === ( $item_detail['header'] ?? null ),
	'Item header and contributor views must share an admitted current projection, retaining group discovery and finite attribution without raw aliases or invented authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'      => array(
			'path'   => 'src/components/item-view/itemStructure.ts',
			'anchor' => 'readItemStructure',
		),
		'consumers'   => array( 'useItemDetailRead', 'StructureRenderer', 'CourseCurriculum', 'PeriodicalArchive', 'PartsList' ),
		'publication' => 'admitted_with_current_item_header_cover_and_languages_before_ready_no_extra_request',
		'families'    => 'recursive_detail_children_distinct_from_root_direct_list_metadata_auxiliary_and_references_no_legacy_merge',
		'identity'    => 'positive_native_root_native_or_exact_decimal_safe_child_ids_unique_siblings_no_ancestor_cycles',
		'bounds'      => 'existing_four_child_levels_preserved_overdeep_nonempty_refused_no_silent_truncation_or_new_count_cap',
		'content'     => 'own_exact_response_content_flag_denied_outline_keeps_independent_descendants_delivery_reauthorizes',
		'sort'        => 'readonly_generic_singlepass_existing_canonical_configured_selectors_and_lms_manual_order_accessor_owns_unknown_source',
		'lifetime'    => 'model_owned_sort_choice_and_unit_id_expansion_expire_on_fresh_model_no_index_alias',
		'navigation'  => 'encoded_archive_parts_parent_slugs_missing_target_metadata_only_parts_share_fragment_policy_unchanged',
		'helpers'     => 'opaque_current_source_only_existing_checked_metadata_sort_and_media_readers_no_raw_spread_or_second_asset_parser',
		'deferred'    => array( 'complete_child_metadata_dto', 'generic_curriculum_presentation_beyond_two_levels', 'query_count_and_continuation_contract', 'independent_item_toc_read_lifetimes', 'remaining_management_inputs' ),
	) === ( $item_detail['structure'] ?? null ),
	'Hierarchy views must admit their own current child family, preserve server bounds and independent content verdicts, and retain helper-owned metadata/media boundaries.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/item-view/itemCover.ts',
			'anchor' => 'readItemCover',
		),
		'consumers' => array( 'useItemDetailRead', 'ItemCover', 'FauxCover' ),
		'input'     => 'current_root_type_and_safe_cover_thumbnail_urls_with_already_admitted_header_credit_and_editorial_fields',
		'jacket'    => 'actual_author_role_and_canonical_date_no_operator_ownership_or_retired_date_fallback',
		'failure'   => 'model_and_url_owned_image_failure_fresh_model_retries_same_url_old_error_cannot_poison_current_read',
		'actions'   => 'passive_cover_children_root_composes_existing_sidebar_action_owner_no_raw_management_props',
		'deferred'  => array( 'other_generic_cover_input_callers', 'installed_provider_and_physical_display_acceptance' ),
	) === ( $item_detail['cover'] ?? null ),
	'Cover presentation must use admitted canonical metadata, scope image failures to its model and compose management actions outside its passive renderer.'
);

phase0_contract_inventory_assert(
	array(
		'sources'     => array(
			array(
				'path'   => 'src/components/form/useEditorInitialRead.ts',
				'anchor' => 'useEditorInitialRead',
			),
			array(
				'path'   => 'src/components/form/translationPrefill.ts',
				'anchor' => 'readTranslationPrefill',
			),
		),
		'consumer'    => 'src/components/ItemForm.tsx',
		'request'     => 'exact_positive_route_id_native_echo_captured_endpoint_nonce_abort_and_current_editor_owner',
		'references'  => 'captured_type_category_gets_share_exact_endpoint_nonce_abort_owner_no_path_only_cache',
		'draft'       => 'route_or_endpoint_replacement_and_failed_load_retry_create_fresh_draft_save_and_import_continuations_expire',
		'failure'     => 'initial_or_mapping_failure_hides_partial_editor_retry_resets_nonce_refusal_or_changed_session_requires_reopen',
		'translation' => 'plain_metadata_context_current_type_slug_checked_subject_ids_canonical_contributor_role_id_author_compiler_corporate_author_only',
		'edition'     => 'publication_media_cover_parent_collections_citations_provenance_start_fresh_explicit_destination_and_source_visibility_retained',
		'retired'     => array( 'shared_edit_translation_mapper', 'prefill_author_role_author_id_aliases', 'prefill_inferred_private_network_identity', 'creation_hint_on_edit_route' ),
		'deferred'    => array( 'complete_mutable_edit_dto_and_mapper', 'auxiliary_type_slug_compatibility', 'other_independent_loader_lifetimes' ),
	) === ( $inventory['rest']['editor_initial_read'] ?? null ),
	'Editor initial reads must own their route and session, block partial failures and admit only a fresh translation metadata template.'
);

phase0_contract_inventory_assert(
	array(
		'source'        => array(
			'path'   => 'src/components/form/editorTypeRegistry.ts',
			'anchor' => 'readEditorTypeRegistry',
		),
		'consumers'     => array( 'useEditorInitialRead', 'ItemForm', 'TypeStep', 'DetailsStep', 'ContentStep', 'AuthorRepeater', 'RelatedMaterials', 'StructureBuilder', 'ChildItemManager', 'DynamicFieldRenderer', 'AIModeModal' ),
		'admission'     => 'copied_current_id_name_slug_media_type_nullable_roles_archetype_and_canonical_integer_subsidiary_duplicate_ids_fail_entire_initial_read',
		'configuration' => 'parse_once_known_editor_fields_lists_and_structure_settings_only_scalar_list_null_malformed_optional_shapes_are_neutral_no_raw_index_signature',
		'selection'     => 'canonical_id_only_type_term_id_remains_saved_foreign_key_related_material_id_and_slug_change_together',
		'compatibility' => 'finite_auxiliary_and_video_slug_rules_retained_pending_stored_conversion_evidence_no_inferred_archetype_backfill',
		'retired'       => array( 'editor_registry_term_id_alias', 'per_consumer_type_config_JSON_parsers', 'permissive_global_TypeConfig' ),
		'deferred'      => array( 'complete_mutable_item_and_child_row_dtos', 'AI_response_admission', 'independent_management_and_loader_lifetimes', 'installed_seed_conversion_evidence' ),
	) === ( $inventory['rest']['editor_type_registry'] ?? null ),
	'Editor type metadata must use one checked copied registry and canonical IDs while retained stored-data compatibility and broader DTO repairs stay explicit.'
);

phase0_contract_inventory_assert(
	array(
		'sources'        => array(
			array(
				'path'   => 'src/utils/categoryRegistry.ts',
				'anchor' => 'readCategoryRegistry',
			),
			array(
				'path'   => 'src/hooks/useCategoryRegistry.ts',
				'anchor' => 'useCategoryRegistry',
			),
			array(
				'path'   => 'src/hooks/useTaxonomyRegistry.ts',
				'anchor' => 'useTaxonomyRegistry',
			),
			array(
				'path'   => 'src/components/ActionPopover.tsx',
				'anchor' => 'ActionPopover',
			),
		),
		'consumers'      => array( 'useEditorInitialRead', 'ItemForm', 'TaxonomyStep', 'CategorySelector', 'CategoryFilter', 'CategoryManager', 'CategoryEditor', 'AIModeModal', 'readAIImport' ),
		'admission'      => 'copied_current_flat_id_name_slug_nullable_description_parent_count_canonical_safe_integers_duplicate_ids_slugs_or_cycles_fail_whole_read',
		'tree'           => 'iterative_complete_preorder_endpoint_order_preserved_orphans_remain_roots_no_JSON_clone_nested_guessing_or_arbitrary_truncation',
		'selector'       => 'passive_preloaded_editor_model_native_ID_choices_preserve_unavailable_saved_selections',
		'filter'         => 'lazy_captured_session_endpoint_abort_and_sticky_observed_credential_refusal_error_distinct_from_empty_explicit_retry_slug_only_virtual_choices_and_retained_ancestors_owning_modal_portal_layer_capture_escape_and_anchor_focus',
		'management'     => 'current_checked_registry_editor_session_and_one_pending_captured_command_confirmation_and_late_completions_reprove_owner_no_global_nonce_refresh',
		'command'        => 'canonical_name_description_parent_keys_exact_native_status_message_and_identity_acknowledgment_bulk_message_only_fresh_read_after_ack',
		'uncertainty'    => 'preserve_draft_no_replay_explicit_reload_review_stale_category_editor_requires_reopen',
		'parent_choices' => 'exclude_self_descendants_and_unavailable_current_parent_without_silent_reparent_or_GET_backfill',
		'retired'        => array( 'buildTermTree', 'category_registry_term_id_alias', 'ignored_hierarchical_query', 'nested_response_guess', 'selector_cached_fetch', 'filter_failed_read_as_empty', 'category_generic_type_editor', 'category_client_term_field_aliases', 'popover_root_portal_below_owning_modal' ),
		'deferred'       => array( 'bulk_atomicity_revision_and_idempotency', 'complete_mutable_item_dtos', 'installed_category_graph_census' ),
	) === ( $inventory['rest']['category_registry'] ?? null ),
	'Category consumers must share checked native identities and complete trees, retain slug-only facet choices, and keep uncertain commands and server parent-proof debt explicit.'
);

phase0_contract_inventory_assert(
	array(
		'sources'           => array(
			array(
				'path'   => 'src/translation/bibliographyRecords.ts',
				'anchor' => 'readBibliography',
			),
			array(
				'path'   => 'src/components/translation/useBibliographyOwner.ts',
				'anchor' => 'useBibliographyOwner',
			),
			array(
				'path'   => 'src/components/translation/SourceVersionSelect.tsx',
				'anchor' => 'SourceVersionSelect',
			),
			array(
				'path'   => 'src/utils/libraryRestTransport.ts',
				'anchor' => 'libraryRestTransport',
			),
		),
		'consumers'         => array( 'TranslationBibliographyPanel', 'ItemForm' ),
		'initial_read'      => 'bibliography_and_current_language_envelope_admitted_together_no_default_or_partial_rows_on_failure',
		'owner'             => 'captured_item_session_nonce_endpoint_and_layout_lifetime_abort_refusal_reopen_no_global_nonce_refresh',
		'source_versions'   => 'lazy_exact_descriptor_native_ids_metadata_only_copied_label_format_languages_no_URLs_or_role_readiness_guess',
		'pin'               => 'preserve_stored_pin_on_missing_or_failed_discovery_only_explicit_change_or_verified_canonical_save_may_replace',
		'relation_identity' => 'local_keys_stable_through_removal_and_matching_save_postimage_no_index_or_wire_identity',
		'save'              => 'literal_PATCH_exact_four_field_body_one_pending_write_current_item_and_expected_plus_one_postimage',
		'uncertainty'       => 'non_conflict_error_malformed_or_unexpected_revision_requires_reopen_no_replay_or_revision_adoption',
		'conflict'          => 'exact409_code_and_status_captured_fresh_revision_only_preserves_edits_no_automatic_resubmit',
		'parent_revision'   => 'advance_only_when_latest_loaded_revision_equals_submitted_previous_revision_else_preserve_draft_and_block_full_save',
		'edit_admission'    => 'canonical_server_edit_gate_refuses_owned_and_ambiguous_roots_no_client_ownership_classifier_or_unreachable_managed_root_branch',
		'retired'           => array( 'parseBibliography', 'fetchBibliography', 'saveBibliography', 'DocumentResourceDescriptor', 'fetchDocumentResource', 'bibliography_language_code_name_aliases', 'failed_source_read_cached_as_empty', 'relation_index_keys', 'isLmsManagedRecord', 'unproduced_edit_ownership_aliases_and_managed_root_presentation' ),
		'deferred'          => array( 'full_form_transaction_atomicity', 'remaining_mutable_item_dtos', 'installed_policy_and_provider_acceptance' ),
	) === ( $inventory['rest']['bibliography_editor'] ?? null ),
	'Bibliography reads and pins must belong to the current editor; verified PATCH postimages may advance only a matching parent revision, and uncertain writes require reopening.'
);
$reading_presentation = $inventory['rest']['workspace_reading_presentation'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reading_presentation )
	&& array( 'getReaderLocatorLocationLabel', 'getReadingAnnotationLocationSortKey' ) === $reading_presentation['source']['anchors']
	&& array( 'sortSavedReadingAnnotations', 'buildReadingResourceOptions', 'buildReadingAnnotationSearchIndex', 'selectReadingActivities', 'groupReadingAnnotations', 'selectReadingResource', 'selectSidebarReadingProgress' ) === $reading_presentation['selectors']['anchors']
	&& 'getReadingResourceKey' === $reading_presentation['model']['anchor']
	&& 'opaque_json_only_finite_number_or_nonblank_numeric_string_hints_and_string_cfi_no_object_array_boolean_coercion' === $reading_presentation['locator']
	&& 'server_sort_key_precedes_locator_fallback_stable_recent_resource_location_type_order' === $reading_presentation['ordering']
	&& 'native_nonnegative_version_ids_include_item_only_and_zero_version_join_metadata_no_reader_zero_link' === $reading_presentation['identity']
	&& 'active_page_progress_cfi_alias_precedence_stored_locators_queries_and_policy_unchanged' === $reading_presentation['preservation']
	&& 'selected_collection_requires_loaded_ids_combined_resource_text_local_calendar_or_inclusive_rolling_date' === $reading_presentation['filters']
	&& 'type_counts_after_tag_before_type_tag_suggestions_after_type_before_tag_progress_ignores_type_and_tag' === $reading_presentation['facets']
	&& 'loaded_snapshot_only_stable_first_row_latest_ties_no_provider_reads_or_mutations' === $reading_presentation['summaries']
	&& array( 'SavedReadingResourceContext' ) === array_column( array_slice( $reading_presentation['views'], 0, 1 ), 'anchor' )
	&& 'passive_props_only_coordinator_owns_destinations_filters_requests_and_mutations' === $reading_presentation['view_lifetimes']
	&& 'explicit_resource_collection_annotation_intent_never_cleared_from_partial_options_or_visible_rows' === $reading_presentation['navigation'],
	'Reading selectors must preserve loaded scope, distinct facet filters, stable summaries and safe opaque-locator presentation without changing stored values or policy.'
);

$reader_annotations = $inventory['rest']['reader_annotation_loading'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_annotations )
	&& 'src/components/reader/readerAnnotations.ts' === $reader_annotations['source']['path']
	&& 'src/services/readingRecords.ts' === $reader_annotations['records']['path']
	&& array(
		'page_size'        => 100,
		'maximum_rows'     => 5000,
		'maximum_requests' => 51,
	) === $reader_annotations['pagination']
	&& 'exact_native_principal_item_version_tuple_unique_ids_nullable_text_color_and_opaque_locator_roots' === $reader_annotations['admission']
	&& 'no_partial_result_on_malformed_scope_repeat_overlap_failure_abort_or_limit' === $reader_annotations['failure']
	&& 'annotation_completion_owns_its_loading_flag_progress_writes_keep_independent_readiness' === $reader_annotations['loading']
	&& 'src/components/reader/useReaderSavedState.ts' === $reader_annotations['consumer']['path']
	&& 'captured_nonce_on_every_page_committed_owner_and_fresh_session_reproof_before_dispatch_and_admission_cleanup_aborts' === $reader_annotations['lifetime']
	&& in_array( 'full_reader_browser_package_and_deployment_acceptance_remain_separate', $reader_annotations['limits'], true ),
	'Reader annotations must use one shared record model and a bounded, scoped complete read without changing progress-write readiness.'
);

$reader_loaded_state = $inventory['rest']['reader_loaded_state'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_loaded_state )
	&& 'src/components/reader/readerPayload.ts' === $reader_loaded_state['payload']['path']
	&& 'useReaderPayload' === $reader_loaded_state['loader']['anchors'][1]
	&& 'useReaderSavedState' === $reader_loaded_state['saved_state']['anchor']
	&& 'useReaderAssetWindow' === $reader_loaded_state['asset_window']['anchor']
	&& 'native_selected_version_and_same_item_unique_options_exact_booleans_nullable_metadata_citation_authors_http_or_https_asset_url_published_toc_array_or_null' === $reader_loaded_state['admission']
	&& array(
		'maximum_nodes'                 => 512,
		'maximum_depth'                 => 8,
		'maximum_contributors_per_node' => 20,
	) === $reader_loaded_state['toc_bounds']
	&& 'route_principal_login_nonce_share_token_retry_owned_snapshot_hidden_on_mismatched_render_committed_layout_retirement_and_transport_abort' === $reader_loaded_state['lifetime']
	&& 'progress_and_annotation_readiness_independent_optional_recovery_opaque_records_owned_setters_refuse_retired_snapshots' === $reader_loaded_state['saved_state_behavior']
	&& 'synchronous_blank_window_current_exact_payload_refresh_no_late_navigation_cleanup_closes_only_pending_blank' === $reader_loaded_state['asset_window_lifetime']
	&& array( 'item_capabilities_projection', 'toc_entries_envelope', 'unvalidated_reader_payload_any' ) === $reader_loaded_state['retired_assumptions']
	&& 'presentation_lifetime_and_response_admission_only_existing_server_policy_unchanged' === $reader_loaded_state['policy']
	&& 'rest.reader_annotation_writes' === $reader_loaded_state['annotation_mutation_owner']
	&& in_array( 'full_reader_browser_aggregate_package_and_deployment_acceptance_remain_separate', $reader_loaded_state['limits'], true ),
	'Reader payloads and saved snapshots must have typed committed owners, with annotation mutations delegated to their explicit writer and release acceptance separate.'
);

$reader_progress = $inventory['rest']['reader_progress'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_progress )
	&& 'src/components/reader/readerProgressRecords.ts' === $reader_progress['records']['path']
	&& 'src/components/reader/readerProgress.ts' === $reader_progress['writer']['path']
	&& 'native_exact_principal_item_version_row_or_null_opaque_locator_finite_percent' === $reader_progress['response']
	&& 'nullable_unix_seconds_from_exact_site_timezone_timestamp_unknown_epoch_keeps_server_and_retains_tab_record' === $reader_progress['time']
	&& 'one_serial_queue_per_principal_item_version_latest_pending_each_entry_captures_transport_persist_and_notification_lifetime' === $reader_progress['queue']
	&& 'optional_native_expected_user_id_must_equal_current_principal_before_context_or_mutation_other_authorization_unchanged' === $reader_progress['server_guard']
	&& 'matching_native_identity_format_and_json_locator_percent_difference_at_most_0_005001_before_clearing_pending' === $reader_progress['acknowledgement']
	&& in_array( 'full_reader_browser_package_and_deployment_acceptance_remain_separate', $reader_progress['limits'], true ),
	'Reader progress must admit scoped records, preserve optional recovery, serialize captured observations and require a matching acknowledgement before clearing them.'
);

$annotation_principal = $inventory['rest']['reader_annotation_principal_guard'] ?? null;
phase0_contract_inventory_assert(
	is_array( $annotation_principal )
	&& 'free-library/includes/rest-api/class-free-library-rest-reading-controller.php' === $annotation_principal['source']['path']
	&& array( 'expected_principal_is_current', 'annotation_principal_changed_error', 'create_annotation', 'update_annotation', 'delete_annotation' ) === $annotation_principal['source']['anchors']
	&& 'fl_reading_native_principal_dispatch' === $annotation_principal['native_fixture']['anchor']
	&& 'absent_key_preserves_existing_behavior_otherwise_native_positive_integer_exact_current_WordPress_principal' === $annotation_principal['predicate']
	&& 'unregistered_expected_user_id_keeps_raw_merged_JSON_types_no_route_coercion' === $annotation_principal['wire']
	&& 'reader_principal_changed_403_precedes_id_context_ownership_schema_policy_and_sql_progress_error_message_preserved' === $annotation_principal['failure']
	&& 'ordinary_authorization_ownership_and_schema_unchanged_no_new_grant_persistence_separate_owner' === $annotation_principal['policy']
	&& 'rest.reader_annotation_writes' === $annotation_principal['client_owner']
	&& 'rest.reader_annotation_persistence' === $annotation_principal['persistence_owner'],
	'Annotation writes must share strict optional expected-principal admission without changing ordinary authority; persistence has a separate owner.'
);

$annotation_writes = $inventory['rest']['reader_annotation_writes'] ?? null;
phase0_contract_inventory_assert(
	is_array( $annotation_writes )
	&& 'src/components/reader/useReaderAnnotationWrites.ts' === $annotation_writes['source']['path']
	&& 'useReaderAnnotationWrites' === $annotation_writes['source']['anchor']
	&& 'useReaderAnnotationDraft' === $annotation_writes['draft']['anchor']
	&& 'src/components/reader/ReaderPdfPage.tsx' === $annotation_writes['pdf_text_page']['path']
	&& 'rest.reader_annotation_principal_guard' === $annotation_writes['server_principal_guard']
	&& 'captured_native_principal_expected_user_id_nonce_and_share_token_owner_and_fresh_session_reproof_before_send_and_admission_layout_retirement_aborts' === $annotation_writes['transport']
	&& 'unknown_canonical_record_exact_principal_item_version_operation_id_type_create_payload_format_update_delete_preimage_format_delete_literal_true' === $annotation_writes['admission']
	&& 'one_create_per_type_one_edit_or_delete_per_annotation_distinct_rows_independent_identity_checked_finalizers' === $annotation_writes['busy']
	&& 'writer_owned_latest_started_operation_finite_errors_never_clear_progress_or_read_errors' === $annotation_writes['feedback']
	&& 'wait_for_complete_initial_annotations_before_writes_progress_readiness_independent' === $annotation_writes['initial_read']
	&& 'rest.reader_annotation_persistence' === $annotation_writes['persistence_owner']
	&& in_array( 'legacy_blank_format_and_opaque_locator_preservation_is_not_conversion', $annotation_writes['limits'], true ),
	'Reader annotation writes must retain captured authority, validate acknowledgements, isolate busy/feedback lifetimes and preserve changed drafts without claiming legacy conversion.'
);

$annotation_persistence = $inventory['rest']['reader_annotation_persistence'] ?? null;
phase0_contract_inventory_assert(
	is_array( $annotation_persistence )
	&& 'free-library/includes/rest-api/class-free-library-rest-reading-controller.php' === $annotation_persistence['source']['path']
	&& array( 'create_annotation', 'update_annotation', 'delete_annotation', 'annotation_identity_value', 'annotation_row_identity', 'annotation_write_preimage', 'reading_row_matches_write', 'annotation_is_absent', 'decode_json_field' ) === $annotation_persistence['source']['anchors']
	&& 'positive_exact_id_and_current_owner_native_or_canonical_bounded_decimal_references_may_be_zero_full_id_user_item_version_mutation_predicate' === $annotation_persistence['identity']
	&& 'native_insert_1_clean_driver_positive_native_insert_id_complete_intended_16_column_postimage_before_201' === $annotation_persistence['create']
	&& 'complete_validated_raw_preimage_preserve_omitted_nullable_legacy_bytes_native_result_0_or_1_clean_driver_complete_intended_postimage_before_200' === $annotation_persistence['update']
	&& 'identity_only_preimage_native_result_0_or_1_clean_driver_then_uncached_global_by_id_null_with_clean_driver_before_deleted_true' === $annotation_persistence['delete']
	&& 'nonempty_valid_stored_JSON_root_zero_decodes_to_numeric_zero_no_storage_rewrite' === $annotation_persistence['locator']
	&& 'fl_reading_native_annotation_cases' === $annotation_persistence['tests'][1]['anchor']
	&& in_array( 'instant_postimage_or_absence_proof_no_transaction_CAS_retry_compensation_or_cross_client_revision_guarantee', $annotation_persistence['limits'], true ),
	'Annotation persistence must verify complete intended postimages and global deletion absence, preserve raw omitted state and keep existing authority without inventing a transaction or revision guarantee.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/components/form/useCatalogueLocalizationEditor.ts',
			'anchor' => 'useCatalogueLocalizationEditor',
		),
		'projection'      => array(
			'path'   => 'src/components/form/catalogueLocalizations.ts',
			'anchor' => 'readCatalogueLocalizations',
		),
		'consumer'        => 'src/components/form/ItemLocalizationPanel.tsx',
		'read'            => 'lazy_two_captured_GETs_edit_item_working_rows_and_native_languages_envelope_initial_principal_nonce_endpoint_no_global_cache_nonce_refresh_or_duplicate_localization_read',
		'admission'       => 'complete_consumed_native_item_edit_true_identity_source_hash_safe_zero_revisions_unique_working_rows_and_languages_nullable_description_optional_scalar_labels',
		'draft'           => 'explicit_target_copied_fields_keep_or_discard_switch_collapse_retains_current_draft_and_requested_command_no_automatic_language_selection',
		'commands'        => 'single_reserved_POST_or_PATCH_draft_and_existing_POST_transition_dirty_review_saves_first_dirty_approve_publish_blocked_stale_text_explicitly_resavable_no_new_unpublish_reset_or_translation',
		'acknowledgement' => 'native_HTTP200_exact_item_language_existing_row_identity_next_revision_status_source_hash_and_published_snapshot_revision_canonical_response_updates_without_refetch',
		'failure'         => 'known_native_validation400_correctable_other_unconfirmed_outcomes_retain_readonly_text_no_replay_until_explicit_successful_reload_failed_reload_retains_draft',
		'lifetime'        => 'committed_item_model_target_and_initial_session_endpoint_owned_abort_stale_reads_commands_ignored_observed_or_native_nonce_refusal_sticky_until_page_reload_no_rollback_claim',
		'lms'             => 'native_managed_by_lms_readonly_finite_current_extra_data_workspace_URL_keys_safe_HTTP_query_fragment_no_unproduced_ownership_or_permission_aliases_server_authority_unchanged',
		'approval'        => 'exact_current_editor_flag_is_presentation_only_existing_server_policy_and_gateway_overrides_remain_authoritative',
		'rich_text'       => array(
			'source'   => array(
				'path'   => 'src/components/form/RichTextEditor.tsx',
				'anchor' => 'RichTextEditor',
			),
			'contract' => 'optional_disabled_defaults_false_native_SDK_editability_without_update_readonly_accessibility_disabled_toolbar_disabled_or_destroyed_editor_prompt_guard',
		),
		'retired'         => array( 'raw_any_catalogue_editor_records', 'code_language_label_status_revision_and_ownership_guessing', 'three_read_reload_after_every_command', 'unconfirmed_outcome_reported_as_save_failure_and_replayable', 'mirrored_draft_initialization_and_dirty_flag' ),
		'deferred'        => array( 'complete_item_editor_and_other_administration_dtos', 'installed_provider_and_phase_acceptance' ),
	) === ( $inventory['rest']['catalogue_localization_editor'] ?? null ),
	'Catalogue text editing must own native edit reads, current drafts and finite explicit commands while retaining LMS and server policy boundaries.'
);

phase0_contract_inventory_assert(
	array(
		'source'            => array(
			'path'   => 'src/components/form/useChildArchive.ts',
			'anchor' => 'useChildArchive',
		),
		'projection'        => array(
			'path'    => 'src/components/form/childArchive.ts',
			'anchors' => array( 'readChildArchivePage', 'readChildArchiveOrder' ),
		),
		'consumer'          => 'src/components/form/ChildItemManager.tsx',
		'read'              => 'captured_initial_editor_principal_nonce_endpoint_current_parent_type_sequential_native_100_row_pages_complete_consistent_total_headers_unique_stably_ordered_current_parent_type_rows_no_partial_census_cache_or_refresh',
		'admission'         => 'copied_native_identity_title_date_parent_signed_INT_order_and_boolean_edit_no_top_level_alias_or_owner_inference',
		'command'           => 'one_synchronous_reservation_immediate_drag_proposal_parent_id_and_each_prior_order_native_HTTP200_exact_ordered_integer_identity_parent_desired_order_ack_no_refetch',
		'failure'           => 'retain_readonly_proposal_after_unconfirmed_write_no_rollback_or_replay_claim_explicit_reload_review_failed_reload_keeps_proposal',
		'lifetime'          => 'current_committed_base_scope_and_captured_session_owned_abort_older_read_write_ignored_observed_or_native_nonce_retirement_sticky_until_reload',
		'presentation'      => 'actual_keyboard_pointer_and_touch_owned_sortable_disabled_native_handles_boolean_editor_hint_and_per_item_edit_router_aware_new_tab_create_edit_links',
		'persistence_owner' => 'rest.item_order_persistence',
		'retired'           => array( 'unchecked_any_rows_and_drag_events', 'hash_only_editor_links', 'closure_rollback_and_try_again_after_unconfirmed_order', 'page_count_only_partial_census_admission' ),
		'deferred'          => array( 'atomic_paged_snapshot_and_general_continuation', 'other_mutable_editor_dtos', 'installed_and_device_acceptance' ),
	) === ( $inventory['rest']['child_archive_editor'] ?? null ),
	'Child archive editing must admit a complete current census and own native order completion without inferred rollback or replay.'
);

phase0_contract_inventory_assert(
	array(
		'source'      => array(
			'path'    => 'free-library/includes/services/class-free-library-item-order-service.php',
			'anchors' => array( 'reorder', 'admit', 'row', 'transaction', 'abort', 'complete' ),
		),
		'controller'  => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
			'anchor' => 'reorder_items',
		),
		'route'       => 'POST /items/reorder',
		'authority'   => 'existing_global_editor_admin_route_and_complete_batch_Library_writability_reproved_from_locked_raw_authority_columns_no_mutable_Network_authority',
		'input'       => 'nonempty_unique_canonical_integer_id_and_signed_INT_menu_order_optional_parent_id_and_each_expected_menu_order_preserve_generic_MCP_action_no_absent_order_zero_coercion',
		'transaction' => 'confirmed_original_idle_autocommit_InnoDB_physical_connection_and_private_generation_witness_ascending_complete_target_locks_explicit_no_chain_no_release_owned_commit_or_surviving_original_rollback',
		'persistence' => 'current_parent_and_optional_order_preimage_before_updates_full_identity_raw_parent_NULL_and_prior_order_predicate_native_0_or_1_clean_driver_exact_uncached_postimage_ordered_integer_ack_after_confirmed_commit',
		'failure'     => 'finite_redacted_errors_no_reconstructed_success_no_commit_or_rollback_of_caller_replacement_reconnected_or_successor_transaction',
		'cache'       => 'existing_fixed_completion_once_after_confirmed_commit_unconfirmed500_on_failure_possible_earlier_effect_one_safe_original_idle_invalidation_no_replay',
		'tests'       => array(
			array(
				'path'   => 'tests/item-order-service.test.php',
				'anchor' => 'item_order_assert',
			),
			array(
				'path'   => 'tests/integration/item-order-rehearsal.php',
				'anchor' => 'filecmd_item_order_cases',
			),
		),
		'limits'      => array( 'no_whole_item_atomicity_or_full_paged_snapshot_revision', 'generic_MCP_callers_may_omit_context_guards', 'native_and_installed_acceptance_recorded_separately' ),
	) === ( $inventory['rest']['item_order_persistence'] ?? null ),
	'Item ordering must preserve current authority, exact stored parent/order and acknowledged original transaction completion.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/components/form/useItemLookup.ts',
			'anchor' => 'useItemLookup',
		),
		'projection'      => array(
			'path'   => 'src/components/form/itemLookupRecords.ts',
			'anchor' => 'readItemLookupResults',
		),
		'controller'      => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-searches-controller.php',
			'anchor' => 'search_items',
		),
		'consumers'       => array( 'src/components/form/ItemAutocomplete.tsx', 'src/components/form/RelatedMaterials.tsx', 'src/components/translation/TranslationBibliographyPanel.tsx', 'src/components/modals/AIModeModal.tsx' ),
		'read'            => 'captured_initial_editor_principal_nonce_endpoint_300ms_debounce_three_character_title_query_canonical_exclusion_set_and_logical_target_no_cache_or_nonce_refresh',
		'admission'       => 'native_HTTP200_bare_max_ten_unique_safe_positive_integer_or_canonical_decimal_id_and_string_label_copied_to_readonly_id_title_no_aliases_or_partial_results',
		'authority'       => 'existing_editor_admin_route_and_one_canonical_discover_decision_per_complete_candidate_owned_LMS_before_role_shortcut_exact_allow_only_no_local_gateway_fallback',
		'native'          => 'published_root_title_substring_100_character_term_optional_archetype_prepared_scalar_exclusions_DISTINCT_LIMIT10_candidate_window_integer_id_label_and_value_preserved',
		'failure'         => 'checked_actual_array_and_retained_native_diagnostic_complete_fields_policy_envelope_and_captured_driver_generic500_no_partial_payload_clean_empty200_malformed_complex_inputs400_no_read_repair',
		'lifetime'        => 'raw_query_exclusions_target_and_attempt_retire_previous_results_abort_old_work_exact_delivered_row_membership_one_selection_latest_committed_callback_session_retirement_sticky_until_reload',
		'presentation'    => 'combobox_listbox_arrow_enter_escape_IME_plain_text_focus_preserving_pointer_choice_explicit_error_retry_empty_success_native_row_identity_and_AI_type_target_reset',
		'query_transport' => 'repeated_native_fields_preserved_for_pretty_and_rest_route_roots_endpoint_defaults_replaced_without_losing_other_endpoint_parameters',
		'fixtures'        => array( 'src/components/form/__tests__/ItemAutocomplete.test.tsx', 'src/components/form/__tests__/EditorRowOwnership.test.tsx', 'src/utils/__tests__/libraryReadRequest.test.ts', 'tests/searches-rest-boundary-regression.php', 'tests/integration/required-rest-read-rehearsal.php' ),
		'retired'         => array( 'unchecked_any_item_lookup_rows', 'api_fetch_bootstrap_nonce_middleware_for_this_read', 'out_of_order_results_and_failure_as_empty', 'callback_closure_or_position_as_selection_target', 'repeated_exclusion_collapse' ),
		'limits'          => array( 'bounded_candidate_window_not_exhaustive_post_policy_search', 'canonical_policy_deny_and_unavailable_remain_omitted', 'non_editor_policy_internal_cleared_diagnostics_not_repaired_here', 'redacted_editor_catalogue_diagnostics_retain_ADR0006_other_mutable_dtos_separate', 'installed_and_device_acceptance' ),
	) === ( $inventory['rest']['item_lookup_selection'] ?? null ),
	'Item lookup must qualify native candidates and own query, logical destination and captured principal through selection without failure-as-empty.'
);

phase0_contract_inventory_assert(
	array(
		'source'       => array(
			'path'    => 'src/components/form/MetadataFields.tsx',
			'anchors' => array( 'MappedMetadataFields', 'CustomMetadataFields' ),
		),
		'admission'    => array(
			'path'    => 'src/components/form/editorMetadataDraft.ts',
			'anchors' => array( 'readMetadataField', 'readCustomMetadataField', 'changeMetadataField', 'changeCustomMetadataField' ),
		),
		'consumers'    => array( 'src/components/form/DynamicFieldRenderer.tsx', 'src/components/form/StructureBuilder.tsx' ),
		'draft'        => 'typed_root_set_state_and_unit_occurrence_auxiliary_update_contracts_current_functional_metadata_changes_compose_before_parent_commit_preserve_logical_row_identity_and_unowned_extensions',
		'fields'       => array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_display', 'date_end' ),
		'presentation' => 'own_native_string_finite_number_and_null_absence_cells_zero_retained_no_object_stringification_unsupported_mappings_or_values_disabled_with_feedback_no_eager_payload_normalization',
		'dates'        => 'canonical_display_and_endpoint_text_controls_preserve_partial_dates_timestamps_and_untouched_nulls_retired_unit_date_alias',
		'extensions'   => 'current_extra_data_own_keys_functional_merge_preserves_opaque_values_native_indexed_or_empty_arrays_readable_no_reconstruction_of_unavailable_containers',
		'ordering'     => 'named_native_button_handles_sortable_keyboard_sensor_and_touch_ownership_metadata_follows_logical_unit_through_reorder',
		'persistence'  => array(
			'source'    => array(
				'path'   => 'free-library/includes/services/class-free-library-structure-service.php',
				'anchor' => 'save_hierarchical_children',
			),
			'input'     => array(
				'path'   => 'free-library/includes/core/class-free-library-item-input.php',
				'anchor' => 'validate_node',
			),
			'forwarded' => 'publisher_container_title_identifier_1_identifier_2_join_existing_conditional_canonical_fields_isset_omitted_null_preserve_empty_clears_zero_forwarded_current_writer_sanitizes',
			'admission' => 'eight_active_text_fields_null_or_finite_scalar_only_complex_values400_with_dotted_path_before_effects_legacy_error_priority_terminal_skipping_and_date_end_normalizer_retained',
		),
		'fixtures'     => array( 'src/components/form/__tests__/DynamicFieldRenderer.test.tsx', 'src/components/form/__tests__/EditorRowOwnership.test.tsx', 'src/components/form/__tests__/BibliographicDatePrecision.test.tsx', 'tests/item-input-contract.test.php', 'tests/hierarchy-reference-completion.test.php', 'tests/integration/class-editorial-hierarchy-reference-db.php' ),
		'retired'      => array( 'raw_any_structure_units_occurrences_resources_and_metadata_renderer_contracts', 'captured_extra_data_object_spread_that_overwrites_pending_sibling_edits', 'canonical_child_metadata_displayed_but_not_forwarded', 'unit_date_fallback_not_emitted_or_accepted_by_current_item_contract' ),
		'limits'       => array( 'details_step_full_form_and_other_editor_dtos_remain', 'no_full_form_atomicity_or_general_extension_editor', 'native_browser_installed_and_provider_acceptance_recorded_separately' ),
	) === ( $inventory['rest']['editor_metadata_fields'] ?? null ),
	'Metadata controls must compose on current drafts, retain opaque state and forward canonical nested fields through preflighted native writers.'
);

phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'src/components/wizard/ParentItemSelector.tsx',
			'anchor' => 'ParentItemSelector',
		),
		'read_owner'      => array(
			'path'   => 'src/components/wizard/useParentItemLookup.ts',
			'anchor' => 'useParentItemLookup',
		),
		'admission'       => array(
			'path'    => 'src/components/wizard/parentItemRecords.ts',
			'anchors' => array(
				'readParentItemId',
				'readParentItem',
				'readParentItemChoices',
			),
		),
		'consumer'        => 'src/components/wizard/DetailsStep.tsx',
		'draft'           => 'typed_consumed_details_and_recommendation_fields_functional_current_updates_preserve_opaque_extensions_single_parent_publisher_update_reproves_current_type_and_parent_module_stable_autofill_callout',
		'query'           => 'existing_two_character_300ms_broad_catalogue_items_search_per_page10_root_child_draft_pending_scope_and_native_publisher_preserved_not_replaced_by_published_root_title_lookup',
		'records'         => 'copied_exact_positive_safe_integer_id_string_title_and_publisher_complete_unique_max10_page_no_alias_or_write_authority_inference',
		'ownership'       => 'captured_initial_principal_nonce_endpoint_current_type_parent_raw_query_and_attempt_abort_stale_responses_and_delivered_choices_sticky_local_or_native_nonce_retirement_no_refresh_or_replay',
		'selected_parent' => 'exact_normal_item_id_title_read_failure_retains_controlled_parent_for_explicit_retry_or_removal_no_silent_clear_or_cross_parent_title_reuse',
		'publisher'       => 'existing_nonempty_parent_publisher_autofill_empty_preserves_current_publisher_removal_keeps_publisher',
		'interaction'     => 'named_combobox_listbox_plain_titles_keyboard_ime_escape_and_focus_explicit_loading_error_retry_and_clean_empty_feedback_phone_dark_and_eink',
		'fixtures'        => array(
			'src/components/wizard/__tests__/DetailsStep.test.tsx',
			'src/components/wizard/__tests__/ParentItemSelector.test.tsx',
		),
		'retired'         => array(
			'details_step_any_contracts_and_nested_component_definition',
			'uncancelled_parent_search_and_title_effects',
			'silent_parent_failures_and_failure_as_empty',
			'captured_full_draft_spreads_and_double_parent_updates',
		),
		'limits'          => array(
			'unchanged_catalogue_diagnostics_and_server_parent_authority',
			'remaining_root_import_and_full_form_dtos',
			'no_new_save_atomicity_provider_or_installed_acceptance',
		),
	) === ( $inventory['rest']['wizard_details'] ?? null ),
	'Wizard details must own copied native parent metadata and current draft/session completion without changing catalogue or save authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'      => array(
			'path'   => 'free-library/includes/services/class-free-library-item-write-service.php',
			'anchor' => 'Free_Library_Item_Write_Service::add_item_references',
		),
		'admission'   => array(
			'path'     => 'free-library/includes/core/class-free-library-item-input.php',
			'anchor'   => 'Free_Library_Item_Input::normalize_reference_additions',
			'contract' => 'root_only_list_max_500_positive_exact_native_or_decimal_PHP_int_IDs_first_seen_dedup_reject_null_mixed_references_and_recursive_children_before_effects',
		),
		'coordinator' => array(
			'path'   => 'free-library/includes/services/class-free-library-structure-service.php',
			'anchor' => 'Free_Library_Structure_Service::update_structure',
		),
		'rest'        => array(
			'path'     => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
			'contract' => 'existing_full_form_route_forwards_additions_existing_member_and_group_privileged_field_stripping_no_new_grant',
		),
		'frontend'    => array(
			'path'     => 'src/utils/editorReferences.ts',
			'anchor'   => 'readEditorReferenceAdditions',
			'contract' => 'only_explicit_reuse_choices_as_additions_omit_unobserved_reference_family_and_empty_legacy_related_materials_placeholder_reject_unfinished_lossy_or_oversized_choices',
		),
		'storage'     => 'existing_InnoDB_relationship_transaction_or_savepoint_parent_and_sorted_target_locks_requested_DISTINCT_membership_only_INSERT_absent_targets_after_current_signed_nullable_maximum_no_rewrite_of_old_tuples',
		'completion'  => 'checked_native_insert_1_unique_acknowledged_IDs_bounded_exact_new_tuple_postimage_NULL_new_metadata_finite_failure_and_owned_or_borrowed_rollback',
		'retained'    => 'old_ordered_duplicates_row_identity_opaque_metadata_other_relation_families_and_explicit_references_replacement_semantics',
		'tests'       => array(
			'tests/item-input-contract.test.php',
			'tests/hierarchy-reference-completion.test.php',
			'tests/rest-controller-regressions.php',
			'tests/integration/class-editorial-hierarchy-reference-db.php',
			'src/components/__tests__/ItemFormReferences.test.tsx',
			'src/utils/__tests__/editorReferences.test.ts',
		),
		'limits'      => array(
			'no_new_read_authority_route_schema_provider_or_worker',
			'full_form_earlier_effects_and_revision_advancement_remain_separate',
			'root_edit_projection_and_recursive_submit_DTOs_remain',
			'native_and_aggregate_source_qualification_only_package_and_deployment_acceptance_separate',
		),
	) === ( $inventory['rest']['item_reference_additions'] ?? null ),
	'Root reference additions must preserve unobserved tuples under the existing authority and relationship transaction owner.'
);

phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'src/components/form/editorItemEnvelope.ts',
			'anchor' => 'readEditorItemEnvelope',
		),
		'consumer'  => array(
			'path'   => 'src/components/ItemForm.tsx',
			'anchor' => 'ItemFormEditor',
		),
		'contract'  => 'exact_root_target_observed_parent_status_terms_collections_authors_versions_structure_and_auxiliary_before_draft_application_canonical_positive_revision_or_existing_no_save_outcome',
		'selection' => 'native_terms_type_and_content_category_term_id_rows_only_first_type_and_source_ordered_categories_collections_preserve_duplicates_no_root_type_term_id_term_id_alias_or_taxonomy_fallback',
		'rows'      => 'copied_array_containers_with_contributor_version_and_child_rows_admitted_by_their_own_consumers_before_draft_application',
		'tests'     => array(
			'src/components/form/__tests__/editorItemEnvelope.test.ts',
			'src/components/__tests__/ItemFormRevision.test.tsx',
			'src/components/form/test-fixtures/editorItemFixtures.ts',
			'tests/integration/class-editorial-hierarchy-reference-db.php',
		),
		'limits'    => array(
			'wider_staging_provider_and_save_lifecycles_remain',
			'no_new_read_policy_type_cardinality_traversal_limit_or_installed_readiness_claim',
			'native_and_aggregate_source_qualification_only_package_and_deployment_acceptance_separate',
		),
	) === ( $inventory['rest']['editor_item_envelope'] ?? null ),
	'Current root editor reads must preserve observed identities and nullable contributor relationships under their existing owners.'
);

phase0_contract_inventory_assert(
	array(
		'owner'     => array(
			'path'   => 'free-library/includes/core/class-free-library-item-edit-read-context.php',
			'anchor' => 'Free_Library_Item_Edit_Read_Context',
		),
		'consumers' => array(
			array(
				'path'   => 'free-library/includes/services/class-free-library-item-read-service.php',
				'anchor' => 'get_item_for_edit',
			),
			array(
				'path'   => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
				'anchor' => 'get_item',
			),
		),
		'origin'    => 'one_captured_current_actor_and_original_database_identity_reproved_after_callbacks_and_before_data_or_error_emission_no_replacement_principal_or_driver',
		'admission' => 'existing_explicit_principal_item_edit_helper_on_original_root_and_child_preimages_no_parent_or_read_grant_inference',
		'hierarchy' => 'complete_or_refused_existing_row_depth_response_budgets_and_type_periodical_exclusions_unchanged_child_admission_precedes_media_and_author_reads',
		'media'     => 'root_media_skips_child_queries_and_preserves_its_distinct_caller_owned_authoring_authority_no_new_Library_edit_requirement',
		'failure'   => 'canonical_denial403_context_or_authority_unavailable503_original_stable_provider_and_database_exceptions_preserved',
		'tests'     => array(
			'tests/item-edit-read-context-regression.php',
			'tests/item-read-policy-boundary-regression.php',
			'tests/item-read-editable-canonical-media-regression.php',
			'tests/rest-controller-regressions.php',
			'tests/integration/required-rest-read-rehearsal.php',
		),
		'limits'    => array(
			'no_new_writer_policy_gateway_revision_idempotency_or_transaction_guarantee',
			'source_native_package_browser_and_installed_acceptance_recorded_separately',
		),
	) === ( $inventory['rest']['editor_read_context'] ?? null ),
	'Authoring reads must keep their original actor and database, admit every included editable row and preserve separate root-media authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'           => array(
			'path'    => 'src/components/form/editorAuthors.ts',
			'read'    => 'readEditorAuthors',
			'payload' => 'editorAuthorPayload',
		),
		'backend'          => array(
			'path'     => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchor'   => 'Free_Library_Item_Read_Service::get_item_for_edit',
			'contract' => 'selected_display_name_required_NULL_or_text_exact_no_empty_fallback_or_stripslashes_other_public_formatting_unchanged',
		),
		'row_projection'   => array(
			'path'     => 'free-library/includes/core/class-free-library-author-response-projection.php',
			'anchor'   => 'Free_Library_Author_Response_Projection::record',
			'contract' => 'declared_physical_author_fields_plus_explicit_relation_cells_before_existing_edit_enrichment_unknown_columns_omitted_values_and_producer_rows_preserved',
		),
		'member_hardening' => array(
			'path'     => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
			'presence' => 'Free_Library_REST_Items_Controller::prepare_item_data_for_save',
			'anchor'   => 'Free_Library_REST_Items_Controller::harden_member_recommendation',
			'contract' => 'observed_author_family_and_rows_retain_raw_allowed_selector_name_role_credit_for_shared_writer_rejection_or_normalization_profile_fields_stripped',
		),
		'writer'           => array(
			'path'     => 'free-library/includes/services/class-free-library-item-write-service.php',
			'anchor'   => 'Free_Library_Item_Write_Service::preflight_author_selectors',
			'contract' => 'shared_effect_free_canonical_selector_and_nonempty_by_name_identity_before_profile_or_relationship_effects_all_admitted_rows_resolve_no_truthy_name_gate',
		),
		'read_contract'    => 'canonical_positive_Library_author_id_exact_role_nullable_relationship_credit_and_whitelisted_presentation_no_parseInt_or_WordPress_link_classification_inference',
		'payload_contract' => 'supplied_nonzero_ID_projects_author_id_role_display_name_only_no_shared_profile_replay_staged_zero_or_absent_ID_keeps_existing_by_name_inputs_and_backend_admission',
		'authority'        => 'existing_principal_and_canonical_relationship_writer_owns_existence_role_text_normalization_and_profile_guards_no_new_identity_resolution_or_policy',
		'tests'            => array(
			'src/components/form/__tests__/editorAuthors.test.ts',
			'src/components/__tests__/ItemFormRevision.test.tsx',
			'src/components/__tests__/ItemFormEpubImport.test.tsx',
			'src/components/form/__tests__/AuthorRepeaterSelection.test.tsx',
			'tests/item-read-policy-boundary-regression.php',
			'tests/rest-controller-regressions.php',
			'tests/item-write-relationship-failure-regression.php',
			'tests/integration/class-editorial-hierarchy-reference-db.php',
		),
		'limits'           => array(
			'finite_plain_zero_and_structured_person_proof_is_not_wider_profile_lifecycle_or_whole_form_atomicity',
			'wider_profile_lifecycles_remain',
			'source_and_native_qualification_only_package_and_deployment_separate',
		),
	) === ( $inventory['rest']['editor_item_contributors'] ?? null ),
	'Current root editor reads must preserve observed identities and nullable contributor relationships under their existing owners.'
);

phase0_contract_inventory_assert(
	array(
		'source'   => array(
			'path'   => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchor' => 'Free_Library_Item_Read_Service::VERSION_ROW_KEYS',
		),
		'contract' => 'same_declared_physical_version_mask_for_root_recursive_edit_and_nested_public_rows_before_existing_caller_enrichment_no_unknown_database_columns',
		'fidelity' => 'stored_values_key_order_opaque_source_metadata_and_nontrashed_history_retained_derived_source_filenames_remain_caller_owned_no_producer_mutation',
		'tests'    => array(
			'tests/item-read-editable-canonical-media-regression.php',
			'tests/item-read-recursive-media-projection-regression.php',
			'tests/item-read-sql-boundary-regression.php',
		),
		'limits'   => array(
			'finite_keys_are_not_full_editor_value_admission_or_new_read_authority',
			'source_qualification_only_package_and_installed_acceptance_remain',
		),
	) === ( $inventory['rest']['editor_item_version_rows'] ?? null ),
	'Editor version rows share declared physical fields while preserving stored history and existing enrichment.'
);

phase0_contract_inventory_assert(
	array(
		'source'     => array(
			'path'   => 'src/components/form/editorRootMetadata.ts',
			'anchor' => 'readEditorRootMetadata',
		),
		'consumer'   => array(
			'path'   => 'src/components/ItemForm.tsx',
			'anchor' => 'ItemFormEditor',
		),
		'contract'   => 'copied_observed_root_metadata_text_and_native_boolean_or_safe_integer_flags_before_draft_application_finite_recommendation_kind_no_truthy_or_object_text_coercion',
		'presence'   => 'always_emitted_metadata_cells_required_recommendation_details_required_for_native_1_or_true_other_admitted_flag_omissions_follow_producer',
		'extensions' => 'outer_object_array_or_null_exact_container_and_opaque_nested_values_retained_missing_refuses_load',
		'completion' => 'nullable_end_date_and_zero_text_preserved_existing_load_refusal_and_fresh_retry_owner_no_new_metadata_or_save_authority',
		'tests'      => array(
			'src/components/form/__tests__/editorRootMetadata.test.ts',
			'src/components/__tests__/ItemFormRevision.test.tsx',
			'src/translation/__tests__/resourceTranslation.test.ts',
		),
		'limits'     => array(
			'wider_staging_provider_and_save_lifecycles_remain',
			'imported_and_regional_language_values_display_exactly_no_new_normalization_authority',
			'source_and_asset_qualification_only_package_and_deployment_acceptance_remain',
		),
	) === ( $inventory['rest']['editor_root_metadata'] ?? null ),
	'Editable root metadata must be admitted before draft application while opaque containers and separate response/save owners remain intact.'
);

phase0_contract_inventory_assert(
	array(
		'sources'          => array(
			'media'    => array(
				'path'    => 'src/components/form/editorMediaResponse.ts',
				'anchors' => array(
					'readEditorCover',
					'readEditorVersions',
				),
			),
			'tree'     => array(
				'path'   => 'src/components/form/editorTreeResponse.ts',
				'anchor' => 'readEditorMaterials',
			),
			'save'     => array(
				'path'    => 'src/components/form/editorSavePayload.ts',
				'anchors' => array(
					'editorVersionPayload',
					'editorChildPayload',
					'readEditorSaveResponse',
				),
			),
			'language' => array(
				'path'   => 'src/components/form/LanguagePicker.tsx',
				'anchor' => 'LanguagePicker',
			),
		),
		'admission'        => 'observed_cover_and_consumed_version_tree_cells_before_any_root_draft_setter_canonical_positive_ids_native_integer_flag_strings_without_truthiness_source_order_and_nontrashed_history_preserved',
		'extensions'       => 'opaque_source_metadata_and_child_object_array_or_NULL_extensions_preserved_unknown_response_columns_and_flat_media_aliases_never_replayed',
		'children'         => 'explicit_type_and_status_retained_language_control_projects_language_code_canonical_author_id_role_and_nullable_credit_only_no_shared_profile_replay_new_child_omission_preserves_existing_inheritance',
		'backend_credits'  => array(
			'path'     => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchor'   => 'Free_Library_Item_Read_Service::get_related_materials_for_edit_recursive',
			'contract' => 'finite_physical_author_record_plus_exact_raw_role_and_required_NULL_or_text_credit_malformed_descendant_refuses_whole_read_no_provider_enrichment',
		),
		'completion'       => 'positive_native_saved_id_exact_edit_target_and_observed_status_before_navigation_malformed_success_retains_draft_and_blocks_duplicate_save_under_existing_editor_principal_nonce_owner',
		'language_display' => 'finite_text_registry_labels_plus_exact_current_unlisted_value_no_implicit_selection_or_imported_language_rewrite_backend_normalization_remains_authoritative',
		'tests'            => array(
			'src/components/form/__tests__/editorMediaResponse.test.ts',
			'src/components/form/__tests__/editorTreeResponse.test.ts',
			'src/components/form/__tests__/LanguagePicker.test.tsx',
			'src/components/__tests__/ItemFormCanonicalMedia.test.tsx',
			'src/components/__tests__/ItemFormRevision.test.tsx',
			'tests/item-read-editable-canonical-media-regression.php',
			'tests/integration/class-editorial-hierarchy-reference-db.php',
		),
		'limits'           => array(
			'no_whole_form_atomicity_creation_idempotency_new_policy_or_general_traversal_budget',
			'wider_staging_provider_and_profile_lifecycles_remain',
			'source_assets_and_disposable_native_qualification_only_package_browser_and_installed_acceptance_separate',
		),
	) === ( $inventory['rest']['editor_media_tree_save'] ?? null ),
	'Editor media, tree, canonical submission and completion retain their observed fields and existing owners.'
);

phase0_contract_inventory_assert(
	array(
		'source'       => array(
			'path'   => 'src/components/modals/aiImportData.ts',
			'anchor' => 'readAIImport',
		),
		'callers'      => array(
			'src/components/modals/AIModeModal.tsx',
			'src/components/ItemForm.tsx',
		),
		'input'        => 'whole_JSON_object_or_single_JSON_code_block_unknown_consumed_fields_validated_before_draft_callback',
		'fields'       => 'copied_text_finite_bibliographic_scalars_structured_or_literal_names_no_claimed_author_identity_or_unrecognized_top_level_authority',
		'categories'   => 'current_flat_native_rows_in_prompt_known_positive_IDs_only_unique_choices',
		'extensions'   => 'only_supplied_nonempty_edition_and_place_no_implicit_empty_clear',
		'source_links' => array(
			'source'         => 'src/utils/editorMedia.ts',
			'anchor'         => 'updateEditorImportedLink',
			'ownership'      => 'separate_book_and_AI_refs_exact_nonserialized_WeakMap_row_identity_and_unchanged_source_no_saved_row_repurpose',
			'recommendation' => 'existing_current_main_URL_helper_new_identity_and_retained_old_rows_selected_only_save',
		),
		'completion'   => 'current_dialog_generation_and_step_owns_success_timer_cleanup_on_context_change_and_unmount',
		'retired'      => array(
			'AIService_wrapper_unused_generatePrompt_and_duplicate_category_walk',
			'unchecked_pasted_JSON_draft_and_greedy_object_extraction',
			'AI_URL_whole_media_list_replacement',
			'unowned_success_close_timer',
		),
		'tests'        => array(
			'src/components/modals/__tests__/aiImportData.test.ts',
			'src/components/modals/__tests__/AIModeModal.test.tsx',
			'src/components/__tests__/ItemFormEpubImport.test.tsx',
			'src/components/__tests__/ItemFormBookLink.test.tsx',
			'src/utils/__tests__/editorImportedLink.test.ts',
			'src/components/modals/__tests__/clipboardFeedback.test.tsx',
		),
		'limits'       => array(
			'root_edit_projection_and_full_submit_DTOs_remain',
			'canonical_save_policy_and_provider_authority_unchanged',
			'no_new_AI_provider_or_network_endpoint',
		),
	) === ( $inventory['rest']['editor_metadata_import'] ?? null ),
	'Pasted metadata must be validated before draft application, retain canonical source and contributor authority, and own its dialog completion.'
);

phase0_contract_inventory_assert(
	array(
		'source'         => array(
			'path'   => 'src/utils/importedAuthor.ts',
			'anchor' => 'readImportedAuthor',
		),
		'consumers'      => array( 'src/components/modals/useBookSearch.ts', 'src/components/ItemForm.tsx' ),
		'transport'      => 'first_visible_100_page_1_with_original_nonce',
		'admission'      => 'native_200_exact_total_and_pages_complete_body_canonical_rows_sole_casefold_exact_name',
		'book_failure'   => 'existing_selection_error_without_partial_author_application',
		'epub_failure'   => 'retain_embedded_name_without_identity_on_failed_incomplete_or_ambiguous_lookup',
		'epub_ownership' => 'current_import_generation_editor_principal_and_endpoint_before_and_after_each_await_no_obsolete_followup_lookup_or_cover_cleanup_failures_use_nonempty_text_only_with_existing_safe_fallback',
		'identity'       => 'visible_candidate_admission_only_canonical_writer_and_policy_retain_identity_and_save_concurrency',
		'tests'          => array( 'src/components/__tests__/ItemFormEpubImport.test.tsx', 'src/components/modals/__tests__/bookSearchResults.test.ts', 'src/components/modals/__tests__/BookSearchModal.test.tsx', 'src/utils/__tests__/authorRecords.test.ts' ),
		'retired'        => array( 'unchecked_epub_first_name_match', 'book_only_author_reader_copy' ),
		'limits'         => array( 'wider_staging_provider_and_creation_idempotency_contracts_remain', 'package_and_deployment_acceptance_remain_separate' ),
	) === ( $inventory['rest']['editor_imported_authors'] ?? null ),
	'Book and EPUB imports must share complete visible author admission while retaining original editor ownership and canonical save authority.'
);

phase0_contract_inventory_assert(
	array(
		'source'         => array(
			'path'   => 'src/components/wizard/ContentStep.tsx',
			'anchor' => 'ContentStep',
		),
		'consumers'      => array(
			'src/components/ItemForm.tsx',
			'src/components/wizard/ReviewStep.tsx',
		),
		'media_model'    => array(
			'path'    => 'src/utils/editorMedia.ts',
			'anchors' => array(
				'selectEditorRecommendationLink',
				'updateEditorRecommendationLink',
				'isRecommendationUrl',
			),
		),
		'draft'          => 'typed_content_cover_and_review_contracts_functional_root_changes_preserve_pending_metadata_current_language_and_opaque_fields_existing_private_activity_preference_retained',
		'scope'          => 'committed_route_type_recommendation_occurrence_generation_and_keyed_controls_retire_old_media_cover_track_and_auxiliary_callbacks_including_aba_and_unmount_existing_upload_principal_owners_retained_preview_dialog_state_retired_before_async_cleanup_no_old_completion_clear',
		'recommendation' => 'current_main_url_selection_not_array_position_saved_source_change_creates_new_draft_identity_retains_old_rows_one_unsaved_source_while_typing_exact_original_can_be_reselected',
		'submission'     => 'only_selected_syntactically_valid_http_https_url_upsert_primary1_and_empty_delete_versions_no_history_or_other_media_replay_server_public_url_and_write_admission_retained',
		'review'         => 'scoped_ids_current_private_unlisted_activity_and_access_updates_unlisted_clears_activity_current_private_unlisted_or_forced_state_refuses_queued_activity_enable',
		'persistence'    => array(
			'path'     => 'free-library/includes/services/class-free-library-media-service.php',
			'anchors'  => array(
				'save_versions',
				'complete_recommendation_url_primary',
			),
			'contract' => 'checked_target_recommendation0or1_first_explicit_stored_url_main_primary_after_successful_upserts_one_conditional_update_and_bounded_aggregate_noop0_allowed_other_source_cells_and_rows_retained_ordinary_and_no_primary_unchanged_finite_uncertainty_no_rollback_claim',
		),
		'fixtures'       => array(
			'src/components/wizard/__tests__/ContentStep.test.tsx',
			'src/components/wizard/__tests__/ReviewStep.test.tsx',
			'src/components/form/__tests__/EditorRowOwnership.test.tsx',
			'src/components/form/__tests__/CanonicalMediaEditors.test.tsx',
			'src/components/__tests__/ItemFormCanonicalMedia.test.tsx',
			'tests/media-version-persistence-regression.php',
			'tests/localization-media-regression.php',
			'tests/integration/class-editorial-hierarchy-reference-db.php',
		),
		'retired'        => array(
			'content_and_review_any_draft_contracts',
			'captured_root_replacement_and_cross_context_media_callbacks',
			'first_row_recommendation_source_repurposing_and_implicit_other_version_removal',
			'duplicate_primary_recommendation_urls_after_selected_source_upsert',
			'generic_file_editor_recommendation_prop_coercion_and_duplicate_presentation',
		),
		'limits'         => array(
			'wider_staging_provider_and_cross_client_revision_contracts',
			'no_full_form_atomicity_or_new_media_delete_authority',
			'installed_provider_physical_device_and_release_evidence_separate',
		),
	) === ( $inventory['rest']['editor_content_media'] ?? null ),
	'Wizard content and review must retain current draft ownership and canonical recommendation source identities through checked primary completion.'
);

$reader_copy = $inventory['rest']['reader_copy_feedback'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_copy )
	&& 'src/hooks/useCopyFeedback.ts' === $reader_copy['source']['path']
	&& 'useCopyFeedback' === $reader_copy['source']['anchor']
	&& 'rest.reader_copy_feedback' === $annotation_writes['clipboard_owner']
	&& 'committed_reader_plus_exact_payload_selection_or_saved_snapshot_latest_started_copy_only' === $reader_copy['scope']
	&& 'success_only_after_native_completion_hide_on_scope_or_owner_change_owned_two_second_timer_cleanup_no_old_completion_or_timer_effect' === $reader_copy['feedback']
	&& 'anonymous_current_readers_can_copy_missing_throwing_or_rejected_clipboard_is_finite_false_authorized_citation_save_remains_independent' === $reader_copy['availability']
	&& array( 'CitationModal', 'EmbedModal', 'EmbedCollectionModal', 'AIModeModal', 'ItemCardActions', 'ItemSidebarActions' ) === $reader_copy['passive_callers']
	&& 'open_dialog_entity_and_exact_value_or_current_item_and_actual_link_no_obsolete_notifications' === $reader_copy['passive_scope']
	&& 'current_owned_native_outcome_only_missing_or_throwing_api_is_failure_observer_failure_does_not_change_native_result' === $reader_copy['observer'],
	'Reader copy feedback must retain current read ownership, refuse stale completions and tolerate optional clipboard APIs without gating authorized citation persistence.'
);

$metadata_policy_availability = $inventory['rest']['item_metadata_policy_availability'] ?? null;
phase0_contract_inventory_assert(
	array(
		'policy'           => array(
			'path'    => 'free-library/includes/core/class-free-library-policy-service.php',
			'anchors' => array( 'decide_item_metadata_view', 'evaluate_legacy_item_access', 'collection_share_token_allows_item', 'collection_share_grant_allows_item' ),
		),
		'consumer'         => array(
			'path'    => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchors' => array( 'get_items', 'get_item', 'anonymous_projection_requires_concealment', 'enrich_items', 'get_batch_references', 'format_item_response', 'get_related_materials_recursive' ),
		),
		'native_reads'     => array( 'item_grant', 'groups', 'collection_token', 'collection_grant' ),
		'gateway'          => array(
			'path'        => 'free-library/includes/core/class-free-library-lms-adapter.php',
			'anchors'     => array( 'authorize_projection', 'gateway_readiness', 'normalize_decision' ),
			'unavailable' => 'normalized_unavailable_sets_invocation_availability_false_boolean_access_remains_false_no_native_or_legacy_fallback',
			'denial'      => 'clean_deny_and_ambiguous_ownership_no_grant_anonymous_direct_owned_or_ambiguous_including_drafts_404_authenticated_clean_deny_403_child_omission',
		),
		'root_admission'   => 'canonical_metadata_decision_only_no_auxiliary_item_grant_query_private_owned_or_ambiguous_anonymous_denial_404',
		'observation'      => 'one_invocation_optional_boolean_reference_no_global_marker_or_permission_cache',
		'unavailable'      => 'allowed_false_legacy_item_metadata_unavailable_before_later_native_fallback',
		'consumer_failure' => 'whole_response_503_no_partial_outline_or_raw_diagnostics_except_anonymous_direct_owned_or_ambiguous_root_404',
		'absence'          => 'clean_empty_and_policy_denial_keep_existing_omission_and_valid_authority_shortcuts',
		'legacy_boolean'   => 'unavailable_is_false_never_a_truthy_error_object',
		'limits'           => array( 'aggregate_package_browser_and_installed_acceptance_remain_open', 'content_delivery_and_write_preflight_policy_envelopes_unchanged' ),
	) === $metadata_policy_availability,
	'Item metadata policy reads must distinguish unavailable native or gateway evidence without partial success or a cached permission grant.'
);

$read_credentials = $inventory['rest']['client_read_credentials'] ?? null;
$read_scope       = 'captured_presentation_reads_and_explicit_authenticated_highlight_commands_no_new_authority';
phase0_contract_inventory_assert(
	is_array( $read_credentials )
	&& array(
		'path'   => 'src/utils/editorSession.ts',
		'anchor' => 'readSessionHeaders',
	) === $read_credentials['source']
	&& 'src/utils/libraryReadRequest.ts' === $read_credentials['transport']
	&& 'anonymous_no_cookie_nonce_authenticated_exact_captured_value_even_empty_no_downgrade' === $read_credentials['authentication']
	&& 'existing_share_token_headers_and_scope_ownership_retained' === $read_credentials['sharing']
	&& $read_scope === $read_credentials['scope']
	&& array(
		'other_legacy_apiFetch_and_authenticated_only_owners_keep_their_recorded_scope',
		'native_core_probe_is_not_candidate_package_or_browser_qualification',
	) === $read_credentials['limits'],
	'Captured anonymous GETs must omit cookie nonces; authenticated GETs preserve their captured value and cannot silently become anonymous.'
);

$highlight_client = $inventory['rest']['highlight_client'] ?? array();
phase0_contract_inventory_assert(
	'src/services/highlights.ts' === ( $highlight_client['source']['path'] ?? null )
	&& array(
		'getHighlights',
		'setItemHighlighted',
		'saveHighlightSettings',
	) === ( $highlight_client['source']['anchors'] ?? null )
	&& 'src/utils/highlightRecords.ts' === ( $highlight_client['admission']['path'] ?? null )
	&& 'src/components/highlights/useHighlightOwner.ts' === ( $highlight_client['owner']['path'] ?? null )
	&& in_array( $highlight_client['owner']['path'], $read_credentials['consumers'], true )
	&& array(
		'registry'       => 100,
		'search_page'    => 12,
		'settings_limit' => array( 1, 24 ),
	) === ( $highlight_client['bounds'] ?? null ),
	'Highlights must register their bounded admission and captured owner alongside the existing read transport.'
);
phase0_contract_inventory_assert(
	array(
		'src/utils/__tests__/highlightRecords.test.ts',
		'src/components/__tests__/HighlightsRead.test.tsx',
		'tests/highlights-contract.test.php',
	) === ( $highlight_client['fixtures'] ?? null ),
	'Behavior fixtures own highlight lifetime, acknowledgement and server-authority proof.'
);

$setup_client = $inventory['rest']['setup_client'] ?? array();
phase0_contract_inventory_assert(
	'src/setup/types.ts' === ( $setup_client['source']['path'] ?? null )
	&& 'src/hooks/useManagementOwner.ts' === ( $setup_client['owner']['path'] ?? null )
	&& 'src/utils/managementSession.ts' === ( $setup_client['bootstrap']['path'] ?? null )
	&& 'src/setup/usePublicPresentation.ts' === ( $setup_client['presentation_commands']['path'] ?? null )
	&& 'src/setup/useAdoptionCandidates.ts' === ( $setup_client['adoption_candidates']['path'] ?? null )
	&& 'src/setup/useAdoptionWorkflow.ts' === ( $setup_client['adoption_workflow']['path'] ?? null )
	&& 'useAdoptionWorkflow' === ( $setup_client['adoption_workflow']['anchor'] ?? null )
	&& array(
		'src/setup/SetupAssistant.tsx',
		'src/components/manage/CataloguePresentation.tsx',
	) === ( $setup_client['consumers'] ?? null )
	&& array(
		'src/setup/__tests__/SetupAssistant.test.tsx',
		'src/setup/__tests__/SetupOwnership.test.tsx',
		'tests/setup-assistant-ui-contract.test.mjs',
	) === ( $setup_client['fixtures'] ?? null ),
	'Setup must register its captured client, public-presentation and adoption workflow owners with their behavioral fixtures.'
);

$settings_client = $inventory['rest']['library_settings_client'] ?? array();
phase0_contract_inventory_assert(
	'src/services/librarySettings.ts' === ( $settings_client['source']['path'] ?? null )
	&& 'src/utils/librarySettingsRecords.ts' === ( $settings_client['admission']['path'] ?? null )
	&& ( $setup_client['bootstrap'] ?? null ) === ( $settings_client['bootstrap'] ?? null )
	&& ( $setup_client['owner'] ?? null ) === ( $settings_client['owner'] ?? null )
	&& 'src/components/manage/useLibrarySettings.ts' === ( $settings_client['workflow']['path'] ?? null )
	&& 'src/components/manage/LibrarySettings.tsx' === ( $settings_client['consumer'] ?? null )
	&& array(
		'published_pages'      => 201,
		'revealed_key_hide_ms' => 60000,
	) === ( $settings_client['bounds'] ?? null )
	&& array(
		'src/components/__tests__/LibrarySettingsOwnership.test.tsx',
		'src/utils/__tests__/librarySettingsRecords.test.ts',
		'src/services/__tests__/librarySettings.test.ts',
	) === ( $settings_client['fixtures'] ?? null ),
	'Settings must register finite redacted admission, captured management ownership and explicit uncertain-completion review with their fixtures.'
);

$catalogue_reads = $inventory['rest']['catalogue_reads'] ?? null;
phase0_contract_inventory_assert(
	array(
		'sources'          => array(
			array(
				'path'   => 'src/components/Browse.tsx',
				'anchor' => 'Browse',
			),
			array(
				'path'   => 'src/hooks/useCatalogueRead.ts',
				'anchor' => 'useCatalogueRead',
			),
			array(
				'path'   => 'src/hooks/useCatalogueFacets.ts',
				'anchor' => 'useCatalogueFacets',
			),
			array(
				'path'   => 'src/hooks/useLibraryRegistryRead.ts',
				'anchor' => 'useLibraryRegistryRead',
			),
			array(
				'path'   => 'src/utils/cataloguePageRead.ts',
				'anchor' => 'readCataloguePage',
			),
			array(
				'path'   => 'src/utils/catalogueMetadata.ts',
				'anchor' => 'readCatalogueLanguages',
			),
			array(
				'path'   => 'src/utils/catalogueQuickFilter.ts',
				'anchor' => 'applyCatalogueQuickFilter',
			),
		),
		'transport'        => 'captured_libraryReadResponse_and_libraryReadRequest_no_global_nonce_refresh',
		'owner'            => 'mounted_principal_nonce_endpoint_resource_query_enabled_and_explicit_retry_with_abort_and_committed_scope_checks',
		'page'             => 'ten_current_view_root_cards_native_count_headers_zero_pages_normalized_to_one_no_partial_or_false_empty_success',
		'previous_results' => 'same_resource_principal_nonce_and_endpoint_only_with_original_query_labels_never_previous_query_facet_counts',
		'seed'             => 'exact_fresh_bounded_version_two_anonymous_first_query_only_no_replay_no_authority',
		'metadata'         => 'copied_current_native_enabled_language_and_cataloguable_type_choices_no_path_only_cache_or_unproduced_aliases',
		'facets'           => 'all_three_required_scoped_lists_copied_failure_and_session_refusal_distinct_from_empty_selected_values_removable',
		'presentation'     => 'existing_URL_debounce_filter_language_and_page_link_semantics_optional_storage_constant_size_page_candidates_own_icon_keys',
		'quick_filters'    => 'copy_only_known_string_fields_finite_view_and_boolean_values_preserve_structural_reset_unknown_configuration_keys_retained_but_inert',
		'limits'           => array( 'other_legacy_apiFetch_consumers_separate', 'source_and_synthetic_UI_checks_only_package_browser_device_and_installed_acceptance_separate' ),
	) === $catalogue_reads,
	'Catalogue presentation reads must preserve current credentials, scoped facets and finite native admission without replaying legacy seeds or inventing authority.'
);

$moderation_queue = $inventory['rest']['moderation_queue'] ?? null;
phase0_contract_inventory_assert(
	array(
		'sources'         => array(
			array(
				'path'   => 'src/components/manage/ModerationQueue.tsx',
				'anchor' => 'ModerationQueue',
			),
			array(
				'path'   => 'src/components/manage/useModerationQueue.ts',
				'anchor' => 'useModerationQueue',
			),
			array(
				'path'   => 'src/components/manage/moderationQueueModel.ts',
				'anchor' => 'readModerationQueue',
			),
			array(
				'path'   => 'src/services/moderationCommand.ts',
				'anchor' => 'moderateSubmission',
			),
		),
		'read'            => 'captured_catalogue_read_pending_roots_hierarchy_omit_native_counts_at_most_100_per_page_no_published_fallback_or_false_empty_success',
		'intent'          => 'mounted_explicit_editor_principal_nonce_endpoint_and_current_row_reproved_after_exact_confirmation_one_POST_no_refresh_or_replay',
		'acknowledgement' => 'only_current_native_200_message_only_reply_confirms_transition_followup_GET_failure_does_not_repeat_POST',
		'uncertainty'     => 'retain_rows_block_actions_explicit_fresh_queue_review_before_a_new_intent_session_refusal_requires_reload',
		'limits'          => array(
			'server_pending_status_condition_only_no_revision_or_idempotency_no_atomic_cache_activity_or_marker_guarantee',
			'source_and_synthetic_UI_checks_only_native_database_package_browser_and_installed_acceptance_separate',
		),
	) === $moderation_queue,
	'Moderation must own a captured pending-root read and one current transition intent, retaining uncertainty without invented retry or whole-operation atomicity.'
);

$zero_principal_admission = $inventory['rest']['zero_principal_read_admission'] ?? null;
phase0_contract_inventory_assert(
	array(
		'policy'      => array(
			'path'    => 'free-library/includes/core/class-free-library-policy-service.php',
			'anchors' => array( 'decide_collection_metadata_view' ),
		),
		'consumer'    => array(
			'path'    => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchors' => array( 'admitted_root_item', 'get_visible_collections_for_item' ),
		),
		'publication' => 'unpublished_non_editor_requires_positive_current_owner_ordinary_403_owned_or_ambiguous_anonymous_404',
		'collection'  => 'positive_owner_or_positive_named_recipient_only_no_anonymous_named_grant_sql',
		'caller'      => 'canonical_collection_policy_on_original_row_no_negative_owner_substitution',
		'preserved'   => 'published_public_positive_owner_positive_recipient_exact_anonymous_bearer_and_existing_group_authority',
		'scope'       => 'read_admission_only_no_live_ownership_reassignment_or_global_legacy_policy_rewrite',
	) === $zero_principal_admission,
	'Anonymous zero must never establish item ownership or private collection ownership/named-recipient authority; independent public and bearer access remain.'
);

$media_context = $inventory['rest']['item_media_read_context'] ?? null;
phase0_contract_inventory_assert(
	array(
		'source'        => array(
			'path'    => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchors' => array( 'MEDIA_CONTEXT_KEYS', 'get_item_media_context', 'get_item_media_context_for_edit', 'read_item_projection', 'read_item_for_edit_projection', 'project_media_context', 'enrich_items' ),
		),
		'keys'          => array( 'id', 'title', 'slug', 'visibility', 'can_share', 'can_edit', 'permalink', 'authors_full', 'date_display', 'publisher', 'identifier_1', 'identifier_2', 'versions', 'assets', 'translations', 'language_code', 'content_revision' ),
		'selection'     => 'present_root_fields_only_original_values_nulls_order_and_nested_media_no_defaults',
		'scope'         => 'skip_direct_and_recursive_child_hierarchy_only_preserve_root_policy_content_redaction_and_other_required_enrichment_errors',
		'consumers'     => array(
			array(
				'path'    => 'free-library/includes/rest-api/class-free-library-rest-reader-controller.php',
				'anchors' => array( 'get_reader_version' ),
			),
			array(
				'path'    => 'free-library/includes/rest-api/class-free-library-rest-localizations-controller.php',
				'anchors' => array( 'get_media_variants', 'update_media_variant' ),
			),
		),
		'compatibility' => 'internal_service_projection_existing_request_arguments_edit_admission_and_hand_built_endpoint_responses_full_item_defaults_unchanged',
		'limits'        => array( 'parent_reference_sibling_and_collection_enrichment_remain', 'aggregate_package_browser_and_installed_acceptance_remain_open' ),
	) === $media_context,
	'Reader and media context must preserve the finite root projection and authority without requesting unrelated child hierarchies.'
);

$item_outline = $inventory['rest']['item_outline'] ?? null;
phase0_contract_inventory_assert(
	array(
		'reader'          => array(
			'path'    => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchors' => array( 'get_item_outline', 'admitted_root_item', 'outline_types', 'item_response_budget_error' ),
		),
		'cursor'          => array(
			'path'    => 'free-library/includes/core/class-free-library-item-outline-cursor.php',
			'anchors' => array( 'encode', 'decode', 'cryptographic_context' ),
		),
		'controller'      => array(
			'path'    => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
			'anchors' => array( 'get_item_outline', 'preserve_outline_argument' ),
		),
		'schema'          => 'free-library.item-outline.v1',
		'envelope'        => array( 'schema', 'parent_id', 'items', 'next_cursor' ),
		'node'            => array( 'id', 'title', 'slug', 'type_name', 'type_slug', 'kind', 'hierarchy_included' ),
		'bounds'          => array(
			'per_page_default'        => 25,
			'per_page_max'            => 100,
			'raw_fetched'             => 101,
			'raw_consumed'            => 100,
			'cursor_bytes'            => 1024,
			'cursor_lifetime_seconds' => 900,
		),
		'admission'       => 'current_root_publication_and_metadata_then_fresh_child_metadata_denials_skip_unavailable_whole_503_parent_content_controls_auxiliary',
		'projection'      => 'published_direct_children_including_unlisted_non_catalogue_localized_plain_title_only_no_descendant_media_reference_or_edit_enrichment_false_hierarchy_marker',
		'continuation'    => 'menu_order_then_id_ascending_last_consumed_raw_position_aes_256_gcm_context_bound_parent_principal_keyed_bearer_language_installation_no_serialized_grant_or_persistence',
		'concurrency'     => 'current_state_not_snapshot_child_mutations_may_skip_or_repeat_refresh_restarts_no_parent_revision_claim',
		'http'            => 'matched_url_parent_raw_selector_admission_view_only_private_no_store_no_public_cache_no_totals',
		'callers'         => array(
			array(
				'path'    => 'src/components/item-view/useItemDetailRead.ts',
				'anchors' => array( 'useItemDetailRead' ),
			),
			array(
				'path'    => 'src/components/item-view/useItemOutlineRead.ts',
				'anchors' => array( 'useItemOutlineRead' ),
			),
			array(
				'path'    => 'src/components/item-view/itemOutline.ts',
				'anchors' => array( 'readItemOutlinePage' ),
			),
			array(
				'path'    => 'src/components/item-view/itemStructure.ts',
				'anchors' => array( 'readOmittedItemStructure' ),
			),
			array(
				'path'    => 'src/components/item-view/ItemOutline.tsx',
				'anchors' => array( 'ItemOutline' ),
			),
		),
		'caller_contract' => 'full_projection_413_then_explicit_omitted_root_separate_single_current_page_no_complete_tree_or_form_admission_captured_scope_abort_session_refusal_one_size_retry_at_per_page_1',
		'diagnostics'     => 'fresh_authority_sql_canonical_base64_and_fixed_fixture_subprocess_pipe_operations_individually_adjudicated_no_blanket_suppression_or_permission_cache',
		'limits'          => array( 'coherent_aggregate_package_browser_and_installed_acceptance_recorded_separately', 'content_delivery_and_write_preflight_policy_envelopes_unchanged' ),
	) === $item_outline,
	'Outline pages must preserve finite current-state continuation and independent fresh authority without becoming a complete tree or editable envelope.'
);
$hierarchy_omission = $inventory['rest']['item_hierarchy_omission'] ?? null;
phase0_contract_inventory_assert(
	array(
		'source'             => array(
			'path'    => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchors' => array( 'catalogue_items', 'get_item_root', 'omit_item_hierarchy', 'enrich_items', 'item_response_budget_error' ),
		),
		'controller'         => array(
			'path'    => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
			'anchors' => array( 'hierarchy_param_schema', 'requested_hierarchy', 'get_item', 'get_item_by_slug', 'get_items', 'get_shared_with_me' ),
		),
		'selector'           => array(
			'name'    => 'hierarchy',
			'values'  => array( 'include', 'omit' ),
			'absent'  => 'include',
			'invalid' => 'rest_invalid_param400_before_lookup_cache_or_discovery',
			'edit'    => 'omit400_before_complete_editor_read',
		),
		'projection'         => array(
			'omitted'  => array( 'structure', 'auxiliary' ),
			'marker'   => 'hierarchy_included',
			'value'    => false,
			'retained' => 'all_other_root_fields_metadata_and_content_admission_references_siblings_parent_visible_collections_required_errors',
		),
		'query'              => 'skip_child_hierarchy_and_presence_only_discovery_filters_totals_and_current_authority_unchanged',
		'output'             => 'final_marker_and_retained_fields_share_existing_compact_json_budget_no_partial_data',
		'cache'              => 'existing_all_parameter_identity_distinguishes_requested_projection_no_permission_cache',
		'complete_consumers' => array(
			array(
				'path'    => 'src/components/item-view/itemStructure.ts',
				'anchors' => array( 'includesHierarchy', 'readItemStructure', 'readNodes' ),
			),
			array(
				'path'    => 'src/components/form/editorItemEnvelope.ts',
				'anchors' => array( 'readEditorItemEnvelope' ),
			),
		),
		'complete_admission' => 'reject_explicit_omission_or_malformed_marker_before_detail_tree_or_editor_draft_including_nested_detail_nodes',
		'consumers'          => array( 'src/components/Browse.tsx', 'src/components/my-library/workspaceRead.ts', 'src/components/collection-view/useCollectionRead.ts', 'src/components/author-profile/useAuthorProfileRead.ts', 'src/components/AuthorProfile.tsx', 'src/components/EmbedCollection.tsx', 'src/components/EmbedItem.tsx', 'src/components/wizard/useParentItemLookup.ts', 'src/components/modals/useCollectionEditor.ts', 'free-library/includes/services/class-free-library-catalogue-seed-service.php', 'free-library/includes/services/class-free-library-collection-preview-read-service.php', 'free-library/includes/core/class-free-library-router.php' ),
		'limits'             => array( 'bounded_outline_continuation_and_outline_callers_remain_open', 'full_and_edit_defaults_and_internal_media_mask_unchanged', 'source_native_package_browser_and_installed_acceptance_separate' ),
	) === $hierarchy_omission,
	'Explicit root/card omission must retain current authority and root fields without claiming an empty or complete hierarchy.'
);

$hierarchy_bounds = $inventory['rest']['item_hierarchy_response_bounds'] ?? null;
phase0_contract_inventory_assert(
	array(
		'source'                => array(
			'path'    => 'free-library/includes/services/class-free-library-item-read-service.php',
			'anchors' => array( 'MAX_HIERARCHY_LEVELS', 'MAX_HIERARCHY_ROWS', 'MAX_RESPONSE_BYTES', 'catalogue_hierarchy_limit', 'item_response_budget_error', 'canonical_hierarchy_id', 'consume_hierarchy_rows', 'catalogue_items', 'get_item', 'get_item_for_edit', 'get_item_media_context', 'get_item_media_context_for_edit', 'get_related_materials_recursive', 'get_related_materials_for_edit_recursive' ),
		),
		'full_child_levels'     => 4,
		'list_child_levels'     => 1,
		'raw_child_rows'        => 1000,
		'sentinel_rows'         => 1,
		'serialized_data_bytes' => 4194304,
		'traversal'             => 'invocation_local_shared_remaining_and_seen_raw_denied_and_skipped_rows_count_bind_remaining_plus_one_before_child_enrichment',
		'public_terminal'       => 'bounded_fifth_level_query_metadata_policy_denied_or_empty_is_complete_allowed_is_413_unavailable_is_503',
		'edit_terminal'         => 'raw_fifth_level_rows_are_413_before_type_or_version_enrichment_empty_is_complete_caller_edit_authority_retained',
		'invalid'               => 'dense_canonical_positive_identity_matching_parent_no_duplicate_self_or_root_cycle_generic_503',
		'output'                => 'final_emitted_data_default_compact_wp_json_encode_no_private_lms_observation_mask_root_media_first_false_or_throw_503',
		'errors'                => array(
			'hierarchy' => 'catalogue_hierarchy_limit413_status_only_no_partial_projection_or_hidden_identity',
			'output'    => 'catalogue_output_limit413_status_only_no_partial_projection_or_hidden_identity',
		),
		'limits'                => array( 'bounded_direct_child_outline_continuation_and_caller_adaptation_remain_open', 'not_a_hard_heap_time_related_table_fanout_or_filtered_http_byte_guarantee', 'existing_saved_but_response_failed_write_contract_retained' ),
	) === $hierarchy_bounds,
	'Item projections must refuse exhausted traversal or output as a whole while retaining explicit continuation and runtime limits.'
);

$media_revocation = $inventory['rest']['media_capability_revocation'] ?? null;
phase0_contract_inventory_assert(
	is_array( $media_revocation )
	&& 'free-library/includes/services/class-free-library-media-capability.php' === $media_revocation['source']['path']
	&& array( 'issue', 'verify' ) === $media_revocation['source']['anchors']
	&& 'free-library/includes/core/class-free-library-policy-service.php' === $media_revocation['policy']['path']
	&& array( 'media_capability_context', 'decide_media_capability', 'read_item_access_rows' ) === $media_revocation['policy']['anchors']
	&& 2 === $media_revocation['format']
	&& 'signed_explicit_wordpress_account_current_approval_roles_and_grants_no_global_user_rebinding' === $media_revocation['principal']
	&& 'keyed_revision_of_exact_live_item_or_narrow_collection_token_no_raw_secret_or_serialized_allow' === $media_revocation['links']
	&& 'cover_metadata_view_reader_content_read_download_content_download' === $media_revocation['operations']
	&& 'existing_edit_admission_for_positive_signed_issuer_current_matching_account_and_approval_no_ambient_rebinding' === $media_revocation['unpublished_reader']
	&& 'finite_prepared_identifiers_native_select_ack_dense_exact_consumed_rows_fresh_diagnostics_captured_driver_and_boolean_suppression_restoration' === $media_revocation['reads']
	&& array( 'item_grant', 'groups', 'collection_token', 'collection_grant', 'collection_id' ) === $media_revocation['read_kinds']
	&& 'old_ephemeral_credentials_refused_metadata_refresh_renews_existing_lms_and_exact_version_authority_retained' === $media_revocation['compatibility'],
	'Media credentials must reprove their signed authority through current canonical policy and acknowledged fresh reads without storing reusable secrets or grants.'
);

$reader_effects = $inventory['rest']['reader_delivery_stream_effects'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_effects )
	&& array( 'reader_stream_eof', 'reader_disposition_provider_available', 'stream_decrypted_file', 'get_available_reader_versions' ) === $reader_effects['source']['anchors']
	&& 'impure_provider_state_requeried_with_raw_truthiness_and_existing_extra_byte_short_read_close_guards' === $reader_effects['eof']
	&& 'native_fstat_success_size_field_false_failure_and_same_handle_postread_proof_preserved' === $reader_effects['stat']
	&& 'native_usort_dense_list_without_redundant_key_normalization' === $reader_effects['choices']
	&& 'same_autoload_and_method_exists_discovery_static_call_and_fallback_semantics' === $reader_effects['disposition']
	&& 'both_registered_lanes_with_actual_item_read_file_and_media_capability_declarations_no_new_stubs_or_baseline' === $reader_effects['analysis']
	&& 'raw_nullable_fields_opaque_provider_ids_structural_streams_terminal_success_and_existing_error_returns' === $reader_effects['types']
	&& 'nonremovable_output_buffer_is_finite_private_500_without_binary_bytes_callers_close_owned_local_or_provider_stream_before_exit' === $reader_effects['headers'],
	'Reader delivery must model mutable EOF state and preserve native stat, dense choices and optional disposition semantics without weakening stream guards.'
);

$reading_persistence = $inventory['rest']['reading_workspace_persistence'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reading_persistence )
	&& array( 'normalize_json_param', 'create_annotation', 'update_progress', 'reading_row_matches_write', 'get_date_filter_sql' ) === $reading_persistence['source']['anchors']
	&& 'opaque_admitted_json_requires_successful_string_encoding_failure_is_existing_bad_request_400_before_mutation' === $reading_persistence['locator']
	&& 'quiet_missing_postread_is_db_error_500_no_success_identity_no_retry_or_compensation' === $reading_persistence['creation']
	&& 'validated_preimage_native_identity_full_owner_item_version_update_predicate_native_insert_1_positive_id_or_update_0_1_and_no_driver_error' === $reading_persistence['progress_write']
	&& 'exact_identity_created_at_intended_format_two_decimal_percent_last_read_at_updated_at_and_raw_supplied_or_preserved_locator_before_success' === $reading_persistence['progress_postimage']
	&& 'gmdate_formats_wordpress_site_clock_pseudo_epoch_without_php_default_timezone_reapplication' === $reading_persistence['date_cutoffs']
	&& 'valid_json_scalar_array_object_roots_native_null_empty_distinction_policy_queries_and_write_order_unchanged' === $reading_persistence['preservation'],
	'Reading persistence must reject unencoded locators before mutation and refuse a success acknowledgement after an absent creation post-read.'
);

$sidebar_drag = $inventory['rest']['sidebar_drag'] ?? null;
phase0_contract_inventory_assert(
	is_array( $sidebar_drag )
	&& 'src/hooks/useSidebarResize.ts' === $sidebar_drag['source']['path']
	&& 'useSidebarResize' === $sidebar_drag['source']['anchor']
	&& 'one_active_drag_per_committed_owner_enabled_predicate_lifetime_width_renders_keep_it_new_drag_retires_previous' === $sidebar_drag['lifetime']
	&& 'mouseup_blur_unmount_or_committed_owner_availability_change_remove_owned_move_up_blur_listeners_restore_prior_body_cursor_and_user_select' === $sidebar_drag['cleanup']
	&& 'optional_current_predicate_before_start_and_every_move_refusal_releases_without_width_update' === $sidebar_drag['fresh_guard'],
	'Sidebar drags must retain one committed owner, reprove current availability and release their listeners and prior body styles.'
);

$sidebar_resize = $inventory['rest']['workspace_sidebar_resize'] ?? null;
phase0_contract_inventory_assert(
	is_array( $sidebar_resize )
	&& array( 'useLibrarySidebarResize' ) === $sidebar_resize['source']['anchors']
	&& 'rest.sidebar_drag' === $sidebar_resize['shared_owner']
	&& 'one_active_drag_replaced_or_released_on_mouseup_blur_unmount_disable_or_owner_change' === $sidebar_resize['lifetime']
	&& 'remove_owned_window_listeners_restore_prior_cursor_and_selection_styles_ignore_retired_callbacks' === $sidebar_resize['cleanup']
	&& 'passive_typed_navigation_and_current_reads_parent_owns_state_destinations_and_drag' === $sidebar_resize['presentation']['contract']
	&& 'width_240_to_420_default_288_optional_preference_storage_and_native_range_change_path' === $sidebar_resize['preservation'],
	'Workspace resizing must own one finite drag and restore listeners/body styles without changing width preferences or keyboard input.'
);

$reader_sidebar = $inventory['rest']['reader_sidebar'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_sidebar )
	&& 'src/components/reader/ReaderWorkspaceSidebar.tsx' === $reader_sidebar['source']['path']
	&& array( 'ReaderSidebarProps', 'ReaderWorkspaceSidebar', 'MobileReaderSidebar' ) === $reader_sidebar['source']['anchors']
	&& 'one_typed_shared_prop_set_desktop_and_mobile_own_local_draft_filter_expansion_and_focus_presentation_parent_retains_transport_mutation_authority_engines_and_navigation' === $reader_sidebar['contract']
	&& 'unknown_opaque_values_preserved_no_presentation_reencoding' === $reader_sidebar['navigation']['locator']
	&& 'rest.sidebar_drag' === $reader_sidebar['drag_owner']
	&& 'current_payload_owner_visible_desktop_open_sidebar_fresh_reader_isCurrent_before_start_and_move' === $reader_sidebar['drag_authority']
	&& 320 === $reader_sidebar['size']['default_width']
	&& 260 === $reader_sidebar['size']['min_width']
	&& 560 === $reader_sidebar['size']['max_width']
	&& 'freeLibraryReaderSidebarWidth' === $reader_sidebar['size']['preference_key']
	&& in_array( 'local_source_assets_and_synthetic_loopback_not_package_support_or_deployment', $reader_sidebar['limits'], true )
	&& 'src/components/reader/ReaderNotesPanel.tsx' === $reader_copy['saved_snapshot_caller']['path']
	&& 'copyScope' === $reader_copy['saved_snapshot_caller']['anchor'],
	'Reader sidebar presentation must share its typed desktop/mobile contract without moving engine or mutation authority or changing width and opaque-navigation behavior.'
);

$reader_pdf = $inventory['rest']['reader_pdf_engine'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_pdf )
	&& 'src/components/reader/ReaderPdfEngine.tsx' === $reader_pdf['source']['path']
	&& array( 'PdfReader', 'PdfDisplaySections' ) === $reader_pdf['source']['anchors']
	&& 'installed_PDFDocumentProxy_and_contextually_inferred_React_PDF_callbacks_no_runtime_SDK_shim' === $reader_pdf['document']
	&& 'resolvePdfOutlineEntries' === $reader_pdf['outline']['anchor']
	&& 'named_or_RefProxy_or_native_zero_based_safe_integer_index_in_actual_document_count' === $reader_pdf['outline']['destinations']
	&& 'committed_asset_document_and_contents_callback_owner_retired_before_further_lookup_or_publication_on_replacement_and_unmount' === $reader_pdf['outline']['lifetime']
	&& 'unknown_opaque_preserved_no_reencoding' === $reader_pdf['selection']['locator']
	&& 'rest.reader_sidebar.navigation' === $reader_pdf['navigation_owner']
	&& 'URL_only_no_engine_import' === $reader_pdf['assets']['contract']
	&& in_array( 'local_source_assets_and_synthetic_browser_proof_not_package_support_or_deployment', $reader_pdf['limits'], true ),
	'PDF presentation must use its installed SDK boundary, finite current outline ownership, valid native destinations and opaque selection/navigation without moving transport or policy.'
);

$reader_epub = $inventory['rest']['reader_epub_engine'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_epub )
	&& 'src/components/reader/ReaderEpubEngine.tsx' === $reader_epub['source']['path']
	&& 'unknown_opaque_jump_resume_and_persisted_navigation_values_no_reencoding' === $reader_epub['coordinator']['navigation']
	&& 'one_current_document_token_per_rendition_unload_replacement_or_teardown_retires_before_font_continuation_styles_notes_or_native_handlers' === $reader_epub['chapter_lifetime']
	&& 'exact_captured_click_keydown_note_and_page_navigation_handlers_removed_from_their_document' === $reader_epub['cleanup']
	&& 'src/components/reader/epubRuntime.ts' === $reader_epub['factory']['source']['path']
	&& 'installed_Book_options_overload_native_identity_no_facade_or_declaration_stub' === $reader_epub['factory']['book']
	&& 'Promise_unknown_actual_SDK_returns_Element_not_declared_Document' === $reader_epub['factory']['section_result']
	&& 'unconsumed_Book_prepareSectionResources' === $reader_epub['factory']['retired_property']
	&& 'required_hook_failure_rejects_opening_before_SDK_log_only_catch' === $reader_epub['factory']['failure']
	&& 'src/components/reader/readerEpubNavigation.ts' === $reader_epub['navigation']['source']['path']
	&& 'unknown_SDK_normalized_href_label_subitems_no_raw_alias_reconstruction' === $reader_epub['navigation']['input']
	&& 'never_read_bookRef' === $reader_epub['retired_ref']
	&& array( 'url', 'cfi', 'epubcfi', 'title', 'text', 'children' ) === $reader_epub['navigation']['retired_aliases']
	&& 'installed_declaration_mismatches_guarded_at_consumers' === $reader_epub['SDK_type_debt']['status']
	&& 'readEpubContents' === $reader_epub['consumers']['contents']['anchor']
	&& 'unknown_array_actual_SDK_Contents_instances_identity_preserved_lazy_module' === $reader_epub['consumers']['contents']['admission']
	&& 'native_Section_relookup_by_next_index_await_unknown_load_existing_generation_and_connection_guards' === $reader_epub['consumers']['prefetch']
	&& in_array( 'wider_SDK_typing_remains_open', $reader_epub['limits'], true ),
	'EPUB consumers must retain native SDK identity and current chapter lifetime, admit inaccurate declarations at use, and keep wider SDK debt explicit.'
);

$reader_search = $inventory['rest']['reader_search'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_search )
	&& 'src/components/reader/bookSearchTypes.ts' === $reader_search['types']['path']
	&& 'transient_discriminated_pdf_page_text_ranges_or_epub_cfi_not_persisted_locator_conversion' === $reader_search['locator']
	&& 'typed_page_item_offsets_sorted_nonoverlap_and_escaped_source_fragments' === $reader_search['pdf_paint']['contract']
	&& 'type_only_installed_operation_picks_typed_cache_and_native_spine_each' === $reader_search['extraction']['SDK']
	&& 'await_unknown_native_Document_raw_XML_no_Section_load_or_preparation' === $reader_search['extraction']['EPUB_load']
	&& 'admitted_current_native_contents_explicit_input_no_raw_getContents_or_Window_cast' === $reader_search['epub_paint']['contents']
	&& in_array( 'persisted_locator_alias_conversion_not_proved', $reader_search['retained_debt'], true ),
	'Reader search must preserve canonical transient locators, typed SDK extraction, raw XML cancellation and passive native or fallback highlights without claiming persisted conversion.'
);

$reader_sharing = $inventory['rest']['reader_location_sharing'] ?? null;
phase0_contract_inventory_assert(
	is_array( $reader_sharing )
	&& 'src/components/reader/readerShareLinks.ts' === $reader_sharing['source']['path']
	&& 'preserve_only_valid_original_TOC_identity' === $reader_sharing['unchanged_pdf_page']
	&& 'canonical_fixed_page_with_existing_page_count_and_input_admission' === $reader_sharing['changed_pdf_page']
	&& 'unknown_no_serialized_annotation_or_storage_conversion' === $reader_sharing['locator']
	&& 'public_ReaderView_canonical_records_actual_PDF_and_EPUB_no_private_export_loader' === $reader_sharing['probe']
	&& in_array( 'tests/reader-location-browser.mjs', array_column( $reader_pdf['tests'], 'path' ), true )
	&& in_array( 'tests/reader-location-browser.mjs', array_column( $reader_epub['focused_tests'], 'path' ), true )
	&& ! file_exists( phase0_contract_inventory_root() . '/tests/integration/run-pdf-view-smoke.cjs' ),
	'Reader sharing must retain unchanged section identity, explicitly chosen page identity and canonical private-safe locations after retiring the old private-export probe.'
);

$collection_unsharing = $inventory['rest']['collection_unsharing'] ?? null;
phase0_contract_inventory_assert(
	is_array( $collection_unsharing )
	&& 'Free_Library_Sharing_Removal_Input::normalize' === $collection_unsharing['source']['anchor']
	&& 'collection' === $collection_unsharing['entity_type']
	&& 'native_positive_or_canonical_bounded_decimal_string' === $collection_unsharing['named_user']
	&& 'only_explicit_all_users_boolean_true' === $collection_unsharing['bulk']
	&& 'retired_410_before_mutation' === $collection_unsharing['omission']
	&& '400_before_mutation_never_inferred_bulk' === $collection_unsharing['malformed_or_conflicting']
	&& 'Free_Library_Sharing_Service::mutate' === $collection_unsharing['persistence_owner']['anchor']
	&& 201 === $collection_unsharing['bulk_observation_bound']
	&& 200 === $collection_unsharing['bulk_removal_bound'],
	'Collection unsharing retains explicit intent and bounded checked sharing ownership.'
);

$item_unsharing = $inventory['rest']['item_unsharing'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_unsharing )
	&& $collection_unsharing['source'] === $item_unsharing['source']
	&& 'item' === $item_unsharing['entity_type']
	&& 'native_positive_or_canonical_bounded_decimal_string' === $item_unsharing['named_user']
	&& 'only_explicit_all_users_boolean_true' === $item_unsharing['bulk']
	&& 'retired_410_before_mutation' === $item_unsharing['omission']
	&& '400_before_mutation_never_inferred_bulk' === $item_unsharing['malformed_or_conflicting']
	&& 'Free_Library_Sharing_Service::mutate' === $item_unsharing['persistence_owner']['anchor']
	&& 201 === $item_unsharing['bulk_observation_bound']
	&& 200 === $item_unsharing['bulk_removal_bound'],
	'Item invitation removal retains explicit scope under the finite checked sharing owner.'
);

$item_sharing_readback = $inventory['rest']['item_sharing_readback'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_sharing_readback )
	&& 'Free_Library_REST_Items_Controller::get_sharing_info' === $item_sharing_readback['source']['anchor']
	&& 'known_empty_string_after_each_read' === $item_sharing_readback['driver_diagnostic']
	&& 'only_native_null_404' === $item_sharing_readback['item_absence']
	&& 'prior_mutations_retained_without_new_control_or_compensation' === $item_sharing_readback['post_write_failure']
	&& in_array( 'not_transaction_or_session_completion_proof', $item_sharing_readback['limits'], true ),
	'Item sharing admits complete read responses without claiming checked persistence or rolling back earlier writes.'
);

$item_sharing_token_cache = $inventory['rest']['item_sharing_token_cache'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_sharing_token_cache )
	&& 'Free_Library_REST_Items_Controller::mutate_item_sharing' === $item_sharing_token_cache['source']['anchor']
	&& 'Free_Library_Public_Cache_Completion::complete' === $item_sharing_token_cache['completion']
	&& 'only_actual_token_changes_after_checked_owner_commit' === $item_sharing_token_cache['selection']
	&& false === $item_sharing_token_cache['transaction_or_session_completion_proof'],
	'Item token changes acknowledge the existing checked cache operation without claiming checked transaction completion.'
);

$item_secret_link_writes = $inventory['rest']['item_secret_link_writes'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_secret_link_writes )
	&& 'Free_Library_Item_Write_Service::save_item_logic_body' === $item_secret_link_writes['source']['anchor']
	&& 'Free_Library_Item_Input::validate' === $item_secret_link_writes['admission']['anchor']
	&& 'token_column_omitted' === $item_secret_link_writes['ordinary_update']
	&& true === $item_secret_link_writes['retired_import_clearer']
	&& in_array( 'full_form_persistence_and_installed_acceptance_separate', $item_secret_link_writes['limits'], true ),
	'Item metadata and private import preserve isolated token authority without claiming full-form or installed completion.'
);

$item_sharing_persistence = $inventory['rest']['item_sharing_persistence'] ?? null;
phase0_contract_inventory_assert(
	is_array( $item_sharing_persistence )
	&& $collection_unsharing['persistence_owner'] === $item_sharing_persistence['source']
	&& array( 'item', 'collection' ) === $item_sharing_persistence['finite_owner_kinds']
	&& 'item' === $item_sharing_persistence['entity_type']
	&& 200 === $item_sharing_persistence['supplied_user_bound']
	&& 'captured_connection_and_fresh_session_marker_in_every_dml' === $item_sharing_persistence['write_boundary']
	&& 'full_item_metadata_unchanged' === $item_sharing_persistence['grant_only_or_removal']
	&& in_array( 'direct_item_invitation_delete', $item_sharing_persistence['retired'], true ),
	'One finite sharing owner preserves distinct item policy and link revisions with checked scoped persistence.'
);

$sharing_token_issuance = $inventory['rest']['sharing_token_issuance'] ?? null;
phase0_contract_inventory_assert(
	is_array( $sharing_token_issuance )
	&& 'Free_Library_Sharing_Token::generate' === $sharing_token_issuance['source']['anchor']
	&& '32_ascii_base64url_from_24_native_csprng_bytes' === $sharing_token_issuance['format']
	&& 'preserved_without_rotation_or_format_migration' === $sharing_token_issuance['existing_tokens']
	&& 'preserve_revocation_no_implicit_issuance' === $sharing_token_issuance['existing_item_edits']
	&& 'wordpress_random_password_filter' === $sharing_token_issuance['retired_provider']
	&& 'no_weak_fallback_operation_specific_error' === $sharing_token_issuance['failure'],
	'Sharing tokens have one native issuance owner while existing links and revoked item edits are preserved.'
);

$collection_sharing = $inventory['rest']['collection_sharing'] ?? null;
phase0_contract_inventory_assert(
	is_array( $collection_sharing )
	&& 'Free_Library_Sharing_Service::mutate' === $collection_sharing['source']['anchor']
	&& 200 === $collection_sharing['input']['supplied_user_bound']
	&& 'native_booleans_revoke_wins' === $collection_sharing['input']['link_flags']
	&& 'collection_create_and_update_sharing_token_any_present_value_410' === $collection_sharing['retired_input']
	&& 'prepared_dml_with_captured_connection_and_fresh_session_token_predicates' === $collection_sharing['write_boundary']
	&& 'collection_sharing_committed_read_failed_exact_native_id_and_sharing_committed_true' === $collection_sharing['postcommit']
	&& 'readSharingDetails' === $collection_sharing['client']['validation']['anchor']
	&& ! in_array( 'group_root_enrollment_is_not_fenced_with_group_deletion', $collection_sharing['limits'], true ),
	'Collection sharing records exact ownership, bounded admission, acknowledged completion and remaining lifecycle limits.'
);

$collection_deletion = $inventory['rest']['collection_deletion'] ?? null;
phase0_contract_inventory_assert(
	is_array( $collection_deletion )
	&& 'Free_Library_Collection_Deletion_Service::delete' === $collection_deletion['source']['anchor']
	&& 'explicit_current_wordpress_user_original_locked_row_management_policy_reproved_after_postimages' === $collection_deletion['principal']
	&& 'target_primary_then_at_most_one_direct_child_for_update' === $collection_deletion['locks']
	&& 'ordered_relation_collection_grant_target_deletes_with_connection_and_fresh_session_token_predicates' === $collection_deletion['write_boundary']
	&& 'exact_absence_target_direct_relations_and_collection_grants' === $collection_deletion['postimages']
	&& 'checked_owned_commit_native_identity_only_no_foreign_closure_unverified_has_no_id' === $collection_deletion['completion']
	&& 'authorized_predelete_view_checked_cache_collection_delete_committed_cache_failed_exact_id_and_flag' === $collection_deletion['postcommit']
	&& 'deleteCollection' === $collection_deletion['client']['validation']['anchor']
	&& 'hold_until_successful_explicit_list_read_started_after_uncertainty' === $collection_deletion['client']['uncertainty']
	&& ! in_array( 'group_root_enrollment_is_not_fenced_with_group_deletion', $collection_deletion['limits'], true ),
	'Individual collection deletion records checked scoped cleanup, identity acknowledgement, client ownership and separate group-root limits.'
);

phase0_contract_inventory_assert( is_array( $authorization_route_ownership ) && array( 'scope', 'records' ) === array_keys( $authorization_route_ownership ), 'REST authorization-route ownership must contain an explicit scope and static records.' );
phase0_contract_inventory_assert( is_array( $authorization_route_ownership['scope'] ) && array( 'controllers', 'deferred_route_owner_families' ) === array_keys( $authorization_route_ownership['scope'] ), 'REST authorization-route ownership must explicitly retain owned and deferred route-owner families.' );
$expected_authorization_route_controllers = array(
	array(
		'class'  => 'Free_Library_REST_Items_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
		'anchor' => 'Free_Library_REST_Items_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Collections_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-collections-controller.php',
		'anchor' => 'Free_Library_REST_Collections_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Comments_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-comments-controller.php',
		'anchor' => 'Free_Library_REST_Comments_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Moderation_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-moderation-controller.php',
		'anchor' => 'Free_Library_REST_Moderation_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Searches_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-searches-controller.php',
		'anchor' => 'Free_Library_REST_Searches_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Digest_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-digest-controller.php',
		'anchor' => 'Free_Library_REST_Digest_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Localizations_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-localizations-controller.php',
		'anchor' => 'Free_Library_REST_Localizations_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Translation_Runs_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-translation-runs-controller.php',
		'anchor' => 'Free_Library_REST_Translation_Runs_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Authors_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Reader_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-reader-controller.php',
		'anchor' => 'Free_Library_REST_Reader_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Reading_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-reading-controller.php',
		'anchor' => 'Free_Library_REST_Reading_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Reading_Apps_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-reading-apps-controller.php',
		'anchor' => 'Free_Library_REST_Reading_Apps_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Users_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-users-controller.php',
		'anchor' => 'Free_Library_REST_Users_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Uploads_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
		'anchor' => 'Free_Library_REST_Uploads_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Media_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-media-controller.php',
		'anchor' => 'Free_Library_REST_Media_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Taxonomies_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
		'anchor' => 'Free_Library_REST_Taxonomies_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Setup_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-setup-controller.php',
		'anchor' => 'Free_Library_REST_Setup_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Settings_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-settings-controller.php',
		'anchor' => 'Free_Library_REST_Settings_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_TOCs_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-tocs-controller.php',
		'anchor' => 'Free_Library_REST_TOCs_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Navigation_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-navigation-controller.php',
		'anchor' => 'Free_Library_REST_Navigation_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Highlights_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-highlights-controller.php',
		'anchor' => 'Free_Library_REST_Highlights_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Document_Resource_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-document-resource-controller.php',
		'anchor' => 'Free_Library_REST_Document_Resource_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Item_Files_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-item-files-controller.php',
		'anchor' => 'Free_Library_REST_Item_Files_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Delegated_Uploads_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-delegated-uploads-controller.php',
		'anchor' => 'Free_Library_REST_Delegated_Uploads_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Quick_Filters_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-quick-filters-controller.php',
		'anchor' => 'Free_Library_REST_Quick_Filters_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Catalogue_Export_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-catalogue-export-controller.php',
		'anchor' => 'Free_Library_REST_Catalogue_Export_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Sources_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-sources-controller.php',
		'anchor' => 'Free_Library_REST_Sources_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Source_Proposals_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-source-proposals-controller.php',
		'anchor' => 'Free_Library_REST_Source_Proposals_Controller::register_routes',
	),
	array(
		'class'  => 'Free_Library_REST_Source_Links_Controller',
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-source-links-controller.php',
		'anchor' => 'Free_Library_REST_Source_Links_Controller::register_routes',
	),
);
phase0_contract_inventory_assert( $expected_authorization_route_controllers === $authorization_route_ownership['scope']['controllers'], 'REST authorization-route ownership must match the current bounded controller set.' );
$expected_deferred_rest_controller_classes = array();
$deferred_route_owner_families             = $authorization_route_ownership['scope']['deferred_route_owner_families'];
phase0_contract_inventory_assert( is_array( $deferred_route_owner_families ) && array( 'controller_classes', 'mcp_server', 'reason' ) === array_keys( $deferred_route_owner_families ), 'Deferred REST route owners must remain explicit.' );
phase0_contract_inventory_assert( $expected_deferred_rest_controller_classes === $deferred_route_owner_families['controller_classes'], 'Every current REST controller outside the bounded owned set must remain explicitly deferred.' );
phase0_contract_inventory_assert( 'Free_Library_MCP_Server' === $deferred_route_owner_families['mcp_server'], 'The MCP server route owner must remain explicitly deferred.' );
phase0_contract_inventory_assert( is_string( $deferred_route_owner_families['reason'] ) && '' !== $deferred_route_owner_families['reason'], 'Deferred REST route owners must retain a bounded-scope reason.' );

$inventory_authorization_route_descriptors = phase0_contract_inventory_normalized_rest_route_descriptors( $authorization_route_ownership['records'], 'Inventory authorization-route ownership' );
$source_authorization_route_records = array();
foreach ( $authorization_route_ownership['scope']['controllers'] as $controller ) {
	$source_authorization_route_records = array_merge( $source_authorization_route_records, phase0_contract_inventory_parse_rest_controller_records( $controller ) );
}
$source_authorization_route_descriptors = phase0_contract_inventory_normalized_rest_route_descriptors( $source_authorization_route_records, 'Source authorization-route ownership' );
phase0_contract_inventory_assert( $source_authorization_route_descriptors === $inventory_authorization_route_descriptors, 'Owned REST authorization-route inventory records must exactly match their current register_routes() definitions.' );
$navigation_routes = array_values(
	array_filter(
		$authorization_route_ownership['records'],
		static function ( $record ) {
			return 'Free_Library_REST_Navigation_Controller' === $record['controller'];
		}
	)
);
phase0_contract_inventory_assert( 3 === count( $navigation_routes ), 'Navigation must expose only its three exact version routes.' );
foreach ( $navigation_routes as $route ) {
	$expected_permission = 'read' === $route['callback'] ? 'read_permissions_check' : 'write_permissions_check';
	phase0_contract_inventory_assert( $expected_permission === $route['permission_callback'], 'Navigation admission must reprove exact-version authority before the host REST policy gate.' );
}
$lms_inventory = null;
foreach ( $inventory['integrations'] as $integration ) {
	if ( 'iarf_lms' === $integration['name'] ) {
		$lms_inventory = $integration;
	}
}
phase0_contract_inventory_assert( is_array( $lms_inventory ), 'LMS document and preview ownership must remain inventoried.' );
$private_copy = $lms_inventory['private_resource_copies'];
$private_copy_source = phase0_contract_inventory_source( $private_copy['source']['path'] );
foreach ( explode( '::', $private_copy['source']['anchor'] ) as $anchor ) {
	phase0_contract_inventory_assert( false !== strpos( $private_copy_source, $anchor ), 'Private course copies retain a current canonical owner.' );
}
$completed_import_source = phase0_contract_inventory_source( $private_copy['completed_import_source']['path'] );
foreach ( explode( '::', $private_copy['completed_import_source']['anchor'] ) as $anchor ) {
	phase0_contract_inventory_assert( false !== strpos( $completed_import_source, $anchor ), 'Completed import admission remains owned by the canonical importer.' );
}
phase0_contract_inventory_assert( 'unchanged_item_version_visibility_grants_and_owner' === $private_copy['standalone_source'], 'Course-copy authority must not become an original private-source grant.' );
foreach ( $private_copy['fixtures'] as $fixture ) {
	phase0_contract_inventory_assert( is_file( dirname( __DIR__ ) . '/' . $fixture ), 'Course-copy acceptance fixtures must exist.' );
}
foreach ( array( 'document_uploads', 'subtitle_uploads', 'reader_preview' ) as $surface ) {
	foreach ( array( 'source', 'rest_owner' ) as $owner ) {
		$reference = $lms_inventory[ $surface ][ $owner ];
		$source    = phase0_contract_inventory_source( $reference['path'] );
		foreach ( explode( '::', $reference['anchor'] ) as $anchor ) {
			phase0_contract_inventory_assert( false !== strpos( $source, $anchor ), 'LMS resource ownership must name a current source declaration.' );
		}
	}
}
phase0_contract_inventory_assert(
	array( 'lms_version_fields', 'lms_claim_metadata', 'assert_staged_lms_claim', 'canonical_version_payload' ) === $lms_inventory['subtitle_uploads']['callbacks']
	&& array( 'file_name', 'file_type', 'file_size', 'expected_sha256' ) === $lms_inventory['subtitle_uploads']['declaration_fields']
	&& 'exact_named_callbacks_validated_without_invocation_or_io' === $lms_inventory['subtitle_uploads']['constructor'],
	'Subtitle lifecycle ownership retains only its fixed controller callbacks and native declaration fields; construction is passive.'
);
$navigation_inventory = $inventory['storage_and_source_types']['version_navigation'];
foreach ( array( 'source', 'materialization', 'pdf_outline' ) as $owner ) {
	$reference = $navigation_inventory[ $owner ];
	$source    = phase0_contract_inventory_source( $reference['path'] );
	foreach ( explode( '::', $reference['anchor'] ) as $anchor ) {
		phase0_contract_inventory_assert( false !== strpos( $source, $anchor ), 'Navigation, byte materialization and native PDF extraction must retain distinct current owners.' );
	}
}
$byte_materialization = $navigation_inventory['byte_materialization'];
phase0_contract_inventory_source( $byte_materialization['source']['path'] );
phase0_contract_inventory_assert(
	'bounded_pdf_epub_bytes_from_caller_authorized_raw_rows' === $byte_materialization['scope']
	&& 'retains_raw_lazy_provider_inputs_and_command_owned_error_factory_no_io' === $byte_materialization['constructor']
	&& 'remain_with_existing_navigation_and_file_command_callers' === $byte_materialization['policy_and_transactions']
	&& 'existing_format_specific_id_mime_size_and_encryption_admission_preserved' === $byte_materialization['provider_metadata']
	&& 'exclusive_0600_bounded_plaintext_handoff_existing_ciphertext_and_source_retention' === $byte_materialization['temporary_ownership']
	&& 'old_item_file_private_materialization_and_provider_io_implementations_no_forwarding_wrappers' === $byte_materialization['retired'],
	'Byte materialization must keep its concrete owner, raw provider admission and private temporary ownership without acquiring command policy or transactions.'
);
$epub_extraction = $navigation_inventory['epub_extraction'];
phase0_contract_inventory_source( $epub_extraction['source']['path'] );
phase0_contract_inventory_source( $epub_extraction['validator']['path'] );
phase0_contract_inventory_assert(
	'previously_validated_archive_separate_from_advisory_extraction' === $epub_extraction['admission']
	&& 'native_external_attributes_required_when_zip_extension_present' === $epub_extraction['legacy_zip_api']
	&& 'epub3_nav_precedence_epub2_ncx_fallback_and_optional_full_image_decoder' === $epub_extraction['compatibility']
	&& 'owned_cleanup_including_throwing_storage_arguments_and_upload_uncertain_destination_retained' === $epub_extraction['preview_temporary']
	&& 'redundant_owned_result_and_dom_fallbacks_and_php8_noop_imagedestroy' === $epub_extraction['retired'],
	'EPUB extraction must retain separate archive admission, supported navigation and owned temporary cleanup without deleting uncertain destinations.'
);
$toc_persistence = $navigation_inventory['toc_persistence'];
phase0_contract_inventory_source( $toc_persistence['source']['path'] );
phase0_contract_inventory_assert(
	'service_owned_idle_admission_checked_completion_and_exception_rollback_for_draft_and_publication' === $toc_persistence['ordinary_writes']
	&& 'separate_caller_owned_snapshot_never_starts_or_completes_transaction' === $toc_persistence['course_copy']
	&& 'php82_native_array_is_list_replaces_custom_list_probe_redundant_array_predicate_retired' === $toc_persistence['legacy_helpers'],
	'Ordinary TOC persistence and borrowed course snapshots must keep separate transaction owners and the PHP 8.2 normalization.'
);
$navigation_source = phase0_contract_inventory_source( $navigation_inventory['source']['path'] );
phase0_contract_inventory_assert(
	'captured_acquiring_database_object_release_attempt_even_when_owned_temporary_cleanup_throws' === $navigation_inventory['preparation_cleanup']
	&& 'owned_copy_retained_until_authority_and_source_reproof_success_returned_errors_and_exceptions_cleanup' === $navigation_inventory['materialization_handoff']
	&& 'explicit_finite_source_kind_missing_or_null_epub_provenance_never_advertised' === $navigation_inventory['cache_admission']
	&& 'raw_rows_cache_and_adapters_distinct_from_owned_navigation_selection_and_reader_path_envelopes' === $navigation_inventory['result_contract'],
	'Navigation must retain preparation ownership, successful materialization handoff and explicit cache provenance behind its owned result contracts.'
);
$navigation_cache = $navigation_inventory['private_cache'];
phase0_contract_inventory_assert( false === $navigation_cache['autoload'] && 'none' === $navigation_cache['public_exposure'] && 1048576 === $navigation_cache['maximum_payload_bytes'], 'Derived navigation labels remain bounded nonautoloaded private state.' );
phase0_contract_inventory_assert( false !== strpos( $navigation_source, $navigation_cache['source_evidence'] ) && false !== strpos( phase0_contract_inventory_compact_source( $navigation_source ), 'update_option($key,$payload,false)' ), 'The private cache option family and nonautoload write must match the actual owner.' );
$resource_archive = $inventory['storage_and_source_types']['lms_resource_archive'];
$archive_source   = phase0_contract_inventory_source( $resource_archive['source']['path'] );
phase0_contract_inventory_assert( 'RESOURCE_ARCHIVE_FOLDER_OPTION' === $resource_archive['folder_option_constant'] && false !== strpos( $archive_source, "const RESOURCE_ARCHIVE_FOLDER_OPTION = '" . $resource_archive['folder_option'] . "'" ), 'Private resource archive option ownership must derive from its actual constant.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $archive_source ), phase0_contract_inventory_evidence_source( "'initializing_option' => '" . $resource_archive['initialization_option'] . "'" ) ) && 'none' === $resource_archive['public_exposure'], 'Resource initialization state is closed provider-purpose configuration with no public projection.' );
$catalogue_write_records = array_filter(
	$authorization_route_ownership['records'],
	static function ( $record ) {
		return 'Free_Library_REST_Items_Controller' === $record['controller']
		&& 'WP_REST_Server::CREATABLE' === $record['method']
		&& in_array( $record['route_template'], array( '/items/bulk-update', '/items/reorder', '/items/settings/quick-filters' ), true );
	}
);
phase0_contract_inventory_assert( 3 === count( $catalogue_write_records ), 'The three catalogue-wide item writes must retain explicit route ownership.' );
foreach ( $catalogue_write_records as $record ) {
	phase0_contract_inventory_assert( 'catalogue_write_permissions_check' === $record['permission_callback'], 'Catalogue-wide writes must not select authority from a request item ID.' );
	if ( '/items/bulk-update' === $record['route_template'] ) {
		phase0_contract_inventory_assert( 'retired_bulk_update_items' === $record['callback'], 'The obsolete text-bulk route must retain only its finite rejection callback.' );
	}
}
$editable_records = array_filter(
	$authorization_route_ownership['records'],
	static function ( $record ) {
		return 'WP_REST_Server::EDITABLE' === $record['method'];
	}
);
phase0_contract_inventory_assert( 10 === count( $editable_records ), 'The retained EDITABLE routes must use WordPress tokens; item PATCH is separated from its POST/PUT form contract.' );
$setup_route_records = array_values(
	array_filter(
		$authorization_route_ownership['records'],
		static function ( $record ) {
			return 'Free_Library_REST_Setup_Controller' === $record['controller'];
		}
	)
);
phase0_contract_inventory_assert(
	25 === count( $setup_route_records )
	&& array( 'get_state', 'replace_state', 'get_presentation', 'replace_presentation', 'get_presets', 'preview_exposure', 'get_catalogue_page_candidates', 'get_role_capability_candidates', 'get_adoption_status', 'preview_adoption', 'confirm_adoption', 'apply_adoption_visibility', 'rollback_adoption_visibility', 'prepare_adoption_catalogue_page', 'prepare_adoption_role_capabilities', 'apply_adoption_role_capabilities', 'rollback_adoption_role_capabilities', 'abandon_adoption', 'apply_adoption_catalogue_page', 'rollback_adoption_catalogue_page', 'archive_drifted_adoption', 'finalize_adoption', 'resume_adoption_visibility', 'resume_adoption_catalogue_page', 'resume_adoption_role_capabilities' ) === array_column( $setup_route_records, 'callback' )
	&& array( 'WP_REST_Server::READABLE', 'PUT', 'WP_REST_Server::READABLE', 'PUT', 'WP_REST_Server::READABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::READABLE', 'WP_REST_Server::READABLE', 'WP_REST_Server::READABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE', 'WP_REST_Server::CREATABLE' ) === array_column( $setup_route_records, 'method' ),
	'Setup state and staged-adoption routes must retain exact order and methods.'
);

$rest_api_hook_ownership = $inventory['rest']['runtime_hook_ownership'] ?? null;
phase0_contract_inventory_assert( is_array( $rest_api_hook_ownership ) && array( 'scope', 'records' ) === array_keys( $rest_api_hook_ownership ), 'REST runtime-hook ownership must contain an explicit scope and static records.' );
phase0_contract_inventory_assert(
	array(
		'actions'                        => array( 'rest_api_init' ),
		'deferred_runtime_hook_families' => 'The versioned runtime_hooks section is authoritative for all scoped registrations; this compatibility view retains the exact rest_api_init record.',
	) === $rest_api_hook_ownership['scope'],
	'REST runtime-hook ownership must retain only the bounded rest_api_init action and defer all other hook families.'
);
$inventory_rest_api_hook_records = $rest_api_hook_ownership['records'];
phase0_contract_inventory_assert( 1 === count( $inventory_rest_api_hook_records ), 'REST runtime-hook ownership must contain exactly one current record.' );
foreach ( $inventory_rest_api_hook_records as $record ) {
	phase0_contract_inventory_assert( is_array( $record ) && array( 'action', 'priority', 'callback', 'source' ) === array_keys( $record ), 'REST runtime-hook ownership records must contain only action, priority, callback, and source metadata.' );
	phase0_contract_inventory_assert( is_string( $record['action'] ) && is_int( $record['priority'] ) && is_string( $record['callback'] ) && is_array( $record['source'] ) && array( 'path', 'anchor' ) === array_keys( $record['source'] ), 'REST runtime-hook ownership records must remain static source metadata.' );
}
$rest_api_hook_source_path    = 'free-library/includes/class-free-library-rest-api.php';
$source_rest_api_hook_records = phase0_contract_inventory_parse_rest_api_hook_records(
	phase0_contract_inventory_source( $rest_api_hook_source_path ),
	$rest_api_hook_source_path,
	'Free_Library_REST_API'
);
phase0_contract_inventory_assert( $source_rest_api_hook_records === $inventory_rest_api_hook_records, 'The rest_api_init registration callback and priority must exactly match Free_Library_REST_API::__construct().' );
phase0_contract_inventory_assert(
	array(
		array(
			'action'   => 'rest_api_init',
			'priority' => 20,
			'callback' => 'Free_Library_REST_API::register_rest_routes',
			'source'   => array(
				'path'   => 'free-library/includes/class-free-library-rest-api.php',
				'anchor' => 'Free_Library_REST_API::__construct',
			),
		),
	) === $inventory_rest_api_hook_records,
	'REST runtime-hook ownership must retain the exact rest_api_init callback and priority.'
);

$runtime_hooks = $inventory['runtime_hooks'] ?? null;
phase0_contract_inventory_assert( is_array( $runtime_hooks ) && array( 'schema_version', 'scope', 'records', 'exceptions' ) === array_keys( $runtime_hooks ), 'The exact runtime-hook inventory must expose a versioned scope, records, and explicit exceptions.' );
phase0_contract_inventory_assert( 1 === $runtime_hooks['schema_version'], 'The exact runtime-hook inventory must expose schema version 1.' );
phase0_contract_inventory_assert(
	array(
		'production_php_root'          => 'free-library',
		'excluded_paths'               => array( 'vendor', 'build' ),
		'registration_guard_semantics' => 'lexical_call_site_only; constructor/bootstrap reachability is not inferred',
		'registration_apis'            => array( 'add_action', 'add_filter', 'register_activation_hook', 'register_deactivation_hook' ),
	) === $runtime_hooks['scope'],
	'The exact runtime-hook inventory scope must remain bounded to first-party PHP registrations.'
);
$inventory_runtime_hook_descriptors      = phase0_contract_inventory_runtime_hook_descriptors( $runtime_hooks['records'], 'Inventory runtime-hook ownership' );
$source_runtime_hook_dynamic_expressions = array();
$source_runtime_hook_records             = phase0_contract_inventory_runtime_hook_records_from_source( $source_runtime_hook_dynamic_expressions );
$source_runtime_hook_descriptors         = phase0_contract_inventory_runtime_hook_descriptors( $source_runtime_hook_records, 'Source runtime-hook ownership' );
phase0_contract_inventory_assert( $source_runtime_hook_descriptors === $inventory_runtime_hook_descriptors, 'Exact runtime-hook inventory records must match every scoped source registration.' );
phase0_contract_inventory_assert( 124 === count( $source_runtime_hook_records ), 'The first-party runtime-hook registration count must remain exactly 124.' );
$runtime_hook_counts = array_count_values(
	array_map(
		static function ( $record ) {
			return $record['type'];
		},
		$source_runtime_hook_records
	)
);
ksort( $runtime_hook_counts );
phase0_contract_inventory_assert(
	array(
		'action'       => 68,
		'activation'   => 1,
		'deactivation' => 1,
		'filter'       => 54,
	) === $runtime_hook_counts,
	'First-party runtime-hook registrations must retain exactly 68 actions, 54 filters, one activation hook, and one deactivation hook.'
);
$processing_memory_hooks = array_values(
	array_filter(
		$runtime_hooks['records'],
		static fn( array $record ): bool => 'free_library_processing_memory_limit' === $record['hook']
	)
);
phase0_contract_inventory_assert(
	array(
		array(
			'type'               => 'filter',
			'hook'               => 'free_library_processing_memory_limit',
			'target'             => null,
			'callback'           => 'dynamic:$processing_limit',
			'priority'           => 0,
			'accepted_args'      => 1,
			'registration_guard' => 'unconditional',
			'source'             => array(
				'path'   => 'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
				'anchor' => 'Free_Library_REST_Uploads_Controller::raise_processing_memory_limit',
			),
		),
	) === $processing_memory_hooks,
	'Temporary processing-memory allowance must retain its exact controller owner, context and early priority.'
);
phase0_contract_inventory_assert( is_array( $runtime_hooks['exceptions'] ) && 5 === count( $runtime_hooks['exceptions'] ), 'The exact runtime-hook inventory must retain five explicit dynamic registration exceptions.' );
$runtime_hook_exception = $runtime_hooks['exceptions'][0];
phase0_contract_inventory_assert( is_array( $runtime_hook_exception ) && array( 'registration_api', 'expression', 'source', 'reason' ) === array_keys( $runtime_hook_exception ), 'The runtime-hook exception must identify the API, expression, source, and reason.' );
phase0_contract_inventory_assert( 'add_action' === $runtime_hook_exception['registration_api'] && 'self::CRON_HOOK' === $runtime_hook_exception['expression'], 'The only dynamic runtime-hook expression must remain the cover-derivative class constant.' );
phase0_contract_inventory_assert( is_array( $runtime_hook_exception['source'] ) && array( 'path', 'anchor' ) === array_keys( $runtime_hook_exception['source'] ), 'The runtime-hook exception must remain traceable to a source anchor.' );
phase0_contract_inventory_assert( 'free-library/includes/services/class-free-library-cover-derivatives.php' === $runtime_hook_exception['source']['path'] && 'Free_Library_Cover_Derivatives::register_hooks' === $runtime_hook_exception['source']['anchor'], 'The dynamic cover-derivative hook exception must retain its source anchor.' );
phase0_contract_inventory_assert( is_string( $runtime_hook_exception['reason'] ) && '' !== $runtime_hook_exception['reason'], 'The dynamic runtime-hook exception must explain why static resolution is not performed.' );
$exception_descriptors = array();
foreach ( $runtime_hooks['exceptions'] as $exception ) {
	$exception_descriptors[] = implode( "\x1f", array( $exception['registration_api'], $exception['expression'], $exception['source']['path'], $exception['source']['anchor'] ) );
}
$exception_descriptors = phase0_contract_inventory_sorted_unique( $exception_descriptors );
phase0_contract_inventory_assert( count( $runtime_hooks['exceptions'] ) === count( $exception_descriptors ), 'Runtime-hook exceptions must be unique.' );
$source_dynamic_exception_descriptors = phase0_contract_inventory_sorted_unique(
	array_map(
		static function ( $exception ) {
			return implode( "\x1f", array( $exception['registration_api'], $exception['expression'], $exception['source']['path'], $exception['source']['anchor'] ) );
		},
		$source_runtime_hook_dynamic_expressions
	)
);
phase0_contract_inventory_assert( $source_dynamic_exception_descriptors === $exception_descriptors, 'Every dynamic action/filter hook expression must have exactly one current explicit exception.' );
phase0_contract_inventory_assert( in_array( implode( "\x1f", array( 'add_action', 'self::CRON_HOOK', 'free-library/includes/services/class-free-library-cover-derivatives.php', 'Free_Library_Cover_Derivatives::register_hooks' ) ), $exception_descriptors, true ), 'Runtime-hook exceptions must not become stale or detached from their source record.' );

$mcp_source = phase0_contract_inventory_source( $inventory['rest']['mcp']['path'] );
phase0_contract_inventory_assert( false !== strpos( $mcp_source, 'class ' . $inventory['rest']['mcp']['class'] ), 'The MCP server must remain in the runtime inventory.' );
phase0_contract_inventory_assert( false !== strpos( $mcp_source, $inventory['rest']['mcp']['route'] ), 'The MCP route must remain in the runtime inventory.' );

$tool_result_owner = $inventory['rest']['mcp']['tool_result_owner'] ?? null;
phase0_contract_inventory_assert(
	array(
		'source'           => array(
			'path'   => 'free-library/includes/mcp/class-free-library-mcp-tool-result.php',
			'anchor' => 'Free_Library_MCP_Tool_Result',
		),
		'native_errors'    => 'WordPress_Core_rest_convert_error_to_response',
		'invocation_flags' => array( 'oauth_active', 'allow_sharing_credentials' ),
		'server_retains'   => array( 'request_dispatch', 'operation_policy', 'delegated_completion', 'success_projection', 'invocation_state_restoration' ),
		'operation_errors' => 'existing_server_code_message_default_400_contract',
		'scope'            => 'native_response_headers_and_encoding_without_authorization_schema_or_storage_authority',
		'fixtures'         => array( 'tests/mcp-server.test.php', 'tests/mcp-oauth-projection.test.php', 'tests/mcp-permission-policy-absent.test.php' ),
	) === $tool_result_owner,
	'MCP result ownership must remain separate from dispatch, policy and invocation state.'
);
$tool_result_source = phase0_contract_inventory_source( $tool_result_owner['source']['path'] );
phase0_contract_inventory_assert( false !== strpos( $tool_result_source, 'class ' . $tool_result_owner['source']['anchor'] ), 'The passive MCP result owner must exist in its inventoried runtime file.' );

$delegation_sources = $inventory['rest']['mcp']['optional_oauth']['delegation_sources'];
phase0_contract_inventory_assert( 'ADR-0153' === $delegation_sources['decision'] && 7 === $delegation_sources['maximum_optional_sources'] && 'free-library' === $delegation_sources['default_resource_id'], 'OAuth source inventory must retain the bounded optional sources and non-overridable Library default.' );
phase0_contract_inventory_assert( 'free_library_oauth_delegation_sources' === $delegation_sources['registration_hook'] && 'unknown_missing_or_unavailable_source_denies_without_native_fallback' === $delegation_sources['failure'], 'OAuth source inventory must name the trusted installation hook and fail-closed delivery contract.' );

$transfer_authority = $inventory['rest']['delegated_uploads']['native_transfer_authority'];
phase0_contract_inventory_assert( 'ADR-0154' === $transfer_authority['decision'] && 'revalidate_media_upload' === $transfer_authority['adapter_method'] && 'revalidate_media_upload' === $transfer_authority['gateway_method'], 'Course upload transfer authority must use the bounded native continuation contract.' );
phase0_contract_inventory_assert( 'strict_expected_revision_unchanged' === $transfer_authority['mutation_preflight'] && 'strict_preflight_only_when_extension_absent' === $transfer_authority['legacy_peer'], 'Transfer revalidation must preserve strict mutation and conservative older-peer behavior.' );

$scheduled_hook_names = array_map(
	static function ( $entry ) {
		return $entry['name'];
	},
	$inventory['scheduled_hooks']
);
phase0_contract_inventory_assert( $scheduled_hook_names === array_values( array_unique( $scheduled_hook_names ) ), 'Scheduled-hook inventory entries must be unique.' );
$google_oauth_ownership = null;
foreach ( $inventory['integrations'] as $integration ) {
	if ( 'google_oauth' === $integration['name'] ) {
		$google_oauth_ownership = $integration;
	}
}
phase0_contract_inventory_assert(
	is_array( $google_oauth_ownership )
		&& 'optional_shared_authorization_lifecycle' === $google_oauth_ownership['mode']
		&& array( 'path' => 'free-library/includes/core/class-free-library-settings-lock.php', 'anchor' => 'Free_Library_Settings_Lock' ) === $google_oauth_ownership['source']
		&& array( 'path' => 'free-library/includes/class-free-library-google-token-coordinator.php', 'anchor' => 'capture_refresh_context' ) === $google_oauth_ownership['publication']
		&& array( 'path' => 'free-library/includes/class-free-library-google-oauth-credentials.php', 'anchor' => 'Free_Library_Google_OAuth_Credentials' ) === $google_oauth_ownership['credential_writes']
		&& 'zero_wait_nonrecursive_original_native_session_no_sql_transaction_over_provider_io' === $google_oauth_ownership['coordination']
		&& 'fresh_private_credentials_token_binding_expiry_before_after_sdk_and_after_option_lease_cleanup' === $google_oauth_ownership['publication_proof']
		&& 'same_original_handle_before_after_each_wordpress_mutation_and_checked_readback' === $google_oauth_ownership['credential_write_proof']
		&& 30 === $google_oauth_ownership['lease_ttl_seconds']
		&& 'access_only_no_implicit_sdk_refresh' === $google_oauth_ownership['service_clients']
		&& 'stop_further_writes_retain_established_effects_and_uncertain_markers' === $google_oauth_ownership['uncertainty']
		&& array( 'not_multi_option_atomicity', 'no_arbitrary_raw_same_session_lock_generation_fence', 'unchanged_sdk_transport_timeouts', 'package_installed_and_live_provider_acceptance_separate' ) === $google_oauth_ownership['limits']
		&& array( 'tests/settings-lock-regression.php', 'tests/google-refresh-publication-regression.php', 'tests/google-oauth-credential-migration-regression.php', 'tests/settings-rest-boundary-regression.php', 'tests/integration/google-refresh-publication-rehearsal.php' ) === $google_oauth_ownership['fixtures']
		&& 'docs/adr/0149-google-authorization-publication.md' === $google_oauth_ownership['decision'],
	'Optional Google OAuth must retain original-session publication ownership, access-only SDK clients and explicit limits.'
);
$activity_cleanup_ownership = null;
foreach ( $inventory['integrations'] as $integration ) {
	if ( 'buddypress' === $integration['name'] ) {
		$activity_cleanup_ownership = $integration['activity_cleanup'] ?? null;
	}
}
$lms_withdrawal_ownership = null;
$lms_staging_ownership    = null;
$lms_gateway_ownership    = null;
foreach ( $inventory['integrations'] as $integration ) {
	if ( 'iarf_lms' === $integration['name'] ) {
		$lms_staging_ownership    = $integration['projection_staging'] ?? null;
		$lms_withdrawal_ownership = $integration['projection_withdrawal'] ?? null;
		$lms_gateway_ownership    = $integration['authority'] ?? null;
	}
}
phase0_contract_inventory_assert(
	array(
		'contract_version'                => 1,
		'projection_gateway'              => 'IARF_LMS_Library_Gateway',
		'projection_adapter'              => 'Free_Library_LMS_Adapter',
		'authoring_gateway'               => 'IARF_LMS_Library_Authoring_Gateway',
		'authoring_adapter'               => 'Free_Library_LMS_Authoring_Adapter',
		'absent_gateway'                  => 'operation_specific_unavailable_without_old_authorizers',
		'standalone_reference_inspection' => 'allow_only_after_complete_class_function_option_and_seven_table_absence_proof',
		'retained_delivery_boundary'      => 'immutable_published_snapshot_membership_is_separate_from_mutable_working_authority',
		'fixtures'                        => array( 'tests/lms-authority-boundary.test.php', 'tests/lms-authoring-adapter-contract.test.php', 'tests/lms-download-permissions.test.php' ),
		'decision'                        => 'docs/adr/0111-current-gateway-authorities-only.md',
		'prepared_source_revision'        => array(
			'decision'          => 'docs/adr/0164-prepared-source-subtitle-revisions.md',
			'operation'         => 'authorize_source_subtitle_revision',
			'gateway_extension' => 'optional_v1_method_required_only_for_this_operation',
			'library_contract'  => 2,
			'owner'             => array(
				'path'   => 'free-library/includes/services/class-free-library-lms-source-subtitle-revision.php',
				'anchor' => 'Free_Library_LMS_Source_Subtitle_Revision::replace',
			),
			'authority'         => 'current_prepared_journal_source_course_revision_original_actor_and_saved_grant_or_manager',
			'predecessor'       => 'complete_row_and_bytes_unchanged_item_zero_nonprimary_and_reference_shapes_admitted',
			'successor'         => 'new_itemless_nonprimary_managed_protected_canonical_vtt_and_immutable_legacy_fingerprint_receipt',
			'effects'           => 'detached_staging_then_network_first_locked_owned_library_sql_retained_uncertain_copies_no_cleanup',
			'fixtures'          => array( 'tests/lms-source-subtitle-revision-authority.test.php', 'tests/lms-source-subtitle-revision-owner.test.php' ),
		),
	) === $lms_gateway_ownership,
	'LMS authority must use current gateways and preserve genuine standalone reference absence proof.'
);
phase0_contract_inventory_assert(
	array(
		'source'               => array(
			'path'   => 'free-library/includes/services/class-free-library-lms-projection-service.php',
			'anchor' => 'Free_Library_LMS_Projection_Service::withdraw_projection',
		),
		'implementation'       => array(
			'path'   => 'free-library/includes/services/class-free-library-lms-projection-withdrawal.php',
			'anchor' => 'Free_Library_LMS_Projection_Withdrawal::withdraw',
		),
		'execution_owner'      => 'authorized_network_caller_transaction_only',
		'transactional_tables' => array( 'items' ),
		'admission'            => 'exact_current_explicit_owned_root_and_optional_explicit_published_revision',
		'writes'               => array( 'root_status_draft', 'root_unlisted', 'root_content_revision_advance', 'root_date_modified' ),
		'retained'             => 'ownership_bytes_graph_media_credits_and_immutable_publication_history',
		'completion'           => 'caller_pending_exact_native_readback_no_transaction_controls_or_compensation',
		'effects'              => 'database_only_no_rest_provider_filesystem_cache_activity_or_schema_repair',
		'deferred'             => array( 'postcommit_network_activity_and_caption_completion', 'remaining_network_reference_writers', 'delivery_and_installation_conversion' ),
	) === $lms_withdrawal_ownership,
	'LMS withdrawal must retain exact root ownership and caller-pending database-only effects.'
);
phase0_contract_inventory_assert(
	array(
		'source'               => array(
			'path'   => 'free-library/includes/services/class-free-library-lms-projection-service.php',
			'anchor' => 'Free_Library_LMS_Projection_Service::stage_projection',
		),
		'execution_owner'      => 'borrow_proven_active_caller_or_own_short_idle_scope',
		'transactional_tables' => array( 'items', 'item_versions', 'lms_projection_revisions' ),
		'reference_admission'  => 'sorted_current_item_and_version_rows_retained_through_exact_stage_insert_readback',
		'public_validation'    => 'read_only_lock_free',
		'idempotency'          => 'unique_course_revision_exact_payload_checksum_predecessor_and_current_reference_reproof',
		'completion'           => 'owned_checked_commit_idle_reproof_or_finite_unknown; borrowed_result_remains_caller_pending',
		'effects'              => 'database_only_no_provider_filesystem_cache_activity_or_schema_repair',
		'deferred'             => array( 'remaining_network_reference_writers', 'delivery_continuity', 'youtube_conversion_transport_and_installation_cutover' ),
	) === $lms_staging_ownership,
	'LMS staging ownership must retain current references, exact retry and its remaining integration gates.'
);
phase0_contract_inventory_assert(
	array(
		'source'           => array(
			'path'   => 'free-library/includes/core/class-free-library-activity-cleanup-proof.php',
			'anchor' => 'Free_Library_Activity_Cleanup_Proof',
		),
		'identity_columns' => array(
			'item'    => 'item_id',
			'comment' => 'secondary_item_id',
		),
		'execution_owner'  => 'caller',
		'normal_load'      => 'declaration_only',
		'deferred'         => array( 'durable_activity_retries', 'installed_buddypress_acceptance' ),
	) === $activity_cleanup_ownership,
	'Activity cleanup must retain fixed identity scope, caller ownership and explicit evidence limits.'
);

phase0_contract_inventory_assert(
	array(
		'source'                          => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-comments-controller.php',
			'anchor' => 'Free_Library_REST_Comments_Controller',
		),
		'execution_owner'                 => 'controller',
		'transactional_tables'            => array( 'items', 'comments' ),
		'lock_order'                      => array( 'item', 'comment_rows' ),
		'item_deletion_comment_retention' => 'preserved',
		'response_completion'             => array(
			'hydration_owner'          => 'get_saved_comment_data',
			'confirmed_save_fields'    => array( 'comment_saved', 'comment_id' ),
			'caller'                   => array(
				'path'   => 'src/components/comments/useCommentForm.ts',
				'anchor' => 'useCommentForm',
			),
			'unverified_outcome'       => 'never_claims_saved',
			'same_target_failure'      => 'retain_draft_and_require_refresh',
			'automatic_mutation_retry' => 'none',
			'acknowledgement'          => 'complete_item_parent_identity_postimage_create_principal_approved_type_rating',
			'lifetime'                 => 'captured_target_session_nonce_endpoint_share_token_current_view_and_opaque_operation',
			'pending_draft'            => 'freeze_inputs_and_block_duplicate_submit_or_composer_replacement',
		),
		'client_deletion'                 => array(
			'source'                   => array(
				'path'   => 'src/services/commentDeletion.ts',
				'anchor' => 'deleteComment',
			),
			'caller'                   => array(
				'path'   => 'src/components/comments/CommentItem.tsx',
				'anchor' => 'handleDelete',
			),
			'primary_proof'            => 'exact_comment_and_item_identity_or_committed_cleanup_receipt',
			'unknown_result'           => 'retain_row_and_require_refresh',
			'automatic_mutation_retry' => 'none',
		),
		'thread_reader'                   => array(
			'source'             => array(
				'path'   => 'src/components/comments/useDiscussionRead.ts',
				'anchor' => 'useDiscussionRead',
			),
			'scope'              => array( 'item', 'principal', 'share_token', 'nonce', 'endpoint', 'retry' ),
			'superseded_request' => 'abort_and_ignore',
			'callbacks'          => 'current_context_functional_updates',
			'deferred'           => array( 'cross_client_revisions' ),
			'transport'          => 'src/utils/libraryReadRequest.ts::libraryReadRequest',
			'projection'         => 'complete_checked_approved_tree_one_canonical_copy_current_updates',
		),
		'deferred'                        => array( 'existing_orphan_conversion', 'publication_notification_completion' ),
		'client_transport'                => array(
			'source'     => array(
				'path'   => 'src/services/commentRequest.ts',
				'anchor' => 'requestCommentWrite',
			),
			'context'    => 'explicit_captured_authenticated_tuple_endpoint_share_token',
			'operations' => array( 'create', 'update_content_only', 'delete' ),
			'nonce'      => 'never_substitute_refresh_or_replay',
			'errors'     => 'finite_matching_http_status_and_preserved_outcome_presence_otherwise_unverified',
		),
	) === ( $inventory['rest']['comment_mutations'] ?? null ),
	'Comment mutation ownership must retain item-first coordination and explicit conversion/provider limits.'
);

phase0_contract_inventory_assert(
	array(
		'source'               => array(
			'path'   => 'free-library/includes/services/class-free-library-book-metadata-service.php',
			'anchor' => 'Free_Library_Book_Metadata_Service',
		),
		'caller'               => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-searches-controller.php',
			'anchor' => 'Free_Library_REST_Searches_Controller',
		),
		'operations'           => array( 'search', 'lookup_by_isbn' ),
		'provider_scope'       => array( 'google_books', 'open_library' ),
		'service_ownership'    => array( 'provider_selection', 'isbn_matching', 'bounded_safe_http_metadata' ),
		'controller_ownership' => array( 'request_parameters', 'authentication_and_capabilities', 'rest_response', 'cover_sideload' ),
		'constructor_io'       => 'none',
		'deferred'             => array( 'openalex_compatibility_and_failure_projection', 'complete_provider_dtos', 'installed_provider_acceptance' ),
		'cover_fetch'          => array(
			'source'          => array(
				'path'   => 'free-library/includes/services/class-free-library-cover-fetcher.php',
				'anchor' => 'Free_Library_Cover_Fetcher::fetch',
			),
			'network_adapter' => array(
				'path'   => 'free-library/includes/core/class-free-library-network-public-resource-adapter.php',
				'anchor' => 'Free_Library_Network_Public_Resource_Adapter',
			),
			'constructor_io'  => 'none',
			'bounds'          => array(
				'maximum_bytes'               => 8388608,
				'maximum_headers'             => 32768,
				'maximum_redirects'           => 3,
				'connect_timeout_ms'          => 2000,
				'transfer_timeout_ms_per_hop' => 15000,
			),
			'direct_proxy'    => 'unavailable_without_bypassing_configured_egress',
			'failure'         => 'nonfatal_cover_failure_preserves_metadata_and_preview',
			'network_failure' => 'never_falls_back_to_direct_transport',
		),
	) === ( $inventory['rest']['book_metadata'] ?? null ),
	'Book metadata ownership must keep REST authority and cover effects in the caller.'
);

phase0_contract_inventory_assert(
	array(
		'source'              => array(
			'path'   => 'free-library/includes/services/class-free-library-youtube-link-staging.php',
			'anchor' => 'Free_Library_YouTube_Link_Staging::persist',
		),
		'caller'              => 'Free_Library_REST_Uploads_Controller::link_youtube_video',
		'authority_owner'     => 'existing LMS upload preflight and current WordPress principal',
		'write_scope'         => 'one unattached ready unmanaged YouTube item_versions row',
		'transaction_posture' => 'autocommit and idle required before insert and success; no caller transaction takeover',
		'success_proof'       => 'native single insert, fresh identity and exact uncached persisted fields including claim',
		'uncertain_insert'    => 'retain for existing staged-claim recovery',
		'provider_io'         => 'none',
		'deferred'            => array( 'historical_owned_publication_continuity', 'other_upload_creator_persistence', 'installed_acceptance' ),
	) === ( $inventory['rest']['youtube_link_staging'] ?? null ),
	'YouTube-link staging must retain exact persistence, caller ownership, recovery and evidence limits.'
);

foreach ( $inventory['scheduled_hooks'] as $hook ) {
	$source = phase0_contract_inventory_source( $hook['source']['path'] );
	phase0_contract_inventory_assert( false !== strpos( $source, $hook['name'] ) || false !== strpos( $source, 'CRON_HOOK' ), "Scheduled hook {$hook['name']} must remain traceable to its source." );
	phase0_contract_inventory_assert( isset( $hook['handler'], $hook['runtime_hook_expression'] ) && is_string( $hook['handler'] ) && '' !== $hook['handler'] && is_string( $hook['runtime_hook_expression'] ) && '' !== $hook['runtime_hook_expression'], "Scheduled hook {$hook['name']} must link its statically known handler and registration expression." );
	$linked_handlers = array_filter(
		$runtime_hooks['records'],
		static function ( $record ) use ( $hook ) {
			return 'action' === $record['type'] && $hook['handler'] === $record['callback'] && $hook['runtime_hook_expression'] === $record['hook'];
		}
	);
	phase0_contract_inventory_assert( 1 === count( $linked_handlers ), "Scheduled hook {$hook['name']} must link exactly one exact runtime-hook record by handler and hook expression." );
}

$type_fields = $inventory['type_configuration_and_dynamic_fields'] ?? null;
foreach ( $type_fields['ui_producers_and_consumers']['archive_ordering']['type_config_keys'] ?? array() as $archive_key ) {
	phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_source( 'src/components/manage/EditTypeModal.tsx' ), $archive_key ), "Archive ordering configuration {$archive_key} remains owned by the type editor." );
	phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_source( 'src/utils/sorting.ts' ), $archive_key ), "Archive ordering configuration {$archive_key} remains consumed by the read-only sorter." );
}
phase0_contract_inventory_assert( is_array( $type_fields ), 'Type configuration and dynamic-field ownership must be inventoried.' );
phase0_contract_inventory_assert( 1 === $type_fields['schema_version'], 'Type configuration inventory must expose schema version 1.' );
phase0_contract_inventory_assert( true === $type_fields['scope']['characterization_only'], 'Type configuration inventory must remain characterization-only.' );
phase0_contract_inventory_assert( null === $type_fields['scope']['fields_controller'], 'The inventory must not invent a Fields controller.' );
phase0_contract_inventory_assert( false !== strpos( $type_fields['scope']['fields_controller_status'], 'Taxonomies REST/MCP' ), 'Type configuration ownership must remain tied to taxonomy pass-through operations.' );

$type_terms = $type_fields['terms'];
phase0_contract_inventory_assert(
	array( 'logical_archetype', 'type_config' ) === $type_terms['persistence']['legacy_migration_ddl']['columns'],
	'Legacy migration DDL must remain the recorded authority for term type columns.'
);
phase0_contract_inventory_assert(
	array() === $type_terms['persistence']['canonical_database_service_ddl']['omitted_columns'],
	'Canonical database-service term DDL now owns both term columns.'
);
phase0_contract_inventory_assert(
	array(
		'Free_Library::activate -> Free_Library_Database::create_tables',
		'Free_Library::activate -> Free_Library_Database::insert_default_terms',
		'Free_Library::activate -> Free_Library_Migration::run (initialize_missing for marked; legacy_overwrite for legacy)',
	) === $type_terms['persistence']['activation_authority']['outer_order'],
	'Fresh activation must retain its direct create-tables, default-term, and migration-run order.'
);
phase0_contract_inventory_assert(
	array(
		'Free_Library_Migration::run_result -> Free_Library_Migration::create_tables',
		'Free_Library_Migration::run_result -> Free_Library_Database::create_tables',
		'Free_Library_Migration::run_result -> Free_Library_Migration::seed_default_types (selected mode)',
	) === $type_terms['persistence']['activation_authority']['inner_migration_order'],
	'Migration::run_result must retain its legacy DDL, canonical DDL, and seed order.'
);
phase0_contract_inventory_assert( false !== strpos( $type_terms['persistence']['activation_authority']['status'], 'not claim' ) && false !== strpos( $type_terms['persistence']['activation_authority']['status'], 'necessarily broken' ), 'DDL split notes must not overstate fresh-install breakage.' );

$bootstrap_source       = phase0_contract_inventory_source( 'free-library/free-library.php' );
$activate_body          = phase0_contract_inventory_method_body_text( $bootstrap_source, 'activate', 'Plugin activation' );
$marked_initialize_call = 'Free_Library_Migration::run(Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING)';
$legacy_overwrite_call  = 'Free_Library_Migration::run(Free_Library_Migration::SEED_MODE_LEGACY_OVERWRITE)';
$outer_activation_calls = array(
	strpos( $activate_body, '$db_manager->create_tables()' ),
	strpos( $activate_body, '$db_manager->insert_default_terms()' ),
	strpos( $activate_body, $marked_initialize_call ),
);
phase0_contract_inventory_assert( $outer_activation_calls[0] >= 0 && $outer_activation_calls[0] < $outer_activation_calls[1] && $outer_activation_calls[1] < $outer_activation_calls[2], 'Marked plugin activation must directly call create_tables, insert_default_terms, then initialize-missing Migration::run.' );
phase0_contract_inventory_assert( 1 === substr_count( $activate_body, $marked_initialize_call ) && 1 === substr_count( $activate_body, $legacy_overwrite_call ), 'Activation must expose exactly one marked initialize-missing call and one retained legacy-overwrite call.' );
$migration_run_body        = phase0_contract_inventory_method_body_text( $legacy_migration_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-migration.php' ), 'run', 'Migration boolean adapter' );
$migration_run_result_body = phase0_contract_inventory_method_body_text( $legacy_migration_source, 'run_result', 'Diagnostic migration runner' );
$migration_run_body        = $migration_run_result_body;
$inner_migration_calls     = array(
	strpos( $migration_run_body, 'self::create_tables()' ),
	strpos( $migration_run_body, 'Free_Library_Database::instance()->create_tables()' ),
	strpos( $migration_run_body, 'self::seed_default_types($mode)' ),
);
phase0_contract_inventory_assert( $inner_migration_calls[0] >= 0 && $inner_migration_calls[0] < $inner_migration_calls[1] && $inner_migration_calls[1] < $inner_migration_calls[2], 'Migration::run_result must call legacy DDL, canonical DDL, then seed_default_types.' );

$legacy_terms_ddl = phase0_contract_inventory_source_block( $legacy_migration_source, '$sql_terms = "CREATE TABLE', 'dbDelta( $sql_terms )', 'Legacy term DDL' );
phase0_contract_inventory_assert( false !== strpos( $legacy_terms_ddl, 'logical_archetype VARCHAR(50)' ) && false !== strpos( $legacy_terms_ddl, 'type_config LONGTEXT' ), 'Legacy term DDL must define logical_archetype and type_config.' );
$canonical_database_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-database.php' );
$canonical_database_body   = phase0_contract_inventory_method_body_source( $canonical_database_source, 'create_tables', 'Canonical database DDL' );
$canonical_terms_ddl       = phase0_contract_inventory_source_block( $canonical_database_body, '$sql_terms="CREATE TABLE', 'dbDelta($sql_terms)', 'Canonical term DDL' );
phase0_contract_inventory_assert( false === strpos( $canonical_terms_ddl, 'logical_archetype' ) && false === strpos( $canonical_terms_ddl, 'type_config' ), 'Canonical term DDL must continue omitting logical_archetype and type_config.' );

$seed_body   = phase0_contract_inventory_method_body_text( $legacy_migration_source, 'seed_default_types', 'Mode-gated default type seed' );
$seed_values = phase0_contract_inventory_method_body_text( $legacy_migration_source, 'rich_seed_managed_values', 'Rich default-type managed values' );
foreach ( array( 'name', 'logical_archetype', 'media_type', 'allowed_formats', 'type_config', 'is_subsidiary', 'show_in_catalogue' ) as $seed_key ) {
	phase0_contract_inventory_assert( false !== strpos( $seed_values, "'{$seed_key}'" ), "Rich default-type seed must continue owning {$seed_key}." );
}
$seed_mode_validation = phase0_contract_inventory_method_body_text( $legacy_migration_source, 'validate_seed_mode', 'Default type seed mode validation' );
foreach ( array( 'SEED_MODE_PRESERVE_EXISTING', 'SEED_MODE_INITIALIZE_MISSING', 'SEED_MODE_LEGACY_OVERWRITE' ) as $seed_mode ) {
	phase0_contract_inventory_assert( false !== strpos( $legacy_migration_source, "const {$seed_mode}" ) && false !== strpos( $seed_mode_validation, "self::{$seed_mode}" ), "Default type seed must retain its closed {$seed_mode} mode." );
}
// Seed decisions are covered by default-type-seed-ownership-regression.php; retain the declared ownership and operation order here.
phase0_contract_inventory_assert( false !== strpos( $seed_body, 'self::seed_default_types_initialize_missing($t,$seeds)' ), 'Initialize-missing seed mode must delegate to its bounded ownership helper.' );
$seed_body_source = phase0_contract_inventory_method_body_source( $legacy_migration_source, 'seed_default_types', 'Legacy default type seed' );
preg_match_all( '/\$seeds\[\'([^\']+)\'\]\s*=\s*(?:\[|array\s*\()/', $seed_body_source, $seed_slug_matches );
$seeded_type_slugs = $seed_slug_matches[1];
phase0_contract_inventory_assert( $type_fields['terms']['seed_defaults']['seeded_type_slugs'] === $seeded_type_slugs, 'Migration seeded type slugs must exactly match seed_default_types source order.' );
phase0_contract_inventory_assert( 11 === count( $seeded_type_slugs ), 'The current default type seed must contain exactly eleven type slugs.' );
$initialize_seed = phase0_contract_inventory_method_body_text( $legacy_migration_source, 'seed_default_types_initialize_missing', 'Initialize-missing default type seed' );
phase0_contract_inventory_assert_order( $initialize_seed, array( '$rows=array();', '$wpdb->get_results(', 'foreach($seedsas$slug=>$data)', 'if(null===$row)', '$wpdb->insert($table,$insert_data)', 'self::database_default_managed_values($slug)', '$wpdb->update($table,$managed' ), 'Initialize-missing default type seed' );
phase0_contract_inventory_assert( false !== strpos( $initialize_seed, 'LIMIT2' ) && false !== strpos( $initialize_seed, '1<count($matches)' ), 'Initialize-missing preflight must reject ambiguous duplicate taxonomy/slug rows before writing.' );

phase0_contract_inventory_assert_order( $initialize_seed, array( '$where=array_merge(', '\'term_id\'=>$row[\'term_id\']', '\'taxonomy\'=>\'type\'', '\'slug\'=>$slug', '$baseline', '$updated=$wpdb->update($table,$managed,$where);' ), 'Baseline enrichment exact-preimage fields and write order' );
phase0_contract_inventory_assert_order( $initialize_seed, array( 'if(0===$updated)', '$wpdb->get_row(', 'WHEREterm_id=%dLIMIT1', 'self::term_row_matches_managed_values($current,$managed)', 'self::term_row_matches_managed_values($current,$baseline)' ), 'Zero-row baseline enrichment current readback order' );
phase0_contract_inventory_assert( false !== strpos( $initialize_seed, 'returnself::seed_stage_failure();' ), 'Initialize-missing database uncertainty must return a bounded failure.' );
phase0_contract_inventory_assert( false !== strpos( $seed_body, 'if($exists)' ) && false !== strpos( $seed_body, '$wpdb->update($t,$update_data,array(\'term_id\'=>$exists))' ), 'Explicit legacy-overwrite mode must retain its existing-row update branch.' );
phase0_contract_inventory_assert( false !== strpos( $seed_body, '$wpdb->insert($t,$update_data)' ), 'Explicit legacy-overwrite mode must retain its missing-row insert branch.' );
$seed_overwrite_risk = $type_fields['terms']['seed_overwrite_risk'];
phase0_contract_inventory_assert( 'compatibility_exception' === $seed_overwrite_risk['status'], 'Legacy seed overwrite must remain explicitly classified as a contained compatibility exception.' );
phase0_contract_inventory_assert( false !== strpos( $seed_overwrite_risk['existing_row_branch'], 'legacy_overwrite' ) && false !== strpos( $seed_overwrite_risk['existing_row_branch'], '$wpdb->update' ), 'Seed overwrite inventory must describe its exact mode-gated existing-row branch.' );
phase0_contract_inventory_assert( array( 'preserve_existing', 'initialize_missing', 'legacy_overwrite' ) === array_keys( $type_fields['terms']['seed_defaults']['modes'] ), 'Default type seed inventory must expose the exact closed mode vocabulary.' );
$seed_dependency_slugs = array_map(
	static function ( $dependency ) {
		return $dependency['slug'];
	},
	$type_fields['terms']['seed_defaults']['lms_compatibility_dependencies']
);
sort( $seed_dependency_slugs );
phase0_contract_inventory_assert( array( 'course', 'occurrence', 'session' ) === $seed_dependency_slugs, 'LMS compatibility dependencies must retain course, session, and occurrence seed slugs.' );

$database_seed_source      = phase0_contract_inventory_source( 'free-library/includes/class-free-library-database.php' );
$database_seed_body_source = phase0_contract_inventory_method_body_source( $database_seed_source, 'insert_default_terms', 'Canonical default-term seed' );
preg_match_all( "/'name'\s*=>\s*'([^']+)'/", $database_seed_body_source, $database_seed_name_matches );
$database_seed_slugs     = array_map( 'phase0_contract_inventory_seed_slug_from_name', $database_seed_name_matches[1] );
$database_seed_inventory = $type_fields['terms']['database_service_seed_defaults'];
phase0_contract_inventory_assert( $database_seed_inventory['seeded_type_slugs'] === $database_seed_slugs, 'Database-service seeded type slugs must exactly match insert_default_terms source order.' );
phase0_contract_inventory_assert( 22 === count( $database_seed_slugs ), 'The database-service default type seed must contain exactly twenty-two type slugs.' );
phase0_contract_inventory_assert( array( 'Event', 'Course' ) === $database_seed_inventory['collection_type_defaults'], 'Database-service default collection types must remain Event and Course.' );
phase0_contract_inventory_assert( false !== strpos( $database_seed_body_source, "'type'=>\$default_types" ) && false !== strpos( $database_seed_body_source, "'collection_type'=>array_map" ) && ( false !== strpos( $database_seed_body_source, "['Event','Course']" ) || false !== strpos( $database_seed_body_source, "array('Event','Course')" ) ), 'Database-service seeds must retain separate type and collection_type families with Event and Course defaults.' );
phase0_contract_inventory_assert( false !== strpos( $database_seed_body_source, 'if(!$exists)' ) && false !== strpos( $database_seed_body_source, '$wpdb->insert($table_terms,$insert_data,$insert_formats)' ), 'Database-service default terms must retain their insert-if-absent branch.' );
phase0_contract_inventory_assert( false === strpos( $database_seed_body_source, '$wpdb->update' ), 'Database-service default terms must remain insert-only rather than gaining an update branch.' );
foreach ( array( 'taxonomy', 'name', 'slug', 'media_type', 'allowed_formats', 'allowed_roles', 'is_subsidiary', 'show_in_catalogue' ) as $database_seed_field ) {
	phase0_contract_inventory_assert( false !== strpos( $database_seed_body_source, "'{$database_seed_field}'" ), "Database-service seed must retain its {$database_seed_field} field boundary." );
}
phase0_contract_inventory_assert( 11 === $type_fields['terms']['seed_overlap']['count'] && $type_fields['terms']['seed_overlap']['slugs'] === array_values( array_intersect( $seeded_type_slugs, $database_seed_slugs ) ), 'The two seed families must retain their exact eleven-slug overlap in migration source order.' );
$database_only_slugs = array_values( array_diff( $database_seed_slugs, $seeded_type_slugs ) );
phase0_contract_inventory_assert( 11 === $type_fields['terms']['seed_overlap']['database_service_only_count'] && $type_fields['terms']['seed_overlap']['database_service_only_slugs'] === $database_only_slugs, 'The database-service-only seed slugs must retain their exact eleven-slug source order.' );
phase0_contract_inventory_assert( in_array( 'lesson', $database_only_slugs, true ), 'Lesson must remain characterized as database-service-only, not globally unseeded.' );
$youtube_alias_ownership = $inventory['storage_and_source_types']['youtube_alias_retirement'] ?? null;
phase0_contract_inventory_assert(
	is_array( $youtube_alias_ownership )
	&& 'docs/adr/0129-optional-historical-youtube-storage.md' === ( $youtube_alias_ownership['decision'] ?? null )
	&& 'proved_column_absence_and_exact_current_item_or_invalid_SQL_legacy_value_or_exact_binary_eligible_literal_canonical_counterpart' === $youtube_alias_ownership['admission']
	&& 'caller_required_metadata_update_NULL_only_for_admitted_nonnull_alias' === $youtube_alias_ownership['write_owner']
	&& 'exact_uncached_NULL_or_proved_column_absence_and_current_item_before_media_mutation' === $youtube_alias_ownership['completion']
	&& 'existing_operation_policy_unchanged' === $youtube_alias_ownership['authority_owner']
	&& 'ordinary_existing_storage_scope_or_Network_publication_caller' === $youtube_alias_ownership['transaction_owner']
	&& 'database_reads_only_no_backfill_provider_filesystem_DDL_or_transaction_controls' === $youtube_alias_ownership['effects']
	&& 'linked_catalogue_items_and_private_PDF_cover_writes' === $youtube_alias_ownership['excluded']
	&& 'fresh_fixed_native_exact_cardinality_field_and_current_item_id_fail_closed' === ( $youtube_alias_ownership['schema_probe'] ?? null )
	&& 'absent' === ( $youtube_alias_ownership['fresh_schema_columns'] ?? null )
	&& 'preserve_existing_columns_and_values' === ( $youtube_alias_ownership['additive_upgrade'] ?? null )
	&& 'zero_legacy_counts_only_on_proved_absence_with_retained_binary_canonical_flag_audit' === ( $youtube_alias_ownership['reconciliation'] ?? null )
	&& 'unchanged_finite_formats_missing_physical_storage_refuses_before_item_version_receipt_writes' === ( $youtube_alias_ownership['historical_conversion_recovery'] ?? null )
	&& false === ( $youtube_alias_ownership['automatic_contraction'] ?? null )
	&& 'verified_dev_and_production' === ( $youtube_alias_ownership['installed_contraction'] ?? null )
	&& 'current_admin_reviewed_complete_SQL_NULL_census_archived_preimages_sealed_idle_single_table_proof' === ( $youtube_alias_ownership['private_contraction'] ?? null )
	&& 'restore_tested_full_database_backup_and_prior_artifact' === ( $youtube_alias_ownership['post_contraction_recovery'] ?? null )
	&& array( 'whole_form_atomicity_and_provider_durability' ) === $youtube_alias_ownership['deferred'],
	'Alias retirement must distinguish proved absence, exact present admission, canonical audit and finite recovery/contraction gates.'
);
phase0_contract_inventory_assert(
	array(
		array(
			'path'   => 'free-library/includes/services/class-free-library-item-write-service.php',
			'anchor' => 'save_item_logic_body',
		),
		array(
			'path'   => 'free-library/includes/services/class-free-library-lms-projection-service.php',
			'anchor' => 'upsert_owned_item',
		),
		array(
			'path'   => 'free-library/includes/services/class-free-library-lms-projection-service.php',
			'anchor' => 'archive_removed_owned_items',
		),
	) === $youtube_alias_ownership['callers'],
	'Alias retirement must retain the ordinary writer and both owned LMS mutation callers.'
);
$lms_projection_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-lms-projection-service.php' );
$owned_graph_body      = phase0_contract_inventory_method_body_text( $lms_projection_source, 'apply_owned_graph', 'LMS owned projection type assignment' );
phase0_contract_inventory_assert( false !== strpos( $owned_graph_body, '$lms_parent_id?\'occurrence\':\'session\'' ), 'LMS owned projections must retain session and occurrence type dependencies.' );
$course_type_body = phase0_contract_inventory_method_body_text( $lms_projection_source, 'course_library_type_slug', 'LMS course type assignment' );
phase0_contract_inventory_assert( false !== strpos( $course_type_body, "return'course'" ), 'LMS course projections must retain the seeded course type dependency.' );
$taxonomy_source      = phase0_contract_inventory_source( 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php' );
$taxonomy_manage_body = phase0_contract_inventory_method_body_text( $taxonomy_source, 'manage_term', 'Taxonomy term writer' );
$taxonomy_scalar_read = $type_fields['terms']['scalar_reads'];
phase0_contract_inventory_assert(
	array(
		'path'    => 'free-library/includes/services/class-free-library-taxonomy-service.php',
		'methods' => array( 'get_term_archetype_result', 'get_term_id_by_slug_result', 'get_term_id_result', 'get_term_id_by_slug_excluding_result', 'get_term_id_by_name_result' ),
	) === $taxonomy_scalar_read['owner']
	&& array( 'value', 'found', 'query_failed' ) === $taxonomy_scalar_read['result_fields'],
	'Active scalar taxonomy reads must retain one explicit owner and independent raw-value, presence and failure facts.'
);
phase0_contract_inventory_assert(
	'captured_entry_driver_fresh_exact_empty_diagnostic_nonempty_nonwhitespace_string_excluding_falsey_string_zero' === $taxonomy_scalar_read['preparation']
	&& 'native_get_var_raw_string_integer_null_no_coercion_fresh_exact_empty_diagnostic_same_entry_driver' === $taxonomy_scalar_read['observation']
	&& 'unusable_preparation_or_throw_returns_null_false_true_returned_raw_value_and_presence_remain_independent_of_failure' === $taxonomy_scalar_read['failure']
	&& 'no_transaction_suppression_cache_provider_or_persistent_write_ownership' === $taxonomy_scalar_read['effects']
	&& array( 'fixed_prepared_predicates_and_value_argument_order', 'native_get_var_empty_string_to_null', 'existing_caller_errors_and_earlier_persisted_item_write' ) === $taxonomy_scalar_read['preservation']
	&& array( 'no_domain_enum_or_identifier_validation', 'no_physical_session_continuity_or_whole_form_atomicity' ) === $taxonomy_scalar_read['limits'],
	'Scalar read inventory must describe fresh native admission without claiming caller, provider or transaction ownership.'
);
phase0_contract_inventory_assert(
	array( 'archetype', 'slug', 'identity', 'slug_exclusion', 'exact_parent_name', 'fallback_name' ) === $taxonomy_scalar_read['query_shapes']
	&& 'canonical_mapped_terms_table_bound_with_identifier_placeholder' === $taxonomy_scalar_read['table_identifier'],
	'The scalar owner must declare its six fixed prepared shapes and canonical bound table identifier.'
);
phase0_contract_inventory_assert(
	array(
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::manage_term',
			'operation' => 'add',
		),
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::manage_term',
			'operation' => 'edit',
		),
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::bulk_add_terms',
			'operation' => 'bulk_add',
		),
	) === $taxonomy_scalar_read['slug_uniqueness_callers']
	&& 'checked_failure_before_raw_value_existing_collision_suffixing_and_bulk_prior_insert_cache_behavior_preserved' === $taxonomy_scalar_read['slug_caller_contract']
	&& array( 'no_request_wide_driver_or_physical_session_continuity_guarantee', 'scalar_reads_own_no_write_acknowledgment_transaction_or_cache_completion' ) === $taxonomy_scalar_read['slug_caller_limits'],
	'Add/edit/bulk slug callers must share checked lookup status without claiming broader writes, transactions or cache completion.'
);
phase0_contract_inventory_assert(
	array(
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::manage_term',
			'operation' => 'edit_existence',
			'method'    => 'get_term_id_result',
		),
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::manage_term',
			'operation' => 'edit_exclusion',
			'method'    => 'get_term_id_by_slug_excluding_result',
		),
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::bulk_add_terms',
			'operation' => 'exact_parent_name',
			'method'    => 'get_term_id_by_name_result',
		),
		array(
			'path'      => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
			'anchor'    => 'Free_Library_REST_Taxonomies_Controller::bulk_add_terms',
			'operation' => 'fallback_name',
			'method'    => 'get_term_id_by_name_result',
		),
	) === $taxonomy_scalar_read['lookup_callers'],
	'Edit and bulk name admission must declare their exact scalar owner facades.'
);
$term_input = $type_fields['terms']['input_contract'];
phase0_contract_inventory_assert(
	array(
		'path'    => 'free-library/includes/core/class-free-library-term-input-contract.php',
		'methods' => array( 'normalize', 'normalize_bulk', 'type_fields_admitted', 'non_negative_integer', 'restore_type_config_shape' ),
	) === $term_input['owner']
	&& 'canonical_and_supported_alias_fields_messages_action_rules_and_unknown_keys_preserved' === $term_input['single_term']
	&& 'native_int_or_canonical_decimal_string_nonnegative_within_php_integer_range' === $term_input['integer_admission'],
	'Term input must retain one explicit vocabulary owner, supported aliases and canonical integer admission.'
);
phase0_contract_inventory_assert(
	array(
		'nullable' => 'omitted_or_null_values_preserve_existing_full_form_defaults',
		'strings'  => array( 'media_type', 'logical_archetype', 'allowed_roles' ),
		'formats'  => 'string_or_array_of_string_values_without_key_restrictions_caller_retains_csv_or_array_normalization',
		'flags'    => 'bool_native_int_or_canonical_signed_decimal_string_within_php_integer_range_raw_values_preserved',
		'failure'  => 'existing_generic_bad_request_400_before_parsing_or_term_io_permission_gate_remains_first',
		'limits'   => array( 'no_new_enum_role_or_zero_one_flag_domain', 'type_config_unknown_keys_and_full_form_defaults_unchanged' ),
	) === $term_input['type_metadata'],
	'Optional term metadata must admit established representations before parsing while preserving values and full-form policy.'
);
phase0_contract_inventory_assert(
	array(
		'shape'         => 'nonempty_ordered_list_of_string_name_and_admitted_integer_level',
		'result'        => 'new_list_of_raw_name_and_canonical_int_level_unknown_row_keys_ignored',
		'ordering'      => 'existing_editor_gate_and_outer_taxonomy_guards_before_complete_admission_before_database_manager_term_reads_writes_or_cache',
		'failure'       => 'existing_generic_bad_request_400_without_prefix_reads_writes_or_completion',
		'normalization' => 'caller_retains_decode_unslash_sanitize_and_empty_name_policy',
		'limits'        => array( 'no_new_count_depth_or_name_length_limit', 'valid_payload_retains_existing_sequential_write_failure_semantics' ),
	) === $term_input['bulk'],
	'Bulk input must be admitted completely before owned effects without claiming SQL atomicity or new policy limits.'
);
$term_writes = $type_fields['terms']['term_writes'];
phase0_contract_inventory_assert(
	array(
		'path'       => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
		'anchor'     => 'Free_Library_REST_Taxonomies_Controller::manage_term',
		'operations' => array( 'add', 'edit' ),
	) === $term_writes['controller']
	&& array(
		'path'    => 'free-library/includes/services/class-free-library-taxonomy-write-service.php',
		'methods' => array( 'create', 'update' ),
	) === $term_writes['write_owner']
	&& array( 'term_id', 'query_failed', 'may_have_changed' ) === $term_writes['private_result_fields'],
	'Term writes must retain their explicit transport and native-write owners with private outcome facts.'
);
phase0_contract_inventory_assert(
	array(
		'path'       => 'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
		'anchor'     => 'Free_Library_REST_Taxonomies_Controller::bulk_add_terms',
		'operation'  => 'content_category_additions',
		'identity'   => 'count_and_parent_link_only_after_proven_row',
		'failure'    => 'stop_retain_prior_rows_and_parent_links_no_compensation_or_retry',
		'completion' => 'one_best_effort_original_owner_checked_attempt_after_prior_or_uncertain_effect',
	) === $term_writes['bulk_controller'],
	'Bulk additions must reuse checked identities and preserve earlier effects with original-owner failure completion.'
);
phase0_contract_inventory_assert(
	'captured_entry_driver_fresh_exact_empty_diagnostic_int_one_insert_positive_canonical_raw_id_or_int_zero_one_update' === $term_writes['native_write']
	&& 'one_native_query_dense_single_stdclass_exact_identity_and_submitted_fields_canonical_integer_or_exact_text_null' === $term_writes['postimage']
	&& 'existing_db_error_500_no_committed_identity_no_compensation_or_retry_earlier_rows_retained' === $term_writes['failure']
	&& 'one_best_effort_checked_attempt_on_current_original_owner_preserves_proven_write_outcome' === $term_writes['completion']
	&& array( 'existing_input_slug_type_config_and_permission_rules', 'raw_noncategory_port_caller_transaction_and_physical_session_continuity_not_claimed', 'best_effort_cache_completion_is_not_write_or_commit_acknowledgment' ) === $term_writes['limits'],
	'Term write admission must preserve honest zero-row proof, retained effects and the original caller boundaries.'
);
$category_owner = $term_writes['category_owner'];
phase0_contract_inventory_assert(
	array(
		'path'                    => 'free-library/includes/services/class-free-library-category-write-service.php',
		'methods'                 => array( 'create', 'update' ),
		'operations'              => array( 'content_category_add', 'content_category_edit', 'each_new_bulk_category_row' ),
		'private_result_fields'   => array( 'term_id', 'query_failed', 'may_have_changed', 'failure' ),
		'admission'               => 'exact_category_fields_original_driver_physical_connection_autocommit_one_known_idle_innodb_terms',
		'locks'                   => 'update_target_then_proposed_parent_chain_create_parent_chain_then_actual_inserted_id_reproof_no_item_or_reference_locks',
		'ancestry'                => 'direct_parent_must_be_category_existing_dangling_ancestors_retained_target_or_repeat_refused',
		'maximum_ancestor_visits' => 256,
		'overflow'                => 'explicit_conflict_without_truncated_success',
		'completion'              => 'private_surviving_savepoint_witness_exact_native_postimage_acknowledged_commit_and_original_session_idle',
		'failure'                 => 'confirmed_rollback_clears_possible_effect_ambiguous_session_or_commit_retains_uncertainty_no_retry_or_compensation',
		'caller_transaction'      => 'active_or_unknown_refused_before_data_writes_never_completed',
		'native_fixture'          => 'tests/integration/taxonomy-parent-rehearsal.php',
		'limits'                  => array( 'bulk_prefix_remains_committed', 'no_revision_or_idempotency', 'existing_graph_census_required_before_promotion', 'no_arbitrary_hook_serialization' ),
	) === $category_owner,
	'Category writes must own current ancestry, original-session completion and explicit caller/bulk limits.'
);
phase0_contract_inventory_assert(
	array(
		'controller_method'    => 'Free_Library_REST_Taxonomies_Controller::attempt_public_cache_completion',
		'service_method'       => 'Free_Library_Public_Cache_Completion::complete',
		'normal_success'       => 'confirmed_write_response_survives_false_throw_absence_or_owner_loss',
		'failed_write'         => 'existing_failure_retained_attempt_only_after_prior_or_possible_effect',
		'bulk_noop'            => 'all_skipped_has_no_attempt',
		'borrowed_transaction' => 'active_sql_refuses_cache_effect_preserving_caller_transaction',
	) === $term_writes['cache_completion'],
	'Taxonomy invalidation must have one checked owner and retain write outcomes without a borrowed-transaction cache guarantee.'
);
phase0_contract_inventory_assert( false !== strpos( $taxonomy_manage_body, 'wp_json_encode($params[\'type_config\'])' ), 'Taxonomy REST must continue JSON-encoding arbitrary type_config input.' );
phase0_contract_inventory_assert( false !== strpos( $taxonomy_manage_body, 'if($type_config)' ), 'Taxonomy REST create/update must retain the PHP-falsy type_config write gate.' );
foreach ( array( "'logical_archetype'", "'type_config'", "'is_subsidiary'", "'show_in_catalogue'" ) as $term_key ) {
	phase0_contract_inventory_assert( false !== strpos( $taxonomy_manage_body, $term_key ), "Taxonomy REST writer must retain {$term_key}." );
}
$taxonomy_get_body = phase0_contract_inventory_method_body_text( $taxonomy_source, 'get_taxonomy_terms', 'Taxonomy term reader' );
phase0_contract_inventory_assert( false !== strpos( $taxonomy_get_body, 'get_public_terms_result($taxonomy_slug)' ), 'Taxonomy REST must delegate public reads to their checked owner.' );
$taxonomy_public_read = $inventory['type_configuration_and_dynamic_fields']['terms']['public_read']['rest'];
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-taxonomy-service.php',
		'anchor' => 'Free_Library_Taxonomy_Service::get_public_terms_result',
	) === $taxonomy_public_read['read_owner']
	&& 'captured_original_driver_fresh_prepare_query_diagnostics_exact_integer_ack_dense_matching_stdclass_rows' === $taxonomy_public_read['native_rows']
	&& array( 'id', 'name', 'slug', 'description', 'parent', 'media_type', 'allowed_formats', 'allowed_roles', 'is_subsidiary', 'show_in_catalogue', 'logical_archetype', 'type_config', 'item_count' ) === $taxonomy_public_read['fields']
	&& 'complete_current_native_fields_new_objects_known_values_and_order_preserved_unknown_properties_excluded' === $taxonomy_public_read['projection']
	&& 'raw_empty_string_null_and_string_zero_preserved' === $taxonomy_public_read['empty_config']
	&& 'decoded into the public term response' === $taxonomy_public_read['valid_json']
	&& 'emitted as null' === $taxonomy_public_read['malformed_json']
	&& 'existing_db_error_500_without_partial_rows_or_diagnostics_valid_empty_list_remains_success' === $taxonomy_public_read['failure']
	&& 'no_writes_cache_invalidation_suppression_or_transaction_controls' === $taxonomy_public_read['effects']
	&& array( 'get_term_config_result', 'get_term_slug_result' ) === $taxonomy_public_read['retired_scalar_readers']
	&& array( 'existing_discovery_predicate_and_request_local_fallback_unchanged', 'no_physical_session_continuity_or_general_output_bound' ) === $taxonomy_public_read['limits'],
	'Public taxonomy reads retain native ownership, current fields, JSON behavior and explicit limits while retiring unused scalar readers.'
);
phase0_contract_inventory_assert( false !== strpos( $taxonomy_manage_body, 'wp_json_encode($params[\'type_config\'])' ), 'Type configuration must remain an unvalidated JSON pass-through at the REST boundary.' );
$mcp_source      = phase0_contract_inventory_source( 'free-library/includes/class-free-library-mcp-server.php' );
$mcp_list_body   = phase0_contract_inventory_method_body_text( $mcp_source, 'resolve_list_operation', 'MCP taxonomy list pass-through' );
$mcp_create_body = phase0_contract_inventory_method_body_text( $mcp_source, 'resolve_create_operation', 'MCP taxonomy create pass-through' );
$mcp_update_body = phase0_contract_inventory_method_body_text( $mcp_source, 'resolve_update_operation', 'MCP taxonomy update pass-through' );
$mcp_delete_body = phase0_contract_inventory_method_body_text( $mcp_source, 'resolve_delete_operation', 'MCP taxonomy delete pass-through' );
phase0_contract_inventory_assert( false !== strpos( $mcp_list_body, "case'terms':" ) && false !== strpos( $mcp_list_body, "operation_with_taxonomy('GET','/taxonomies/%s/terms'" ), 'MCP term listing must dispatch the existing taxonomy REST GET path.' );
phase0_contract_inventory_assert( false !== strpos( $mcp_create_body, "case'term':" ) && false !== strpos( $mcp_create_body, "operation_with_taxonomy('POST','/taxonomies/%s/terms'" ), 'MCP term creation must dispatch the existing taxonomy REST POST path.' );
phase0_contract_inventory_assert( false !== strpos( $mcp_update_body, "operation_with_taxonomy_and_id('PUT','/taxonomies/%s/terms/%d'" ) && false !== strpos( $mcp_update_body, "operation_with_taxonomy('POST','/taxonomies/%s/bulk-add'" ), 'MCP term update and bulk-add must dispatch the existing taxonomy REST paths.' );
phase0_contract_inventory_assert( false !== strpos( $mcp_delete_body, "operation_with_taxonomy_and_id('DELETE','/taxonomies/%s/terms/%d'" ), 'MCP term deletion must dispatch the existing taxonomy REST DELETE path.' );
phase0_contract_inventory_assert( false === strpos( $mcp_source, 'type_config' ), 'MCP must not define a separate type_config schema or transport field.' );
phase0_contract_inventory_assert( 5 === count( $type_terms['transport']['mcp_pass_through'] ), 'Type configuration transport inventory must retain five MCP taxonomy pass-through operations.' );

$generic_columns = array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_display' );
phase0_contract_inventory_assert( $generic_columns === $type_fields['items']['generic_columns'], 'The generic metadata inventory must retain exactly eight columns in canonical order.' );
$journal_title = $type_fields['items']['journal_title'] ?? array();
phase0_contract_inventory_assert(
	'container_title' === ( $journal_title['canonical_field'] ?? null )
	&& 'article_journal' === ( $journal_title['retired_stored_alias'] ?? null )
	&& array( 'article_journal', 'item_article_journal' ) === ( $journal_title['retired_input_aliases'] ?? null )
	&& 'ordinary_consumers_retired' === ( $journal_title['status'] ?? null ),
	'Journal metadata ownership must distinguish canonical runtime fields from retired aliases.'
);
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::validate',
	) === ( $journal_title['input']['source'] ?? null )
	&& 'rest_legacy_journal_input' === ( $journal_title['input']['failure_code'] ?? null )
	&& 400 === ( $journal_title['input']['failure_status'] ?? null ),
	'Journal alias refusal belongs to the shared ordinary item-input admission boundary.'
);
phase0_contract_inventory_assert(
	3 === count( $journal_title['presentation_sources'] ?? array() )
	&& false !== strpos( $journal_title['retained_storage'] ?? '', 'no DDL or automatic stored-value backfill' ),
	'Journal consumer retirement must retain all presentation owners and explicit physical-storage deferral.'
);
$part_extent = $type_fields['items']['part_extent'] ?? array();
phase0_contract_inventory_assert(
	array( 'part_detail_1', 'part_detail_2', 'extent' ) === ( $part_extent['canonical_fields'] ?? null )
	&& array( 'periodical_volume', 'periodical_issue', 'periodical_pages', 'book_page_count' ) === ( $part_extent['retired_stored_aliases'] ?? null )
	&& array( 'periodical_volume', 'item_periodical_volume', 'periodical_issue', 'item_periodical_issue', 'periodical_pages', 'item_periodical_pages', 'book_page_count', 'item_book_page_count', 'volume', 'issue', 'pages' ) === ( $part_extent['retired_input_aliases'] ?? null )
	&& 'ordinary_consumers_retired' === ( $part_extent['status'] ?? null ),
	'Part and extent ownership must distinguish canonical fields, stored aliases and retired child inputs.'
);
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::validate',
	) === ( $part_extent['input']['source'] ?? null )
	&& 'rest_legacy_part_extent_input' === ( $part_extent['input']['failure_code'] ?? null )
	&& 400 === ( $part_extent['input']['failure_status'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-structure-service.php',
		'anchor' => 'Free_Library_Structure_Service::update_structure',
	) === ( $part_extent['structure_writer'] ?? null ),
	'Part and extent refusal and canonical child dispatch retain their exact owners.'
);
phase0_contract_inventory_assert(
	6 === count( $part_extent['presentation_sources'] ?? array() )
	&& false !== strpos( $part_extent['boundary_exceptions'] ?? '', 'External article-search DTOs' )
	&& false !== strpos( $part_extent['retained_storage'] ?? '', 'no DDL or automatic stored-value backfill' ),
	'Part and extent retirement retains presentation owners, the external DTO boundary and physical-storage deferral.'
);
$issn = $type_fields['items']['issn'] ?? array();
phase0_contract_inventory_assert(
	'identifier_1' === ( $issn['canonical_issn_field'] ?? null )
	&& 'identifier_2' === ( $issn['canonical_doi_field'] ?? null )
	&& 'periodical_issn' === ( $issn['retired_stored_alias'] ?? null )
	&& array( 'periodical_issn', 'item_periodical_issn' ) === ( $issn['retired_input_aliases'] ?? null )
	&& 'ordinary_consumers_retired' === ( $issn['status'] ?? null ),
	'ISSN ownership must distinguish its primary identifier from DOI and the retired aliases.'
);
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::validate',
	) === ( $issn['input']['source'] ?? null )
	&& 'rest_legacy_issn_input' === ( $issn['input']['failure_code'] ?? null )
	&& 400 === ( $issn['input']['failure_status'] ?? null ),
	'ISSN alias refusal must retain its exact shared owner and finite error.'
);
phase0_contract_inventory_assert(
	array(
		array(
			'path'   => 'src/utils/citation.ts',
			'anchor' => 'generateRisContent',
		),
		array(
			'path'   => 'free-library/includes/core/class-free-library-router.php',
			'anchor' => 'Free_Library_Router::filter_seo_document',
		),
	) === ( $issn['presentation_sources'] ?? null )
	&& false !== strpos( $issn['ris_semantics'] ?? '', 'DO including books' )
	&& false !== strpos( $issn['read_posture'] ?? '', 'sole ISBN source after its reviewed conversion' )
	&& false !== strpos( $issn['retained_storage'] ?? '', 'no DDL or automatic stored-value backfill' ),
	'ISSN retirement must retain all presentation owners, distinct canonical export semantics and physical-storage deferral.'
);
$isbn = $type_fields['items']['isbn'] ?? array();
phase0_contract_inventory_assert(
	'identifier_1' === ( $isbn['canonical_field'] ?? null )
	&& 'book_isbn' === ( $isbn['retired_stored_alias'] ?? null )
	&& array( 'book_isbn', 'item_book_isbn' ) === ( $isbn['retired_input_aliases'] ?? null )
	&& 'ordinary_consumers_retired' === ( $isbn['status'] ?? null ),
	'ISBN ownership must retain the canonical primary identifier and exact retired aliases.'
);
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::validate',
	) === ( $isbn['input']['source'] ?? null )
	&& 'rest_legacy_isbn_input' === ( $isbn['input']['failure_code'] ?? null )
	&& 400 === ( $isbn['input']['failure_status'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-item-command-service.php',
		'anchor' => 'Free_Library_Item_Command_Service::patch_item',
	) === ( $isbn['conversion_owner'] ?? null ),
	'ISBN refusal uses the shared input boundary; finite conversion reuses the revision-guarded metadata command.'
);
phase0_contract_inventory_assert(
	( $issn['presentation_sources'] ?? null ) === ( $isbn['presentation_sources'] ?? null )
	&& ( $issn['anonymous_query'] ?? null ) === ( $isbn['anonymous_query'] ?? null )
	&& false !== strpos( $isbn['retained_storage'] ?? '', 'no DDL or automatic stored-value backfill' ),
	'ISBN retirement retains reviewed presentation/query owners and a separate physical-storage gate.'
);
$display_date_precision = $type_fields['items']['display_date_precision'] ?? array();
phase0_contract_inventory_assert(
	'date_display' === ( $display_date_precision['canonical_field'] ?? null )
	&& 'editor_provider_and_presentation_precision_preserved' === ( $display_date_precision['status'] ?? null )
	&& array(
		array(
			'path'   => 'src/components/ItemForm.tsx',
			'anchor' => 'ItemForm',
		),
		array(
			'path'   => 'src/components/form/DynamicFieldRenderer.tsx',
			'anchor' => 'DynamicFieldRenderer',
		),
		array(
			'path'   => 'src/components/form/StructureBuilder.tsx',
			'anchor' => 'SortableUnit',
		),
	) === ( $display_date_precision['producer_sources'] ?? null )
	&& array(
		'path'   => 'src/utils/date.ts',
		'anchor' => 'formatDate',
	) === ( $display_date_precision['formatter_source'] ?? null )
	&& false !== strpos( $display_date_precision['retained'] ?? '', 'separate reviewed conversion boundary' ),
	'Display-date producers preserve precision while legacy/LMS range conversion remains explicit.'
);
$item_language = $type_fields['items']['language'] ?? array();
phase0_contract_inventory_assert(
	'language_code' === ( $item_language['canonical_field'] ?? null )
	&& array( 'book_language', 'item_book_language' ) === ( $item_language['retired_input_aliases'] ?? null )
	&& 'ordinary_consumers_retired_conversion_pending' === ( $item_language['status'] ?? null )
	&& array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::validate',
	) === ( $item_language['input_owner'] ?? null )
	&& 'rest_legacy_language_input' === ( $item_language['failure_code'] ?? null )
	&& 400 === ( $item_language['failure_status'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-structure-service.php',
		'anchor' => 'Free_Library_Structure_Service::save_hierarchical_children',
	) === ( $item_language['hierarchy_producer'] ?? null )
	&& 'nonnull_canonical_child_else_nonempty_canonical_parent' === ( $item_language['hierarchy_payload'] ?? null )
	&& 'und' === ( $item_language['explicit_empty_child'] ?? null )
	&& 'und' === ( $item_language['ordinary_fallback'] ?? null )
	&& 'explicit_historical_reconciliation_only_with_checked_optional_column' === ( $item_language['stored_reads'] ?? null )
	&& 'unchanged_including_null_inheritance' === ( $item_language['version_languages'] ?? null )
	&& false === ( $item_language['automatic_backfill'] ?? null )
	&& false === ( $item_language['automatic_contraction'] ?? null ),
	'Item-language ownership retains canonical consumers, checked historical conversion and version-inheritance boundaries.'
);
$item_authors = $type_fields['items']['authors'] ?? array();
phase0_contract_inventory_assert(
	'authors' === ( $item_authors['canonical_field'] ?? null )
	&& array( 'item_author' ) === ( $item_authors['retired_input_aliases'] ?? null )
	&& 'ordinary_input_retired_canonical_inheritance_conversion_pending' === ( $item_authors['status'] ?? null )
	&& array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::validate',
	) === ( $item_authors['input_owner'] ?? null )
	&& 'rest_legacy_author_input' === ( $item_authors['failure_code'] ?? null )
	&& 400 === ( $item_authors['failure_status'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-structure-service.php',
		'anchor' => 'Free_Library_Structure_Service::save_hierarchical_children',
	) === ( $item_authors['hierarchy_producer'] ?? null )
	&& 'ordered_canonical_author_id_role_display_name_references' === ( $item_authors['hierarchy_payload'] ?? null )
	&& 'clear_child_authors' === ( $item_authors['explicit_empty_relationships'] ?? null )
	&& 'do_not_clear_existing_child_authors' === ( $item_authors['empty_parent_relationships'] ?? null )
	&& 'rest_structure_read_failed' === ( $item_authors['inheritance_read_failure'] ?? null )
	&& 'Free_Library_Structure_Service::hierarchy_database_diagnostic_is_clear' === ( $item_authors['hierarchy_diagnostic']['anchor'] ?? null )
	&& 'fresh_strict_empty_diagnostic_read_preserves_preparation_result_and_postimage_refusal' === ( $item_authors['hierarchy_diagnostic']['contract'] ?? null )
	&& 'Free_Library_Item_Input::is_terminal_child' === ( $item_authors['terminal_child_owner'] ?? null )
	&& array( 'sort_order', 'id' ) === ( $item_authors['projection_order'] ?? null )
	&& 'nonempty_trimmed_display_credit_else_canonical_name_then_sanitize_omit_only_empty' === ( $item_authors['projection_text'] ?? null )
	&& 'IARF_LMS_Library_Sync_Service::sync_course_author_relationships' === ( $item_authors['network_counterpart'] ?? null )
	&& array() === ( $item_authors['retained_compatibility_reads'] ?? null )
	&& array( 'text_only_author_search', 'private_pdf_duplicate_name_comparison' ) === ( $item_authors['retired_compatibility_reads'] ?? null )
	&& false === ( $item_authors['automatic_backfill'] ?? null )
	&& false === ( $item_authors['automatic_contraction'] ?? null ),
	'Author input retirement copies canonical references while retaining explicit conversion and cache/read boundaries.'
);
phase0_contract_inventory_assert(
	array(
		array(
			'path'   => 'free-library/includes/services/class-free-library-item-write-service.php',
			'anchor' => 'Free_Library_Item_Write_Service::handle_authors',
		),
		array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
			'anchor' => 'Free_Library_REST_Authors_Controller::sync_item_author_strings',
		),
		array(
			'path'   => 'free-library/includes/services/class-free-library-lms-projection-service.php',
			'anchor' => 'Free_Library_LMS_Projection_Service::apply_author_relationships',
		),
	) === ( $item_authors['projection_writers'] ?? null )
	&& false !== strpos( $item_authors['retained_storage'] ?? '', 'derived display/search cache' ),
	'Author display projections have reviewed writer ownership and remain separate from identity and user ownership.'
);
$explicit_end_date = $type_fields['items']['explicit_end_date'] ?? array();
$date_publisher    = $type_fields['items']['date_publisher'] ?? array();
phase0_contract_inventory_assert(
	array( 'date_display', 'publisher', 'date_end' ) === ( $date_publisher['canonical_fields'] ?? null )
	&& array( 'book_publication_date', 'book_publisher', 'publisher_name' ) === ( $date_publisher['retired_stored_aliases'] ?? null )
	&& array( 'date', 'publication_date', 'book_date', 'book_publication_date', 'item_book_publication_date', 'publisher_name', 'book_publisher', 'item_book_publisher' ) === ( $date_publisher['retired_input_aliases'] ?? null )
	&& 'ordinary_consumers_retired_conversion_verified' === ( $date_publisher['status'] ?? null )
	&& 'docs/adr/0124-canonical-course-dates-and-publishers.md' === ( $date_publisher['decision'] ?? null )
	&& 'rest_legacy_date_publisher_input' === ( $date_publisher['input']['failure_code'] ?? null )
	&& 400 === ( $date_publisher['input']['failure_status'] ?? null )
	&& 'preserve_stored_canonical' === ( $date_publisher['child_date_omission'] ?? null )
	&& 'clear_canonical' === ( $date_publisher['child_date_empty'] ?? null )
	&& 'retired' === ( $date_publisher['course_range']['derived_writer'] ?? null )
	&& 'preserve_parent_metadata' === ( $date_publisher['course_range']['ordinary_children'] ?? null )
	&& array( 'date_display', 'date_end' ) === ( $date_publisher['course_range']['canonical_fields'] ?? null )
	&& 'Network LMS' === ( $date_publisher['course_range']['schedule_owner'] ?? null )
	&& 'none' === ( $date_publisher['course_range']['neutral_dependency'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-item-write-service.php',
		'anchor' => 'Free_Library_Item_Write_Service::refresh_parent_sort_dates',
	) === ( $date_publisher['container_recency'] ?? null )
	&& false !== strpos( $date_publisher['retained_storage'] ?? '', 'No DDL or ordinary-read backfill' ),
	'Date/publisher inventory retains explicit course metadata, canonical-only claims, separate schedule and recency owners, and verified finite conversion with physical storage gates.'
);
phase0_contract_inventory_assert(
	'date_end' === ( $explicit_end_date['canonical_field'] ?? null )
	&& 'existing_nullable_DATETIME' === ( $explicit_end_date['storage'] ?? null )
	&& 'admitted_conversion_verified' === ( $explicit_end_date['status'] ?? null )
	&& 'docs/adr/0123-explicit-canonical-end-date.md' === ( $explicit_end_date['decision'] ?? null )
	&& array(
		'path'   => 'free-library/includes/core/class-free-library-item-input.php',
		'anchor' => 'Free_Library_Item_Input::normalize_date_end',
	) === ( $explicit_end_date['input_owner'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-item-command-service.php',
		'anchor' => 'Free_Library_Item_Command_Service::patch_item',
	) === ( $explicit_end_date['command_owner'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-item-write-service.php',
		'anchor' => 'Free_Library_Item_Write_Service::save_item_logic_body',
	) === ( $explicit_end_date['full_form_owner'] ?? null )
	&& array( 'YYYY-MM-DD', 'YYYY-MM-DD HH:MM:SS', 'YYYY-MM-DDTHH:MM:SS' ) === ( $explicit_end_date['accepted_input'] ?? null )
	&& array( 1000, 9999 ) === ( $explicit_end_date['year_range'] ?? null )
	&& array(
		'code'           => 'rest_invalid_date_end',
		'status'         => 400,
		'raw_value_echo' => false,
	) === ( $explicit_end_date['invalid_input'] ?? null )
	&& 'preserve' === ( $explicit_end_date['full_form_null'] ?? null )
	&& 'reject' === ( $explicit_end_date['patch_null'] ?? null )
	&& 'SQL_NULL' === ( $explicit_end_date['empty_string'] ?? null )
	&& array( 'date_display', 'date_start', 'publisher' ) === ( $explicit_end_date['endpoint_only_patch_preserves'] ?? null )
	&& false === ( $explicit_end_date['automatic_conversion'] ?? null ),
	'Explicit endpoint inventory must preserve typed storage, operation-specific null admission and verified finite conversion without automatic migration.'
);
$legacy_items_ddl = phase0_contract_inventory_source_block( $legacy_migration_source, '$sql_items = "CREATE TABLE', 'dbDelta( $sql_items )', 'Legacy item DDL' );
foreach ( $generic_columns as $column ) {
	phase0_contract_inventory_assert( 1 === preg_match( '/\b' . preg_quote( $column, '/' ) . '\s+(?:TEXT|VARCHAR\(50\)|VARCHAR\(255\))/', $legacy_items_ddl ), "Legacy item DDL must retain generic column {$column}." );
}
$canonical_items_ddl = phase0_contract_inventory_source_block( $canonical_database_body, '$sql_items="CREATE TABLE', 'dbDelta($sql_items)', 'Canonical item DDL' );
phase0_contract_inventory_assert( false !== strpos( $canonical_items_ddl, 'date_display VARCHAR(255)' ), 'Canonical item DDL must retain its current date_display declaration.' );
foreach ( array( 'publisher TEXT', 'container_title TEXT', 'identifier_1 VARCHAR(50)', 'identifier_2 VARCHAR(50)', 'part_detail_1 VARCHAR(50)', 'part_detail_2 VARCHAR(50)', 'extent VARCHAR(50)' ) as $omitted_generic_column ) {
	list( $omitted_name, $omitted_type ) = explode( ' ', $omitted_generic_column, 2 );
	phase0_contract_inventory_assert( 0 === preg_match( '/\\b' . preg_quote( $omitted_name, '/' ) . '\\s+' . preg_quote( $omitted_type, '/' ) . '/', $canonical_items_ddl ), "Canonical item DDL must retain its current omission of {$omitted_generic_column}." );
}
$item_language_storage = $inventory['storage_and_source_types']['item_language_storage_retirement'] ?? array();
phase0_contract_inventory_assert(
	'docs/adr/0128-canonical-item-language-storage.md' === ( $item_language_storage['decision'] ?? null )
	&& array( 'book_language' ) === ( $item_language_storage['fields'] ?? null )
	&& 'language_code' === ( $item_language_storage['canonical_field'] ?? null )
	&& 'absent' === ( $item_language_storage['fresh_schema_columns'] ?? null )
	&& 'preserve_existing_columns_and_values' === ( $item_language_storage['additive_upgrade'] ?? null )
	&& 'omitted_main_edit_related_recursive_and_sibling' === ( $item_language_storage['ordinary_response_aliases'] ?? null )
	&& 'checked_optional_column_or_fixed_null_alias' === ( $item_language_storage['historical_reconciliation'] ?? null )
	&& 'every_item_code_nonempty_and_exactly_normalized' === ( $item_language_storage['canonical_admission'] ?? null )
	&& 'unchanged_including_null_inheritance' === ( $item_language_storage['version_languages'] ?? null )
	&& 'unchanged_including_explicit_unknown' === ( $item_language_storage['bibliography_language_arrays'] ?? null )
	&& false === ( $item_language_storage['automatic_backfill'] ?? null )
	&& false === ( $item_language_storage['automatic_contraction'] ?? null )
	&& 'verified_dev_and_production' === ( $item_language_storage['installed_contraction'] ?? null )
	&& 'current_admin_reviewed_complete_census_sealed_idle_single_table_proof' === ( $item_language_storage['private_contraction'] ?? null )
	&& 'exact_preimages_and_explicit_review_dispositions' === ( $item_language_storage['populated_aliases'] ?? null )
	&& 'inspection_required_no_automatic_resume' === ( $item_language_storage['uncertain_ddl'] ?? null )
	&& 'restore_tested_full_database_backup_and_prior_artifact' === ( $item_language_storage['post_contraction_recovery'] ?? null ),
	'Item-language storage ownership must distinguish current source, historical conversion, finite contraction and verified installation.'
);
$bibliographic_storage         = $inventory['storage_and_source_types']['bibliographic_storage_retirement'] ?? array();
$retired_bibliographic_columns = array( 'publisher_name', 'book_isbn', 'book_publication_date', 'book_publisher', 'book_page_count', 'article_journal', 'periodical_issn', 'periodical_volume', 'periodical_issue', 'periodical_pages' );
phase0_contract_inventory_assert(
	'docs/adr/0127-bibliographic-storage-retirement.md' === ( $bibliographic_storage['decision'] ?? null )
	&& ( $bibliographic_storage['fields'] ?? null ) === $retired_bibliographic_columns
	&& 'absent' === ( $bibliographic_storage['fresh_schema_columns'] ?? null )
	&& 'preserve_existing_columns_and_values' === ( $bibliographic_storage['additive_upgrade'] ?? null )
	&& 'omitted_main_edit_and_public_nested' === ( $bibliographic_storage['ordinary_response_aliases'] ?? null )
	&& 'preserve_current_precision_blank_null_and_zero' === ( $bibliographic_storage['canonical_claims'] ?? null )
	&& false === ( $bibliographic_storage['automatic_backfill'] ?? null )
	&& false === ( $bibliographic_storage['automatic_contraction'] ?? null )
	&& 'verified_dev_and_production' === ( $bibliographic_storage['installed_contraction'] ?? null )
	&& 'current_admin_reviewed_complete_census_sealed_idle_single_table_proof' === ( $bibliographic_storage['private_contraction'] ?? null )
	&& 'exact_preimages_and_explicit_review_dispositions' === ( $bibliographic_storage['populated_aliases'] ?? null )
	&& 'inspection_required_no_automatic_resume' === ( $bibliographic_storage['uncertain_ddl'] ?? null )
	&& 'restore_tested_full_database_backup_and_prior_artifact' === ( $bibliographic_storage['post_contraction_recovery'] ?? null )
	&& array( 'book_language', 'item_author', 'date_start', 'date_end', 'date_created', 'date_modified', 'youtube_id', 'youtube_privacy', 'provider_search_dtos', 'opaque_extra_data_keys' ) === ( $bibliographic_storage['excluded'] ?? null ),
	'Bibliographic storage ownership must retain exact canonical, historical, private contraction and pending installed boundaries.'
);
foreach ( array( $legacy_items_ddl, $canonical_items_ddl ) as $item_schema ) {
	phase0_contract_inventory_assert( 0 === preg_match( '/\bbook_language\s+TEXT\b/', $item_schema ), 'Fresh item schema must omit retired book_language.' );
	phase0_contract_inventory_assert( 0 === preg_match( '/\byoutube_id\s+VARCHAR\b/', $item_schema ), 'Fresh item schema must omit the historical YouTube alias.' );
	foreach ( $retired_bibliographic_columns as $retired_column ) {
		phase0_contract_inventory_assert( 0 === preg_match( '/\b' . preg_quote( $retired_column, '/' ) . '\s+(?:TEXT|VARCHAR|INT)\b/', $item_schema ), "Fresh item schema must omit retired {$retired_column}." );
	}
}
$row_projection = $type_fields['items']['row_projection'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/core/class-free-library-item-row-projection.php',
		'anchor' => 'Free_Library_Item_Row_Projection::project',
	) === ( $row_projection['source'] ?? null )
	&& array(
		'Free_Library_Item_Read_Service::format_item_response',
		'Free_Library_Item_Read_Service::get_related_materials_for_edit_recursive',
		'Free_Library_Item_Read_Service::get_related_materials_recursive',
	) === ( $row_projection['consumers'] ?? null )
	&& 'preserve_present_keys_values_and_order_before_response_enrichment' === ( $row_projection['selection'] ?? null )
	&& 'existing_policy_inputs_and_decisions_precede_public_child_projection' === ( $row_projection['authority'] ?? null )
	&& 'operation_specific_unchanged' === ( $row_projection['response_redaction'] ?? null )
	&& array(
		'version_and_author_row_shapes',
		'explicit_search_list_metadata_edit_root_and_reference_maps',
		'traversal_and_query_budgets',
	) === ( $row_projection['excluded_scope'] ?? null ),
	'Item-row projection inventory must retain its finite input selection, existing authorities and operation-specific scope.'
);
preg_match_all(
	'/^\s+([a-z_][a-z0-9_]*)\s+(?:BIGINT|TINYINT|VARCHAR|CHAR|TEXT|LONGTEXT|DATETIME|DATE|INT|DECIMAL|JSON)\b/mi',
	$legacy_items_ddl . "\n" . $canonical_items_ddl,
	$item_column_matches
);
$schema_item_columns = phase0_contract_inventory_sorted_unique( $item_column_matches[1] );
phase0_contract_inventory_assert(
	phase0_contract_inventory_sorted_unique( $row_projection['canonical_columns'] ?? array() ) === $schema_item_columns,
	'Item-row projection columns must match the composed fresh-schema builders, including migration-owned generic metadata.'
);
require_once phase0_contract_inventory_root() . '/free-library/includes/core/class-free-library-item-row-projection.php';
$schema_item_row = array_fill_keys( $schema_item_columns, true );
phase0_contract_inventory_assert(
	Free_Library_Item_Row_Projection::project( $schema_item_row ) === $schema_item_row,
	'Runtime item-row projection must retain every currently inventoried physical column.'
);

$item_write_source  = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-item-write-service.php' );
$item_write_wrapper = phase0_contract_inventory_method_body_text( $item_write_source, 'save_item_logic', 'Item staged completion wrapper' );
phase0_contract_inventory_assert( false !== strpos( $item_write_wrapper, 'save_item_logic_body($item_data_raw,$type_resolution,$internal_context,$staged,$allow_secret_links)' ), 'The owned staged completion wrapper must call the inventoried ordered writer.' );
$item_write_body = phase0_contract_inventory_method_body_text( $item_write_source, 'save_item_logic_body', 'Item generic metadata writer' );

$root_source_retirement = $inventory['storage_and_source_types']['root_source_retirement'] ?? array();
phase0_contract_inventory_assert(
	array( 'source_type', 'source_value', 'is_encrypted', 'original_filename', 'subtitle_source_type', 'subtitle_source_value', 'subtitle_language' ) === ( $root_source_retirement['fields'] ?? null )
	&& 'omit_root_sql_preserve_existing_values' === ( $root_source_retirement['existing_item'] ?? null )
	&& 'omit_root_persistence' === ( $root_source_retirement['new_item'] ?? null )
	&& array(
		'refused' => array( 'source_type', 'source_value', 'subtitle_language' ),
		'ignored' => array( 'is_encrypted', 'original_filename', 'subtitle_source_type', 'subtitle_source_value' ),
	) === ( $root_source_retirement['incoming_root_input'] ?? null )
	&& false === ( $root_source_retirement['automatic_conversion'] ?? null )
	&& 'absent' === ( $root_source_retirement['fresh_schema_columns'] ?? null )
	&& false === ( $root_source_retirement['automatic_contraction'] ?? null )
	&& 'canonical_versions_and_retained_original_metadata' === ( $root_source_retirement['reference_authority'] ?? null )
	&& 'current_item_fields_without_physical_roots' === ( $root_source_retirement['historical_youtube_item_proof'] ?? null )
	&& 'explicit_asset_conversion_before_column_contraction' === ( $root_source_retirement['installation_gate'] ?? null ),
	'Root source inventory must record SQL omission, canonical reference authority and explicit conversion/contraction gates.'
);

$authenticated_content = $inventory['storage_and_source_types']['authenticated_content'] ?? array();
phase0_contract_inventory_assert(
	'docs/adr/0165-authenticated-content-and-historical-cipher-recovery.md' === ( $authenticated_content['decision'] ?? null )
	&& array(
		'path'   => 'free-library/includes/free-library-encryption.php',
		'anchor' => 'free_library_decrypt',
	) === ( $authenticated_content['source'] ?? null )
	&& array(
		'marker'                => 'FLG1',
		'algorithm'             => 'aes-256-gcm',
		'iv_bytes'              => 12,
		'tag_bytes'             => 16,
		'authenticated_context' => 'free-library-v1',
	) === ( $authenticated_content['envelope'] ?? null )
	&& 'decryption_error_requires_explicit_conversion_no_CBC_fallback' === ( $authenticated_content['unsupported_input'] ?? null )
	&& 'encrypted_flag_requires_quarantine_nonprimary_no_detached_byte_effects' === ( $authenticated_content['historical_import'] ?? null )
	&& 'canonical_metadata_only_no_cipher_conversion_or_provider_availability_attestation' === ( $authenticated_content['trash_restore'] ?? null )
	&& 'reviewed_private_conversion_preserves_original_and_canonical_identity' === ( $authenticated_content['recovery'] ?? null ),
	'Content cipher inventory must retain one authenticated ordinary decoder and explicit historical quarantine/recovery boundaries.'
);

$item_media_input = $inventory['storage_and_source_types']['ordinary_item_media_input'] ?? array();
phase0_contract_inventory_assert(
	'docs/adr/0130-canonical-only-item-media-input.md' === ( $item_media_input['decision'] ?? null )
	&& array( 'file_version_id', 'source_type', 'source_value', 'subtitle_version_id', 'subtitle_language' ) === ( $item_media_input['fields'] ?? null )
	&& 'presence_refused_on_active_item_nodes_before_persistence' === ( $item_media_input['admission'] ?? null )
	&& 'rest_legacy_media_input' === ( $item_media_input['error_code'] ?? null )
	&& 400 === ( $item_media_input['http_status'] ?? null )
	&& 'exact_recursive_item_path' === ( $item_media_input['field_path'] ?? null )
	&& array( 'structure', 'auxiliary', 'related_materials', 'children' ) === ( $item_media_input['recursive_groups'] ?? null )
	&& 'existing_detach_delete_bypass' === ( $item_media_input['terminal_children'] ?? null )
	&& 'canonical_version_fields_preserved_opaque_metadata_not_descended' === ( $item_media_input['opaque_and_per_version_fields'] ?? null )
	&& 'supplied_canonical_upserts_only_omission_preserved' === ( $item_media_input['structure_versions'] ?? null )
	&& false === ( $item_media_input['inferred_deletions'] ?? null )
	&& 'existing_media_lifecycle' === ( $item_media_input['explicit_deletions'] ?? null )
	&& 'read_only_canonical_projection' === ( $item_media_input['primary_source_response'] ?? null )
	&& 'transient_state_omitted_from_submission' === ( $item_media_input['editor_selectors'] ?? null ),
	'Ordinary media inputs must distinguish refused item selectors, canonical upserts, explicit lifecycle deletion and opaque namespaces.'
);

$version_metadata_input = $inventory['storage_and_source_types']['ordinary_version_metadata_input'] ?? array();
phase0_contract_inventory_assert(
	'docs/adr/0131-canonical-version-metadata-input.md' === ( $version_metadata_input['decision'] ?? null )
	&& 'language' === ( $version_metadata_input['retired_language_field'] ?? null )
	&& 'rest_legacy_version_language_input' === ( $version_metadata_input['language_error'] ?? null )
	&& array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ) === ( $version_metadata_input['canonical_roles'] ?? null )
	&& 'rest_invalid_version_role' === ( $version_metadata_input['role_error'] ?? null )
	&& 400 === ( $version_metadata_input['http_status'] ?? null )
	&& 'exact_recursive_version_path' === ( $version_metadata_input['field_path'] ?? null )
	&& 'active_item_nodes_before_persistence' === ( $version_metadata_input['ordinary_admission'] ?? null )
	&& 'complete_list_before_storage_lock_or_effects' === ( $version_metadata_input['service_admission'] ?? null )
	&& 'existing_operation_default' === ( $version_metadata_input['omitted_role'] ?? null )
	&& 'omission_preserves_stored_null_or_string_explicit_null_preserved' === ( $version_metadata_input['same_item_non_subtitle_language'] ?? null )
	&& 'canonical_current_source_role_required_or_source_changed_conflict' === ( $version_metadata_input['cross_item_omitted_role'] ?? null )
	&& 'existing_detach_delete_bypass' === ( $version_metadata_input['terminal_children'] ?? null )
	&& 'preserved_without_descent_or_pruning' === ( $version_metadata_input['opaque_metadata'] ?? null )
	&& 'control_state_converted_to_language_code_retired_key_omitted' === ( $version_metadata_input['editor_language'] ?? null )
	&& 'translation' === ( $version_metadata_input['stored_role_alias'] ?? null )
	&& 'retired' === ( $version_metadata_input['ordinary_read_alias_normalization'] ?? null )
	&& 'exact_stored_values_for_review' === ( $version_metadata_input['edit_history'] ?? null )
	&& 'preserved' === ( $version_metadata_input['translation_download_discriminator_and_id_aliases'] ?? null )
	&& 'explicit_converter_retained' === ( $version_metadata_input['historical_reconciliation'] ?? null )
	&& 'server_owned_readiness_preserved_mime_conversion_separate' === ( $version_metadata_input['readiness_and_mime'] ?? null ),
	'Version metadata input must require canonical language keys and roles before effects while preserving inheritance, references and opaque metadata.'
);

$subtitle_reference = $version_metadata_input['cross_item_subtitle_reference'] ?? array();
phase0_contract_inventory_assert(
	'docs/adr/0161-subtitle-reference-track-admission.md' === ( $subtitle_reference['decision'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-media-service.php',
		'anchor' => 'Free_Library_Media_Service::assert_reference_subtitle_track_available',
	) === ( $subtitle_reference['source'] ?? null )
	&& 'effective_positive_item_language_timeline_current_absence_before_write_and_after_complete_postimage' === ( $subtitle_reference['admission'] ?? null )
	&& 'media_reference_subtitle_track_conflict' === ( $subtitle_reference['occupied_error'] ?? null )
	&& 409 === ( $subtitle_reference['http_status'] ?? null )
	&& false === ( $subtitle_reference['competitor_retirement'] ?? null )
	&& 'original_database_and_principal_owned_cleanup_borrowed_caller_completion' === ( $subtitle_reference['context'] ?? null ),
	'Subtitle reference attachment must preserve occupied tracks and original context without implicit replacement.'
);
$subtitle_retirement = $version_metadata_input['canonical_subtitle_retirement'] ?? array();
phase0_contract_inventory_assert(
	'docs/adr/0162-reference-safe-canonical-subtitle-retirement.md' === ( $subtitle_retirement['decision'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-media-service.php',
		'anchor' => 'Free_Library_Media_Service::enforce_canonical_subtitle',
	) === ( $subtitle_retirement['source'] ?? null )
	&& 'short_owned_or_borrowed_caller_completion_original_driver_and_principal' === ( $subtitle_retirement['transaction'] ?? null )
	&& 1000 === ( $subtitle_retirement['maximum_competitors'] ?? null )
	&& 'locked_current_keeper_and_reference_free_exact_candidate_ids' === ( $subtitle_retirement['admission'] ?? null )
	&& array( 'lms_upload_claim', 'lms_projection', 'lms_source_subtitle_revision', 'lms_resource_copy_claim' ) === ( $subtitle_retirement['retained_metadata_keys'] ?? null )
	&& 'subtitle_retirement_referenced' === ( $subtitle_retirement['referenced_error'] ?? null )
	&& 409 === ( $subtitle_retirement['referenced_status'] ?? null )
	&& 503 === ( $subtitle_retirement['unavailable_reference_status'] ?? null )
	&& 'zero_without_adapter_or_retirement_write' === ( $subtitle_retirement['empty_track'] ?? null )
	&& false === ( $subtitle_retirement['provider_file_schema_effects'] ?? null ),
	'Canonical subtitle retirement must preserve LMS-managed and referenced versions under original transaction ownership.'
);
$storage_lock = $inventory['storage_and_source_types']['item_storage_lock'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-media-storage-migration.php',
		'anchor' => 'Free_Library_Media_Storage_Migration::acquire_item_storage_lock',
	) === ( $storage_lock['source'] ?? null )
	&& 'same_original_connection_only' === ( $storage_lock['reentry'] ?? null )
	&& 'balanced_counts_final_release_on_original_connection_after_context_drift' === ( $storage_lock['release'] ?? null ),
	'Advisory lock counts and detached release belong to the acquiring connection.'
);

$author_slug = $inventory['rest']['author_slug_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::read_slug_collision',
	) === ( $author_slug['source'] ?? null )
	&& 'only_clean_native_null' === ( $author_slug['available'] ?? null )
	&& 'fixed_lookup_503_before_primary_storage_photo_alias_and_action_effects' === ( $author_slug['failure'] ?? null )
	&& 'passive_no_new_scope_positive_identity_uses_checked_owned_abort' === ( $author_slug['transaction'] ?? null )
	&& true === ( $author_slug['physical_session_continuity_deferred'] ?? null ),
	'Author slug reads must prove availability before effects without taking new transaction ownership.'
);

$author_initial = $inventory['rest']['author_initial_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::read_primary_author',
	) === ( $author_initial['source'] ?? null )
	&& 'dense_zero_to_two_validated_stdclass_rows_limit_two' === ( $author_initial['native_rows'] ?? null )
	&& 'two_distinct_valid_ids_retain_new_profile_behavior' === ( $author_initial['name_ambiguity'] ?? null )
	&& 'fixed_lookup_503_before_primary_storage_photo_alias_and_action_effects' === ( $author_initial['failure'] ?? null )
	&& 'passive_no_new_scope_or_caller_completion' === ( $author_initial['transaction'] ?? null ),
	'Initial author reads require complete bounded rows before effects while preserving valid name ambiguity.'
);

$author_locks = $inventory['rest']['author_identity_locks'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::read_primary_author_rows',
	) === ( $author_locks['row_source'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::read_locked_identity_id',
	) === ( $author_locks['scalar_source'] ?? null )
	&& 'captured_original_through_primary_preparation_and_completion' === ( $author_locks['driver'] ?? null )
	&& 'global_object_identity_before_and_after_existing_begin_or_join' === ( $author_locks['entry_fences'] ?? null )
	&& 'checked_owned_controls_or_caller_owned_scope_never_ended' === ( $author_locks['transaction'] ?? null )
	&& true === ( $author_locks['physical_session_continuity_deferred'] ?? null ),
	'Author identity locks retain checked native reads and owned completion without claiming physical-session continuity.'
);

$shared_transaction_observer = $inventory['rest']['transaction_state_observation'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'               => array(
			'path'   => 'free-library/includes/core/class-free-library-transaction-state.php',
			'anchor' => 'Free_Library_Transaction_State::is_active',
		),
		'results'              => array(
			'active'      => true,
			'idle'        => false,
			'unavailable' => null,
		),
		'completion_authority' => false,
		'error_admission'      => 'exact_empty_error_cell_and_native_1305',
		'failure'              => 'unavailable_on_probe_or_restoration_uncertainty',
		'source_consumers'     => array(
			'free-library/includes/core/class-free-library-source-registry.php',
			'free-library/includes/core/class-free-library-source-scan-store.php',
			'free-library/includes/core/class-free-library-source-link-store.php',
			'free-library/includes/core/trait-free-library-source-store.php',
			'free-library/includes/core/class-free-library-source-folder-store.php',
			'free-library/includes/core/class-free-library-source-scan-analysis-store.php',
			'free-library/includes/core/class-free-library-source-scan-spool-store.php',
			'free-library/includes/core/class-free-library-source-import-review-journal.php',
			'free-library/includes/core/class-free-library-source-import-application-journal.php',
			'free-library/includes/core/class-free-library-source-retention-journal.php',
			'free-library/includes/core/class-free-library-locked-journal-database.php',
			'free-library/includes/core/class-free-library-direct-source-delivery-proof-store.php',
		),
	) === $shared_transaction_observer,
	'Shared transaction observation must retain its finite evidence contract without transaction completion authority.'
);
foreach ( $shared_transaction_observer['source_consumers'] as $source_transaction_probe_path ) {
	$source_transaction_probe_source = phase0_contract_inventory_source( $source_transaction_probe_path );
	phase0_contract_inventory_assert(
		false !== strpos( $source_transaction_probe_source, 'Free_Library_Transaction_State::is_active' )
		&& 0 === preg_match( '/\bfunction\s+(?:session_is_idle|caller_transaction_active)\s*\(/', $source_transaction_probe_source ),
		'Source transaction admission must use the shared observer with local copied probes retired.'
	);
}

$author_controls = $inventory['rest']['author_primary_transaction_controls'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::begin_or_join_transaction',
	) === ( $author_controls['source'] ?? null )
	&& 'Free_Library_Author_Service::commit_transaction' === ( $author_controls['completion'] ?? null )
	&& 'Free_Library_Author_Service::rollback_identity_transaction' === ( $author_controls['cleanup'] ?? null )
	&& 'join_active_caller_without_whole_transaction_controls_or_own_one_proven_idle_scope' === ( $author_controls['ownership'] ?? null )
	&& 'all_existing_author_primary_updates_and_positive_user_creation_before_owned_tail' === ( $author_controls['scope'] ?? null )
	&& 'fresh_exact_author_table_innodb_admission_without_conversion' === ( $author_controls['storage'] ?? null )
	&& 'fresh_native_integer_zero_or_one_with_exact_observed_poststate' === ( $author_controls['acknowledgment'] ?? null )
	&& 'one_original_handle_rollback_attempt_and_fixed_503_when_owned_cleanup_unconfirmed' === ( $author_controls['failure'] ?? null )
	&& array( 'no_physical_session_or_engine_conversion_proof', 'ambiguous_commit_may_have_persisted', 'no_whole_form_or_cross_client_atomicity' ) === ( $author_controls['limits'] ?? null ),
	'Primary author controls must check acknowledgments and observed state, preserve borrowed work and refuse unconfirmed owned cleanup without a broader atomicity claim.'
);

$author_profile_row = $inventory['rest']['author_profile_row_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::read_author_profile_row',
	) === ( $author_profile_row['source'] ?? null )
	&& array( 'get_author', 'prepare_item_for_edit_response', 'update_author' ) === ( $author_profile_row['callers'] ?? null )
	&& 'fixed_profile_db_error_500_preserving_native_diagnostic' === ( $author_profile_row['failure'] ?? null )
	&& 'native_object_and_canonical_identity_before_save_or_cache_effects' === ( $author_profile_row['update_preflight'] ?? null )
	&& 'no_control_or_scope_change' === ( $author_profile_row['transaction'] ?? null )
	&& array(
		'source'       => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
			'anchor' => 'Free_Library_REST_Authors_Controller::author_profile_read_fields',
		),
		'consumers'    => array( 'get_author', 'prepare_item_for_response', 'prepare_item_for_edit_response' ),
		'admission'    => 'canonical_identity_required_string_author_type_nullable_string_form_fields_canonical_optional_user_id_and_existing_scalar_flag_truthiness',
		'failure'      => 'existing_profile_db_error_before_consumed_field_formatting_preserving_native_diagnostic',
		'view'         => 'raw_record_key_presence_types_and_order_preserved_checked_fields_for_formatting_only',
		'edit'         => 'array_only_repeated_identity_match_with_existing_null_defaults_and_name_bio_unslash',
		'autocomplete' => 'nullable_canonical_bio_becomes_empty_before_existing_strip_tags_without_other_row_admission_changes',
		'limits'       => array( 'unconsumed_physical_fields_and_provider_return_values_retain_owners', 'no_new_policy_query_transaction_or_stale_client_contract' ),
	) === ( $author_profile_row['format_fields'] ?? null ),
	'Profile hydration and update preflight share a checked row read without granting save effects on lookup failure.'
);

$author_presentation_context = $author_profile_row['presentation_context'] ?? array();
phase0_contract_inventory_assert(
	array(
		'capture'        => 'Free_Library_REST_Authors_Controller::capture_author_read_context',
		'reproof'        => 'Free_Library_REST_Authors_Controller::author_read_context_is_current',
		'binding'        => 'original_driver_principal_and_editor_scope_before_discovery_or_page_reads_carried_through_formatters_and_contributions',
		'drift'          => 'existing_list_or_profile_db_error_500_without_partial_response_or_later_contribution_reads',
		'providers'      => 'existing_order_fallbacks_and_exception_propagation_without_permission_cache',
		'native_fixture' => 'tests/integration/required-rest-read-rehearsal.php',
		'limits'         => array( 'observable_callback_boundaries_not_physical_session_or_cross_query_snapshot_proof', 'write_entry_authority_and_whole_profile_concurrency_retain_separate_owners' ),
	) === $author_presentation_context,
	'Author presentation and contribution reads retain their original authority and driver without caching grants or claiming physical-session continuity.'
);

$author_contribution_read = $inventory['rest']['author_contribution_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'         => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
			'anchor' => 'Free_Library_REST_Authors_Controller::get_published_toc_contributions',
		),
		'callers'        => array( 'prepare_item_for_response', 'prepare_item_for_edit_response' ),
		'entries'        => 'current_verified_service_dense_list_at_most_50_positive_integer_item_ids_preserved_in_order',
		'item_read'      => 'fresh_prepared_native_stdclass_exact_id_and_consumed_authority_columns_clean_null_only_absence',
		'policy'         => 'same_current_principal_empty_token_canonical_metadata_bool_decision_per_entry',
		'cache'          => 'request_local_native_item_rows_and_null_only_never_grants',
		'failure'        => 'existing_profile_db_error_500_propagated_before_view_or_edit_field_assignment_no_partial_success',
		'optional_host'  => 'absent_toc_service_or_metadata_policy_preserves_empty_projection_without_fallback_authority',
		'native_fixture' => 'tests/integration/required-rest-read-rehearsal.php',
		'limits'         => array( 'upstream_service_may_erase_failed_read_diagnostics', 'no_physical_session_or_cross_query_snapshot_proof', 'package_and_installed_acceptance_separate' ),
	) === $author_contribution_read,
	'Author contributions require current item metadata authority and propagate incomplete reads without replacing verified TOC provenance or optional-host behavior.'
);

$toc_author_relation_read = $inventory['rest']['toc_author_relation_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'              => array(
			'path'   => 'free-library/includes/services/class-free-library-version-toc-service.php',
			'anchor' => 'Free_Library_Version_TOC_Service::get_published_entries_for_author',
		),
		'schema_source'       => array(
			'path'   => 'free-library/includes/class-free-library-database.php',
			'anchor' => 'Free_Library_Database::version_toc_authors_schema_status',
		),
		'required_read_owner' => 'Free_Library_Version_TOC_Service::read_author_contribution_rows',
		'schema'              => 'captured_owner_prepared_fresh_native_acknowledgments_and_count_matched_table_and_column_metadata_without_ddl',
		'absence'             => 'clean_unready_optional_author_storage_preserves_empty_projection',
		'rows'                => 'complete_dense_bounded_native_selected_cells_and_canonical_positive_ids_before_per_version_reads',
		'bounds'              => 'existing_author_coercion_and_one_to_100_limit_with_order_and_provenance_preserved',
		'failure'             => 'toc_author_storage_unavailable_503_no_partial_list_then_existing_outer_profile_500',
		'native_fixture'      => 'tests/integration/required-rest-read-rehearsal.php',
		'limits'              => array( 'raw_editor_trees_and_full_row_dtos_remain', 'no_policy_or_cross_query_snapshot_authority', 'package_and_installed_acceptance_separate' ),
	) === $toc_author_relation_read,
	'Required TOC-author relation facts refuse uncertainty before per-version work while retaining optional absence, original-driver ownership and current publication semantics.'
);

$version_toc_required_reads = $inventory['rest']['version_toc_required_reads'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'              => array(
			'path'   => 'free-library/includes/services/class-free-library-version-toc-service.php',
			'anchor' => 'Free_Library_Version_TOC_Service::read_native_toc_row',
		),
		'schema_source'       => array(
			'path'   => 'free-library/includes/class-free-library-database.php',
			'anchor' => 'Free_Library_Database::read_version_toc_schema_rows',
		),
		'callers'             => array( 'get_version', 'get_row', 'get_item' ),
		'admission'           => 'captured_original_driver_prepared_fixed_query_native_zero_or_one_acknowledgment_dense_count_matched_stdclass_and_exact_queried_identity',
		'schema'              => 'native_table_columns_primary_metadata_acknowledgments_and_fresh_diagnostics_no_read_time_ddl',
		'absence'             => 'clean_null_toc_and_item_version_not_found_404_and_optional_navigation_null_or_empty',
		'required_failure'    => 'existing_lookup_503_author_storage_503_then_profile_500_no_partial_list',
		'reader'              => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-reader-controller.php',
			'anchor' => 'Free_Library_REST_Reader_Controller::get_reader_version',
		),
		'optional_navigation' => 'explicit_service_error_to_null_reader_or_empty_public_state_with_existing_authority',
		'copy'                => 'first_source_version_and_toc_read_failure_stops_before_second_read_preserving_original_caller_probe_and_transaction',
		'native_fixtures'     => array( 'tests/integration/required-rest-read-rehearsal.php', 'tests/integration/version-toc-transaction-rehearsal.php' ),
		'limits'              => array( 'raw_editor_trees_and_full_row_dtos_remain', 'no_physical_session_or_cross_query_snapshot_proof', 'package_provider_and_installed_acceptance_separate' ),
	) === $version_toc_required_reads,
	'Version, TOC and attached-item reads share native identity admission while required failures and optional navigation retain their separate owners.'
);
$version_toc_projections = $inventory['rest']['version_toc_projections'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'                => array(
			'path'   => 'free-library/includes/services/class-free-library-version-toc-service.php',
			'anchor' => 'Free_Library_Version_TOC_Service::canonicalize_entries',
		),
		'canonical_owners'      => array( 'canonicalize_entry_list', 'canonicalize_entry_contributors', 'canonicalize_entry_target' ),
		'canonical_contract'    => 'direct_entry_contributor_role_and_target_types_preserve_json_bytes_ids_key_order_and_shared_traversal_limits',
		'metadata_owner'        => 'Free_Library_Version_TOC_Service::load_authors_by_ids',
		'metadata_admission'    => 'original_current_clean_driver_prepared_query_native_acknowledgment_dense_count_matched_stdclass_requested_unique_ordered_ids_and_string_name_slug',
		'metadata_bound'        => 'existing_positive_input_coercion_dedup_slice_400_then_numeric_sort_and_optional_for_update',
		'failure'               => 'required_storage_unavailable_503_optional_enrichment_preserves_input_and_printed_credits',
		'editor_owner'          => array(
			'path'   => 'src/components/toc/VersionTocEditor.tsx',
			'anchor' => 'VersionTocEditor',
		),
		'draft_projection'      => 'editable_fields_only_at_all_levels_no_computed_author_fields_or_reader_paths_server_validation_preserved',
		'publication_hint'      => 'source_kind_hash_and_canonical_bytes_required_without_changing_recovery_data_or_publication_authority',
		'edit_projection_owner' => array(
			'path'   => 'src/components/toc/editorToc.ts',
			'anchor' => 'readEditorTocState',
		),
		'completion_owner'      => array(
			'path'   => 'src/components/toc/useTocEditorState.ts',
			'anchor' => 'useTocEditorState',
		),
		'editor_lifetime'       => 'captured_initial_editor_session_endpoint_selected_reference_and_model_abort_replaced_work_one_reserved_command_no_sdk_refresh_or_replay',
		'edit_recovery'         => 'safe_unpublishable_fields_retained_unsupported_shapes_not_writable_native_validation400_editable_other_unconfirmed_commands_require_explicit_reload_review',
		'fixtures'              => array(
			'tests/version-toc-service.test.php',
			'tests/integration/required-rest-read-rehearsal.php',
			'tests/integration/version-toc-transaction-rehearsal.php',
			'src/components/toc/__tests__/TocAuthorSelection.test.tsx',
			'src/components/toc/__tests__/types.test.ts',
			'tests/multipart-books-browser.mjs',
			'src/components/toc/__tests__/editorToc.test.ts',
			'src/components/toc/__tests__/VersionTocEditor.test.tsx',
		),
		'limits'                => array(
			'recursive_children_runtime_validated_not_recursive_static_aliases',
			'raw_editor_recovery_and_enriched_views_are_not_canonical_write_dtos',
			'no_new_policy_cache_schema_or_cross_query_snapshot',
			'package_provider_and_installed_acceptance_separate',
		),
	) === $version_toc_projections,
	'TOC canonical validation, checked author metadata, editable-only draft payloads and completion ownership retain their distinct runtime and static limits.'
);
$public_toc_read = $inventory['rest']['public_toc_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'     => array(
			'path'   => 'src/components/toc/usePublicTocRead.ts',
			'anchor' => 'usePublicTocRead',
		),
		'projection' => array(
			'path'   => 'src/components/toc/publicToc.ts',
			'anchor' => 'readPublicToc',
		),
		'consumer'   => 'ItemTableOfContents',
		'admission'  => 'copied_current_version_references_exact_echoed_id_nonnegative_revision_native_empty_or_complete_published_tree',
		'bounds'     => array(
			'concurrent_requests'    => 4,
			'entries'                => 512,
			'levels'                 => 8,
			'contributors_per_entry' => 20,
			'copies'                 => 'all_eligible_copies_preserved_in_preferred_order',
		),
		'lifetime'   => 'captured_endpoint_session_share_token_abort_replaced_or_unmounted_work_stop_queued_reads_no_sdk_refresh_old_results_hidden_before_effects',
		'recovery'   => 'partial_available_copies_retained_confirmed_empty_distinct_from_failure_explicit_retry_nonce_refusal_requires_page_reload',
		'selection'  => 'manual_copy_choice_survives_retry_new_input_owner_restores_preferred_order',
		'fixtures'   => array( 'src/components/toc/__tests__/publicToc.test.ts', 'src/components/toc/__tests__/ItemTableOfContents.test.tsx' ),
		'limits'     => array( 'public_render_projection_not_mutable_editor_dto', 'native_empty_may_represent_stale_corrupt_or_unavailable_publication', 'aggregate_assets_rendered_browser_and_installed_acceptance_separate' ),
	) === $public_toc_read,
	'Public TOC reads retain one checked owner, complete bounded trees, finite concurrency and distinct empty, failure and session recovery.'
);
$author_alias_read = $inventory['rest']['author_alias_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::read_author_aliases',
	) === ( $author_alias_read['source'] ?? null )
	&& array( 'prepare_item_for_response', 'prepare_item_for_edit_response' ) === ( $author_alias_read['callers'] ?? null )
	&& 'captured_driver_literal_identifier_positive_id_fresh_diagnostics_dense_object_rows_with_string_name_and_type' === ( $author_alias_read['admission'] ?? null )
	&& 'fixed_profile_db_error_500_never_empty_or_partial_success' === ( $author_alias_read['failure'] ?? null )
	&& 'no_alias_read' === ( $author_alias_read['directory'] ?? null )
	&& 'checked_exact_alias_removal_then_original_owned_handle_rollback_and_fixed_delete_500_on_driver_drift' === ( $author_alias_read['deletion'] ?? null )
	&& array( 'existing_full_list_per_author_query_cost', 'network_resolution_may_already_be_complete', 'historical_orphan_audit_separate', 'no_physical_session_proof' ) === ( $author_alias_read['limits'] ?? null ),
	'Full and edit author projections share checked alias reads; directory skips them and deletion cleans up only its original scope.'
);

$author_selector_admission = $inventory['rest']['author_selector_admission'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'                => array(
			'path'   => 'free-library/includes/services/class-free-library-author-service.php',
			'anchor' => 'Free_Library_Author_Service::prepare_and_persist_primary_author',
		),
		'item_source'           => array(
			'path'   => 'free-library/includes/services/class-free-library-item-write-service.php',
			'anchor' => 'Free_Library_Item_Write_Service::preflight_author_selectors',
		),
		'no_selector'           => 'missing_null_native_zero_or_string_zero',
		'positive_identity'     => 'native_positive_or_canonical_ascii_decimal_in_php_int_range',
		'invalid_identity'      => 'addressed_rest_invalid_author_400_before_author_queries_or_effects',
		'item_entrypoints'      => array( 'controller_validator', 'direct_save_body', 'private_relationship_family' ),
		'family_semantics'      => 'rest_explicit_null_rejected_direct_missing_null_absent_empty_list_supplied_private_structural_errors_preserved',
		'canonical_references'  => 'relationship_only_without_profile_mutation',
		'relation_metadata'     => 'optional_null_or_scalar_role_and_display_name_before_owning_item_effects',
		'photo_selector'        => 'exact_optional_transient_attachment_input_by_name_only_in_item_rows',
		'network_user_selector' => 'exact_optional_user_id_preserves_key_presence_and_identity_resolution',
		'user_email'            => 'missing_null_or_string_preserves_existing_fallback_without_syntax_validation',
		'limits'                => array( 'alias_commands_and_other_read_selectors_retain_their_owners', 'sql_return_admission_unchanged', 'no_whole_form_atomicity' ),
	) === $author_selector_admission,
	'Author selectors have one exact input grammar at persistence and item entry points while preserving family semantics and reference-only authority.'
);

$author_profile_fields = $inventory['rest']['author_profile_field_admission'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'               => array(
			'path'   => 'free-library/includes/core/class-free-library-author-profile-input.php',
			'anchor' => 'Free_Library_Author_Profile_Input::validate',
		),
		'consumers'            => array( 'Free_Library_Author_Service::prepare_and_persist_primary_author', 'Free_Library_Item_Write_Service::preflight_author_selectors' ),
		'text_fields'          => array( 'entity_type', 'name', 'slug', 'type', 'date_of_birth', 'date_of_death', 'bio' ),
		'text_values'          => 'omitted_null_or_scalar_before_existing_sanitization',
		'setting_fields'       => array( 'is_structured', 'override_bio', 'override_photo' ),
		'setting_values'       => 'omitted_null_or_bool_string_int_preserving_current_truthiness',
		'photo_path'           => 'omitted_null_or_string_null_and_empty_retain_existing_clear_semantics',
		'failure'              => 'addressed_rest_invalid_author_400_or_existing_photo_path_invalid_400_without_input_values',
		'item_entrypoints'     => array( 'controller_validator', 'direct_save_body', 'private_relationship_family' ),
		'item_error'           => 'existing_author_payload_error_indexed_field_path_and_shared_code_message',
		'canonical_references' => 'positive_id_relationship_only_profile_fields_bypass_shared_validation',
		'side_effects'         => 'declarations_and_field_checks_without_sanitization_queries_or_provider_calls',
		'fixtures'             => array( 'tests/author-service-sql-boundary-regression.php', 'tests/item-write-relationship-failure-regression.php', 'tests/integration/canonical-author-photo-rehearsal.php' ),
		'limits'               => array( 'existing_selector_component_alias_and_business_rules_retain_owners', 'no_new_boolean_normalization_or_whole_form_atomicity', 'package_provider_and_installed_acceptance_separate' ),
	) === $author_profile_fields,
	'Shared profile field admission precedes owning author and by-name item effects while canonical references and caller-owned semantics retain their boundaries.'
);
phase0_contract_inventory_assert(
	array(
		'source'    => array(
			'path'   => 'free-library/includes/core/class-free-library-author-response-projection.php',
			'anchor' => 'Free_Library_Author_Response_Projection::avatar_value',
		),
		'callers'   => array(
			'Free_Library_REST_Authors_Controller::prepare_item_for_response',
			'Free_Library_REST_Authors_Controller::prepare_item_for_edit_response',
			'Free_Library_Item_Read_Service::format_author',
			'Free_Library_Item_Read_Service::get_item_for_edit',
		),
		'admission' => 'false_null_empty_or_unchanged_UTF8_absolute_HTTP_S_url_shape_without_userinfo_ASCII_space_controls_or_backslash_other_values_empty',
		'provider'  => 'existing_passive_full_thumbnail_calls_gates_order_arguments_and_exceptions_unchanged',
		'authority' => 'canonical_identity_stored_photo_override_and_existing_nonempty_thumbnail_promotion_unchanged_no_fallback_or_write',
		'fixtures'  => array(
			'tests/author-avatar-value-contract.test.php',
			'tests/item-creator-presentation-adapter-contract.test.php',
			'tests/author-rest-boundary-regression.php',
			'tests/item-read-editable-canonical-media-regression.php',
		),
		'limits'    => array(
			'finite_returned_cell_admission_not_generic_URL_validation_DNS_or_provider_readiness',
			'provider_exception_context_and_completion_qualification_separate',
			'xprofile_values_and_full_profile_concurrency_unchanged',
		),
	) === ( $inventory['rest']['author_avatar_value'] ?? null ),
	'Optional avatar values have one response owner while passive providers, canonical photos and exception behavior retain their existing boundaries.'
);
phase0_contract_inventory_assert(
	array(
		'source'       => array(
			'path'   => 'free-library/includes/core/class-free-library-author-response-projection.php',
			'anchor' => 'Free_Library_Author_Response_Projection::biography_value_is_supported',
		),
		'callers'      => array(
			'Free_Library_REST_Authors_Controller::prepare_item_for_response',
			'Free_Library_Item_Read_Service::format_author',
			'Free_Library_Item_Read_Service::format_item_response',
		),
		'admission'    => 'scalar_or_null_before_actual_formatting_after_existing_empty_value_and_WordPress_fallback_selection',
		'failure'      => 'existing_author_db_error_500_or_item_catalogue_unavailable_503_before_later_enrichment_no_partial_contributors_or_provider_error_projection',
		'preservation' => 'raw_adapter_provider_gates_order_arguments_exceptions_stored_bio_override_and_each_callers_distinct_empty_fallback_behavior',
		'fixtures'     => array(
			'tests/author-biography-value-contract.test.php',
			'tests/item-read-biography-value-regression.php',
			'tests/item-creator-presentation-adapter-contract.test.php',
			'tests/author-rest-boundary-regression.php',
		),
		'limits'       => array(
			'scalar_formatting_coercion_remains_the_native_WordPress_contract',
			'no_exception_to_fallback_or_callback_principal_driver_completion_proof',
			'no_provider_readiness_or_deployment_claim',
		),
	) === ( $inventory['rest']['author_biography_value'] ?? null ),
	'Biography formatting admits supported cells after caller-owned fallbacks and propagates fixed unavailability before later enrichment.'
);
$author_read_input = $inventory['rest']['author_read_request_admission'] ?? array();
phase0_contract_inventory_assert(
	array(
		'sources'      => array(
			array(
				'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
				'anchor' => 'Free_Library_REST_Authors_Controller::author_list_request_input',
			),
			array(
				'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
				'anchor' => 'Free_Library_REST_Authors_Controller::author_profile_request_input',
			),
			array(
				'path'   => 'free-library/includes/rest-api/class-free-library-rest-searches-controller.php',
				'anchor' => 'Free_Library_REST_Searches_Controller::search_authors',
			),
		),
		'collection'   => 'view_or_directory_context_string_int_or_finite_float_search_and_nullable_wordpress_boolean_filter_before_reads',
		'profile'      => 'nonblank_merged_string_slug_bytes_preserved_exact_edit_other_string_contexts_view',
		'pagination'   => 'existing_canonical_native_integer_grammar_zero_defaults_500_limit_and_pre_multiplication_overflow_refusal',
		'autocomplete' => 'string_int_or_finite_float_term_then_existing_unslash_sanitize_100_character_limit_empty_read_free_zero_searches_name_and_alias',
		'failure'      => 'fixed_rest_invalid_param_400_with_closed_field_before_manager_policy_provider_or_sql',
		'preserved'    => array( 'directory_bypass', 'required_read_errors_and_clean_absence', 'existing_policy_sql_order_and_limits', 'direct_router_and_save_completion_callers' ),
		'fixtures'     => array( 'tests/author-rest-boundary-regression.php', 'tests/searches-rest-boundary-regression.php', 'tests/integration/required-rest-read-rehearsal.php' ),
		'limits'       => array( 'no_new_route_schema_query_cache_or_authority', 'native_rest_dispatch_retains_route_sanitization', 'response_row_dtos_and_installed_acceptance_separate' ),
	) === $author_read_input,
	'Author query inputs are admitted before read effects while zero searches, existing contexts, native route sanitization and independent row admission retain their boundaries.'
);
$author_structured_names = $inventory['rest']['author_structured_names'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'           => array(
			'path'   => 'free-library/includes/services/class-free-library-author-service.php',
			'anchor' => 'Free_Library_Author_Service::prepare_and_persist_primary_author',
		),
		'decision'         => 'docs/adr/0159-locked-author-primary-updates.md',
		'component_fields' => array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ),
		'input'            => 'nullable_scalar_components_sanitized_once_null_omits_empty_clears_zero_is_text',
		'defaults'         => 'current_locked_consumed_nullable_string_components',
		'name_only'        => 'conflicting_structured_name_only_edit_400_requires_components_or_plain_mode',
		'metadata_only'    => 'no_implicit_stored_name_repair',
		'item_preflight'   => 'by_name_shape_before_owning_effects_canonical_references_ignore_profile_fields',
		'rest_credit_sync' => 'name_difference_or_any_component_or_classification_key',
		'native_fixture'   => 'tests/integration/canonical-author-photo-rehearsal.php',
		'limits'           => array( 'no_stale_client_replacement_detection', 'borrowed_tail_and_partial_followups_retain_existing_owners', 'physical_session_continuity_deferred' ),
	) === $author_structured_names,
	'Structured author names consume current components in the checked primary scope while references and follow-ups retain their owners.'
);

$author_mutation_route_identity = $inventory['rest']['author_mutation_route_identity'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'            => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
			'anchor' => 'Free_Library_REST_Authors_Controller::author_route_slug',
		),
		'callers'           => array( 'update_author', 'delete_author', 'add_author_alias' ),
		'selector'          => 'nonblank_opaque_url_slug_without_merged_body_or_query_fallback',
		'update_forwarding' => 'admitted_row_id_and_stored_slug',
		'invalid_route'     => 'update_delete_identity_required_400_before_manager_sql_or_transaction_alias_keeps_own_error',
		'limits'            => array( 'ordinary_read_and_create_selectors_unchanged', 'no_transaction_or_completion_redesign' ),
	) === $author_mutation_route_identity,
	'Author mutations use the exact route identity before effects and preserve unrelated read/create and transaction contracts.'
);

$author_merge_transaction = $inventory['rest']['author_merge_transaction'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::merge_authors',
	) === ( $author_merge_transaction['source'] ?? null )
	&& 'canonical_positive_bounded_primary_and_dense_source_ids_one_to_100_distinct_before_sql' === ( $author_merge_transaction['request_admission'] ?? null )
	&& 'optional_bool_string_int_preserves_wordpress_conversion_other_nonnull_types_rejected_before_sql' === ( $author_merge_transaction['pseudonym_flag'] ?? null )
	&& 'explicit_original_driver_for_begin_commit_abort_and_credit_sync_without_global_fallback' === ( $author_merge_transaction['control_owner'] ?? null )
	&& 'active_or_unknown_refused_without_start_or_completion' === ( $author_merge_transaction['borrowed_scope'] ?? null )
	&& 'current_active_original_after_toc_preview_and_reference_callbacks_before_later_effects' === ( $author_merge_transaction['callback_scope'] ?? null )
	&& 'complete_normalized_source_set_and_existing_preview_reference_action_order' === ( $author_merge_transaction['references'] ?? null )
	&& 'fresh_checked_locked_authors_and_pseudonym_rows_never_failure_as_absence' === ( $author_merge_transaction['required_reads'] ?? null )
	&& 'fresh_native_nonnegative_integer_with_exact_one_source_delete_and_pseudonym_insert' === ( $author_merge_transaction['writes'] ?? null )
	&& 'checked_active_before_commit_exact_zero_or_one_then_fresh_idle_current_driver' === ( $author_merge_transaction['completion'] ?? null )
	&& 'existing_finite_errors_one_original_rollback_no_foreign_controls_or_later_cache_action_retry' === ( $author_merge_transaction['uncertainty'] ?? null )
	&& array( 'ambiguous_commit_may_have_persisted', 'no_physical_session_or_cross_client_atomicity_proof', 'synthetic_callback_proof_is_not_installed_network_readiness', 'no_automatic_post_commit_retry_or_compensation' ) === ( $author_merge_transaction['limits'] ?? null ),
	'Author merge retains one explicit control owner and the complete integration set while refusing uncertain reads, completion and foreign cleanup.'
);

$author_delete_admission = $inventory['rest']['author_delete_admission'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'          => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
			'anchor' => 'Free_Library_REST_Authors_Controller::delete_author',
		),
		'locked_target'   => 'checked_preparation_native_stdclass_canonical_identity_before_guard_null_only_absence',
		'required_counts' => 'checked_preparation_fresh_canonical_nonnegative_total_initial_zero_and_post_alias_exact_zero',
		'cleanup'         => 'native_nonnegative_integer_zero_or_positive_without_coercion',
		'failure'         => 'existing_finite_delete_errors_with_original_transaction_owner_no_later_success_completion',
		'native_fixture'  => 'tests/integration/author-identity-ownership-rehearsal.php',
		'limits'          => array( 'ambiguous_commit_retains_existing_outcome', 'no_physical_session_or_cross_client_atomicity_proof', 'native_result_faults_are_not_installed_provider_acceptance' ),
	) === $author_delete_admission,
	'Author deletion admits the locked identity and required reference facts before destructive work while retaining its transaction owner.'
);

$author_credit_sync = $inventory['rest']['author_credit_sync'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::sync_item_author_strings',
	) === ( $author_credit_sync['source'] ?? null )
	&& 'Free_Library_REST_Authors_Controller::author_sync_db' === ( $author_credit_sync['native_owner'] ?? null )
	&& array( 'merge_authors', 'update_author' ) === ( $author_credit_sync['callers'] ?? null )
	&& 'explicit_original_caller_driver_first_argument_no_global_snapshot' === ( $author_credit_sync['driver'] ?? null )
	&& 'captured_driver_fresh_native_ack_count_dense_stdclass_rows_and_all_positive_ids_before_updates' === ( $author_credit_sync['reads'] ?? null )
	&& 'ordered_display_name_or_canonical_fallback_preserves_null_empty_zero_and_duplicates' === ( $author_credit_sync['projection'] ?? null )
	&& 'native_integer_zero_or_one_then_exact_echoed_item_id_and_stored_string' === ( $author_credit_sync['persistence'] ?? null )
	&& 'no_transaction_controls_or_caller_completion' === ( $author_credit_sync['ownership'] ?? null )
	&& 'existing_author_sync_failed_500_retains_prior_progress_and_stops_later_items' === ( $author_credit_sync['failure'] ?? null )
	&& array( 'existing_unbounded_list_and_per_item_queries', 'no_whole_form_or_cross_client_atomicity', 'cache_and_response_completion_separate' ) === ( $author_credit_sync['limits'] ?? null ),
	'Author-credit synchronization requires complete fresh reads and exact stored item strings without claiming ownership, compensation or bounded query cost.'
);

$author_save_completion = $inventory['rest']['author_save_completion'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::complete_author_save',
	) === ( $author_save_completion['source'] ?? null )
	&& array( 'create_author', 'update_author', 'complete_author_alias_save' ) === ( $author_save_completion['callers'] ?? null )
	&& 'successful_service_result_with_canonical_positive_identity_exact_slug_and_original_driver' === ( $author_save_completion['entry'] ?? null )
	&& 'Free_Library_Public_Cache_Completion::complete' === ( $author_save_completion['cache_owner'] ?? null )
	&& 'Free_Library_REST_Authors_Controller::complete_author_cache' === ( $author_save_completion['cache_guard'] ?? null )
	&& 'one_status_200_profile_with_exact_saved_identity_and_slug_then_create_201_update_200_or_alias_envelope_200' === ( $author_save_completion['response'] ?? null )
	&& 'existing_rest_author_save_unconfirmed_500_without_retry_or_compensation' === ( $author_save_completion['failure'] ?? null )
	&& 'existing_permission_preflight_service_and_credit_sync_failures_remain_separate' === ( $author_save_completion['early_errors'] ?? null )
	&& 'fixed_cache_proof_refuses_active_or_unknown_caller_without_completion' === ( $author_save_completion['transaction'] ?? null )
	&& array( 'earlier_saved_effects_may_persist', 'no_whole_form_or_cross_client_atomicity', 'package_and_installed_acceptance_separate' ) === ( $author_save_completion['limits'] ?? null ),
	'Author save completion reuses fixed cache proof and exact profile identity without repeating or reversing saved effects.'
);

$author_mutation_completion = $inventory['rest']['author_mutation_completion'];
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::complete_author_cache',
	) === $author_mutation_completion['source']
	&& array( 'complete_author_save', 'merge_authors', 'delete_author' ) === $author_mutation_completion['callers']
	&& 'exact_true_fixed_completion_with_original_current_driver_before_and_after' === $author_mutation_completion['cache']
	&& 'author_merge_completion_incomplete_500_with_authors_merged_true_primary_author_id_and_ordered_merged_author_ids' === $author_mutation_completion['committed_merge']
	&& 'rest_author_delete_completion_incomplete_500_with_author_deleted_true_admitted_author_id_and_author_slug' === $author_mutation_completion['committed_delete']
	&& 'existing_transaction_error_without_committed_identity_marker' === $author_mutation_completion['uncertain_commit']
	&& 'stop_later_effects_no_retry_rollback_or_compensation_after_confirmed_commit' === $author_mutation_completion['failure'],
	'Author mutations preserve only their confirmed committed identity after fixed completion failure.'
);
phase0_contract_inventory_assert(
	array(
		'path'   => 'src/utils/authorMergeCompletion.ts',
		'anchor' => 'isConfirmedAuthorMerge',
	) === $author_mutation_completion['merge_client']['source']
	&& array(
		'path'   => 'src/utils/authorMergeCompletion.ts',
		'anchor' => 'isAuthorMergeResult',
	) === $author_mutation_completion['merge_client']['ordinary_source']
	&& array(
		'path'   => 'src/components/modals/MergeAuthorsModal.tsx',
		'anchor' => 'MergeAuthorsDialog',
	) === $author_mutation_completion['merge_client']['dialog']
	&& 'exact_code_status_true_marker_numeric_primary_and_complete_ordered_numeric_source_set_no_unknown_transaction_outcome' === $author_mutation_completion['merge_client']['admission']
	&& 'actual_http_200_and_exact_canonical_integer_or_decimal_primary_identity' === $author_mutation_completion['merge_client']['ordinary_admission']
	&& 'bounded_native_decimal_choices_owned_confirmation_and_one_captured_request_then_current_checked_completion' === $author_mutation_completion['merge_client']['interaction']
	&& 'dialog_selection_endpoint_principal_nonce_and_required_caller_scope_reproved_before_dispatch_after_confirmation_and_before_callbacks' === $author_mutation_completion['merge_client']['owner']
	&& 'captured_same_origin_nonce_no_abort_refresh_or_replay_matching_actual_http_status_for_committed_partial' === $author_mutation_completion['merge_client']['transport']
	&& array( 'fixed_callbacks_are_not_preempted_or_reversed', 'unconfirmed_transport_blocks_current_dialog_replay_requires_explicit_review', 'no_cross_client_idempotency_or_physical_session_continuity' ) === $author_mutation_completion['limits'],
	'The merge dialog owns confirmation and one captured request, admits matching native completion and blocks unconfirmed replay without backend idempotency claims.'
);

$author_primary = $inventory['rest']['author_primary_persistence'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::persist_primary_author_row',
	) === ( $author_primary['source'] ?? null )
	&& 'ordinary_creation_and_checked_existing_or_positive_user_primary_updates' === ( $author_primary['callers'] ?? null )
	&& 'exact_update_zero_or_one_insert_one_and_fresh_canonical_positive_id' === ( $author_primary['acknowledgment'] ?? null )
	&& 'existing_or_linked_primary_locked_id_then_identity_and_intended_component_comparison' === ( $author_primary['identity_readback'] ?? null )
	&& 'existing_updates_or_positive_user_scope_owned_before_tail_borrowed_left_active' === ( $author_primary['transaction'] ?? null )
	&& in_array( 'physical_session_continuity_deferred', $author_primary['limits'] ?? array(), true ),
	'Primary author writes share native acknowledgment and captured-driver identity readback while retaining session and whole-form limits.'
);

$download_reads = $inventory['rest']['download_reads'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-download-read-context.php',
		'anchor' => 'Free_Library_Download_Read_Context',
	) === ( $download_reads['owner'] ?? null )
	&& 'captured_original_database_native_actor_and_tables_no_cached_grants_reproof_around_reads_and_callbacks' === ( $download_reads['origin'] ?? null )
	&& 'exact_column_name_or_clean_null_absence_failed_or_malformed_probe_unavailable' === ( $download_reads['readiness'] ?? null )
	&& 'clean_null404_uncertain503_untouched_native_rows_with_checked_exact_identity_tuples' === ( $download_reads['rows'] ?? null )
	&& 'full_exact_version_only_native_zero_item_id_is_data_not_authority' === ( $download_reads['detached_versions'] ?? null )
	&& 'resolve_existing_only_without_initialization_on_GET_or_HEAD' === ( $download_reads['local_storage'] ?? null )
	&& 'existing_policy_media_capability_translation_alias_and_separate_LMS_gateway_owners' === ( $download_reads['authority'] ?? null ),
	'Download metadata reads must retain captured authority, truthful native uncertainty, clean legacy absence and passive storage resolution.'
);

$upload_command = $inventory['rest']['upload_command'] ?? array();
phase0_contract_inventory_assert(
	array(
		'source'      => array(
			'path'   => 'free-library/includes/services/class-free-library-lms-subtitle-upload-service.php',
			'anchor' => 'Free_Library_LMS_Subtitle_Upload_Service::complete',
		),
		'after_write' => 'unconfirmed_canonical_update_retains_both_new_local_and_archive_copies',
		'prewrite'    => 'existing_pre_row_archive_failure_compensation_unchanged',
		'failure'     => 'existing_library_version_save_failed_500_without_compensation_claim',
		'fixture'     => 'tests/lms-drive-subtitle-regression.php',
		'limits'      => array( 'database_and_provider_faults_are_synthetic', 'no_new_physical_retirement_authority' ),
	) === ( $upload_command['subtitle_promotion_failure'] ?? null ),
	'Unconfirmed subtitle promotion retains potentially referenced copies without changing pre-write compensation or granting new retirement authority.'
);
phase0_contract_inventory_assert(
	array(
		'source'           => array(
			'path'   => 'free-library/includes/services/class-free-library-upload-version-persistence.php',
			'anchor' => 'Free_Library_Upload_Version_Persistence',
		),
		'callers'          => array( 'Free_Library_REST_Uploads_Controller', 'Free_Library_LMS_Document_Upload_Service', 'Free_Library_LMS_Subtitle_Upload_Service', 'Free_Library_GDrive_Adoption_Service' ),
		'context'          => 'original_driver_and_explicit_principal_captured_before_detached_upload_work_rechecked_at_owned_callbacks',
		'creation'         => 'native_one_fresh_positive_insert_id_complete_intended_row_including_explicit_nullable_defaults',
		'completion'       => 'native_zero_or_one_clean_complete_intended_and_preserved_row_even_after_positive_acknowledgment',
		'processing_claim' => 'native_one_required_before_provider_write_zero_does_not_claim_an_existing_postimage',
		'readback'         => 'fixed_eighteen_columns_exact_identity_native_integer_semantics_and_byte_exact_string_null_comparison',
		'transaction'      => 'known_idle_and_autocommit_before_after_no_borrowed_completion_no_provider_io_inside_persistence',
		'payload'          => 'pure_mapper_receives_the_proved_row_no_independent_unchecked_descriptor_read',
		'failure'          => 'existing_operation_specific_finite_errors_retain_uncertain_rows_and_prepared_assets_no_retry_or_compensation_claim',
		'fixtures'         => array( 'tests/upload-version-persistence.test.php', 'tests/upload-staging-persistence-regression.php', 'tests/integration/required-rest-read-rehearsal.php' ),
		'retired'          => array( 'stale_insert_id_adoption', 'empty_descriptor_success_after_required_read_failure', 'four_field_finalization_rescue', 'positive_acknowledgment_without_required_postimage' ),
		'limits'           => array( 'caller_policy_and_provider_lifecycles_remain_separate', 'transaction_state_probe_is_one_established_callback', 'no_physical_session_or_cross_client_atomicity_claim', 'component_native_sql_is_not_installed_provider_qualification', 'no_new_physical_retirement_authority' ),
	) === ( $upload_command['version_persistence'] ?? null ),
	'Upload staging must prove acknowledged complete rows on its original context and retain uncertainty without adopting a stale ID or a partial finalization.'
);

phase0_contract_inventory_assert(
	array(
		'source'         => array(
			'path'   => 'free-library/includes/services/class-free-library-gdrive-adoption-service.php',
			'anchor' => 'Free_Library_GDrive_Adoption_Service::adopt',
		),
		'rest_owner'     => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
			'anchor' => 'Free_Library_REST_Uploads_Controller::adopt_gdrive_file',
		),
		'constructor'    => 'exact_named_callbacks_validated_without_invocation_or_io',
		'callbacks'      => array( 'gdrive_adoption_error', 'upload_database_diagnostic_is_clean', 'gdrive_adoption_size', 'lms_version_fields', 'lms_claim_metadata', 'assert_staging_capacity' ),
		'admission'      => 'original_driver_actor_media_schema_and_LMS_preflight_before_provider_operations',
		'reservation'    => 'captured_connection_named_lock_two_row_lookup_exact_pending_unmanaged_replay_or_checked_staging_insert',
		'provider_scope' => 'configured_root_ancestry_maximum_32_nodes_and_depth_no_export_or_deletion',
		'processing'     => 'original_request_four_mutations_at_old_boundary_then_existing_processor_exact_response_and_failure_envelopes',
		'failure'        => 'exact_pending_unmanaged_row_cleanup_original_connection_release_uncertain_or_drift_retention_provider_original_unchanged',
		'fixtures'       => array( 'tests/gdrive-adoption-regression.php', 'tests/lms-upload-lifecycle.test.php', 'tests/integration/required-rest-read-rehearsal.php' ),
		'limits'         => array( 'ownership_transfer_retains_existing_effects_not_new_provider_or_deletion_authority', 'focused_local_qualification_package_and_installed_acceptance_separate' ),
	) === ( $upload_command['drive_adoption'] ?? null ),
	'Drive adoption must retain its original authority, staging and processor behind one lifecycle owner, with no controller helper forwarders.'
);

phase0_contract_inventory_assert(
	array(
		'source'       => array(
			'path'   => 'free-library/includes/services/class-free-library-youtube-upload-claim-service.php',
			'anchor' => 'Free_Library_YouTube_Upload_Claim_Service::claim',
		),
		'rest_owner'   => array(
			'path'   => 'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
			'anchor' => 'Free_Library_REST_Uploads_Controller::claim_provider_upload',
		),
		'constructor'  => 'one_typed_staged_claim_callback_assignment_without_invocation_or_io',
		'admission'    => 'controller_schema_principal_LMS_preflight_and_native_request_validation',
		'provider'     => 'frozen_channel_privacy_and_embedding_intent_positive_processed_duration_evidence_only',
		'continuation' => 'original_global_driver_actor_fresh_LMS_context_and_exact_complete_row_reproof_after_provider_reads',
		'write'        => 'all_preimage_cells_byte_exact_CAS_native_one_acknowledgment_complete_intended_and_preserved_row_readback',
		'response'     => 'raw_ready_or_saved_row_to_one_controller_canonical_mapper_and_HTTP200_original_errors_pass_through',
		'ownership'    => 'verified_channel_non_managed_no_source_byte_or_deletion_authority',
		'fixtures'     => array( 'tests/youtube-upload-attestation.test.php', 'tests/youtube-link-staging-regression.php' ),
		'limits'       => array( 'provider_and_database_faults_synthetic_not_installed_provider_qualification', 'no_new_transaction_retry_schema_or_physical_cleanup' ),
	) === ( $upload_command['provider_claim'] ?? null ),
	'Provider claims must keep frozen-intent evidence and guarded native persistence separate from HTTP mapping without granting deletion authority.'
);

phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
		'anchor' => 'Free_Library_REST_Uploads_Controller::get_lms_upload_context',
	) === ( $upload_command['source'] ?? null )
	&& array(
		'path'   => 'src/hooks/useUploadCommand.ts',
		'anchor' => 'useUploadCommand',
	) === ( $upload_command['client'] ?? null )
	&& array(
		'path'   => 'src/utils/uploadRecords.ts',
		'anchor' => 'readSmartUploadResult',
	) === ( $upload_command['records'] ?? null )
	&& 'optional_expected_user_id_native_positive_integer_or_canonical_decimal_string_matches_effective_principal_before_lms_and_staging_effects' === ( $upload_command['principal'] ?? null )
	&& 'preserve_existing_lazy_actor_and_lms_provider_authority' === ( $upload_command['omission'] ?? null )
	&& 'rest_upload_principal_changed_403' === ( $upload_command['refusal'] ?? null )
	&& 'captured_endpoint_principal_nonce_mounted_operation_synchronous_busy_progress_and_native_xhr_cleanup' === ( $upload_command['client_lifetime'] ?? null )
	&& array(
		'path'     => 'src/components/form/FileFormats.tsx',
		'anchor'   => 'FileFormats',
		'contract' => 'dialog_token_logical_row_exact_version_source_principal_nonce_endpoint_retire_before_callback_and_captured_nonce_cleanup_no_replay_or_raw_provider_errors',
	) === ( $upload_command['cover_preview'] ?? null )
	&& array(
		'path'     => 'src/components/form/ImageUploader.tsx',
		'anchor'   => 'ImageUploader',
		'contract' => 'mounted_image_principal_nonce_endpoint_frame_owner_remove_retires_before_current_draft_callback',
	) === ( $upload_command['native_image_choice'] ?? null )
	&& array(
		'path'     => 'src/components/ItemForm.tsx',
		'anchor'   => 'removeImportedEpub',
		'contract' => 'current_editor_import_principal_endpoint_captured_nonce_exact_deleted_true_native_file_id_receipt_local_removal_retained_unknown_cleanup_no_replay',
	) === ( $upload_command['staged_cancellation'] ?? null )
	&& 'committed_generic_version_deferred_cleanup_pending_true_without_new_retry_referenced_and_errors_keep_existing_retry' === ( $upload_command['drive_cleanup_receipt'] ?? null )
	&& 'admitted_provider_and_staged_identity_then_current_widget_application_with_video_channels_settled' === ( $upload_command['completion'] ?? null )
	&& array( 'unused_client_process_on_server_mode', 'fresh_upload_string_authors_string_warnings_and_object_isbn' ) === ( $upload_command['retired'] ?? null )
	&& 'rest.editor_draft_rows' === ( $upload_command['draft_rows'] ?? null )
	&& in_array( 'native_transport_abort_is_not_remote_rollback', $upload_command['limits'] ?? array(), true ),
	'Upload commands bind the supplied principal and current operation while retaining existing authority, uncertain effects and explicit logical row ownership.'
);

$quick_filters = $inventory['rest']['quick_filter_settings'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-quick-filter-service.php',
		'anchor' => 'Free_Library_Quick_Filter_Service',
	) === ( $quick_filters['source'] ?? null )
	&& 'public_schema_v1_revision_boolean_and_dense_string_parameter_records_without_writeback' === ( $quick_filters['read'] ?? null )
	&& 'approved_catalogue_editor_or_admin_full_replacement_expected_revision_and_optional_native_expected_user_id' === ( $quick_filters['command'] ?? null )
	&& 'non_authorizing_sha256_public_tenant_and_exact_physical_pair_presence_bytes' === ( $quick_filters['revision'] ?? null )
	&& 'fixed_quick_filters_settings_lock_original_driver_tenant_principal_idle_session' === ( $quick_filters['owner'] ?? null )
	&& 'sequential_wordpress_option_effects_fresh_physical_readback_then_verified_public_cache_completion' === ( $quick_filters['completion'] ?? null )
	&& 'earlier_effects_retained_no_automatic_retry_or_whole_pair_transaction' === ( $quick_filters['uncertainty'] ?? null )
	&& '/items/settings/quick-filters' === ( $quick_filters['legacy_read_alias'] ?? null )
	&& 'permission_checked_410_retired_quick_filter_write' === ( $quick_filters['legacy_write'] ?? null )
	&& 'src/hooks/useQuickFilterSettings.ts' === ( $quick_filters['client']['path'] ?? null )
	&& 'public_runtime' === $inventory['options']['free_library_quick_filters']['public_exposure']
	&& 'public_runtime' === $inventory['options']['free_library_quick_filters_enabled']['public_exposure'],
	'Quick filters have one public read and revisioned catalogue command with checked partial effects and an explicitly retired legacy writer.'
);

$draft_rows = $inventory['rest']['editor_draft_rows'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'src/hooks/useDraftRows.ts',
		'anchor' => 'useDraftRows',
	) === ( $draft_rows['source'] ?? null )
	&& array(
		'path'   => 'src/utils/draftRowIdentity.ts',
		'anchor' => 'draftRowKey',
	) === ( $draft_rows['identity'] ?? null )
	&& array(
		'path'   => 'src/utils/editorMedia.ts',
		'anchor' => 'selectEditorTextTracks',
	) === ( $draft_rows['canonical_projection'] ?? null )
	&& array( 'FileFormats', 'RelatedMaterials', 'DualVideoUploader', 'StructureBuilder', 'ContentStep', 'QuickFiltersManager' ) === ( $draft_rows['callers'] ?? null )
	&& 'weak_native_object_identity_retained_only_by_explicit_local_edits_and_projections_never_serialized' === ( $draft_rows['ownership'] ?? null )
	&& 'mounted_current_rows_with_synchronous_local_composition_and_committed_external_replacement_refusal' === ( $draft_rows['writes'] ?? null )
	&& 'captured_logical_rows_survive_reorder_metadata_edits_and_batched_completions_missing_rows_refused' === ( $draft_rows['targets'] ?? null )
	&& 'file_and_provider_identity_remount_owned_upload_widget' === ( $draft_rows['source_changes'] ?? null )
	&& 'current_role_specific_text_video_and_dub_updates_preserve_sibling_versions_and_saved_deletion_references' === ( $draft_rows['canonical_versions'] ?? null )
	&& array( 'ordinal_upload_and_nested_row_targets', 'duplicate_content_step_track_state_and_role_merger', 'ordinal_dnd_id_parser' ) === ( $draft_rows['retired'] ?? null )
	&& in_array( 'no_whole_form_or_cross_client_atomicity', $draft_rows['limits'] ?? array(), true ),
	'Editor rows retain local identity through canonical projections and current writes without persisting client keys or claiming full-form atomicity.'
);

$author_manager_read = $inventory['rest']['author_manager_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'src/components/manage/useAuthorManagerRead.ts',
		'anchor' => 'useAuthorManagerRead',
	) === ( $author_manager_read['source'] ?? null )
	&& array(
		'path'   => 'src/components/manage/authorManagerRecords.ts',
		'anchor' => 'readManagedAuthors',
	) === ( $author_manager_read['projection'] ?? null )
	&& array(
		'path'   => 'src/components/manage/AuthorManager.tsx',
		'anchor' => 'AuthorManager',
	) === ( $author_manager_read['client'] ?? null )
	&& array(
		'path'   => 'src/utils/libraryReadRequest.ts',
		'anchor' => 'libraryReadRequest',
	) === ( $author_manager_read['transport'] ?? null )
	&& 100 === ( $author_manager_read['limit'] ?? null )
	&& 'default_view_raw_search_overrides_review_filter_debounced_text_fixed_page_bound_no_total_or_pagination_claim' === ( $author_manager_read['request'] ?? null )
	&& 'safe_canonical_ids_unique_complete_editor_rows_raw_names_and_type_strings_boolean_structure_optional_entity_default_and_checked_observed_photo' === ( $author_manager_read['records'] ?? null )
	&& 'current_query_attempt_endpoint_principal_nonce_and_exact_checked_page_instance' === ( $author_manager_read['owner'] ?? null )
	&& 'page_bound_ids_and_single_generated_dialog_intent_synchronous_retirement_before_query_replacement_or_matching_refresh' === ( $author_manager_read['selection_and_intent'] ?? null )
	&& 'required_pure_current_intent_and_page_check_before_confirmed_dispatch_no_callback_bypass' === ( $author_manager_read['merge_guard'] ?? null )
	&& in_array( 'client_page_instance_is_not_a_database_snapshot', $author_manager_read['limits'] ?? array(), true ),
	'Author management owns bounded checked rows, current selections and caller-scoped dialogs without asserting backend snapshot or command guarantees.'
);

$user_search_read = $inventory['rest']['user_search_read'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'src/components/form/UserAutocomplete.tsx',
		'anchor' => 'UserAutocomplete',
	) === ( $user_search_read['source'] ?? null )
	&& array(
		'path'   => 'src/utils/networkUserResults.ts',
		'anchor' => 'readNetworkUserResults',
	) === ( $user_search_read['records'] ?? null )
	&& array(
		'path'   => 'src/utils/libraryReadRequest.ts',
		'anchor' => 'libraryReadRequest',
	) === ( $user_search_read['transport'] ?? null )
	&& 'current_query_endpoint_principal_nonce_and_abortable_request_before_results_or_selection' === ( $user_search_read['owner'] ?? null )
	&& 'nonce_or_context_refusal_retires_current_context_across_queries_fresh_verified_context_has_new_owner' === ( $user_search_read['refusal'] ?? null )
	&& 'generic_error_has_explicit_retry_refused_context_requires_reload_no_global_credential_refresh' === ( $user_search_read['failure'] ?? null )
	&& 'existing_three_character_debounce_ten_native_choices_and_provider_authority_unchanged' === ( $user_search_read['limits'] ?? null ),
	'User search owns captured context and finite current choices without refreshing credentials or widening provider authority.'
);

$author_editor_transport = $inventory['rest']['author_editor_transport'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'src/utils/libraryRestTransport.ts',
		'anchor' => 'libraryRestTransport',
	) === ( $author_editor_transport['source'] ?? null )
	&& array(
		array(
			'path'   => 'src/components/modals/useAuthorProfileEditor.ts',
			'anchor' => 'useAuthorProfileEditor',
		),
		array(
			'path'   => 'src/components/modals/useItemAuthorNameEditor.ts',
			'anchor' => 'useItemAuthorNameEditor',
		),
	) === ( $author_editor_transport['clients'] ?? null )
	&& 'captured_same_origin_endpoint_principal_nonce_abortable_current_hydration' === ( $author_editor_transport['read'] ?? null )
	&& 'one_unaborted_captured_request_no_global_nonce_replacement_refresh_or_replay' === ( $author_editor_transport['write'] ?? null )
	&& 'actual_http_status_and_exact_error_body_before_known_manual_retry_or_session_refusal_otherwise_unconfirmed' === ( $author_editor_transport['failure'] ?? null )
	&& 'checked_canonical_acknowledgement_and_current_dialog_target_endpoint_principal_nonce_before_callback' === ( $author_editor_transport['completion'] ?? null )
	&& in_array( 'no_whole_profile_atomicity_or_cross_client_revision', $author_editor_transport['limits'] ?? array(), true ),
	'Author dialogs retain captured credentials and one request, admit exact HTTP outcomes and reject obsolete completions without widening backend guarantees.'
);

$author_alias_add = $inventory['rest']['author_alias_add'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
		'anchor' => 'Free_Library_REST_Authors_Controller::add_author_alias',
	) === ( $author_alias_add['source'] ?? null )
	&& array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::append_author_alias',
	) === ( $author_alias_add['service'] ?? null )
	&& 'editor_admin_and_exact_positive_native_expected_user_id_before_target_work' === ( $author_alias_add['principal'] ?? null )
	&& 'url_only_slug_and_expected_canonical_author_id' === ( $author_alias_add['target'] ?? null )
	&& 'known_idle_owned_transaction_reuses_alias_owner_row_lock' === ( $author_alias_add['scope'] ?? null )
	&& 'append_one_or_exact_name_idempotent_preserves_native_alias_ids_types_order_and_primary_fields' === ( $author_alias_add['persistence'] ?? null )
	&& 'checked_commit_then_all_proved_native_rows_survive_later_appends_and_confirmed_profile_envelope' === ( $author_alias_add['completion'] ?? null )
	&& 'exact_current_row_object_dialog_generation_draft_endpoint_principal_nonce_and_request' === ( $author_alias_add['client_lifetime'] ?? null )
	&& in_array( 'deliberate_full_profile_replacement_concurrency', $author_alias_add['deferred'] ?? array(), true ),
	'Alias additions require a bound principal and exact target, preserve all native aliases and retain separate full-profile concurrency limits.'
);

$author_aliases = $inventory['rest']['author_alias_persistence'] ?? array();
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/services/class-free-library-author-service.php',
		'anchor' => 'Free_Library_Author_Service::replace_author_aliases',
	) === ( $author_aliases['source'] ?? null )
	&& 'own_known_idle_transaction_or_unique_savepoint_in_proven_active_caller' === ( $author_aliases['scope'] ?? null )
	&& 'primary_metadata_storage_and_photo_precede_and_survive_alias_failure' === ( $author_aliases['earlier_effects'] ?? null )
	&& 'current_profile_lifetime_session_and_exact_read_attempt' === ( $author_aliases['public_profile_refresh']['owner'] ?? null )
	&& in_array( 'whole_form_atomicity', $author_aliases['deferred'] ?? array(), true ),
	'Author aliases retain one checked SQL owner, caller transaction limits and separate current-profile read completion.'
);

$primary_images = $inventory['storage_and_source_types']['primary_image_retirement'] ?? array();
phase0_contract_inventory_assert(
	in_array(
		array(
			'path'   => 'src/components/modals/authorProfileDraft.ts',
			'anchor' => 'photoId: path || undefined',
		),
		$primary_images['sources'] ?? array(),
		true
	),
	'Canonical author photo draft ownership must remain at the complete edit DTO boundary.'
);

phase0_contract_inventory_assert(
	'canonical_managed_paths_only' === ( $primary_images['ordinary_presentation'] ?? null )
	&& 'docs/adr/0126-primary-image-storage-retirement.md' === ( $primary_images['decision'] ?? null )
	&& 'canonical_paths_only_preserve_retired_markers' === ( $primary_images['ordinary_author_photo_persistence'] ?? null )
	&& 'entry_captured_owner_across_selected_photo_effects_reads_and_cas' === ( $primary_images['author_photo_driver'] ?? null )
	&& 'fresh_native_integer_one_exact_count_dense_stdclass_and_fixed_identity' === ( $primary_images['author_photo_snapshot'] ?? null )
	&& 'existing_finite_photo_errors_no_foreign_author_sql_alias_action_retry_or_compensation_retains_primary_and_copies' === ( $primary_images['author_photo_failure'] ?? null )
	&& 'no_selected_attachment_skips_storage_initialization_and_author_folder_lookup_primary_alias_action_order_and_transaction_ownership_preserved' === ( $primary_images['author_metadata_storage'] ?? null )
	&& array( 'physical_session_continuity_unproved', 'no_whole_form_or_cross_client_atomicity' ) === ( $primary_images['author_photo_limits'] ?? null )
	&& 'complete_canonical_profile_without_stored_photo_markers' === ( $primary_images['network_profile_inputs'] ?? null )
	&& 'canonical_paths_only_preserve_retired_markers' === ( $primary_images['ordinary_item_cover_persistence'] ?? null )
	&& 'canonical_paths_and_provenance_preserve_manual_claim_guards' === ( $primary_images['periodical_cover_persistence'] ?? null )
	&& 'current_locked_row_with_optional_historical_marker_inputs' === ( $primary_images['pdf_cover_identity'] ?? null )
	&& 'required_canonical_paths_and_exact_target_optional_retired_markers' === ( $primary_images['failed_save_copy_reference_proof'] ?? null )
	&& 'canonical_paths_optional_present_markers_nonempty_absent_marker_conflict' === ( $primary_images['pdf_replacement_and_recovery'] ?? null )
	&& 'checked_column_presence_and_retained_canonical_metadata' === ( $primary_images['external_cleanup_reference_audit'] ?? null )
	&& array() === ( $primary_images['storage_contraction_debt'] ?? null )
	&& 'verified_dev_and_production' === ( $primary_images['installed_contraction'] ?? null )
	&& 'transient_new_selection_then_checked_managed_copy' === ( $primary_images['attachment_selection'] ?? null )
	&& 'preserved_when_author_photo_override_is_absent' === ( $primary_images['network_avatar_authority'] ?? null )
	&& false === ( $primary_images['read_persistent_writes'] ?? null )
	&& false === ( $primary_images['automatic_conversion'] ?? null )
	&& false === ( $primary_images['physical_contraction'] ?? null )
	&& 'absent' === ( $primary_images['fresh_schema_columns'] ?? null )
	&& 'preserve_existing_columns_and_values' === ( $primary_images['additive_upgrade'] ?? null )
	&& 'current_admin_empty_complete_census_sealed_idle_per_table_proof' === ( $primary_images['private_contraction'] ?? null )
	&& 'inspection_required_no_automatic_resume' === ( $primary_images['uncertain_ddl'] ?? null )
	&& 'restore_tested_full_database_backup_and_prior_artifact' === ( $primary_images['post_contraction_recovery'] ?? null )
	&& 'historical_import_explicit_recovery_and_reference_guards' === ( $primary_images['retained_storage'] ?? null )
	&& 'none_for_ordinary_image_responses_and_og_sync' === ( $primary_images['remaining_contract_debt'] ?? null )
	&& 'omitted_for_all_actors' === ( $primary_images['stored_response_markers'] ?? null )
	&& 'retired' === ( $primary_images['og_sync_workflow'] ?? null )
	&& 4 === count( $primary_images['canonical_fields'] ?? array() )
	&& 6 === count( $primary_images['retired_stored_image_fallbacks'] ?? array() )
	&& 'fresh_fixed_family_schema_proof_before_optional_sql' === ( $primary_images['shared_marker_schema'] ?? null )
	&& 'present_marker_selection_and_writes_canonical_version_and_path_families_continue' === ( $primary_images['explicit_image_converters'] ?? null )
	&& 'checked_post_read_readable_mismatch_compensation_unknown_linkage_retains_both_copies' === ( $primary_images['migration_copy_failure'] ?? null )
	&& 'shared_all_family_reference_audit_with_optional_physical_markers' === ( $primary_images['migration_reference_audit'] ?? null )
	&& 'canonical_path_columns_only' === ( $primary_images['anonymous_image_sql'] ?? null )
	&& 'canonical_paths_or_network_avatar' === ( $primary_images['author_photo_search'] ?? null )
	&& 'retired_registration_and_renderer' === ( $primary_images['og_sync_admin_control'] ?? null )
	&& 18 === count( $primary_images['sources'] ?? array() )
	&& ! in_array( 'free-library/includes/class-free-library-settings.php', array_column( $primary_images['sources'], 'path' ), true ),
	'Primary-image ownership must retain canonical presentation, transient selections, Network avatar authority and explicit historical/reference limits.'
);

phase0_contract_inventory_assert(
	in_array(
		array(
			'path'   => 'free-library/includes/core/class-free-library-router.php',
			'anchor' => 'get_entity_image_url',
		),
		$primary_images['sources'],
		true
	)
	&& 0 === preg_match(
		'/\$data\[\s*[\x27\x22](?:thumbnail_id|thumbnail_gdrive_id|og_thumbnail_id|photo_id|photo_gdrive_id|og_photo_id)[\x27\x22]\s*\]/',
		phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-router.php' )
	),
	'Virtual route presentation must consume canonical managed paths without the six retired stored-image fallbacks.'
);

$root_file_commands = $root_source_retirement['file_commands'] ?? array();
phase0_contract_inventory_assert(
	array( 'rename', 'replace', 'rollback', 'trash', 'restore' ) === ( $root_file_commands['operations'] ?? null )
	&& false === ( $root_file_commands['root_writes'] ?? null )
	&& false === ( $root_file_commands['root_primary_or_cover_authority'] ?? null )
	&& 'prior_canonical_primary_with_current_collision_check' === ( $root_file_commands['restore_authority'] ?? null )
	&& 2 === ( $root_file_commands['new_trash_marker_schema'] ?? null )
	&& array( 1 ) === ( $root_file_commands['historical_trash_marker_schemas'] ?? null )
	&& false === ( $root_file_commands['historical_root_restoration'] ?? null )
	&& false === ( $root_file_commands['original_provider_deletion'] ?? null ),
	'File command inventory must retain canonical authority and finite recovery without root writes or original deletion.'
);

$managed_cleanup = $inventory['storage_and_source_types']['managed_cleanup_containment'] ?? array();
phase0_contract_inventory_assert(
	array( 'local_file', 'google_drive', 'media_library_id' ) === ( $managed_cleanup['physical_managed_providers'] ?? null )
	&& 'committed_receipt_and_pending_delete_tombstone' === ( $managed_cleanup['logical_deletion'] ?? null )
	&& 'defer_entire_binding_batch_before_mutation' === ( $managed_cleanup['managed_caption_ids'] ?? null )
	&& 'retain_true_cancellation_preview' === ( $managed_cleanup['staged_preview'] ?? null )
	&& 'reference_write_coordination_required' === ( $managed_cleanup['deferral_reason'] ?? null )
	&& 'no_repeated_checkpoint_write_or_automatic_retry_loop' === ( $managed_cleanup['repeated_deferral'] ?? null )
	&& 'sanitized_checkpoint_and_existing_bounded_retry' === ( $managed_cleanup['transient_failures'] ?? null )
	&& 'finish_only_without_physical_effects' === ( $managed_cleanup['reference_only_cleanup'] ?? null )
	&& 'separate_existing_receipt_and_reference_guards' === ( $managed_cleanup['held_copy_compensation'] ?? null ),
	'Managed cleanup must retain durable physical intent without an audit-to-delete race or automatic deferral loop.'
);

$subtitle_byte_staging = $inventory['storage_and_source_types']['reviewed_subtitle_byte_staging'] ?? array();
phase0_contract_inventory_assert(
	2097152 === ( $subtitle_byte_staging['maximum_original_bytes'] ?? null )
	&& 2097152 === ( $subtitle_byte_staging['maximum_canonical_bytes'] ?? null )
	&& 'strict_positive_timed_cues_before_staging' === ( $subtitle_byte_staging['canonical_validation'] ?? null )
	&& 'unchanged_descriptor_and_raw_byte_digest' === ( $subtitle_byte_staging['original_identity'] ?? null )
	&& 'protected_local_canonical_bytes_and_digest' === ( $subtitle_byte_staging['playback_identity'] ?? null )
	&& 'untouched_original_and_canonical_bytes_when_configured_healthy' === ( $subtitle_byte_staging['drive_archive'] ?? null )
	&& 'fail_closed' === ( $subtitle_byte_staging['configured_unhealthy_archive'] ?? null )
	&& false === ( $subtitle_byte_staging['catalogue_writes'] ?? null )
	&& false === ( $subtitle_byte_staging['client_override'] ?? null )
	&& false === ( $subtitle_byte_staging['original_provider_mutation'] ?? null ),
	'Reviewed subtitle staging must keep bounded original and canonical byte identities without granting client or catalogue authority.'
);

foreach ( $generic_columns as $column ) {
	phase0_contract_inventory_assert( false !== strpos( $item_write_body, "'{$column}'" ), "Item write service must retain generic column {$column}." );
}
$periodical_cover_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-periodical-cover-collage.php' );
$periodical_extra_data   = phase0_contract_inventory_method_body_text( $periodical_cover_source, 'prepare_extra_data_json', 'Periodical cover provenance boundary' );
phase0_contract_inventory_assert( false !== strpos( $item_write_body, 'Free_Library_Periodical_Cover_Collage::prepare_extra_data_json(' ) && false !== strpos( $periodical_extra_data, 'unset($value[self::PROVENANCE_KEY])' ) && false !== strpos( $periodical_extra_data, 'wp_json_encode($value)' ), 'Item writes must preserve arbitrary JSON while reserving generated periodical-cover provenance for the server.' );
$item_read_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-item-read-service.php' );
$item_read_body   = phase0_contract_inventory_method_body_text( $item_read_source, 'format_item_response', 'Item generic metadata reader' );
foreach ( $generic_columns as $column ) {
	phase0_contract_inventory_assert( false !== strpos( $item_read_body, "['{$column}']" ), "Item read service must retain public generic field {$column}." );
}
phase0_contract_inventory_assert( false !== strpos( $item_read_body, 'json_decode($term[\'type_config\'])' ), 'ItemReadService must continue directly decoding term type_config JSON.' );
phase0_contract_inventory_assert( false === strpos( $item_read_body, 'json_last_error' ), 'ItemReadService type_config serialization must retain its current lack of explicit JSON error handling.' );
$public_item_body = phase0_contract_inventory_method_body_text( $item_read_source, 'prepare_public_item_response', 'Public item redaction boundary' );
phase0_contract_inventory_assert( false !== strpos( $public_item_body, 'strpos($normalized,\'lms_\')' ), 'Public item serialization must recognize the reserved lms_ namespace.' );
phase0_contract_inventory_assert( false !== strpos( $public_item_body, 'unset($data[\'extra_data\'][$key])' ), 'Public item serialization must strip reserved extra_data keys.' );

$edit_type_source = phase0_contract_inventory_source( 'src/components/manage/EditTypeModal.tsx' );
phase0_contract_inventory_assert( ! is_file( __DIR__ . '/../src/components/manage/EditTermModal.tsx' ), 'The retired generic term editor must not remain executable.' );
$managed_types = $inventory['rest']['managed_type_registry'] ?? array();
phase0_contract_inventory_assert(
	array( 'src/components/manage/typeManagementModel.ts', 'src/hooks/useTaxonomyRegistry.ts', 'src/components/manage/TypeManager.tsx', 'src/components/manage/EditTypeModal.tsx', 'src/components/manage/TypeFieldMappingEditor.tsx' ) === array_column( $managed_types['sources'] ?? array(), 'path' )
	&& 'untouched_config_omitted_edited_config_preserves_unowned_JSON_keys_and_descriptor_extras_empty_objects_remain_objects' === ( $managed_types['configuration'] ?? null )
	&& 'captured_registry_snapshot_stable_local_custom_row_ids_immutable_updates_stable_field_display_component' === ( $managed_types['draft'] ?? null )
	&& 'current_editor_endpoint_and_single_inflight_exact_native_status_message_and_identity_acknowledgment' === ( $managed_types['commands'] ?? null )
	&& 'retain_draft_no_replay_inline_dialog_reload_review_then_reopen_stale_snapshot_before_save' === ( $managed_types['uncertainty'] ?? null ),
	'Managed types must retain copied JSON, stable draft identity and owned native completions; behavioral fixtures own the interaction matrix.'
);
phase0_contract_inventory_assert(
	array( 'generic_category_type_form', 'type_namespace_replace', 'client_term_field_mutation_aliases', 'nested_FieldDisplaySettings_component', 'custom_row_metadata_key_identity', 'in_place_custom_field_mutation' ) === ( $managed_types['retired'] ?? null )
	&& 'finite_enabled_fields_projection_retained_original_marker_preserved_no_stored_conversion_or_seed_backfill' === ( $managed_types['compatibility'] ?? null )
	&& array( 'installed_configuration_census_and_enabled_fields_conversion', 'malformed_raw_JSON_recovery_not_provable_from_public_GET', 'whole_form_revision_and_idempotency', 'reserved_lms_custom_key_namespace_design' ) === ( $managed_types['deferred'] ?? null ),
	'Management retirement must keep finite stored compatibility and the installed/revision/namespace limits explicit.'
);
$shape_contract = $term_input['json_shape'] ?? array();
phase0_contract_inventory_assert(
	'optional_raw_type_add_edit_json_body_only_when_current_config_parameter_is_present' === ( $shape_contract['source'] ?? null )
	&& 'restore_object_array_distinctions_only_when_raw_object_property_associative_decode_strictly_matches_current_merged_parameter' === ( $shape_contract['admission'] ?? null )
	&& 'current_parameter_wins_invalid_nonobject_or_unmatched_raw_body_preserves_existing_normalized_value' === ( $shape_contract['mismatch'] ?? null )
	&& array( 'no_new_config_schema_or_key_filter', 'omission_null_and_numeric_zero_gates_unchanged', 'single_normalization_after_permission_gate_before_term_io' ) === ( $shape_contract['limits'] ?? null ),
	'Native JSON shape restoration must preserve merged parameter precedence and the established omission/default contract.'
);
// Mounted metadata fixtures now prove generic/custom outgoing values and current-draft composition; rest.editor_metadata_fields owns the shared controls.
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_source( 'src/components/manage/TypeFieldMappingEditor.tsx' ), "replace(/[^a-z0-9_]/g, '')" ) && false === strpos( phase0_contract_inventory_source( 'src/components/manage/TypeFieldMappingEditor.tsx' ), "startsWith('lms_')" ), 'Custom-field keys must retain their current character normalization without falsely claiming a reserved lms_ prefix guard.' );
$lms_classifier_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-lms-projection-classifier.php' );
$lms_classifier_body   = phase0_contract_inventory_method_body_text( $lms_classifier_source, 'classify', 'LMS projection marker classifier' );
foreach ( array( 'lms_course_id', 'lms_sync_mode', 'lms_entity_type' ) as $lms_marker_key ) {
	phase0_contract_inventory_assert( false !== strpos( $lms_classifier_body, "'{$lms_marker_key}'" ), "LMS ownership classification must retain the reserved {$lms_marker_key} marker." );
}
$reserved_namespace_risks = array_values(
	array_filter(
		$type_fields['risks_and_conflicts'],
		static function ( $risk ) {
			return 'reserved_namespace_collision' === ( $risk['kind'] ?? '' );
		}
	)
);
phase0_contract_inventory_assert( 1 === count( $reserved_namespace_risks ) && 'known_current_risk_requires_lms_compatible_namespace_design' === $reserved_namespace_risks[0]['status'], 'The extra_data lms_ namespace collision must remain an explicit current risk, not desired behavior.' );

$settings_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-settings.php' );
phase0_contract_inventory_assert( ! preg_match( '/function\s+sanitize_type_settings\s*\(/', $settings_source ), 'The retired settings form must not retain a second taxonomy writer.' );
$retired_settings_writer = $type_fields['archetype_semantics']['retired_settings_writer'] ?? array();
phase0_contract_inventory_assert(
	'Free_Library_Settings::sanitize_type_settings' === ( $retired_settings_writer['class_method'] ?? null )
		&& 'removed_with_unhooked_options_form' === ( $retired_settings_writer['status'] ?? null )
		&& 'preserved' === ( $retired_settings_writer['stored_values'] ?? null ),
	'Inventory must distinguish removed writer code from preserved stored values.'
);
phase0_contract_inventory_assert(
	! in_array( 'Free_Library_Settings::sanitize_type_settings', array_column( $type_terms['writers'], 'class_method' ), true )
		&& in_array( 'Free_Library_REST_Taxonomies_Controller::manage_term', array_column( $type_terms['writers'], 'class_method' ), true ),
	'The active writer census must retain canonical taxonomy commands and exclude the retired form.'
);
phase0_contract_inventory_assert( ! isset( $inventory['options']['free_library_type_settings'] ), 'The retired form placeholder is not an active option.' );
phase0_contract_inventory_assert( false !== strpos( $edit_type_source, 'archetypeChanged ? Number(subsidiary) : resourceType.is_subsidiary' ) && false !== strpos( $edit_type_source, 'archetypeChanged ? Number(!subsidiary) : resourceType.show_in_catalogue' ), 'Metadata-only edits must preserve native flags; explicit archetype choices retain the UI subsidiary rule.' );
phase0_contract_inventory_assert( false !== strpos( $item_write_source, 'function resolve_archetype' ), 'Item writes must retain server-side archetype resolution.' );

list( $generic_migration_definitions, $generic_migration_invocations ) = phase0_contract_inventory_named_method_stats( array( 'migrate_data_to_generic_columns' ) );
phase0_contract_inventory_assert( array( 'migrate_data_to_generic_columns' => 0 ) === $generic_migration_definitions && array( 'migrate_data_to_generic_columns' => 0 ) === $generic_migration_invocations, 'Retired generic-column bulk migrations must have no definitions or invocation sites.' );
$generic_migration_posture = $type_fields['migration_posture'];
phase0_contract_inventory_assert( array() === $generic_migration_posture['generic_column_migration_methods'] && 0 === $generic_migration_posture['definition_count'] && 0 === $generic_migration_posture['non_definition_invocation_count'], 'Inventory must record the removed generic-column backfills.' );
phase0_contract_inventory_assert(
	array( 'Free_Library_Migration::migrate_data_to_generic_columns', 'Free_Library_Structure_Service::migrate_data_to_generic_columns' ) === $generic_migration_posture['retired_methods'],
	'Inventory must identify both retired duplicate migrators without retaining executable mappings.'
);

$production_source           = '';
$runtime_construction_source = '';
$role_capability_source      = '';
$production_root             = phase0_contract_inventory_root() . '/free-library';
$production_iterator         = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $production_root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $production_iterator as $file ) {
	if ( '.php' === substr( $file->getPathname(), -4 ) && false === strpos( $file->getPathname(), '/vendor/' ) ) {
		$source             = file_get_contents( $file->getPathname() );
		$production_source .= $source;
		$relative_path      = substr( $file->getPathname(), strlen( $production_root ) + 1 );
		if ( ! in_array( $relative_path, array( 'includes/core/class-free-library-managed-copy-job-child-composer.php', 'bin/managed-copy-job-child.php' ), true ) ) {
			$runtime_construction_source .= $source;
		}
		if ( 'class-free-library-setup-adoption-role-capability.php' === $file->getFilename() ) {
			$role_capability_source = $source;
		}
	}
}
phase0_contract_inventory_assert( 0 === preg_match( '/\\b(?:add_role|remove_role)\\s*\\(/', $production_source ), 'Free Library must not create, replace, or remove WordPress roles.' );
phase0_contract_inventory_assert( '' !== $role_capability_source, 'The inventoried setup role-capability boundary must exist.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\\b(?:add_cap|remove_cap)\\s*\\(/', str_replace( $role_capability_source, '', $production_source ) ), 'Capability writes must remain isolated to the reviewed setup-adoption boundary.' );
phase0_contract_inventory_assert( false !== strpos( $role_capability_source, '$role->add_cap( $capability, $grant )' ) && false !== strpos( $role_capability_source, '$role->remove_cap( $capability )' ), 'The setup-adoption boundary must retain only its bounded selected-capability add/restore calls.' );
preg_match_all( "/\\b(?:current_user_can\\s*\\(|user_can\\s*\\(\\s*\\$[a-z_]+,)\\s*'([a-z_]+)'/", $production_source, $capability_matches );
phase0_contract_inventory_assert( phase0_contract_inventory_sorted_unique( $capability_matches[1] ) === phase0_contract_inventory_sorted_unique( $inventory['capabilities']['known_wordpress_capability_strings'] ), 'Capability inventory must match literal capability checks.' );

phase0_contract_inventory_assert( $inventory['storage_and_source_types']['item_and_version_source_types'] === array_values( array_unique( $inventory['storage_and_source_types']['item_and_version_source_types'] ) ), 'Storage/source types must be unique.' );
phase0_contract_inventory_assert( $inventory['storage_and_source_types']['video_stream_provider_values'] === array( 'youtube', 'original_file' ), 'Stream-provider inventory must preserve the legacy closed vocabulary.' );
phase0_contract_inventory_assert( $inventory['storage_and_source_types']['video_archive_provider_values'] === array( 'google_drive', 'local' ), 'Archive-provider inventory must preserve the legacy closed vocabulary.' );
phase0_contract_inventory_assert(
	array(
		'schema_version'              => 1,
		'posture'                     => 'declaration_and_explicit_maintenance',
		'contract'                    => array(
			'path'   => 'free-library/includes/core/class-free-library-source-boundary-contract.php',
			'anchor' => 'Free_Library_Source_Boundary_Contract',
		),
		'interfaces'                  => array(
			array(
				'path'   => 'free-library/includes/core/interface-free-library-catalogue-source.php',
				'anchor' => 'Free_Library_Catalogue_Source',
			),
			array(
				'path'   => 'free-library/includes/core/interface-free-library-blob-store.php',
				'anchor' => 'Free_Library_Blob_Store',
			),
			array(
				'path'   => 'free-library/includes/core/interface-free-library-delivery-service.php',
				'anchor' => 'Free_Library_Delivery_Service',
			),
			array(
				'path'   => 'free-library/includes/core/interface-free-library-durable-job-store.php',
				'anchor' => 'Free_Library_Durable_Job_Store',
			),
			array(
				'path'   => 'free-library/includes/core/interface-free-library-durable-job-handler.php',
				'anchor' => 'Free_Library_Durable_Job_Handler',
			),
			array(
				'path'   => 'free-library/includes/core/interface-free-library-ordered-spool-producer.php',
				'anchor' => 'Free_Library_Ordered_Spool_Producer',
			),
		),
		'persistence'                 => array(
			'schema_version'                    => 14,
			'recognized_legacy_schema_versions' => array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13 ),
			'posture'                           => 'explicit_maintenance_only',
			'storage'                           => array(
				'path'   => 'free-library/includes/core/class-free-library-source-boundary-storage.php',
				'anchor' => 'Free_Library_Source_Boundary_Storage',
			),
			'migration'                         => array(
				'path'   => 'free-library/includes/core/class-free-library-source-boundary-migration.php',
				'anchor' => 'Free_Library_Source_Boundary_Migration',
			),
			'tables'                            => array(
				array(
					'logical_name' => 'catalogue_sources',
					'name'         => 'free_library_catalogue_sources',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_objects',
					'name'         => 'free_library_source_objects',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'managed_blobs',
					'name'         => 'free_library_managed_blobs',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'durable_jobs',
					'name'         => 'free_library_durable_jobs',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_configurations',
					'name'         => 'free_library_source_configurations',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_secrets',
					'name'         => 'free_library_source_secrets',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'catalogue_asset_bindings',
					'name'         => 'free_library_catalogue_asset_bindings',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_scan_sessions',
					'name'         => 'free_library_source_scan_sessions',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_scan_entries',
					'name'         => 'free_library_source_scan_entries',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_scan_spools',
					'name'         => 'free_library_source_scan_spools',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_scan_spool_entries',
					'name'         => 'free_library_source_scan_spool_entries',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_scan_entry_analyses',
					'name'         => 'free_library_source_scan_analyses',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_scan_duplicate_candidates',
					'name'         => 'free_library_source_scan_duplicates',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_import_reviews',
					'name'         => 'free_library_source_import_reviews',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_import_review_entries',
					'name'         => 'free_library_source_import_entries',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_import_applications',
					'name'         => 'free_library_source_import_application',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'direct_source_delivery_proofs',
					'name'         => 'free_library_direct_source_proof',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_retention_cases',
					'name'         => 'free_library_source_retention_cases',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_retention_evidence',
					'name'         => 'free_library_source_retention_evidence',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_retention_reviews',
					'name'         => 'free_library_source_retention_reviews',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'managed_blob_cleanup_requests',
					'name'         => 'free_library_blob_cleanup_requests',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_version_links',
					'name'         => 'free_library_source_links',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_link_events',
					'name'         => 'free_library_source_link_events',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_folders',
					'name'         => 'free_library_source_folders',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_proposals',
					'name'         => 'free_library_source_proposals',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_proposal_objects',
					'name'         => 'free_library_source_proposal_objects',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_apply_reservations',
					'name'         => 'free_library_source_apply_reservations',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_ignores',
					'name'         => 'free_library_source_ignores',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_object_analyses',
					'name'         => 'free_library_source_object_analyses',
					'write_phase'  => 'apply',
				),
				array(
					'logical_name' => 'source_lookups',
					'name'         => 'free_library_source_lookups',
					'write_phase'  => 'apply',
				),
			),
			'marker'                            => array(
				'option'                            => 'free_library_source_boundary_schema',
				'autoload'                          => 'no',
				'payload_keys'                      => array( 'schema_version', 'target_schema_version', 'status' ),
				'current_schema_version'            => 14,
				'recognized_legacy_schema_versions' => array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13 ),
				'statuses'                          => array( 'initializing', 'ready' ),
				'write_phase'                       => 'apply',
			),
			'phases'                            => array(
				array(
					'name'   => 'preflight',
					'writes' => array(
						'tables'  => array(),
						'options' => array(),
					),
				),
				array(
					'name'   => 'apply',
					'writes' => array(
						'tables'  => array( 'catalogue_sources', 'source_objects', 'managed_blobs', 'durable_jobs', 'source_configurations', 'source_secrets', 'catalogue_asset_bindings', 'source_scan_sessions', 'source_scan_entries', 'source_scan_spools', 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'source_lookups', 'managed_blob_cleanup_requests' ),
						'options' => array( 'free_library_source_boundary_schema' ),
					),
				),
				array(
					'name'   => 'verify',
					'writes' => array(
						'tables'  => array(),
						'options' => array(),
					),
				),
			),
			'cli'                               => array(
				'path'       => 'free-library/includes/class-free-library-cli.php',
				'anchor'     => 'Free_Library_CLI::source_schema',
				'subcommand' => 'source-schema',
				'phases'     => array( 'preflight', 'apply', 'verify' ),
			),
		),
		'protected_registry_services' => array(
			'schema_version'                           => 1,
			'posture'                                  => 'server_only_transport_free_declarations',
			'source_types'                             => array( 'local_mount', 'webdav', 's3' ),
			'canonical_json'                           => array(
				'path'   => 'free-library/includes/core/class-free-library-source-canonical-json.php',
				'anchor' => 'Free_Library_Source_Canonical_JSON',
			),
			'configuration_handler'                    => array(
				'path'   => 'free-library/includes/core/interface-free-library-source-configuration-handler.php',
				'anchor' => 'Free_Library_Source_Configuration_Handler',
			),
			'configuration_handler_registry'           => array(
				'path'   => 'free-library/includes/core/class-free-library-source-configuration-handler-registry.php',
				'anchor' => 'Free_Library_Source_Configuration_Handler_Registry',
			),
			'configuration_store'                      => array(
				'path'      => 'free-library/includes/core/class-free-library-source-configuration-store.php',
				'anchor'    => 'Free_Library_Source_Configuration_Store',
				'ownership' => 'immutable_generation_insert_and_exact_read',
			),
			'secret_key_provider'                      => array(
				'path'      => 'free-library/includes/core/interface-free-library-source-secret-key-provider.php',
				'anchor'    => 'Free_Library_Source_Secret_Key_Provider',
				'ownership' => 'external_key_ring_only',
			),
			'secret_crypto'                            => array(
				'path'      => 'free-library/includes/core/class-free-library-source-secret-crypto.php',
				'anchor'    => 'Free_Library_Source_Secret_Crypto',
				'algorithm' => 'xchacha20poly1305_ietf',
			),
			'secret_store'                             => array(
				'path'                                   => 'free-library/includes/core/class-free-library-source-secret-store.php',
				'anchor'                                 => 'Free_Library_Source_Secret_Store',
				'operations'                             => array( 'create', 'inspect', 'resolve', 'rotate', 'revoke' ),
				'schema_prerequisite'                    => 'verified_v14',
				'metadata_inspection_requires_plaintext' => false,
			),
			'source_registry'                          => array(
				'path'           => 'free-library/includes/core/class-free-library-source-registry.php',
				'anchor'         => 'Free_Library_Source_Registry',
				'operations'     => array( 'create', 'read', 'read_configuration', 'list', 'update' ),
				'actor_required' => true,
				'hard_delete'    => false,
				'descriptor'     => 'redacted',
				'transaction'    => array(
					'scope'                           => 'configuration_secret_and_source_revision_cas',
					'caller_owned_or_uncertain_state' => 'rejected_before_start',
					'idle_probe'                      => 'Free_Library_Transaction_State::is_active_false_only',
					'completion'                      => 'no_chain_no_release',
					'deferred_before_runtime_writer'  => 'original_driver_idle_and_committed_postimage_qualification_under_failed_or_throwing_commit_and_rollback',
				),
			),
			'catalogue_asset_resolver'                 => array(
				'path'                     => 'free-library/includes/core/class-free-library-catalogue-asset-resolver.php',
				'anchor'                   => 'Free_Library_Catalogue_Asset_Resolver',
				'operations'               => array( 'resolve', 'resolve_direct_source_delivery' ),
				'input'                    => 'catalogue_asset_binding_ref',
				'outputs'                  => array(
					'resolve'                        => array(
						'shape'          => 'resolved_catalogue_asset_binding',
						'trust_boundary' => 'internal_resolution',
					),
					'resolve_direct_source_delivery' => array(
						'shape'          => 'proof_authenticated_direct_source_target',
						'trust_boundary' => 'trusted_in_process_only',
						'transport'      => 'forbidden',
					),
				),
				'database_posture'         => 'one_prepared_read_only_snapshot',
				'schema_prerequisite'      => 'verified_v14',
				'legacy_delivery_fallback' => false,
			),
			'local_mount_connector'                    => array(
				'configuration_handler'  => array(
					'path'              => 'free-library/includes/core/class-free-library-local-mount-configuration-handler.php',
					'anchor'            => 'Free_Library_Local_Mount_Configuration_Handler',
					'payload_fields'    => array( 'mount_alias', 'folder' ),
					'filesystem_access' => false,
					'whole_root_form'   => 'mount_alias_only',
					'folder_form'       => 'mount_alias_and_relative_locator',
				),
				'allowlist'              => array(
					'path'                 => 'free-library/includes/core/class-free-library-local-mount-allowlist.php',
					'anchor'               => 'Free_Library_Local_Mount_Allowlist',
					'mapping'              => 'server_only_alias_to_absolute_posix_root',
					'symlinks'             => 'rejected',
					'cache_invalidation'   => 'exact_path_before_each_security_probe',
					'directory_resolution' => 'fresh_component_walk_containment_and_identity_recheck',
					'writes'               => false,
				),
				'roots_reader'           => array(
					'path'      => 'free-library/includes/core/class-free-library-source-roots-reader.php',
					'anchor'    => 'Free_Library_Source_Roots_Reader',
					'constant'  => 'CARLINA_LIBRARY_SOURCE_ROOTS',
					'refusals'  => array( 'invalid_alias', 'invalid_path', 'root_unavailable', 'overlaps_abspath', 'overlaps_wp_content', 'overlaps_protected_storage', 'nextcloud_data_directory' ),
					'markers'   => array( '.ncdata', '.ocdata' ),
				),
				'source'                 => array(
					'path'              => 'free-library/includes/core/class-free-library-local-mount-source.php',
					'anchor'            => 'Free_Library_Local_Mount_Source',
					'implements'        => 'Free_Library_Catalogue_Source',
					'capabilities'      => array( 'stat', 'read' ),
					'discovery'         => 'non_complete_sentinel_without_enumeration',
					'readiness'         => 'in_memory_probe_only',
					'policy_evaluation' => false,
					'folder_confined'   => 'stat_open_read_and_readiness_resolve_configured_folder',
				),
				'enumerator'             => array(
					'path'                         => 'free-library/includes/core/class-free-library-local-mount-scan-enumerator.php',
					'anchor'                       => 'Free_Library_Local_Mount_Scan_Enumerator',
					'traversal'                    => 'bounded_bytewise_depth_first_cursor_v2',
					'page_entries'                 => '1_to_100',
					'directory_entry_limit'        => 131072,
					'directory_visit_limit'        => 32,
					'cursor_frame_limit'           => 64,
					'output'                       => 'transport_free_observations_and_non_reversible_findings',
					'large_flat_directory_support' => 'separate_require_only_ready_spool_cursor_v3_consumer',
					'policy_evaluation'            => false,
					'base_folder'                  => 'optional_initial_cursor_frame_and_policy_fingerprint',
					'nextcloud_marker_policy'      => 'listing_checked_before_emission_one_nextcloud_data_directory_finding',
				),
				'spool_binding'          => array(
					'path'                  => 'free-library/includes/core/class-free-library-local-mount-spool-binding.php',
					'anchor'                => 'Free_Library_Local_Mount_Spool_Binding',
					'posture'               => 'pure_path_free_directory_and_identity_fingerprint_derivation',
					'filesystem_access'     => false,
					'runtime_instantiation' => 'none',
				),
				'ready_spool_enumerator' => array(
					'path'                  => 'free-library/includes/core/class-free-library-local-mount-ready-spool-scan-enumerator.php',
					'anchor'                => 'Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator',
					'traversal'             => 'single_directory_ready_spool_cursor_v3',
					'producer'              => 'linux_sqlite_find_v1_only',
					'page_entries'          => '1_to_100',
					'classification'        => 'php_stat_only_observations_and_non_reversible_findings',
					'checkpoint'            => 'atomic_scan_source_and_exact_ready_spool_authority',
					'ambiguous_replay'      => 'protected_expected_cursor_and_counts_then_store_exact_entry_set_proof',
					'spool_mutation'        => false,
					'runtime_instantiation' => 'none',
					'transport_writers'     => array(),
				),
				'discovery_handler'      => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-discovery-job-handler.php',
					'anchor'                => 'Free_Library_Source_Discovery_Job_Handler',
					'job_pair'              => 'source_discovery_v1',
					'budget'                => '15_seconds_or_memory_budget',
					'cursor_authority'      => 'session_current_cursor',
					'next_slice'            => 'max_attempts_5_idempotent_payload',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'analysis_handler'       => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-analysis-job-handler.php',
					'anchor'                => 'Free_Library_Source_Analysis_Job_Handler',
					'job_pair'              => 'source_analysis_v1',
					'budget'                => '15_seconds_or_memory_budget_after_at_least_one_file',
					'cursor_authority'      => 'last_object_id_over_the_stores_waiting_list',
					'next_slice'            => 'max_attempts_5_idempotent_payload',
					'interrupted_file'      => 'ends_its_slice_and_is_recorded_crashed_after_two_starts',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'catalogue_work_matcher' => array(
					'path'                  => 'free-library/includes/core/class-free-library-catalogue-work-matcher.php',
					'anchor'                => 'Free_Library_Catalogue_Work_Matcher',
					'access'                => 'read_only_items_authors_and_author_relationships',
					'visibility'            => 'unfiltered_matches_must_be_authorised_where_shown',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'matching_handler'       => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-matching-job-handler.php',
					'anchor'                => 'Free_Library_Source_Matching_Job_Handler',
					'job_pair'              => 'source_matching_v1',
					'budget'                => '15_seconds_or_memory_budget_after_at_least_one_page_of_folders',
					'cursor_authority'      => 'first_object_id_of_the_last_folder_over_the_stores_folders_waiting',
					'next_slice'            => 'max_attempts_5_idempotent_payload',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'lookup_rules' => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-lookup-rules.php',
					'anchor'                => 'Free_Library_Source_Lookup_Rules',
					'posture'               => 'pure_identifiers_agreement_and_fill_of_empty_or_file_name_values',
					'runtime_instantiation' => 'none',
				),
				'lookup_client' => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-lookup-client.php',
					'anchor'                => 'Free_Library_Source_Lookup_Client',
					'sends'                 => 'the_doi_or_isbn_alone',
					'services'              => 'doi_org_https_redirects_only_and_the_book_metadata_service',
					'pacing'                => 'at_least_one_second_between_requests_per_service_in_a_slice',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'lookup_store' => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-lookup-store.php',
					'anchor'                => 'Free_Library_Source_Lookup_Store',
					'table_writes'          => array( 'catalogue_sources', 'source_lookups', 'source_object_analyses' ),
					'switch'                => 'catalogue_sources_lookups_off_by_default_no_revision_or_generation_change',
					'runtime_instantiation' => 'lazy_source_composition_only',
				),
				'enrichment_handler' => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-enrichment-job-handler.php',
					'anchor'                => 'Free_Library_Source_Enrichment_Job_Handler',
					'job_pair'              => 'source_enrichment_v1',
					'budget'                => '15_seconds_or_memory_budget_after_at_least_one_work',
					'cursor_authority'      => 'last_proposal_passed_and_the_answers_kept',
					'next_slice'            => 'max_attempts_5_same_run_id',
					'busy_service'          => 'retry_after_honoured_by_the_job_and_the_transient_free_library_lookup_wait_<service>',
					'files_opened'          => 'none',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'reconciliation_store'   => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-reconciliation-store.php',
					'anchor'                => 'Free_Library_Source_Reconciliation_Store',
					'table_writes'          => array( 'source_objects' ),
					'transaction'           => 'marks_missing_under_the_source_row_lock_while_no_newer_scan_exists',
					'runtime_instantiation' => 'lazy_handler_factory_source_service_and_rest_only',
				),
				'reconciliation_handler' => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-reconciliation-job-handler.php',
					'anchor'                => 'Free_Library_Source_Reconciliation_Job_Handler',
					'job_pair'              => 'source_reconciliation_v1',
					'budget'                => '15_seconds_or_memory_budget_after_at_least_one_page',
					'cursor_authority'      => 'the_state_of_the_tables',
					'next_slice'            => 'max_attempts_5_new_run_id',
					'files_opened'          => 'none_presence_only',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'file_presence'          => array(
					'path'    => 'free-library/includes/core/class-free-library-source-file-presence.php',
					'anchor'  => 'Free_Library_Source_File_Presence',
					'posture' => 'present_absent_or_unreachable_following_no_link',
				),
				'apply_store'            => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-apply-store.php',
					'anchor'                => 'Free_Library_Source_Apply_Store',
					'table_writes'          => array( 'source_apply_reservations', 'source_proposals', 'source_object_analyses', 'item_versions' ),
					'transaction'           => 'one_owned_transaction_per_work_shared_with_the_item_write_and_links_guarded_by_a_savepoint',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'draft_service'          => array(
					'path'                  => 'free-library/includes/services/class-free-library-source-draft-service.php',
					'anchor'                => 'Free_Library_Source_Draft_Service',
					'access'                => 'as_the_deciding_account_after_checking_it_again',
					'notifications'         => 'none',
					'runtime_instantiation' => 'first_waiting_work_of_an_apply_slice_only',
				),
				'apply_handler'          => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-apply-job-handler.php',
					'anchor'                => 'Free_Library_Source_Apply_Job_Handler',
					'job_pair'              => 'source_apply_v1',
					'budget'                => '15_seconds_or_memory_budget_after_at_least_one_work',
					'cursor_authority'      => 'the_reservations_that_wait',
					'next_slice'            => 'max_attempts_5_new_run_id',
					'source_gate'           => 'runs_for_a_paused_source',
					'runtime_instantiation' => 'lazy_handler_factory_only',
				),
				'job_slice'              => array(
					'path'    => 'free-library/includes/core/trait-free-library-source-job.php',
					'anchor'  => 'Free_Library_Source_Job',
					'posture' => 'shared_source_resolution_budget_envelope_and_results',
				),
				'composition'            => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-composition.php',
					'anchor'                => 'Free_Library_Source_Composition',
					'runtime_instantiation' => 'lazy_cli_rest_and_runner_trigger_factories_only',
				),
				'source_service'         => array(
					'path'                  => 'free-library/includes/services/class-free-library-source-service.php',
					'anchor'                => 'Free_Library_Source_Service',
					'callers'               => 'wp_cli_sources_commands_and_rest_sources_routes',
					'check_then_write'      => 'add_and_scan_under_one_named_site_lock',
					'runtime_instantiation' => 'lazy_cli_command_and_rest_route_registration_only',
				),
				'runtime_instantiation'  => 'lazy_cli_rest_and_runner_trigger_composition_only',
				'handler_registration'   => 'source_discovery_v1_source_analysis_v1_source_matching_v1_source_apply_v1_source_reconciliation_v1_and_source_enrichment_v1_through_runner_trigger_handler_factories',
				'transport_writers'      => array(),
			),
			'protected_scan_state'                     => array(
				'schema_version'       => 14,
				'tables'               => array( 'source_scan_sessions', 'source_scan_entries' ),
				'locator_storage'      => 'varbinary_4096_exact_protected_bytes',
				'display_name_storage' => 'varbinary_764_lossless_v2_capacity_future_writer_255_bytes',
				'cursor_state'         => 'private_server_only_no_job_or_transport_projection',
				'scan_reference'       => 'restricted_opaque_scan_v1_reference_no_path_or_label',
				'page_atomicity'       => 'source_session_object_membership_transaction_with_exact_postcondition_and_separate_ready_spool_authority_operation',
				'later_page_repeat'    => 'zero_write_conflict_for_apply_page_and_accepted_second_sighting_for_discovery',
				'entry_identity'       => 'domain_separated_non_reversible_sha256',
				'entry_rows'           => 'only_new_changed_returning_or_finding_observations',
				'session_claim'        => 'one_active_source_per_source_keyed_in_the_activating_update_with_legacy_null_key_and_stale_baseline_refusal',
				'unchanged_sighting'   => 'batched_last_observed_update_without_an_entry_row',
				'double_sighting'      => 'accepted_finding_entry_without_a_second_observed_entry',
				'prepared_session_failure' => 'allowed_for_readiness_and_generation_refusal',
				'row_forms'            => array( 'observed_with_object', 'finding_without_object' ),
				'finding_reasons'      => array( 'invalid_utf8', 'locator_too_long', 'component_too_long', 'unsafe_locator', 'symlink', 'not_regular_file', 'unreadable', 'vanished', 'double_sighting', 'nextcloud_data_directory' ),
				'service'              => array(
					'path'                   => 'free-library/includes/core/class-free-library-source-scan-store.php',
					'anchor'                 => 'Free_Library_Source_Scan_Store',
					'implemented_operations' => array( 'create_session', 'inspect_session', 'load_cursor', 'apply_page', 'apply_discovery_page', 'apply_ready_spool_discovery_page', 'complete_session', 'fail_session', 'active_session', 'source_sessions', 'unseen_objects', 'review_status' ),
					'schema_prerequisite'    => 'verified_v14',
					'cursor_projection'      => 'private_in_process_only',
					'runtime_instantiation'  => 'none',
					'transport_writers'      => array(),
				),
				'session_writer'       => 'transport_free_source_scan_store_only',
				'observation_writer'   => 'transport_free_source_scan_store_only',
				'enumeration'          => 'detached_local_mount_cursor_v2_and_ready_spool_cursor_v3_only',
				'finding_writer'       => 'transport_free_source_scan_store_only',
			),
			'protected_version_links'                  => array(
				'schema_version'      => 14,
				'tables'              => array( 'source_version_links', 'source_link_events' ),
				'observation_tables'  => array( 'source_objects', 'source_scan_sessions' ),
				'posture'             => 'require_only_transport_free_link_and_append_only_event_boundary',
				'service'             => array(
					'path'                     => 'free-library/includes/core/class-free-library-source-link-store.php',
					'anchor'                   => 'Free_Library_Source_Link_Store',
					'implemented_operations'   => array( 'create', 'repoint', 'mark_missing', 'clear_missing', 'hold', 'accept_change', 'read_by_version', 'read', 'read_location', 'remove_for_versions', 'list_by_object', 'list_by_source_state', 'history' ),
					'schema_prerequisite'      => 'verified_v14',
					'transaction'              => 'one_owned_transaction_per_mutation_with_exact_revision_cas_create_joins_a_callers',
					'completion'               => 'no_chain_no_release_with_post_commit_readback',
					'event_history'            => 'append_only_one_event_per_mutation_with_consecutive_link_revision',
					'uncertain_rollback'       => 'refuse_further_transactions_and_report_rollback_unconfirmed',
					'link_removal'             => 'with_the_deleted_versions_in_their_transaction',
					'runtime_instantiation'    => 'lazy_linked_file_reads_version_deletion_and_apply_job_only',
					'transport_writers'        => array(),
				),
				'reader'              => array(
					'path'                  => 'free-library/includes/services/class-free-library-linked-file-service.php',
					'anchor'                => 'Free_Library_Linked_File_Service',
					'callers'               => 'reader_and_download_routes',
					'access'                => 'read_only_handle_after_the_route_access_check',
					'runtime_instantiation' => 'first_request_for_a_source_object_version_only',
				),
				'writer'              => 'transport_free_source_link_store_only',
			),
			'protected_source_folders'                 => array(
				'schema_version'     => 14,
				'tables'             => array( 'source_folders' ),
				'session_authority'  => 'source_scan_sessions',
				'posture'            => 'require_only_transport_free_staged_tag_and_mount_fence_boundary',
				'service'            => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-folder-store.php',
					'anchor'                => 'Free_Library_Source_Folder_Store',
					'implemented_operations' => array( 'stage', 'promote', 'should_list', 'mark_vanished' ),
					'schema_prerequisite'   => 'verified_v14',
					'transaction'           => 'one_owned_transaction_per_mutation_with_exact_revision_cas',
					'completion'            => 'no_chain_no_release_with_post_commit_readback',
					'tag_lifecycle'         => 'staged_during_scan_promoted_only_from_a_completed_session',
					'mount_fence'           => 'unreliable_mounts_fence_themselves_and_every_ancestor_at_any_depth_set_on_stage_recomputed_on_promote',
					'uncertain_rollback'    => 'refuse_further_transactions_and_report_rollback_unconfirmed',
					'runtime_instantiation' => 'none',
					'transport_writers'     => array(),
				),
				'writer'             => 'transport_free_source_folder_store_only',
			),
			'protected_object_analyses'                => array(
				'schema_version'     => 14,
				'tables'             => array( 'source_object_analyses' ),
				'observation_tables' => array( 'source_objects' ),
				'posture'            => 'transport_free_one_row_per_object_analysis_boundary',
				'service'            => array(
					'path'                   => 'free-library/includes/core/class-free-library-source-object-analysis-store.php',
					'anchor'                 => 'Free_Library_Source_Object_Analysis_Store',
					'implemented_operations' => array( 'pending', 'start', 'finish', 'counts' ),
					'schema_prerequisite'    => 'verified_v14',
					'transaction'            => 'one_owned_transaction_per_mutation_with_exact_revision_cas',
					'completion'             => 'no_chain_no_release_with_post_commit_readback',
					'uncertain_rollback'     => 'refuse_further_transactions_and_report_rollback_unconfirmed',
					'runtime_instantiation'  => 'lazy_cli_and_runner_trigger_composition_only',
					'transport_writers'      => array(),
				),
				'writer'             => 'transport_free_source_object_analysis_store_only',
			),
			'protected_source_covers'                  => array(
				'storage'   => 'protected_media_root_source_covers_per_table_prefix',
				'key'       => 'analysis_full_content_hash',
				'posture'   => 'derived_cache_rebuildable_from_sources_no_table_no_option',
				'service'   => array(
					'path'                   => 'free-library/includes/services/class-free-library-source-cover-store.php',
					'anchor'                 => 'Free_Library_Source_Cover_Store',
					'implemented_operations' => array( 'make', 'read', 'keep', 'sweep' ),
					'runtime_instantiation'  => 'analysis_and_cover_service_composition_and_daily_gc',
					'transport_writers'      => array(),
				),
				'writer'    => 'source_analysis_job_and_cover_service',
			),
			'protected_proposals'                      => array(
				'schema_version'     => 14,
				'tables'             => array( 'source_proposals', 'source_proposal_objects' ),
				'observation_tables' => array( 'source_objects', 'source_object_analyses', 'source_ignores', 'source_links', 'item_versions' ),
				'posture'            => 'transport_free_folder_proposals_boundary',
				'service'            => array(
					'path'                   => 'free-library/includes/core/class-free-library-source-proposal-store.php',
					'anchor'                 => 'Free_Library_Source_Proposal_Store',
					'implemented_operations' => array( 'flag_stale_folders', 'folders_to_group', 'load_folder', 'save_folder', 'arrange', 'counts' ),
					'analysis_flag_writes'   => 'needs_grouping_set_for_stale_folders_cleared_with_the_folders_proposals',
					'schema_prerequisite'    => 'verified_v14',
					'transaction'            => 'one_owned_transaction_per_folder_with_read_token_and_revision_cas',
					'completion'             => 'no_chain_no_release_with_checked_commit',
					'uncertain_rollback'     => 'refuse_further_transactions_and_report_rollback_unconfirmed',
					'runtime_instantiation'  => 'lazy_source_composition_only',
					'transport_writers'      => array(),
				),
				'review'             => array(
					'path'                   => 'free-library/includes/core/class-free-library-source-review-store.php',
					'anchor'                 => 'Free_Library_Source_Review_Store',
					'implemented_operations' => array( 'list_page', 'read', 'edit', 'decide' ),
					'table_writes'           => array( 'source_proposals', 'source_ignores', 'source_object_analyses', 'source_apply_reservations' ),
					'transaction'            => 'one_owned_transaction_per_edit_or_decision_chunk_with_revision_cas',
				),
				'writer'             => 'transport_free_source_proposal_and_review_stores_only',
			),
			'protected_analysis_evidence'              => array(
				'schema_version'        => 14,
				'tables'                => array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates' ),
				'posture'               => 'require_only_transport_free_immutable_evidence_boundary',
				'contract'              => array(
					'path'                 => 'free-library/includes/core/class-free-library-source-analysis-evidence-contract.php',
					'anchor'               => 'Free_Library_Source_Analysis_Evidence_Contract',
					'schema_version'       => 1,
					'sniffed_byte_ceiling' => 1048576,
					'content_fingerprint'  => 'optional_externally_keyed_installation_blinded_hmac_sha256_only',
					'posture'              => 'pure_validation_and_domain_separated_fingerprints',
				),
				'service'               => array(
					'path'                   => 'free-library/includes/core/class-free-library-source-scan-analysis-store.php',
					'anchor'                 => 'Free_Library_Source_Scan_Analysis_Store',
					'write_gate'             => 'original_driver_idle_and_committed_postimage_qualification_under_failed_or_throwing_commit_and_rollback_before_runtime_registration',
					'implemented_operations' => array( 'record', 'inspect', 'load_local_analysis_target', 'review_status' ),
					'authority'              => 'exact_canonical_completed_scan_cursor_and_revision_current_source_observed_entry_and_object_revision',
					'idempotency'            => 'immutable_exact_replay_or_zero_write_conflict',
					'duplicate_scope'        => 'private_same_scan_blinded_exact_match_bounded_to_100_peers',
					'projection'             => 'redacted_analysis_and_counts_only_plus_trusted_in_process_local_target_never_transport_projected',
				),
				'writer'                => 'transport_free_source_scan_analysis_store_only',
				'analyzer'              => array(
					'path'          => 'free-library/includes/core/class-free-library-local-mount-source-analyzer.php',
					'anchor'        => 'Free_Library_Local_Mount_Source_Analyzer',
					'posture'       => 'require_only_caller_path_free_bounded_local_reader',
					'signature_set' => array( 'pdf_v1', 'epub_ocf_prefix_v1', 'zip_archive_prefix_v1' ),
					'limits'        => 'one_mib_prefix_64_kib_chunks_512_mib_full_pdf_hmac_120_second_cooperative_monotonic_budget',
					'drift_proof'   => 'allowlist_descriptor_and_exact_recorded_stat_before_and_after_read',
				),
				'key_provider'          => array(
					'path'    => 'free-library/includes/core/interface-free-library-source-analysis-content-key-provider.php',
					'anchor'  => 'Free_Library_Source_Analysis_Content_Key_Provider',
					'posture' => 'passive_external_32_byte_installation_hmac_key_only',
				),
				'runtime_instantiation' => 'none',
				'transport_writers'     => array(),
				'filesystem_access'     => 'bounded_read_only_local_analyzer_and_import_reader',
				'network_access'        => false,
			),
			'protected_import_review_intent'           => array(
				'schema_version'        => 1,
				'source_schema_version' => 7,
				'contract'              => array(
					'path'              => 'free-library/includes/core/class-free-library-source-import-review-contract.php',
					'anchor'            => 'Free_Library_Source_Import_Review_Contract',
					'entry_limit'       => 100,
					'dispositions'      => array( 'defer', 'eligible_for_import' ),
					'import_strategies' => array( 'bind_source_object', 'copy_to_managed_blob' ),
					'fingerprint'       => 'domain_separated_canonical_review_intent',
				),
				'posture'               => 'pure_require_only_path_free_review_declaration',
				'duplicate_evidence'    => 'informational_private_review_only_never_automatic_authority',
				'runtime_instantiation' => 'none',
				'persistence'           => false,
				'catalogue_writes'      => false,
				'transport_writers'     => array(),
			),
			'protected_import_review_foundation'       => array(
				'schema_version'        => 7,
				'tables'                => array( 'source_import_reviews', 'source_import_review_entries' ),
				'physical_entry_table'  => 'free_library_source_import_entries',
				'posture'               => 'explicit_maintenance_schema_with_transport_free_journal',
				'identity'              => 'reusable_intent_fingerprint_unique_server_snapshot_fingerprint',
				'lifecycle'             => 'immutable_reviewed_revision_one',
				'runtime_instantiation' => 'none',
				'writer'                => 'protected_import_review_journal_only',
				'catalogue_writes'      => false,
				'transport_writers'     => array(),
			),
			'protected_import_review_journal'          => array(
				'schema_version'                  => 1,
				'source_schema_version'           => 7,
				'runtime_schema_prerequisite'     => 'verified_v14',
				'contract'                        => array(
					'path'         => 'free-library/includes/core/class-free-library-source-import-review-journal-contract.php',
					'anchor'       => 'Free_Library_Source_Import_Review_Journal_Contract',
					'entry_limit'  => 100,
					'lifecycle'    => 'immutable_reviewed_revision_one',
					'fingerprints' => 'domain_separated_entry_and_server_snapshot',
				),
				'application_authority_contract'  => array(
					'path'        => 'free-library/includes/core/class-free-library-source-import-review-authority-contract.php',
					'anchor'      => 'Free_Library_Source_Import_Review_Authority_Contract',
					'transaction' => 'caller_owned_shared_wpdb_transaction_required',
					'projection'  => 'internal_only_path_free_and_digest_free',
					'strategies'  => array( 'bind_source_object', 'copy_to_managed_blob' ),
				),
				'direct_probe_authority_contract' => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-import-direct-probe-authority-contract.php',
					'anchor'                => 'Free_Library_Source_Import_Direct_Probe_Authority_Contract',
					'projection'            => 'trusted_in_process_only_locator_plus_expected_size_and_etag',
					'legacy_authority'      => 'complete_path_free_load_for_application_result_reused_without_relaxation',
					'source_type'           => 'local_mount',
					'observation'           => 'exact_allowlisted_locator_identity_size_and_etag',
					'runtime_instantiation' => 'none',
					'io'                    => false,
					'persistence'           => false,
					'transport_writers'     => array(),
				),
				'journal'                         => array(
					'path'                        => 'free-library/includes/core/class-free-library-source-import-review-journal.php',
					'anchor'                      => 'Free_Library_Source_Import_Review_Journal',
					'write_gate'                  => 'original_driver_idle_and_committed_postimage_qualification_under_failed_or_throwing_commit_and_rollback_before_runtime_registration',
					'commands'                    => array( 'create', 'inspect', 'load_for_application', 'load_direct_probe_authority' ),
					'authority'                   => 'exact_completed_scan_current_source_selected_observation_and_analysis_reproof_plus_full_locked_review_snapshot',
					'load_for_application'        => 'unchanged_complete_path_free_application_authority',
					'load_direct_probe_authority' => 'separate_trusted_in_process_locator_size_etag_probe_with_caller_transaction_boundary',
					'replay'                      => 'unique_exact_server_snapshot_only',
					'statuses'                    => array( 'current', 'incomplete', 'stale', 'duplicate_review_required', 'unsupported_analysis' ),
				),
				'posture'                         => 'require_only_transport_free_protected_persistence',
				'runtime_instantiation'           => 'none',
				'catalogue_writes'                => false,
				'transport_writers'               => array(),
			),
			'protected_import_application_intent'      => array(
				'schema_version'        => 1,
				'source_schema_version' => 7,
				'contract'              => array(
					'path'            => 'free-library/includes/core/class-free-library-source-import-application-contract.php',
					'anchor'          => 'Free_Library_Source_Import_Application_Contract',
					'review_revision' => 1,
					'target'          => 'one_existing_item_and_version',
					'strategies'      => array(
						'copy_to_managed_blob' => 'currently_executable',
						'bind_source_object'   => 'internally_executable',
					),
					'fingerprint'     => 'domain_separated_canonical_application_intent',
				),
				'posture'               => 'pure_require_only_path_free_application_declaration',
				'runtime_instantiation' => 'none',
				'persistence'           => false,
				'policy_authority'      => false,
				'source_byte_access'    => false,
				'catalogue_writes'      => false,
				'transport_writers'     => array(),
			),
			'protected_import_application_foundation'  => array(
				'schema_version'        => 8,
				'tables'                => array( 'source_import_applications' ),
				'physical_table'        => 'free_library_source_import_application',
				'posture'               => 'explicit_maintenance_empty_application_operation_foundation',
				'identity'              => 'unique_application_uuid_and_canonical_intent_fingerprint',
				'target'                => 'one_review_entry_one_existing_item_version_one_explicit_actor',
				'storage_pin'           => 'configured_alias_kind_and_server_derived_identity_fingerprint_only',
				'known_relations'       => 'nullable_managed_blob_and_unique_binding_uuid',
				'runtime_instantiation' => 'none',
				'writer'                => 'protected_import_application_journal_only',
				'catalogue_writes'      => false,
				'transport_writers'     => array(),
			),
			'protected_import_application_authorities' => array(
				'schema_version'               => 1,
				'policy_contract'              => array(
					'path'             => 'free-library/includes/core/class-free-library-catalogue-import-policy-contract.php',
					'anchor'           => 'Free_Library_Catalogue_Import_Policy_Contract',
					'operation'        => 'catalogue.import.apply',
					'principal'        => 'explicit_positive_wp_user',
					'subject'          => 'exact_existing_item_and_version',
					'projection_kinds' => array( 'standalone', 'linked' ),
					'fingerprint'      => 'domain_separated_complete_decision_material',
				),
				'blob_store_registry'          => array(
					'path'             => 'free-library/includes/core/class-free-library-blob-store-registry.php',
					'anchor'           => 'Free_Library_Blob_Store_Registry',
					'store_kind'       => 'local_private',
					'identity_pin'     => 'domain_separated_alias_kind_and_server_store_id',
					'result_redaction' => 'raw_store_id_and_label_not_projected',
				),
				'direct_source_admission'      => array(
					'contract_path'   => 'free-library/includes/core/class-free-library-direct-source-admission-contract.php',
					'contract_anchor' => 'Free_Library_Direct_Source_Admission_Contract',
					'registry_path'   => 'free-library/includes/core/class-free-library-direct-source-registry.php',
					'registry_anchor' => 'Free_Library_Direct_Source_Registry',
					'source_type'     => 'local_mount',
					'identity_pin'    => 'exact_source_uuid_type_configuration_generation_and_domain_separated_admission_fingerprint',
					'ownership'       => 'externally_owned_operator_retained_read_only_direct_delivery_without_library_delete_authority',
					'resolution'      => 'one_exact_descriptor_call_without_stat_read_discovery_policy_or_persistence',
				),
				'direct_source_delivery_proof' => array(
					'contract_path'        => 'free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php',
					'contract_anchor'      => 'Free_Library_Direct_Source_Delivery_Proof_Contract',
					'store_path'           => 'free-library/includes/core/class-free-library-direct-source-delivery-proof-store.php',
					'store_anchor'         => 'Free_Library_Direct_Source_Delivery_Proof_Store',
					'table'                => 'direct_source_delivery_proofs',
					'operations'           => array( 'record', 'authenticate' ),
					'identity_pin'         => 'exact_v1_binding_source_object_generation_observation_size_etag_admission_and_actor',
					'transaction'          => 'caller_owned_active_wpdb_transaction_only',
					'composition_identity' => 'exact_shared_wpdb_connection_and_normalized_table_namespace_required_by_application_journal',
					'replay'               => 'record_may_insert_only_before_application_terminalization_authenticate_is_zero_write_and_missing_proof_conflicts',
					'resolver'             => 'separate_trusted_in_process_direct_source_operation_without_source_or_policy_io',
				),
				'posture'                      => 'require_only_server_composition_without_policy_evaluation_or_blob_mutation',
				'runtime_instantiation'        => 'none',
				'persistence'                  => 'direct_source_delivery_proof_only',
				'catalogue_writes'             => false,
				'transport_writers'            => array(),
			),
			'source_retention_review'                  => array(
				'schema_version'        => 1,
				'source_schema_version' => 9,
				'contract'              => array(
					'path'         => 'free-library/includes/core/class-free-library-source-retention-review-contract.php',
					'anchor'       => 'Free_Library_Source_Retention_Review_Contract',
					'fact_kinds'   => array( 'source_disabled', 'source_registration_absent', 'stale_generation', 'connector_unavailable', 'object_not_found', 'observation_conflict', 'scan_omission_review_only' ),
					'dispositions' => array( 'retain', 'acknowledge_unavailable', 'quarantine_binding' ),
					'fingerprints' => 'separate_domain_separated_evidence_and_review_intent',
				),
				'posture'               => 'pure_require_only_path_free_transport_free_retain_by_default_review_declaration',
				'subject'               => 'exact_opaque_source_object_binding_reference_with_generation_and_observation_revision',
				'object_not_found'      => 'authoritative_absence_evidence_only_never_deletion_permission',
				'scan_omission'         => 'review_only_never_absence_or_deletion_authority',
				'runtime_instantiation' => 'none',
				'persistence'           => false,
				'policy_authority'      => false,
				'confirmation'          => false,
				'execution'             => false,
				'transport_writers'     => array(),
			),
			'source_retention_journal'                 => array(
				'schema_version'                    => 1,
				'source_schema_version'             => 10,
				'operational_source_schema_version' => 14,
				'contract'                          => array(
					'path'           => 'free-library/includes/core/class-free-library-source-retention-journal-contract.php',
					'anchor'         => 'Free_Library_Source_Retention_Journal_Contract',
					'request'        => 'exact_binding_reference_only_caller_cannot_select_fact',
					'review_request' => 'exact_pure_review_intent_with_server_derived_fingerprint_and_positive_bound_actor',
					'result'         => 'distinct_redacted_fact_and_review_envelopes_without_database_ids_authority_or_action_material',
				),
				'local_stat_contract'               => array(
					'path'      => 'free-library/includes/core/class-free-library-source-retention-local-stat-contract.php',
					'anchor'    => 'Free_Library_Source_Retention_Local_Stat_Contract',
					'authority' => 'trusted_in_process_locator_bearing_domain_separated_exact_snapshot',
					'receipt'   => 'domain_separated_path_free_not_found_unavailable_or_observed',
				),
				'quarantine_contract'               => array(
					'path'             => 'free-library/includes/core/class-free-library-source-retention-quarantine-contract.php',
					'anchor'           => 'Free_Library_Source_Retention_Quarantine_Contract',
					'command'          => 'exact_opening_binding_review_actor_and_opaque_confirmation_reference',
					'authorities'      => array( 'canonical_policy_service.source_binding_quarantine', 'source_retention_confirmation_authority.source_binding_quarantine' ),
					'provider_receipt' => 'action_bound_domain_separated_path_free_not_found_unavailable_or_observed',
					'result'           => 'redacted_case_binding_review_policy_and_confirmation_fingerprints_only',
				),
				'journal'                           => array(
					'path'                    => 'free-library/includes/core/class-free-library-source-retention-journal.php',
					'anchor'                  => 'Free_Library_Source_Retention_Journal',
					'write_gate'              => 'original_driver_idle_and_committed_postimage_qualification_under_failed_or_throwing_commit_and_rollback_before_runtime_registration',
					'operations'              => array( 'record_database_fact', 'load_local_stat_authority', 'finalize_local_stat_fact', 'append_review_intent', 'load_quarantine_authority', 'finalize_quarantine' ),
					'database_classification' => array( 'source_registration_absent', 'source_disabled', 'stale_generation', 'connector_unavailable', 'observation_conflict' ),
					'provider_classification' => array( 'object_not_found', 'connector_unavailable', 'observation_conflict' ),
					'transaction'             => 'binding_scoped_zero_timeout_lock_and_own_idle_session_transaction_with_exact_atomic_binding_case_quarantine_cas_and_readback',
					'review_authority'        => 'exact_open_case_and_immutable_evidence_authenticated_against_the_current_active_binding_object_generation_and_observation_snapshot_without_fact_reclassification',
					'review_replay'           => 'immutable_intent_fingerprint_collision_requires_exact_case_evidence_binding_actor_disposition_and_created_at_readback',
					'quarantine_authority'    => 'current_reviewed_fact_then_explicit_principal_policy_then_separate_action_confirmation',
					'quarantine_replay'       => 'exact_durable_quarantined_binding_case_pair_without_provider_policy_or_confirmation_reinvocation',
					'persistence'             => array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ),
				),
				'local_stat_composer'               => array(
					'path'                 => 'free-library/includes/core/class-free-library-source-retention-local-stat-composer.php',
					'anchor'               => 'Free_Library_Source_Retention_Local_Stat_Composer',
					'provider_io'          => 'exactly_one_registry_resolved_stat_outside_sql',
					'source_bytes'         => 'zero_open_or_read',
					'runtime_construction' => false,
				),
				'quarantine_composer'               => array(
					'path'                 => 'free-library/includes/core/class-free-library-source-retention-quarantine-composer.php',
					'anchor'               => 'Free_Library_Source_Retention_Quarantine_Composer',
					'provider_io'          => 'exactly_one_action_bound_registry_resolved_stat_outside_sql_when_database_precedence_has_no_fact',
					'source_bytes'         => 'zero_open_or_read',
					'runtime_construction' => false,
				),
				'posture'                           => 'require_only_fact_and_review_history_plus_separately_authorized_reversible_exact_binding_quarantine',
				'runtime_instantiation'             => 'none',
				'review_writes'                     => true,
				'policy_authority'                  => 'optional_injected_explicit_principal_action_dependency',
				'confirmation'                      => 'optional_injected_separate_action_bound_dependency',
				'execution'                         => 'active_to_quarantined_binding_revision_plus_one_and_open_case_revision_one_to_quarantined_revision_two_only',
				'transport_writers'                 => array(),
			),
			'managed_blob_cleanup_request'             => array(
				'schema_version'        => 1,
				'source_schema_version' => 14,
				'contract'              => array(
					'path'         => 'free-library/includes/core/class-free-library-managed-blob-cleanup-request-contract.php',
					'anchor'       => 'Free_Library_Managed_Blob_Cleanup_Request_Contract',
					'intent'       => 'exact_blob_uuid_revision_and_positive_actor_only',
					'fingerprints' => array( 'request_intent', 'blob_snapshot', 'reference_audit', 'durable_request' ),
				),
				'journal'               => array(
					'path'             => 'free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php',
					'anchor'           => 'Free_Library_Managed_Blob_Cleanup_Request_Journal',
					'write_gate'       => 'original_driver_idle_and_committed_postimage_qualification_under_failed_or_throwing_commit_and_rollback_before_runtime_registration',
					'operations'       => array( 'request_cleanup', 'request' ),
					'transaction'      => 'blob_scoped_zero_timeout_lock_and_owned_idle_session_transaction',
					'eligible_blob'    => 'exact_local_private_available_or_quarantined_revision_two',
					'reference_guards' => array( 'catalogue_asset_bindings.managed_blob_uuid', 'source_import_applications.managed_blob_uuid', 'any_reserved_blob_cleanup_job_row' ),
					'replay'           => 'exact_immutable_requested_revision_one_without_current_blob_or_reference_reaudit',
					'persistence'      => 'managed_blob_cleanup_requests_only',
				),
				'posture'               => 'require_only_transport_free_non_executing_cleanup_request',
				'runtime_instantiation' => 'none',
				'provider_io'           => false,
				'blob_transition'       => false,
				'job_enqueue'           => false,
				'physical_cleanup'      => false,
				'transport_writers'     => array(),
			),
			'protected_import_application_journal'     => array(
				'schema_version'            => 1,
				'source_schema_version'     => 9,
				'contract'                  => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-import-application-journal-contract.php',
					'anchor'                => 'Free_Library_Source_Import_Application_Journal_Contract',
					'application_reference' => 'restricted_lowercase_v4_uuid',
					'lifecycle'             => 'managed_prepared_copying_blob_ready_applied_revisions_one_through_four_or_direct_prepared_revision_one_applied_revision_two',
					'projection'            => 'redacted_application_reference_state_strategy_and_timestamps',
				),
				'execution_contract'        => array(
					'path'     => 'free-library/includes/core/class-free-library-source-import-application-execution-contract.php',
					'anchor'   => 'Free_Library_Source_Import_Application_Execution_Contract',
					'commands' => array( 'begin_copy', 'record_blob_ready', 'finalize_binding' ),
				),
				'direct_execution_contract' => array(
					'path'                  => 'free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php',
					'anchor'                => 'Free_Library_Direct_Source_Import_Application_Execution_Contract',
					'commands'              => array( 'prepare', 'probe_authority', 'finalization_receipt' ),
					'posture'               => 'pure_require_only_internal_trusted_execution',
					'transport_safe'        => false,
					'io'                    => false,
					'persistence'           => false,
					'policy_authority'      => false,
					'delivery_authority'    => false,
					'runtime_instantiation' => 'none',
				),
				'journal'                   => array(
					'path'                  => 'free-library/includes/core/class-free-library-source-import-application-journal.php',
					'anchor'                => 'Free_Library_Source_Import_Application_Journal',
					'write_gate'            => 'original_driver_idle_and_committed_postimage_qualification_under_failed_or_throwing_commit_and_rollback_before_runtime_registration',
					'commands'              => array( 'prepare', 'inspect', 'resume', 'begin_copy', 'load_copy_authority', 'record_blob_ready', 'finalize_binding', 'prepare_direct', 'load_direct_probe_authority', 'finalize_direct_binding' ),
					'transaction'           => 'journal_owned_advisory_lock_and_sql_transaction_with_shared_review_authority_loader',
					'authority'             => 'current_review_source_observation_analysis_target_projection_policy_store_and_binding_absence_reproof',
					'strategy'              => 'copy_to_managed_blob_and_internal_bind_source_object_without_runtime_registration',
					'replay'                => 'exact_predecessor_or_terminal_row_after_full_fresh_authority_and_binding_reproof',
					'direct_strategy'       => 'bind_source_object_only',
					'direct_lifecycle'      => 'prepared_revision_one_to_applied_revision_two',
					'direct_proof_store'    => 'optional_caller_supplied_immutable_proof_store_with_exact_shared_connection_and_namespace',
					'direct_authority'      => 'trusted_in_process_review_probe_with_exact_source_admission_and_observation_reproof',
					'direct_probe'          => 'locator_size_and_etag_only_internal_projection',
					'direct_replay_probe'   => 'prepared_revision_one_and_applied_revision_two_accept_the_same_predecessor_request_for_fresh_external_stat',
					'direct_transaction'    => 'journal_owned_advisory_lock_and_sql_transaction_with_caller_owned_proof_savepoint',
					'direct_source_io'      => false,
					'direct_registry_io'    => false,
					'runtime_instantiation' => 'none',
				),
				'direct_composer'           => array(
					'path'                  => 'free-library/includes/core/class-free-library-direct-source-import-application-composer.php',
					'anchor'                => 'Free_Library_Direct_Source_Import_Application_Composer',
					'ordering'              => 'registry_resolve_then_prepare_then_probe_then_registry_reresolve_then_single_stat_then_finalize',
					'authority'             => 'exact_complete_admission_and_journal_derived_source_object_observation',
					'replay'                => 'applied_revision_two_repeats_registry_probe_and_stat_before_terminal_authentication',
					'source_io'             => 'one_stat_only',
					'source_byte_access'    => false,
					'policy_authority'      => false,
					'runtime_instantiation' => 'none',
				),
				'posture'                   => 'require_only_transport_free_application_lifecycle_and_atomic_binding_persistence',
				'runtime_instantiation'     => 'none',
				'source_byte_access'        => false,
				'blob_mutations'            => false,
				'binding_writes'            => 'canonical_managed_blob_or_direct_source_object_binding_only_inside_strategy_owned_finalization',
				'catalogue_writes'          => 'catalogue_asset_binding_only',
				'transport_writers'         => array(),
			),
			'local_mount_import_reader'                => array(
				'schema_version'           => 1,
				'path'                     => 'free-library/includes/core/class-free-library-local-mount-import-reader.php',
				'anchor'                   => 'Free_Library_Local_Mount_Import_Reader',
				'posture'                  => 'require_only_internal_trusted_two_pass_reader',
				'input'                    => 'protected_scan_ref_and_entry_fingerprint_only',
				'passes'                   => array( 'full_prehash', 'fresh_reproved_consumer_stream' ),
				'receipt'                  => 'in_process_path_free_application_idempotency_free_five_minute_monotonic_ttl_max_eight',
				'limits'                   => 'two_gibibyte_file_64_kib_chunks_120_second_cooperative_budget',
				'consumer_acknowledgement' => 'exact_size_and_raw_sha256_no_provider_result_projection',
				'runtime_instantiation'    => 'none',
				'transport_writers'        => array(),
			),
			'local_managed_copy_handler'               => array(
				'schema_version'            => 1,
				'path'                      => 'free-library/includes/core/class-free-library-source-import-managed-copy-handler.php',
				'anchor'                    => 'Free_Library_Source_Import_Managed_Copy_Handler',
				'posture'                   => 'require_only_internal_trusted_source_blob_application_composition',
				'input'                     => 'application_ref_expected_revision_and_out_of_band_authenticated_actor_only',
				'authority'                 => 'journal_derived_scan_entry_source_generation_store_and_application_fingerprint_reproved_after_prehash_before_put',
				'ordering'                  => 'prepare_copying_then_two_pass_source_then_put_stat_blob_ready_restat_and_atomic_binding',
				'idempotency'               => 'canonical_application_fingerprint_only',
				'recovery'                  => 'application_fingerprint_rediscovery_survives_current_authority_drift_but_grants_only_redacted_stat_without_source_provider_transition_or_binding_authority',
				'recovery_capability'       => 'opaque_managed_blob_stat_probe_without_put_read_or_delete_methods',
				'sql_boundary'              => 'no_transaction_spans_source_or_blob_io',
				'legacy_catalogue_mutation' => false,
				'runtime_instantiation'     => 'none',
				'transport_writers'         => array(),
			),
			'protected_ordered_spool_foundation'       => array(
				'schema_version'             => 14,
				'tables'                     => array( 'source_scan_spools', 'source_scan_spool_entries' ),
				'entry_name_storage'         => 'private_varbinary_4096_single_component_not_indexed_or_projected',
				'ordering'                   => 'linux_sqlite_find_producer_assigned_consecutive_ordinal_bytewise_name_order',
				'quotas'                     => 'deployment_and_command_bounded_entry_byte_name_step_time_stream_and_private_disk',
				'producer_protocol'          => array(
					'path'    => 'free-library/includes/core/interface-free-library-ordered-spool-producer.php',
					'anchor'  => 'Free_Library_Ordered_Spool_Producer',
					'methods' => array( 'descriptor', 'readiness', 'advance', 'release' ),
					'posture' => 'passive_declaration_only',
				),
				'producer_contract'          => array(
					'path'           => 'free-library/includes/core/class-free-library-ordered-spool-producer-contract.php',
					'anchor'         => 'Free_Library_Ordered_Spool_Producer_Contract',
					'schema_version' => 1,
					'validators'     => array( 'validate_descriptor', 'validate_advance_command', 'validate_release_command', 'validate_result' ),
					'posture'        => 'pure_validation_only',
				),
				'private_sqlite_state'       => array(
					'path'                  => 'free-library/includes/core/class-free-library-private-sqlite-spool-state.php',
					'anchor'                => 'Free_Library_Private_Sqlite_Spool_State',
					'schema_version'        => 1,
					'sqlite_user_version'   => 2,
					'posture'               => 'require_only_transport_free_private_scratch_state',
					'private_root'          => 'preexisting_local_owner_only_uuid_children',
					'sqlite'                => 'rollback_delete_synchronous_extra_blob_without_rowid_keyset_cas',
					'trusted_composition'   => 'exact_cas_internal_snapshot_and_ingestion_sequence_replay',
					'readiness'             => 'read_only_exact_capability_root_exclusion_and_local_filesystem_proof',
					'missing_layout'        => 'not_found_without_child_lock_database_or_mutation',
					'runtime_instantiation' => 'none',
					'transport_writers'     => array(),
				),
				'gnu_find_listing_runner'    => array(
					'path'                  => 'free-library/includes/core/class-free-library-gnu-find-listing-runner.php',
					'anchor'                => 'Free_Library_Gnu_Find_Listing_Runner',
					'contract_version'      => 1,
					'posture'               => 'require_only_bounded_process_supervisor',
					'command'               => 'fixed_argument_array_no_shell_no_path_lookup',
					'streams'               => 'concurrent_nonblocking_nul_stdout_redacted_stderr_with_suspended_trusted_batch_and_final_deadline_handoff',
					'runtime_instantiation' => 'none',
					'transport_writers'     => array(),
				),
				'linux_sqlite_find_producer' => array(
					'path'                      => 'free-library/includes/core/class-free-library-linux-sqlite-find-producer.php',
					'anchor'                    => 'Free_Library_Linux_Sqlite_Find_Producer',
					'producer_kind'             => 'linux_sqlite_find',
					'producer_contract_version' => 1,
					'posture'                   => 'require_only_transport_free_detached_orchestration',
					'replay'                    => 'caller_published_private_cas_and_exact_canonical_store_readback',
					'trust'                     => 'pinned_executable_allowlisted_read_only_source_and_local_private_scratch',
					'runtime_instantiation'     => 'none',
					'transport_writers'         => array(),
				),
				'cursor_v3_enumerator'       => array(
					'path'                  => 'free-library/includes/core/class-free-library-local-mount-ready-spool-scan-enumerator.php',
					'anchor'                => 'Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator',
					'scope'                 => 'single_allowlisted_directory_only',
					'cursor_binding'        => 'unbound_session_then_atomic_exact_ready_spool_binding',
					'classification'        => 'php_owned_no_directory_listing_no_recursion_no_file_open',
					'ambiguous_replay'      => 'immediately_following_revision_exact_cursor_counts_actor_and_membership_proof',
					'spool_lifecycle'       => 'read_only_load_page_only',
					'runtime_instantiation' => 'none',
					'transport_writers'     => array(),
				),
				'writer'                     => 'detached_linux_sqlite_find_producer_require_only',
				'producer'                   => 'linux_sqlite_find_declaration_only',
				'process_execution'          => 'declaration_only_no_runtime_execution',
				'runtime_instantiation'      => 'none',
				'transport_writers'          => array(),
			),
			'ordered_spool_store'                      => array(
				'path'                               => 'free-library/includes/core/class-free-library-source-scan-spool-store.php',
				'anchor'                             => 'Free_Library_Source_Scan_Spool_Store',
				'operations'                         => array( 'create', 'inspect', 'prepare_manifest', 'declare_manifest', 'append_ordered_batch', 'mark_ready', 'load_page', 'prepare_cleanup', 'terminalize', 'cleanup' ),
				'schema_prerequisite'                => 'verified_v14',
				'envelope'                           => 'schema_version_state_spool_page_optional_manifest_seed_reason_code',
				'manifest_seed'                      => 'zero_write_authority_bound_quota_bound_initial_sequence_and_echoed_totals_with_exact_spool_envelope',
				'states'                             => array( 'ok', 'failed', 'unavailable', 'conflict' ),
				'reasons'                            => array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'quota_exceeded', 'transient_failure' ),
				'ordering'                           => 'producer_assigned_consecutive_ordinals_and_strict_binary_name_order',
				'entry_fingerprint'                  => 'domain_separated_spool_uuid_length_and_private_binary_name',
				'sequence_chain'                     => 'domain_separated_ordinal_previous_sequence_and_entry_fingerprint',
				'cleanup'                            => 'bounded_lowest_contiguous_receipt_and_revision_cas',
				'cursor_v3_terminal_pin'             => 'prepared_or_active_unbound_or_same_spool_until_separate_session_completion',
				'runtime_instantiation'              => 'none',
				'transport_writers'                  => array(),
				'filesystem_process_provider_access' => false,
				'cursor_v3_composition'              => false,
			),
			'local_private_blob_store'                 => array(
				'path'                  => 'free-library/includes/core/class-free-library-local-private-blob-store.php',
				'anchor'                => 'Free_Library_Local_Private_Blob_Store',
				'implements'            => 'Free_Library_Blob_Store',
				'capabilities'          => array( 'put', 'stat', 'read' ),
				'schema_prerequisite'   => 'verified_v14',
				'root'                  => 'exclusive_server_only_private_posix_no_group_or_other_outside_public_roots',
				'path_validation'       => 'fresh_generated_component_rewalk_before_and_after_use',
				'publication'           => 'same_filesystem_non_replacing_hard_link',
				'lifecycle'             => array( 'pending_to_available', 'pending_to_quarantined' ),
				'deletion'              => 'deferred_finite_unavailable',
				'runtime_instantiation' => 'none',
				'transport_writers'     => array(),
			),
			'local_private_delivery_service'           => array(
				'path'                  => 'free-library/includes/core/class-free-library-local-private-delivery-service.php',
				'anchor'                => 'Free_Library_Local_Private_Delivery_Service',
				'implements'            => 'Free_Library_Delivery_Service',
				'binding_resolution'    => 'authoritative_before_policy_match',
				'policy_authority'      => 'canonical_policy_service.item_access',
				'asset_boundary'        => 'available_local_private_managed_blob_only',
				'strategy'              => 'application_stream_only',
				'policy_evaluation'     => false,
				'persistence'           => false,
				'runtime_instantiation' => 'none',
				'transport_writers'     => array(),
			),
			'local_mount_direct_delivery_service'      => array(
				'path'                   => 'free-library/includes/core/class-free-library-local-mount-direct-delivery-service.php',
				'anchor'                 => 'Free_Library_Local_Mount_Direct_Delivery_Service',
				'implements'             => 'Free_Library_Delivery_Service',
				'source_type'            => 'local_mount',
				'binding_resolution'     => 'catalogue_asset_resolver.resolve_direct_source_delivery',
				'policy_authority'       => 'canonical_policy_service.item_access',
				'ordering'               => 'resolver_then_policy_then_registry_resolve_then_stat_then_open_read',
				'authority'              => 'exact_source_generation_and_proof_size_etag_equality',
				'handle_lifecycle'       => 'close_on_every_rejected_or_failed_path_and_caller_owned_on_success',
				'strategy'               => 'application_stream_only',
				'policy_evaluation'      => false,
				'persistence'            => false,
				'route_registration'     => false,
				'job_registration'       => false,
				'handler_registration'   => false,
				'legacy_delivery_switch' => false,
				'runtime_instantiation'  => 'none',
				'transport_writers'      => array(),
			),
			'durable_job_handler_registry'             => array(
				'path'               => 'free-library/includes/core/class-free-library-durable-job-handler-registry.php',
				'anchor'             => 'Free_Library_Durable_Job_Handler_Registry',
				'operations'         => array( 'add', 'get', 'claimable_kinds', 'get_registration_results', 'validate_payload' ),
				'registration'       => 'explicit_preconstructed_handlers_only',
				'payload_validation' => 'exact_contract_schema_and_bounded_canonical_json',
				'handler_execution'  => false,
			),
			'durable_job_database_store'               => array(
				'path'                          => 'free-library/includes/core/class-free-library-durable-job-database-store.php',
				'anchor'                        => 'Free_Library_Durable_Job_Database_Store',
				'implemented_operations'        => array( 'enqueue', 'inspect', 'claim', 'checkpoint', 'complete', 'retry', 'fail', 'quarantine', 'quarantine_leased', 'recover_expired_leases', 'request_cancel', 'acknowledge_cancel', 'earliest_pending', 'counts_by_kind_and_state' ),
				'inert_operations'              => array(),
				'schema_prerequisite'           => 'verified_v14',
				'idempotency'                   => 'canonical_complete_command_read_probe_insert_duplicate_reread',
				'claim'                         => 'bounded_internal_id_order_atomic_cas_transient_raw_token_persisted_sha256',
				'progress_transitions'          => 'exact_active_lease_revision_checkpoint_token_and_cancel_guards_with_postcondition_reread',
				'cancellation'                  => 'unleased_terminal_or_leased_revision_stale_then_exact_active_lease_acknowledgement',
				'expired_lease_recovery'        => 'bounded_internal_id_order_exact_expiry_cas_retry_cancel_fail_for_requested_kinds_with_verified_short_batch',
				'source_generation_guard'       => 'atomic_enqueue_insert_select_and_atomic_claim_current_generation_or_quarantine',
				'inspection_generation_posture' => 'present_source_preserves_stored_command_generation_despite_current_drift',
				'source_projection'             => 'numeric_relation_internally_uuid_externally',
				'handler_execution'             => false,
				'runtime_instantiation'         => 'lazy_inside_runner_trigger_callback_and_cli_jobs_worker_only_when_source_schema_verified_v14',
				'cron_registration'             => 'none_on_the_store_itself_composed_lazily_by_the_runner_trigger',
				'cli_registration'              => 'none_on_the_store_itself_composed_lazily_by_the_cli_jobs_worker',
			),
			'durable_job_execution_contract'           => array(
				'path'                  => 'free-library/includes/core/class-free-library-durable-job-execution-contract.php',
				'anchor'                => 'Free_Library_Durable_Job_Execution_Contract',
				'schema_version'        => 1,
				'operations'            => array( 'normalize_claim', 'normalize_job_envelope', 'normalize_handler_result', 'normalize_store_result', 'valid_timestamp' ),
				'posture'               => 'pure_shared_execution_validation',
				'runtime_instantiation' => 'static_only',
				'transport_writers'     => array(),
			),
			'durable_job_executor'                     => array(
				'path'                            => 'free-library/includes/core/class-free-library-durable-job-executor.php',
				'anchor'                          => 'Free_Library_Durable_Job_Executor',
				'operations'                      => array( 'execute' ),
				'claim_authentication'            => 'exact_revision_store_inspection_complete_envelope_match_and_current_lease_before_handler',
				'credential_posture'              => 'raw_lease_token_executor_memory_only_never_handler_or_result',
				'handler_execution'               => 'at_most_one_explicitly_invoked_step',
				'transition_mapping'              => 'exact_handler_result_to_existing_lease_guarded_store_operation',
				'cancellation_race'               => 'exact_revision_plus_one_inspection_then_same_lease_acknowledgement_only',
				'runtime_instantiation'           => 'lazy_inside_runner_trigger_callback_and_cli_jobs_worker_only_when_source_schema_verified_v14',
				'cron_registration'               => 'none_on_the_executor_itself_composed_lazily_by_the_runner_trigger',
				'cli_registration'                => 'none_on_the_executor_itself_composed_lazily_by_the_cli_jobs_worker',
				'process_supervision'             => false,
				'production_handler_registration' => false,
			),
			'durable_job_runner'                       => array(
				'path'                    => 'free-library/includes/core/class-free-library-durable-job-runner.php',
				'anchor'                  => 'Free_Library_Durable_Job_Runner',
				'operations'              => array( 'run', 'wake', 'schedule_action', 'source_schema_ready', 'schema_report_ready' ),
				'limits'                  => array(
					'recovery_limit'         => 25,
					'claim_limit'            => 1,
					'claim_lease_seconds'    => 300,
					'tick_budget_seconds'    => 20,
					'worker_default_seconds' => 300,
					'worker_max_seconds'     => 86400,
					'default_memory_bytes'   => 134217728,
					'fallback_wake_seconds'  => 330,
				),
				'lease_renewal'           => false,
				'worker_fingerprint'      => 'sha256_of_site_url_process_id_and_16_random_bytes_fixed_for_the_run',
				'pending_read'            => 'bounded_ordered_earliest_time_of_available_at_queued_retry_wait_and_lease_expires_at_leased_of_claimable_kinds_read_before_each_claim_and_for_the_run_result',
				'failed_pending_read'     => 'state_unavailable_with_counts_including_failed_claim_or_arming_scheduling_failed_and_trigger_retry_300_seconds_later',
				'checkpoint_continuation' => 'same_job_same_lease_token_step_by_step_yielded_through_retry_delay_1_only_before_final_attempt',
				'cron_registration'       => 'listener_registered_by_trigger_register_hooks_on_free_library_run_durable_jobs',
				'cli_registration'        => 'free-library_jobs_work_and_status_through_the_jobs_cli_class',
				'runtime_instantiation'   => 'lazy_inside_trigger_callback_and_cli_jobs_worker_only_when_source_schema_verified_v14',
				'handler_registration'    => 'explicit_handler_factory_list_registers_source_discovery_analysis_matching_apply_and_reconciliation',
				'fallback_wake'           => 'ensured_once_before_first_due_claim_at_now_plus_lease_plus_30_never_removed_by_settlement',
				'scheduling_failure'      => 'failed_arming_claims_nothing_state_unavailable_reason_scheduling_failed_and_failed_replacement_restores_old_timestamp_reporting_when_no_event_pending',
			),
			'durable_job_runner_trigger'               => array(
				'path'                  => 'free-library/includes/core/class-free-library-durable-job-runner-trigger.php',
				'anchor'                => 'Free_Library_Durable_Job_Runner_Trigger',
				'operations'            => array( 'register_hooks', 'cron_tick', 'scan_tick', 'tick', 'production', 'arm_fallback', 'settle_after_run', 'finish_scheduling', 'acquire_worker_lock', 'release_worker_lock', 'source_schema_ready', 'compose_runner', 'compose_store', 'handler_factories', 'memory_budget_bytes' ),
				'cron_hook'             => 'free_library_run_durable_jobs',
				'source_scan_cron_hook' => 'free_library_scan_source_one_recurring_daily_or_weekly_event_per_source_uuid_that_is_the_setting_kept_on_deactivation_removed_on_uninstall',
				'advisory_lock'         => 'shared_non_blocking_mysql_named_lock_for_tick_and_cli_waiting_60_seconds_held_through_settlement_scoped_to_site_table_prefix_blog_and_database',
				'composition'           => 'lazy_store_registry_executor_and_runner_only_when_source_schema_verified_v14',
				'handler_factories'     => 'source_discovery_v1_source_analysis_v1_source_matching_v1_source_apply_v1_source_reconciliation_v1_and_source_enrichment_v1_lazy_factories_with_lazy_enqueue_port',
				'wake_schedule'         => 'one_event_at_earliest_or_now_or_unavailable_retry_300_moved_earlier_or_restoring_on_failure_never_removed_by_settlement',
				'runtime_instantiation' => 'static_registration_and_lazy_callback_composition_only',
			),
			'supervised_php_child_protocol'            => array(
				'path'                  => 'free-library/includes/core/class-free-library-supervised-php-child-protocol.php',
				'anchor'                => 'Free_Library_Supervised_Php_Child_Protocol',
				'schema_version'        => 1,
				'operations'            => array( 'prepare_request', 'accept_request', 'prepare_response', 'accept_response' ),
				'framing'               => 'canonical_outer_json_with_exact_ordered_inner_execution_json_and_sha256_binding',
				'child_cursor'          => 'v1_null_only_until_operation_owned_closed_grammar',
				'posture'               => 'pure_request_response_protocol',
				'runtime_instantiation' => 'static_only',
				'transport_writers'     => array(),
			),
			'supervised_php_child_runner'              => array(
				'path'                            => 'free-library/includes/core/class-free-library-supervised-php-child-runner.php',
				'anchor'                          => 'Free_Library_Supervised_Php_Child_Runner',
				'schema_version'                  => 1,
				'operations'                      => array( 'run' ),
				'command'                         => 'constructor_bound_php_script_and_working_directory_fixed_argument_array_no_shell',
				'environment'                     => 'fixed_lang_c_lc_all_c_no_parent_inheritance',
				'streams'                         => 'bounded_partial_nonblocking_stdin_stdout_stderr_with_concurrent_drain',
				'deadline'                        => 'monotonic_wall_deadline_term_then_kill_direct_child_reap',
				'result'                          => 'finite_redacted_supervision_only_no_job_transition_mapping',
				'descendants'                     => 'forbidden',
				'runtime_instantiation'           => 'none',
				'cron_registration'               => false,
				'cli_registration'                => false,
				'production_handler_registration' => false,
			),
			'managed_copy_job_contract'                => array(
				'path'                   => 'free-library/includes/core/class-free-library-managed-copy-job-contract.php',
				'anchor'                 => 'Free_Library_Managed_Copy_Job_Contract',
				'payload_schema_version' => 2,
				'identity'               => 'application_ref_original_revision_and_explicit_application_actor',
				'source_authority'       => 'enclosing_source_uuid_and_generation_reproved_against_current_reviewed_application',
				'result_mapping'         => 'closed_cursor_free_managed_copy_authority_operation_and_supervision_results',
				'posture'                => 'pure_operation_job_contract',
				'runtime_instantiation'  => 'static_only',
				'transport_writers'      => array(),
			),
			'managed_copy_supervised_job_handler'      => array(
				'path'                            => 'free-library/includes/core/class-free-library-managed-copy-supervised-job-handler.php',
				'anchor'                          => 'Free_Library_Managed_Copy_Supervised_Job_Handler',
				'job_pair'                        => 'blob_import_v2_only',
				'execution'                       => 'one_injected_supervised_php_child_run_at_most_once',
				'cursor'                          => 'always_null',
				'source_blob_provider_io'         => false,
				'runtime_instantiation'           => 'none',
				'production_handler_registration' => false,
			),
			'managed_copy_job_child'                   => array(
				'path'                        => 'free-library/includes/core/class-free-library-managed-copy-job-child.php',
				'anchor'                      => 'Free_Library_Managed_Copy_Job_Child',
				'protocol'                    => 'accept_exact_request_reprove_application_source_actor_then_request_bound_response',
				'authority'                   => 'write_free_application_journal_preflight_before_one_existing_managed_copy_handler_call',
				'resume'                      => 'server_derived_current_application_revision_r1_through_r4_no_job_cursor',
				'runtime_instantiation'       => 'none',
				'production_child_entrypoint' => true,
			),
			'managed_copy_job_child_composer'          => array(
				'path'                            => 'free-library/includes/core/class-free-library-managed-copy-job-child-composer.php',
				'anchor'                          => 'Free_Library_Managed_Copy_Job_Child_Composer',
				'configuration'                   => 'strict_server_only_schema_v1_constant_with_mount_roots_and_local_private_blob_stores',
				'source_resolution'               => 'exact_verified_v14_current_enabled_ready_local_mount_configuration_for_enclosing_job_source_generation',
				'policy'                          => 'canonical_explicit_principal_catalogue_import_apply_decision',
				'composition'                     => 'one_current_local_reader_configured_private_store_registry_and_existing_review_application_managed_copy_child_boundaries',
				'path_projection'                 => false,
				'runtime_instantiation'           => 'fixed_child_only',
				'production_handler_registration' => false,
				'cron_registration'               => false,
				'cli_registration'                => false,
			),
			'managed_copy_job_child_entrypoint'        => array(
				'path'                            => 'free-library/bin/managed-copy-job-child.php',
				'anchor'                          => 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION',
				'sapi'                            => 'cli_only',
				'bootstrap'                       => 'exact_current_working_directory_wp_load_and_active_plugin_realpath',
				'input'                           => 'one_bounded_protocol_request_from_stdin',
				'output'                          => 'one_request_bound_protocol_response_on_stdout',
				'environment'                     => 'no_configuration_or_secret_inheritance',
				'runtime_invocation'              => 'none',
				'production_handler_registration' => false,
				'cron_registration'               => false,
				'cli_registration'                => false,
			),
			'readiness_ownership'                      => array(
				'registry'       => 'initial_state_and_fail_closed_generation_invalidation_only',
				'positive_probe' => 'local_mount_in_memory_only',
				'checked_at'     => 'injected_for_probe_never_persisted',
			),
			'runtime_instantiation'                    => 'none',
			'transport_writers'                        => array(),
		),
		'connector_and_worker_access' => 'local_mount_and_local_private_primitives_plus_fixed_packaged_child_composition_only_no_registered_runtime_worker',
		'legacy_authorities'          => array(
			'item_versions',
			'local_storage',
			'media_capability',
			'existing_option_queues',
		),
	) === $inventory['storage_and_source_types']['phase3_passive_contracts'],
	'Phase 3 source contracts and explicit maintenance must retain the exact source-boundary inventory descriptor.'
);

$source_boundary_storage_source   = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-boundary-storage.php' );
$source_boundary_migration_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-boundary-migration.php' );
$source_boundary_cli_source       = phase0_contract_inventory_source( 'free-library/includes/class-free-library-cli.php' );
phase0_contract_inventory_assert( false !== strpos( $source_boundary_storage_source, 'Free_Library_Source_Boundary_Storage' ) && false !== strpos( $source_boundary_storage_source, 'schema_descriptor' ) && false !== strpos( $source_boundary_storage_source, 'inspect' ), 'Source-boundary storage inventory must retain canonical descriptor and strict inspection anchors.' );
foreach ( array(
	'SCHEMA_VERSION = 14',
	'V12_SCHEMA_VERSION = 12',
	'V11_SCHEMA_VERSION = 11',
	"'source_object_analyses' => \$prefix . 'source_object_analyses'",
	'V10_SCHEMA_VERSION = 10',
	'V8_SCHEMA_VERSION = 8',
	"'source_import_applications' => \$prefix . 'source_import_application'",
	"'direct_source_delivery_proofs' => \$prefix . 'direct_source_proof'",
	"'source_retention_evidence' => \$prefix . 'source_retention_evidence'",
	"'managed_blob_cleanup_requests' => \$prefix . 'blob_cleanup_requests'",
) as $source_boundary_storage_anchor ) {
	phase0_contract_inventory_assert(
		false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_storage_source ), phase0_contract_inventory_evidence_source( $source_boundary_storage_anchor ) ),
		'Source-boundary storage must retain exact version and portable journal-name evidence, independently of lexical spacing.'
	);
}
phase0_contract_inventory_assert(
	false !== strpos( $source_boundary_storage_source, "'actor_id'" )
	&& false !== strpos( $source_boundary_storage_source, 'UNIQUE KEY application_fingerprint' )
	&& false !== strpos( $source_boundary_storage_source, 'UNIQUE KEY proof_fingerprint' )
	&& false !== strpos( $source_boundary_storage_source, 'UNIQUE KEY evidence_fingerprint' )
	&& false !== strpos( $source_boundary_storage_source, 'UNIQUE KEY request_fingerprint' )
	&& false !== strpos( $source_boundary_storage_source, 'UNIQUE KEY blob_revision' )
	&& false !== strpos( $source_boundary_storage_source, 'UNIQUE KEY reference_audit_fingerprint' ),
	'Source-boundary storage must retain its actor and immutable journal fingerprint anchors; behavioral schema fixtures own exact predecessor equality.'
);
phase0_contract_inventory_assert( false === strpos( $source_boundary_storage_source, 'dbDelta(' ) && false === strpos( $source_boundary_storage_source, 'update_option(' ) && false === strpos( $source_boundary_storage_source, 'add_option(' ), 'Source-boundary storage must remain read-only and must not own lifecycle writes.' );
phase0_contract_inventory_assert( false !== strpos( $source_boundary_migration_source, 'GET_LOCK' ) && false !== strpos( $source_boundary_migration_source, 'dbDelta(' ) && false !== strpos( $source_boundary_migration_source, 'free_library_source_boundary_schema' ), 'Source-boundary migration inventory must retain explicit lock, DDL, and marker ownership.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_migration_source ), phase0_contract_inventory_evidence_source( 'V7_SCHEMA_VERSION = 7' ) ) && false !== strpos( $source_boundary_migration_source, 'function apply_v7_to_v8' ) && false !== strpos( $source_boundary_migration_source, 'function current_application_table_empty' ), 'Source-boundary migration must retain the explicit v7 predecessor and empty-only v8 application append boundary.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_migration_source ), phase0_contract_inventory_evidence_source( 'V8_SCHEMA_VERSION = 8' ) ) && false !== strpos( $source_boundary_migration_source, 'function apply_v8_to_v9' ) && false !== strpos( $source_boundary_migration_source, 'function current_direct_source_proof_table_empty' ), 'Source-boundary migration must retain the explicit v8 predecessor and empty-only interrupted schema-v9 proof append boundary.' );
	phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_migration_source ), phase0_contract_inventory_evidence_source( 'V9_SCHEMA_VERSION = 9' ) ) && false !== strpos( $source_boundary_migration_source, 'function apply_v9_to_v10' ) && false !== strpos( $source_boundary_migration_source, 'function current_retention_tables_empty' ), 'Source-boundary migration must retain the explicit v9 predecessor and empty-only interrupted schema-v10 retention append boundary.' );
	phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_migration_source ), phase0_contract_inventory_evidence_source( 'V10_SCHEMA_VERSION = 10' ) ) && false !== strpos( $source_boundary_migration_source, 'function apply_v10_to_v11' ) && false !== strpos( $source_boundary_migration_source, 'function current_cleanup_request_table_empty' ), 'Source-boundary migration must retain the explicit v10 predecessor and empty-only interrupted schema-v11 cleanup-request append boundary.' );
	phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_migration_source ), phase0_contract_inventory_evidence_source( 'V11_SCHEMA_VERSION = 11' ) ) && false !== strpos( $source_boundary_migration_source, 'function apply_v11_to_v12' ) && false !== strpos( $source_boundary_migration_source, 'function current_link_model_tables_empty' ), 'Source-boundary migration must retain the explicit v11 predecessor and empty-only interrupted schema-v12 link-model append boundary.' );
	phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_evidence_source( $source_boundary_migration_source ), phase0_contract_inventory_evidence_source( 'V12_SCHEMA_VERSION = 12' ) ) && false !== strpos( $source_boundary_migration_source, 'function apply_v12_to_v13' ) && false !== strpos( $source_boundary_migration_source, 'function current_object_analysis_table_empty' ), 'Source-boundary migration must retain the explicit v12 predecessor and empty-only interrupted schema-v13 object-analysis append boundary.' );
phase0_contract_inventory_assert( false !== strpos( $source_boundary_cli_source, '@subcommand source-schema' ) && false !== strpos( $source_boundary_cli_source, 'Free_Library_Source_Boundary_Migration::preflight' ) && false !== strpos( $source_boundary_cli_source, 'Free_Library_Source_Boundary_Migration::apply' ) && false !== strpos( $source_boundary_cli_source, 'Free_Library_Source_Boundary_Migration::verify' ), 'Source-schema WP-CLI phases must remain source-visible.' );
foreach ( array( 'free-library/includes/class-free-library-database.php', 'free-library/includes/core/class-free-library-migration.php', 'free-library/free-library.php' ) as $legacy_runtime_path ) {
	$legacy_runtime_source = phase0_contract_inventory_source( $legacy_runtime_path );
	phase0_contract_inventory_assert( false === strpos( $legacy_runtime_source, 'free_library_source_boundary_schema' ) && false === strpos( $legacy_runtime_source, 'Free_Library_Source_Boundary_Migration::' ), "{$legacy_runtime_path} must not invoke source-boundary persistence." );
}
foreach ( array( 'class-free-library-source-boundary-storage.php', 'class-free-library-source-boundary-migration.php' ) as $source_boundary_bootstrap_file ) {
	phase0_contract_inventory_assert( 1 === substr_count( phase0_contract_inventory_source( 'free-library/free-library.php' ), $source_boundary_bootstrap_file ), "Bootstrap must require {$source_boundary_bootstrap_file} exactly once." );
}
$source_registry_bootstrap_files = array(
	'class-free-library-source-canonical-json.php',
	'class-free-library-direct-source-admission-contract.php',
	'class-free-library-direct-source-delivery-proof-contract.php',
	'class-free-library-source-analysis-evidence-contract.php',
	'class-free-library-source-import-review-contract.php',
	'class-free-library-source-import-review-journal-contract.php',
	'class-free-library-source-import-review-authority-contract.php',
	'class-free-library-source-import-direct-probe-authority-contract.php',
	'class-free-library-source-import-review-journal.php',
	'class-free-library-source-import-application-contract.php',
	'class-free-library-catalogue-import-policy-contract.php',
	'class-free-library-blob-store-registry.php',
	'class-free-library-source-import-application-journal-contract.php',
	'class-free-library-source-import-application-execution-contract.php',
	'class-free-library-direct-source-import-application-execution-contract.php',
	'class-free-library-source-import-application-journal.php',
	'class-free-library-source-retention-review-contract.php',
	'class-free-library-source-retention-local-stat-contract.php',
	'class-free-library-source-retention-quarantine-contract.php',
	'class-free-library-source-retention-journal-contract.php',
	'class-free-library-source-retention-journal.php',
	'class-free-library-source-retention-local-stat-composer.php',
	'class-free-library-source-retention-quarantine-composer.php',
	'interface-free-library-source-analysis-content-key-provider.php',
	'interface-free-library-source-configuration-handler.php',
	'class-free-library-source-configuration-handler-registry.php',
	'class-free-library-local-mount-configuration-handler.php',
	'class-free-library-webdav-configuration-handler.php',
	'class-free-library-local-mount-allowlist.php',
	'class-free-library-local-mount-spool-binding.php',
	'class-free-library-local-mount-source.php',
	'class-free-library-source-roots-reader.php',
	'class-free-library-direct-source-registry.php',
	'class-free-library-direct-source-delivery-proof-store.php',
	'class-free-library-local-private-blob-store.php',
	'class-free-library-local-private-delivery-service.php',
	'class-free-library-durable-job-handler-registry.php',
	'class-free-library-durable-job-database-store.php',
	'class-free-library-durable-job-runner.php',
	'class-free-library-durable-job-runner-trigger.php',
	'class-free-library-source-scan-store.php',
	'class-free-library-source-link-store.php',
	'class-free-library-bibliographic-identifiers.php',
	'class-free-library-source-file-format.php',
	'class-free-library-source-file-reader.php',
	'class-free-library-person-name.php',
	'class-free-library-source-page-text.php',
	'class-free-library-source-file-metadata.php',
	'class-free-library-title-text.php',
	'class-free-library-source-work-grouper.php',
	'trait-free-library-source-store.php',
	'class-free-library-source-object-analysis-store.php',
	'class-free-library-source-proposal-store.php',
	'class-free-library-source-review-store.php',
	'class-free-library-source-work-payload.php',
	'class-free-library-source-folder-store.php',
	'class-free-library-source-scan-analysis-store.php',
	'class-free-library-local-mount-source-analyzer.php',
	'class-free-library-local-mount-import-reader.php',
	'class-free-library-source-scan-spool-store.php',
	'class-free-library-linux-sqlite-find-producer.php',
	'class-free-library-source-scan-session-enumerator.php',
	'class-free-library-local-mount-scan-enumerator.php',
	'class-free-library-local-mount-ready-spool-scan-enumerator.php',
	'class-free-library-source-configuration-store.php',
	'class-free-library-source-secret-crypto.php',
	'class-free-library-source-secret-store.php',
	'class-free-library-source-registry.php',
	'class-free-library-source-secret-key.php',
	'class-free-library-source-egress.php',
	'interface-free-library-source-http-port.php',
	'interface-free-library-remote-source-client.php',
	'class-free-library-source-http.php',
	'class-free-library-webdav-client.php',
	'trait-free-library-remote-source-answers.php',
	'class-free-library-s3-signer.php',
	'class-free-library-s3-client.php',
	'class-free-library-s3-configuration-handler.php',
	'interface-free-library-source-scan-enumerator.php',
	'interface-free-library-source-files.php',
	'class-free-library-local-source-files.php',
	'class-free-library-webdav-scan-enumerator.php',
	'class-free-library-s3-scan-enumerator.php',
	'class-free-library-remote-source-files.php',
	'class-free-library-source-opener.php',
	'class-free-library-nextcloud-login.php',
	'class-free-library-source-composition.php',
	'class-free-library-source-connections.php',
	'class-free-library-source-service.php',
	'interface-free-library-open-file.php',
	'class-free-library-open-handle.php',
	'class-free-library-open-remote-file.php',
	'class-free-library-linked-file-service.php',
	'trait-free-library-source-job.php',
	'class-free-library-source-discovery-job-handler.php',
	'class-free-library-source-analysis-job-handler.php',
	'class-free-library-catalogue-work-matcher.php',
	'class-free-library-source-lookup-rules.php',
	'class-free-library-source-lookup-client.php',
	'class-free-library-source-lookup-store.php',
	'class-free-library-source-matching-job-handler.php',
	'class-free-library-source-enrichment-job-handler.php',
	'class-free-library-source-reconciliation-store.php',
	'class-free-library-source-file-presence.php',
	'class-free-library-source-reconciliation-job-handler.php',
	'class-free-library-source-apply-store.php',
	'class-free-library-source-apply-job-handler.php',
	'class-free-library-catalogue-asset-binding-contract.php',
	'class-free-library-catalogue-asset-resolver.php',
	'class-free-library-local-mount-direct-delivery-service.php',
);
$plugin_bootstrap_source         = phase0_contract_inventory_source( 'free-library/free-library.php' );
foreach ( $source_registry_bootstrap_files as $source_registry_bootstrap_file ) {
	phase0_contract_inventory_assert( 1 === substr_count( $plugin_bootstrap_source, $source_registry_bootstrap_file ), "Bootstrap must require {$source_registry_bootstrap_file} exactly once." );
}
phase0_contract_inventory_assert_order(
	$plugin_bootstrap_source,
	array(
		'interface-free-library-source-configuration-handler.php',
		'interface-free-library-source-secret-key-provider.php',
		'interface-free-library-source-analysis-content-key-provider.php',
		'interface-free-library-ordered-spool-producer.php',
		'class-free-library-ordered-spool-producer-contract.php',
		'class-free-library-private-sqlite-spool-state.php',
		'class-free-library-gnu-find-listing-runner.php',
		'class-free-library-source-canonical-json.php',
		'class-free-library-direct-source-admission-contract.php',
		'class-free-library-direct-source-delivery-proof-contract.php',
		'class-free-library-source-analysis-evidence-contract.php',
		'class-free-library-source-import-review-contract.php',
		'class-free-library-source-import-review-journal-contract.php',
		'class-free-library-source-import-review-authority-contract.php',
		'class-free-library-source-import-direct-probe-authority-contract.php',
		'class-free-library-source-import-review-journal.php',
		'class-free-library-source-import-application-contract.php',
		'class-free-library-catalogue-import-policy-contract.php',
		'class-free-library-blob-store-registry.php',
		'class-free-library-source-import-application-journal-contract.php',
		'class-free-library-source-import-application-execution-contract.php',
		'class-free-library-direct-source-import-application-execution-contract.php',
		'class-free-library-source-import-application-journal.php',
		'class-free-library-local-mount-configuration-handler.php',
		'class-free-library-local-mount-allowlist.php',
		'class-free-library-local-mount-spool-binding.php',
		'class-free-library-local-mount-source.php',
		'class-free-library-source-roots-reader.php',
		'class-free-library-direct-source-registry.php',
		'class-free-library-direct-source-delivery-proof-store.php',
		'class-free-library-local-private-blob-store.php',
		'class-free-library-local-private-delivery-service.php',
		'class-free-library-source-configuration-handler-registry.php',
		'class-free-library-source-boundary-contract.php',
		'class-free-library-durable-job-handler-registry.php',
		'class-free-library-durable-job-database-store.php',
		'class-free-library-durable-job-runner.php',
		'class-free-library-durable-job-runner-trigger.php',
		'class-free-library-source-scan-store.php',
		'class-free-library-source-link-store.php',
		'trait-free-library-source-store.php',
		'class-free-library-source-object-analysis-store.php',
		'class-free-library-source-proposal-store.php',
		'class-free-library-source-folder-store.php',
		'class-free-library-source-scan-analysis-store.php',
		'class-free-library-local-mount-source-analyzer.php',
		'class-free-library-local-mount-import-reader.php',
		'class-free-library-source-scan-spool-store.php',
		'class-free-library-linux-sqlite-find-producer.php',
		'class-free-library-local-mount-scan-enumerator.php',
		'class-free-library-local-mount-ready-spool-scan-enumerator.php',
		'class-free-library-source-boundary-storage.php',
		'class-free-library-source-boundary-migration.php',
		'class-free-library-source-configuration-store.php',
		'class-free-library-source-secret-crypto.php',
		'class-free-library-source-secret-store.php',
		'class-free-library-source-registry.php',
		'class-free-library-source-composition.php',
		'class-free-library-source-service.php',
		'interface-free-library-open-file.php',
		'class-free-library-open-handle.php',
		'class-free-library-open-remote-file.php',
		'class-free-library-linked-file-service.php',
		'trait-free-library-source-job.php',
		'class-free-library-source-discovery-job-handler.php',
		'class-free-library-source-analysis-job-handler.php',
		'class-free-library-catalogue-work-matcher.php',
		'class-free-library-source-lookup-rules.php',
		'class-free-library-source-lookup-client.php',
		'class-free-library-source-lookup-store.php',
		'class-free-library-source-matching-job-handler.php',
		'class-free-library-source-enrichment-job-handler.php',
		'class-free-library-source-reconciliation-store.php',
		'class-free-library-source-file-presence.php',
		'class-free-library-source-reconciliation-job-handler.php',
		'class-free-library-source-apply-store.php',
		'class-free-library-source-apply-job-handler.php',
		'class-free-library-catalogue-asset-binding-contract.php',
		'class-free-library-managed-blob-cleanup-request-contract.php',
		'class-free-library-managed-blob-cleanup-request-journal.php',
		'class-free-library-source-retention-review-contract.php',
		'class-free-library-source-retention-local-stat-contract.php',
		'class-free-library-source-retention-quarantine-contract.php',
		'class-free-library-source-retention-journal-contract.php',
		'class-free-library-source-retention-journal.php',
		'class-free-library-source-retention-local-stat-composer.php',
		'class-free-library-source-retention-quarantine-composer.php',
		'class-free-library-catalogue-asset-resolver.php',
		'class-free-library-local-mount-direct-delivery-service.php',
	),
	'Protected source-registry bootstrap'
);
$asset_resolver_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-catalogue-asset-resolver.php' );
phase0_contract_inventory_assert( false !== strpos( $asset_resolver_source, 'LEFT JOIN' ) && false !== strpos( $asset_resolver_source, 'canonical_catalogue_asset_binding' ), 'Catalogue asset resolution must retain its authoritative one-snapshot proof anchors.' );
phase0_contract_inventory_assert( false === strpos( $asset_resolver_source, 'iv.readiness_status' ) && 0 === preg_match( '/\b(?:INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|CREATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE|FOR\s+UPDATE)\b/is', $asset_resolver_source ), 'Catalogue asset resolution must remain read-only and must not absorb legacy delivery readiness.' );
phase0_contract_inventory_assert( false === strpos( $asset_resolver_source, 'Free_Library_Policy_Service' ) && false === strpos( $asset_resolver_source, 'Free_Library_Catalogue_Source' ) && false === strpos( $asset_resolver_source, 'Free_Library_Blob_Store' ), 'Catalogue asset resolution must not evaluate policy or instantiate source/blob providers.' );
$local_mount_handler_source                   = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-configuration-handler.php' );
$local_mount_allowlist_source                 = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-allowlist.php' );
$local_mount_spool_binding_source             = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-spool-binding.php' );
$local_mount_source                           = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-source.php' );
$direct_source_admission_contract_source      = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-direct-source-admission-contract.php' );
$direct_source_registry_source                = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-direct-source-registry.php' );
$direct_source_delivery_proof_contract_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php' );
$direct_source_delivery_proof_store_source    = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-direct-source-delivery-proof-store.php' );
$local_mount_enumerator_source                = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-scan-enumerator.php' );
// The paging it shares with the other scan enumerators.
$local_mount_enumeration_source               = $local_mount_enumerator_source . phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-scan-session-enumerator.php' );
$local_mount_ready_spool_enumerator_source    = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-ready-spool-scan-enumerator.php' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_handler_source, 'implements Free_Library_Source_Configuration_Handler' ) && false !== strpos( $local_mount_handler_source, 'mount_alias' ), 'Local-mount typed configuration must retain its alias-only handler.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:lstat|stat|realpath|is_dir|is_file|is_readable|fopen|file_get_contents|glob|scandir)\s*\(/i', $local_mount_handler_source ), 'Local-mount configuration normalization must remain filesystem-free.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_allowlist_source, "'lstat'" ) && false !== strpos( $local_mount_allowlist_source, "call( 'realpath'" ) && false !== strpos( $local_mount_allowlist_source, "call( 'is_readable'" ) && false !== strpos( $local_mount_allowlist_source, "call( 'clearstatcache', true, \$path )" ), 'Local-mount allowlist must retain fresh explicit use-time canonical containment probes.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_spool_binding_source, 'Free_Library_Local_Mount_Spool_Binding' ) && false !== strpos( $local_mount_spool_binding_source, 'free-library/linux-sqlite-find-directory/v1' ) && false !== strpos( $local_mount_spool_binding_source, 'free-library/linux-sqlite-find-directory-identity/v1' ), 'Local-mount spool binding must retain one pure path-free cryptographic association shared by producer and consumer.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:lstat|stat|realpath|is_dir|is_file|is_readable|fopen|file_get_contents|glob|scandir|opendir|readdir|proc_open|shell_exec|exec)\s*\(/i', $local_mount_spool_binding_source ), 'Local-mount spool binding must remain filesystem- and process-free.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_source, 'implements Free_Library_Catalogue_Source' ) && false !== strpos( $local_mount_source, "'fopen'" ) && false !== strpos( $local_mount_source, "'rb'" ), 'Local-mount source must retain the passive interface and read-only native open boundary.' );
phase0_contract_inventory_assert( false !== strpos( $direct_source_admission_contract_source, 'class Free_Library_Direct_Source_Admission_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $direct_source_admission_contract_source ), phase0_contract_inventory_evidence_source( "const CONTRACT_DOMAIN             = 'free-library/direct-source-admission/v1'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $direct_source_admission_contract_source ), phase0_contract_inventory_evidence_source( "const OWNERSHIP_MODEL             = 'externally_owned'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $direct_source_admission_contract_source ), phase0_contract_inventory_evidence_source( "const RETENTION_RESPONSIBILITY    = 'operator_retained'" ) ), 'Direct-source admission must retain its exact local externally owned/operator-retained contract and domain.' );
phase0_contract_inventory_assert( false !== strpos( $direct_source_registry_source, 'class Free_Library_Direct_Source_Registry' ) && false !== strpos( $direct_source_registry_source, "array( 'stat', 'read' )" ) && false !== strpos( $direct_source_registry_source, 'validate_complete_admission' ) && false !== strpos( $direct_source_registry_source, '->descriptor()' ), 'Direct-source registry must retain exact read-only local descriptor and admission validation.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $direct_source_admission_contract_source . "\n" . $direct_source_registry_source ) && false === strpos( $direct_source_registry_source, '->stat(' ) && false === strpos( $direct_source_registry_source, '->open_read(' ) && false === strpos( $direct_source_registry_source, '->discover(' ) && false === strpos( $direct_source_registry_source, '->capabilities(' ) && false === strpos( $direct_source_registry_source, '->readiness(' ), 'Direct-source admission declarations must remain require-only and detached from runtime registration, persistence, source bytes, enumeration, and policy.' );
phase0_contract_inventory_assert( false !== strpos( $direct_source_delivery_proof_contract_source, 'class Free_Library_Direct_Source_Delivery_Proof_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $direct_source_delivery_proof_contract_source ), phase0_contract_inventory_evidence_source( "const CONTRACT_DOMAIN        = 'free-library/direct-source-delivery-proof/v1'" ) ) && false !== strpos( $direct_source_delivery_proof_store_source, 'class Free_Library_Direct_Source_Delivery_Proof_Store' ) && false !== strpos( $direct_source_delivery_proof_store_source, 'function composition_identity' ) && false !== strpos( $direct_source_delivery_proof_store_source, 'function record' ) && false !== strpos( $direct_source_delivery_proof_store_source, 'function authenticate' ) && false !== strpos( $direct_source_delivery_proof_store_source, 'Free_Library_Transaction_State::is_active' ) && false !== strpos( $direct_source_delivery_proof_store_source, 'FOR UPDATE' ) && false !== strpos( $direct_source_delivery_proof_store_source, 'direct_source_proof' ), 'Direct-source delivery proof must retain its exact immutable canonical identity, explicit composition identity, zero-write replay authentication, and caller-owned transaction store.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $direct_source_delivery_proof_contract_source . "\n" . $direct_source_delivery_proof_store_source ) && false === strpos( $direct_source_delivery_proof_store_source, 'START TRANSACTION' ) && false === strpos( $direct_source_delivery_proof_store_source, 'COMMIT' ) && false === strpos( $direct_source_delivery_proof_store_source, 'ROLLBACK' ) && false === strpos( $direct_source_delivery_proof_store_source, 'Free_Library_Policy_Service' ) && false === strpos( $direct_source_delivery_proof_store_source, '->stat(' ) && false === strpos( $direct_source_delivery_proof_store_source, '->open_read(' ), 'Direct-source proof persistence must remain transport-free, caller-transaction-owned, and detached from source bytes, policy, jobs, and catalogue writes.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Direct_Source_Registry' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Direct_Source_Delivery_Proof_Store' ), 'Bootstrap may require direct-source declarations but must not compose a registry or proof store.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_enumeration_source, 'function enumerate_page' ) && false !== strpos( $local_mount_enumeration_source, 'apply_discovery_page' ) && false !== strpos( $local_mount_enumeration_source, 'MAX_DIRECTORY_ENTRIES' ), 'Local-mount enumeration must retain its detached bounded mixed-page boundary.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_ready_spool_enumerator_source, 'Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator' ) && false !== strpos( $local_mount_ready_spool_enumerator_source, 'function enumerate_page' ) && false !== strpos( $local_mount_ready_spool_enumerator_source, "'load_page'" ) && false !== strpos( $local_mount_ready_spool_enumerator_source, "'apply_ready_spool_discovery_page'" ) && false !== strpos( $local_mount_ready_spool_enumerator_source, "'flat-directory-v1'" ), 'Ready-spool cursor-v3 enumeration must retain its detached single-directory read-and-atomic-checkpoint boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:opendir|readdir|scandir|glob|fopen|file_get_contents|proc_open|shell_exec|exec)\s*\(/i', $local_mount_ready_spool_enumerator_source ) && 0 === preg_match( '/->(?:create|prepare_manifest|declare_manifest|append_ordered_batch|mark_ready|prepare_cleanup|terminalize|cleanup)\s*\(/', $local_mount_ready_spool_enumerator_source ), 'Ready-spool cursor-v3 enumeration must not list directories, open files, execute processes, or mutate spool lifecycle.' );
$local_mount_declaration_pattern = '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is';
$local_mount_declaration_code    = implode(
	"\n",
	array_map(
		'phase0_contract_inventory_evidence_source',
		array( $local_mount_handler_source, $local_mount_allowlist_source, $local_mount_spool_binding_source, $local_mount_source, $local_mount_enumeration_source, $local_mount_ready_spool_enumerator_source )
	)
);
phase0_contract_inventory_assert( 0 === preg_match( $local_mount_declaration_pattern, phase0_contract_inventory_evidence_source( '<?php /** Update scan sessions. */ function inspect() { return array(); } /** Set the current cursor. */' ) ), 'Local-mount declaration guards must ignore documentation prose.' );
foreach ( array( '<?php add_action( "init", "handler" );', '<?php $sql = "INSERT INTO owned VALUES (1)";', '<?php $sql = "UPDATE owned SET state = 1";', '<?php $sql = "DELETE FROM owned";' ) as $local_mount_forbidden_probe ) {
	phase0_contract_inventory_assert( 1 === preg_match( $local_mount_declaration_pattern, phase0_contract_inventory_evidence_source( $local_mount_forbidden_probe ) ), 'Local-mount declaration guards must still detect runtime registration and SQL writes.' );
}
phase0_contract_inventory_assert( 0 === preg_match( $local_mount_declaration_pattern, $local_mount_declaration_code ) && false === strpos( $local_mount_source, 'Free_Library_Policy_Service' ) && false === strpos( $local_mount_source, 'Free_Library_Local_Storage' ) && false === strpos( $local_mount_enumeration_source, 'Free_Library_Policy_Service' ) && false === strpos( $local_mount_ready_spool_enumerator_source, 'Free_Library_Policy_Service' ), 'Local-mount declarations must not register runtime, write state directly, evaluate policy, or reuse managed local storage.' );
$local_private_blob_store_source              = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-private-blob-store.php' );
$local_private_delivery_source                = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-private-delivery-service.php' );
$local_mount_direct_delivery_source           = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-direct-delivery-service.php' );
$source_retention_review_contract_source      = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-review-contract.php' );
$source_retention_local_stat_contract_source  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-local-stat-contract.php' );
$source_retention_quarantine_contract_source  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-quarantine-contract.php' );
$source_retention_journal_contract_source     = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-journal-contract.php' );
$source_retention_journal_source              = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-journal.php' );
$source_retention_local_stat_composer_source  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-local-stat-composer.php' );
$source_retention_quarantine_composer_source  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-retention-quarantine-composer.php' );
$managed_blob_cleanup_request_contract_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-blob-cleanup-request-contract.php' );
$managed_blob_cleanup_request_journal_source  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php' );
$locked_journal_database_source             = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-locked-journal-database.php' );
phase0_contract_inventory_assert( false !== strpos( $local_private_blob_store_source, 'implements Free_Library_Blob_Store' ) && false !== strpos( $local_private_blob_store_source, "'pending'" ) && false !== strpos( $local_private_blob_store_source, "'available'" ), 'Local-private blob storage must retain its passive interface and observable lifecycle.' );
phase0_contract_inventory_assert( false !== strpos( $local_private_delivery_source, 'implements Free_Library_Delivery_Service' ) && false !== strpos( $local_private_delivery_source, 'canonical_policy_service.item_access' ) && false !== strpos( $local_private_delivery_source, "'application_stream'" ), 'Local-private delivery must retain resolver-bound canonical application streaming.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_)\b/is', $local_private_blob_store_source . "\n" . $local_private_delivery_source ) && false === strpos( $local_private_blob_store_source, 'Free_Library_Local_Storage' ) && false === strpos( $local_private_delivery_source, 'Free_Library_Policy_Service' ), 'Local-private declarations must not register runtime, call providers, reuse legacy storage, or evaluate policy.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_direct_delivery_source, 'class Free_Library_Local_Mount_Direct_Delivery_Service' ) && false !== strpos( $local_mount_direct_delivery_source, 'implements Free_Library_Delivery_Service' ) && false !== strpos( $local_mount_direct_delivery_source, 'resolve_direct_source_delivery' ) && false !== strpos( $local_mount_direct_delivery_source, 'canonical_policy_service.item_access' ) && false !== strpos( $local_mount_direct_delivery_source, '->resolve(' ) && false !== strpos( $local_mount_direct_delivery_source, '->stat(' ) && false !== strpos( $local_mount_direct_delivery_source, '->open_read(' ) && false !== strpos( $local_mount_direct_delivery_source, 'source_configuration_generation' ) && false !== strpos( $local_mount_direct_delivery_source, 'expected_size_bytes' ) && false !== strpos( $local_mount_direct_delivery_source, 'expected_etag_fingerprint' ), 'Local-mount direct delivery must retain its policy-bound resolver, registry, stat, and read chain with generation and proof size/ETag equality.' );
phase0_contract_inventory_assert_order( $local_mount_direct_delivery_source, array( 'resolve_direct_source_delivery', 'canonical_policy_service.item_access', '->resolve(', '->stat(', '->open_read(' ), 'Local-mount direct delivery resolver/policy/registry/stat/open order' );
phase0_contract_inventory_assert( false !== preg_match( '/\b(?:fclose|close_handle|close_unexpected_handle)\b/is', $local_mount_direct_delivery_source ) && 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|proc_open|shell_exec|exec\s*\(|wp_insert_post|wp_update_post|wp_delete_post|new\s+Free_Library_|Free_Library_(?:REST|Router|Durable_Job|Local_Private_Delivery_Service))\b/is', $local_mount_direct_delivery_source ) && false === strpos( $local_mount_direct_delivery_source, 'Free_Library_Local_Storage' ) && false === strpos( $local_mount_direct_delivery_source, 'legacy_delivery' ), 'Local-mount direct delivery must close rejected handles and remain detached from runtime registration, providers, controllers, jobs, legacy delivery, and storage.' );
phase0_contract_inventory_assert( false !== strpos( $source_retention_review_contract_source, 'class Free_Library_Source_Retention_Review_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_review_contract_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 9' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_review_contract_source ), phase0_contract_inventory_evidence_source( "const EVIDENCE_DOMAIN       = 'free-library/source-retention-evidence/v1'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_review_contract_source ), phase0_contract_inventory_evidence_source( "const REVIEW_INTENT_DOMAIN  = 'free-library/source-retention-review-intent/v1'" ) ) && false !== strpos( $source_retention_review_contract_source, "array( 'retain', 'acknowledge_unavailable', 'quarantine_binding' )" ), 'Source retention review must retain its pure schema-v1, source-schema-v9, separately fingerprinted evidence/review, and finite non-destructive disposition boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_retention_review_contract_source ) && false === strpos( $source_retention_review_contract_source, 'Free_Library_Policy_Service' ) && false === strpos( $source_retention_review_contract_source, 'request_delete(' ), 'Source retention review must remain require-only and detached from transports, I/O, persistence, policy, cleanup, and runtime execution.' );
phase0_contract_inventory_assert( false !== strpos( $source_retention_journal_contract_source, 'class Free_Library_Source_Retention_Journal_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_journal_contract_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 10' ) ) && 1 === preg_match( "~\\bconst\\s+CASE_DOMAIN\\s*=\\s*'free-library/source-retention-case/v1';~", $source_retention_journal_contract_source ) && false !== strpos( $source_retention_journal_contract_source, "array( 'schema_version', 'binding_ref' )" ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_journal_contract_source ), phase0_contract_inventory_evidence_source( "const PROVIDER_FACT_KINDS = array( 'object_not_found' )" ) ) && false !== strpos( $source_retention_journal_contract_source, "'review_write'     => true" ) && false !== strpos( $source_retention_journal_contract_source, 'function valid_review_result' ), 'Source retention journal contract must retain its exact v10 binding-only fact request, domain-separated opaque case, additive provider-fact vocabulary, and distinct immutable-review result.' );
phase0_contract_inventory_assert( false !== strpos( $source_retention_local_stat_contract_source, 'class Free_Library_Source_Retention_Local_Stat_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_local_stat_contract_source ), phase0_contract_inventory_evidence_source( "const AUTHORITY_DOMAIN = 'free-library/source-retention-local-stat-authority/v1'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_retention_local_stat_contract_source ), phase0_contract_inventory_evidence_source( "const RECEIPT_DOMAIN   = 'free-library/source-retention-local-stat-receipt/v1'" ) ) && false !== strpos( $source_retention_local_stat_contract_source, 'function source_object_ref_from_authority' ), 'Local-stat retention contract must retain exact independently fingerprinted locator authority, path-free receipt, and source-reference derivation.' );
phase0_contract_inventory_assert(
	false !== strpos( $source_retention_quarantine_contract_source, 'class Free_Library_Source_Retention_Quarantine_Contract' )
	&& 1 === preg_match( "/\\bconst\\s+OPERATION\\s*=\\s*'catalogue\\.source-binding\\.quarantine';/", $source_retention_quarantine_contract_source )
	&& 1 === preg_match( "/\\bconst\\s+ACTION\\s*=\\s*'quarantine_binding';/", $source_retention_quarantine_contract_source )
	&& 1 === preg_match( "/\\bconst\\s+POLICY_AUTHORITY\\s*=\\s*'canonical_policy_service\\.source_binding_quarantine';/", $source_retention_quarantine_contract_source )
	&& 1 === preg_match( "/\\bconst\\s+CONFIRMATION_AUTHORITY\\s*=\\s*'source_retention_confirmation_authority\\.source_binding_quarantine';/", $source_retention_quarantine_contract_source )
	&& false !== strpos( $source_retention_quarantine_contract_source, 'function source_object_ref_from_authority' ),
	'Source retention quarantine contract must retain one exact reviewed action, explicit policy and confirmation authorities, action-bound local-stat proof, and path-free receipt.'
);
phase0_contract_inventory_assert( false !== strpos( $source_retention_journal_source, 'class Free_Library_Source_Retention_Journal' ) && false !== strpos( $source_retention_journal_source, 'function record_database_fact' ) && false !== strpos( $source_retention_journal_source, 'function load_local_stat_authority' ) && false !== strpos( $source_retention_journal_source, 'function finalize_local_stat_fact' ) && false !== strpos( $source_retention_journal_source, 'function append_review_intent' ) && false !== strpos( $source_retention_journal_source, 'function load_quarantine_authority' ) && false !== strpos( $source_retention_journal_source, 'function finalize_quarantine' ) && false !== strpos( $source_retention_journal_source, "state='quarantined'" ) && false !== strpos( $source_retention_journal_source, "lifecycle_state='quarantined',revision=2" ) && 2 === substr_count( $source_retention_journal_source, 'UPDATE {$tables' ) && false !== strpos( $source_retention_journal_source, 'GET_LOCK' ) && false !== strpos( $source_retention_journal_source, 'FOR UPDATE' ) && false !== strpos( $source_retention_journal_source, 'source_retention_cases' ) && false !== strpos( $source_retention_journal_source, 'source_retention_evidence' ) && false !== strpos( $source_retention_journal_source, 'source_retention_reviews' ), 'Source retention journal must retain its locked fact/review history and exact two-row active-binding/open-case quarantine transition.' );
phase0_contract_inventory_assert( false !== strpos( $source_retention_local_stat_composer_source, 'class Free_Library_Source_Retention_Local_Stat_Composer' ) && false !== strpos( $source_retention_local_stat_composer_source, 'function record' ) && false !== strpos( $source_retention_local_stat_composer_source, 'load_local_stat_authority' ) && false !== strpos( $source_retention_local_stat_composer_source, '->resolve(' ) && false !== strpos( $source_retention_local_stat_composer_source, '->stat(' ) && false !== strpos( $source_retention_local_stat_composer_source, 'finalize_local_stat_fact' ), 'Local-stat retention composer must retain its detached journal/registry/one-stat/finalization chain.' );
phase0_contract_inventory_assert_order( $source_retention_local_stat_composer_source, array( 'load_local_stat_authority', '->resolve(', '->stat(', 'finalize_local_stat_fact' ), 'Local-stat retention authority/registry/stat/finalization order' );
phase0_contract_inventory_assert( false !== strpos( $source_retention_quarantine_composer_source, 'class Free_Library_Source_Retention_Quarantine_Composer' ) && false !== strpos( $source_retention_quarantine_composer_source, 'function quarantine' ) && false !== strpos( $source_retention_quarantine_composer_source, 'load_quarantine_authority' ) && false !== strpos( $source_retention_quarantine_composer_source, '->resolve(' ) && false !== strpos( $source_retention_quarantine_composer_source, '->stat(' ) && false !== strpos( $source_retention_quarantine_composer_source, 'finalize_quarantine' ), 'Quarantine composer must retain its detached journal/registry/action-bound one-stat/finalization chain.' );
phase0_contract_inventory_assert_order( $source_retention_quarantine_composer_source, array( 'load_quarantine_authority', '->resolve(', '->stat(', 'finalize_quarantine' ), 'Quarantine authority/registry/stat/finalization order' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_retention_local_stat_contract_source . "\n" . $source_retention_journal_contract_source . "\n" . $source_retention_local_stat_composer_source ) && false === strpos( $source_retention_local_stat_composer_source, '->open_read(' ) && false === strpos( $source_retention_local_stat_composer_source, '->read(' ), 'P3-06c declarations must remain require-only and action-free; local-stat composition remains limited to one detached stat without source-byte reads.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_retention_quarantine_contract_source . "\n" . $source_retention_journal_source . "\n" . $source_retention_quarantine_composer_source ) && false === strpos( $source_retention_journal_source, 'scan_omission_review_only' ) && false === strpos( $source_retention_quarantine_composer_source, '->open_read(' ) && false === strpos( $source_retention_quarantine_composer_source, '->read(' ) && false === strpos( $source_retention_quarantine_composer_source, '->delete(' ), 'P3-06d must remain require-only, transport-free, limited to reversible binding/case quarantine, and incapable of source-byte or delete work.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Source_Retention_Journal' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Source_Retention_Local_Stat_Composer' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Source_Retention_Quarantine_Composer' ), 'Bootstrap may require retention declarations but must not construct their journal or composers.' );
phase0_contract_inventory_assert( false !== strpos( $managed_blob_cleanup_request_contract_source, 'class Free_Library_Managed_Blob_Cleanup_Request_Contract' ), 'Managed-blob cleanup request declarations must retain their reviewed source owner; the pure-contract fixture owns exact schema, domains and ordered material behavior.' );
phase0_contract_inventory_assert( false !== strpos( $locked_journal_database_source, 'abstract class Free_Library_Locked_Journal_Database' ) && false !== strpos( $locked_journal_database_source, 'SELECT GET_LOCK(%s, 0)' ) && false !== strpos( $locked_journal_database_source, 'START TRANSACTION' ) && false !== strpos( $locked_journal_database_source, 'COMMIT AND NO CHAIN NO RELEASE' ) && false !== strpos( $locked_journal_database_source, 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Locked journal database must retain the shared named lock and owned transaction controls.' );
phase0_contract_inventory_assert( false !== strpos( $managed_blob_cleanup_request_journal_source, 'class Free_Library_Managed_Blob_Cleanup_Request_Journal' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'extends Free_Library_Locked_Journal_Database' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'function request_cleanup' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'function request' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'managed_blobs' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'catalogue_asset_bindings' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'source_import_application' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'durable_jobs' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'blob_cleanup_requests' ) && false !== strpos( $managed_blob_cleanup_request_journal_source, 'reference_audit_fingerprint' ), 'Managed-blob cleanup journal must retain its exact v14 blob lock composition, complete canonical reference audit, immutable request persistence, and authenticated replay anchors.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $managed_blob_cleanup_request_contract_source . "\n" . $managed_blob_cleanup_request_journal_source ) && false === strpos( $managed_blob_cleanup_request_journal_source, '->put(' ) && false === strpos( $managed_blob_cleanup_request_journal_source, '->stat(' ) && false === strpos( $managed_blob_cleanup_request_journal_source, '->open_read(' ) && false === strpos( $managed_blob_cleanup_request_journal_source, '->request_delete(' ) && false === strpos( $managed_blob_cleanup_request_journal_source, 'enqueue(' ), 'P3-06e declarations must remain require-only, transport-free, database-only request persistence with no provider, job, or physical cleanup authority.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Managed_Blob_Cleanup_Request_Journal' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Managed_Blob_Cleanup_Request_Journal::' ), 'Bootstrap may require managed-blob cleanup request declarations but must not construct or invoke their journal.' );
$durable_job_handler_registry_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-durable-job-handler-registry.php' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_handler_registry_source, 'exact contract-owned payloads' ) && false !== strpos( $durable_job_handler_registry_source, 'validate_payload' ), 'Durable-job handler registry must retain its explicit inert payload-validation boundary.' );
phase0_contract_inventory_assert( false === strpos( $durable_job_handler_registry_source, '->handle(' ) && 0 === preg_match( '/\b(?:add_action|add_filter|register_|wp_schedule_|wp_remote_|file_get_contents|fopen|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $durable_job_handler_registry_source ), 'Durable-job handler registry must never execute work, register hooks, or access persistence, providers, or files.' );
$durable_job_database_store_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-durable-job-database-store.php' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_database_store_source, 'implements Free_Library_Durable_Job_Store' ) && false !== strpos( $durable_job_database_store_source, 'function enqueue' ) && false !== strpos( $durable_job_database_store_source, 'function inspect' ) && false !== strpos( $durable_job_database_store_source, 'function claim' ) && false !== strpos( $durable_job_database_store_source, 'function checkpoint' ) && false !== strpos( $durable_job_database_store_source, 'function complete' ) && false !== strpos( $durable_job_database_store_source, 'function recover_expired_leases' ) && false !== strpos( $durable_job_database_store_source, 'function request_cancel' ) && false !== strpos( $durable_job_database_store_source, 'function acknowledge_cancel' ), 'Durable-job database store must retain its complete transport-free persistence boundary.' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_database_store_source, 'j.lease_expires_at <= %s' ) && false !== strpos( $durable_job_database_store_source, 'j.revision = j.revision + 1, j.cancel_requested_at = %s' ) && false !== strpos( $durable_job_database_store_source, "j.state = 'cancelled', j.revision = j.revision + 1" ), 'Cancellation and expired-lease recovery must retain their exact expiry, revision-staling, and terminalization anchors.' );
phase0_contract_inventory_assert( false === strpos( $durable_job_database_store_source, '->handle(' ) && 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen)\b/is', $durable_job_database_store_source ), 'Durable-job database store must remain transport-free and must never execute handlers, register hooks, or access providers/files.' );
$durable_job_execution_contract_source      = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-durable-job-execution-contract.php' );
$supervised_php_child_protocol_source       = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-supervised-php-child-protocol.php' );
$supervised_php_child_runner_source         = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-supervised-php-child-runner.php' );
$managed_copy_job_contract_source           = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-copy-job-contract.php' );
$managed_copy_supervised_job_handler_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-copy-supervised-job-handler.php' );
$managed_copy_job_child_source              = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-copy-job-child.php' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_execution_contract_source, 'class Free_Library_Durable_Job_Execution_Contract' ) && false !== strpos( $durable_job_execution_contract_source, 'function normalize_claim' ) && false !== strpos( $durable_job_execution_contract_source, 'function normalize_job_envelope' ) && false !== strpos( $durable_job_execution_contract_source, 'function normalize_handler_result' ) && false !== strpos( $durable_job_execution_contract_source, 'function normalize_store_result' ), 'Durable-job execution validation must remain one exact shared pure contract.' );
phase0_contract_inventory_assert( false !== strpos( $supervised_php_child_protocol_source, 'class Free_Library_Supervised_Php_Child_Protocol' ) && false !== strpos( $supervised_php_child_protocol_source, 'function prepare_request' ) && false !== strpos( $supervised_php_child_protocol_source, 'function accept_request' ) && false !== strpos( $supervised_php_child_protocol_source, 'function prepare_response' ) && false !== strpos( $supervised_php_child_protocol_source, 'function accept_response' ) && false !== strpos( $supervised_php_child_protocol_source, 'job_envelope_fingerprint' ) && false !== strpos( $supervised_php_child_protocol_source, 'request_fingerprint' ) && false !== strpos( $supervised_php_child_protocol_source, 'handler_result_fingerprint' ) && false !== strpos( $supervised_php_child_protocol_source, "null !== \$normalized['cursor_id']" ) && false !== strpos( $supervised_php_child_protocol_source, "null !== \$normalized['cursor_fingerprint']" ), 'Supervised PHP child framing must retain exact canonical request, response, inner-payload authentication, and null-only v1 child cursors.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $durable_job_execution_contract_source . "\n" . $supervised_php_child_protocol_source ), 'The shared execution and child-protocol contracts must remain pure and detached from transports, persistence, files, and processes.' );
// The runner fixture proves exact argv/environment, bounded streams and deadline,
// plus TERM/KILL escalation and one reap; source spelling adds no further proof.
phase0_contract_inventory_assert( false !== strpos( $supervised_php_child_runner_source, 'class Free_Library_Supervised_Php_Child_Runner' ), 'Supervised PHP child execution must retain its declared runner owner.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $supervised_php_child_runner_source ), 'The supervised PHP child runner must remain require-only and detached from transports, persistence, providers, and runtime registration.' );
phase0_contract_inventory_assert( false !== strpos( $managed_copy_job_contract_source, 'class Free_Library_Managed_Copy_Job_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $managed_copy_job_contract_source ), phase0_contract_inventory_evidence_source( 'const PAYLOAD_SCHEMA_VERSION = 2' ) ) && false !== strpos( $managed_copy_job_contract_source, 'function validate_job_envelope' ) && false !== strpos( $managed_copy_job_contract_source, 'function from_authority_result' ) && false !== strpos( $managed_copy_job_contract_source, 'authority_requires_execution' ) && false !== strpos( $managed_copy_job_contract_source, 'function from_managed_copy_result' ) && false !== strpos( $managed_copy_job_contract_source, 'function from_supervision_result' ), 'Managed-copy job validation must retain exact v2 identity plus distinct authority, operation, and supervision result mappings.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $managed_copy_job_contract_source ), 'The managed-copy job contract must remain pure and detached from transports, persistence, provider I/O, and process execution.' );
phase0_contract_inventory_assert( false !== strpos( $managed_copy_supervised_job_handler_source, 'class Free_Library_Managed_Copy_Supervised_Job_Handler' ) && false !== strpos( $managed_copy_supervised_job_handler_source, "return 'blob_import';" ) && false !== strpos( $managed_copy_supervised_job_handler_source, 'return self::SCHEMA_VERSION;' ) && false !== strpos( $managed_copy_supervised_job_handler_source, 'function handle' ) && false !== strpos( $managed_copy_supervised_job_handler_source, '$this->runner->run( $validated )' ), 'Managed-copy parent composition must remain one exact blob-import-v2 handler and one injected supervised-child call.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $managed_copy_supervised_job_handler_source ), 'Managed-copy parent composition must remain require-only and detached from direct transports, persistence, providers, and process primitives.' );
phase0_contract_inventory_assert( false !== strpos( $managed_copy_job_child_source, 'class Free_Library_Managed_Copy_Job_Child' ) && false !== strpos( $managed_copy_job_child_source, 'function handle' ) && false !== strpos( $managed_copy_job_child_source, 'function respond' ) && false !== strpos( $managed_copy_job_child_source, 'load_managed_copy_job_authority' ) && false !== strpos( $managed_copy_job_child_source, "\$command['source_id']" ) && false !== strpos( $managed_copy_job_child_source, "\$command['source_configuration_generation']" ) && false !== strpos( $managed_copy_job_child_source, '$this->managed_copy_handler->execute' ), 'Managed-copy child composition must retain request authentication, journal authority, enclosing-source comparison, and one existing managed-copy operation call.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $managed_copy_job_child_source ), 'Managed-copy child composition must remain require-only and detached from direct transports, persistence, provider I/O, and process execution.' );
$managed_copy_job_child_composer_source   = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-copy-job-child-composer.php' );
$managed_copy_job_child_entrypoint_source = phase0_contract_inventory_source( 'free-library/bin/managed-copy-job-child.php' );
phase0_contract_inventory_assert( false !== strpos( $managed_copy_job_child_composer_source, 'class Free_Library_Managed_Copy_Job_Child_Composer' ) && false !== strpos( $managed_copy_job_child_composer_source, 'function __construct' ) && false !== strpos( $managed_copy_job_child_composer_source, 'function respond' ) && false !== strpos( $managed_copy_job_child_composer_source, 'Free_Library_Managed_Copy_Job_Child' ), 'Managed-copy child composer must retain its explicit constructor, authenticated response boundary, and existing child composition.' );
phase0_contract_inventory_assert( false !== strpos( $managed_copy_job_child_entrypoint_source, 'PHP_SAPI' ) && false !== strpos( $managed_copy_job_child_entrypoint_source, 'getcwd()' ) && false !== strpos( $managed_copy_job_child_entrypoint_source, 'wp-load.php' ) && false !== strpos( $managed_copy_job_child_entrypoint_source, 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' ), 'Managed-copy child entrypoint must retain its CLI-only fixed-cwd WordPress bootstrap and constant-provided configuration.' );
phase0_contract_inventory_assert( 1 === substr_count( $plugin_bootstrap_source, 'class-free-library-managed-copy-job-child-composer.php' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Managed_Copy_Job_Child_Composer' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Managed_Copy_Job_Child_Composer::' ), 'Bootstrap may require the managed-copy child composer but must not construct or invoke it.' );
$durable_job_executor_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-durable-job-executor.php' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_executor_source, 'class Free_Library_Durable_Job_Executor' ) && false !== strpos( $durable_job_executor_source, 'function execute' ) && false !== strpos( $durable_job_executor_source, '->inspect(' ) && false !== strpos( $durable_job_executor_source, '->handle(' ) && false !== strpos( $durable_job_executor_source, 'acknowledge_cancel' ), 'Durable-job executor must retain exact claim inspection, one explicit handler step, transition, and cancellation-race anchors.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $durable_job_executor_source ), 'Durable-job executor must remain detached from transports, process supervision, direct persistence, providers, files, and runtime registration.' );
phase0_contract_inventory_assert( false !== strpos( $plugin_bootstrap_source, 'class-free-library-durable-job-executor.php' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Durable_Job_Executor' ), 'Bootstrap may require the durable-job executor declaration but must not construct it.' );
$durable_job_runner_source         = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-durable-job-runner.php' );
$durable_job_runner_trigger_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-durable-job-runner-trigger.php' );
$jobs_cli_source                = phase0_contract_inventory_source( 'free-library/includes/class-free-library-jobs-cli.php' );
$durable_job_runner_wake_body      = phase0_contract_inventory_method_body_text( $durable_job_runner_source, 'wake', 'Durable-job runner wake' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_runner_source, 'class Free_Library_Durable_Job_Runner' ) && false !== strpos( $durable_job_runner_source, 'function run' ) && false !== strpos( $durable_job_runner_source, 'function wake' ) && false !== strpos( $durable_job_runner_source, 'function schema_report_ready' ), 'The durable-job runner must retain its bounded run loop, wake and schema readiness check.' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_runner_wake_body, 'wp_schedule_single_event(' ) && false !== strpos( $durable_job_runner_wake_body, 'wp_unschedule_event(' ) && false !== strpos( $durable_job_runner_wake_body, 'wp_next_scheduled(' ) && false !== strpos( $durable_job_runner_wake_body, 'spawn_cron(' ) && 3 === substr_count( $durable_job_runner_wake_body, 'wp_schedule_single_event(' ) && 1 === substr_count( $durable_job_runner_wake_body, 'wp_unschedule_event(' ) && 1 === substr_count( $durable_job_runner_wake_body, 'spawn_cron(' ) && 3 === substr_count( $durable_job_runner_source, 'wp_schedule_single_event(' ) && 1 === substr_count( $durable_job_runner_source, 'wp_unschedule_event(' ) && false === strpos( $durable_job_runner_source, 'add_action' ) && false === strpos( $durable_job_runner_source, 'GET_LOCK' ), 'Scheduling and rescheduling on the runner must stay inside wake() and the runner must not register hooks or take the tick lock.' );
phase0_contract_inventory_assert( false !== strpos( $durable_job_runner_trigger_source, 'class Free_Library_Durable_Job_Runner_Trigger' ) && false !== strpos( $durable_job_runner_trigger_source, 'function register_hooks' ) && false !== strpos( $durable_job_runner_trigger_source, 'function cron_tick' ) && false !== strpos( $durable_job_runner_trigger_source, 'function tick' ) && false !== strpos( $durable_job_runner_trigger_source, 'function compose_runner' ) && false !== strpos( $durable_job_runner_trigger_source, 'function handler_factories' ) && false !== strpos( $durable_job_runner_trigger_source, 'SELECT GET_LOCK(%s, %d)' ) && false !== strpos( $durable_job_runner_trigger_source, 'SELECT RELEASE_LOCK(%s)' ), 'The durable-job trigger must retain lazy composition, the cron callback, the handler factory list and the site-scoped advisory lock.' );
phase0_contract_inventory_assert( 2 === substr_count( $durable_job_runner_trigger_source, 'add_action(' ) && 1 === substr_count( $durable_job_runner_trigger_source, 'wp_schedule_single_event(' ) && 1 === substr_count( $durable_job_runner_trigger_source, 'wp_unschedule_event(' ) && 1 === substr_count( $durable_job_runner_trigger_source, 'wp_next_scheduled(' ) && false === strpos( $durable_job_runner_trigger_source, 'add_filter' ), 'The durable-job trigger may register only its two cron listeners and its own continuation scheduling.' );
phase0_contract_inventory_assert( false !== strpos( $jobs_cli_source, 'class Free_Library_Jobs_CLI' ) && false !== strpos( $jobs_cli_source, 'function work' ) && false !== strpos( $jobs_cli_source, 'function status' ) && false === strpos( $jobs_cli_source, 'add_command(' ), 'The jobs CLI class must expose bounded work and status commands without registering commands itself.' );
phase0_contract_inventory_assert( 1 === substr_count( $plugin_bootstrap_source, 'Free_Library_Durable_Job_Runner_Trigger::register_hooks();' ) && 0 === preg_match( '/new\s+Free_Library_Durable_Job_(?:Handler_Registry|Database_Store|Executor|Runner|Runner_Trigger)\b/', $plugin_bootstrap_source ) && false === strpos( $plugin_bootstrap_source, 'class-free-library-jobs-cli.php' ), 'Bootstrap may register only the durable-job cron listener and must not construct the durable-job runner, trigger, store, registry or executor.' );
phase0_contract_inventory_assert( false !== strpos( $plugin_bootstrap_source, 'class-free-library-durable-job-execution-contract.php' ) && false !== strpos( $plugin_bootstrap_source, 'class-free-library-supervised-php-child-protocol.php' ) && false !== strpos( $plugin_bootstrap_source, 'class-free-library-supervised-php-child-runner.php' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Supervised_Php_Child_Runner' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Supervised_Php_Child_Protocol::' ), 'Bootstrap may require supervised-child declarations but must neither construct nor invoke them.' );
phase0_contract_inventory_assert( false !== strpos( $plugin_bootstrap_source, 'class-free-library-managed-copy-job-contract.php' ) && false !== strpos( $plugin_bootstrap_source, 'class-free-library-managed-copy-supervised-job-handler.php' ) && false !== strpos( $plugin_bootstrap_source, 'class-free-library-managed-copy-job-child.php' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Managed_Copy_' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Managed_Copy_Job_Contract::' ), 'Bootstrap may require managed-copy job declarations but must neither construct nor invoke them.' );
$analysis_evidence_contract_source                          = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-analysis-evidence-contract.php' );
$source_import_review_contract_source                       = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-review-contract.php' );
$source_import_review_journal_contract_source               = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-review-journal-contract.php' );
$source_import_review_authority_contract_source             = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-review-authority-contract.php' );
$source_import_review_journal_source                        = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-review-journal.php' );
$source_import_application_contract_source                  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-application-contract.php' );
$source_import_direct_probe_authority_contract_source       = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-direct-probe-authority-contract.php' );
$direct_source_import_application_execution_contract_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php' );
$catalogue_import_policy_contract_source                    = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-catalogue-import-policy-contract.php' );
$blob_store_registry_source                                 = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-blob-store-registry.php' );
$source_import_application_journal_contract_source          = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-application-journal-contract.php' );
$source_import_application_execution_contract_source        = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-application-execution-contract.php' );
$source_import_application_journal_source                   = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-application-journal.php' );
$direct_source_import_application_composer_source           = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-direct-source-import-application-composer.php' );
phase0_contract_inventory_assert( false !== strpos( $analysis_evidence_contract_source, 'class Free_Library_Source_Analysis_Evidence_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $analysis_evidence_contract_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 7' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $analysis_evidence_contract_source ), phase0_contract_inventory_evidence_source( 'const MAX_SNIFFED_BYTES = 1048576' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $analysis_evidence_contract_source ), phase0_contract_inventory_evidence_source( "const EVIDENCE_DOMAIN = 'free-library/source-analysis-evidence/v1'" ) ), 'Analysis-evidence validation must retain its schema-v1, source-schema-v7, one-MiB sniff, and domain-separated boundaries.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_review_contract_source, 'class Free_Library_Source_Import_Review_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_contract_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION     = 7' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_contract_source ), phase0_contract_inventory_evidence_source( 'const MAX_ENTRIES               = 100' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_contract_source ), phase0_contract_inventory_evidence_source( "const REVIEW_INTENT_DOMAIN      = 'free-library/source-import-review-intent/v1'" ) ), 'Source import review must retain its pure schema-v1, source-schema-v7, bounded batch, and domain-separated intent boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $source_import_review_contract_source ) && false === strpos( $source_import_review_contract_source, 'Free_Library_Policy_Service' ) && false === strpos( $source_import_review_contract_source, 'Free_Library_Item_Write_Service' ), 'Source import review must remain pure and detached from transports, I/O, persistence, policy, and catalogue mutation.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_review_journal_contract_source, 'class Free_Library_Source_Import_Review_Journal_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_journal_contract_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 7' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_journal_contract_source ), phase0_contract_inventory_evidence_source( 'const MAX_ENTRIES = 100' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_journal_contract_source ), phase0_contract_inventory_evidence_source( "const ENTRY_SNAPSHOT_DOMAIN = 'free-library/source-import-review-entry-snapshot/v1'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_journal_contract_source ), phase0_contract_inventory_evidence_source( "const REVIEW_SNAPSHOT_DOMAIN = 'free-library/source-import-review-snapshot/v1'" ) ), 'Reviewed-import journal validation must retain its pure bounded reference and domain-separated snapshot contract.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_review_authority_contract_source, 'class Free_Library_Source_Import_Review_Authority_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_authority_contract_source ), phase0_contract_inventory_evidence_source( "'caller_owned' => true" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_authority_contract_source ), phase0_contract_inventory_evidence_source( "'internal_only' => true" ) ) && false !== strpos( $source_import_review_authority_contract_source, "'content_fingerprint'" ), 'Reviewed-entry application authority must retain its exact caller-transaction, internal-only, redacted hand-off contract.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_review_journal_source, 'class Free_Library_Source_Import_Review_Journal' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_review_journal_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 14' ) ) && false !== strpos( $source_import_review_journal_source, 'function create' ) && false !== strpos( $source_import_review_journal_source, 'function inspect' ) && false !== strpos( $source_import_review_journal_source, 'function load_for_application' ) && false !== strpos( $source_import_review_journal_source, 'function load_direct_probe_authority' ) && false !== strpos( $source_import_review_journal_source, 'locator_fingerprint' ) && false !== strpos( $source_import_review_journal_source, 'Free_Library_Transaction_State::is_active' ) && false !== strpos( $source_import_review_journal_source, 'FOR UPDATE' ) && false !== strpos( $source_import_review_journal_source, 'GET_LOCK' ) && false !== strpos( $source_import_review_journal_source, 'source_import_reviews' ) && false !== strpos( $source_import_review_journal_source, 'source_import_entries' ), 'Reviewed-import journal must retain exact v14 operational gating, bounded lock ownership, its path-free application loader, and separate trusted direct locator/size/etag probe.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|proc_open|shell_exec|exec\s*\(|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_import_review_journal_contract_source . "\n" . $source_import_review_authority_contract_source . "\n" . $source_import_review_journal_source ) && false === strpos( $source_import_review_journal_source, 'Free_Library_Policy_Service' ) && false === strpos( $source_import_review_journal_source, 'catalogue_asset_bindings' ) && false === strpos( $source_import_review_journal_source, 'managed_blobs' ) && false === strpos( $source_import_review_journal_source, 'durable_jobs' ) && false === strpos( $source_import_review_journal_source, 'item_versions' ), 'Reviewed-import journal declarations must remain require-only and detached from transports, source bytes, catalogue application, policy, bindings, blobs, and jobs.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_application_contract_source, 'class Free_Library_Source_Import_Application_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_application_contract_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION     = 7' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_application_contract_source ), phase0_contract_inventory_evidence_source( 'const REVIEW_REVISION           = 1' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_application_contract_source ), phase0_contract_inventory_evidence_source( "const APPLICATION_INTENT_DOMAIN = 'free-library/source-import-application-intent/v1'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_application_contract_source ), phase0_contract_inventory_evidence_source( "const COPY_TO_MANAGED_BLOB      = 'copy_to_managed_blob'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_application_contract_source ), phase0_contract_inventory_evidence_source( "const BIND_SOURCE_OBJECT        = 'bind_source_object'" ) ), 'Source import application must retain its pure schema-v1, source-schema-v7, immutable-review, finite-strategy, and domain-separated intent boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_import_application_contract_source ) && false === strpos( $source_import_application_contract_source, 'Free_Library_Policy_Service' ) && false === strpos( $source_import_application_contract_source, 'Free_Library_Catalogue_Asset_Resolver' ) && false === strpos( $source_import_application_contract_source, 'Free_Library_Item_Write_Service' ), 'Source import application intent must remain pure and detached from transports, I/O, persistence, policy, catalogue application, and runtime composition.' );
phase0_contract_inventory_assert( false !== strpos( $catalogue_import_policy_contract_source, 'class Free_Library_Catalogue_Import_Policy_Contract' ) && false !== strpos( phase0_contract_inventory_evidence_source( $catalogue_import_policy_contract_source ), phase0_contract_inventory_evidence_source( "const OPERATION               = 'catalogue.import.apply'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $catalogue_import_policy_contract_source ), phase0_contract_inventory_evidence_source( "const AUTHORITY               = 'canonical_policy_service.catalogue_import_apply'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $catalogue_import_policy_contract_source ), phase0_contract_inventory_evidence_source( "const POLICY_FINGERPRINT_DOMAIN = 'free-library/catalogue-import-policy/v1'" ) ), 'Catalogue-import policy validation must retain its exact explicit-principal operation, authority, and domain-separated decision boundary.' );
phase0_contract_inventory_assert( false !== strpos( $blob_store_registry_source, 'class Free_Library_Blob_Store_Registry' ) && false !== strpos( phase0_contract_inventory_evidence_source( $blob_store_registry_source ), phase0_contract_inventory_evidence_source( "const STORE_KIND_LOCAL   = 'local_private'" ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $blob_store_registry_source ), phase0_contract_inventory_evidence_source( "const IDENTITY_DOMAIN    = 'free-library/blob-store-identity/v1'" ) ) && false !== strpos( $blob_store_registry_source, "array( 'put', 'stat', 'read' )" ) && false !== strpos( $blob_store_registry_source, "hash( 'sha256', \$descriptor['store_id'] )" ), 'Blob-store registry must retain its local-private exact descriptor, required capability, stable server-side identity, and managed-blob relationship boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $catalogue_import_policy_contract_source . "\n" . $blob_store_registry_source ) && false === strpos( $catalogue_import_policy_contract_source, 'Free_Library_Policy_Service' ) && false === strpos( $blob_store_registry_source, '->put(' ) && false === strpos( $blob_store_registry_source, '->stat(' ) && false === strpos( $blob_store_registry_source, '->open_read(' ) && false === strpos( $blob_store_registry_source, '->request_delete(' ), 'Import authority declarations must remain require-only and detached from runtime registration, persistence, policy evaluation, and blob operations.' );
phase0_contract_inventory_assert(
	false !== strpos( $source_import_application_journal_contract_source, 'class Free_Library_Source_Import_Application_Journal_Contract' )
	&& false !== strpos(
		phase0_contract_inventory_evidence_source( $source_import_application_journal_contract_source ),
		phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 9' )
	)
	&& false !== strpos(
		phase0_contract_inventory_evidence_source( $source_import_application_journal_contract_source ),
		phase0_contract_inventory_evidence_source( "const APPLICATION_REF_PREFIX = 'import_application_v1_'" )
	)
	&& false !== strpos( $source_import_application_journal_contract_source, 'function validate_resume_request' ),
	'Import-application journal contract must retain its exact schema-v9, opaque-reference, and revision-aware control boundary.'
);
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_import_application_journal_contract_source ), 'Import-application journal contract must remain pure and detached from transports, persistence, providers, files, and catalogue mutation.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_application_execution_contract_source, 'class Free_Library_Source_Import_Application_Execution_Contract' ) && false !== strpos( $source_import_application_execution_contract_source, 'function validate_begin_copy' ) && false !== strpos( $source_import_application_execution_contract_source, 'function validate_record_blob_ready' ) && false !== strpos( $source_import_application_execution_contract_source, 'function validate_finalize_binding' ), 'Import-application execution contract must retain its internal finite lifecycle command boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_import_application_execution_contract_source ), 'Import-application execution contract must remain pure and detached from transports, persistence, providers, files, and catalogue mutation.' );
phase0_contract_inventory_assert( false !== strpos( $direct_source_import_application_execution_contract_source, 'class Free_Library_Direct_Source_Import_Application_Execution_Contract' ) && false !== strpos( $direct_source_import_application_execution_contract_source, 'function schema' ) && false !== strpos( $direct_source_import_application_execution_contract_source, 'function validate_prepare' ) && false !== strpos( $direct_source_import_application_execution_contract_source, 'function validate_probe_authority' ) && false !== strpos( $direct_source_import_application_execution_contract_source, 'function validate_finalization_receipt' ), 'Direct-source application execution contract must retain its pure prepare/probe/finalization command boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $direct_source_import_application_execution_contract_source ) && false === strpos( $direct_source_import_application_execution_contract_source, 'Free_Library_Policy_Service' ) && false === strpos( $direct_source_import_application_execution_contract_source, 'Free_Library_Source_Registry' ) && false === strpos( $direct_source_import_application_execution_contract_source, 'Free_Library_Catalogue_Asset_Resolver' ), 'Direct-source application execution contract must remain pure and detached from transports, persistence, providers, files, policy, and catalogue mutation.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_direct_probe_authority_contract_source, 'class Free_Library_Source_Import_Direct_Probe_Authority_Contract' ) && false !== strpos( $source_import_direct_probe_authority_contract_source, 'function legacy_authority_keys' ) && false !== strpos( $source_import_direct_probe_authority_contract_source, 'function probe_keys' ) && false !== strpos( $source_import_direct_probe_authority_contract_source, 'function valid_result' ) && false !== strpos( $source_import_direct_probe_authority_contract_source, 'trusted_in_process_only' ), 'Direct-probe authority contract must retain the complete legacy authority plus trusted locator/size/etag proof boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_import_direct_probe_authority_contract_source ) && false === strpos( $source_import_direct_probe_authority_contract_source, 'Free_Library_Policy_Service' ) && false === strpos( $source_import_direct_probe_authority_contract_source, 'Free_Library_Source_Registry' ) && false === strpos( $source_import_direct_probe_authority_contract_source, 'Free_Library_Catalogue_Asset_Resolver' ), 'Direct-probe authority contract must remain pure and detached from transports, persistence, providers, files, policy, and catalogue mutation.' );
phase0_contract_inventory_assert( false !== strpos( $source_import_application_journal_source, 'class Free_Library_Source_Import_Application_Journal' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_import_application_journal_source ), phase0_contract_inventory_evidence_source( 'const SOURCE_SCHEMA_VERSION = 14' ) ) && false !== strpos( $source_import_application_journal_source, 'function prepare' ) && false !== strpos( $source_import_application_journal_source, 'function inspect' ) && false !== strpos( $source_import_application_journal_source, 'function resume' ) && false !== strpos( $source_import_application_journal_source, 'function begin_copy' ) && false !== strpos( $source_import_application_journal_source, 'function load_copy_authority' ) && false !== strpos( $source_import_application_journal_source, 'function record_blob_ready' ) && false !== strpos( $source_import_application_journal_source, 'function finalize_binding' ) && false !== strpos( $source_import_application_journal_source, 'function prepare_direct' ) && false !== strpos( $source_import_application_journal_source, 'function load_direct_probe_authority' ) && false !== strpos( $source_import_application_journal_source, 'function finalize_direct_binding' ) && false !== strpos( $source_import_application_journal_source, 'load_for_application' ) && false !== strpos( $source_import_application_journal_source, 'direct_proof_store' ) && false !== strpos( $source_import_application_journal_source, 'GET_LOCK' ) && false !== strpos( $source_import_application_journal_source, 'START TRANSACTION' ) && false !== strpos( $source_import_application_journal_source, 'catalogue_asset_bindings' ) && false !== strpos( $source_import_application_journal_source, 'source_import_application' ), 'Import-application journal must retain its exact v14 lifecycle, shared review authority, direct prepared/applied path, target/binding reproof, advisory-lock, and transaction boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $source_import_application_journal_source ) && false === strpos( $source_import_application_journal_source, '->put(' ) && false === strpos( $source_import_application_journal_source, '->stat(' ) && false === strpos( $source_import_application_journal_source, '->open_read(' ) && false === strpos( $source_import_application_journal_source, '->request_delete(' ) && false === strpos( $source_import_application_journal_source, 'durable_jobs' ), 'Import-application journal must remain transport-free and detached from source bytes, provider mutation, legacy WordPress catalogue writes, and jobs.' );
phase0_contract_inventory_assert( false !== strpos( $direct_source_import_application_composer_source, 'class Free_Library_Direct_Source_Import_Application_Composer' ) && false !== strpos( $direct_source_import_application_composer_source, 'function execute' ) && 2 <= substr_count( $direct_source_import_application_composer_source, '$this->resolve(' ) && false !== strpos( $direct_source_import_application_composer_source, '->stat(' ) && false !== strpos( $direct_source_import_application_composer_source, 'load_direct_probe_authority' ) && false !== strpos( $direct_source_import_application_composer_source, 'finalize_direct_binding' ), 'Direct-source application composition must retain two registry resolutions, the journal-owned probe, one stat boundary, and exact finalization.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|file_put_contents|fopen|scandir|proc_open|shell_exec|exec\s*\(|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $direct_source_import_application_composer_source ) && false === strpos( $direct_source_import_application_composer_source, '->open_read(' ) && false === strpos( $direct_source_import_application_composer_source, 'Free_Library_Policy_Service' ) && false === strpos( $direct_source_import_application_composer_source, '->put(' ) && false === strpos( $direct_source_import_application_composer_source, '->request_delete(' ), 'Direct-source application composition must remain require-only and detached from transports, bytes, policy, providers, persistence, and deletion.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Source_Import_Application_Journal' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Blob_Store_Registry' ), 'Bootstrap may require import-application declarations but must not compose or register them.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Direct_Source_Import_Application_Execution_Contract' ) && false === strpos( $plugin_bootstrap_source, 'new Free_Library_Source_Import_Direct_Probe_Authority_Contract' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Direct_Source_Import_Application_Execution_Contract::' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Source_Import_Direct_Probe_Authority_Contract::' ), 'Bootstrap may require direct execution declarations but must not construct, register, or invoke them.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Direct_Source_Import_Application_Composer' ) && false === strpos( $plugin_bootstrap_source, 'Free_Library_Direct_Source_Import_Application_Composer::' ), 'Bootstrap may require the direct-source application composer but must not construct, register, or invoke it.' );
$managed_copy_handler_source    = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-import-managed-copy-handler.php' );
$managed_blob_stat_probe_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-managed-blob-stat-probe.php' );
phase0_contract_inventory_assert( false !== strpos( $managed_copy_handler_source, 'class Free_Library_Source_Import_Managed_Copy_Handler' ) && false !== strpos( $managed_copy_handler_source, 'function execute' ) && false !== strpos( $managed_copy_handler_source, 'load_copy_authority' ) && false !== strpos( $managed_copy_handler_source, 'idempotency_fingerprint' ) && false !== strpos( $managed_copy_handler_source, 'recovery_required' ), 'Managed-copy composition must retain its require-only authority, deterministic idempotency, and known-published recovery boundary.' );
phase0_contract_inventory_assert( false !== strpos( $managed_blob_stat_probe_source, 'class Free_Library_Managed_Blob_Stat_Probe' ) && false !== strpos( $managed_blob_stat_probe_source, 'function stat' ) && false === strpos( $managed_blob_stat_probe_source, 'function put' ) && false === strpos( $managed_blob_stat_probe_source, 'function open_read' ) && false === strpos( $managed_blob_stat_probe_source, 'function request_delete' ), 'Managed-blob recovery probe must expose stat only, never provider put, read, or delete methods.' );
phase0_contract_inventory_assert( false === strpos( $plugin_bootstrap_source, 'new Free_Library_Source_Import_Managed_Copy_Handler' ) && 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|proc_open|shell_exec|exec\s*\()\b/is', $managed_copy_handler_source ), 'Managed-copy composition may be required but must remain unregistered and transport-free.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|proc_open|shell_exec|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM)\b/is', $analysis_evidence_contract_source ), 'Analysis-evidence validation must remain pure and detached from transports, persistence, processes, files, and providers.' );
$source_scan_analysis_store_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-scan-analysis-store.php' );
phase0_contract_inventory_assert( false !== strpos( $source_scan_analysis_store_source, 'class Free_Library_Source_Scan_Analysis_Store' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_scan_analysis_store_source ), phase0_contract_inventory_evidence_source( 'SOURCE_SCHEMA_VERSION = 14' ) ) && false !== strpos( $source_scan_analysis_store_source, 'function record' ) && false !== strpos( $source_scan_analysis_store_source, 'function inspect' ) && false !== strpos( $source_scan_analysis_store_source, 'function load_local_analysis_target' ) && false !== strpos( $source_scan_analysis_store_source, "'local_mount'" ) && false !== strpos( $source_scan_analysis_store_source, 'function review_status' ) && false !== strpos( $source_scan_analysis_store_source, 'function cursor_from_payload' ) && false !== strpos( $source_scan_analysis_store_source, 'function cursor_completed' ) && false !== strpos( $source_scan_analysis_store_source, 'traversal_contract_version' ) && false !== strpos( phase0_contract_inventory_evidence_source( $source_scan_analysis_store_source ), phase0_contract_inventory_evidence_source( 'MAX_DUPLICATE_PEERS = 100' ) ), 'Source-scan analysis persistence must retain its verified-v14 immutable evidence, trusted local target, exact canonical completed-session authority, and bounded private duplicate-review operations.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|proc_open|shell_exec|exec\s*\()\b/is', $source_scan_analysis_store_source ) && false === strpos( $source_scan_analysis_store_source, 'Free_Library_Policy_Service' ) && false === strpos( $source_scan_analysis_store_source, 'Free_Library_Catalogue_Asset_Resolver' ), 'Source-scan analysis persistence must remain detached from transports, processes, source-byte access, catalogue composition, and policy.' );
$source_analysis_key_provider_source = phase0_contract_inventory_source( 'free-library/includes/core/interface-free-library-source-analysis-content-key-provider.php' );
$local_mount_source_analyzer_source  = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-source-analyzer.php' );
phase0_contract_inventory_assert( false !== strpos( $source_analysis_key_provider_source, 'interface Free_Library_Source_Analysis_Content_Key_Provider' ) && false !== strpos( $source_analysis_key_provider_source, 'function active_key' ), 'Source-analysis key provider must remain one passive installation-key declaration.' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_source_analyzer_source, 'class Free_Library_Local_Mount_Source_Analyzer' ) && false !== strpos( $local_mount_source_analyzer_source, 'function analyze' ) && false !== strpos( $local_mount_source_analyzer_source, 'function analysis_policy_fingerprint' ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_source_analyzer_source ), phase0_contract_inventory_evidence_source( 'const SNIFF_CEILING_BYTES = 1048576' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_source_analyzer_source ), phase0_contract_inventory_evidence_source( 'const HASH_CEILING_BYTES = 536870912' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_source_analyzer_source ), phase0_contract_inventory_evidence_source( 'const COOPERATIVE_BUDGET_SECONDS = 120.0' ) ) && false !== strpos( $local_mount_source_analyzer_source, 'hrtime( true )' ) && false !== strpos( $local_mount_source_analyzer_source, "free-library/content-fingerprint/v1\\0" ) && false !== strpos( $local_mount_source_analyzer_source, "'load_local_analysis_target'" ) && false !== strpos( $local_mount_source_analyzer_source, "'rb'" ), 'Local source analysis must retain its caller-path-free, fixed-policy, trusted-target, read-only, bounded byte-analysis protocol.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|proc_open|shell_exec|exec\s*\(|ZipArchive|finfo|mime_content_type)\b/is', $source_analysis_key_provider_source . "\n" . $local_mount_source_analyzer_source ) && false === strpos( $local_mount_source_analyzer_source, 'Free_Library_Policy_Service' ) && false === strpos( $local_mount_source_analyzer_source, 'Free_Library_Catalogue_Asset_Resolver' ), 'Local source analysis must remain require-only and detached from transports, processes, archive/MIME helpers, catalogue composition, and policy.' );
$local_mount_import_reader_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-mount-import-reader.php' );
phase0_contract_inventory_assert( false !== strpos( $local_mount_import_reader_source, 'class Free_Library_Local_Mount_Import_Reader' ) && false !== strpos( $local_mount_import_reader_source, 'function prehash' ) && false !== strpos( $local_mount_import_reader_source, 'function stream' ) && false !== strpos( $local_mount_import_reader_source, 'load_local_analysis_target' ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_import_reader_source ), phase0_contract_inventory_evidence_source( 'const COOPERATIVE_BUDGET_SECONDS = 120.0' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_import_reader_source ), phase0_contract_inventory_evidence_source( 'const RECEIPT_TTL_SECONDS = 300.0' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_import_reader_source ), phase0_contract_inventory_evidence_source( 'const MAX_ACTIVE_RECEIPTS = 8' ) ) && false !== strpos( phase0_contract_inventory_evidence_source( $local_mount_import_reader_source ), phase0_contract_inventory_evidence_source( "'integrity' => \$digest" ) ) && false !== strpos( $local_mount_import_reader_source, 'valid_consumer_ack' ), 'Local import reading must retain its require-only two-pass, protected-target, cooperative-deadline, bounded-receipt, raw-integrity, and exact-consumer-acknowledgement boundary.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|proc_open|shell_exec|exec\s*\(|wp_insert_post|wp_update_post|wp_delete_post)\b/is', $local_mount_import_reader_source ) && false === strpos( $local_mount_import_reader_source, 'Free_Library_Policy_Service' ) && false === strpos( $local_mount_import_reader_source, 'Free_Library_Catalogue_Asset_Resolver' ) && false === strpos( $local_mount_import_reader_source, 'idempotency_fingerprint' ), 'Local import reading must remain detached from runtime registration, transports, process execution, policy, catalogue composition, and blob idempotency.' );
$ordered_spool_store_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-scan-spool-store.php' );
phase0_contract_inventory_assert( false !== strpos( $ordered_spool_store_source, 'class Free_Library_Source_Scan_Spool_Store' ) && false !== strpos( $ordered_spool_store_source, 'function create' ) && false !== strpos( $ordered_spool_store_source, 'function inspect' ) && false !== strpos( $ordered_spool_store_source, 'function prepare_manifest' ) && false !== strpos( $ordered_spool_store_source, 'function declare_manifest' ) && false !== strpos( $ordered_spool_store_source, 'function append_ordered_batch' ) && false !== strpos( $ordered_spool_store_source, 'function mark_ready' ) && false !== strpos( $ordered_spool_store_source, 'function load_page' ) && false !== strpos( $ordered_spool_store_source, 'function prepare_cleanup' ) && false !== strpos( $ordered_spool_store_source, 'function terminalize' ) && false !== strpos( $ordered_spool_store_source, 'function cleanup' ), 'Ordered spool persistence must retain every bounded lifecycle operation.' );
phase0_contract_inventory_assert( false !== strpos( $ordered_spool_store_source, 'source_scan_spools' ) && false !== strpos( $ordered_spool_store_source, 'source_scan_spool_entries' ) && 1 === preg_match( '/\bSOURCE_SCHEMA_VERSION\s*=\s*14\s*;/', $ordered_spool_store_source ), 'Ordered spool persistence must remain explicitly bound to the verified v14 source schema.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|proc_open|shell_exec|exec\s*\()\b/is', $ordered_spool_store_source ) && false === strpos( $ordered_spool_store_source, 'Free_Library_Source_Registry' ) && false === strpos( $ordered_spool_store_source, 'Free_Library_Policy_Service' ), 'Ordered spool persistence must remain detached from transports, processes, files, providers, and policy.' );
$linux_sqlite_find_producer_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-linux-sqlite-find-producer.php' );
phase0_contract_inventory_assert( false !== strpos( $linux_sqlite_find_producer_source, 'implements Free_Library_Ordered_Spool_Producer' ) && false !== strpos( $linux_sqlite_find_producer_source, 'linux_sqlite_find' ) && false !== strpos( $linux_sqlite_find_producer_source, 'inspect_for_producer' ) && false !== strpos( $linux_sqlite_find_producer_source, 'append_ordered_batch' ) && false !== strpos( $linux_sqlite_find_producer_source, 'mark_ready' ), 'Linux SQLite find orchestration must retain its passive protocol, exact private-state, and canonical spool-store boundaries.' );
phase0_contract_inventory_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_)\b/is', $linux_sqlite_find_producer_source ) && false === strpos( $linux_sqlite_find_producer_source, 'Free_Library_Policy_Service' ), 'Linux SQLite find orchestration must remain detached from runtime registration, transports, providers, and policy.' );
foreach ( array( 'class-free-library-rest-items-controller.php', 'class-free-library-rest-reader-controller.php', 'class-free-library-rest-uploads-controller.php', 'class-free-library-google-drive-api.php', 'class-free-library-mcp-server.php', 'class-free-library-lms-adapter.php', 'class-free-library-lms-authoring-adapter.php' ) as $legacy_source_caller ) {
	$legacy_source_caller_path   = false !== strpos( $legacy_source_caller, 'rest-' )
		? 'free-library/includes/rest-api/' . $legacy_source_caller
		: ( false !== strpos( $legacy_source_caller, 'lms-' ) ? 'free-library/includes/core/' . $legacy_source_caller : 'free-library/includes/' . $legacy_source_caller );
	$legacy_source_caller_source = phase0_contract_inventory_source( $legacy_source_caller_path );
	phase0_contract_inventory_assert( false === strpos( $legacy_source_caller_source, 'Free_Library_Source_Registry' ) && false === strpos( $legacy_source_caller_source, 'Free_Library_Source_Configuration_Store' ) && false === strpos( $legacy_source_caller_source, 'Free_Library_Source_Secret_Store' ) && false === strpos( $legacy_source_caller_source, 'Free_Library_Catalogue_Asset_Resolver' ), "{$legacy_source_caller_path} must not call protected source services before its migration slice." );
}
phase0_contract_inventory_assert( 0 === preg_match( '/new\s+(?:Free_Library_Source_(?:Scan_Analysis_Store|Scan_Spool_Store|Import_Review_Journal)|Free_Library_Managed_Blob_Cleanup_Request_Journal|Free_Library_Catalogue_Asset_Resolver|Free_Library_Local_Mount_(?:Spool_Binding|Source_Analyzer|Ready_Spool_Scan_Enumerator|Direct_Delivery_Service)|Free_Library_Local_Private_(?:Blob_Store|Delivery_Service)|Free_Library_Linux_Sqlite_Find_Producer)\b/', $runtime_construction_source ), 'Protected asset-resolution, local-mount direct-delivery, local-private, analysis, review-journal, cleanup-request journal, and ordered-spool services must remain uninstantiated by runtime code before their composition slices.' );
$source_composition_source       = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-composition.php' );
$source_service_source           = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-source-service.php' );
$local_source_files_source       = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-local-source-files.php' );
$runtime_without_source_composition = str_replace( $source_composition_source, '', $runtime_construction_source );
phase0_contract_inventory_assert( 0 === preg_match( '/new\s+Free_Library_(?:Source_(?:Registry|Configuration_Store|Secret_Store|Secret_Crypto|Configuration_Handler_Registry)|Local_Mount_Configuration_Handler)\b/', $runtime_without_source_composition ), 'Only the source composition slice may construct the source registry, configuration store, secret store and local-mount configuration handler.' );
$source_opener_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-source-opener.php' );
phase0_contract_inventory_assert( 0 === preg_match( '/new\s+Free_Library_Local_Mount_Allowlist\b/', str_replace( $source_opener_source, '', $runtime_without_source_composition ) ), 'Only the source composition and the source opener may construct the allowlist.' );
phase0_contract_inventory_assert( 0 === preg_match( '/new\s+Free_Library_Local_Mount_(?:Source|Scan_Enumerator)\b/', str_replace( array( $local_source_files_source, $source_service_source ), '', $runtime_without_source_composition ) ), 'Only the source composition, the server-folder source files and the source service may construct the local-mount source and scan enumerator.' );
$runtime_construction_without_runner_trigger = str_replace( $durable_job_runner_trigger_source, '', $runtime_construction_source );
phase0_contract_inventory_assert( 1 === substr_count( $durable_job_runner_trigger_source, 'new Free_Library_Durable_Job_Handler_Registry' ) && 1 === substr_count( $durable_job_runner_trigger_source, 'new Free_Library_Durable_Job_Database_Store' ) && 1 === substr_count( $durable_job_runner_trigger_source, 'new Free_Library_Durable_Job_Executor' ) && 1 === substr_count( $durable_job_runner_trigger_source, 'new Free_Library_Durable_Job_Runner' ) && 0 === preg_match( '/new\s+Free_Library_Durable_Job_(?:Handler_Registry|Database_Store|Executor|Runner)\b/', $runtime_construction_without_runner_trigger ), 'Only the runner trigger composition may construct the durable-job store, registry, executor and runner.' );

$display_profile = $inventory['public_localized_configuration_exposure']['display_profile'] ?? null;
phase0_contract_inventory_assert(
    is_array( $display_profile )
    && 'freeLibraryDisplaySettings' === $display_profile['javascript_object']
    && array( 'installationUrl', 'storagePolicy' ) === $display_profile['exposed_fields']
    && 'effective_strictest_appearance_delivery_policy_not_browser_persistence_status' === $display_profile['storage_authority']
    && 'versioned_profile_only_per_installation_key_no_user_document_or_credential_data' === $display_profile['client_storage']
    && in_array( 'no_shared_ecosystem_appearance_write', $display_profile['limits'], true )
    && in_array( 'physical_device_and_deployment_acceptance_separate', $display_profile['limits'], true ),
    'Library display must expose only public installation/storage authority and retain its own private-free browser preference owner.'
);

$localized_exposure = $inventory['public_localized_configuration_exposure'];
phase0_contract_inventory_assert(
	array(
		'path'   => 'free-library/includes/class-free-library-frontend-assets.php',
		'anchor' => 'Free_Library_Frontend_Assets::enqueue_app_assets',
	) === $localized_exposure['bootstrap'],
	'Public bootstrap inventory must follow the active asset owner.'
);
$localized_option_keys = array_column( $localized_exposure['option_projections'], 'key', 'option' );
phase0_contract_inventory_assert( ! isset( $localized_option_keys['free_library_google_drive_folder_id'] ) && 'direct_upload_threshold_bytes' === $localized_option_keys['free_library_direct_upload_threshold'], 'Public option projections must retire the folder identifier and retain only the consumed byte threshold.' );
$localized_option_names = array_map(
	static function ( $entry ) {
		return $entry['option'];
	},
	$inventory['public_localized_configuration_exposure']['option_projections']
);
phase0_contract_inventory_assert( $localized_option_names === array_values( array_unique( $localized_option_names ) ), 'Public localized-option projections must be unique.' );
foreach ( $localized_option_names as $option_name ) {
	phase0_contract_inventory_assert( array_key_exists( $option_name, $configuration ), "Every localized option projection must have a configuration descriptor: {$option_name}" );
	phase0_contract_inventory_assert( 'server_only_secret' !== $configuration[ $option_name ]['sensitivity'], "A secret option must never be localized publicly: {$option_name}" );
}

$inventory_sources = array();
phase0_contract_inventory_collect_sources( $inventory, $inventory_sources );
foreach ( $inventory_sources as $source_reference ) {
	$source       = phase0_contract_inventory_source( $source_reference['path'] );
	$anchor_parts = explode( '::', $source_reference['anchor'], 2 );
	foreach ( $anchor_parts as $anchor_part ) {
		if ( 1 === preg_match( '/[^A-Za-z0-9_]/', $anchor_part ) ) {
			// Dynamic registration expressions (for example a per-domain
			// gettext hook) cannot appear literally; every named fragment
			// must still trace to the source file. Exact expression equality
			// against the parsed registration is asserted separately above.
			$fragments = preg_split( '/[^A-Za-z0-9_]+/', $anchor_part );
			foreach ( $fragments as $fragment ) {
				if ( 2 > strlen( (string) $fragment ) ) {
					continue;
				}
				phase0_contract_inventory_assert( false !== strpos( $source, $fragment ), "Inventory anchor fragment {$fragment} of {$source_reference['anchor']} must remain in {$source_reference['path']}." );
			}
			continue;
		}
		phase0_contract_inventory_assert( false !== strpos( $source, $anchor_part ), "Inventory anchor {$source_reference['anchor']} must remain in {$source_reference['path']}." );
	}
}

$bootstrap = phase0_contract_inventory_source( 'free-library/free-library.php' );
foreach ( array( 'class-free-library-policy-contract.php', 'class-free-library-configuration-contract.php' ) as $filename ) {
	phase0_contract_inventory_assert( 1 === substr_count( $bootstrap, $filename ), "Bootstrap must require {$filename} exactly once." );
}
phase0_contract_inventory_assert( false === strpos( $bootstrap, 'Free_Library_Policy_Contract::' ), 'Bootstrap must not invoke the policy contract.' );
phase0_contract_inventory_assert( false === strpos( $bootstrap, 'Free_Library_Configuration_Contract::' ), 'Bootstrap must not invoke the configuration contract.' );

$migration_lifecycle = $inventory['migration_and_lifecycle'] ?? null;
phase0_contract_inventory_assert( is_array( $migration_lifecycle ), 'Migration/lifecycle inventory must be present.' );
phase0_contract_inventory_assert( 1 === $migration_lifecycle['schema_version'], 'Migration/lifecycle inventory must expose schema version 1.' );
phase0_contract_inventory_assert( true === $migration_lifecycle['scope']['characterization_only'] && true === $migration_lifecycle['scope']['source_checked'], 'Migration/lifecycle inventory must remain source-checked characterization metadata.' );
phase0_contract_inventory_assert( false === $migration_lifecycle['scope']['live_execution_performed'], 'Migration/lifecycle inventory must not claim live execution.' );

$record_fields = array( 'id', 'family', 'trigger', 'source', 'exact_order', 'reads', 'writes', 'automatic', 'mutation_posture', 'transaction_posture', 'failure_behavior', 'idempotency', 'operator_gate', 'status' );
$status_values = $migration_lifecycle['scope']['status_vocabulary'];
$record_ids    = array();
foreach ( $migration_lifecycle['records'] as $record ) {
	phase0_contract_inventory_assert( $record_fields === array_keys( $record ), "Migration/lifecycle record {$record['id']} must expose the exact characterization fields." );
	phase0_contract_inventory_assert( ! in_array( $record['id'], $record_ids, true ), "Migration/lifecycle record {$record['id']} must be unique." );
	phase0_contract_inventory_assert( in_array( $record['status'], $status_values, true ), "Migration/lifecycle record {$record['id']} must use a known status." );
	phase0_contract_inventory_assert( is_array( $record['exact_order'] ) && ( 'historical_upgrade_methods' === $record['id'] ? array() === $record['exact_order'] : array() !== $record['exact_order'] ), "Migration/lifecycle record {$record['id']} must retain its applicable exact order metadata." );
	foreach ( array( 'reads', 'writes' ) as $direction ) {
		phase0_contract_inventory_assert( array( 'tables', 'columns', 'options' ) === array_keys( $record[ $direction ] ), "Migration/lifecycle record {$record['id']} {$direction} must classify tables, columns, and options." );
	}
	$record_ids[] = $record['id'];
}
$expected_migration_record_ids = array( 'activation', 'deactivation', 'upgrade_check', 'migration_run', 'historical_upgrade_methods', 'pre_1_7_early_return', 'migration_type_seed', 'database_type_seed', 'language_seed', 'shared_access_index_repair', 'author_role_index_repair', 'generic_column_migrators', 'legacy_source_migrators', 'localization_preflight', 'localization_apply', 'localization_verify', 'youtube_conversion_plan', 'youtube_conversion_apply_core', 'youtube_conversion_restore_core', 'youtube_conversion_command_completion', 'youtube_conversion_cli_transport', 'private_maintenance_manifest_file', 'reading_workspace_preflight', 'reading_workspace_apply', 'reading_workspace_verify', 'local_storage_migration', 'media_visibility_reconciliation', 'external_media_cleanup_journal', 'cover_thumbnail_migration', 'google_credential_migration', 'scheduled_daily_gc', 'scheduled_google_refresh', 'scheduled_media_deletion_retry', 'scheduled_external_media_cleanup', 'scheduled_cover_queue', 'scheduled_periodical_cover_collages', 'scheduled_subtitle_sync', 'migration_state', 'translation_retirement' );
phase0_contract_inventory_assert( $expected_migration_record_ids === $record_ids, 'Migration/lifecycle inventory must retain the complete reviewed family and source-review order.' );
$migration_records_by_id  = array_column( $migration_lifecycle['records'], null, 'id' );
$generic_migration_record = $migration_records_by_id['generic_column_migrators'];
phase0_contract_inventory_assert( 'verified' === $generic_migration_record['status'] && 'retired_backfill' === $generic_migration_record['family'], 'Generic-column migrators must be recorded as retired.' );
foreach ( array( 'reads', 'writes' ) as $operation ) {
	phase0_contract_inventory_assert(
		array(
			'tables'  => array(),
			'columns' => array(),
			'options' => array(),
		) === $generic_migration_record[ $operation ],
		'Retired generic-column migrators must have no runtime effects.'
	);
}

phase0_contract_inventory_assert( 'verified' === $migration_records_by_id['translation_retirement']['status'], 'Translation retirement inventory must retain its verified bounded conversion and recovery contract.' );
phase0_contract_inventory_assert( 'retired' === $migration_records_by_id['historical_upgrade_methods']['status'], 'Historical pre-1.7 upgrade methods must remain retired after their unreachable callers are removed.' );
phase0_contract_inventory_assert( 'verified' === $migration_records_by_id['pre_1_7_early_return']['status'], 'The pre-1.7 early-return branch itself must remain classified as reachable verified behavior.' );
phase0_contract_inventory_assert( 'fresh activation directly invokes Database::insert_default_terms after Database::create_tables' === $migration_records_by_id['database_type_seed']['trigger'], 'Database default-term seeding must not be misrepresented as an inner Database::create_tables call.' );
phase0_contract_inventory_assert( array() === $migration_records_by_id['deactivation']['reads']['options'] && array() === $migration_records_by_id['deactivation']['writes']['options'], 'Deactivation must not claim that clearing the cover schedule reads or clears the retained queue option.' );

$canonical_ddl_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-database.php' );
$legacy_ddl_source    = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-migration.php' );
phase0_contract_inventory_assert( 28 === phase0_contract_inventory_literal_create_table_count( $canonical_ddl_source, 'Canonical database DDL' ), 'Canonical Database::create_tables must retain exactly twenty-eight literal CREATE TABLE statements.' );
phase0_contract_inventory_assert( 13 === phase0_contract_inventory_literal_create_table_count( $legacy_ddl_source, 'Legacy migration DDL' ), 'Legacy Migration::create_tables must retain exactly thirteen literal CREATE TABLE statements.' );
$reading_workspace_schema = phase0_contract_inventory_method_body_text( $canonical_ddl_source, 'ensure_reading_workspace_schema', 'Reading workspace schema ensure' );
$reading_workspace_status = phase0_contract_inventory_method_body_text( $canonical_ddl_source, 'reading_workspace_schema_status', 'Reading workspace schema status' );
phase0_contract_inventory_assert( 1 === substr_count( $canonical_ddl_source, 'CREATE TABLE $table_reading_progress' ) && 1 === substr_count( $canonical_ddl_source, 'CREATE TABLE $table_reading_annotations' ), 'Reading workspace DDL must have one canonical progress and annotations definition.' );
phase0_contract_inventory_assert( false !== strpos( $reading_workspace_schema, 'create_reading_workspace_tables(' ) && false !== strpos( $reading_workspace_schema, 'reading_workspace_schema_status()' ), 'Reading workspace explicit schema maintenance must reuse canonical DDL and verify postconditions.' );
phase0_contract_inventory_assert( false !== strpos( $reading_workspace_status, 'SHOWINDEXFROM%iWHEREKey_name=%s' ) && false !== strpos( $reading_workspace_status, '$annotations_table,\'item_location\'' ), 'Reading workspace schema status must inspect the item_location index.' );
$reading_workspace_migration_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-reading-workspace-migration.php' );
phase0_contract_inventory_assert( false !== strpos( $reading_workspace_migration_source, "WHERE id > %d AND (sort_key IS NULL OR sort_key = '') ORDER BY id ASC LIMIT %d" ) && false !== strpos( $reading_workspace_migration_source, "WHERE id = %d AND (sort_key IS NULL OR sort_key = '') AND BINARY locator_json = BINARY %s" ), 'Reading workspace maintenance must keep bounded keyset reads and byte-exact stale-safe conditional writes.' );
phase0_contract_inventory_assert( array( 'read progress/annotation schema status', 'if annotations table or sort_key is absent, return migration-required report without a row scan', 'scan blank sort_key rows in bounded id-keyset pages', 'classify derivable and unresolved locator values', 'return a complete read-only report' ) === $migration_records_by_id['reading_workspace_preflight']['exact_order'], 'Reading workspace preflight inventory must match the read-only full-audit sequence.' );
phase0_contract_inventory_assert( array( 'reconcile canonical progress/annotation DDL', 'read and require complete post-schema status', 'select one bounded id-keyset page of blank sort_key rows', 'derive canonical locator sort keys', 'conditionally update only sort_key when id, blank state, and byte-exact locator still match', 'report updated, stale, unresolved, error, and continuation counts' ) === $migration_records_by_id['reading_workspace_apply']['exact_order'], 'Reading workspace apply inventory must match the canonical-DDL and stale-safe bounded-write sequence.' );
phase0_contract_inventory_assert( array( 'read progress/annotation schema status', 'fail verification when schema is incomplete', 'scan blank sort_key rows in bounded id-keyset pages', 'classify derivable and unresolved locator values', 'verify only when no scan errors or derivable blanks remain' ) === $migration_records_by_id['reading_workspace_verify']['exact_order'], 'Reading workspace verify inventory must match the read-only full-verification sequence.' );
phase0_contract_inventory_assert( array() === $migration_records_by_id['reading_workspace_preflight']['writes']['tables'] && array() === $migration_records_by_id['reading_workspace_verify']['writes']['tables'] && array( 'free_library_reading_progress', 'free_library_reading_annotations' ) === $migration_records_by_id['reading_workspace_apply']['writes']['tables'], 'Reading workspace inventory must isolate schema/data writes to explicit apply.' );
$reading_controller_source = phase0_contract_inventory_source( 'free-library/includes/rest-api/class-free-library-rest-reading-controller.php' );
$reading_get_annotations   = phase0_contract_inventory_method_body_text( $reading_controller_source, 'get_annotations', 'Reading annotations GET' );
phase0_contract_inventory_assert( false === strpos( $reading_get_annotations, '$wpdb->update(' ) && false === strpos( $reading_get_annotations, '$wpdb->query(' ) && false === strpos( $reading_get_annotations, 'ensure_' ) && false === stripos( $reading_get_annotations, 'ALTER TABLE' ) && false === strpos( $reading_get_annotations, 'backfill_annotation_sort_keys' ), 'Reading annotations GET must remain read-only and must not contain request-time DDL or sort-key backfill.' );
phase0_contract_inventory_assert( false !== strpos( $reading_controller_source, 'Free_Library_Reading_Workspace_Migration::derive_sort_key' ), 'Reading controller sort-key derivation must delegate to the canonical reading-workspace migration service.' );
$reading_workspace_cli_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-cli.php' );
phase0_contract_inventory_assert( false !== strpos( $reading_workspace_cli_source, '@subcommand reading-workspace-migration' ) && false !== strpos( $reading_workspace_cli_source, 'Free_Library_Reading_Workspace_Migration::apply(' ) && false !== strpos( $reading_workspace_cli_source, "'apply' === \$phase && ! isset( \$assoc_args['yes'] )" ), 'Reading workspace maintenance must remain an explicit --yes WP-CLI command.' );
$canonical_ddl = $migration_lifecycle['ddl_builders']['canonical_database_service'];
$legacy_ddl    = $migration_lifecycle['ddl_builders']['legacy_migration_builder'];
phase0_contract_inventory_assert( 28 === $canonical_ddl['literal_create_table_count'] && 29 === $canonical_ddl['table_mapping_count'], 'Canonical DDL inventory must retain the exact 28/29 statement-to-map split.' );
$canonical_mapping_keys = array_map(
	static function ( $match ) {
		return $match[1];
	},
	$table_matches
);
phase0_contract_inventory_assert( $canonical_mapping_keys === $canonical_ddl['table_mapping_keys'], 'Canonical DDL mapping keys must match get_table_name source order rather than only a hard-coded count.' );
phase0_contract_inventory_assert( array() === $canonical_ddl['omitted_mapping_keys'], 'Canonical DDL inventory must record no omitted mapping key.' );
phase0_contract_inventory_assert( array() === $legacy_ddl['term_columns_only_here'], 'Legacy DDL inventory must record that the canonical service now owns the term columns too.' );
phase0_contract_inventory_assert( 13 === $legacy_ddl['literal_create_table_count'], 'Legacy DDL inventory must retain thirteen statements.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_method_body_text( $canonical_ddl_source, 'create_tables', 'Canonical Database DDL' ), 'return$this->ensure_shared_access_unique_index();' ), 'Canonical Database::create_tables must retain the shared-access return gate.' );

$migration_boolean_adapter = phase0_contract_inventory_method_body_text( $legacy_ddl_source, 'run', 'Migration boolean adapter' );
$migration_run             = phase0_contract_inventory_method_body_text( $legacy_ddl_source, 'run_result', 'Diagnostic migration runner' );
phase0_contract_inventory_assert( 'returntrue===self::run_result($mode);' === $migration_boolean_adapter, 'Migration::run must remain a strict boolean adapter that forwards the selected seed mode to run_result.' );
phase0_contract_inventory_assert_order(
	$migration_run,
	array( 'self::validate_seed_mode($mode)', "'legacy_schema'", 'self::create_tables();', "'canonical_schema'", 'Free_Library_Database::instance()->create_tables()', "'schema_alignment'", 'self::align_schema_definitions();', "'secret_option_autoload'", 'self::disable_secret_option_autoload();', "'default_types'", 'self::seed_default_types($mode);', "'versions_schema'", 'self::update_versions_schema();', "'author_relationship_order_schema'", 'self::ensure_author_relationship_order_schema();', "'local_cover_columns'", 'self::ensure_local_cover_columns();', "'content_languages'", 'self::seed_content_languages();', "'localization_record_backfill'", 'Free_Library_Localization_Record_Migration::backfill()', 'catch(Throwable$error)', 'if($stage[2]&&true!==$result)', 'returntrue;' ),
	'Migration::run_result'
);
phase0_contract_inventory_assert( array( 'run defaults to preserve_existing and forwards the selected mode to run_result', 'run_result validates the closed seed mode before any stage', 'run_result stage: create_tables (legacy builder)', 'run_result stage: Database::create_tables (canonical builder)', 'run_result stage: align_schema_definitions (indexes and item_versions columns)', 'run_result stage: disable_secret_option_autoload (Google secrets)', 'run_result stage: seed_default_types (selected mode)', 'run_result stage: update_versions_schema', 'run_result stage: ensure_author_relationship_order_schema', 'run_result stage: ensure_local_cover_columns', 'run_result stage: seed_content_languages', 'run_result stage: localization_record_backfill (record backfill)', 'each stage Throwable returns a bounded stage failure', 'canonical schema and selected seed result must be literal true', 'diagnostic success returns true' ) === $migration_records_by_id['migration_run']['exact_order'], 'Migration runner inventory order must match the independently probed source sequence.' );
phase0_contract_inventory_assert( false === strpos( $migration_run, 'if(!self::create_tables())' ), 'Migration::run_result must not invent a legacy-builder return gate.' );
phase0_contract_inventory_assert( false !== strpos( $migration_run, 'self::stage_failure($stage[0])' ), 'Migration::run_result must convert observable stage failures to bounded diagnostics.' );
$reconciliation_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-reconciliation.php' );
$reconciliation_apply  = phase0_contract_inventory_method_body_text( $reconciliation_source, 'apply', 'Reconciliation apply' );
phase0_contract_inventory_assert( false !== strpos( $reconciliation_apply, '$migration=Free_Library_Migration::run_result()' ) && false !== strpos( $reconciliation_apply, 'if(true!==$migration)' ), 'Reconciliation::apply must gate work on the diagnostic migration result.' );

$bootstrap_source = phase0_contract_inventory_source( 'free-library/free-library.php' );
$activation       = phase0_contract_inventory_method_body_text( $bootstrap_source, 'activate', 'Plugin activation' );
phase0_contract_inventory_assert_order( $activation, array( 'Free_Library_Installation_Lifecycle::classify_activation()', '$db_manager->create_tables()', '$db_manager->insert_default_terms()', 'if(Free_Library_Migration::run(Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING)){update_option(\'free_library_version\',FREE_LIBRARY_VERSION);update_option(\'free_library_localization_migration_pending\',\'no\');Free_Library_Installation_Lifecycle::mark_ready(FREE_LIBRARY_VERSION);}' ), 'Plugin activation marked-fresh order' );
phase0_contract_inventory_assert( false !== strpos( $activation, 'Free_Library_Installation_Lifecycle::STATUS_INITIALIZING===$lifecycle_status' ) && false !== strpos( $activation, 'false===$items_table_exists' ), 'Marked activation must bootstrap initializing state and inspect a ready marker for a verified missing items table only.' );
phase0_contract_inventory_assert_order( $activation, array( 'false===$items_table_exists', 'Free_Library_Installation_Lifecycle::prepare_storage_recovery()', '$db_manager->create_tables()' ), 'Plugin activation ready-marker recovery order' );
phase0_contract_inventory_assert( false !== strpos( $activation, '$this->ensure_cron_schedules();return;' ), 'Marked activation must schedule cron and return before legacy page/rewrite work.' );
$marked_activation_end = strpos( $activation, '$this->ensure_cron_schedules();return;' );
$marked_activation     = substr( $activation, 0, $marked_activation_end );
$legacy_activation     = substr( $activation, $marked_activation_end );
foreach ( array( 'free_library_localization_enabled', 'free_library_variant_player_enabled' ) as $feature_option ) {
	phase0_contract_inventory_assert( false === strpos( $marked_activation, "add_option('{$feature_option}',false)" ), "Marked activation must leave {$feature_option} absent." );
	phase0_contract_inventory_assert( false !== strpos( $legacy_activation, "add_option('{$feature_option}',false)" ), "Legacy activation must retain its {$feature_option}=false compatibility write." );
}
phase0_contract_inventory_assert(
	array(
		'classify strict lifecycle marker and bounded prior footprint before DDL',
		'marked initializing: require storage bootstrap',
		'marked ready: verified-absent items table then exact-CAS marker to initializing before bootstrap',
		'marked bootstrap: Database::create_tables',
		'marked bootstrap: Database::insert_default_terms',
		'marked bootstrap: Migration::run initialize_missing',
		'marked success: write and raw-verify version/pending=no, then exact-CAS marker to ready',
		'marked fresh: leave localization and variant feature options absent',
		'marked fresh: ensure cron schedules and return without page or rewrite mutation',
		'legacy: inspect items table',
		'legacy fresh: Database::create_tables',
		'legacy fresh: Database::insert_default_terms',
		'legacy fresh: Migration::run legacy_overwrite',
		'legacy fresh success: write version and pending=no',
		'legacy pre-1.7: pending=yes',
		'legacy: add localization_enabled=false',
		'legacy: add variant_player_enabled=false',
		'legacy: ensure Catalogue page and page_id',
		'legacy: init rewrite',
		'legacy: ensure cron schedules',
		'legacy: flush rewrite rules',
	) === $migration_records_by_id['activation']['exact_order'],
	'Activation inventory order must match both independently probed lifecycle branches.'
);
phase0_contract_inventory_assert( array( 'free_library_installation_lifecycle', 'free_library_version', 'free_library_localization_migration_pending', 'free_library_page_id' ) === $migration_records_by_id['activation']['reads']['options'], 'Activation inventory must include lifecycle provenance, marked-bootstrap postconditions, and retained legacy option reads.' );
phase0_contract_inventory_assert( in_array( 'free_library_installation_lifecycle', $migration_records_by_id['activation']['writes']['options'], true ), 'Activation inventory must include its private lifecycle marker writer.' );
phase0_contract_inventory_assert( false !== strpos( $activation, 'elseif(version_compare(get_option(\'free_library_version\',\'0.0.0\'),\'1.7.0\',\'<\')){update_option(\'free_library_localization_migration_pending\',\'yes\');' ), 'Plugin activation must retain its legacy pre-1.7 pending gate.' );
$deactivation = phase0_contract_inventory_method_body_text( $bootstrap_source, 'deactivate', 'Plugin deactivation' );
phase0_contract_inventory_assert_order( $deactivation, array( 'Free_Library_Cover_Derivatives::clear_scheduled_jobs();', 'Free_Library_Periodical_Cover_Collage::clear_scheduled_jobs();', 'wp_clear_scheduled_hook(\'free_library_daily_gc\');', 'wp_clear_scheduled_hook(\'free_library_refresh_google_tokens\');', 'wp_clear_scheduled_hook(\'free_library_run_durable_jobs\');', 'flush_rewrite_rules();' ), 'Plugin deactivation order' );
phase0_contract_inventory_assert( false === strpos( $deactivation, 'free_library_scan_source' ), 'Deactivation must keep the timed scans: each event is the setting of a source.' );
phase0_contract_inventory_assert( array( 'Cover_Derivatives::clear_scheduled_jobs', 'Periodical_Cover_Collage::clear_scheduled_jobs', 'clear daily GC', 'clear Google token refresh', 'clear durable job runner', 'flush rewrite rules' ) === $migration_records_by_id['deactivation']['exact_order'], 'Deactivation inventory order must match the independently probed lifecycle source.' );

$upgrade = phase0_contract_inventory_method_body_text( $bootstrap_source, 'upgrade_check', 'Upgrade check' );
phase0_contract_inventory_assert( false !== strpos( $upgrade, 'if(version_compare($stored_version,\'1.7.0\',\'<\')){update_option(\'free_library_localization_migration_pending\',\'yes\');add_option(\'free_library_localization_enabled\',false);add_option(\'free_library_variant_player_enabled\',false);return;}' ), 'Upgrade check must retain the pre-1.7 early return and disabled feature flags.' );
phase0_contract_inventory_assert_order( $upgrade, array( '$this->ensure_cron_schedules();', '$stored_version=get_option(\'free_library_version\',\'0.0.0\');', 'if(version_compare($stored_version,\'1.7.0\',\'<\'))', 'if(!version_compare($stored_version,FREE_LIBRARY_VERSION,\'<\')){return;}', 'if(!$this->acquire_upgrade_lock($upgrade_lock,$lock_value)){return;}', 'if(!Free_Library_Migration::run()){', 'if(version_compare($stored_version,\'1.7.178\',\'<\')){if(!Free_Library_Privacy_Service::retire_reader_depth_meta()){', 'if(version_compare($stored_version,\'1.7.13\',\'<\')){update_option(\'free_library_needs_flush\',\'true\');}', 'if(version_compare($stored_version,\'1.7.188\',\'<\')){update_option(\'free_library_needs_flush\',\'true\');}', 'update_option(\'free_library_version\',FREE_LIBRARY_VERSION);', 'delete_option($upgrade_lock);' ), 'Upgrade current order' );
phase0_contract_inventory_assert( 1 === substr_count( $upgrade, 'Free_Library_Migration::run()' ) && false === strpos( $upgrade, 'Free_Library_Migration::seed_default_types()' ), 'Upgrade check must invoke the current canonical migration once without the retired type-seed caller.' );
$historical_methods                                      = array( 'upgrade_to_1_1_0', 'upgrade_to_1_0_1', 'upgrade_to_1_0_3', 'upgrade_to_1_0_4', 'upgrade_to_1_2_1', 'upgrade_to_1_3_0' );
list( $historical_definitions, $historical_invocations ) = phase0_contract_inventory_named_method_stats( $historical_methods );
phase0_contract_inventory_assert( array_fill_keys( $historical_methods, 0 ) === $historical_definitions, 'Retired historical upgrade methods must have zero definitions.' );
phase0_contract_inventory_assert( array_fill_keys( $historical_methods, 0 ) === $historical_invocations, 'Retired historical upgrade methods must have zero non-definition invocations.' );
phase0_contract_inventory_assert( array() === $migration_records_by_id['historical_upgrade_methods']['exact_order'], 'Retired historical upgrade inventory must contain no execution order.' );
$historical_empty_effects = array(
	'tables'  => array(),
	'columns' => array(),
	'options' => array(),
);
phase0_contract_inventory_assert( $historical_empty_effects === $migration_records_by_id['historical_upgrade_methods']['reads'] && $historical_empty_effects === $migration_records_by_id['historical_upgrade_methods']['writes'] && false === $migration_records_by_id['historical_upgrade_methods']['automatic'], 'Retired historical upgrade inventory must claim no automatic execution or runtime effects.' );
phase0_contract_inventory_assert( 'Free_Library::upgrade_check' === $migration_records_by_id['historical_upgrade_methods']['source']['anchor'] && 'none; private methods and unreachable callers retired' === $migration_records_by_id['historical_upgrade_methods']['trigger'], 'Retired historical upgrade inventory must point to the surviving gate and declare no invocation trigger.' );
phase0_contract_inventory_assert( array( 'ensure cron schedules', 'read stored version default 0.0.0', 'stored<1.7.0: pending=yes, add feature flags false, return', 'stored<current: Migration::run with preserve_existing default and failure return', 'stored<1.7.178: reader contents-depth retirement and failure return', 'stored<1.7.13: needs_flush=true', 'stored<1.7.188: needs_flush=true', 'write version=current' ) === $migration_records_by_id['upgrade_check']['exact_order'], 'Upgrade-check inventory must retain only the reachable current lifecycle order.' );
$historical_upgrade_conflicts = array_values(
	array_filter(
		$migration_lifecycle['scope']['known_conflicts'],
		static function ( $conflict ) {
			return 'historical_upgrade_work_unreachable' === $conflict['id'];
		}
	)
);
phase0_contract_inventory_assert( 1 === count( $historical_upgrade_conflicts ) && 'retired' === $historical_upgrade_conflicts[0]['status'], 'The unreachable historical upgrade conflict must be retired with the deleted code.' );

$language_seed = phase0_contract_inventory_method_body_source( $legacy_ddl_source, 'seed_content_languages', 'Language seed' );
preg_match_all( "/(?:\\[|array\\s*\\()\\s*'([a-z]{2})'\\s*,/", $language_seed, $language_matches );
phase0_contract_inventory_assert( array( 'en', 'pl', 'de', 'nl', 'fr', 'es', 'it', 'pt', 'hu', 'uk', 'ar' ) === $language_matches[1], 'Language seed codes must retain exact current source order.' );
$shared_access = phase0_contract_inventory_method_body_text( $canonical_ddl_source, 'ensure_shared_access_unique_index', 'Shared-access index repair' );
phase0_contract_inventory_assert_order( $shared_access, array( 'get_shared_access_index($table,\'entity_user\')', 'get_shared_access_index($table,self::SHARED_ACCESS_STAGING_INDEX)', 'DELETEobsoleteFROM', 'ADDUNIQUEKEY%i(entity_type,entity_id,user_id)', 'RENAMEINDEX%iTO%i', 'get_shared_access_index($table,\'entity_user\')', 'get_shared_access_index($table,self::SHARED_ACCESS_STAGING_INDEX)' ), 'Shared-access index repair order' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_compact_source( $canonical_ddl_source ), "constSHARED_ACCESS_STAGING_INDEX='free_library_entity_user_unique_v2'" ), 'Shared-access repair must retain its reserved staged-index name.' );
$author_index = phase0_contract_inventory_method_body_text( $canonical_ddl_source, 'ensure_author_role_index', 'Author-role index repair' );
phase0_contract_inventory_assert_order( $author_index, array( 'SHOWTABLESLIKE%s', '$table,\'item_author\'', 'ALTERTABLE%iDROPINDEX%i', '$table,\'item_author_role\'', 'ALTERTABLE%iADDUNIQUEKEY%i(item_id,author_id,author_role)' ), 'Author-role index repair order' );
$author_schema = phase0_contract_inventory_method_body_text( $legacy_ddl_source, 'ensure_author_relationship_order_schema', 'Author relationship order schema' );
phase0_contract_inventory_assert_order( $author_schema, array( 'SHOWTABLESLIKE%s', 'SHOWCOLUMNSFROM%iLIKE%s', 'ALTERTABLE%iADDsort_orderINT(11)NOTNULLDEFAULT0AFTERdisplay_name', 'SHOWINDEXFROM%iWHEREKey_name=\'item_sort\'', 'ALTERTABLE%iADDINDEXitem_sort(item_id,sort_order,id)' ), 'Author relationship order schema' );

list( $legacy_definitions, $legacy_invocations ) = phase0_contract_inventory_named_method_stats( array( 'run_1_4_0_migration', 'migrate_legacy_sources_to_versions', 'migrate_legacy_data_to_unified_versions' ) );
phase0_contract_inventory_assert( 0 === $legacy_definitions['run_1_4_0_migration'] && 0 === $legacy_definitions['migrate_legacy_sources_to_versions'] && 0 === $legacy_definitions['migrate_legacy_data_to_unified_versions'], 'Retired duplicate root-source and translation migrators must retain zero definitions.' );
phase0_contract_inventory_assert( 0 === $legacy_invocations['run_1_4_0_migration'] && 0 === $legacy_invocations['migrate_legacy_sources_to_versions'] && 0 === $legacy_invocations['migrate_legacy_data_to_unified_versions'], 'Retired source migrators must retain zero non-definition invocations.' );

$preflight = phase0_contract_inventory_method_body_text( $reconciliation_source, 'preflight', 'Reconciliation preflight' );
phase0_contract_inventory_assert( false === strpos( $preflight, 'update_option(' ) && false === strpos( $preflight, '$wpdb->update(' ), 'Reconciliation::preflight must remain read-only.' );
$apply = $reconciliation_apply;
// The entry report envelope is covered by reconciliation-youtube-regression.php; source order starts at idle admission.
phase0_contract_inventory_assert_order( $apply, array( 'Free_Library_Transaction_State::is_active($wpdb)', 'Free_Library_Migration::run_result();', 'if(true!==$migration)', '$db=Free_Library_Database::instance();', 'self::required_reconciliation_languages(', 'self::begin_reconciliation_transaction(', 'self::required_reconciliation_items(', 'self::required_reconciliation_versions(', 'self::required_item_language_update(', 'self::required_reconciliation_bindings(', 'self::required_caption_binding_update(', 'self::required_legacy_translation_table(', 'self::required_legacy_translation_rows(', 'self::find_legacy_version_id(', 'self::commit_reconciliation_transaction(', 'self::detached_reconciliation_effect(', 'self::final_reconciliation_subtitle_duplicates(', 'self::build_reconciliation_audit(true)', 'self::quarantine_reconciliation_drive_claims(', 'self::complete_reconciliation_cache($report,\'success_cache_invalidation\')' ), 'Reconciliation apply order' );
phase0_contract_inventory_assert( array( 'initialize apply report', 'prove idle connection before migration', 'Migration::run_result', 'non-true migration result: append bounded error and return', 'load canonical tables and prove native language registry collection', 'prove idle, check START TRANSACTION and reprove active', 'lock and admit complete item collection before complete version collection', 'checked item-language normalization and exact readback', 'normalize versions, quarantine opaque encrypted inputs and select unencrypted detached effects', 'checked positive-owner orphan quarantine and management clearing', 'checked zero-owner caption binding compatibility and exact reference readback', 'prove optional legacy table and collection, then exact-track replay or retained import with encrypted inputs quarantined', 'check explicit COMMIT and reprove idle or checked owned rollback', 'item-locked detached effects with exact item/version/configuration reproof and confirmed counts', 'checked database-only deterministic subtitle duplicate quarantine', 'optional admitted Drive audit, ordered owner/version locks and exact tuple quarantine', 'prove fixed public/version/object/language cache completion once' ) === $migration_records_by_id['localization_apply']['exact_order'], 'Localization apply inventory must match the independently probed source sequence.' );
$required_version_readback = phase0_contract_inventory_method_body_text( $reconciliation_source, 'required_version_readback', 'Required reconciliation version readback' );
phase0_contract_inventory_assert( false !== strpos( $required_version_readback, 'SELECT*FROM%iWHEREid=%dANDitem_id=%dFORUPDATE' ), 'Required reconciliation readback must prove the current version and owner together.' );
foreach ( array( 'required_version_update', 'required_legacy_version_insert' ) as $required_write ) {
	$required_body = phase0_contract_inventory_method_body_text( $reconciliation_source, $required_write, 'Required reconciliation persistence' );
	phase0_contract_inventory_assert( false !== strpos( $required_body, 'self::required_version_readback(' ) && false !== strpos( $required_body, 'self::youtube_database_operation(' ), 'Required reconciliation writes must share scoped diagnostic and exact persisted-state proof.' );
	phase0_contract_inventory_assert( false === strpos( $required_body, 'canonicalize_subtitle_version(' ) && false === strpos( $required_body, 'Free_Library_Google_Drive_API' ), 'Required reconciliation persistence helpers must remain database-only.' );
}
$detached_effect = phase0_contract_inventory_method_body_text( $reconciliation_source, 'perform_detached_reconciliation_effect', 'Detached reconciliation effect' );
phase0_contract_inventory_assert( false !== strpos( $detached_effect, 'self::canonical_version_patch(' ) && false !== strpos( $apply, 'self::required_legacy_version_insert(' ), 'Detached reconciliation must validate canonical results and main must require legacy insertion proof.' );
phase0_contract_inventory_assert( false !== strpos( $migration_records_by_id['localization_apply']['failure_behavior'], 'exact current ID/owner/field readback' ) && false !== strpos( $migration_records_by_id['localization_apply']['transaction_posture'], 'requires idle filesystem/provider work' ), 'Reconciliation inventory must record exact persistence and detached provider work.' );
phase0_contract_inventory_assert( false !== strpos( $migration_records_by_id['localization_apply']['failure_behavior'], 'Native collection/optional-table/replay envelopes' ) && false !== strpos( $migration_records_by_id['localization_apply']['failure_behavior'], 'Video-first binding compatibility' ) && false !== strpos( $migration_records_by_id['localization_apply']['failure_behavior'], 'Historical pre-1.7 collection/replay remains isolated behind the CLI gate' ), 'Reconciliation inventory must distinguish checked completion from historical compatibility and readiness evidence.' );
$verify = phase0_contract_inventory_method_body_text( $reconciliation_source, 'verify', 'Reconciliation verify' );
phase0_contract_inventory_assert_order( $verify, array( 'self::build_reconciliation_audit($check_drive)', '$complete=$audit[\'schema_complete\']', '$report[\'verified\']', 'Free_Library_Transaction_State::is_active($wpdb)', "'free_library_version'=>FREE_LIBRARY_VERSION", "'free_library_localization_migration_pending'=>'no'", 'self::promote_reconciliation_option($name,$value)' ), 'Reconciliation verify order' );
phase0_contract_inventory_assert( array( 'preflight', 'require complete schema, exact critical counts and completed requested Drive audit', 'set verified', 'prove idle connection or block promotion', 'if verified write version=current then pending=no with native bool and current option readback' ) === $migration_records_by_id['localization_verify']['exact_order'], 'Localization verify inventory must match the independently probed conditional promotion sequence.' );
phase0_contract_inventory_assert( array( 'free_library_version', 'free_library_localization_migration_pending' ) === $migration_records_by_id['localization_verify']['writes']['options'], 'Localization verify inventory must retain its two conditionally written state options.' );
$promotion = phase0_contract_inventory_method_body_text( $reconciliation_source, 'promote_reconciliation_option', 'Reconciliation option proof' );
phase0_contract_inventory_assert_order( $promotion, array( 'Free_Library_Transaction_State::is_active($wpdb)', 'update_option($name,$value)', 'SELECToption_name,option_valueFROM%i', 'FORUPDATE' ), 'Reconciliation readiness option write/readback order' );

$storage_migration_source = phase0_contract_inventory_source( 'free-library/includes/core/class-free-library-migration-storage.php' );
$storage_migration        = phase0_contract_inventory_method_body_text( $storage_migration_source, 'migrate_all_media_to_custom_storage', 'Local-storage migration' );
phase0_contract_inventory_assert_order( $storage_migration, array( "Free_Library_Image_Marker_Schema::present_columns('items')", "Free_Library_Image_Marker_Schema::present_columns('authors')", 'newFree_Library_Local_Storage(!self::$dry_run)', 'self::migrate_table_column(', 'self::migrate_item_thumbnails($storage,$item_marker_schema);', 'self::migrate_author_photos($storage,$author_marker_schema);', 'self::finalize_attachment_cleanup();', 'returnself::$report;' ), 'Local-storage schema, copy, linkage and retained cleanup order' );
phase0_contract_inventory_assert( array( 'fresh item and author schema proof before storage initialization', 'item_versions media_library_id', 'item thumbnails/OG attachments only for present marker columns', 'author photos/OG attachments only for present marker columns', 'each source/destination pair: require readable regular non-empty files and matching non-empty SHA-256 hashes', 'each row/record: aggregate intended references, update once, and require an exact checked post-read', 'readable uncommitted mismatch permits local compensation; unknown linkage retains both copies', 'all families complete before deduplicated source-cleanup candidates are considered', 'each candidate: shared fresh audit across canonical versions/original/recovery metadata and present item/author markers', 'zero-reference candidate: retain the attachment with reference_write_coordination_required; cleanup flags cannot enable physical deletion' ) === $migration_records_by_id['local_storage_migration']['exact_order'], 'Local-storage inventory must match the independently probed family, commit, audit, and cleanup order.' );
$storage_table_column = phase0_contract_inventory_method_body_text( $storage_migration_source, 'migrate_table_column', 'Local-storage table-column migration' );
phase0_contract_inventory_assert_order( $storage_table_column, array( 'self::safe_upload(', 'self::is_verified_copy(', 'self::apply_verified_update(', 'self::queue_attachment_cleanup(' ), 'Version verified reference commit and deferred cleanup' );
$storage_item_covers = phase0_contract_inventory_method_body_text( $storage_migration_source, 'migrate_item_thumbnails', 'Local-storage item-cover migration' );
phase0_contract_inventory_assert_order( $storage_item_covers, array( 'self::prepare_image_reference(', 'self::apply_verified_update(', 'self::queue_attachment_cleanup(' ), 'Item-cover aggregate reference commit and deferred cleanup' );
$storage_author_photos = phase0_contract_inventory_method_body_text( $storage_migration_source, 'migrate_author_photos', 'Local-storage author-photo migration' );
phase0_contract_inventory_assert_order( $storage_author_photos, array( 'self::prepare_image_reference(', 'self::apply_verified_update(', 'self::queue_attachment_cleanup(' ), 'Author-photo aggregate reference commit and deferred cleanup' );
$storage_update = phase0_contract_inventory_method_body_text( $storage_migration_source, 'apply_verified_update', 'Local-storage verified database update' );
phase0_contract_inventory_assert_order( $storage_update, array( '$wpdb->update(', 'self::post_read_matches(' ), 'Ambiguous/failing local-storage update verification' );
$storage_verify = phase0_contract_inventory_method_body_text( $storage_migration_source, 'is_verified_copy', 'Local-storage checksum verification' );
phase0_contract_inventory_assert_order( $storage_verify, array( 'self::is_regular_readable_file($source_path)', 'self::is_regular_readable_file($target_path)', 'hash_file(\'sha256\',$source_path)', 'hash_file(\'sha256\',$target_path)', 'hash_equals($source_hash,$target_hash)' ), 'Local-storage copy verification guards' );
$storage_cleanup = phase0_contract_inventory_method_body_text( $storage_migration_source, 'attempt_attachment_cleanup', 'Local-storage attachment cleanup' );
phase0_contract_inventory_assert_order( $storage_cleanup, array( 'self::audit_attachment_references(', "'attachment_reference_audit_failed'", "'attachment_reference_remaining'", "'reference_write_coordination_required'" ), 'Local-storage attachment audit and retained cleanup order' );
phase0_contract_inventory_assert( false === strpos( $storage_migration_source, 'wp_delete_attachment(' ), 'Legacy attachment migration and retry must not delete original attachments.' );
$storage_reference_audit = phase0_contract_inventory_method_body_text( $storage_migration_source, 'audit_attachment_references', 'Local-storage attachment reference audit' );
// Shared reference behavior is proved by the cleanup/converter fixtures and native rehearsal.
phase0_contract_inventory_assert( false !== strpos( $storage_reference_audit, "Free_Library_External_Media_Cleanup::count_all_source_references('media_library_id'," ), 'Local-storage attachment inspection must use the shared complete audit.' );
phase0_contract_inventory_assert( false === strpos( $storage_table_column, 'wp_delete_attachment(' ) && false === strpos( $storage_item_covers, 'wp_delete_attachment(' ) && false === strpos( $storage_author_photos, 'wp_delete_attachment(' ), 'No migration family may delete its source before all reference families finish.' );
$media_migration_source  = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-media-storage-migration.php' );
$media_service_source    = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-media-service.php' );
$item_write_source       = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-item-write-service.php' );
$item_update_body        = phase0_contract_inventory_method_body_text( $item_write_source, 'update_item', 'Item update private-storage preflight' );
$private_transition_body = phase0_contract_inventory_method_body_text( $media_migration_source, 'assert_private_transition_safe', 'Private-storage transition preflight' );
phase0_contract_inventory_assert_order( $item_update_body, array( 'free_library_assert_item_library_writable(', 'validate_structure_preprocessing_depth($data)', 'resolve_version_claims_in_payload($data)', 'acquire_item_storage_lock($item_id)', 'free_library_get_item_for_permissions($item_id)', 'free_library_assert_item_library_writable($locked_item?$locked_item:$item_id)', 'assert_no_external_projection_claim($data,$locked_item)', 'assert_private_version_claims_safe($item_id,$candidate_versions)', 'assert_private_transition_safe($locked_item,$data)', 'save_item_logic($data,$type_resolution,$internal_context,$allow_secret_links)', 'release_item_storage_lock($item_id)' ), 'Item update authorization, locked revalidation, candidate validation, serialized private-storage preflight, write, and release order' );
phase0_contract_inventory_assert( false === strpos( $private_transition_body, '$wpdb->update(' ) && false === strpos( $private_transition_body, 'update_option(' ) && false === strpos( $private_transition_body, 'reconcile_item(' ), 'Private-storage transition preflight must remain read-only.' );
foreach ( array( "'thumbnail_path'", "'og_image_path'", "'thumbnail_id'", "'og_thumbnail_id'", "'thumbnail_gdrive_id'", "'cover_derivatives'", "'free_library_private_storage_preflight_failed'", "'free_library_private_storage_transition_required'" ) as $private_transition_marker ) {
	phase0_contract_inventory_assert( false !== strpos( $private_transition_body, $private_transition_marker ), "Private-storage transition preflight must retain {$private_transition_marker}." );
}
$private_version_guard = phase0_contract_inventory_method_body_text( $media_migration_source, 'assert_version_private_storage_safe', 'Private version-storage guard' );
foreach ( array( "'local_file'", "'media_library_id'", "'google_drive'", "'free_library_private_storage_transition_required'" ) as $private_version_marker ) {
	phase0_contract_inventory_assert( false !== strpos( $private_version_guard, $private_version_marker ), "Private version-storage guard must retain {$private_version_marker}." );
}
phase0_contract_inventory_assert( false === strpos( $private_version_guard, "'id'" ) && false === strpos( $private_version_guard, "'source_type' =>" ), 'Private version-storage errors must not expose foreign row IDs or storage classification.' );
$private_claims_body = phase0_contract_inventory_method_body_text( $media_service_source, 'assert_private_version_claims_safe', 'Private version-claim preflight' );
phase0_contract_inventory_assert_order( $private_claims_body, array( 'assert_version_claim_allowed($existing,$item_id,$current_user,$lms_claim_allowed)', 'assert_version_private_storage_safe($existing)' ), 'Private version-claim preflight must authorize before storage classification' );
$save_versions_body = phase0_contract_inventory_method_body_text( $media_service_source, 'save_versions', 'Serialized media commit' );
phase0_contract_inventory_assert_order( $save_versions_body, array( 'acquire_item_storage_lock($item_id)', 'assert_version_claim_allowed($existing,$item_id,$current_user,$lms_claim_allowed)', 'assert_version_private_storage_safe($existing)', 'release_item_storage_lock($item_id)' ), 'Media commit must serialize with visibility transitions and authorize before storage classification' );
$item_write_visibility_body = phase0_contract_inventory_method_body_text( $item_write_source, 'save_item_logic_body', 'Item write visibility reconciliation' );
phase0_contract_inventory_assert( false === strpos( $item_write_visibility_body, 'Free_Library_Media_Storage_Migration::reconcile_item' ) && false === strpos( $item_write_visibility_body, 'free_library_storage_reconciliation_failed' ), 'Normal item writes must not invoke media storage reconciliation or expose its removed automatic failure outcome.' );
// Detached copies, exact binding proof and retained originals are behavioral in
// media-storage-reconciliation.test.php and the native visibility rehearsal.
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_method_body_text( $media_migration_source, 'reconcile_item', 'Media visibility reconciliation' ), '$dry_run' ) && false !== strpos( phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-media-storage-migration.php' ), 'public static function reconcile_item' ), 'Media visibility reconciliation must remain available as an explicit service path with dry-run, delete-source, and external-sync gates.' );
phase0_contract_inventory_assert( array( 'free_library_video_archive_provider' ) === $migration_records_by_id['media_visibility_reconciliation']['reads']['options'] && array( 'free_library_cover_derivative_queue' ) === $migration_records_by_id['media_visibility_reconciliation']['writes']['options'], 'Media visibility reconciliation inventory must retire external cleanup queue ownership while retaining provider selection and derivative queue ownership.' );
phase0_contract_inventory_assert( false !== strpos( $migration_records_by_id['media_visibility_reconciliation']['transaction_posture'], 'exact full item/version preimage and postimage checks' ) && false !== strpos( $migration_records_by_id['media_visibility_reconciliation']['failure_behavior'], 'reference_write_coordination_required' ), 'Media visibility reconciliation inventory must record exact binding proof and deferred source cleanup.' );
phase0_contract_inventory_assert( false !== strpos( $migration_records_by_id['media_visibility_reconciliation']['failure_behavior'], 'free_library_private_storage_transition_required' ) && false !== strpos( $migration_records_by_id['media_visibility_reconciliation']['failure_behavior'], 'read-only storage preflight' ), 'Media visibility reconciliation inventory must retain the fail-closed ordinary-write boundary.' );
$cover_migration             = phase0_contract_inventory_method_body_text( $legacy_ddl_source, 'migrate_and_generate_thumbnails', 'Cover/thumbnail migration' );
$cover_queue_source          = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-cover-derivatives.php' );
$cover_queue_write           = phase0_contract_inventory_method_body_text( $cover_queue_source, 'save_queue', 'Cover queue durable write' );
$cover_path_normalizer       = phase0_contract_inventory_method_body_text( $cover_queue_source, 'normalize_relative_path', 'Cover path normalization' );
$local_storage_source        = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-local-storage.php' );
$local_storage_constructor   = phase0_contract_inventory_method_body_text( $local_storage_source, '__construct', 'Local storage constructor' );
$local_storage_read_resolver = phase0_contract_inventory_method_body_text( $local_storage_source, 'get_readable_path', 'Local storage read-only resolver' );
phase0_contract_inventory_assert_order( $cover_migration, array( 'self::update_cover_row_verified(', 'Free_Library_Cover_Derivatives::queue_item_cover(', 'foreach(array_keys($candidate_ids)as$gdrive_id)', "'reference_write_coordination_required'" ), 'Drive cover verified references, durable queue and retained-original order' );
phase0_contract_inventory_assert( false === strpos( $cover_migration, 'delete_file(' ) && false === strpos( $legacy_ddl_source, 'functionaudit_cover_marker(' ), 'Retired Drive cleanup must have no provider deleter or unused marker audit.' );
phase0_contract_inventory_assert_order( $cover_queue_write, array( 'update_option(self::QUEUE_OPTION,$queue,false)', 'get_option(self::QUEUE_OPTION,null)', 'self::queues_equal($persisted,$queue)' ), 'Cover queue write/read-back verification order' );
phase0_contract_inventory_assert( false !== strpos( $cover_migration, '$dry_run||!$delete_source' ) && false !== strpos( $cover_migration, 'newFree_Library_Local_Storage(!$dry_run)' ) && false !== strpos( $cover_migration, 'local_reference_uncertain' ) && false === strpos( $cover_migration, 'best-effort' ), 'Cover migration must retain read-only dry runs, deferred physical cleanup, and ambiguous-reference reporting.' );
phase0_contract_inventory_assert( false !== strpos( $local_storage_constructor, 'wp_upload_dir(null,(bool)$initialize_storage)' ) && false !== strpos( $local_storage_constructor, '$initialize_storage&&!file_exists(' ) && false !== strpos( $cover_path_normalizer, 'wp_upload_dir(null,!$read_only)' ) && false === strpos( $local_storage_read_resolver, 'mkdir(' ) && false === strpos( $local_storage_read_resolver, 'wp_mkdir_p(' ), 'Read-only cover normalization, local-storage construction, and path resolution must not create upload or storage roots.' );
phase0_contract_inventory_assert( false === strpos( $cover_migration, '$candidate_markers' ) && false === strpos( $cover_migration, '$item_states' ), 'Retired physical cleanup must not keep unused marker-audit state.' );
phase0_contract_inventory_assert( array( 'fresh item schema proof; optional Drive candidate SQL only when its marker is present', 'select local/GDrive cover candidates', 'Drive-only cover: collect cleanup candidate, dry-run or authorize/download', 'validate downloaded and saved non-empty files with matching SHA-256', 'update and post-read local item paths/IDs while retaining the Drive marker', 'durably persist derivative queue before marking or scheduling', 'local cover: validate source, preserve any Drive marker when current, or verify fallback paths before queueing', 'deduplicate Drive cleanup candidates after all item work', 'explicit cleanup request: retain provider originals and markers with reference_write_coordination_required', 'return compatibility counts plus cleanup candidates/completed/pending, local uncertainty, and bounded errors' ) === $migration_records_by_id['cover_thumbnail_migration']['exact_order'], 'Cover migration inventory must match retained originals and durable conversion.' );

$cli_source                                = phase0_contract_inventory_source( 'free-library/includes/class-free-library-cli.php' );
$cli_methods                               = array( 'localization_migration', 'youtube_conversion_plan', 'reading_workspace_migration', 'migrate_storage', 'generate_thumbnails', 'process_cover_queue', 'periodical_cover_collages', 'reconcile_media_storage', 'audit_video_storage' );
list( $cli_definitions, $cli_invocations ) = phase0_contract_inventory_named_method_stats( $cli_methods );
foreach ( $cli_methods as $cli_method ) {
	phase0_contract_inventory_assert( 1 === $cli_definitions[ $cli_method ], "WP-CLI {$cli_method} must retain one method definition." );
}
phase0_contract_inventory_assert(
	array( 'localization-migration', 'youtube-conversion-plan', 'reading-workspace-migration', 'migrate_storage', 'generate_thumbnails', 'process_cover_queue', 'periodical-cover-collages', 'reconcile_media_storage', 'audit_video_storage', 'catalogue-export', 'youtube-conversion', 'translation-retirement', 'jobs', 'sources' ) === array_map(
		static function ( $command ) {
			return $command['command'];
		},
		$migration_lifecycle['wp_cli_commands']
	),
	'WP-CLI inventory must retain every current command in source registration order.'
);
$cli_inventory_by_command = array_column( $migration_lifecycle['wp_cli_commands'], null, 'command' );
phase0_contract_inventory_assert( 'verified' === $cli_inventory_by_command['translation-retirement']['status'], 'Registered translation retirement transport must retain its verified acceptance classification.' );
phase0_contract_inventory_assert( array() === $cli_inventory_by_command['youtube-conversion-plan']['arguments']['positional'] && array( '--item-ids=<1-25 unique canonical positive IDs> (required)', '--manifest=<absolute private file path> (required)' ) === $cli_inventory_by_command['youtube-conversion-plan']['arguments']['flags'], 'Selected YouTube planning must expose only bounded selection and private artifact arguments.' );
$youtube_plan_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-youtube-conversion-plan.php' );
foreach ( array( 'array', 'array|WP_Error', '?WP_Error', '(Foo&Bar)|WP_Error' ) as $return_type ) {
	phase0_contract_inventory_assert( 'returnarray();' === phase0_contract_inventory_method_body_text( '<?php class TypedInventoryFixture { public function create(): ' . $return_type . ' { return array(); } }', 'create', 'Native return-type parser fixture' ), 'Inventory body parsing must preserve scalar, nullable, union and intersection return types.' );
}
$youtube_plan_create = phase0_contract_inventory_method_body_text( $youtube_plan_source, 'create', 'Selected YouTube plan' );

$youtube_restore_record = $migration_records_by_id['youtube_conversion_restore_core'];
phase0_contract_inventory_assert( false === $youtube_restore_record['automatic'] && 'Free_Library_YouTube_Conversion_Apply::restore' === $youtube_restore_record['source']['anchor'], 'YouTube inverse must remain explicitly owned and nonautomatic.' );
phase0_contract_inventory_assert( array( 'free_library_items', 'free_library_item_versions', 'WordPress options' ) === $youtube_restore_record['writes']['tables'] && array( 'free_library_youtube_conversion_restore_v1_<canonical manifest digest> (insert once; never overwrite/evict)' ) === $youtube_restore_record['writes']['options'], 'YouTube inverse must retain narrow catalogue writes and a separate immutable receipt.' );
phase0_contract_inventory_assert( false !== strpos( $youtube_restore_record['operator_gate'], 'LMS-owned items retain ordinary Library edit refusal' ) && false !== strpos( $youtube_restore_record['operator_gate'], 'Current projection staging admission is verified locally under ADR-0101' ), 'Inverse registration must preserve owner authority and the installed conversion gates.' );
$youtube_completion_record  = $migration_records_by_id['youtube_conversion_command_completion'];
$youtube_completion_options = array(
	'free_library_youtube_conversion_receipt_v1_<canonical manifest digest> (core-owned insert once)',
	'free_library_youtube_conversion_restore_v1_<canonical manifest digest> (core-owned insert once)',
	'free_library_public_cache_version',
);
phase0_contract_inventory_assert( $youtube_completion_options === $youtube_completion_record['writes']['options'], 'Cache completion may write only the delegated immutable receipts and public generation option.' );
phase0_contract_inventory_assert( false === $youtube_completion_record['automatic'] && 'Free_Library_YouTube_Conversion_Command::apply' === $youtube_completion_record['source']['anchor'], 'YouTube cache completion must remain explicitly owned and nonautomatic.' );
phase0_contract_inventory_assert( false !== strpos( $youtube_completion_record['mutation_posture'], 'immutable receipt bytes remain unchanged' ) && false !== strpos( $youtube_completion_record['mutation_posture'], 'Failed write acknowledgements cannot borrow a competing writer' ) && false !== strpos( $youtube_completion_record['mutation_posture'], 'bounded native confirmation' ) && false !== strpos( $youtube_completion_record['failure_behavior'], 'cache_completed=false and followup_required=true' ), 'YouTube cache completion must preserve immutable receipts, checked writer acknowledgement and committed follow-up uncertainty.' );
phase0_contract_inventory_assert( false !== strpos( $youtube_completion_record['operator_gate'], 'installed owner-specific conversion/readiness' ), 'Cache completion registration must retain installed conversion gates.' );
$youtube_transport = $migration_records_by_id['youtube_conversion_cli_transport'];
phase0_contract_inventory_assert( $youtube_completion_options === $youtube_transport['writes']['options'], 'The CLI transport must retain the same finite completion write set.' );
phase0_contract_inventory_assert( false === $youtube_transport['automatic'] && 'Free_Library_YouTube_Conversion_CLI::__invoke' === $youtube_transport['source']['anchor'] && false !== strpos( $youtube_transport['operator_gate'], 'Explicit current administrator, reviewed private manifest and --yes' ), 'Registered transport must preserve explicit operation, manifest and installation gates.' );
$youtube_transport_source = phase0_contract_inventory_source( $youtube_transport['source']['path'] );
phase0_contract_inventory_assert( false === strpos( $youtube_transport_source, 'add_command(' ) && false !== strpos( $cli_source, 'class-free-library-youtube-conversion-cli.php' ) && false === strpos( phase0_contract_inventory_source( 'free-library/free-library.php' ), 'class-free-library-youtube-conversion-cli.php' ), 'Only the existing CLI bootstrap may load and register the selected transport.' );
phase0_contract_inventory_assert_order( phase0_contract_inventory_compact_source( $cli_source ), array( "if(defined('WP_CLI')&&WP_CLI)", "WP_CLI::add_command('free-library','Free_Library_CLI')", "require_once__DIR__.'/class-free-library-youtube-conversion-cli.php'", "WP_CLI::add_command('free-libraryyoutube-conversion','Free_Library_YouTube_Conversion_CLI')" ), 'Selected conversion CLI registration order' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_compact_source( $cli_source ), "require_once__DIR__.'/class-free-library-jobs-cli.php'" ) && false !== strpos( phase0_contract_inventory_compact_source( $cli_source ), "WP_CLI::add_command('free-libraryjobs','Free_Library_Jobs_CLI')" ), 'The existing CLI bootstrap must load and register the durable-job jobs commands.' );
phase0_contract_inventory_assert_order( phase0_contract_inventory_compact_source( $cli_source ), array( "WP_CLI::add_command('free-library','Free_Library_CLI')", "require_once__DIR__.'/class-free-library-jobs-cli.php'", "WP_CLI::add_command('free-libraryjobs','Free_Library_Jobs_CLI')", "require_once__DIR__.'/class-free-library-sources-cli.php'", "WP_CLI::add_command('free-librarysources','Free_Library_Sources_CLI')" ), 'Durable-job jobs and sources CLI registration order' );
phase0_contract_inventory_assert( array( 'operation: apply|restore' ) === $cli_inventory_by_command['youtube-conversion']['arguments']['positional'] && array( '--manifest=<absolute private file path> (required)', '--manifest-sha256=<exact lowercase file SHA256> (required)', '--yes (required)' ) === $cli_inventory_by_command['youtube-conversion']['arguments']['flags'], 'Registered conversion inventory must retain exact reviewed operation arguments.' );
phase0_contract_inventory_assert( false === strpos( $apply, 'backfill_youtube_versions(' ) && false === strpos( $apply, 'project_youtube_versions(' ) && false === strpos( $reconciliation_source, 'function backfill_youtube_versions(' ) && false === strpos( $reconciliation_source, 'function project_youtube_versions(' ), 'Global YouTube write passes must be retired while normalization remains.' );
phase0_contract_inventory_assert( false !== strpos( $cli_source, 'class-free-library-private-maintenance-manifest-file.php' ) && false === strpos( $cli_source, 'private static function youtube_conversion_persist_manifest' ), 'Planner artifact I/O must have one shared manifest-file owner.' );
$private_manifest = $migration_records_by_id['private_maintenance_manifest_file'];
phase0_contract_inventory_assert( 'Free_Library_Private_Maintenance_Manifest_File::read' === $private_manifest['source']['anchor'] && false === $private_manifest['automatic'] && array() === $private_manifest['writes']['tables'] && array() === $private_manifest['writes']['options'], 'Shared private manifest transport must grant no database or policy authority.' );
phase0_contract_inventory_assert( false !== strpos( $youtube_transport_source, 'class-free-library-private-maintenance-manifest-file.php' ) && ! file_exists( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-youtube-conversion-manifest-file.php' ), 'Both Library callers must use the one current file owner without a legacy alias.' );
$youtube_apply_record = $migration_records_by_id['youtube_conversion_apply_core'];
phase0_contract_inventory_assert( false === $youtube_apply_record['automatic'] && 'Free_Library_YouTube_Conversion_Apply::apply' === $youtube_apply_record['source']['anchor'], 'Selected YouTube core must remain explicitly owned and nonautomatic.' );
phase0_contract_inventory_assert( array( 'free_library_items', 'free_library_item_versions', 'WordPress options' ) === $youtube_apply_record['writes']['tables'] && array( 'free_library_youtube_conversion_receipt_v1_<canonical manifest digest> (insert once; never overwrite/evict)' ) === $youtube_apply_record['writes']['options'], 'Selected YouTube core must inventory only narrow catalogue changes and its private insert-once receipt.' );
phase0_contract_inventory_assert( 'youtube_id=NULL/content_revision/date_modified only for selected schema v2 retire/backfill-and-retire items' === $youtube_apply_record['writes']['columns'][0] && in_array( 'refuse unapplied schema v1 requests without a committed receipt; require fresh schema v2 planning', $youtube_apply_record['exact_order'], true ), 'New selected conversion must inventory alias retirement and refusal of unapplied historical requests.' );
phase0_contract_inventory_assert( false !== strpos( $migration_records_by_id['youtube_conversion_plan']['idempotency'], 'normal CLI emits v2' ) && false !== strpos( $youtube_restore_record['idempotency'], 'schema v1 historical and schema v2 retirement' ) && false !== strpos( $migration_records_by_id['localization_verify']['failure_behavior'], 'Clean readiness does not prove all matching aliases retired' ), 'Retirement inventory must distinguish new planning, historical recovery and transitional readiness.' );
phase0_contract_inventory_assert( false !== strpos( $youtube_apply_record['operator_gate'], 'installed owner-specific conversion/readiness' ) && false === strpos( $cli_source, 'Free_Library_YouTube_Conversion_Apply' ), 'CLI registration must delegate to completion and retain installed cutover gates.' );
phase0_contract_inventory_assert( array() === $migration_records_by_id['youtube_conversion_plan']['writes']['tables'] && array() === $migration_records_by_id['youtube_conversion_plan']['writes']['options'], 'Selected YouTube planning must record no database writes or readiness promotion.' );
phase0_contract_inventory_assert( false === strpos( $youtube_plan_create, 'wp_salt(' ) && false === strpos( $youtube_plan_source, 'update_site_option(' ) && false === strpos( $youtube_plan_source, '$wpdb->insert(' ) && false === strpos( $youtube_plan_source, '$wpdb->update(' ) && false === strpos( $youtube_plan_source, 'FOR UPDATE' ), 'Selected YouTube planning must not generate secrets, mutate rows or take writer locks.' );
phase0_contract_inventory_assert( false !== strpos( $youtube_plan_source, 'AS __fl_legacy_valid' ) && false !== strpos( $youtube_plan_source, 'CAST(source_value AS BINARY)' ), 'Selected YouTube planning must preserve native SQL legacy validity and binary opaque identity.' );
$youtube_plan_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'youtube_conversion_plan' );
phase0_contract_inventory_assert( false !== strpos( $youtube_plan_cli, 'Free_Library_YouTube_Conversion_Plan::create(' ) && false === strpos( $youtube_plan_cli, 'Free_Library_Reconciliation::' ), 'Selected YouTube CLI planning must not dispatch the readiness-promoting global workflow.' );
phase0_contract_inventory_assert( array( '--yes (required for apply only)', '--check-drive (default false)' ) === $cli_inventory_by_command['localization-migration']['arguments']['flags'], 'Localization CLI inventory must scope --yes to apply rather than imply a read-only verify.' );
foreach (
	array(
		'Preflight and verify retain current dispatch on any stored-version value',
		'--check-drive may call Google provider and refresh OAuth credentials',
		'Verify can write free_library_version and clear the pending gate without --yes',
		'Apply first requires --yes',
		'existing free_library_version string <=32 bytes matching',
		'/\\A(?:0|[1-9][0-9]*)\\.(?:0|[1-9][0-9]*)\\.(?:0|[1-9][0-9]*)\\z/',
		'missing, non-string, oversized, malformed, and leading-zero markers refuse',
		'stored versions >=1.7.0 refuse before Free_Library_Reconciliation::apply',
		'Only valid stored versions <1.7.0 can reach this historical mutation',
	) as $localization_posture_requirement
) {
	phase0_contract_inventory_assert(
		false !== strpos( $cli_inventory_by_command['localization-migration']['default_posture'], $localization_posture_requirement ),
		'Localization CLI inventory must record its version gate and the provider-capable preflight/verify behavior.'
	);
}
foreach (
	array(
		'--yes before reading free_library_version',
		'<=32 bytes',
		'/\\A(?:0|[1-9][0-9]*)\\.(?:0|[1-9][0-9]*)\\.(?:0|[1-9][0-9]*)\\z/',
		'missing, non-string, oversized, malformed, and leading-zero markers refuse before any reconciliation/provider call or write',
		'Stored version >=1.7.0 refuses before Free_Library_Reconciliation::apply',
		'only valid stored versions <1.7.0 can reach this historical mutation',
	) as $localization_apply_gate_requirement
) {
	phase0_contract_inventory_assert(
		false !== strpos( $migration_records_by_id['localization_apply']['operator_gate'], $localization_apply_gate_requirement ),
		'Localization apply inventory must record the exact CLI mutation gate before reconciliation.'
	);
}
phase0_contract_inventory_assert( array( '--yes (required for apply only)', '--cursor=<annotation ID> (apply only; default 0)', '--limit=<number> (apply only; default 500, max 1000)' ) === $cli_inventory_by_command['reading-workspace-migration']['arguments']['flags'], 'Reading workspace CLI inventory must retain its apply-only confirmation, cursor, and bounded limit gates.' );
phase0_contract_inventory_assert( '--dry-run (default false; suppresses all file/database/queue/schedule/provider writes)' === $cli_inventory_by_command['generate_thumbnails']['arguments']['flags'][0], 'Thumbnail CLI inventory must retain the source-checked zero-write dry-run boundary.' );
phase0_contract_inventory_assert( array( '--yes (required for apply only)', '--process (apply only; default false)', '--limit=<number> (process only; default 100, max 100)', '--time-budget=<seconds> (process only; default 120, max 300)' ) === $cli_inventory_by_command['periodical-cover-collages']['arguments']['flags'], 'Periodical-collage CLI inventory must retain its apply confirmation and bounded, apply-only processing gates.' );
$localization_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'localization_migration' );
// Phase admission and invalid-phase refusal are covered by the executable
// localization-migration-current-retirement.test.php fixture; retain the
// source check for the independently useful --check-drive extraction.
phase0_contract_inventory_assert( false !== strpos( $localization_cli, '$check_drive=isset($assoc_args[\'check-drive\'])' ), 'Localization CLI must retain its --check-drive option extraction.' );
$reading_workspace_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'reading_workspace_migration' );
phase0_contract_inventory_assert( false !== strpos( $reading_workspace_cli, 'in_array($phase,array(\'preflight\',\'apply\',\'verify\'),true)' ) && false !== strpos( $reading_workspace_cli, '\'apply\'!==$phase&&(isset($assoc_args[\'cursor\'])||isset($assoc_args[\'limit\']))' ) && false !== strpos( $reading_workspace_cli, '\'apply\'===$phase&&!isset($assoc_args[\'yes\'])' ) && false !== strpos( $reading_workspace_cli, 'Free_Library_Reading_Workspace_Migration::apply(' ), 'Reading workspace CLI must retain exact phase, apply-only cursor/limit, --yes, and service gates.' );
$periodical_collage_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'periodical_cover_collages' );
phase0_contract_inventory_assert( false !== strpos( $periodical_collage_cli, 'in_array($phase,array(\'preflight\',\'apply\',\'verify\'),true)' ) && false !== strpos( $periodical_collage_cli, '\'apply\'===$phase&&!isset($assoc_args[\'yes\'])' ) && false !== strpos( $periodical_collage_cli, '\'apply\'!==$phase&&isset($assoc_args[\'process\'])' ) && false !== strpos( $periodical_collage_cli, '(isset($assoc_args[\'limit\'])||isset($assoc_args[\'time-budget\']))&&(\'apply\'!==$phase||!isset($assoc_args[\'process\']))' ) && false !== strpos( $periodical_collage_cli, 'queue_all_periodicals()' ) && false !== strpos( $periodical_collage_cli, 'process_queue($limit,$time_budget)' ) && false !== strpos( $periodical_collage_cli, 'audit_all_periodicals()' ), 'Periodical-collage CLI must retain exact phase, --yes, apply-only processing, bounded worker, and audit gates.' );
$storage_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'migrate_storage' );
phase0_contract_inventory_assert( false !== strpos( $storage_cli, '$write=isset($assoc_args[\'write\'])' ) && false !== strpos( $storage_cli, '$delete_source=$write&&isset($assoc_args[\'delete-source\'])' ) && false !== strpos( $storage_cli, '$offline_confirmed=isset($assoc_args[\'offline-confirmed\'])' ) && false !== strpos( $storage_cli, 'array_key_exists(\'retry-cleanup\',$assoc_args)' ) && false !== strpos( $storage_cli, 'retry_attachment_cleanup($attachment_ids,!$write,$delete_source,$offline_confirmed)' ) && false !== strpos( $storage_cli, 'migrate_all_media_to_custom_storage(!$write,$delete_source,$offline_confirmed)' ) && false !== strpos( $storage_cli, 'wp_json_encode($report' ), 'Storage CLI must retain dry-run-by-default write/delete-source/offline gates and its additive reported cleanup-only retry.' );
$thumbnail_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'generate_thumbnails' );
phase0_contract_inventory_assert( false !== strpos( $thumbnail_cli, '$dry_run=isset($assoc_args[\'dry-run\'])' ) && false !== strpos( $thumbnail_cli, '$delete_source=isset($assoc_args[\'delete-source\'])' ) && false !== strpos( $thumbnail_cli, '$offline_confirmed=isset($assoc_args[\'offline-confirmed\'])' ) && false !== strpos( $thumbnail_cli, 'migrate_and_generate_thumbnails($dry_run,$regenerate,$delete_source,$offline_confirmed)' ) && false !== strpos( $thumbnail_cli, '$process&&!$dry_run' ), 'Thumbnail CLI must retain local mutation, compatibility cleanup inputs without deletion authority, and the dry-run/process boundary.' );
$media_cli = phase0_contract_inventory_cli_method_body( $cli_source, 'reconcile_media_storage' );
phase0_contract_inventory_assert( false !== strpos( $media_cli, '$cursor=isset($assoc_args[\'cursor\'])?max(0,(int)$assoc_args[\'cursor\']):0' ) && false !== strpos( $media_cli, '$limit=isset($assoc_args[\'limit\'])?max(1,min(500,(int)$assoc_args[\'limit\'])):100' ) && false !== strpos( $media_cli, '$write=isset($assoc_args[\'write\'])' ) && false !== strpos( $media_cli, '$delete_source=$write&&isset($assoc_args[\'delete-source\'])' ) && false !== strpos( $media_cli, '$sync_external=isset($assoc_args[\'sync-external\'])' ) && false !== strpos( $media_cli, 'scan($cursor,$limit,!$write,$delete_source,$sync_external)' ), 'Media reconciliation CLI must retain exact cursor, limit, dry-run, write, delete-source, and external gates.' );
$media_scan = phase0_contract_inventory_method_body_text( $media_migration_source, 'scan', 'Media reconciliation scan service' );
phase0_contract_inventory_assert( false !== strpos( $media_scan, 'self::reconcile_item((int)$id,$dry_run,$delete_source,$sync_external)' ), 'Media reconciliation scan must retain the explicit service call and all caller-selected mutation gates.' );
phase0_contract_inventory_assert_order( $media_cli, array( 'scan($cursor,$limit,!$write,$delete_source,$sync_external)', 'if(is_wp_error($results))', 'WP_CLI::error($results->get_error_message())', 'WP_CLI::line(wp_json_encode($results,JSON_PRETTY_PRINT))' ), 'Media reconciliation CLI must handle scan refusal before formatting array results' );

phase0_contract_inventory_assert(
	! is_file( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-batch-controller.php' )
	&& false === strpos( phase0_contract_inventory_source( 'free-library/free-library.php' ), 'class-free-library-rest-batch-controller.php' )
	&& false === strpos( phase0_contract_inventory_source( 'free-library/includes/class-free-library-rest-api.php' ), 'Free_Library_REST_Batch_Controller' ),
	'The retired online storage inspector must have no controller file, bootstrap inclusion or REST registry owner.'
);

$external_cleanup_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-external-media-cleanup.php' );
$external_process        = phase0_contract_inventory_method_body_text( $external_cleanup_source, 'process_asset', 'External media cleanup processing' );
phase0_contract_inventory_assert_order( $external_process, array( 'self::load_queue()', 'self::count_all_source_references($provider,$source_value)', 'reference_write_coordination_required' ), 'External cleanup must audit and explicitly defer unsafe physical deletion' );
phase0_contract_inventory_assert( false === strpos( $external_process, 'self::delete_asset(' ), 'External cleanup cannot delete while reference writers lack shared coordination.' );
$external_audit = phase0_contract_inventory_method_body_text( $external_cleanup_source, 'count_all_source_references', 'External media reference audit' );
// Stored-marker coverage is behavioral in external-media-cleanup-regression.php
// and the native image-reference rehearsal; literal predicates required columns
// that the reviewed physical contraction deliberately removes.
foreach ( array( 'self::count_canonical_source_references($provider,$source_value)', "'google_drive'" ) as $external_audit_marker ) {
	phase0_contract_inventory_assert( false !== strpos( $external_audit, $external_audit_marker ), "External media reference audit must retain {$external_audit_marker}." );
}
$external_persist = phase0_contract_inventory_method_body_text( $external_cleanup_source, 'persist_queue', 'External media cleanup queue persistence' );
phase0_contract_inventory_assert_order( $external_persist, array( 'self::normalize_queue($queue)', 'update_option(self::QUEUE_OPTION,$queue,false)', '$stored=self::load_queue()', '$stored!==$queue' ), 'External cleanup exact queue write/read-back order' );
$external_pending = phase0_contract_inventory_method_body_text( $external_cleanup_source, 'process_pending', 'External media cleanup bounded worker' );
phase0_contract_inventory_assert_order( $external_pending, array( '$scanned_keys[]=$queue_key', 'self::process_asset(', 'self::rotate_scanned_jobs($scanned_keys)', 'self::load_queue()' ), 'External cleanup bounded worker must rotate surviving scanned jobs before its final pending count.' );

$uploads_source = phase0_contract_inventory_source( 'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
phase0_contract_inventory_assert(
	false === strpos( $uploads_source, '/cover-gdrive' )
		&& false === strpos( $uploads_source, '/wp-attachment-to-gdrive-cover' )
		&& 0 === preg_match( '/\bfunction\s+(?:upload_author_photo_to_gdrive|upload_cover_to_gdrive|upload_wp_attachment_to_gdrive_cover|check_asset_upload_permissions|validate_auxiliary_image|stage_auxiliary_drive_result|stage_auxiliary_attachment)\s*\(/', $uploads_source ),
	'Retired author-photo/cover Drive routes, producer methods, and auxiliary staging helpers must remain absent.'
);
$upload_helpers_source = phase0_contract_inventory_source( 'free-library/includes/free-library-helpers.php' );
phase0_contract_inventory_assert(
	0 === preg_match( '/\bfunction\s+free_library_upload_wp_attachment_to_gdrive\s*\(/', $upload_helpers_source ),
	'Retired attachment-to-Drive helper must remain absent.'
);

$media_service_source = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-media-service.php' );
$gdrive_processing    = phase0_contract_inventory_method_body_text( $media_service_source, 'process_gdrive_file', 'Staged Drive processing' );
phase0_contract_inventory_assert_order( $gdrive_processing, array( '$gdrive_api->upload_file(', 'enqueue_google_drive_orphan_guard(', 'enqueue_google_drive_retirement(', '\'cleanup_replaced_source\'=>$gdrive_id', '\'cleanup_replacement_guard\'=>$replacement_id' ), 'Staged Drive processing must journal replacement and retirement before returning them to its canonical row owner' );
phase0_contract_inventory_assert( false === strpos( $gdrive_processing, '$gdrive_api->delete_file($gdrive_id)' ), 'Staged Drive processing must not delete the original provider object before its controller commits the replacement row.' );

$scheduled_names   = array( 'free_library_daily_gc', 'free_library_refresh_google_tokens', 'free_library_finalize_media_deletions', 'free_library_retry_external_media_cleanup', 'free_library_process_cover_derivatives', 'free_library_process_periodical_cover_collages', 'free_library_sync_youtube_subtitles_action' );
$scheduled_records = array_values(
	array_filter(
		$migration_lifecycle['records'],
		static function ( $record ) {
			return 'scheduled_reconciliation' === $record['family'];
		}
	)
);
phase0_contract_inventory_assert( 7 === count( $scheduled_records ), 'Migration/lifecycle inventory must retain exactly seven scheduled reconciliation records.' );
phase0_contract_inventory_assert(
	array( 'scheduled_daily_gc', 'scheduled_google_refresh', 'scheduled_media_deletion_retry', 'scheduled_external_media_cleanup', 'scheduled_cover_queue', 'scheduled_periodical_cover_collages', 'scheduled_subtitle_sync' ) === array_map(
		static function ( $record ) {
			return $record['id'];
		},
		$scheduled_records
	),
	'Scheduled reconciliation records must retain exact source order.'
);
phase0_contract_inventory_assert( array( 'register action', 'queue under item and queue advisory locks with a unique job ID and exact option read-back', 'mark item cover state only after durable queue persistence', 'schedule only when an active non-terminal job exists and hook is absent', 'worker rechecks current job identity under the item lock before generating deterministic files', 'update item references and require an exact post-read for any non-one result', 'checkpoint against the latest serialized queue so superseding and different-item jobs survive', 'retain MAX_ATTEMPTS jobs as terminal repair state without automatic rescheduling' ) === $migration_records_by_id['scheduled_cover_queue']['exact_order'], 'Scheduled cover queue inventory must retain its exact lock, commit, checkpoint, and terminal-repair order.' );
phase0_contract_inventory_assert(
	array(
		'source'              => array(
			'path'   => 'free-library/includes/services/class-free-library-bounded-native-command.php',
			'anchor' => 'Free_Library_Bounded_Native_Command::run',
		),
		'callers'             => array(
			'pdf_previews'      => 'Free_Library_Poppler_PDF_Renderer',
			'cover_derivatives' => 'Free_Library_Cover_Derivatives',
			'pdf_outlines'      => 'Free_Library_PDF_Outline_Extractor',
		),
		'cwebp_limits'        => array(
			'probe_timeout_ms'      => 2000,
			'conversion_timeout_ms' => 20000,
			'stdout_limit_bytes'    => 65536,
			'stderr_limit_bytes'    => 65536,
		),
		'outline_limits'      => array(
			'command_timeout_ms' => 10000,
			'stdout_limit_bytes' => 2097152,
			'stderr_limit_bytes' => 65536,
		),
		'environment'         => 'inherited_by_default_or_admitted_complete_override_with_forced_c_locale',
		'outline_environment' => 'only_fixed_posix_path_and_forced_c_locale',
		'retired'             => 'pdf_outline_private_process_loop',
		'invocation'          => 'fixed_direct_argv_without_shell',
		'diagnostics'         => 'discarded_by_callers',
		'failure'             => 'existing_optional_backend_fallback_or_finite_error',
		'limits'              => 'direct_child_only_no_process_tree_or_kernel_preemption_guarantee',
	) === ( $inventory['native_command_supervision'] ?? null ),
	'Native cover conversion and PDF outlines retain shared supervision, explicit environment ownership and finite caller failures.'
);
phase0_contract_inventory_assert( array( 'register one bounded cron action', 'admit exactly one queue worker through an atomic processor advisory lock without charging contention to a job', 'queue only a verified periodical parent under the queue advisory lock with a unique job ID and exact option read-back', 'retain and report invalid queue entries without execution or automatic rescheduling', 'schedule only while an admitted non-terminal job exists and the hook is absent', 'worker confirms the exact job identity before taking the shared parent storage lock', 'select at most four direct periodical-issue covers that pass every anonymous policy gate except the exact expected subsidiary-type denial, in chronological representative positions', 'render deterministic thumbnail and Open Graph JPEGs from bounded image inputs', 'reprobe the parent and every selected source before attaching the generated files', 'commit the exact generated cover tuple plus private provenance marker and require an exact post-read', 'delete only detached marker-owned predecessor files after the verified item commit', 'checkpoint against the latest serialized queue and retain MAX_ATTEMPTS jobs as terminal repair state' ) === $migration_records_by_id['scheduled_periodical_cover_collages']['exact_order'], 'Scheduled periodical-collage inventory must retain its policy, lock, reprobe, exact-commit, cleanup, and terminal-repair order.' );
foreach ( $scheduled_names as $scheduled_name ) {
	phase0_contract_inventory_assert( false !== strpos( $bootstrap_source, $scheduled_name ) || false !== strpos( phase0_contract_inventory_source( 'free-library/includes/free-library-helpers.php' ), $scheduled_name ) || false !== strpos( phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-media-service.php' ), $scheduled_name ) || false !== strpos( phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-external-media-cleanup.php' ), $scheduled_name ) || false !== strpos( phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-cover-derivatives.php' ), $scheduled_name ) || false !== strpos( phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-periodical-cover-collage.php' ), $scheduled_name ), "Scheduled hook {$scheduled_name} must remain source-visible." );
}
phase0_contract_inventory_assert( array( 'version_role', 'source_type', 'source_value', 'readiness_status', 'is_primary', 'language_code', 'timeline_group', 'lms_mode', 'extra_data' ) === $migration_records_by_id['scheduled_subtitle_sync']['reads']['columns'], 'Subtitle scheduling inventory must describe canonical version selection and LMS ownership markers, without a stored YouTube alias dependency.' );
$state_source     = phase0_contract_inventory_source( 'free-library/includes/free-library-helpers.php' );
$readiness_body   = phase0_contract_inventory_method_body_text( $state_source, 'free_library_localization_migration_ready', 'Localization readiness state' );
$package_metadata = json_decode( phase0_contract_inventory_source( 'package.json' ), true );
$lock_metadata    = json_decode( phase0_contract_inventory_source( 'package-lock.json' ), true );
phase0_contract_inventory_assert( 1 === preg_match( "/define\\(\\s*'FREE_LIBRARY_VERSION'\\s*,\\s*'([^']+)'/", $bootstrap_source, $version_match ), 'Plugin must declare its current version.' );
phase0_contract_inventory_assert( 1 === preg_match( '/Version:\s*([0-9.]+)/', $bootstrap_source, $header_version ), 'Plugin header must declare its current version.' );
phase0_contract_inventory_assert( $version_match[1] === $header_version[1] && $version_match[1] === $package_metadata['version'] && $version_match[1] === $lock_metadata['version'] && $version_match[1] === $lock_metadata['packages']['']['version'], 'Plugin header, runtime, package and lockfile versions must agree.' );
phase0_contract_inventory_assert( false !== strpos( phase0_contract_inventory_method_body_text( $bootstrap_source, 'upgrade_check', 'Version state' ), "get_option('free_library_version','0.0.0')" ), 'Stored version state must retain its 0.0.0 default.' );
phase0_contract_inventory_assert( false !== strpos( $readiness_body, "get_option('free_library_localization_migration_pending','no')" ) && false !== strpos( $readiness_body, "get_option('free_library_version','0.0.0')" ), 'Localization readiness must retain exact pending/version defaults.' );
$expected_migration_state_options = array( 'free_library_version', 'free_library_localization_migration_pending', 'free_library_localization_enabled', 'free_library_variant_player_enabled' );
phase0_contract_inventory_assert( $expected_migration_state_options === $migration_records_by_id['migration_state']['reads']['options'] && $expected_migration_state_options === $migration_records_by_id['migration_state']['writes']['options'], 'Migration state inventory must retain the exact source-checked version, pending, and feature-flag option family.' );
phase0_contract_inventory_assert( 'marked-fresh activation leaves absent feature flags untouched; legacy activation and the pre-1.7 upgrade gate add them as false' === end( $migration_records_by_id['migration_state']['exact_order'] ), 'Migration state inventory must distinguish marked-fresh absence from retained legacy false writes.' );

$google_credentials_source = phase0_contract_inventory_source( 'free-library/includes/class-free-library-google-oauth-credentials.php' );
// Persisted migration ordering and owner-loss behavior are exercised by
// google-oauth-credential-migration-regression.php, rather than source layout.
$google_credentials_compact = phase0_contract_inventory_compact_source( $google_credentials_source );
phase0_contract_inventory_assert( false !== strpos( $google_credentials_compact, "constMIGRATION_LOCK='free_library_google_oauth_migration_lock'" ) && false !== strpos( $google_credentials_compact, 'token_matches_current_credentials' ), 'Google migration lock and token-client binding must remain production source contracts.' );

$known_migration_conflict_ids = array_column( $migration_lifecycle['scope']['known_conflicts'], 'id' );
$provider_effect_note         = array_column( $migration_lifecycle['scope']['known_conflicts'], null, 'id' )['non_transactional_provider_side_effects'];
phase0_contract_inventory_assert( false !== strpos( $provider_effect_note['description'], $inventory['storage_and_source_types']['managed_cleanup_containment']['deferral_reason'] ), 'Provider-effect documentation must retain the same physical-deletion deferral as the current cleanup contract.' );
phase0_contract_inventory_assert( 9 === count( $known_migration_conflict_ids ), 'Migration/lifecycle inventory must retain all nine current conflict, containment, dormancy, gate, and failure notes.' );
foreach ( array( 'dormant_legacy_backfills', 'historical_upgrade_work_unreachable', 'unobservable_legacy_migration_outcomes', 'non_atomic_google_credential_options', 'thumbnail_cli_mutates_by_default', 'shared_access_index_repair_nontransactional' ) as $required_conflict_id ) {
	phase0_contract_inventory_assert( in_array( $required_conflict_id, $known_migration_conflict_ids, true ), "Migration/lifecycle inventory must explicitly retain {$required_conflict_id}." );
}
phase0_contract_inventory_assert( ! in_array( 'automatic_visibility_storage_mutation', $known_migration_conflict_ids, true ), 'Automatic visibility storage mutation must not remain a current conflict after containment.' );
phase0_contract_inventory_assert( ! in_array( 'attachment_delete_before_reference_update', $known_migration_conflict_ids, true ), 'Attachment delete-before-reference-update must not remain a current conflict after the failure-safe migration rewrite.' );

$side_effect_matrix_path = phase0_contract_inventory_root() . '/docs/inventory/non-database-side-effects.v1.json';
$side_effect_matrix      = json_decode( file_get_contents( $side_effect_matrix_path ), true );
phase0_contract_inventory_assert( is_array( $side_effect_matrix ) && array( 'schema_version', 'artifact', 'scope', 'invariants', 'operations' ) === array_keys( $side_effect_matrix ), 'Non-database side-effect matrix must expose its exact versioned top-level contract.' );
phase0_contract_inventory_assert( 1 === $side_effect_matrix['schema_version'] && 'free_library_non_database_side_effects' === $side_effect_matrix['artifact'], 'Non-database side-effect matrix must retain schema version 1 and its stable artifact name.' );
phase0_contract_inventory_assert( true === $side_effect_matrix['scope']['source_checked'] && false === $side_effect_matrix['scope']['live_execution_performed'] && false === $side_effect_matrix['scope']['contains_live_values'], 'Non-database side-effect matrix must remain source-only and contain no live values.' );
$side_effect_statuses = $side_effect_matrix['scope']['status_vocabulary'];
$side_effect_ids      = array();
$side_effect_fields   = array( 'id', 'status', 'trigger', 'side_effects', 'commit_boundary', 'durable_state', 'retry_or_compensation', 'operator_gate', 'residual_risk', 'sources' );
foreach ( $side_effect_matrix['operations'] as $operation ) {
	phase0_contract_inventory_assert( $side_effect_fields === array_keys( $operation ), "Non-database side-effect row {$operation['id']} must expose the exact review fields." );
	phase0_contract_inventory_assert( ! in_array( $operation['id'], $side_effect_ids, true ) && in_array( $operation['status'], $side_effect_statuses, true ), "Non-database side-effect row {$operation['id']} must be unique and use a reviewed status." );
	$has_live_effects = 'retired' !== $operation['status'];
	phase0_contract_inventory_assert(
		is_array( $operation['side_effects'] )
		&& ( $has_live_effects ? array() !== $operation['side_effects'] : array() === $operation['side_effects'] )
		&& is_array( $operation['sources'] )
		&& ( $has_live_effects ? array() !== $operation['sources'] : array() === $operation['sources'] ),
		"Non-database side-effect row {$operation['id']} must classify current mutations and omit source anchors when retired."
	);
	foreach ( $operation['sources'] as $source ) {
		phase0_contract_inventory_assert( array( 'path', 'anchor' ) === array_keys( $source ), "Non-database side-effect row {$operation['id']} source must expose only path and anchor." );
		$source_text = phase0_contract_inventory_source( $source['path'] );
		foreach ( explode( '::', $source['anchor'], 2 ) as $anchor_part ) {
			phase0_contract_inventory_assert( false !== strpos( $source_text, $anchor_part ), "Non-database side-effect row {$operation['id']} must remain traceable to {$source['anchor']}." );
		}
	}
	$side_effect_ids[] = $operation['id'];
}
$side_effects_by_id = array_column( $side_effect_matrix['operations'], null, 'id' );
foreach ( array( 'resumable_drive_session_staging', 'drive_to_local_visibility_reconciliation', 'local_and_attachment_visibility_cleanup' ) as $contained_media_family ) {
	phase0_contract_inventory_assert(
		false !== strpos( $side_effects_by_id[ $contained_media_family ]['retry_or_compensation'], 'reference_write_coordination_required' )
		&& false !== strpos( $side_effects_by_id[ $contained_media_family ]['retry_or_compensation'], 'retain' ),
		"Media side-effect inventory {$contained_media_family} must record retained uncertain assets and deferred cleanup."
	);
}
phase0_contract_inventory_assert(
	'operator_contained' === $side_effects_by_id['local_and_attachment_visibility_cleanup']['status']
	&& 'contained' === $side_effects_by_id['temporary_preview_cleanup']['status']
	&& false !== strpos( $side_effects_by_id['temporary_preview_cleanup']['trigger'], 'DELETE /uploads/previews' )
	&& false !== strpos( $side_effects_by_id['temporary_preview_cleanup']['retry_or_compensation'], 'preview_cleanup_failed' ),
	'Preview and visibility cleanup inventory must distinguish validated temporary deletion from retained original assets.'
);
foreach ( array( 'legacy_attachment_storage_migration', 'drive_cover_backfill_and_retirement' ) as $retained_source_family ) {
	phase0_contract_inventory_assert(
		'operator_contained' === $side_effects_by_id[ $retained_source_family ]['status']
		&& false !== strpos( $side_effects_by_id[ $retained_source_family ]['commit_boundary'], 'reference_write_coordination_required' )
		&& false !== strpos( $side_effects_by_id[ $retained_source_family ]['operator_gate'], 'no ' )
		&& false !== strpos( $side_effects_by_id[ $retained_source_family ]['operator_gate'], 'deletion authority' ),
		"Migration side-effect inventory {$retained_source_family} must retain source originals and deny deletion authority to deprecated compatibility flags."
	);
}
phase0_contract_inventory_assert(
	'contained' === $side_effects_by_id['canonical_media_tombstone_cleanup']['status']
	&& false !== strpos( $side_effects_by_id['canonical_media_tombstone_cleanup']['durable_state'], 'reference_write_coordination_required' )
	&& false !== strpos( $side_effects_by_id['canonical_media_tombstone_cleanup']['retry_or_compensation'], 'do not reschedule' )
	&& 'Free_Library_Media_Service::preflight_finalizer_references' === $side_effects_by_id['temporary_preview_cleanup']['sources'][1]['anchor'],
	'Finalizer side-effect inventory must trace retained intent and distinguish staged preview deferral from ad-hoc cleanup.'
);
phase0_contract_inventory_assert(
	array( 'resumable_drive_session_staging', 'oauth_delegated_resumable_transfer', 'auxiliary_drive_cover_and_photo_uploads', 'staged_drive_processing_replacement', 'drive_to_local_visibility_reconciliation', 'local_and_attachment_visibility_cleanup', 'legacy_attachment_storage_migration', 'drive_cover_backfill_and_retirement', 'canonical_media_tombstone_cleanup', 'cover_derivative_queue_processing', 'periodical_cover_collage_processing', 'temporary_preview_cleanup', 'existing_item_pdf_cover_generation', 'batch_og_attachment_link', 'lms_caption_provider_saga', 'unsafe_implicit_visibility_reconciliation', 'explicit_item_activity_publication', 'book_cover_import', 'prepared_lms_source_subtitle_revision' ) === $side_effect_ids,
	'Non-database side-effect matrix must retain the complete reviewed operation order.'
);
phase0_contract_inventory_assert(
	'retired' === $side_effects_by_id['batch_og_attachment_link']['status']
	&& array() === $side_effects_by_id['batch_og_attachment_link']['side_effects']
	&& array() === $side_effects_by_id['batch_og_attachment_link']['sources'],
	'OG batch attachment production must remain explicitly retired after canonical image conversion.'
);
$cover_derivative_source  = phase0_contract_inventory_source( 'free-library/includes/services/class-free-library-cover-derivatives.php' );
$cover_process_job        = phase0_contract_inventory_method_body_text( $cover_derivative_source, 'process_job', 'Cover derivative job boundary' );
$cover_process_job_locked = phase0_contract_inventory_method_body_text( $cover_derivative_source, 'process_job_locked', 'Locked cover derivative commit' );
$cover_process_queue      = phase0_contract_inventory_method_body_text( $cover_derivative_source, 'process_queue', 'Cover derivative queue processing' );
$cover_checkpoint         = phase0_contract_inventory_method_body_text( $cover_derivative_source, 'checkpoint_job_result', 'Cover derivative queue checkpoint' );
phase0_contract_inventory_assert_order( $cover_process_job, array( 'acquire_item_storage_lock($item_id)', 'self::process_job_locked($job)', 'release_item_storage_lock($item_id)' ), 'Cover derivative direct job item-lock boundary' );
phase0_contract_inventory_assert_order( $cover_process_job_locked, array( 'SELECTid,thumbnail_path,og_image_path,extra_dataFROM{$items_table}WHEREid=%d', 'free_library_cover_job_superseded', 'self::generate_derivatives_for_source($source_path)', '$updated=$wpdb->update(', 'SELECTthumbnail_path,og_image_path,extra_dataFROM{$items_table}WHEREid=%d', 'free_library_cover_commit_unverified' ), 'Cover derivative current-source, file generation, canonical write, and exact post-read order' );
phase0_contract_inventory_assert_order( $cover_process_queue, array( 'self::job_is_current($job)', 'self::process_job_locked($job)', 'self::checkpoint_job_result($job,$result)' ), 'Cover derivative current-job processing and latest-queue checkpoint order' );
phase0_contract_inventory_assert_order( $cover_checkpoint, array( 'self::acquire_queue_lock()', 'self::jobs_match($job,$queue[$item_id])', '$attempts=(int)($queue[$item_id][\'attempts\']??0)+1', '$queue[$item_id][\'terminal\']=$terminal', 'unset($queue[$item_id])', 'self::save_queue($queue)' ), 'Cover derivative failure retention, success acknowledgement, and exact queue persistence order' );
phase0_contract_inventory_assert( false !== strpos( $cover_process_queue, 'queue_has_processable_jobs($latest_queue)' ) && false === strpos( $cover_process_queue, '$attempts>=self::MAX_ATTEMPTS' ), 'Terminal cover jobs must remain durable and must not create an automatic reschedule loop.' );
phase0_contract_inventory_assert( 'contained' === $side_effects_by_id['cover_derivative_queue_processing']['status'] && false !== strpos( $side_effects_by_id['cover_derivative_queue_processing']['retry_or_compensation'], 'terminal repair state' ), 'Cover derivative side-effect containment must retain terminal repair state and latest-queue checkpoint semantics.' );
phase0_contract_inventory_assert( 'contained' === $side_effects_by_id['periodical_cover_collage_processing']['status'] && false !== strpos( $side_effects_by_id['periodical_cover_collage_processing']['operator_gate'], 'Manual parent covers always win' ) && false !== strpos( $side_effects_by_id['periodical_cover_collage_processing']['residual_risk'], 'cannot share one transaction' ), 'Periodical-collage side-effect containment must retain manual-cover precedence and its explicit cross-system boundary.' );
phase0_contract_inventory_assert( 'contained' === $side_effects_by_id['existing_item_pdf_cover_generation']['status'] && false !== strpos( $side_effects_by_id['existing_item_pdf_cover_generation']['retry_or_compensation'], 'Exact replay' ) && false !== strpos( $side_effects_by_id['existing_item_pdf_cover_generation']['residual_risk'], 'cannot share one transaction' ), 'Existing-item PDF cover generation must retain exact replay evidence and its explicit cross-system boundary.' );
phase0_contract_inventory_assert(
	'retired' === $side_effects_by_id['auxiliary_drive_cover_and_photo_uploads']['status']
	&& array() === $side_effects_by_id['auxiliary_drive_cover_and_photo_uploads']['side_effects']
	&& array() === $side_effects_by_id['auxiliary_drive_cover_and_photo_uploads']['sources']
	&& false !== strpos( $side_effects_by_id['auxiliary_drive_cover_and_photo_uploads']['durable_state'], 'free_library_external_media_cleanup_queue' )
	&& false !== strpos( $side_effects_by_id['auxiliary_drive_cover_and_photo_uploads']['retry_or_compensation'], 'reference_write_coordination_required' ),
	'Retired auxiliary cover/photo producers must leave no source anchors while preserving queued jobs and deferred physical deletion.'
);
$external_cleanup_record = array_column( $migration_lifecycle['records'], null, 'id' )['external_media_cleanup_journal'];
phase0_contract_inventory_assert(
	false === strpos( $external_cleanup_record['trigger'], 'auxiliary cover uploads' )
	&& false !== strpos( $external_cleanup_record['trigger'], 'staged Drive processing' )
	&& false !== strpos( $external_cleanup_record['trigger'], 'explicit media-storage reconciliation' )
	&& false !== strpos( implode( ' ', $external_cleanup_record['exact_order'] ), 'author-photo' )
	&& false !== strpos( implode( ' ', $external_cleanup_record['exact_order'] ), 'zero-reference result: retain the job with reference_write_coordination_required; no provider or attachment deletion' )
	&& false !== strpos( $external_cleanup_record['mutation_posture'], 'mutates only the bounded cleanup journal' )
	&& false !== strpos( $external_cleanup_record['transaction_posture'], 'physical provider and attachment deletion remains deferred' ),
	'External cleanup must retain current and historical reference guards and accurately record journal-only mutation with physical deletion deferred.'
);

fwrite( STDOUT, "Phase 0 contract and runtime inventory tests passed (runtime hooks: {$runtime_hook_counts['action']} actions, {$runtime_hook_counts['filter']} filters, {$runtime_hook_counts['activation']} activation, {$runtime_hook_counts['deactivation']} deactivation; " . count( $runtime_hooks['exceptions'] ) . " explicit exceptions).\n" );
