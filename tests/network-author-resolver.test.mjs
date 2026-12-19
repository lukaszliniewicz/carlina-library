import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const source = readFileSync(
  join(root, 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php'),
  'utf8',
);

const ensureRoute = source.indexOf('/ensure-network-user/(?P<user_id>\\d+)');
const genericSlugRoute = source.indexOf('/(?P<slug>[^/]+)');
assert.ok(ensureRoute >= 0, 'Network-user author resolver route is missing');
assert.ok(genericSlugRoute > ensureRoute, 'Generic author slug route shadows the Network-user resolver');
assert.match(source, /callback'\s*=>\s*array\(\s*\$this,\s*'ensure_network_user_author'\s*\)/);
assert.match(source, /permission_callback'\s*=>\s*array\(\s*\$this,\s*'check_network_author_identity_permission'\s*\)/);
assert.match(source, /'lms_access_granted'\s*=>\s*false/);
assert.match(source, /LMS editing requires a separate course-manager assignment/);
assert.match(source, /learner access requires enrollment or an applicable course access mode/);

console.log('Network author resolver contract passed.');
