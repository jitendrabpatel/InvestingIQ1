<?php

/*
 * Settings an admin can change in Admin > System Settings instead of editing .env on the server.
 *
 * Saved values live in the `setting_groups` and `settings` tables and replace the matching .env value
 * when the app starts each request; a field left empty falls back to .env again. Secrets are stored
 * encrypted with APP_KEY and are never shown back. To make another .env value editable, add a field
 * here (no new table or migration is needed).
 *
 * Deliberately not here, because the app needs them before it can read the database, or changing them
 * from a web page could lock everyone out: APP_KEY, APP_ENV, APP_DEBUG, APP_URL, the DB_* connection,
 * session, cache, queue and Redis settings.
 *
 * Field types: text, secret, email, number, url, select (needs options), emails (comma-separated list),
 * textarea, date. A number may set min and max, and a multiplier when the config value is in a smaller
 * unit than the one typed in the form (MB typed, bytes used).
 */
return [
    'groups' => [
        'mail' => [
            'name' => 'Email (SMTP)',
            'description' => 'How the site sends sign-up codes, receipts and support emails. For Gmail use host smtp.gmail.com, port 587, scheme smtp and a 16-character App Password (no spaces).',
            'fields' => [
                'mailer' => ['label' => 'Sending method', 'config' => 'mail.default', 'env' => 'MAIL_MAILER', 'type' => 'select', 'options' => ['smtp' => 'SMTP: send real emails', 'log' => 'Log only: write emails to the log file']],
                'host' => ['label' => 'SMTP host', 'config' => 'mail.mailers.smtp.host', 'env' => 'MAIL_HOST', 'type' => 'text'],
                'port' => ['label' => 'Port', 'config' => 'mail.mailers.smtp.port', 'env' => 'MAIL_PORT', 'type' => 'number'],
                'scheme' => ['label' => 'Scheme', 'config' => 'mail.mailers.smtp.scheme', 'env' => 'MAIL_SCHEME', 'type' => 'select', 'options' => ['smtp' => 'smtp (STARTTLS, port 587)', 'smtps' => 'smtps (SSL, port 465)']],
                'username' => ['label' => 'Username', 'config' => 'mail.mailers.smtp.username', 'env' => 'MAIL_USERNAME', 'type' => 'text'],
                'password' => ['label' => 'Password / App Password', 'config' => 'mail.mailers.smtp.password', 'env' => 'MAIL_PASSWORD', 'type' => 'secret'],
                'from_address' => ['label' => 'From address', 'config' => 'mail.from.address', 'env' => 'MAIL_FROM_ADDRESS', 'type' => 'email'],
                'from_name' => ['label' => 'From name', 'config' => 'mail.from.name', 'env' => 'MAIL_FROM_NAME', 'type' => 'text'],
            ],
        ],

        'support' => [
            'name' => 'Customer support',
            'description' => 'Where Contact Us complaints and customer follow-ups are emailed. The same list is editable in Admin > Support Desk.',
            'fields' => [
                'notification_emails' => ['label' => 'Send complaints to', 'config' => 'support.notification_emails', 'env' => 'SUPPORT_NOTIFICATION_EMAILS', 'type' => 'emails', 'help' => 'One or more addresses, separated by commas.'],
            ],
        ],

        'ai' => [
            'name' => 'AI services',
            'description' => 'Groq and Google Gemini keys used for news sentiment and research reports.',
            'fields' => [
                'groq_key' => ['label' => 'Groq API key', 'config' => 'services.groq.key', 'env' => 'GROQ_API_KEY', 'type' => 'secret'],
                'groq_model' => ['label' => 'Groq model', 'config' => 'services.groq.model', 'env' => 'GROQ_MODEL', 'type' => 'text'],
                'groq_research_model' => ['label' => 'Groq research model', 'config' => 'services.groq.research_model', 'env' => 'GROQ_RESEARCH_MODEL', 'type' => 'text'],
                'groq_reasoning_effort' => ['label' => 'Groq reasoning effort', 'config' => 'services.groq.reasoning_effort', 'env' => 'GROQ_REASONING_EFFORT', 'type' => 'select', 'options' => ['low' => 'low', 'medium' => 'medium', 'high' => 'high']],
                'gemini_key' => ['label' => 'Gemini API key', 'config' => 'services.gemini.key', 'env' => 'GEMINI_API_KEY', 'type' => 'secret'],
                'gemini_model' => ['label' => 'Gemini model', 'config' => 'services.gemini.model', 'env' => 'GEMINI_MODEL', 'type' => 'text'],
            ],
        ],

        'google' => [
            'name' => 'Google sign-in',
            'description' => 'OAuth client from Google Cloud Console. Register the redirect URL {APP_URL}/auth/google/callback there.',
            'fields' => [
                'client_id' => ['label' => 'Client ID', 'config' => 'services.google.client_id', 'env' => 'GOOGLE_CLIENT_ID', 'type' => 'text'],
                'client_secret' => ['label' => 'Client secret', 'config' => 'services.google.client_secret', 'env' => 'GOOGLE_CLIENT_SECRET', 'type' => 'secret'],
            ],
        ],

        'sms' => [
            'name' => 'SMS',
            'description' => 'Text-message codes. Indian numbers need a DLT-registered sender and template with your provider first.',
            'fields' => [
                'driver' => ['label' => 'SMS service', 'config' => 'sms.driver', 'env' => 'SMS_DRIVER', 'type' => 'select', 'options' => ['log' => 'Off (write texts to the log file)', 'twilio' => 'Twilio']],
                'twilio_sid' => ['label' => 'Twilio account SID', 'config' => 'sms.twilio.sid', 'env' => 'TWILIO_SID', 'type' => 'text'],
                'twilio_token' => ['label' => 'Twilio auth token', 'config' => 'sms.twilio.token', 'env' => 'TWILIO_AUTH_TOKEN', 'type' => 'secret'],
                'twilio_from' => ['label' => 'Twilio sender number', 'config' => 'sms.twilio.from', 'env' => 'TWILIO_FROM', 'type' => 'text'],
            ],
        ],

        'billing' => [
            'name' => 'Invoice details',
            'description' => 'Seller details printed on GST invoices and receipts. Razorpay keys are managed in Admin > Payments.',
            'fields' => [
                'seller_name' => ['label' => 'Business name', 'config' => 'billing.seller.name', 'env' => 'BILLING_SELLER_NAME', 'type' => 'text'],
                'seller_address' => ['label' => 'Business address', 'config' => 'billing.seller.address', 'env' => 'BILLING_SELLER_ADDRESS', 'type' => 'textarea'],
                'seller_gstin' => ['label' => 'GSTIN', 'config' => 'billing.seller.gstin', 'env' => 'BILLING_SELLER_GSTIN', 'type' => 'text'],
                'seller_email' => ['label' => 'Billing email', 'config' => 'billing.seller.email', 'env' => 'BILLING_SELLER_EMAIL', 'type' => 'email'],
                'sac_code' => ['label' => 'SAC code', 'config' => 'billing.seller.sac_code', 'env' => 'BILLING_SAC_CODE', 'type' => 'text'],
                'invoice_prefix' => ['label' => 'Invoice number prefix', 'config' => 'billing.invoice_prefix', 'env' => 'BILLING_INVOICE_PREFIX', 'type' => 'text'],
            ],
        ],

        'compliance' => [
            'name' => 'SEBI compliance',
            'description' => 'Registered mode shows recommendations with the mandatory disclosures, and only takes effect once a registration number is filled in.',
            'fields' => [
                'mode' => ['label' => 'Mode', 'config' => 'compliance.mode', 'env' => 'COMPLIANCE_MODE', 'type' => 'select', 'options' => ['analytics' => 'Analytics platform (not registered)', 'registered' => 'SEBI-registered Research Analyst']],
                'ra_name' => ['label' => 'Research Analyst name', 'config' => 'compliance.research_analyst.name', 'env' => 'RA_NAME', 'type' => 'text'],
                'ra_registration_number' => ['label' => 'Registration number', 'config' => 'compliance.research_analyst.registration_number', 'env' => 'RA_REGISTRATION_NUMBER', 'type' => 'text'],
                'ra_bse_enlistment_number' => ['label' => 'BSE enlistment number', 'config' => 'compliance.research_analyst.bse_enlistment_number', 'env' => 'RA_BSE_ENLISTMENT_NUMBER', 'type' => 'text'],
                'ra_registration_valid_until' => ['label' => 'Registration valid until', 'config' => 'compliance.research_analyst.registration_valid_until', 'env' => 'RA_REGISTRATION_VALID_UNTIL', 'type' => 'date'],
                'ra_address' => ['label' => 'Address', 'config' => 'compliance.research_analyst.address', 'env' => 'RA_ADDRESS', 'type' => 'textarea'],
                'officer_name' => ['label' => 'Compliance officer name', 'config' => 'compliance.research_analyst.compliance_officer.name', 'env' => 'RA_COMPLIANCE_OFFICER_NAME', 'type' => 'text'],
                'officer_email' => ['label' => 'Compliance officer email', 'config' => 'compliance.research_analyst.compliance_officer.email', 'env' => 'RA_COMPLIANCE_OFFICER_EMAIL', 'type' => 'email'],
                'officer_phone' => ['label' => 'Compliance officer phone', 'config' => 'compliance.research_analyst.compliance_officer.phone', 'env' => 'RA_COMPLIANCE_OFFICER_PHONE', 'type' => 'text'],
                'grievance_email' => ['label' => 'Grievance email', 'config' => 'compliance.research_analyst.grievance_email', 'env' => 'RA_GRIEVANCE_EMAIL', 'type' => 'email'],
            ],
        ],

        'imports' => [
            'name' => 'Data imports',
            'description' => 'Limits for CSV uploads in Admin > Data Imports. A change applies to new uploads; a running queue worker picks it up when it restarts (within a minute with cron).',
            'fields' => [
                'chunk_bytes' => ['label' => 'Upload piece size (MB)', 'config' => 'imports.chunk_bytes', 'env' => 'IMPORT_CHUNK_BYTES', 'type' => 'number', 'multiplier' => 1048576, 'min' => 1, 'max' => 50, 'help' => 'Lowered automatically to what PHP accepts.'],
                'max_file_bytes' => ['label' => 'Largest file allowed (MB)', 'config' => 'imports.max_file_bytes', 'env' => 'IMPORT_MAX_FILE_BYTES', 'type' => 'number', 'multiplier' => 1048576, 'min' => 1, 'max' => 10240, 'help' => '1024 MB = 1 GB.'],
                'batch_rows' => ['label' => 'Rows written per step', 'config' => 'imports.batch_rows', 'env' => 'IMPORT_BATCH_ROWS', 'type' => 'number', 'min' => 100, 'max' => 2000, 'help' => 'Lower it if imports fail with a max_allowed_packet or time-out error.'],
            ],
        ],

        'brokers' => [
            'name' => 'Broker apps',
            'description' => 'Developer app keys for broker portfolio sync. Each broker also needs the redirect URL registered in its developer console.',
            'fields' => [
                'zerodha_api_key' => ['label' => 'Zerodha API key', 'config' => 'brokers.providers.zerodha.api_key', 'env' => 'ZERODHA_API_KEY', 'type' => 'text'],
                'zerodha_api_secret' => ['label' => 'Zerodha API secret', 'config' => 'brokers.providers.zerodha.api_secret', 'env' => 'ZERODHA_API_SECRET', 'type' => 'secret'],
                'upstox_client_id' => ['label' => 'Upstox client ID', 'config' => 'brokers.providers.upstox.client_id', 'env' => 'UPSTOX_CLIENT_ID', 'type' => 'text'],
                'upstox_client_secret' => ['label' => 'Upstox client secret', 'config' => 'brokers.providers.upstox.client_secret', 'env' => 'UPSTOX_CLIENT_SECRET', 'type' => 'secret'],
                'fyers_app_id' => ['label' => 'Fyers app ID', 'config' => 'brokers.providers.fyers.app_id', 'env' => 'FYERS_APP_ID', 'type' => 'text'],
                'fyers_app_secret' => ['label' => 'Fyers app secret', 'config' => 'brokers.providers.fyers.app_secret', 'env' => 'FYERS_APP_SECRET', 'type' => 'secret'],
                'angelone_api_key' => ['label' => 'Angel One publisher key', 'config' => 'brokers.providers.angelone.api_key', 'env' => 'ANGELONE_API_KEY', 'type' => 'secret'],
                'angelone_admin_source' => [
                    'label' => 'Angel One admin login and history',
                    'config' => 'brokers.providers.angelone.admin_source',
                    'env' => 'ANGEL_ADMIN_SOURCE',
                    'type' => 'select',
                    'options' => ['auto' => 'Auto · prefer complete ANGEL_* settings', 'environment' => 'Only ANGEL_* from .env', 'custom' => 'Custom admin credentials below'],
                ],
                'angelone_client_public_ip' => ['label' => 'Angel One: this server\'s public IP', 'config' => 'brokers.providers.angelone.client_public_ip', 'env' => 'ANGELONE_CLIENT_PUBLIC_IP', 'type' => 'text', 'help' => 'Verify the live server’s outbound IP with the host.'],
                'angelone_direct_api_key' => ['label' => 'Angel One custom admin: API key', 'config' => 'brokers.providers.angelone.direct.api_key', 'env' => 'ANGELONE_DIRECT_API_KEY', 'type' => 'secret', 'help' => 'Use the market data key from ANGEL_API_KEY.'],
                'angelone_client_code' => ['label' => 'Angel One custom admin: client code', 'config' => 'brokers.providers.angelone.direct.client_code', 'env' => 'ANGELONE_CLIENT_CODE', 'type' => 'text', 'help' => 'Use ANGEL_CLIENT_ID.'],
                'angelone_pin' => ['label' => 'Angel One custom admin: PIN', 'config' => 'brokers.providers.angelone.direct.pin', 'env' => 'ANGELONE_PIN', 'type' => 'secret', 'help' => 'Use ANGEL_MPIN.'],
                'angelone_totp_secret' => ['label' => 'Angel One custom admin: TOTP secret', 'config' => 'brokers.providers.angelone.direct.totp_secret', 'env' => 'ANGELONE_TOTP_SECRET', 'type' => 'secret', 'help' => 'Use the ANGEL_TOTP_SECRET setup key. The six-digit login code expires.'],
                'dhan_partner_id' => ['label' => 'Dhan partner ID', 'config' => 'brokers.providers.dhan.partner_id', 'env' => 'DHAN_PARTNER_ID', 'type' => 'text'],
                'dhan_partner_secret' => ['label' => 'Dhan partner secret', 'config' => 'brokers.providers.dhan.partner_secret', 'env' => 'DHAN_PARTNER_SECRET', 'type' => 'secret'],
            ],
        ],
    ],
];
