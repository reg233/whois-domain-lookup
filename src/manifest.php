<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/utils/asset.php';
require_once __DIR__ . '/utils/url.php';

$domain = trim($_GET['domain'] ?? '');

$query = parseRequestUrl()['query'];
$id = $query ? "/?$query" : '/';

$manifest = [
  'short_name' => $domain ?: SITE_SHORT_TITLE,
  'name' => $domain ? "$domain | " . SITE_TITLE : SITE_TITLE,
  'icons' => [
    [
      'src' => asset('/public/images/manifest-icon-192.maskable.png'),
      'sizes' => '192x192',
      'type' => 'image/png',
      'purpose' => 'any',
    ],
    [
      'src' => asset('/public/images/manifest-icon-192.maskable.png'),
      'sizes' => '192x192',
      'type' => 'image/png',
      'purpose' => 'maskable',
    ],
    [
      'src' => asset('/public/images/manifest-icon-512.maskable.png'),
      'sizes' => '512x512',
      'type' => 'image/png',
      'purpose' => 'any',
    ],
    [
      'src' => asset('/public/images/manifest-icon-512.maskable.png'),
      'sizes' => '512x512',
      'type' => 'image/png',
      'purpose' => 'maskable',
    ],
  ],
  'id' => $id,
  'start_url' => $id,
  'display' => 'standalone',
  'scope' => '/',
  'description' => SITE_DESCRIPTION,
  'screenshots' => [
    [
      'src' => asset('/public/images/manifest-screenshot-narrow.png'),
      'sizes' => '1320x2868',
      'type' => 'image/png',
      'form_factor' => 'narrow',
    ],
    [
      'src' => asset('/public/images/manifest-screenshot-narrow-dark.png'),
      'sizes' => '1320x2868',
      'type' => 'image/png',
      'form_factor' => 'narrow',
    ],
    [
      'src' => asset('/public/images/manifest-screenshot-wide.png'),
      'sizes' => '2752x2064',
      'type' => 'image/png',
      'form_factor' => 'wide',
    ],
    [
      'src' => asset('/public/images/manifest-screenshot-wide-dark.png'),
      'sizes' => '2752x2064',
      'type' => 'image/png',
      'form_factor' => 'wide',
    ],
  ],
];

header('Content-Type: application/json');
echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
