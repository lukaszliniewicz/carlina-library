<?php
/**
 * Static safety contract for the opt-in, Docker-backed fixture sanitizer.
 * The actual lifecycle is exercised separately by the synthetic Compose lane.
 */

$root = dirname( __DIR__ );
$runner_path = $root . '/tests/integration/run-production-fixture-sanitizer.sh';
$compose_path = $root . '/tests/integration/migration-rehearsal.compose.yml';
$php85_compose_path = $root . '/tests/integration/migration-rehearsal.php85.compose.yml';
$mariadb_compose_path = $root . '/tests/integration/migration-rehearsal.mariadb.compose.yml';
$sanitizer_path = $root . '/tests/fixtures/migration/production-derived-fixture-sanitizer.php';
$seed_path = $root . '/tests/fixtures/migration/production-derived-fixture-rehearsal.php';

$runner = file_get_contents( $runner_path );
$compose = file_get_contents( $compose_path );
$php85_compose = file_get_contents( $php85_compose_path );
$mariadb_compose = file_get_contents( $mariadb_compose_path );
$sanitizer = file_get_contents( $sanitizer_path );
$seed = file_get_contents( $seed_path );

if (
	false === $runner ||
	false === $compose ||
	false === $php85_compose ||
	false === $mariadb_compose ||
	false === $sanitizer ||
	false === $seed
) {
	throw new RuntimeException( 'Could not read the production-derived fixture sanitizer contract surfaces.' );
}

$assertions = 0;
$assert = static function( bool $condition, string $message ) use ( &$assertions ): void {
	$assertions++;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};

$assert( false !== strpos( $runner, "MODE='synthetic'" ) || false !== strpos( $runner, "MODE='input'" ), 'Runner must expose explicit synthetic/input modes.' );
$assert( false !== strpos( $runner, 'FL_FIXTURE_I_UNDERSTAND_SOURCE_IS_SENSITIVE' ), 'Real-input mode must require an explicit sensitive-source acknowledgement.' );
$assert( false !== strpos( $runner, 'Refusing non-local Docker endpoint' ), 'Runner must reject SSH/TCP Docker contexts instead of sending source data to a remote engine.' );
$assert( false !== strpos( $runner, '[ ! -f "${INPUT_FILE}" ] || [ -L "${INPUT_FILE}" ]' ), 'Input must be a regular, non-symlink local file.' );
$assert( substr_count( $runner, 'sha256sum --check --status' ) >= 2, 'Runner must verify the input checksum before and after import.' );
$assert( false !== strpos( $runner, '[ -e "${OUTPUT_FILE}" ]' ), 'Runner must refuse to overwrite an output fixture.' );
$assert( false !== strpos( $runner, 'CREATE|DROP)[[:space:]]+DATABASE' ), 'Runner must reject database-selection/destruction directives.' );
$assert( false !== strpos( $runner, 'INTO[[:space:]]+(OUTFILE|DUMPFILE)' ), 'Runner must reject server-side file directives.' );
$assert( false !== strpos( $runner, 'USER|TRIGGER|EVENT|PROCEDURE|FUNCTION|VIEW' ), 'Runner must reject executable database programs before import.' );
$assert( false !== strpos( $runner, 'flfix-' ) && false !== strpos( $runner, 'fl_fixture_' ), 'Runner must narrowly name disposable Compose and database targets.' );
$assert( false !== strpos( $runner, 'mysql -u"$MYSQL_USER" "$MYSQL_DATABASE"' ), 'Import/export must use the database-scoped application account.' );
$assert( 0 === preg_match( '/\b(?:ssh|scp|sftp|rsync|curl|wget)\b/', $runner ), 'Runner must have no remote-source or network-fetch command.' );
$assert( 0 === preg_match( '/\bgit\s+(?:add|commit|push)\b/', $runner ), 'Runner must never version or publish a generated fixture.' );
$assert( false !== strpos( $runner, '--skip-plugins --skip-themes' ), 'Sanitization must run without imported plugins or themes.' );
$assert( false !== strpos( $runner, 'assert_no_database_programs' ) && false !== strpos( $runner, 'refusing the first WordPress write' ), 'Imported database programs must be rejected before the sanitizer sentinel write.' );
$assert( false !== strpos( $runner, 'down --volumes --remove-orphans' ), 'Disposable containers and volumes must be torn down on every exit.' );

$assert( 0 === preg_match( '/^[[:space:]]*ports:/m', $compose ), 'Fixture Compose services must publish no ports.' );
$assert( 3 === substr_count( $compose, '@sha256:' ), 'Every fixture image must be digest-pinned.' );
$assert( 2 === substr_count( $php85_compose, '@sha256:' ), 'Every PHP 8.5 override image must be digest-pinned.' );
$assert( 0 === preg_match( '/^[[:space:]]*ports:/m', $php85_compose ), 'The PHP 8.5 override must publish no ports.' );
$assert( 1 === substr_count( $mariadb_compose, '@sha256:' ), 'The MariaDB override image must be digest-pinned.' );
$assert( 0 === preg_match( '/^[[:space:]]*ports:/m', $mariadb_compose ), 'The MariaDB override must publish no ports.' );
$assert(
	0 === preg_match( '/^[[:space:]]*image:[[:space:]]*\$\{/m', $compose . "\n" . $php85_compose . "\n" . $mariadb_compose ),
	'Fixture images must not be caller-supplied through interpolation.'
);
$assert( false !== strpos( $compose, 'WORDPRESS_TABLE_PREFIX: ${FL_REHEARSAL_TABLE_PREFIX:-wp_}' ), 'Fixture runner must support an explicitly validated WordPress table prefix.' );
$assert( substr_count( $compose, ':ro' ) >= 3, 'Source and fixture mounts must remain read-only.' );

$assert( false !== strpos( $sanitizer, '/^fl_fixture_[a-f0-9]{8}$/' ), 'Sanitizer must independently enforce the exact disposable database name.' );
$assert( false !== strpos( $sanitizer, "array( 'db', 'db:3306' )" ), 'Sanitizer must independently enforce the disposable Compose database host.' );
$assert( false !== strpos( $sanitizer, 'SENTINEL_OPTION' ) && false !== strpos( $sanitizer, 'hash_equals( $token, $stored )' ), 'Sanitizer must require a one-run in-database sentinel.' );
$assert( false !== strpos( $sanitizer, 'is_multisite()' ), 'Unsupported Multisite imports must fail closed.' );
$assert( false !== strpos( $sanitizer, 'DROP {$kind}' ), 'Unrelated imported tables must be removed.' );
$assert( false !== strpos( $sanitizer, 'drop_imported_programs()' ), 'Sanitizer must independently remove imported database programs.' );
$assert( false !== strpos( $sanitizer, "'allowed_classes' => false" ), 'Serialized imported data must not instantiate PHP classes.' );
$assert( false !== strpos( $sanitizer, 'get_option_descriptors()' ), 'Option sanitization must derive from the current configuration contract.' );
$assert( false !== strpos( $sanitizer, "'secrets' === \$descriptor['domain']" ), 'Secret options must be deleted.' );
$assert( false !== strpos( $sanitizer, "'queue' === \$descriptor['type']" ), 'Operational queue options must be deleted.' );
$assert( false !== strpos( $sanitizer, "update_option( 'active_plugins', array()" ), 'Imported plugin activation must be cleared.' );
$assert( false !== strpos( $sanitizer, 'verify_library_table' ) && false !== strpos( $sanitizer, 'fixture-key-' ), 'Sanitized Library values and structured keys must be independently constrained.' );
$assert( false !== strpos( $sanitizer, 'source_database_accessed_by_runner' ) && false !== strpos( $sanitizer, "'contains_live_credentials' => 'not_certified'" ), 'Sanitized output must carry a conservative machine-readable provenance manifest.' );
$assert( false !== strpos( $sanitizer, "'public_release_approved' => false" ), 'A sanitizer run must never certify its own output for public release.' );

$assert( false !== strpos( $seed, 'SYNTHETIC-PRIVATE-SOURCE-DO-NOT-RETAIN' ), 'Synthetic rehearsal must seed an unmistakable private sentinel.' );
$assert( false !== strpos( $seed, 'private_plugin_payload' ), 'Synthetic rehearsal must prove unrelated plugin tables are removed.' );
$assert( false !== strpos( $seed, 'free_library_encryption_key' ) && false !== strpos( $seed, 'free_library_external_media_cleanup_queue' ), 'Synthetic rehearsal must seed secret and operational option examples.' );

echo "Production-derived fixture sanitizer contract passed ({$assertions} assertions).\n";
