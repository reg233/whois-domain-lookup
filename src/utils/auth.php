<?php

declare(strict_types=1);

function isAuthenticated(): bool
{
  if (SITE_PASSWORD === '') {
    return true;
  }

  $hashedPassword = hash('sha256', SITE_PASSWORD);

  return (
    ($_SERVER['HTTP_AUTHORIZATION'] ?? null) === "Bearer $hashedPassword" ||
    ($_COOKIE['password'] ?? null) === $hashedPassword
  );
}

function setAuthCookie(): void
{
  if (SITE_PASSWORD === '') {
    return;
  }

  setcookie('password', hash('sha256', SITE_PASSWORD), [
    'expires' => strtotime('+1 year'),
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
}

function getSafeRedirect(string $redirect): string
{
  return $redirect && str_starts_with($redirect, '/') && !str_starts_with($redirect, '//')
    ? $redirect
    : '/';
}
