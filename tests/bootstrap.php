<?php

declare(strict_types=1);

$_ENV['APP_ENV'] = 'testing';
$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_SQLITE_PATH'] = ':memory:';
$_ENV['APP_ENCRYPTION_KEY'] = 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_SQLITE_PATH=:memory:');
putenv('APP_ENCRYPTION_KEY=base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=');

require_once dirname(__DIR__) . '/app/autoload.php';
require_once dirname(__DIR__) . '/database/seeders/DatabaseSeeder.php';
