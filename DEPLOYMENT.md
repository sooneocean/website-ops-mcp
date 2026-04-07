# Deployment Guide: Website Operations MCP Server

This guide explains how to deploy the Website Operations MCP Server in production using Nginx reverse proxy and Supervisor process management.

## Architecture Overview

```
Internet Client (ChatGPT/Cursor/Claude)
       ↓ HTTPS
Nginx Reverse Proxy (mcp.example.com:443)
       ↓ HTTP
PHP MCP Server (127.0.0.1:8080, via Supervisor)
       ↓
MySQL Database
```

**Security Model:**
- External clients access via HTTPS through Nginx
- Internal MCP server only listens on 127.0.0.1:8080 (no external exposure)
- Bearer Token authentication required for all MCP requests
- Nginx handles SSL/TLS termination and request forwarding

---

## Prerequisites

- **Server**: Ubuntu 20.04 LTS or similar
- **PHP**: 8.1+ with PDO MySQL extension
- **MySQL**: 8.0+ or compatible database
- **Nginx**: 1.18+ reverse proxy
- **Supervisor**: 4.0+ process manager
- **Composer**: PHP dependency manager

### Quick System Setup

```bash
# Update system
sudo apt-get update && sudo apt-get upgrade -y

# Install PHP and extensions
sudo apt-get install -y php8.1-cli php8.1-mysql php8.1-curl php8.1-xml php8.1-zip php8.1-mbstring

# Install Nginx
sudo apt-get install -y nginx

# Install Supervisor
sudo apt-get install -y supervisor

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install MySQL (if not already running)
sudo apt-get install -y mysql-server
```

---

## Deployment Steps

### Step 1: Clone and Setup Application

```bash
# Create application directory
sudo mkdir -p /var/www/html/website-ops-mcp
cd /var/www/html/website-ops-mcp

# Clone repository (or copy files)
git clone https://github.com/your-company/website-ops-mcp.git .

# Set proper permissions
sudo chown -R www-data:www-data /var/www/html/website-ops-mcp
sudo chmod -R 755 /var/www/html/website-ops-mcp
```

### Step 2: Install PHP Dependencies

```bash
cd /var/www/html/website-ops-mcp

# Install Composer dependencies
composer install --no-dev --optimize-autoloader

# Create log directory
sudo mkdir -p /var/log/website-ops-mcp
sudo chown www-data:www-data /var/log/website-ops-mcp
sudo chmod 755 /var/log/website-ops-mcp
```

### Step 3: Configure Environment

```bash
# Copy example configuration
cp .env.example .env

# Edit environment variables
sudo nano .env
```

Edit `.env` with your actual values:

```env
APP_ENV=production

# Database credentials
DB_DSN=mysql:host=127.0.0.1;dbname=website_ops;charset=utf8mb4
DB_USER=web_app_user
DB_PASS=your_secure_password_here

# MCP Server settings
MCP_API_KEY=your_strong_secret_token_here
MCP_HOST=127.0.0.1
MCP_PORT=8080
MCP_PATH_PREFIX=mcp
```

### Step 4: Setup Database

```bash
# Create database and user
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS website_ops CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p -e "CREATE USER 'web_app_user'@'127.0.0.1' IDENTIFIED BY 'your_secure_password_here';"
mysql -u root -p -e "GRANT ALL PRIVILEGES ON website_ops.* TO 'web_app_user'@'127.0.0.1';"
mysql -u root -p -e "FLUSH PRIVILEGES;"

# Run migrations
cd /var/www/html/website-ops-mcp
php database/migrate.php
```

### Step 5: Configure Supervisor (Process Manager)

```bash
# Copy Supervisor configuration
sudo cp config/supervisor.conf.example /etc/supervisor/conf.d/website-ops-mcp.conf

# Edit if needed
sudo nano /etc/supervisor/conf.d/website-ops-mcp.conf

# Update Supervisor
sudo supervisorctl reread
sudo supervisorctl update

# Check status
sudo supervisorctl status website-ops-mcp
```

The MCP server is now running as a persistent background process managed by Supervisor. It will:
- Start automatically on system boot
- Restart automatically if it crashes
- Log output to `/var/log/website-ops-mcp/`

### Step 6: Configure Nginx (Reverse Proxy)

```bash
# Copy Nginx configuration
sudo cp config/nginx.conf.example /etc/nginx/sites-available/mcp.example.com

# Edit domain name and paths
sudo nano /etc/nginx/sites-available/mcp.example.com
```

Key changes to make:
- Replace `mcp.example.com` with your actual domain
- Update SSL certificate paths (or use Let's Encrypt below)

```bash
# Enable the site
sudo ln -s /etc/nginx/sites-available/mcp.example.com /etc/nginx/sites-enabled/

# Test Nginx configuration
sudo nginx -t

# Reload Nginx
sudo systemctl reload nginx
```

### Step 7: Setup SSL/TLS Certificate (Let's Encrypt)

```bash
# Install Certbot
sudo apt-get install -y certbot python3-certbot-nginx

# Obtain certificate
sudo certbot certonly --nginx -d mcp.example.com

# Verify certificate is installed
sudo ls -la /etc/letsencrypt/live/mcp.example.com/

# Update Nginx to use certificate (should auto-configure)
sudo systemctl reload nginx
```

---

## Verification

### Test Supervisor Process

```bash
# Check if PHP process is running
sudo supervisorctl status website-ops-mcp

# View logs
sudo tail -f /var/log/website-ops-mcp/http-server.log
sudo tail -f /var/log/website-ops-mcp/http-server-error.log
```

### Test Nginx Reverse Proxy

```bash
# Test from same server (internal)
curl -H "Authorization: Bearer your_mcp_api_key" http://127.0.0.1:8080/mcp/initialize

# Test through Nginx (external)
curl -H "Authorization: Bearer your_mcp_api_key" https://mcp.example.com/mcp/initialize
```

### Test Database Connection

```bash
# From app directory
php -r "
require 'vendor/autoload.php';
\$config = require 'config/mcp.php';
\$pdo = new PDO(\$config['db']['dsn'], \$config['db']['user'], \$config['db']['pass']);
echo 'Database connection OK' . PHP_EOL;
"
```

---

## Client Configuration

Once deployed, AI clients (ChatGPT, Cursor, Claude) can connect using MCP configuration:

```json
{
  "mcpServers": {
    "website-ops": {
      "url": "https://mcp.example.com/mcp",
      "auth": {
        "type": "bearer",
        "token": "your_mcp_api_key"
      }
    }
  }
}
```

---

## Maintenance

### View Logs

```bash
# Application logs
sudo tail -f /var/log/website-ops-mcp/http-server.log
sudo tail -f /var/log/website-ops-mcp/http-server-error.log

# Supervisor logs
sudo tail -f /var/log/supervisor/supervisord.log
sudo tail -f /var/log/supervisor/website-ops-mcp-* .log

# Nginx logs
sudo tail -f /var/log/nginx/access.log
sudo tail -f /var/log/nginx/error.log
```

### Restart Services

```bash
# Restart PHP MCP server
sudo supervisorctl restart website-ops-mcp

# Reload Nginx
sudo systemctl reload nginx

# Full restart
sudo supervisorctl restart website-ops-mcp
sudo systemctl restart nginx
```

### Update Application

```bash
cd /var/www/html/website-ops-mcp

# Pull latest code
git pull origin main

# Install dependencies
composer install --no-dev --optimize-autoloader

# Run migrations (if schema changed)
php database/migrate.php

# Restart services
sudo supervisorctl restart website-ops-mcp
```

### Monitor System Resources

```bash
# Check CPU and memory usage
top -p $(pgrep -f "php.*http-server.php" | tr '\n' ',')

# Check open connections
netstat -tulpn | grep 8080
```

---

## Security Best Practices

1. **Bearer Token Management**
   - Store `MCP_API_KEY` in secure environment variables
   - Rotate tokens regularly
   - Never commit `.env` to version control

2. **SSL/TLS**
   - Always use HTTPS in production
   - Enable HSTS header in Nginx
   - Set up certificate auto-renewal with Certbot

3. **Database Security**
   - Use strong passwords
   - Limit database user to specific host (127.0.0.1)
   - Enable MySQL `slow_query_log` for performance monitoring
   - Regular backups

4. **Process Management**
   - Run PHP process as non-root user (www-data)
   - Limit process resources in Supervisor
   - Monitor process restart counts

5. **Firewall**
   - Block port 8080 at firewall level (only 80/443 external)
   - Use `ufw` or `iptables` to enforce

   ```bash
   sudo ufw allow 22  # SSH
   sudo ufw allow 80  # HTTP
   sudo ufw allow 443 # HTTPS
   sudo ufw enable
   ```

---

## Troubleshooting

### MCP Server Not Starting

```bash
# Check Supervisor logs
sudo supervisorctl tail website-ops-mcp stderr

# Try running PHP directly
cd /var/www/html/website-ops-mcp
php mcp/http-server.php 2>&1 | head -20
```

### Database Connection Error

```bash
# Test connection from command line
mysql -h 127.0.0.1 -u web_app_user -p website_ops -e "SELECT 1;"

# Check PHP error log
grep -A5 "PDO\|MySQL" /var/log/website-ops-mcp/http-server-error.log
```

### Nginx 502 Bad Gateway

```bash
# Check if MCP backend is running
ps aux | grep "http-server.php"
netstat -tulpn | grep 8080

# Check Nginx error log
sudo tail -f /var/log/nginx/error.log

# Test direct connection to backend
curl -v http://127.0.0.1:8080/mcp/initialize
```

### Bearer Token Not Working

```bash
# Verify token in .env matches client config
grep MCP_API_KEY /var/www/html/website-ops-mcp/.env

# Test with curl
curl -H "Authorization: Bearer YOUR_TOKEN" https://mcp.example.com/mcp/initialize

# Check Nginx forwards Authorization header
grep -A3 "proxy_set_header Authorization" /etc/nginx/sites-available/mcp.example.com
```

---

## Scaling Considerations (Future)

For high-traffic deployments:
- Use PHP-FPM instead of CLI
- Implement Redis caching
- Add read replicas for MySQL
- Load balance across multiple MCP servers
- Use CDN for static assets
- Enable query optimization and indexing

---

## Support

For issues or questions:
1. Check application logs in `/var/log/website-ops-mcp/`
2. Review Supervisor and Nginx error logs
3. Consult the README.md for development setup
4. Check database migrations in `database/migrations/`

