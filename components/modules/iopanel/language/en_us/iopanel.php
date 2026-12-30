<?php

/**
 * English (en_us) Language definitions for the ioPanel v2.0.0 Blesta module.
 */

$lang['Iopanel.name'] = 'ioPanel';
$lang['Iopanel.description'] = 'Automated hosting account provisioning, Single Sign-On, live usage statistics, and client self-service for ioPanel v2.0.0.';
$lang['Iopanel.module_row'] = 'Server';
$lang['Iopanel.module_row_plural'] = 'Servers';
$lang['Iopanel.module_group'] = 'Server Group';
$lang['Iopanel.back_to_manage'] = 'Back';

// Order / Group selection
$lang['Iopanel.order_options.first'] = 'First Non-Full Server';
$lang['Iopanel.order_options.roundrobin'] = 'Evenly Distribute Among Servers';

// Manage module
$lang['Iopanel.manage.module_rows_title'] = 'Servers';
$lang['Iopanel.manage.module_groups_title'] = 'Server Groups';
$lang['Iopanel.manage.module_rows_heading.name'] = 'Server Label';
$lang['Iopanel.manage.module_rows_heading.hostname'] = 'Hostname';
$lang['Iopanel.manage.module_rows_heading.accounts'] = 'Accounts';
$lang['Iopanel.manage.module_rows_heading.options'] = 'Options';
$lang['Iopanel.manage.module_groups_heading.name'] = 'Group Name';
$lang['Iopanel.manage.module_groups_heading.servers'] = 'Server Count';
$lang['Iopanel.manage.module_groups_heading.options'] = 'Options';
$lang['Iopanel.manage.module_rows.count'] = '%1$s / %2$s';
$lang['Iopanel.manage.module_rows.count_server_group'] = '%1$s / %2$s (%3$s Available)';
$lang['Iopanel.manage.module_rows.count_unlimited'] = '%1$s / Unlimited';
$lang['Iopanel.manage.tab_rows'] = 'Servers';
$lang['Iopanel.manage.tab_groups'] = 'Server Groups';
$lang['Iopanel.manage.module_rows.edit'] = 'Edit';
$lang['Iopanel.manage.module_groups.edit'] = 'Edit';
$lang['Iopanel.manage.module_rows.delete'] = 'Delete';
$lang['Iopanel.manage.module_groups.delete'] = 'Delete';
$lang['Iopanel.manage.module_rows.confirm_delete'] = 'Are you sure you want to delete this server?';
$lang['Iopanel.manage.module_groups.confirm_delete'] = 'Are you sure you want to delete this server group?';
$lang['Iopanel.manage.module_rows_no_results'] = 'There are no ioPanel servers configured yet.';
$lang['Iopanel.manage.module_groups_no_results'] = 'There are no server groups configured yet.';

$lang['Iopanel.add_module_row'] = 'Add Server';
$lang['Iopanel.add_module_group'] = 'Add Server Group';

// Add / Edit server row
$lang['Iopanel.add_row.box_title'] = 'Add ioPanel Server';
$lang['Iopanel.add_row.basic_title'] = 'Server Connection';
$lang['Iopanel.add_row.name_servers_title'] = 'Nameservers';
$lang['Iopanel.add_row.notes_title'] = 'Notes';
$lang['Iopanel.add_row.name_server_btn'] = 'Add Additional Nameserver';
$lang['Iopanel.add_row.name_server_col'] = 'Nameserver';
$lang['Iopanel.add_row.name_server_host_col'] = 'Hostname';
$lang['Iopanel.add_row.name_server'] = 'Nameserver %1$s';
$lang['Iopanel.add_row.remove_name_server'] = 'Remove';
$lang['Iopanel.add_row.add_btn'] = 'Add Server';

$lang['Iopanel.edit_row.box_title'] = 'Edit ioPanel Server';
$lang['Iopanel.edit_row.basic_title'] = 'Server Connection';
$lang['Iopanel.edit_row.name_servers_title'] = 'Nameservers';
$lang['Iopanel.edit_row.notes_title'] = 'Notes';
$lang['Iopanel.edit_row.name_server_btn'] = 'Add Additional Nameserver';
$lang['Iopanel.edit_row.name_server_col'] = 'Nameserver';
$lang['Iopanel.edit_row.name_server_host_col'] = 'Hostname';
$lang['Iopanel.edit_row.name_server'] = 'Nameserver %1$s';
$lang['Iopanel.edit_row.remove_name_server'] = 'Remove';
$lang['Iopanel.edit_row.add_btn'] = 'Update Server';

$lang['Iopanel.row_meta.server_name'] = 'Server Label';
$lang['Iopanel.row_meta.host_name'] = 'Hostname';
$lang['Iopanel.row_meta.ip_address'] = 'IP Address';
$lang['Iopanel.row_meta.port'] = 'Port';
$lang['Iopanel.row_meta.use_ssl'] = 'Use HTTPS (SSL) when connecting to ioPanel (recommended)';
$lang['Iopanel.row_meta.verify_ssl'] = 'Verify Server SSL Certificate';
$lang['Iopanel.row_meta.api_token'] = 'Admin API Token (Recommended)';
$lang['Iopanel.row_meta.api_token_note'] = 'Scoped Admin API token (iop_adm_...) generated in ioPanel Admin -> Development -> Manage API Tokens. Works with 2FA enabled.';
$lang['Iopanel.row_meta.user_name'] = 'Username (Fallback)';
$lang['Iopanel.row_meta.password'] = 'Password (Fallback)';
$lang['Iopanel.row_meta.account_limit'] = 'Account Limit';
$lang['Iopanel.row_meta.notes'] = 'Notes';

// Package fields
$lang['Iopanel.package_fields.package'] = 'ioPanel Package';
$lang['Iopanel.package_fields.shell'] = 'SSH Shell Access';
$lang['Iopanel.package_fields.shell_default'] = 'Use Server Default';
$lang['Iopanel.package_fields.shell_false'] = 'Disabled (/bin/false)';
$lang['Iopanel.package_fields.shell_bash'] = 'Enabled (/bin/bash)';
$lang['Iopanel.package_fields.backup'] = 'Automated Backups';
$lang['Iopanel.package_fields.auto_ssl'] = 'AutoSSL';
$lang['Iopanel.package_fields.enabled'] = 'Enabled';
$lang['Iopanel.package_fields.disabled'] = 'Disabled';
$lang['Iopanel.package_fields.dedicated_ip'] = 'Dedicated IPv4 Assignment';
$lang['Iopanel.package_fields.dedicated_ip_shared'] = 'Shared Server IP (Default)';
$lang['Iopanel.package_fields.dedicated_ip_auto'] = 'Auto-Assign Available Dedicated IPv4';
$lang['Iopanel.package_fields.username_prefix'] = 'Username Prefix (Optional)';
$lang['Iopanel.package_fields.tooltip.username_prefix'] = 'Optional lowercase alphanumeric prefix (max 4 chars). ioPanel usernames must be 3 to 12 lowercase alphanumeric characters.';

// Service fields
$lang['Iopanel.service_field.username'] = 'Username';
$lang['Iopanel.service_field.password'] = 'Password';
$lang['Iopanel.service_field.confirm_password'] = 'Confirm Password';
$lang['Iopanel.service_field.ip'] = 'Assigned IPv4';
$lang['Iopanel.service_field.tooltip.username'] = 'Leave blank to auto-generate a compliant 3-12 character lowercase alphanumeric username.';
$lang['Iopanel.service_field.tooltip.password'] = 'Leave blank to auto-generate a strong password (8-128 characters, no colons).';

// Service info (expandable rows)
$lang['Iopanel.service_info.username'] = 'Username';
$lang['Iopanel.service_info.password'] = 'Password';
$lang['Iopanel.service_info.server'] = 'Server';
$lang['Iopanel.service_info.ip'] = 'IP Address';
$lang['Iopanel.service_info.options'] = 'Options';
$lang['Iopanel.service_info.option_login'] = 'Log in to ioPanel';
$lang['Iopanel.service_info.option_webmail'] = 'Webmail';
$lang['Iopanel.service_info.option_phpmyadmin'] = 'phpMyAdmin';

// Tabs
$lang['Iopanel.tab_stats'] = 'Statistics & Management';
$lang['Iopanel.tab_client_actions'] = 'Actions & Quick Tools';
$lang['Iopanel.tab_client_stats'] = 'Statistics & Details';

// Tab Stats (Admin)
$lang['Iopanel.tab_stats.info_title'] = 'Account Information';
$lang['Iopanel.tab_stats.usage_title'] = 'Live Resource Usage';
$lang['Iopanel.tab_stats.actions_title'] = 'Quick Management Actions';
$lang['Iopanel.tab_stats.ip_title'] = 'IP Assignment';
$lang['Iopanel.tab_stats.btn_login'] = 'Log in to ioPanel (SSO)';
$lang['Iopanel.tab_stats.btn_autossl'] = 'Run AutoSSL';
$lang['Iopanel.tab_stats.btn_toggle_shell'] = 'Toggle SSH Shell';
$lang['Iopanel.tab_stats.btn_toggle_backup'] = 'Toggle Backups';
$lang['Iopanel.tab_stats.btn_toggle_autossl'] = 'Toggle AutoSSL';
$lang['Iopanel.tab_stats.btn_update_ip'] = 'Update IP Assignment';
$lang['Iopanel.tab_stats.msg_autossl_started'] = 'AutoSSL process started in the background for this account.';
$lang['Iopanel.tab_stats.msg_settings_updated'] = 'Account settings updated in ioPanel.';
$lang['Iopanel.tab_stats.msg_ip_updated'] = 'Account IP assignment updated in ioPanel.';

// Tab Client Actions
$lang['Iopanel.tab_client_actions.sso_heading'] = 'One-Click Control Panel Access';
$lang['Iopanel.tab_client_actions.btn_panel'] = 'Log in to ioPanel';
$lang['Iopanel.tab_client_actions.btn_webmail'] = 'Log in to Webmail';
$lang['Iopanel.tab_client_actions.btn_phpmyadmin'] = 'Log in to phpMyAdmin';
$lang['Iopanel.tab_client_actions.change_password_heading'] = 'Change Account Password';
$lang['Iopanel.tab_client_actions.field_password'] = 'New Password';
$lang['Iopanel.tab_client_actions.field_confirm_password'] = 'Confirm New Password';
$lang['Iopanel.tab_client_actions.btn_change_password'] = 'Update Password';
$lang['Iopanel.tab_client_actions.quick_tools_heading'] = 'Quick Self-Service Tools';
$lang['Iopanel.tab_client_actions.btn_run_autossl'] = 'Run AutoSSL Check';
$lang['Iopanel.tab_client_actions.btn_create_backup'] = 'Generate Full Backup';
$lang['Iopanel.tab_client_actions.email_heading'] = 'Email Accounts';
$lang['Iopanel.tab_client_actions.field_email_user'] = 'Mailbox Username';
$lang['Iopanel.tab_client_actions.field_email_domain'] = 'Domain';
$lang['Iopanel.tab_client_actions.field_email_password'] = 'Mailbox Password';
$lang['Iopanel.tab_client_actions.field_email_quota'] = 'Quota (MB, 0 = Unlimited)';
$lang['Iopanel.tab_client_actions.btn_create_email'] = 'Create Email Account';
$lang['Iopanel.tab_client_actions.btn_open_webmail'] = 'Webmail';
$lang['Iopanel.tab_client_actions.msg_password_updated'] = 'Your ioPanel account password has been updated.';
$lang['Iopanel.tab_client_actions.msg_autossl_started'] = 'AutoSSL check has been started in the background for your account.';
$lang['Iopanel.tab_client_actions.msg_backup_started'] = 'Full account backup generation has been started in the background.';
$lang['Iopanel.tab_client_actions.msg_email_created'] = 'Email account %1$s has been created successfully.';

// Tab Client Stats
$lang['Iopanel.tab_client_stats.usage_title'] = 'Resource Usage';
$lang['Iopanel.tab_client_stats.info_title'] = 'Hosting Details';
$lang['Iopanel.tab_client_stats.disk_title'] = 'Disk Usage';
$lang['Iopanel.tab_client_stats.bandwidth_title'] = 'Monthly Bandwidth';
$lang['Iopanel.tab_client_stats.quotas_title'] = 'Resource Quotas';

// Validation & Errors
$lang['Iopanel.!error.server_name_valid'] = 'You must enter a Server Label.';
$lang['Iopanel.!error.host_name_valid'] = 'The Hostname appears to be invalid.';
$lang['Iopanel.!error.port_valid'] = 'The Port must be a valid number between 1 and 65535.';
$lang['Iopanel.!error.auth_valid'] = 'Provide either a scoped Admin API Token (iop_adm_...) or both a Username and Password.';
$lang['Iopanel.!error.api_connection'] = 'Unable to connect to the ioPanel server: %1$s';
$lang['Iopanel.!error.account_limit_valid'] = 'Account Limit must be left blank (for unlimited) or set to a non-negative integer.';
$lang['Iopanel.!error.name_servers_valid'] = 'One or more of the nameservers entered are invalid.';
$lang['Iopanel.!error.meta[package].empty'] = 'An ioPanel Package is required.';
$lang['Iopanel.!error.meta[shell].valid'] = 'Invalid SSH shell option selected.';
$lang['Iopanel.!error.meta[username_prefix].valid'] = 'Username prefix must be at most 4 lowercase alphanumeric characters.';
$lang['Iopanel.!error.iopanel_username.format'] = 'Username must be 3 to 12 lowercase alphanumeric characters starting with a letter.';
$lang['Iopanel.!error.iopanel_password.valid'] = 'Password must be between 8 and 128 characters and cannot contain colons (:).';
$lang['Iopanel.!error.iopanel_password.matches'] = 'Password and Confirm Password do not match.';
$lang['Iopanel.!error.api.internal'] = 'An error occurred communicating with ioPanel: %1$s';
$lang['Iopanel.!error.email.invalid'] = 'Please enter a valid mailbox username and domain.';
$lang['Iopanel.!error.email.password'] = 'Mailbox password must be between 8 and 128 characters.';
