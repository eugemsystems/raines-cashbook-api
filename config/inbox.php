<?php

return [
    // Each business gets <token>@<domain>; point this domain's MX / inbound-parse webhook at /api/v1/webhooks/inbound-email.
    'email_domain' => env('INBOX_EMAIL_DOMAIN', 'in.example.com'),
    // HMAC-SHA256 secret shared with the mail provider's inbound webhook (header X-Inbound-Signature).
    'email_secret' => env('INBOX_EMAIL_SECRET', ''),
    'max_attachment_bytes' => 5 * 1024 * 1024,
];
