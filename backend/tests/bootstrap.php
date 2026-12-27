<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// Les tests s'exécutent toujours en environnement de test, même dans le conteneur de développement.
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
putenv('APP_ENV=test');

// Utiliser une base dédiée aux tests dérivée de la base configurée (carte_pointage -> carte_pointage_test).
$databaseUrl = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL');
if (is_string($databaseUrl) && preg_match('#^([a-z][a-z0-9+.-]*://[^/?]*/)([^?]+)#i', $databaseUrl, $matches)) {
    $databaseName = $matches[2];
    if (!str_ends_with($databaseName, '_test')) {
        $testDatabaseUrl = $matches[1].$databaseName.'_test'.substr($databaseUrl, strlen($matches[0]));
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = $testDatabaseUrl;
        putenv('DATABASE_URL='.$testDatabaseUrl);
    }
}

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
