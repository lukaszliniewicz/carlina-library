<?php
/**
 * Model-based test of reconciliation (ADR-0183, asked for by ADR-0175).
 *
 * The scan, analysis, link and reconciliation stores, the presence check and
 * the job are the real ones, over SQLite in memory and a folder in the
 * temporary directory. Only discovery's walk and the reading of metadata are
 * stood in for. Seeded random histories of a folder are replayed, and after
 * every step the properties of the decision are checked.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once __DIR__ . '/fixtures/source-reconciliation-world.php';

const MODEL_SEEDS  = 300;
const MODEL_STEPS  = 24;

/**
 * Stop with the seed and what led here.
 *
 * @param bool   $condition Whether the property holds.
 * @param string $message   The property.
 */
function model_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: seed {$GLOBALS['model_seed']}: {$message}\n" . implode( "\n", $GLOBALS['model_log'] ) . "\n" );
		model_clean( $GLOBALS['model_temp'] );
		exit( 1 );
	}
}

/** Change the folder in one random way. */
function model_change( Model_World $world, string $away ): string {
	static $counter = 0;
	clearstatcache();
	$root = $world->root;
	if ( ! is_dir( $root ) ) {
		rename( $away, $root );
		return 'root back';
	}
	$files   = array_keys( $world->files() );
	$file    = $files ? (string) $files[ mt_rand( 0, count( $files ) - 1 ) ] : null;
	$folders = array_values( array_filter( array( 'a', 'b', 'c' ), static fn( string $name ): bool => is_dir( "{$root}/{$name}" ) && ! isset( $world->closed[ "{$root}/{$name}" ] ) ) );
	$folder  = $folders ? $folders[ mt_rand( 0, count( $folders ) - 1 ) ] : null;
	$inside  = null !== $file ? explode( '/', $file )[0] : null;
	$usable  = null !== $file && ! isset( $world->closed[ "{$root}/{$inside}" ] );
	$new     = static function () use ( &$counter ): string {
		return 'f' . ( ++$counter ) . '.pdf';
	};
	// Few contents, so that the same bytes turn up in several places.
	$content = static fn(): string => mt_rand( 0, 2 ) ? 'content ' . mt_rand( 0, 100000 ) : 'same ' . mt_rand( 0, 3 );
	switch ( mt_rand( 0, 11 ) ) {
		case 0:
			if ( null !== $folder ) {
				for ( $count = mt_rand( 1, 4 ); $count; --$count ) {
					file_put_contents( "{$root}/{$folder}/" . $new(), $content() );
				}
				return "add to {$folder}";
			}
			break;
		case 1:
		case 11:
			if ( $usable ) {
				$world->edited[ $file ] ??= file_get_contents( "{$root}/{$file}" );
				file_put_contents( "{$root}/{$file}", ( mt_rand( 0, 2 ) ? '' : 'broken ' ) . $content() . ' edited' );
				return "edit {$file}";
			}
			break;
		case 2:
			if ( $usable ) {
				touch( "{$root}/{$file}", time() + mt_rand( 1, 1000 ) );
				return "touch {$file}";
			}
			break;
		case 3:
			if ( $usable ) {
				rename( "{$root}/{$file}", "{$root}/{$inside}/" . $new() );
				return "rename {$file}";
			}
			break;
		case 4:
			if ( $usable && null !== $folder ) {
				// Sometimes under the same name, which is preferred.
				rename( "{$root}/{$file}", "{$root}/{$folder}/" . ( mt_rand( 0, 1 ) ? basename( $file ) : $new() ) );
				return "move {$file} to {$folder}";
			}
			break;
		case 5:
			if ( $usable && null !== $folder ) {
				copy( "{$root}/{$file}", "{$root}/{$folder}/" . $new() );
				return "copy {$file} to {$folder}";
			}
			break;
		case 6:
			if ( $usable ) {
				unlink( "{$root}/{$file}" );
				file_put_contents( "{$root}/{$file}", $content() . ' replaced' );
				return "replace {$file}";
			}
			break;
		case 7:
			if ( $usable ) {
				unlink( "{$root}/{$file}" );
				return "delete {$file}";
			}
			break;
		case 8:
			if ( null !== $folder && 0 !== posix_geteuid() ) {
				$mode = array( 0000, 0400, 0100 )[ mt_rand( 0, 2 ) ];
				chmod( "{$root}/{$folder}", $mode );
				$world->closed[ "{$root}/{$folder}" ] = true;
				return "close {$folder} " . decoct( $mode );
			}
			$world->open_folders();
			return 'open folders';
		case 9:
			if ( null !== $folder ) {
				$name = 'd' . ( ++$counter );
				rename( "{$root}/{$folder}", "{$root}/{$name}" );
				mkdir( "{$root}/{$folder}" );
				return "folder {$folder} renamed to {$name}";
			}
			break;
		default:
			rename( $root, $away );
			return 'root away';
	}
	$world->open_folders();
	return 'open folders';
}

/** Give the edited files that are in reach the content they had before. */
function model_put_back( Model_World $world ): string {
	foreach ( $world->edited as $file => $content ) {
		if ( is_file( "{$world->root}/{$file}" ) && is_writable( "{$world->root}/{$file}" ) ) {
			file_put_contents( "{$world->root}/{$file}", $content );
			unset( $world->edited[ $file ] );
		}
	}
	return 'put edited files back';
}

/** The properties that hold after one reconciliation. */
function model_reconcile( Model_World $world, ?int $confirmed, bool $stopping ): void {
	$states    = 'SELECT id, locator_ref, observation_state FROM wp_free_library_source_objects ORDER BY id';
	$before    = array_column( $world->all( $states ), 'observation_state', 'id' );
	$size      = count( array_keys( $before, 'available', true ) );
	$reachable = is_dir( $world->root );
	$claimed   = implode( ', ', array_merge( array( 0 ), array_column( $world->all( 'SELECT source_object_id FROM wp_free_library_source_links' ), 'source_object_id' ) ) );
	$world->reconcile( $confirmed, $stopping );
	$marked = array();
	foreach ( $world->all( $states ) as $object ) {
		if ( 'missing' === $object['observation_state'] && 'available' === $before[ $object['id'] ] ) {
			$marked[ $object['id'] ] = $object['locator_ref'];
		}
	}
	model_assert( $reachable || ! $marked, 'no mark after an unreachable root' );
	if ( ! $marked ) {
		return;
	}
	foreach ( $marked as $locator ) {
		model_assert( $world->truly_absent( $locator ), "only an absent file is marked: {$locator}" );
	}
	if ( null !== $confirmed ) {
		return;
	}
	// A mark is free only when the content is in another file, still available, that belonged to no item.
	$ids   = implode( ', ', array_keys( $marked ) );
	$moved = $world->all( "SELECT o.id FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id WHERE o.id IN ({$ids}) AND EXISTS (SELECT 1 FROM wp_free_library_source_object_analyses b INNER JOIN wp_free_library_source_objects t ON t.id = b.source_object_id WHERE t.id <> o.id AND b.full_hash = a.full_hash AND t.observation_state = 'available' AND t.id NOT IN ({$claimed}))" );
	$lost  = count( $marked ) - count( $moved );
	model_assert( $lost <= min( 50, max( 5, intdiv( $size, 5 ) ) ), "the brake: {$lost} of {$size} marked without a confirmation" );
	model_assert( 0 === $lost || $lost < $size, "not everything a source holds is marked without a confirmation: {$lost} of {$size}" );
}

$temp                  = sys_get_temp_dir() . '/free-library-model-' . bin2hex( random_bytes( 6 ) );
$GLOBALS['model_temp'] = $temp;
mkdir( $temp );
$totals = array(
	'marked'    => 0,
	'repointed' => 0,
	'held'      => 0,
	'braked'    => 0,
);
for ( $seed = 1; $seed <= MODEL_SEEDS; ++$seed ) {
	mt_srand( $seed );
	$GLOBALS['model_seed'] = $seed;
	$GLOBALS['model_log']  = array();
	$root                  = "{$temp}/{$seed}";
	$away                  = "{$temp}/{$seed}-away";
	mkdir( $root );
	foreach ( array( 'a', 'b', 'c' ) as $folder ) {
		mkdir( "{$root}/{$folder}" );
		for ( $count = mt_rand( 0, 5 ); $count; --$count ) {
			file_put_contents( "{$root}/{$folder}/{$count}{$folder}.pdf", mt_rand( 0, 3 ) ? 'first ' . mt_rand( 0, 100000 ) : 'same ' . mt_rand( 0, 3 ) );
		}
	}
	$world = new Model_World( $root );
	$world->scan();
	for ( $count = mt_rand( 1, 8 ); $count; --$count ) {
		$world->add_item();
	}
	for ( $step = 0; $step < MODEL_STEPS; ++$step ) {
		$kind = mt_rand( 0, 11 );
		if ( $kind < 6 ) {
			$GLOBALS['model_log'][] = model_change( $world, $away );
		} elseif ( $kind < 8 ) {
			$GLOBALS['model_log'][] = 'scan';
			$world->scan();
			// Sometimes the folder changes before reconciliation gets to run.
			if ( ! mt_rand( 0, 2 ) ) {
				$GLOBALS['model_log'][] = model_change( $world, $away );
			}
			$stopping               = ! mt_rand( 0, 2 );
			$GLOBALS['model_log'][] = 'reconcile' . ( $stopping ? ' with stops' : '' );
			model_reconcile( $world, null, $stopping );
			if ( ! mt_rand( 0, 3 ) ) {
				$GLOBALS['model_log'][] = model_put_back( $world );
			}
		} elseif ( 8 === $kind ) {
			$GLOBALS['model_log'][] = 'cancelled scan, then reconcile';
			$world->scan( true );
			model_reconcile( $world, null, false );
		} elseif ( 9 === $kind ) {
			$GLOBALS['model_log'][] = 'confirm';
			model_reconcile( $world, 8, (bool) mt_rand( 0, 1 ) );
		} elseif ( 10 === $kind ) {
			$GLOBALS['model_log'][] = 'add item';
			$world->add_item();
		} else {
			// A large loss: a folder's files all at once.
			$GLOBALS['model_log'][] = 'empty a folder';
			foreach ( array_keys( $world->files() ) as $file ) {
				if ( 0 === strpos( (string) $file, 'a/' ) && ! isset( $world->closed[ "{$root}/a" ] ) ) {
					unlink( "{$root}/{$file}" );
				}
			}
		}
	}

	// Everything back in reach, one more scan, and the chain to its end.
	$world->open_folders();
	if ( ! is_dir( $root ) ) {
		rename( $away, $root );
	}
	$GLOBALS['model_log'][] = 'final scan and reconcile';
	$world->scan();
	model_reconcile( $world, null, false );
	// What moved after a brake, or was held back by it, is settled by the next run.
	$world->reconcile( null );
	$writes = $world->db->write_count;
	$world->reconcile( null );
	model_assert( $writes === $world->db->write_count, 'a second run without changes writes nothing (' . ( $world->db->write_count - $writes ) . ')' );

	$links = $world->all( 'SELECT l.*, o.observation_state, o.locator_ref FROM wp_free_library_source_links l INNER JOIN wp_free_library_source_objects o ON o.id = l.source_object_id' );
	model_assert( count( $links ) === $world->link_count(), 'no link is lost' );
	$unclaimed = $world->all( "SELECT a.full_hash, a.size_bytes, o.locator_ref FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision WHERE o.observation_state = 'available' AND o.last_observed_at >= (SELECT created_at FROM wp_free_library_source_scan_sessions WHERE lifecycle_state = 'completed' ORDER BY id DESC LIMIT 1) AND NOT EXISTS (SELECT 1 FROM wp_free_library_source_links l WHERE l.source_object_id = o.id)" );
	foreach ( $links as $link ) {
		if ( 'held' === $link['link_state'] ) {
			$there = $world->files()[ $link['locator_ref'] ] ?? null;
			model_assert( null === $there || md5_file( "{$root}/{$link['locator_ref']}" ) !== $link['accepted_full_hash'], "no link is held whose file has its accepted content: {$link['id']}" );
		}
		if ( 'missing' !== $link['link_state'] ) {
			continue;
		}
		foreach ( $unclaimed as $file ) {
			model_assert( $file['full_hash'] !== $link['accepted_full_hash'] || $file['size_bytes'] !== $link['accepted_size_bytes'], "no link is gone while its content is in the source and unclaimed: {$link['id']}, {$file['locator_ref']}" );
		}
	}
	foreach ( $world->all( 'SELECT event_kind, COUNT(*) AS events FROM wp_free_library_source_link_events GROUP BY event_kind' ) as $row ) {
		$key = array(
			'marked_missing' => 'marked',
			'repointed'      => 'repointed',
			'held'           => 'held',
		)[ $row['event_kind'] ] ?? null;
		if ( null !== $key ) {
			$totals[ $key ] += $row['events'];
		}
	}
	$totals['braked'] += $world->store->summary( MODEL_SOURCE )['links']['unseen'] > 0 ? 1 : 0;
	model_clean( $root );
	unset( $world );
	gc_collect_cycles();
}
model_clean( $temp );
// The histories must have reached what they are meant to test.
foreach ( $totals as $name => $total ) {
	if ( $total < 20 ) {
		fwrite( STDERR, "FAIL: the histories reached too few cases of {$name}: {$total}\n" );
		exit( 1 );
	}
}
fwrite( STDOUT, 'PASS: source reconciliation model (' . MODEL_SEEDS . ' histories; ' . json_encode( $totals ) . ")\n" );
