#!/bin/sh

# Startup script for HostForge
# This runs when the container starts

set -e

echo "Starting application..."

# Ensure .env file exists
if [ ! -f .env ]; then
    echo "Creating .env file from .env.example..."
    cp .env.example .env
fi

# Ensure storage directories exist
mkdir -p storage/framework/cache
mkdir -p storage/framework/sessions
mkdir -p storage/framework/views
mkdir -p storage/logs

# The HostForge persistent volume is mounted outside the release directory.
if [ -n "${LMS_STORAGE_PATH:-}" ]; then
    mkdir -p "$LMS_STORAGE_PATH/public" "$LMS_STORAGE_PATH/backups"
fi

echo "Storage directories created"

# Set permissions
chmod -R 775 storage bootstrap/cache

echo "Permissions set"

# Rebuild config cache from the live runtime environment on every container start
# so updated HostForge variables (LIVEKIT_*, AI_API_*, MAIL_*, etc.) take effect
# immediately instead of serving stale empty values baked during build/release.
php artisan config:clear || true
php artisan config:cache || true

# Log the PORT
echo "PORT is set to: ${PORT:-8080}"

# Enable concurrent PHP CLI server workers on Linux so outbound requests
# (LiveKit / AI API / SMTP) never block other incoming HTTP requests with 503.
# --no-reload is REQUIRED by Laravel ServeCommand to honor PHP_CLI_SERVER_WORKERS
# and to pass HostForge runtime environment variables through to the server.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"

# Start the application
echo "Starting PHP artisan serve on port ${PORT:-8080} (workers=${PHP_CLI_SERVER_WORKERS})..."
php artisan serve --host=0.0.0.0 --port=${PORT:-8080} --no-reload
