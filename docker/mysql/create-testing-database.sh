#!/usr/bin/env bash
# Creates the testing database (<DB_DATABASE>_testing) and grants the app user
# access to it. The MySQL image runs this once, when the data volume is empty.
# No "set -e" here: the entrypoint may source this file instead of executing it.

MYSQL_PWD="${MYSQL_ROOT_PASSWORD}" mysql --user=root <<EOSQL
CREATE DATABASE IF NOT EXISTS \`${MYSQL_DATABASE}_testing\`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}_testing\`.* TO '${MYSQL_USER}'@'%';
EOSQL
