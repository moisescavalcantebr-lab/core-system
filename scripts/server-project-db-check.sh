#!/bin/sh
set -eu

# Read-only diagnosis; no fixed-name permission-test database is modified.
php /var/www/html/app/console/audit_core_access.php
