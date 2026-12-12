<?php
/**
 * Konfigurasi Utama Aplikasi MathTIK Edu LMS
 */

return [
    'name'        => 'MathTIK Edu LMS',
    'tagline'     => 'LMS Modern SMA Berbasis Mobile-First',
    'version'     => '1.0.0',
    'env'         => 'local', // 'local' | 'production'
    'debug'       => true,
    'timezone'    => 'Asia/Jakarta',
    'locale'      => 'id',

    // URL dasar akan terdeteksi otomatis jika kosong
    'base_url'    => '',

    'session'     => [
        'name'          => 'MATHTIK_SESSID',
        'lifetime'      => 7200, // 2 jam (detik)
        'cookie_secure' => false, // Set true di production HTTPS
        'samesite'      => 'Lax',
    ],

    'upload'      => [
        'max_size_mb'   => 10,
        'allowed_ext'   => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'webp', 'mp4'],
        'path'          => dirname(__DIR__) . '/public/assets/uploads',
    ],

    'ai'          => [
        'provider'      => 'gemini', // 'gemini' | 'openai'
        'api_key'       => '',
        'model'         => 'gemini-2.5-flash',
    ],
];
