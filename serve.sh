#!/usr/bin/env bash
# Starts the development server at http://localhost:8099 (local work only: PHP errors are shown in the browser)
cd "$(dirname "$0")" && exec php -d display_errors=1 -d display_startup_errors=1 -S localhost:8099 -t public_html
