#!/usr/bin/env bash
# Browse the app against a LOCAL copy of production, without touching mysql.io500.org.
#
#   bin/shadow-db.sh load <dump.sql>   create/replace the local io500_sub_shadow database
#   bin/shadow-db.sh serve [port]      run the app against it on 127.0.0.1:8099
#
# Take the dump read-only with:
#   mysqldump --skip-lock-tables --no-tablespaces --single-transaction io500_db > io500_db.sql
# The dump's one view (listings_submissions, a UNION ALL over every list_* table) carries a
# DEFINER this server has no account for, so `load` recreates it without one.
#
# Nothing here writes to the shared server. bin/test-db.sh must be up first.
set -euo pipefail

CONTAINER=io500-sub-test-db
DB=io500_sub_shadow
PORT=${2:-8099}

case "${1:-serve}" in
  load)
    DUMP=${2:?usage: bin/shadow-db.sh load <dump.sql>}
    docker exec -i "$CONTAINER" mysql -uroot -proot -e \
      "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4; GRANT ALL ON $DB.* TO 'io500'@'%'; FLUSH PRIVILEGES;"
    # mysql stops at the DEFINER'd view near the end; everything before it loads.
    docker exec -i "$CONTAINER" mysql -uio500 -pio500 "$DB" < "$DUMP" 2>&1 | grep -v SET_USER_ID || true
    php -r '
        $sql = file_get_contents($argv[1]);
        preg_match_all("/VIEW `listings_submissions` AS (.*?)\*\/;/s", $sql, $m);
        file_put_contents("php://stdout", "DROP TABLE IF EXISTS `listings_submissions`;\n"
            . "DROP VIEW IF EXISTS `listings_submissions`;\n"
            . "CREATE VIEW `listings_submissions` AS " . trim(end($m[1])) . ";\n");
    ' "$DUMP" | docker exec -i "$CONTAINER" mysql -uio500 -pio500 "$DB"
    docker exec -i "$CONTAINER" mysql -uio500 -pio500 "$DB" -e \
      "SELECT (SELECT COUNT(*) FROM users) users, (SELECT COUNT(*) FROM submissions) submissions,
              (SELECT COUNT(*) FROM releases) releases, (SELECT COUNT(*) FROM listings) listings,
              (SELECT COUNT(*) FROM listings_submissions) listing_rows;"
    ;;
  serve)
    echo "app on http://127.0.0.1:${PORT}/ against ${DB} (Ctrl-C to stop)"
    DATABASE_URL="mysql://io500:io500@127.0.0.1:33307/${DB}" \
      php -S "127.0.0.1:${PORT}" -t webroot
    ;;
  *)
    echo "usage: $0 load <dump.sql> | serve [port]" >&2
    exit 2
    ;;
esac
