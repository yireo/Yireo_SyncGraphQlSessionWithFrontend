import {test, LUMA_THEME} from './lib/sync-session';
import {defineSyncSessionTests} from './lib/sync-session-tests';

test.describe('Sync GraphQL session with frontend (Luma)', function () {
    defineSyncSessionTests(LUMA_THEME);
});
