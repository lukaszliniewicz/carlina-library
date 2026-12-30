<?php

declare(strict_types=1);

/**
 * Stateful fakes of the ports of the source service, shared by its tests.
 */

require_once __DIR__ . '/wp-cron-fake.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-source-roots-reader.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/interface-free-library-catalogue-source.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-local-mount-source.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-local-mount-scan-enumerator.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-source-scan-store.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/interface-free-library-durable-job-handler.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/core/class-free-library-source-discovery-job-handler.php';
require_once dirname(__DIR__, 2) . '/free-library/includes/services/class-free-library-source-service.php';

/** Pause the running fiber, so that a second caller can arrive in the middle. */
function source_fake_yield(string $point): void {
    if (($GLOBALS['source_fake_yield_at'] ?? '') === $point && null !== Fiber::getCurrent()) {
        $GLOBALS['source_fake_yield_at'] = '';
        Fiber::suspend();
    }
}

/** A lock that holds for one caller at a time; a second fiber waits. */
final class Source_Fake_Lock {
    public bool $held = false;
    public bool $refuse = false;
    public int $releases = 0;

    public function __invoke(): ?callable {
        while ($this->held && null !== Fiber::getCurrent()) {
            Fiber::suspend();
        }
        if ($this->held || $this->refuse) {
            return null;
        }
        $this->held = true;
        return function (): void {
            $this->held = false;
            ++$this->releases;
        };
    }
}

final class Source_Fake_Registry {
    /** @var array<string,array<string,mixed>> */
    public array $sources = array();
    public bool $broken = false;
    /** A source the database cannot give just now. */
    public string $down = '';
    /** Whether an update comes too late. */
    public bool $stale = false;
    public string $unreadable = '';
    public array $updates = array();
    /** @var array<string,string> Passwords by source. */
    public array $credentials = array();

    public function create(array $command): array {
        source_fake_yield('create');
        $id = sprintf('123e4567-e89b-42d3-a456-%012d', count($this->sources) + 1);
        $this->sources[$id] = array(
            'source' => array('source_id' => $id, 'source_type' => $command['source_type'], 'label' => $command['label'], 'enabled' => $command['enabled'], 'configuration_generation' => 1, 'readiness' => array()),
            'configuration' => $command['configuration'],
            'revision' => 1,
            'created_by' => $command['actor'],
        );
        if (null !== $command['credential']) {
            $this->credentials[$id] = $command['credential']['plaintext'];
        }
        return array('state' => 'ok', 'reason_code' => 'accepted', 'source' => $this->sources[$id]['source']);
    }

    public function read_credential(string $source_id, string $secret_kind): array {
        return isset($this->credentials[$source_id])
            ? array('state' => 'ok', 'plaintext' => $this->credentials[$source_id])
            : array('state' => 'failed', 'reason_code' => 'credential_missing');
    }

    public function list_sources(array $command): array {
        if ($this->broken) {
            return array('state' => 'unavailable', 'reason_code' => 'database_unavailable');
        }
        return array('state' => 'ok', 'reason_code' => 'accepted', 'sources' => array_values(array_column($this->sources, 'source')));
    }

    public function read_configuration(array $command): array {
        if ($this->down === $command['source_id']) {
            return array('state' => 'unavailable', 'reason_code' => 'database_unavailable');
        }
        if (1 !== preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $command['source_id'])) {
            return array('state' => 'failed', 'reason_code' => 'invalid_command', 'source' => null);
        }
        $entry = $this->sources[$command['source_id']] ?? null;
        return null === $entry || $this->unreadable === $command['source_id']
            ? array('state' => 'failed', 'reason_code' => 'source_not_found', 'source' => null)
            : array('state' => 'ok', 'reason_code' => 'accepted') + $entry;
    }

    public function update(array $command): array {
        $this->updates[] = $command;
        $entry = &$this->sources[$command['source_id']];
        if ($this->stale || $command['expected_revision'] !== $entry['revision']) {
            return array('state' => 'conflict', 'reason_code' => 'conflict');
        }
        ++$entry['revision'];
        ++$entry['source']['configuration_generation'];
        $entry['source']['enabled'] = $command['enabled'];
        $entry['configuration'] = $command['configuration_change']['value'] ?? $entry['configuration'];
        if ('replace' === $command['credential_change']['action']) {
            $this->credentials[$command['source_id']] = $command['credential_change']['plaintext'];
        }
        return array('state' => 'ok', 'reason_code' => 'accepted', 'source' => $entry['source']);
    }
}

final class Source_Fake_Scan_Store {
    /** @var array<int,array<string,mixed>> Oldest first. */
    public array $sessions = array();
    /** @var array<int,array<string,mixed>> What each new session was asked to start with. */
    public array $created = array();

    public function open_sessions(array $request): array {
        $open = array_values(array_filter($this->of($request['source_uuid']), static fn(array $s): bool => in_array($s['lifecycle_state'], array('prepared', 'active'), true)));
        return array('state' => 'ok', 'reason_code' => 'accepted', 'sessions' => $open);
    }

    public function source_sessions(array $request): array {
        $newest = array_reverse($this->of($request['source_uuid']));
        return array('state' => 'ok', 'reason_code' => 'accepted', 'sessions' => array_slice($newest, 0, $request['limit']), 'latest_completed_at' => null);
    }

    public function create_session(array $request): array {
        source_fake_yield('create_session');
        $this->created[] = $request;
        $session = $this->add($request['source_uuid'], 'prepared', array(), $request['source_configuration_generation'], $request['scan_ref']);
        return array('state' => 'ok', 'reason_code' => 'accepted', 'session' => $session);
    }

    public function fail_session(array $request): array {
        foreach ($this->sessions as &$session) {
            if ($session['scan_ref'] === $request['scan_ref']) {
                $session['lifecycle_state'] = 'failed';
                ++$session['revision'];
                return array('state' => 'ok', 'reason_code' => 'accepted', 'session' => $session);
            }
        }
        return array('state' => 'failed', 'reason_code' => 'not_found');
    }

    public function add(string $source, string $lifecycle, array $counts = array(), int $generation = 1, ?string $ref = null): array {
        $session = array(
            'scan_ref' => $ref ?? 'scan_v1_fake' . str_pad((string) count($this->sessions), 8, '0', STR_PAD_LEFT),
            'source_uuid' => $source,
            'source_configuration_generation' => $generation,
            'lifecycle_state' => $lifecycle,
            'revision' => 1,
            'cursor_fingerprint' => str_repeat('a', 64),
            'counts' => $counts + array('examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0),
            'created_at' => '2026-12-22 06:00:00',
            'updated_at' => '2026-12-22 06:15:00',
            'completed_at' => in_array($lifecycle, array('completed', 'failed'), true) ? '2026-12-22 06:15:00' : null,
        );
        $this->sessions[] = $session;
        return $session;
    }

    private function of(string $source): array {
        return array_values(array_filter($this->sessions, static fn(array $s): bool => $s['source_uuid'] === $source));
    }
}

final class Source_Fake_Job_Store {
    /** @var array<string,bool> Keyed by kind and source. */
    public array $pending = array();
    public array $enqueued = array();

    public function earliest_pending(array $request): array {
        $pending = isset($this->pending[$request['kinds'][0] . '|' . ($request['source_id'] ?? '')]);
        return array('state' => 'ok', 'reason_code' => 'accepted', 'available_at' => $pending ? '2026-12-22 06:00:00' : null);
    }

    public function enqueue(array $command): array {
        $this->enqueued[] = $command;
        $this->pending[$command['kind'] . '|' . $command['source_id']] = true;
        return array('state' => 'ok', 'reason_code' => 'accepted');
    }
}

final class Source_Fake_Lookup_Store {
    /** @var array<string,bool> Switch by source. */
    public array $on = array();

    public function source(string $uuid): ?array {
        return array('id' => 1, 'lookups' => $this->on[$uuid] ?? false);
    }

    public function set_lookups(string $uuid, bool $on): bool {
        $this->on[$uuid] = $on;
        return true;
    }
}

final class Source_Fake_Proposal_Store {
    /** @var array<string,array<string,int>> */
    public array $counts = array();

    public function counts(array $request): array {
        return array('state' => 'ok', 'reason_code' => 'accepted', 'counts' => ($this->counts[$request['source_uuid']] ?? array()) + array('new_work' => 0, 'known_work' => 0, 'new_version' => 0, 'duplicate_file' => 0, 'other_format' => 0, 'deferred' => 0, 'accepted' => 0, 'applied' => 0, 'folders_waiting' => 0));
    }
}

final class Source_Fake_Reconciliation_Store {
    /** @var array<string,array{gone:int,changed:int,unseen:int}> */
    public array $links = array();
    /** Items that have a file whose source was removed, or -1 when they cannot be counted. */
    public int $unlinked = 0;

    public function unlinked_items(): array {
        return $this->unlinked < 0 ? array('state' => 'unavailable', 'reason_code' => 'transient_failure') : array('state' => 'ok', 'reason_code' => 'accepted', 'items' => $this->unlinked);
    }

    public function summary(string $source): array {
        return array('state' => 'ok', 'reason_code' => 'accepted', 'links' => $this->links[$source] ?? array('gone' => 0, 'changed' => 0, 'unseen' => 0));
    }
}

final class Source_Fake_Analysis_Store {
    /** @var array<string,array<string,int>> */
    public array $counts = array();
    /** Counts of the next answer only, or null. */
    public ?array $once = null;

    public function counts(array $request): array {
        $counts = $this->once ?? $this->counts;
        $this->once = null;
        return array('state' => 'ok', 'reason_code' => 'accepted', 'counts' => $counts[$request['source_uuid']] ?? array('waiting' => 0, 'analysed' => 0, 'unsupported' => 0, 'failed' => 0));
    }
}


/** The removal store as the service sees it: the mark lands on the fake registry. */
final class Source_Fake_Removal_Store {
    public array $counts = array('waiting' => 40, 'drafts' => 25, 'published' => 12, 'others' => 3);
    /** What the next mark answers. */
    public string $mark = 'ok';
    public array $marked = array();
    /** Whether a link or a reservation has come from the source. */
    public bool $has_work = false;
    /** The first folder on the way to a file that an item reads there. */
    public ?string $folder = '';
    public array $discarded = array();

    public function __construct(private Source_Fake_Registry $registry) {}

    public function counts(string $source, bool $import): ?array {
        return $import ? array_merge($this->counts, array('drafts' => 0)) : $this->counts;
    }

    public function has_work(string $source): ?bool {
        return null === $source ? null : $this->has_work;
    }

    public function folder_that_is_read(string $source): ?string {
        return $this->folder;
    }

    public function discard(string $source, int $actor): bool {
        $this->discarded[] = array($source, $actor);
        if (isset($this->registry->sources[$source])) {
            unset($this->registry->sources[$source]);
        }
        return true;
    }

    public function mark(string $source, int $actor): string {
        if ('ok' === $this->mark) {
            $this->marked[] = array($source, $actor);
            $this->registry->sources[$source]['source']['enabled'] = false;
            $this->registry->sources[$source]['source']['readiness'] = array('state' => 'quarantined');
            unset($this->registry->credentials[$source]);
        }
        return $this->mark;
    }
}
