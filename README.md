# ioPanel Blesta Provisioning Module

Official Blesta provisioning module (`v1.0.0`) for **ioPanel v2.0.0+**.

Automate hosting account provisioning, suspensions, upgrades, dedicated IPv4 assignment, live usage reporting, and one-click Single Sign-On (ioPanel, Roundcube Webmail, and phpMyAdmin) directly from Blesta.

## Requirements

- **ioPanel**: `v2.0.0+` (listening on port `2083` over HTTPS by default)
- **Blesta**: `5.13+` (Bootstrap 5 Admin UI with light and dark mode logos)
- **PHP**: `7.4` to `8.3` with the `curl` and `json` extensions enabled

## Installation

1. Download the latest release ZIP from [GitHub Releases](https://github.com/io-panel/blesta-module/releases) and extract it, then copy `components/modules/iopanel` into your Blesta installation:

   ```text
   <BLESTA_ROOT>/components/modules/iopanel/
   ├── config.json
   ├── iopanel.php
   ├── apis/
   │   └── iopanel_api.php
   ├── language/
   │   └── en_us/
   │       └── iopanel.php
   └── views/
       └── default/
           ├── images/
           │   ├── logo-dark.svg
           │   └── logo.svg
           ├── add_row.pdt
           ├── admin_service_info.pdt
           ├── client_service_info.pdt
           ├── edit_row.pdt
           ├── manage.pdt
           ├── tab_client_actions.pdt
           ├── tab_client_stats.pdt
           └── tab_stats.pdt
   ```

2. In Blesta Admin, go to **Settings > Company > Modules > Available**, locate **ioPanel**, and click **Install**.

## Step 1: Create a Scoped Admin API Token in ioPanel (Recommended)

In ioPanel, go to **Admin Panel > Development > Manage API Tokens** (`/admin/development/api-tokens`) and create an Admin API token (`iop_adm_...`).

- **Recommended scopes**:
  - `accounts:write` (provisioning, suspend/unsuspend, terminate, password/package changes, usage statistics, user SSO `login_token`)
  - `packages:read` (live package dropdown when creating Blesta Packages)
  - `ssl:write` (Run AutoSSL from Admin and Client tabs)
  - `server:read` (live nameservers, IPv4/IPv6 switcher, dedicated IPv4 auto-assignment)
- Or select `*` (Full Access).

> Using an `iop_adm_*` API token works seamlessly with **Two-Factor Authentication (2FA)** enabled on the root account and avoids login rate limits.

## Step 2: Add an ioPanel Server in Blesta

Navigate to **Settings > Company > Modules > Installed > ioPanel > Manage > Add Server**:

| Field | Value |
| --- | --- |
| **Server Label** | Friendly label (e.g., `ioPanel Server 01`) |
| **Hostname** | Server FQDN (e.g., `panel.example.com`) |
| **IP Address** | Server primary IPv4 address |
| **Port** | `2083` (default) |
| **Admin API Token** | Paste your `iop_adm_...` token (stored encrypted in Blesta) |
| **Username / Password** | Optional fallback when not using an API token |
| **Use HTTPS (SSL)** | Checked |
| **Verify Server SSL Certificate** | Checked (uncheck only for self-signed dev servers) |
| **Account Limit** | Optional cap for server group load-balancing (blank = unlimited) |
| **Nameservers** | Optional fallback nameservers |

Saving the server automatically verifies live connectivity against `GET /api/admin/auth/profile` and imports the current account count.

## Step 3: Create Blesta Packages

Navigate to **Packages > Create Package > Module** and select **ioPanel**:

1. Choose your Server or Server Group. ioPanel hosting packages are **automatically loaded** via `GET /api/admin/packages` with disk and bandwidth limits shown.
2. Configure defaults:
   - **ioPanel Package**
   - **SSH Shell Access** (`Use Server Default`, `/bin/false`, or `/bin/bash`)
   - **Automated Backups** (`Enabled` or `Disabled`)
   - **AutoSSL** (`Enabled` or `Disabled`)
   - **Dedicated IPv4 Assignment** (`Shared Server IP` or `Auto-Assign Available Dedicated IPv4`)
   - **Username Prefix** (optional, up to 4 lowercase alphanumeric characters)

### Optional Configurable Options

You can override package defaults per service using Blesta Package Options with these option names (case-insensitive):

- `package`: Overrides the ioPanel hosting package name
- `ssh_access` (or `ssh`, `shell`, `shell_access`): Enable or disable `/bin/bash` vs `/bin/false`
- `backup`: Enable or disable automated backups
- `auto_ssl`: Enable or disable AutoSSL
- `dedicated_ip` (or `dedicated_ipv4`): Auto-assign an available dedicated IPv4 address

### Welcome Email Template Tags

Declared in `config.json` and automatically available in Blesta Package Welcome Emails:

- **Module tags**: `{module.host_name}`, `{module.ip_address}`, `{module.port}`, `{module.name_servers}`
- **Package tags**: `{package.package}`, `{package.shell}`, `{package.backup}`, `{package.auto_ssl}`
- **Service tags**: `{service.iopanel_username}`, `{service.iopanel_password}`, `{service.iopanel_ip}`

## Features Included

### Provisioning & Server Management
- **Multi-Server & Server Group Load-Balancing** (`roundrobin` least-loaded non-full server or `first` non-full server) with automatic live connection verification on save.
- **Domainless Account Provisioning**: ioPanel does not require a legacy primary domain at signup. Accounts are provisioned immediately, and clients can add or remove domains anytime from ioPanel.
- **Full Service Lifecycle**:
  - **Add Service** (`POST /api/admin/accounts`) with automatic username normalization (3 to 12 lowercase alphanumeric characters), strong password generation/validation, optional dedicated IPv4 auto-assignment, and `use_module` support.
  - **Edit Service** (`PUT /api/admin/accounts/:username` and `POST /api/admin/accounts/:username/change_ip`) for password and IP updates.
  - **Suspend / Unsuspend Service** (`POST /api/admin/accounts/:username/suspend` and `/unsuspend`).
  - **Cancel / Terminate Service** (`DELETE /api/admin/accounts/:username`).
  - **Change Package (Upgrade / Downgrade)** (`PUT /api/admin/accounts/:username`).
- **Encrypted Credential Storage & Sanitized Module Logging**: API tokens and passwords are stored encrypted in Blesta and automatically redacted from Blesta's Module Logs.

### Admin Interface
- **Blesta 5.13+ Bootstrap 5 UI** with dedicated light and dark mode logos.
- **Expandable Service Row** (`admin_service_info.pdt`): Displays username, password, server, IP, and one-click **Log in to ioPanel** SSO.
- **Statistics & Management Tab** (`tab_stats.pdt`): Live account status and suspension details, disk/bandwidth usage and 8 resource quotas, one-click ioPanel SSO, **Run AutoSSL**, **Toggle SSH Shell**, **Toggle Backups**, **Toggle AutoSSL**, and root **IPv4/IPv6 Assignment Switcher**.

### Client Interface
- **Expandable Service Row** (`client_service_info.pdt`): Displays credentials, server, IP, and direct one-click SSO links for **ioPanel**, **Webmail**, and **phpMyAdmin**.
- **Actions & Quick Tools Tab** (`tab_client_actions.pdt`):
  - One-click **ioPanel SSO** (`/?userToken=<jwt>`)
  - One-click **Roundcube Webmail SSO** (`/roundcube/?token=<token>`)
  - One-click **phpMyAdmin SSO** (`/phpmyadmin/iopanel.php?token=<token>`)
  - **Change Account Password** (syncs to both ioPanel and Blesta's encrypted service field)
  - **Run AutoSSL Check** and **Generate Full Backup** (with live background job and archive summary)
  - **Quick Email Manager** (create mailboxes, inspect live Dovecot storage usage, and launch per-mailbox Webmail SSO)
- **Statistics & Details Tab** (`tab_client_stats.pdt`): Live Disk and Monthly Bandwidth progress bars, 8 resource quota cards, panel URL, IPv4/IPv6, home directory, feature badges, and live nameservers.

## Documentation & Support

- **Documentation**: https://iopanel.io/docs/billing-integrations/blesta-module
- **Website**: https://iopanel.io
- **Support**: https://iopanel.io/support
