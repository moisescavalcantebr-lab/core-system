#!/bin/sh
set -eu

# The former repair reinstated the shared account and access to every project.
printf '%s\n' 'Reparo legado desativado: configure o provisionador e execute a migração de credenciais por projeto.' >&2
exit 64
