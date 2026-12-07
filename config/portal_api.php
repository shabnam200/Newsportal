<?php

return [
    // Random characters after the "npk_" prefix of a NEW token (minimum 16). 20 chars = about 119 bits, far beyond guessing.
    'token_length' => (int) env('PORTAL_API_TOKEN_LENGTH', 20),

    // Requests per minute allowed for one token.
    'rate_limit_per_minute' => (int) env('PORTAL_API_RATE_LIMIT', 120),

    // Wrong / unknown tokens allowed per minute from one IP address before it is blocked for a minute.
    'failed_attempts_per_minute' => (int) env('PORTAL_API_FAILED_PER_MINUTE', 20),

    'default_per_page' => 50,
    'max_per_page' => 200,

    // Reader access tokens are tenant-local and expire after this many days.
    'frontend_token_lifetime_days' => (int) env('FRONTEND_API_TOKEN_LIFETIME_DAYS', 30),

    // Reader authentication rate limits. Login counters include failed credential checks only;
    // registration counts all requests that pass the IP limit check, including validation failures.
    'frontend_auth' => [
        'tokens' => [
            'max_per_user' => (int) env('FRONTEND_AUTH_TOKEN_MAX_PER_USER', 10),
        ],
        'login' => [
            // Account-wide cap (any IP): high, so it only stops distributed guessing and cannot be used
            // to lock an owner out cheaply. The tight limit is per account + IP below.
            'identifier_max_attempts' => (int) env('FRONTEND_AUTH_LOGIN_IDENTIFIER_MAX_ATTEMPTS', 20),
            'identifier_decay_seconds' => (int) env('FRONTEND_AUTH_LOGIN_IDENTIFIER_DECAY_SECONDS', 900),
            'identifier_ip_max_attempts' => (int) env('FRONTEND_AUTH_LOGIN_IDENTIFIER_IP_MAX_ATTEMPTS', 5),
            'identifier_ip_decay_seconds' => (int) env('FRONTEND_AUTH_LOGIN_IDENTIFIER_IP_DECAY_SECONDS', 900),
            'ip_max_attempts' => (int) env('FRONTEND_AUTH_LOGIN_IP_MAX_ATTEMPTS', 30),
            'ip_decay_seconds' => (int) env('FRONTEND_AUTH_LOGIN_IP_DECAY_SECONDS', 900),
        ],
        'register' => [
            'ip_max_attempts' => (int) env('FRONTEND_AUTH_REGISTER_IP_MAX_ATTEMPTS', 10),
            'ip_decay_seconds' => (int) env('FRONTEND_AUTH_REGISTER_IP_DECAY_SECONDS', 3600),
        ],
    ],

    // Tenant tables that are NEVER served, even with a valid token (logins, sessions, secrets, private contacts).
    // A hidden table answers 404, exactly like a table that does not exist.
    'hidden_tables' => [
        'users',
        'user_profiles',
        'user_autologin',
        'login_attempts',
        'ci_sessions',
        'app_setting_info',      // app_token / app_key / subscription_token
        'app_user_info',         // device push ids + emails
        'email_subscriber_info', // subscriber emails
        'subscription_tbl',      // subscriber emails
        'reader',                // reader credentials and account data
        'reader_tokens',         // hashed reader API tokens
        'saved_news',            // private per-reader bookmarks
        'reader_mobile_normalization_conflicts', // raw reader phone numbers (migration leftovers)
    ],

    // Any table whose name starts with one of these prefixes is hidden too, so a future private
    // reader/account table cannot leak just because nobody added it to the list above.
    'hidden_table_prefixes' => [
        'reader',     // reader, reader_tokens, reader_mobile_normalization_conflicts, ...
        'frontend_',  // pre-rename names (frontend_users, frontend_user_tokens)
    ],

    // Columns removed from every table (not returned, not filterable, not sortable).
    'hidden_columns' => [
        'password', 'new_password_key', 'new_email_key', 'new_email', 'ban_reason',
        'app_token', 'app_key', 'subscription_token', 'gcmID', 'last_ip',
        'member_email', 'member_phone',
    ],
];
