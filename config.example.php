<?php
declare(strict_types=1);

/**
 * Timo Admin Panel - Configuration Template
 *
 * Do NOT commit your live config.php file.
 * On first upload to cPanel / DirectAdmin, visit /timo-admin/install.php
 * to generate config.php interactively, or copy this file to config.php
 * and fill in your credentials manually.
 */
return [
    // MySQL (Shared Hosting Panel DB for admins, sessions, audit logs, settings)
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',

    // Supabase (Bot users & auto_replies database)
    'supabase_url' => '',
    'supabase_service_key' => '',

    // Telegram Bot Configuration
    'telegram_bot_token' => '',
    'video_channel' => '@timovid',
    'video_message_id' => 2,
    'results_channel_link' => '',
    'admin_telegram_ids' => '',

    // Panel Preferences
    'panel_title' => 'Timo Bot Admin',
    'timezone' => 'Asia/Tehran',
];
