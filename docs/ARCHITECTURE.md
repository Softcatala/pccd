# Architecture

This document describes the architectural principles and design decisions for the PCCD project.

## Core Philosophy

This project prioritizes **simplicity, performance, and long-term maintainability** over architectural complexity. As a data-heavy linguistic database focused on content display and search, procedural approaches often work better than complex architectural patterns.

## Technology Stack

### Backend

- **PHP** - No framework, pure PHP with utility functions. Uses PDO for database access (no ORM).
- **MariaDB** - Database. Latest LTS preferred.
- **Web server** - Apache with mod_php (dev), Nginx + PHP-FPM (prod), or FrankenPHP.

### Frontend

- **Vanilla JavaScript (ESM)** - Minimal usage, transpiled.
- **Modern CSS** - Transpiled, page-specific bundles.

### Build Tools

- **esbuild** - JavaScript bundling and transpiling.
- **lightningcss** - CSS processing and minification.
- **sharp** - Image processing and optimization.

### Asset Management

Compiled assets in `docroot/css/` and `docroot/js/` are committed to version control. This simplifies deployment by eliminating build steps in production and ensures reproducibility. Source files in `src/css/` and `src/js/` must be rebuilt before committing changes (see DEVELOPMENT.md).

### Script Language Conventions

- **Node.js (ESM)** - Default for build tools, validation, testing, and complex text processing. Prefer Node.js over sed/awk/perl.
- **POSIX sh** - Used for system operations (Docker, DB migrations, CI tasks). Target `/bin/sh` and maintain compatibility between macOS and Linux. Keep logic simple; use Node.js for anything complex.
- **PHP** - Used for database-dependent operations like report generation.

Node.js is preferred for maintainability and portability. Shell scripts are reserved for operations where shell execution is a natural fit.

### Image Processing

**Input formats**: `.gif`, `.jpg`, `.png` only.

The optimization pipeline resizes, quantizes, and compresses images, generating modern variants (AVIF, and WebP for animated GIFs).

### Code Quality

Standard tooling (PHPStan, Psalm, Biome, ShellCheck) enforces code quality.

- **PHPStan custom rules** - Project-specific quality checks.
- **Data integrity reports** - PHP exports database data to JSON, then Node.js scripts in `scripts/report-generation/` validate links, find duplicates, detect Unicode confusables and Catalan typography issues (e.g. ela geminada), and check asset integrity. These run offline via `npm run generate:reports`.

### Code Style Conventions

- **No emojis** - Never use emojis in code, comments, or documentation.
- **No SCREAMING CASE** - Avoid all-caps text in prose and messages (except for constants/env vars).

## Design Principles

### Simplicity Over Abstraction

Avoid unnecessary frameworks and abstractions. Use procedural code when appropriate.

- Only a few PHP classes in the codebase.
- No runtime Composer dependencies.
- No JavaScript or CSS frameworks; targeted libraries are acceptable (e.g., Chart.js).

### Minimize System Dependencies

Prefer npm/Composer packages over system binaries. `composer.phar` is downloaded automatically (latest stable) when running `npm install`.

Current system dependencies include tools for linting (shellcheck, shfmt, tidy) and data processing (mdbtools).

### Dependency Versioning

- **npm**: Exact versions.
- **Composer**: Dev dependencies use caret ranges.
- **Docker images**: Application images pin to specific releases. CI edge-testing images may float.
- **System dependencies**: Not version-pinned.

## Application Architecture

### Routing

Application-level routing without web server rewrites. The `route_request()` function in `docroot/index.php` parses URL paths and populates `$_GET` parameters. This ensures portability across Apache, Nginx, and FrankenPHP.

### Page Rendering

Pages render via output buffering. A single template (`src/templates/main.php`) wraps all content. Page metadata is configured via static methods on `PageRenderer`.

### Data Access

Database rows map to `readonly` data classes via `PDO::FETCH_CLASS`. Direct PDO usage provides full control over queries without ORM complexity.

The connection sets `PDO::ATTR_STRINGIFY_FETCHES` and `PDO::ATTR_ORACLE_NULLS => PDO::NULL_TO_STRING`, so fetched values are always strings and `NULL` becomes an empty string.

When PDO uses the first column as array keys, as in `PDO::FETCH_KEY_PAIR` and the variant query's `PDO::FETCH_GROUP`, PHP's usual key conversion applies even with `PDO::ATTR_STRINGIFY_FETCHES` enabled. The string `'123'` becomes the integer key `123`, while `'0123'` stays a string. Key-value lookups use `array<array-key, string>`. Cast a key back to string before comparing it strictly with text or passing it to a function that expects a string identifier. See the [PHP array key rules](https://www.php.net/manual/en/language.types.array.php).

### Error Handling

Web requests install global error handlers (`install_error_handlers()` in `src/common.php`). Uncaught exceptions and fatal errors are logged and rendered as the generic `docroot/500.html` page with HTTP 500. Unexpected failures should throw exceptions; `return_500_and_exit()` is reserved for the global handlers. Server-level error pages are not used for PHP-generated responses, so this handling lives in the application.

## Data Ingestion

The working dataset is converted from Microsoft Access (`.accdb`) to MariaDB. Source images in `images/` are optimized and transcoded into `docroot/img/`.

## Deployment

### Docker-First Development

- **Development**: Debian-based image with Apache and volume mounts.
- **Production (Nginx + FPM)**: Alpine-based setup for improved concurrency.
- **Production (FrankenPHP)**: Single-container alternative using Caddy.

Dockerfiles use the project root as build context. `.dockerignore` excludes large directories like `node_modules` or source `images/` to speed up builds.

### CI/CD Pipeline

Multi-stage validation in `.gitlab-ci.yml` includes code quality checks, testing across OS variants, building Docker images, and manual production deployment.

## Performance

- **Caching**: In the browser: 1-year immutable cache for static assets, 15 minutes for HTML. In the server: APCu (64MB) is recommended.
- **HTTP requests**: CSS and JavaScript usually inlined to minimize round trips.
- **Optimization**: Lazy loading, link prefetching, and compression are employed.

The slowest pages render in under 100ms.

## Project Structure

```text
/.docker/              # Server configuration
/data/                 # Report data and historical snapshots
/docroot/              # Document root
/install/db/           # Database dumps
/scripts/              # Build and deployment automation
/src/                  # Server-side source code
/tests/                # Automated test suites
```

## Offline Reports

Data quality reports run via `npm run generate:reports`. A PHP export provides database rows to Node.js report generators; Unicode confusable detection uses UTS #39 data from `@moderation-api/unicode-spoofing`, and Catalan typography detection (ela geminada, middle dot and its variants) builds on that skeleton.

- **Link validation** for books and sources.
- **Duplicate detection** using Levenshtein distance.
- **Image integrity** for JPEG/PNG files.
- **Grammar checking** using `@pccd/lt-filter`.
