# Switch Africa API Deployment Guide

## Prerequisites

### System Requirements
- **PHP:** 8.4+ with required extensions
- **Database:** MySQL 8.0+ or MariaDB 10.6+
- **Cache:** Redis 7.0+
- **Web Server:** Nginx 1.20+ or Apache 2.4+
- **Process Manager:** Supervisor for queue workers
- **Memory:** Minimum 4GB RAM (8GB+ recommended)
- **Storage:** SSD with 100GB+ available space

### PHP Extensions Required
```bash
php-cli php-fpm php-mysql php-redis php-gd php-curl php-xml php-zip
php-mbstring php-json php-tokenizer php-bcmath php-intl php-swoole
```

## Server Setup

### 1. Ubuntu 22.04 LTS Setup
```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install PHP 8.4
sudo add-apt-repository ppa:ondrej/php -y
sudo apt install php8.4 php8.4-cli php8.4-fpm php8.4-mysql php8.4-redis \
php8.4-gd php8.4-curl php8.4-xml php8.4-zip php8.4-mbstring \
php8.4-json php8.4-tokenizer php8.4-bcmath php8.4-intl -y

# Install Swoole
sudo pecl install swoole
echo "extension=swoole.so" | sudo tee /etc/php/8.4/cli/conf.d/20-swoole.ini

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install MySQL
sudo apt install mysql-server-8.0 -y
sudo mysql_secure_installation

# Install Redis
sudo apt install redis-server -y

# Install Nginx
sudo apt install nginx -y

# Install Supervisor
sudo apt install supervisor -y

# Install Node.js (for asset compilation)
curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
sudo apt install nodejs -y
```

### 2. Application Deployment
```bash
# Clone repository
cd /var/www
sudo git clone https://github.com/switchafrica/api.git switch-africa-api
cd switch-africa-api

# Set permissions
sudo chown -R www-data:www-data .
sudo chmod -R 755 .
sudo chmod -R 775 storage bootstrap/cache

# Install dependencies
composer install --no-dev --optimize-autoloader
npm install --production

# Environment setup
cp .env.production .env
nano .env  # Edit configuration

# Generate application key
php artisan key:generate

# Run migrations
php artisan migrate --force

# Optimize for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

## Environment Configuration

### 1. Environment Variables (.env)
```env
# Application
APP_NAME="Switch Africa API"
APP_ENV=production
APP_KEY=base64:your-32-character-secret-key
APP_DEBUG=false
APP_URL=https://api.switchafrica.com

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=switch_africa
DB_USERNAME=switch_user
DB_PASSWORD=secure_password

# Redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_DB=0

# Cache
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

# Laravel Octane
OCTANE_SERVER=swoole
OCTANE_HOST=127.0.0.1
OCTANE_PORT=8000
OCTANE_WORKERS=4
OCTANE_TASK_WORKERS=6
OCTANE_MAX_REQUESTS=500

# File Storage
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=your-aws-key
AWS_SECRET_ACCESS_KEY=your-aws-secret
AWS_DEFAULT_REGION=af-south-1
AWS_BUCKET=switch-africa-media
AWS_URL=https://cdn.switchafrica.com

# Mail
MAIL_MAILER=ses
MAIL_HOST=email-smtp.af-south-1.amazonaws.com
MAIL_PORT=587
MAIL_USERNAME=your-ses-username
MAIL_PASSWORD=your-ses-password

# Mobile Money
MTN_MOMO_API_KEY=your-mtn-api-key
AIRTEL_MONEY_API_KEY=your-airtel-api-key
MPESA_API_KEY=your-mpesa-api-key

# Monitoring
SENTRY_LARAVEL_DSN=your-sentry-dsn
NEW_RELIC_LICENSE_KEY=your-newrelic-key

# Security
SANCTUM_STATEFUL_DOMAINS=switchafrica.com,www.switchafrica.com
SESSION_SECURE_COOKIE=true
SANCTUM_EXPIRATION=43200

# Rate Limiting
RATE_LIMIT_API=1000
RATE_LIMIT_AUTH=5
RATE_LIMIT_SEARCH=100
```

## Web Server Configuration

### 1. Nginx Configuration
```nginx
# /etc/nginx/sites-available/switch-africa-api
server {
    listen 80;
    listen [::]:80;
    server_name api.switchafrica.com;
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name api.switchafrica.com;

    root /var/www/switch-africa-api/public;
    index index.php;

    # SSL Configuration
    ssl_certificate /etc/letsencrypt/live/api.switchafrica.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/api.switchafrica.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES256-GCM-SHA512:DHE-RSA-AES256-GCM-SHA512:ECDHE-RSA-AES256-GCM-SHA384:DHE-RSA-AES256-GCM-SHA384;
    ssl_prefer_server_ciphers off;

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "no-referrer-when-downgrade" always;
    add_header Content-Security-Policy "default-src 'self' http: https: data: blob: 'unsafe-inline'" always;

    # Gzip Compression
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_proxied expired no-cache no-store private auth;
    gzip_types text/plain text/css text/xml text/javascript application/x-javascript application/xml+rss application/json;

    # File Upload Size
    client_max_body_size 100M;

    # Proxy to Octane
    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_connect_timeout 300s;
        proxy_send_timeout 300s;
        proxy_read_timeout 300s;
    }

    # Static Files
    location ~* \.(jpg|jpeg|png|gif|ico|css|js|woff|woff2|ttf|eot|svg)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        try_files $uri @octane;
    }

    location @octane {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # Deny access to sensitive files
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### 2. Enable Nginx Site
```bash
sudo ln -s /etc/nginx/sites-available/switch-africa-api /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

## Process Management

### 1. Laravel Octane Service
```ini
# /etc/systemd/system/switch-africa-octane.service
[Unit]
Description=Switch Africa Octane Server
After=network.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/switch-africa-api
ExecStart=/usr/bin/php artisan octane:start --server=swoole --host=127.0.0.1 --port=8000 --workers=4 --task-workers=6 --max-requests=500
ExecReload=/bin/kill -USR1 $MAINPID
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
```

### 2. Queue Workers Configuration
```ini
# /etc/supervisor/conf.d/switch-africa-queues.conf
[program:switch-africa-default]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/switch-africa-api/artisan queue:work redis --queue=default --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=4
redirect_stderr=true
stdout_logfile=/var/www/switch-africa-api/storage/logs/worker.log
stopwaitsecs=3600

[program:switch-africa-media]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/switch-africa-api/artisan queue:work redis --queue=media --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/switch-africa-api/storage/logs/worker.log
stopwaitsecs=3600

[program:switch-africa-notifications]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/switch-africa-api/artisan queue:work redis --queue=notifications --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/switch-africa-api/storage/logs/worker.log
stopwaitsecs=3600
```

### 3. Start Services
```bash
# Enable and start Octane
sudo systemctl enable switch-africa-octane
sudo systemctl start switch-africa-octane

# Restart supervisor
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start all
```

## Database Setup

### 1. MySQL Configuration
```sql
-- Create database and user
CREATE DATABASE switch_africa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'switch_user'@'localhost' IDENTIFIED BY 'secure_password';
GRANT ALL PRIVILEGES ON switch_africa.* TO 'switch_user'@'localhost';
FLUSH PRIVILEGES;
```

### 2. MySQL Optimization (/etc/mysql/mysql.conf.d/mysqld.cnf)
```ini
[mysqld]
innodb_buffer_pool_size = 2G
innodb_log_file_size = 512M
innodb_flush_log_at_trx_commit = 2
innodb_file_per_table = 1
query_cache_type = 1
query_cache_size = 256M
max_connections = 200
thread_cache_size = 8
table_open_cache = 2000
tmp_table_size = 256M
max_heap_table_size = 256M
```

## Redis Configuration

### 1. Redis Settings (/etc/redis/redis.conf)
```conf
# Memory optimization
maxmemory 1gb
maxmemory-policy allkeys-lru

# Persistence
save 900 1
save 300 10
save 60 10000

# Security
requirepass your-redis-password
bind 127.0.0.1

# Performance
tcp-keepalive 300
timeout 0
```

## SSL Certificate Setup

### 1. Let's Encrypt
```bash
# Install Certbot
sudo apt install certbot python3-certbot-nginx -y

# Generate certificate
sudo certbot --nginx -d api.switchafrica.com

# Auto-renewal
sudo crontab -e
# Add: 0 12 * * * /usr/bin/certbot renew --quiet
```

## Monitoring and Logging

### 1. Log Rotation
```bash
# Create logrotate config
sudo nano /etc/logrotate.d/switch-africa-api

# Content:
/var/www/switch-africa-api/storage/logs/*.log {
    daily
    missingok
    rotate 52
    compress
    delaycompress
    notifempty
    create 644 www-data www-data
    postrotate
        sudo systemctl reload switch-africa-octane
    endscript
}
```

### 2. System Monitoring
```bash
# Install monitoring tools
sudo apt install htop iotop nethogs -y

# Setup New Relic (optional)
echo 'deb http://apt.newrelic.com/debian/ newrelic non-free' | sudo tee /etc/apt/sources.list.d/newrelic.list
wget -O- https://download.newrelic.com/548C16BF.gpg | sudo apt-key add -
sudo apt update
sudo apt install newrelic-php5 -y
sudo newrelic-install install
```

## Security Hardening

### 1. Firewall Configuration
```bash
# Configure UFW
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow ssh
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

### 2. Fail2ban Setup
```bash
# Install fail2ban
sudo apt install fail2ban -y

# Configure for Nginx
sudo nano /etc/fail2ban/jail.local

[nginx-http-auth]
enabled = true
port = http,https
logpath = /var/log/nginx/error.log

[nginx-noscript]
enabled = true
port = http,https
logpath = /var/log/nginx/access.log
maxretry = 6

sudo systemctl enable fail2ban
sudo systemctl start fail2ban
```

## Backup Strategy

### 1. Database Backup Script
```bash
#!/bin/bash
# /usr/local/bin/backup-database.sh

DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/var/backups/switch-africa"
DB_NAME="switch_africa"
DB_USER="switch_user"
DB_PASS="secure_password"

mkdir -p $BACKUP_DIR

# Create backup
mysqldump -u $DB_USER -p$DB_PASS $DB_NAME | gzip > $BACKUP_DIR/database_$DATE.sql.gz

# Upload to S3
aws s3 cp $BACKUP_DIR/database_$DATE.sql.gz s3://switch-africa-backups/database/

# Cleanup old backups (keep 7 days)
find $BACKUP_DIR -name "database_*.sql.gz" -mtime +7 -delete

echo "Database backup completed: database_$DATE.sql.gz"
```

### 2. Application Backup
```bash
#!/bin/bash
# /usr/local/bin/backup-application.sh

DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/var/backups/switch-africa"
APP_DIR="/var/www/switch-africa-api"

mkdir -p $BACKUP_DIR

# Backup storage directory
tar -czf $BACKUP_DIR/storage_$DATE.tar.gz -C $APP_DIR storage

# Upload to S3
aws s3 cp $BACKUP_DIR/storage_$DATE.tar.gz s3://switch-africa-backups/storage/

# Cleanup
find $BACKUP_DIR -name "storage_*.tar.gz" -mtime +7 -delete

echo "Storage backup completed: storage_$DATE.tar.gz"
```

### 3. Automated Backups
```bash
# Add to crontab
sudo crontab -e

# Daily database backup at 2 AM
0 2 * * * /usr/local/bin/backup-database.sh

# Daily storage backup at 3 AM
0 3 * * * /usr/local/bin/backup-application.sh
```

## Performance Optimization

### 1. PHP-FPM Optimization
```ini
# /etc/php/8.4/fpm/pool.d/www.conf
[www]
user = www-data
group = www-data
listen = /run/php/php8.4-fpm.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 50
pm.start_servers = 20
pm.min_spare_servers = 10
pm.max_spare_servers = 30
pm.max_requests = 500
request_terminate_timeout = 300
```

### 2. OPcache Configuration
```ini
# /etc/php/8.4/fpm/conf.d/10-opcache.ini
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.revalidate_freq=2
opcache.fast_shutdown=1
opcache.enable_cli=1
opcache.save_comments=1
opcache.validate_timestamps=0
```

## Deployment Automation

### 1. Zero-Downtime Deployment Script
```bash
#!/bin/bash
# /usr/local/bin/deploy.sh

set -e

APP_DIR="/var/www/switch-africa-api"
RELEASES_DIR="$APP_DIR/releases"
CURRENT_RELEASE_DIR="$APP_DIR/current"
NEW_RELEASE_DIR="$RELEASES_DIR/$(date +%Y%m%d_%H%M%S)"

echo "Starting deployment..."

# Create releases directory
mkdir -p $RELEASES_DIR

# Clone new release
git clone https://github.com/switchafrica/api.git $NEW_RELEASE_DIR
cd $NEW_RELEASE_DIR

# Install dependencies
composer install --no-dev --optimize-autoloader
npm install --production && npm run production

# Copy environment file
cp $APP_DIR/.env $NEW_RELEASE_DIR/.env

# Link storage directory
ln -nfs $APP_DIR/storage $NEW_RELEASE_DIR/storage

# Optimize for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Run migrations
php artisan migrate --force

# Switch to new release
ln -nfs $NEW_RELEASE_DIR $CURRENT_RELEASE_DIR

# Reload services
sudo systemctl reload switch-africa-octane
sudo supervisorctl restart all

# Cleanup old releases (keep 5)
cd $RELEASES_DIR && ls -t | tail -n +6 | xargs rm -rf

echo "Deployment completed successfully!"
```

## Troubleshooting

### 1. Common Issues

**Octane not starting:**
```bash
# Check logs
sudo journalctl -u switch-africa-octane -f

# Restart service
sudo systemctl restart switch-africa-octane
```

**Queue workers failing:**
```bash
# Check supervisor status
sudo supervisorctl status

# Restart workers
sudo supervisorctl restart all
```

**Database connection issues:**
```bash
# Test database connection
php artisan tinker
DB::connection()->getPdo();
```

### 2. Performance Issues

**High memory usage:**
```bash
# Monitor processes
htop

# Check Octane memory
ps aux | grep octane
```

**Slow queries:**
```bash
# Enable slow query log
sudo nano /etc/mysql/mysql.conf.d/mysqld.cnf
# Add: slow_query_log = 1
# Add: long_query_time = 2

# Analyze slow queries
sudo mysqldumpslow /var/log/mysql/mysql-slow.log
```

## Health Checks

### 1. Application Health Endpoint
The API includes a health check endpoint at `/api/health` that returns:
```json
{
  "status": "ok",
  "timestamp": "2025-10-17T12:00:00Z",
  "checks": {
    "database": "ok",
    "redis": "ok",
    "queue": "ok",
    "storage": "ok"
  }
}
```

### 2. Monitoring Script
```bash
#!/bin/bash
# /usr/local/bin/health-check.sh

HEALTH_URL="https://api.switchafrica.com/api/health"
SLACK_WEBHOOK="your-slack-webhook-url"

RESPONSE=$(curl -s -o /dev/null -w "%{http_code}" $HEALTH_URL)

if [ $RESPONSE != "200" ]; then
    curl -X POST -H 'Content-type: application/json' \
    --data '{"text":"🚨 Switch Africa API Health Check Failed! HTTP Status: '$RESPONSE'"}' \
    $SLACK_WEBHOOK
fi
```

This deployment guide provides comprehensive instructions for setting up the Switch Africa API in a production environment with high performance, security, and reliability configurations.