# MySQL + schema + user aplikasi berizin minimum.
FROM mysql:8.4
COPY --chmod=644 database/schema.sql /docker-entrypoint-initdb.d/01-schema.sql
COPY --chmod=755 docker/init-app-user.sh /docker-entrypoint-initdb.d/02-app-user.sh
COPY --chmod=644 database/grants.sql /usr/local/share/sipustaka-grants.sql
COPY --chmod=644 database/grants-maint.sql /usr/local/share/sipustaka-grants-maint.sql
