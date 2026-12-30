<?php

declare(strict_types=1);

$roots_test_temp = sys_get_temp_dir() . '/free-library-roots-reader-' . bin2hex(random_bytes(8));

/**
 * Assert one roots-reader expectation.
 *
 * @param bool   $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function roots_reader_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

/**
 * Remove one disposable test tree.
 *
 * @param string $root Directory to remove.
 * @return void
 */
function roots_reader_remove_tree(string $root): void
{
    if (!is_dir($root)) {
        return;
    }
    $items = scandir($root);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }
            $path = $root . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                roots_reader_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

roots_reader_assert(mkdir($roots_test_temp, 0700), 'The roots reader fixture root must be created.');
foreach (array(
    '/public',
    '/public/inside',
    '/content',
    '/content/inside',
    '/private',
    '/private/inside',
    '/good',
    '/other',
    '/ancestor',
    '/ancestor/child',
    '/ancestor-sibling',
    '/marker-root',
    '/ocdata-root',
    '/marker-sibling',
) as $directory) {
    roots_reader_assert(mkdir($roots_test_temp . $directory, 0700), 'The roots reader fixture directory must be created.');
}
roots_reader_assert(false !== file_put_contents($roots_test_temp . '/ancestor/.ncdata', 'marker'), 'The ancestor marker must be created.');
roots_reader_assert(false !== file_put_contents($roots_test_temp . '/marker-root/.ncdata', 'marker'), 'The root marker must be created.');
roots_reader_assert(false !== file_put_contents($roots_test_temp . '/ocdata-root/.ocdata', 'marker'), 'The legacy root marker must be created.');

define('ABSPATH', $roots_test_temp . '/public/');
define('WP_CONTENT_DIR', $roots_test_temp . '/content');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-roots-reader.php';

$excluded = array(
    'abspath'           => $roots_test_temp . '/public',
    'wp_content'        => $roots_test_temp . '/content',
    'protected_storage' => $roots_test_temp . '/private',
);

$reader = new Free_Library_Source_Roots_Reader(
    array(
        'good' => $roots_test_temp . '/good',
        'Bad Alias' => $roots_test_temp . '/other',
        'relative' => 'relative/path',
        'missing' => $roots_test_temp . '/absent',
        'inside_public' => $roots_test_temp . '/public/inside',
        'inside_content' => $roots_test_temp . '/content/inside',
        'inside_private' => $roots_test_temp . '/private/inside',
        'equal_public' => $roots_test_temp . '/public',
        'equal_content' => $roots_test_temp . '/content',
        'equal_private' => $roots_test_temp . '/private',
        'ancestor_marker' => $roots_test_temp . '/ancestor/child',
        'root_marker' => $roots_test_temp . '/marker-root',
        'root_ocdata' => $roots_test_temp . '/ocdata-root',
        'sibling_marker' => $roots_test_temp . '/marker-sibling',
        0 => $roots_test_temp . '/other',
    ),
    $excluded
);
$accepted = $reader->accepted_roots();
$refused = $reader->refused_roots();
roots_reader_assert(array('good', 'sibling_marker') === array_keys($accepted), 'Accepted roots must keep only valid, disjoint and marker-free entries.');
roots_reader_assert($roots_test_temp . '/good' === $accepted['good'] && $roots_test_temp . '/marker-sibling' === $accepted['sibling_marker'], 'Accepted roots must retain their configured paths in process memory.');
$refusals = array();
foreach ($refused as $entry) {
    roots_reader_assert(is_string($entry['alias']) && is_string($entry['reason']) && '' !== $entry['reason'], 'Refused entries must carry an alias and finite reason.');
    $refusals[$entry['alias'] . '|' . $entry['reason']] = true;
}
foreach (array(
    'Bad Alias|invalid_alias',
    '0|invalid_alias',
    'relative|invalid_path',
    'missing|root_unavailable',
    'inside_public|overlaps_abspath',
    'equal_public|overlaps_abspath',
    'inside_content|overlaps_wp_content',
    'equal_content|overlaps_wp_content',
    'inside_private|overlaps_protected_storage',
    'equal_private|overlaps_protected_storage',
    'ancestor_marker|nextcloud_data_directory',
    'root_marker|nextcloud_data_directory',
    'root_ocdata|nextcloud_data_directory',
) as $expectedRefusal) {
    roots_reader_assert(isset($refusals[$expectedRefusal]), 'Missing expected refusal: ' . $expectedRefusal);
}
roots_reader_assert(false === strpos((string) json_encode($refused, JSON_THROW_ON_ERROR), $roots_test_temp), 'Refused entries must not expose configured paths.');

// A root containing an excluded directory is refused too.
$containsReader = new Free_Library_Source_Roots_Reader(
    array('parent' => $roots_test_temp),
    array('protected_storage' => $roots_test_temp . '/private')
);
roots_reader_assert(array() === $containsReader->accepted_roots() && array(array('alias' => 'parent', 'reason' => 'overlaps_protected_storage')) === $containsReader->refused_roots(), 'A root containing protected storage must be refused.');
$trailingReader = new Free_Library_Source_Roots_Reader(
    array('inside' => $roots_test_temp . '/public/inside'),
    array('abspath' => $roots_test_temp . '/public/')
);
roots_reader_assert(array() === $trailingReader->accepted_roots() && array(array('alias' => 'inside', 'reason' => 'overlaps_abspath')) === $trailingReader->refused_roots(), 'A trailing slash on an excluded path must not bypass overlap refusal.');

// A protected location that does not exist yet is resolved through its existing parent, links included.
roots_reader_assert(symlink($roots_test_temp . '/other', $roots_test_temp . '/linked'), 'The linked parent must be created.');
$linkedReader = new Free_Library_Source_Roots_Reader(
    array('other' => $roots_test_temp . '/other', 'good' => $roots_test_temp . '/good'),
    array('protected_storage' => $roots_test_temp . '/linked/later/private')
);
roots_reader_assert(array('good') === array_keys($linkedReader->accepted_roots()) && array(array('alias' => 'other', 'reason' => 'overlaps_protected_storage')) === $linkedReader->refused_roots(), 'A root must be refused when a missing protected location would be created inside it through a link.');
$absentReader = new Free_Library_Source_Roots_Reader(
    array('good' => $roots_test_temp . '/good'),
    array('protected_storage' => '/free-library-absent-' . bin2hex(random_bytes(4)) . '/private')
);
roots_reader_assert(array('good') === array_keys($absentReader->accepted_roots()), 'A missing protected location elsewhere must not refuse a root.');

// Undefined/empty configuration yields no roots and no refusal.
$emptyReader = new Free_Library_Source_Roots_Reader(array(), $excluded);
roots_reader_assert(array() === $emptyReader->accepted_roots() && array() === $emptyReader->refused_roots(), 'An empty roots map must yield no roots.');
$nullReader = new Free_Library_Source_Roots_Reader(null, $excluded);
roots_reader_assert(array() === $nullReader->accepted_roots() && array() === $nullReader->refused_roots(), 'An undefined roots constant must yield no roots.');
$scalarReader = new Free_Library_Source_Roots_Reader('not-an-array', $excluded);
roots_reader_assert(array() === $scalarReader->accepted_roots() && array(array('alias' => '', 'reason' => 'invalid_roots')) === $scalarReader->refused_roots(), 'A non-array roots constant must fail closed.');

// Malformed lexical entries are rejected without probing the host.
$lexicalReader = new Free_Library_Source_Roots_Reader(
    array(
        'Library' => '/tmp/library',
        'double' => '/tmp//library',
        'traversal' => '/tmp/../library',
        'relative' => 'tmp/library',
        'wrapper' => 'file:///tmp/library',
        'nul' => "/tmp/lib\0rary",
        'newline' => "/tmp/lib\nrary",
    ),
    array()
);
roots_reader_assert(array() === $lexicalReader->accepted_roots() && 7 === count($lexicalReader->refused_roots()), 'Malformed aliases and paths must be refused lexically.');

// The root of uploaded folders lies in the protected storage, is told apart, and cannot be configured.
mkdir($roots_test_temp . '/private/uploaded-folders', 0700, true);
$uploaded = new Free_Library_Source_Roots_Reader(
    array('good' => $roots_test_temp . '/good', 'carlina-uploaded-folders' => $roots_test_temp . '/other'),
    array('protected_storage' => $roots_test_temp . '/private'),
    array(),
    $roots_test_temp . '/private/uploaded-folders'
);
roots_reader_assert(array('carlina-uploaded-folders' => realpath($roots_test_temp . '/private/uploaded-folders'), 'good' => $roots_test_temp . '/good') === $uploaded->accepted_roots(), 'Uploaded folders have a root of their own.');
roots_reader_assert(array('good' => $roots_test_temp . '/good') === $uploaded->roots_to_choose(), 'Which is not one to choose.');
roots_reader_assert(array(array('alias' => 'carlina-uploaded-folders', 'reason' => 'invalid_alias')) === $uploaded->refused_roots(), 'Its name cannot be given to another folder.');
$noUploads = new Free_Library_Source_Roots_Reader(array('carlina-uploaded-folders' => $roots_test_temp . '/other'), array(), array(), $roots_test_temp . '/private/none');
roots_reader_assert(array() === $noUploads->accepted_roots(), 'Not even while there are none.');

// The production reader reads CARLINA_LIBRARY_SOURCE_ROOTS once.
define('CARLINA_LIBRARY_SOURCE_ROOTS', array(
    'configured' => $roots_test_temp . '/good',
    'refused' => $roots_test_temp . '/marker-root',
));
$production = Free_Library_Source_Roots_Reader::production();
roots_reader_assert(array('configured' => $roots_test_temp . '/good') === $production->accepted_roots(), 'Production composition must read the configured constant.');
roots_reader_assert(array(array('alias' => 'refused', 'reason' => 'nextcloud_data_directory')) === $production->refused_roots(), 'Production composition must refuse a marker root.');

roots_reader_remove_tree($roots_test_temp);
fwrite(STDOUT, "PASS: source roots reader contract\n");
