# theworkmirta Platform
# TheWorkMitra – Local Development Setup Guide

**Project:** TheWorkMitra  
**Purpose:** Local development environment setup for another developer  
**Current reference environment:** Ubuntu 25.10  
**Project path:** `/var/www/html/theworkmitra`

---

## 1. Project Requirements

| Component | Version / Details |
|---|---|
| Operating System | Ubuntu |
| PHP | PHP 8.0+ required |
| Recommended local PHP candidate | PHP 8.4 |
| PHP Handler | PHP 8.4-FPM |
| Database | MySQL 8.4 |
| Web Server | Apache / Nginx |
| Database Driver | MySQLi |
| Project Type | OpenCart-based custom platform |

**Important:** `system/startup.php` checks for PHP 8.0 or newer. PHP 7.4 is not supported by this startup check.

PHP 8.4 has been tested for PHP syntax across the project's PHP files without reported syntax errors. Full application compatibility still needs functional testing.

## 2. Required PHP Extensions

The reference PHP 8.4 environment has these extensions available:

- mysqli
- pdo_mysql
- curl
- gd
- mbstring
- openssl
- zip
- xml
- xmlreader
- xmlwriter
- SimpleXML
- intl
- fileinfo
- json
- dom
- bcmath

Check installed extensions:

```bash
php -m
```

Check PHP version:

```bash
php -v
```

For PHP 8.4 specifically:

```bash
php8.4 -v
php8.4 -m
```

## 3. Clone the Project

Install Git if required:

```bash
sudo apt update
sudo apt install git -y
```

Clone the repository:

```bash
cd /var/www/html

git clone https://github.com/theworkmitra/theworkmitra.com.git theworkmitra

cd theworkmitra
```

Check the current branch:

```bash
git branch
```

**Note:** Use the repository's current default branch. Confirm the branch name before starting development.

## 4. PHP Configuration

The project contains these configuration files:

- `config.php`
- `config.main.php`
- `controlpanel/config.php`

These files are excluded from Git. A fresh clone may therefore require local configuration files.

The main configuration dynamically loads:

```php
system/gmm/resolve.php
```

Database configuration uses the GMM configuration resolver. The reference configuration uses:

- Database driver: `mysqli`
- Database host: local MySQL server
- Database name: configured through GMM settings
- Database username/password: developer's local credentials
- Table prefix: resolved through GMM configuration

**Important:** Do not copy production credentials into local configuration. Each developer must use their own local database credentials.

Before creating or editing configuration files, inspect the current configuration loading flow and follow the project's existing structure.

## 5. Database Setup

The project uses MySQL.

Check the installed database client:

```bash
mysql --version
```

Create a local database (example name):

```bash
mysql -u root -p
```

Inside MySQL:

```sql
CREATE DATABASE theworkmitra
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

Exit MySQL:

```sql
EXIT;
```

### Tenant Database Template

The project has a tenant SQL template at:

```text
system/storage/tenants/_template/template.sql
```

Reference file size: approximately 402 KB.

This file contains SQL table creation and data statements. It is excluded from Git because the `system/storage/` directory is ignored.

**Before sharing this file with another developer:**

1. Review it for passwords, tokens, customer information, or production data.
2. Confirm which seed data is required for development.
3. Provide an approved copy through a secure method.
4. Do not assume a fresh Git clone will contain this file.

The exact database import and tenant initialization process still needs confirmation.

## 6. Web Server Setup

The reference local environment uses this request flow:

```text
Browser
   |
   v
Nginx (Port 80)
   |
   v
Apache (Port 8080)
   |
   v
PHP 8.4-FPM
   |
   v
TheWorkMitra Application
   |
   v
MySQL
```

Reference project directory:

```text
/var/www/html/theworkmitra
```

Reference local domain:

```text
theworkmitra.estore.com
```

Reference Apache virtual host:

```text
ServerName theworkmitra.estore.com
ServerAlias *.theworkmitra.estore.com
DocumentRoot /var/www/html/theworkmitra
```

The reference Apache vhost sends PHP requests to:

```text
/run/php/php8.4-gmm4.sock
```

This socket belongs to the PHP 8.4 `gmm4` FPM pool.

**For a new developer:** Configure a separate local virtual host and PHP-FPM setup. Do not copy or overwrite another developer's or company's existing Apache/Nginx configurations.

## 7. Local Domain Setup

If using the same local domain, add an entry to `/etc/hosts`:

```text
127.0.0.1 theworkmitra.estore.com
```

Open the hosts file:

```bash
sudo nano /etc/hosts
```

Save and test:

```bash
ping -c 2 theworkmitra.estore.com
```

The reference domain is only a local development domain; it does not imply that the production domain is configured.

## 8. PHP Syntax Validation

After cloning the project, run:

```bash
cd /var/www/html/theworkmitra

find . -type f -name '*.php' \
  -not -path './.git/*' \
  -not -path './system/storage/*' \
  -print0 | xargs -0 -n1 php8.4 -l
```

This checks PHP syntax. It does not verify database connectivity or application functionality.

## 9. Important Git Exclusions

The following files/directories are excluded from Git in the reference project:

- `config.php`
- `config.main.php`
- `controlpanel/config.php`
- `Environment/env.ini`
- `system/storage/*`

Before deployment or handover, verify which excluded files are required for a fresh setup.

Do not commit:

- Database passwords
- API keys
- SMTP credentials
- Payment gateway secrets
- Customer or production database exports
- Private environment configuration

## 10. Initial Testing Checklist

After setup, verify:

- [ ] Project files cloned successfully.
- [ ] PHP 8.0+ is active for the project.
- [ ] Required PHP extensions are available.
- [ ] Local configuration files are created.
- [ ] MySQL database is created.
- [ ] Approved tenant SQL template is available.
- [ ] Database connection works.
- [ ] Local domain resolves correctly.
- [ ] Homepage loads.
- [ ] Admin/control panel loads.
- [ ] Login works.
- [ ] Tenant/store provisioning works.
- [ ] Storefront loads.
- [ ] Image uploads work.
- [ ] Logs show no critical PHP errors.

---

## 11. Items Still Requiring Confirmation

The following details must be confirmed before this document can be considered a complete, verified setup manual:

1. Exact database creation and tenant initialization procedure.
2. Whether the tenant SQL template contains only approved development data.
3. Exact local configuration file creation process.
4. Required file and directory permissions.
5. Admin/control panel local URL and login setup.
6. SMTP and payment gateway test configuration.
7. Whether any additional application dependencies or background workers are required.
8. Complete functional testing under PHP 8.4.

**Final Note:** Keep the developer's local environment isolated. Do not modify existing company PHP 7.4 projects, databases, web-server configurations, or production credentials while setting up TheWorkMitra.
