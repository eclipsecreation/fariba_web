<?php
use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;
$autoloader = require __DIR__ . '/autoload.php';
$request = Request::createFromGlobals();
$kernel = DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->preHandle($request);
$ext = \Drupal::config('core.extension')->get('module');
echo 'core.extension a paragraphs: ' . var_export(isset($ext['paragraphs']), TRUE) . PHP_EOL;
echo 'core.extension a media: ' . var_export(isset($ext['media']), TRUE) . PHP_EOL;
$raw = \Drupal::database()->query("SELECT data FROM {config} WHERE name = 'core.extension'")->fetchField();
$data = unserialize($raw);
echo 'DB brute a paragraphs: ' . var_export(isset($data['module']['paragraphs']), TRUE) . PHP_EOL;
echo 'container class: ' . get_class(\Drupal::getContainer()) . PHP_EOL;
