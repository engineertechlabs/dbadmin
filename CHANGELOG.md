# Changelog

All notable changes to **Unified DB Admin** are documented in this file.

## [1.0.0] - 2026-12-02

### Added
- Unified MariaDB/MySQL and PostgreSQL administration platform with phpMyAdmin-inspired `pmahomme` interface.
- Full database-level and table-level management (Structure, Browse, SQL, Search, Query, Export, Import, Operations, Privileges, Routines, Events, Triggers, Tracking, Designer, Central Columns).
- CodeMirror SQL editor with syntax highlighting, hints, query history, and saved queries.
- Interactive Visual Database Designer with column-row anchored relationship lines and dots above cards, zoom/pan, layout persistence, and SVG export.
- Multi-scope privilege resolution for MariaDB (`mysql.user`, `mysql.db`, `mysql.tables_priv`, `mysql.columns_priv`, `mysql.procs_priv`) and PostgreSQL (`pg_roles`, `pg_database`, `pg_auth_members`, `nspacl`, `relacl`).
- Read-only Server Monitoring & Diagnostics (overview, connections, query stats, storage, index diagnostics, locks/transactions).
- Cross-platform CLI & installers (`bin/unified-db-admin`, `install.sh`, `install.ps1`, `public/router.php`) supporting Linux, macOS, and Windows with or without XAMPP.
- Custom Unified DB Admin SVG branding (`uda-logo.svg`, `uda-favicon.svg`) and open-source project files (`CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `CHANGELOG.md`).
