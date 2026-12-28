<?php
/**
 * Contract coverage for `wp free-library move`: what it refuses before anything
 * is changed, and how it reads what a packed library says about itself.
 *
 * The container test moves a real library both ways.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

$root = sys_get_temp_dir() . '/free-library-move-' . bin2hex( random_bytes( 6 ) );
mkdir( $root . '/www', 0700, true );
mkdir( $root . '/www/uploads' );
mkdir( $root . '/www/wp/', 0700 );
mkdir( $root . '/content', 0700 );
define( 'ABSPATH', $root . '/www/wp/' );
define( 'WP_CONTENT_DIR', $root . '/content' );
define( 'FREE_LIBRARY_VERSION', '1.7.195' );
define( 'AUTH_KEY', 'a "key" with $dollars \\ and ’ more' );
define( 'CARLINA_LIBRARY_SECRETS_KEY', base64_encode( str_repeat( 'k', 32 ) ) );

/** WP-CLI's error() ends the command with exit status 1. */
final class Move_CLI_Test_Error extends RuntimeException {}

final class WP_CLI {
	/** @var list<string> */
	public static array $commands = array();

	public static function success( string $message ): void {
		unset( $message );
	}
	public static function error( string $message ): void {
		throw new Move_CLI_Test_Error( $message );
	}
	public static function confirm( string $question, array $assoc_args ): void {
		unset( $assoc_args );
		if ( 'ask' === ( $GLOBALS['argv'][1] ?? '' ) ) {
			echo $GLOBALS['root'];
			exit;
		}
		throw new Move_CLI_Test_Error( 'asked: ' . $question );
	}
	public static function log( string $message ): void {
		unset( $message );
	}
	public static function warning( string $message ): void {
		$GLOBALS['warned'] = $message;
	}
	public static function launch( string $command, bool $exit = true ): int {
		unset( $exit );
		exec( $command, $output, $status );
		return $status;
	}
	/** Answers like the real one: `eval` runs in a new process, which reads wp-config.php again. */
	public static function runcommand( string $command, array $options ): object {
		unset( $options );
		self::$commands[] = $command;
		if ( ! str_starts_with( $command, 'eval ' ) ) {
			return (object) array( 'return_code' => 0, 'stdout' => '', 'stderr' => '' );
		}
		return (object) array( 'return_code' => 0, 'stderr' => '', 'stdout' => (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; eval( $argv[2] );' ) . ' ' . escapeshellarg( $GLOBALS['root'] . '/wp-config.php' ) . ' ' . substr( $command, 5 ) ) );
	}
}
eval( 'namespace WP_CLI\\Utils; function locate_wp_config() { return $GLOBALS["root"] . "/wp-config.php"; }' );
/** The part of WP-CLI's tool that is used here, for a file that has each key on a line of its own. */
final class WPConfigTransformer {
	public function __construct( private string $file ) {}
	public function exists( string $type, string $name ): bool {
		return 'constant' === $type && str_contains( (string) file_get_contents( $this->file ), "'{$name}'" );
	}
	/** @param array<string,mixed> $options Options. */
	public function update( string $type, string $name, string $value, array $options ): void {
		$text = (string) file_get_contents( $this->file );
		$line = "define( '{$name}', " . ( $options['raw'] ? $value : var_export( $value, true ) ) . ' );';
		if ( $this->exists( $type, $name ) ) {
			$text = preg_replace_callback( "/^define\\( '{$name}'.*$/m", static fn(): string => $line, $text );
		} elseif ( str_contains( $text, $options['anchor'] ?? "/* That's all, stop editing!" ) ) {
			$place = $options['anchor'] ?? "/* That's all, stop editing!";
			$text  = str_replace( $place, isset( $options['anchor'] ) ? $place . "\n" . $line : $line . "\n" . $place, $text );
		} else {
			throw new Exception( 'Unable to locate placement anchor.' );
		}
		file_put_contents( $this->file, $GLOBALS['spoil'] ?? $text );
	}
}
final class Free_Library_Local_Storage {
	/** @return array{path:string} */
	public function protected_root_status(): array {
		return array( 'path' => $GLOBALS['private'] );
	}
}
final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $name ): string {
		return 'mine_free_library_' . $name;
	}
}
final class Move_Test_Database {
	public string $prefix     = 'mine_';
	public string $users      = 'mine_users';
	public string $usermeta   = 'mine_usermeta';
	public string $posts      = 'mine_posts';
	public string $options    = 'mine_options';
	public string $last_error = '';
	/** @var array<string,int|string|null> */
	public array $answers = array();

	public function prepare( string $query, mixed ...$values ): string {
		foreach ( $values as $value ) {
			$query = (string) preg_replace_callback( '/%[isd]/', static fn(): string => (string) $value, $query, 1 );
		}
		return str_replace( '%%', '%', $query );
	}
	public function esc_like( string $text ): string {
		return $text;
	}
	public function get_var( string $query ): int|string|null {
		foreach ( $this->answers as $part => $answer ) {
			if ( str_contains( $query, $part ) ) {
				return $answer;
			}
		}
		return null;
	}
}

$multisite = false;
function is_multisite(): bool {
	global $multisite;
	return $multisite;
}
function wp_is_writable( string $path ): bool {
	return is_writable( $path );
}
function trailingslashit( string $path ): string {
	return rtrim( $path, '/' ) . '/';
}
function home_url(): string {
	return 'https://site.example';
}
function site_url(): string {
	return 'https://site.example/wp';
}
function wp_parse_url( string $url, int $part ): mixed {
	return parse_url( $url, $part );
}
/** @return array{basedir:string} */
function wp_upload_dir( ?string $time, bool $create ): array {
	unset( $time, $create );
	return array( 'basedir' => $GLOBALS['root'] . '/content/uploads' );
}
function get_option( string $name ): string {
	return 'free_library_page_id' === $name ? '7' : '';
}
function get_bloginfo( string $what ): string {
	return 'version' === $what ? '7.2' : '';
}
function wp_delete_file( string $file ): void {
	unlink( $file );
}
function wp_mkdir_p( string $folder ): bool {
	return is_dir( $folder ) || mkdir( $folder, 0700, true );
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-move-cli.php';

$checks = 0;
function move_same( mixed $expected, mixed $found, string $what ): void {
	global $checks;
	++$checks;
	if ( $expected !== $found ) {
		fwrite( STDERR, "FAIL {$what}\nexpected " . var_export( $expected, true ) . "\nfound    " . var_export( $found, true ) . "\n" );
		exit( 1 );
	}
}
function move_says( string $part, callable $run, string $what ): void {
	try {
		$run();
		$said = 'nothing';
	} catch ( Move_CLI_Test_Error $error ) {
		$said = $error->getMessage();
	}
	move_same( true, str_contains( $said, $part ), $what . ' (it said: ' . $said . ')' );
}
/** Pack a library by hand: what is given replaces what a good one holds. */
function move_file( array $parts = array() ): string {
	global $root;
	$folder = $root . '/make-' . bin2hex( random_bytes( 4 ) );
	mkdir( $folder . '/library', 0700, true );
	$parts += array(
		'database.sql.gz' => 'tables',
		'keys.php'        => "<?php\n",
		'about.txt'       => "format 2\nprogram 1.7.195 with WordPress 7.2\naddress https://old.example\nmade 2026-12-28T00:00:00Z\nprefix old_\n",
		'complete'        => '',
	);
	$parts += array( 'sums.txt' => hash( 'sha256', $parts['database.sql.gz'] ) . "  database.sql.gz\n" . hash( 'sha256', $parts['keys.php'] ?? '' ) . "  keys.php\n" );
	foreach ( $parts as $name => $content ) {
		if ( null !== $content ) {
			file_put_contents( $folder . '/library/' . $name, $content );
		}
	}
	exec( 'tar -cf ' . escapeshellarg( $folder . '.tar' ) . ' -C ' . escapeshellarg( $folder ) . ' library' );
	return $folder . '.tar';
}

mkdir( $root . '/content/uploads' );
$private = $root . '/private';
$config  = "<?php\ndefine( 'AUTH_KEY', 'old' );\n/* That's all, stop editing! */\n";
file_put_contents( $root . '/wp-config.php', $config );
$wpdb          = new Move_Test_Database();
$empty         = array( 'free_library_items' => 0, 'mine_users' => 1, 'mine_posts' => 0 );
$wpdb->answers = $empty;
$move          = new Free_Library_Move_CLI();
$unpack        = static function ( string $file ) use ( $move ): callable {
	return static fn() => $move->unpack( array( $file ), array() );
};

// Packing.
move_says( 'belongs to the website', static fn() => $move->pack( array( $root . '/www/uploads/library.tar' ) ), 'a file inside the website is refused' );
foreach ( array( 'www' => 'in the folder above WordPress', 'www/wp' => 'beside WordPress', 'content/uploads' => 'in the uploads' ) as $folder => $where ) {
	move_says( 'belongs to the website', static fn() => $move->pack( array( "{$root}/{$folder}/library.tar" ) ), "a file {$where} is refused" );
}
copy( move_file(), $root . '/www/library.tar' );
move_says( 'belongs to the website', $unpack( $root . '/www/library.tar' ), 'and it is not unpacked there, where a copy of the database would stay' );
symlink( $root . '/www/uploads', $root . '/link' );
move_says( 'belongs to the website', static fn() => $move->pack( array( $root . '/link/library.tar' ) ), 'also behind a link' );
touch( $root . '/there.tar' );
move_says( 'is there already', static fn() => $move->pack( array( $root . '/there.tar' ) ), 'nothing is overwritten' );
move_says( 'Say where to write', static fn() => $move->pack( array() ), 'a file has to be named' );
foreach ( array( 'users' => 'shared_users', 'usermeta' => 'mine_accounts' ) as $name => $table ) {
	$usual       = $wpdb->$name;
	$wpdb->$name = $table;
	move_says( 'keeps accounts in the table ' . $table, static fn() => $move->pack( array( $root . '/x.tar' ) ), 'accounts in a table with a name of its own are not left out in silence' );
	move_says( 'keeps accounts in the table ' . $table, $unpack( move_file() ), 'nor put where this site does not look for them' );
	$wpdb->$name = $usual;
}
$wpdb->answers = array( 'protected-local://' => 3 );
move_says( 'has private files, but their folder cannot be read here: ' . $private, static fn() => $move->pack( array( $root . '/x.tar' ) ), 'nor are private files that this account cannot see' );
$wpdb->answers = $empty;
$multisite = true;
move_says( 'one site', static fn() => $move->pack( array( $root . '/x.tar' ) ), 'a network is refused' );
move_says( 'one site', $unpack( move_file() ), 'in both directions' );
$multisite = false;

// The clean-up at the end of the process is seen from outside.
$child = $argv[1] ?? '';
if ( 'ask' === $child ) {
	$move->unpack( array( move_file() ), array() );
}
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ask 2>&1', $said );
preg_match( '#/[^ ]*free-library-move-[0-9a-f]+#', implode( ' ', $said ), $place );
move_same( array(), glob( ( $place[0] ?? '/nowhere' ) . '/.library-*' ), 'nothing is left when somebody is asked and does not agree' );
move_same( true, is_dir( $place[0] ?? '/nowhere' ), 'which was looked for in the right place' );
exec( 'rm -rf -- ' . escapeshellarg( $place[0] ) );

// Unpacking: a good file reaches the question, and nothing before it changes the site.
move_says( 'asked: Replace this site (https://site.example) with the library of https://old.example?', $unpack( move_file() ), 'a good file leads to the question' );
move_says( 'asked:', $unpack( move_file( array( 'about.txt' => "format 1\nprogram 1.7.194 with WordPress 7.1\naddress http://localhost:8080\nmade x\n" ) ) ), 'so does a backup of the image' );
move_says( 'not a packed library', $unpack( move_file( array( 'about.txt' => "format 3\nprogram 1.7.195 with WordPress 7.2\nprefix old_\n" ) ) ), 'a newer kind is refused' );
move_says( 'not a packed library', $unpack( move_file( array( 'about.txt' => "format 2\nprogram 1.7.195 with WordPress 7.2\nprefix old_`; DROP\n" ) ) ), 'and a prefix that is none' );
move_says( 'The end of the file is missing', $unpack( move_file( array( 'complete' => null ) ) ), 'a file that was cut off is refused' );
move_says( 'damaged', $unpack( move_file( array( 'sums.txt' => str_repeat( '0', 64 ) . "  database.sql.gz\n" ) ) ), 'and one that was changed' );
move_says( 'newer than the one here', $unpack( move_file( array( 'about.txt' => "format 2\nprogram 1.8.0 with WordPress 7.2\naddress x\nprefix old_\n" ) ) ), 'and one of a later version' );
foreach ( array( 'free_library_items' => 1, 'mine_users' => 2, 'mine_posts' => 1 ) as $table => $rows ) {
	$wpdb->answers = array( $table => $rows ) + $empty;
	move_says( 'This site is in use', $unpack( move_file() ), 'a site in use is refused: ' . $table );
}
$wpdb->answers    = $empty;
$wpdb->last_error = 'no such table';
move_says( 'The database did not answer. no such table', $unpack( move_file() ), 'and one that cannot be counted' );
$wpdb->last_error = '';
$wpdb->answers    = array( 'mine_users' => null ) + $empty;
move_says( 'The database did not answer', $unpack( move_file() ), 'also if only one of the questions has no answer' );
$wpdb->answers    = $empty;
mkdir( $private );
move_says( 'asked:', $unpack( move_file() ), 'an empty folder for private files is no reason' );
touch( $private . '/book.epub' );
move_says( 'This site is in use', $unpack( move_file() ), 'a file in it is' );
unlink( $private . '/book.epub' );
$linked = move_file();
exec( 'cd ' . escapeshellarg( substr( $linked, 0, -4 ) ) . ' && ln -s / library/uploads && tar -cf ' . escapeshellarg( $linked ) . ' library' );
move_says( 'holds links', $unpack( $linked ), 'a link in the file is not followed' );
move_says( 'newer than the one here (7.2)', $unpack( move_file( array( 'about.txt' => "format 2\nprogram 1.7.195 with WordPress 7.3\naddress x\nprefix old_\n" ) ) ), 'a library of a newer WordPress is refused' );
move_says( 'damaged', $unpack( move_file( array( 'keys.php' => null, 'sums.txt' => hash( 'sha256', 'tables' ) . "  database.sql.gz\n  keys.php\n" ) ) ), 'and one without keys' );

move_same( array(), WP_CLI::$commands, 'nothing was run up to the question' );
move_same( 2, count( glob( $root . '/.library-*' ) ), 'and only the two that wait for an answer have a folder' );

// Keys travel as they are, and a file of keys is read, never run.
$call = static fn( string $method, mixed ...$values ): mixed => ( new ReflectionMethod( $move, $method ) )->invoke( $move, ...$values );
file_put_contents( $root . '/keys.php', $call( 'keys' ) );
$expected = array( 'AUTH_KEY' => AUTH_KEY, 'CARLINA_LIBRARY_SECRETS_KEY' => CARLINA_LIBRARY_SECRETS_KEY );
move_same( $expected, $call( 'keys_in', $root . '/keys.php' ), 'every key arrives unchanged, and only those that the site has' );
move_same( $expected, json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; echo json_encode( array( "AUTH_KEY" => AUTH_KEY, "CARLINA_LIBRARY_SECRETS_KEY" => CARLINA_LIBRARY_SECRETS_KEY ) );' ) . ' ' . escapeshellarg( $root . '/keys.php' ) ), true ), 'the image, which runs the file, gets the same' );
file_put_contents( $root . '/other.php', "<?php\ndefine( \"AUTH_SALT\", \"c2FsdA==\" );\ndefine( \"WP_DEBUG\", \"1\" );\ndefine( \"NONCE_KEY\", system( \"id\" ) );\ntouch( \"" . $root . "/ran\" );\n" );
move_same( array( 'AUTH_SALT' => 'c2FsdA==' ), $call( 'keys_in', $root . '/other.php' ), 'a key of the image is taken as written, and nothing that is no key' );
move_same( false, file_exists( $root . '/ran' ), 'and nothing in the file is run' );

// They go into wp-config.php without being part of a command, and only if PHP then reads them so.
$file = $root . '/wp-config.php';
$read = static fn( string $name ): string => (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; echo constant( $argv[2] );' ) . ' ' . escapeshellarg( $file ) . ' ' . $name );
$keys = array( 'AUTH_KEY' => '--exec=a "key" with \\ and \'; $1', 'AUTH_SALT' => 'plain $2 ~`+', 'NONCE_KEY' => 'c2FsdA==' );
foreach ( array( 'with' => $config, 'without' => str_replace( "/* That's all, stop editing! */", '', $config ) ) as $kind => $text ) {
	file_put_contents( $file, $text );
	WP_CLI::$commands = array();
	move_same( $file, $call( 'config_for', $keys ), "a file {$kind} WordPress's own last line is fine" );
	$call( 'open_folder', $root );
	$call( 'write_keys', $file, $keys );
	move_same( $keys, array( 'AUTH_KEY' => $read( 'AUTH_KEY' ), 'AUTH_SALT' => $read( 'AUTH_SALT' ), 'NONCE_KEY' => $read( 'NONCE_KEY' ) ), "every key is read as it was, {$kind} that line" );
	move_same( array(), array_filter( $keys, static fn( string $key ): bool => str_contains( implode( WP_CLI::$commands ), $key ) ), 'and none was part of a command' );
}
file_put_contents( $file, $config );
$spoil = "<?php\ndefine( 'AUTH_KEY', 'another' );\ndefine( 'AUTH_SALT', '' );\ndefine( 'NONCE_KEY', '' );\n";
$call( 'close_folder' );
file_put_contents( $file, $config );
$call( 'open_folder', $root );
move_says( 'The keys could not be written', static fn() => $call( 'write_keys', $file, $keys ), 'keys that PHP reads otherwise are an error' );
move_same( $config, file_get_contents( $file ), 'and the file is as it was' );
$spoil = null;
define( 'NONCE_SALT', 'from another file' );
move_says( 'gets the key NONCE_SALT from somewhere else', static fn() => $call( 'config_for', array( 'NONCE_SALT' => 'x' ) ), 'a key that would not be read is noticed before anything is changed' );
chmod( $file, 0400 );
if ( ! is_writable( $file ) ) {
	move_says( 'wp-config.php cannot be changed here', static fn() => $call( 'config_for', $keys ), 'and so is a file that cannot be written' );
}

// The tables of the file get names of this run, and nothing else may be in it.
$dump   = static function ( string $sql ) use ( $root ): string {
	file_put_contents( $root . '/dump.gz', gzencode( $sql ) );
	return $root . '/dump.gz';
};
$rename = static fn( string $sql ): callable => static fn() => $call( 'rename_in', $dump( $sql ), $root . '/dump.sql', 'old_', 'mrun_' );
$good   = "/*M!999999\\- enable the sandbox mode */ \n/*!40101 SET NAMES utf8mb4 */;\nDROP TABLE IF EXISTS `old_options`;\nCREATE TABLE `old_options` (\n  `a` text\n);\nLOCK TABLES `old_options` WRITE;\n/*!40000 ALTER TABLE `old_options` DISABLE KEYS */;\nINSERT INTO `old_options` VALUES ('DROP TABLE `old_users`;\\nDROP TABLE `old_users`; `old_options`');\nUNLOCK TABLES;\nCREATE TABLE `old_free_library_items` (\n  `b` int\n);\n";
$end    = "\n-- Dump completed on 2026-12-28\n";
move_same( array( 'options', 'free_library_items' ), $rename( $good . $end )(), 'the tables of the file are named' );
$text = (string) file_get_contents( $root . '/dump.sql' );
move_same( str_replace( array( "/*M!999999\\- enable the sandbox mode */ \n", 'EXISTS `old_', 'CREATE TABLE `old_', 'LOCK TABLES `old_', 'ALTER TABLE `old_', 'INTO `old_' ), array( '', 'EXISTS `mrun_', 'CREATE TABLE `mrun_', 'LOCK TABLES `mrun_', 'ALTER TABLE `mrun_', 'INTO `mrun_' ), $good . $end ), $text, 'and only the names in the statements are changed, not what is stored' );
move_says( 'has no end', $rename( $good ), 'a copy that was cut off is refused' );
foreach ( array( 'DROP TABLE `old_other`;', 'DROP TABLE `mine_options`;', 'DROP TABLE IF EXISTS `old_options`, `mine_options`;', 'drop table mine_options;', '/*!50001 CREATE VIEW `old_options` AS SELECT 1 */;', "UPDATE `old_options` SET a = 1;", 'USE mysql;', 'GRANT ALL ON *.* TO x;', "LOAD DATA INFILE '/etc/passwd' INTO TABLE `old_options`;" ) as $line ) {
	move_says( 'holds more than a library', $rename( $good . $line . $end ), 'not in a library: ' . $line );
}

// Folders of the site stand in the file under the library's names, with what lies in them.
mkdir( $root . '/files/2026/deep', 0700, true );
mkdir( $root . '/files/private/books', 0700, true );
mkdir( $root . '/far' );
file_put_contents( $root . '/far/c.txt', 'x' );
symlink( $root . '/far', $root . '/files/2026/link' );
file_put_contents( $root . '/files/2026/deep/a picture.txt', 'x' );
file_put_contents( $root . '/files/private/books/b.txt', 'x' );
$call( 'open_folder', $root );
$work = ( new ReflectionProperty( $move, 'work' ) )->getValue( $move );
mkdir( $work . '/none' );
exec( 'tar --create --dereference --file=' . escapeshellarg( $root . '/folders.tar' ) . ' --directory=' . escapeshellarg( $work ) . $call( 'folder_for_tar', $root . '/files', 'uploads', $root . '/files/private' ) . $call( 'folder_for_tar', $root . '/files/private', 'private' ) . ' && tar -tf ' . escapeshellarg( $root . '/folders.tar' ), $names );
sort( $names );
move_same( array( 'library/private/', 'library/private/books/', 'library/private/books/b.txt', 'library/uploads/', 'library/uploads/2026/', 'library/uploads/2026/deep/', 'library/uploads/2026/deep/a picture.txt', 'library/uploads/2026/link/', 'library/uploads/2026/link/c.txt' ), $names, 'a private folder inside the uploads is packed once, as the private one, and what lies behind a link comes along' );
$call( 'close_folder' );
move_same( true, is_file( $root . '/files/2026/deep/a picture.txt' ), 'cleaning up removes the links, not what they lead to' );
mkdir( $root . '/new/2026', 0700, true );
mkdir( $root . '/new/deep/er', 0700, true );
file_put_contents( $root . '/new/deep/er/d.txt', 'only in the library' );
file_put_contents( $root . '/new/2026/a.txt', 'the library\'s' );
file_put_contents( $root . '/new/2026/b.txt', 'only in the library' );
mkdir( $root . '/content/uploads/2026' );
file_put_contents( $root . '/content/uploads/2026/a.txt', 'the site\'s' );
file_put_contents( $root . '/content/uploads/2026/c.txt', 'only in the site' );
$call( 'open_folder', $root );
$call( 'note_files', $root . '/new', $root . '/content/uploads' );
$call( 'copy_folder', $root . '/new', $root . '/content/uploads' );
$call( 'note_files', $root . '/new', $root . '/empty' );
$call( 'copy_folder', $root . '/new', $root . '/empty' );
file_put_contents( $root . '/empty/deep/other.txt', 'from another request' );
$held = static fn(): array => array_map( static fn( string $file ): string => basename( $file ) . ' ' . file_get_contents( $file ), glob( $root . '/content/uploads/2026/*' ) );
move_same( array( "a.txt the library's", 'b.txt only in the library', 'c.txt only in the site' ), $held(), 'the uploads of the library come beside those of the site' );
move_says( 'later step', static fn() => $call( 'stop', 'A later step failed.' ), 'after that a step may fail too' );
move_same( array( "a.txt the site's", 'c.txt only in the site' ), $held(), 'then every file of the site is as it was' );
move_same( false, is_dir( $root . '/content/uploads/deep' ), 'and has no folder more' );
move_same( array( $root . '/empty/deep', $root . '/empty/deep/other.txt' ), array_merge( glob( $root . '/empty/*' ), glob( $root . '/empty/deep/*' ) ), 'a folder that was empty has only what somebody else has put into it since' );
$call( 'open_folder', $root );
$call( 'note_files', $root . '/new', $root . '/content/uploads' );
$work = ( new ReflectionProperty( $move, 'work' ) )->getValue( $move );
exec( 'rm -rf ' . escapeshellarg( $root . '/content/uploads/2026' ) );
move_says( 'later step failed. Except for the files named above', static fn() => @$call( 'stop', 'A later step failed.' ), 'a file that cannot be put back is not passed over in silence' );
move_same( array( true, "the site's" ), array( str_contains( $GLOBALS['warned'], $root . '/content/uploads/2026/a.txt' ), (string) @file_get_contents( $work . '/replaced' . $root . '/content/uploads/2026/a.txt' ) ), 'it is named and kept' );
exec( 'rm -rf -- ' . escapeshellarg( $root . '/content/uploads' ) );
clearstatcache( true );
move_same( false, realpath( $root . '/content/uploads' ), 'PHP has noticed that the uploads are gone' );
move_same( $root . '/content/uploads', $call( 'folders' )[0], 'uploads that WordPress has not begun yet have their place all the same' );

exec( 'rm -rf -- ' . escapeshellarg( $root ) );
echo "Move command: {$checks} checks passed.\n";
