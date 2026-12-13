<?php

return [
    // Shares the model and key with Coach (config/coach.php, Settings > Coach).
    'max_tokens' => 1200,
    'max_batch' => 25,               // descriptions per suggest-category call
    'max_receipt_bytes' => 5 * 1024 * 1024,
    'breaker_failures' => 3,         // consecutive model failures before the assistant pauses...
    'breaker_minutes' => 5,          // ...for this long (rules and history keep working)
    'rule_proposal_after' => 3,      // accepted suggestions for one description before a rule is proposed
    'match_window_days' => 15,
    'match_candidates' => 15,
];
