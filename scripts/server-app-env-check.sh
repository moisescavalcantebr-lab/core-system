#!/bin/sh
set -eu

php -r '
$config = require "/var/www/html/env/env.production.php";
echo json_encode([
    "core_database_configured" => !empty($config["db"]["name"]),
    "provisioner_configured" => !empty($config["project_provisioner"]["user"]),
    "legacy_project_account_configured" => !empty($config["project_db"]["user"]),
]) . PHP_EOL;
'

