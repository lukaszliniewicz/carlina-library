<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-gnu-find-listing-runner.php';

function gnu_find_runner_assert(bool $condition, string $message): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

function gnu_find_runner_temp_dir(): string
{
    $root = tempnam(sys_get_temp_dir(), 'fl-find-runner-');
    gnu_find_runner_assert(false !== $root, 'A temporary path should be available.');
    unlink($root);
    gnu_find_runner_assert(mkdir($root, 0700), 'The temporary directory should be created.');
    return $root;
}

function gnu_find_runner_remove_tree(string $root): void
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
                gnu_find_runner_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

function gnu_find_runner_write(string $path, string $contents = ''): void
{
    gnu_find_runner_assert(false !== file_put_contents($path, $contents), 'Fixture file should be writable.');
}

function gnu_find_runner_script(string $root, string $body): string
{
    $path = $root . '/fake find ' . bin2hex(random_bytes(3));
    gnu_find_runner_write($path, "#!/bin/sh\nset +e\n{$body}\n");
    gnu_find_runner_assert(chmod($path, 0700), 'Fixture executable should be executable.');
    return $path;
}

function gnu_find_runner_runner(array $ceilings = [], array $native = []): Free_Library_Gnu_Find_Listing_Runner
{
    $defaults = [
        'max_entries' => 100,
        'max_total_name_bytes' => 10000,
        'max_name_bytes' => 4096,
        'max_stdout_bytes' => 20000,
        'max_stderr_bytes' => 2000,
        'max_wall_time_ms' => 2000,
        'grace_time_ms' => 100,
        'read_chunk_bytes' => 3,
    ];
    return new Free_Library_Gnu_Find_Listing_Runner(array_merge($defaults, $ceilings), $native);
}

$root = gnu_find_runner_temp_dir();
try {
    $constructor_calls = 0;
    $constructor_native = [];
    foreach ([
        'proc_open',
        'proc_get_status',
        'proc_terminate',
        'proc_close',
        'stream_set_blocking',
        'stream_select',
        'fread',
        'feof',
        'fclose',
        'hrtime',
        'usleep',
    ] as $native_name) {
        $constructor_native[$native_name] = static function () use (&$constructor_calls): bool {
            ++$constructor_calls;
            return false;
        };
    }
    new Free_Library_Gnu_Find_Listing_Runner([], $constructor_native);
    gnu_find_runner_assert(0 === $constructor_calls, 'Construction must not call native process, stream, clock, or filesystem seams.');

    $source = $root . '/source directory';
    gnu_find_runner_assert(mkdir($source, 0700), 'Source directory should be created.');

    // These names exercise byte-preserving framing. A NUL byte is impossible
    // in a POSIX filename and is intentionally not attempted here.
    foreach ([
        'plain',
        'space name',
        "tab\tname",
        "line\nname",
        '-leading',
        "prefix",
        "prefix-longer",
        "invalid-\xff",
        "high-\x80",
    ] as $name) {
        gnu_find_runner_write($source . '/' . $name, 'x');
    }
    gnu_find_runner_assert(mkdir($source . '/directory', 0700), 'Directories should be named by the producer.');
    gnu_find_runner_write($source . '/directory/nested', 'x');
    gnu_find_runner_assert(symlink('plain', $source . '/symlink'), 'Symlinks should be named by the producer.');
    if (function_exists('posix_mkfifo')) {
        gnu_find_runner_assert(posix_mkfifo($source . '/fifo', 0600), 'FIFOs should be named by the producer.');
    }

    $logging_find = gnu_find_runner_script(
        $root,
        <<<'SH'
log="$0.log"
{
    printf 'cwd=%s\n' "$PWD"
    printf 'argc=%s\n' "$#"
    i=1
    for arg in "$@"; do
        printf 'arg%s=%s\n' "$i" "$arg"
        i=$((i + 1))
    done
    printf 'locale=%s/%s\n' "$LC_ALL" "$LANG"
} > "$log"
exec /usr/bin/find "$@"
SH
    );

    $batches = [];
    $result = gnu_find_runner_runner()->run($logging_find, $source, function (array $names) use (&$batches): void {
        $batches[] = $names;
    });
    gnu_find_runner_assert('ok' === $result['state'] && 'accepted' === $result['reason_code'], 'A clean fixed find run should be accepted.');
    gnu_find_runner_assert(1 === count($batches), 'The consumer should be called exactly once.');
    $names = $batches[0];
    gnu_find_runner_assert($result['entry_count'] === count($names), 'The result count should match the delivered batch.');
    gnu_find_runner_assert($result['byte_count'] === array_sum(array_map('strlen', $names)), 'The result byte count should match raw names.');
    foreach ([
        'plain',
        'space name',
        "tab\tname",
        "line\nname",
        '-leading',
        "prefix",
        "prefix-longer",
        "invalid-\xff",
        "high-\x80",
        'directory',
        'symlink',
    ] as $expected) {
        gnu_find_runner_assert(in_array($expected, $names, true), 'The exact raw name should survive NUL framing: ' . bin2hex($expected));
    }
    if (function_exists('posix_mkfifo')) {
        gnu_find_runner_assert(in_array('fifo', $names, true), 'The FIFO name should survive without producer classification.');
    }
    gnu_find_runner_assert(!array_key_exists('stdout', $result) && !array_key_exists('stderr', $result) && !array_key_exists('path', $result), 'The runner result must not expose process text or paths.');

    $log = (string) file_get_contents($logging_find . '.log');
    gnu_find_runner_assert(false !== strpos($log, 'cwd=' . $source . "\n"), 'The process cwd must be the freshly resolved directory.');
    gnu_find_runner_assert(false !== strpos($log, "argc=8\n"), 'The fixed command must contain exactly eight child arguments.');
    foreach ([
        "arg1=-P\n",
        "arg2=.\n",
        "arg3=-mindepth\n",
        "arg4=1\n",
        "arg5=-maxdepth\n",
        "arg6=1\n",
        "arg7=-printf\n",
        "arg8=%f\\0\n",
        "locale=C/C\n",
    ] as $line) {
        gnu_find_runner_assert(false !== strpos($log, $line), 'The process must receive the exact fixed argument/environment: ' . bin2hex($line));
    }

    $chunked = gnu_find_runner_script($root, "printf 'one'; printf '\\0'; printf 'two'; printf '\\0'");
    $chunked_names = [];
    $chunked_result = gnu_find_runner_runner(['read_chunk_bytes' => 2])->run($chunked, $source, function (array $delivered) use (&$chunked_names): void {
        $chunked_names = $delivered;
    });
    gnu_find_runner_assert('ok' === $chunked_result['state'] && ['one', 'two'] === $chunked_names, 'NUL framing must survive chunk boundaries exactly.');

    $many = gnu_find_runner_script(
        $root,
        <<<'SH'
i=1
while [ "$i" -le 205 ]; do
    printf 'name-%03d' "$i"
    printf '\0'
    i=$((i + 1))
done
SH
    );
    $many_batches = [];
    $many_result = gnu_find_runner_runner(['max_entries' => 205])->run($many, $source, function (array $delivered) use (&$many_batches): void {
        $many_batches[] = $delivered;
    });
    gnu_find_runner_assert('ok' === $many_result['state'] && [100, 100, 5] === array_map('count', $many_batches), 'A large listing must stream bounded 100-name callback batches.');
    gnu_find_runner_assert(205 === $many_result['entry_count'] && 1640 === $many_result['byte_count'], 'A streamed success must retain exact full-run totals.');
    gnu_find_runner_assert(205 === count(array_merge(...$many_batches)), 'Every streamed name must be delivered exactly once.');

    $partial_failure = gnu_find_runner_script(
        $root,
        <<<'SH'
i=1
while [ "$i" -le 101 ]; do
    printf 'partial-%03d' "$i"
    printf '\0'
    i=$((i + 1))
done
exit 7
SH
    );
    $partial_batches = [];
    $partial_result = gnu_find_runner_runner(['max_entries' => 101])->run($partial_failure, $source, function (array $delivered) use (&$partial_batches): void {
        $partial_batches[] = $delivered;
    });
    gnu_find_runner_assert('failed' === $partial_result['state'] && 'process_failed' === $partial_result['reason_code'], 'A non-zero process after a delivered batch must fail closed.');
    gnu_find_runner_assert([100] === array_map('count', $partial_batches), 'A failed listing must not deliver its trailing partial batch.');
    gnu_find_runner_assert(0 === $partial_result['entry_count'] && 0 === $partial_result['byte_count'], 'A failed listing must redact full-run totals.');

    $unterminated_oversized = gnu_find_runner_script($root, "printf '12345'");
    $oversized_callback_count = 0;
    $oversized_result = gnu_find_runner_runner(['max_name_bytes' => 4])->run($unterminated_oversized, $source, function () use (&$oversized_callback_count): void {
        ++$oversized_callback_count;
    });
    gnu_find_runner_assert('failed' === $oversized_result['state'] && 'quota_exceeded' === $oversized_result['reason_code'] && 0 === $oversized_callback_count, 'An oversized unterminated frame must fail before callback delivery.');

    $terminated_oversized = gnu_find_runner_script($root, "printf '12345'; printf '\\0'");
    $terminated_result = gnu_find_runner_runner(['max_name_bytes' => 4])->run($terminated_oversized, $source, function () use (&$oversized_callback_count): void {
        ++$oversized_callback_count;
    });
    gnu_find_runner_assert('failed' === $terminated_result['state'] && 'quota_exceeded' === $terminated_result['reason_code'] && 0 === $oversized_callback_count, 'An oversized terminated frame must fail before callback delivery.');

    $callback_count = 0;
    $malformed = gnu_find_runner_script($root, "printf 'partial'");
    $result = gnu_find_runner_runner()->run($malformed, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'malformed_output' === $result['reason_code'], 'An unterminated frame must fail closed.');
    gnu_find_runner_assert(0 === $callback_count, 'Malformed output must never reach the consumer.');

    $empty_frame = gnu_find_runner_script($root, "printf 'one\\0\\0'");
    $result = gnu_find_runner_runner()->run($empty_frame, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'malformed_output' === $result['reason_code'], 'An empty NUL frame must fail closed.');
    gnu_find_runner_assert(0 === $callback_count, 'An empty frame must never reach the consumer.');

    $nonzero = gnu_find_runner_script($root, "printf 'bad\\0'; exit 7");
    $result = gnu_find_runner_runner()->run($nonzero, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'process_failed' === $result['reason_code'], 'A non-zero process must fail closed.');
    gnu_find_runner_assert(0 === $callback_count, 'A non-zero process must never reach the consumer.');

    $quota = gnu_find_runner_script($root, "printf 'long-name\\0'");
    $result = gnu_find_runner_runner(['max_name_bytes' => 4])->run($quota, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'quota_exceeded' === $result['reason_code'], 'The raw-name byte quota must be independent.');
    gnu_find_runner_assert(0 === $callback_count, 'A name quota failure must never reach the consumer.');

    $total_name_quota = gnu_find_runner_script($root, "printf 'one\\0two\\0'");
    $result = gnu_find_runner_runner(['max_total_name_bytes' => 5])->run($total_name_quota, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'quota_exceeded' === $result['reason_code'], 'The total listing-name byte quota must be independent.');
    gnu_find_runner_assert(0 === $callback_count, 'A total listing-name quota failure must not deliver a partial batch.');

    $count_quota = gnu_find_runner_script($root, "printf 'one\\0two\\0'");
    $result = gnu_find_runner_runner(['max_entries' => 1])->run($count_quota, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'quota_exceeded' === $result['reason_code'], 'The entry-count quota must be independent.');
    gnu_find_runner_assert(1 === $callback_count, 'An entry-count quota failure may leave only its already-delivered bounded batch.');

    $callback_count = 0;

    $stdout_quota = gnu_find_runner_script($root, "printf '123456789'");
    $result = gnu_find_runner_runner(['max_stdout_bytes' => 4])->run($stdout_quota, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'quota_exceeded' === $result['reason_code'], 'The stdout byte quota must be independent.');
    gnu_find_runner_assert(0 === $callback_count, 'A stdout quota failure must never reach the consumer.');

    $stderr_quota = gnu_find_runner_script($root, "printf '12345' >&2");
    $result = gnu_find_runner_runner(['max_stderr_bytes' => 4])->run($stderr_quota, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'quota_exceeded' === $result['reason_code'], 'The stderr byte quota must be independent.');
    gnu_find_runner_assert(0 === $callback_count, 'A stderr quota failure must never reach the consumer.');

    $timeout_signals = [];
    $timeout_closes = 0;
    $timeout = gnu_find_runner_script($root, "trap '' TERM\nwhile :; do :; done");
    $result = gnu_find_runner_runner(
        ['max_wall_time_ms' => 30, 'grace_time_ms' => 30],
        [
            'proc_terminate' => function ($process, int $signal) use (&$timeout_signals) {
                $timeout_signals[] = $signal;
                return proc_terminate($process, $signal);
            },
            'proc_close' => function ($process) use (&$timeout_closes) {
                ++$timeout_closes;
                return proc_close($process);
            },
        ]
    )->run($timeout, $source, function () use (&$callback_count): void {
        ++$callback_count;
    });
    gnu_find_runner_assert('failed' === $result['state'] && 'timeout' === $result['reason_code'], 'A process beyond the monotonic deadline must time out.');
    gnu_find_runner_assert(in_array(15, $timeout_signals, true) && in_array(9, $timeout_signals, true), 'Timeout must use SIGTERM followed by bounded SIGKILL.');
    gnu_find_runner_assert(1 === $timeout_closes, 'Timeout must reap the child with exactly one process close.');
    gnu_find_runner_assert(0 === $callback_count, 'A timeout must never reach the consumer.');

    $consumer_batches = [];
    $consumer_closes = 0;
    $consumer_failure = gnu_find_runner_runner(
        ['max_entries' => 205],
        [
            'proc_close' => function ($process) use (&$consumer_closes) {
                ++$consumer_closes;
                return proc_close($process);
            },
        ]
    )->run($many, $source, function (array $delivered) use (&$consumer_batches): bool {
        $consumer_batches[] = $delivered;
        return 2 !== count($consumer_batches);
    });
    gnu_find_runner_assert('failed' === $consumer_failure['state'] && 'transient_failure' === $consumer_failure['reason_code'], 'A consumer failure must fail the listing.');
    gnu_find_runner_assert([100, 100] === array_map('count', $consumer_batches), 'A consumer failure on the second batch must not deliver later batches.');
    gnu_find_runner_assert(1 === $consumer_closes && 0 === $consumer_failure['entry_count'] && 0 === $consumer_failure['byte_count'], 'A consumer failure must reap and redact totals.');

    $slow_consumer_signals = [];
    $slow_consumer_closes = 0;
    $slow_consumer = gnu_find_runner_script(
        $root,
        <<<'SH'
i=1
while [ "$i" -le 100 ]; do
    printf 'slow-%03d' "$i"
    printf '\0'
    i=$((i + 1))
done
while :; do
    printf 'stderr-pressure' >&2
done
SH
    );
    $slow_result = gnu_find_runner_runner(
        ['max_entries' => 101, 'max_wall_time_ms' => 100, 'grace_time_ms' => 30],
        [
            'proc_terminate' => function ($process, int $signal) use (&$slow_consumer_signals) {
                $slow_consumer_signals[] = $signal;
                return proc_terminate($process, $signal);
            },
            'proc_close' => function ($process) use (&$slow_consumer_closes) {
                ++$slow_consumer_closes;
                return proc_close($process);
            },
        ]
    )->run($slow_consumer, $source, static function (): void {
        usleep(150000);
    });
    gnu_find_runner_assert('failed' === $slow_result['state'] && 'timeout' === $slow_result['reason_code'], 'A finite slow consumer must be charged to the monotonic process deadline.');
    gnu_find_runner_assert(in_array(19, $slow_consumer_signals, true) && in_array(18, $slow_consumer_signals, true), 'A live child must be suspended and resumed around the trusted consumer handoff.');
    gnu_find_runner_assert(in_array(15, $slow_consumer_signals, true) && 1 === $slow_consumer_closes, 'A slow-consumer timeout must terminate and reap the resumed child.');
    gnu_find_runner_assert(0 === $slow_result['entry_count'] && 0 === $slow_result['byte_count'], 'A slow-consumer timeout must redact listing totals.');

    $empty_directory = $root . '/empty directory';
    gnu_find_runner_assert(mkdir($empty_directory, 0700), 'An empty directory should be created.');
    $empty_callbacks = 0;
    $empty_result = gnu_find_runner_runner()->run('/usr/bin/find', $empty_directory, function () use (&$empty_callbacks): void {
        ++$empty_callbacks;
    });
    gnu_find_runner_assert('ok' === $empty_result['state'] && 0 === $empty_result['entry_count'] && 0 === $empty_result['byte_count'] && 0 === $empty_callbacks, 'An empty listing should succeed without callback delivery.');

    $final_deadline_callback_count = 0;
    $final_deadline_callback_started = false;
    $final_deadline = gnu_find_runner_script($root, "printf 'final\\0'");
    $final_deadline_result = gnu_find_runner_runner(
        ['max_wall_time_ms' => 1000],
        [
            'hrtime' => static function (bool $as_number = true) use (&$final_deadline_callback_started) {
                return $final_deadline_callback_started ? 1000000000 : 0;
            },
        ]
    )->run($final_deadline, $source, static function (array $delivered) use (&$final_deadline_callback_count, &$final_deadline_callback_started): void {
        ++$final_deadline_callback_count;
        $final_deadline_callback_started = true;
    });
    gnu_find_runner_assert('failed' === $final_deadline_result['state'] && 'timeout' === $final_deadline_result['reason_code'], 'A final callback crossing the monotonic deadline must time out.');
    gnu_find_runner_assert(1 === $final_deadline_callback_count && 0 === $final_deadline_result['entry_count'] && 0 === $final_deadline_result['byte_count'], 'A final callback timeout must retain its in-memory delivery but redact result totals.');

    $final_before_process_complete = false;
    $final_before_clock_seen = false;
    $final_before_callback_count = 0;
    $final_before_result = gnu_find_runner_runner(
        ['max_wall_time_ms' => 1000],
        [
            'proc_close' => static function ($process) use (&$final_before_process_complete) {
                $final_before_process_complete = true;
                return proc_close($process);
            },
            'hrtime' => static function (bool $as_number = true) use (&$final_before_process_complete, &$final_before_clock_seen) {
                if (!$final_before_process_complete) {
                    return 0;
                }
                if (!$final_before_clock_seen) {
                    $final_before_clock_seen = true;
                    return 0;
                }
                return false;
            },
        ]
    )->run($final_deadline, $source, static function () use (&$final_before_callback_count): void {
        ++$final_before_callback_count;
    });
    gnu_find_runner_assert('unavailable' === $final_before_result['state'] && 'unsupported_environment' === $final_before_result['reason_code'], 'A clock failure immediately before the final callback must be unsupported.');
    gnu_find_runner_assert(0 === $final_before_callback_count && 0 === $final_before_result['entry_count'] && 0 === $final_before_result['byte_count'], 'A pre-callback clock failure must suppress delivery and redact totals.');

    $final_after_process_complete = false;
    $final_after_callback_started = false;
    $final_after_callback_count = 0;
    $final_after_result = gnu_find_runner_runner(
        ['max_wall_time_ms' => 1000],
        [
            'proc_close' => static function ($process) use (&$final_after_process_complete) {
                $final_after_process_complete = true;
                return proc_close($process);
            },
            'hrtime' => static function (bool $as_number = true) use (&$final_after_process_complete, &$final_after_callback_started) {
                if (!$final_after_process_complete || !$final_after_callback_started) {
                    return 0;
                }
                return false;
            },
        ]
    )->run($final_deadline, $source, static function () use (&$final_after_callback_count, &$final_after_callback_started): void {
        ++$final_after_callback_count;
        $final_after_callback_started = true;
    });
    gnu_find_runner_assert('unavailable' === $final_after_result['state'] && 'unsupported_environment' === $final_after_result['reason_code'], 'A clock failure immediately after the final callback must be unsupported.');
    gnu_find_runner_assert(1 === $final_after_callback_count && 0 === $final_after_result['entry_count'] && 0 === $final_after_result['byte_count'], 'A post-callback clock failure must retain delivery but redact totals.');

    $consumer_result = gnu_find_runner_runner()->run($empty_frame, $source, static function (): bool {
        return false;
    });
    gnu_find_runner_assert('failed' === $consumer_result['state'] && 'malformed_output' === $consumer_result['reason_code'], 'The malformed fixture should remain malformed before consumer handling.');

    $consumer_failure = gnu_find_runner_runner()->run($logging_find, $source, static function (): bool {
        return false;
    });
    gnu_find_runner_assert('failed' === $consumer_failure['state'] && 'transient_failure' === $consumer_failure['reason_code'], 'An explicit consumer failure should be redacted as transient.');

    foreach ([
        ['find' => 'relative/find', 'cwd' => $source, 'reason' => 'invalid_request'],
        ['find' => $logging_find, 'cwd' => '/tmp/../unsafe', 'reason' => 'invalid_request'],
        ['find' => $logging_find, 'cwd' => $source, 'reason' => 'invalid_request', 'consumer' => null],
    ] as $invalid) {
        $consumer = array_key_exists('consumer', $invalid) ? null : static function (): void {};
        try {
            $result = gnu_find_runner_runner()->run($invalid['find'], $invalid['cwd'], $consumer);
            gnu_find_runner_assert($invalid['reason'] === $result['reason_code'], 'Invalid runner input should be rejected without process execution.');
        } catch (TypeError $exception) {
            gnu_find_runner_assert(array_key_exists('consumer', $invalid), 'Only the deliberately invalid consumer should raise a type error.');
        }
    }
} finally {
    gnu_find_runner_remove_tree($root);
}

fwrite(STDOUT, "GNU find listing runner tests passed.\n");
