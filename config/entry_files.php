<?php

return [

    // Bills and receipts are private: they are only ever sent through the authorised download endpoint.
    'disk' => 'local',

    // Keep the total under PHP's post_max_size (25M) and nginx's client_max_body_size.
    'max_per_entry' => 4,
    'max_file_kb' => 5120,

    'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'],

];
