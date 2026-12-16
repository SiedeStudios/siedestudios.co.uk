<?php

/*
|--------------------------------------------------------------------------
| Site settings schema
|--------------------------------------------------------------------------
|
| Every editable setting in the admin panel is declared here. Values are
| stored in the `settings` table; these definitions supply the admin form
| layout, validation rules and defaults. Fields marked `public` are shared
| with every page, so never mark secrets as public.
|
*/

return [

    'admin_discord_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_DISCORD_IDS', ''))))),

    'currencies' => ['GBP', 'USD', 'EUR', 'CAD', 'AUD'],

    // File and photo shares. Files upload in pieces, so the limit is not tied to PHP's upload size.
    'shares' => [
        'max_file_mb' => (int) env('SHARE_MAX_FILE_MB', 2048),
        'chunk_kb' => 8192,
        // Shares that have used up their download limit are deleted this many days later, unless marked to keep.
        'delete_used_after_days' => (int) env('SHARE_DELETE_USED_AFTER_DAYS', 7),
        // Uploads are refused when the disk has less than this free.
        'min_free_mb' => (int) env('SHARE_MIN_FREE_MB', 1024),
        // The most space one file request can be allowed to take up.
        'request_max_total_mb' => 20480,
    ],

    'legal_entities' => ['Sole trader', 'Limited company', 'Partnership', 'LLP'],

    'jurisdictions' => ['England and Wales', 'Scotland', 'Northern Ireland'],

    'groups' => [

        'general' => [
            'label' => 'General',
            'description' => 'Identity and copy used across the public site.',
            'fields' => [
                'site_name' => ['type' => 'text', 'label' => 'Site name', 'default' => 'SiedeStudios', 'rules' => ['required', 'string', 'max:60'], 'public' => true],
                'site_tagline' => ['type' => 'text', 'label' => 'Tagline', 'default' => 'Web platforms & game systems, built to feel effortless.', 'rules' => ['nullable', 'string', 'max:140'], 'public' => true],
                'site_description' => ['type' => 'textarea', 'label' => 'Meta description', 'default' => 'SiedeStudios is an independent UK studio building Laravel web platforms, UI/UX and custom Garry\'s Mod / Lua systems.', 'rules' => ['nullable', 'string', 'max:300'], 'public' => true],
                'hero_intro' => ['type' => 'textarea', 'label' => 'Home hero intro', 'default' => 'An independent studio building web platforms, interfaces and game-server systems that hold up under real traffic and real players.', 'rules' => ['nullable', 'string', 'max:400'], 'public' => true],
                'is_available' => ['type' => 'toggle', 'label' => 'Taking new work', 'default' => '1', 'rules' => ['boolean'], 'public' => true],
                'availability' => ['type' => 'text', 'label' => 'Availability text', 'default' => 'Booking projects for Q1 2027', 'rules' => ['nullable', 'string', 'max:80'], 'public' => true],
                'location' => ['type' => 'text', 'label' => 'Location', 'default' => 'United Kingdom', 'rules' => ['nullable', 'string', 'max:80'], 'public' => true],
                'seasonal_effects' => ['type' => 'toggle', 'label' => 'Seasonal effects', 'default' => '1', 'rules' => ['boolean'], 'public' => true, 'help' => 'Snow in December, embers at Halloween, fireworks for Bonfire Night and New Year.'],
                'founded_year' => ['type' => 'text', 'label' => 'Founded', 'default' => '2020', 'rules' => ['nullable', 'string', 'max:10'], 'public' => true],
            ],
        ],

        'branding' => [
            'label' => 'Branding',
            'description' => 'Logo, favicon and social preview image. Leave the logo empty to use the built-in SiedeStudios mark.',
            'fields' => [
                'logo' => ['type' => 'image', 'label' => 'Site logo', 'default' => null, 'rules' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'], 'public' => true, 'help' => 'Wide logo for the header. SVG or PNG recommended.'],
                'favicon' => ['type' => 'image', 'label' => 'Favicon', 'default' => null, 'rules' => ['nullable', 'file', 'mimes:png,ico,svg', 'max:512'], 'public' => true, 'help' => 'Square PNG, ICO or SVG.'],
                'og_image' => ['type' => 'image', 'label' => 'Social share image', 'default' => null, 'rules' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096'], 'public' => true, 'help' => '1200×630 works best.'],
                'accent_color' => ['type' => 'color', 'label' => 'Accent colour', 'default' => '#DC143C', 'rules' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'public' => true],
            ],
        ],

        'contact' => [
            'label' => 'Contact & social',
            'description' => 'Where people can reach you.',
            'fields' => [
                'contact_email' => ['type' => 'email', 'label' => 'Contact email', 'default' => 'hello@siedestudios.co.uk', 'rules' => ['nullable', 'email', 'max:120'], 'public' => true],
                'response_time' => ['type' => 'text', 'label' => 'Response time', 'default' => 'Usually replies within 24 hours', 'rules' => ['nullable', 'string', 'max:80'], 'public' => true],
                'discord_invite' => ['type' => 'url', 'label' => 'Discord invite URL', 'default' => null, 'rules' => ['nullable', 'url', 'max:200'], 'public' => true],
                'discord_handle' => ['type' => 'text', 'label' => 'Discord username', 'default' => null, 'rules' => ['nullable', 'string', 'max:60'], 'public' => true],
                'github_url' => ['type' => 'url', 'label' => 'GitHub URL', 'default' => null, 'rules' => ['nullable', 'url', 'max:200'], 'public' => true],
                'gmodstore_url' => ['type' => 'url', 'label' => 'GmodStore URL', 'default' => null, 'rules' => ['nullable', 'url', 'max:200'], 'public' => true],
                'twitter_url' => ['type' => 'url', 'label' => 'X / Twitter URL', 'default' => null, 'rules' => ['nullable', 'url', 'max:200'], 'public' => true],
                'youtube_url' => ['type' => 'url', 'label' => 'YouTube URL', 'default' => null, 'rules' => ['nullable', 'url', 'max:200'], 'public' => true],
            ],
        ],

        'payments' => [
            'label' => 'Payments',
            'description' => 'PayPal Standard checkout with IPN verification, for invoices and the Fields of Sorrow production fund.',
            'fields' => [
                'paypal_email' => ['type' => 'email', 'label' => 'PayPal email', 'default' => null, 'rules' => ['nullable', 'email', 'max:120'], 'help' => 'The primary email of the PayPal account that receives the money. A normal or a Business account both work. Payments are only accepted when PayPal reports this address as the receiver.'],
                'paypal_sandbox' => ['type' => 'toggle', 'label' => 'Sandbox mode', 'default' => '0', 'rules' => ['boolean'], 'help' => 'Use PayPal sandbox for checkout and IPN verification. While this is on, the PayPal email above must be a sandbox account from developer.paypal.com: the sandbox does not know your real PayPal email and holds payments sent to it.'],
                'currency' => ['type' => 'select', 'label' => 'Default currency', 'default' => 'GBP', 'options' => 'currencies', 'rules' => ['required', 'string', 'size:3'], 'public' => true],
                'invoice_prefix' => ['type' => 'text', 'label' => 'Invoice prefix', 'default' => 'SS', 'rules' => ['required', 'alpha_num', 'max:6']],
                'business_name' => ['type' => 'text', 'label' => 'Business name on invoices', 'default' => 'SiedeStudios', 'rules' => ['nullable', 'string', 'max:120']],
                'business_address' => ['type' => 'textarea', 'label' => 'Business address', 'default' => null, 'rules' => ['nullable', 'string', 'max:300'], 'public' => true, 'help' => 'Also shown on the privacy policy and terms — UK law requires a geographic address.'],
                'invoice_footer' => ['type' => 'textarea', 'label' => 'Invoice footer note', 'default' => 'Thank you for your business.', 'rules' => ['nullable', 'string', 'max:300']],
            ],
        ],

        'fields_of_sorrow' => [
            'label' => 'Fields of Sorrow',
            'description' => 'The game page at /fields-of-sorrow, its production fund and playtest sign-ups. Donations are taken through the PayPal account under Payments, in the default currency.',
            'fields' => [
                'fos_fund_open' => ['type' => 'toggle', 'label' => 'Production fund open', 'default' => '1', 'rules' => ['boolean'], 'help' => 'Turn off to pause donations. The fund also stays closed until a PayPal email is set under Payments.'],
                'fos_presets' => ['type' => 'text', 'label' => 'Preset amounts', 'default' => '5, 10, 25, 50', 'rules' => ['required', 'string', 'max:60', 'regex:/^\s*\d{1,5}(\s*,\s*\d{1,5}){0,5}\s*$/'], 'help' => 'Whole amounts, comma separated. Up to six.'],
                'fos_min' => ['type' => 'text', 'label' => 'Smallest donation', 'default' => '1', 'rules' => ['required', 'integer', 'min:1', 'max:99999']],
                'fos_max' => ['type' => 'text', 'label' => 'Largest donation', 'default' => '2500', 'rules' => ['required', 'integer', 'gte:fos_min', 'max:99999']],
                'fos_goal' => ['type' => 'text', 'label' => 'Funding target', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:99999999'], 'help' => 'Shows progress towards this amount. Leave empty to show only the amount raised.'],
                'fos_show_supporters' => ['type' => 'toggle', 'label' => 'Show the supporters list', 'default' => '1', 'rules' => ['boolean'], 'help' => 'Lists the names of supporters who asked to be shown.'],
                'fos_playtest_open' => ['type' => 'toggle', 'label' => 'Playtest sign-ups open', 'default' => '1', 'rules' => ['boolean'], 'help' => 'Shows the sign-up form on the page. People give their name, email and Discord username and must agree to the playtest terms.'],
            ],
        ],

        'gmodstore' => [
            'label' => 'GmodStore',
            'description' => 'Show your GmodStore products with live prices, ratings and sales. Products refresh every hour.',
            'fields' => [
                'gmodstore_api_key' => ['type' => 'secret', 'label' => 'API key', 'default' => null, 'rules' => ['nullable', 'string', 'max:500'], 'help' => 'GmodStore → Settings → API keys. Scopes: products:read, product-reviews:read, and product-purchases:read for sales counts.'],
                'gmodstore_team_id' => ['type' => 'text', 'label' => 'Team ID', 'default' => null, 'rules' => ['nullable', 'uuid'], 'help' => 'Optional. Every product your team sells is imported automatically.'],
                'gmodstore_show_sales' => ['type' => 'toggle', 'label' => 'Show sales counts', 'default' => '1', 'rules' => ['boolean']],
                'store_heading' => ['type' => 'text', 'label' => 'Store page heading', 'default' => 'Addons for your server', 'rules' => ['nullable', 'string', 'max:80'], 'public' => true],
            ],
        ],

        'legal' => [
            'label' => 'Legal & business',
            'description' => 'Used on the privacy policy, terms and footer. UK law requires your business name, a geographic address and an email address to be easy to find.',
            'fields' => [
                'legal_name' => ['type' => 'text', 'label' => 'Legal name', 'default' => null, 'rules' => ['nullable', 'string', 'max:120'], 'public' => true, 'help' => 'Your full name if you\'re a sole trader, or the registered company name.'],
                'legal_entity' => ['type' => 'select', 'label' => 'Business type', 'default' => 'Sole trader', 'options' => 'legal_entities', 'rules' => ['required', 'string', 'max:40'], 'public' => true],
                'company_number' => ['type' => 'text', 'label' => 'Company number', 'default' => null, 'rules' => ['nullable', 'string', 'max:20'], 'public' => true, 'help' => 'Limited companies and LLPs only.'],
                'vat_number' => ['type' => 'text', 'label' => 'VAT number', 'default' => null, 'rules' => ['nullable', 'string', 'max:20'], 'public' => true, 'help' => 'Only if you\'re VAT registered.'],
                'ico_number' => ['type' => 'text', 'label' => 'ICO registration number', 'default' => null, 'rules' => ['nullable', 'string', 'max:20'], 'public' => true, 'help' => 'From paying the ICO data protection fee (ico.org.uk/fee) — most businesses handling client data need to.'],
                'privacy_email' => ['type' => 'email', 'label' => 'Privacy contact email', 'default' => null, 'rules' => ['nullable', 'email', 'max:120'], 'public' => true, 'help' => 'Where people send data requests. Defaults to your contact email.'],
                'hosting_provider' => ['type' => 'text', 'label' => 'Hosting provider', 'default' => 'Hetzner Online GmbH (Germany)', 'rules' => ['nullable', 'string', 'max:120'], 'public' => true],
                'legal_jurisdiction' => ['type' => 'select', 'label' => 'Governing law', 'default' => 'England and Wales', 'options' => 'jurisdictions', 'rules' => ['required', 'string', 'max:40'], 'public' => true],
                'legal_updated' => ['type' => 'text', 'label' => 'Policies last updated', 'default' => '30 November 2026', 'rules' => ['nullable', 'string', 'max:40'], 'public' => true, 'help' => 'Change this whenever you edit how you handle data.'],
            ],
        ],

        'notifications' => [
            'label' => 'Notifications',
            'description' => 'Post alerts to a Discord channel via webhook.',
            'fields' => [
                'discord_webhook_url' => ['type' => 'url', 'label' => 'Discord webhook URL', 'default' => null, 'rules' => ['nullable', 'url', 'starts_with:https://discord.com/api/webhooks/,https://discordapp.com/api/webhooks/', 'max:300']],
                'notify_messages' => ['type' => 'toggle', 'label' => 'New contact messages', 'default' => '1', 'rules' => ['boolean']],
                'notify_payments' => ['type' => 'toggle', 'label' => 'Invoice payments and donations', 'default' => '1', 'rules' => ['boolean']],
                'notify_testimonials' => ['type' => 'toggle', 'label' => 'Testimonial submissions', 'default' => '1', 'rules' => ['boolean']],
                'notify_monitors' => ['type' => 'toggle', 'label' => 'Status page: sites going down or recovering', 'default' => '1', 'rules' => ['boolean']],
                'notify_portal' => ['type' => 'toggle', 'label' => 'Client portal: uploads and sign-ups', 'default' => '1', 'rules' => ['boolean']],
                'notify_playtest' => ['type' => 'toggle', 'label' => 'Fields of Sorrow playtest sign-ups', 'default' => '1', 'rules' => ['boolean']],
                'notify_file_requests' => ['type' => 'toggle', 'label' => 'File requests: files received', 'default' => '1', 'rules' => ['boolean']],
            ],
        ],

        'access' => [
            'label' => 'Access',
            'description' => 'Discord accounts allowed into this panel, in addition to ADMIN_DISCORD_IDS in .env.',
            'fields' => [
                'admin_discord_ids' => ['type' => 'textarea', 'label' => 'Admin Discord user IDs', 'default' => null, 'rules' => ['nullable', 'string', 'max:1000', 'regex:/^[\d,\s]*$/'], 'help' => 'One numeric Discord user ID per line (or comma separated).'],
            ],
        ],

        'seo' => [
            'label' => 'SEO & analytics',
            'description' => 'Search and tracking.',
            'fields' => [
                'meta_keywords' => ['type' => 'text', 'label' => 'Meta keywords', 'default' => 'laravel developer, garry\'s mod, gmod addons, lua, ui design, web development uk', 'rules' => ['nullable', 'string', 'max:300'], 'public' => true],
                'google_analytics_id' => ['type' => 'text', 'label' => 'Google Analytics ID', 'default' => null, 'rules' => ['nullable', 'string', 'max:30', 'regex:/^G-[A-Z0-9]+$/'], 'public' => true],
            ],
        ],

    ],

];
