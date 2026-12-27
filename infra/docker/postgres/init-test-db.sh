#!/bin/sh
set -eu

# Base de données dédiée aux tests automatisés (les tests recréent leur schéma).
createdb --username "$POSTGRES_USER" --owner "$POSTGRES_USER" "${POSTGRES_DB}_test"
