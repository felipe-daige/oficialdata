<?php

// Executado apenas no container E2E de rede interna. Não altera phpunit.xml compartilhado.
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/bootstrap.php';
$config = file_get_contents(base_path('phpunit.xml'));
$config = str_replace('value="oficialdata_test"', 'value="oficialdata_admin_redesign_test"', $config);
$config = str_replace('bootstrap="vendor/autoload.php"', 'bootstrap="/var/www/html/vendor/autoload.php"', $config);
$config = str_replace('<directory>tests/', '<directory>/var/www/html/tests/', $config);
$config = str_replace('<include>\n            <directory>app</directory>', '<include>\n            <directory>/var/www/html/app</directory>', $config);
$config = str_replace('<php>', '<php><server name="DB_HOST" value="admin-db" force="true"/><server name="DB_USERNAME" value="postgres" force="true"/><server name="DB_PASSWORD" value="" force="true"/>', $config);
file_put_contents('/tmp/admin-pest.xml', $config);
echo "Pest: host=admin-db; database=oficialdata_admin_redesign_test; config=/tmp/admin-pest.xml\n";
