<?php

return [

    /*
    | Email addresses allowed into the Filament admin panel (comma separated in ADMIN_EMAILS).
    | Leave empty to deny everyone. Never commit real values; set them in .env.
    */
    'admin_emails' => array_values(array_filter(array_map(
        fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', ''))
    ))),

    /*
    | Require administrators to set up app-based two-factor authentication (TOTP).
    | Secure default is true. Tests turn it off in phpunit.xml.
    */
    'require_admin_mfa' => (bool) env('ADMIN_REQUIRE_MFA', true),

    /*
    | Optional Cloudflare Turnstile spam check for the contact form. Off by default.
    | When enabled, the form must send a valid cf-turnstile-response token, and a failed
    | or unreachable check rejects the submission.
    */
    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', false),
        'secret' => env('TURNSTILE_SECRET'),
    ],

    /*
    | Publishing pipeline (docs/adr/0002-publishing-workflow.md).
    | Each build goes into its own folder under <root>/releases. Only after the build is verified is the
    | <root>/current link switched to it in one step, so visitors never see a half-built site, and a failed
    | build leaves the previous version live.
    */
    'publishing' => [
        // Rebuild automatically when published content changes (debounced). Off by default so local work stays quiet.
        'auto_rebuild' => (bool) env('SITE_AUTO_REBUILD', false),
        'debounce_seconds' => (int) env('SITE_REBUILD_DEBOUNCE', 60),
        'root' => env('SITE_ROOT', storage_path('app/site')),
        'frontend_path' => env('SITE_FRONTEND_PATH', base_path('../frontend')),
        'build_command' => env('SITE_BUILD_COMMAND', 'npm run build'),
        'build_timeout' => (int) env('SITE_BUILD_TIMEOUT', 900),
        // Where the build reads content. Defaults to APP_URL plus /api/v1.
        'api_base_url' => env('SITE_BUILD_API_URL'),
        'site_url' => env('SITE_URL', env('APP_URL')),
        'keep_releases' => (int) env('SITE_KEEP_RELEASES', 5),
    ],

];
