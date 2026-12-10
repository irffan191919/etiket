<?php
/** Shared <head>. Expects $pageTitle (string). */
$appName = $GLOBALS['CONFIG']['app']['name'] ?? 'eTiket';
?><!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e(($pageTitle ?? 'Sign in') . ' · ' . $appName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= filemtime(__DIR__ . '/../../assets/css/app.css') ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="app-base" content="<?= e(app_base()) ?>">
</head>
