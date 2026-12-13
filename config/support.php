<?php

return [

    // Ticket files are private: they are only ever sent through the authorised download endpoints.
    'disk' => 'local',

    'categories' => [
        'general' => 'General question',
        'billing' => 'Billing & subscription',
        'technical' => 'Something is not working',
        'import' => 'Imports & data',
        'feature' => 'Feature request',
    ],

    // Keep the total under PHP's post_max_size (25M) and nginx's client_max_body_size.
    'max_files' => 5,
    'max_file_kb' => 10240,
    'max_total_kb' => 20480,

    'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'csv', 'txt', 'log', 'xls', 'xlsx', 'doc', 'docx', 'zip'],

];
