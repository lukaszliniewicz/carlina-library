<?php
/**
 * A small Google Drive for tests. Needs connector_same() and connector_assert().
 */

/** Answers as Google does, from the files it was given. */
final class Drive_In_Memory implements Free_Library_Source_HTTP_Port {
	/** @var array<string,array<string,mixed>> */
	public $files = array();
	/** @var list<string> */
	public $asked = array();
	/** @var array<string,array<string,mixed>> Answers to give instead, by what is asked for. */
	public $faults = array();
	/** @var callable|null Called once after bytes were sent. */
	public $after_bytes;
	/** @var int Most files in one answer. */
	public $page = 1000;

	public function add( string $id, string $name, string $parent, ?string $bytes, array $more = array() ): void {
		$this->files[ $id ] = $more + array(
			'id'           => $id,
			'name'         => $name,
			'mimeType'     => null === $bytes ? 'application/vnd.google-apps.folder' : 'application/pdf',
			'modifiedTime' => '2026-03-04T05:06:07.089Z',
			'createdTime'  => '2026-01-01T00:00:00.000Z',
			'parents'      => array( $parent ),
			'trashed'      => false,
			'bytes'        => $bytes,
		) + ( null === $bytes ? array() : array( 'size' => (string) strlen( $bytes ), 'md5Checksum' => md5( $bytes ) ) );
	}

	public function request( string $method, string $url, array $options = array() ): array {
		connector_same( 'GET', $method, 'Drive is only read.' );
		connector_same( 'Bearer a-token', $options['headers']['Authorization'] ?? null, 'With the token of the connection.' );
		$parts = parse_url( $url );
		connector_same( 'www.googleapis.com', $parts['host'], 'Only Google is asked.' );
		parse_str( $parts['query'] ?? '', $query );
		$path = substr( $parts['path'], strlen( '/drive/v3/' ) );
		$what = isset( $query['alt'] ) ? 'bytes ' . substr( $path, 6 ) : ( 'files' === $path ? 'list ' . $query['q'] : $path );
		$this->asked[] = $what;
		foreach ( $this->faults as $pattern => $fault ) {
			if ( str_starts_with( $what, $pattern ) ) {
				$fault += array( 'state' => 'answered', 'status' => 200, 'headers' => array(), 'body' => '' );
				if ( isset( $options['to_file'] ) ) {
					file_put_contents( $options['to_file'], $fault['body'] );
					$fault['body'] = '';
				}
				return $fault;
			}
		}
		if ( 'about' === $path ) {
			return $this->json( array( 'user' => array( 'emailAddress' => 'reader@example.org' ) ) );
		}
		if ( 'files' === $path ) {
			connector_assert( 1 === preg_match( "/\A'([^']+)' in parents and trashed = false(?: and name = '((?:[^'\\\\]|\\\\.)*)')?\z/", $query['q'], $asked ), 'A question that Google understands: ' . $query['q'] );
			if ( ! isset( $this->files[ $asked[1] ] ) ) {
				return $this->error( 404, 'notFound' );
			}
			$found = array_values( array_filter( $this->files, static fn( array $file ): bool => in_array( $asked[1], $file['parents'], true ) && ! $file['trashed'] && ( ! isset( $asked[2] ) || 0 === strcasecmp( $file['name'], stripslashes( $asked[2] ) ) ) ) );
			$start = (int) ( $query['pageToken'] ?? 0 );
			$next  = $start + $this->page < count( $found ) ? array( 'nextPageToken' => (string) ( $start + $this->page ) ) : array();
			return $this->json( array( 'files' => array_map( array( $this, 'shown' ), array_slice( $found, $start, $this->page ) ) ) + $next );
		}
		$id   = 'files/root' === $path ? 'root-of-the-drive' : substr( $path, 6 );
		$file = $this->files[ $id ] ?? null;
		if ( null === $file ) {
			return $this->error( 404, 'notFound' );
		}
		if ( ! isset( $query['alt'] ) ) {
			return $this->json( $this->shown( $file ) );
		}
		connector_assert( 1 === preg_match( '/\Abytes=(\d+)-(\d+)\z/', $options['headers']['Range'], $range ), 'Bytes are asked for by their place.' );
		$bytes = substr( $file['bytes'], (int) $range[1], $range[2] - $range[1] + 1 );
		file_put_contents( $options['to_file'], $bytes );
		if ( $this->after_bytes ) {
			$then              = $this->after_bytes;
			$this->after_bytes = null;
			$then();
		}
		return array(
			'state'   => 'answered',
			'status'  => 206,
			'headers' => array( 'content-range' => sprintf( 'bytes %d-%d/%d', $range[1], $range[1] + strlen( $bytes ) - 1, strlen( $file['bytes'] ) ) ),
			'body'    => '',
		);
	}

	public function shown( array $file ): array {
		unset( $file['bytes'] );
		return $file;
	}

	public function json( array $body, int $status = 200 ): array {
		return array( 'state' => 'answered', 'status' => $status, 'headers' => array(), 'body' => json_encode( $body ) );
	}

	public function error( int $status, string $reason ): array {
		return $this->json( array( 'error' => array( 'code' => $status, 'errors' => array( array( 'reason' => $reason ) ) ) ), $status );
	}
}
