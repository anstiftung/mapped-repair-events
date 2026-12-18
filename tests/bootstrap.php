<?php
declare(strict_types=1);
/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
use Cake\Cache\Engine\ArrayEngine;
use Cake\Core\Configure;
use Cake\Database\Schema\CachedCollection;
use Cake\Database\Schema\Collection;
use Cake\Datasource\ConnectionManager;
use Migrations\Migrations;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/config/bootstrap.php';

use Cake\TestSuite\Fixture\SchemaLoader;
$schemLoader = new SchemaLoader();
$schemLoader->loadSqlFiles(dirname(__DIR__) . '/config/sql/init/database.sql', 'test', true, true);
$schemLoader->loadSqlFiles(dirname(__DIR__) . '/config/sql/init/cake_migrations.sql', 'test', false);

// 1) run migrations
$migrations = new Migrations();
$migrations->migrate(['connection' => 'test', 'plugin' => 'Queue']);
$migrations->migrate(['connection' => 'test']);

// Cache::disable() (debug mode) also disables the _cake_model_ cache and the table locator is cleared after every test,
// so the schema of every table would be reflected again in every test. The schema does not change after the migrations
// above, so keep it in memory for the whole run.
$schemaCache = new ArrayEngine();
$schemaCache->init();
/** @var \Cake\Database\Connection $testConnection */
$testConnection = ConnectionManager::get('test');
$testConnection->setSchemaCollection(new CachedCollection(new Collection($testConnection), 'test', $schemaCache));

$_SERVER['PHP_SELF'] = '/';

Configure::write('AppConfig.adminUserUid', 8);
Configure::write('AppConfig.fundingsEndDateNTime', '2050-02-24 23:59:59');
