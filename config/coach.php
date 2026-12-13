<?php

return [
    // Overridable in Settings > Coach (coach.model). Sonnet-class: good tool use at a sensible price.
    'model' => env('COACH_MODEL', 'claude-sonnet-5-5'),
    'api_url' => 'https://api.anthropic.com/v1/messages',
    'api_version' => '2023-06-01',

    // Hard limits on one question.
    'max_tool_iterations' => 6,
    'max_tokens' => 1500,
    'history_messages' => 12,
    'max_question_chars' => 1000,
    'tool_result_max_chars' => 12000,
    'text_cap' => 200, // user-entered strings (remarks, names) are cut to this before the model sees them
    'timeout_seconds' => (int) env('COACH_TIMEOUT_SECONDS', 60),

    // Questions one business may ask per day, on top of the plan's monthly allowance. 0 = no daily cap.
    'daily_limit_per_business' => (int) env('COACH_DAILY_LIMIT', 50),

    'suggestions' => [
        'Summarize my business',
        'Pie chart of category-wise breakdown',
        'Trend of my daily balance this month',
        'Compare this month with last month',
        'How do I import entries in bulk?',
    ],
];
