<?php
if (!isset($pageTitle)) {
    $pageTitle = 'Go Kantin';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="ie=edge">
  <meta name="theme-color" content="#F5C332">
  <link rel="shortcut icon" href="/img/ui/logo.ico" type="image/x-icon">
  <link rel="stylesheet" href="/css/plugins/font-awesome.min.css">
  <link rel="stylesheet" href="/css/plugins/bootstrap.min.css">
  <link rel="stylesheet" href="/css/plugins/swiper.min.css">
  <link rel="stylesheet" href="/css/plugins/datepicker.css">
  <link href="/css/plugins/mapbox-style.css" rel="stylesheet">
  <link rel="stylesheet" href="/css/plugins/fancybox.min.css">
  <link rel="stylesheet" href="/css/style.css?v=<?= filemtime(dirname(__DIR__, 2) . '/public/css/style.css') ?>">
  <title><?= gk_h($pageTitle) ?></title>
</head>
<body>
