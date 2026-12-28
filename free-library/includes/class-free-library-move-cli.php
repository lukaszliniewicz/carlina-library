<?php
/**
 * WP-CLI commands that move a library between a WordPress site and the image.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Move a library to another server, or to and from the Carlina Library image.
 */
final class Free_Library_Move_CLI {
	/** Constants of wp-config.php without which logins, links and stored passwords end. */
	private const KEYS = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT', 'CARLINA_LIBRARY_SECRETS_KEY' );

	/** Tables that a WordPress with one site has, without their prefix. The Library's own begin with free_library_. */
	private const TABLES = array( 'commentmeta', 'comments', 'links', 'options', 'postmeta', 'posts', 'term_relationships', 'term_taxonomy', 'termmeta', 'terms', 'usermeta', 'users', 'iarf_content_languages' );

	/** Settings that belong to the server and not to the library. */
	private const OF_THE_SERVER = array( 'home', 'siteurl', 'upload_path', 'upload_url_path', 'active_plugins' );

	/**
	 * Folder of this run, removed at its end.
	 *
	 * @var string
	 */
	private $work = '';

	/**
	 * Name of this run in the database: tables that begin with m or o and this name are removed at its end.
	 *
	 * @var string
	 */
	private $aside = '';

	/**
	 * Files and folders that this run brings, each with a copy of the file it replaces or with nothing. Undone unless the library is in place at the end.
	 *
	 * @var array<string,string>
	 */
	private $brought = array();

	/**
	 * Pack this site's library into one file.
	 *
	 * The file holds WordPress's own tables and the Library's, the accounts, the
	 * keys and all uploads. Tables of other plugins stay out. Nothing here is
	 * changed. Nobody should delete works while it runs. The file opens the whole
	 * library, so keep it safe.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The file to write, outside the folder of the website.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library move pack ~/library.tar
	 *
	 * @param array<int,string> $args Positional arguments.
	 * @return void
	 */
	public function pack( $args ): void {
		global $wpdb;
		$this->need_one_site();
		$file = $this->place_for( (string) ( $args[0] ?? '' ) );
		list( $uploads, $private ) = $this->folders();
		$this->need_everything( $uploads, $private );
		$this->open_folder( dirname( $file ) );
		$library = $this->work . '/library';
		wp_mkdir_p( $library );

		$this->dump( $this->tables( $wpdb->prefix ), $library . '/database.sql' );
		$this->must( 'gzip ' . escapeshellarg( $library . '/database.sql' ), 'The database could not be packed.' );
		file_put_contents( $library . '/keys.php', $this->keys() );
		file_put_contents(
			$library . '/about.txt',
			sprintf(
				"format 2\nprogram %s with WordPress %s\naddress %s\nmade %s\nprefix %s\n",
				FREE_LIBRARY_VERSION,
				get_bloginfo( 'version' ),
				home_url(),
				gmdate( 'Y-m-d\TH:i:s\Z' ),
				$wpdb->prefix
			)
		);
		file_put_contents( $library . '/sums.txt', hash_file( 'sha256', $library . '/database.sql.gz' ) . '  database.sql.gz' . "\n" . hash_file( 'sha256', $library . '/keys.php' ) . '  keys.php' . "\n" );
		// It stands at the very end, so a file that was cut off is noticed.
		wp_mkdir_p( $this->work . '/last/library' );
		touch( $this->work . '/last/library/complete' );
		wp_mkdir_p( $this->work . '/none' );

		// In the folder of this run nobody else can have put a file or a link of that name.
		$whole = $this->work . '/whole.tar';
		// What lies behind a link comes along: on the new server the link would lead nowhere.
		$command = 'tar --create --dereference --file=' . escapeshellarg( $whole )
			. ' --directory=' . escapeshellarg( $this->work ) . ' library'
			. $this->folder_for_tar( $uploads, 'uploads', $private )
			. $this->folder_for_tar( $private, 'private' )
			. ' --directory=' . escapeshellarg( $this->work . '/last' ) . ' library/complete';
		$before  = umask( 0077 );
		$status  = $this->run( $command );
		umask( $before );
		// Status 1 says that a file changed while it was read.
		if ( $status > 1 || ! rename( $whole, $file ) ) {
			$this->stop( 'The files could not be packed.', true );
		}
		$this->close_folder();
		WP_CLI::success( 'The library is in ' . $file . '. It opens everything, so keep it safe and delete it when it is no longer needed.' );
	}

	/**
	 * Put a packed library, or a backup of the image, in place of this site.
	 *
	 * Only for a WordPress that has one account and a Library without works: its
	 * tables, its account and its keys are replaced. The database as it was is
	 * kept beside the file. Only take a file that you made yourself: it brings
	 * its own administrators.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The packed library, or what `./library backup` made.
	 *
	 * [--yes]
	 * : Do not ask.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library move unpack ~/library-2027-01-31-0915.tar
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function unpack( $args, $assoc_args ): void {
		global $wpdb;
		$this->need_one_site();
		$file = realpath( (string) ( $args[0] ?? '' ) );
		if ( false === $file || ! is_readable( $file ) ) {
			$this->stop( 'Which file? wp free-library move unpack <file>' );
		}
		$this->need_place_outside( dirname( $file ) );
		list( $uploads, $private ) = $this->folders();
		$this->need_empty_site( $private );
		$this->open_folder( dirname( $file ) );
		$this->must( 'tar --extract --no-same-owner --file=' . escapeshellarg( $file ) . ' --directory=' . escapeshellarg( $this->work ), 'The file could not be read.' );
		$from = $this->work . '/library';
		if ( is_link( $from ) || '' !== trim( (string) shell_exec( 'find ' . escapeshellarg( $from ) . ' -type l -print -quit 2>/dev/null' ) ) ) {
			$this->stop( 'The file holds links, which a packed library does not have. Nothing was changed.' );
		}
		$about  = $this->about( $from );
		$keys   = $this->keys_in( $from . '/keys.php' );
		$config = $this->config_for( $keys );
		WP_CLI::confirm( sprintf( 'Replace this site (%s) with the library of %s? Its accounts, pages and settings are replaced as well.', home_url(), $about['address'] ), $assoc_args );
		// Somebody may have begun to use it while the question stood there.
		$this->need_empty_site( $private );

		// Everything is made ready beside the site. Until the tables change places, it goes on as it was.
		$tables = $this->load( $from . '/database.sql.gz', $about['prefix'] );
		$this->make_ready( $about['prefix'], $wpdb->prefix );
		$this->note_files( $from . '/uploads', $uploads );
		$this->copy_folder( $from . '/uploads', $uploads );
		$this->note_files( $from . '/private', $private );
		$this->copy_folder( $from . '/private', $private );
		$copy = dirname( $file ) . '/before-the-library-' . gmdate( 'Ymd\THis\Z' ) . '.sql';
		// If the site stays as it is, nobody needs the copy.
		$this->brought[ $copy ] = '';
		$this->dump( $this->tables( $wpdb->prefix ), $copy );
		// Large files take a while, and the site was open.
		$this->need_empty_site( '' );
		// Keys, tables and files belong together, so from here on nobody can interrupt it halfway.
		if ( function_exists( 'pcntl_async_signals' ) ) {
			pcntl_async_signals( false );
		}
		$this->write_keys( $config, $keys );
		if ( ! $this->change_places( $tables, $wpdb->prefix ) ) {
			$this->stop( 'The tables could not be put in place. The site is as it was.' );
		}
		$this->brought = array();
		// In processes of their own, which read the new keys and tables.
		foreach ( array( 'core update-db', 'free-library upgrade', 'rewrite flush' ) as $command ) {
			if ( 0 !== $this->command( $command . ' --quiet' )->return_code ) {
				$this->stop( sprintf( 'The library is here, but one step is left: wp %s. The database as it was: %s', $command, $copy ) );
			}
		}
		$this->close_folder();
		WP_CLI::success( 'The library is here. Log in with an account of the library at ' . wp_login_url() . '. The database as it was: ' . $copy );
	}

	/**
	 * Refuse a site whose accounts belong to others too.
	 *
	 * @return void
	 */
	private function need_one_site(): void {
		global $wpdb;
		if ( is_multisite() ) {
			$this->stop( 'This works for a WordPress with one site. A network shares its accounts and keys between sites.' );
		}
		foreach ( array( 'users' => $wpdb->users, 'usermeta' => $wpdb->usermeta ) as $name => $table ) {
			if ( $wpdb->prefix . $name !== $table ) {
				$this->stop( sprintf( 'This WordPress keeps accounts in the table %s, which another one may share. Such a site cannot be moved.', $table ) );
			}
		}
	}

	/**
	 * Refuse a site that somebody uses.
	 *
	 * @param string $folder Folder of the private files.
	 * @return void
	 */
	private function need_empty_site( string $folder ): void {
		global $wpdb;
		$works    = $this->number( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Free_Library_Database::instance()->get_table_name( 'items' ) ) );
		$accounts = $this->number( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->users ) );
		// WordPress makes a post, a page and a draft when it is installed, with the first numbers; the Library may have made its page.
		$texts = $this->number(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE post_status <> 'auto-draft' AND ID <> %d AND NOT (ID <= 3 AND post_modified_gmt = post_date_gmt)
				AND post_type NOT IN ('revision', 'wp_global_styles', 'wp_navigation', 'wp_template', 'wp_template_part', 'customize_changeset', 'oembed_cache')",
				$wpdb->posts,
				(int) get_option( 'free_library_page_id' )
			)
		);
		if ( $works > 0 || $accounts > 1 || $texts > 0 || ( is_dir( $folder ) && ( new FilesystemIterator( $folder ) )->valid() ) ) {
			$this->stop( 'This site is in use. A library can only take the place of a new WordPress with one account, without texts, files and works of its own.' );
		}
	}

	/**
	 * Refuse to pack a library of which a part would be missing.
	 *
	 * @param string $uploads Folder of the uploads.
	 * @param string $private Folder of the private files.
	 * @return void
	 */
	private function need_everything( string $uploads, string $private ): void {
		global $wpdb;
		if ( is_dir( $uploads ) && ! is_readable( $uploads ) ) {
			$this->stop( 'The uploads cannot be read. Run this as the user of the website.' );
		}
		if ( ! is_readable( $private ) ) {
			$database = Free_Library_Database::instance();
			$files    = $this->number( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source_value LIKE %s', $database->get_table_name( 'item_versions' ), 'protected-local://%' ) )
				+ $this->number( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE thumbnail_path LIKE %s', $database->get_table_name( 'items' ), 'protected-local://%' ) );
			if ( $files > 0 ) {
				$this->stop( sprintf( 'This library has private files, but their folder cannot be read here: %s. Run this as the user of the website, with the same settings.', '' === $private ? 'none is set' : $private ) );
			}
		}
	}

	/**
	 * Ask the database for a number, or stop. Nothing may be taken for empty because a question failed.
	 *
	 * @param string $query Prepared query.
	 */
	private function number( string $query ): int {
		global $wpdb;
		$found = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every caller prepares it.
		if ( null === $found || '' !== $wpdb->last_error ) {
			$this->stop( 'The database did not answer. ' . $wpdb->last_error );
		}
		return (int) $found;
	}

	/**
	 * Tables that belong to a library: WordPress's own and the Library's.
	 *
	 * @param string $prefix Prefix of the site.
	 * @return array<int,string>
	 */
	private function tables( string $prefix ): array {
		global $wpdb;
		$ours = array_map( static fn( string $name ): string => $prefix . $name, self::TABLES );
		$more = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'free_library_' ) . '%' ) );
		return array_values( array_intersect( array_merge( $ours, $more ), $wpdb->get_col( 'SHOW TABLES' ) ) );
	}

	/**
	 * Copy tables into a file.
	 *
	 * @param array<int,string> $tables Table names.
	 * @param string            $file   File to write.
	 * @return void
	 */
	private function dump( array $tables, string $file ): void {
		$before = umask( 0077 );
		$result = $this->command( 'db export ' . escapeshellarg( $file ) . ' --single-transaction --quick --default-character-set=utf8mb4 --tables=' . escapeshellarg( implode( ',', $tables ) ) . ' --quiet' );
		umask( $before );
		if ( 0 !== $result->return_code || ! str_contains( (string) shell_exec( 'tail -n 1 ' . escapeshellarg( $file ) ), '-- Dump completed' ) ) {
			$this->stop( 'The database could not be copied. ' . trim( (string) $result->stderr ) );
		}
	}

	/**
	 * Read the packed tables in, beside those of the site and under names of this run.
	 *
	 * @param string $packed File in the archive.
	 * @param string $prefix Prefix of the tables in it.
	 * @return array<int,string> Names of the tables without a prefix.
	 */
	private function load( string $packed, string $prefix ): array {
		global $wpdb;
		$this->aside = bin2hex( random_bytes( 3 ) ) . '_';
		$sql         = $this->work . '/database.sql';
		$tables      = $this->rename_in( $packed, $sql, $prefix, 'm' . $this->aside );
		if ( array() !== array_diff( array( 'options', 'posts', 'users', 'usermeta', 'free_library_items' ), $tables ) ) {
			$this->stop( 'The database in the file is not whole. Nothing was changed.' );
		}
		// From standard input the client ends at the first error, and in this mode it runs nothing but SQL.
		$result = $this->command( 'db import - --binary-mode --default-character-set=utf8mb4 --quiet < ' . escapeshellarg( $sql ) );
		$there  = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( 'm' . $this->aside ) . '%' ) );
		if ( 0 !== $result->return_code || count( $there ) !== count( $tables ) ) {
			$this->stop( 'The database could not be read in. The site is as it was. ' . trim( (string) $result->stderr ) );
		}
		return $tables;
	}

	/**
	 * Unpack a copy of a database and give its tables other names.
	 *
	 * A statement always begins a line, because line breaks inside a value are written as \n.
	 *
	 * @param string $packed Compressed copy.
	 * @param string $sql    File to write.
	 * @param string $from   Prefix in the copy.
	 * @param string $to     Prefix to write.
	 * @return array<int,string> Names of the tables without a prefix.
	 */
	private function rename_in( string $packed, string $sql, string $from, string $to ): array {
		$tables = array();
		$last   = '';
		$in     = gzopen( $packed, 'rb' );
		$out    = fopen( $sql, 'wb' );
		$form   = '~^(CREATE TABLE|DROP TABLE IF EXISTS|INSERT INTO|LOCK TABLES|/\*!40000 ALTER TABLE) `' . preg_quote( $from, '~' ) . '([A-Za-z0-9_]+)`~';
		while ( $in && $out && ! gzeof( $in ) ) {
			$line = (string) gzgets( $in );
			// Older clients do not know the first line that a newer MariaDB writes.
			if ( str_starts_with( $line, '/*M!999999' ) ) {
				continue;
			}
			if ( 1 === preg_match( '~^\s*(?:/\*M?!\d*\s*)?(?:ALTER|CALL|CREATE|DELETE|DROP|GRANT|INSERT|LOAD|LOCK|RENAME|REPLACE|TRUNCATE|UPDATE|USE)\b~i', $line ) ) {
				if ( 1 !== preg_match( $form, $line, $found ) || ( ! in_array( $found[2], self::TABLES, true ) && ! str_starts_with( $found[2], 'free_library_' ) )
					|| ( str_starts_with( $line, 'DROP' ) && $found[0] . ';' !== rtrim( $line ) ) ) {
					$this->stop( 'The database in the file holds more than a library. Nothing was changed.' );
				}
				if ( 'CREATE TABLE' === $found[1] ) {
					$tables[] = $found[2];
				}
				$line = $found[1] . ' `' . $to . $found[2] . '`' . substr( $line, strlen( $found[0] ) );
			}
			if ( strlen( $line ) !== fwrite( $out, $line ) ) {
				$this->stop( 'There is no room for the database in ' . dirname( $sql, 2 ) . '. Nothing was changed.' );
			}
			$last = '' === trim( $line ) ? $last : $line;
		}
		if ( ! str_starts_with( $last, '-- Dump completed' ) ) {
			$this->stop( 'The database in the file has no end. Nothing was changed.' );
		}
		return $tables;
	}

	/**
	 * Make the tables that were read in fit this site, before they are used.
	 *
	 * @param string $from Prefix in the file.
	 * @param string $to   Prefix of this site.
	 * @return void
	 */
	private function make_ready( string $from, string $to ): void {
		global $wpdb;
		$options = 'm' . $this->aside . 'options';
		$people  = 'm' . $this->aside . 'usermeta';
		// Every query forgets the error of the one before it.
		$errors = array();
		if ( $from !== $to ) {
			// Rights under the new name are of another site, or of a time when this one had other names. Nobody may get them here.
			// The database does not tell WP_ from wp_, and then they are its own.
			if ( 0 !== strcasecmp( $from, $to ) ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s', $options, $to . 'user_roles' ) );
				$errors[] = $wpdb->last_error;
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key IN (%s, %s)', $people, $to . 'capabilities', $to . 'user_level' ) );
				$errors[] = $wpdb->last_error;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_name = %s WHERE option_name = %s', $options, $to . 'user_roles', $from . 'user_roles' ) );
			$errors[] = $wpdb->last_error;
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE LEFT(meta_key, %d) = %s', $people, $to, strlen( $from ) + 1, strlen( $from ), $from ) );
			$errors[] = $wpdb->last_error;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $options, $wpdb->esc_like( 'library_site_' ) . '%' ) );
		$errors[] = $wpdb->last_error;
		foreach ( array_merge( self::OF_THE_SERVER, $this->has_theme( $options ) ? array() : array( 'template', 'stylesheet' ) ) as $name ) {
			$value    = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
			$errors[] = $wpdb->last_error;
			$wpdb->delete( $options, array( 'option_name' => $name ) );
			$errors[] = $wpdb->last_error;
			if ( null !== $value ) {
				$wpdb->insert( $options, array( 'option_name' => $name, 'option_value' => $value ) );
				$errors[] = $wpdb->last_error;
			}
		}
		$known = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name IN (%s, %s)', $options, $to . 'user_roles', 'siteurl' ) );
		$errors[] = $wpdb->last_error;
		if ( '' !== implode( '', $errors ) || 2 !== (int) $known ) {
			$this->stop( 'The database in the file does not fit this site. The site is as it was. ' . implode( ' ', array_filter( $errors ) ) );
		}
	}

	/**
	 * Put the tables that were read in where the site looks for its own, all in one step.
	 *
	 * @param array<int,string> $tables Names without a prefix.
	 * @param string            $prefix Prefix of this site.
	 */
	private function change_places( array $tables, string $prefix ): bool {
		global $wpdb;
		$steps = array();
		$names = array();
		foreach ( $this->tables( $prefix ) as $table ) {
			$steps[] = '%i TO %i';
			array_push( $names, $table, 'o' . $this->aside . substr( $table, strlen( $prefix ) ) );
		}
		foreach ( $tables as $table ) {
			$steps[] = '%i TO %i';
			array_push( $names, 'm' . $this->aside . $table, $prefix . $table );
		}
		// Whoever holds one of the tables for longer than this keeps the site as it is. By itself the database would wait for a day.
		$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', 20 ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One pair of placeholders for each pair of names.
		$done = $wpdb->query( $wpdb->prepare( 'RENAME TABLE ' . implode( ', ', $steps ), $names ) );
		wp_cache_flush();
		return false !== $done && '' === $wpdb->last_error;
	}

	/**
	 * The file that holds this site's keys, once it is certain that they can be changed there.
	 *
	 * @param array<string,string> $keys Keys in the packed library.
	 */
	private function config_for( array $keys ): string {
		$config = class_exists( 'WPConfigTransformer' ) ? (string) \WP_CLI\Utils\locate_wp_config() : '';
		if ( '' === $config || ! is_writable( $config ) ) {
			$this->stop( 'The library brings its own keys, but wp-config.php cannot be changed here. Nothing was changed.' );
		}
		$file = new WPConfigTransformer( $config );
		foreach ( array_keys( $keys ) as $name ) {
			if ( defined( $name ) && ! $file->exists( 'constant', $name ) ) {
				$this->stop( sprintf( 'This site gets the key %s from somewhere else than wp-config.php. Move it there first. Nothing was changed.', $name ) );
			}
		}
		return $config;
	}

	/**
	 * Write the library's keys into wp-config.php, and look whether PHP reads them so.
	 *
	 * They are never part of a command, where other accounts of the server could see them.
	 *
	 * @param string               $config The file.
	 * @param array<string,string> $keys   Keys by name.
	 * @return void
	 */
	private function write_keys( string $config, array $keys ): void {
		if ( array() === $keys ) {
			return;
		}
		$before = (string) file_get_contents( $config );
		$kept   = $this->work . '/wp-config.php';
		if ( ! copy( $config, $kept ) ) {
			$this->stop( 'wp-config.php could not be kept as it was. The site is as it was.' );
		}
		$this->brought[ $config ] = $kept;
		try {
			$file  = new WPConfigTransformer( $config );
			$place = str_contains( $before, "/* That's all, stop editing!" ) ? array() : array( 'anchor' => '<?php', 'placement' => 'after' );
			foreach ( $keys as $name => $value ) {
				// Quotes and backslashes do not survive every version of the tool that writes them.
				$raw = 1 === preg_match( '/[\\\\\'"]/', $value );
				$file->update( 'constant', $name, $raw ? "base64_decode( '" . base64_encode( $value ) . "' )" : $value, array( 'raw' => $raw ) + $place );
			}
		} catch ( Exception $error ) {
			$failed = $error->getMessage();
		}
		$names = implode( ',', array_keys( $keys ) );
		$found = isset( $failed ) ? null : $this->command( 'eval ' . escapeshellarg( 'echo hash( "sha256", implode( "\n", array_map( "constant", explode( ",", "' . $names . '" ) ) ) );' ) );
		if ( null === $found || ! str_contains( (string) $found->stdout, hash( 'sha256', implode( "\n", $keys ) ) ) ) {
			$this->stop( 'The keys could not be written to wp-config.php. The site is as it was. ' . ( $failed ?? '' ) );
		}
	}

	/**
	 * Whether the theme that the library used is on this site too.
	 *
	 * @param string $options Name of the table of options.
	 */
	private function has_theme( string $options ): bool {
		global $wpdb;
		return wp_get_theme( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM %i WHERE option_name = 'stylesheet'", $options ) ) )->exists();
	}

	/**
	 * What the file says about itself, after everything in it was compared.
	 *
	 * @param string $from Unpacked folder.
	 * @return array{prefix:string,address:string}
	 */
	private function about( string $from ): array {
		$about = array();
		foreach ( (array) @file( $from . '/about.txt', FILE_IGNORE_NEW_LINES ) as $line ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file without it is refused below.
			$parts              = explode( ' ', (string) $line, 2 );
			$about[ $parts[0] ] = $parts[1] ?? '';
		}
		$prefix  = '1' === ( $about['format'] ?? '' ) ? 'wp_' : (string) ( $about['prefix'] ?? '' );
		$version = strtok( (string) ( $about['program'] ?? '' ), ' ' );
		if ( ! in_array( $about['format'] ?? '', array( '1', '2' ), true ) || 1 !== preg_match( '/^[A-Za-z0-9_]{1,40}$/', $prefix ) ) {
			$this->stop( 'This is not a packed library, or a newer kind than this version knows.' );
		}
		if ( ! file_exists( $from . '/complete' ) ) {
			$this->stop( 'The end of the file is missing. Nothing was changed.' );
		}
		foreach ( array( 'database.sql.gz', 'keys.php' ) as $name ) {
			if ( ! is_file( $from . '/' . $name ) || ! str_contains( (string) @file_get_contents( $from . '/sums.txt' ), hash_file( 'sha256', $from . '/' . $name ) . '  ' . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The message below says it.
				$this->stop( 'The file is damaged. Nothing was changed.' );
			}
		}
		if ( ! is_string( $version ) || version_compare( $version, FREE_LIBRARY_VERSION, '>' ) ) {
			$this->stop( sprintf( 'This is from version %s, newer than the one here (%s). Update the plugin first.', $version, FREE_LIBRARY_VERSION ) );
		}
		$wordpress = (string) strrchr( ' ' . ( $about['program'] ?? '' ), ' ' );
		if ( version_compare( trim( $wordpress ), get_bloginfo( 'version' ), '>' ) ) {
			$this->stop( sprintf( 'That library ran with WordPress%s, newer than the one here (%s). Update WordPress first.', $wordpress, get_bloginfo( 'version' ) ) );
		}
		return array(
			'prefix'  => $prefix,
			'address' => (string) ( $about['address'] ?? '' ),
		);
	}

	/**
	 * The site's keys as a file of PHP, in one plain form that can be read without running it.
	 */
	private function keys(): string {
		$lines = "<?php\n// The keys of the site that this library came from.\n";
		foreach ( self::KEYS as $name ) {
			if ( defined( $name ) && is_string( constant( $name ) ) ) {
				$lines .= sprintf( "define( \"%s\", base64_decode( \"%s\" ) );\n", $name, base64_encode( constant( $name ) ) );
			}
		}
		return $lines;
	}

	/**
	 * Read keys without running the file.
	 *
	 * @param string $file File of keys.
	 * @return array<string,string>
	 */
	private function keys_in( string $file ): array {
		$keys = array();
		preg_match_all( '/^define\( "([A-Z_]+)", (base64_decode\( )?"([A-Za-z0-9+\/=]*)"(?: \))? \);$/m', (string) file_get_contents( $file ), $found, PREG_SET_ORDER );
		foreach ( $found as $line ) {
			if ( in_array( $line[1], self::KEYS, true ) ) {
				$keys[ $line[1] ] = '' === $line[2] ? $line[3] : (string) base64_decode( $line[3], true );
			}
		}
		return $keys;
	}

	/**
	 * The folders of the uploads and of the private files.
	 *
	 * @return array{0:string,1:string}
	 */
	private function folders(): array {
		$uploads = wp_upload_dir( null, false );
		$private = ( new Free_Library_Local_Storage() )->protected_root_status();
		$folder  = realpath( (string) $uploads['basedir'] );
		// WordPress makes the folder with the first upload.
		return array( false === $folder ? (string) $uploads['basedir'] : $folder, $private['path'] );
	}

	/**
	 * Arguments of tar that put a folder of the site into the library.
	 *
	 * @param string $folder  Folder of the site; an empty one stands for a folder that is not there.
	 * @param string $name    Its name in the library.
	 * @param string $without Folder inside it to leave out.
	 */
	private function folder_for_tar( string $folder, string $name, string $without = '' ): string {
		// A link gives the folder a name that nothing else in the archive has, so tar can tell what to rename.
		symlink( is_dir( $folder ) ? $folder : $this->work . '/none', $this->work . '/site-' . $name );
		$inside = trailingslashit( $folder );
		return ( '' !== $without && str_starts_with( $without, $inside ) ? ' --exclude=' . escapeshellarg( 'site-' . $name . '/./' . substr( $without, strlen( $inside ) ) ) : '' )
			. ' --transform=' . escapeshellarg( 's,^site-' . $name . '/\\.,library/' . $name . ',' )
			. ' ' . escapeshellarg( 'site-' . $name . '/.' );
	}

	/**
	 * Remember what a copy will bring, and keep the files that it replaces.
	 *
	 * @param string $from Folder in the file.
	 * @param string $to   Folder of the site.
	 * @return void
	 */
	private function note_files( string $from, string $to ): void {
		if ( ! is_dir( $from ) ) {
			return;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $from, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $file ) {
			$name = substr( $file->getPathname(), strlen( $from ) );
			if ( $file->isDir() && is_dir( $to . $name ) ) {
				continue;
			}
			$kept = file_exists( $to . $name ) ? $this->work . '/replaced' . $to . $name : '';
			if ( '' !== $kept && ( ! wp_mkdir_p( dirname( $kept ) ) || ! copy( $to . $name, $kept ) ) ) {
				$this->stop( 'A file of this site could not be kept: ' . $to . $name . '. The site is as it was.' );
			}
			$this->brought[ $to . $name ] = $kept;
		}
	}

	/**
	 * Copy what the file brought into a folder of the site.
	 *
	 * @param string $from Folder in the file.
	 * @param string $to   Folder of the site.
	 * @return void
	 */
	private function copy_folder( string $from, string $to ): void {
		if ( ! is_dir( $from ) ) {
			return;
		}
		if ( '' === $to || ! wp_mkdir_p( $to ) ) {
			$this->stop( 'There is no folder for the files: ' . $to );
		}
		$this->must( 'cp -R ' . escapeshellarg( $from . '/.' ) . ' ' . escapeshellarg( $to . '/' ), 'The files could not be copied to ' . $to . '. Nothing else was changed.' );
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			// What root copies, the website could not read.
			$this->must( 'chown -R ' . escapeshellarg( fileowner( WP_CONTENT_DIR ) . ':' . filegroup( WP_CONTENT_DIR ) ) . ' ' . escapeshellarg( $to ), 'The files could not be given to the user of the website.' );
		}
	}

	/**
	 * Where the packed library goes: a new file that the website does not hand out.
	 *
	 * @param string $file Name as it was given.
	 */
	private function place_for( string $file ): string {
		$folder = realpath( dirname( $file ) );
		if ( '' === $file || false === $folder || ! wp_is_writable( $folder ) ) {
			$this->stop( 'Say where to write the file: wp free-library move pack ~/library.tar' );
		}
		$this->need_place_outside( $folder );
		$file = $folder . '/' . basename( $file );
		if ( file_exists( $file ) ) {
			$this->stop( $file . ' is there already.' );
		}
		return $file;
	}

	/**
	 * Refuse a folder whose files the website may hand out.
	 *
	 * @param string $folder Folder without links in its name.
	 * @return void
	 */
	private function need_place_outside( string $folder ): void {
		$roots = array( ABSPATH, WP_CONTENT_DIR, (string) wp_upload_dir( null, false )['basedir'] );
		// WordPress in a folder of its own inside the website: /srv/www/wp for https://example.org/wp.
		$inside = '/' . trim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		$here   = rtrim( ABSPATH, '/' );
		if ( '/' !== $inside && str_ends_with( $here, $inside ) ) {
			$roots[] = substr( $here, 0, -strlen( $inside ) );
		}
		foreach ( $roots as $root ) {
			$root = realpath( $root );
			if ( false !== $root && '/' !== $root && str_starts_with( trailingslashit( $folder ), trailingslashit( $root ) ) ) {
				$this->stop( 'That folder belongs to the website, where others could fetch the file. Choose one outside it.' );
			}
		}
	}

	/**
	 * Make the folder of this run.
	 *
	 * @param string $beside Folder to make it in.
	 * @return void
	 */
	private function open_folder( string $beside ): void {
		$this->work = $beside . '/.library-' . bin2hex( random_bytes( 6 ) );
		if ( ! mkdir( $this->work, 0700 ) ) {
			$this->work = '';
			$this->stop( 'Nothing can be written in ' . $beside . '.' );
		}
		// However the command ends, also with a No to the question: the folder holds the whole library.
		register_shutdown_function(
			function (): void {
				$this->close_folder();
			}
		);
		if ( function_exists( 'pcntl_async_signals' ) ) {
			pcntl_async_signals( true );
			foreach ( array( SIGINT, SIGTERM, SIGHUP ) as $signal ) {
				pcntl_signal( $signal, static function (): void { exit( 130 ); } );
			}
		} else {
			WP_CLI::log( 'If this is interrupted, delete ' . $this->work . ' by hand: it holds the library. If a wp-config.php lies in it, that is the one of this site as it was: put it back first.' );
		}
	}

	/**
	 * Remove what this run made and nobody needs. Its links are removed, not what they lead to.
	 *
	 * @return bool Whether everything that was replaced is back.
	 */
	private function close_folder(): bool {
		global $wpdb;
		if ( '' !== $this->aside ) {
			foreach ( array( 'm', 'o' ) as $first ) {
				foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $first . $this->aside ) . '%' ) ) as $table ) {
					$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) );
				}
			}
			$this->aside = '';
		}
		$left = array();
		foreach ( array_reverse( $this->brought, true ) as $file => $kept ) {
			if ( '' !== $kept ) {
				if ( ! copy( $kept, $file ) ) {
					$left[] = $file;
				}
			} elseif ( is_dir( $file ) ) {
				// What somebody else has put into it meanwhile stays.
				if ( ! ( new FilesystemIterator( $file ) )->valid() ) {
					rmdir( $file );
				}
			} elseif ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( array() !== $left ) {
			WP_CLI::warning( sprintf( 'These files of the site could not be put back: %s. As they were, they lie in %s. Put them back by hand, then delete that folder: it also holds the library.', implode( ', ', $left ), $this->work ) );
			$this->work = '';
		}
		$this->brought = array();
		if ( '' !== $this->work ) {
			WP_CLI::launch( 'rm -rf -- ' . escapeshellarg( $this->work ), false );
			$this->work = '';
		}
		return array() === $left;
	}

	/**
	 * Run a command of WordPress's command line in a process of its own.
	 *
	 * @param string $command Command without `wp`.
	 * @return object{return_code:int,stdout:string,stderr:string}
	 */
	private function command( string $command ): object {
		return WP_CLI::runcommand(
			$command,
			array(
				'launch'     => true,
				'exit_error' => false,
				'return'     => 'all',
			)
		);
	}

	/**
	 * Run a program. What it complains about goes into a file, because WP-CLI waits for ever when that is long.
	 *
	 * @param string $command Command line, its arguments already quoted.
	 */
	private function run( string $command ): int {
		return (int) WP_CLI::launch( '( ' . $command . ' ) 2> ' . escapeshellarg( $this->work . '/said' ), false );
	}

	/**
	 * Run a program, or stop.
	 *
	 * @param string $command Command line, its arguments already quoted.
	 * @param string $failure What to say when it fails.
	 * @return void
	 */
	private function must( string $command, string $failure ): void {
		if ( 0 !== $this->run( $command ) ) {
			$this->stop( $failure, true );
		}
	}

	/**
	 * Clean up and end with a message.
	 *
	 * @param string $message What went wrong.
	 * @param bool   $said    Whether to add the last words of the program that failed.
	 * @return never
	 */
	private function stop( string $message, bool $said = false ): void {
		if ( $said ) {
			$message .= ' ' . shell_exec( 'tail -n 3 ' . escapeshellarg( $this->work . '/said' ) );
		}
		if ( ! $this->close_folder() ) {
			$message .= ' Except for the files named above.';
		}
		WP_CLI::error( trim( $message ) );
		exit( 1 );
	}
}
