<?php

test('routes with no narrower named throttle still have a general api rate limit', function () {
    // /settings/public has no route-specific throttle, so this exercises
    // only the general `api` limiter (FortifyServiceProvider) applied to
    // the whole api middleware group (bootstrap/app.php).
    for ($i = 0; $i < 120; $i++) {
        $this->getJson('/api/v1/settings/public')->assertOk();
    }

    $this->getJson('/api/v1/settings/public')->assertStatus(429);
});
