<?php

return [
    'force_https' => (bool) env('SYSTEM_FORCE_HTTPS', false),
    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))
    ))),
];
