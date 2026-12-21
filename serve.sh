#!/usr/bin/env bash
# Starts the development server at http://localhost:8099
cd "$(dirname "$0")" && exec php -S localhost:8099 -t public_html
