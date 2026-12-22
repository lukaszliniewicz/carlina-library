<?php
/**
 * Read-only WebDAV client for Nextcloud and other servers.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader and DOM expose these names.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once __DIR__ . '/interface-free-library-source-http-port.php';
}

/**
 * Lists folders and reads byte ranges below one root.
 *
 * Paths are relative to the root, UTF-8, with `/` between segments and none at
 * either end; the empty path is the root. Every answer has a `state`: ok,
 * not_found, refused, busy (with `retry_after`), unreadable (this file and not
 * the server), changed, unreachable or malformed, some with a finite `reason`.
 */
final class Free_Library_WebDAV_Client {
	/** Largest listing accepted: some hundreds of thousands of entries. */
	const MAXIMUM_LISTING_BYTES = 268435456;
	/** Largest listing of a folder with everything below it, about 10,000 entries, and the seconds it may take. */
	const MAXIMUM_TREE_BYTES   = 8388608;
	const MAXIMUM_TREE_SECONDS = 20;
	/** Longest wait a server can ask for, in seconds. */
	const MAXIMUM_RETRY_AFTER = 3600;
	/** Wait when a busy server names none, in seconds. */
	const DEFAULT_RETRY_AFTER = 60;
	/** Folders of the root in which the probe looks for a file. */
	const PROBE_FOLDERS = 5;
	/** Files on which the probe tries a range before it gives up. */
	const PROBE_FILES = 5;
	/** Properties asked for. */
	const PROPERTIES = '<?xml version="1.0" encoding="UTF-8"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns" xmlns:nc="http://nextcloud.org/ns"><d:prop><d:getetag/><d:getlastmodified/><d:getcontentlength/><d:resourcetype/><oc:fileid/><oc:size/><nc:mount-type/></d:prop></d:propfind>';

	/**
	 * Canonical root URL, ending in `/`.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * Basic credentials header value.
	 *
	 * @var string
	 */
	private $authorization;

	/**
	 * Sends the requests.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Store the root and credentials without contacting the server.
	 *
	 * @param string                        $root Origin and encoded path, ending in `/`.
	 * @param string                        $login Login name.
	 * @param string                        $password App password.
	 * @param Free_Library_Source_HTTP_Port $http Transport.
	 */
	public function __construct( string $root, string $login, #[\SensitiveParameter] string $password, Free_Library_Source_HTTP_Port $http ) {
		$this->root = $root;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
		$this->authorization = 'Basic ' . base64_encode( $login . ':' . $password );
		$this->http          = $http;
	}

	/**
	 * Read the properties of one file or folder.
	 *
	 * @param string $path Relative path.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat( string $path ): array {
		$entry  = null;
		$result = $this->propfind(
			$path,
			'0',
			static function ( array $found, bool $is_self ) use ( &$entry ): void {
				if ( $is_self ) {
					$entry = $found;
				}
			}
		);
		if ( 'ok' !== $result['state'] ) {
			return $result;
		}
		return null === $entry ? $this->result( 'malformed' ) : array(
			'state' => 'ok',
			'entry' => $entry,
		);
	}

	/**
	 * Pass every entry of a folder, one at a time, to a callback.
	 *
	 * An answer other than ok can follow entries already passed: they are true
	 * but the listing is incomplete.
	 *
	 * @param string   $path Folder.
	 * @param callable $each Receives `{path, name, is_folder, size, modified_at, etag, file_id, mount_type}`.
	 * @return array<string,mixed> `{state: ok, entries, odd}`.
	 */
	public function list_folder( string $path, callable $each ): array {
		return $this->list_to( $path, '1', $each );
	}

	/**
	 * Pass every entry below a folder, at any depth, to a callback.
	 *
	 * One request in place of one per folder. A server may refuse it, or answer
	 * for one level only and not say so, and a storage that is away can look like
	 * an empty folder: only a folder that came with entries has been listed.
	 *
	 * @param string   $path Folder.
	 * @param callable $each As for list_folder().
	 * @return array<string,mixed> As list_folder(); `malformed` with `too_large` beyond the limit.
	 */
	public function list_tree( string $path, callable $each ): array {
		return $this->list_to( $path, 'infinity', $each );
	}

	/**
	 * List a folder to a depth.
	 *
	 * @param string         $path Folder.
	 * @param '1'|'infinity' $depth Depth header.
	 * @param callable       $each Receiver.
	 * @return array<string,mixed>
	 */
	private function list_to( string $path, string $depth, callable $each ): array {
		$entries = 0;
		$folder  = null;
		$result  = $this->propfind(
			$path,
			$depth,
			static function ( array $found, bool $is_self ) use ( $each, &$entries, &$folder ): void {
				if ( $is_self ) {
					$folder = $found['is_folder'];
					return;
				}
				++$entries;
				$each( $found );
			}
		);
		if ( 'ok' !== $result['state'] ) {
			return $result;
		}
		// What was a folder is a file now, or the answer is of something else.
		if ( true !== $folder ) {
			return $this->result( false === $folder ? 'not_found' : 'malformed' );
		}
		return array(
			'state'   => 'ok',
			'entries' => $entries,
			'odd'     => $result['odd'],
		);
	}

	/**
	 * Read bytes of the version of a file that has the given ETag, or of any version.
	 *
	 * Nothing is passed to the callback unless the whole range arrived as asked.
	 *
	 * @param string      $path File.
	 * @param int         $offset First byte.
	 * @param int         $length Number of bytes, within the file.
	 * @param string|null $etag Strong ETag as the server sent it, or null to learn it with the bytes.
	 * @param callable    $write Receives the bytes in pieces.
	 * @return array<string,mixed> `{state: ok, bytes, etag}`.
	 */
	public function read_range( string $path, int $offset, int $length, ?string $etag, callable $write ): array {
		if ( ! $this->valid_path( $path ) || '' === $path || $offset < 0 || $length < 1 || $length > PHP_INT_MAX - $offset ) {
			return $this->result( 'malformed', 'invalid_request' );
		}
		// If-Match compares strongly (RFC 9110, 13.1.1), so a weak tag can condition nothing.
		if ( null !== $etag && ! self::strong( $etag ) ) {
			return $this->result( 'malformed', 'weak_etag' );
		}
		// sabre/dav reads a last byte of 0 as "to the end", so the first byte alone is asked for with the second.
		$asked = 0 === $offset && 1 === $length ? 2 : $length;
		$file  = $this->temporary_file();
		if ( null === $file ) {
			return $this->result( 'unreachable', 'temporary_file' );
		}
		try {
			$answer = $this->http->request(
				'GET',
				$this->url( $path ),
				array(
					'headers'   => array(
						'Authorization'   => $this->authorization,
						'Range'           => 'bytes=' . $offset . '-' . ( $offset + $asked - 1 ),
						'Accept-Encoding' => 'identity',
					) + ( null === $etag ? array() : array( 'If-Match' => $etag ) ),
					'timeout'   => 60,
					'max_bytes' => max( $asked, 65536 ),
					'to_file'   => $file,
					'stop_on'   => array( 200 ),
				)
			);
			if ( 'answered' !== $answer['state'] ) {
				return $this->transport_failure( $answer );
			}
			if ( 412 === $answer['status'] || 416 === $answer['status'] ) {
				return $this->result( 'changed', 412 === $answer['status'] ? 'precondition' : 'range' );
			}
			if ( 200 === $answer['status'] ) {
				return $this->result( 'malformed', 'range_ignored' );
			}
			if ( 206 !== $answer['status'] ) {
				return $this->about_the_file( $answer, $file ) ? $this->result( 'unreadable', 'status_' . $answer['status'] ) : $this->status_result( $answer );
			}
			// Compressed all the same, these would be other bytes than the ones asked for.
			if ( ! in_array( strtolower( $answer['headers']['content-encoding'] ?? 'identity' ), array( '', 'identity' ), true ) ) {
				return $this->result( 'malformed', 'encoded' );
			}
			$sent = $answer['headers']['etag'] ?? null;
			if ( null === $sent ) {
				return $this->result( 'malformed', 'no_etag' );
			}
			if ( null !== $etag && $sent !== $etag ) {
				return $this->result( 'changed', 'etag' );
			}
			if ( ! self::strong( $sent ) ) {
				return $this->result( 'malformed', 'weak_etag' );
			}
			$got = $asked;
			if ( 1 !== preg_match( '/\Abytes (\d+)-(\d+)\/(\d+|\*)\z/', $answer['headers']['content-range'] ?? '', $range ) || (string) $offset !== $range[1] ) {
				return $this->result( 'malformed', 'bad_range' );
			}
			// A one-byte file answers the two-byte request with its one byte.
			if ( $asked > $length && '0' === $range[2] && '1' === $range[3] ) {
				$got = 1;
			}
			clearstatcache( true, $file );
			if ( (string) ( $offset + $got - 1 ) !== $range[2] || filesize( $file ) !== $got ) {
				return $this->result( 'malformed', 'bad_range' );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads back our own temporary file.
			$stream = fopen( $file, 'rb' );
			if ( false === $stream ) {
				return $this->result( 'unreachable', 'temporary_file' );
			}
			$left = $length;
			while ( $left > 0 ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads back our own temporary file.
				$piece = fread( $stream, min( $left, 1048576 ) );
				if ( false === $piece || '' === $piece ) {
					break;
				}
				$left -= strlen( $piece );
				$write( $piece );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream opened above.
			fclose( $stream );
			return 0 === $left ? array(
				'state' => 'ok',
				'bytes' => $length,
				'etag'  => $sent,
			) : $this->result( 'unreachable', 'temporary_file' );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $file );
		}
	}

	/**
	 * Find out what a scan of this server can rely on.
	 *
	 * `ranges` and `conditional` are null when no file was found to try them on.
	 *
	 * @return array<string,mixed> `{state: ok, file_ids, folder_etags, mount_types, ranges, conditional}`.
	 */
	public function probe(): array {
		$self    = null;
		$first   = null;
		$files   = array();
		$folders = array();
		$find    = static function ( array $found ) use ( &$files ): void {
			if ( count( $files ) < self::PROBE_FILES && ! $found['is_folder'] && $found['size'] > 0 && null !== $found['etag'] && str_starts_with( $found['etag'], '"' ) ) {
				$files[] = $found;
			}
		};
		$result  = $this->propfind(
			'',
			'1',
			static function ( array $found, bool $is_self ) use ( &$self, &$first, &$folders, $find ): void {
				if ( $is_self ) {
					$self = $found;
					return;
				}
				$first = $first ?? $found;
				if ( $found['is_folder'] && count( $folders ) < self::PROBE_FOLDERS ) {
					$folders[] = $found['path'];
				}
				$find( $found );
			}
		);
		if ( 'ok' !== $result['state'] ) {
			return $result;
		}
		if ( null === $self ) {
			return $this->result( 'malformed' );
		}
		foreach ( $folders as $folder ) {
			if ( count( $files ) >= self::PROBE_FILES ) {
				break;
			}
			// A folder that cannot be listed only means looking in the next.
			$this->list_folder( $folder, $find );
		}

		$ranges      = null;
		$conditional = null;
		$discard     = static function (): void {};
		foreach ( $files as $file ) {
			$length = min( 2, $file['size'] );
			$read   = $this->read_range( $file['path'], 0, $length, $file['etag'], $discard );
			if ( 'unreadable' === $read['state'] ) {
				continue;
			}
			$wrong = in_array( $read['state'], array( 'ok', 'malformed' ), true ) ? $this->read_range( $file['path'], 0, $length, '"carlina-probe"' === $file['etag'] ? '"carlina-probe-2"' : '"carlina-probe"', $discard ) : $read;
			foreach ( array( $read, $wrong ) as $attempt ) {
				if ( ! in_array( $attempt['state'], array( 'ok', 'malformed', 'changed' ), true ) ) {
					return $attempt;
				}
			}
			$ranges = 'ok' === $read['state'];
			// A server that sends the file all the same has not looked at the condition, and one
			// whose GET disagrees with its own PROPFIND tag can condition nothing.
			$conditional = 'changed' !== $read['state'] && 'precondition' === ( $wrong['reason'] ?? null );
			break;
		}

		return array(
			'state'        => 'ok',
			'file_ids'     => null !== ( $first ?? $self )['file_id'],
			'folder_etags' => null !== $self['etag'],
			'mount_types'  => null !== ( $first ?? $self )['mount_type'],
			'ranges'       => $ranges,
			'conditional'  => $conditional,
		);
	}

	/**
	 * Run one PROPFIND and pass each entry to a callback with whether it is the resource asked for.
	 *
	 * @param string   $path Relative path.
	 * @param string   $depth `0`, `1` or `infinity`.
	 * @param callable $each Receiver.
	 * @return array<string,mixed> `{state: ok, odd}`.
	 */
	private function propfind( string $path, string $depth, callable $each ): array {
		if ( ! $this->valid_path( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$deep = 'infinity' === $depth;
		$file = $this->temporary_file();
		if ( null === $file ) {
			return $this->result( 'unreachable', 'temporary_file' );
		}
		try {
			// Apache redirects a folder asked for without the slash at its end. Only a stat may not know that it is one.
			foreach ( '0' === $depth && '' !== $path ? array( '', '/' ) : array( '' === $path ? '' : '/' ) as $slash ) {
				$answer = $this->http->request(
					'PROPFIND',
					$this->url( $path ) . $slash,
					array(
						'headers'   => array(
							'Authorization' => $this->authorization,
							'Depth'         => $depth,
							'Content-Type'  => 'application/xml; charset=utf-8',
						),
						'body'      => self::PROPERTIES,
						'timeout'   => $deep ? self::MAXIMUM_TREE_SECONDS : 120,
						'max_bytes' => $deep ? self::MAXIMUM_TREE_BYTES : self::MAXIMUM_LISTING_BYTES,
						'to_file'   => $file,
					)
				);
				if ( 'answered' !== $answer['state'] || ! in_array( $answer['status'], array( 301, 302, 307, 308 ), true ) ) {
					break;
				}
			}
			if ( 'answered' !== $answer['state'] ) {
				return $this->transport_failure( $answer );
			}
			if ( 207 !== $answer['status'] ) {
				return $this->status_result( $answer );
			}
			return $this->read_multistatus( $file, $path, $deep, $each );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $file );
		}
	}

	/**
	 * Stream a multistatus body, one response element in memory at a time.
	 *
	 * A document type declaration ends the reading: WebDAV needs none, and
	 * without one there are no entities to expand or fetch.
	 *
	 * @param string   $file Body.
	 * @param string   $path Path asked for.
	 * @param bool     $deep Whether everything below it was asked for.
	 * @param callable $each Receiver.
	 * @return array<string,mixed> `{state: ok, odd}`.
	 */
	private function read_multistatus( string $file, string $path, bool $deep, callable $each ): array {
		if ( ! class_exists( 'XMLReader' ) || ! class_exists( 'DOMDocument' ) ) {
			return $this->result( 'malformed', 'no_xml' );
		}
		$folder   = $this->segments( (string) wp_parse_url( $this->root, PHP_URL_PATH ) );
		$folder   = array_merge( array_map( 'rawurldecode', $folder ), '' === $path ? array() : explode( '/', $path ) );
		$odd      = 0;
		$reader   = new XMLReader();
		$previous = libxml_use_internal_errors( true );
		libxml_clear_errors();
		try {
			if ( ! $reader->open( $file, null, LIBXML_NONET | LIBXML_COMPACT ) ) {
				return $this->result( 'malformed' );
			}
			$root_seen = false;
			$more      = $reader->read();
			while ( $more ) {
				if ( XMLReader::DOC_TYPE === $reader->nodeType ) {
					return $this->result( 'malformed', 'doctype' );
				}
				if ( XMLReader::ELEMENT !== $reader->nodeType ) {
					$more = $reader->read();
					continue;
				}
				if ( ! $root_seen ) {
					if ( 'DAV:' !== $reader->namespaceURI || 'multistatus' !== $reader->localName ) {
						return $this->result( 'malformed' );
					}
					$root_seen = true;
					$more      = $reader->read();
					continue;
				}
				if ( 1 !== $reader->depth || 'DAV:' !== $reader->namespaceURI || 'response' !== $reader->localName ) {
					$more = $reader->next();
					continue;
				}
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Truncated XML warns here; the return value says so.
				$node = @$reader->expand( new DOMDocument() );
				if ( ! $node instanceof DOMElement ) {
					return $this->result( 'malformed' );
				}
				$found = $this->entry( $node, $folder, $path, $deep );
				if ( null === $found ) {
					++$odd;
				} else {
					$each( $found[0], $found[1] );
				}
				$more = $reader->next();
			}
			$error = libxml_get_last_error();
			if ( ! $root_seen || ( false !== $error && $error->level >= LIBXML_ERR_ERROR ) ) {
				return $this->result( 'malformed' );
			}
			return array(
				'state' => 'ok',
				'odd'   => $odd,
			);
		} finally {
			$reader->close();
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
	}

	/**
	 * Make an entry of one response element, if its href is the resource or lies in it.
	 *
	 * @param DOMElement        $response Response element.
	 * @param array<int,string> $folder Decoded segments of the path asked for, from the origin.
	 * @param string            $path Relative path asked for.
	 * @param bool              $deep Whether it may lie at any depth, or directly in the resource only.
	 * @return array{0:array<string,mixed>,1:bool}|null Entry and whether it is the resource asked for.
	 */
	private function entry( DOMElement $response, array $folder, string $path, bool $deep ): ?array {
		$href  = null;
		$props = array();
		$found = false;
		foreach ( $this->children( $response ) as $child ) {
			if ( '{DAV:}href' === $this->name_of( $child ) ) {
				$href = $href ?? trim( $child->textContent );
			}
			if ( '{DAV:}propstat' !== $this->name_of( $child ) ) {
				continue;
			}
			$status = '';
			$prop   = array();
			foreach ( $this->children( $child ) as $part ) {
				if ( '{DAV:}status' === $this->name_of( $part ) ) {
					$status = trim( $part->textContent );
				} elseif ( '{DAV:}prop' === $this->name_of( $part ) ) {
					foreach ( $this->children( $part ) as $property ) {
						$prop[ $this->name_of( $property ) ] = $property;
					}
				}
			}
			if ( 1 === preg_match( '/\AHTTP\/\S+ 200(?: |\z)/', $status ) ) {
				$found  = true;
				$props += $prop;
			}
		}
		if ( null === $href || ! $found || '' === $href || str_contains( $href, '?' ) || str_contains( $href, '#' ) ) {
			return null;
		}
		// Absolute URI or absolute path (RFC 4918, 8.3). Behind a proxy a server may give its inner name, so the host is
		// left out: whatever it says, only the server that was connected is ever asked for the path.
		if ( 1 === preg_match( '/\A[a-z][a-z0-9+.-]*:\/\/[^\/]*/i', $href, $authority ) ) {
			$href = substr( $href, strlen( $authority[0] ) );
		}
		if ( ! str_starts_with( $href, '/' ) ) {
			return null;
		}
		$segments = array_map( 'rawurldecode', $this->segments( $href ) );
		$count    = count( $folder );
		if ( array_slice( $segments, 0, $count ) !== $folder || ( ! $deep && count( $segments ) > $count + 1 ) ) {
			return null;
		}
		$is_self = count( $segments ) === $count;
		$below   = array_slice( $segments, $count );
		foreach ( $below as $name ) {
			// A name that is not UTF-8 cannot be part of a path.
			if ( '' === $name || '.' === $name || '..' === $name || str_contains( $name, '/' ) || 1 === preg_match( '/[\x00-\x1f\x7f]/', $name ) || 1 !== preg_match( '//u', $name ) ) {
				return null;
			}
		}
		$name = (string) ( $is_self ? ( '' === $path ? '' : $folder[ $count - 1 ] ) : end( $below ) );

		$type      = $props['{DAV:}resourcetype'] ?? null;
		$is_folder = false;
		foreach ( null === $type ? array() : $this->children( $type ) as $kind ) {
			$is_folder = $is_folder || '{DAV:}collection' === $this->name_of( $kind );
		}
		$text     = static fn( string $key ): ?string => isset( $props[ $key ] ) ? trim( $props[ $key ]->textContent ) : null;
		$size     = $text( $is_folder ? '{http://owncloud.org/ns}size' : '{DAV:}getcontentlength' );
		$modified = $text( '{DAV:}getlastmodified' );
		$time     = null === $modified || '' === $modified ? false : strtotime( $modified );
		$etag     = $text( '{DAV:}getetag' );
		$file_id  = $text( '{http://owncloud.org/ns}fileid' );

		return array(
			array(
				'path'        => trim( $path . '/' . implode( '/', $below ), '/' ),
				'name'        => $name,
				'is_folder'   => $is_folder,
				'size'        => null !== $size && 1 === preg_match( '/\A\d{1,18}\z/', $size ) ? (int) $size : null,
				'modified_at' => false === $time ? null : gmdate( 'Y-m-d H:i:s', $time ),
				'etag'        => '' === $etag ? null : $etag,
				'file_id'     => '' === $file_id ? null : $file_id,
				'mount_type'  => $text( '{http://nextcloud.org/ns}mount-type' ),
			),
			$is_self,
		);
	}

	/**
	 * Element children of a node.
	 *
	 * @param DOMElement $node Parent.
	 * @return list<DOMElement>
	 */
	private function children( DOMElement $node ): array {
		$children = array();
		for ( $child = $node->firstChild; null !== $child; $child = $child->nextSibling ) {
			if ( $child instanceof DOMElement ) {
				$children[] = $child;
			}
		}
		return $children;
	}

	/**
	 * Qualified name in Clark notation.
	 *
	 * @param DOMElement $node Element.
	 * @return string
	 */
	private function name_of( DOMElement $node ): string {
		return '{' . $node->namespaceURI . '}' . $node->localName;
	}

	/**
	 * Segments of an encoded absolute path, without the slash a collection ends in.
	 *
	 * @param string $path Encoded path.
	 * @return list<string>
	 */
	private function segments( string $path ): array {
		$path = substr( $path, 1 );
		$path = str_ends_with( $path, '/' ) ? substr( $path, 0, -1 ) : $path;
		return '' === $path ? array() : explode( '/', $path );
	}

	/**
	 * Whether a relative path can name something below the root.
	 *
	 * @param string $path Candidate.
	 * @return bool
	 */
	private function valid_path( string $path ): bool {
		if ( '' === $path ) {
			return true;
		}
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment || 1 === preg_match( '/[\x00-\x1f\x7f]/', $segment ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Encoded URL of a relative path.
	 *
	 * @param string $path Valid relative path.
	 * @return string
	 */
	private function url( string $path ): string {
		return $this->root . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}

	/**
	 * A new private file for an answer.
	 *
	 * @return string|null
	 */
	private function temporary_file(): ?string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- wp_tempnam() is only loaded in wp-admin.
		$file = tempnam( function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir(), 'cl-dav' );
		return false === $file ? null : $file;
	}

	/**
	 * Whether an ETag stands for exactly these bytes.
	 *
	 * @param string $etag ETag as the server sent it.
	 */
	private static function strong( string $etag ): bool {
		return 1 === preg_match( '/\A"[\x21\x23-\x7e\x80-\xff]*"\z/', $etag );
	}

	/**
	 * State for a request that got no answer.
	 *
	 * @param array<string,mixed> $answer Failed answer of the port.
	 * @return array<string,mixed>
	 */
	private function transport_failure( array $answer ): array {
		return $this->result( 'too_large' === $answer['reason'] ? 'malformed' : 'unreachable', $answer['reason'] );
	}

	/**
	 * Whether a refused download says something of the file only.
	 *
	 * Nextcloud answers 503 both in maintenance and for one file that its storage
	 * will not open, as for lack of permission. Over WebDAV only the exception
	 * named in the body tells them apart.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @param string              $file   Its body.
	 * @return bool
	 */
	private function about_the_file( array $answer, string $file ): bool {
		if ( 423 === $answer['status'] ) {
			return true;
		}
		if ( 503 !== $answer['status'] || isset( $answer['headers']['retry-after'] ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads back our own temporary file, which the request bounded.
		$body = (string) file_get_contents( $file, false, null, 0, 65536 );
		return str_contains( $body, 'http://sabredav.org/ns' ) && ! str_contains( $body, 'Maintenance' );
	}

	/**
	 * State for a status the request cannot use.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @return array<string,mixed>
	 */
	private function status_result( array $answer ): array {
		$status = $answer['status'];
		if ( 401 === $status || 403 === $status ) {
			return $this->result( 'refused' );
		}
		if ( 404 === $status || 410 === $status ) {
			return $this->result( 'not_found' );
		}
		if ( 429 === $status || 503 === $status ) {
			// Seconds or a date (RFC 9110, 10.2.3).
			$after = trim( (string) ( $answer['headers']['retry-after'] ?? '' ) );
			if ( 1 === preg_match( '/\A\d+\z/', $after ) ) {
				$seconds = (int) $after;
			} else {
				$time    = '' === $after ? false : strtotime( $after );
				$seconds = false === $time ? self::DEFAULT_RETRY_AFTER : max( 0, $time - time() );
			}
			return $this->result( 'busy' ) + array( 'retry_after' => min( $seconds, self::MAXIMUM_RETRY_AFTER ) );
		}
		return $this->result( $status >= 500 ? 'unreachable' : 'malformed', 'status_' . $status );
	}

	/**
	 * Build a finite result.
	 *
	 * @param string      $state State.
	 * @param string|null $reason Optional reason.
	 * @return array<string,string>
	 */
	private function result( string $state, ?string $reason = null ): array {
		return array( 'state' => $state ) + ( null === $reason ? array() : array( 'reason' => $reason ) );
	}
}
